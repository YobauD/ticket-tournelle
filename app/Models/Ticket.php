<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use DomainException;

/**
 * Tickets : lecture, création et règles de gestion du cycle de vie.
 */
final class Ticket
{
    /**
     * Transitions autorisées : statut actuel => statuts atteignables.
     *
     *   Nouveau ──► En cours ◄──► En attente
     *    │  │           │  ▲            │
     *    │  ▼           ▼  │(réouverture)
     *    │ Rejeté     Résolu ◄──────────┘
     *    ▼
     *   Annulé (par le déclarant)
     *                  │
     *                  ▼
     *               Clôturé
     */
    public const TRANSITIONS = [
        'new'         => ['in_progress', 'rejected', 'cancelled'],
        'in_progress' => ['pending', 'resolved', 'rejected'],
        'pending'     => ['in_progress', 'resolved'],
        'resolved'    => ['closed', 'in_progress'],
        'closed'      => [],
        'rejected'    => [],
        'cancelled'   => [],
    ];

    /** Statuts pour lesquels le technicien doit expliquer sa décision au déclarant. */
    public const NOTE_REQUIRED = ['pending', 'resolved', 'rejected'];

    private const OPEN = "('new', 'in_progress', 'pending')";

    /** Sélection commune : le ticket et tous ses libellés, dans les deux langues. */
    private const SELECT = '
        SELECT t.*,
               s.code AS status_code, s.label_fr AS status_fr, s.label_en AS status_en, s.is_final,
               p.code AS priority_code, p.label_fr AS priority_fr, p.label_en AS priority_en,
               p.sla_response_h, p.sla_resolution_h,
               c.label_fr AS category_fr, c.label_en AS category_en,
               l.name AS location_name,
               u.first_name AS user_first_name, u.last_name AS user_last_name,
               u.email AS user_email, u.lang AS user_lang,
               ujt.label_fr AS user_title_fr, ujt.label_en AS user_title_en,
               tech.first_name AS tech_first_name, tech.last_name AS tech_last_name,
               tech.email AS tech_email, tech.lang AS tech_lang, tech.is_active AS tech_active,
               DATE_ADD(t.created_at, INTERVAL p.sla_resolution_h HOUR) AS due_at,
               (s.code IN ' . self::OPEN . '
                AND NOW() > DATE_ADD(t.created_at, INTERVAL p.sla_resolution_h HOUR)) AS is_overdue
          FROM tickets t
          JOIN status     s ON s.id = t.status_id
          JOIN priorities p ON p.id = t.priority_id
          JOIN categories c ON c.id = t.category_id
          JOIN locations  l ON l.id = t.location_id
          JOIN users      u ON u.id = t.user_id
          LEFT JOIN job_titles ujt ON ujt.id = u.job_title_id
          LEFT JOIN users tech ON tech.id = t.technician_id';

    // ------------------------------------------------------------------
    //  Lecture
    // ------------------------------------------------------------------

    public static function find(int $id): ?array
    {
        return Database::query(self::SELECT . ' WHERE t.id = ?', [$id])->fetch() ?: null;
    }

    /**
     * Tickets d'un déclarant.
     * @param string $scope all | active (en cours de traitement) | done (clôturés ou rejetés)
     */
    public static function forUser(int $userId, string $scope = 'all'): array
    {
        $sql = self::SELECT . ' WHERE t.user_id = ?';
        if ($scope === 'active') {
            $sql .= ' AND s.is_final = 0';
        } elseif ($scope === 'done') {
            $sql .= ' AND s.is_final = 1';
        }
        return Database::query($sql . ' ORDER BY t.created_at DESC, t.id DESC', [$userId])->fetchAll();
    }

    /** Nombre de tickets d'un déclarant par code de statut : ['new' => 2, 'pending' => 1, ...] */
    public static function countsForUser(int $userId): array
    {
        return Database::query(
            'SELECT s.code, COUNT(*) FROM tickets t JOIN status s ON s.id = t.status_id
              WHERE t.user_id = ? GROUP BY s.code',
            [$userId]
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    /**
     * File d'attente des techniciens, la plus urgente en premier, une page à la fois.
     *
     * @param array $filters status (open|all|code), priority (code), location (texte cherché dans le nom du lieu),
     *                       level (1-3), scope (all|mine|unassigned)
     */
    public static function queue(array $filters, int $technicianId, int $limit, int $offset): array
    {
        [$where, $params] = self::queueConditions($filters, $technicianId);
        $params[] = $limit;
        $params[] = $offset;

        return Database::query(
            self::SELECT . $where . ' ORDER BY p.sort_order DESC, t.created_at ASC, t.id ASC LIMIT ? OFFSET ?',
            $params
        )->fetchAll();
    }

    /** Nombre total de tickets correspondant aux filtres (pour la pagination). */
    public static function countQueue(array $filters, int $technicianId): int
    {
        [$where, $params] = self::queueConditions($filters, $technicianId);

        return (int) Database::query(
            'SELECT COUNT(*) FROM tickets t
               JOIN status s     ON s.id = t.status_id
               JOIN priorities p ON p.id = t.priority_id
               JOIN locations l  ON l.id = t.location_id' . $where,
            $params
        )->fetchColumn();
    }

    /**
     * Clause WHERE commune à queue() et countQueue().
     * Chaque filtre ajoute une condition et sa valeur liée : aucune saisie
     * n'est concaténée dans la requête.
     *
     * @return array{0: string, 1: array} [clause WHERE (ou chaîne vide), valeurs liées]
     */
    private static function queueConditions(array $filters, int $technicianId): array
    {
        $where  = [];
        $params = [];

        $status = $filters['status'] ?? 'open';
        if ($status === 'open') {
            $where[] = 's.code IN ' . self::OPEN;
        } elseif ($status !== 'all') {
            $where[]  = 's.code = ?';
            $params[] = $status;
        }

        if (!empty($filters['priority'])) {
            $where[]  = 'p.code = ?';
            $params[] = $filters['priority'];
        }
        if (($filters['location'] ?? '') !== '') {
            // « a102 » trouve « A102 » (collation insensible à la casse et aux accents) ;
            // % et _ saisis sont cherchés tels quels, pas interprétés comme jokers
            $where[]  = 'l.name LIKE ?';
            $params[] = '%' . addcslashes($filters['location'], '%_\\') . '%';
        }
        if (in_array($filters['level'] ?? '', ['1', '2', '3'], true)) {
            $where[]  = 't.support_level = ?';
            $params[] = (int) $filters['level'];
        }

        $scope = $filters['scope'] ?? 'all';
        if ($scope === 'mine') {
            $where[]  = 't.technician_id = ?';
            $params[] = $technicianId;
        } elseif ($scope === 'unassigned') {
            $where[] = 't.technician_id IS NULL';
        }

        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    /** Tickets résolus depuis plus de $days jours, à clôturer automatiquement. */
    /**
     * Tickets ouverts restés sans technicien plus de $minutes, depuis leur création ou leur
     * dernière escalade (une escalade retire le technicien). Les plus urgents d'abord.
     */
    public static function unassignedFor(int $minutes): array
    {
        return Database::query(
            self::SELECT . " WHERE s.code IN " . self::OPEN . " AND t.technician_id IS NULL
               AND COALESCE((SELECT MAX(h.created_at) FROM ticket_history h
                              WHERE h.ticket_id = t.id AND h.event = 'escalated'), t.created_at)
                   < DATE_SUB(NOW(), INTERVAL ? MINUTE)
             ORDER BY due_at, t.id",
            [$minutes]
        )->fetchAll();
    }

    /** Tickets ouverts dont l'échéance est dépassée et pour lesquels aucun rappel n'est encore parti. */
    public static function overdueWithoutReminder(): array
    {
        return Database::query(
            self::SELECT . " WHERE s.code IN " . self::OPEN . "
               AND NOW() > DATE_ADD(t.created_at, INTERVAL p.sla_resolution_h HOUR)
               AND NOT EXISTS (SELECT 1 FROM ticket_history h WHERE h.ticket_id = t.id AND h.event = 'overdue')
             ORDER BY due_at, t.id"
        )->fetchAll();
    }

    public static function resolvedSince(int $days): array
    {
        return Database::query(
            self::SELECT . " WHERE s.code = 'resolved' AND t.resolved_at < DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$days]
        )->fetchAll();
    }

    // ------------------------------------------------------------------
    //  Écriture
    // ------------------------------------------------------------------

    /**
     * Délai, en secondes, pendant lequel un ticket identique du même déclarant est un doublon
     * (double clic, formulaire renvoyé sur une connexion lente).
     */
    public const DUPLICATE_SECONDS = 300;

    /** Crée un ticket au statut « Nouveau » et renvoie son identifiant. */
    public static function create(
        int $userId,
        int $categoryId,
        int $locationId,
        int $priorityId,
        string $title,
        string $description
    ): int {
        return Database::transaction(
            static fn (): int => self::insert($userId, $categoryId, $locationId, $priorityId, $title, $description)
        );
    }

    /**
     * Comme create(), mais sans doublon : si le même déclarant vient d'envoyer exactement le
     * même ticket (même titre, description, catégorie et lieu), renvoie celui-ci au lieu d'en
     * créer un second. Le compte est verrouillé le temps de la vérification : deux envois
     * simultanés passent l'un après l'autre, et le second trouve le ticket du premier.
     *
     * @return array{id: int, duplicate: bool}
     */
    public static function createOnce(
        int $userId,
        int $categoryId,
        int $locationId,
        int $priorityId,
        string $title,
        string $description
    ): array {
        return Database::transaction(static function () use ($userId, $categoryId, $locationId, $priorityId, $title, $description): array {
            Database::query('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);

            $existing = Database::query(
                'SELECT id FROM tickets
                  WHERE user_id = ? AND category_id = ? AND location_id = ?
                    AND title = ? AND description = ?
                    AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)
                  ORDER BY id DESC LIMIT 1',
                [$userId, $categoryId, $locationId, $title, $description, self::DUPLICATE_SECONDS]
            )->fetchColumn();
            if ($existing !== false) {
                return ['id' => (int) $existing, 'duplicate' => true];
            }

            return [
                'id'        => self::insert($userId, $categoryId, $locationId, $priorityId, $title, $description),
                'duplicate' => false,
            ];
        });
    }

    /** Insertion proprement dite, à appeler dans une transaction. */
    private static function insert(
        int $userId,
        int $categoryId,
        int $locationId,
        int $priorityId,
        string $title,
        string $description
    ): int {
        $newStatus = Status::id('new');

        Database::query(
            'INSERT INTO tickets (user_id, category_id, location_id, priority_id, status_id, title, description)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$userId, $categoryId, $locationId, $priorityId, $newStatus, $title, $description]
        );
        $id = Database::lastInsertId();

        // Référence lisible, dérivée de l'identifiant : TT-2026-00042
        Database::query('UPDATE tickets SET reference = ? WHERE id = ?', [sprintf('TT-%s-%05d', date('Y'), $id), $id]);

        History::add($id, $userId, 'created', null, $newStatus);
        return $id;
    }

    /**
     * Fait passer un ticket à un nouveau statut, si la transition est autorisée.
     *
     * @param int|null $actorId null = le système (clôture automatique)
     * @throws DomainException transition interdite, ou ticket modifié entre-temps par quelqu'un d'autre
     */
    public static function changeStatus(array $ticket, string $newCode, ?int $actorId, string $event = 'status'): void
    {
        $oldCode = $ticket['status_code'];
        if (!in_array($newCode, self::TRANSITIONS[$oldCode] ?? [], true)) {
            throw new DomainException("Transition interdite : $oldCode -> $newCode");
        }

        // Horodatages utilisés par les indicateurs (temps de résolution)
        $extra = match (true) {
            $newCode === 'resolved'                              => ', resolved_at = NOW()',
            in_array($newCode, ['closed', 'rejected', 'cancelled'], true) => ', closed_at = NOW()',
            $newCode === 'in_progress' && $oldCode === 'resolved' => ', resolved_at = NULL', // réouverture
            $newCode === 'in_progress' && $oldCode === 'new'      => ', taken_at = COALESCE(taken_at, NOW())',
            default                                              => '',
        };

        Database::transaction(static function () use ($ticket, $newCode, $actorId, $event, $extra): void {
            $oldId = (int) $ticket['status_id'];
            $newId = Status::id($newCode);

            // « AND status_id = ancien » : si deux personnes agissent en même temps, une seule passe
            $updated = Database::query(
                "UPDATE tickets SET status_id = ? $extra WHERE id = ? AND status_id = ?",
                [$newId, $ticket['id'], $oldId]
            )->rowCount();

            if ($updated === 0) {
                throw new DomainException('Ticket modifié entre-temps');
            }
            History::add((int) $ticket['id'], $actorId, $event, $oldId, $newId);
        });
    }

    /** Un technicien s'affecte le ticket. Un ticket « Nouveau » passe alors « En cours ». */
    public static function take(array $ticket, int $technicianId): void
    {
        // Le changement de statut d'abord : s'il échoue (ticket déjà pris), rien n'est affecté
        if ($ticket['status_code'] === 'new') {
            self::changeStatus($ticket, 'in_progress', $technicianId);
        }

        Database::transaction(static function () use ($ticket, $technicianId): void {
            Database::query(
                'UPDATE tickets SET technician_id = ?, taken_at = COALESCE(taken_at, NOW()) WHERE id = ?',
                [$technicianId, $ticket['id']]
            );
            History::add((int) $ticket['id'], $technicianId, 'assigned');
        });
    }

    /**
     * Attribution automatique (scripts/auto_assign.php) : le ticket reçoit un technicien mais
     * garde son statut ; c'est le technicien qui le prend en charge. Renvoie false si quelqu'un
     * l'a pris entre-temps.
     */
    public static function assignAutomatically(array $ticket, int $technicianId, string $technicianName): bool
    {
        return (bool) Database::transaction(static function () use ($ticket, $technicianId, $technicianName): bool {
            $updated = Database::query(
                'UPDATE tickets SET technician_id = ? WHERE id = ? AND technician_id IS NULL',
                [$technicianId, $ticket['id']]
            )->rowCount();
            if ($updated === 0) {
                return false;
            }
            History::add((int) $ticket['id'], null, 'auto_assigned', null, null, $technicianName);
            return true;
        });
    }

    /**
     * Remet dans la file d'attente les tickets ouverts dont le technicien ne peut plus s'occuper :
     * compte désactivé, rôle retiré, ou niveau devenu inférieur à celui du ticket.
     * $technicianId null = tous les techniciens ; $actorId null = le système.
     * Le statut ne change pas ; renvoie le nombre de tickets remis dans la file.
     */
    public static function releaseUnhandled(?int $technicianId, ?int $actorId): int
    {
        $rows = Database::query(
            "SELECT t.id, t.technician_id, u.first_name, u.last_name
               FROM tickets t
               JOIN status s ON s.id = t.status_id
               JOIN users  u ON u.id = t.technician_id
               JOIN roles  r ON r.id = u.role_id
              WHERE s.code IN " . self::OPEN . "
                AND (? IS NULL OR t.technician_id = ?)
                AND (u.is_active = 0
                     OR r.code NOT IN ('technician', 'admin', 'superadmin')
                     OR (r.code = 'technician' AND (u.tech_level IS NULL OR u.tech_level < t.support_level)))",
            [$technicianId, $technicianId]
        )->fetchAll();

        $released = 0;
        foreach ($rows as $row) {
            Database::transaction(static function () use ($row, $actorId, &$released): void {
                $updated = Database::query(
                    'UPDATE tickets SET technician_id = NULL WHERE id = ? AND technician_id = ?',
                    [$row['id'], $row['technician_id']]
                )->rowCount();
                if ($updated > 0) {
                    History::add((int) $row['id'], $actorId, 'released', null, null, person($row));
                    $released++;
                }
            });
        }
        return $released;
    }

    /** Escalade vers un niveau de support supérieur : le ticket redevient « à prendre » pour ce niveau. */
    public static function escalate(array $ticket, int $level, int $actorId): void
    {
        Database::transaction(static function () use ($ticket, $level, $actorId): void {
            Database::query(
                'UPDATE tickets SET support_level = ?, technician_id = NULL WHERE id = ?',
                [$level, $ticket['id']]
            );
            History::add(
                (int) $ticket['id'],
                $actorId,
                'escalated',
                null,
                null,
                sprintf('N%d → N%d', $ticket['support_level'], $level)
            );
        });
    }

    // ------------------------------------------------------------------
    //  Règles d'accès (appelées par les contrôleurs ET par les vues)
    // ------------------------------------------------------------------

    public static function isOpen(array $ticket): bool
    {
        return in_array($ticket['status_code'], ['new', 'in_progress', 'pending'], true);
    }

    /** Un déclarant ne voit que ses propres tickets ; techniciens et administrateurs les voient tous. */
    public static function canView(array $ticket, array $user): bool
    {
        return in_array($user['role_code'], ['technician', 'admin', 'superadmin'], true)
            || (int) $ticket['user_id'] === (int) $user['id'];
    }

    /**
     * Le niveau du technicien doit couvrir le niveau de support du ticket.
     * Personne ne traite un ticket qu'il a lui-même déclaré (ni prise en charge, ni statut, ni
     * escalade) : sinon un technicien ou un administrateur pourrait résoudre puis confirmer son
     * propre ticket, et valider seul son travail.
     */
    public static function canHandle(array $ticket, array $user): bool
    {
        if (self::isDeclarant($ticket, $user)) {
            return false;
        }
        if (User::hasAdminRights($user)) {
            return true;
        }
        return $user['role_code'] === 'technician'
            && (int) $user['tech_level'] >= (int) $ticket['support_level'];
    }

    public static function isDeclarant(array $ticket, array $user): bool
    {
        return (int) $ticket['user_id'] === (int) $user['id'];
    }

    public static function canTake(array $ticket, array $user): bool
    {
        return self::canHandle($ticket, $user)
            && self::isOpen($ticket)
            && ((int) $ticket['technician_id'] !== (int) $user['id'] || $ticket['status_code'] === 'new');
    }

    /** Seul le technicien en charge (ou un administrateur) fait avancer un ticket affecté. */
    public static function canChangeStatus(array $ticket, array $user): bool
    {
        return self::canHandle($ticket, $user)
            && ($ticket['technician_id'] === null
                || (int) $ticket['technician_id'] === (int) $user['id']
                || User::hasAdminRights($user));
    }

    /** Le déclarant peut retirer sa demande tant qu'aucun technicien ne l'a prise en charge. */
    public static function canCancel(array $ticket, array $user): bool
    {
        return (int) $ticket['user_id'] === (int) $user['id'] && $ticket['status_code'] === 'new';
    }

    /**
     * Statuts qu'un technicien peut choisir pour ce ticket.
     * « Clôturé » et « Annulé » sont réservés au déclarant (ou au délai de 7 jours) ; la prise en charge
     * d'un ticket « Nouveau » passe par le bouton dédié, pour qu'il ait toujours un responsable.
     */
    public static function staffTargets(array $ticket): array
    {
        return array_values(array_filter(
            self::TRANSITIONS[$ticket['status_code']] ?? [],
            static fn (string $code): bool => !in_array($code, ['closed', 'cancelled'], true)
                && !($ticket['status_code'] === 'new' && $code === 'in_progress')
        ));
    }
}

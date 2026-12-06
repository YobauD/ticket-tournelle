<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class User
{
    /** Rôles qui donnent accès à l'administration (comptes, référentiels, journal, statistiques). */
    public const ADMIN_ROLES = ['admin', 'superadmin'];

    /**
     * Identifiant de connexion : 2 à 50 caractères, minuscules sans accents, chiffres, point,
     * tiret ou tiret bas, commençant et finissant par une lettre ou un chiffre (marie.dupont).
     * L'adresse e-mail, elle, ne sert qu'aux notifications.
     */
    public const USERNAME_PATTERN = '/^[a-z0-9](?:[a-z0-9._-]{0,48}[a-z0-9])?$/';

    public static function hasAdminRights(array $user): bool
    {
        return in_array($user['role_code'], self::ADMIN_ROLES, true);
    }

    /** La double authentification est obligatoire pour les comptes qui gèrent les autres comptes. */
    public static function requiresSecondFactor(array $user): bool
    {
        return self::hasAdminRights($user);
    }

    /** Sélection commune : le compte, son rôle, sa fonction et l'état du verrouillage (calculé par MySQL). */
    private const SELECT = '
        SELECT u.*, r.code AS role_code, r.label_fr AS role_fr, r.label_en AS role_en,
               j.label_fr AS job_title_fr, j.label_en AS job_title_en,
               (u.locked_until IS NOT NULL AND u.locked_until > NOW()) AS is_locked
          FROM users u
          JOIN roles r ON r.id = u.role_id
          LEFT JOIN job_titles j ON j.id = u.job_title_id';

    public static function find(int $id): ?array
    {
        return Database::query(self::SELECT . ' WHERE u.id = ?', [$id])->fetch() ?: null;
    }

    public static function findByEmail(string $email): ?array
    {
        return Database::query(self::SELECT . ' WHERE u.email = ?', [mb_strtolower(trim($email))])->fetch() ?: null;
    }

    /** Compte par identifiant de connexion (comparaison insensible à la casse). */
    public static function findByUsername(string $username): ?array
    {
        return Database::query(self::SELECT . ' WHERE u.username = ?', [mb_strtolower(trim($username))])->fetch() ?: null;
    }

    /** Identifiant, ou adresse e-mail si la saisie contient un @ (formulaire « mot de passe oublié »). */
    public static function findByUsernameOrEmail(string $value): ?array
    {
        return str_contains($value, '@') ? self::findByEmail($value) : self::findByUsername($value);
    }

    /** Identifiant déjà pris par un autre compte que $exceptId ? */
    public static function usernameTaken(string $username, ?int $exceptId = null): bool
    {
        return (bool) Database::query(
            'SELECT 1 FROM users WHERE username = ? AND id <> ?',
            [mb_strtolower($username), $exceptId ?? 0]
        )->fetchColumn();
    }

    /** Adresse e-mail déjà utilisée par un autre compte que $exceptId ? */
    public static function emailTaken(string $email, ?int $exceptId = null): bool
    {
        return (bool) Database::query(
            'SELECT 1 FROM users WHERE email = ? AND id <> ?',
            [mb_strtolower($email), $exceptId ?? 0]
        )->fetchColumn();
    }

    /**
     * Enregistre l'adresse e-mail que la personne vient de confirmer (lien ouvert).
     * Elle sert aux notifications et au lien « mot de passe oublié ».
     */
    public static function setEmail(int $id, string $email): void
    {
        Database::query('UPDATE users SET email = ? WHERE id = ?', [mb_strtolower($email), $id]);
    }

    /** Corrige l'identifiant de connexion d'un compte. */
    public static function setUsername(int $id, string $username): void
    {
        Database::query('UPDATE users SET username = ? WHERE id = ?', [mb_strtolower($username), $id]);
    }

    /**
     * Identifiant proposé quand l'administrateur n'en saisit pas : prenom.nom sans accents
     * (Hélène Le Gall -> helene.le-gall), suivi d'un numéro s'il est déjà pris (marie.dupont2).
     */
    public static function suggestUsername(string $firstName, string $lastName): string
    {
        $part = static fn (string $name): string => trim(
            (string) preg_replace(['/[\s\']+/', '/[^a-z0-9-]+/', '/-{2,}/'], ['-', '', '-'], fold_accents(trim($name))),
            '-'
        );
        $base = mb_substr(trim($part($firstName) . '.' . $part($lastName), '.'), 0, 45);
        $base = $base !== '' ? $base : 'utilisateur';

        $candidate = $base;
        for ($n = 2; self::usernameTaken($candidate); $n++) {
            $candidate = $base . $n;
        }
        return $candidate;
    }

    public static function all(): array
    {
        return Database::query(self::SELECT . ' ORDER BY u.last_name, u.first_name')->fetchAll();
    }

    /** Comptes actifs ayant les droits d'administration (destinataires des demandes de mot de passe). */
    /**
     * Technicien actif le moins chargé (tickets ouverts qui lui sont affectés) dont le niveau
     * couvre $level ; à égalité, le plus ancien compte. null s'il n'y en a aucun.
     * $exceptUserId : compte à écarter (le déclarant du ticket, qui ne traite pas son propre ticket).
     */
    public static function leastBusyTechnician(int $level, int $exceptUserId = 0): ?array
    {
        return Database::query(
            "SELECT u.id, u.first_name, u.last_name, COUNT(t.id) AS open_tickets
               FROM users u
               JOIN roles r ON r.id = u.role_id
               LEFT JOIN tickets t ON t.technician_id = u.id
                     AND t.status_id IN (SELECT id FROM status WHERE code IN ('new', 'in_progress', 'pending'))
              WHERE r.code = 'technician' AND u.is_active = 1 AND u.tech_level >= ? AND u.id <> ?
              GROUP BY u.id, u.first_name, u.last_name
              ORDER BY open_tickets, u.id
              LIMIT 1",
            [$level, $exceptUserId]
        )->fetch() ?: null;
    }

    public static function activeAdmins(): array
    {
        return Database::query(
            self::SELECT . " WHERE r.code IN ('admin', 'superadmin') AND u.is_active = 1 ORDER BY u.id"
        )->fetchAll();
    }

    public static function roles(): array
    {
        return Database::query(
            "SELECT * FROM roles ORDER BY FIELD(code, 'user', 'direction', 'technician', 'admin', 'superadmin'), id"
        )->fetchAll();
    }

    /** Crée un compte avec un mot de passe provisoire, à changer à la première connexion. */
    public static function create(
        int $roleId,
        string $username,
        string $lastName,
        string $firstName,
        ?string $email,
        string $passwordHash,
        ?int $techLevel,
        string $lang = 'fr',
        ?int $jobTitleId = null
    ): int {
        Database::query(
            'INSERT INTO users (role_id, job_title_id, username, last_name, first_name, email, password_hash, tech_level, lang, must_change_password)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)',
            [$roleId, $jobTitleId, mb_strtolower($username), $lastName, $firstName, $email === null ? null : mb_strtolower($email), $passwordHash, $techLevel, $lang]
        );
        return Database::lastInsertId();
    }

    public static function updateAccess(int $id, int $roleId, ?int $techLevel, bool $isActive): void
    {
        // deactivated_at : date de la désactivation (gardée si le compte l'était déjà), effacée à la réactivation.
        // Elle fixe la date d'anonymisation du compte (scripts/purge.php).
        Database::query(
            'UPDATE users
                SET role_id = ?, tech_level = ?, is_active = ?,
                    deactivated_at = IF(? = 1, NULL, COALESCE(deactivated_at, NOW()))
              WHERE id = ?',
            [$roleId, $techLevel, (int) $isActive, (int) $isActive, $id]
        );
    }

    /** Fonction au lycée (Professeur, Direction…), null pour « non renseignée ». */
    public static function setJobTitle(int $id, ?int $jobTitleId): void
    {
        Database::query('UPDATE users SET job_title_id = ? WHERE id = ?', [$jobTitleId, $id]);
    }

    /** Enregistre un nouveau hachage et lève tout verrouillage en cours. */
    /**
     * Nouveau mot de passe. La version de session augmente : toutes les sessions ouvertes
     * avec l'ancien mot de passe sont fermées (voir Auth::user). Lève aussi un blocage.
     */
    public static function setPassword(int $id, string $hash, bool $mustChange): void
    {
        Database::query(
            'UPDATE users
                SET password_hash = ?, must_change_password = ?, failed_attempts = 0, locked_until = NULL,
                    session_version = session_version + 1
              WHERE id = ?',
            [$hash, (int) $mustChange, $id]
        );
        TrustedDevice::forgetAll($id);   // le code de l'application sera redemandé partout
    }

    // ------------------------------------------------------------------
    //  Double authentification (application d'authentification)
    // ------------------------------------------------------------------

    /** Application configurée : le secret est enregistré avec la période du code qui l'a confirmé. */
    public static function enableTotp(int $id, string $secret, int $step): void
    {
        Database::query(
            'UPDATE users SET totp_secret = ?, totp_enabled_at = NOW(), totp_last_step = ? WHERE id = ?',
            [$secret, $step, $id]
        );
    }

    /**
     * Enregistre la période du code accepté. Renvoie faux si elle a déjà servi : deux envois
     * simultanés du même code ne passent pas tous les deux.
     */
    public static function useTotpStep(int $id, int $step): bool
    {
        return Database::query(
            'UPDATE users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)',
            [$step, $id, $step]
        )->rowCount() === 1;
    }

    /**
     * Téléphone perdu ou changé : l'application sera à configurer de nouveau à la prochaine
     * connexion. Les sessions ouvertes du compte sont fermées, ses ordinateurs de confiance oubliés.
     */
    public static function resetTotp(int $id): void
    {
        TrustedDevice::forgetAll($id);
        Database::query(
            'UPDATE users SET totp_secret = NULL, totp_enabled_at = NULL, totp_last_step = NULL,
                              session_version = session_version + 1
              WHERE id = ?',
            [$id]
        );
    }

    /** Même mot de passe, haché avec un algorithme plus récent : les sessions restent ouvertes. */
    public static function rehash(int $id, string $hash): void
    {
        Database::query('UPDATE users SET password_hash = ? WHERE id = ?', [$hash, $id]);
    }

    /** Bloque le compte entier (attaque depuis de nombreux postes). */
    public static function lock(int $id, int $minutes): void
    {
        Database::query('UPDATE users SET locked_until = NOW() + INTERVAL ? MINUTE WHERE id = ?', [$minutes, $id]);
    }

    public static function setLang(int $id, string $lang): void
    {
        Database::query('UPDATE users SET lang = ? WHERE id = ?', [$lang, $id]);
    }

    /**
     * Compte un échec de connexion. Au-delà de $max échecs, le compte est verrouillé
     * $minutes minutes (frein aux attaques par force brute). Renvoie true s'il vient de l'être.
     */
    public static function registerSuccessfulLogin(int $id): void
    {
        Database::query(
            'UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?',
            [$id]
        );
    }
}

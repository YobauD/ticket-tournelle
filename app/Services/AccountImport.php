<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Lang;
use App\Models\JobTitle;
use App\Models\User;

/**
 * Création de comptes par fichier CSV (Administration > Comptes > Importer).
 *
 * Le fichier : une ligne d'en-tête, puis une ligne par personne. Colonnes nom et prenom
 * obligatoires ; role, fonction, identifiant, langue et niveau facultatifs. Accepté tel
 * qu'Excel l'enregistre en France : séparateur « ; » (ou « , »), UTF-8 avec ou sans BOM,
 * ou ancien encodage Windows.
 *
 * Mêmes règles que la création d'un compte à la main (AdminController::storeUser) : le rôle
 * passe par AccountPolicy, la fonction doit être active, l'identifiant est proposé
 * (prenom.nom) s'il est vide. Aucune adresse e-mail ni aucun mot de passe dans le fichier :
 * le mot de passe provisoire est tiré au hasard à la création et remis sur un coupon.
 */
final class AccountImport
{
    /** Au-delà, l'import est à découper en plusieurs fichiers (temps de hachage des mots de passe). */
    public const MAX_ROWS = 300;
    public const MAX_BYTES = 1024 * 1024;

    /** En-têtes reconnus (sans accents ni majuscules) => champ. */
    private const HEADERS = [
        'nom' => 'last_name', 'last name' => 'last_name', 'lastname' => 'last_name',
        'prenom' => 'first_name', 'first name' => 'first_name', 'firstname' => 'first_name',
        'role' => 'role',
        'fonction' => 'job_title', 'job title' => 'job_title',
        'identifiant' => 'username', 'username' => 'username', 'login' => 'username',
        'langue' => 'lang', 'language' => 'lang', 'lang' => 'lang',
        'niveau' => 'level', 'level' => 'level',
    ];

    /** Rôles écrits dans le fichier (français, anglais ou code) => code du rôle. */
    private const ROLES = [
        '' => 'user', 'utilisateur' => 'user', 'user' => 'user',
        'direction' => 'direction', 'management' => 'direction',
        'technicien' => 'technician', 'technician' => 'technician',
        'administrateur' => 'admin', 'administrator' => 'admin', 'admin' => 'admin',
        'superadministrateur' => 'superadmin', 'super administrateur' => 'superadmin', 'superadmin' => 'superadmin',
    ];

    /** Fichier modèle proposé au téléchargement (une ligne d'exemple par cas utile). */
    public static function template(): string
    {
        $rows = [
            ['nom', 'prenom', 'role', 'fonction', 'identifiant', 'langue', 'niveau'],
            ['Dupont', 'Marie', 'utilisateur', 'Professeur', '', 'fr', ''],
            ['Haddad', 'Nadia', 'direction', 'Direction', '', 'fr', ''],
            ['Lefèvre', 'Hugo', 'technicien', 'Agent technique', '', 'fr', '1'],
            ['Roux', 'Camille', 'utilisateur', 'Documentaliste', 'c.roux', 'en', ''],
            ['Garnier', 'Léa', '', '', '', '', ''],
        ];
        return "\xEF\xBB\xBF" . implode("\r\n", array_map(static fn (array $r): string => implode(';', $r), $rows)) . "\r\n";
    }

    /**
     * Lit le fichier. Renvoie ['rows' => [[ligne, champ => valeur]...]] ou ['error' => clé de traduction].
     *
     * @return array{rows?: list<array<string, string|int>>, error?: string}
     */
    public static function parse(string $content): array
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');   // Excel « CSV (séparateur : point-virgule) »
        }
        if (trim($content) === '') {
            return ['error' => 'import.error.empty'];
        }

        $firstLine = strtok($content, "\r\n");
        $delimiter = substr_count((string) $firstLine, ';') >= substr_count((string) $firstLine, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $header = fgetcsv($stream, null, $delimiter, '"', '');
        $map    = [];
        foreach ($header ?: [] as $index => $name) {
            $key = trim((string) preg_replace('/[_\s]+/', ' ', mb_strtolower(fold_accents(trim((string) $name)))));
            if (isset(self::HEADERS[$key])) {
                $map[$index] = self::HEADERS[$key];
            }
        }
        if (!in_array('last_name', $map, true) || !in_array('first_name', $map, true)) {
            fclose($stream);
            return ['error' => 'import.error.columns'];
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map('trim', array_map('strval', $cells))) === '') {
                continue;   // ligne vide
            }
            $row = ['line' => $line, 'last_name' => '', 'first_name' => '', 'role' => '', 'job_title' => '', 'username' => '', 'lang' => '', 'level' => ''];
            foreach ($map as $index => $field) {
                $row[$field] = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($cells[$index] ?? '')));
            }
            $rows[] = $row;
            if (count($rows) > self::MAX_ROWS) {
                fclose($stream);
                return ['error' => 'import.error.too_many'];
            }
        }
        fclose($stream);

        return $rows === [] ? ['error' => 'import.error.empty'] : ['rows' => $rows];
    }

    /**
     * Vérifie chaque ligne pour le compte $actor. Chaque résultat garde la ligne d'origine et
     * ajoute, soit 'errors' (raisons du refus, clés de traduction + paramètres), soit 'account'
     * (valeurs prêtes à créer : identifiant définitif, rôle, fonction, langue, niveau).
     *
     * @param list<array<string, string|int>> $rows
     * @return list<array<string, mixed>>
     */
    public static function check(array $rows, array $actor): array
    {
        $titles = [];
        foreach (JobTitle::active() as $title) {
            $titles[self::key((string) $title['label_fr'])] = $title;
            $titles[self::key((string) $title['label_en'])] = $title;
        }
        $roleIds = array_column(User::roles(), 'id', 'code');
        $taken   = [];   // identifiants déjà attribués dans ce fichier
        $results = [];

        foreach ($rows as $row) {
            $errors = [];
            $last   = (string) $row['last_name'];
            $first  = (string) $row['first_name'];

            if ($last === '' || mb_strlen($last) > 80) {
                $errors[] = ['import.reason.last_name'];
            }
            if ($first === '' || mb_strlen($first) > 80) {
                $errors[] = ['import.reason.first_name'];
            }

            $roleText = self::key((string) $row['role']);
            $role     = self::ROLES[$roleText] ?? null;
            if ($role === null) {
                $errors[] = ['import.reason.role_unknown', ['value' => (string) $row['role']]];
            } elseif ($role === 'superadmin') {
                $errors[] = ['import.reason.role_superadmin'];
            } elseif (!AccountPolicy::canAssign($actor, $role)) {
                $errors[] = ['import.reason.role_forbidden'];
            }

            $title = null;
            if ($row['job_title'] !== '') {
                $title = $titles[self::key((string) $row['job_title'])] ?? null;
                if ($title === null) {
                    $errors[] = ['import.reason.title_unknown', ['value' => (string) $row['job_title']]];
                }
            }

            $lang = mb_strtolower((string) $row['lang']);
            if ($lang === '') {
                $lang = (string) \App\Core\Config::get('lang.default');
            } elseif (!Lang::isSupported($lang)) {
                $errors[] = ['import.reason.lang', ['value' => (string) $row['lang']]];
            }

            $level = null;
            if ($role === 'technician') {
                $level = $row['level'] === '' ? 1 : (int) $row['level'];
                if (!in_array((string) $row['level'], ['', '1', '2', '3'], true)) {
                    $errors[] = ['import.reason.level', ['value' => (string) $row['level']]];
                }
            }

            $username = mb_strtolower((string) $row['username']);
            if ($username !== '') {
                if (!preg_match(User::USERNAME_PATTERN, $username)) {
                    $errors[] = ['import.reason.username_format', ['value' => $username]];
                } elseif (User::usernameTaken($username)) {
                    $errors[] = ['import.reason.username_taken', ['value' => $username]];
                } elseif (isset($taken[$username])) {
                    $errors[] = ['import.reason.username_twice', ['value' => $username, 'line' => $taken[$username]]];
                }
            } elseif ($last !== '' && $first !== '') {
                // Proposé comme à la main (prenom.nom), sans reprendre un identifiant déjà donné plus haut
                $base = User::suggestUsername($first, $last);
                $username = $base;
                for ($n = 2; isset($taken[$username]) || User::usernameTaken($username); $n++) {
                    $username = preg_replace('/\d+$/', '', $base) . $n;
                }
            }

            $result = ['line' => $row['line'], 'source' => $row, 'username' => $username];
            if ($errors !== []) {
                $result['errors'] = $errors;
            } else {
                $taken[$username] = $row['line'];
                $result['account'] = [
                    'last_name'    => $last,
                    'first_name'   => $first,
                    'username'     => $username,
                    'role'         => $role,
                    'role_id'      => (int) $roleIds[$role],
                    'job_title_id' => $title !== null ? (int) $title['id'] : null,
                    'job_title'    => $title !== null ? (string) $title['label_fr'] : null,
                    'lang'         => $lang,
                    'tech_level'   => $level,
                ];
            }
            $results[] = $result;
        }
        return $results;
    }

    /** Texte comparé sans accents, majuscules ni espaces en trop (« Référent  numérique » = « referent numerique »). */
    private static function key(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower(fold_accents($text))));
    }
}

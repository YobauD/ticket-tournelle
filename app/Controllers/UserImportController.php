<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Session;
use App\Models\Log;
use App\Models\User;
use App\Services\AccountImport;
use App\Services\QrCode;

/**
 * Administration > Comptes > Importer un fichier CSV.
 *
 *  1. GET  /admin/users/import          : explications, modèle à télécharger, envoi du fichier ;
 *  2. POST /admin/users/import          : aperçu ligne par ligne (à créer / refusée et pourquoi),
 *                                         rien n'est encore créé ;
 *  3. POST /admin/users/import/confirm  : création des comptes, puis feuille de coupons à imprimer.
 *
 * Les mots de passe provisoires sont tirés au hasard à l'étape 3 et n'existent qu'une fois, dans
 * la page des coupons : jamais en session, en base (seule leur empreinte) ni au journal.
 */
final class UserImportController extends Controller
{
    private const SESSION_KEY = 'account_import';

    public function form(): void
    {
        $this->render('admin/import', ['title' => t('import.title'), 'results' => null, 'error' => null, 'fileName' => null]);
    }

    public function template(): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="modele_import_comptes.csv"');
        echo AccountImport::template();
        exit;
    }

    public function preview(): void
    {
        Session::forget(self::SESSION_KEY);
        $file = $_FILES['file'] ?? null;

        $error = null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $error = 'import.error.no_file';
        } elseif (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > AccountImport::MAX_BYTES) {
            $error = 'import.error.size';
        } elseif ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $error = 'import.error.no_file';
        }

        $parsed = $error === null ? AccountImport::parse((string) file_get_contents($file['tmp_name'])) : ['error' => $error];
        if (isset($parsed['error'])) {
            http_response_code(422);
            $this->render('admin/import', ['title' => t('import.title'), 'results' => null, 'error' => t($parsed['error'], ['max' => AccountImport::MAX_ROWS]), 'fileName' => null]);
            return;
        }

        $results = AccountImport::check($parsed['rows'], Auth::user());
        // Seules les lignes valides sont gardées pour la confirmation ; elles seront revérifiées
        Session::set(self::SESSION_KEY, array_values(array_map(
            static fn (array $r): array => $r['source'],
            array_filter($results, static fn (array $r): bool => isset($r['account']))
        )));

        $this->render('admin/import', [
            'title'    => t('import.title'),
            'results'  => $results,
            'error'    => null,
            'fileName' => basename((string) $file['name']),
        ]);
    }

    public function confirm(): void
    {
        $rows = Session::get(self::SESSION_KEY);
        Session::forget(self::SESSION_KEY);   // une seule création par aperçu, même si la page est renvoyée
        if (!is_array($rows) || $rows === []) {
            Session::flash('info', t('import.nothing'));
            $this->redirect('/admin/users/import');
        }

        // Revérifié : un identifiant a pu être pris, ou un droit retiré, depuis l'aperçu
        $results  = AccountImport::check($rows, Auth::user());
        $accounts = array_values(array_filter(array_map(static fn (array $r): ?array => $r['account'] ?? null, $results)));
        $skipped  = count($results) - count($accounts);

        set_time_limit(300);   // un hachage Argon2id par compte
        $created = [];
        foreach ($accounts as $account) {
            $password = Auth::temporaryPassword();
            $id = Database::transaction(static function () use ($account, $password): int {
                $id = User::create(
                    $account['role_id'],
                    $account['username'],
                    $account['last_name'],
                    $account['first_name'],
                    null,
                    Auth::hash($password),
                    $account['tech_level'],
                    $account['lang'],
                    $account['job_title_id']
                );
                Log::write('user_created', 'user:' . $id, 'identifiant=' . $account['username'] . ', role=' . $account['role']
                    . ($account['job_title'] !== null ? ', fonction=' . $account['job_title'] : '') . ', import CSV');
                return $id;
            });
            $created[] = $account + ['id' => $id, 'password' => $password];
        }

        // Page à imprimer tout de suite : elle ne doit être gardée ni par le navigateur ni par un proxy
        header('Cache-Control: no-store, max-age=0');
        $portal = (string) Config::get('app.full_url');
        $this->render('admin/coupons', [
            'title'    => t('import.coupons_title'),
            'accounts' => $created,
            'skipped'  => $skipped,
            'author'   => person(Auth::user()),
            'portal'   => (string) (parse_url($portal, PHP_URL_HOST) ?: $portal),
            'qr'       => QrCode::svg(rtrim($portal, '/') . '/', t('import.qr_label')),
        ], 'print');
    }
}

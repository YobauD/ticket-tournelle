<?php
/**
 * Importer des comptes depuis un fichier CSV : envoi du fichier, puis aperçu ligne par ligne.
 * Variables : $results (null avant l'envoi ; sinon une entrée par ligne, avec 'account' ou
 * 'errors'), $error (message si le fichier est illisible), $fileName.
 */
use App\Core\View;
use App\Services\AccountImport;

$valid   = $results === null ? [] : array_filter($results, static fn (array $r): bool => isset($r['account']));
$refused = $results === null ? [] : array_filter($results, static fn (array $r): bool => isset($r['errors']));
$roleKey = ['user' => 'import.role.user', 'direction' => 'import.role.direction', 'technician' => 'import.role.technician', 'admin' => 'import.role.admin'];
?>
<?= View::render('admin/tabs', ['current' => '/admin/users']) ?>

<div class="page-head">
    <div>
        <a class="back" href="<?= e(url('/admin/users')) ?>"><?= e(t('import.back')) ?></a>
        <h1><?= e(t('import.title')) ?></h1>
        <p class="head-meta"><?= e(t('import.intro')) ?></p>
    </div>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($results !== null): ?>
    <!-- Aperçu : rien n'est créé avant la confirmation -->
    <section class="card" aria-labelledby="preview-title">
        <h2 id="preview-title"><?= e(t('import.preview_title', ['file' => (string) $fileName])) ?></h2>
        <p>
            <span class="tag tag-ok"><?= e(t('import.count_valid', ['count' => count($valid)])) ?></span>
            <?php if ($refused !== []): ?>
                <span class="tag tag-danger"><?= e(t('import.count_refused', ['count' => count($refused)])) ?></span>
            <?php endif; ?>
        </p>
        <div class="table-wrap">
            <table class="table table-stack">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('import.col.line')) ?></th>
                        <th scope="col"><?= e(t('import.col.person')) ?></th>
                        <th scope="col"><?= e(t('import.col.username')) ?></th>
                        <th scope="col"><?= e(t('import.col.role')) ?></th>
                        <th scope="col"><?= e(t('import.col.result')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($results as $r): ?>
                        <?php $a = $r['account'] ?? null; $s = $r['source']; ?>
                        <tr class="<?= $a === null ? 'is-refused' : '' ?>">
                            <td data-label="<?= e(t('import.col.line')) ?>"><?= (int) $r['line'] ?></td>
                            <td data-label="<?= e(t('import.col.person')) ?>">
                                <?= e(trim($s['first_name'] . ' ' . mb_strtoupper((string) $s['last_name']))) ?>
                                <?php if ($a !== null && $a['job_title'] !== null): ?><span class="row-meta"><?= e($a['job_title']) ?></span><?php endif; ?>
                            </td>
                            <td data-label="<?= e(t('import.col.username')) ?>"><code><?= e((string) $r['username']) ?></code></td>
                            <td data-label="<?= e(t('import.col.role')) ?>">
                                <?php if ($a !== null): ?>
                                    <?= e(t($roleKey[$a['role']])) ?><?= $a['tech_level'] !== null ? ' N' . (int) $a['tech_level'] : '' ?>
                                <?php else: ?>
                                    <?= e((string) $s['role']) ?>
                                <?php endif; ?>
                            </td>
                            <td data-label="<?= e(t('import.col.result')) ?>">
                                <?php if ($a !== null): ?>
                                    <span class="tag tag-ok"><?= e(t('import.to_create')) ?></span>
                                <?php else: ?>
                                    <span class="tag tag-danger"><?= e(t('import.refused')) ?></span>
                                    <?php foreach ($r['errors'] as $reason): ?>
                                        <span class="row-meta"><?= e(t($reason[0], $reason[1] ?? [])) ?></span>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($valid !== []): ?>
            <form method="post" action="<?= e(url('/admin/users/import/confirm')) ?>" data-submit-once>
                <?= csrf_field() ?>
                <p class="hint"><?= e(t('import.confirm_hint')) ?></p>
                <div class="form-actions">
                    <button class="btn btn-primary" type="submit"><?= e(t('import.confirm', ['count' => count($valid)])) ?></button>
                    <a class="btn btn-quiet" href="<?= e(url('/admin/users/import')) ?>"><?= e(t('import.cancel')) ?></a>
                </div>
            </form>
        <?php else: ?>
            <p class="hint"><?= e(t('import.none_valid')) ?></p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="card form narrow" aria-labelledby="upload-title">
    <h2 id="upload-title"><?= e(t($results === null ? 'import.upload_title' : 'import.upload_again')) ?></h2>
    <p><?= e(t('import.columns_intro')) ?></p>
    <ul class="import-columns">
        <li><?= e(t('import.columns_required')) ?></li>
        <li><?= e(t('import.columns_optional')) ?></li>
        <li><?= e(t('import.columns_password')) ?></li>
    </ul>
    <p><a href="<?= e(url('/admin/users/import/template')) ?>" download><?= e(t('import.template')) ?></a></p>
    <form method="post" action="<?= e(url('/admin/users/import')) ?>" enctype="multipart/form-data" data-submit-once>
        <?= csrf_field() ?>
        <div class="field">
            <label for="file"><?= e(t('import.file')) ?></label>
            <input type="file" id="file" name="file" accept=".csv,text/csv" required aria-describedby="file_hint">
            <p class="hint" id="file_hint"><?= e(t('import.file_hint', ['max' => AccountImport::MAX_ROWS])) ?></p>
        </div>
        <button class="btn btn-primary" type="submit"><?= e(t('import.check')) ?></button>
    </form>
</section>

<?php
/**
 * Feuille de coupons des comptes créés par import : 8 coupons par page A4, à découper et à
 * remettre en main propre. Chaque mot de passe provisoire n'est affiché qu'ici, une seule fois.
 * Variables : $accounts (comptes créés, avec 'password'), $skipped (lignes refusées à la
 * création), $author, $portal (adresse du portail sans https://), $qr (SVG de l'adresse).
 */
$sheets = array_chunk($accounts, 8);
$total  = count($sheets);
$date   = date('d/m/Y');
?>
<div class="print-toolbar no-print">
    <div class="print-toolbar-inner">
        <div>
            <h1><?= e(t('import.coupons_title')) ?></h1>
            <p><?= e(t('import.created', ['count' => count($accounts)])) ?>
                <?php if ($skipped > 0): ?><?= e(t('import.skipped', ['count' => $skipped])) ?><?php endif; ?></p>
            <p class="print-warning"><strong><?= e(t('import.once_title')) ?></strong> <?= e(t('import.once_text')) ?></p>
        </div>
        <div class="form-actions">
            <button class="btn btn-primary" type="button" data-print><?= e(t('import.print')) ?></button>
            <a class="btn" href="<?= e(url('/admin/users')) ?>"><?= e(t('import.done')) ?></a>
        </div>
    </div>
</div>

<?php foreach ($sheets as $index => $sheet): ?>
    <section class="sheet" aria-label="<?= e(t('import.sheet', ['n' => $index + 1, 'total' => $total])) ?>">
        <header class="sheet-head">
            <div>
                <p class="sheet-brand"><?= brand_html() ?></p>
                <h2 class="sheet-title"><?= e(t('import.sheet_title')) ?></h2>
            </div>
            <div class="sheet-meta">
                <p><?= e(t('import.sheet_meta', ['date' => $date, 'name' => $author])) ?></p>
                <p><?= e(t('import.sheet_count', ['n' => $index + 1, 'total' => $total, 'count' => count($accounts)])) ?></p>
            </div>
        </header>
        <div class="coupons">
            <svg class="coupons-scissors" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M20 4 8.12 15.88"/><path d="M14.47 14.48 20 20"/><path d="M8.12 8.12 12 12"/></svg>
            <?php foreach ($sheet as $a): ?>
                <article class="coupon">
                    <div class="coupon-top">
                        <p class="coupon-brand"><?= brand_html() ?></p>
                        <p class="coupon-label"><?= e(t('import.your_account')) ?></p>
                    </div>
                    <p class="coupon-name"><?= e($a['first_name'] . ' ' . mb_strtoupper($a['last_name'])) ?>
                        <?php if ($a['job_title'] !== null): ?><span><?= e($a['job_title']) ?></span><?php endif; ?></p>
                    <div class="coupon-body">
                        <dl class="coupon-ids">
                            <dt><?= e(t('auth.username')) ?></dt>
                            <dd class="coupon-username" translate="no"><?= e($a['username']) ?></dd>
                            <dt><?= e(t('import.temp_password')) ?></dt>
                            <dd class="coupon-password" translate="no"><?= e($a['password']) ?></dd>
                        </dl>
                        <div class="coupon-qr"><?= $qr /* SVG produit par App\Services\QrCode, sans donnée saisie */ ?></div>
                    </div>
                    <p class="coupon-help"><?= e(t('import.coupon_help_before')) ?> <strong><?= e($portal) ?></strong> <?= e(t('import.coupon_help_after')) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>

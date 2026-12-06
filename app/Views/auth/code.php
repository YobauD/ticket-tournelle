<?php
/**
 * Double authentification : code à 6 chiffres de l'application du téléphone.
 * Variables : $setup (vrai à la première fois : QR code à scanner), $error (message ou null),
 *             et en configuration : $qr (SVG généré par le serveur), $key (clé lisible),
 *             $account, $issuer.
 */
use App\Core\Config;
use App\Core\View;
?>
<section class="card auth-card">
    <h1><?= e($title) ?></h1>

    <?= View::render('partials/flash') ?>
    <?php if ($error !== null): ?>
        <div class="alert alert-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($setup): ?>
        <p class="lead"><?= e(t('mfa.setup_intro')) ?></p>
        <ol class="mfa-steps">
            <li><?= e(t('mfa.step_app')) ?></li>
            <li>
                <?= e(t('mfa.step_scan')) ?>
                <div class="mfa-qr"><?= $qr /* SVG produit par App\Services\QrCode, sans donnée saisie */ ?></div>
                <details class="mfa-key">
                    <summary><?= e(t('mfa.no_camera')) ?></summary>
                    <p class="hint"><?= e(t('mfa.key_hint', ['issuer' => $issuer, 'account' => $account])) ?></p>
                    <p class="mfa-key-value" translate="no"><?= e($key) ?></p>
                </details>
            </li>
            <li><?= e(t('mfa.step_code')) ?></li>
        </ol>
    <?php else: ?>
        <p class="lead"><?= e(t('mfa.intro')) ?></p>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/login/code')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
            <label for="code"><?= e(t('mfa.code')) ?></label>
            <input type="text" id="code" name="code" class="mfa-code" inputmode="numeric" pattern="[0-9 ]*"
                   maxlength="7" autocomplete="one-time-code" required autofocus>
        </div>
        <div class="field">
            <label class="check">
                <input type="checkbox" name="trust" value="1" aria-describedby="trust_hint">
                <?= e(t('mfa.trust', ['hours' => (int) Config::get('security.trusted_device_hours', 48)])) ?>
            </label>
            <p class="hint" id="trust_hint"><?= e(t('mfa.trust_hint')) ?></p>
        </div>
        <button class="btn btn-primary btn-block" type="submit"><?= e(t($setup ? 'mfa.submit_setup' : 'mfa.submit')) ?></button>
    </form>

    <p class="hint"><?= e(t('mfa.lost')) ?></p>
    <p class="hint"><a href="<?= e(url('/login')) ?>"><?= e(t('mfa.back')) ?></a></p>
</section>

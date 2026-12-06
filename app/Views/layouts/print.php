<?php
/**
 * Mise en page des documents à imprimer (feuille de coupons des comptes importés) :
 * sans barre de navigation ni assistant ; la barre d'outils de la page ne s'imprime pas.
 */
use App\Core\Config;
use App\Core\Lang;
?>
<!DOCTYPE html>
<html lang="<?= e(Lang::locale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($title ?? '') ?> – <?= e(Config::get('app.name')) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(url('/assets/img/logo.svg')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/app.css')) ?>">
    <script src="<?= e(url('/assets/js/app.js')) ?>" defer></script>
</head>
<body class="print-body">
<?= $content ?>
</body>
</html>

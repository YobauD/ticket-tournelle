<?php
/**
 * Écran d'accueil affiché une seule fois, juste après la connexion.
 * Purement décoratif (aria-hidden) et sans script : une animation CSS le fait disparaître
 * seule, et les clics passent au travers. Masqué pour qui demande moins d'animations.
 * Variables : $firstName.
 */
?>
<div class="splash" aria-hidden="true">
    <div class="splash-inner">
        <p class="splash-word"><?= brand_html() ?></p>
        <div class="splash-steps"><span></span><span></span><span></span><span></span></div>
        <p class="splash-hello"><?= e(t('splash.hello', ['name' => $firstName])) ?></p>
    </div>
</div>

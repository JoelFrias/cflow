<?php /* El servidor no tiene la clave con la que se cifra el autenticador. */ ?>
<main class="adm-card adm-narrow">
    <img src="/assets/img/icon.svg" width="44" height="44" alt="">
    <h1><?= htmlspecialchars($title) ?></h1>
    <p>Falta <code>APP_KEY</code> en la configuración del servidor (mínimo 32 caracteres). Agrégala y recarga la página; el README explica cómo, en «Panel de administración».</p>
    <p><a href="<?= htmlspecialchars($exitUrl) ?>">Salir</a></p>
</main>

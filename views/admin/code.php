<?php /* Segundo paso: el código del autenticador (o uno de recuperación). */ ?>
<main class="adm-card adm-narrow">
    <img src="/assets/img/icon.svg" width="44" height="44" alt="">
    <h1><?= htmlspecialchars($title) ?></h1>
    <p id="code-help">Escribe el código de 6 dígitos de tu app de contraseñas.</p>
    <form id="code-form" data-step="verify" novalidate>
        <label class="adm-sr" for="code">Código</label>
        <input id="code" name="code" class="adm-code" inputmode="numeric" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="20" required autofocus>
        <p class="adm-error" id="code-msg" role="alert"></p>
        <button type="submit" class="adm-btn">Entrar</button>
    </form>
    <p><button type="button" class="adm-link" id="use-recovery">No tengo el teléfono: usar un código de recuperación</button></p>
    <p><a href="<?= htmlspecialchars($exitUrl) ?>">Cancelar</a></p>
</main>

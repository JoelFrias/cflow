<?php /* Primera vez: enlazar la app de contraseñas. Recibe $secret y $uri. */ ?>
<main class="adm-card adm-narrow">
    <img src="/assets/img/icon.svg" width="44" height="44" alt="">
    <div id="enroll-steps">
        <h1><?= htmlspecialchars($title) ?></h1>
        <p>Para entrar al panel se pide un código de 6 dígitos además de la contraseña. Guarda esta clave en la app <strong>Contraseñas</strong> del iPhone (o en otro autenticador).</p>
        <p><a class="adm-btn adm-btn-alt" href="<?= htmlspecialchars($uri) ?>">Agregar a mi app de contraseñas</a></p>
        <p>Si el botón no abre nada, copia la clave:</p>
        <p class="adm-secret"><?= htmlspecialchars(trim(chunk_split($secret, 4, ' '))) ?></p>
        <form id="code-form" data-step="enroll" novalidate>
            <label for="code">Escribe el código que te muestra la app</label>
            <input id="code" name="code" class="adm-code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>
            <p class="adm-error" id="code-msg" role="alert"></p>
            <button type="submit" class="adm-btn">Activar y entrar</button>
        </form>
        <p><a href="<?= htmlspecialchars($exitUrl) ?>">Cancelar</a></p>
    </div>
    <div id="recovery" hidden>
        <h1>Guarda tus códigos de recuperación</h1>
        <p>Cada uno sirve <strong>una sola vez</strong> si pierdes el teléfono. No se volverán a mostrar.</p>
        <ul class="adm-codes" id="recovery-list"></ul>
        <p><button type="button" class="adm-btn adm-btn-alt" id="copy-codes">Copiar</button></p>
        <p><a class="adm-btn" href="/admin">Ya los guardé, ir al panel</a></p>
    </div>
</main>

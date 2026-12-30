<?php
// pages/restablecer.php — Contraseña nueva desde el enlace que llega por correo (/restablecer?token=…).
// El token solo se gasta al enviar el formulario (POST), no al abrir el enlace.
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/account_email.php';
require_once __DIR__ . '/../lib/token_page.php';

$token = $_POST['token'] ?? $_GET['token'] ?? '';
$token = is_string($token) ? $token : '';
$error = null;
$done  = false;
$valid = account_email_schema($pdo) && email_token_user($pdo, $token, 'reset') !== null;

if ($valid && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $new     = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm = is_string($_POST['confirm'] ?? null) ? $_POST['confirm'] : '';
    $error = account_reset_password($pdo, $token, $new, $confirm);
    $done  = $error === null;
}

token_page_start('Contraseña nueva');
if ($done): ?>
            <p class="auth-alert auth-alert-success" role="status">Listo: tu contraseña cambió. Ya puedes iniciar sesión con la nueva.</p>
<?php elseif (!$valid): ?>
            <p class="auth-alert auth-alert-danger" role="alert">Este enlace ya no es válido: caducó o ya se usó. Pide uno nuevo desde «¿Olvidaste tu contraseña?».</p>
<?php else: ?>
<?php if ($error): ?>
            <p class="auth-alert auth-alert-danger" role="alert"><?= htmlspecialchars($error) ?></p>
<?php endif; ?>
            <form method="post" action="/restablecer" id="reset-form" novalidate>
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <div class="auth-field">
                    <label for="new-password">Contraseña nueva</label>
                    <div class="auth-pass">
                        <input type="password" id="new-password" name="password" placeholder="Mínimo 8 caracteres"
                               autocomplete="new-password" autocapitalize="none" spellcheck="false" maxlength="72" required>
                        <button type="button" class="auth-eye" aria-controls="new-password" aria-label="Mostrar contraseña"><?= password_eye_icons() ?></button>
                    </div>
                    <div class="strength-bar">
                        <div class="strength-seg"></div>
                        <div class="strength-seg"></div>
                        <div class="strength-seg"></div>
                        <div class="strength-seg"></div>
                    </div>
                    <p class="field-msg" id="msg-new-password" aria-live="polite"></p>
                    <p class="auth-forgot-text">Mínimo 8 caracteres, con letras y números.</p>
                </div>
                <div class="auth-field">
                    <label for="confirm-password">Confirmar contraseña nueva</label>
                    <div class="auth-pass">
                        <input type="password" id="confirm-password" name="confirm" autocomplete="new-password"
                               autocapitalize="none" spellcheck="false" maxlength="72" required>
                        <button type="button" class="auth-eye" aria-controls="confirm-password" aria-label="Mostrar contraseña"><?= password_eye_icons() ?></button>
                    </div>
                    <p class="field-msg" id="msg-confirm-password" aria-live="polite"></p>
                </div>
                <button type="submit" class="auth-btn">Guardar contraseña</button>
            </form>
            <script src="/<?= asset('assets/js/reset.js') ?>"></script>
<?php endif;
token_page_end();

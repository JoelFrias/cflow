<?php
// pages/verificar.php — Destino de los enlaces «confirma tu correo» (/verificar?token=…): termina un registro
// (crea la cuenta y entra) o confirma el correo de una cuenta que ya existe.
// Hace falta pulsar el botón (POST): así los filtros de correo que abren enlaces no confirman por la persona.
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/account_email.php';
require_once __DIR__ . '/../lib/token_page.php';

$token  = $_POST['token'] ?? $_GET['token'] ?? '';
$token  = is_string($token) ? $token : '';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$signup = signup_pending($pdo, $token);
$error  = null;

if ($signup && $isPost) {
    $csrf = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals(csrf_token(), $csrf)) {                 // que otra web no pueda meterte en una cuenta suya
        $error = 'La página caducó. Vuelve a pulsar el botón.';
    } else {
        $result = signup_confirm($pdo, $token);
        if (is_array($result)) {
            remember_forget($pdo);
            session_login_user($result);
            header('Location: /');
            exit;
        }
        $error  = $result;
        $signup = null;
    }
}

$valid = !$signup && !$error && account_email_schema($pdo) && email_token_user($pdo, $token, 'verify') !== null;
$done  = $valid && $isPost && account_verify_email($pdo, $token);

token_page_start('Confirmar correo');
if ($error): ?>
            <p class="auth-alert auth-alert-danger" role="alert"><?= htmlspecialchars($error) ?></p>
<?php endif;
if ($signup): ?>
            <p class="auth-forgot-text">Vas a crear la cuenta <strong><?= htmlspecialchars($signup['username']) ?></strong> con el correo <strong><?= htmlspecialchars($signup['email']) ?></strong>.</p>
            <form method="post" action="/verificar">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <button type="submit" class="auth-btn">Crear mi cuenta</button>
            </form>
<?php elseif ($done): ?>
            <p class="auth-alert auth-alert-success" role="status">¡Correo confirmado!</p>
<?php elseif ($valid): ?>
            <form method="post" action="/verificar">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <button type="submit" class="auth-btn">Confirmar mi correo</button>
            </form>
<?php elseif (!$error): ?>
            <p class="auth-alert auth-alert-danger" role="alert">Este enlace ya no es válido: caducó o ya se usó. Si tu cuenta ya existe, inicia sesión; si no, vuelve a registrarte.</p>
<?php endif;
token_page_end();

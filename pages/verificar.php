<?php
// pages/verificar.php — Destino de los enlaces «confirma tu correo» (/verificar?token=…): termina un registro
// (crea la cuenta y entra) o confirma el correo de una cuenta que ya existe. Sin token y con sesión, es la pantalla
// obligatoria de quien todavía no lo ha confirmado.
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

if ($token === '' && isLoggedIn()) {
    $uid = (int) $_SESSION['user_id'];
    if (!account_email_required($pdo, $uid)) {
        header('Location: /');
        exit;
    }
    $st = $pdo->prepare('SELECT email FROM users WHERE id = ?');
    $st->execute([$uid]);
    $email = (string) $st->fetchColumn();
    $sent  = false;
    if ($isPost) {
        $csrf  = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
        $typed = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $error = hash_equals(csrf_token(), $csrf)
            ? account_request_verification($pdo, $uid, $typed)
            : 'La página caducó. Vuelve a pulsar el botón.';
        $sent  = $error === null;
        if ($sent) $email = $_SESSION['user_email'] = $typed;
    }

    token_page_start('Confirma tu correo');
    if ($sent): ?>
            <p class="auth-alert auth-alert-success" role="status">Te enviamos el enlace a <?= htmlspecialchars($email) ?>. Ábrelo, pulsa «Confirmar mi correo» y vuelve aquí. Si no lo ves, mira en spam.</p>
<?php elseif ($error): ?>
            <p class="auth-alert auth-alert-danger" role="alert"><?= htmlspecialchars($error) ?></p>
<?php endif; ?>
            <p class="auth-forgot-text">Para seguir usando CFlow tienes que confirmar tu correo. Revisa que esté bien escrito.</p>
            <form method="post" action="/verificar">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <div class="auth-field">
                    <label for="verify-email">Tu correo</label>
                    <input type="email" id="verify-email" name="email" value="<?= htmlspecialchars($email) ?>" autocomplete="email" autocapitalize="off" maxlength="150" required>
                </div>
                <button type="submit" class="auth-btn"><?= $sent ? 'Volver a enviar' : 'Enviar enlace de confirmación' ?></button>
            </form>
            <form method="post" action="/logout" class="auth-logout">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <button type="submit" class="auth-link">Cerrar sesión</button>
            </form>
<?php
    token_page_end('Ya lo confirmé, entrar');
    exit;
}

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
token_page_end(isLoggedIn() ? 'Entrar a CFlow' : 'Ir al inicio de sesión');

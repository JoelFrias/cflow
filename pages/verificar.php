<?php
// pages/verificar.php — Confirma el correo desde el enlace que llega a ese correo (/verificar?token=…).
// Hace falta pulsar el botón (POST): así los filtros de correo que abren enlaces no confirman por la persona.
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/account_email.php';
require_once __DIR__ . '/../lib/token_page.php';

$token = $_POST['token'] ?? $_GET['token'] ?? '';
$token = is_string($token) ? $token : '';
$ready = account_email_schema($pdo);
$valid = $ready && email_token_user($pdo, $token, 'verify') !== null;
$done  = $valid && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && account_verify_email($pdo, $token);

token_page_start('Confirmar correo');
if ($done): ?>
            <p class="auth-alert auth-alert-success" role="status">¡Correo confirmado!</p>
<?php elseif (!$valid): ?>
            <p class="auth-alert auth-alert-danger" role="alert">Este enlace ya no es válido: caducó o ya se usó. Puedes pedir otro en Mi Perfil.</p>
<?php else: ?>
            <form method="post" action="/verificar">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <button type="submit" class="auth-btn">Confirmar mi correo</button>
            </form>
<?php endif;
token_page_end();

<?php
// pages/admin.php — Panel de administración (/admin). Se entra por el login normal; aquí se pide el código de 6 dígitos.
// Para cualquier otra persona esta dirección no existe (404).
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/view.php';
require_once __DIR__ . '/../lib/admin.php';

$cameIn  = !empty($_SESSION['admin']) || !empty($_SESSION['admin_pending']);
$admin   = admin_current($pdo);
$pending = $admin ? null : admin_pending($pdo);

if (!$admin && !$pending) {
    if ($cameIn) { header('Location: /'); exit; }          // caducó: a entrar otra vez
    http_response_code(404);
    require __DIR__ . '/errors/404.php';
    exit;
}

header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$csrf    = csrf_token();
$exitUrl = '/logout?t=' . logout_token();

if ($admin) {
    $view     = 'panel';
    $title    = 'Administración';
    $actions  = admin_recent_actions($pdo);
    $recovery = count(json_decode((string) $admin['totp_recovery'], true) ?: []);
} elseif (app_key() === null) {
    $view  = 'setup';
    $title = 'Falta un paso';
} elseif (empty($pending['totp_secret'])) {
    $view   = 'enroll';
    $title  = 'Configura tu autenticador';
    $secret = $_SESSION['admin_enroll'] ??= totp_secret_new();   // la misma aunque se recargue la página
    $uri    = totp_uri($secret, $pending['username']);
} else {
    $view  = 'code';
    $title = 'Código de seguridad';
}

require __DIR__ . '/../views/admin/layout.php';

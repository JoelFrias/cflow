<?php
// pages/admin.php — Panel de administración (/admin). Se entra por el login normal; aquí se pide el código de 6 dígitos.
// Para cualquier otra persona esta dirección no existe (404).
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/view.php';
require_once __DIR__ . '/../lib/admin.php';

if (!empty($_SESSION['impersonator'])) { header('Location: /'); exit; }   // se vuelve con «Volver al panel»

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
    $sections = ['resumen' => 'Resumen', 'usuarios' => 'Usuarios', 'pruebas' => 'Pruebas', 'seguridad' => 'Seguridad'];
    $param    = fn(string $key): string => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
    $section  = isset($sections[$param('s')]) ? $param('s') : 'resumen';
    $title    = $sections[$section];
    $flash    = $_SESSION['admin']['flash'] ?? '';
    unset($_SESSION['admin']['flash']);                      // se muestra una vez (puede llevar una contraseña)
    require_once __DIR__ . '/../lib/admin_users.php';        // carga también las cuentas de prueba

    switch ($section) {
        case 'usuarios':
            if ($param('u') !== '') {
                try {
                    $user = admin_user_row($pdo, (int) $param('u'));
                } catch (ApiException $e) {
                    header('Location: /admin?s=usuarios');   // se borró o no existe
                    exit;
                }
                $view   = 'user';
                $title  = $user['username'];
                $detail = admin_user_detail($pdo, (int) $user['id']);
            } else {
                $view   = 'users';
                $search = $param('q');
                $filter = isset(ADMIN_USER_FILTERS[$param('f')]) ? $param('f') : 'todos';
                $list   = admin_users($pdo, $search, $filter, (int) $param('p'));
            }
            break;
        case 'pruebas':
            $view     = 'tests';
            $title    = 'Cuentas de prueba';
            $accounts = test_account_list($pdo);
            break;
        case 'seguridad':
            $view     = 'security';
            $actions  = admin_recent_actions($pdo);
            $recovery = count(json_decode((string) $admin['totp_recovery'], true) ?: []);
            break;
        default:
            $view    = 'summary';
            $summary = admin_summary($pdo);
    }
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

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
    $sections = ['resumen' => 'Resumen', 'usuarios' => 'Usuarios', 'pruebas' => 'Pruebas', 'sugerencias' => 'Sugerencias',
                 'errores' => 'Errores', 'correo' => 'Correo', 'seguridad' => 'Seguridad', 'ajustes' => 'Ajustes', 'categorias' => 'Categorías', 'sistema' => 'Sistema'];
    $param    = fn(string $key): string => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
    $section  = isset($sections[$param('s')]) ? $param('s') : 'resumen';
    $title    = $sections[$section];
    $flash    = $_SESSION['admin']['flash'] ?? '';
    unset($_SESSION['admin']['flash']);                      // se muestra una vez (puede llevar una contraseña)
    require_once __DIR__ . '/../lib/admin_users.php';        // carga también las cuentas de prueba
    require_once __DIR__ . '/../lib/admin_ops.php';
    require_once __DIR__ . '/../lib/admin_product.php';
    app_log_cleanup($pdo);                                   // sin cron: lo viejo se borra al abrir el panel
    $hasOps = admin_ops_available($pdo);
    $alerts = admin_alerts($pdo);                             // los contadores de la navegación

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
        case 'sugerencias':
        case 'errores':
        case 'correo':
            if (!$hasOps) { $view = 'missing'; $migration = '011_admin_ops.sql'; break; }
            if ($section === 'sugerencias') {
                $view   = 'suggestions';
                $filter = isset(ADMIN_SUGGESTION_FILTERS[$param('f')]) ? $param('f') : 'pendientes';
                $items  = admin_suggestions($pdo, $filter);
            } elseif ($section === 'errores') {
                $view   = 'errors';
                $errors = admin_errors($pdo);
            } else {
                $view  = 'mail';
                $mails = admin_mail_recent($pdo);
                $mail  = admin_mail_config();
            }
            break;
        case 'seguridad':
            $view     = 'security';
            $blocks   = admin_blocks($pdo);
            $actions  = admin_recent_actions($pdo);
            $recovery = count(json_decode((string) $admin['totp_recovery'], true) ?: []);
            break;
        case 'ajustes':
            $title = 'Avisos y ajustes';
            if (!admin_product_available($pdo)) { $view = 'missing'; $migration = '012_admin_product.sql'; break; }
            $view     = 'settings';
            $settings = app_settings($pdo);
            $notices  = admin_notices($pdo);
            break;
        case 'categorias':
            $view       = 'categories';
            $title      = 'Categorías globales';
            $categories = admin_categories($pdo);
            break;
        case 'sistema':
            require_once __DIR__ . '/../lib/admin_system.php';
            $view       = 'system';
            $title      = 'Sistema y datos';
            $info       = admin_system_info($pdo);
            $cleanup    = admin_cleanup_counts($pdo);
            $lastBackup = admin_last_backup($pdo);
            break;
        default:
            $view    = 'summary';
            $summary = admin_summary($pdo);
            $recent  = array_slice(admin_users($pdo, '', 'todos', 1)['users'], 0, 5);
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

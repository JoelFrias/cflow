<?php
// ajax/admin.php — Acciones del panel de administración. No usa ajax_boot(): la sesión del administrador es aparte.
// Quién puede pedir cada acción lo decide admin_handle() (lib/admin.php).
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/api.php';
require_once __DIR__ . '/../lib/admin.php';

header('Content-Type: application/json');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

// Sin haber pasado por el login de administrador no hay nada aquí
if (empty($_SESSION['admin']) && empty($_SESSION['admin_pending'])) json_fail('No encontrado.', [], 404);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_fail('Método no permitido. Use POST.', [], 405);
csrf_enforce();

$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
try {
    json_data(admin_handle($pdo, $action, $_POST));
} catch (Throwable $e) {
    if ($e instanceof ApiException && $e->getCode() === 404) json_fail($e->getMessage(), [], 404);
    api_handle_exception($pdo, $e, 'admin');
}

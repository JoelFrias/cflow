<?php
// ajax/admin_download.php — Entrega la copia de la base con el permiso de un solo uso que dio el panel. Va por GET porque
// la comprobación antibots del hosting conserva la dirección, pero descarta los datos de un POST.
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/admin.php';
require_once __DIR__ . '/../lib/admin_system.php';

$admin = admin_current($pdo);
if (!$admin || !admin_download_claim(is_string($_GET['t'] ?? null) ? $_GET['t'] : '')) {
    http_response_code(404);
    exit;
}
session_write_close();
admin_backup_download($pdo, $admin);

<?php
// ajax/generate_statement.php — Estado de cuenta mensual en PDF.
// Llamado vía GET: ?account_id=X&month=4&year=2026
// Los datos están en lib/statements.php y el dibujo en lib/statement_pdf.php.

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
csrf_enforce();
require_once __DIR__ . '/../lib/statement_pdf.php';

// ─── Seguridad ────────────────────────────────────────────────
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit('Acceso denegado');
}
if (maintenance_blocks($pdo)) { http_response_code(503); header('Content-Type: text/plain; charset=UTF-8'); exit(app_maintenance_text($pdo)); }
$userId = (int)$_SESSION['user_id'];
require_once __DIR__ . '/../lib/account_email.php';
if (account_email_required($pdo, $userId)) {
    http_response_code(403);
    exit('Confirma tu correo para continuar.');
}

// ─── Parámetros ───────────────────────────────────────────────
$accountId = (int)($_GET['account_id'] ?? 0);
$month     = (int)($_GET['month']      ?? date('n'));
$year      = (int)($_GET['year']       ?? date('Y'));

if (!$accountId || $month < 1 || $month > 12 || $year < 2000) {
    http_response_code(400);
    exit('Parámetros inválidos');
}

// ─── Validar que la cuenta pertenece al usuario ───────────────
$account = statement_account($pdo, $userId, $accountId);
if (!$account) { http_response_code(404); exit('Cuenta no encontrada'); }

$data = statement_data($pdo, $account, $month, $year);
statement_pdf($data)->Output('I', $data['filename']);

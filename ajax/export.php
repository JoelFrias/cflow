<?php
// ajax/export.php — Exporta transacciones a CSV (UTF-8 con BOM, abre bien en Excel).
// GET ?date_from=&date_to=&account=&category=&type=
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/api.php';

if (!isLoggedIn()) { http_response_code(401); exit('Sesión expirada.'); }
if (maintenance_blocks($pdo)) { http_response_code(503); header('Content-Type: text/plain; charset=UTF-8'); exit(app_maintenance_text($pdo)); }
$user_id = (int) $_SESSION['user_id'];
require_once __DIR__ . '/../lib/account_email.php';
if (account_email_required($pdo, $user_id)) { http_response_code(403); exit('Confirma tu correo para continuar.'); }

$from = trim($_GET['date_from'] ?? '');
$to   = trim($_GET['date_to'] ?? '');
foreach (['date_from' => $from, 'date_to' => $to] as $k => $v) {
    if ($v !== '' && !valid_date($v)) { http_response_code(400); exit("Formato de {$k} inválido."); }
}

$where  = ['t.user_id = ?'];
$params = [$user_id];
if ($from !== '') { $where[] = 't.date >= ?'; $params[] = $from; }
if ($to   !== '') { $where[] = 't.date <= ?'; $params[] = $to; }
if (!empty($_GET['account']))  { $where[] = 't.account_id = ?';  $params[] = (int) $_GET['account']; }
if (!empty($_GET['category'])) { $where[] = 't.category_id = ?'; $params[] = (int) $_GET['category']; }
if (!empty($_GET['type']) && in_list($_GET['type'], ['income', 'expense', 'transfer'])) { $where[] = 't.type = ?'; $params[] = $_GET['type']; }

$st = $pdo->prepare("
    SELECT t.date, t.type, t.kind, a.name AS account, a.currency_code, c.name AS category, t.description,
           t.original_amount, t.original_currency, t.amount, t.converted_amount_dop, ta.name AS dest_account
    FROM transactions t
    LEFT JOIN accounts a   ON a.id = t.account_id
    LEFT JOIN accounts ta  ON ta.id = t.transfer_to_account
    LEFT JOIN categories c ON c.id = t.category_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY t.date DESC, t.id DESC LIMIT 50000");
$st->execute($params);

/** Evita inyección de fórmulas al abrir el CSV en Excel/Sheets. */
function csv_cell($v): string
{
    $v = (string) ($v ?? '');
    return ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) ? "'" . $v : $v;
}

$types = ['income' => 'Ingreso', 'expense' => 'Gasto', 'transfer' => 'Transferencia'];
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="cflow-transacciones-' . date('Ymd') . '.csv"');
header('X-Content-Type-Options: nosniff');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Fecha', 'Tipo', 'Cuenta', 'Categoría', 'Descripción', 'Monto original', 'Moneda original',
               'Monto en cuenta', 'Moneda cuenta', 'Monto DOP', 'Cuenta destino', 'Origen'], ',', '"', '');
while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    fputcsv($out, array_map('csv_cell', [
        $r['date'], $types[$r['type']] ?? $r['type'], $r['account'], $r['category'], $r['description'],
        $r['original_amount'], $r['original_currency'], $r['amount'], $r['currency_code'],
        $r['converted_amount_dop'], $r['dest_account'],
        ['debt_payment' => 'Pago de deuda', 'card_payment' => 'Pago de tarjeta'][$r['kind']] ?? '',
    ]), ',', '"', '');
}
fclose($out);

<?php
// bin/reconcile.php — Auditoría de solo lectura: detecta saldos que no cuadran con los movimientos.
// Uso: php bin/reconcile.php [user_id]
// Salida con código 1 si encuentra diferencias.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/../config/database.php';

$uid    = isset($argv[1]) ? (int) $argv[1] : null;
$uf     = $uid ? ' AND user_id = ' . $uid : '';
$issues = 0;
$say = function (string $m) use (&$issues) { $issues++; echo "  ✗ $m\n"; };

echo "== Cuentas: saldo = suma de movimientos (incluye el saldo inicial) ==\n";
// saldo = apertura + Σ efectos. Apertura implícita = saldo − Σ efectos; debe ser ≥ 0 y estable.
$rows = $pdo->query("
    SELECT a.id, a.user_id, a.name, a.currency_code, a.balance,
        COALESCE((SELECT SUM(CASE t.type WHEN 'income' THEN t.amount WHEN 'expense' THEN -t.amount
                                         WHEN 'transfer' THEN -t.amount END)
                  FROM transactions t WHERE t.account_id = a.id), 0)
      + COALESCE((SELECT SUM(COALESCE(t.dest_amount, t.amount)) FROM transactions t
                  WHERE t.type = 'transfer' AND t.transfer_to_account = a.id), 0) AS effects
    FROM accounts a WHERE a.type NOT IN ('debit_card','credit_card') " . str_replace('user_id', 'a.user_id', $uf))->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    $opening = round($r['balance'] - $r['effects'], 2);
    if ($r['balance'] < 0)  $say("#{$r['id']} {$r['name']}: saldo negativo ({$r['balance']})");
    if (abs($opening) > 0.005) $say("#{$r['id']} {$r['name']}: saldo ≠ suma de movimientos (diferencia {$opening})");
}
echo count($rows) . " cuentas revisadas.\n";

echo "== Transferencias sin dest_amount ==\n";
$n = (int) $pdo->query("SELECT COUNT(*) FROM transactions WHERE type='transfer' AND dest_amount IS NULL" . $uf)->fetchColumn();
if ($n) $say("$n transferencia(s) sin monto destino guardado.");

echo "== Tarjetas: saldo vs movimientos ==\n";
foreach ($pdo->query("SELECT id, name, balance_usd, balance_dop FROM accounts WHERE type IN ('debit_card','credit_card')" . $uf)->fetchAll(PDO::FETCH_ASSOC) as $c) {
    foreach (['USD' => 'balance_usd', 'DOP' => 'balance_dop'] as $cur => $col) {
        $st = $pdo->prepare("
            SELECT COALESCE(SUM(CASE WHEN type='expense' THEN amount WHEN type='income' THEN -amount END),0)
            FROM transactions WHERE account_id = ? AND original_currency = ? AND kind IN ('normal','opening_balance')");
        $st->execute([$c['id'], $cur]);
        $spent = (float) $st->fetchColumn();
        $col2  = $cur === 'USD' ? 'payment_usd_amount' : 'payment_dop_amount';
        $st = $pdo->prepare("SELECT COALESCE(SUM($col2),0) FROM transactions WHERE transfer_to_account = ? AND kind = 'card_payment'");
        $st->execute([$c['id']]);
        $expected = round($spent - (float) $st->fetchColumn(), 2);
        if (abs($expected - (float) $c[$col]) > 0.005) $say("Tarjeta #{$c['id']} {$c['name']} {$cur}: saldo {$c[$col]} ≠ movimientos {$expected}");
    }
}

echo "== Deudas: paid_amount vs pagos ==\n";
foreach ($pdo->query("SELECT d.id, d.creditor, d.paid_amount, d.status, d.total_amount,
        COALESCE((SELECT SUM(amount) FROM debt_payments p WHERE p.debt_id = d.id),0) AS s FROM debts d WHERE 1=1" . str_replace('user_id', 'd.user_id', $uf))->fetchAll(PDO::FETCH_ASSOC) as $d) {
    if (abs($d['paid_amount'] - $d['s']) > 0.005) $say("Deuda #{$d['id']} {$d['creditor']}: paid_amount {$d['paid_amount']} ≠ pagos {$d['s']}");
    if ($d['status'] === 'paid' && $d['paid_amount'] + 0.001 < $d['total_amount']) $say("Deuda #{$d['id']}: marcada pagada pero falta saldo");
}

echo "== Metas: current_amount vs abonos ==\n";
foreach ($pdo->query("SELECT g.id, g.name, g.current_amount,
        COALESCE((SELECT SUM(amount) FROM savings_contributions c WHERE c.goal_id = g.id),0) AS s FROM savings_goals g WHERE 1=1" . str_replace('user_id', 'g.user_id', $uf))->fetchAll(PDO::FETCH_ASSOC) as $g) {
    if (abs($g['current_amount'] - $g['s']) > 0.005) $say("Meta #{$g['id']} {$g['name']}: {$g['current_amount']} ≠ abonos {$g['s']}");
}

echo "== Transacciones: monto en DOP coherente ==\n";
$bad = $pdo->query("SELECT t.id, t.amount, t.converted_amount_dop, a.currency_code
    FROM transactions t JOIN accounts a ON a.id = t.account_id
    WHERE a.type NOT IN ('debit_card','credit_card') AND t.converted_amount_dop IS NOT NULL
      AND t.kind = 'normal' AND a.currency_code = 'DOP' AND ABS(t.converted_amount_dop - t.amount) > 0.01" . str_replace('user_id', 't.user_id', $uf))->fetchAll(PDO::FETCH_ASSOC);
foreach ($bad as $b) $say("Transacción #{$b['id']}: DOP {$b['converted_amount_dop']} ≠ monto {$b['amount']} en cuenta DOP");

echo "== Operaciones en otra moneda sin equivalente en RD$ ==\n";
$bad = $pdo->query("SELECT t.id, a.currency_code FROM transactions t JOIN accounts a ON a.id = t.account_id
    WHERE a.type NOT IN ('debit_card','credit_card') AND a.currency_code <> 'DOP' AND t.type IN ('income','expense')
      AND t.kind NOT IN ('opening_balance','card_payment') AND t.excluded_from_reports = 0 AND (t.converted_amount_dop IS NULL OR t.converted_amount_dop <= 0)" . str_replace('user_id', 't.user_id', $uf))->fetchAll(PDO::FETCH_ASSOC);
foreach ($bad as $b) $say("Transacción #{$b['id']} en {$b['currency_code']} sin equivalente en RD$");

echo "== Metas: saldo = suma de abonos; abonos con cuenta tienen su movimiento ==\n";
$gs = $pdo->query("SELECT g.id, g.name, g.current_amount, COALESCE(SUM(c.amount),0) s FROM savings_goals g
    LEFT JOIN savings_contributions c ON c.goal_id = g.id WHERE 1=1" . str_replace('user_id', 'g.user_id', $uf) . " GROUP BY g.id")->fetchAll(PDO::FETCH_ASSOC);
foreach ($gs as $g) if (abs($g['current_amount'] - $g['s']) > 0.005) $say("Meta #{$g['id']} {$g['name']}: {$g['current_amount']} ≠ abonos {$g['s']}");
$wrong = $pdo->query("SELECT id, name, current_amount, target_amount FROM savings_goals
    WHERE is_completed = 1 AND current_amount < target_amount" . $uf)->fetchAll(PDO::FETCH_ASSOC);
foreach ($wrong as $g) $say("Meta #{$g['id']} {$g['name']} figura completada pero lleva {$g['current_amount']} de {$g['target_amount']} (bug antiguo del UPDATE). Corrige con: UPDATE savings_goals SET is_completed = 0 WHERE id = {$g['id']};");
$orph = $pdo->query("SELECT c.id FROM savings_contributions c LEFT JOIN transactions t ON t.reference_id = c.id AND t.kind = 'goal_contribution'
    WHERE c.account_id IS NOT NULL AND t.id IS NULL" . str_replace('user_id', 'c.user_id', $uf))->fetchAll(PDO::FETCH_COLUMN);
foreach ($orph as $id) $say("Abono #$id dice haber salido de una cuenta pero no tiene movimiento.");

echo $issues ? "\n$issues problema(s) encontrado(s).\n" : "\nTodo cuadra.\n";
exit($issues ? 1 : 0);

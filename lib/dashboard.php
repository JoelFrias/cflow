<?php
// lib/dashboard.php — Consultas del Inicio que conviene poder probar.

require_once __DIR__ . '/adjustments.php';

/** Saldo por moneda de cuentas reales (sin tarjetas, que viven en `accounts` sin moneda). ['DOP' => 1200.0, 'USD' => 50.0] */
function dash_balances_by_currency(PDO $pdo, int $uid): array
{
    $st = $pdo->prepare("
        SELECT currency_code, COALESCE(SUM(balance), 0) AS total
        FROM   accounts
        WHERE  user_id = ? AND is_active = 1
          AND  type NOT IN ('credit_card', 'debit_card') AND currency_code IS NOT NULL
        GROUP  BY currency_code");
    $st->execute([$uid]);
    return array_map('floatval', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'total', 'currency_code'));
}

/**
 * Efecto neto por día (ingresos − gastos) sobre cuentas RD$ reales desde $from. Incluye pagos de deuda/tarjeta
 * y aportes a metas, y transferencias entre RD$ y otra moneda; el saldo inicial NO cuenta como movimiento.
 * @return array<string,float> fecha => neto
 */
function dash_net_by_day(PDO $pdo, int $uid, string $from): array
{
    $st = $pdo->prepare("
        SELECT t.date,
               COALESCE(SUM(CASE WHEN t.type = 'income' THEN t.amount WHEN t.type = 'expense' THEN -t.amount ELSE 0 END), 0) AS net
        FROM   transactions t
        JOIN   accounts a ON a.id = t.account_id
        WHERE  t.user_id = ? AND a.type NOT IN ('credit_card', 'debit_card') AND a.currency_code = 'DOP'
          AND  t.type IN ('income', 'expense') AND t.kind <> 'opening_balance' AND t.date >= ?
          AND  " . adjust_sql_exclude('t') . "
        GROUP  BY t.date");
    $st->execute([$uid, $from]);
    $net = array_map('floatval', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'net', 'date'));

    // Transferencias que cruzan entre RD$ y otra moneda sí cambian el total en RD$ (entre cuentas RD$ el neto es 0).
    $tr = $pdo->prepare("
        SELECT t.date,
               SUM(CASE WHEN s.currency_code = 'DOP' AND d.currency_code <> 'DOP' THEN -t.amount
                        WHEN s.currency_code <> 'DOP' AND d.currency_code = 'DOP' THEN COALESCE(t.dest_amount, t.amount)
                        ELSE 0 END) AS net
        FROM   transactions t
        JOIN   accounts s ON s.id = t.account_id
        JOIN   accounts d ON d.id = t.transfer_to_account
        WHERE  t.user_id = ? AND t.type = 'transfer' AND t.date >= ?
          AND  s.type NOT IN ('credit_card', 'debit_card') AND d.type NOT IN ('credit_card', 'debit_card')
          AND  (s.currency_code = 'DOP') <> (d.currency_code = 'DOP')
        GROUP  BY t.date");
    $tr->execute([$uid, $from]);
    foreach ($tr->fetchAll(PDO::FETCH_ASSOC) as $r) $net[$r['date']] = ($net[$r['date']] ?? 0.0) + (float) $r['net'];
    return $net;
}

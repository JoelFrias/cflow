<?php
// lib/dashboard.php — Consultas del Inicio que conviene poder probar.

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
 * y aportes a metas; el saldo inicial NO cuenta como movimiento (es el punto de partida).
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
        GROUP  BY t.date");
    $st->execute([$uid, $from]);
    return array_map('floatval', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'net', 'date'));
}

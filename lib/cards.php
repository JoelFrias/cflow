<?php
// lib/cards.php — Tarjetas (débito/crédito): saldo separado por moneda en balance_usd / balance_dop.

require_once __DIR__ . '/adjustments.php';

const CARD_KINDS = ['debit_card', 'credit_card'];

function card_lock(PDO $pdo, int $uid, int $id): array
{
    $st = $pdo->prepare("SELECT * FROM accounts WHERE id = ? AND user_id = ? AND type IN ('debit_card','credit_card') FOR UPDATE");
    $st->execute([$id, $uid]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: throw new ApiException('Tarjeta no encontrada o sin permiso.');
}

function card_limit(mixed $v): ?float
{
    if ($v === null || $v === '' || $v === '0' || $v === 0) return null;
    $f = money_in($v);
    if ($f < 0) throw new ApiException('El límite de crédito no puede ser negativo.');
    return $f > 0 ? $f : null;
}

function card_validate(string $name, string $type): void
{
    if ($name === '' || mb_strlen($name) > 100) throw new ApiException('El nombre de la tarjeta es obligatorio (máx. 100 caracteres).');
    if (!in_list($type, CARD_KINDS))             throw new ApiException('Tipo de tarjeta inválido.');
}

/**
 * Crea la tarjeta. $initial_usd / $initial_dop = balance (deuda) con el que ya viene la tarjeta.
 * Igual que el saldo inicial de las cuentas: queda como movimiento "Saldo inicial" auditable,
 * fuera de reportes (no cuenta como gasto del mes ni afecta presupuestos/dashboard).
 */
function card_create(PDO $pdo, int $uid, string $name, string $type, mixed $limit_usd, mixed $limit_dop, mixed $initial_usd = 0, mixed $initial_dop = 0): array
{
    card_validate($name, $type);
    $limit_usd = card_limit($limit_usd);
    $limit_dop = card_limit($limit_dop);
    $ini = ['USD' => round(money_in($initial_usd ?: 0), 2), 'DOP' => round(money_in($initial_dop ?: 0), 2)];
    if ($ini['USD'] < 0 || $ini['DOP'] < 0) throw new ApiException('La deuda actual no puede ser negativa.');

    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO accounts (user_id, name, type, credit_limit_usd, credit_limit_dop, balance_usd, balance_dop)
                       VALUES (?,?,?,?,?,?,?)")->execute([$uid, $name, $type, $limit_usd, $limit_dop, $ini['USD'], $ini['DOP']]);
        $id = (int) $pdo->lastInsertId();
        foreach ($ini as $cur => $amount) {
            if ($amount <= 0) continue;
            $pdo->prepare("INSERT INTO transactions (user_id, account_id, category_id, type, kind, excluded_from_reports, amount,
                    original_amount, original_currency, card_currency, converted_amount_dop, date, description)
                VALUES (?, ?, NULL, 'expense', 'opening_balance', 1, ?, ?, ?, ?, ?, ?, 'Saldo inicial')")
                ->execute([$uid, $id, $amount, $amount, $cur, $cur, $cur === 'DOP' ? $amount : null, date('Y-m-d')]);
        }
        $st = $pdo->prepare("SELECT * FROM accounts WHERE id = ?");
        $st->execute([$id]);
        $card = $st->fetch(PDO::FETCH_ASSOC);
        $pdo->commit();
        return $card;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function card_update(PDO $pdo, int $uid, int $id, string $name, string $type, mixed $limit_usd, mixed $limit_dop): void
{
    if ($id <= 0) throw new ApiException('ID de tarjeta inválido.');
    card_validate($name, $type);
    $pdo->beginTransaction();
    try {
        card_lock($pdo, $uid, $id);
        $pdo->prepare("UPDATE accounts SET name = ?, type = ?, credit_limit_usd = ?, credit_limit_dop = ? WHERE id = ? AND user_id = ?")
            ->execute([$name, $type, card_limit($limit_usd), card_limit($limit_dop), $id, $uid]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/**
 * Valida moneda, monto y fecha comunes a gasto y crédito.
 * Un gasto/crédito en USD sobre la tarjeta NO necesita equivalente en RD$ (la deuda queda en USD);
 * si el usuario lo envía igual se guarda, si no queda sin equivalente.
 * @return ?float equivalente en RD$ (null = sin equivalente)
 */
function card_check_movement(PDO $pdo, int $uid, string $currency, float $amount, ?float $amount_dop, string $date, ?int $category_id): ?float
{
    if ($amount <= 0)                           throw new ApiException('El monto debe ser mayor a 0.');
    if (!in_list($currency, ['USD', 'DOP']))    throw new ApiException('Moneda inválida.');
    if (!valid_date($date))                     throw new ApiException('La fecha no es válida (YYYY-MM-DD).');
    if (!category_usable($pdo, $category_id, $uid)) throw new ApiException('Categoría no válida.');
    if ($currency === 'DOP') return $amount;
    return ($amount_dop !== null && $amount_dop > 0) ? $amount_dop : null;
}

/** Registra un gasto en la tarjeta. Pasarse del límite NO bloquea (la UI avisa antes). @return bool true si la deuda queda sobre el límite */
function card_expense(PDO $pdo, int $uid, int $card_id, string $currency, float $amount, ?float $amount_dop, string $date, string $desc, ?int $category_id): bool
{
    $dop = card_check_movement($pdo, $uid, $currency, $amount, $amount_dop, $date, $category_id);
    $pdo->beginTransaction();
    try {
        $c   = card_lock($pdo, $uid, $card_id);
        $col = $currency === 'USD' ? 'balance_usd' : 'balance_dop';
        $lim = $currency === 'USD' ? 'credit_limit_usd' : 'credit_limit_dop';
        $new  = round((float) $c[$col] + $amount, 2);
        $over = !empty($c[$lim]) && $new > (float) $c[$lim];
        $pdo->prepare("UPDATE accounts SET {$col} = ? WHERE id = ?")->execute([$new, $card_id]);
        $pdo->prepare("INSERT INTO transactions (user_id, account_id, category_id, type, amount, original_amount,
                original_currency, card_currency, converted_amount_dop, date, description)
            VALUES (?, ?, ?, 'expense', ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$uid, $card_id, $category_id, $amount, $amount, $currency, $currency, $dop, $date, $desc]);
        $pdo->commit();
        return $over;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Devolución/cashback: reduce la deuda de la tarjeta sin tocar otras cuentas. */
function card_credit(PDO $pdo, int $uid, int $card_id, string $currency, float $amount, ?float $amount_dop, string $date, string $desc, ?int $category_id): void
{
    $dop = card_check_movement($pdo, $uid, $currency, $amount, $amount_dop, $date, $category_id);
    $pdo->beginTransaction();
    try {
        $c   = card_lock($pdo, $uid, $card_id);
        $col = $currency === 'USD' ? 'balance_usd' : 'balance_dop';
        $pdo->prepare("UPDATE accounts SET {$col} = ? WHERE id = ?")->execute([round((float) $c[$col] - $amount, 2), $card_id]);
        $pdo->prepare("INSERT INTO transactions (user_id, account_id, category_id, type, amount, original_amount,
                original_currency, card_currency, converted_amount_dop, date, description)
            VALUES (?, ?, ?, 'income', ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$uid, $card_id, $category_id, $amount, $amount, $currency, $currency, $dop, $date, $desc]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/**
 * Paga la tarjeta desde una cuenta en RD$ o en US$.
 * $pay_usd / $pay_dop = cuánta deuda de la tarjeta se paga en cada moneda.
 * Lo que está en la MISMA moneda que la cuenta se debita 1:1; la parte en la otra moneda necesita
 * $cross_equiv = cuánto se debita de la cuenta (en su moneda) para cubrirla.
 * @return float total debitado de la cuenta (en la moneda de la cuenta)
 */
function card_pay(PDO $pdo, int $uid, int $card_id, int $account_id, float $pay_usd, float $pay_dop, float $cross_equiv, string $date): float
{
    if ($card_id <= 0 || $account_id <= 0 || $card_id === $account_id) throw new ApiException('Tarjeta o cuenta de origen inválida.');
    if ($pay_usd < 0 || $pay_dop < 0 || $cross_equiv < 0)             throw new ApiException('Los montos no pueden ser negativos.');
    if (!valid_date($date))                                           throw new ApiException('La fecha de pago no es válida (YYYY-MM-DD).');
    if ($pay_usd <= 0 && $pay_dop <= 0)                               throw new ApiException('Debe ingresar al menos un monto a pagar.');

    $pdo->beginTransaction();
    try {
        tx_lock_accounts($pdo, [$account_id, $card_id], $uid);
        $acc = tx_account($pdo, $account_id, $uid);
        $cur = $acc['currency_code'];
        if (!in_array($cur, ['DOP', 'USD'], true) || in_array($acc['type'], CARD_KINDS, true)) {
            throw new ApiException('La cuenta de origen debe ser una cuenta en RD$ o US$ (no una tarjeta).');
        }
        $same  = $cur === 'USD' ? $pay_usd : $pay_dop;   // misma moneda que la cuenta: 1 a 1
        $cross = $cur === 'USD' ? $pay_dop : $pay_usd;   // otra moneda: requiere equivalente
        $sym   = $cur === 'USD' ? 'US$ ' : 'RD$ ';
        if ($cross > 0 && $cross_equiv <= 0) {
            throw new ApiException('Como la cuenta es en ' . ($cur === 'USD' ? 'US$' : 'RD$') . ' y pagas ' . ($cur === 'USD' ? 'RD$' : 'US$') . ', indica cuánto se debita de la cuenta (equivalente).');
        }
        if ($cross <= 0 && $cross_equiv > 0) throw new ApiException('El equivalente solo aplica cuando pagas en una moneda distinta a la de la cuenta.');
        $total = round($same + $cross_equiv, 2);
        if ((float) $acc['balance'] < $total) throw new ApiException('Saldo insuficiente. Disponible: ' . $sym . number_format((float) $acc['balance'], 2));

        $c = card_lock($pdo, $uid, $card_id);
        if ($pay_usd > 0 && (float) $c['balance_usd'] < $pay_usd) throw new ApiException('Balance USD insuficiente en la tarjeta.');
        if ($pay_dop > 0 && (float) $c['balance_dop'] < $pay_dop) throw new ApiException('Balance DOP insuficiente en la tarjeta.');

        $pdo->prepare("UPDATE accounts SET balance = balance - ? WHERE id = ?")->execute([$total, $account_id]);
        if ($pay_usd > 0) $pdo->prepare("UPDATE accounts SET balance_usd = balance_usd - ? WHERE id = ?")->execute([$pay_usd, $card_id]);
        if ($pay_dop > 0) $pdo->prepare("UPDATE accounts SET balance_dop = balance_dop - ? WHERE id = ?")->execute([$pay_dop, $card_id]);

        $desc = 'Pago de tarjeta';
        if ($pay_usd > 0) $desc .= ' - USD: $' . number_format($pay_usd, 2) . ($cur === 'DOP' ? ' (RD$ ' . number_format($cross_equiv, 2) . ')' : '');
        if ($pay_dop > 0) $desc .= ' - DOP: RD$ ' . number_format($pay_dop, 2) . ($cur === 'USD' ? ' (US$ ' . number_format($cross_equiv, 2) . ')' : '');

        $pdo->prepare("INSERT INTO transactions (user_id, account_id, category_id, type, kind, excluded_from_reports,
                amount, original_amount, original_currency, converted_amount_dop, payment_usd_amount, payment_dop_amount,
                date, description, transfer_to_account)
            VALUES (?, ?, NULL, 'expense', 'card_payment', 1, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$uid, $account_id, $total, $total, $cur, $cur === 'DOP' ? $total : null, $pay_usd, $pay_dop, $date, $desc, $card_id]);
        $pdo->commit();
        return $total;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function card_delete(PDO $pdo, int $uid, int $id): void
{
    if ($id <= 0) throw new ApiException('ID de tarjeta inválido.');
    $pdo->beginTransaction();
    try {
        $c = card_lock($pdo, $uid, $id);
        if ((float) $c['balance_usd'] > 0 || (float) $c['balance_dop'] > 0) throw new ApiException('No puedes eliminar una tarjeta con deuda pendiente.');
        $pdo->prepare("DELETE FROM accounts WHERE id = ? AND user_id = ?")->execute([$id, $uid]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Elimina un gasto, devolución o pago de tarjeta y restaura los saldos (ventana de 3 días). */
function card_delete_transaction(PDO $pdo, int $uid, int $card_id, int $tx_id): void
{
    if ($tx_id <= 0)   throw new ApiException('ID de transacción inválido.');
    if ($card_id <= 0) throw new ApiException('ID de tarjeta inválido.');

    $pdo->beginTransaction();
    try {
        $c  = card_lock($pdo, $uid, $card_id);
        $st = $pdo->prepare("SELECT * FROM transactions WHERE id = ? AND user_id = ? FOR UPDATE");
        $st->execute([$tx_id, $uid]);
        $tx = $st->fetch(PDO::FETCH_ASSOC);
        if (!$tx) throw new ApiException('Transacción no encontrada.');
        adjust_assert_not_adjustment($pdo, $tx, 'eliminar');

        $tz = new DateTimeZone('-04:00');
        $today = new DateTime('now', $tz); $today->setTime(0, 0, 0);
        $days = $today < new DateTime($tx['date'], $tz) ? 0 : (int) $today->diff(new DateTime($tx['date'], $tz))->days;
        if ($days > TX_DELETE_WINDOW_DAYS) throw new ApiException('Solo puedes eliminar transacciones con ' . TX_DELETE_WINDOW_DAYS . ' días o menos de antigüedad.');

        $pay_usd = (float) ($tx['payment_usd_amount'] ?? 0);
        $pay_dop = (float) ($tx['payment_dop_amount'] ?? 0);
        $is_payment = $tx['type'] === 'expense' && (int) $tx['transfer_to_account'] === $card_id;
        $is_expense = $tx['type'] === 'expense' && (int) $tx['account_id'] === $card_id && !$is_payment;
        $is_credit  = $tx['type'] === 'income'  && (int) $tx['account_id'] === $card_id;
        if (!$is_expense && !$is_credit && !$is_payment) throw new ApiException('Esta transacción no está vinculada a la tarjeta especificada.');

        $cur = $tx['original_currency'] ?? $tx['card_currency'] ?? 'DOP';
        $col = $cur === 'USD' ? 'balance_usd' : 'balance_dop';
        $adj = function (string $column, float $delta) use ($pdo, $c, $card_id) {
            $new = round((float) $pdo->query("SELECT {$column} FROM accounts WHERE id = {$card_id}")->fetchColumn() + $delta, 2);
            if ($new < 0) throw new ApiException('No se puede eliminar: ya pagaste parte de esa deuda. Revierte antes el pago correspondiente.');
            $pdo->prepare("UPDATE accounts SET {$column} = ? WHERE id = ?")->execute([$new, $card_id]);
        };

        if ($is_expense)      $adj($col, -(float) $tx['amount']);
        elseif ($is_credit)   $adj($col, (float) $tx['amount']);
        else {
            $pdo->prepare("UPDATE accounts SET balance = balance + ? WHERE id = ? AND user_id = ?")->execute([$tx['amount'], $tx['account_id'], $uid]);
            if ($pay_usd > 0) $adj('balance_usd', $pay_usd);
            if ($pay_dop > 0) $adj('balance_dop', $pay_dop);
        }
        $pdo->prepare("DELETE FROM transactions WHERE id = ? AND user_id = ?")->execute([$tx_id, $uid]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

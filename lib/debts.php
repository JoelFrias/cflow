<?php
// lib/debts.php — Deudas: edición y cargos de interés/mora (reversibles).

function debt_lock(PDO $pdo, int $uid, int $debt_id): array
{
    $st = $pdo->prepare("SELECT * FROM debts WHERE id = ? AND user_id = ? FOR UPDATE");
    $st->execute([$debt_id, $uid]);
    $d = $st->fetch(PDO::FETCH_ASSOC);
    if (!$d) throw new ApiException('Deuda no encontrada.');
    return $d;
}

function debt_status(float $total, float $paid): string
{
    return $paid >= $total - 0.001 ? 'paid' : 'pending';
}

function debt_validate_interest(float $interest): void
{
    if ($interest < 0)     throw new ApiException('La tasa de interés no puede ser negativa.');
    if ($interest >= 100)  throw new ApiException('La tasa de interés parece incorrecta (≥ 100 %).');
}

function debt_update(PDO $pdo, int $uid, int $debt_id, string $creditor, float $total, float $interest, ?string $due): void
{
    if ($creditor === '' || mb_strlen($creditor) > 150) throw new ApiException('El nombre del acreedor es obligatorio (máx. 150 caracteres).');
    if ($total <= 0) throw new ApiException('El monto total debe ser mayor a 0.');
    debt_validate_interest($interest);
    if ($due !== null && !valid_date($due)) throw new ApiException('Fecha de vencimiento inválida (YYYY-MM-DD).');

    $pdo->beginTransaction();
    try {
        $d = debt_lock($pdo, $uid, $debt_id);
        $paid = (float) $d['paid_amount'];
        if ($total < $paid - 0.001) {
            throw new ApiException('El total no puede ser menor a lo ya pagado (RD$ ' . number_format($paid, 2) . ').');
        }
        $pdo->prepare("UPDATE debts SET creditor = ?, total_amount = ?, interest_rate = ?, due_date = ?, status = ? WHERE id = ?")
            ->execute([$creditor, $total, $interest, $due, debt_status($total, $paid), $debt_id]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Suma un cargo (interés, mora) al total de la deuda. Reabre la deuda si estaba pagada. */
function debt_add_charge(PDO $pdo, int $uid, int $debt_id, float $amount, string $date, string $note = ''): int
{
    if ($amount <= 0)       throw new ApiException('El cargo debe ser mayor a 0.');
    if (!valid_date($date)) throw new ApiException('Fecha inválida (YYYY-MM-DD).');
    if (mb_strlen($note) > 255) throw new ApiException('La nota es demasiado larga (máx. 255).');

    $pdo->beginTransaction();
    try {
        $d = debt_lock($pdo, $uid, $debt_id);
        $total = round((float) $d['total_amount'] + $amount, 2);
        $pdo->prepare("INSERT INTO debt_charges (debt_id, amount, charge_date, note) VALUES (?,?,?,?)")
            ->execute([$debt_id, $amount, $date, $note]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare("UPDATE debts SET total_amount = ?, status = ? WHERE id = ?")
            ->execute([$total, debt_status($total, (float) $d['paid_amount']), $debt_id]);
        $pdo->commit();
        return $id;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function debt_delete_charge(PDO $pdo, int $uid, int $charge_id): int
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT c.*, d.user_id FROM debt_charges c JOIN debts d ON d.id = c.debt_id WHERE c.id = ? FOR UPDATE");
        $st->execute([$charge_id]);
        $c = $st->fetch(PDO::FETCH_ASSOC);
        if (!$c || (int) $c['user_id'] !== $uid) throw new ApiException('Cargo no encontrado.');
        $d = debt_lock($pdo, $uid, (int) $c['debt_id']);
        $total = round((float) $d['total_amount'] - (float) $c['amount'], 2);
        if ($total < (float) $d['paid_amount'] - 0.001) {
            throw new ApiException('No se puede quitar el cargo: ya pagaste más que el nuevo total. Revierte antes algún pago.');
        }
        $pdo->prepare("DELETE FROM debt_charges WHERE id = ?")->execute([$charge_id]);
        $pdo->prepare("UPDATE debts SET total_amount = ?, status = ? WHERE id = ?")
            ->execute([$total, debt_status($total, (float) $d['paid_amount']), $d['id']]);
        $pdo->commit();
        return (int) $d['id'];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

// ── Pagos ────────────────────────────────────────────────────────────────────

function debt_create(PDO $pdo, int $uid, string $creditor, float $total, float $interest, ?string $due): int
{
    if ($creditor === '' || mb_strlen($creditor) > 150) throw new ApiException('El nombre del acreedor es obligatorio (máx. 150 caracteres).');
    if ($total <= 0) throw new ApiException('El monto total debe ser mayor a 0.');
    debt_validate_interest($interest);
    if ($due !== null && !valid_date($due)) throw new ApiException('Formato de fecha incorrecto (esperado YYYY-MM-DD).');
    $pdo->prepare("INSERT INTO debts (user_id, creditor, total_amount, interest_rate, due_date) VALUES (?,?,?,?,?)")
        ->execute([$uid, $creditor, $total, $interest, $due]);
    return (int) $pdo->lastInsertId();
}

/** Paga (parte de) una deuda desde una cuenta en RD$. @return array{debt_payment_id:int,new_paid:float,pending:float,is_fully_paid:bool} */
function debt_pay(PDO $pdo, int $uid, int $debt_id, int $account_id, float $amount, string $date): array
{
    if ($debt_id <= 0)       throw new ApiException('ID de deuda inválido.');
    if ($account_id <= 0)    throw new ApiException('Debe seleccionar una cuenta.');
    if ($amount <= 0)        throw new ApiException('El monto debe ser mayor a 0.');
    if (!valid_date($date))  throw new ApiException('Formato de fecha incorrecto.');

    $pdo->beginTransaction();
    try {
        $d = debt_lock($pdo, $uid, $debt_id);
        if ($d['status'] === 'paid') throw new ApiException('Esta deuda ya está completamente pagada.');
        $pending = round((float) $d['total_amount'] - (float) $d['paid_amount'], 2);
        if ($amount > $pending + 0.001) throw new ApiException('El monto excede la deuda pendiente. Pendiente: RD$ ' . number_format($pending, 2));

        $acc = tx_account($pdo, $account_id, $uid, true);
        tx_assert_plain_account($acc);
        if ($acc['currency_code'] !== 'DOP') throw new ApiException('La cuenta debe estar en Pesos Dominicanos (DOP).');
        if ((float) $acc['balance'] < $amount) throw new ApiException("Saldo insuficiente en '{$acc['name']}'. Disponible: RD$ " . number_format((float) $acc['balance'], 2));

        $pdo->prepare("INSERT INTO debt_payments (debt_id, account_id, amount, payment_date, currency_code) VALUES (?,?,?,?, 'DOP')")
            ->execute([$debt_id, $account_id, $amount, $date]);
        $pid = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO transactions (user_id, account_id, category_id, type, kind, amount, original_amount,
                original_currency, converted_amount_dop, date, description, reference_id)
            VALUES (?, ?, 12, 'expense', 'debt_payment', ?, ?, 'DOP', ?, ?, ?, ?)")
            ->execute([$uid, $account_id, $amount, $amount, $amount, $date, 'Pago de deuda: ' . $d['creditor'], $pid]);

        $new_paid = round((float) $d['paid_amount'] + $amount, 2);
        $pdo->prepare("UPDATE debts SET paid_amount = ?, status = ? WHERE id = ?")
            ->execute([$new_paid, debt_status((float) $d['total_amount'], $new_paid), $debt_id]);
        $pdo->prepare("UPDATE accounts SET balance = balance - ? WHERE id = ?")->execute([$amount, $account_id]);
        $pdo->commit();
        return ['debt_payment_id' => $pid, 'new_paid' => $new_paid, 'pending' => max(0.0, round($pending - $amount, 2)),
                'is_fully_paid' => debt_status((float) $d['total_amount'], $new_paid) === 'paid'];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Revierte un pago: devuelve el dinero a la cuenta, borra su movimiento y recalcula la deuda. */
function debt_delete_payment(PDO $pdo, int $uid, int $payment_id): array
{
    if ($payment_id <= 0) throw new ApiException('ID de pago inválido.');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT dp.*, d.user_id AS owner FROM debt_payments dp JOIN debts d ON d.id = dp.debt_id WHERE dp.id = ? FOR UPDATE");
        $st->execute([$payment_id]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p || (int) $p['owner'] !== $uid) throw new ApiException('Pago no encontrado.');
        $d = debt_lock($pdo, $uid, (int) $p['debt_id']);
        $amount = (float) $p['amount'];

        $pdo->prepare("DELETE FROM debt_payments WHERE id = ?")->execute([$payment_id]);
        $pdo->prepare("DELETE FROM transactions WHERE reference_id = ? AND kind = 'debt_payment' AND user_id = ? LIMIT 1")
            ->execute([$payment_id, $uid]);
        $new_paid = max(0.0, round((float) $d['paid_amount'] - $amount, 2));
        $pdo->prepare("UPDATE debts SET paid_amount = ?, status = ? WHERE id = ?")
            ->execute([$new_paid, debt_status((float) $d['total_amount'], $new_paid), $d['id']]);
        $pdo->prepare("UPDATE accounts SET balance = balance + ? WHERE id = ?")->execute([$amount, $p['account_id']]);
        $pdo->commit();
        return ['amount' => $amount, 'debt_id' => (int) $d['id'], 'new_paid' => $new_paid];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Elimina la deuda revirtiendo todos sus pagos. @return int cantidad de pagos revertidos */
function debt_delete(PDO $pdo, int $uid, int $debt_id): int
{
    if ($debt_id <= 0) throw new ApiException('ID de deuda inválido.');
    $pdo->beginTransaction();
    try {
        debt_lock($pdo, $uid, $debt_id);
        $st = $pdo->prepare("SELECT id, account_id, amount FROM debt_payments WHERE debt_id = ? FOR UPDATE");
        $st->execute([$debt_id]);
        $payments = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($payments as $p) {
            $pdo->prepare("UPDATE accounts SET balance = balance + ? WHERE id = ?")->execute([$p['amount'], $p['account_id']]);
            $pdo->prepare("DELETE FROM transactions WHERE reference_id = ? AND kind = 'debt_payment' AND user_id = ? LIMIT 1")
                ->execute([$p['id'], $uid]);
        }
        $pdo->prepare("DELETE FROM debts WHERE id = ? AND user_id = ?")->execute([$debt_id, $uid]);   // cascada a pagos y cargos
        $pdo->commit();
        return count($payments);
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

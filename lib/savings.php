<?php
// lib/savings.php — Metas de ahorro: abonos (opcionalmente descontados de una cuenta) y su reversión.
// Cada función abre y cierra su propia transacción de BD.

function goal_lock(PDO $pdo, int $uid, int $goal_id): array
{
    $st = $pdo->prepare("SELECT * FROM savings_goals WHERE id = ? AND user_id = ? FOR UPDATE");
    $st->execute([$goal_id, $uid]);
    $g = $st->fetch(PDO::FETCH_ASSOC);
    if (!$g) throw new ApiException('Meta no encontrada.');
    return $g;
}

function goal_validate_fields(string $name, float $target, string $deadline): void
{
    if ($name === '' || mb_strlen($name) > 150) throw new ApiException('El nombre de la meta es obligatorio (máx. 150 caracteres).');
    if ($target <= 0)                            throw new ApiException('El monto objetivo debe ser mayor a 0.');
    if (!valid_date($deadline))                  throw new ApiException('La fecha límite no es válida (YYYY-MM-DD).');
}

function goal_create(PDO $pdo, int $uid, string $name, float $target, string $deadline): int
{
    goal_validate_fields($name, $target, $deadline);
    $pdo->prepare("INSERT INTO savings_goals (user_id, name, target_amount, deadline) VALUES (?,?,?,?)")
        ->execute([$uid, $name, $target, $deadline]);
    return (int) $pdo->lastInsertId();
}

function goal_update(PDO $pdo, int $uid, int $goal_id, string $name, float $target, string $deadline): void
{
    goal_validate_fields($name, $target, $deadline);
    $pdo->beginTransaction();
    try {
        $g = goal_lock($pdo, $uid, $goal_id);
        $done = (float) $g['current_amount'] >= $target ? 1 : 0;
        $pdo->prepare("UPDATE savings_goals SET name = ?, target_amount = ?, deadline = ?, is_completed = ? WHERE id = ?")
            ->execute([$name, $target, $deadline, $done, $goal_id]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Registra un abono. Con $account_id descuenta el dinero de esa cuenta (en RD$, no tarjeta). @return int id del abono */
function goal_contribute(PDO $pdo, int $uid, int $goal_id, float $amount, string $date, string $notes = '', ?int $account_id = null): int
{
    if ($amount <= 0)        throw new ApiException('El monto debe ser mayor a 0.');
    if (!valid_date($date))  throw new ApiException('La fecha del abono no es válida (YYYY-MM-DD).');
    if (mb_strlen($notes) > 255) throw new ApiException('La nota es demasiado larga (máx. 255).');

    $pdo->beginTransaction();
    try {
        $g = goal_lock($pdo, $uid, $goal_id);
        if ((int) $g['is_completed'] === 1) throw new ApiException('No se pueden agregar abonos a una meta ya completada.');

        if ($account_id) {
            $acc = tx_account($pdo, $account_id, $uid, true);
            tx_assert_plain_account($acc);
            if ($acc['currency_code'] !== 'DOP') throw new ApiException('Las metas son en RD$: elige una cuenta en pesos.');
            if ((float) $acc['balance'] < $amount) throw new ApiException("Saldo insuficiente en '{$acc['name']}'.");
        }

        $pdo->prepare("INSERT INTO savings_contributions (goal_id, user_id, account_id, amount, contribution_date, notes) VALUES (?,?,?,?,?,?)")
            ->execute([$goal_id, $uid, $account_id ?: null, $amount, $date, $notes]);
        $cid = (int) $pdo->lastInsertId();

        if ($account_id) {
            $pdo->prepare("INSERT INTO transactions
                    (user_id, account_id, category_id, type, kind, excluded_from_reports, amount,
                     original_amount, original_currency, converted_amount_dop, date, description, reference_id)
                VALUES (?, ?, NULL, 'expense', 'goal_contribution', 1, ?, ?, 'DOP', ?, ?, ?, ?)")
                ->execute([$uid, $account_id, $amount, $amount, $amount, $date, 'Abono a meta: ' . $g['name'], $cid]);
            $pdo->prepare("UPDATE accounts SET balance = balance - ? WHERE id = ?")->execute([$amount, $account_id]);
        }

        // Se calcula en PHP: en un UPDATE de MariaDB las columnas se evalúan en orden y la segunda vería ya el valor nuevo.
        $new = round((float) $g['current_amount'] + $amount, 2);
        $pdo->prepare("UPDATE savings_goals SET current_amount = ?, is_completed = ? WHERE id = ?")
            ->execute([$new, $new >= (float) $g['target_amount'] ? 1 : 0, $goal_id]);
        $pdo->commit();
        return $cid;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Deshace un abono: devuelve el dinero a la cuenta (si lo había descontado) y resta de la meta. */
function goal_delete_contribution(PDO $pdo, int $uid, int $contribution_id): int
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM savings_contributions WHERE id = ? AND user_id = ? FOR UPDATE");
        $st->execute([$contribution_id, $uid]);
        $c = $st->fetch(PDO::FETCH_ASSOC);
        if (!$c) throw new ApiException('Abono no encontrado.');
        $goal_id = (int) $c['goal_id'];
        $g = goal_lock($pdo, $uid, $goal_id);
        $amount = (float) $c['amount'];

        if ($c['account_id']) {
            $tx = $pdo->prepare("SELECT id FROM transactions WHERE user_id = ? AND kind = 'goal_contribution' AND reference_id = ? FOR UPDATE");
            $tx->execute([$uid, $contribution_id]);
            if ($tx->fetchColumn() !== false) {          // si el movimiento ya no existe, no se acredita dos veces
                $pdo->prepare("DELETE FROM transactions WHERE user_id = ? AND kind = 'goal_contribution' AND reference_id = ?")
                    ->execute([$uid, $contribution_id]);
                $pdo->prepare("UPDATE accounts SET balance = balance + ? WHERE id = ? AND user_id = ?")
                    ->execute([$amount, $c['account_id'], $uid]);
            }
        }
        $pdo->prepare("DELETE FROM savings_contributions WHERE id = ?")->execute([$contribution_id]);
        $new = max(0.0, round((float) $g['current_amount'] - $amount, 2));
        $pdo->prepare("UPDATE savings_goals SET current_amount = ?, is_completed = ? WHERE id = ?")
            ->execute([$new, $new >= (float) $g['target_amount'] ? 1 : 0, $goal_id]);
        $pdo->commit();
        return $goal_id;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

<?php
// lib/accounts.php — Cuentas (efectivo/banco/billetera): crear, editar, eliminar.

const ACCOUNT_TYPES = ['cash', 'bank', 'wallet'];

function account_check_currency(PDO $pdo, string $code): void
{
    if ($code === '') throw new ApiException('Debes seleccionar una moneda.');
    $st = $pdo->prepare("SELECT 1 FROM currencies WHERE code = ?");
    $st->execute([$code]);
    if (!$st->fetchColumn()) throw new ApiException("La moneda '{$code}' no existe.");
}

function account_with_symbol(PDO $pdo, int $id): array
{
    $st = $pdo->prepare("SELECT a.*, c.symbol, c.name AS currency_name FROM accounts a
                         JOIN currencies c ON a.currency_code = c.code WHERE a.id = ?");
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC);
}

function account_create(PDO $pdo, int $uid, string $name, string $type, string $currency, float $initial): array
{
    if ($name === '' || mb_strlen($name) > 100) throw new ApiException('El nombre de la cuenta es obligatorio (máx. 100 caracteres).');
    if (!in_list($type, ACCOUNT_TYPES))          throw new ApiException('Tipo de cuenta inválido.');
    if ($initial < 0)                            throw new ApiException('El saldo inicial no puede ser negativo.');
    account_check_currency($pdo, $currency);

    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO accounts (user_id, name, type, currency_code, balance) VALUES (?,?,?,?,?)")
            ->execute([$uid, $name, $type, $currency, $initial]);
        $id = (int) $pdo->lastInsertId();
        if ($initial > 0) {   // el saldo inicial queda como movimiento auditable, fuera de reportes
            $pdo->prepare("INSERT INTO transactions (user_id, account_id, category_id, type, kind, excluded_from_reports,
                    amount, original_amount, original_currency, converted_amount_dop, date, description)
                VALUES (?, ?, NULL, 'income', 'opening_balance', 1, ?, ?, ?, ?, ?, 'Saldo inicial')")
                ->execute([$uid, $id, $initial, $initial, $currency, $currency === 'DOP' ? $initial : null, date('Y-m-d')]);
        }
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return account_with_symbol($pdo, $id);
}

function account_update(PDO $pdo, int $uid, int $id, string $name, string $type, string $currency): array
{
    if ($id <= 0)                                throw new ApiException('ID de cuenta inválido.');
    if ($name === '' || mb_strlen($name) > 100) throw new ApiException('El nombre es obligatorio (máx. 100 caracteres).');
    if (!in_list($type, ACCOUNT_TYPES))          throw new ApiException('Tipo inválido.');
    account_check_currency($pdo, $currency);

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id, currency_code, type FROM accounts WHERE id = ? AND user_id = ? FOR UPDATE");
        $st->execute([$id, $uid]);
        $cur = $st->fetch(PDO::FETCH_ASSOC);
        if (!$cur || !in_list($cur['type'], ACCOUNT_TYPES)) throw new ApiException('Cuenta no encontrada o sin permiso.');

        // Cambiar la moneda reinterpretaría saldo e historial: sólo si la cuenta no tiene movimientos
        if ($cur['currency_code'] !== $currency) {
            $mv = $pdo->prepare("SELECT 1 FROM transactions WHERE account_id = ? OR transfer_to_account = ? LIMIT 1");
            $mv->execute([$id, $id]);
            if ($mv->fetchColumn()) throw new ApiException('No se puede cambiar la moneda de una cuenta con movimientos. Crea una cuenta nueva.');
            $dp = $pdo->prepare("SELECT 1 FROM debt_payments WHERE account_id = ? LIMIT 1");
            $dp->execute([$id]);
            if ($dp->fetchColumn()) throw new ApiException('No se puede cambiar la moneda de una cuenta con pagos de deuda.');
        }
        $pdo->prepare("UPDATE accounts SET name = ?, type = ?, currency_code = ? WHERE id = ? AND user_id = ?")
            ->execute([$name, $type, $currency, $id, $uid]);
        $pdo->commit();
        return account_with_symbol($pdo, $id);
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** @return string nombre de la cuenta eliminada */
function account_delete(PDO $pdo, int $uid, int $id): string
{
    if ($id <= 0) throw new ApiException('ID de cuenta inválido.');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT name, balance, type FROM accounts WHERE id = ? AND user_id = ? FOR UPDATE");
        $st->execute([$id, $uid]);
        $a = $st->fetch(PDO::FETCH_ASSOC);
        if (!$a || !in_list($a['type'], ACCOUNT_TYPES)) throw new ApiException('Cuenta no encontrada o sin permiso.');
        if (abs((float) $a['balance']) >= 0.005) {
            throw new ApiException("La cuenta '{$a['name']}' tiene saldo. Transfiérelo o ajústalo a 0 antes de eliminarla.");
        }
        $dp = $pdo->prepare("SELECT 1 FROM debt_payments WHERE account_id = ? LIMIT 1");
        $dp->execute([$id]);
        if ($dp->fetchColumn()) throw new ApiException('La cuenta tiene pagos de deuda registrados y no se puede eliminar.');

        $pdo->prepare("DELETE FROM accounts WHERE id = ? AND user_id = ?")->execute([$id, $uid]);
        $pdo->commit();
        return $a['name'];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

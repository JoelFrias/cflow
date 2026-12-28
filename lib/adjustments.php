<?php
// lib/adjustments.php — Ajustes de saldos: corrigen el saldo de una cuenta o la deuda de una tarjeta
// para que coincida con la realidad, SIN contar como ingreso/gasto.
//
// Un ajuste es una transacción normal (ingreso/gasto) con la categoría de sistema "Ajuste a favor" /
// "Ajuste en contra" y excluded_from_reports = 1. Así el saldo queda auditable (saldo = suma de movimientos)
// pero no entra en Inicio, reportes, presupuestos ni en la tendencia de balance.
// No requiere cambios de esquema (no usa un `kind` nuevo).

const ADJUST_CATEGORIES = ['income' => 'Ajuste a favor', 'expense' => 'Ajuste en contra'];

/** @return int[] ids de las categorías de sistema usadas por los ajustes */
function adjust_category_ids(PDO $pdo): array
{
    $st = $pdo->prepare("SELECT id FROM categories WHERE is_global = 1 AND is_adjustment = 1 AND name IN (?, ?)");
    $st->execute(array_values(ADJUST_CATEGORIES));
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Categoría de sistema para un ajuste ('income' = a favor, 'expense' = en contra). Se crea si faltara. */
function adjust_category(PDO $pdo, string $type): int
{
    $name = ADJUST_CATEGORIES[$type];
    $st = $pdo->prepare("SELECT id FROM categories WHERE is_global = 1 AND is_adjustment = 1 AND type = ? AND name = ? LIMIT 1");
    $st->execute([$type, $name]);
    $id = $st->fetchColumn();
    if ($id) return (int) $id;
    $pdo->prepare("INSERT INTO categories (user_id, name, type, is_global, is_adjustment, is_active) VALUES (NULL, ?, ?, 1, 1, 1)")
        ->execute([$name, $type]);
    return (int) $pdo->lastInsertId();
}

/** Fragmento SQL (para un WHERE ... AND <fragmento>) que deja fuera los ajustes de saldo. */
function adjust_sql_exclude(string $alias = 't'): string
{
    return "NOT ({$alias}.excluded_from_reports = 1 AND {$alias}.kind = 'normal' AND COALESCE({$alias}.category_id, 0) IN
              (SELECT id FROM categories WHERE is_global = 1 AND is_adjustment = 1 AND name IN ('Ajuste a favor', 'Ajuste en contra')))";
}

/** ¿Esta fila de transactions (SELECT t.*) es un ajuste de saldo? */
function adjust_is_adjustment(PDO $pdo, array $t): bool
{
    return (int) ($t['excluded_from_reports'] ?? 0) === 1
        && ($t['kind'] ?? 'normal') === 'normal'
        && in_array((int) ($t['category_id'] ?? 0), adjust_category_ids($pdo), true);
}

/** Los ajustes sólo se crean/revierten desde "Ajustes de saldos". */
function adjust_assert_not_adjustment(PDO $pdo, array $t, string $verb): void
{
    if (adjust_is_adjustment($pdo, $t)) {
        throw new ApiException("Un ajuste de saldo no se puede {$verb} desde aquí: hazlo en «Ajustes de saldos».");
    }
}

function adjust_read(string $date, string $note): array
{
    if (!valid_date($date)) throw new ApiException('La fecha no es válida (YYYY-MM-DD).');
    $note = mb_substr(trim($note), 0, 200);
    return [$date, $note !== '' ? $note : 'Ajuste de saldo'];
}

function adjust_insert(PDO $pdo, int $uid, int $account_id, string $type, float $amount, string $currency, string $date, string $desc, bool $is_card): int
{
    $pdo->prepare("INSERT INTO transactions
            (user_id, account_id, category_id, type, kind, excluded_from_reports, amount, original_amount,
             original_currency, card_currency, converted_amount_dop, date, description)
        VALUES (?, ?, ?, ?, 'normal', 1, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$uid, $account_id, adjust_category($pdo, $type), $type, $amount, $amount,
                   $currency, $is_card ? $currency : null, $currency === 'DOP' ? $amount : null, $date, $desc]);
    return (int) $pdo->lastInsertId();
}

/**
 * Deja la cuenta con $new_balance. La diferencia se registra como ajuste (a favor / en contra).
 * @return array{id:int, delta:float, balance:float, currency:string}
 */
function adjust_account(PDO $pdo, int $uid, int $account_id, mixed $new_balance, string $date, string $note = ''): array
{
    if (input_blank($new_balance)) throw new ApiException('Indica el nuevo saldo (puede ser 0).');   // vacío ≠ 0: no dejar la cuenta en cero por un campo en blanco
    $new = round(money_in($new_balance), 2);
    if ($new < 0) throw new ApiException('El saldo no puede ser negativo.');
    [$date, $desc] = adjust_read($date, $note);

    $pdo->beginTransaction();
    try {
        $a = tx_account($pdo, $account_id, $uid, true);
        tx_assert_plain_account($a);
        $delta = round($new - (float) $a['balance'], 2);
        if (abs($delta) < 0.005) throw new ApiException('El saldo indicado es igual al actual: no hay nada que ajustar.');

        $id = adjust_insert($pdo, $uid, $account_id, $delta > 0 ? 'income' : 'expense', abs($delta), $a['currency_code'], $date, $desc, false);
        $pdo->prepare("UPDATE accounts SET balance = ? WHERE id = ? AND user_id = ?")->execute([$new, $account_id, $uid]);
        $pdo->commit();
        return ['id' => $id, 'delta' => $delta, 'balance' => $new, 'currency' => $a['currency_code']];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/**
 * Deja la deuda de la tarjeta (en USD o DOP) en $new_debt. Subir la deuda = ajuste en contra; bajarla = a favor.
 * No aplica el aviso de límite: es una corrección, no una compra.
 * @return array{id:int, delta:float, balance:float, currency:string}
 */
function adjust_card(PDO $pdo, int $uid, int $card_id, string $currency, mixed $new_debt, string $date, string $note = ''): array
{
    if (!in_list($currency, ['USD', 'DOP'])) throw new ApiException('Moneda inválida.');
    if (input_blank($new_debt)) throw new ApiException('Indica la nueva deuda (puede ser 0).');
    $new = round(money_in($new_debt), 2);
    if ($new < 0) throw new ApiException('La deuda no puede ser negativa.');
    [$date, $desc] = adjust_read($date, $note);

    $pdo->beginTransaction();
    try {
        $c   = card_lock($pdo, $uid, $card_id);
        $col = $currency === 'USD' ? 'balance_usd' : 'balance_dop';
        $delta = round($new - (float) $c[$col], 2);
        if (abs($delta) < 0.005) throw new ApiException('La deuda indicada es igual a la actual: no hay nada que ajustar.');

        $id = adjust_insert($pdo, $uid, $card_id, $delta > 0 ? 'expense' : 'income', abs($delta), $currency, $date, $desc, true);
        $pdo->prepare("UPDATE accounts SET {$col} = ? WHERE id = ? AND user_id = ?")->execute([$new, $card_id, $uid]);
        $pdo->commit();
        return ['id' => $id, 'delta' => $delta, 'balance' => $new, 'currency' => $currency];
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Historial de ajustes (más recientes primero), de cuentas y tarjetas. */
function adjust_list(PDO $pdo, int $uid, int $limit = 40): array
{
    $ids = adjust_category_ids($pdo);
    if (!$ids) return [];
    $in = implode(',', $ids);
    $st = $pdo->prepare("
        SELECT t.id, t.date, t.type, t.amount, t.original_currency AS currency, t.description,
               a.id AS account_id, a.name AS account_name, a.type AS account_type
        FROM   transactions t
        JOIN   accounts a ON a.id = t.account_id
        WHERE  t.user_id = ? AND t.excluded_from_reports = 1 AND t.kind = 'normal' AND t.category_id IN ({$in})
        ORDER  BY t.date DESC, t.id DESC
        LIMIT  " . max(1, min(200, $limit)));
    $st->execute([$uid]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['is_card'] = in_array($r['account_type'], CARD_TYPES, true);
        // Efecto sobre el saldo: en cuentas, ingreso = sube; en tarjetas (deuda), gasto = sube la deuda.
        $r['delta'] = ($r['type'] === 'income' ? 1 : -1) * (float) $r['amount'];
        if ($r['is_card']) $r['delta'] = -$r['delta'];
    }
    return $rows;
}

/** Revierte un ajuste: devuelve el saldo/deuda a lo que era antes y borra el movimiento. */
function adjust_revert(PDO $pdo, int $uid, int $tx_id): void
{
    if ($tx_id <= 0) throw new ApiException('ID de ajuste inválido.');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM transactions WHERE id = ? AND user_id = ? LIMIT 1 FOR UPDATE");
        $st->execute([$tx_id, $uid]);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        if (!$t || !adjust_is_adjustment($pdo, $t)) throw new ApiException('Ajuste no encontrado.');

        $acc = tx_account($pdo, (int) $t['account_id'], $uid, true);
        if (in_array($acc['type'], CARD_TYPES, true)) {
            $col   = ($t['original_currency'] ?? 'DOP') === 'USD' ? 'balance_usd' : 'balance_dop';
            $delta = $t['type'] === 'expense' ? -(float) $t['amount'] : (float) $t['amount'];   // al revés de lo que hizo
            $new   = round((float) $acc[$col] + $delta, 2);
            if ($new < 0) throw new ApiException('No se puede revertir: ya pagaste parte de esa deuda.');
            $pdo->prepare("UPDATE accounts SET {$col} = ? WHERE id = ? AND user_id = ?")->execute([$new, $acc['id'], $uid]);
        } else {
            tx_apply($pdo, tx_deltas($pdo, $t), $uid, -1);
            tx_assert_no_negative($pdo, [(int) $acc['id']], $uid, 'revertir este ajuste');
        }
        $pdo->prepare("DELETE FROM transactions WHERE id = ? AND user_id = ?")->execute([$tx_id, $uid]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

<?php
// lib/transactions.php — Reglas de negocio de transacciones normales (ingreso / gasto / transferencia).
// Cada transacción guarda lo necesario para revertirse exactamente:
//   amount      = monto en la moneda de la cuenta origen
//   dest_amount = monto acreditado a la cuenta destino (sólo transferencias)

require_once __DIR__ . '/adjustments.php';
require_once __DIR__ . '/taxes.php';

const CARD_TYPES = ['debit_card', 'credit_card'];

/** Cuenta del usuario. Falla si no existe. */
function tx_account(PDO $pdo, int $id, int $user_id, bool $lock = false): array
{
    $st = $pdo->prepare("SELECT a.* FROM accounts a
                         WHERE a.id = ? AND a.user_id = ? LIMIT 1" . ($lock ? ' FOR UPDATE' : ''));
    $st->execute([$id, $user_id]);
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a) throw new ApiException('Cuenta no encontrada o sin permiso para usarla.');
    return $a;
}

/** Bloquea cuentas en orden de id (evita deadlocks). Ignora ids vacíos. */
function tx_lock_accounts(PDO $pdo, array $ids, int $user_id): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    sort($ids);
    foreach ($ids as $id) tx_account($pdo, $id, $user_id, true);
}

/**
 * Calcula los montos de una transacción nueva (sin escribir nada). Sin tasas de cambio:
 *  - cuenta en DOP: el monto ya es el equivalente en RD$.
 *  - cuenta en otra moneda: $equivalent es el equivalente en RD$ que indica el usuario.
 *  - transferencia entre monedas distintas: $equivalent es lo que recibe la cuenta destino.
 * @return array{dest_amount:?float, amount_dop:?float}
 */
function tx_compute(array $src, string $type, float $amount, ?array $dest, ?float $equivalent): array
{
    $cur = $src['currency_code'];

    if ($type === 'transfer') {
        $dcur = $dest['currency_code'];
        if ($dcur === $cur) {
            return ['dest_amount' => $amount, 'amount_dop' => $cur === 'DOP' ? $amount : null];
        }
        if ($equivalent === null || $equivalent <= 0) {
            throw new ApiException("Indica cuánto recibe la cuenta destino (en {$dcur}).");
        }
        return ['dest_amount' => $equivalent,
                'amount_dop'  => $cur === 'DOP' ? $amount : ($dcur === 'DOP' ? $equivalent : null)];
    }

    if ($cur === 'DOP') return ['dest_amount' => null, 'amount_dop' => $amount];

    if ($equivalent === null || $equivalent <= 0) {
        throw new ApiException("Indica el equivalente en RD$ del monto en {$cur}.");
    }
    return ['dest_amount' => null, 'amount_dop' => $equivalent];
}

/** Efecto en saldos de una transacción ya guardada: [account_id => delta]. */
function tx_deltas(PDO $pdo, array $t): array
{
    $amount = (float) $t['amount'];
    switch ($t['type']) {
        case 'income':  return [(int) $t['account_id'] => $amount];
        case 'expense': return [(int) $t['account_id'] => -$amount];
        case 'transfer':
            if (!$t['transfer_to_account']) return [];
            $dest = $t['dest_amount'] ?? $amount;   // misma moneda: igual al monto de origen
            return [(int) $t['account_id'] => -$amount, (int) $t['transfer_to_account'] => (float) $dest];
    }
    return [];
}

/** Aplica (+1) o revierte (-1) los deltas sobre los saldos. */
function tx_apply(PDO $pdo, array $deltas, int $user_id, int $sign = 1): void
{
    ksort($deltas);
    $st = $pdo->prepare("UPDATE accounts SET balance = balance + ? WHERE id = ? AND user_id = ?");
    foreach ($deltas as $account_id => $d) {
        $st->execute([round($sign * $d, 2), $account_id, $user_id]);
    }
}

/** Falla si alguna cuenta (no tarjeta) quedó con saldo negativo tras los cambios. */
function tx_assert_no_negative(PDO $pdo, array $account_ids, int $user_id, string $what): void
{
    foreach (array_unique($account_ids) as $id) {
        $a = tx_account($pdo, (int) $id, $user_id);
        if ((float) $a['balance'] < 0) {
            throw new ApiException("No se puede {$what}: dejaría un saldo negativo en '{$a['name']}'.");
        }
    }
}

/** Valida cuentas origen/destino: no tarjetas (tienen su propio módulo). */
function tx_assert_plain_account(array $a): void
{
    if (in_array($a['type'], CARD_TYPES, true)) {
        throw new ApiException('Las tarjetas se gestionan desde el módulo de tarjetas.');
    }
}


// ═════════════════════════════════════════════════════════════════════════════
// Servicios: cada función abre y cierra su propia transacción de BD.
// ═════════════════════════════════════════════════════════════════════════════
const TX_EDIT_WINDOW_HOURS  = 24;
const TX_DELETE_WINDOW_DAYS = 3;

/** Pagos de deuda/tarjeta sólo se tocan desde su módulo. */
function tx_assert_editable_kind(array $t, string $verb): void
{
    if (($t['kind'] ?? 'normal') === 'opening_balance') throw new ApiException("El saldo inicial no se puede {$verb}: usa una transacción de ajuste.");
    if (($t['kind'] ?? 'normal') === 'debt_payment') throw new ApiException("Para {$verb} un pago de deuda hazlo desde el módulo de deudas.");
    if (($t['kind'] ?? 'normal') === 'goal_contribution') throw new ApiException("Para {$verb} un abono a meta hazlo desde el módulo de metas.");
    if (($t['kind'] ?? 'normal') === 'card_payment') throw new ApiException("Para {$verb} un pago de tarjeta hazlo desde el módulo de tarjetas.");
}

/**
 * Crea una transacción. $in ya validado por tx_read_input(). Con $in['add_tax'] registra además, como gasto
 * aparte en la cuenta origen, el impuesto de la DGII: o se guardan las dos o ninguna.
 * @return array{id:int, original_currency:string, tax:float}
 */
function tx_create(PDO $pdo, int $user_id, array $in): array
{
    $pdo->beginTransaction();
    try {
        tx_lock_accounts($pdo, [$in['account_id'], $in['transfer_to']], $user_id);
        $src  = tx_account($pdo, $in['account_id'], $user_id);
        tx_assert_plain_account($src);
        $dest = null;
        if ($in['type'] === 'transfer') {
            $dest = tx_account($pdo, $in['transfer_to'], $user_id);
            tx_assert_plain_account($dest);
        }

        $c = tx_compute($src, $in['type'], $in['amount'], $dest, $in['equivalent']);

        $tax = !empty($in['add_tax']) ? tax_amount($in['amount']) : 0.0;
        if (in_array($in['type'], ['expense', 'transfer'], true) && (float) $src['balance'] < round($in['amount'] + $tax, 2)) {
            throw new ApiException($tax > 0 ? 'Saldo insuficiente en la cuenta de origen para el monto más el impuesto.'
                                            : 'Saldo insuficiente en la cuenta de origen.');
        }

        $pdo->prepare("
            INSERT INTO transactions
                (user_id, account_id, category_id, type, amount,
                 original_amount, original_currency, converted_amount_dop,
                 dest_amount,
                 date, description, transfer_to_account)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $user_id, $in['account_id'], $in['category_id'], $in['type'], $in['amount'],
            $in['amount'], $src['currency_code'], $c['amount_dop'],
            $c['dest_amount'],
            $in['date'], $in['description'], $in['type'] === 'transfer' ? $in['transfer_to'] : null,
        ]);
        $id = (int) $pdo->lastInsertId();

        tx_apply($pdo, tx_deltas($pdo, [
            'type' => $in['type'], 'amount' => $in['amount'], 'account_id' => $in['account_id'],
            'transfer_to_account' => $in['transfer_to'], 'dest_amount' => $c['dest_amount'],
        ]), $user_id);

        if ($tax > 0) tx_insert_tax($pdo, $user_id, $in, $tax, $src['currency_code'], $c['amount_dop']);

        $pdo->commit();
        return ['id' => $id, 'original_currency' => $src['currency_code'], 'tax' => $tax];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** El gasto del impuesto de una transacción recién creada (dentro de su misma transacción de BD). */
function tx_insert_tax(PDO $pdo, int $user_id, array $in, float $tax, string $currency, ?float $amount_dop): void
{
    $desc = 'Impuesto ' . number_format(TAX_TRANSFER_RATE * 100, 2) . ' % DGII'
          . ($in['description'] !== '' ? ' · ' . $in['description'] : '');
    $pdo->prepare("
        INSERT INTO transactions
            (user_id, account_id, category_id, type, amount,
             original_amount, original_currency, converted_amount_dop, date, description)
        VALUES (?, ?, ?, 'expense', ?, ?, ?, ?, ?, ?)
    ")->execute([
        $user_id, $in['account_id'], tax_category($pdo), $tax,
        $tax, $currency, $amount_dop === null ? null : tax_amount($amount_dop),
        $in['date'], mb_substr($desc, 0, 255),
    ]);
    tx_apply($pdo, [$in['account_id'] => -$tax], $user_id);
}

/** Edita una transacción: revierte lo guardado y aplica lo nuevo. */
function tx_update(PDO $pdo, int $user_id, int $id, array $in): array
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT t.*, a.type AS account_type FROM transactions t
                             LEFT JOIN accounts a ON t.account_id = a.id
                             WHERE t.id = ? AND t.user_id = ? LIMIT 1 FOR UPDATE");
        $st->execute([$id, $user_id]);
        $orig = $st->fetch(PDO::FETCH_ASSOC);
        if (!$orig) throw new ApiException('Transacción no encontrada o sin permiso para editarla.');

        adjust_assert_not_adjustment($pdo, $orig, 'editar');
        if (in_array($orig['account_type'], CARD_TYPES, true)) {
            throw new ApiException('Las transacciones de tarjetas deben editarse desde el módulo de tarjetas.');
        }
        tx_assert_editable_kind($orig, 'editar');

        $created = new DateTime($orig['created_at'] ?? ($orig['date'] . ' 00:00:00'));
        if ((time() - $created->getTimestamp()) > TX_EDIT_WINDOW_HOURS * 3600) {
            throw new ApiException('No se pueden editar transacciones con más de ' . TX_EDIT_WINDOW_HOURS . ' horas de antigüedad.');
        }

        tx_lock_accounts($pdo, [$orig['account_id'], $orig['transfer_to_account'], $in['account_id'], $in['transfer_to']], $user_id);

        $oldDeltas = tx_deltas($pdo, $orig);
        tx_apply($pdo, $oldDeltas, $user_id, -1);

        $src = tx_account($pdo, $in['account_id'], $user_id);
        tx_assert_plain_account($src);
        $dest = null;
        if ($in['type'] === 'transfer') {
            $dest = tx_account($pdo, $in['transfer_to'], $user_id);
            tx_assert_plain_account($dest);
        }
        $c = tx_compute($src, $in['type'], $in['amount'], $dest, $in['equivalent']);

        if (in_array($in['type'], ['expense', 'transfer'], true) && (float) $src['balance'] < $in['amount']) {
            throw new ApiException('Saldo insuficiente en la cuenta de origen.');
        }

        $pdo->prepare("
            UPDATE transactions SET
                account_id = ?, category_id = ?, type = ?, amount = ?,
                original_amount = ?, original_currency = ?, converted_amount_dop = ?,
                dest_amount = ?,
                date = ?, description = ?, transfer_to_account = ?
            WHERE id = ? AND user_id = ?
        ")->execute([
            $in['account_id'], $in['category_id'], $in['type'], $in['amount'],
            $in['amount'], $src['currency_code'], $c['amount_dop'],
            $c['dest_amount'],
            $in['date'], $in['description'], $in['type'] === 'transfer' ? $in['transfer_to'] : null,
            $id, $user_id,
        ]);

        $newDeltas = tx_deltas($pdo, [
            'type' => $in['type'], 'amount' => $in['amount'], 'account_id' => $in['account_id'],
            'transfer_to_account' => $in['transfer_to'], 'dest_amount' => $c['dest_amount'],
        ]);
        tx_apply($pdo, $newDeltas, $user_id);
        tx_assert_no_negative($pdo, array_merge(array_keys($oldDeltas), array_keys($newDeltas)), $user_id, 'editar esta transacción');

        $pdo->commit();
        return ['original_currency' => $src['currency_code']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Elimina una transacción y revierte sus saldos con los montos guardados. */
function tx_delete(PDO $pdo, int $user_id, int $id): void
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT t.*, a.type AS account_type FROM transactions t
                             LEFT JOIN accounts a ON t.account_id = a.id
                             WHERE t.id = ? AND t.user_id = ? LIMIT 1 FOR UPDATE");
        $st->execute([$id, $user_id]);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        if (!$t) throw new ApiException('Transacción no encontrada o sin permiso para eliminarla.');

        adjust_assert_not_adjustment($pdo, $t, 'eliminar');
        if (in_array($t['account_type'], CARD_TYPES, true)) {
            throw new ApiException('Para eliminar transacciones de tarjetas debe hacerlo desde el módulo de tarjetas.', ['is_card' => true]);
        }
        tx_assert_editable_kind($t, 'eliminar');

        $days = (int) (new DateTime('today'))->diff(new DateTime($t['date']))->days;
        if ($days > TX_DELETE_WINDOW_DAYS) {
            throw new ApiException('No se pueden eliminar transacciones con más de ' . TX_DELETE_WINDOW_DAYS . ' días de antigüedad.', ['is_old' => true]);
        }

        tx_lock_accounts($pdo, [$t['account_id'], $t['transfer_to_account']], $user_id);
        $deltas = tx_deltas($pdo, $t);
        tx_apply($pdo, $deltas, $user_id, -1);
        tx_assert_no_negative($pdo, array_keys($deltas), $user_id, 'eliminar esta transacción');

        $pdo->prepare("DELETE FROM transactions WHERE id = ? AND user_id = ?")->execute([$id, $user_id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Valida y normaliza la entrada común de crear/editar. */
function tx_read_input(PDO $pdo, int $user_id, array $post, bool $fromRule = false): array
{
    $in = [
        'account_id'       => (int) ($post['account_id'] ?? 0),
        'category_id'      => !empty($post['category_id']) ? (int) $post['category_id'] : null,
        'type'             => trim($post['type'] ?? ''),
        'amount'           => money_in($post['amount'] ?? 0),
        'date'             => trim($post['date'] ?? ''),
        'description'      => mb_substr(trim($post['description'] ?? ''), 0, 255),
        'transfer_to'      => !empty($post['transfer_to']) ? (int) $post['transfer_to'] : null,
        'equivalent'       => (isset($post['equivalent_amount']) && trim((string) $post['equivalent_amount']) !== '') ? money_in($post['equivalent_amount']) : null,
        'add_tax'          => ($post['add_tax'] ?? '') === '1',
    ];
    if ($in['account_id'] <= 0)                          throw new ApiException('Cuenta de origen no válida.');
    if ($in['amount'] <= 0)                              throw new ApiException('El monto debe ser mayor a 0.');
    if (!in_list($in['type'], ['income', 'expense', 'transfer'])) throw new ApiException('Tipo de transacción inválido.');
    if ($in['date'] === '' || !valid_date($in['date']))  throw new ApiException('La fecha no es válida (YYYY-MM-DD).');
    if ($in['type'] === 'transfer') {
        if (!$in['transfer_to'])                         throw new ApiException('Debes indicar la cuenta destino para la transferencia.');
        if ($in['transfer_to'] === $in['account_id'])    throw new ApiException('La cuenta origen y destino no pueden ser la misma.');
        $in['category_id'] = null;
    } else {
        $in['transfer_to'] = null;
        if ($in['type'] === 'income') $in['add_tax'] = false;
        if (!$in['category_id'])                         throw new ApiException('La categoría es obligatoria para ingresos y gastos.');
    }
    if (!category_usable($pdo, $in['category_id'], $user_id, $fromRule)) throw new ApiException('Categoría no válida.');
    return $in;
}


// ── Listado y datos de formulario (movidos desde ajax/transactions.php, E5) ──────────────────────

const TX_TYPES = ['income', 'expense', 'transfer'];

/**
 * Listado paginado con filtros. $q es el query string (normalmente $_GET):
 * filter_account, filter_category, filter_type, filter_min_amount, filter_max_amount (en RD$),
 * filter_date_from, filter_date_to, filter_search (descripción, cuenta o categoría), limit (10|25|50|100), page.
 * @return array{transactions:array,total_records:int,total_pages:int,page:int,limit:int}
 */
function tx_list(PDO $pdo, int $user_id, array $q): array
{
    $filter_account    = !empty($q['filter_account'])   ? (int)   $q['filter_account']   : null;
    $filter_category   = !empty($q['filter_category'])  ? (int)   $q['filter_category']  : null;
    $filter_type       = !empty($q['filter_type'])      ? trim($q['filter_type'])         : null;
    $filter_min_amount = (isset($q['filter_min_amount']) && $q['filter_min_amount'] !== '')
                            ? (float) $q['filter_min_amount'] : null;
    $filter_max_amount = (isset($q['filter_max_amount']) && $q['filter_max_amount'] !== '')
                            ? (float) $q['filter_max_amount'] : null;
    $filter_date_from  = !empty($q['filter_date_from']) ? trim($q['filter_date_from'])    : null;
    $filter_date_to    = !empty($q['filter_date_to'])   ? trim($q['filter_date_to'])      : null;
    $filter_search     = !empty($q['filter_search'])    ? trim($q['filter_search'])       : null;

    // Validar fechas de filtro si se proporcionan
    if ($filter_date_from && !valid_date($filter_date_from)) {
        throw new ApiException('El formato de fecha de inicio no es válido (YYYY-MM-DD).');
    }
    if ($filter_date_to && !valid_date($filter_date_to)) {
        throw new ApiException('El formato de fecha de fin no es válido (YYYY-MM-DD).');
    }
    if ($filter_date_from && $filter_date_to && $filter_date_from > $filter_date_to) {
        throw new ApiException('La fecha de inicio no puede ser posterior a la fecha de fin.');
    }

    $allowed_limits = [10, 25, 50, 100];
    $req_limit = (int) ($q['limit'] ?? 10);
    $limit  = in_array($req_limit, $allowed_limits, true) ? $req_limit : 10;
    $page   = max(1, (int) ($q['page'] ?? 1));
    $offset = ($page - 1) * $limit;

    // Construir WHERE dinámico
    $where  = ['t.user_id = ?'];
    $params = [$user_id];

    if ($filter_account !== null) {
        $where[]  = 't.account_id = ?';
        $params[] = $filter_account;
    }
    if ($filter_category !== null) {
        $where[]  = 't.category_id = ?';
        $params[] = $filter_category;
    }
    if ($filter_type !== null && in_array($filter_type, TX_TYPES, true)) {
        $where[]  = 't.type = ?';
        $params[] = $filter_type;
    }
    if ($filter_min_amount !== null) {
        $where[]  = 't.converted_amount_dop >= ?';
        $params[] = $filter_min_amount;
    }
    if ($filter_max_amount !== null) {
        $where[]  = 't.converted_amount_dop <= ?';
        $params[] = $filter_max_amount;
    }
    if ($filter_date_from) {
        $where[]  = 't.date >= ?';
        $params[] = $filter_date_from;
    }
    if ($filter_date_to) {
        $where[]  = 't.date <= ?';
        $params[] = $filter_date_to;
    }
    if ($filter_search !== null && $filter_search !== '') {
        $where[]  = '(t.description LIKE ? OR a.name LIKE ? OR c.name LIKE ?)';
        $like     = '%' . $filter_search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $where_clause = implode(' AND ', $where);

    // Contar total de registros
    $count_stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM transactions t
        LEFT JOIN accounts a   ON t.account_id  = a.id
        LEFT JOIN categories c ON t.category_id = c.id
        WHERE {$where_clause}
    ");
    $count_stmt->execute($params);
    $total_records = (int) $count_stmt->fetchColumn();
    $total_pages   = $total_records > 0 ? (int) ceil($total_records / $limit) : 1;

    // Listar con paginación
    // ta = cuenta destino de transferencia
    $list_stmt = $pdo->prepare("
        SELECT t.*,
               a.name         AS account_name,
               a.type         AS account_type,
               a.currency_code,
               c.name         AS category_name,
               curr.symbol,
               ta.name        AS transfer_to_account_name
        FROM transactions t
        LEFT JOIN accounts   a    ON t.account_id          = a.id
        LEFT JOIN categories c    ON t.category_id         = c.id
        LEFT JOIN currencies curr ON t.original_currency   = curr.code
        LEFT JOIN accounts   ta   ON t.transfer_to_account = ta.id
        WHERE {$where_clause}
        ORDER BY t.date DESC, t.id DESC
        LIMIT ? OFFSET ?
    ");

    // Bind de parámetros de filtro
    $i = 1;
    foreach ($params as $p) {
        $list_stmt->bindValue($i++, $p, is_int($p) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $list_stmt->bindValue($i++, $limit,  PDO::PARAM_INT);
    $list_stmt->bindValue($i,   $offset, PDO::PARAM_INT);
    $list_stmt->execute();
    $transactions = $list_stmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'transactions'  => $transactions,
        'total_records' => $total_records,
        'total_pages'   => $total_pages,
        'page'          => $page,
        'limit'         => $limit,
    ];
}

/**
 * Datos para los modales de transacción: cuentas (sin tarjetas), categorías propias + del sistema
 * (incluye las de ajuste con su is_adjustment: la interfaz las filtra) y monedas.
 */
function tx_form_data(PDO $pdo, int $user_id): array
{
    tax_category($pdo);   // «Impuestos» aparece en las listas aunque nadie haya marcado aún la casilla

    $stmt_accounts = $pdo->prepare("
        SELECT a.*, c.symbol
        FROM accounts a
        JOIN currencies c ON a.currency_code = c.code
        WHERE a.user_id = ?
          AND a.type NOT IN ('debit_card', 'credit_card')
        ORDER BY a.name ASC
    ");
    $stmt_accounts->execute([$user_id]);
    $accounts = $stmt_accounts->fetchAll(PDO::FETCH_ASSOC);

    $stmt_cats = $pdo->prepare("
        SELECT *, type AS category_type
        FROM categories
        WHERE (user_id = ? OR is_global = 1)
        AND type     IN ('income', 'expense')
        AND is_active = 1
        ORDER BY is_global ASC, type ASC, name ASC
    ");
    $stmt_cats->execute([$user_id]);
    $all_cats = $stmt_cats->fetchAll(PDO::FETCH_ASSOC);

    // Separar en PHP (evita dos round-trips a la BD)
    $income_categories  = array_values(array_filter($all_cats, fn($c) => $c['type'] === 'income'));
    $expense_categories = array_values(array_filter($all_cats, fn($c) => $c['type'] === 'expense'));

    $all_currencies = $pdo->query("SELECT * FROM currencies ORDER BY code ASC")
                          ->fetchAll(PDO::FETCH_ASSOC);

    return [
        'accounts'           => $accounts,
        'income_categories'  => $income_categories,
        'expense_categories' => $expense_categories,
        'currencies'         => $all_currencies,
    ];
}

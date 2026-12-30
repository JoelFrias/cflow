<?php
// lib/recurring.php — Transacciones recurrentes y presupuestos.
// Sin cron (hosting compartido): las ocurrencias vencidas se generan al abrir la app.

const RECURRING_FREQUENCIES = ['weekly', 'biweekly', 'monthly', 'yearly'];
const RECURRING_MAX_CATCHUP = 24;      // ocurrencias máximas por regla en una ejecución

/** Siguiente fecha tras $from. En mensual/anual conserva el día ancla (31 → fin de mes en meses cortos). */
function recurring_next_date(string $from, string $freq, int $anchorDay): string
{
    $d = new DateTime($from);
    switch ($freq) {
        case 'weekly':   return $d->modify('+7 days')->format('Y-m-d');
        case 'biweekly': return $d->modify('+14 days')->format('Y-m-d');
        case 'monthly':
        case 'yearly':
            $d->setDate((int) $d->format('Y'), (int) $d->format('n'), 1);
            $d->modify($freq === 'monthly' ? '+1 month' : '+1 year');
            $dim = (int) $d->format('t');
            return $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($anchorDay, $dim))->format('Y-m-d');
    }
    throw new ApiException('Frecuencia inválida.');
}

/** Valida y crea una regla. @return int id */
function recurring_create(PDO $pdo, int $user_id, array $p): int
{
    $account_id  = (int) ($p['account_id'] ?? 0);
    $category_id = (int) ($p['category_id'] ?? 0);
    $type        = trim($p['type'] ?? '');
    $amount      = money_in($p['amount'] ?? 0);
    $freq        = trim($p['frequency'] ?? '');
    $start       = trim($p['start_date'] ?? '');
    $end         = trim($p['end_date'] ?? '') ?: null;
    $desc        = mb_substr(trim($p['description'] ?? ''), 0, 255);

    if (!in_list($type, ['income', 'expense']))      throw new ApiException('Tipo inválido.');
    if ($amount <= 0)                                throw new ApiException('El monto debe ser mayor a 0.');
    if (!in_list($freq, RECURRING_FREQUENCIES))      throw new ApiException('Frecuencia inválida.');
    if (!valid_date($start))                         throw new ApiException('La fecha de inicio no es válida.');
    if ($end !== null && (!valid_date($end) || $end < $start)) throw new ApiException('La fecha de fin no es válida.');

    $acc = tx_account($pdo, $account_id, $user_id);
    tx_assert_plain_account($acc);
    if ($acc['currency_code'] !== 'DOP') throw new ApiException('Las recurrentes solo se admiten en cuentas en RD$ (el equivalente en RD$ de otras monedas cambia cada vez).');
    if (!category_usable($pdo, $category_id, $user_id)) throw new ApiException('Categoría no válida.');
    $ct = $pdo->prepare("SELECT type FROM categories WHERE id = ?");
    $ct->execute([$category_id]);
    if ($ct->fetchColumn() !== $type) throw new ApiException('La categoría no corresponde al tipo (ingreso/gasto).');

    $pdo->prepare("INSERT INTO recurring_transactions
        (user_id, account_id, category_id, type, amount, description, frequency, anchor_day, next_date, end_date)
        VALUES (?,?,?,?,?,?,?,?,?,?)")
        ->execute([$user_id, $account_id, $category_id, $type, $amount, $desc, $freq, (int) (new DateTime($start))->format('j'), $start, $end]);
    return (int) $pdo->lastInsertId();
}

/**
 * Genera las ocurrencias vencidas del usuario (hasta $today inclusive).
 * Cada ocurrencia es una transacción normal creada con tx_create (mismas reglas de saldo).
 * Si falla (p. ej. saldo insuficiente) la regla queda pendiente con last_error y se reintenta luego.
 * @return array{created:int, failed:int}
 */
function recurring_run_due(PDO $pdo, int $user_id, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $created = $failed = 0;

    $st = $pdo->prepare("SELECT * FROM recurring_transactions
                         WHERE user_id = ? AND is_active = 1 AND next_date <= ? ORDER BY id");
    $st->execute([$user_id, $today]);

    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $rule) {
        $next = $rule['next_date'];
        for ($i = 0; $i < RECURRING_MAX_CATCHUP && $next <= $today; $i++) {
            if ($rule['end_date'] !== null && $next > $rule['end_date']) break;

            $following = recurring_next_date($next, $rule['frequency'], (int) $rule['anchor_day']);

            // Reclama la ocurrencia: si otra petición ya la tomó, rowCount = 0
            $claim = $pdo->prepare("UPDATE recurring_transactions SET next_date = ?, last_run = ?, last_error = NULL
                                    WHERE id = ? AND next_date = ? AND is_active = 1");
            $claim->execute([$following, $next, $rule['id'], $next]);
            if ($claim->rowCount() !== 1) break;

            try {
                $in = tx_read_input($pdo, $user_id, [
                    'account_id' => $rule['account_id'], 'category_id' => $rule['category_id'],
                    'type' => $rule['type'], 'amount' => $rule['amount'], 'date' => $next,
                    'description' => trim(($rule['description'] ?: 'Recurrente') . ' (auto)'),
                ], true);
                tx_create($pdo, $user_id, $in);
                $created++;
            } catch (Throwable $e) {
                $pdo->prepare("UPDATE recurring_transactions SET next_date = ?, last_error = ? WHERE id = ?")
                    ->execute([$next, mb_substr($e->getMessage(), 0, 250), $rule['id']]);
                $failed++;
                break;
            }
            $next = $following;
        }
        if ($rule['end_date'] !== null && $next > $rule['end_date']) {
            $pdo->prepare("UPDATE recurring_transactions SET is_active = 0 WHERE id = ?")->execute([$rule['id']]);
        }
    }
    return ['created' => $created, 'failed' => $failed];
}

// ── Presupuestos ─────────────────────────────────────────────────────────────

/** Presupuestos del usuario con lo gastado en el mes (YYYY-MM). Incluye subcategorías. */
function budgets_status(PDO $pdo, int $user_id, ?string $month = null): array
{
    $month ??= date('Y-m');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) throw new ApiException('Mes inválido (YYYY-MM).');
    $from = $month . '-01';
    $to   = date('Y-m-t', strtotime($from));

    $st = $pdo->prepare("
        SELECT b.id, b.category_id, b.amount_dop, c.name AS category_name,
               COALESCE((
                   SELECT SUM(t.converted_amount_dop) FROM transactions t
                   WHERE t.user_id = b.user_id AND t.type = 'expense' AND t.excluded_from_reports = 0
                     AND t.date BETWEEN ? AND ?
                     AND (t.category_id = b.category_id
                          OR t.category_id IN (SELECT id FROM categories WHERE parent_id = b.category_id))
               ), 0) AS spent
        FROM budgets b JOIN categories c ON c.id = b.category_id
        WHERE b.user_id = ? ORDER BY c.name");
    $st->execute([$from, $to, $user_id]);

    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['amount_dop'] = (float) $r['amount_dop'];
        $r['spent']      = round((float) $r['spent'], 2);
        $r['remaining']  = round($r['amount_dop'] - $r['spent'], 2);
        $r['percent']    = $r['amount_dop'] > 0 ? round($r['spent'] / $r['amount_dop'] * 100, 1) : 0;
        $r['status']     = $r['percent'] >= 100 ? 'over' : ($r['percent'] >= 80 ? 'warn' : 'ok');
    }
    return $rows;
}

function budget_set(PDO $pdo, int $user_id, int $category_id, float $amount): void
{
    if ($amount <= 0) throw new ApiException('El presupuesto debe ser mayor a 0.');
    $ct = $pdo->prepare("SELECT type FROM categories WHERE id = ? AND (user_id = ? OR is_global = 1) AND is_active = 1 AND is_adjustment = 0");
    $ct->execute([$category_id, $user_id]);
    if ($ct->fetchColumn() !== 'expense') throw new ApiException('Elige una categoría de gasto válida.');
    $pdo->prepare("INSERT INTO budgets (user_id, category_id, amount_dop) VALUES (?,?,?)
                   ON DUPLICATE KEY UPDATE amount_dop = VALUES(amount_dop)")
        ->execute([$user_id, $category_id, $amount]);
}

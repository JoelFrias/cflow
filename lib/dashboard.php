<?php
// lib/dashboard.php — Consultas del Inicio que conviene poder probar.

require_once __DIR__ . '/api.php';
require_once __DIR__ . '/adjustments.php';
require_once __DIR__ . '/recurring.php';   // budgets_status()
require_once __DIR__ . '/card_cycle.php';  // card_alerts()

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

// ── Rango de fechas del período (E5: antes resolveDateRange() dentro de ajax/dashboard.php) ──────────

/**
 * [date_from, date_to] para el período pedido: current_month (por defecto), prev_month, current_year,
 * prev_year o custom. En custom las fechas inválidas caen al mes actual, un rango invertido se
 * ordena y nunca abarca más de 5 años (la tendencia diaria recorre cada día).
 * @return array{0:string,1:string}
 */
function dash_resolve_range(string $period, mixed $custom_from = null, mixed $custom_to = null, ?DateTime $now = null): array
{
    $now ??= new DateTime('now');

    switch ($period) {
        case 'prev_month':
            return [
                (clone $now)->modify('first day of last month')->format('Y-m-d'),
                (clone $now)->modify('last day of last month')->format('Y-m-d'),
            ];

        case 'current_year':
            return [$now->format('Y') . '-01-01', $now->format('Y') . '-12-31'];

        case 'prev_year':
            $y = (int) $now->format('Y') - 1;
            return ["{$y}-01-01", "{$y}-12-31"];

        case 'custom':
            $from = $custom_from ?? $now->format('Y-m-01');
            $to   = $custom_to   ?? $now->format('Y-m-d');
            $from = is_string($from) && valid_date($from) ? $from : $now->format('Y-m-01');
            $to   = is_string($to)   && valid_date($to)   ? $to   : $now->format('Y-m-d');
            if ($from > $to) [$from, $to] = [$to, $from];
            // Máx. 5 años: la tendencia diaria recorre cada día del rango
            $min = (new DateTime($to))->modify('-5 years')->format('Y-m-d');
            if ($from < $min) $from = $min;
            return [$from, $to];

        default: // current_month
            return [$now->format('Y-m-01'), $now->format('Y-m-d')];
    }
}

/**
 * «Hoy» para los rangos del Inicio. El navegador manda su fecha local: si va un día por delante del servidor
 * (zona horaria adelantada respecto a RD), lo registrado «hoy» en el teléfono debe verse ya, no mañana.
 * Cualquier otro valor se ignora.
 */
function dash_client_now(mixed $client_today, ?DateTime $now = null): DateTime
{
    $now ??= new DateTime('now');
    $tomorrow = (clone $now)->modify('+1 day')->format('Y-m-d');
    return $client_today === $tomorrow ? new DateTime($tomorrow) : $now;
}

// ── Cargas agrupadas: una petición por pantalla visible ─────────────────────────────────────────────
// Cada petición arranca PHP, abre la sesión y conecta a la base de datos (y el hosting cuenta cada una contra
// su cupo diario): con muchos usuarios eso es lo que satura, no las consultas, que filtran por user_id con
// índice y LIMIT. No se cachea en el servidor: lo recién registrado debe verse al momento.

/** Todo lo que se ve al abrir el Inicio (pestañas Resumen y Pendientes, y los avisos de arriba). */
function dash_summary(PDO $pdo, int $user_id, string $date_from, string $date_to): array
{
    $budgets = budgets_status($pdo, $user_id, date('Y-m'));   // una sola vez: sirve a la tarjeta y al aviso
    return [
        'kpis'          => dash_kpis($pdo, $user_id, $date_from, $date_to),
        'recent'        => dash_recent_transactions($pdo, $user_id, $date_from, $date_to),
        'accounts'      => dash_accounts($pdo, $user_id),
        'debts'         => dash_debts($pdo, $user_id),
        'reminders'     => dash_reminders($pdo, $user_id),
        'recurring'     => dash_upcoming_recurring($pdo, $user_id),
        'budgets'       => dash_budgets_card($budgets),
        'goals'         => dash_savings_goals($pdo, $user_id),
        'budget_alerts' => array_values(array_filter($budgets, fn($b) => $b['status'] !== 'ok')),
        'card_alerts'   => card_alerts($pdo, $user_id),
        'onboarding'    => dash_onboarding($pdo, $user_id),
    ];
}

/** Las tres gráficas de «Análisis» (solo se piden al abrir esa pestaña). */
function dash_charts(PDO $pdo, int $user_id, string $date_from, string $date_to, ?string $today = null): array
{
    return [
        'categories' => dash_expenses_by_category($pdo, $user_id, $date_from, $date_to),
        'trend'      => dash_balance_trend($pdo, $user_id, $date_from, $date_to),
        'cashflow'   => dash_cashflow($pdo, $user_id, $date_from, $today),
    ];
}

/** Para los «primeros pasos»: ¿ya tiene una cuenta y algún movimiento? (EXISTS: no cuenta filas). */
function dash_onboarding(PDO $pdo, int $user_id): array
{
    $st = $pdo->prepare("
        SELECT EXISTS(SELECT 1 FROM accounts WHERE user_id = ? AND type IN ('cash', 'bank', 'wallet')) AS has_account,
               EXISTS(SELECT 1 FROM transactions WHERE user_id = ?) AS has_transaction");
    $st->execute([$user_id, $user_id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return ['has_account' => (bool) $row['has_account'], 'has_transaction' => (bool) $row['has_transaction']];
}

// ── Tarjetas y gráficas del Inicio (E5: movidas tal cual desde ajax/dashboard.php) ──────────────────

/** KPIs: saldo por moneda, lo adeudado (deudas + tarjetas) e ingresos/gastos del período (sin transferencias ni ajustes). */
function dash_kpis(PDO $pdo, int $user_id, string $date_from, string $date_to): array
{
    // 1. Balance por moneda (sin tarjetas de crédito). No se convierten entre sí.
    $by_cur    = dash_balances_by_currency($pdo, $user_id);
    $total_dop = (float) ($by_cur['DOP'] ?? 0);
    $total_usd = (float) ($by_cur['USD'] ?? 0);

    // 2. Balance adeudado
    $stmt = $pdo->prepare("
        SELECT
            (SELECT COALESCE(SUM(total_amount - paid_amount), 0)
             FROM   debts
             WHERE  user_id = ? AND status = 'pending') AS debts_owed,

            (SELECT COALESCE(SUM(a.balance_dop), 0)
             FROM   accounts a
             WHERE  a.user_id = ? AND a.type = 'credit_card' AND a.is_active = 1) AS credit_owed_dop,

            (SELECT COALESCE(SUM(a.balance_usd), 0)
             FROM   accounts a
             WHERE  a.user_id = ? AND a.type = 'credit_card' AND a.is_active = 1) AS credit_owed_usd
    ");
    $stmt->execute([$user_id, $user_id, $user_id]);
    $owed_row = $stmt->fetch(PDO::FETCH_ASSOC);

    $debts_owed      = (float) $owed_row['debts_owed'];
    $credit_owed_dop = (float) $owed_row['credit_owed_dop'];
    $credit_owed_usd = (float) $owed_row['credit_owed_usd'];

    $total_owed     = $debts_owed + $credit_owed_dop;   // RD$ (deudas + tarjetas en RD$)
    $total_owed_usd = $credit_owed_usd;                 // US$ (tarjetas en US$)

    // 3. Ingresos / Gastos del período
    //    EXCLUYE: transferencias Y transacciones marcadas como ajuste
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN type = 'income'  THEN converted_amount_dop ELSE 0 END), 0) AS total_income,
            COALESCE(SUM(CASE WHEN type = 'expense' THEN converted_amount_dop ELSE 0 END), 0) AS total_expense,
            COUNT(*) AS total_transactions
        FROM transactions
        WHERE user_id = ? AND date BETWEEN ? AND ?
          AND type IN ('income', 'expense')
          AND excluded_from_reports = 0
    ");
    $stmt->execute([$user_id, $date_from, $date_to]);
    $period_data = $stmt->fetch(PDO::FETCH_ASSOC);

    $total_income       = (float) $period_data['total_income'];
    $total_expense      = (float) $period_data['total_expense'];
    $net_cashflow       = $total_income - $total_expense;
    $total_transactions = (int)   $period_data['total_transactions'];

    return [
        'total_dop'          => round($total_dop, 2),
        'total_usd'          => round($total_usd, 2),
        'total_owed'         => round($total_owed, 2),
        'total_owed_usd'     => round($total_owed_usd, 2),
        'total_income'       => round($total_income, 2),
        'total_expense'      => round($total_expense, 2),
        'net_cashflow'       => round($net_cashflow, 2),
        'total_transactions' => $total_transactions,
        'date_from'          => $date_from,
        'date_to'            => $date_to,
    ];
}

/** Gráfica 1: las 10 categorías con más gasto del período (sin ajustes). */
function dash_expenses_by_category(PDO $pdo, int $user_id, string $date_from, string $date_to): array
{
    $stmt = $pdo->prepare("
        SELECT   COALESCE(c.name, 'Sin categoría') AS name,
                 COALESCE(SUM(t.converted_amount_dop), 0) AS total
        FROM     transactions t
        LEFT JOIN categories c ON t.category_id = c.id
        WHERE    t.user_id = ? AND t.type = 'expense'
          AND    t.date BETWEEN ? AND ?
          AND    t.excluded_from_reports = 0
        GROUP BY c.id, c.name
        ORDER BY total DESC
    ");
    $stmt->execute([$user_id, $date_from, $date_to]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $top  = array_slice($rows, 0, 10);   // se muestran 10, pero los porcentajes son sobre todo lo gastado

    return [
        'labels'  => array_column($top, 'name'),
        'values'  => array_map('floatval', array_column($top, 'total')),
        'total'   => round(array_sum(array_map('floatval', array_column($rows, 'total'))), 2),
    ];
}

/**
 * Gráfica 2: saldo diario en RD$. Se parte del saldo actual y se resta lo ocurrido desde $date_from;
 * antes del primer movimiento de la historia no se grafica (no existía saldo), y desde ahí se muestran todos los días.
 */
function dash_balance_trend(PDO $pdo, int $user_id, string $date_from, string $date_to): array
{
    // Tendencia solo de cuentas en RD$ (no hay tasa para sumar otras monedas)
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(a.balance), 0) AS total_dop
        FROM   accounts a
        WHERE  a.user_id = ? AND a.currency_code = 'DOP'
          AND  a.type NOT IN ('credit_card', 'debit_card') AND a.is_active = 1
    ");
    $stmt->execute([$user_id]);
    $current_balance = (float) $stmt->fetchColumn();

    // Movimientos que afectan saldos reales (cuentas no tarjeta), incluidos pagos de
    // deuda/tarjeta aunque estén excluidos de reportes. Las transferencias no cambian el total.
    $net_by_day = dash_net_by_day($pdo, $user_id, $date_from);

    // Saldo al inicio del período = saldo actual − todo lo ocurrido desde date_from (hasta hoy)
    $balance_start = $current_balance - array_sum(array_map('floatval', $net_by_day));

    $daily_map = [];
    foreach ($net_by_day as $d => $net) {
        $daily_map[$d] = ['income' => max(0, (float) $net), 'expense' => max(0, -(float) $net)];
    }

    $labels   = [];
    $balances = [];
    $running  = $balance_start;

    // Antes del primer movimiento de la historia no existía balance: esos días no se grafican.
    // Desde ese día en adelante se muestran TODOS los días, tengan movimiento o no.
    $st = $pdo->prepare("
        SELECT MIN(t.date)
        FROM   transactions t
        JOIN   accounts a ON a.id = t.account_id
        WHERE  t.user_id = ? AND a.currency_code = 'DOP' AND a.type NOT IN ('credit_card', 'debit_card')
          AND  " . adjust_sql_exclude('t') . "
    ");
    $st->execute([$user_id]);
    $first_movement = $st->fetchColumn() ?: null;

    $cur = new DateTime($first_movement && $first_movement > $date_from ? $first_movement : $date_from);
    $end = new DateTime($date_to);
    // El saldo al inicio del tramo graficado incluye lo ocurrido antes de $cur dentro del período
    $first_day = $cur->format('Y-m-d');
    foreach ($daily_map as $d => $v) {
        if ($d < $first_day) $running += (float) $v['income'] - (float) $v['expense'];
    }

    while ($cur <= $end) {
        $d = $cur->format('Y-m-d');
        if (isset($daily_map[$d])) {
            $running += (float) $daily_map[$d]['income'] - (float) $daily_map[$d]['expense'];
        }
        $labels[]   = $cur->format('d/m');
        $balances[] = round($running, 2);
        $cur->modify('+1 day');
    }

    return [
        'labels'   => $labels,
        'balances' => $balances,
        'has_movements' => count(array_filter(array_keys($net_by_day), fn($d) => $d <= $date_to)) > 0,
    ];
}

/**
 * Últimos 5 movimientos del período, de TODOS los módulos (cuentas, tarjetas, deudas, metas, ajustes y
 * transferencias): todo lo que mueve dinero queda en `transactions`. No es un reporte, así que aquí no se
 * aplica excluded_from_reports.
 */
function dash_recent_transactions(PDO $pdo, int $user_id, string $date_from, string $date_to): array
{
    $stmt = $pdo->prepare("
        SELECT   t.id, t.date, t.type, t.kind,
                 COALESCE(t.original_amount, t.amount) AS original_amount, t.converted_amount_dop,
                 t.description,
                 a.name          AS account_name,
                 a.currency_code AS account_currency,
                 dest.name       AS dest_name,
                 cat.name        AS category_name,
                 curr.symbol,
                 curr.code       AS original_currency_code
        FROM     transactions t
        LEFT JOIN accounts   a    ON t.account_id          = a.id
        LEFT JOIN accounts   dest ON t.transfer_to_account = dest.id
        LEFT JOIN categories cat  ON t.category_id         = cat.id
        LEFT JOIN currencies curr ON curr.code = COALESCE(t.original_currency, a.currency_code, 'DOP')
        WHERE    t.user_id = ? AND t.date BETWEEN ? AND ?
        ORDER BY t.date DESC, t.id DESC
        LIMIT    5
    ");
    $stmt->execute([$user_id, $date_from, $date_to]);

    return [
        'transactions' => $stmt->fetchAll(PDO::FETCH_ASSOC),
    ];
}

/**
 * Flujo de caja mensual del año de $date_from. Se omiten los meses anteriores al primer movimiento;
 * desde ese mes hasta el actual (o diciembre en años pasados) se muestran todos, con o sin movimientos.
 * $today ('Y-m-d') solo existe para poder probarlo.
 */
function dash_cashflow(PDO $pdo, int $user_id, string $date_from, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $year = (int) (new DateTime($date_from))->format('Y');

    $stmt = $pdo->prepare("
        SELECT   MONTH(date) AS month_num,
                 COALESCE(SUM(CASE WHEN type = 'income'  THEN converted_amount_dop ELSE 0 END), 0) AS income,
                 COALESCE(SUM(CASE WHEN type = 'expense' THEN converted_amount_dop ELSE 0 END), 0) AS expense
        FROM     transactions
        WHERE    user_id = ? AND date BETWEEN ? AND ?
          AND    type IN ('income', 'expense')
          AND    excluded_from_reports = 0
        GROUP BY MONTH(date)
        ORDER BY month_num ASC
    ");
    $stmt->execute([$user_id, "{$year}-01-01", "{$year}-12-31"]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $by_month = [];
    foreach ($rows as $row) {
        $by_month[(int) $row['month_num']] = $row;
    }

    // Mismo criterio que la tendencia: se omiten los meses anteriores al primer movimiento;
    // desde ese mes hasta el actual (o diciembre en años pasados) se muestran todos, con o sin movimientos.
    $st = $pdo->prepare("SELECT MIN(t.date) FROM transactions t WHERE t.user_id = ? AND " . adjust_sql_exclude('t'));
    $st->execute([$user_id]);
    $first = $st->fetchColumn() ?: null;
    $first_year  = $first ? (int) substr($first, 0, 4) : PHP_INT_MAX;
    $first_month = $first_year < $year ? 1 : ($first_year === $year ? (int) substr($first, 5, 2) : 13);
    $cur_year    = (int) substr($today, 0, 4);
    $last_month  = $year < $cur_year ? 12 : ($year === $cur_year ? (int) substr($today, 5, 2) : 0);
    if ($by_month) $last_month = max($last_month, max(array_keys($by_month)));   // movimientos con fecha futura también se ven

    $cashflow = [];
    for ($m = $first_month; $m <= $last_month; $m++) {
        $cashflow[] = [
            'month'   => ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'][$m - 1],
            'income'  => (float) ($by_month[$m]['income']  ?? 0),
            'expense' => (float) ($by_month[$m]['expense'] ?? 0),
        ];
    }

    return [
        'year'     => $year,
        'has_movements' => count($rows) > 0,
        'cashflow' => $cashflow,
    ];
}

// ── Tarjetas de resumen (deudas, recordatorios, metas, cuentas, presupuestos, recurrentes) ──────────

/** Deudas pendientes y las 5 que vencen en ≤ 30 días (o ya vencidas). */
function dash_debts(PDO $pdo, int $user_id): array
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)                        AS total_pending,
               COALESCE(SUM(total_amount - paid_amount), 0) AS total_amount_pending
        FROM   debts
        WHERE  user_id = ? AND status = 'pending'
    ");
    $stmt->execute([$user_id]);
    $debts_info = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("
        SELECT id, creditor, due_date, total_amount, paid_amount,
               (total_amount - paid_amount) AS remaining
        FROM   debts
        WHERE  user_id = ? AND status = 'pending'
          AND  due_date IS NOT NULL AND due_date <= ?
        ORDER  BY due_date ASC
        LIMIT  5
    ");
    $stmt->execute([$user_id, (new DateTime('+30 days'))->format('Y-m-d')]);

    return [
        'pending_count'  => (int)   $debts_info['total_pending'],
        'pending_amount' => (float) $debts_info['total_amount_pending'],
        'upcoming_debts' => $stmt->fetchAll(PDO::FETCH_ASSOC),
    ];
}

/** Siguiente fecha de un recordatorio recurrente (daily|weekly|monthly|yearly; otro valor = mensual). */
function dash_next_reminder_date(string $date_str, string $interval): string
{
    $date = new DateTime($date_str);
    $map  = [
        'daily'   => '+1 day',
        'weekly'  => '+1 week',
        'monthly' => '+1 month',
        'yearly'  => '+1 year',
    ];
    $date->modify($map[$interval] ?? '+1 month');
    return $date->format('Y-m-d');
}

/**
 * Los recordatorios recurrentes ya completados y vencidos se reprograman a su siguiente fecha y se
 * reactivan. Escribe: se llama al abrir el Inicio, no hay tarea programada que lo haga.
 */
function dash_reactivate_reminders(PDO $pdo, int $user_id): void
{
    $stmt = $pdo->prepare("
        SELECT id, title, reminder_date, recurrence_interval
        FROM   reminders
        WHERE  user_id = ? AND is_recurring = 1 AND completed = 1 AND reminder_date < ?
    ");
    $stmt->execute([$user_id, date('Y-m-d')]);
    $expired = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($expired)) return;

    $next_dates = [];
    foreach ($expired as $r) {
        $next_dates[$r['id']] = dash_next_reminder_date($r['reminder_date'], $r['recurrence_interval']);
    }

    $ids          = array_keys($next_dates);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $chk = $pdo->prepare("
        SELECT r.id
        FROM   reminders r
        WHERE  r.user_id = ? AND r.is_recurring = 1 AND r.completed = 0
          AND  r.id IN ({$placeholders})
    ");
    $chk->execute(array_merge([$user_id], $ids));
    $already_active = array_flip($chk->fetchAll(PDO::FETCH_COLUMN));

    $upd = $pdo->prepare("UPDATE reminders SET reminder_date = ?, completed = 0 WHERE id = ? AND user_id = ?");

    $pdo->beginTransaction();
    try {
        foreach ($expired as $r) {
            if (isset($already_active[$r['id']])) continue;
            $upd->execute([$next_dates[$r['id']], $r['id'], $user_id]);
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('PDOException [dash_reactivate_reminders]: ' . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine());
    }
}

/** Los 5 próximos recordatorios pendientes (antes reactiva los recurrentes vencidos). */
function dash_reminders(PDO $pdo, int $user_id): array
{
    dash_reactivate_reminders($pdo, $user_id);

    $stmt = $pdo->prepare("
        SELECT id, title, description, reminder_date,
               is_recurring, recurrence_interval
        FROM   reminders
        WHERE  user_id = ? AND completed = 0
        ORDER  BY reminder_date ASC
        LIMIT  5
    ");
    $stmt->execute([$user_id]);

    return [
        'reminders' => $stmt->fetchAll(PDO::FETCH_ASSOC),
    ];
}

/** Las 5 metas de ahorro menos avanzadas. */
function dash_savings_goals(PDO $pdo, int $user_id): array
{
    $stmt = $pdo->prepare("
        SELECT   id, name, target_amount, current_amount, deadline
        FROM     savings_goals
        WHERE    user_id = ?
        ORDER BY (current_amount / NULLIF(target_amount, 0)) ASC
        LIMIT    5
    ");
    $stmt->execute([$user_id]);

    return [
        'goals'   => $stmt->fetchAll(PDO::FETCH_ASSOC),
    ];
}

/** Saldo por cuenta (sin tarjetas), RD$ primero, y cuántas tarjetas activas hay. */
function dash_accounts(PDO $pdo, int $user_id): array
{
    $stmt = $pdo->prepare("
        SELECT id, name, type, currency_code, balance
        FROM   accounts
        WHERE  user_id = ? AND is_active = 1
          AND  type NOT IN ('credit_card', 'debit_card') AND currency_code IS NOT NULL
        ORDER  BY currency_code = 'DOP' DESC, balance DESC, name
    ");
    $stmt->execute([$user_id]);
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($accounts as &$a) $a['balance'] = (float) $a['balance'];
    unset($a);

    $cstmt = $pdo->prepare("SELECT COUNT(*) FROM accounts WHERE user_id = ? AND is_active = 1 AND type IN ('credit_card','debit_card')");
    $cstmt->execute([$user_id]);

    return ['accounts' => $accounts, 'cards_count' => (int) $cstmt->fetchColumn()];
}

/** Presupuestos del mes en curso: los 5 más gastados y los totales de todos. */
function dash_budgets(PDO $pdo, int $user_id): array
{
    return dash_budgets_card(budgets_status($pdo, $user_id, date('Y-m')));
}

/** Tarjeta de presupuestos a partir de filas de budgets_status(). */
function dash_budgets_card(array $rows): array
{
    usort($rows, fn($a, $b) => $b['percent'] <=> $a['percent']);
    return [
        'count'        => count($rows),
        'budgets'      => array_slice($rows, 0, 5),
        'total_budget' => round(array_sum(array_column($rows, 'amount_dop')), 2),
        'total_spent'  => round(array_sum(array_column($rows, 'spent')), 2),
    ];
}

/** Los 5 próximos movimientos recurrentes activos. */
function dash_upcoming_recurring(PDO $pdo, int $user_id): array
{
    $stmt = $pdo->prepare("
        SELECT r.id, r.type, r.amount, r.description, r.frequency, r.next_date,
               c.name AS category_name, a.name AS account_name
        FROM   recurring_transactions r
        JOIN   categories c ON c.id = r.category_id
        JOIN   accounts   a ON a.id = r.account_id
        WHERE  r.user_id = ? AND r.is_active = 1
          AND  (r.end_date IS NULL OR r.end_date >= r.next_date)
        ORDER  BY r.next_date ASC
        LIMIT  5
    ");
    $stmt->execute([$user_id]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) $r['amount'] = (float) $r['amount'];
    unset($r);
    return ['recurring' => $rows];
}

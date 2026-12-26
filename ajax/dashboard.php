<?php
// ajax/dashboard.php
// Backend exclusivo para peticiones AJAX del dashboard.
// Todas las respuestas son JSON.

require_once '../config/database.php';
require_once '../lib/security.php';
csrf_enforce();
require_once '../lib/api.php';
require_once '../lib/recurring.php';
require_once '../lib/dashboard.php';

header('Content-Type: application/json');

redirectIfNotLoggedIn();

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$action  = $_POST['action'] ?? $_GET['action'] ?? '';

// ── Helpers de fecha ──────────────────────────────────────────────────────────

/**
 * Devuelve [date_from, date_to] según el período solicitado.
 */
function resolveDateRange(string $period): array
{
    $now = new DateTime('now');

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
            $from = $_POST['date_from'] ?? $now->format('Y-m-01');
            $to   = $_POST['date_to']   ?? $now->format('Y-m-d');
            $from = valid_date((string) $from) ? $from : $now->format('Y-m-01');
            $to   = valid_date((string) $to)   ? $to   : $now->format('Y-m-d');
            if ($from > $to) [$from, $to] = [$to, $from];
            // Máx. 5 años: la tendencia diaria recorre cada día del rango
            $min = (new DateTime($to))->modify('-5 years')->format('Y-m-d');
            if ($from < $min) $from = $min;
            return [$from, $to];

        default: // current_month
            return [$now->format('Y-m-01'), $now->format('Y-m-d')];
    }
}

$period = $_POST['period'] ?? $_GET['period'] ?? 'current_month';
[$date_from, $date_to] = resolveDateRange($period);

// ── Respuesta de error centralizada ──────────────────────────────────────────

function jsonError(string $message, int $http_code = 400): void
{
    http_response_code($http_code);
    echo json_encode(['success' => false, 'message' => $message]);
    exit();
}

// ── Switch principal ──────────────────────────────────────────────────────────

try {

    switch ($action) {

        // ──────────────────────────────────────────
        // KPIs principales
        // ──────────────────────────────────────────
        case 'get_kpis':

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

            echo json_encode([
                'success'            => true,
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
            ]);
            break;

        // ──────────────────────────────────────────
        // Gráfica 1: Gastos por categoría (barras)
        // ──────────────────────────────────────────
        case 'get_expenses_by_category':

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
                LIMIT    10
            ");
            $stmt->execute([$user_id, $date_from, $date_to]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'labels'  => array_column($rows, 'name'),
                'values'  => array_map('floatval', array_column($rows, 'total')),
            ]);
            break;

        // ──────────────────────────────────────────
        // Gráfica 2: Tendencia de balance (línea)
        // ──────────────────────────────────────────
        case 'get_balance_trend':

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

            echo json_encode([
                'success'  => true,
                'labels'   => $labels,
                'balances' => $balances,
                'has_movements' => count(array_filter(array_keys($net_by_day), fn($d) => $d <= $date_to)) > 0,
            ]);
            break;

        // ──────────────────────────────────────────
        // Últimas 5 transacciones (sin transferencias ni ajustes)
        // ──────────────────────────────────────────
        case 'get_recent_transactions':

            $stmt = $pdo->prepare("
                SELECT   t.id, t.date, t.type,
                         t.original_amount, t.converted_amount_dop,
                         t.description,
                         a.name          AS account_name,
                         a.currency_code AS account_currency,
                         cat.name        AS category_name,
                         curr.symbol,
                         curr.code       AS original_currency_code
                FROM     transactions t
                LEFT JOIN accounts   a    ON t.account_id       = a.id
                LEFT JOIN categories cat  ON t.category_id      = cat.id
                LEFT JOIN currencies curr ON t.original_currency = curr.code
                WHERE    t.user_id = ? AND t.date BETWEEN ? AND ?
                  AND    t.type IN ('income', 'expense')
                  AND    t.excluded_from_reports = 0
                ORDER BY t.date DESC, t.id DESC
                LIMIT    5
            ");
            $stmt->execute([$user_id, $date_from, $date_to]);

            echo json_encode([
                'success'      => true,
                'transactions' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            ]);
            break;

        // ──────────────────────────────────────────
        // Flujo de caja mensual
        // ──────────────────────────────────────────
        case 'get_cashflow_chart':

            $year = (int) (new DateTime($date_from))->format('Y');

            $stmt = $pdo->prepare("
                SELECT   MONTH(date) AS month_num,
                         COALESCE(SUM(CASE WHEN type = 'income'  THEN converted_amount_dop ELSE 0 END), 0) AS income,
                         COALESCE(SUM(CASE WHEN type = 'expense' THEN converted_amount_dop ELSE 0 END), 0) AS expense
                FROM     transactions
                WHERE    user_id = ? AND YEAR(date) = ?
                  AND    type IN ('income', 'expense')
                  AND    excluded_from_reports = 0
                GROUP BY MONTH(date)
                ORDER BY month_num ASC
            ");
            $stmt->execute([$user_id, $year]);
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
            $cur_year    = (int) date('Y');
            $last_month  = $year < $cur_year ? 12 : ($year === $cur_year ? (int) date('n') : 0);
            if ($by_month) $last_month = max($last_month, max(array_keys($by_month)));   // movimientos con fecha futura también se ven

            $cashflow = [];
            for ($m = $first_month; $m <= $last_month; $m++) {
                $cashflow[] = [
                    'month'   => ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'][$m - 1],
                    'income'  => (float) ($by_month[$m]['income']  ?? 0),
                    'expense' => (float) ($by_month[$m]['expense'] ?? 0),
                ];
            }

            echo json_encode([
                'success'  => true,
                'year'     => $year,
                'has_movements' => count($rows) > 0,
                'cashflow' => $cashflow,
            ]);
            break;

        // ──────────────────────────────────────────
        // Deudas pendientes
        // ──────────────────────────────────────────
        case 'get_debts':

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

            echo json_encode([
                'success'        => true,
                'pending_count'  => (int)   $debts_info['total_pending'],
                'pending_amount' => (float) $debts_info['total_amount_pending'],
                'upcoming_debts' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            ]);
            break;

        // ──────────────────────────────────────────
        // Recordatorios pendientes
        // ──────────────────────────────────────────
        case 'get_reminders':

            _reactivateRecurringReminders($pdo, $user_id);

            $stmt = $pdo->prepare("
                SELECT id, title, description, reminder_date,
                       is_recurring, recurrence_interval
                FROM   reminders
                WHERE  user_id = ? AND completed = 0
                ORDER  BY reminder_date ASC
                LIMIT  5
            ");
            $stmt->execute([$user_id]);

            echo json_encode([
                'success'   => true,
                'reminders' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            ]);
            break;

        // ──────────────────────────────────────────
        // Metas de ahorro
        // ──────────────────────────────────────────
        case 'get_savings_goals':

            $stmt = $pdo->prepare("
                SELECT   id, name, target_amount, current_amount, deadline
                FROM     savings_goals
                WHERE    user_id = ?
                ORDER BY (current_amount / NULLIF(target_amount, 0)) ASC
                LIMIT    5
            ");
            $stmt->execute([$user_id]);

            echo json_encode([
                'success' => true,
                'goals'   => $stmt->fetchAll(PDO::FETCH_ASSOC),
            ]);
            break;

        // ──────────────────────────────────────────
        // Cuentas (saldo por cuenta, sin tarjetas)
        // ──────────────────────────────────────────
        case 'get_accounts':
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

            echo json_encode(['success' => true, 'accounts' => $accounts, 'cards_count' => (int) $cstmt->fetchColumn()]);
            break;

        // ──────────────────────────────────────────
        // Presupuestos del mes en curso
        // ──────────────────────────────────────────
        case 'get_budgets':
            $rows = budgets_status($pdo, $user_id, date('Y-m'));
            usort($rows, fn($a, $b) => $b['percent'] <=> $a['percent']);
            echo json_encode([
                'success'      => true,
                'count'        => count($rows),
                'budgets'      => array_slice($rows, 0, 5),
                'total_budget' => round(array_sum(array_column($rows, 'amount_dop')), 2),
                'total_spent'  => round(array_sum(array_column($rows, 'spent')), 2),
            ]);
            break;

        // ──────────────────────────────────────────
        // Próximos movimientos recurrentes
        // ──────────────────────────────────────────
        case 'get_upcoming_recurring':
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
            echo json_encode(['success' => true, 'recurring' => $rows]);
            break;

        default:
            jsonError('Acción no reconocida.');
    }

} catch (PDOException $e) {
    error_log('PDOException [dashboard.php / ' . $action . ']: ' . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine());
    jsonError('Error interno en la base de datos. Inténtalo de nuevo.', 500);

} catch (Throwable $e) {
    error_log('Exception [dashboard.php / ' . $action . ']: ' . $e->getMessage());
    jsonError('No se pudieron cargar los datos. Inténtalo de nuevo.', 500);
}

// ── Funciones auxiliares ──────────────────────────────────────────────────────

function _calculateNextDate(string $date_str, string $interval): string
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

function _reactivateRecurringReminders(PDO $pdo, int $user_id): void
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
        $next_dates[$r['id']] = _calculateNextDate($r['reminder_date'], $r['recurrence_interval']);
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
    error_log('PDOException ['.basename(__FILE__).']: '.$e->getMessage().' | '.$e->getFile().':'.$e->getLine());
        $pdo->rollBack();
        error_log('PDOException [_reactivateRecurringReminders]: ' . $e->getMessage());
    }
}
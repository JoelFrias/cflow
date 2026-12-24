<?php
// ajax/cards.php - Maneja todas las operaciones relacionadas con tarjetas (debit y credit) y sus transacciones asociadas.

require_once '../config/database.php';
require_once '../lib/security.php';
require_once '../lib/money.php';
require_once '../lib/api.php';
require_once '../lib/transactions.php';
require_once '../lib/cards.php';
csrf_enforce();

header('Content-Type: application/json');

redirectIfNotLoggedIn();

$user_id = $_SESSION['user_id'];
$action  = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    switch ($action) {

        // ============================================
        // OBTENER TODAS LAS TARJETAS + RESUMEN
        // ============================================
        case 'get_cards':
            $stmt = $pdo->prepare("
                SELECT * FROM accounts
                WHERE user_id = ? AND type IN ('debit_card', 'credit_card')
                ORDER BY name
            ");
            $stmt->execute([$user_id]);
            $cards = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Cuentas desde las que se puede pagar una tarjeta (RD$ o US$, no tarjetas)
            $stmt2 = $pdo->prepare("
                SELECT id, name, balance, currency_code FROM accounts
                WHERE user_id = ? AND currency_code IN ('DOP','USD') AND type IN ('cash', 'bank')
                ORDER BY name
            ");
            $stmt2->execute([$user_id]);
            $dop_accounts = $stmt2->fetchAll(PDO::FETCH_ASSOC);

            // Categorías de gasto: las del usuario + las del sistema (sin las internas de ajuste)
            $stmt3 = $pdo->prepare("
                SELECT id, name FROM categories
                WHERE (user_id = ? OR is_global = 1) AND type = 'expense' AND is_active = 1 AND is_adjustment = 0
                ORDER BY is_global ASC, name
            ");
            $stmt3->execute([$user_id]);
            $categories = $stmt3->fetchAll(PDO::FETCH_ASSOC);

            // Categorías de ingreso (globales + del usuario) para créditos/devoluciones
            $stmt4 = $pdo->prepare("
                SELECT id, name FROM categories
                WHERE (user_id = ? OR is_global = 1) AND type = 'income' AND is_active = 1 AND is_adjustment = 0
                ORDER BY is_global ASC, name
            ");
            $stmt4->execute([$user_id]);
            $income_categories = $stmt4->fetchAll(PDO::FETCH_ASSOC);

            $total_balance_usd = 0;
            $total_balance_dop = 0;
            $total_limit_usd   = 0;
            $total_limit_dop   = 0;
            $cards_near_limit  = [];
            $cards_over_limit  = [];

            foreach ($cards as $card) {
                $total_balance_usd += $card['balance_usd'];
                $total_balance_dop += $card['balance_dop'];
                $total_limit_usd   += $card['credit_limit_usd'] ?? 0;
                $total_limit_dop   += $card['credit_limit_dop'] ?? 0;

                if (!empty($card['credit_limit_usd']) && $card['balance_usd'] > 0) {
                    $pct = ($card['balance_usd'] / $card['credit_limit_usd']) * 100;
                    if ($pct > 80)  $cards_near_limit[] = ['name' => $card['name'], 'currency' => 'USD', 'percent' => round($pct, 1)];
                    if ($pct >= 100) $cards_over_limit[] = ['name' => $card['name'], 'currency' => 'USD', 'percent' => round($pct, 1)];
                }
                if (!empty($card['credit_limit_dop']) && $card['balance_dop'] > 0) {
                    $pct = ($card['balance_dop'] / $card['credit_limit_dop']) * 100;
                    if ($pct > 80)  $cards_near_limit[] = ['name' => $card['name'], 'currency' => 'DOP', 'percent' => round($pct, 1)];
                    if ($pct >= 100) $cards_over_limit[] = ['name' => $card['name'], 'currency' => 'DOP', 'percent' => round($pct, 1)];
                }
            }

            echo json_encode([
                'success'           => true,
                'cards'             => $cards,
                'pay_accounts'      => $dop_accounts,
                'categories'        => $categories,
                'income_categories' => $income_categories,
                'total_balance_usd' => (float) $total_balance_usd,
                'total_balance_dop' => (float) $total_balance_dop,
                'total_limit_usd'   => (float) $total_limit_usd,
                'total_limit_dop'   => (float) $total_limit_dop,
                'cards_near_limit'  => $cards_near_limit,
                'cards_over_limit'  => $cards_over_limit,
            ]);
            break;

        // ============================================
        // CREAR TARJETA
        // ============================================
        case 'create_card':
            $card = card_create($pdo, (int) $user_id, trim($_POST['name'] ?? ''), trim($_POST['type'] ?? ''),
                $_POST['credit_limit_usd'] ?? null, $_POST['credit_limit_dop'] ?? null,
                $_POST['initial_usd'] ?? 0, $_POST['initial_dop'] ?? 0);
            json_ok('Tarjeta creada correctamente.', ['card' => $card]);

        case 'edit_card':
            card_update($pdo, (int) $user_id, (int) ($_POST['card_id'] ?? 0), trim($_POST['name'] ?? ''), trim($_POST['type'] ?? ''),
                $_POST['credit_limit_usd'] ?? null, $_POST['credit_limit_dop'] ?? null);
            json_ok('Tarjeta actualizada correctamente.');

        case 'add_card_expense':
        case 'add_card_credit':
            $cur    = trim($_POST['currency'] ?? '');
            $amount = money_in($_POST['amount'] ?? 0);
            $args   = [$pdo, (int) $user_id, (int) ($_POST['card_id'] ?? 0), $cur, $amount,
                       $cur === 'USD' ? money_in($_POST['amount_dop'] ?? 0) : null, trim($_POST['date'] ?? ''),
                       trim($_POST['description'] ?? ''), !empty($_POST['category_id']) ? (int) $_POST['category_id'] : null];
            $sym = $cur === 'USD' ? '$' : 'RD$';
            if ($action === 'add_card_expense') {
                $over = card_expense(...$args);
                json_ok("Gasto registrado en {$cur}: {$sym}" . number_format($amount, 2) . ($over ? ' · La deuda supera el límite de la tarjeta.' : ''), ['over_limit' => $over]);
            }
            card_credit(...$args);
            json_ok("Crédito/devolución registrado en {$cur}: {$sym}" . number_format($amount, 2));

        case 'pay_card':
            $pay_usd = money_in($_POST['pay_usd'] ?? 0);
            $pay_dop = money_in($_POST['pay_dop'] ?? 0);
            $equiv   = money_in($_POST['equiv_amount'] ?? $_POST['dop_amount_for_usd'] ?? 0);
            $total   = card_pay($pdo, (int) $user_id, (int) ($_POST['card_id'] ?? 0), (int) ($_POST['account_id'] ?? 0),
                                $pay_usd, $pay_dop, $equiv, trim($_POST['payment_date'] ?? ''));
            $accCur  = $pdo->prepare("SELECT currency_code FROM accounts WHERE id = ? AND user_id = ?");
            $accCur->execute([(int) ($_POST['account_id'] ?? 0), (int) $user_id]);
            $sym     = $accCur->fetchColumn() === 'USD' ? 'US$ ' : 'RD$ ';
            $summary = [];
            if ($pay_usd > 0) $summary[] = "💵 USD pagados: $" . number_format($pay_usd, 2);
            if ($pay_dop > 0) $summary[] = "🇩🇴 DOP pagados: RD$ " . number_format($pay_dop, 2);
            $summary[] = "💰 Total descontado de la cuenta: " . $sym . number_format($total, 2);
            json_ok('¡Pago registrado exitosamente!', ['summary' => $summary]);

        case 'delete_card':
            $cid = (int) ($_POST['card_id'] ?? 0);
            card_delete($pdo, (int) $user_id, $cid);
            json_ok('Tarjeta eliminada correctamente.', ['card_id' => $cid]);

        // ============================================
        // OBTENER TRANSACCIONES DE UNA TARJETA CON FILTROS
        // ============================================
        case 'get_card_transactions':
            $card_id     = (int) ($_POST['card_id'] ?? 0);
            $date_from   = trim($_POST['date_from'] ?? '');
            $date_to     = trim($_POST['date_to']   ?? '');
            $type_filter = trim($_POST['type']      ?? '');

            if ($card_id <= 0) throw new Exception('ID de tarjeta inválido.');

            $chk = $pdo->prepare("
                SELECT id, name FROM accounts
                WHERE id = ? AND user_id = ? AND type IN ('debit_card','credit_card')
            ");
            $chk->execute([$card_id, $user_id]);
            $card = $chk->fetch(PDO::FETCH_ASSOC);
            if (!$card) throw new Exception('Tarjeta no encontrada o sin permiso.');

            $date_where  = '';
            $date_params = [];
            if ($date_from !== '') { $date_where .= ' AND t.date >= ?'; $date_params[] = $date_from; }
            if ($date_to   !== '') { $date_where .= ' AND t.date <= ?'; $date_params[] = $date_to;   }

            // — Gastos directos en la tarjeta —
            $sql_expenses = "
                SELECT
                    t.id,
                    t.date,
                    t.description,
                    t.amount,
                    t.original_currency          AS currency,
                    t.converted_amount_dop,
                    NULL                         AS payment_usd_amount,
                    NULL                         AS payment_dop_amount,
                    'expense'                    AS row_type,
                    cat.name                     AS category_name
                FROM transactions t
                LEFT JOIN categories cat ON t.category_id = cat.id
                WHERE t.user_id    = ?
                  AND t.account_id = ?
                  AND t.type       = 'expense'
                  AND (t.payment_usd_amount IS NULL OR t.payment_usd_amount = 0)
                  AND (t.payment_dop_amount IS NULL OR t.payment_dop_amount = 0)
                {$date_where}
            ";
            $params_expenses = array_merge([$user_id, $card_id], $date_params);

            // — Créditos / devoluciones / cashback (income vinculado a la tarjeta) —
            $sql_credits = "
                SELECT
                    t.id,
                    t.date,
                    t.description,
                    t.amount,
                    t.original_currency          AS currency,
                    t.converted_amount_dop,
                    NULL                         AS payment_usd_amount,
                    NULL                         AS payment_dop_amount,
                    'credit'                     AS row_type,
                    cat.name                     AS category_name
                FROM transactions t
                LEFT JOIN categories cat ON t.category_id = cat.id
                WHERE t.user_id    = ?
                  AND t.account_id = ?
                  AND t.type       = 'income'
                {$date_where}
            ";
            $params_credits = array_merge([$user_id, $card_id], $date_params);

            // — Pagos a la tarjeta vinculados por transfer_to_account = card_id —
            $sql_payments = "
                SELECT
                    t.id,
                    t.date,
                    t.description,
                    t.amount,
                    COALESCE(t.original_currency, 'DOP') AS currency,
                    t.converted_amount_dop,
                    t.payment_usd_amount,
                    t.payment_dop_amount,
                    'payment' AS row_type,
                    NULL      AS category_name
                FROM transactions t
                WHERE t.user_id             = ?
                  AND t.transfer_to_account = ?
                  AND t.type                = 'expense'
                {$date_where}
            ";
            $params_payments = array_merge([$user_id, $card_id], $date_params);

            // Seleccionar conjunto según filtro de tipo
            if ($type_filter === 'expense') {
                $sql    = $sql_expenses . " ORDER BY date DESC, id DESC LIMIT 200";
                $params = $params_expenses;
            } elseif ($type_filter === 'credit') {
                $sql    = $sql_credits . " ORDER BY date DESC, id DESC LIMIT 200";
                $params = $params_credits;
            } elseif ($type_filter === 'payment') {
                $sql    = $sql_payments . " ORDER BY date DESC, id DESC LIMIT 200";
                $params = $params_payments;
            } else {
                $sql = "
                    SELECT * FROM (
                        {$sql_expenses}
                        UNION ALL
                        {$sql_credits}
                        UNION ALL
                        {$sql_payments}
                    ) combined
                    ORDER BY date DESC, id DESC
                    LIMIT 200
                ";
                $params = array_merge($params_expenses, $params_credits, $params_payments);
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Balance acumulado en orden cronológico inverso
            $stmtBal = $pdo->prepare("SELECT balance_usd, balance_dop FROM accounts WHERE id = ?");
            $stmtBal->execute([$card_id]);
            $currentBal  = $stmtBal->fetch(PDO::FETCH_ASSOC);
            $running_usd = (float) $currentBal['balance_usd'];
            $running_dop = (float) $currentBal['balance_dop'];

            foreach ($transactions as &$t) {
                $t['currency_symbol'] = $t['currency'] === 'USD' ? '$' : 'RD$';

                if ($t['row_type'] === 'expense') {
                    // Gasto: incrementó la deuda → restar hacia atrás
                    if ($t['currency'] === 'USD') {
                        $t['balance_after'] = $running_usd;
                        $running_usd = round($running_usd - (float) $t['amount'], 2);
                    } else {
                        $t['balance_after'] = $running_dop;
                        $running_dop = round($running_dop - (float) $t['amount'], 2);
                    }
                } elseif ($t['row_type'] === 'credit') {
                    // Crédito: redujo la deuda sin pasar por cuenta → sumar hacia atrás
                    if ($t['currency'] === 'USD') {
                        $t['balance_after'] = $running_usd;
                        $running_usd = round($running_usd + (float) $t['amount'], 2);
                    } else {
                        $t['balance_after'] = $running_dop;
                        $running_dop = round($running_dop + (float) $t['amount'], 2);
                    }
                } else {
                    // Pago: redujo la deuda en USD y/o DOP de la tarjeta → sumar hacia atrás cada parte.
                    // 'amount' es lo debitado de la cuenta (puede ser US$ o RD$); el saldo mostrado es el de la tarjeta.
                    $pu = (float) ($t['payment_usd_amount'] ?? 0);
                    $pd = (float) ($t['payment_dop_amount'] ?? 0);
                    if ($pd > 0 || $pu <= 0) { $t['balance_after'] = $running_dop; $t['balance_symbol'] = 'RD$'; }
                    else                     { $t['balance_after'] = $running_usd; $t['balance_symbol'] = '$'; }
                    $running_usd = round($running_usd + $pu, 2);
                    $running_dop = round($running_dop + $pd, 2);
                }
            }
            unset($t);

            echo json_encode([
                'success'      => true,
                'transactions' => $transactions,
                'card_name'    => $card['name'],
            ]);
            break;

        // ============================================
        // ELIMINAR TRANSACCIÓN DE TARJETA (≤ 3 días)
        // ============================================
        case 'delete_card_transaction':
            card_delete_transaction($pdo, (int) $user_id, (int) ($_POST['card_id'] ?? 0), (int) ($_POST['transaction_id'] ?? 0));
            json_ok('Transacción eliminada y balances restaurados correctamente.');

        default:
            throw new Exception("Acción '{$action}' no reconocida.");
    }

} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'cards');
}

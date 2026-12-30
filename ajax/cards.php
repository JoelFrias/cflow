<?php
// ajax/cards.php - Maneja todas las operaciones relacionadas con tarjetas (debit y credit) y sus transacciones asociadas.

require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['transactions', 'cards']);

try {
    switch ($action) {

        // ============================================
        // OBTENER TODAS LAS TARJETAS + RESUMEN
        // ============================================
        case 'get_cards':
            json_data(card_list($pdo, $user_id));

        // ============================================
        // CREAR TARJETA
        // ============================================
        case 'create_card':
            $card = card_create($pdo, (int) $user_id, trim($_POST['name'] ?? ''), trim($_POST['type'] ?? ''),
                $_POST['credit_limit_usd'] ?? null, $_POST['credit_limit_dop'] ?? null,
                $_POST['initial_usd'] ?? 0, $_POST['initial_dop'] ?? 0, $_POST['cut_day'] ?? null, $_POST['due_day'] ?? null);
            json_ok('Tarjeta creada correctamente.', ['card' => $card]);

        case 'edit_card':
            card_update($pdo, (int) $user_id, (int) ($_POST['card_id'] ?? 0), trim($_POST['name'] ?? ''), trim($_POST['type'] ?? ''),
                $_POST['credit_limit_usd'] ?? null, $_POST['credit_limit_dop'] ?? null,
                $_POST['cut_day'] ?? null, $_POST['due_day'] ?? null, $_POST['color'] ?? null);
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
            json_data(card_history($pdo, $user_id, (int) ($_POST['card_id'] ?? 0), trim($_POST['date_from'] ?? ''),
                trim($_POST['date_to'] ?? ''), trim($_POST['type'] ?? '')));

        // ============================================
        // ELIMINAR TRANSACCIÓN DE TARJETA (≤ 3 días)
        // ============================================
        case 'delete_card_transaction':
            card_delete_transaction($pdo, (int) $user_id, (int) ($_POST['card_id'] ?? 0), (int) ($_POST['transaction_id'] ?? 0));
            json_ok('Transacción eliminada y balances restaurados correctamente.');

        default:
            ajax_unknown_action();
    }

} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'cards');
}

<?php
// ajax/adjustments.php — Ajustes de saldos (lógica en lib/adjustments.php). Solo POST.
require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['transactions', 'cards', 'adjustments'], ['post_only' => true]);

try {
    switch ($action) {
        case 'get_data':
            $st = $pdo->prepare("
                SELECT a.id, a.name, a.type, a.currency_code, a.balance, c.symbol
                FROM   accounts a JOIN currencies c ON c.code = a.currency_code
                WHERE  a.user_id = ? AND a.type IN ('cash', 'bank', 'wallet') AND a.is_active = 1
                ORDER  BY a.type, a.name");
            $st->execute([$user_id]);
            $accounts = $st->fetchAll(PDO::FETCH_ASSOC);

            $st = $pdo->prepare("
                SELECT id, name, type, balance_usd, balance_dop
                FROM   accounts
                WHERE  user_id = ? AND type IN ('debit_card', 'credit_card') AND is_active = 1
                ORDER  BY name");
            $st->execute([$user_id]);
            json_ok('Datos cargados', [
                'accounts' => $accounts,
                'cards'    => $st->fetchAll(PDO::FETCH_ASSOC),
                'history'  => adjust_list($pdo, $user_id, 200),
            ]);

        case 'adjust_account':
            $r = adjust_account($pdo, $user_id, (int) ($_POST['account_id'] ?? 0), $_POST['new_balance'] ?? '',
                trim($_POST['date'] ?? ''), (string) ($_POST['note'] ?? ''));
            json_ok('Saldo ajustado correctamente.', $r);

        case 'adjust_card':
            $r = adjust_card($pdo, $user_id, (int) ($_POST['card_id'] ?? 0), trim($_POST['currency'] ?? ''), $_POST['new_debt'] ?? '',
                trim($_POST['date'] ?? ''), (string) ($_POST['note'] ?? ''));
            json_ok('Deuda de la tarjeta ajustada correctamente.', $r);

        case 'revert':
            adjust_revert($pdo, $user_id, (int) ($_POST['id'] ?? 0));
            json_ok('Ajuste revertido: el saldo volvió a como estaba.');

        default:
            ajax_unknown_action();
    }
} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'adjustments');
}

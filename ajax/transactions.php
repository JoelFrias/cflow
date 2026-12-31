<?php
// ajax/transactions.php - Maneja operaciones CRUD para transacciones, con filtros y paginación.

require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['transactions']);

try {

    switch ($action) {

        // ============================================================
        // OBTENER TRANSACCIONES CON FILTROS + PAGINACIÓN
        // ============================================================
        case 'get_transactions':
            json_data(tx_list($pdo, $user_id, $_GET));

        // ============================================================
        // OBTENER DATOS PARA MODALES (cuentas, categorías, monedas)
        // ============================================================
        case 'get_form_data':
            json_data(tx_form_data($pdo, $user_id));

        // ============================================================
        // AGREGAR / ELIMINAR / EDITAR (lógica en lib/transactions.php)
        // ============================================================
        case 'add_transaction':
            $in  = tx_read_input($pdo, $user_id, $_POST);
            $res = tx_create($pdo, $user_id, $in);
            $symbol = getCurrencySymbol($res['original_currency']);
            json_ok('Transacción registrada por ' . $symbol . ' ' . number_format($in['amount'], 2)
                    . ($res['tax'] > 0 ? ', más ' . $symbol . ' ' . number_format($res['tax'], 2) . ' de impuesto' : ''),
                    ['new_id' => $res['id']]);

        case 'delete_transaction':
            $delete_id = (int) ($_POST['transaction_id'] ?? 0);
            if ($delete_id <= 0) throw new ApiException('ID de transacción inválido.');
            tx_delete($pdo, $user_id, $delete_id);
            json_ok('Transacción eliminada correctamente.', ['transaction_id' => $delete_id]);

        case 'edit_transaction':
            $transaction_id = (int) ($_POST['transaction_id'] ?? 0);
            if ($transaction_id <= 0) throw new ApiException('ID de transacción inválido.');
            $in  = tx_read_input($pdo, $user_id, $_POST);
            $res = tx_update($pdo, $user_id, $transaction_id, $in);
            json_ok('Transacción actualizada: ' . getCurrencySymbol($res['original_currency']) . ' ' . number_format($in['amount'], 2),
                    ['transaction_id' => $transaction_id]);

        // ============================================================
        // ACCIÓN NO RECONOCIDA
        // ============================================================
        default:
            ajax_unknown_action();
    }

} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'transactions.php');
}

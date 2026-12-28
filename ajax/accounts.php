<?php
// ajax/accounts.php - Maneja operaciones CRUD para cuentas y obtiene transacciones relacionadas

require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['accounts']);

try {
    switch ($action) {

        // ========== OBTENER CUENTAS ==========
        case 'get_accounts':
            $stmt = $pdo->prepare("
                SELECT a.*, c.symbol, c.name as currency_name
                FROM accounts a
                JOIN currencies c ON a.currency_code = c.code
                WHERE a.user_id = ? AND a.type IN ('cash', 'bank', 'wallet')
                ORDER BY a.type, a.name
            ");
            $stmt->execute([$user_id]);
            $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Totales por moneda (no se convierten entre sí: no hay tasa de cambio)
            $totals = ['DOP' => 0.0, 'USD' => 0.0];
            foreach ($accounts as $acc) {
                $totals[$acc['currency_code']] = ($totals[$acc['currency_code']] ?? 0) + (float) $acc['balance'];
            }

            json_ok('Cuentas cargadas', [
                'accounts'  => $accounts,
                'total_dop' => round($totals['DOP'], 2),
                'total_usd' => round($totals['USD'], 2),
            ]);

        // ========== CREAR / ACTUALIZAR / ELIMINAR (lib/accounts.php) ==========
        case 'create_account':
            $cur = trim($_POST['currency_code'] ?? '');
            $acc = account_create($pdo, $user_id, trim($_POST['name'] ?? ''), trim($_POST['type'] ?? ''), $cur, money_in($_POST['initial_balance'] ?? 0));
            json_ok("Cuenta creada exitosamente en {$cur}.", ['account' => $acc]);

        case 'update_account':
            $acc = account_update($pdo, $user_id, (int) ($_POST['account_id'] ?? 0), trim($_POST['name'] ?? ''),
                trim($_POST['type'] ?? ''), trim($_POST['currency_code'] ?? ''));
            json_ok('Cuenta actualizada correctamente.', ['account' => $acc]);

        case 'delete_account':
            $name = account_delete($pdo, $user_id, (int) ($_POST['account_id'] ?? 0));
            json_ok("Cuenta '{$name}' eliminada exitosamente.");

        default:
            ajax_unknown_action();
    }

} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'accounts');
}

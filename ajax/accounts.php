<?php
// ajax/accounts.php - Maneja operaciones CRUD para cuentas y obtiene transacciones relacionadas

require_once '../config/database.php';
require_once '../lib/security.php';
require_once '../lib/money.php';
require_once '../lib/api.php';
require_once '../lib/accounts.php';
csrf_enforce();

// Configurar cabeceras y manejo de errores
header('Content-Type: application/json');
ini_set('display_errors', 0);
error_reporting(E_ALL);

// Función auxiliar para respuestas JSON
function jsonResponse($success, $message, $extra = []) {
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
    exit;
}

// Verificar autenticación
if (!isset($_SESSION['user_id'])) {
    jsonResponse(false, 'Sesión no iniciada');
}
$user_id = $_SESSION['user_id'];

// Obtener acción
$action = $_POST['action'] ?? $_GET['action'] ?? '';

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

            jsonResponse(true, 'Cuentas cargadas', [
                'accounts'  => $accounts,
                'total_dop' => round($totals['DOP'], 2),
                'total_usd' => round($totals['USD'], 2),
            ]);
            break;

        // ========== CREAR / ACTUALIZAR / ELIMINAR (lib/accounts.php) ==========
        case 'create_account':
            $cur = trim($_POST['currency_code'] ?? '');
            $acc = account_create($pdo, (int) $user_id, trim($_POST['name'] ?? ''), trim($_POST['type'] ?? ''), $cur, money_in($_POST['initial_balance'] ?? 0));
            jsonResponse(true, "Cuenta creada exitosamente en {$cur}.", ['account' => $acc]);

        case 'update_account':
            $acc = account_update($pdo, (int) $user_id, (int) ($_POST['account_id'] ?? 0), trim($_POST['name'] ?? ''),
                trim($_POST['type'] ?? ''), trim($_POST['currency_code'] ?? ''));
            jsonResponse(true, 'Cuenta actualizada correctamente.', ['account' => $acc]);

        case 'delete_account':
            $name = account_delete($pdo, (int) $user_id, (int) ($_POST['account_id'] ?? 0));
            jsonResponse(true, "Cuenta '{$name}' eliminada exitosamente.");

        default:
            jsonResponse(false, "Acción '{$action}' no reconocida.");
    }

} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'accounts');
}

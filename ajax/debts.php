<?php
// ajax/debts.php — Operaciones CRUD sobre deudas y sus pagos.
// Versión refactorizada: transacciones atómicas en todos los escritos,
// validaciones más estrictas y eliminación segura con reversión contable.

require_once '../config/database.php';
require_once '../lib/security.php';
require_once '../lib/money.php';
require_once '../lib/api.php';
require_once '../lib/transactions.php';
require_once '../lib/debts.php';
csrf_enforce();

header('Content-Type: application/json');

redirectIfNotLoggedIn();

$user_id = (int) $_SESSION['user_id'];
$action  = $_POST['action'] ?? $_GET['action'] ?? '';

// ─── helper: respuesta de error sin repetir código ───────────────────────────
function fail(string $msg, string $full = ''): never
{
    echo json_encode([
        'success'      => false,
        'message'      => $msg
    ]);
    exit;
}

try {
    switch ($action) {

        // ====================================================================
        // LISTAR DEUDAS + CUENTAS DISPONIBLES
        // ====================================================================
        case 'get_debts':
            $stmt = $pdo->prepare("
                SELECT *,
                       GREATEST(0, total_amount - paid_amount) AS pending
                FROM   debts
                WHERE  user_id = ?
                ORDER  BY due_date ASC
            ");
            $stmt->execute([$user_id]);
            $debts = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Solo cuentas operativas en DOP (no tarjetas)
            $stmt2 = $pdo->prepare("
                SELECT a.id, a.name, a.balance, a.type, c.symbol
                FROM   accounts    a
                JOIN   currencies  c ON a.currency_code = c.code
                WHERE  a.user_id       = ?
                AND    a.currency_code = 'DOP'
                AND    a.type NOT IN ('debit_card', 'credit_card')
                ORDER  BY a.name
            ");
            $stmt2->execute([$user_id]);
            $accounts = $stmt2->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success'  => true,
                'debts'    => $debts,
                'accounts' => $accounts,
            ]);
            break;

        // ====================================================================
        // REGISTRAR DEUDA
        // ====================================================================
        case 'add_debt':
            $id = debt_create($pdo, $user_id, trim($_POST['creditor'] ?? ''), money_in($_POST['total_amount'] ?? 0),
                (float) ($_POST['interest_rate'] ?? 0), trim($_POST['due_date'] ?? '') ?: null);
            json_ok('Deuda registrada correctamente.', ['debt_id' => $id]);

        // ====================================================================
        // PAGAR / ELIMINAR (lib/debts.php)
        // ====================================================================
        case 'pay_debt':
            $amount = money_in($_POST['amount'] ?? 0);
            $r = debt_pay($pdo, $user_id, (int) ($_POST['debt_id'] ?? 0), (int) ($_POST['account_id'] ?? 0), $amount,
                trim($_POST['payment_date'] ?? date('Y-m-d')));
            json_ok('Se pagaron RD$ ' . number_format($amount, 2) . ' correctamente.', $r);

        case 'delete_debt':
            $debt_id = (int) ($_POST['debt_id'] ?? 0);
            $n = debt_delete($pdo, $user_id, $debt_id);
            json_ok('Deuda eliminada y pagos revertidos correctamente.', ['debt_id' => $debt_id, 'payments_reverted' => $n]);

        // ====================================================================
        // HISTORIAL DE PAGOS DE UNA DEUDA
        // ====================================================================
        case 'get_payment_history':
            $debt_id   = (int)   ($_GET['debt_id']   ?? $_POST['debt_id']   ?? 0);
            $date_from = trim($_GET['date_from'] ?? $_POST['date_from'] ?? '');
            $date_to   = trim($_GET['date_to']   ?? $_POST['date_to']   ?? '');

            if (!$debt_id) fail('ID de deuda inválido.');

            // Validar fechas si se enviaron
            foreach (['date_from' => $date_from, 'date_to' => $date_to] as $field => $val) {
                if ($val !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
                    fail("Formato de $field incorrecto (esperado YYYY-MM-DD).");
                }
            }

            // Verificar propiedad
            $stmt = $pdo->prepare("
                SELECT creditor FROM debts WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$debt_id, $user_id]);
            $debt_row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$debt_row) fail('Deuda no encontrada.');

            // Construir cláusula WHERE con parámetros posicionales
            $where  = 'dp.debt_id = ?';
            $params = [$debt_id];

            if ($date_from !== '') { $where .= ' AND dp.payment_date >= ?'; $params[] = $date_from; }
            if ($date_to   !== '') { $where .= ' AND dp.payment_date <= ?'; $params[] = $date_to;   }

            $stmt = $pdo->prepare("
                SELECT dp.id,
                       dp.amount,
                       dp.payment_date,
                       dp.currency_code,
                       a.name   AS account_name,
                       c.symbol
                FROM   debt_payments dp
                JOIN   accounts      a ON dp.account_id    = a.id
                JOIN   currencies    c ON dp.currency_code = c.code
                WHERE  {$where}
                ORDER  BY dp.payment_date DESC, dp.id DESC
            ");
            $stmt->execute($params);
            $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success'  => true,
                'creditor' => $debt_row['creditor'],
                'payments' => $payments,
                'total'    => (float) array_sum(array_column($payments, 'amount')),
            ]);
            break;

        case 'delete_payment':
            $r = debt_delete_payment($pdo, $user_id, (int) ($_POST['payment_id'] ?? 0));
            json_ok('Pago de RD$ ' . number_format($r['amount'], 2) . ' revertido correctamente.',
                ['payment_id' => (int) $_POST['payment_id'], 'debt_id' => $r['debt_id'], 'new_paid' => $r['new_paid']]);

        // ====================================================================
        // EDITAR DEUDA / CARGOS DE INTERÉS (lógica en lib/debts.php)
        // ====================================================================
        case 'edit_debt':
            debt_update($pdo, $user_id, (int) ($_POST['debt_id'] ?? 0), trim($_POST['creditor'] ?? ''),
                money_in($_POST['total_amount'] ?? 0), (float) ($_POST['interest_rate'] ?? 0),
                trim($_POST['due_date'] ?? '') ?: null);
            json_ok('Deuda actualizada.');

        case 'add_charge':
            debt_add_charge($pdo, $user_id, (int) ($_POST['debt_id'] ?? 0), money_in($_POST['amount'] ?? 0),
                trim($_POST['charge_date'] ?? date('Y-m-d')), trim($_POST['note'] ?? ''));
            json_ok('Cargo registrado: se sumó al total de la deuda.');

        case 'delete_charge':
            debt_delete_charge($pdo, $user_id, (int) ($_POST['charge_id'] ?? 0));
            json_ok('Cargo eliminado.');

        case 'get_charges':
            $st = $pdo->prepare("SELECT c.id, c.amount, c.charge_date, c.note FROM debt_charges c
                                 JOIN debts d ON d.id = c.debt_id WHERE c.debt_id = ? AND d.user_id = ?
                                 ORDER BY c.charge_date DESC, c.id DESC");
            $st->execute([(int) ($_GET['debt_id'] ?? $_POST['debt_id'] ?? 0), $user_id]);
            json_ok('', ['charges' => $st->fetchAll(PDO::FETCH_ASSOC)]);

        default:
            fail("Acción '{$action}' no reconocida.");
    }

} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'debts');
}

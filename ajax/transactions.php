<?php
// ajax/transactions.php - Maneja operaciones CRUD para transacciones, con filtros y paginación.

require_once '../config/database.php';
require_once '../lib/security.php';
csrf_enforce();
require_once '../lib/money.php';
require_once '../lib/api.php';
require_once '../lib/transactions.php';

header('Content-Type: application/json');

redirectIfNotLoggedIn();

$user_id = (int) $_SESSION['user_id'];
$action  = trim($_POST['action'] ?? $_GET['action'] ?? '');

// Tipos de transacción válidos (única fuente de verdad)
const VALID_TYPES = ['income', 'expense', 'transfer'];
try {

    switch ($action) {

        // ============================================================
        // OBTENER TRANSACCIONES CON FILTROS + PAGINACIÓN
        // ============================================================
        case 'get_transactions':
            $filter_account    = !empty($_GET['filter_account'])   ? (int)   $_GET['filter_account']   : null;
            $filter_category   = !empty($_GET['filter_category'])  ? (int)   $_GET['filter_category']  : null;
            $filter_type       = !empty($_GET['filter_type'])      ? trim($_GET['filter_type'])         : null;
            $filter_min_amount = (isset($_GET['filter_min_amount']) && $_GET['filter_min_amount'] !== '')
                                    ? (float) $_GET['filter_min_amount'] : null;
            $filter_max_amount = (isset($_GET['filter_max_amount']) && $_GET['filter_max_amount'] !== '')
                                    ? (float) $_GET['filter_max_amount'] : null;
            $filter_date_from  = !empty($_GET['filter_date_from']) ? trim($_GET['filter_date_from'])    : null;
            $filter_date_to    = !empty($_GET['filter_date_to'])   ? trim($_GET['filter_date_to'])      : null;
            $filter_search     = !empty($_GET['filter_search'])    ? trim($_GET['filter_search'])       : null;

            // Validar fechas de filtro si se proporcionan
            if ($filter_date_from && !valid_date($filter_date_from)) {
                throw new Exception('El formato de fecha de inicio no es válido (YYYY-MM-DD).');
            }
            if ($filter_date_to && !valid_date($filter_date_to)) {
                throw new Exception('El formato de fecha de fin no es válido (YYYY-MM-DD).');
            }
            if ($filter_date_from && $filter_date_to && $filter_date_from > $filter_date_to) {
                throw new Exception('La fecha de inicio no puede ser posterior a la fecha de fin.');
            }

            $allowed_limits = [10, 25, 50, 100];
            $req_limit = (int) ($_GET['limit'] ?? 10);
            $limit  = in_array($req_limit, $allowed_limits, true) ? $req_limit : 10;
            $page   = max(1, (int) ($_GET['page'] ?? 1));
            $offset = ($page - 1) * $limit;

            // Construir WHERE dinámico
            $where  = ['t.user_id = ?'];
            $params = [$user_id];

            if ($filter_account !== null) {
                $where[]  = 't.account_id = ?';
                $params[] = $filter_account;
            }
            if ($filter_category !== null) {
                $where[]  = 't.category_id = ?';
                $params[] = $filter_category;
            }
            if ($filter_type !== null && in_array($filter_type, VALID_TYPES, true)) {
                $where[]  = 't.type = ?';
                $params[] = $filter_type;
            }
            if ($filter_min_amount !== null) {
                $where[]  = 't.converted_amount_dop >= ?';
                $params[] = $filter_min_amount;
            }
            if ($filter_max_amount !== null) {
                $where[]  = 't.converted_amount_dop <= ?';
                $params[] = $filter_max_amount;
            }
            if ($filter_date_from) {
                $where[]  = 't.date >= ?';
                $params[] = $filter_date_from;
            }
            if ($filter_date_to) {
                $where[]  = 't.date <= ?';
                $params[] = $filter_date_to;
            }
            if ($filter_search !== null && $filter_search !== '') {
                $where[]  = '(t.description LIKE ? OR a.name LIKE ? OR c.name LIKE ?)';
                $like     = '%' . $filter_search . '%';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }

            $where_clause = implode(' AND ', $where);

            // Contar total de registros
            $count_stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM transactions t
                LEFT JOIN accounts a   ON t.account_id  = a.id
                LEFT JOIN categories c ON t.category_id = c.id
                WHERE {$where_clause}
            ");
            $count_stmt->execute($params);
            $total_records = (int) $count_stmt->fetchColumn();
            $total_pages   = $total_records > 0 ? (int) ceil($total_records / $limit) : 1;

            // Listar con paginación
            // ta = cuenta destino de transferencia
            $list_stmt = $pdo->prepare("
                SELECT t.*,
                       a.name         AS account_name,
                       a.type         AS account_type,
                       a.currency_code,
                       c.name         AS category_name,
                       curr.symbol,
                       ta.name        AS transfer_to_account_name
                FROM transactions t
                LEFT JOIN accounts   a    ON t.account_id          = a.id
                LEFT JOIN categories c    ON t.category_id         = c.id
                LEFT JOIN currencies curr ON t.original_currency   = curr.code
                LEFT JOIN accounts   ta   ON t.transfer_to_account = ta.id
                WHERE {$where_clause}
                ORDER BY t.date DESC, t.id DESC
                LIMIT ? OFFSET ?
            ");

            // Bind de parámetros de filtro
            $i = 1;
            foreach ($params as $p) {
                $list_stmt->bindValue($i++, $p, is_int($p) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $list_stmt->bindValue($i++, $limit,  PDO::PARAM_INT);
            $list_stmt->bindValue($i,   $offset, PDO::PARAM_INT);
            $list_stmt->execute();
            $transactions = $list_stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success'       => true,
                'transactions'  => $transactions,
                'total_records' => $total_records,
                'total_pages'   => $total_pages,
                'page'          => $page,
                'limit'         => $limit,
            ]);
            break;

        // ============================================================
        // OBTENER DATOS PARA MODALES (cuentas, categorías, monedas)
        // ============================================================
        case 'get_form_data':
            $stmt_accounts = $pdo->prepare("
                SELECT a.*, c.symbol
                FROM accounts a
                JOIN currencies c ON a.currency_code = c.code
                WHERE a.user_id = ?
                  AND a.type NOT IN ('debit_card', 'credit_card')
                ORDER BY a.name ASC
            ");
            $stmt_accounts->execute([$user_id]);
            $accounts = $stmt_accounts->fetchAll(PDO::FETCH_ASSOC);

            $stmt_cats = $pdo->prepare("
                SELECT *, type AS category_type
                FROM categories
                WHERE (user_id = ? OR is_global = 1)
                AND type     IN ('income', 'expense')
                AND is_active = 1
                ORDER BY is_global ASC, type ASC, name ASC
            ");
            $stmt_cats->execute([$user_id]);
            $all_cats = $stmt_cats->fetchAll(PDO::FETCH_ASSOC);

            // Separar en PHP (evita dos round-trips a la BD)
            $income_categories  = array_values(array_filter($all_cats, fn($c) => $c['type'] === 'income'));
            $expense_categories = array_values(array_filter($all_cats, fn($c) => $c['type'] === 'expense'));

            $all_currencies = $pdo->query("SELECT * FROM currencies ORDER BY code ASC")
                                  ->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success'            => true,
                'accounts'           => $accounts,
                'income_categories'  => $income_categories,
                'expense_categories' => $expense_categories,
                'currencies'         => $all_currencies,
            ]);
            break;

        // ============================================================
        // AGREGAR / ELIMINAR / EDITAR (lógica en lib/transactions.php)
        // ============================================================
        case 'add_transaction':
            $in  = tx_read_input($pdo, $user_id, $_POST);
            $res = tx_create($pdo, $user_id, $in);
            json_ok('Transacción registrada por ' . getCurrencySymbol($res['original_currency']) . ' ' . number_format($in['amount'], 2),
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
            $safe = htmlspecialchars($action, ENT_QUOTES, 'UTF-8');
            throw new Exception("Acción '{$safe}' no reconocida.");
    }

} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'transactions.php');
}

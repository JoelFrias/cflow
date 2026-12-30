<?php
// ajax/dashboard.php — Datos del Inicio (JSON). Solo recibe y responde: las consultas están en lib/dashboard.php.

require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['recurring', 'dashboard']);

// Este endpoint no escribe en la sesión: se suelta su candado para que no frene otras peticiones del mismo usuario.
session_write_close();

$now    = dash_client_now($_POST['today'] ?? null);
$period = $_POST['period'] ?? $_GET['period'] ?? 'current_month';
[$date_from, $date_to] = dash_resolve_range($period, $_POST['date_from'] ?? null, $_POST['date_to'] ?? null, $now);

try {
    switch ($action) {
        // Lo que usa el Inicio (una petición por pantalla visible)
        case 'get_summary':              json_data(dash_summary($pdo, $user_id, $date_from, $date_to));
        case 'get_charts':               json_data(dash_charts($pdo, $user_id, $date_from, $date_to, $now->format('Y-m-d')));
        // Sueltas: las siguen usando las páginas que quedaron abiertas en un teléfono antes de desplegar
        case 'get_kpis':                 json_data(dash_kpis($pdo, $user_id, $date_from, $date_to));
        case 'get_expenses_by_category': json_data(dash_expenses_by_category($pdo, $user_id, $date_from, $date_to));
        case 'get_balance_trend':        json_data(dash_balance_trend($pdo, $user_id, $date_from, $date_to));
        case 'get_recent_transactions':  json_data(dash_recent_transactions($pdo, $user_id, $date_from, $date_to));
        case 'get_cashflow_chart':       json_data(dash_cashflow($pdo, $user_id, $date_from));
        case 'get_debts':                json_data(dash_debts($pdo, $user_id));
        case 'get_reminders':            json_data(dash_reminders($pdo, $user_id));
        case 'get_savings_goals':        json_data(dash_savings_goals($pdo, $user_id));
        case 'get_accounts':             json_data(dash_accounts($pdo, $user_id));
        case 'get_budgets':              json_data(dash_budgets($pdo, $user_id));
        case 'get_upcoming_recurring':   json_data(dash_upcoming_recurring($pdo, $user_id));
        default:                         ajax_unknown_action();
    }

} catch (PDOException $e) {
    app_log_exception($e);
    error_log('PDOException [dashboard.php / ' . $action . ']: ' . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine());
    json_fail('Error interno en la base de datos. Inténtalo de nuevo.', [], 500);

} catch (Throwable $e) {
    app_log_exception($e);
    error_log('Exception [dashboard.php / ' . $action . ']: ' . $e->getMessage());
    json_fail('No se pudieron cargar los datos. Inténtalo de nuevo.', [], 500);
}

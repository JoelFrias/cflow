<?php
// ajax/account_report.php — Datos de la pantalla de una cuenta o tarjeta (lib/account_report.php). Solo lee.
require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['recurring', 'dashboard', 'account_report'], ['post_only' => true]);

// Este endpoint no escribe en la sesión: se suelta su candado para que no frene otras peticiones del mismo usuario.
session_write_close();

$today    = DateTimeImmutable::createFromMutable(dash_client_now($_POST['today'] ?? null));
$id       = (int) ($_POST['id'] ?? 0);
$period   = (string) ($_POST['period'] ?? '6m');
$currency = $_POST['currency'] ?? null;

try {
    switch ($action) {
        case 'report':
            json_data(report_build($pdo, $user_id, $id, $period, $currency, $today));
        case 'movements':
            json_data(report_page($pdo, $user_id, $id, $period, $currency,
                (string) ($_POST['filter'] ?? 'all'), (int) ($_POST['page'] ?? 1), $today));
        default:
            ajax_unknown_action();
    }
} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'account_report');
}

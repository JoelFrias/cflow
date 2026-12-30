<?php
// ajax/suggestions.php — Envía un reporte de error o una sugerencia (lib/suggestions.php).
require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['suggestions'], ['post_only' => true]);

try {
    switch ($action) {
        case 'send':
            suggestion_send($pdo, $user_id, (string) ($_POST['type'] ?? ''), (string) ($_POST['message'] ?? ''),
                (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            json_ok('¡Gracias! Tu mensaje fue enviado.');
        default:
            ajax_unknown_action();
    }
} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'suggestions');
}

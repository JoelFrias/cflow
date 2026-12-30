<?php
// ajax/client_error.php — Errores de JavaScript de la app (assets/js/error-report.js), para verlos en el panel.
require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot([], ['post_only' => true]);

const CLIENT_ERRORS_PER_SESSION = 10;   // una página rota no debe llenar la tabla

try {
    switch ($action) {
        case 'report':
            $_SESSION['client_errors'] = ($_SESSION['client_errors'] ?? 0) + 1;
            if ($_SESSION['client_errors'] <= CLIENT_ERRORS_PER_SESSION) {
                $message  = mb_substr(trim((string) ($_POST['message'] ?? '')), 0, 500);
                // de la traza solo las líneas de código: la primera suele repetir el mensaje
                $frames   = preg_grep('/^\s*at |@/', explode("\n", mb_substr((string) ($_POST['trace'] ?? ''), 0, 1500)));
                $location = preg_replace('/[?#][^:]*/', '', mb_substr((string) ($_POST['location'] ?? ''), 0, 255));
                if ($message !== '') app_error_record('js', $message, $location, app_log_scrub_frames(implode("\n", $frames)));
            }
            json_ok();
        default:
            ajax_unknown_action();
    }
} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'client_error');
}

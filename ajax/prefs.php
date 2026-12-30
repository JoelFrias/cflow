<?php
// ajax/prefs.php — Guarda las preferencias de quien usa la app (lib/prefs.php).
require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['prefs', 'changelog'], ['post_only' => true]);

try {
    $prefs = prefs_get($pdo, $user_id);
    switch ($action) {
        case 'close_note':
            $new = prefs_close_note($prefs ?? [], (string) ($_POST['note'] ?? ''));
            break;
        case 'save_dashboard':
            $new = prefs_dashboard($prefs ?? [], (string) ($_POST['layout'] ?? ''));
            break;
        case 'seen_news':
            $new = prefs_seen_news($prefs ?? [], $_POST['n'] ?? '', changelog_latest());
            break;
        default:
            ajax_unknown_action();
    }
    if ($prefs !== null) prefs_save($pdo, $user_id, $new);
    json_data(['stored' => $prefs !== null]);
} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'prefs');
}

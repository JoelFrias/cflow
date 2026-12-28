<?php
// ajax/reminders.php — Recordatorios (lógica en lib/reminders.php). Solo POST.
require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['recurring', 'reminders'], ['post_only' => true]);

try {
    switch ($action) {
        case 'add':
            $interval = isset($_POST['is_recurring']) ? trim($_POST['recurrence'] ?? '') : null;
            $rem = reminder_create($pdo, $user_id, trim($_POST['title'] ?? ''), trim($_POST['description'] ?? ''),
                trim($_POST['reminder_date'] ?? ''), $interval === '' ? 'monthly' : $interval);
            json_ok('Recordatorio creado correctamente', ['reminder' => $rem]);

        case 'complete':
            $r = reminder_complete($pdo, $user_id, (int) ($_POST['id'] ?? 0));
            json_ok($r['next'] ? 'Completado. Se programó el siguiente para el ' . date('d/m/Y', strtotime($r['next']['reminder_date'])) . '.'
                               : 'Recordatorio marcado como completado',
                    ['reminder' => $r['completed'], 'next' => $r['next']]);

        case 'delete':
            $id = (int) ($_POST['id'] ?? 0);
            reminder_delete($pdo, $user_id, $id);
            json_ok('Recordatorio eliminado correctamente', ['id' => $id]);

        default:
            ajax_unknown_action();
    }
} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'reminders');
}

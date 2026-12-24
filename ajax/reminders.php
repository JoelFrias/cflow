<?php
// ajax/reminders.php — Recordatorios (lógica en lib/reminders.php). Solo POST.
require_once '../config/database.php';
require_once '../lib/security.php';
csrf_enforce();
require_once '../lib/api.php';
require_once '../lib/recurring.php';
require_once '../lib/reminders.php';

header('Content-Type: application/json');
redirectIfNotLoggedIn();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_fail('Método no permitido. Use POST.', [], 405);

$user_id = (int) $_SESSION['user_id'];
$action  = $_POST['action'] ?? '';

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
            throw new ApiException('Acción desconocida.');
    }
} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'reminders');
}

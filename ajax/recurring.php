<?php
// ajax/recurring.php — Transacciones recurrentes (lógica en lib/recurring.php).
require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['transactions', 'recurring']);

try {
    switch ($action) {
        case 'list':
            $st = $pdo->prepare("
                SELECT r.*, a.name AS account_name, a.currency_code, c.name AS category_name
                FROM recurring_transactions r
                JOIN accounts a ON a.id = r.account_id
                JOIN categories c ON c.id = r.category_id
                WHERE r.user_id = ? ORDER BY r.is_active DESC, r.next_date");
            $st->execute([$user_id]);
            json_ok('', ['rules' => $st->fetchAll(PDO::FETCH_ASSOC)]);

        case 'create':
            $id = recurring_create($pdo, $user_id, $_POST);
            $run = recurring_run_due($pdo, $user_id);      // si empieza hoy o antes, se genera ya
            json_ok('Recurrencia creada.', ['id' => $id, 'generated' => $run['created']]);

        case 'toggle':
            $id = (int) ($_POST['id'] ?? 0);
            $st = $pdo->prepare("UPDATE recurring_transactions SET is_active = 1 - is_active, last_error = NULL
                                 WHERE id = ? AND user_id = ?");
            $st->execute([$id, $user_id]);
            if ($st->rowCount() !== 1) throw new ApiException('Recurrencia no encontrada.');
            json_ok('Estado actualizado.');

        case 'delete':
            $id = (int) ($_POST['id'] ?? 0);
            $st = $pdo->prepare("DELETE FROM recurring_transactions WHERE id = ? AND user_id = ?");
            $st->execute([$id, $user_id]);
            if ($st->rowCount() !== 1) throw new ApiException('Recurrencia no encontrada.');
            json_ok('Recurrencia eliminada. Las transacciones ya generadas se conservan.');

        case 'run_now':
            $run = recurring_run_due($pdo, $user_id);
            json_ok($run['created'] ? "Se generaron {$run['created']} transacción(es)." : 'No hay nada pendiente.', $run);

        default:
            ajax_unknown_action();
    }
} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'recurring.php');
}

<?php
// ajax/budgets.php — Presupuestos mensuales por categoría de gasto (lógica en lib/recurring.php).
require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['transactions', 'recurring']);

try {
    switch ($action) {
        case 'list':
            $month = trim($_GET['month'] ?? '') ?: null;
            $rows  = budgets_status($pdo, $user_id, $month);
            $cats  = $pdo->prepare("SELECT id, name FROM categories
                                    WHERE (user_id = ? OR is_global = 1) AND type = 'expense'
                                      AND is_active = 1 AND is_adjustment = 0 ORDER BY name");
            $cats->execute([$user_id]);
            json_ok('', [
                'budgets'    => $rows,
                'categories' => $cats->fetchAll(PDO::FETCH_ASSOC),
                'total_budget' => round(array_sum(array_column($rows, 'amount_dop')), 2),
                'total_spent'  => round(array_sum(array_column($rows, 'spent')), 2),
            ]);

        case 'set':
            budget_set($pdo, $user_id, (int) ($_POST['category_id'] ?? 0), money_in($_POST['amount'] ?? 0));
            json_ok('Presupuesto guardado.');

        case 'delete':
            $st = $pdo->prepare("DELETE FROM budgets WHERE id = ? AND user_id = ?");
            $st->execute([(int) ($_POST['id'] ?? 0), $user_id]);
            if ($st->rowCount() !== 1) throw new ApiException('Presupuesto no encontrado.');
            json_ok('Presupuesto eliminado.');

        default:
            ajax_unknown_action();
    }
} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'budgets.php');
}

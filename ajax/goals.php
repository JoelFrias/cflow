<?php
// ajax/goals.php — Metas de ahorro (lógica en lib/savings.php).
require_once '../config/database.php';
require_once '../lib/security.php';
csrf_enforce();
require_once '../lib/money.php';
require_once '../lib/api.php';
require_once '../lib/transactions.php';
require_once '../lib/savings.php';

header('Content-Type: application/json');
redirectIfNotLoggedIn();

$user_id = (int) $_SESSION['user_id'];
$action  = trim($_POST['action'] ?? $_GET['action'] ?? '');

function goal_row(PDO $pdo, int $id, int $uid): array
{
    $st = $pdo->prepare("SELECT * FROM savings_goals WHERE id = ? AND user_id = ?");
    $st->execute([$id, $uid]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: throw new ApiException('Meta no encontrada.');
}

try {
    switch ($action) {
        case 'get_goals':
            $st = $pdo->prepare("SELECT * FROM savings_goals WHERE user_id = ? ORDER BY is_completed ASC, deadline ASC");
            $st->execute([$user_id]);
            $acc = $pdo->prepare("SELECT id, name, balance FROM accounts
                                  WHERE user_id = ? AND currency_code = 'DOP' AND is_active = 1
                                    AND type NOT IN ('credit_card','debit_card') ORDER BY name");
            $acc->execute([$user_id]);
            json_ok('', ['goals' => $st->fetchAll(PDO::FETCH_ASSOC), 'accounts' => $acc->fetchAll(PDO::FETCH_ASSOC)]);

        case 'add_goal':
            $name = trim($_POST['name'] ?? '');
            $id   = goal_create($pdo, $user_id, $name, money_in($_POST['target_amount'] ?? 0), trim($_POST['deadline'] ?? ''));
            json_ok("Meta \"{$name}\" creada correctamente.", ['goal' => goal_row($pdo, $id, $user_id)]);

        case 'edit_goal':
            $gid = (int) ($_POST['goal_id'] ?? 0);
            goal_update($pdo, $user_id, $gid, trim($_POST['name'] ?? ''), money_in($_POST['target_amount'] ?? 0), trim($_POST['deadline'] ?? ''));
            json_ok('Meta actualizada.', ['goal' => goal_row($pdo, $gid, $user_id)]);

        case 'add_contribution':
            $gid = (int) ($_POST['goal_id'] ?? 0);
            $amt = money_in($_POST['amount'] ?? 0);
            goal_contribute($pdo, $user_id, $gid, $amt, trim($_POST['contribution_date'] ?? ''),
                trim($_POST['notes'] ?? ''), (int) ($_POST['account_id'] ?? 0) ?: null);
            json_ok('Abono de RD$ ' . number_format($amt, 2) . ' registrado correctamente.', ['updated_goal' => goal_row($pdo, $gid, $user_id)]);

        case 'delete_contribution':
            $gid = goal_delete_contribution($pdo, $user_id, (int) ($_POST['contribution_id'] ?? 0));
            json_ok('Abono revertido.', ['updated_goal' => goal_row($pdo, $gid, $user_id)]);

        case 'get_history':
            $gid = (int) ($_GET['goal_id'] ?? $_POST['goal_id'] ?? 0);
            goal_row($pdo, $gid, $user_id);
            $st = $pdo->prepare("SELECT c.*, a.name AS account_name FROM savings_contributions c
                                 LEFT JOIN accounts a ON a.id = c.account_id
                                 WHERE c.goal_id = ? AND c.user_id = ?
                                 ORDER BY c.contribution_date DESC, c.id DESC");
            $st->execute([$gid, $user_id]);
            json_ok('', ['data' => $st->fetchAll(PDO::FETCH_ASSOC)]);

        case 'delete_goal':
            $gid = (int) ($_POST['goal_id'] ?? 0);
            $pdo->beginTransaction();
            $g = goal_lock($pdo, $user_id, $gid);
            if ((float) $g['current_amount'] > 0) throw new ApiException('Antes de eliminar la meta, revierte sus abonos desde el historial.');
            $pdo->prepare("DELETE FROM savings_goals WHERE id = ? AND user_id = ?")->execute([$gid, $user_id]);
            $pdo->commit();
            json_ok("Meta \"{$g['name']}\" eliminada correctamente.", ['goal_id' => $gid]);

        default:
            throw new ApiException('Acción no reconocida.');
    }
} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'goals');
}

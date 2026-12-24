<?php
// ajax/create_category.php — Alta rápida de categoría (usada desde el modal de transacciones). Lógica en lib/categories.php.
require_once '../config/database.php';
require_once '../lib/security.php';
csrf_enforce();
require_once '../lib/api.php';
require_once '../lib/categories.php';

header('Content-Type: application/json');
redirectIfNotLoggedIn();

$user_id = (int) ($_SESSION['user_id'] ?? 0);

try {
    $parent = isset($_POST['parent_id']) && $_POST['parent_id'] !== '' ? (int) $_POST['parent_id'] : null;
    $c = category_create($pdo, $user_id, trim($_POST['name'] ?? ''), trim($_POST['type'] ?? ''), $parent);
    json_ok('Categoría creada.', ['category_id' => (int) $c['id'], 'name' => $c['name'], 'type' => $c['type'], 'parent_id' => $c['parent_id']]);
} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'create_category');
}

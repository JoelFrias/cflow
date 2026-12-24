<?php
// ajax/categories.php

require_once '../config/database.php';
require_once '../lib/security.php';
csrf_enforce();
require_once '../lib/api.php';
require_once '../lib/categories.php';

header('Content-Type: application/json');

redirectIfNotLoggedIn();

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$action  = $_POST['action'] ?? $_GET['action'] ?? '';

const VALID_TYPES = ['income', 'expense'];

function inTransaction(PDO $pdo): bool
{
    try { return $pdo->inTransaction(); } catch (Throwable) { return false; }
}

try {
    switch ($action) {

        // ============================================
        // OBTENER CATEGORÍAS DEL USUARIO
        // Solo devuelve las categorías propias del
        // usuario (user_id = ?) y excluye siempre
        // las de ajuste/globales del sistema
        // (is_adjustment = 1), ya que esas no deben
        // aparecer ni editarse desde la UI.
        // ============================================
        case 'get_categories':
            // Propias (editables) + del sistema (is_global, solo lectura). Las de ajuste nunca se listan.
            $stmt = $pdo->prepare("
                SELECT c.id, c.name, c.type, c.parent_id, c.is_active, c.is_global,
                       p.name AS parent_name
                FROM   categories c
                LEFT JOIN categories p ON c.parent_id = p.id
                WHERE  (c.user_id = ? OR c.is_global = 1)
                  AND  c.is_adjustment = 0
                ORDER  BY c.type, c.is_global, c.is_active DESC, c.name
            ");
            $stmt->execute([$user_id]);
            $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($categories as &$cat) {
                $cat['is_active'] = (bool)(int)$cat['is_active'];
                $cat['is_system'] = (bool)(int)$cat['is_global'];
                unset($cat['is_global']);
            }
            unset($cat);

            echo json_encode(['success' => true, 'categories' => $categories]);
            break;

        case 'add_category':
            $parent = isset($_POST['parent_id']) && $_POST['parent_id'] !== '' ? (int) $_POST['parent_id'] : null;
            $new_category = category_create($pdo, $user_id, trim($_POST['name'] ?? ''), trim($_POST['type'] ?? ''), $parent);
            echo json_encode([
                'success'  => true,
                'message'  => 'Categoría creada.',
                'category' => $new_category,
            ]);
            break;

        // ============================================
        // HABILITAR / DESHABILITAR CATEGORÍA
        // Solo aplica a categorías propias del usuario
        // y no de ajuste. Las categorías globales del
        // sistema (is_adjustment=1, user_id=NULL) no
        // pueden ser afectadas porque la condición
        // user_id = ? nunca coincide con NULL.
        // ============================================
        case 'toggle_category':
            $cat_id = (int) ($_POST['cat_id'] ?? 0);
            if ($cat_id <= 0) throw new Exception('ID de categoría inválido.');

            $pdo->beginTransaction();

            // Verificar propiedad, estado actual y que no sea de ajuste
            $stmt = $pdo->prepare("
                SELECT id, name, is_active FROM categories
                WHERE  id            = ?
                  AND  user_id       = ?
                  AND  is_adjustment = 0
                LIMIT  1
            ");
            $stmt->execute([$cat_id, $user_id]);
            $cat = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$cat) throw new Exception('Categoría no encontrada o no te pertenece.');

            $new_state = (int)$cat['is_active'] === 1 ? 0 : 1;
            $label     = $new_state === 1 ? 'habilitada' : 'deshabilitada';

            // Si se desactiva, desactivar también subcategorías activas del usuario
            if ($new_state === 0) {
                $pdo->prepare("
                    UPDATE categories
                    SET    is_active = 0
                    WHERE  parent_id     = ?
                      AND  user_id       = ?
                      AND  is_adjustment = 0
                ")->execute([$cat_id, $user_id]);
            }

            $pdo->prepare("
                UPDATE categories SET is_active = ?
                WHERE  id      = ?
                  AND  user_id = ?
            ")->execute([$new_state, $cat_id, $user_id]);

            $pdo->commit();

            echo json_encode([
                'success'   => true,
                'message'   => 'Categoría "' . $cat['name'] . '" ' . $label . '.',
                'cat_id'    => $cat_id,
                'is_active' => (bool) $new_state,
            ]);
            break;

        // ============================================
        // ACCIÓN NO RECONOCIDA
        // Nota: delete_category ha sido eliminado.
        // Las categorías ya no se pueden borrar
        // desde la interfaz; solo deshabilitar.
        // ============================================
        default:
            throw new Exception('Acción no reconocida.');
    }

} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'categories');
}

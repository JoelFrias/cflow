<?php
// lib/categories.php — Alta de categorías propias (compartido por ajax/categories.php y ajax/create_category.php).

/**
 * Crea una categoría normal del usuario (nunca de ajuste ni global).
 * El padre puede ser propio o global, debe ser del mismo tipo y no ser de ajuste.
 * @return array fila creada (id, name, type, parent_id, is_active, parent_name)
 */
function category_create(PDO $pdo, int $uid, string $name, string $type, ?int $parent_id): array
{
    if ($name === '' || mb_strlen($name) > 100) throw new ApiException('El nombre es obligatorio y no puede superar 100 caracteres.');
    if (!in_list($type, ['income', 'expense']))  throw new ApiException('Tipo de categoría inválido.');

    $pdo->beginTransaction();
    try {
        // Duplicado entre las propias y las del sistema (mismo nombre y tipo)
        $chk = $pdo->prepare("SELECT 1 FROM categories
                              WHERE (user_id = ? OR is_global = 1) AND name = ? AND type = ? AND is_adjustment = 0 LIMIT 1");
        $chk->execute([$uid, $name, $type]);
        if ($chk->fetchColumn()) throw new ApiException("Ya existe una categoría llamada \"{$name}\" de ese tipo.");

        if ($parent_id !== null) {
            $p = $pdo->prepare("SELECT type FROM categories
                                WHERE id = ? AND (user_id = ? OR is_global = 1) AND is_adjustment = 0 AND is_active = 1 LIMIT 1");
            $p->execute([$parent_id, $uid]);
            $ptype = $p->fetchColumn();
            if ($ptype === false)  throw new ApiException('La categoría padre no existe o no está disponible.');
            if ($ptype !== $type)  throw new ApiException('La categoría padre debe ser del mismo tipo (ingreso/gasto).');
        }

        $pdo->prepare("INSERT INTO categories (user_id, name, type, parent_id, is_active, is_adjustment, is_global)
                       VALUES (?, ?, ?, ?, 1, 0, 0)")->execute([$uid, $name, $type, $parent_id]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }

    $st = $pdo->prepare("SELECT c.id, c.name, c.type, c.parent_id, c.is_active, p.name AS parent_name
                         FROM categories c LEFT JOIN categories p ON c.parent_id = p.id WHERE c.id = ?");
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    $row['is_active'] = true;
    return $row;
}

/**
 * Cambia el nombre de una categoría propia (las del sistema no se tocan; el tipo tampoco cambia).
 * @return string el nombre guardado
 */
function category_rename(PDO $pdo, int $uid, int $id, string $name): string
{
    if ($name === '' || mb_strlen($name) > 100) throw new ApiException('El nombre es obligatorio y no puede superar 100 caracteres.');

    $st = $pdo->prepare('SELECT type FROM categories WHERE id = ? AND user_id = ? AND is_global = 0 AND is_adjustment = 0');
    $st->execute([$id, $uid]);
    $type = $st->fetchColumn();
    if ($type === false) throw new ApiException('Categoría no encontrada o no te pertenece.');

    $chk = $pdo->prepare('SELECT 1 FROM categories
                          WHERE (user_id = ? OR is_global = 1) AND name = ? AND type = ? AND is_adjustment = 0 AND id <> ? LIMIT 1');
    $chk->execute([$uid, $name, $type, $id]);
    if ($chk->fetchColumn()) throw new ApiException("Ya existe una categoría llamada \"{$name}\" de ese tipo.");

    $pdo->prepare('UPDATE categories SET name = ? WHERE id = ? AND user_id = ?')->execute([$name, $id, $uid]);
    return $name;
}

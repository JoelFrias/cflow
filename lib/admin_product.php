<?php
// lib/admin_product.php — Control de la app desde el panel: mantenimiento, interruptores, avisos (migración 012) y
// categorías globales. Requiere lib/security.php y lib/admin.php ya cargados.

require_once __DIR__ . '/api.php';

const ADMIN_TOGGLES = ['registration' => 'Registro de cuentas nuevas', 'voice' => 'Registrar por voz', 'suggestions' => '«Errores y sugerencias»'];
const ADMIN_NOTICE_LEVELS = ['info' => 'Información', 'warning' => 'Importante'];
const ADMIN_CATEGORY_TYPES = ['expense' => 'Gastos', 'income' => 'Ingresos'];

/** ¿Está corrida la migración 012? (las categorías no la necesitan) */
function admin_product_available(PDO $pdo): bool
{
    try {
        foreach (['app_settings', 'announcements'] as $table) $pdo->query("SELECT 1 FROM $table LIMIT 0");
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/** Avisos, el más nuevo primero, con su estado de hoy. */
function admin_notices(PDO $pdo): array
{
    $now = date('Y-m-d H:i:s');
    return array_map(function (array $n) use ($now): array {
        $from  = $n['starts_on'] . ' ' . ($n['starts_at'] ?? '00:00:00');
        $until = $n['ends_on'] . ' ' . ($n['ends_at'] ?? '23:59:59');
        return $n + ['state' => $until < $now ? 'Terminado' : ($from > $now ? 'Programado' : 'Visible')];
    }, $pdo->query('SELECT * FROM announcements ORDER BY id DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC));
}

/** Categorías globales (sin las de ajuste) con cuántas personas las han usado y cuántas recurrentes activas tienen. */
function admin_categories(PDO $pdo): array
{
    $out = array_fill_keys(array_keys(ADMIN_CATEGORY_TYPES), []);
    $rows = $pdo->query('SELECT c.id, c.name, c.type, c.is_active,
            (SELECT COUNT(DISTINCT t.user_id) FROM transactions t JOIN users u ON u.id = t.user_id AND u.is_test = 0 WHERE t.category_id = c.id) AS people,
            (SELECT COUNT(*) FROM recurring_transactions r WHERE r.category_id = c.id AND r.is_active = 1) AS rules
        FROM categories c WHERE c.is_global = 1 AND c.is_adjustment = 0 ORDER BY c.is_active DESC, c.name')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) $out[$row['type']][] = $row;
    return $out;
}

function admin_product_handle(PDO $pdo, array $admin, string $action, array $post): array
{
    $text  = fn(string $key) => is_string($post[$key] ?? null) ? trim($post[$key]) : '';
    $log   = fn(string $what, string $details = '') => admin_log($pdo, (int) $admin['id'], $what, null, $details);
    $flash = function (string $message): void { $_SESSION['admin']['flash'] = $message; };

    if (str_starts_with($action, 'category_')) return admin_category_handle($pdo, $admin, $action, $post);
    if (!admin_product_available($pdo)) throw new ApiException('Falta correr la migración 012.');

    switch ($action) {
        case 'maintenance_set':
            $on      = $text('value') === '1';
            $message = $text('message');
            if (mb_strlen($message) > 300) throw new ApiException('El mensaje es demasiado largo (máximo 300 caracteres).');
            if ($on) app_setting_save($pdo, 'maintenance_message', $message);
            app_setting_save($pdo, 'maintenance', $on ? '1' : '0');
            $log($on ? 'mantenimiento_activado' : 'mantenimiento_desactivado');
            $flash($on ? 'Mantenimiento activado. Las cuentas de prueba siguen funcionando.' : 'Mantenimiento apagado.');
            return [];

        case 'setting_set':
            $name = $text('name');
            if (!isset(ADMIN_TOGGLES[$name])) throw new ApiException('Ese ajuste no existe.');
            $on = $text('value') === '1';
            app_setting_save($pdo, $name, $on ? '1' : '0');
            $log('ajuste_cambiado', ADMIN_TOGGLES[$name] . ': ' . ($on ? 'activado' : 'desactivado'));
            return [];

        case 'notice_add':
            $message = $text('message');
            $level   = $text('level');
            [$from, $until] = [$text('from'), $text('until')];
            if (mb_strlen($message) < 5 || mb_strlen($message) > 300) throw new ApiException('El aviso debe tener entre 5 y 300 caracteres.');
            if (!isset(ADMIN_NOTICE_LEVELS[$level]))                  throw new ApiException('Tipo de aviso no válido.');
            if (!valid_date($from) || !valid_date($until))            throw new ApiException('Elige las dos fechas.');
            if ($until < $from)                                       throw new ApiException('La fecha final es anterior a la inicial.');
            [$fromTime, $untilTime] = [$text('from_time') ?: '00:00', $text('until_time') ?: '23:59'];
            foreach ([$fromTime, $untilTime] as $time) {
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time)) throw new ApiException('Revisa las horas.');
            }
            $start = "$from $fromTime:00";
            $end   = "$until $untilTime:59";
            if ($end < $start)                                        throw new ApiException('El final es anterior al inicio: revisa las horas.');
            if ($end < date('Y-m-d H:i:s'))                           throw new ApiException('Ese aviso ya habría terminado: revisa el final.');
            $row = ['message' => $message, 'level' => $level, 'starts_on' => $from, 'ends_on' => $until, 'created_at' => date('Y-m-d H:i:s')];
            if (notice_times_available($pdo)) $row += ['starts_at' => "$fromTime:00", 'ends_at' => "$untilTime:59"];
            $pdo->prepare('INSERT INTO announcements (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')
                ->execute(array_values($row));
            $log('aviso_publicado', mb_substr($message, 0, 100));
            $flash('Aviso publicado.');
            return [];

        case 'notice_delete':
            $pdo->prepare('DELETE FROM announcements WHERE id = ?')->execute([(int) $text('id')]);
            $log('aviso_quitado');
            return [];
    }
    throw new ApiException('No encontrado.', [], 404);
}

/** Alta, cambio de nombre y activar o desactivar categorías globales. Nunca las de ajuste ni las de una persona. */
function admin_category_handle(PDO $pdo, array $admin, string $action, array $post): array
{
    $text = fn(string $key) => is_string($post[$key] ?? null) ? trim($post[$key]) : '';
    $log  = fn(string $what, string $details) => admin_log($pdo, (int) $admin['id'], $what, null, $details);

    $category = null;
    if ($action !== 'category_add') {
        $st = $pdo->prepare('SELECT * FROM categories WHERE id = ? AND is_global = 1 AND is_adjustment = 0');
        $st->execute([(int) $text('id')]);
        $category = $st->fetch(PDO::FETCH_ASSOC) ?: throw new ApiException('Esa categoría no existe.');
    }

    if ($action === 'category_toggle') {
        $on = !(int) $category['is_active'];
        if (!$on) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE is_global = 1 AND is_adjustment = 0 AND is_active = 1 AND type = ?');
            $st->execute([$category['type']]);
            if ((int) $st->fetchColumn() <= 1) throw new ApiException('Debe quedar al menos una categoría activa de cada tipo.');
        }
        $pdo->prepare('UPDATE categories SET is_active = ? WHERE id = ?')->execute([(int) $on, $category['id']]);
        $log($on ? 'categoria_activada' : 'categoria_desactivada', $category['name']);
        return [];
    }
    if (!in_array($action, ['category_add', 'category_rename'], true)) throw new ApiException('No encontrado.', [], 404);

    $name = $text('name');
    $type = $category['type'] ?? $text('type');
    if ($name === '' || mb_strlen($name) > 100)  throw new ApiException('El nombre es obligatorio y no puede superar 100 caracteres.');
    if (!isset(ADMIN_CATEGORY_TYPES[$type]))     throw new ApiException('Tipo de categoría inválido.');
    $st = $pdo->prepare('SELECT 1 FROM categories WHERE is_global = 1 AND type = ? AND name = ? AND id <> ? LIMIT 1');
    $st->execute([$type, $name, (int) ($category['id'] ?? 0)]);
    if ($st->fetchColumn()) throw new ApiException("Ya existe una categoría global «{$name}» de ese tipo.");

    // no se bloquea, pero quien tenga una propia con ese nombre verá las dos
    $st = $pdo->prepare('SELECT COUNT(DISTINCT user_id) FROM categories WHERE is_global = 0 AND type = ? AND name = ?');
    $st->execute([$type, $name]);
    $twice = (int) $st->fetchColumn();
    $note  = $twice ? " $twice cuenta(s) ya tenían una propia con ese nombre y verán las dos." : '';

    if ($category) {
        $pdo->prepare('UPDATE categories SET name = ? WHERE id = ?')->execute([$name, $category['id']]);
        $log('categoria_renombrada', "{$category['name']} → $name");
        $_SESSION['admin']['flash'] = "Nombre cambiado.$note";
    } else {
        $pdo->prepare('INSERT INTO categories (user_id, name, type, is_global, is_adjustment, is_active) VALUES (NULL, ?, ?, 1, 0, 1)')
            ->execute([$name, $type]);
        $log('categoria_creada', $name);
        $_SESSION['admin']['flash'] = "Categoría «{$name}» creada.$note";
    }
    return [];
}

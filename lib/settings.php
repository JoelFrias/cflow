<?php
// lib/settings.php — Interruptores y avisos que se manejan desde el panel (migración 012). Lo carga lib/security.php.
// Sin la migración todo queda como siempre: sin mantenimiento, registro abierto, voz y sugerencias activas, sin avisos.

const APP_SETTINGS = ['maintenance' => '0', 'maintenance_message' => '', 'registration' => '1', 'voice' => '1', 'suggestions' => '1'];
const APP_MAINTENANCE_TEXT = 'CFlow está en mantenimiento. Vuelve en un rato.';

/** Todos los valores, leídos una vez por petición. */
function app_settings(PDO $pdo, bool $reload = false): array
{
    static $cache = [];
    $key = spl_object_id($pdo);
    if ($reload || !isset($cache[$key])) {
        $values = APP_SETTINGS;
        try {
            foreach ($pdo->query('SELECT name, value FROM app_settings')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (isset($values[$row['name']])) $values[$row['name']] = (string) $row['value'];
            }
        } catch (PDOException $e) {
            // sin la migración 012
        }
        $cache[$key] = $values;
    }
    return $cache[$key];
}

function app_setting_on(PDO $pdo, string $name): bool
{
    return app_settings($pdo)[$name] === '1';
}

function app_setting_save(PDO $pdo, string $name, string $value): void
{
    $pdo->prepare('INSERT INTO app_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
        ->execute([$name, $value]);
    app_settings($pdo, true);
}

function app_maintenance_text(PDO $pdo): string
{
    return app_settings($pdo)['maintenance_message'] ?: APP_MAINTENANCE_TEXT;
}

/**
 * ¿Esta sesión tiene que esperar a que termine el mantenimiento? Las cuentas de prueba (y «Entrar como») siguen
 * funcionando, para poder probar mientras tanto.
 */
function maintenance_blocks(PDO $pdo): bool
{
    return app_setting_on($pdo, 'maintenance') && !empty($_SESSION['user_id'])
        && empty($_SESSION['impersonator']) && !user_is_test($pdo, (int) $_SESSION['user_id']);
}

/** El motivo si ahora mismo no se pueden crear cuentas, o null. */
function registration_closed(PDO $pdo): ?string
{
    if (app_setting_on($pdo, 'maintenance')) return app_maintenance_text($pdo);
    return app_setting_on($pdo, 'registration') ? null : 'El registro de cuentas nuevas está cerrado por ahora.';
}

/** ¿Está corrida la migración 016? (horas de los avisos) */
function notice_times_available(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT starts_at, ends_at FROM announcements LIMIT 0');
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/** Avisos vigentes ahora mismo, el más nuevo primero. Sin la migración 016 cuentan los días completos. */
function app_announcements(PDO $pdo): array
{
    try {
        $times = notice_times_available($pdo);
        $st = $pdo->prepare('SELECT id, message, level FROM announcements WHERE ? BETWEEN '
            . ($times ? 'TIMESTAMP(starts_on, starts_at) AND TIMESTAMP(ends_on, ends_at)' : 'starts_on AND ends_on')
            . ' ORDER BY id DESC LIMIT 3');
        $st->execute([date($times ? 'Y-m-d H:i:s' : 'Y-m-d')]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

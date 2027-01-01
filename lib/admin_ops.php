<?php
// lib/admin_ops.php — Operación del panel: errores, correos, sugerencias y bloqueos (migración 011).
// Requiere lib/security.php y lib/admin.php ya cargados.

require_once __DIR__ . '/api.php';
require_once __DIR__ . '/app_log.php';
require_once __DIR__ . '/account_email.php';

const ADMIN_SUGGESTION_STATUS = ['nueva' => 'Nueva', 'en_curso' => 'En curso', 'hecha' => 'Hecha'];
const ADMIN_SUGGESTION_FILTERS = ['pendientes' => 'Pendientes', 'hecha' => 'Hechas', 'todas' => 'Todas'];
const ADMIN_MAIL_KINDS = ['confirmar' => 'Confirmar correo', 'restablecer' => 'Cambiar contraseña', 'registro' => 'Confirmar registro',
    'sugerencia' => 'Sugerencia (para ti)', 'respuesta' => 'Respuesta a una sugerencia', 'prueba' => 'Correo de prueba',
    'exportacion' => 'Datos de una cuenta', 'otro' => 'Otro'];

/** Los límites de la app, con los mismos números que aplica cada sitio. [inicio de la clave => [qué es, máximo, segundos]] */
const ADMIN_LIMITS = [
    'login:user:'      => ['Entrar (usuario)', 10, 120],
    'login:ip:'        => ['Entrar (conexión)', 20, 120],
    'check:ip:'        => ['Comprobar usuario (conexión)', 60, 60],
    'register:ip:'     => ['Registrarse (conexión)', 5, 3600],
    'signup:'          => ['Registro a un mismo correo', 3, 3600],
    'forgot:ip:'       => ['Recuperar contraseña (conexión)', 5, 3600],
    'forgot:user:'     => ['Recuperar contraseña', 3, 3600],
    'verify:user:'     => ['Reenviar confirmación', 5, 3600],
    'chpw:user:'       => ['Cambiar contraseña', 5, 900],
    'delacc:user:'     => ['Eliminar la cuenta', 5, 900],
    'suggestion:user:' => ['Enviar sugerencias', 5, 3600],
    'totp:user:'       => ['Código del panel', 5, 900],
    'sudo:user:'       => ['Contraseña en el panel', 5, 900],
];

/** ¿Está corrida la migración 011? */
function admin_ops_available(PDO $pdo): bool
{
    try {
        foreach (['app_errors', 'mail_log', 'suggestions'] as $table) $pdo->query("SELECT 1 FROM $table LIMIT 0");
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/** Lo que pide atención, para el resumen. */
function admin_alerts(PDO $pdo): array
{
    $count = function (string $sql) use ($pdo): int {
        try {
            return (int) $pdo->query($sql)->fetchColumn();
        } catch (PDOException $e) {
            return 0;
        }
    };
    return [
        'errors'      => $count('SELECT COUNT(*) FROM app_errors WHERE resolved_at IS NULL AND last_seen > NOW() - INTERVAL 1 DAY'),
        'mail_failed' => $count('SELECT COUNT(*) FROM mail_log WHERE ok = 0 AND created_at > NOW() - INTERVAL 1 DAY'),
        'suggestions' => $count("SELECT COUNT(*) FROM suggestions WHERE status = 'nueva'"),
        'blocked'     => count(admin_blocks($pdo)['blocked']),
        'maintenance' => app_setting_on($pdo, 'maintenance'),
        'closed'      => !app_setting_on($pdo, 'registration'),
        // días desde la última copia descargada (null = nunca)
        'backup_days' => ($last = $count("SELECT UNIX_TIMESTAMP(MAX(created_at)) FROM admin_audit WHERE action = 'copia_descargada'"))
            ? intdiv(max(0, time() - $last), 86400) : null,
    ];
}

/** @return array{open:array,resolved:array} */
function admin_errors(PDO $pdo): array
{
    return [
        'open'     => $pdo->query('SELECT * FROM app_errors WHERE resolved_at IS NULL ORDER BY last_seen DESC LIMIT 300')->fetchAll(PDO::FETCH_ASSOC),
        'resolved' => $pdo->query('SELECT * FROM app_errors WHERE resolved_at IS NOT NULL ORDER BY resolved_at DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC),
    ];
}

/** Lo que se enseña de la configuración del correo: nunca la clave, y las direcciones ocultas en parte. */
function admin_mail_config(): array
{
    if (!mail_enabled()) return ['ready' => false, 'from' => '', 'feedback' => ''];
    return ['ready' => true, 'from' => app_log_mask(mail_env('MAIL_USERNAME')),
        'feedback' => app_log_mask(mail_env('MAIL_FEEDBACK_TO', mail_env('MAIL_USERNAME')))];
}

function admin_mail_recent(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM mail_log ORDER BY id DESC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC);
}

function admin_suggestions(PDO $pdo, string $filter): array
{
    $where = match ($filter) {
        'hecha' => "s.status = 'hecha'",
        'todas' => '1 = 1',
        default => "s.status <> 'hecha'",
    };
    return $pdo->query("SELECT s.*, u.username, u.is_test FROM suggestions s JOIN users u ON u.id = s.user_id
                        WHERE $where ORDER BY s.id DESC LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Quién está frenado ahora mismo por demasiados intentos, y los intentos fallidos de entrar del último día.
 * Cada uno lleva «id» (hash de la clave): la clave puede contener lo que alguien escribió en el campo de usuario.
 * @return array{blocked:array,failed:array}
 */
function admin_blocks(PDO $pdo): array
{
    rl_ensure_table($pdo);
    $rows = $pdo->query('SELECT bucket, COUNT(*) AS s86400, MAX(created_at) AS last,
                SUM(created_at > NOW() - INTERVAL 60 SECOND)   AS s60,
                SUM(created_at > NOW() - INTERVAL 120 SECOND)  AS s120,
                SUM(created_at > NOW() - INTERVAL 900 SECOND)  AS s900,
                SUM(created_at > NOW() - INTERVAL 3600 SECOND) AS s3600
            FROM rate_limits WHERE created_at > NOW() - INTERVAL 1 DAY
            GROUP BY bucket ORDER BY last DESC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
    $out = ['blocked' => [], 'failed' => []];
    foreach ($rows as $r) {
        foreach (ADMIN_LIMITS as $prefix => [$label, $max, $window]) {
            if (!str_starts_with($r['bucket'], $prefix)) continue;
            $blocked = (int) $r["s$window"] >= $max || ($prefix === 'totp:user:' && (int) $r['s86400'] >= 20);
            if (!$blocked && !str_starts_with($prefix, 'login:')) break;
            $out[$blocked ? 'blocked' : 'failed'][] = ['id' => sha1($r['bucket']), 'bucket' => $r['bucket'], 'label' => $label,
                'count' => (int) $r['s86400'], 'last' => $r['last']] + admin_block_who($pdo, $prefix, substr($r['bucket'], strlen($prefix)));
            break;
        }
    }
    return $out;
}

/** @return array{who:string,user_id:int} */
function admin_block_who(PDO $pdo, string $prefix, string $value): array
{
    if (str_ends_with($prefix, ':ip:')) return ['who' => $value, 'user_id' => 0];
    if ($prefix === 'signup:')          return ['who' => 'un correo sin cuenta', 'user_id' => 0];
    $byName = $prefix === 'login:user:';                  // al entrar se guarda lo escrito; en el resto, el número de la cuenta
    $st = $pdo->prepare('SELECT id, username FROM users WHERE ' . ($byName ? 'username = ? OR email = ?' : 'id = ?'));
    $st->execute($byName ? [$value, $value] : [(int) $value]);
    if ($user = $st->fetch(PDO::FETCH_ASSOC)) return ['who' => $user['username'], 'user_id' => (int) $user['id']];
    // no es ninguna cuenta: puede ser una contraseña escrita en el campo equivocado, así que no se muestra entera
    return ['who' => mb_substr($value, 0, 2) . '*** (no es ninguna cuenta)', 'user_id' => 0];
}

// ── Acciones (las llama admin_handle(), que ya comprobó el permiso) ─────────

function admin_ops_handle(PDO $pdo, array $admin, string $action, array $post): array
{
    $text  = fn(string $key) => is_string($post[$key] ?? null) ? trim($post[$key]) : '';
    $log   = fn(string $what, ?int $target = null, string $details = '') => admin_log($pdo, (int) $admin['id'], $what, $target, $details);
    $flash = function (string $message): void { $_SESSION['admin']['flash'] = $message; };

    if ($action === 'unblock') {
        foreach (admin_blocks($pdo)['blocked'] as $block) {
            if (!hash_equals($block['id'], $text('id'))) continue;
            rl_clear($pdo, $block['bucket']);
            $log('desbloqueo', $block['user_id'] ?: null, $block['label']);   // la IP no se guarda en el detalle
            $flash('Desbloqueado.' . (str_starts_with($block['bucket'], 'login:')
                ? ' Si su pantalla aún muestra la cuenta atrás (máximo 2 minutos), debe esperar a que termine.' : ''));
            return [];
        }
        throw new ApiException('Ese bloqueo ya no existe.');
    }

    if (!admin_ops_available($pdo)) throw new ApiException('Falta correr la migración 011.');

    switch ($action) {
        case 'error_resolve':
            $pdo->prepare('UPDATE app_errors SET resolved_at = NOW() WHERE fingerprint = ?')->execute([$text('id')]);
            $log('error_resuelto');
            return [];

        case 'mail_test':
            if (!mail_enabled()) throw new ApiException('El correo no está configurado (MAIL_USERNAME y MAIL_PASSWORD en .env).');
            [$html, $plain] = mail_body('Correo de prueba', 'Si lees esto, CFlow puede enviar correos.', 'Abrir el panel',
                account_link('admin'), 'Lo pediste desde el panel de administración.');
            $ok = mail_send($admin['email'], 'Prueba de correo de CFlow', $html, $plain, '', 'prueba', (int) $admin['id']);
            $log('correo_de_prueba');
            $flash($ok ? 'Correo de prueba enviado a tu dirección.' : 'No salió. El motivo está en la lista de envíos.');
            return [];

        case 'suggestion_status':
        case 'suggestion_reply':
            $st = $pdo->prepare('SELECT * FROM suggestions WHERE id = ?');
            $st->execute([(int) $text('id')]);
            $s = $st->fetch(PDO::FETCH_ASSOC) ?: throw new ApiException('Esa sugerencia no existe.');
            if ($action === 'suggestion_reply') return admin_suggestion_reply($pdo, $admin, $s, $text('message'));

            $status = $text('status');
            if (!isset(ADMIN_SUGGESTION_STATUS[$status])) throw new ApiException('Estado no válido.');
            $pdo->prepare('UPDATE suggestions SET status = ? WHERE id = ?')->execute([$status, $s['id']]);
            $log('sugerencia_estado', (int) $s['user_id'], ADMIN_SUGGESTION_STATUS[$status]);
            return [];
    }
    throw new ApiException('No encontrado.', [], 404);
}

/** Responde por correo a quien escribió la sugerencia. */
function admin_suggestion_reply(PDO $pdo, array $admin, array $suggestion, string $message): array
{
    if (mb_strlen($message) < 5)    throw new ApiException('Escribe la respuesta.');
    if (mb_strlen($message) > 3000) throw new ApiException('La respuesta es demasiado larga (máximo 3000 caracteres).');
    $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$suggestion['user_id']]);
    $user = $st->fetch(PDO::FETCH_ASSOC) ?: throw new ApiException('Esa cuenta ya no existe.');
    if ($user['is_test']) throw new ApiException('Es una cuenta de prueba: no se le envían correos.');
    if (!mail_enabled()) throw new ApiException('El correo no está configurado.');

    // el mensaje original solo se cita si su correo está confirmado: así nunca se envía texto ajeno a un tercero
    $quote = $user['email_verified_at'] ? $suggestion['message'] : '';
    $e     = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html  = '<div style="font-family:Arial,sans-serif;color:#111"><p style="white-space:pre-wrap">' . $e($message) . '</p>'
           . ($quote === '' ? '' : '<hr><p style="font-size:13px;color:#666">Tu mensaje:</p><p style="white-space:pre-wrap;font-size:13px;color:#666">' . $e($quote) . '</p>')
           . '</div>';
    $plain = $message . ($quote === '' ? '' : "\n\n---\nTu mensaje:\n$quote");
    if (!mail_send($user['email'], 'Respuesta de CFlow a tu mensaje', $html, $plain, '', 'respuesta', (int) $user['id'])) {
        throw new ApiException('No se pudo enviar. Tu respuesta sigue ahí: intenta de nuevo.');
    }
    $pdo->prepare("UPDATE suggestions SET replied_at = NOW(), status = IF(status = 'nueva', 'en_curso', status) WHERE id = ?")->execute([$suggestion['id']]);
    admin_log($pdo, (int) $admin['id'], 'sugerencia_respondida', (int) $user['id']);
    $_SESSION['admin']['flash'] = "Respuesta enviada a {$user['username']}.";
    return [];
}

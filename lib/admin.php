<?php
// lib/admin.php — Panel de administración: quién puede entrar, su segundo paso y el registro de lo que hace.
// La sesión del administrador vive en $_SESSION['admin'], aparte de la de usuario: nunca tiene user_id, así que los
// módulos de finanzas no la aceptan. Requiere lib/security.php ya cargado.

require_once __DIR__ . '/totp.php';

const ADMIN_IDLE     = 1800;    // se cierra tras 30 minutos sin uso
const ADMIN_LIFETIME = 28800;   // y a las 8 horas, pase lo que pase
const ADMIN_PENDING  = 300;     // 5 minutos para escribir el código
const ADMIN_RECOVERY = 8;       // códigos de recuperación
const ADMIN_SUDO     = 300;     // tras escribir la contraseña, 5 minutos sin volver a pedirla
const ADMIN_IMPERSONATION = 1800;   // «Entrar como» vuelve solo al panel a los 30 minutos

/** ¿Están corridas las migraciones que usa el panel (008 y 010)? */
function admin_available(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT role, totp_secret, email_verified_at FROM users LIMIT 0');
        $pdo->query('SELECT 1 FROM admin_audit LIMIT 0');
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/** APP_KEY de .env (o del entorno): cifra la clave del autenticador. Null si falta o es demasiado corta. */
function app_key(): ?string
{
    $value = getenv('APP_KEY') ?: '';
    $file  = dirname(__DIR__) . '/.env';
    foreach (is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        if (str_starts_with(trim($line), 'APP_KEY=')) $value = trim(explode('=', $line, 2)[1], " \t\"'");
    }
    return strlen($value) >= 32 ? $value : null;
}

function secret_encrypt(string $plain): string
{
    $iv     = random_bytes(12);
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', hash('sha256', (string) app_key(), true), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $cipher);
}

/** Null si no se puede descifrar (APP_KEY cambiada o dato dañado). */
function secret_decrypt(string $stored): ?string
{
    $raw = base64_decode($stored, true);
    if ($raw === false || strlen($raw) < 29 || app_key() === null) return null;
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', app_key(), true), OPENSSL_RAW_DATA,
        substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? null : $plain;
}

/** Deja constancia de una acción del administrador. */
function admin_log(PDO $pdo, int $adminId, string $action, ?int $targetId = null, string $details = ''): void
{
    $pdo->prepare('INSERT INTO admin_audit (admin_id, action, target_user_id, details, ip) VALUES (?, ?, ?, ?, ?)')
        ->execute([$adminId, $action, $targetId, mb_substr($details, 0, 255), substr(client_ip(), 0, 45)]);
}

/** La fila de un administrador activo, o null. El rol se lee siempre de la base, nunca de la sesión. */
function admin_row(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'admin' AND status = 'active'");
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function admin_new_session(array $data): void
{
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) session_regenerate_id(true);
    $_SESSION = $data + ['csrf_token' => bin2hex(random_bytes(32)), 'last_activity' => time()];
}

/** Contraseña correcta de un administrador: queda a la espera del código. No se abre sesión de usuario. */
function admin_start_login(array $user): void
{
    admin_new_session(['admin_pending' => ['id' => (int) $user['id'], 'at' => time(), 'pw' => $user['password_changed_at'] ?? null]]);
}

/** Quien puso bien la contraseña hace un momento y aún debe el código. */
function admin_pending(PDO $pdo, ?int $now = null): ?array
{
    $p = $_SESSION['admin_pending'] ?? null;
    if (!$p) return null;
    $row = (($now ?? time()) - $p['at'] < ADMIN_PENDING && admin_available($pdo)) ? admin_row($pdo, $p['id']) : null;
    if (!$row || ($row['password_changed_at'] ?? null) !== $p['pw']) {
        unset($_SESSION['admin_pending']);
        return null;
    }
    return $row;
}

/** Segundo paso superado: empieza la sesión de administrador. */
function admin_complete_login(PDO $pdo, array $admin): void
{
    admin_new_session(['admin' => ['id' => (int) $admin['id'], 'since' => time(), 'seen' => time(),
        'pw' => $admin['password_changed_at'] ?? null, 'sv' => (int) $admin['session_version']]]);
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$admin['id']]);
    admin_log($pdo, (int) $admin['id'], 'entrada');
}

/** El administrador con sesión vigente, o null (y entonces su sesión se borra). */
function admin_current(PDO $pdo, ?int $now = null): ?array
{
    $s = $_SESSION['admin'] ?? null;
    if (!$s) return null;
    $now ??= time();
    $row = ($now - $s['seen'] < ADMIN_IDLE && $now - $s['since'] < ADMIN_LIFETIME && admin_available($pdo))
        ? admin_row($pdo, $s['id']) : null;
    if (!$row || ($row['password_changed_at'] ?? null) !== $s['pw'] || (int) $row['session_version'] !== $s['sv']) {
        unset($_SESSION['admin']);
        return null;
    }
    $_SESSION['admin']['seen'] = $now;
    return $row;
}

// ── Código de 6 dígitos ─────────────────────────────────────────────────────

/** «abcde fghij» y «ABCDE-FGHIJ» son el mismo código de recuperación. Se guarda con HMAC: sin APP_KEY no sirve. */
function admin_recovery_hash(string $code): string
{
    return hash_hmac('sha256', strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code)), (string) app_key());
}

/**
 * Activa el autenticador si $code demuestra que la persona ya tiene la clave. Devuelve los códigos de recuperación
 * (solo se ven esta vez), o null si el código no es correcto.
 */
function admin_totp_enable(PDO $pdo, int $adminId, string $secret, string $code, ?int $now = null): ?array
{
    $step = totp_match($secret, preg_replace('/\s+/', '', $code), $now ?? time());
    if ($step === null) return null;

    $codes = [];
    for ($i = 0; $i < ADMIN_RECOVERY; $i++) {
        $raw     = substr(totp_base32(random_bytes(7)), 0, 10);
        $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5);
    }
    $pdo->prepare('UPDATE users SET totp_secret = ?, totp_recovery = ?, totp_last_step = ? WHERE id = ?')
        ->execute([secret_encrypt($secret), json_encode(array_map('admin_recovery_hash', $codes)), $step, $adminId]);
    admin_log($pdo, $adminId, 'codigo_activado');
    return $codes;
}

/** Comprueba el código del autenticador o uno de recuperación. Devuelve el mensaje de error, o null si vale. */
function admin_totp_check(PDO $pdo, array $admin, string $input, ?int $now = null): ?string
{
    $id     = (int) $admin['id'];
    $bucket = 'totp:user:' . $id;
    // 5 fallos en 15 minutos o 20 en un día: con solo el primero se podrían probar 480 códigos diarios
    if ($wait = rl_blocked($pdo, $bucket, 20, 86400) ?: rl_blocked($pdo, $bucket, 5, 900)) {
        return 'Demasiados intentos. Espera ' . (int) ceil($wait / 60) . ' minutos.';
    }

    $digits = (string) preg_replace('/\s+/', '', $input);
    if (preg_match('/^\d{6}$/D', $digits)) {
        $secret = secret_decrypt((string) $admin['totp_secret']);
        if ($secret === null) return 'No se puede leer la clave del autenticador: revisa que APP_KEY no haya cambiado.';
        $step = totp_match($secret, $digits, $now ?? time(), (int) $admin['totp_last_step']);
        // la condición del UPDATE impide que dos peticiones a la vez usen el mismo código
        $st = $pdo->prepare('UPDATE users SET totp_last_step = ? WHERE id = ? AND totp_last_step < ?');
        if ($step !== null) {
            $st->execute([$step, $id, $step]);
            if ($st->rowCount() === 1) { rl_clear($pdo, $bucket); return null; }
        }
    } else {
        $codes = json_decode((string) $admin['totp_recovery'], true) ?: [];
        $found = array_search(admin_recovery_hash($input), $codes, true);
        if ($found !== false) {
            array_splice($codes, $found, 1);                               // un solo uso
            $pdo->prepare('UPDATE users SET totp_recovery = ? WHERE id = ?')->execute([json_encode($codes), $id]);
            rl_clear($pdo, $bucket);
            admin_log($pdo, $id, 'recuperacion_usada', null, 'quedan ' . count($codes));
            return null;
        }
    }
    rl_hit($pdo, $bucket);
    admin_log($pdo, $id, 'codigo_incorrecto');
    return 'Código incorrecto o ya usado.';
}

/** Últimas acciones registradas, para el panel. */
function admin_recent_actions(PDO $pdo, int $limit = 500): array
{
    $st = $pdo->prepare('SELECT * FROM admin_audit ORDER BY id DESC LIMIT ?');
    $st->bindValue(1, $limit, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

// ── Contraseña otra vez, antes de borrar o entrar como otra cuenta ──────────

function admin_require_password(PDO $pdo, array $admin, string $password): void
{
    if (time() - ($_SESSION['admin']['sudo'] ?? 0) < ADMIN_SUDO) return;
    if ($password === '') throw new ApiException('Escribe tu contraseña para continuar.', ['need_password' => true]);

    $bucket = 'sudo:user:' . $admin['id'];
    if ($wait = rl_blocked($pdo, $bucket, 5, 900)) {
        throw new ApiException('Demasiados intentos. Espera ' . (int) ceil($wait / 60) . ' minutos.');
    }
    if (!password_verify($password, (string) $admin['password'])) {
        rl_hit($pdo, $bucket);
        admin_log($pdo, (int) $admin['id'], 'clave_incorrecta');
        throw new ApiException('Contraseña incorrecta.', ['need_password' => true]);
    }
    rl_clear($pdo, $bucket);
    $_SESSION['admin']['sudo'] = time();
}

// ── «Entrar como» (solo cuentas de prueba) ──────────────────────────────────
// La sesión pasa a ser la de la cuenta de prueba, sin permisos de administrador. La del administrador se guarda aparte
// para volver: con «Salir», a los 30 minutos o si la cuenta deja de ser de prueba.

function admin_impersonate(PDO $pdo, array $admin, array $target): void
{
    $keep = $_SESSION['admin'];
    session_login_user($target);
    $_SESSION['impersonator'] = ['admin' => $keep, 'until' => time() + ADMIN_IMPERSONATION];
    admin_log($pdo, (int) $admin['id'], 'entro_como', (int) $target['id'], $target['username']);
}

function admin_impersonation_end(): void
{
    if (empty($_SESSION['impersonator'])) return;
    admin_new_session(['admin' => $_SESSION['impersonator']['admin']]);
}

/** En cada petición mientras se está como otra cuenta (lib/security.php). */
function admin_impersonation_check(PDO $pdo, ?int $now = null): void
{
    if (!($view = $_SESSION['impersonator'] ?? null)) return;
    $now ??= time();
    $s     = $view['admin'];
    $admin = admin_row($pdo, $s['id']);
    if (!$admin || ($admin['password_changed_at'] ?? null) !== $s['pw'] || (int) $admin['session_version'] !== $s['sv']
        || $now - $s['since'] >= ADMIN_LIFETIME) {
        $_SESSION = [];                                        // ya no es quien era: se cierra todo
        return;
    }
    $st = $pdo->prepare("SELECT 1 FROM users WHERE id = ? AND is_test = 1 AND role = 'user' AND status = 'active'");
    $st->execute([$_SESSION['user_id'] ?? 0]);
    if ($now >= $view['until'] || !$st->fetchColumn()) {
        admin_impersonation_end();
        return;
    }
    $_SESSION['impersonator']['admin']['seen'] = $now;         // sigue usando la app: no cuenta como inactividad
}

// ── Acciones del panel (ajax/admin.php) ─────────────────────────────────────

/** Cada acción y qué exige: 'pending' (la contraseña), 'admin' (además el código) o 'sudo' (la contraseña otra vez). */
const ADMIN_ACTIONS = [
    'enroll'          => 'pending',
    'verify'          => 'pending',
    'test_create'     => 'admin',
    'test_fill'       => 'admin',
    'test_password'   => 'admin',
    'test_reset'      => 'sudo',
    'test_delete'     => 'sudo',
    'test_delete_all' => 'sudo',
    'test_enter'      => 'sudo',
    'user_sessions'   => 'admin',
    'user_reset'      => 'admin',
    'user_resend'     => 'admin',
    'user_suspend'    => 'sudo',
    'user_activate'   => 'sudo',
    'user_verify'     => 'sudo',
    'user_delete'     => 'sudo',
    'error_resolve'     => 'admin',
    'mail_test'         => 'admin',
    'suggestion_status' => 'admin',
    'suggestion_reply'  => 'admin',
    'unblock'           => 'admin',
    'maintenance_set'   => 'sudo',
    'setting_set'       => 'admin',
    'notice_add'        => 'admin',
    'notice_delete'     => 'admin',
    'category_add'      => 'admin',
    'category_rename'   => 'admin',
    'category_toggle'   => 'admin',
    'cleanup_run'       => 'admin',
    'backup_prepare'    => 'sudo',
    'export_send'       => 'sudo',
];

/** Cómo se lee cada entrada del registro. */
const ADMIN_LOG_LABELS = [
    'entrada'                  => 'Entraste al panel',
    'codigo_activado'          => 'Autenticador activado',
    'codigo_incorrecto'        => 'Código incorrecto',
    'recuperacion_usada'       => 'Usaste un código de recuperación',
    'clave_incorrecta'         => 'Contraseña incorrecta al confirmar',
    'prueba_creada'            => 'Creaste una cuenta de prueba',
    'prueba_clave'             => 'Cambiaste la contraseña de una cuenta de prueba',
    'prueba_reiniciada'        => 'Reiniciaste una cuenta de prueba',
    'prueba_borrada'           => 'Borraste una cuenta de prueba',
    'pruebas_borradas'         => 'Borraste las cuentas de prueba',
    'entro_como'               => 'Entraste como',
    'usuario_suspendido'       => 'Suspendiste una cuenta',
    'usuario_reactivado'       => 'Reactivaste una cuenta',
    'sesiones_cerradas'        => 'Cerraste sus sesiones',
    'restablecimiento_enviado' => 'Enviaste el cambio de contraseña',
    'confirmacion_enviada'     => 'Reenviaste la confirmación',
    'correo_confirmado'        => 'Marcaste el correo como confirmado',
    'usuario_borrado'          => 'Borraste una cuenta',
    'error_resuelto'           => 'Marcaste un error como resuelto',
    'correo_de_prueba'         => 'Enviaste un correo de prueba',
    'sugerencia_estado'        => 'Cambiaste el estado de una sugerencia',
    'sugerencia_respondida'    => 'Respondiste una sugerencia',
    'desbloqueo'               => 'Quitaste un bloqueo',
    'mantenimiento_activado'   => 'Activaste el mantenimiento',
    'mantenimiento_desactivado' => 'Apagaste el mantenimiento',
    'ajuste_cambiado'          => 'Cambiaste un interruptor',
    'aviso_publicado'          => 'Publicaste un aviso',
    'aviso_quitado'            => 'Quitaste un aviso',
    'categoria_creada'         => 'Creaste una categoría global',
    'categoria_renombrada'     => 'Cambiaste el nombre a una categoría global',
    'categoria_activada'       => 'Activaste una categoría global',
    'categoria_desactivada'    => 'Desactivaste una categoría global',
    'limpieza'                 => 'Limpiaste datos caducados',
    'copia_descargada'         => 'Descargaste una copia de la base',
    'datos_enviados'           => 'Enviaste a una persona sus datos',
];

/**
 * Comprueba el permiso y ejecuta la acción. Quien no puede pedirla recibe el mismo 404 que una acción que no existe.
 * @throws ApiException con un mensaje apto para mostrar
 */
function admin_handle(PDO $pdo, string $action, array $post): array
{
    $level = ADMIN_ACTIONS[$action] ?? null;
    $who = match ($level) {
        'pending'       => admin_pending($pdo),
        'admin', 'sudo' => admin_current($pdo),
        default         => null,
    };
    if (!$who) throw new ApiException('No encontrado.', [], 404);

    if ($level === 'pending') {
        return admin_handle_code($pdo, $action, $who, is_string($post['code'] ?? null) ? trim($post['code']) : '');
    }
    if ($level === 'sudo') admin_require_password($pdo, $who, is_string($post['password'] ?? null) ? $post['password'] : '');

    if (str_starts_with($action, 'user_')) {
        require_once __DIR__ . '/admin_users.php';
        return admin_users_handle($pdo, $who, $action, $post);
    }
    if (str_starts_with($action, 'test_')) {
        require_once __DIR__ . '/demo_data.php';
        return demo_handle($pdo, $who, $action, $post);
    }
    if (preg_match('/^(maintenance|setting|notice|category)_/', $action)) {
        require_once __DIR__ . '/admin_product.php';
        return admin_product_handle($pdo, $who, $action, $post);
    }
    if (preg_match('/^(cleanup|backup|export)_/', $action)) {
        require_once __DIR__ . '/admin_system.php';
        return admin_system_handle($pdo, $who, $action, $post);
    }
    require_once __DIR__ . '/admin_ops.php';
    return admin_ops_handle($pdo, $who, $action, $post);
}

/** El segundo paso del login: activar el autenticador la primera vez, o comprobar el código. */
function admin_handle_code(PDO $pdo, string $action, array $who, string $code): array
{
    if (app_key() === null) throw new ApiException('Falta APP_KEY en el archivo .env del servidor.');
    $enrolled = !empty($who['totp_secret']);

    if ($action === 'verify') {
        if (!$enrolled) throw new ApiException('Primero configura el autenticador: recarga la página.');
        if ($error = admin_totp_check($pdo, $who, $code)) throw new ApiException($error);
        admin_complete_login($pdo, $who);
        return [];
    }
    $secret = $_SESSION['admin_enroll'] ?? null;          // la puso la pantalla de configuración
    if ($enrolled || !$secret) throw new ApiException('Recarga la página e inténtalo de nuevo.');
    $codes = admin_totp_enable($pdo, (int) $who['id'], $secret, $code);
    if ($codes === null) throw new ApiException('Código incorrecto. Revisa que copiaste bien la clave.');
    admin_complete_login($pdo, admin_row($pdo, (int) $who['id']));
    return ['recovery' => $codes];
}

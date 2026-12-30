<?php
// lib/security.php — CSRF, rate limiting persistente, política de contraseñas y validaciones de propiedad.
// Requiere que config/database.php ya se haya cargado ($pdo).
// La sesión endurecida y la zona horaria no dependen del config del servidor: se cargan aquí (idempotente).
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/settings.php';

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Token del botón «Salir». Viaja en la dirección (GET) porque la comprobación antibots del hosting conserva la dirección
 * pero descarta los datos de un POST. Solo sirve para cerrar esta sesión.
 */
function logout_token(): string
{
    return hash_hmac('sha256', 'logout', csrf_token());
}

/** Exige token CSRF en cualquier petición que no sea GET/HEAD/OPTIONS. */
function csrf_enforce(): void
{
    if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) return;

    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if ($sent === '' || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $sent)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'Token de seguridad inválido. Recarga la página e intenta de nuevo.',
        ]);
        exit;
    }
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// ── Rate limiting en BD (no se evade borrando la cookie) ─────────────────────
function rl_ensure_table(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS rate_limits (
        id INT AUTO_INCREMENT PRIMARY KEY,
        bucket VARCHAR(190) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (bucket, created_at)
    ) ENGINE=InnoDB");
    $done = true;
}

/** La columna admite 190 caracteres: las claves largas (p. ej. un usuario enorme en el login) se acortan con un hash. */
function rl_key(string $bucket): string
{
    return strlen($bucket) > 150 ? mb_strcut($bucket, 0, 80, 'UTF-8') . ':' . sha1($bucket) : $bucket;
}

/** Segundos que faltan para desbloquear, o 0 si no está bloqueado. */
function rl_blocked(PDO $pdo, string $bucket, int $max, int $window): int
{
    rl_ensure_table($pdo);
    $bucket = rl_key($bucket);
    $st = $pdo->prepare("SELECT COUNT(*), MIN(created_at) FROM rate_limits
                         WHERE bucket = ? AND created_at > (NOW() - INTERVAL ? SECOND)");
    $st->execute([$bucket, $window]);
    [$count, $oldest] = $st->fetch(PDO::FETCH_NUM);
    if ((int) $count < $max) return 0;
    return max(1, $window - (time() - strtotime((string) $oldest)));
}

function rl_hit(PDO $pdo, string $bucket): void
{
    rl_ensure_table($pdo);
    $bucket = rl_key($bucket);
    $pdo->prepare("INSERT INTO rate_limits (bucket) VALUES (?)")->execute([$bucket]);
    if (random_int(1, 50) === 1) {
        $pdo->exec("DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 1 DAY)");
    }
}

function rl_clear(PDO $pdo, string $bucket): void
{
    rl_ensure_table($pdo);
    $bucket = rl_key($bucket);
    $pdo->prepare("DELETE FROM rate_limits WHERE bucket = ?")->execute([$bucket]);
}

// ── Contraseñas ──────────────────────────────────────────────────────────────
/** Devuelve el mensaje de error o null si la contraseña cumple la política. */
function password_policy_error(string $pw): ?string
{
    if (strlen($pw) < 8)                       return 'La contraseña debe tener al menos 8 caracteres.';
    if (strlen($pw) > 72)                      return 'La contraseña no puede superar 72 caracteres.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/[0-9]/', $pw)) {
        return 'La contraseña debe contener al menos una letra y un número.';
    }
    return null;
}

// ── Propiedad de recursos ────────────────────────────────────────────────────
/**
 * La categoría debe ser del usuario o global (y estar activa). Con $retiredToo vale también una global desactivada desde
 * el panel: las transacciones recurrentes que ya la usaban siguen generándose.
 */
function category_usable(PDO $pdo, ?int $category_id, int $user_id, bool $retiredToo = false): bool
{
    if ($category_id === null) return true;
    $st = $pdo->prepare("SELECT 1 FROM categories WHERE id = ? AND " . ($retiredToo
        ? '((user_id = ? AND is_active = 1) OR is_global = 1)'
        : '(user_id = ? OR is_global = 1) AND is_active = 1') . ' LIMIT 1');
    $st->execute([$category_id, $user_id]);
    return (bool) $st->fetchColumn();
}

/** ¿Cuenta de prueba creada desde el panel? Sin la migración 010 no existe ninguna. */
function user_is_test(PDO $pdo, int $userId): bool
{
    try {
        $st = $pdo->prepare('SELECT is_test FROM users WHERE id = ?');
        $st->execute([$userId]);
        return (bool) $st->fetchColumn();
    } catch (PDOException $e) {
        return false;
    }
}

// ── Invalida sesiones antiguas tras un cambio de contraseña ──────────────────
function session_enforce_password_version(PDO $pdo): void
{
    if (empty($_SESSION['user_id'])) return;
    try {
        $st = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");   // * : las columnas de la 010 pueden no estar
        $st->execute([$_SESSION['user_id']]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Migración 002 aún sin aplicar: no tumbar el sitio; se registra y se omite la comprobación.
        error_log('session_enforce_password_version: ' . $e->getMessage());
        return;
    }
    if (!$row) { $_SESSION = []; return; }

    // Cuenta suspendida, convertida en administradora (entra por el segundo paso) o con las sesiones cerradas
    $version = (int) ($row['session_version'] ?? 0);
    if (($row['status'] ?? 'active') !== 'active' || ($row['role'] ?? 'user') === 'admin'
        || ($_SESSION['session_version'] ?? 0) !== $version) {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) session_regenerate_id(true);
        return;
    }
    $_SESSION['session_version'] = $version;                   // sesión abierta antes de la migración

    // Última actividad, como mucho una escritura cada 5 minutos
    if (array_key_exists('last_seen_at', $row) && strtotime((string) $row['last_seen_at']) < time() - 300) {
        $pdo->prepare('UPDATE users SET last_seen_at = NOW() WHERE id = ?')->execute([$_SESSION['user_id']]);
    }

    if (!array_key_exists('pw_changed_at', $_SESSION)) {      // sesión previa a esta versión
        $_SESSION['pw_changed_at'] = $row['password_changed_at'];
        return;
    }
    if ($_SESSION['pw_changed_at'] !== $row['password_changed_at']) {
        $_SESSION = [];                                        // isLoggedIn() pasa a false
        session_regenerate_id(true);
    }
}

// «Mantener sesión iniciada»: sin sesión pero con la cookie, se reabre (también tras caducar por inactividad). Va aquí y no
// en session.php porque aquí $pdo existe seguro: config/database.php del hosting es propio y puede cargar session.php
// antes de conectar.
if (isset($pdo) && $pdo instanceof PDO) {
    require_once __DIR__ . '/app_log.php';
    app_log_install($pdo);                               // errores a la vista en el panel
    if (!empty($_SESSION['impersonator'])) {
        require_once __DIR__ . '/admin.php';
        admin_impersonation_check($pdo);
    }
    if (empty($_SESSION['user_id']) && empty($_SESSION['admin']) && empty($_SESSION['admin_pending'])) remember_restore($pdo);
    session_enforce_password_version($pdo);
}

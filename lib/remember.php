<?php
// lib/remember.php — «Mantener sesión iniciada».
//
// La cookie cf-remember lleva «selector:validador». En la base solo se guarda el hash del validador, así que una copia de
// la base no sirve para entrar. Deja de valer al cerrar sesión, al cambiar la contraseña, al eliminar la cuenta o tras
// REMEMBER_DAYS sin usarla; cada vez que reabre la sesión se renueva el plazo.
//
// La tabla se crea sola (como rate_limits): en el hosting las migraciones no se aplican solas. Un fallo de la base aquí
// nunca impide entrar a mano.

const REMEMBER_COOKIE = 'cf-remember';
const REMEMBER_DAYS   = 90;

function remember_ensure_table(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS remember_tokens (
        selector    CHAR(32) NOT NULL PRIMARY KEY,
        user_id     INT NOT NULL,
        token_hash  CHAR(64) NOT NULL,
        password_fp CHAR(64) NOT NULL,
        expires_at  DATETIME NOT NULL,
        created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (user_id)
    ) ENGINE=InnoDB");
}

/** @return array{0:string,1:string}|null [selector, validador], o null si no hay cookie o no tiene el formato esperado */
function remember_cookie(): ?array
{
    $raw = $_COOKIE[REMEMBER_COOKIE] ?? '';
    if (!is_string($raw) || !preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/D', $raw, $m)) return null;
    return [$m[1], $m[2]];
}

/** Token CSRF de una sesión recordada: sale del validador, así las pestañas abiertas siguen valiendo al reabrirla. */
function remember_csrf(string $validator): string
{
    return hash_hmac('sha256', 'csrf', $validator);
}

function remember_set_cookie(string $value, int $expires): void
{
    if ($value === '') unset($_COOKIE[REMEMBER_COOKIE]);
    else $_COOKIE[REMEMBER_COOKIE] = $value;
    if (headers_sent()) return;
    setcookie(REMEMBER_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => session_get_cookie_params()['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Recuerda este dispositivo. Devuelve el token CSRF que debe usar la sesión, o null si no se pudo guardar. */
function remember_issue(PDO $pdo, int $userId): ?string
{
    $selector  = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));
    try {
        remember_ensure_table($pdo);
        $pdo->exec('DELETE FROM remember_tokens WHERE expires_at < NOW()');
        $pdo->prepare('INSERT INTO remember_tokens (selector, user_id, token_hash, password_fp, expires_at)
                       SELECT ?, id, ?, SHA2(password, 256), NOW() + INTERVAL ? DAY FROM users WHERE id = ?')
            ->execute([$selector, hash('sha256', $validator), REMEMBER_DAYS, $userId]);
    } catch (PDOException $e) {
        error_log('remember_issue: ' . $e->getMessage());
        return null;
    }
    remember_set_cookie("$selector:$validator", time() + REMEMBER_DAYS * 86400);
    return remember_csrf($validator);
}

/** Si la cookie es válida, reabre la sesión. Una cookie que ya no vale se borra. */
function remember_restore(PDO $pdo): bool
{
    if (!isset($_COOKIE[REMEMBER_COOKIE])) return false;

    if ($cookie = remember_cookie()) {
        [$selector, $validator] = $cookie;
        try {
            remember_ensure_table($pdo);
            $st = $pdo->prepare('SELECT u.*, t.token_hash, t.password_fp FROM remember_tokens t
                                 JOIN users u ON u.id = t.user_id
                                 WHERE t.selector = ? AND t.expires_at > NOW()');
            $st->execute([$selector]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            // La huella de la contraseña se compara aquí y no en SQL: en el hosting las dos tablas tienen
            // intercalaciones distintas y la consulta fallaba (error 1267).
            // ni suspendidas ni administradoras (migración 010): estas últimas siempre pasan por el código
            if ($row && ($row['status'] ?? 'active') === 'active' && ($row['role'] ?? 'user') !== 'admin'
                     && hash_equals($row['token_hash'], hash('sha256', $validator))
                     && hash_equals($row['password_fp'], hash('sha256', $row['password']))) {
                $pdo->prepare('UPDATE remember_tokens SET expires_at = NOW() + INTERVAL ? DAY WHERE selector = ?')
                    ->execute([REMEMBER_DAYS, $selector]);
                remember_set_cookie("$selector:$validator", time() + REMEMBER_DAYS * 86400);
                session_login_user($row, remember_csrf($validator));
                return true;
            }
        } catch (PDOException $e) {
            error_log('remember_restore: ' . $e->getMessage());
            return false;                                       // fallo pasajero: la cookie se conserva
        }
    }
    remember_set_cookie('', time() - 42000);
    return false;
}

/** Olvida este dispositivo: al cerrar sesión, o al entrar con otra cuenta o sin marcar la casilla. */
function remember_forget(PDO $pdo): void
{
    if (!isset($_COOKIE[REMEMBER_COOKIE])) return;
    if ($cookie = remember_cookie()) {
        try {
            remember_ensure_table($pdo);
            $pdo->prepare('DELETE FROM remember_tokens WHERE selector = ? AND token_hash = ?')
                ->execute([$cookie[0], hash('sha256', $cookie[1])]);
        } catch (PDOException $e) {
            error_log('remember_forget: ' . $e->getMessage());
        }
    }
    remember_set_cookie('', time() - 42000);
}

/** Tras cambiar la contraseña: los demás dispositivos dejan de estar recordados; este sigue. */
function remember_password_changed(PDO $pdo, int $userId): void
{
    $cookie = remember_cookie();
    try {
        remember_ensure_table($pdo);
        $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ? AND NOT (selector = ? AND token_hash = ?)')
            ->execute([$userId, $cookie[0] ?? '', $cookie ? hash('sha256', $cookie[1]) : '']);
        $pdo->prepare('UPDATE remember_tokens t JOIN users u ON u.id = t.user_id SET t.password_fp = SHA2(u.password, 256)
                       WHERE t.user_id = ?')->execute([$userId]);
    } catch (PDOException $e) {
        error_log('remember_password_changed: ' . $e->getMessage());   // los tokens viejos ya no coinciden con la contraseña
    }
}

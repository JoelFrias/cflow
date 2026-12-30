<?php
// lib/session.php — Inicio de sesión endurecido + cabeceras de seguridad.
// Se carga desde config/database.php (reemplaza al session_start() simple).

// Zona horaria única de la app (PHP y MySQL): evita depender de la config del hosting.
date_default_timezone_set('America/Santo_Domingo');
if (isset($pdo) && $pdo instanceof PDO) $pdo->exec("SET time_zone = '-04:00'");

// Los errores de PHP van al log, nunca a la respuesta (rompen el JSON y filtran rutas).
if (PHP_SAPI !== 'cli') ini_set('display_errors', '0');

// HTTPS obligatorio (ver cf_https_redirect_target): antes de abrir la sesión, para no crear cookies por http.
require_once __DIR__ . '/site.php';
require_once __DIR__ . '/remember.php';
if (PHP_SAPI !== 'cli' && !headers_sent() && ($httpsTarget = cf_https_redirect_target($_SERVER)) !== null) {
    if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
        header('Location: ' . $httpsTarget, true, 301);
    } else {
        http_response_code(400);   // un POST por http ya expuso sus datos: no se «reenvía», se rechaza
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Usa https:// para acceder a CFlow.';
    }
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Expira por inactividad (2 h)
    $idleLimit = 7200;
    if (!empty($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $idleLimit) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_activity'] = time();

    // «Mantener sesión iniciada»: sin sesión pero con la cookie, se reabre (también tras caducar por inactividad)
    if (empty($_SESSION['user_id']) && isset($pdo) && $pdo instanceof PDO) remember_restore($pdo);

    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        // CSP mínima: el proyecto usa scripts inline, por eso no se restringe script-src todavía.
        header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'");
        if ($isHttps) header('Strict-Transport-Security: max-age=31536000');
    }
}

/** Deja la sesión iniciada como $user (fila de users), con un id de sesión nuevo para evitar session fixation. */
function session_login_user(array $user, ?string $csrf = null): void
{
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) session_regenerate_id(true);
    $_SESSION['user_id']       = $user['id'];
    $_SESSION['user_name']     = $user['name'];
    $_SESSION['user_username'] = $user['username'];
    $_SESSION['user_email']    = $user['email'];
    $_SESSION['pw_changed_at'] = $user['password_changed_at'] ?? null;
    $_SESSION['csrf_token']    = $csrf ?? bin2hex(random_bytes(32));
    $_SESSION['last_activity'] = time();
}

/** Termina la sesión por completo: vacía los datos, borra la cookie y destruye la sesión en el servidor. */
function session_end(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies') && !headers_sent()) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
}

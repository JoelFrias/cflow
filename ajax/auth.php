<?php
// ajax/auth.php — Controlador de autenticación
// Solo responde JSON. Nunca renderiza HTML.

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/antispam.php';
require_once __DIR__ . '/../lib/account_email.php';
require_once __DIR__ . '/../lib/admin.php';

header('Content-Type: application/json');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ─────────────────────────────────────────────────────────────
// HELPERS
// ─────────────────────────────────────────────────────────────
function json_out(bool $success, string $message, array $extra = []): void {
    echo json_encode(array_merge(
        ['success' => $success, 'message' => $message],
        $extra
    ));
    exit();
}

/**
 * Protección CSRF: verifica que el token del POST coincida con el de sesión.
 * Solo se aplica en acciones que modifican datos.
 */
function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (
        empty($token) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        json_out(false, 'Token de seguridad inválido. Recarga la página e intenta de nuevo.');
    }
}

/** Corta la petición si el bucket superó $max eventos en $window segundos. */
function rl_guard(PDO $pdo, string $bucket, int $max, int $window): void {
    $wait = rl_blocked($pdo, $bucket, $max, $window);
    if ($wait > 0) {
        http_response_code(429);
        json_out(false, "Demasiados intentos. Espera {$wait} segundos antes de volver a intentarlo.", ['retry_after' => $wait]);
    }
}

// ─────────────────────────────────────────────────────────────
// CHECK — ¿username o email ya existe?
// GET ajax/auth.php?action=check&field=username&value=xxx
// ─────────────────────────────────────────────────────────────
if ($action === 'check' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    rl_guard($pdo, 'check:ip:' . client_ip(), 60, 60);
    rl_hit($pdo, 'check:ip:' . client_ip());

    $field = $_GET['field'] ?? '';
    $value = trim($_GET['value'] ?? '');

    if (!in_array($field, ['username', 'email'], true) || $value === '') {
        json_out(false, 'Parámetros inválidos.');
    }

    // Whitelist explícita: nunca interpolar input del usuario en SQL
    $col  = $field === 'username' ? 'username' : 'email';
    $stmt = $pdo->prepare("SELECT id FROM users WHERE {$col} = ?");
    $stmt->execute([$value]);

    json_out(true, '', ['exists' => (bool) $stmt->fetch()]);
}

// ─────────────────────────────────────────────────────────────
// LOGIN
// POST ajax/auth.php   action=login
// ─────────────────────────────────────────────────────────────
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // Límite persistente (BD): por IP y por usuario, solo cuenta intentos fallidos
    $ipBucket   = 'login:ip:'   . client_ip();
    $userBucket = 'login:user:' . mb_strtolower($username);
    rl_guard($pdo, $ipBucket,   20, 120);
    rl_guard($pdo, $userBucket, 10, 120);

    if ($username === '' || $password === '') {
        json_out(false, 'Completa todos los campos.');
    }

    if (mb_strlen($username) > 150 || strlen($password) > 1024) {
        json_out(false, 'Usuario o contraseña incorrectos.');
    }

    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();

    // Tiempo parecido exista o no el usuario (evita enumeración por timing): siempre se calcula un hash
    static $dummy = '$2y$12$wuy/D31emeqHF81AycYXmOHkCuNm6sEmoLHHeowjjpOz5GxwYBX9e';
    $ok = password_verify($password, $user['password'] ?? $dummy) && $user;

    if ($ok) {
        // Sube el costo del hash si la configuración de PHP cambió
        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }

        // Limpiar el contador del usuario al autenticarse correctamente
        rl_clear($pdo, $userBucket);

        // Columnas de la migración 010: sin correrla, no existen y nadie es administrador ni está suspendido
        if (($user['status'] ?? 'active') !== 'active') {
            json_out(false, 'Esta cuenta está suspendida. Escribe a quien administra CFlow.');
        }

        // Lo que este navegador recordara antes se olvida; se vuelve a recordar solo si se marcó la casilla
        remember_forget($pdo);

        if (($user['role'] ?? 'user') === 'admin') {             // falta el código: sin sesión de usuario ni «recordar»
            admin_start_login($user);
            json_out(true, 'Falta el código de seguridad.', ['redirect' => '/admin', 'csrf_token' => $_SESSION['csrf_token']]);
        }

        if (array_key_exists('last_login_at', $user)) {
            $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
        }
        $csrf = ($_POST['remember'] ?? '') === '1' ? remember_issue($pdo, (int) $user['id']) : null;
        session_login_user($user, $csrf);

        json_out(true, 'Sesión iniciada.', [
            'redirect'   => './',
            'csrf_token' => $_SESSION['csrf_token'],
        ]);
    }

    rl_hit($pdo, $ipBucket);
    rl_hit($pdo, $userBucket);

    if (!$user && signup_awaiting($pdo, $username, $password)) {
        json_out(false, 'Falta confirmar tu correo: abre el enlace que te enviamos (revisa también el spam).', ['failed' => true]);
    }

    // Respuesta genérica: no revelar si el usuario existe. «failed»: cuenta como intento en la pantalla de acceso
    json_out(false, 'Usuario o contraseña incorrectos.', ['failed' => true]);
}

// ─────────────────────────────────────────────────────────────
// FORGOT — pide el enlace para cambiar la contraseña
// POST ajax/auth.php   action=forgot   who=usuario o email
// ─────────────────────────────────────────────────────────────
if ($action === 'forgot' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $who = trim($_POST['who'] ?? '');
    if ($who === '' || mb_strlen($who) > 150) json_out(false, 'Escribe tu usuario o tu email.');
    if (!account_email_available($pdo)) json_out(false, 'La recuperación por correo no está disponible ahora.');

    rl_guard($pdo, 'forgot:ip:' . client_ip(), 5, 3600);
    rl_hit($pdo, 'forgot:ip:' . client_ip());

    $stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE username = ? OR email = ?");
    $stmt->execute([$who, $who]);
    if ($user = $stmt->fetch()) {
        // como mucho 3 correos por hora a la misma persona, pida quien pida
        $bucket = 'forgot:user:' . $user['id'];
        if (!rl_blocked($pdo, $bucket, 3, 3600)) {
            rl_hit($pdo, $bucket);
            account_send_reset($pdo, $user);
        }
    }

    // La misma respuesta exista o no la cuenta
    json_out(true, 'Si existe una cuenta con esos datos, te enviamos un correo con un enlace para cambiar la contraseña. Revisa también la carpeta de spam.');
}

// ─────────────────────────────────────────────────────────────
// REGISTER
// POST ajax/auth.php   action=register
// ─────────────────────────────────────────────────────────────
if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($closed = registration_closed($pdo)) json_out(false, $closed);     // interruptores del panel

    // Limitar registros: 5 por hora por IP
    rl_guard($pdo, 'register:ip:' . client_ip(), 5, 3600);
    rl_hit($pdo, 'register:ip:' . client_ip());

    // Antispam: campo trampa y tiempo mínimo (lib/antispam.php). A un robot evidente se le finge éxito.
    $verdict = antispam_verdict($_POST, $_SESSION, time());
    if ($verdict === 'bot') {
        json_out(true, 'Cuenta creada.', signup_confirm_available($pdo) ? ['pending' => true] : ['redirect' => './']);
    }
    if ($verdict !== 'ok') {
        json_out(false, antispam_message($verdict));
    }

    $name     = trim($_POST['name']     ?? '');
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password =       $_POST['password'] ?? '';

    // — Validaciones del servidor (segunda capa, no confiar solo en el cliente) —
    if ($name === '' || $username === '' || $email === '' || $password === '') {
        json_out(false, 'Completa todos los campos.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_out(false, 'El email no tiene un formato válido.');
    }
    if ($err = password_policy_error($password)) {
        json_out(false, $err);
    }
    if (!preg_match('/^[a-zA-Z0-9_.\-]{3,20}$/', $username)) {
        json_out(false, 'El usuario solo puede tener letras, números, punto, guion y _ (3–20 caracteres).');
    }
    if (mb_strlen($name) > 100 || mb_strlen($email) > 150) {
        json_out(false, 'El nombre o el email son demasiado largos.');
    }
    if (($_POST['accept_terms'] ?? '') !== '1') {
        json_out(false, 'Debes aceptar los Términos y la Política de privacidad para crear tu cuenta.');
    }

    // — Con el correo configurado, la cuenta se crea al confirmar el email (lib/account_email.php) —
    if (signup_confirm_available($pdo)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) json_out(false, 'Ese nombre de usuario ya está en uso.');
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) json_out(false, 'Ese email ya está registrado.');

        // como mucho 3 correos por hora a la misma dirección, para que nadie la llene de mensajes
        $bucket = 'signup:' . sha1(mb_strtolower($email));
        rl_guard($pdo, $bucket, 3, 3600);
        rl_hit($pdo, $bucket);

        if (!signup_send($pdo, $name, $username, $email, password_hash($password, PASSWORD_DEFAULT))) {
            json_out(false, 'No pudimos enviarte el correo de confirmación. Intenta de nuevo en unos minutos.');
        }
        json_out(true, 'Revisa tu correo.', ['pending' => true]);
    }

    // — Sin correo configurado se crea directamente. Registro en transacción para garantizar atomicidad —
    try {
        $pdo->beginTransaction();

        // Verificar duplicados con bloqueo para evitar race conditions
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? FOR UPDATE");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $pdo->rollBack();
            json_out(false, 'Ese nombre de usuario ya está en uso.');
        }

        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? FOR UPDATE");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $pdo->rollBack();
            json_out(false, 'Ese email ya está registrado.');
        }

        // — Insertar —
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt   = $pdo->prepare(
            "INSERT INTO users (name, username, email, password) VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$name, $username, $email, $hashed]);
        $newId = (int) $pdo->lastInsertId();

        $pdo->commit();

    } catch (PDOException $e) {
    error_log('PDOException ['.basename(__FILE__).']: '.$e->getMessage().' | '.$e->getFile().':'.$e->getLine());
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e->getCode() !== '23000') app_log_exception($e);        // un duplicado no es un fallo
        // Fallback ante violación de unique constraint por race condition
        if (str_contains($e->getMessage(), 'username')) json_out(false, 'El nombre de usuario ya existe.');
        if (str_contains($e->getMessage(), 'email'))    json_out(false, 'El email ya existe.');
        json_out(false, 'Error al crear la cuenta. Intenta más tarde.');
    }

    // Entra directamente con la cuenta recién creada
    remember_forget($pdo);
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$newId]);
    $newUser = $stmt->fetch();
    session_login_user($newUser);
    // la cuenta ya está creada: un fallo con el correo no debe parecer un registro fallido
    try {
        if (account_email_available($pdo)) account_send_verification($pdo, $newUser);
    } catch (Throwable $e) {
        error_log('verificación al registrar: ' . $e->getMessage());
    }
    json_out(true, 'Cuenta creada.', ['redirect' => './', 'csrf_token' => $_SESSION['csrf_token']]);
}

// ─────────────────────────────────────────────────────────────
// LOGOUT
// POST ajax/auth.php   action=logout  (cambiado de GET a POST + CSRF)
// ─────────────────────────────────────────────────────────────
if ($action === 'logout') {

    verify_csrf();

    // Destruir completamente la sesión
    remember_forget($pdo);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(), '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();

    json_out(true, 'Sesión cerrada.', ['redirect' => './']);
}

// Acción no reconocida
json_out(false, 'Acción no reconocida.');
<?php
// lib/account_email.php — Correos de la cuenta: recuperar la contraseña, confirmar el email y terminar el registro.
// Cada enlace lleva un token de un solo uso y con caducidad; en la base solo se guarda su hash (migración 008).
// Requiere lib/security.php ya cargado (política de contraseñas y límite de intentos).

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/site.php';

const EMAIL_RESET_MINUTES  = 60;
const EMAIL_VERIFY_MINUTES = 2880;   // 48 horas
const EMAIL_SIGNUP_MINUTES = 1440;   // 24 horas

/** ¿Está aplicada la migración 008? Sin ella no se ofrece nada de esto y el resto de la app sigue igual. */
function account_email_schema(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT 1 FROM email_tokens LIMIT 0');
        $pdo->query('SELECT email_verified_at FROM users LIMIT 0');
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Dirección de los enlaces que van por correo: SITE_URL. Trabajando en local, la que se está usando: con la SITE_URL de
 * producción en el .env, el enlace llevaba a la web publicada, donde ese código no existe, y salía como vencido.
 */
function account_link(string $path): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    // las dos cosas a la vez solo ocurren en el propio equipo: en el hosting la cabecera Host no decide nada
    if (in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) && preg_match('/^(localhost|127\.0\.0\.1)(:\d{1,5})?$/D', $host)) {
        return "http://$host/$path";
    }
    return site_url($path);
}

function account_email_available(PDO $pdo): bool
{
    return mail_enabled() && account_email_schema($pdo);
}

/** Crea un token para $purpose ('reset' | 'verify'); los anteriores del mismo tipo dejan de valer. */
function email_token_create(PDO $pdo, int $userId, string $purpose, string $email, int $minutes): string
{
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('DELETE FROM email_tokens WHERE (user_id = ? AND purpose = ?) OR expires_at < NOW()')->execute([$userId, $purpose]);
    $pdo->prepare('INSERT INTO email_tokens (token_hash, user_id, purpose, email, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ? MINUTE)')
        ->execute([hash('sha256', $token), $userId, $purpose, $email, $minutes]);
    return $token;
}

/** La persona del token si todavía vale (no caducó ni cambió de correo desde que se envió), o null. */
function email_token_user(PDO $pdo, string $token, string $purpose): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return null;
    $st = $pdo->prepare('SELECT u.id, u.username, u.email, t.email AS sent_to FROM email_tokens t JOIN users u ON u.id = t.user_id
                         WHERE t.token_hash = ? AND t.purpose = ? AND t.expires_at > NOW()');
    $st->execute([hash('sha256', $token), $purpose]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    // se compara aquí y no en SQL: las dos tablas pueden tener distinta intercalación en el hosting
    return ($row && strcasecmp($row['email'], $row['sent_to']) === 0) ? $row : null;
}

/** Gasta el token. Solo devuelve true a UNA de dos peticiones simultáneas. */
function email_token_consume(PDO $pdo, string $token): bool
{
    $st = $pdo->prepare('DELETE FROM email_tokens WHERE token_hash = ?');
    $st->execute([hash('sha256', $token)]);
    return $st->rowCount() === 1;
}

/** @param array{id:int|string,username:string,email:string} $user */
function account_send_reset(PDO $pdo, array $user): bool
{
    if (user_is_test($pdo, (int) $user['id'])) return true;          // cuentas de prueba: no se envía nada
    $token = email_token_create($pdo, (int) $user['id'], 'reset', $user['email'], EMAIL_RESET_MINUTES);
    [$html, $text] = mail_body(
        'Cambia tu contraseña',
        "Pediste una contraseña nueva para CFlow. Tu usuario es {$user['username']}.",
        'Elegir contraseña nueva',
        account_link('restablecer?token=' . $token),
        'El enlace vale 1 hora y sirve una sola vez. Si no lo pediste, ignora este correo: tu contraseña no cambia.'
    );
    return mail_send($user['email'], 'Cambia tu contraseña de CFlow', $html, $text, '', 'restablecer', (int) $user['id']);
}

/** @param array{id:int|string,email:string} $user */
function account_send_verification(PDO $pdo, array $user): bool
{
    if (user_is_test($pdo, (int) $user['id'])) return true;
    $token = email_token_create($pdo, (int) $user['id'], 'verify', $user['email'], EMAIL_VERIFY_MINUTES);
    [$html, $text] = mail_body(
        'Confirma tu correo',
        'Confirma que este correo es tuyo para usar tu cuenta de CFlow.',
        'Confirmar mi correo',
        account_link('verificar?token=' . $token),
        'El enlace vale 48 horas. Si no creaste una cuenta en CFlow, ignora este correo.'
    );
    return mail_send($user['email'], 'Confirma tu correo en CFlow', $html, $text, '', 'confirmar', (int) $user['id']);
}

/** Cambia la contraseña con un enlace de recuperación. Devuelve el mensaje de error, o null si se cambió. */
function account_reset_password(PDO $pdo, string $token, string $new, string $confirm): ?string
{
    if ($new !== $confirm) return 'Las contraseñas no coinciden.';
    if ($err = password_policy_error($new)) return $err;
    $user = email_token_user($pdo, $token, 'reset');
    if (!$user || !email_token_consume($pdo, $token)) return 'El enlace ya no es válido. Pide uno nuevo.';

    // password_changed_at cierra las sesiones abiertas; las recordadas caen porque cambia el hash (lib/remember.php).
    // Quien recibe el enlace demuestra que el correo es suyo: queda confirmado.
    $pdo->prepare('UPDATE users SET password = ?, password_changed_at = NOW(), email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
    rl_clear($pdo, 'login:user:' . mb_strtolower($user['username']));      // si quedó bloqueada por probar, ya puede entrar
    rl_clear($pdo, 'login:user:' . mb_strtolower($user['email']));
    return null;
}

function account_verify_email(PDO $pdo, string $token): bool
{
    $user = email_token_user($pdo, $token, 'verify');
    if (!$user || !email_token_consume($pdo, $token)) return false;
    $pdo->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ?')->execute([$user['id']]);
    return true;
}

// ── Confirmación obligatoria ────────────────────────────────────────────────
// Quien tenga el correo sin confirmar no puede usar la app. Lo aplican index.php, lib/ajax.php y las descargas.

/** Sin envío de correos (o sin la migración 008) nunca se exige: nadie podría cumplirlo. */
function account_email_required(PDO $pdo, int $userId): bool
{
    if (!account_email_available($pdo) || user_is_test($pdo, $userId)) return false;
    $st = $pdo->prepare('SELECT email_verified_at IS NULL FROM users WHERE id = ?');
    $st->execute([$userId]);
    return (bool) $st->fetchColumn();
}

/** Guarda el correo (por si estaba mal escrito) y le envía el enlace. Devuelve el mensaje de error, o null. */
function account_request_verification(PDO $pdo, int $userId, string $email): ?string
{
    $email = trim($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) return 'Escribe un correo válido.';
    $st = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
    $st->execute([$email, $userId]);
    if ($st->fetch()) return 'Ese email ya está en uso.';

    $bucket = 'verify:user:' . $userId;
    if (rl_blocked($pdo, $bucket, 5, 3600)) return 'Ya te enviamos varios correos. Espera una hora e intenta de nuevo.';
    rl_hit($pdo, $bucket);
    try {
        $pdo->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$email, $userId]);
    } catch (PDOException $e) {
        return 'Ese email ya está en uso.';                     // otro se quedó con él entre la comprobación y el cambio
    }
    return account_send_verification($pdo, ['id' => $userId, 'email' => $email])
        ? null : 'No se pudo enviar el correo. Intenta más tarde.';
}

// ── Registro: la cuenta se crea al confirmar el correo (migración 009) ──────
// Puede haber varios registros pendientes con el mismo correo: uno nuevo no anula el enlace de otro, así nadie puede
// cambiar el registro de otra persona por el suyo. Al confirmar uno se borran todos los de ese correo.

/** Sin envío de correos o sin las migraciones, el registro crea la cuenta directamente, como antes. */
function signup_confirm_available(PDO $pdo): bool
{
    if (!account_email_available($pdo)) return false;
    try {
        $pdo->query('SELECT 1 FROM pending_signups LIMIT 0');
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/** Guarda el registro sin crear la cuenta y envía el enlace. Devuelve false si el correo no salió. */
function signup_send(PDO $pdo, string $name, string $username, string $email, string $passwordHash): bool
{
    $token = bin2hex(random_bytes(32));
    $pdo->exec('DELETE FROM pending_signups WHERE expires_at < NOW()');
    $pdo->prepare('INSERT INTO pending_signups (token_hash, name, username, email, password, expires_at)
                   VALUES (?, ?, ?, ?, ?, NOW() + INTERVAL ? MINUTE)')
        ->execute([hash('sha256', $token), $name, $username, $email, $passwordHash, EMAIL_SIGNUP_MINUTES]);
    [$html, $text] = mail_body(
        'Confirma tu correo',
        'Falta un paso: confirma este correo para crear tu cuenta de CFlow.',
        'Crear mi cuenta',
        account_link('verificar?token=' . $token),
        'El enlace vale 24 horas. Si no pediste una cuenta en CFlow, ignora este correo: no se creará nada.'
    );
    return mail_send($email, 'Confirma tu correo para crear tu cuenta de CFlow', $html, $text, '', 'registro');
}

/** El registro pendiente de ese enlace si todavía vale, o null. */
function signup_pending(PDO $pdo, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return null;
    try {
        $st = $pdo->prepare('SELECT * FROM pending_signups WHERE token_hash = ? AND expires_at > NOW()');
        $st->execute([hash('sha256', $token)]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        return null;                                            // sin la migración 009 no hay registros pendientes
    }
}

/** Crea la cuenta de un registro pendiente. Devuelve la fila del usuario, o el mensaje de error. */
function signup_confirm(PDO $pdo, string $token): array|string
{
    $invalid = 'Este enlace ya no es válido: caducó o ya se usó.';
    $p = signup_pending($pdo, $token);
    if (!$p) return $invalid;
    if ($closed = registration_closed($pdo)) return $closed;          // el enlace no se gasta

    try {
        $pdo->beginTransaction();
        // gastar el enlace primero: de dos peticiones simultáneas solo una sigue
        $st = $pdo->prepare('DELETE FROM pending_signups WHERE token_hash = ?');
        $st->execute([hash('sha256', $token)]);
        if ($st->rowCount() !== 1) {
            $pdo->rollBack();
            return $invalid;
        }
        // alguien pudo quedarse con el usuario o el correo mientras tanto
        $st = $pdo->prepare('SELECT 1 FROM users WHERE username = ? OR email = ?');
        $st->execute([$p['username'], $p['email']]);
        if ($st->fetch()) {
            $pdo->rollBack();
            return 'Ese usuario o ese correo ya están registrados. Inicia sesión, o regístrate de nuevo con otro usuario.';
        }
        $pdo->prepare('INSERT INTO users (name, username, email, password, email_verified_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$p['name'], $p['username'], $p['email'], $p['password']]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('DELETE FROM pending_signups WHERE email = ?')->execute([$p['email']]);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('signup_confirm: ' . $e->getMessage());
        return 'No se pudo crear la cuenta. Intenta de nuevo.';
    }

    $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC);
}

/** ¿Quien intenta entrar tiene un registro sin confirmar? Solo lo sabe quien acierta su contraseña. */
function signup_awaiting(PDO $pdo, string $who, string $password): bool
{
    if (!signup_confirm_available($pdo)) return false;
    $st = $pdo->prepare('SELECT password FROM pending_signups WHERE (username = ? OR email = ?) AND expires_at > NOW()
                         ORDER BY created_at DESC LIMIT 3');
    $st->execute([$who, $who]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $hash) {
        if (password_verify($password, $hash)) return true;
    }
    return false;
}

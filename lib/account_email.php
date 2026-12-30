<?php
// lib/account_email.php — Correos de la cuenta: recuperar la contraseña y confirmar el email.
// Cada enlace lleva un token de un solo uso y con caducidad; en la base solo se guarda su hash (migración 008).
// Requiere lib/security.php ya cargado (política de contraseñas y límite de intentos).

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/site.php';

const EMAIL_RESET_MINUTES  = 60;
const EMAIL_VERIFY_MINUTES = 2880;   // 48 horas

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
    $token = email_token_create($pdo, (int) $user['id'], 'reset', $user['email'], EMAIL_RESET_MINUTES);
    [$html, $text] = mail_body(
        'Cambia tu contraseña',
        "Pediste una contraseña nueva para CFlow. Tu usuario es {$user['username']}.",
        'Elegir contraseña nueva',
        site_url('restablecer?token=' . $token),
        'El enlace vale 1 hora y sirve una sola vez. Si no lo pediste, ignora este correo: tu contraseña no cambia.'
    );
    return mail_send($user['email'], 'Cambia tu contraseña de CFlow', $html, $text);
}

/** @param array{id:int|string,email:string} $user */
function account_send_verification(PDO $pdo, array $user): bool
{
    $token = email_token_create($pdo, (int) $user['id'], 'verify', $user['email'], EMAIL_VERIFY_MINUTES);
    [$html, $text] = mail_body(
        'Confirma tu correo',
        'Confirma que este correo es tuyo para poder recuperar tu cuenta si olvidas la contraseña.',
        'Confirmar mi correo',
        site_url('verificar?token=' . $token),
        'El enlace vale 48 horas. Si no creaste una cuenta en CFlow, ignora este correo.'
    );
    return mail_send($user['email'], 'Confirma tu correo en CFlow', $html, $text);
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

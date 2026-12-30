<?php
// lib/mailer.php — Único punto de envío de correo de CFlow. InfinityFree desactiva mail(), así que se usa un servidor
// SMTP externo por el puerto 587 (por defecto Gmail con una «contraseña de aplicación»), con PHPMailer.
//
// Se configura en .env: MAIL_USERNAME y MAIL_PASSWORD (opcionales: MAIL_FROM_NAME, MAIL_HOST, MAIL_PORT y
// MAIL_FEEDBACK_TO, a quién llegan las sugerencias). Sin ellos la
// app funciona igual y no ofrece nada que dependa del correo.
//
// Para un correo nuevo: [$html, $texto] = mail_body(…); mail_send($para, $asunto, $html, $texto, '', $tipo, $idUsuario);
// Cada envío queda anotado para el panel (lib/app_log.php), con la dirección oculta en parte.

require_once __DIR__ . '/app_log.php';

const MAIL_KEYS = ['MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_FROM_NAME', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_FEEDBACK_TO'];

/** Valor de la configuración del correo en .env. Solo lee las claves de MAIL_KEYS. */
function mail_env(string $key, string $default = ''): string
{
    static $env = null;
    if ($env === null) {
        $env = [];
        $file = dirname(__DIR__) . '/.env';
        foreach ((is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : []) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
            [$k, $v] = explode('=', $line, 2);
            if (in_array(trim($k), MAIL_KEYS, true)) $env[trim($k)] = trim($v, " \t\"'");
        }
    }
    return ($env[$key] ?? '') !== '' ? $env[$key] : $default;
}

/** Las pruebas sustituyen el envío poniendo un callable en $GLOBALS['CF_MAIL_TRANSPORT']. */
function mail_enabled(): bool
{
    return isset($GLOBALS['CF_MAIL_TRANSPORT']) || (mail_env('MAIL_USERNAME') !== '' && mail_env('MAIL_PASSWORD') !== '');
}

/**
 * Cuerpo sencillo con un botón, en HTML y en texto. No metas aquí texto libre escrito por la persona (su nombre, por
 * ejemplo): alguien podría registrarse con el correo de otro y usarlo para enviarle publicidad.
 * @return array{0:string,1:string}
 */
function mail_body(string $title, string $intro, string $button, string $url, string $note): array
{
    $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:0 auto;padding:16px;color:#111">'
          . '<h2 style="color:#1a1a2e;margin:0 0 12px">' . $e($title) . '</h2>'
          . '<p>' . $e($intro) . '</p>'
          . '<p style="margin:24px 0"><a href="' . $e($url) . '" style="background:#1a1a2e;color:#fff;text-decoration:none;padding:12px 20px;border-radius:8px;display:inline-block">' . $e($button) . '</a></p>'
          . '<p style="font-size:13px;color:#555">' . $e($note) . '</p>'
          . '<p style="font-size:12px;color:#777;word-break:break-all">Si el botón no funciona, copia esta dirección en tu navegador:<br>' . $e($url) . '</p>'
          . '</div>';
    return [$html, "$title\n\n$intro\n\n$button: $url\n\n$note\n"];
}

/** Envía un correo. Devuelve false (y lo anota en el log) si no se pudo; nunca lanza. */
function mail_send(string $to, string $subject, string $html, string $text, string $replyTo = '', string $kind = 'otro', ?int $userId = null,
                   ?array $attachment = null): bool            // ['name' => …, 'data' => …, 'type' => …]
{
    if (str_ends_with(strtolower($to), '@prueba.invalid')) return true;   // cuentas de prueba del panel: no existen
    if (isset($GLOBALS['CF_MAIL_TRANSPORT'])) {
        $ok = (bool) ($GLOBALS['CF_MAIL_TRANSPORT'])($to, $subject, $html, $text, $replyTo, $attachment);
        app_mail_record($kind, $to, $ok, $ok ? '' : 'El envío falló', $userId);
        return $ok;
    }
    if (!mail_enabled()) return false;

    require_once __DIR__ . '/../third_party/phpmailer/Exception.php';
    require_once __DIR__ . '/../third_party/phpmailer/PHPMailer.php';
    require_once __DIR__ . '/../third_party/phpmailer/SMTP.php';
    try {
        $m = new PHPMailer\PHPMailer\PHPMailer(true);
        $m->isSMTP();
        $m->Host    = mail_env('MAIL_HOST', 'smtp.gmail.com');
        $m->Port    = (int) mail_env('MAIL_PORT', '587');
        $m->Timeout = 15;
        $m->CharSet = 'UTF-8';
        if (in_array($m->Host, ['127.0.0.1', 'localhost'], true)) {
            $m->SMTPAutoTLS = false;                                        // servidor falso de pruebas: sin cifrado ni clave
        } else {
            $m->SMTPAuth   = true;                                          // fuera del propio equipo, siempre cifrado
            $m->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $m->Username   = mail_env('MAIL_USERNAME');
            $m->Password   = str_replace(' ', '', mail_env('MAIL_PASSWORD'));   // Google la muestra en grupos de 4
        }
        $m->setFrom(mail_env('MAIL_USERNAME'), mail_env('MAIL_FROM_NAME', 'CFlow'));
        $m->addAddress($to);
        if ($replyTo !== '') $m->addReplyTo($replyTo);
        $m->Subject = $subject;
        $m->isHTML(true);
        $m->Body    = $html;
        $m->AltBody = $text;
        if ($attachment) $m->addStringAttachment($attachment['data'], $attachment['name'], 'base64', $attachment['type']);
        $ok = $m->send();
        app_mail_record($kind, $to, $ok, '', $userId);
        return $ok;
    } catch (Throwable $e) {
        error_log('mail_send: ' . $e->getMessage());
        app_mail_record($kind, $to, false, $e->getMessage(), $userId);
        return false;
    }
}

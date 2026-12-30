<?php
// lib/suggestions.php — «Errores y sugerencias»: lo que escribe una persona se envía por correo al responsable de la app.
// Requiere lib/api.php (ApiException) y lib/security.php (límite de intentos) ya cargados.

require_once __DIR__ . '/mailer.php';

const SUGGESTION_TYPES = ['bug' => 'Error', 'idea' => 'Sugerencia'];
const SUGGESTION_MIN = 10;
const SUGGESTION_MAX = 2000;

/** Envía el mensaje; si no puede, lanza ApiException con el texto para la persona. */
function suggestion_send(PDO $pdo, int $userId, string $type, string $message, string $userAgent): void
{
    $message = trim(str_replace("\r\n", "\n", $message));
    if (!isset(SUGGESTION_TYPES[$type])) throw new ApiException('Elige si es un error o una sugerencia.');
    if (mb_strlen($message) < SUGGESTION_MIN) throw new ApiException('Cuéntanos un poco más (mínimo ' . SUGGESTION_MIN . ' caracteres).');
    if (mb_strlen($message) > SUGGESTION_MAX) throw new ApiException('El mensaje es demasiado largo (máximo ' . SUGGESTION_MAX . ' caracteres).');
    if (!mail_enabled()) throw new ApiException('El envío no está disponible ahora. Intenta más tarde.');
    if (user_is_test($pdo, $userId)) throw new ApiException('Cuenta de prueba: el mensaje no se envía por correo.');

    $bucket = 'suggestion:user:' . $userId;
    if (rl_blocked($pdo, $bucket, 5, 3600)) throw new ApiException('Ya enviaste varios mensajes. Espera una hora e intenta de nuevo.');
    rl_hit($pdo, $bucket);

    $st = $pdo->prepare('SELECT name, username, email FROM users WHERE id = ?');
    $st->execute([$userId]);
    $user = $st->fetch(PDO::FETCH_ASSOC);
    if (!$user) throw new ApiException('Usuario no encontrado.');

    $details = "De: {$user['name']} (usuario {$user['username']}, {$user['email']})\n"
             . 'Fecha: ' . date('d/m/Y H:i') . "\n"
             . 'Navegador: ' . mb_substr($userAgent, 0, 300);
    $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<div style="font-family:Arial,sans-serif;color:#111"><p style="white-space:pre-wrap">' . $e($message) . '</p>'
          . '<hr><p style="font-size:12px;color:#666">' . nl2br($e($details)) . '</p></div>';

    $sent = mail_send(
        mail_env('MAIL_FEEDBACK_TO', mail_env('MAIL_USERNAME')),
        '[CFlow] ' . SUGGESTION_TYPES[$type] . ' de ' . $user['username'],
        $html,
        "$message\n\n---\n$details\n",
        $user['email']                                        // «Responder» contesta a la persona
    );
    if (!$sent) throw new ApiException('No se pudo enviar. Tu texto sigue ahí: intenta de nuevo en unos minutos.');
}

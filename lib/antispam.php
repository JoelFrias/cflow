<?php
// lib/antispam.php — Defensas contra registros automáticos que NO molestan a las personas:
//
//   1. Campo trampa (honeypot): un campo «website» oculto con CSS y fuera del orden de tabulación. Una persona
//      nunca lo ve ni lo rellena; los robots que completan «todo» sí. Se les responde con un falso éxito para
//      que no sepan que fueron detectados.
//   2. Tiempo mínimo: el servidor anota (en la sesión) cuándo pintó el formulario. Un envío a los pocos
//      milisegundos de pintarlo, o sin haberlo pintado nunca (POST directo sin sesión), no es humano.
//   3. Los límites por IP que ya existen (lib/security.php: 5 registros por hora, 5/20 intentos de acceso).
//
// La decisión es una función PURA (antispam_verdict) para poder probarla sin sesión ni base de datos.

const ANTISPAM_MIN_SECONDS = 2;          // menos que esto desde que se pintó el formulario = robot
const ANTISPAM_MAX_SECONDS = 6 * 3600;   // más que esto: la página caducó (que la recargue)
const ANTISPAM_FIELD       = 'website';  // nombre del campo trampa

/** Anota el momento en que se pintó el formulario de registro (llamar al renderizar index.php). */
function antispam_stamp(): void
{
    $_SESSION['form_rendered_at'] = time();
}

/**
 * ok | bot (campo trampa relleno) | missing (sin marca de tiempo) | too_fast | expired
 *
 * @param array $post    $_POST
 * @param array $session $_SESSION
 */
function antispam_verdict(array $post, array $session, int $now, int $minSeconds = ANTISPAM_MIN_SECONDS): string
{
    if (trim((string) ($post[ANTISPAM_FIELD] ?? '')) !== '') return 'bot';
    $at = $session['form_rendered_at'] ?? null;
    if (!is_int($at) || $at <= 0 || $at > $now) return 'missing';
    $age = $now - $at;
    if ($age < $minSeconds) return 'too_fast';
    if ($age > ANTISPAM_MAX_SECONDS) return 'expired';
    return 'ok';
}

/** Mensaje para la persona cuando no es un robot evidente (el caso «bot» no recibe mensaje: se le finge éxito). */
function antispam_message(string $verdict): string
{
    return match ($verdict) {
        'too_fast' => 'Fue demasiado rápido. Espera un momento e inténtalo de nuevo.',
        default    => 'La página caducó. Recárgala e inténtalo de nuevo.',
    };
}

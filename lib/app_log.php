<?php
// lib/app_log.php — Errores de PHP y JavaScript y correos enviados, para verlos en el panel (migración 011).
// Sin la migración no se guarda nada y la app sigue igual. Ninguna función de aquí puede fallar hacia fuera.
// Antes de guardar se quitan correos, valores entre comillas y cifras: ni datos de una persona ni montos.

const APP_ERRORS_MAX = 200;   // errores distintos guardados; al llenarse se va el que más tiempo lleva sin repetirse
const APP_LOG_DAYS   = 30;    // errores y correos

/** La conexión con la que guardar (lib/security.php la pasa al cargarse). */
function app_log_pdo(?PDO $set = null): ?PDO
{
    static $pdo = null;
    return $pdo = $set ?? $pdo;
}

/** Quita de un mensaje lo que pueda identificar a alguien; los nombres de variables y columnas se conservan. */
function app_log_scrub(string $text): string
{
    $text = mb_scrub($text, 'UTF-8');
    $text = preg_replace('/[^\s@<>\'"()]+@[^\s@<>\'"()]+\.[a-z]{2,}/iu', '[correo]', $text) ?? '';
    $text = preg_replace('/\b(entry|value:?) \'[^\']*\'/i', "$1 '…'", $text) ?? '';      // errores de la base de datos
    // frases entre comillas. Se recorren por parejas (así «'x' for key 'y'» no se toma por una sola) y el apóstrofo
    // de «can't» no abre comillas
    $text = preg_replace_callback('/(?<![\p{L}\d])(["\'])((?:(?!\1)[^\n])*)\1/u',
        fn(array $m) => preg_match('/\s/', $m[2]) ? "'…'" : $m[0], $text) ?? '';
    $text = preg_replace('/«[^»\n]*»/u', "'…'", $text) ?? '';
    $text = preg_replace('/\b\d{3,}(?:[.,]\d+)*\b|\b\d+[.,]\d+\b/', 'N', $text) ?? '';
    return mb_substr(trim($text), 0, 500);
}

/** La traza de JavaScript: se quitan correos y consultas, pero las líneas y columnas sirven. */
function app_log_scrub_frames(string $trace): string
{
    return preg_replace('/[^\s@<>\'"()\/]+@[^\s@<>\'"()\/:]+\.[a-z]{2,}/iu', '[correo]', mb_scrub($trace, 'UTF-8')) ?? '';
}

/** «/ruta/completa/lib/x.php» + 12 → «lib/x.php:12». */
function app_log_where(string $file, int $line): string
{
    return str_replace(dirname(__DIR__) . '/', '', $file) . ':' . $line;
}

/** La petición en curso sin sus valores: ruta, módulo y acción (nunca el resto: puede llevar un token). */
function app_log_request(): string
{
    $what = [];
    foreach (['module', 'action'] as $key) {
        $value = $_GET[$key] ?? $_POST[$key] ?? null;
        if (is_string($value) && preg_match('/^[a-z_]{1,40}$/', $value)) $what[] = "$key=$value";
    }
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    return mb_substr($path . ($what ? '?' . implode('&', $what) : ''), 0, 255);
}

/** Anota un error; los iguales (mismo mensaje y sitio) se agrupan y uno resuelto que vuelve se reabre. */
function app_error_record(string $source, string $message, string $location, string $trace = ''): void
{
    if (!($pdo = app_log_pdo())) return;
    try {
        $message  = app_log_scrub($message);
        $location = mb_substr($location, 0, 255);
        $now      = date('Y-m-d H:i:s');
        $st = $pdo->prepare('INSERT INTO app_errors (fingerprint, source, message, location, trace, url, user_agent, first_seen, last_seen)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), trace = VALUES(trace),
                                 url = VALUES(url), user_agent = VALUES(user_agent), resolved_at = NULL');
        $st->execute([sha1("$source|$message|$location"), $source, $message, $location, mb_substr($trace, 0, 2000),
            app_log_request(), mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), $now, $now]);
        if ($st->rowCount() === 1 && (int) $pdo->query('SELECT COUNT(*) FROM app_errors')->fetchColumn() > APP_ERRORS_MAX) {
            $pdo->exec('DELETE FROM app_errors ORDER BY last_seen, first_seen LIMIT 1');
        }
    } catch (Throwable $e) {
        // sin la migración 011 (o sin base): queda solo en el registro del servidor
    }
}

/**
 * Una excepción atrapada que la persona ve como «ocurrió un error». Las que son un mensaje para ella (ApiException y
 * la Exception a secas de las validaciones, como «Monto inválido») no son fallos y no se anotan.
 */
function app_log_exception(Throwable $e): void
{
    if ($e instanceof ApiException || get_class($e) === 'Exception') return;
    $trace = [];
    foreach (array_slice($e->getTrace(), 0, 8) as $f) {      // sin argumentos: pueden llevar datos
        $trace[] = (isset($f['file']) ? app_log_where($f['file'], (int) $f['line']) . ' ' : '') . ($f['function'] ?? '') . '()';
    }
    app_error_record('php', get_class($e) . ': ' . $e->getMessage(), app_log_where($e->getFile(), $e->getLine()), implode("\n", $trace));
}

/** Recoge avisos y errores fatales de PHP y los guarda al terminar la petición (fuera de cualquier transacción). */
function app_log_install(PDO $pdo): void
{
    app_log_pdo($pdo);
    static $done = false;
    if ($done || PHP_SAPI === 'cli') return;
    $done  = true;
    $queue = new ArrayObject();
    set_error_handler(function (int $severity, string $message, string $file, int $line) use ($queue): bool {
        if ((error_reporting() & $severity) && !($severity & (E_DEPRECATED | E_USER_DEPRECATED)) && count($queue) < 5) {
            $queue["$file:$line:$message"] = [$message, app_log_where($file, $line)];
        }
        return false;                                          // PHP sigue con su registro de siempre
    });
    register_shutdown_function(function () use ($pdo, $queue) {
        $last = error_get_last();
        if ($last && ($last['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR))) {
            // solo la primera línea: la traza de una excepción sin atrapar puede llevar argumentos
            $first = str_replace(dirname(__DIR__) . '/', '', strtok($last['message'], "\n"));
            $queue['fatal'] = [$first, app_log_where($last['file'], $last['line'])];
        }
        if (!count($queue)) return;
        try {
            if ($pdo->inTransaction()) $pdo->rollBack();
        } catch (Throwable $e) {
        }
        foreach ($queue as [$message, $where]) app_error_record('php', $message, $where);
    });
}

/** «an***@gmail.com»: lo justo para reconocer un envío. */
function app_log_mask(string $email): string
{
    [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($user, 0, 2) . '***@' . $domain;
}

function app_mail_record(string $kind, string $to, bool $ok, string $error = '', ?int $userId = null): void
{
    if (!($pdo = app_log_pdo())) return;
    try {
        $pdo->prepare('INSERT INTO mail_log (user_id, kind, recipient, ok, error, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $kind, mb_substr(app_log_mask($to), 0, 150), (int) $ok, mb_substr(app_log_scrub($error), 0, 255), date('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        // sin la migración 011
    }
}

/** Sin cron: se limpia al abrir el panel. */
function app_log_cleanup(PDO $pdo): void
{
    foreach ([
        'DELETE FROM app_errors WHERE last_seen < NOW() - INTERVAL ' . APP_LOG_DAYS . ' DAY',
        'DELETE FROM mail_log WHERE created_at < NOW() - INTERVAL ' . APP_LOG_DAYS . ' DAY',
        'DELETE FROM admin_audit WHERE created_at < NOW() - INTERVAL 12 MONTH',
    ] as $sql) {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            // tabla de una migración aún sin correr
        }
    }
}

<?php
// lib/api.php — Respuestas JSON y validaciones compartidas por los endpoints.

/** Error de negocio con datos extra para el cliente (p. ej. is_card, is_old). */
class ApiException extends Exception
{
    public array $extra;
    public function __construct(string $message, array $extra = [], int $code = 0)
    {
        parent::__construct($message, $code);
        $this->extra = $extra;
    }
}

function json_ok(string $message = '', array $extra = []): never
{
    echo json_encode(array_merge(['success' => true, 'message' => $message], $extra));
    exit;
}

/** Éxito que solo entrega datos: {success:true, ...$payload} (sin clave «message», como las lecturas de listados). */
function json_data(array $payload): never
{
    echo json_encode(array_merge(['success' => true], $payload));
    exit;
}

function json_fail(string $message, array $extra = [], int $http = 200): never
{
    if ($http !== 200) http_response_code($http);
    echo json_encode(array_merge(['success' => false, 'message' => $message], $extra));
    exit;
}

/** Fecha estricta YYYY-MM-DD (rechaza 2026-02-31). */
function valid_date(string $d): bool
{
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}

/** Valor dentro de una lista blanca. */
function in_list(string $v, array $allowed): bool
{
    return in_array($v, $allowed, true);
}

/**
 * Manejo común de errores de un endpoint: deshace la transacción abierta,
 * registra los errores de BD y responde JSON sin filtrar detalles internos.
 */
function api_handle_exception(PDO $pdo, Throwable $e, string $context = ''): never
{
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (function_exists('app_log_exception')) app_log_exception($e);       // los fallos quedan a la vista en el panel

    if ($e instanceof PDOException) {
        error_log("PDOException [{$context}]: " . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine());
        json_fail('Error en la base de datos. Por favor, inténtalo de nuevo.');
    }
    if ($e instanceof Error) {   // TypeError, etc.: bug de programación, no se muestra al usuario
        error_log("Error [{$context}]: " . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine());
        json_fail('Ocurrió un error inesperado. Inténtalo de nuevo.');
    }
    json_fail($e->getMessage(), $e instanceof ApiException ? $e->extra : []);
}

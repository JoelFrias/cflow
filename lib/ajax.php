<?php
// lib/ajax.php — Arranque común de los endpoints JSON de ajax/.
//
// Cada endpoint empieza igual:
//
//     require_once __DIR__ . '/../lib/ajax.php';
//     [$pdo, $user_id, $action] = ajax_boot(['transactions', 'cards']);   // libs que necesita
//     try { switch ($action) { … default: ajax_unknown_action(); } }
//     catch (Throwable $e) { api_handle_exception($pdo, $e, 'cards'); }
//
// Orden de las comprobaciones (fijado por tests/e2e/golden.js):
//   1. CSRF en peticiones que no son GET/HEAD/OPTIONS      → 403
//   2. sesión iniciada                                      → 401 «Sesión expirada.»
//   3. método POST (solo si opts['post_only'])              → 405
// Todas las rutas se resuelven con __DIR__: no dependen del directorio de trabajo.
//
// No lo usan (a propósito): ajax/admin.php (sesión de administrador aparte), ajax/auth.php (no exige sesión), ajax/export.php (CSV) ni
// ajax/generate_statement.php (PDF): responden en otros formatos y solo cambian sus require a __DIR__.

/**
 * @param string[] $libs  nombres de lib/<nombre>.php que necesita el endpoint (api y money ya van incluidos)
 * @param array    $opts  post_only => true: rechaza cualquier método que no sea POST
 * @return array{0:PDO,1:int,2:string} [$pdo, $user_id, $action]
 */
function ajax_boot(array $libs = [], array $opts = []): array
{
    $root = dirname(__DIR__);

    // config/database.php crea $pdo en el ámbito donde se incluye; aquí es local, por eso se devuelve.
    $pdo = $GLOBALS['pdo'] ?? null;                       // por si ya estaba cargado (require_once no lo repetiría)
    require_once $root . '/config/database.php';
    require_once $root . '/lib/security.php';
    csrf_enforce();
    require_once $root . '/lib/api.php';
    require_once $root . '/lib/money.php';
    foreach ($libs as $lib) require_once $root . '/lib/' . $lib . '.php';

    header('Content-Type: application/json');
    header('X-Robots-Tag: noindex, nofollow');   // los endpoints JSON nunca se indexan

    if (!isLoggedIn()) json_fail('Sesión expirada.', [], 401);
    if (maintenance_blocks($pdo)) json_fail(app_maintenance_text($pdo));
    require_once $root . '/lib/account_email.php';
    if (account_email_required($pdo, (int) $_SESSION['user_id'])) {
        json_fail('Confirma tu correo para continuar: recarga la página.', [], 403);
    }
    // Ningún formulario de CFlow envía arreglos (campo[]=…): son siempre texto. Un arreglo solo puede venir de una
    // petición fabricada y haría que (int)/trim()/etc. se comporten de forma inesperada, así que se rechaza de entrada.
    foreach ([$_POST, $_GET] as $bag) {
        foreach ($bag as $value) {
            if (is_array($value)) json_fail('Datos inválidos.', [], 400);
        }
    }
    if (!empty($opts['post_only']) && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_fail('Método no permitido. Use POST.', [], 405);
    }

    $action = $_POST['action'] ?? $_GET['action'] ?? '';
    return [$pdo, (int) $_SESSION['user_id'], is_string($action) ? trim($action) : ''];
}

/** Respuesta estándar para una acción que el endpoint no conoce. */
function ajax_unknown_action(): never
{
    json_fail('Acción no reconocida.', [], 400);
}

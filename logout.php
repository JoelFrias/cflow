<?php
// logout.php — Cierra sesión. Solo POST con token CSRF (el token no viaja en la URL ni queda en logs/Referer).
require_once 'config/database.php';
require_once 'lib/security.php';

$t = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? ($_POST['csrf_token'] ?? '') : '';
if ($t !== '' && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $t)) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
header('Location: index.php');
exit();

<?php
// logout.php — Cierra sesión. Solo POST con token CSRF (el token no viaja en la URL ni queda en logs/Referer).
require_once 'config/database.php';
require_once 'lib/security.php';

$t = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? ($_POST['csrf_token'] ?? '') : '';
if ($t !== '' && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $t)) {
    session_end();
}
header('Location: index.php');
exit();

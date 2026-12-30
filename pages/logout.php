<?php
// logout.php — Cierra sesión (/logout?t=<logout_token()>). Sin un token válido no cierra nada: pide confirmarlo.
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/token_page.php';

if (isLoggedIn() || !empty($_SESSION['admin']) || !empty($_SESSION['admin_pending'])) {
    $t = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
    if (!hash_equals(logout_token(), $t)) {              // enlace viejo o de otra web: que lo decida la persona
        token_page_start('Cerrar sesión');
        ?>
            <p class="auth-forgot-text">¿Quieres cerrar tu sesión en este dispositivo?</p>
            <form method="get" action="/logout">
                <input type="hidden" name="t" value="<?= htmlspecialchars(logout_token()) ?>">
                <button type="submit" class="auth-btn">Cerrar sesión</button>
            </form>
<?php
        token_page_end('Volver a CFlow');
        exit();
    }
    if (!empty($_SESSION['impersonator'])) {          // «Entrar como»: salir es volver al panel
        admin_impersonation_end();
        header('Location: /admin?s=pruebas');
        exit();
    }
    remember_forget($pdo);
    session_end();
}
header('Location: /');
exit();

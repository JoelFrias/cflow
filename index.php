<?php
// index.php — Punto de entrada
// Solo decide qué mostrar: dashboard (si hay sesión) o la pantalla de auth.
// No procesa formularios. No genera JSON. Solo renderiza.

// Requisito mínimo: sin esto PHP falla en silencio (pantalla en blanco) al cargar el resto del código.
if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('CFlow necesita PHP 8.1 o superior. Versión actual del servidor: ' . PHP_VERSION . '. Cámbiala en el panel del hosting (PHP version / PHP Config).');
}

// Las direcciones limpias (/logout, /verificar…) las resuelve .htaccess en el hosting y bin/router.php en local. Con un
// «php -S» sin router llegan aquí: se sirve la página pedida, no la portada (si no, «Salir» no cerraba la sesión).
require_once __DIR__ . '/lib/view.php';       // asset() y CF_PAGE_URLS
$page = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
if (in_array($page, CF_PAGE_URLS, true)) {
    require __DIR__ . "/pages/$page.php";
    exit();
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/lib/security.php';   // y con ello reabre la sesión recordada («Mantener sesión iniciada»)
require_once __DIR__ . '/lib/site.php';       // SEO, iconos, aviso de cookies y analítica
require_once __DIR__ . '/lib/antispam.php';   // marca de tiempo del formulario de registro
require_once __DIR__ . '/lib/account_email.php';

if (!isLoggedIn() && (!empty($_SESSION['admin']) || !empty($_SESSION['admin_pending']))) {
    header('Location: /admin');
    exit();
}

if (isLoggedIn()) {
    if (account_email_required($pdo, (int) $_SESSION['user_id'])) {   // primero hay que confirmar el correo
        header('Location: /verificar');
        exit();
    }
    if (maintenance_blocks($pdo)) {                  // interruptor del panel
        require __DIR__ . '/views/maintenance.php';
        exit();
    }
    include 'views/main_layout.php';
    exit();
}
antispam_stamp();   // momento en que se pinta el formulario (tiempo mínimo de envío, lib/antispam.php)
$canRecover = account_email_available($pdo);   // sin correo configurado no se ofrece recuperar la contraseña

$eyeIcons = password_eye_icons();
$closed   = registration_closed($pdo);                  // motivo, o null si se pueden crear cuentas
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
<?php site_theme_script(); ?>
<?php site_head(['title' => SITE_TITLE, 'description' => SITE_DESCRIPTION, 'path' => '']); site_preconnect(); ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" integrity="sha384-1BmE4kWBq78iYhFldvKuhfTAU6auU8tT94WrHftjDbrCEXSU1oBoqyl2QvZ6jIW3" crossorigin="anonymous" referrerpolicy="no-referrer" rel="stylesheet">
    <link href="<?= asset('assets/css/style.css') ?>" rel="stylesheet">
    <link href="<?= asset('assets/css/cflow-ui.css') ?>" rel="stylesheet">
    <link href="<?= asset('assets/css/auth.css') ?>" rel="stylesheet">
</head>
<body class="auth-body" data-cf-area="public">

<div class="auth-page">
    <div class="auth-wrap">

        <!-- Marca -->
        <div class="auth-header">
            <div class="auth-logo-row">
                <div class="auth-logo-icon">
                    <img src="assets/img/icon.svg" width="36" height="36" alt="">
                </div>
                <span class="auth-logo-name">CFlow</span>
            </div>
            <p class="auth-logo-sub">Gestión de finanzas personales.</p>
        </div>

    <div class="auth-card">

        <!-- Pestañas -->
        <div class="auth-tabs">
            <button class="auth-tab active" id="tab-login"    onclick="switchTab('login')">Iniciar sesión</button>
            <button class="auth-tab"        id="tab-register" onclick="switchTab('register')">Crear cuenta</button>
        </div>

        <div class="auth-body-inner">
<?php if (app_setting_on($pdo, 'maintenance')): ?>
            <div class="auth-alert auth-alert-info" role="status"><?= htmlspecialchars(app_maintenance_text($pdo)) ?></div>
<?php endif; ?>

            <!-- ══════════════════ LOGIN ══════════════════ -->
            <div class="auth-panel active" id="panel-login">

                <div class="auth-alert auth-alert-success" id="login-success" style="display:none;"></div>
                <div class="auth-alert auth-alert-danger"  id="login-error"   style="display:none;"></div>
                <div class="auth-alert auth-alert-danger"  id="login-warn"    style="display:none;"></div>

                <!-- Contador de bloqueo -->
                <div class="lockout-box" id="lockout-box">
                    <strong id="lockout-timer">2:00</strong>
                    Demasiados intentos fallidos. Intenta de nuevo en el tiempo indicado.
                </div>

                <form onsubmit="return false;">
                    <div class="auth-field">
                        <label for="login-username">Usuario o email</label>
                        <input type="text" id="login-username" name="username" placeholder="juanperez"
                               autocomplete="username" maxlength="150" autocapitalize="none" spellcheck="false" required>
                    </div>
                    <div class="auth-field">
                        <label for="login-password">Contraseña</label>
                        <div class="auth-pass">
                            <input type="password" id="login-password" name="password" placeholder="••••••••"
                                   autocomplete="current-password" maxlength="1024" autocapitalize="none" spellcheck="false" required>
                            <button type="button" class="auth-eye" aria-controls="login-password" aria-label="Mostrar contraseña"
                                    onclick="togglePassword(this)"><?= $eyeIcons ?></button>
                        </div>
                    </div>
                    <div class="auth-remember">
                        <input type="checkbox" id="login-remember" name="remember" value="1">
                        <label for="login-remember">Mantener sesión iniciada</label>
                    </div>
<?php if ($canRecover): ?>
                    <p class="auth-forgot"><button type="button" class="auth-link" onclick="switchTab('forgot')">¿Olvidaste tu contraseña?</button></p>
<?php endif; ?>
                    <button type="submit" class="auth-btn" id="login-btn" onclick="doLogin()">
                        <span class="btn-label">Ingresar</span>
                        <div class="btn-spinner"></div>
                    </button>
                </form>

<?php if (!$closed): ?>
                <p class="auth-hint">
                    ¿No tienes cuenta?
                    <span onclick="switchTab('register')">Regístrate gratis</span>
                </p>
<?php endif; ?>
            </div>

<?php if ($canRecover): ?>
            <!-- ══════════════════ RECUPERAR CONTRASEÑA ══════════════════ -->
            <div class="auth-panel" id="panel-forgot">

                <div class="auth-alert auth-alert-success" id="forgot-success" role="status" style="display:none;"></div>
                <div class="auth-alert auth-alert-danger"  id="forgot-error"   role="alert"  style="display:none;"></div>
                <p class="auth-forgot-text">Escribe tu usuario o tu email y te enviaremos un enlace para elegir una contraseña nueva.</p>

                <form onsubmit="return false;">
                    <div class="auth-field">
                        <label for="forgot-who">Usuario o email</label>
                        <input type="text" id="forgot-who" name="who" placeholder="juanperez" autocomplete="username"
                               maxlength="150" autocapitalize="none" spellcheck="false" required>
                    </div>
                    <button type="submit" class="auth-btn" id="forgot-btn" onclick="doForgot()">
                        <span class="btn-label">Enviar enlace</span>
                        <div class="btn-spinner"></div>
                    </button>
                </form>

                <p class="auth-hint">
                    <span onclick="switchTab('login')">Volver a iniciar sesión</span>
                </p>
            </div>
<?php endif; ?>

            <!-- ══════════════════ REGISTER ══════════════════ -->
            <div class="auth-panel" id="panel-register">

                <div class="auth-alert auth-alert-success" id="reg-success" style="display:none;"></div>
                <div class="auth-alert auth-alert-danger"  id="reg-error"   style="display:none;"></div>
                <div class="auth-alert auth-alert-danger"  id="reg-warn"    style="display:none;"></div>

<?php if ($closed): ?>
                <p class="auth-forgot-text" role="status"><?= htmlspecialchars($closed) ?></p>
<?php else: ?>
                <form onsubmit="return false;">
                    <div class="auth-field">
                        <label for="reg-name">Nombre completo</label>
                        <input type="text" id="reg-name" name="name" placeholder="Juan Pérez"
                               autocomplete="name" maxlength="100" required>
                    </div>
                    <div class="auth-field">
                        <label for="reg-username">Usuario</label>
                        <input type="text" id="reg-username" name="username" placeholder="juanperez"
                               oninput="checkField('username')"
                               autocomplete="username" minlength="3" maxlength="20" pattern="[A-Za-z0-9_.\-]{3,20}"
                               autocapitalize="none" spellcheck="false" required
                               title="Entre 3 y 20 caracteres: letras, números, punto, guion y guion bajo">
                        <p class="field-msg" id="msg-username"></p>
                    </div>
                    <div class="auth-field">
                        <label for="reg-email">Email</label>
                        <input type="email" id="reg-email" name="email" placeholder="tu@email.com"
                               oninput="checkField('email')"
                               autocomplete="email" maxlength="150" inputmode="email" autocapitalize="none" required>
                        <p class="field-msg" id="msg-email"></p>
                    </div>
                    <div class="auth-field">
                        <label for="reg-password">Contraseña</label>
                        <div class="auth-pass">
                            <input type="password" id="reg-password" name="password" placeholder="Mínimo 8 caracteres"
                                   oninput="evalPassword()" autocapitalize="none" spellcheck="false"
                                   autocomplete="new-password" minlength="8" maxlength="72" required>
                            <button type="button" class="auth-eye" aria-controls="reg-password" aria-label="Mostrar contraseña"
                                    onclick="togglePassword(this)"><?= $eyeIcons ?></button>
                        </div>
                        <div class="strength-bar">
                            <div class="strength-seg" id="seg1"></div>
                            <div class="strength-seg" id="seg2"></div>
                            <div class="strength-seg" id="seg3"></div>
                            <div class="strength-seg" id="seg4"></div>
                        </div>
                        <p class="field-msg" id="msg-password"></p>
                    </div>
                    <!-- Campo trampa antispam: invisible para personas (CSS) y para lectores de pantalla; los robots lo rellenan -->
                    <div class="auth-hp" aria-hidden="true">
                        <label for="reg-website">No llenes este campo</label>
                        <input type="text" id="reg-website" name="website" tabindex="-1" autocomplete="off" value="">
                    </div>
                    <div class="auth-terms">
                        <input type="checkbox" id="reg-terms" name="accept_terms" value="1" required>
                        <label for="reg-terms">He leído y acepto los <a href="/terminos" target="_blank" rel="noopener">Términos y condiciones</a>
                            y la <a href="/privacidad" target="_blank" rel="noopener">Política de privacidad</a>.</label>
                    </div>
                    <button type="submit" class="auth-btn" id="register-btn" onclick="doRegister()">
                        <span class="btn-label">Crear cuenta</span>
                        <div class="btn-spinner"></div>
                    </button>
                </form>
<?php endif; ?>

                <p class="auth-hint">
                    ¿Ya tienes cuenta?
                    <span onclick="switchTab('login')">Inicia sesión</span>
                </p>
            </div>

            <!-- ══════════════════ FALTA CONFIRMAR EL CORREO ══════════════════ -->
            <div class="auth-panel" id="panel-check-email">
                <h2 class="auth-title">Revisa tu correo</h2>
                <p class="auth-forgot-text" role="status">Te enviamos un enlace a <strong id="check-email-address"></strong>.
                    Ábrelo y pulsa «Crear mi cuenta» para terminar. Vale 24 horas; si no lo ves, mira en spam.</p>
                <p class="auth-hint">
                    ¿No llegó o escribiste mal el correo?
                    <span onclick="switchTab('register')">Volver</span>
                </p>
            </div>

        </div><!-- /auth-body-inner -->
        <?= site_legal_links('cf-legal auth-legal') ?>
    </div><!-- /auth-card -->
    </div><!-- /auth-wrap -->
</div><!-- /auth-page -->

<script src="<?= asset('assets/js/host-challenge.js') ?>"></script>
<script src="<?= asset('assets/js/auth.js') ?>"></script>
<?php site_consent(); ?>
</body>
</html>
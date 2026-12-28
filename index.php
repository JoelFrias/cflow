<?php
// index.php — Punto de entrada
// Solo decide qué mostrar: dashboard (si hay sesión) o la pantalla de auth.
// No procesa formularios. No genera JSON. Solo renderiza.

// Requisito mínimo: sin esto PHP falla en silencio (pantalla en blanco) al cargar el resto del código.
if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('CFlow necesita PHP 8.1 o superior. Versión actual del servidor: ' . PHP_VERSION . '. Cámbiala en el panel del hosting (PHP version / PHP Config).');
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/lib/view.php';       // asset(): enlaces con ?v=filemtime

if (isLoggedIn()) {
    include 'layout/main_layout.php';
    exit();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>CFlow - Finanzas Personales</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" integrity="sha384-1BmE4kWBq78iYhFldvKuhfTAU6auU8tT94WrHftjDbrCEXSU1oBoqyl2QvZ6jIW3" crossorigin="anonymous" referrerpolicy="no-referrer" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" integrity="sha384-3B6NwesSXE7YJlcLI9RpRqGf2p/EgVH8BgoKTaUrmKNDkHPStTQ3EyoYjCGXaOTS" crossorigin="anonymous" referrerpolicy="no-referrer" rel="stylesheet">
    <link href="<?= asset('assets/css/style.css') ?>" rel="stylesheet">
    <link href="<?= asset('assets/css/auth.css') ?>" rel="stylesheet">
    <link rel="icon" href="assets/img/favicon.ico" type="image/x-icon">

</head>
<body class="auth-body">

<div class="auth-page">
    <div class="auth-card">

        <!-- Header — idéntico al original -->
        <div class="auth-header">
            <div class="auth-logo-row">
                <div class="auth-logo-icon">
                    <i class="fas fa-dollar-sign"></i>
                </div>
                <span class="auth-logo-name">CFlow</span>
            </div>
            <p class="auth-logo-sub">Gestión de finanzas personales.</p>
        </div>

        <!-- Tabs — idéntico al original -->
        <div class="auth-tabs">
            <button class="auth-tab active" id="tab-login"    onclick="switchTab('login')">Iniciar sesión</button>
            <button class="auth-tab"        id="tab-register" onclick="switchTab('register')">Crear cuenta</button>
        </div>

        <div class="auth-body-inner">

            <!-- ══════════════════ LOGIN ══════════════════ -->
            <div class="auth-panel active" id="panel-login">

                <div class="auth-alert auth-alert-success" id="login-success" style="display:none;"></div>
                <div class="auth-alert auth-alert-danger"  id="login-error"   style="display:none;"></div>
                <div class="auth-alert auth-alert-danger"  id="login-warn"    style="display:none;"></div>

                <!-- Contador de bloqueo -->
                <div class="lockout-box" id="lockout-box">
                    <strong id="lockout-timer">5:00</strong>
                    Demasiados intentos fallidos. Intenta de nuevo en el tiempo indicado.
                </div>

                <form onsubmit="return false;">
                    <div class="auth-field">
                        <label>Usuario o email</label>
                        <input type="text" id="login-username" placeholder="tu@email.com"
                               autocomplete="username" required>
                    </div>
                    <div class="auth-field">
                        <label>Contraseña</label>
                        <input type="password" id="login-password" placeholder="••••••••"
                               autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="auth-btn" id="login-btn" onclick="doLogin()">
                        <span class="btn-label">Ingresar</span>
                        <div class="btn-spinner"></div>
                    </button>
                </form>

                <p class="auth-hint">
                    ¿No tienes cuenta?
                    <span onclick="switchTab('register')">Regístrate gratis</span>
                </p>
            </div>

            <!-- ══════════════════ REGISTER ══════════════════ -->
            <div class="auth-panel" id="panel-register">

                <div class="auth-alert auth-alert-success" id="reg-success" style="display:none;"></div>
                <div class="auth-alert auth-alert-danger"  id="reg-error"   style="display:none;"></div>
                <div class="auth-alert auth-alert-danger"  id="reg-warn"    style="display:none;"></div>

                <form onsubmit="return false;">
                    <div class="auth-field">
                        <label>Nombre completo</label>
                        <input type="text" id="reg-name" placeholder="Juan Pérez"
                               autocomplete="name" required>
                    </div>
                    <div class="auth-field">
                        <label>Usuario</label>
                        <input type="text" id="reg-username" placeholder="juanperez"
                               oninput="checkField('username')"
                               autocomplete="off" spellcheck="false" required>
                        <p class="field-msg" id="msg-username"></p>
                    </div>
                    <div class="auth-field">
                        <label>Email</label>
                        <input type="email" id="reg-email" placeholder="tu@email.com"
                               oninput="checkField('email')"
                               autocomplete="email" required>
                        <p class="field-msg" id="msg-email"></p>
                    </div>
                    <div class="auth-field">
                        <label>Contraseña</label>
                        <input type="password" id="reg-password" placeholder="Mínimo 6 caracteres"
                               oninput="evalPassword()"
                               autocomplete="new-password" required>
                        <div class="strength-bar">
                            <div class="strength-seg" id="seg1"></div>
                            <div class="strength-seg" id="seg2"></div>
                            <div class="strength-seg" id="seg3"></div>
                            <div class="strength-seg" id="seg4"></div>
                        </div>
                        <p class="field-msg" id="msg-password"></p>
                    </div>
                    <button type="submit" class="auth-btn" id="register-btn" onclick="doRegister()">
                        <span class="btn-label">Crear cuenta</span>
                        <div class="btn-spinner"></div>
                    </button>
                </form>

                <p class="auth-hint">
                    ¿Ya tienes cuenta?
                    <span onclick="switchTab('login')">Inicia sesión</span>
                </p>
            </div>

        </div><!-- /auth-body-inner -->
    </div><!-- /auth-card -->
</div><!-- /auth-page -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-ka7Sk0Gln4gmtz2MlQnikT1wXgYsOg+OMhuP+IlRH9sENBO0LRn5q+8nbTov4+1p" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="<?= asset('assets/js/auth.js') ?>"></script>
</body>
</html>
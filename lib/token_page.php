<?php
// lib/token_page.php — Marco de las páginas a las que se llega desde un correo (/restablecer, /verificar).
// Llevan el token en la dirección, así que NO cargan nada de terceros ni analítica y no envían Referer.

require_once __DIR__ . '/view.php';
require_once __DIR__ . '/site.php';

function token_page_start(string $title): void
{
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex,nofollow">
    <meta name="color-scheme" content="light dark">
<?php site_theme_script(); ?>
    <title><?= htmlspecialchars($title) ?> · CFlow</title>
    <link rel="icon" href="/assets/img/icon.svg" type="image/svg+xml">
    <link href="/<?= asset('assets/css/style.css') ?>" rel="stylesheet">
    <link href="/<?= asset('assets/css/cflow-ui.css') ?>" rel="stylesheet">
    <link href="/<?= asset('assets/css/auth.css') ?>" rel="stylesheet">
</head>
<body class="auth-body">
<div class="auth-page">
    <main class="auth-wrap">
        <div class="auth-header">
            <div class="auth-logo-row">
                <div class="auth-logo-icon"><img src="/assets/img/icon.svg" width="36" height="36" alt=""></div>
                <span class="auth-logo-name">CFlow</span>
            </div>
        </div>
        <div class="auth-card">
            <h1 class="auth-title"><?= htmlspecialchars($title) ?></h1>
<?php
}

function token_page_end(string $homeLabel = 'Ir al inicio de sesión'): void
{
    ?>
            <p class="auth-hint"><a href="/"><?= htmlspecialchars($homeLabel) ?></a></p>
        </div>
    </main>
</div>
</body>
</html>
<?php
}

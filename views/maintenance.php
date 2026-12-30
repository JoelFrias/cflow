<?php
/* Lo que ve quien usa la app durante el mantenimiento. Recibe $pdo; la sesión sigue abierta. */
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Mantenimiento — CFlow</title>
    <link href="<?= asset('assets/css/style.css') ?>" rel="stylesheet">
    <link href="<?= asset('assets/css/auth.css') ?>" rel="stylesheet">
</head>
<body class="auth-body" data-cf-area="public">
<div class="auth-page">
    <div class="auth-card">
        <div class="auth-header">
            <div class="auth-logo-row">
                <div class="auth-logo-icon"><img src="assets/img/icon.svg" width="36" height="36" alt=""></div>
                <span class="auth-logo-name">CFlow</span>
            </div>
        </div>
        <div class="auth-body-inner">
            <h1 class="auth-title">En mantenimiento</h1>
            <p class="auth-forgot-text" role="status"><?= htmlspecialchars(app_maintenance_text($pdo)) ?></p>
            <form method="get" action="logout">
                <input type="hidden" name="t" value="<?= logout_token() ?>">
                <button type="submit" class="auth-btn">Cerrar sesión</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>

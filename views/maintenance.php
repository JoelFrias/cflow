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
    <meta name="color-scheme" content="light dark">
<?php site_theme_script(); ?>
    <title>Mantenimiento — CFlow</title>
    <link rel="icon" href="assets/img/icon.svg" type="image/svg+xml">
    <link href="<?= asset('assets/css/style.css') ?>" rel="stylesheet">
    <link href="<?= asset('assets/css/cflow-ui.css') ?>" rel="stylesheet">
    <link href="<?= asset('assets/css/maintenance.css') ?>" rel="stylesheet">
</head>
<body class="mnt" data-cf-area="public">
<main class="mnt-wrap">
    <div class="mnt-brand"><img src="assets/img/icon.svg" width="36" height="36" alt=""><span>CFlow</span></div>
    <div class="mnt-card">
        <div class="mnt-icon" aria-hidden="true">
            <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>
            </svg>
        </div>
        <h1>En mantenimiento</h1>
        <p role="status"><?= htmlspecialchars(app_maintenance_text($pdo)) ?></p>
        <a class="mnt-btn is-main" href="./">Volver a intentar</a>
        <form method="get" action="logout">
            <input type="hidden" name="t" value="<?= logout_token() ?>">
            <button type="submit" class="mnt-btn is-ghost">Cerrar sesión</button>
        </form>
    </div>
</main>
</body>
</html>

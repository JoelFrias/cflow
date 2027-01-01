<?php
// views/admin/layout.php — Marco del panel. No carga nada de terceros: aquí se muestra la clave del autenticador.
// Recibe $view, $title, $csrf y $exitUrl (pages/admin.php). Colores y formas: los de la app (tokens --cf-*).
require_once __DIR__ . '/../../lib/site.php';
require_once __DIR__ . '/ui.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex,nofollow">
    <meta name="color-scheme" content="light dark">
    <meta name="csrf-token" content="<?= adm_e($csrf) ?>">
<?php site_theme_script(); ?>
    <title><?= adm_e($title) ?> · CFlow</title>
    <link rel="icon" href="/assets/img/icon.svg" type="image/svg+xml">
    <link href="/<?= asset('assets/css/cflow-ui.css') ?>" rel="stylesheet">
    <link href="/<?= asset('assets/css/admin.css') ?>" rel="stylesheet">
    <script src="/<?= asset('assets/js/host-challenge.js') ?>"></script>
</head>
<body class="<?= $admin ? 'adm' : 'adm adm-center' ?>">
<?php if ($admin): require __DIR__ . '/header.php'; ?>
<div class="adm-shell">
    <div class="adm-notices">
<?php if ($alerts['maintenance'] && $section !== 'ajustes'): ?>
        <a class="adm-banner" href="/admin?s=ajustes"><?= adm_icon('power') ?><span>La app está en <strong>modo mantenimiento</strong>: nadie puede usarla.</span><?= adm_icon('chevron') ?></a>
<?php endif; ?>
<?php if ($flash): ?>
        <p class="adm-flash" role="status"><?= adm_e($flash) ?></p>
<?php endif; ?>
    </div>
<?php require __DIR__ . "/$view.php"; ?>
</div>
<p class="adm-status" id="action-status" role="status"></p>
<?php require __DIR__ . '/password.php'; ?>
<script src="/<?= asset('assets/js/admin/actions.js') ?>"></script>
<script src="/<?= asset('assets/js/paginate.js') ?>"></script>
<?php else: ?>
<?php require __DIR__ . "/$view.php"; ?>
<script src="/<?= asset('assets/js/admin/admin.js') ?>"></script>
<?php endif; ?>
</body>
</html>

<?php
// views/admin/layout.php — Marco del panel. No carga nada de terceros: aquí se muestra la clave del autenticador.
// Recibe $view, $title, $csrf y $exitUrl (pages/admin.php).
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex,nofollow">
    <meta name="color-scheme" content="light dark">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
    <title><?= htmlspecialchars($title) ?> · CFlow</title>
    <link rel="icon" href="/assets/img/icon.svg" type="image/svg+xml">
    <link href="/<?= asset('assets/css/admin.css') ?>" rel="stylesheet">
    <script src="/<?= asset('assets/js/host-challenge.js') ?>"></script>
</head>
<body class="<?= $admin ? 'adm' : 'adm adm-center' ?>">
<?php if ($admin) require __DIR__ . '/header.php'; ?>
<?php require __DIR__ . "/$view.php"; ?>
<?php if ($admin): require __DIR__ . '/password.php'; ?>
<script src="/<?= asset('assets/js/admin/actions.js') ?>"></script>
<?php else: ?>
<script src="/<?= asset('assets/js/admin/admin.js') ?>"></script>
<?php endif; ?>
</body>
</html>

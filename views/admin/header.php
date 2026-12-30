<?php /* Cabecera y secciones del panel. Recibe $admin, $section, $sections y $exitUrl. */ ?>
<header class="adm-top">
    <img src="/assets/img/icon.svg" width="30" height="30" alt="">
    <strong>CFlow · Admin</strong>
    <span class="adm-who"><?= htmlspecialchars($admin['name']) ?></span>
    <a class="adm-exit" href="<?= htmlspecialchars($exitUrl) ?>">Salir</a>
</header>
<nav class="adm-nav" aria-label="Secciones">
<?php foreach ($sections as $key => $label): ?>
    <a href="/admin?s=<?= $key ?>"<?= $key === $section ? ' aria-current="page"' : '' ?>><?= $label ?></a>
<?php endforeach; ?>
</nav>

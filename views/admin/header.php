<?php /* Cabecera, secciones y avisos. Recibe $admin, $section, $sections, $flash y $exitUrl. */ ?>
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
<div class="adm-notices">
<?php if ($flash): ?>
    <p class="adm-flash" role="status"><?= htmlspecialchars($flash) ?></p>
<?php endif; ?>
    <p class="adm-status" id="action-status" role="status"></p>
</div>

<?php
/* Navegación: barra lateral en la computadora; arriba y abajo en el teléfono, como la app.
   Recibe $admin, $section, $sections, $alerts y $exitUrl. */
$icons  = ['resumen' => 'home', 'usuarios' => 'users', 'pruebas' => 'flask', 'sugerencias' => 'message', 'errores' => 'alert',
           'correo' => 'mail', 'ajustes' => 'sliders', 'categorias' => 'tag', 'seguridad' => 'shield', 'sistema' => 'database'];
$groups = ['General' => ['resumen'], 'Personas' => ['usuarios', 'pruebas'], 'Soporte' => ['sugerencias', 'errores', 'correo'],
           'Configuración' => ['ajustes', 'categorias'], 'Sistema' => ['seguridad', 'sistema']];
$counts = ['sugerencias' => $alerts['suggestions'], 'errores' => $alerts['errors'], 'correo' => $alerts['mail_failed'], 'seguridad' => $alerts['blocked']];
$tabs   = ['resumen' => 'Inicio', 'usuarios' => 'Usuarios', 'sugerencias' => 'Buzón', 'errores' => 'Errores'];

$link = function (string $key, ?string $label = null) use ($icons, $counts, $section, $sections): string {
    $n = $counts[$key] ?? 0;
    return '<a href="/admin?s=' . $key . '"' . ($key === $section ? ' aria-current="page"' : '') . '>' . adm_icon($icons[$key])
        . '<span>' . adm_e($label ?? $sections[$key]) . '</span>' . ($n ? '<b class="adm-count">' . ($n > 99 ? '99+' : $n) . '</b>' : '') . '</a>';
};
$menu = function () use ($groups, $link): void {
    foreach ($groups as $name => $keys) {
        echo '<p>' . adm_e($name) . '</p>';
        foreach ($keys as $key) echo $link($key);
    }
};
$theme = '<button type="button" class="adm-icon-btn" data-theme-toggle aria-label="Cambiar tema claro u oscuro">'
    . '<span class="adm-only-light">' . adm_icon('moon') . '</span><span class="adm-only-dark">' . adm_icon('sun') . '</span></button>';
$brand = '<a class="adm-brand" href="/admin"><img src="/assets/img/icon.svg" width="34" height="34" alt=""><span><strong>CFlow</strong><small>Administración</small></span></a>';
?>
<aside class="adm-side">
    <?= $brand ?>
    <nav aria-label="Secciones"><?php $menu(); ?></nav>
    <div class="adm-me">
        <?= adm_avatar($admin['name']) ?>
        <span><?= adm_e(explode(' ', trim($admin['name']))[0]) ?></span>
        <?= $theme ?>
        <a class="adm-icon-btn" href="<?= adm_e($exitUrl) ?>" aria-label="Salir" title="Salir"><?= adm_icon('logout') ?></a>
    </div>
</aside>

<header class="adm-top">
    <?= $brand ?>
    <?= $theme ?>
    <a class="adm-icon-btn" href="<?= adm_e($exitUrl) ?>" aria-label="Salir"><?= adm_icon('logout') ?></a>
</header>

<nav class="adm-tabbar" aria-label="Secciones principales">
<?php foreach ($tabs as $key => $label): echo $link($key, $label); endforeach; ?>
    <button type="button" data-open="more-sheet"<?= isset($tabs[$section]) ? '' : ' aria-current="page"' ?>><?= adm_icon('more') ?><span>Más</span></button>
</nav>
<dialog id="more-sheet" class="adm-sheet">
    <nav aria-label="Todas las secciones"><?php $menu(); ?></nav>
    <form method="dialog"><button type="submit" class="adm-small">Cerrar</button></form>
</dialog>

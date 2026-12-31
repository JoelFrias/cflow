<?php
/* Lista de cuentas. Recibe $list, $search y $filter (lib/admin_users.php). */
$url = fn(int $page, ?string $f = null) => '/admin?' . adm_e(http_build_query(['s' => 'usuarios', 'q' => $search, 'f' => $f ?? $filter, 'p' => $page]));
?>
<main class="adm-main">
    <?php adm_head('Usuarios', number_format($list['total']) . ' cuenta' . ($list['total'] === 1 ? '' : 's')); ?>

    <form method="get" action="/admin" class="adm-search" role="search">
        <input type="hidden" name="s" value="usuarios">
        <input type="hidden" name="f" value="<?= adm_e($filter) ?>">
        <?= adm_icon('search') ?>
        <input type="search" name="q" value="<?= adm_e($search) ?>" maxlength="100" placeholder="Nombre, usuario o correo" aria-label="Buscar" autocapitalize="none">
        <button type="submit" class="adm-small adm-primary">Buscar</button>
    </form>
    <nav class="adm-filters" aria-label="Filtro">
<?php foreach (ADMIN_USER_FILTERS as $key => [$label]): ?>
        <a href="<?= $url(1, $key) ?>"<?= $key === $filter ? ' aria-current="page"' : '' ?>><?= $label ?></a>
<?php endforeach; ?>
    </nav>

<?php if (!$list['users']): ?>
    <section class="adm-card"><?php adm_empty('users', 'Sin resultados', 'Prueba con otra búsqueda u otro filtro.'); ?></section>
<?php else: ?>
    <section class="adm-card is-flush">
        <div class="adm-people-head" aria-hidden="true"><span>Persona</span><span>Alta</span><span>Última visita</span><span>Movimientos</span></div>
        <ul class="adm-rows">
<?php foreach ($list['users'] as $u): ?>
            <li><a class="adm-person" href="/admin?s=usuarios&amp;u=<?= (int) $u['id'] ?>">
                <span class="adm-person-who">
                    <?= adm_avatar($u['username']) ?>
                    <span class="adm-row-main"><span><strong><?= adm_e($u['username']) ?></strong><?php require __DIR__ . '/badges.php'; ?></span>
                        <small><?= adm_e($u['name']) ?> · <?= adm_e($u['email']) ?></small></span>
                </span>
                <span data-label="Alta"><?= adm_ago($u['created_at']) ?></span>
                <span data-label="Visto"><?= adm_ago($u['last_seen_at']) ?></span>
                <span data-label="Mov." class="adm-num"><?= number_format((int) $u['movements']) ?></span>
            </a></li>
<?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
<?php if ($list['pages'] > 1): ?>
    <nav class="adm-pages" aria-label="Páginas">
<?php if ($list['page'] > 1): ?>
        <a class="adm-small" href="<?= $url($list['page'] - 1) ?>"><?= adm_icon('back') ?> Anterior</a>
<?php endif; ?>
        <span class="adm-muted">Página <?= $list['page'] ?> de <?= $list['pages'] ?></span>
<?php if ($list['page'] < $list['pages']): ?>
        <a class="adm-small" href="<?= $url($list['page'] + 1) ?>">Siguiente <?= adm_icon('chevron') ?></a>
<?php endif; ?>
    </nav>
<?php endif; ?>
</main>

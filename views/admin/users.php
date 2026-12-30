<?php
/* Lista de cuentas. Recibe $list, $search y $filter (lib/admin_users.php). */
$url  = fn(int $page) => '/admin?' . htmlspecialchars(http_build_query(['s' => 'usuarios', 'q' => $search, 'f' => $filter, 'p' => $page]));
$date = fn(?string $d) => $d ? date('d/m/Y', strtotime($d)) : 'nunca';
?>
<main class="adm-main">
    <h1>Usuarios</h1>
    <form method="get" action="/admin" class="adm-search">
        <input type="hidden" name="s" value="usuarios">
        <input type="search" name="q" value="<?= htmlspecialchars($search) ?>" maxlength="100" placeholder="Nombre, usuario o correo" aria-label="Buscar" autocapitalize="none">
        <select name="f" aria-label="Filtro">
<?php foreach (ADMIN_USER_FILTERS as $key => [$label]): ?>
            <option value="<?= $key ?>"<?= $key === $filter ? ' selected' : '' ?>><?= $label ?></option>
<?php endforeach; ?>
        </select>
        <button type="submit" class="adm-small adm-primary">Buscar</button>
    </form>

    <p class="adm-muted"><?= number_format($list['total']) ?> cuenta<?= $list['total'] === 1 ? '' : 's' ?></p>
<?php if ($list['users']): ?>
    <ul class="adm-list adm-card">
<?php foreach ($list['users'] as $u): ?>
        <li>
            <a class="adm-row" href="/admin?s=usuarios&amp;u=<?= (int) $u['id'] ?>">
                <span><strong><?= htmlspecialchars($u['username']) ?></strong><?php require __DIR__ . '/badges.php'; ?></span>
                <span class="adm-muted"><?= htmlspecialchars($u['name']) ?> · <?= htmlspecialchars($u['email']) ?></span>
                <span class="adm-muted">Alta <?= $date($u['created_at']) ?> · última visita <?= $date($u['last_seen_at']) ?> · <?= number_format((int) $u['movements']) ?> mov.</span>
            </a>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($list['pages'] > 1): ?>
    <nav class="adm-pages" aria-label="Páginas">
<?php if ($list['page'] > 1): ?>
        <a href="<?= $url($list['page'] - 1) ?>">← Anterior</a>
<?php endif; ?>
        <span class="adm-muted">Página <?= $list['page'] ?> de <?= $list['pages'] ?></span>
<?php if ($list['page'] < $list['pages']): ?>
        <a href="<?= $url($list['page'] + 1) ?>">Siguiente →</a>
<?php endif; ?>
    </nav>
<?php endif; ?>
</main>

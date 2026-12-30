<?php /* Categorías que ven todas las cuentas. Recibe $categories (lib/admin_product.php). */ ?>
<main class="adm-main">
    <h1>Categorías globales</h1>
    <p class="adm-muted">Las ve todo el mundo. No se borran: se desactivan, y lo ya registrado conserva su categoría.</p>

    <section class="adm-card">
        <h2>Añadir</h2>
        <form class="adm-form" data-form="category_add">
            <label>Nombre<input type="text" name="name" maxlength="100" required></label>
            <label>Tipo
                <select name="type">
<?php foreach (ADMIN_CATEGORY_TYPES as $key => $label): ?>
                    <option value="<?= $key ?>"><?= $label ?></option>
<?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="adm-small adm-primary">Añadir categoría</button>
        </form>
    </section>

<?php foreach (ADMIN_CATEGORY_TYPES as $type => $heading): ?>
    <section class="adm-card">
        <h2><?= $heading ?></h2>
        <ul class="adm-list">
<?php foreach ($categories[$type] as $c): $active = (int) $c['is_active'] === 1; ?>
            <li>
                <strong><?= htmlspecialchars($c['name']) ?></strong><?php if (!$active): ?><span class="adm-badge">Desactivada</span><?php endif; ?><br>
                <span class="adm-muted">Usada por <?= number_format((int) $c['people']) ?> persona(s) · <?= number_format((int) $c['rules']) ?> recurrente(s)</span>
                <details>
                    <summary>Cambiar nombre</summary>
                    <form class="adm-form" data-form="category_rename">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <label>Nombre<input type="text" name="name" maxlength="100" value="<?= htmlspecialchars($c['name']) ?>" required></label>
                        <button type="submit" class="adm-small adm-primary">Guardar</button>
                    </form>
                </details>
                <div class="adm-actions">
                    <button type="button" class="adm-small<?= $active ? ' adm-danger' : '' ?>" data-act="category_toggle" data-id="<?= (int) $c['id'] ?>"<?= $active ? ' data-confirm="' . htmlspecialchars("Nadie podrá elegir «{$c['name']}» en movimientos nuevos. Las recurrentes que ya la usan siguen funcionando. ¿Desactivar?") . '"' : '' ?>><?= $active ? 'Desactivar' : 'Activar' ?></button>
                </div>
            </li>
<?php endforeach; ?>
        </ul>
    </section>
<?php endforeach; ?>
</main>

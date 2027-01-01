<?php /* Categorías que ven todas las cuentas. Recibe $categories (lib/admin_product.php). */ ?>
<main class="adm-main">
    <?php adm_head('Categorías globales', 'Las ve todo el mundo. No se borran: se desactivan, y lo ya registrado conserva su categoría.'); ?>

    <section class="adm-card">
        <?php adm_card_head('plus', 'Añadir categoría'); ?>
        <form class="adm-form is-inline" data-form="category_add">
            <label>Nombre<input type="text" name="name" maxlength="100" required></label>
            <label>Tipo
                <select name="type">
<?php foreach (ADMIN_CATEGORY_TYPES as $key => $label): ?>
                    <option value="<?= $key ?>"><?= $label ?></option>
<?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="adm-small adm-primary">Añadir</button>
        </form>
    </section>

    <div class="adm-cols">
<?php foreach (ADMIN_CATEGORY_TYPES as $type => $heading): ?>
        <section class="adm-card">
            <?php adm_card_head('tag', $heading, '', '<b class="adm-count is-gray">' . count($categories[$type]) . '</b>'); ?>
            <ul class="adm-rows" data-paginate="15">
<?php foreach ($categories[$type] as $c): $active = (int) $c['is_active'] === 1; ?>
                <li<?= $active ? '' : ' class="is-off"' ?>>
                    <div class="adm-row">
                        <span class="adm-row-main"><strong><?= adm_e($c['name']) ?><?php if (!$active): ?> <span class="adm-badge">Desactivada</span><?php endif; ?></strong>
                            <small>Usada por <?= number_format((int) $c['people']) ?> persona(s) · <?= number_format((int) $c['rules']) ?> recurrente(s)</small></span>
                        <button type="button" class="adm-switch" role="switch" aria-checked="<?= $active ? 'true' : 'false' ?>" aria-label="<?= adm_e($c['name']) ?>" data-act="category_toggle" data-id="<?= (int) $c['id'] ?>"<?= $active ? ' data-confirm="' . adm_e("Nadie podrá elegir «{$c['name']}» en movimientos nuevos. Las recurrentes que ya la usan siguen funcionando. ¿Desactivar?") . '"' : '' ?>></button>
                    </div>
                    <details>
                        <summary>Cambiar nombre</summary>
                        <form class="adm-form is-inline" data-form="category_rename">
                            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                            <label>Nombre<input type="text" name="name" maxlength="100" value="<?= adm_e($c['name']) ?>" required></label>
                            <button type="submit" class="adm-small adm-primary">Guardar</button>
                        </form>
                    </details>
                </li>
<?php endforeach; ?>
            </ul>
        </section>
<?php endforeach; ?>
    </div>
</main>

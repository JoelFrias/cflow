<?php /* Cuentas Test. Recibe $accounts (lib/demo_data.php). */ ?>
<main class="adm-main">
    <?php adm_head('Cuentas Test', 'Para probar la app sin tocar los datos de nadie. No envían correos.'); ?>

    <div class="adm-cols is-wide-right">
        <section class="adm-card">
            <?php adm_card_head('plus', 'Nueva cuenta'); ?>
            <form id="test-form" class="adm-form" novalidate>
                <label>Usuario
                    <input name="username" maxlength="20" autocomplete="off" autocapitalize="none" spellcheck="false" required>
                </label>
                <label>Contraseña <small>(vacía: se genera una)</small>
                    <input name="new_password" maxlength="72" autocomplete="off" autocapitalize="none" spellcheck="false">
                </label>
                <label>Datos
                    <select name="profile">
<?php foreach (DEMO_PROFILES as $key => $label): ?>
                        <option value="<?= $key ?>"<?= $key === 'completa' ? ' selected' : '' ?>><?= $label ?></option>
<?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="adm-btn">Crear</button>
            </form>
            <p class="adm-hint">Vacía: recién registrada. Básica: efectivo, banco y tarjeta. Completa: seis meses de todos los módulos. Volumen: <?= number_format(DEMO_VOLUME) ?> movimientos (tarda un poco).</p>
        </section>

        <section class="adm-card">
            <?php adm_card_head('flask', 'Creadas', '', '<b class="adm-count is-gray">' . count($accounts) . '</b>'); ?>
<?php if (!$accounts): adm_empty('flask', 'Todavía no hay ninguna', 'Créala con el formulario.'); else: ?>
            <ul class="adm-items" data-paginate="8">
<?php foreach ($accounts as $a): $user = adm_e($a['username']); ?>
                <li>
                    <div class="adm-item-head">
                        <?= adm_avatar($a['username']) ?>
                        <div class="adm-row-main"><strong><?= $user ?></strong><small><?= adm_e($a['name']) ?> · <?= number_format((int) $a['movements']) ?> movimientos · creada el <?= date('d/m/Y', strtotime($a['created_at'])) ?></small>
                            <small>Último ingreso: <?= $a['last_login_at'] ? date('d/m/Y H:i', strtotime($a['last_login_at'])) : 'nunca' ?></small></div>
                    </div>
                    <div class="adm-actions">
                        <button type="button" class="adm-small adm-primary" data-act="test_enter" data-id="<?= (int) $a['id'] ?>">Entrar como</button>
                        <select aria-label="Perfil para reiniciar <?= $user ?>">
<?php foreach (DEMO_PROFILES as $key => $label): ?>
                            <option value="<?= $key ?>"<?= $a['name'] === "Prueba $label" ? ' selected' : '' ?>><?= $label ?></option>
<?php endforeach; ?>
                        </select>
                        <button type="button" class="adm-small" data-act="test_reset" data-id="<?= (int) $a['id'] ?>" data-confirm="¿Borrar los datos de <?= $user ?> y generarlos de nuevo?">Reiniciar</button>
                        <button type="button" class="adm-small adm-danger" data-act="test_delete" data-id="<?= (int) $a['id'] ?>" data-confirm="¿Borrar la cuenta <?= $user ?> con todos sus datos?">Borrar</button>
                    </div>
                    <details>
                        <summary>Cambiar contraseña</summary>
                        <form class="adm-form" data-form="test_password">
                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <label>Nueva contraseña de <?= $user ?> <small>(vacía: se genera una)</small>
                                <input name="new_password" maxlength="72" autocomplete="off" autocapitalize="none" spellcheck="false">
                            </label>
                            <button type="submit" class="adm-small adm-primary">Guardar contraseña</button>
                        </form>
                    </details>
                </li>
<?php endforeach; ?>
            </ul>
            <button type="button" class="adm-small adm-danger" data-act="test_delete_all" data-confirm="¿Borrar TODAS las cuentas de prueba?"><?= adm_icon('trash') ?> Borrar todas</button>
<?php endif; ?>
        </section>
    </div>
</main>

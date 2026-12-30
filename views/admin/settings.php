<?php
/* Mantenimiento, interruptores y avisos. Recibe $settings y $notices (lib/admin_product.php). */
$on    = $settings['maintenance'] === '1';
$today = date('Y-m-d');
$date  = fn(string $d) => date('d/m/Y', strtotime($d));
?>
<main class="adm-main">
    <h1>Avisos y ajustes</h1>

    <section class="adm-card">
        <h2>Modo mantenimiento<?php if ($on): ?><span class="adm-badge adm-badge-warn">Activado</span><?php endif; ?></h2>
        <p class="adm-muted">Quien use la app verá un aviso y no podrá hacer nada hasta que lo apagues. Tú sigues entrando aquí, y las cuentas de prueba siguen funcionando para que pruebes.</p>
        <form class="adm-form" data-form="maintenance_set">
            <input type="hidden" name="value" value="<?= $on ? '0' : '1' ?>">
<?php if ($on): ?>
            <p>Mensaje que se ve: «<?= htmlspecialchars($settings['maintenance_message'] ?: APP_MAINTENANCE_TEXT) ?>»</p>
            <button type="submit" class="adm-small adm-primary">Apagar mantenimiento</button>
<?php else: ?>
            <label>Mensaje <small>(opcional)</small>
                <textarea name="message" rows="2" maxlength="300" placeholder="<?= htmlspecialchars(APP_MAINTENANCE_TEXT) ?>"><?= htmlspecialchars($settings['maintenance_message']) ?></textarea>
            </label>
            <button type="submit" class="adm-small adm-danger">Activar mantenimiento</button>
<?php endif; ?>
        </form>
    </section>

    <section class="adm-card">
        <h2>Interruptores</h2>
        <ul class="adm-list">
<?php foreach (ADMIN_TOGGLES as $name => $label): $active = $settings[$name] === '1'; ?>
            <li class="adm-switch">
                <span><strong><?= $label ?></strong><br><span class="adm-muted"><?= $active ? 'Activado' : 'Desactivado' ?></span></span>
                <button type="button" class="adm-small" data-act="setting_set" data-name="<?= $name ?>" data-value="<?= $active ? '0' : '1' ?>"><?= $active ? 'Desactivar' : 'Activar' ?></button>
            </li>
<?php endforeach; ?>
        </ul>
    </section>

    <section class="adm-card">
        <h2>Publicar un aviso</h2>
        <p class="adm-muted">Lo ven al entrar en la app; cada persona puede cerrarlo.</p>
        <form class="adm-form" data-form="notice_add">
            <label>Mensaje<textarea name="message" rows="3" maxlength="300" required></textarea></label>
            <label>Tipo
                <select name="level">
<?php foreach (ADMIN_NOTICE_LEVELS as $key => $label): ?>
                    <option value="<?= $key ?>"><?= $label ?></option>
<?php endforeach; ?>
                </select>
            </label>
            <div class="adm-dates">
                <label>Desde<input type="date" name="from" value="<?= $today ?>" required></label>
                <label>Hasta<input type="date" name="until" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required></label>
            </div>
            <button type="submit" class="adm-small adm-primary">Publicar</button>
        </form>
<?php if ($notices): ?>
        <ul class="adm-list">
<?php foreach ($notices as $n): ?>
            <li>
                <span class="adm-badge adm-badge-first<?= $n['state'] === 'Visible' ? ' adm-badge-warn' : '' ?>"><?= $n['state'] ?></span>
                <span class="adm-muted"><?= ADMIN_NOTICE_LEVELS[$n['level']] ?? '' ?> · <?= $date($n['starts_on']) ?> al <?= $date($n['ends_on']) ?></span>
                <p class="adm-message"><?= htmlspecialchars($n['message']) ?></p>
                <button type="button" class="adm-small adm-danger" data-act="notice_delete" data-id="<?= (int) $n['id'] ?>" data-confirm="¿Quitar este aviso?">Quitar</button>
            </li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
    </section>
</main>

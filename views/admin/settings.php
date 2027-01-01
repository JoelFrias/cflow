<?php
/* Mantenimiento, interruptores y avisos. Recibe $settings y $notices (lib/admin_product.php). */
$on    = $settings['maintenance'] === '1';
$today = date('Y-m-d');
$hours = notice_times_available($pdo);
$date  = fn(string $d, ?string $t) => date('d/m/Y', strtotime($d)) . ($t === null ? '' : ' ' . substr($t, 0, 5));
?>
<main class="adm-main">
    <?php adm_head('Avisos y ajustes', 'Lo que afecta a todas las personas.'); ?>

    <div class="adm-cols">
        <section class="adm-card<?= $on ? ' is-warn' : '' ?>">
            <?php adm_card_head('power', 'Modo mantenimiento', '', '<span class="adm-badge ' . ($on ? 'adm-badge-warn' : 'adm-badge-good') . '">' . ($on ? 'Activado' : 'Apagado') . '</span>'); ?>
            <p class="adm-hint">Quien use la app verá un aviso y no podrá hacer nada hasta que lo apagues. Tú sigues entrando aquí, y las cuentas de prueba siguen funcionando para que pruebes.</p>
            <form class="adm-form" data-form="maintenance_set">
                <input type="hidden" name="value" value="<?= $on ? '0' : '1' ?>">
<?php if ($on): ?>
                <p class="adm-quote">«<?= adm_e($settings['maintenance_message'] ?: APP_MAINTENANCE_TEXT) ?>»</p>
                <button type="submit" class="adm-small adm-primary">Apagar mantenimiento</button>
<?php else: ?>
                <label>Mensaje <small>(opcional)</small>
                    <textarea name="message" rows="2" maxlength="300" placeholder="<?= adm_e(APP_MAINTENANCE_TEXT) ?>"><?= adm_e($settings['maintenance_message']) ?></textarea>
                </label>
                <button type="submit" class="adm-small adm-danger">Activar mantenimiento</button>
<?php endif; ?>
            </form>
        </section>

        <section class="adm-card">
            <?php adm_card_head('sliders', 'Interruptores', 'Se aplican al momento'); ?>
            <ul class="adm-rows">
<?php foreach (ADMIN_TOGGLES as $name => $label): $active = $settings[$name] === '1'; ?>
                <li><div class="adm-row">
                    <span class="adm-row-main"><strong><?= $label ?></strong><small><?= $active ? 'Activado' : 'Desactivado' ?></small></span>
                    <button type="button" class="adm-switch" role="switch" aria-checked="<?= $active ? 'true' : 'false' ?>" aria-label="<?= adm_e($label) ?>" data-act="setting_set" data-name="<?= $name ?>" data-value="<?= $active ? '0' : '1' ?>"></button>
                </div></li>
<?php endforeach; ?>
            </ul>
        </section>
    </div>

    <div class="adm-cols">
        <section class="adm-card">
            <?php adm_card_head('send', 'Publicar un aviso', 'Lo ven al entrar en la app; cada persona puede cerrarlo.'); ?>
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
<?php if ($hours): ?>
                <div class="adm-dates">
                    <label>Hora de inicio<input type="time" name="from_time" value="00:00" required></label>
                    <label>Hora de fin<input type="time" name="until_time" value="23:59" required></label>
                </div>
<?php else: ?>
                <p class="adm-hint">Para elegir la hora falta correr la migración 016_notice_times.sql.</p>
<?php endif; ?>
                <button type="submit" class="adm-small adm-primary">Publicar</button>
            </form>
        </section>

        <section class="adm-card">
            <?php adm_card_head('message', 'Avisos publicados'); ?>
<?php if (!$notices): adm_empty('message', 'No hay avisos'); else: ?>
            <ul class="adm-items" data-paginate="5">
<?php foreach ($notices as $n): ?>
                <li>
                    <span class="adm-badge<?= $n['state'] === 'Visible' ? ' adm-badge-good' : '' ?>"><?= $n['state'] ?></span>
                    <span class="adm-muted"><?= ADMIN_NOTICE_LEVELS[$n['level']] ?? '' ?> · <?= $date($n['starts_on'], $n['starts_at'] ?? null) ?> al <?= $date($n['ends_on'], $n['ends_at'] ?? null) ?></span>
                    <p class="adm-message"><?= adm_e($n['message']) ?></p>
                    <button type="button" class="adm-small adm-danger" data-act="notice_delete" data-id="<?= (int) $n['id'] ?>" data-confirm="¿Quitar este aviso?">Quitar</button>
                </li>
<?php endforeach; ?>
            </ul>
<?php endif; ?>
        </section>
    </div>
</main>

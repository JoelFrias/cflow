<?php
/* Copia de la base, limpieza y estado. Recibe $info, $cleanup y $lastBackup (lib/admin_system.php). */
$size = fn(int $b) => $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format(ceil($b / 1024)) . ' KB';
$expired = array_sum(array_column($cleanup, 1));
$missing = array_keys(array_filter($info['migrations'], fn(bool $done) => !$done));
?>
<main class="adm-main">
    <?php adm_head('Sistema y datos', 'Copias, limpieza y estado del servidor.'); ?>

    <div class="adm-stats">
        <?php
        adm_stat('download', $lastBackup ? 'green' : 'amber', 'Última copia', $lastBackup ? adm_ago($lastBackup) : 'Ninguna', $lastBackup ? date('d/m/Y H:i', strtotime($lastBackup)) : '');
        adm_stat('database', 'blue', 'Tamaño de la base', $size($info['bytes']), count($info['tables']) . ' tablas');
        adm_stat('refresh', $missing ? 'red' : 'green', 'Migraciones', $missing ? count($missing) . ' por correr' : 'Al día', count($info['migrations']) . ' en total');
        adm_stat('trash', $expired ? 'amber' : 'gray', 'Para limpiar', number_format($expired), 'filas caducadas');
        ?>
    </div>

<?php if ($missing): ?>
    <section class="adm-card is-warn">
        <?php adm_card_head('alert', 'Faltan migraciones', 'Córrelas en la base de datos, en este orden.'); ?>
        <ul>
<?php foreach ($missing as $file): ?>
            <li><code><?= adm_e($file) ?></code></li>
<?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

    <div class="adm-cols">
        <section class="adm-card">
            <?php adm_card_head('download', 'Copia de la base de datos'); ?>
            <p class="adm-hint">Contiene <strong>todo</strong> lo de todas las cuentas. Guárdala en un lugar privado y borra las de más de 90 días. Te pedirá la contraseña y un código nuevo del autenticador.</p>
            <form class="adm-form" data-form="backup_prepare">
                <label>Código de 6 dígitos
                    <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required>
                </label>
                <button type="submit" class="adm-small adm-primary"><?= adm_icon('download') ?> Descargar copia</button>
            </form>
        </section>

        <section class="adm-card">
            <?php adm_card_head('trash', 'Limpieza'); ?>
            <dl class="adm-data">
<?php foreach ($cleanup as [$label, $n]): ?>
                <dt><?= $label ?></dt><dd><?= number_format($n) ?></dd>
<?php endforeach; ?>
            </dl>
            <div class="adm-actions"><button type="button" class="adm-small" data-act="cleanup_run"<?= $expired ? '' : ' disabled' ?>>Limpiar <?= number_format($expired) ?> fila(s)</button></div>
        </section>
    </div>

    <div class="adm-cols">
        <section class="adm-card">
            <?php adm_card_head('sliders', 'Estado del servidor'); ?>
            <dl class="adm-data">
<?php foreach ($info['server'] as $label => $value): ?>
                <dt><?= $label ?></dt><dd><?= adm_e($value) ?></dd>
<?php endforeach; ?>
                <dt>Extensiones de PHP</dt>
                <dd class="adm-badges is-wrap"><?php foreach ($info['extensions'] as $name => $loaded): ?><span class="adm-badge <?= $loaded ? 'adm-badge-good' : 'adm-badge-bad' ?>"><?= $name ?><?= $loaded ? '' : ' (falta)' ?></span><?php endforeach; ?></dd>
            </dl>
        </section>

        <section class="adm-card">
            <?php adm_card_head('database', 'Tablas', 'Tamaño total: ' . $size($info['bytes'])); ?>
            <details>
                <summary>Ver filas por tabla</summary>
                <div class="adm-scroll">
                    <table class="adm-table">
                        <thead><tr><th>Tabla</th><th class="is-num">Filas</th><th class="is-num">Tamaño</th></tr></thead>
                        <tbody>
<?php foreach ($info['tables'] as $t): ?>
                            <tr><td><?= adm_e($t['name']) ?></td><td class="is-num"><?= number_format($t['rows']) ?></td><td class="is-num"><?= $size($t['bytes']) ?></td></tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        </section>
    </div>
</main>

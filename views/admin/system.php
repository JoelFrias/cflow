<?php
/* Copia de la base, limpieza y estado. Recibe $info, $cleanup y $lastBackup (lib/admin_system.php). */
$size = fn(int $b) => $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format(ceil($b / 1024)) . ' KB';
$expired = array_sum(array_column($cleanup, 1));
?>
<main class="adm-main">
    <h1>Sistema y datos</h1>

    <section class="adm-card">
        <h2>Copia de la base de datos</h2>
        <p><?= $lastBackup ? 'Última copia: ' . date('d/m/Y H:i', strtotime($lastBackup)) . '.' : 'Todavía no has descargado ninguna.' ?></p>
        <p class="adm-muted">Contiene <strong>todo</strong> lo de todas las cuentas. Guárdala en un lugar privado y borra las de más de 90 días. Te pedirá la contraseña y un código nuevo del autenticador.</p>
        <form class="adm-form" data-form="backup_prepare">
            <label>Código de 6 dígitos
                <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required>
            </label>
            <button type="submit" class="adm-small adm-primary">Descargar copia</button>
        </form>
    </section>

    <section class="adm-card">
        <h2>Limpieza</h2>
        <dl class="adm-data">
<?php foreach ($cleanup as [$label, $n]): ?>
            <dt><?= $label ?></dt><dd><?= number_format($n) ?></dd>
<?php endforeach; ?>
        </dl>
        <div class="adm-actions"><button type="button" class="adm-small" data-act="cleanup_run"<?= $expired ? '' : ' disabled' ?>>Limpiar <?= number_format($expired) ?> fila(s)</button></div>
    </section>

    <section class="adm-card">
        <h2>Estado</h2>
        <dl class="adm-data">
<?php foreach ($info['server'] as $label => $value): ?>
            <dt><?= $label ?></dt><dd><?= htmlspecialchars($value) ?></dd>
<?php endforeach; ?>
            <dt>Extensiones de PHP</dt>
            <dd><?php foreach ($info['extensions'] as $name => $loaded): ?><span class="adm-badge adm-badge-first<?= $loaded ? '' : ' adm-badge-bad' ?>"><?= $name ?><?= $loaded ? '' : ' (falta)' ?></span><?php endforeach; ?></dd>
        </dl>
    </section>

    <section class="adm-card">
        <h2>Migraciones</h2>
<?php $missing = array_keys(array_filter($info['migrations'], fn(bool $done) => !$done)); ?>
<?php if (!$missing): ?>
        <p class="adm-muted">Las <?= count($info['migrations']) ?> están corridas.</p>
<?php else: ?>
        <p>Faltan por correr en la base de datos, en este orden:</p>
        <ul class="adm-pending">
<?php foreach ($missing as $file): ?>
            <li><code><?= htmlspecialchars($file) ?></code></li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
    </section>

    <section class="adm-card">
        <h2>Tablas</h2>
        <p class="adm-muted">Tamaño total: <?= $size($info['bytes']) ?></p>
        <details>
            <summary>Ver filas por tabla</summary>
            <div class="adm-scroll">
                <table class="adm-table">
                    <thead><tr><th>Tabla</th><th>Filas</th><th>Tamaño</th></tr></thead>
                    <tbody>
<?php foreach ($info['tables'] as $t): ?>
                        <tr><td><?= htmlspecialchars($t['name']) ?></td><td><?= number_format($t['rows']) ?></td><td><?= $size($t['bytes']) ?></td></tr>
<?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    </section>
</main>

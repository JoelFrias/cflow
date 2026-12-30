<?php
/* Resumen. Recibe $summary (lib/admin_users.php) y $alerts (lib/admin_ops.php). */
$days  = $summary['days'];
$max   = max(1, ...array_values($days));
$power = 10 ** (int) floor(log10($max));
$top   = $max <= 4 ? 4 : (int) ($power * ($max / $power <= 2 ? 2 : ($max / $power <= 5 ? 5 : 10)));   // tope «redondo» del eje
$months = ['01' => 'ene', '02' => 'feb', '03' => 'mar', '04' => 'abr', '05' => 'may', '06' => 'jun',
           '07' => 'jul', '08' => 'ago', '09' => 'sep', '10' => 'oct', '11' => 'nov', '12' => 'dic'];
$short = fn(string $d) => (int) substr($d, 8) . ' ' . $months[substr($d, 5, 2)];
$labels = array_keys($days);

$pending = [];
if ($alerts['maintenance']) $pending[] = ['La app está en modo mantenimiento', '/admin?s=ajustes'];
if ($alerts['closed'])      $pending[] = ['El registro de cuentas nuevas está cerrado', '/admin?s=ajustes'];
if ($alerts['suggestions']) $pending[] = [$alerts['suggestions'] . ' sugerencia(s) o error(es) sin leer', '/admin?s=sugerencias'];
if ($alerts['errors'])      $pending[] = [$alerts['errors'] . ' error(es) de la app en las últimas 24 h', '/admin?s=errores'];
if ($alerts['mail_failed']) $pending[] = [$alerts['mail_failed'] . ' correo(s) que no salieron en las últimas 24 h', '/admin?s=correo'];
if ($alerts['blocked'])     $pending[] = [$alerts['blocked'] . ' bloqueo(s) por demasiados intentos', '/admin?s=seguridad'];
if ($alerts['backup_days'] === null) $pending[] = ['Nunca has descargado una copia de la base', '/admin?s=sistema'];
elseif ($alerts['backup_days'] > 30) $pending[] = ['Tu última copia de la base es de hace ' . $alerts['backup_days'] . ' días', '/admin?s=sistema'];
if ($summary['unconfirmed']) $pending[] = [$summary['unconfirmed'] . ' con el correo sin confirmar', '/admin?s=usuarios&f=sin_confirmar'];
if ($summary['suspended'])   $pending[] = [$summary['suspended'] . ' suspendida(s)', '/admin?s=usuarios&f=suspendidos'];
if ($summary['signups'])     $pending[] = [$summary['signups'] . ' registro(s) esperando que confirmen el correo (todavía no son cuentas)', null];
?>
<main class="adm-main">
    <h1>Resumen</h1>
    <p class="adm-muted">Sin contar administradores ni cuentas de prueba.</p>

    <div class="adm-tiles">
        <a class="adm-tile" href="/admin?s=usuarios"><span>Usuarios</span><strong><?= number_format($summary['total']) ?></strong><small>en total</small></a>
        <div class="adm-tile"><span>Nuevos en 30 días</span><strong><?= number_format($summary['new30']) ?></strong><small><?= number_format($summary['new7']) ?> en los últimos 7</small></div>
        <a class="adm-tile" href="/admin?s=usuarios&amp;f=activos"><span>Activos en 30 días</span><strong><?= number_format($summary['active30']) ?></strong><small><?= number_format($summary['active7']) ?> en los últimos 7</small></a>
        <div class="adm-tile"><span>Movimientos en 30 días</span><strong><?= number_format(array_sum($days)) ?></strong><small><?= number_format(end($days)) ?> hoy</small></div>
    </div>

    <section class="adm-card">
        <h2>Pendiente de revisar</h2>
<?php if (!$pending): ?>
        <p class="adm-muted">Nada pendiente.</p>
<?php else: ?>
        <ul class="adm-pending">
<?php foreach ($pending as [$text, $url]): ?>
            <li><?= $url ? '<a href="' . htmlspecialchars($url) . '">' . $text . '</a>' : $text ?></li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
    </section>

    <section class="adm-card">
        <h2 id="chart-title">Movimientos registrados por día</h2>
        <p class="adm-muted">Últimos 30 días</p>
        <div class="adm-chart" role="group" aria-labelledby="chart-title">
            <div class="adm-grid" aria-hidden="true"><span><?= number_format($top) ?></span><span><?= number_format($top / 2) ?></span><span>0</span></div>
            <div class="adm-bars">
<?php foreach ($days as $day => $n): ?>
                <button type="button" class="adm-bar" style="--h: <?= round($n / $top * 100, 2) ?>%" data-day="<?= $short($day) ?>" data-value="<?= number_format($n) ?>" aria-label="<?= $short($day) ?>: <?= number_format($n) ?> movimientos"></button>
<?php endforeach; ?>
                <p class="adm-tip" id="chart-tip" hidden></p>
            </div>
            <div class="adm-xaxis" aria-hidden="true"><span><?= $short($labels[0]) ?></span><span><?= $short($labels[14]) ?></span><span><?= $short($labels[29]) ?></span></div>
        </div>
        <details>
            <summary>Ver como tabla</summary>
            <table class="adm-table">
                <thead><tr><th>Día</th><th>Movimientos</th></tr></thead>
                <tbody>
<?php foreach (array_reverse($days, true) as $day => $n): ?>
                    <tr><td><?= $short($day) ?></td><td><?= number_format($n) ?></td></tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </details>
    </section>
</main>

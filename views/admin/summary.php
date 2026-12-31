<?php
/* Resumen. Recibe $summary y $recent (lib/admin_users.php) y $alerts (lib/admin_ops.php). */
$days  = $summary['days'];
$max   = max(1, ...array_values($days));
$power = 10 ** (int) floor(log10($max));
$top   = $max <= 4 ? 4 : (int) ($power * ($max <= $power ? 1 : ($max <= 2 * $power ? 2 : ($max <= 5 * $power ? 5 : 10))));   // tope «redondo» del eje
$months = ['01' => 'ene', '02' => 'feb', '03' => 'mar', '04' => 'abr', '05' => 'may', '06' => 'jun',
           '07' => 'jul', '08' => 'ago', '09' => 'sep', '10' => 'oct', '11' => 'nov', '12' => 'dic'];
$short = fn(string $d) => (int) substr($d, 8) . ' ' . $months[substr($d, 5, 2)];
$labels = array_keys($days);
$sum30  = array_sum($days);
$total  = $summary['total'];

$pending = [];   // [gravedad, icono, texto, dirección]
if ($alerts['maintenance']) $pending[] = ['red', 'power', 'La app está en modo mantenimiento', '/admin?s=ajustes'];
if ($alerts['errors'])      $pending[] = ['red', 'alert', $alerts['errors'] . ' error(es) de la app en las últimas 24 h', '/admin?s=errores'];
if ($alerts['mail_failed']) $pending[] = ['red', 'mail', $alerts['mail_failed'] . ' correo(s) que no salieron en las últimas 24 h', '/admin?s=correo'];
if ($alerts['suggestions']) $pending[] = ['blue', 'message', $alerts['suggestions'] . ' sugerencia(s) o error(es) sin leer', '/admin?s=sugerencias'];
if ($alerts['blocked'])     $pending[] = ['amber', 'lock', $alerts['blocked'] . ' bloqueo(s) por demasiados intentos', '/admin?s=seguridad'];
if ($alerts['backup_days'] === null) $pending[] = ['amber', 'database', 'Nunca has descargado una copia de la base', '/admin?s=sistema'];
elseif ($alerts['backup_days'] > 30) $pending[] = ['amber', 'database', 'Tu última copia de la base es de hace ' . $alerts['backup_days'] . ' días', '/admin?s=sistema'];
if ($alerts['closed'])      $pending[] = ['amber', 'lock', 'El registro de cuentas nuevas está cerrado', '/admin?s=ajustes'];
if ($summary['unconfirmed']) $pending[] = ['gray', 'mail', $summary['unconfirmed'] . ' con el correo sin confirmar', '/admin?s=usuarios&f=sin_confirmar'];
if ($summary['suspended'])   $pending[] = ['gray', 'users', $summary['suspended'] . ' suspendida(s)', '/admin?s=usuarios&f=suspendidos'];
if ($summary['signups'])     $pending[] = ['gray', 'clock', $summary['signups'] . ' registro(s) esperando que confirmen el correo (todavía no son cuentas)', null];

$meters = [['Entraron en los últimos 7 días', $summary['active7']], ['Entraron en los últimos 30 días', $summary['active30']],
           ['Con el correo confirmado', $total - $summary['unconfirmed']]];
?>
<main class="adm-main">
    <?php adm_head('Hola, ' . explode(' ', trim($admin['name']))[0], 'Así va CFlow. No cuentan los administradores ni las cuentas de prueba.'); ?>

    <div class="adm-stats">
        <?php
        adm_stat('users', 'blue', 'Usuarios', number_format($total), 'en total', '/admin?s=usuarios');
        adm_stat('userplus', 'green', 'Nuevos en 30 días', number_format($summary['new30']), number_format($summary['new7']) . ' en los últimos 7');
        adm_stat('activity', 'amber', 'Activos en 30 días', number_format($summary['active30']), number_format($summary['active7']) . ' en los últimos 7', '/admin?s=usuarios&f=activos');
        adm_stat('database', 'gray', 'Movimientos en 30 días', number_format($sum30), number_format(end($days)) . ' hoy');
        ?>
    </div>

    <div class="adm-cols is-wide-left">
        <section class="adm-card">
            <?php adm_card_head('activity', 'Movimientos registrados por día', 'Últimos 30 días · promedio ' . number_format($sum30 / 30, 1) . ' · máximo ' . number_format(max($days)), '', 'chart-title'); ?>
            <div class="adm-chart" role="group" aria-labelledby="chart-title">
                <div class="adm-grid" aria-hidden="true"><span><?= number_format($top) ?></span><span><?= number_format($top / 2, $top % 2 ? 1 : 0) ?></span><span>0</span></div>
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
                    <thead><tr><th>Día</th><th class="is-num">Movimientos</th></tr></thead>
                    <tbody>
<?php foreach (array_reverse($days, true) as $day => $n): ?>
                        <tr><td><?= $short($day) ?></td><td class="is-num"><?= number_format($n) ?></td></tr>
<?php endforeach; ?>
                    </tbody>
                </table>
            </details>
        </section>

        <section class="adm-card">
            <?php adm_card_head('alert', 'Pendiente de revisar', '', $pending ? '<b class="adm-count">' . count($pending) . '</b>' : ''); ?>
<?php if (!$pending): adm_empty('check', 'Todo al día', 'No hay nada pendiente.'); else: ?>
            <ul class="adm-rows">
<?php foreach ($pending as [$tone, $icon, $text, $url]): $tag = $url ? 'a' : 'div'; ?>
                <li><<?= $tag ?> class="adm-row"<?= $url ? ' href="' . adm_e($url) . '"' : '' ?>>
                    <span class="adm-chip-icon is-<?= $tone ?>"><?= adm_icon($icon) ?></span>
                    <span class="adm-row-main"><?= adm_e($text) ?></span><?= $url ? adm_icon('chevron') : '' ?>
                </<?= $tag ?>></li>
<?php endforeach; ?>
            </ul>
<?php endif; ?>
        </section>
    </div>

    <div class="adm-cols">
        <section class="adm-card">
            <?php adm_card_head('users', 'Cómo están las cuentas', 'Sobre ' . number_format($total) . ' en total'); ?>
<?php foreach ($meters as [$label, $n]): $pct = $total ? round($n / $total * 100) : 0; ?>
            <div class="adm-meter">
                <div><span><?= $label ?></span><b><?= number_format($n) ?> <small><?= $pct ?>%</small></b></div>
                <i style="--w: <?= $pct ?>%"></i>
            </div>
<?php endforeach; ?>
        </section>

        <section class="adm-card">
            <?php adm_card_head('userplus', 'Últimas cuentas', '', '<a class="adm-more" href="/admin?s=usuarios">Ver todas</a>'); ?>
<?php if (!$recent): adm_empty('users', 'Todavía no hay cuentas'); else: ?>
            <ul class="adm-rows">
<?php foreach ($recent as $u): ?>
                <li><a class="adm-row" href="/admin?s=usuarios&amp;u=<?= (int) $u['id'] ?>">
                    <?= adm_avatar($u['username']) ?>
                    <span class="adm-row-main"><strong><?= adm_e($u['username']) ?></strong><small><?= adm_e($u['name']) ?></small></span>
                    <small class="adm-muted"><?= adm_ago($u['created_at']) ?></small>
                </a></li>
<?php endforeach; ?>
            </ul>
<?php endif; ?>
        </section>
    </div>
</main>

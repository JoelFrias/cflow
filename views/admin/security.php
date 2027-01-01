<?php /* Bloqueos, seguridad de tu acceso y registro de lo hecho en el panel. Recibe $blocks, $actions y $recovery. */
$when = fn(string $d) => date('d/m H:i', strtotime($d));
$who  = fn(array $b) => $b['user_id'] ? '<a href="/admin?s=usuarios&amp;u=' . $b['user_id'] . '">' . adm_e($b['who']) . '</a>' : adm_e($b['who']);
?>
<main class="adm-main">
    <?php adm_head('Seguridad', 'La sesión del panel se cierra tras 30 minutos sin uso y, como máximo, a las 8 horas.'); ?>

    <div class="adm-stats is-three">
        <?php
        adm_stat('lock', $blocks['blocked'] ? 'red' : 'green', 'Bloqueados ahora', (string) count($blocks['blocked']));
        adm_stat('alert', $blocks['failed'] ? 'amber' : 'gray', 'Con fallos (24 h)', (string) count($blocks['failed']));
        adm_stat('shield', $recovery > 2 ? 'blue' : 'amber', 'Códigos de recuperación', $recovery . ' de ' . ADMIN_RECOVERY);
        ?>
    </div>

    <section class="adm-card">
        <?php adm_card_head('lock', 'Bloqueados ahora'); ?>
<?php if (!$blocks['blocked']): adm_empty('check', 'Nadie está bloqueado', 'No hay bloqueos por demasiados intentos.'); else: ?>
        <ul class="adm-rows" data-paginate="10">
<?php foreach ($blocks['blocked'] as $b): ?>
            <li><div class="adm-row">
                <span class="adm-chip-icon is-red"><?= adm_icon('lock') ?></span>
                <span class="adm-row-main"><strong><?= $who($b) ?></strong><small><?= $b['label'] ?> · <?= $b['count'] ?> intentos · último <?= $when($b['last']) ?></small></span>
                <button type="button" class="adm-small" data-act="unblock" data-id="<?= $b['id'] ?>">Desbloquear</button>
            </div></li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
    </section>

    <div class="adm-cols">
<?php if ($blocks['failed']): ?>
        <section class="adm-card">
            <?php adm_card_head('alert', 'Intentos de entrar que fallaron', 'Últimas 24 horas'); ?>
            <div class="adm-scroll" data-paginate="10" data-paginate-items="tbody > tr">
                <table class="adm-table">
                    <thead><tr><th>Quién</th><th>Límite</th><th class="is-num">Intentos</th><th>Último</th></tr></thead>
                    <tbody>
<?php foreach ($blocks['failed'] as $b): ?>
                        <tr><td><?= $who($b) ?></td><td><?= $b['label'] ?></td><td class="is-num"><?= $b['count'] ?></td><td><?= $when($b['last']) ?></td></tr>
<?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
<?php endif; ?>
        <section class="adm-card">
            <?php adm_card_head('clock', 'Actividad reciente', 'Lo que se ha hecho en el panel'); ?>
<?php if (!$actions): adm_empty('clock', 'Todavía no hay actividad'); else: ?>
            <ul class="adm-timeline" data-paginate="15">
<?php foreach ($actions as $a): ?>
                <li>
                    <strong><?= adm_e(ADMIN_LOG_LABELS[$a['action']] ?? $a['action']) ?><?= $a['details'] !== '' ? ' · ' . adm_e($a['details']) : '' ?></strong>
                    <small><?= date('d/m/Y H:i', strtotime($a['created_at'])) ?> · <?= adm_e($a['ip']) ?><?php if ($a['target_user_id']): ?> · <a href="/admin?s=usuarios&amp;u=<?= (int) $a['target_user_id'] ?>">ver cuenta</a><?php endif; ?></small>
                </li>
<?php endforeach; ?>
            </ul>
<?php endif; ?>
        </section>
    </div>
</main>

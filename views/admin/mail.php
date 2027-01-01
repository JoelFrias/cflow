<?php
/* Correo: si está configurado y los últimos envíos. Recibe $mail, $mails y $admin (lib/admin_ops.php). */
$failed = count(array_filter($mails, fn($m) => !$m['ok']));
?>
<main class="adm-main">
    <?php adm_head('Correo', 'Los avisos que manda la app.'); ?>

    <div class="adm-stats is-three">
        <?php
        adm_stat('power', $mail['ready'] ? 'green' : 'red', 'Estado', $mail['ready'] ? 'Activo' : 'Sin configurar');
        adm_stat('send', 'blue', 'Últimos envíos', number_format(count($mails)));
        adm_stat('alert', $failed ? 'red' : 'gray', 'No salieron', number_format($failed));
        ?>
    </div>

    <section class="adm-card">
        <?php adm_card_head('mail', 'Configuración'); ?>
<?php if ($mail['ready']): ?>
        <dl class="adm-data">
            <dt>Envía desde</dt><dd><?= adm_e($mail['from']) ?></dd>
            <dt>Sugerencias a</dt><dd><?= adm_e($mail['feedback']) ?></dd>
        </dl>
        <div class="adm-actions"><button type="button" class="adm-small adm-primary" data-act="mail_test"><?= adm_icon('send') ?> Enviar correo de prueba</button></div>
        <p class="adm-hint">Llega a <?= adm_e($admin['email']) ?>.</p>
<?php else: ?>
        <p>No está configurado: faltan <code>MAIL_USERNAME</code> y <code>MAIL_PASSWORD</code> en la configuración del servidor (paso 3 de «Correo» en el README).</p>
<?php endif; ?>
    </section>

    <section class="adm-card">
        <?php adm_card_head('clock', 'Últimos envíos', 'La dirección se guarda oculta en parte. Se borran a los 30 días.'); ?>
<?php if (!$mails): adm_empty('mail', 'Todavía no hay envíos anotados'); else: ?>
        <ul class="adm-rows" data-paginate="15">
<?php foreach ($mails as $m): ?>
            <li><div class="adm-row">
                <span class="adm-chip-icon is-<?= $m['ok'] ? 'green' : 'red' ?>"><?= adm_icon($m['ok'] ? 'check' : 'alert') ?></span>
                <span class="adm-row-main"><strong><?= adm_e(ADMIN_MAIL_KINDS[$m['kind']] ?? $m['kind']) ?></strong><small><?= adm_e($m['recipient']) ?></small>
                    <?php if ($m['error'] !== ''): ?><small class="adm-bad"><?= adm_e($m['error']) ?></small><?php endif; ?></span>
                <span class="adm-badges"><?php if (!$m['ok']): ?><span class="adm-badge adm-badge-bad">No salió</span><?php endif; ?><small class="adm-muted"><?= date('d/m H:i', strtotime($m['created_at'])) ?></small></span>
            </div></li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
    </section>
</main>

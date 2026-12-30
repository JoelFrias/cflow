<?php
/* Correo: si está configurado y los últimos envíos. Recibe $mail, $mails y $admin (lib/admin_ops.php). */
?>
<main class="adm-main">
    <h1>Correo</h1>
    <section class="adm-card">
        <h2>Configuración</h2>
<?php if ($mail['ready']): ?>
        <dl class="adm-data">
            <dt>Estado</dt><dd>Configurado</dd>
            <dt>Envía desde</dt><dd><?= htmlspecialchars($mail['from']) ?></dd>
            <dt>Sugerencias a</dt><dd><?= htmlspecialchars($mail['feedback']) ?></dd>
        </dl>
        <div class="adm-actions"><button type="button" class="adm-small adm-primary" data-act="mail_test">Enviar correo de prueba</button></div>
        <p class="adm-muted">Llega a <?= htmlspecialchars($admin['email']) ?>.</p>
<?php else: ?>
        <p>No está configurado: faltan <code>MAIL_USERNAME</code> y <code>MAIL_PASSWORD</code> en la configuración del servidor (paso 3 de «Correo» en el README).</p>
<?php endif; ?>
    </section>
    <section class="adm-card">
        <h2>Últimos envíos</h2>
        <p class="adm-muted">La dirección se guarda oculta en parte. Se borran a los 30 días.</p>
<?php if (!$mails): ?>
        <p class="adm-muted">Todavía no hay envíos anotados.</p>
<?php else: ?>
        <ul class="adm-list">
<?php foreach ($mails as $m): ?>
            <li>
                <strong><?= htmlspecialchars(ADMIN_MAIL_KINDS[$m['kind']] ?? $m['kind']) ?></strong><?php if (!$m['ok']): ?><span class="adm-badge adm-badge-bad">No salió</span><?php endif; ?><br>
                <span class="adm-muted"><?= date('d/m H:i', strtotime($m['created_at'])) ?> · <?= htmlspecialchars($m['recipient']) ?></span>
<?php if ($m['error'] !== ''): ?>
                <br><span class="adm-muted"><?= htmlspecialchars($m['error']) ?></span>
<?php endif; ?>
            </li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
    </section>
</main>

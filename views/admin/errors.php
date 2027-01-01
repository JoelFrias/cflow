<?php
/* Errores de la app. Recibe $errors = ['open' => …, 'resolved' => …] (lib/admin_ops.php). */
$when = fn(string $d) => date('d/m H:i', strtotime($d));
?>
<main class="adm-main">
    <?php adm_head('Errores', 'Los iguales se agrupan. Se borran solos 30 días después de la última vez.'); ?>
<?php if (!$errors['open']): ?>
    <section class="adm-card"><?php adm_empty('check', 'Sin errores pendientes', 'Todo funciona como debe.'); ?></section>
<?php endif; ?>
<div data-paginate="10">
<?php foreach ($errors['open'] as $err): $js = $err['source'] === 'js'; ?>
    <article class="adm-card adm-error-card">
        <div class="adm-item-head">
            <span class="adm-hits"><strong><?= number_format((int) $err['hits']) ?></strong><small><?= (int) $err['hits'] === 1 ? 'vez' : 'veces' ?></small></span>
            <div class="adm-row-main"><strong><?= adm_e($err['message']) ?></strong><small class="adm-mono"><?= adm_e($err['location']) ?></small></div>
            <span class="adm-badge <?= $js ? 'adm-badge-warn' : 'adm-badge-bad' ?>"><?= $js ? 'Navegador' : 'Servidor' ?></span>
        </div>
        <p class="adm-hint">Última <?= $when($err['last_seen']) ?> · primera <?= $when($err['first_seen']) ?></p>
        <details>
            <summary>Detalle</summary>
<?php if ($err['url'] !== ''): ?>
            <p class="adm-hint">Página: <?= adm_e($err['url']) ?></p>
<?php endif; ?>
<?php if ($err['user_agent'] !== ''): ?>
            <p class="adm-hint">Navegador: <?= adm_e($err['user_agent']) ?></p>
<?php endif; ?>
<?php if ($err['trace'] !== ''): ?>
            <pre class="adm-trace"><?= adm_e($err['trace']) ?></pre>
<?php endif; ?>
        </details>
        <div class="adm-actions"><button type="button" class="adm-small" data-act="error_resolve" data-id="<?= adm_e($err['fingerprint']) ?>"><?= adm_icon('check') ?> Marcar resuelto</button></div>
    </article>
<?php endforeach; ?>
</div>
<?php if ($errors['resolved']): ?>
    <section class="adm-card">
        <details>
            <summary>Resueltos (<?= count($errors['resolved']) ?>)</summary>
            <ul class="adm-items" data-paginate="10">
<?php foreach ($errors['resolved'] as $err): ?>
                <li><strong><?= adm_e($err['message']) ?></strong><br><span class="adm-muted"><?= adm_e($err['location']) ?> · resuelto <?= $when($err['resolved_at']) ?></span></li>
<?php endforeach; ?>
            </ul>
        </details>
    </section>
<?php endif; ?>
</main>

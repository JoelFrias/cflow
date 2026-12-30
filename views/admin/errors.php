<?php
/* Errores de la app. Recibe $errors = ['open' => …, 'resolved' => …] (lib/admin_ops.php). */
$when = fn(string $d) => date('d/m H:i', strtotime($d));
?>
<main class="adm-main">
    <h1>Errores</h1>
    <p class="adm-muted">Los iguales se agrupan. Se borran solos 30 días después de la última vez.</p>
<?php if (!$errors['open']): ?>
    <section class="adm-card"><p class="adm-muted">Sin errores pendientes.</p></section>
<?php else: ?>
    <ul class="adm-list adm-card">
<?php foreach ($errors['open'] as $err): ?>
        <li>
            <span class="adm-badge adm-badge-first"><?= $err['source'] === 'js' ? 'Navegador' : 'Servidor' ?></span>
            <strong><?= htmlspecialchars($err['message']) ?></strong><br>
            <span class="adm-muted"><?= htmlspecialchars($err['location']) ?></span><br>
            <span class="adm-muted"><?= number_format((int) $err['hits']) ?> <?= (int) $err['hits'] === 1 ? 'vez' : 'veces' ?> · última <?= $when($err['last_seen']) ?> · primera <?= $when($err['first_seen']) ?></span>
            <details>
                <summary>Detalle</summary>
<?php if ($err['url'] !== ''): ?>
                <p class="adm-muted">Página: <?= htmlspecialchars($err['url']) ?></p>
<?php endif; ?>
<?php if ($err['user_agent'] !== ''): ?>
                <p class="adm-muted">Navegador: <?= htmlspecialchars($err['user_agent']) ?></p>
<?php endif; ?>
<?php if ($err['trace'] !== ''): ?>
                <pre class="adm-trace"><?= htmlspecialchars($err['trace']) ?></pre>
<?php endif; ?>
            </details>
            <div class="adm-actions"><button type="button" class="adm-small" data-act="error_resolve" data-id="<?= htmlspecialchars($err['fingerprint']) ?>">Marcar resuelto</button></div>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php if ($errors['resolved']): ?>
    <section class="adm-card">
        <details>
            <summary>Resueltos (<?= count($errors['resolved']) ?>)</summary>
            <ul class="adm-list">
<?php foreach ($errors['resolved'] as $err): ?>
                <li><?= htmlspecialchars($err['message']) ?><br><span class="adm-muted"><?= htmlspecialchars($err['location']) ?> · resuelto <?= $when($err['resolved_at']) ?></span></li>
<?php endforeach; ?>
            </ul>
        </details>
    </section>
<?php endif; ?>
</main>

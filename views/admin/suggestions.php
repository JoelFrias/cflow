<?php
/* Lo que llega de «Errores y sugerencias». Recibe $items y $filter (lib/admin_ops.php). */
$next = ['nueva' => ['en_curso' => 'En curso', 'hecha' => 'Hecha'], 'en_curso' => ['hecha' => 'Hecha', 'nueva' => 'Volver a nueva'], 'hecha' => ['en_curso' => 'Reabrir']];
?>
<main class="adm-main">
    <h1>Sugerencias</h1>
    <nav class="adm-filters" aria-label="Filtro">
<?php foreach (ADMIN_SUGGESTION_FILTERS as $key => $label): ?>
        <a href="/admin?s=sugerencias&amp;f=<?= $key ?>"<?= $key === $filter ? ' aria-current="page"' : '' ?>><?= $label ?></a>
<?php endforeach; ?>
    </nav>
<?php if (!$items): ?>
    <section class="adm-card"><p class="adm-muted">No hay mensajes aquí.</p></section>
<?php else: ?>
    <ul class="adm-list adm-card">
<?php foreach ($items as $s): ?>
        <li>
            <strong><?= $s['type'] === 'bug' ? 'Error' : 'Sugerencia' ?></strong> de <a href="/admin?s=usuarios&amp;u=<?= (int) $s['user_id'] ?>"><?= htmlspecialchars($s['username']) ?></a>
            <span class="adm-badge<?= $s['status'] === 'nueva' ? ' adm-badge-warn' : '' ?>"><?= ADMIN_SUGGESTION_STATUS[$s['status']] ?? $s['status'] ?></span><?php if ($s['is_test']): ?><span class="adm-badge">Prueba</span><?php endif; ?><br>
            <span class="adm-muted"><?= date('d/m/Y H:i', strtotime($s['created_at'])) ?><?= $s['replied_at'] ? ' · respondida ' . date('d/m H:i', strtotime($s['replied_at'])) : '' ?></span>
            <p class="adm-message"><?= htmlspecialchars($s['message']) ?></p>
            <span class="adm-muted"><?= htmlspecialchars($s['user_agent']) ?></span>
            <div class="adm-actions">
<?php foreach ($next[$s['status']] ?? [] as $status => $label): ?>
                <button type="button" class="adm-small" data-act="suggestion_status" data-id="<?= (int) $s['id'] ?>" data-status="<?= $status ?>"><?= $label ?></button>
<?php endforeach; ?>
            </div>
<?php if (!$s['is_test']): ?>
            <details>
                <summary>Responder por correo</summary>
                <form class="adm-form" data-form="suggestion_reply">
                    <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                    <label>Respuesta<textarea name="message" rows="5" maxlength="3000" required></textarea></label>
                    <button type="submit" class="adm-small adm-primary">Enviar respuesta</button>
                </form>
            </details>
<?php endif; ?>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</main>

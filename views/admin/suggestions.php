<?php
/* Lo que llega de «Errores y sugerencias». Recibe $items y $filter (lib/admin_ops.php). */
$next = ['nueva' => ['en_curso' => 'En curso', 'hecha' => 'Hecha'], 'en_curso' => ['hecha' => 'Hecha', 'nueva' => 'Volver a nueva'], 'hecha' => ['en_curso' => 'Reabrir']];
$tone = ['nueva' => ' adm-badge-warn', 'en_curso' => ' adm-badge-info', 'hecha' => ' adm-badge-good'];
?>
<main class="adm-main">
    <?php adm_head('Sugerencias', 'Lo que escriben desde la app.'); ?>
    <nav class="adm-filters" aria-label="Filtro">
<?php foreach (ADMIN_SUGGESTION_FILTERS as $key => $label): ?>
        <a href="/admin?s=sugerencias&amp;f=<?= $key ?>"<?= $key === $filter ? ' aria-current="page"' : '' ?>><?= $label ?></a>
<?php endforeach; ?>
    </nav>
<?php if (!$items): ?>
    <section class="adm-card"><?php adm_empty('message', 'No hay mensajes aquí'); ?></section>
<?php endif; ?>
<div data-paginate="10">
<?php foreach ($items as $s): $bug = $s['type'] === 'bug'; ?>
    <article class="adm-card">
        <div class="adm-item-head">
            <span class="adm-chip-icon is-<?= $bug ? 'red' : 'blue' ?>"><?= adm_icon($bug ? 'alert' : 'message') ?></span>
            <div class="adm-row-main">
                <strong><?= $bug ? 'Error' : 'Sugerencia' ?> de <a href="/admin?s=usuarios&amp;u=<?= (int) $s['user_id'] ?>"><?= adm_e($s['username']) ?></a></strong>
                <small><?= date('d/m/Y H:i', strtotime($s['created_at'])) ?><?= $s['replied_at'] ? ' · respondida ' . date('d/m H:i', strtotime($s['replied_at'])) : '' ?></small>
            </div>
            <span class="adm-badges"><span class="adm-badge<?= $tone[$s['status']] ?? '' ?>"><?= ADMIN_SUGGESTION_STATUS[$s['status']] ?? $s['status'] ?></span><?php if ($s['is_test']): ?><span class="adm-badge">Test</span><?php endif; ?></span>
        </div>
        <p class="adm-message"><?= adm_e($s['message']) ?></p>
        <p class="adm-hint"><?= adm_e($s['user_agent']) ?></p>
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
    </article>
<?php endforeach; ?>
</div>
</main>

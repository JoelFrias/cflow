<?php /* Avisos publicados desde el panel. Recibe $pdo. Cerrarlos se recuerda en este navegador (assets/js/layout.js). */ ?>
<?php foreach (app_announcements($pdo) as $notice): ?>
<div class="cf-notice<?= $notice['level'] === 'warning' ? ' cf-notice-warning' : '' ?>" role="status" data-notice="<?= (int) $notice['id'] ?>">
    <i class="fas <?= $notice['level'] === 'warning' ? 'fa-exclamation-triangle' : 'fa-info-circle' ?>" aria-hidden="true"></i>
    <p><?= htmlspecialchars($notice['message']) ?></p>
    <button type="button" class="cf-notice-close" aria-label="Cerrar aviso">&times;</button>
</div>
<?php endforeach; ?>

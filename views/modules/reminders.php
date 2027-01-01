<?php
// views/modules/reminders.php

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM reminders WHERE user_id = ? AND completed = 0 ORDER BY reminder_date ASC");
$stmt->execute([$user_id]);
$reminders = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT * FROM reminders WHERE user_id = ? AND completed = 1 ORDER BY reminder_date DESC LIMIT 5");
$stmt->execute([$user_id]);
$completed_reminders = $stmt->fetchAll();

$total   = count($reminders);
$overdue = 0;
$today_str = date('Y-m-d');
$interval_labels = ['weekly' => 'Semanal', 'monthly' => 'Mensual', 'yearly' => 'Anual'];
foreach ($reminders as $r) { if ($r['reminder_date'] < $today_str) $overdue++; }
?>


<!-- ============================================ -->
<!-- PAGE HEADER                                 -->
<!-- ============================================ -->
<div class="cf-bar">
    <div class="cf-bar-stats is-three">
        <div class="cf-stat"><small><i class="fas fa-bell" aria-hidden="true"></i> Activos</small><b id="sum-active"><?= $total ?></b></div>
        <div class="cf-stat"><small><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Vencidos</small><b class="<?= $overdue > 0 ? "is-danger" : "is-ok" ?>" id="sum-overdue"><?= $overdue ?></b></div>
        <div class="cf-stat"><small><i class="fas fa-circle-check" aria-hidden="true"></i> Al día</small><b class="is-ok" id="sum-ok"><?= $total - $overdue ?></b></div>
    </div>
    <button class="cf-bar-btn" data-bs-toggle="modal" data-bs-target="#reminderModal"><i class="fas fa-plus" aria-hidden="true"></i> Nuevo recordatorio</button>
</div>

<!-- ============================================ -->
<!-- LISTA DE RECORDATORIOS ACTIVOS              -->
<!-- ============================================ -->
<div class="cf-section-label">Pendientes</div>

<div class="rm-body" id="rm-active-body" data-paginate="10">
    <?php if (empty($reminders)): ?>
    <div class="rm-empty" id="rm-empty">
        <i class="fas fa-bell-slash"></i>
        <p>No hay recordatorios pendientes</p>
        <button class="cf-bar-btn" style="margin:0 auto" data-bs-toggle="modal" data-bs-target="#reminderModal">
            <i class="fas fa-plus"></i> Crear recordatorio
        </button>
    </div>
    <?php else: ?>
        <?php foreach ($reminders as $rem):
            $is_overdue = $rem['reminder_date'] < $today_str;
            $date_fmt   = date('d/m/Y', strtotime($rem['reminder_date']));
        ?>
        <div class="rm-item <?= $is_overdue ? 'rm-overdue' : 'rm-active' ?>" id="reminder-<?= $rem['id'] ?>">
            <div class="rm-item-left">
                <div class="rm-icon-wrap <?= $is_overdue ? 'rm-icon-overdue' : 'rm-icon-active' ?>">
                    <i class="fas fa-bell" style="color:<?= $is_overdue ? 'var(--danger-mid)' : 'var(--info-mid)' ?>;font-size:14px;"></i>
                </div>
                <div class="rm-item-info">
                    <div class="rm-item-title"><?= htmlspecialchars($rem['title']) ?></div>
                    <div class="rm-item-meta">
                        <span><i class="fas fa-calendar-alt" style="font-size:9px;margin-right:2px;"></i><?= $date_fmt ?></span>
                        <?php if ($is_overdue): ?>
                            <span class="rm-pill rm-pill-overdue">Vencido</span>
                        <?php endif; ?>
                        <?php if ($rem['is_recurring']): ?>
                            <span class="rm-pill rm-pill-recurring">↻ <?= htmlspecialchars($interval_labels[$rem['recurrence_interval']] ?? $rem['recurrence_interval']) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($rem['description'])): ?>
                    <div class="rm-item-desc"><?= htmlspecialchars($rem['description']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="rm-item-actions">
                <button class="rm-btn-complete btn-complete" data-id="<?= $rem['id'] ?>">
                    <i class="fas fa-check" style="font-size:10px;"></i> Completar
                </button>
                <button class="rm-btn-del btn-delete" data-id="<?= $rem['id'] ?>" title="Eliminar">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- ============================================ -->
<!-- HISTORIAL DE COMPLETADOS                    -->
<!-- ============================================ -->
<?php if (!empty($completed_reminders)): ?>
<div class="cf-section-label">Completados recientes</div>
<div class="rm-history-panel" id="history-card">
    <div id="history-body" data-paginate="10">
        <?php foreach ($completed_reminders as $rem): ?>
        <div class="rm-hist-item">
            <div class="rm-hist-dot"><i class="fas fa-check" style="font-size:10px;"></i></div>
            <div class="rm-hist-info">
                <div class="rm-hist-title"><?= htmlspecialchars($rem['title']) ?></div>
                <div class="rm-hist-date"><?= date('d/m/Y', strtotime($rem['reminder_date'])) ?></div>
            </div>
            <?php if (!empty($rem['description'])): ?>
            <div class="rm-hist-desc"><?= htmlspecialchars($rem['description']) ?></div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php else: ?>
<div class="rm-history-panel" id="history-card" style="display:none;">
    <div id="history-body" data-paginate="10"></div>
</div>
<?php endif; ?>

<!-- ============================================ -->
<!-- MODAL: NUEVO RECORDATORIO                   -->
<!-- ============================================ -->
<div class="modal fade" id="reminderModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content cf-modal">
            <div class="modal-header">
                <h2 class="modal-title h5"><i class="fas fa-bell"></i> Nuevo Recordatorio</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="rm-form-label" for="rem-title">Título</label>
                    <input type="text" id="rem-title" maxlength="150" class="form-control"
                           placeholder="Ej: Pago de tarjeta, Renovar seguro…">
                </div>
                <div class="mb-3">
                    <label class="rm-form-label" for="rem-description">Descripción <span style="font-weight:400;color:var(--cf-faint);">(opcional)</span></label>
                    <textarea id="rem-description" maxlength="1000" class="form-control" rows="2"
                              placeholder="Detalles adicionales…"></textarea>
                </div>
                <div class="mb-3">
                    <label class="rm-form-label" for="rem-date">Fecha</label>
                    <input type="date" id="rem-date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="mb-3">
                    <div class="rm-toggle-row">
                        <div>
                            <div style="font-size:13px;font-weight:500;color:var(--cf-ink-2);">Recordatorio recurrente</div>
                            <div style="font-size:11px;color:var(--cf-faint);">Se repetirá automáticamente</div>
                        </div>
                        <label class="rm-switch">
                            <input type="checkbox" id="recurringCheck" aria-label="Recordatorio recurrente">
                            <span class="rm-switch-track"></span>
                        </label>
                    </div>
                </div>
                <div id="recurrenceDiv" style="display:none;">
                    <label class="rm-form-label" for="rem-recurrence">Intervalo</label>
                    <select id="rem-recurrence" class="form-control">
                        <option value="weekly">Semanal</option>
                        <option value="monthly">Mensual</option>
                        <option value="yearly">Anual</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" id="btn-save-reminder" class="btn btn-primary">
                    <span id="btn-save-text">Guardar</span>
                    <span id="btn-save-spinner" class="spinner-border spinner-border-sm d-none"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- JAVASCRIPT                                   -->
<!-- ============================================ -->
<script src="<?= asset('assets/js/modules/reminders.js') ?>"></script>
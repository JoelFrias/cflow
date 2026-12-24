<?php
// modules/reminders.php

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

<style>
/* =============================================
   VARIABLES & BASE (mismo sistema que cards/categories)
   ============================================= */
:root {
    --rm-radius: 10px;
    --soft-border: 1px solid var(--cf-border);
    --muted: var(--cf-muted);
    --success-light: var(--cf-green-bg);
    --success-mid: #1D9E75;
    --danger-light: var(--cf-red-bg);
    --danger-mid: #e24b4a;
    --warn-light: var(--cf-amber-bg);
    --warn-mid: #BA7517;
    --info-light: var(--cf-blue-bg);
    --info-mid: var(--cf-blue-ink);
}

/* =============================================
   CONTENEDOR PRINCIPAL
   ============================================= */
.rm-body { padding: 0 0 20px; display: flex; flex-direction: column; gap: 8px; }

/* =============================================
   ITEM DE RECORDATORIO
   ============================================= */
.rm-item {
    background: var(--cf-surface);
    border: var(--soft-border);
    border-radius: var(--rm-radius);
    padding: 13px 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    position: relative;
    overflow: hidden;
    transition: box-shadow 0.15s;
}
.rm-item:hover { box-shadow: 0 2px 10px rgba(0,0,0,.05); }
.rm-item::before {
    content: '';
    position: absolute;
    left: 0; top: 0; bottom: 0;
    width: 3px;
}
.rm-active::before  { background: var(--info-mid); }
.rm-overdue::before { background: var(--danger-mid); }

.rm-item-left { display: flex; align-items: center; gap: 10px; flex: 1; min-width: 0; }

.rm-icon-wrap {
    width: 34px; height: 34px;
    border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 15px; flex-shrink: 0;
}
.rm-icon-active  { background: var(--info-light); }
.rm-icon-overdue { background: var(--danger-light); }

.rm-item-info { flex: 1; min-width: 0; }
.rm-item-title {
    font-size: 13px; font-weight: 600; color: var(--cf-ink);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    margin-bottom: 3px;
}
.rm-item-meta {
    display: flex; align-items: center; gap: 6px; flex-wrap: wrap;
    font-size: 11px; color: var(--muted);
}
.rm-item-desc {
    font-size: 11px; color: var(--cf-faint); margin-top: 2px;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}

.rm-pill {
    font-size: 10px; font-weight: 600;
    padding: 1px 7px; border-radius: 20px;
    display: inline-flex; align-items: center;
}
.rm-pill-overdue   { background: var(--danger-light); color: var(--danger-mid); }
.rm-pill-recurring { background: var(--cf-purple-bg); color: var(--cf-purple-ink); }

/* =============================================
   ACCIONES DEL ITEM
   ============================================= */
.rm-item-actions { display: flex; gap: 5px; flex-shrink: 0; }

.rm-btn-complete {
    height: 28px; padding: 0 10px;
    border-radius: 8px;
    border: 1px solid var(--cf-green-bd);
    background: var(--success-light);
    color: var(--success-mid);
    font-size: 11px; font-weight: 500;
    cursor: pointer; white-space: nowrap;
    display: flex; align-items: center; gap: 4px;
    transition: background 0.12s;
}
.rm-btn-complete:hover { background: var(--cf-green-bg); }

.rm-btn-del {
    width: 28px; height: 28px;
    border-radius: 8px;
    border: var(--soft-border);
    background: var(--cf-surface-2);
    color: var(--cf-faint); font-size: 11px;
    cursor: pointer;
    display: flex; align-items: center; justify-content: center;
    transition: all 0.12s;
}
.rm-btn-del:hover { background: var(--danger-light); color: var(--danger-mid); border-color: var(--cf-red-bd); }

/* =============================================
   EMPTY STATE
   ============================================= */
.rm-empty {
    background: var(--cf-surface);
    border: var(--soft-border);
    border-radius: var(--rm-radius);
    text-align: center;
    padding: 40px 16px;
    color: var(--muted);
}
.rm-empty i { font-size: 2rem; display: block; margin-bottom: 10px; opacity: 0.2; }
.rm-empty p { font-size: 13px; margin-bottom: 14px; }

/* =============================================
   HISTORIAL DE COMPLETADOS
   ============================================= */
.rm-history-panel {
    background: var(--cf-surface);
    border: var(--soft-border);
    border-radius: var(--rm-radius);
    overflow: hidden;
    margin: 0 0 24px;
}
.rm-history-header {
    display: flex; align-items: center; justify-content: space-between;
    padding: 11px 14px;
    border-bottom: var(--soft-border);
}
.rm-history-title {
    font-size: 11px; font-weight: 600; color: var(--muted);
    text-transform: uppercase; letter-spacing: 0.05em;
}
.rm-hist-item {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 14px;
    border-bottom: 1px solid var(--cf-surface-2);
}
.rm-hist-item:last-child { border-bottom: none; }
.rm-hist-dot {
    width: 26px; height: 26px; border-radius: 8px;
    background: var(--success-light); color: var(--success-mid);
    display: flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 700; flex-shrink: 0;
}
.rm-hist-info { flex: 1; min-width: 0; }
.rm-hist-title {
    font-size: 12px; font-weight: 500; color: var(--cf-ink-2);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.rm-hist-date { font-size: 10px; color: var(--muted); margin-top: 1px; }
.rm-hist-desc {
    font-size: 11px; color: var(--cf-faint);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    max-width: 180px; flex-shrink: 0;
}

/* =============================================
   MODAL
   ============================================= */
.rm-form-label {
    display: block;
    font-size: 11px !important; font-weight: 600 !important;
    color: var(--muted) !important;
    text-transform: uppercase; letter-spacing: 0.04em;
    margin-bottom: 5px !important;
}
.rm-toggle-row {
    display: flex; align-items: center; justify-content: space-between;
    background: var(--cf-surface-2); border: var(--soft-border);
    border-radius: 8px; padding: 12px 14px;
}
.rm-switch { position: relative; width: 40px; height: 22px; flex-shrink: 0; }
.rm-switch input { opacity: 0; width: 0; height: 0; }
.rm-switch-track {
    position: absolute; inset: 0;
    background: var(--cf-border-2); border-radius: 99px; cursor: pointer;
    transition: background 0.2s;
}
.rm-switch-track::before {
    content: ''; position: absolute;
    width: 16px; height: 16px; left: 3px; top: 3px;
    background: var(--cf-surface); border-radius: 50%;
    transition: transform 0.2s; box-shadow: 0 1px 3px rgba(0,0,0,.2);
}
.rm-switch input:checked + .rm-switch-track { background: var(--cf-btn-dark); }
.rm-switch input:checked + .rm-switch-track::before { transform: translateX(18px); }

/* =============================================
   ANIMACIÓN AL ELIMINAR
   ============================================= */
.rm-item.removing {
    opacity: 0; transform: translateX(20px);
    transition: opacity 0.22s, transform 0.22s;
}

/* =============================================
   SKELETON
   ============================================= */
.rm-skeleton {
    background: var(--cf-surface); border: var(--soft-border);
    border-radius: var(--rm-radius); padding: 13px 14px;
    display: flex; gap: 10px; align-items: center;
}
.rm-sk-icon { width: 34px; height: 34px; border-radius: 10px; background: var(--cf-border); flex-shrink: 0; animation: rmPulse 1.4s infinite; }
.rm-sk-lines { flex: 1; }
.rm-sk-line { height: 10px; background: var(--cf-border); border-radius: 5px; margin-bottom: 6px; animation: rmPulse 1.4s infinite; }
.rm-sk-line:last-child { width: 55%; margin-bottom: 0; }
@keyframes rmPulse { 0%,100%{opacity:1} 50%{opacity:.5} }
</style>

<!-- ============================================ -->
<!-- PAGE HEADER                                 -->
<!-- ============================================ -->
<div class="cf-bar">
    <div>
        <div class="cf-bar-label">Recordatorios</div>
        <div class="cf-bar-stats">
            <div class="cf-stat"><small>Activos</small><b id="sum-active"><?= $total ?></b></div>
            <div class="cf-stat"><small>Vencidos</small><b class="<?= $overdue > 0 ? "is-danger" : "is-ok" ?>" id="sum-overdue"><?= $overdue ?></b></div>
            <div class="cf-stat"><small>Al día</small><b class="is-ok" id="sum-ok"><?= $total - $overdue ?></b></div>
        </div>
    </div>
    <button class="cf-bar-btn" data-bs-toggle="modal" data-bs-target="#reminderModal"><i class="fas fa-plus"></i> Nuevo</button>
</div>

<!-- ============================================ -->
<!-- LISTA DE RECORDATORIOS ACTIVOS              -->
<!-- ============================================ -->
<div class="cf-section-label">Pendientes</div>

<div class="rm-body" id="rm-active-body">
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
    <div id="history-body">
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
    <div id="history-body"></div>
</div>
<?php endif; ?>

<!-- ============================================ -->
<!-- MODAL: NUEVO RECORDATORIO                   -->
<!-- ============================================ -->
<div class="modal fade" id="reminderModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content cf-modal">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-bell"></i> Nuevo Recordatorio</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="rm-form-label">Título</label>
                    <input type="text" id="rem-title" class="form-control"
                           placeholder="Ej: Pago de tarjeta, Renovar seguro…">
                </div>
                <div class="mb-3">
                    <label class="rm-form-label">Descripción <span style="font-weight:400;color:var(--cf-faint);">(opcional)</span></label>
                    <textarea id="rem-description" class="form-control" rows="2"
                              placeholder="Detalles adicionales…"></textarea>
                </div>
                <div class="mb-3">
                    <label class="rm-form-label">Fecha</label>
                    <input type="date" id="rem-date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="mb-3">
                    <div class="rm-toggle-row">
                        <div>
                            <div style="font-size:13px;font-weight:500;color:var(--cf-ink-2);">Recordatorio recurrente</div>
                            <div style="font-size:11px;color:var(--cf-faint);">Se repetirá automáticamente</div>
                        </div>
                        <label class="rm-switch">
                            <input type="checkbox" id="recurringCheck">
                            <span class="rm-switch-track"></span>
                        </label>
                    </div>
                </div>
                <div id="recurrenceDiv" style="display:none;">
                    <label class="rm-form-label">Intervalo</label>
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
<script src="assets/js/modules/reminders.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/reminders.js') ?>"></script>
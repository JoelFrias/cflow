<!-- modules/goals.php -->

<!-- ============================================ -->
<!-- MÓDULO DE METAS — DISEÑO LIMPIO              -->
<!-- ============================================ -->
<div id="goals-module">

    <!-- ── Barra superior ── -->
    <div class="gl-top-bar">
        <div>
            <div class="gl-top-label">Metas de Ahorro</div>
            <div class="gl-top-sub" id="gl-summary-text">—</div>
        </div>
        <button class="gl-btn-new" data-bs-toggle="modal" data-bs-target="#createGoalModal">
            <span style="font-size:16px;line-height:1">+</span> Nueva Meta
        </button>
    </div>

    <!-- ── Grid de metas ── -->
    <div id="goals-list">
        <div class="gl-loading">
            <div class="spinner-border spinner-border-sm text-secondary" role="status"></div>
            <span>Cargando metas…</span>
        </div>
    </div>

</div>

<!-- ============================================ -->
<!-- MODAL: CREAR META                            -->
<!-- ============================================ -->
<div class="modal fade" id="createGoalModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content gl-modal-content">
            <div class="modal-header gl-modal-header">
                <h5 class="modal-title" style="font-size:16px;font-weight:500">Nueva Meta de Ahorro</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <div class="mb-3">
                    <label class="gl-form-label">Nombre</label>
                    <input type="text" id="goal-name" class="form-control gl-form-control"
                           placeholder="Ej: Vacaciones, Laptop nueva, Fondo de emergencia">
                </div>
                <div class="mb-3">
                    <label class="gl-form-label">Monto objetivo (RD$)</label>
                    <input type="number" step="0.01" id="goal-target" class="form-control gl-form-control" placeholder="0.00">
                </div>
                <div class="mb-1">
                    <label class="gl-form-label">Fecha límite</label>
                    <input type="date" id="goal-deadline" class="form-control gl-form-control">
                </div>
                <div class="gl-info-note" style="margin-top:14px">
                    Puedes agregar abonos desde el botón <strong>Abonar</strong> en cada tarjeta.
                </div>
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="gl-btn-save" id="btn-add-goal">
                    <span id="btn-goal-text">Crear Meta</span>
                    <span id="btn-goal-spinner" class="spinner-border spinner-border-sm d-none" role="status"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: AGREGAR ABONO                         -->
<!-- ============================================ -->
<div class="modal fade" id="addContributionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content gl-modal-content">
            <div class="modal-header gl-modal-header">
                <div>
                    <h5 class="modal-title" style="font-size:16px;font-weight:500">Abonar a meta</h5>
                    <div style="font-size:12px;color:var(--cf-faint);margin-top:2px" id="contribution-goal-name">—</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <input type="hidden" id="contribution-goal-id">
                <div class="mb-3">
                    <label class="gl-form-label">Monto (RD$)</label>
                    <input type="number" step="0.01" id="contribution-amount" class="form-control gl-form-control" placeholder="0.00">
                </div>
                <div class="mb-3">
                    <label class="gl-form-label">Descontar de la cuenta <span style="font-weight:400;color:var(--cf-faint)">(opcional)</span></label>
                    <select id="contribution-account" class="form-control gl-form-control">
                        <option value="">No descontar (solo registrar el ahorro)</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="gl-form-label">Fecha</label>
                    <input type="date" id="contribution-date" class="form-control gl-form-control">
                </div>
                <div class="mb-1">
                    <label class="gl-form-label">Notas <span style="font-weight:400;color:var(--cf-faint)">(opcional)</span></label>
                    <textarea id="contribution-notes" class="form-control gl-form-control" rows="2"
                              placeholder="Ej: Ahorro del mes, Bono extra…"></textarea>
                </div>
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="gl-btn-save gl-btn-save-green" id="btn-add-contribution">
                    <span id="btn-contribution-text">Registrar Abono</span>
                    <span id="btn-contribution-spinner" class="spinner-border spinner-border-sm d-none" role="status"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: HISTORIAL DE ABONOS                   -->
<!-- ============================================ -->
<div class="modal fade" id="historyModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content gl-modal-content">
            <div class="modal-header gl-modal-header">
                <div>
                    <h5 class="modal-title" style="font-size:16px;font-weight:500" id="history-goal-name">Historial</h5>
                    <div style="font-size:12px;color:var(--cf-faint);margin-top:2px">Abonos registrados</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">

                <!-- Resumen del historial -->
                <div id="history-summary" style="display:none;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-bottom:18px">
                    <div class="gl-sum-card">
                        <div class="gl-sum-label">Total ahorrado</div>
                        <div class="gl-sum-val" style="color:#1D9E75" id="hist-total">—</div>
                    </div>
                    <div class="gl-sum-card">
                        <div class="gl-sum-label">Abonos</div>
                        <div class="gl-sum-val" style="color:var(--cf-ink-2)" id="hist-count">—</div>
                    </div>
                    <div class="gl-sum-card">
                        <div class="gl-sum-label">Promedio</div>
                        <div class="gl-sum-val" style="color:#3b82f6" id="hist-avg">—</div>
                    </div>
                </div>

                <!-- Hint móvil -->
                <div class="gl-swipe-hint" id="histSwipeHint" style="display:none">
                    Desliza cada fila → para ver notas
                </div>

                <div id="history-content">
                    <div class="gl-loading">
                        <div class="spinner-border spinner-border-sm text-secondary" role="status"></div>
                        <span>Cargando historial…</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- ESTILOS                                      -->
<!-- ============================================ -->
<style>
#goals-module {
    --gl-radius: 10px;
    --gl-border: var(--cf-border);
    --gl-inc: #1D9E75;
    --gl-exp: #D85A30;
    --gl-blue: #3b82f6;
    --gl-inc-bg: var(--cf-green-bg);
    --gl-inc-text: var(--cf-green-ink);
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;
}

/* ── Barra superior ── */
.gl-top-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: var(--cf-surface);
    border: 1px solid var(--gl-border);
    border-radius: var(--gl-radius);
    padding: 16px 20px;
    margin-bottom: 16px;
}
.gl-top-label {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--cf-faint);
    margin-bottom: 4px;
}
.gl-top-sub {
    font-size: 14px;
    font-weight: 500;
    color: var(--cf-ink-2);
}
.gl-btn-new {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 8px 18px;
    background: var(--cf-btn-dark);
    color: #fff;
    border: none;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    white-space: nowrap;
    transition: background .15s;
}
.gl-btn-new:hover { background: var(--cf-btn-dark-h); }

/* ── Loading / empty ── */
.gl-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 48px 0;
    color: var(--cf-faint);
    font-size: 14px;
}
.gl-empty {
    text-align: center;
    padding: 56px 20px;
    color: var(--cf-faint);
}
.gl-empty-icon { font-size: 36px; margin-bottom: 10px; opacity: .35; }
.gl-empty p { font-size: 14px; margin-bottom: 14px; }

/* ── Grid de metas ── */
.gl-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 10px;
}

/* ── Tarjeta de meta ── */
.gl-card {
    background: var(--cf-surface);
    border: 1px solid var(--gl-border);
    border-radius: var(--gl-radius);
    padding: 18px;
    transition: box-shadow .15s, border-color .15s;
    position: relative;
    overflow: hidden;
}
.gl-card:hover {
    border-color: var(--cf-border-2);
    box-shadow: 0 2px 14px rgba(0,0,0,.06);
}
.gl-card.completed {
    border-color: var(--cf-green-bd);
    background: linear-gradient(135deg, var(--cf-surface), var(--cf-green-bg));
}

/* Acento lateral de color */
.gl-card::before {
    content: '';
    position: absolute;
    left: 0; top: 0; bottom: 0;
    width: 4px;
    background: var(--gl-blue);
    border-radius: var(--gl-radius) 0 0 var(--gl-radius);
}
.gl-card.completed::before { background: var(--gl-inc); }
.gl-card.overdue::before   { background: var(--gl-exp); }

/* ── Header de tarjeta ── */
.gl-card-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 12px;
}
.gl-card-info { flex: 1; min-width: 0; }
.gl-card-name {
    font-size: 15px;
    font-weight: 600;
    color: var(--cf-ink);
    margin-bottom: 3px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.gl-card-deadline {
    font-size: 11px;
    color: var(--cf-faint);
    display: flex;
    align-items: center;
    gap: 4px;
}
.gl-pill {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: .03em;
}
.pill-done    { background: var(--gl-inc-bg); color: var(--gl-inc-text); }
.pill-overdue { background: var(--cf-red-bg); color: var(--cf-red-ink); }
.pill-active  { background: var(--cf-blue-bg); color: var(--cf-blue-ink); }

.gl-card-actions {
    display: flex;
    gap: 4px;
    flex-shrink: 0;
}
.gl-action-btn {
    height: 30px;
    padding: 0 10px;
    border-radius: 8px;
    border: 1px solid var(--gl-border);
    background: var(--cf-surface-2);
    color: var(--cf-muted);
    font-size: 11px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 4px;
    cursor: pointer;
    white-space: nowrap;
    transition: all .12s;
}
.gl-action-btn:hover { background: var(--cf-surface-3); color: var(--cf-ink-2); border-color: var(--cf-border-2); }
.gl-action-btn.del:hover { background: var(--cf-red-bg); color: #dc2626; border-color: var(--cf-red-bd); }
.gl-action-btn.abonar { background: var(--cf-green-bg); color: var(--gl-inc-text); border-color: var(--cf-green-bd); }
.gl-action-btn.abonar:hover { background: var(--cf-green-bg); }

/* ── Barra de progreso ── */
.gl-progress-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 5px;
}
.gl-progress-pct {
    font-size: 12px;
    font-weight: 700;
    color: var(--cf-ink-2);
}
.gl-progress-track {
    height: 8px;
    background: var(--cf-surface-3);
    border-radius: 99px;
    overflow: hidden;
    margin-bottom: 14px;
}
.gl-progress-fill {
    height: 100%;
    border-radius: 99px;
    background: var(--gl-blue);
    transition: width .6s cubic-bezier(.4,0,.2,1);
}
.gl-progress-fill.done { background: var(--gl-inc); }
.gl-progress-fill.overdue { background: var(--gl-exp); }

/* ── Stats de la tarjeta ── */
.gl-stats {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 8px;
    margin-bottom: 12px;
}
.gl-stat {
    text-align: center;
    background: var(--cf-surface-2);
    border-radius: 8px;
    padding: 8px 4px;
}
.gl-stat-label {
    font-size: 9px;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--cf-faint);
    margin-bottom: 3px;
}
.gl-stat-val {
    font-size: 13px;
    font-weight: 700;
    color: var(--cf-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.gl-stat-val.green { color: var(--gl-inc); }
.gl-stat-val.amber { color: #d97706; }
.gl-stat-val.red   { color: var(--gl-exp); }

/* ── Nota mensual ── */
.gl-monthly-note {
    background: var(--cf-blue-bg);
    border: 1px solid var(--cf-blue-bd);
    border-radius: 8px;
    padding: 8px 12px;
    font-size: 11px;
    color: var(--cf-blue-ink);
    line-height: 1.5;
}

/* ── Modal ── */
.gl-modal-content {
    border: none;
    border-radius: 14px;
    box-shadow: 0 20px 60px rgba(0,0,0,.12);
}
.gl-modal-header {
    padding: 18px 24px 12px;
    border-bottom: 1px solid var(--cf-surface-3);
}
.gl-form-label {
    display: block;
    font-size: 11px !important;
    font-weight: 600 !important;
    color: var(--cf-faint) !important;
    text-transform: uppercase;
    letter-spacing: .04em;
    margin-bottom: 5px !important;
}
.gl-form-control {
    font-size: 14px !important;
    padding: 8px 12px !important;
    border: 1px solid var(--cf-border) !important;
    border-radius: 8px !important;
    background: var(--cf-surface-2) !important;
    color: var(--cf-ink-2);
    width: 100%;
    outline: none;
    transition: border-color .15s, background .15s;
}
.gl-form-control:focus {
    border-color: var(--cf-blue-bd) !important;
    background: var(--cf-surface) !important;
    box-shadow: 0 0 0 3px rgba(165,180,252,.15) !important;
}
.gl-info-note {
    background: var(--cf-blue-bg);
    border: 1px solid var(--cf-blue-bd);
    border-radius: 8px;
    padding: 10px 14px;
    font-size: 12px;
    color: var(--cf-blue-ink);
}
.gl-btn-save {
    padding: 8px 22px;
    background: var(--cf-btn-dark);
    color: #fff;
    border: none;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: background .15s;
}
.gl-btn-save:hover { background: var(--cf-btn-dark-h); }
.gl-btn-save-green { background: var(--cf-green-ink); }
.gl-btn-save-green:hover { background: var(--cf-green-ink); }

/* ── Resumen historial ── */
.gl-sum-card {
    background: var(--cf-surface-2);
    border: 1px solid var(--gl-border);
    border-radius: var(--gl-radius);
    padding: 12px 14px;
}
.gl-sum-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--cf-faint);
    margin-bottom: 4px;
}
.gl-sum-val { font-size: 16px; font-weight: 700; }

/* ── Historial: hint móvil ── */
.gl-swipe-hint {
    text-align: center;
    font-size: 11px;
    color: var(--cf-faint);
    margin-bottom: 8px;
    letter-spacing: .02em;
}

/* ── Historial: lista móvil deslizable ── */
.gl-hist-list { display: flex; flex-direction: column; gap: 2px; }
.gl-hist-item {
    border-radius: 8px;
    background: var(--cf-surface);
    border: 1px solid var(--gl-border);
    overflow: hidden;
}
.gl-hist-scroll {
    display: flex;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    scrollbar-width: none;
    -ms-overflow-style: none;
}
.gl-hist-scroll::-webkit-scrollbar { display: none; }
.gl-hist-panel {
    flex: 0 0 100%;
    scroll-snap-align: start;
    padding: 11px 14px;
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 58px;
}
.gl-hist-panel-extra {
    flex: 0 0 100%;
    scroll-snap-align: start;
    padding: 11px 14px;
    display: flex;
    align-items: center;
    gap: 10px;
    background: var(--cf-surface-2);
}
.gl-hist-dot {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: var(--gl-inc-bg);
    color: var(--gl-inc-text);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: 700;
    flex-shrink: 0;
}
.gl-hist-main { flex: 1; min-width: 0; }
.gl-hist-date { font-size: 13px; font-weight: 500; color: var(--cf-ink); }
.gl-hist-sub  { font-size: 11px; color: var(--cf-faint); margin-top: 2px; }
.gl-hist-amt  { font-size: 15px; font-weight: 700; color: var(--gl-inc); flex-shrink: 0; }
.gl-hist-extra-col { flex: 1; min-width: 0; }
.gl-ex-label {
    font-size: 9px; color: var(--cf-faint); text-transform: uppercase;
    letter-spacing: .05em; margin-bottom: 2px;
}
.gl-ex-val { font-size: 12px; color: var(--cf-ink-2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.gl-ex-divider { width: 1px; height: 28px; background: var(--gl-border); flex-shrink: 0; }
.gl-hist-dots {
    display: flex; align-items: center; justify-content: center;
    gap: 4px; padding: 4px 0 3px;
}
.gl-dot-ind { width: 5px; height: 5px; border-radius: 50%; background: var(--cf-border-2); transition: background .2s; }
.gl-dot-ind.active { background: var(--cf-muted); }

/* ── Historial: tabla desktop ── */
.gl-hist-table-wrap { overflow-x: auto; display: none; }
.gl-hist-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.gl-hist-table thead tr { border-bottom: 2px solid var(--cf-surface-3); }
.gl-hist-table thead th {
    padding: 9px 12px; text-align: left;
    font-size: 10px; font-weight: 600; color: var(--cf-faint);
    text-transform: uppercase; letter-spacing: .05em;
}
.gl-hist-table tbody tr { border-bottom: 1px solid var(--cf-surface-2); transition: background .1s; }
.gl-hist-table tbody tr:last-child { border-bottom: none; }
.gl-hist-table tbody tr:hover { background: var(--cf-surface-2); }
.gl-hist-table td { padding: 10px 12px; color: var(--cf-ink-2); vertical-align: middle; }
.gl-hist-table tfoot tr { border-top: 2px solid var(--cf-surface-3); }
.gl-hist-table tfoot td { padding: 10px 12px; font-weight: 700; font-size: 13px; }

/* ── Paginación ── */
.gl-pagination {
    display: flex; align-items: center; justify-content: center;
    gap: 4px; flex-wrap: wrap; margin-top: 12px;
}
.gl-pag-btn {
    width: 32px; height: 32px; border-radius: 8px;
    border: 1px solid var(--gl-border); background: var(--cf-surface);
    color: var(--cf-muted); font-size: 13px;
    display: flex; align-items: center; justify-content: center;
    cursor: pointer; transition: all .1s; text-decoration: none;
}
.gl-pag-btn:hover { background: var(--cf-surface-3); color: var(--cf-ink); }
.gl-pag-btn.active { background: var(--cf-btn-dark); color: #fff; border-color: var(--cf-ink-2); }
.gl-pag-btn.disabled { opacity: .4; pointer-events: none; }

/* ── Responsive ── */
@media (min-width: 768px) {
    .gl-hist-list { display: none !important; }
    .gl-hist-table-wrap { display: block !important; }
    .gl-swipe-hint { display: none !important; }
    #history-summary { grid-template-columns: 1fr 1fr 1fr !important; }
}
@media (max-width: 479px) {
    .gl-stats { grid-template-columns: 1fr 1fr; }
    .gl-card-actions { flex-wrap: wrap; }
}
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT                                   -->
<!-- ============================================ -->
<script src="assets/js/modules/goals.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/goals.js') ?>"></script>
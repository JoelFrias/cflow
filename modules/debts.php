<?php
// modules/debts.php
$ajax_url = 'ajax/debts.php';
?>

<!-- ============================================ -->
<!-- MÓDULO DE DEUDAS — DISEÑO LIMPIO             -->
<!-- ============================================ -->
<div id="debts-module">

    <!-- ── Barra superior ── -->
    <div class="cf-bar">
        <div>
            <div class="cf-bar-label">Mis Deudas</div>
            <div class="db-top-sub" id="db-summary-text">—</div>
        </div>
        <button class="cf-bar-btn" data-bs-toggle="modal" data-bs-target="#debtModal">
            <i class="fas fa-plus"></i> Registrar Deuda
        </button>
    </div>

    <div class="cf-section-label">Mis deudas</div>

    <!-- ── Lista de deudas ── -->
    <div id="debts-list-container">
        <div class="cf-loading"><div class="spinner-border spinner-border-sm text-secondary" role="status"></div>Cargando deudas…</div>
    </div>

</div>

<!-- ============================================ -->
<!-- MODAL: REGISTRAR DEUDA                       -->
<!-- ============================================ -->
<div class="modal fade" id="debtModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content db-modal-content">
            <div class="modal-header db-modal-header">
                <h5 class="modal-title" style="font-size:16px;font-weight:500">Registrar Nueva Deuda</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <div class="mb-3">
                    <label class="db-form-label">Acreedor</label>
                    <input type="text" id="debt-creditor" class="form-control db-form-control"
                           placeholder="Ej: Banco Popular, Préstamo personal">
                </div>
                <div class="mb-3">
                    <label class="db-form-label">Monto Total (RD$)</label>
                    <input type="number" step="0.01" id="debt-total" class="form-control db-form-control" placeholder="0.00">
                </div>
                <div class="mb-3">
                    <label class="db-form-label">Tasa de interés anual (%) <span style="font-weight:400;color:var(--cf-faint)">opcional</span></label>
                    <input type="number" step="0.01" id="debt-interest" class="form-control db-form-control" placeholder="0">
                </div>
                <div class="mb-1">
                    <label class="db-form-label">Fecha de Vencimiento</label>
                    <input type="date" id="debt-due-date" class="form-control db-form-control">
                </div>
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="db-btn-save" onclick="DebtModule.addDebt()">
                    Registrar Deuda
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: HISTORIAL DE PAGOS                    -->
<!-- ============================================ -->
<div class="modal fade" id="paymentHistoryModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content db-modal-content">
            <div class="modal-header db-modal-header">
                <div>
                    <h5 class="modal-title" style="font-size:16px;font-weight:500" id="history-creditor-name">Historial</h5>
                    <div style="font-size:12px;color:var(--cf-faint);margin-top:2px">Pagos registrados</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">

                <!-- Resumen rápido -->
                <div id="history-summary-bar" style="display:none;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-bottom:18px">
                    <div class="db-sum-card">
                        <div class="db-sum-label">Total pagado</div>
                        <div class="db-sum-val" style="color:#1D9E75" id="hist-total-paid">—</div>
                    </div>
                    <div class="db-sum-card">
                        <div class="db-sum-label">Pagos</div>
                        <div class="db-sum-val" style="color:var(--cf-ink-2)" id="hist-count">—</div>
                    </div>
                    <div class="db-sum-card">
                        <div class="db-sum-label">Promedio</div>
                        <div class="db-sum-val" style="color:#3b82f6" id="hist-avg">—</div>
                    </div>
                </div>

                <!-- Filtros -->
                <div class="db-hist-filters">
                    <div>
                        <label class="db-form-label">Desde</label>
                        <input type="date" id="history-date-from" class="db-form-control">
                    </div>
                    <div>
                        <label class="db-form-label">Hasta</label>
                        <input type="date" id="history-date-to" class="db-form-control">
                    </div>
                    <div style="display:flex;align-items:flex-end;gap:8px">
                        <button class="db-btn-apply-hist" onclick="DebtModule.applyHistoryFilter()">Filtrar</button>
                        <button class="db-btn-clear-hist" onclick="DebtModule.clearHistoryFilter()">Limpiar</button>
                    </div>
                </div>

                <!-- Hint móvil -->
                <div class="db-swipe-hint" id="dbHistHint" style="display:none">
                    Desliza cada fila → para revertir pago
                </div>

                <!-- Contenido del historial -->
                <div id="history-table-container">
                    <div class="db-loading">
                        <div class="spinner-border spinner-border-sm text-secondary" role="status"></div>
                        <span>Cargando historial…</span>
                    </div>
                </div>

                <div id="history-total-footer" style="font-size:11px;color:var(--cf-faint);text-align:right;margin-top:8px"></div>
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
#debts-module {
    --db-radius: 10px;
    --db-border: var(--cf-border);
    --db-inc: #1D9E75;
    --db-exp: #D85A30;
    --db-blue: #3b82f6;
    --db-inc-bg: var(--cf-green-bg);
    --db-inc-text: var(--cf-green-ink);
    --db-exp-bg: var(--cf-red-bg);
    --db-exp-text: var(--cf-red-ink);
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;
}

/* ── Barra superior ── */
.db-top-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: var(--cf-surface);
    border: 1px solid var(--db-border);
    border-radius: var(--db-radius);
    padding: 16px 20px;
    margin-bottom: 16px;
}
.db-top-label {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--cf-faint);
    margin-bottom: 4px;
}
.db-top-sub { font-size: 14px; font-weight: 500; color: var(--cf-ink-2); }
.db-btn-new {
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
.db-btn-new:hover { background: var(--cf-btn-dark-h); }

/* ── Loading / empty ── */
.db-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 48px 0;
    color: var(--cf-faint);
    font-size: 14px;
}
.db-empty {
    text-align: center;
    padding: 56px 20px;
    color: var(--cf-faint);
}
.db-empty-icon { font-size: 36px; margin-bottom: 10px; opacity: .35; }
.db-empty p { font-size: 14px; margin-bottom: 14px; }

/* ── Grid de deudas ── */
.db-grid {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

/* ── Tarjeta de deuda ── */
.db-card {
    background: var(--cf-surface);
    border: 1px solid var(--db-border);
    border-radius: var(--db-radius);
    padding: 18px;
    transition: box-shadow .15s, border-color .15s;
    position: relative;
    overflow: hidden;
}
.db-card:hover {
    border-color: var(--cf-border-2);
    box-shadow: 0 2px 14px rgba(0,0,0,.05);
}
.db-card::before {
    content: '';
    position: absolute;
    left: 0; top: 0; bottom: 0;
    width: 4px;
    background: var(--db-exp);
    border-radius: var(--db-radius) 0 0 var(--db-radius);
}
.db-card.paid::before   { background: var(--db-inc); }
.db-card.overdue::before { background: #7c3aed; }

/* ── Header de tarjeta ── */
/* Escritorio: nombre + fecha a la izquierda, botones a la derecha.
   Móvil: nombre → botones → fecha, cada uno a todo el ancho (ver @media abajo). */
.db-card-top {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-areas: "name actions" "meta actions";
    column-gap: 10px;
    row-gap: 3px;
    align-items: start;
    margin-bottom: 14px;
}
.db-card-name {
    grid-area: name;
    font-size: 15px;
    font-weight: 600;
    color: var(--cf-ink);
    min-width: 0;
    white-space: normal;          /* el nombre nunca se corta: si es largo, baja de línea */
    overflow-wrap: anywhere;
}
.db-card-meta {
    grid-area: meta;
    font-size: 11px;
    color: var(--cf-faint);
    display: flex;
    align-items: center;
    gap: 4px 8px;
    flex-wrap: wrap;
}
.db-card-meta > span { white-space: nowrap; }
.db-pill {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
}
.pill-paid    { background: var(--db-inc-bg); color: var(--db-inc-text); }
.pill-overdue { background: var(--cf-purple-bg); color: var(--cf-purple-ink); }
.pill-pending { background: var(--cf-amber-bg); color: var(--cf-amber-ink); }

.db-card-actions {
    grid-area: actions;
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
    justify-content: flex-end;
}
.db-action-btn {
    height: 30px;
    padding: 0 10px;
    border-radius: 8px;
    border: 1px solid var(--db-border);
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
.db-action-btn:hover { background: var(--cf-surface-3); color: var(--cf-ink-2); border-color: var(--cf-border-2); }
.db-action-btn.pay    { background: var(--cf-green-bg); color: var(--db-inc-text); border-color: var(--cf-green-bd); }
.db-action-btn.pay:hover { background: var(--cf-green-bg); }
.db-action-btn.del:hover { background: var(--cf-red-bg); color: #dc2626; border-color: var(--cf-red-bd); }

/* ── Barra de progreso ── */
.db-progress-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 5px;
}
.db-progress-pct { font-size: 12px; font-weight: 700; color: var(--cf-ink-2); }
.db-progress-track {
    height: 8px;
    background: var(--cf-surface-3);
    border-radius: 99px;
    overflow: hidden;
    margin-bottom: 14px;
}
.db-progress-fill {
    height: 100%;
    border-radius: 99px;
    background: var(--db-exp);
    transition: width .6s cubic-bezier(.4,0,.2,1);
}
.db-progress-fill.paid { background: var(--db-inc); }

/* ── Stats ── */
.db-stats {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 8px;
}
.db-stat {
    text-align: center;
    background: var(--cf-surface-2);
    border-radius: 8px;
    padding: 8px 4px;
}
.db-stat-label {
    font-size: 9px;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--cf-faint);
    margin-bottom: 3px;
}
.db-stat-val {
    font-size: 13px;
    font-weight: 700;
    color: var(--cf-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.db-stat-val.red   { color: var(--db-exp); }
.db-stat-val.green { color: var(--db-inc); }
.db-stat-val.blue  { color: var(--db-blue); }

/* ── Modal ── */
.db-modal-content {
    border: none;
    border-radius: 14px;
    box-shadow: 0 20px 60px rgba(0,0,0,.12);
}
.db-modal-header {
    padding: 18px 24px 12px;
    border-bottom: 1px solid var(--cf-surface-3);
}
.db-form-label {
    display: block;
    font-size: 11px !important;
    font-weight: 600 !important;
    color: var(--cf-faint) !important;
    text-transform: uppercase;
    letter-spacing: .04em;
    margin-bottom: 5px !important;
}
.db-form-control {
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
.db-form-control:focus {
    border-color: var(--cf-blue-bd) !important;
    background: var(--cf-surface) !important;
    box-shadow: 0 0 0 3px rgba(165,180,252,.15) !important;
}
.db-btn-save {
    padding: 8px 22px;
    background: var(--cf-btn-dark);
    color: #fff;
    border: none;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: background .15s;
}
.db-btn-save:hover { background: var(--cf-btn-dark-h); }

/* ── Resumen historial ── */
.db-sum-card {
    background: var(--cf-surface-2);
    border: 1px solid var(--db-border);
    border-radius: var(--db-radius);
    padding: 12px 14px;
}
.db-sum-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--cf-faint);
    margin-bottom: 4px;
}
.db-sum-val { font-size: 16px; font-weight: 700; }

/* ── Filtros historial ── */
.db-hist-filters {
    display: grid;
    grid-template-columns: 1fr 1fr auto;
    gap: 10px;
    margin-bottom: 14px;
    align-items: end;
}
@media (max-width: 575px) {
    .db-hist-filters { grid-template-columns: 1fr 1fr; }
    .db-hist-filters > div:last-child { grid-column: 1/-1; }
}
.db-btn-apply-hist {
    padding: 8px 16px;
    background: var(--cf-btn-dark);
    color: #fff;
    border: none;
    border-radius: 8px;
    font-size: 13px;
    cursor: pointer;
    height: 38px;
    transition: background .15s;
}
.db-btn-apply-hist:hover { background: var(--cf-btn-dark-h); }
.db-btn-clear-hist {
    padding: 8px 14px;
    background: var(--cf-surface-3);
    color: var(--cf-muted);
    border: 1px solid var(--db-border);
    border-radius: 8px;
    font-size: 13px;
    cursor: pointer;
    height: 38px;
    transition: background .15s;
}
.db-btn-clear-hist:hover { background: var(--cf-border); }

/* ── Hint móvil ── */
.db-swipe-hint {
    text-align: center;
    font-size: 11px;
    color: var(--cf-faint);
    margin-bottom: 8px;
}

/* ── Historial: lista móvil deslizable ── */
.db-hist-list { display: flex; flex-direction: column; gap: 2px; }
.db-hist-item {
    border-radius: 8px;
    background: var(--cf-surface);
    border: 1px solid var(--db-border);
    overflow: hidden;
}
.db-hist-scroll {
    display: flex;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    scrollbar-width: none;
    -ms-overflow-style: none;
}
.db-hist-scroll::-webkit-scrollbar { display: none; }
.db-hist-panel {
    flex: 0 0 100%;
    scroll-snap-align: start;
    padding: 11px 14px;
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 58px;
}
.db-hist-panel-extra {
    flex: 0 0 100%;
    scroll-snap-align: start;
    padding: 11px 14px;
    display: flex;
    align-items: center;
    gap: 10px;
    background: var(--cf-surface-2);
}
.db-hist-dot {
    width: 34px; height: 34px;
    border-radius: 50%;
    background: var(--cf-green-bg);
    color: var(--db-inc-text);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: 700;
    flex-shrink: 0;
}
.db-hist-main { flex: 1; min-width: 0; }
.db-hist-date { font-size: 13px; font-weight: 500; color: var(--cf-ink); }
.db-hist-sub  { font-size: 11px; color: var(--cf-faint); margin-top: 2px; }
.db-hist-amt  { font-size: 14px; font-weight: 700; color: var(--db-inc); flex-shrink: 0; }
.db-hist-extra-col { flex: 1; min-width: 0; }
.db-ex-label {
    font-size: 9px; color: var(--cf-faint); text-transform: uppercase;
    letter-spacing: .05em; margin-bottom: 2px;
}
.db-ex-val { font-size: 12px; color: var(--cf-ink-2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.db-ex-divider { width: 1px; height: 28px; background: var(--db-border); flex-shrink: 0; }
.db-btn-revert {
    height: 30px; padding: 0 10px;
    border-radius: 8px;
    border: 1px solid var(--cf-red-bd);
    background: var(--cf-red-bg);
    color: #dc2626;
    font-size: 11px; font-weight: 500;
    display: flex; align-items: center; gap: 4px;
    cursor: pointer; white-space: nowrap;
    flex-shrink: 0;
    transition: background .12s;
}
.db-btn-revert:hover { background: var(--cf-red-bg); }
.db-hist-dots {
    display: flex; align-items: center; justify-content: center;
    gap: 4px; padding: 4px 0 3px;
}
.db-dot-ind { width: 5px; height: 5px; border-radius: 50%; background: var(--cf-border-2); transition: background .2s; }
.db-dot-ind.active { background: var(--cf-muted); }

/* ── Historial: tabla desktop ── */
.db-hist-table-wrap { overflow-x: auto; display: none; }
.db-hist-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.db-hist-table thead tr { border-bottom: 2px solid var(--cf-surface-3); }
.db-hist-table thead th {
    padding: 9px 12px; text-align: left;
    font-size: 10px; font-weight: 600; color: var(--cf-faint);
    text-transform: uppercase; letter-spacing: .05em;
}
.db-hist-table tbody tr { border-bottom: 1px solid var(--cf-surface-2); transition: background .1s; }
.db-hist-table tbody tr:last-child { border-bottom: none; }
.db-hist-table tbody tr:hover { background: var(--cf-surface-2); }
.db-hist-table td { padding: 10px 12px; color: var(--cf-ink-2); vertical-align: middle; }
.db-hist-table tfoot tr { border-top: 2px solid var(--cf-surface-3); }
.db-hist-table tfoot td { padding: 10px 12px; font-weight: 700; font-size: 13px; }
.db-tbl-revert {
    height: 28px; padding: 0 10px;
    border-radius: 6px;
    border: 1px solid var(--cf-red-bd);
    background: var(--cf-red-bg);
    color: #dc2626;
    font-size: 11px; font-weight: 500;
    cursor: pointer;
    transition: background .12s;
}
.db-tbl-revert:hover { background: var(--cf-red-bg); }

/* ── Paginación ── */
.db-pagination {
    display: flex; align-items: center; justify-content: center;
    gap: 4px; flex-wrap: wrap; margin-top: 12px;
}
.db-pag-btn {
    width: 32px; height: 32px; border-radius: 8px;
    border: 1px solid var(--db-border); background: var(--cf-surface);
    color: var(--cf-muted); font-size: 13px;
    display: flex; align-items: center; justify-content: center;
    cursor: pointer; transition: all .1s; text-decoration: none;
}
.db-pag-btn:hover { background: var(--cf-surface-3); color: var(--cf-ink); }
.db-pag-btn.active { background: var(--cf-btn-dark); color: #fff; border-color: var(--cf-ink-2); }
.db-pag-btn.disabled { opacity: .4; pointer-events: none; }

/* ── Responsive ── */
@media (min-width: 768px) {
    .db-hist-list { display: none !important; }
    .db-hist-table-wrap { display: block !important; }
    .db-swipe-hint { display: none !important; }
    #history-summary-bar { grid-template-columns: 1fr 1fr 1fr !important; }
}
@media (max-width: 479px) {
    .db-stats { grid-template-columns: 1fr 1fr; }
}
@media (max-width: 767px) {
    .db-card-top {
        grid-template-columns: minmax(0, 1fr);
        grid-template-areas: "name" "actions" "meta";
        row-gap: 10px;
    }
    .db-card-actions { justify-content: flex-start; gap: 6px; }
    .db-action-btn { height: 34px; }
}
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT                                   -->
<!-- ============================================ -->
<script src="assets/js/modules/debts.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/debts.js') ?>"></script>
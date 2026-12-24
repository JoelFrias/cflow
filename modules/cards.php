<?php
// modules/cards.php - Módulo para gestión de tarjetas de crédito y débito

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
?>
<style>
/* =============================================
   VARIABLES & BASE
   ============================================= */
:root {
    --card-radius: 10px;
    --soft-border: 1px solid var(--cf-border);
    --muted: var(--cf-muted);
    --danger-light: var(--cf-red-bg);
    --danger-mid: #e24b4a;
    --success-light: var(--cf-green-bg);
    --success-mid: #1D9E75;
    --warn-light: var(--cf-amber-bg);
    --warn-mid: #BA7517;
    --info-light: var(--cf-blue-bg);
    --info-mid: var(--cf-blue-ink);
    --credit-light: var(--cf-green-bg);
    --credit-mid: #0d9488;
    --credit-text: var(--cf-green-ink);

    /* History modal tokens */
    --h-inc:      #1D9E75;
    --h-exp:      #D85A30;
    --h-cre:      #0d9488;
    --h-inc-bg:   var(--cf-green-bg);
    --h-exp-bg:   var(--cf-red-bg);
    --h-cre-bg:   var(--cf-green-bg);
    --h-inc-text: var(--cf-green-ink);
    --h-exp-text: var(--cf-red-ink);
    --h-cre-text: var(--cf-green-ink);
    --h-border:   var(--cf-border);
    --h-radius:   10px;
}


/* =============================================
   SECTION LABEL
   ============================================= */


/* =============================================
   SHARED CARD INTERNALS
   ============================================= */
.card-header-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 8px;
}
.card-type-badge {
    font-size: 10px;
    font-weight: 600;
    padding: 2px 8px;
    border-radius: 20px;
    display: inline-block;
    letter-spacing: 0.03em;
}
.badge-credit { background: var(--danger-light); color: var(--danger-mid); }
.badge-debit  { background: var(--info-light);   color: var(--info-mid); }

.card-edit-btn {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    border: 1px solid var(--cf-border);
    background: var(--cf-surface-2);
    color: var(--cf-faint);
    font-size: 11px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.18s;
    flex-shrink: 0;
}
.card-edit-btn:hover {
    background: var(--info-light);
    border-color: var(--info-mid);
    color: var(--info-mid);
}

.card-name { font-size: 15px; font-weight: 600; margin-bottom: 12px; color: var(--cf-ink); }

.balances-row { display: flex; gap: 10px; margin-bottom: 12px; }
.balance-box {
    flex: 1;
    background: var(--cf-surface-2);
    border-radius: 10px;
    padding: 9px 11px;
}
.bal-label { font-size: 10px; color: var(--muted); margin-bottom: 2px; text-transform: uppercase; letter-spacing: 0.04em; }
.bal-amount { font-size: 15px; font-weight: 700; }
.bal-zero   { color: var(--cf-faint); }
.bal-debt   { color: var(--danger-mid); }

.mini-progress {
    height: 3px;
    background: var(--cf-border);
    border-radius: 2px;
    overflow: hidden;
    margin-top: 5px;
}
.mini-bar { height: 100%; border-radius: 2px; }
.bar-ok     { background: var(--success-mid); }
.bar-warn   { background: var(--warn-mid); }
.bar-danger { background: var(--danger-mid); }

.card-limit-hint { font-size: 10px; color: var(--muted); margin-top: 2px; }

.card-actions-row { display: flex; gap: 7px; margin-top: 2px; }
.card-action-btn {
    flex: 1;
    font-size: 12px;
    font-weight: 500;
    padding: 7px 4px;
    border-radius: 8px;
    border: 1px solid var(--cf-border);
    background: var(--cf-surface);
    color: var(--cf-ink);
    cursor: pointer;
    text-align: center;
    transition: background 0.15s;
    white-space: nowrap;
}
.card-action-btn:hover { background: var(--cf-surface-2); }
.card-action-btn.btn-expense { background: var(--info-light);   border-color: transparent; color: var(--info-mid); }
.card-action-btn.btn-pay    { background: var(--success-light); border-color: transparent; color: var(--success-mid); }
.card-action-btn.btn-credit { background: var(--credit-light);  border-color: transparent; color: var(--credit-mid); }

.card-limit-alert {
    font-size: 11px;
    padding: 5px 9px;
    border-radius: 7px;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 5px;
}
.alert-over { background: var(--danger-light); color: var(--danger-mid); }
.alert-near { background: var(--warn-light);   color: var(--warn-mid); }

/* =============================================
   MOBILE: SLIDER (max 767px)
   ============================================= */
@media (max-width: 767px) {
    .cards-desktop { display: none !important; }

    /* el slider sale al borde de la pantalla para poder deslizar */
    .cards-slider-outer { margin: 0 -15px; }
    .cards-slider-wrap {
        display: flex;
        gap: 12px;
        overflow-x: auto;
        scroll-snap-type: x mandatory;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: none;
        /* la tarjeta activa queda centrada y se asoman las vecinas de ambos lados */
        padding: 0 calc((100vw - min(100vw - 64px, 340px)) / 2) 4px;
    }
    .cards-slider-wrap::-webkit-scrollbar { display: none; }

    .card-slide {
        flex: 0 0 min(calc(100vw - 64px), 340px);
        scroll-snap-align: center;
        scroll-snap-stop: always;
        background: var(--cf-surface);
        border: var(--soft-border);
        border-radius: var(--card-radius);
        padding: 16px;
        transition: border-color 0.2s;
    }
    .card-slide.is-active { border-color: var(--cf-blue-ink); border-width: 1.5px; }

    .dot-indicators {
        display: flex;
        justify-content: center;
        gap: 6px;
        padding: 10px 0 4px;
    }
    .dot {
        width: 6px; height: 6px;
        border-radius: 50%;
        background: #d0d0d0;
        transition: background 0.2s, transform 0.2s;
    }
    .dot.active { background: var(--cf-blue-ink); transform: scale(1.35); }

    .card-detail-panel {
        margin: 12px 0 24px;
        background: var(--cf-surface);
        border: var(--soft-border);
        border-radius: var(--card-radius);
        overflow: hidden;
    }
    .detail-tabs { display: flex; border-bottom: var(--soft-border); }
    .detail-tab {
        flex: 1;
        padding: 10px 0;
        font-size: 13px;
        text-align: center;
        color: var(--muted);
        cursor: pointer;
        border-bottom: 2px solid transparent;
        background: none;
        border-top: none;
        border-left: none;
        border-right: none;
    }
    .detail-tab.active { color: var(--cf-ink); font-weight: 600; border-bottom-color: var(--cf-blue-ink); }
    .detail-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 11px 14px;
        border-bottom: 1px solid var(--cf-border);
        font-size: 13px;
    }
    .detail-row:last-child { border-bottom: none; }
    .detail-row .dl { color: var(--muted); }
    .detail-row .dr { font-weight: 500; }
    .tx-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 11px 14px;
        border-bottom: 1px solid var(--cf-border);
    }
    .tx-row:last-child { border-bottom: none; }
    .tx-meta { font-size: 13px; font-weight: 500; }
    .tx-date { font-size: 11px; color: var(--muted); margin-top: 1px; }
    .tx-amount { font-size: 13px; font-weight: 600; text-align: right; }
    .tx-badge { font-size: 10px; padding: 1px 7px; border-radius: 20px; }
    .tx-gasto   { background: var(--danger-light);  color: var(--danger-mid); }
    .tx-pago    { background: var(--success-light); color: var(--success-mid); }
    .tx-credito { background: var(--credit-light);  color: var(--credit-mid); }
}

/* =============================================
   DESKTOP: GRID (min 768px)
   ============================================= */
@media (min-width: 768px) {
    .cards-slider-outer { display: none !important; }
    .dot-indicators     { display: none !important; }
    .card-detail-panel  { display: none !important; }
    .section-label      { display: none; }

    .cards-desktop {
        display: grid !important;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 16px;
    }
    .card-desktop-item {
        background: var(--cf-surface);
        border: var(--soft-border);
        border-radius: var(--card-radius);
        padding: 18px;
    }
}

/* =============================================
   SKELETON / EMPTY
   ============================================= */
.skeleton-card {
    background: var(--cf-surface);
    border: var(--soft-border);
    border-radius: var(--card-radius);
    padding: 16px;
    height: 200px;
    animation: pulse 1.4s infinite;
}
@keyframes pulse { 0%,100%{opacity:1} 50%{opacity:.5} }

.empty-state { text-align: center; padding: 48px 16px; color: var(--muted); }
.empty-state i { font-size: 2.5rem; margin-bottom: 12px; opacity: 0.3; display: block; }
.empty-state p { font-size: 14px; margin-bottom: 16px; }

/* =============================================
   HISTORY MODAL — REDESIGN
   ============================================= */
.hist-filter-toggle {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 20px;
    background: var(--cf-surface-2);
    border-bottom: 1px solid var(--h-border);
    cursor: pointer;
    user-select: none;
    transition: background 0.15s;
}
.hist-filter-toggle:hover { background: var(--cf-surface-3); }
.hist-filter-toggle-left {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: var(--cf-muted);
}
.hist-filter-chevron { transition: transform 0.2s; color: var(--cf-faint); }
.hist-filter-chevron.open { transform: rotate(180deg); }
.hist-filters-active-badge {
    background: var(--cf-blue-bg);
    color: var(--cf-blue-ink);
    border: 1px solid var(--cf-blue-bd);
    font-size: 10px;
    padding: 1px 7px;
    border-radius: 20px;
}
.hist-filter-panel {
    padding: 14px 20px;
    background: var(--cf-surface);
    border-bottom: 1px solid var(--h-border);
}
.hist-filter-grid {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 10px;
    margin-bottom: 10px;
}
@media (max-width: 576px) {
    .hist-filter-grid { grid-template-columns: 1fr 1fr; }
}
.hist-filter-label {
    display: block;
    font-size: 10px;
    color: var(--cf-faint);
    margin-bottom: 3px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
.hist-filter-input {
    width: 100%;
    font-size: 13px;
    padding: 7px 10px;
    border: 1px solid var(--h-border);
    border-radius: 8px;
    background: var(--cf-surface-2);
    color: var(--cf-ink-2);
    outline: none;
    transition: border-color 0.15s;
}
.hist-filter-input:focus { border-color: var(--cf-blue-bd); background: var(--cf-surface); }
.hist-btn-apply {
    padding: 7px 18px;
    background: var(--cf-btn-dark);
    color: #fff;
    border: none;
    border-radius: 8px;
    font-size: 13px;
    cursor: pointer;
    transition: background 0.15s;
}
.hist-btn-apply:hover { background: var(--cf-btn-dark-h); }
.hist-btn-clear {
    padding: 7px 14px;
    background: var(--cf-surface-3);
    color: var(--cf-muted);
    border: 1px solid var(--h-border);
    border-radius: 8px;
    font-size: 13px;
    cursor: pointer;
    transition: background 0.15s;
}
.hist-btn-clear:hover { background: var(--cf-border); }
.hist-controls-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 20px;
    background: var(--cf-surface);
    border-bottom: 1px solid var(--h-border);
}
.hist-records-info { font-size: 12px; color: var(--cf-faint); }
.hist-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 40px 20px;
    color: var(--cf-faint);
    font-size: 14px;
}
.hist-empty {
    text-align: center;
    padding: 50px 20px;
    color: var(--cf-faint);
    font-size: 14px;
}
.hist-empty-icon { font-size: 30px; margin-bottom: 8px; opacity: 0.4; display: block; }

/* Mobile list */
.hist-mobile-list {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 8px 12px;
}
.hist-item {
    background: var(--cf-surface);
    border: 1px solid var(--h-border);
    border-radius: var(--h-radius);
    overflow: hidden;
}
.hist-item-inner {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    min-height: 64px;
}
.hist-dot-icon {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.hdot-exp { background: var(--h-exp-bg);  color: var(--h-exp-text); }
.hdot-pay { background: var(--success-light); color: var(--success-mid); }
.hdot-cre { background: var(--h-cre-bg);  color: var(--h-cre-text); }
.hist-main { flex: 1; min-width: 0; }
.hist-desc {
    font-size: 13px;
    font-weight: 500;
    color: var(--cf-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.hist-cat  { font-size: 11px; color: var(--cf-faint); margin-top: 1px; }
.hist-date { font-size: 11px; color: var(--cf-faint); }
.hist-amount-col { text-align: right; flex-shrink: 0; }
.hist-amt-main { font-size: 14px; font-weight: 600; }
.hamt-exp { color: var(--h-exp); }
.hamt-pay { color: var(--success-mid); }
.hamt-cre { color: var(--h-cre); }
.hist-amt-sub { font-size: 10px; color: var(--cf-faint); margin-top: 1px; }
.hist-type-badge {
    font-size: 10px;
    padding: 2px 8px;
    border-radius: 20px;
    display: inline-block;
}
.hbadge-exp { background: var(--h-exp-bg);   color: var(--h-exp-text); }
.hbadge-pay { background: var(--success-light); color: var(--success-mid); }
.hbadge-cre { background: var(--h-cre-bg);   color: var(--h-cre-text); }

/* Desktop table */
.hist-desktop-wrap { display: none; }
.hist-desktop-card {
    background: var(--cf-surface);
    border: 1px solid var(--cf-border);
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 4px 16px rgba(0,0,0,.05);
    margin: 12px 16px;
}
.hist-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.hist-table thead tr {
    background: var(--cf-surface-2);
    border-bottom: 1px solid var(--cf-surface-3);
}
.hist-table thead th {
    padding: 11px 16px;
    text-align: left;
    font-size: 10.5px;
    font-weight: 600;
    color: var(--cf-faint);
    text-transform: uppercase;
    letter-spacing: 0.06em;
    white-space: nowrap;
}
.hist-table thead th:first-child { padding-left: 20px; }
.hist-table thead th:last-child  { padding-right: 20px; text-align: center; }
.hist-table tbody tr {
    border-bottom: 1px solid var(--cf-surface-3);
    transition: background 0.1s;
}
.hist-table tbody tr:last-child { border-bottom: none; }
.hist-table tbody tr:hover { background: var(--cf-surface-2); }
.hist-table td {
    padding: 12px 16px;
    color: var(--cf-ink-2);
    vertical-align: middle;
}
.hist-table td:first-child { padding-left: 20px; }
.hist-table td:last-child  { padding-right: 20px; text-align: center; }
.hist-tbl-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 500;
}
.hist-tbl-amt { font-weight: 600; white-space: nowrap; }
.hist-tbl-desc { color: var(--cf-muted); font-size: 12px; max-width: 200px; word-break: break-word; }
.hist-tbl-muted { color: var(--cf-faint); font-size: 12px; }
.btn-del-hist {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    border: 1px solid var(--cf-red-bd);
    background: var(--cf-red-bg);
    color: #dc2626;
    font-size: 12px;
    cursor: pointer;
    transition: background 0.15s;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.btn-del-hist:hover { background: var(--cf-red-bg); }
.btn-locked-hist {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    border: 1px solid var(--cf-border);
    background: var(--cf-surface-2);
    color: var(--cf-border-2);
    font-size: 12px;
    cursor: not-allowed;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

@media (min-width: 768px) {
    .hist-mobile-list { display: none !important; }
    .hist-desktop-wrap { display: block !important; }
}
@media (max-width: 767px) {
    .hist-desktop-wrap { display: none !important; }
    .hist-mobile-list  { display: flex !important; }
}

/* Pagination */
.hist-pagination {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    flex-wrap: wrap;
    padding: 12px 16px;
}
.hpag-btn {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    border: 1px solid var(--h-border);
    background: var(--cf-surface);
    color: var(--cf-muted);
    font-size: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.12s;
    text-decoration: none;
}
.hpag-btn:hover { background: var(--cf-surface-3); color: var(--cf-ink); }
.hpag-btn.active { background: var(--cf-btn-dark); color: #fff; border-color: var(--cf-ink-2); }
.hpag-btn.disabled { opacity: 0.4; pointer-events: none; cursor: default; }
</style>

<div class="cf-bar">
    <div>
        <div class="cf-bar-label">Mis tarjetas</div>
        <div class="cf-bar-stats">
            <div class="cf-stat"><small>Tarjetas</small><b id="sum-count">—</b></div>
            <div class="cf-stat"><small>Deuda DOP</small><b class="is-danger" id="sum-dop">—</b></div>
            <div class="cf-stat"><small>Deuda USD</small><b class="is-danger" id="sum-usd">—</b></div>
            <div class="cf-stat"><small>Crédito / Débito</small><b id="sum-types">—</b></div>
        </div>
    </div>
    <button class="cf-bar-btn" data-bs-toggle="modal" data-bs-target="#createCardModal"><i class="fas fa-plus"></i> Nueva tarjeta</button>
</div>

<div id="limit-alerts" class="mb-2"></div>

<!-- MOBILE: SLIDER -->
<div class="cf-section-label section-label">Selecciona una tarjeta</div>
<div class="cards-slider-outer" id="mobile-slider-outer">
    <div class="cards-slider-wrap" id="cards-slider">
        <div class="skeleton-card" style="flex:0 0 calc(100vw - 64px);max-width:340px;"></div>
        <div class="skeleton-card" style="flex:0 0 calc(100vw - 64px);max-width:340px;"></div>
    </div>
</div>
<div class="dot-indicators" id="dot-indicators"></div>

<!-- Panel detalle / historial (solo móvil) -->
<div class="card-detail-panel" id="card-detail-panel" style="display:none;">
    <div class="detail-tabs">
        <button class="detail-tab active" onclick="switchTab(event,'tab-limits')">Límites</button>
        <button class="detail-tab" onclick="switchTab(event,'tab-history')">Últimos movimientos</button>
    </div>
    <div id="tab-limits">
        <div class="detail-row"><span class="dl">Selecciona una tarjeta</span></div>
    </div>
    <div id="tab-history" style="display:none;">
        <div class="detail-row"><span class="dl">Selecciona una tarjeta</span></div>
    </div>
</div>

<!-- DESKTOP: GRID -->
<div class="container-fluid py-3 d-none d-md-block">
    <div class="cards-desktop" id="cards-desktop">
        <div class="skeleton-card"></div>
        <div class="skeleton-card"></div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: CREAR TARJETA                        -->
<!-- ============================================ -->
<div class="modal fade" id="createCardModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content cf-modal">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-plus-circle"></i> Nueva Tarjeta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Nombre de la tarjeta</label>
                    <input type="text" id="card-name" class="form-control" placeholder="Ej: Visa Platinum" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Tipo</label>
                    <select id="card-type" class="form-control" required>
                        <option value="debit_card">Tarjeta de Débito</option>
                        <option value="credit_card">Tarjeta de Crédito</option>
                    </select>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Límite (USD)</label>
                        <input type="number" step="0.01" id="card-limit-usd" class="form-control" placeholder="Opcional">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Límite (DOP)</label>
                        <input type="number" step="0.01" id="card-limit-dop" class="form-control" placeholder="Opcional">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Deuda actual (USD)</label>
                        <input type="number" step="0.01" min="0" id="card-initial-usd" class="form-control" placeholder="0.00">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Deuda actual (DOP)</label>
                        <input type="number" step="0.01" min="0" id="card-initial-dop" class="form-control" placeholder="0.00">
                    </div>
                </div>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i>
                    <small>Si la tarjeta ya tiene deuda, escribe aquí lo que <b>debes ahora</b> (no lo disponible): queda como "Saldo inicial" y <b>no</b> cuenta como gasto en el dashboard ni en los reportes. Los balances van separados por moneda.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btn-create-card">
                    <span id="btn-create-card-text">Crear Tarjeta</span>
                    <span id="btn-create-card-spinner" class="spinner-border spinner-border-sm d-none"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: EDITAR TARJETA                       -->
<!-- ============================================ -->
<div class="modal fade" id="editCardModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content cf-modal">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-pencil-alt me-2"></i>Editar Tarjeta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="edit-card-id">
                <div class="mb-3">
                    <label class="form-label">Nombre de la tarjeta</label>
                    <input type="text" id="edit-card-name" class="form-control" placeholder="Ej: Visa Platinum" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Tipo</label>
                    <select id="edit-card-type" class="form-control" required>
                        <option value="debit_card">Tarjeta de Débito</option>
                        <option value="credit_card">Tarjeta de Crédito</option>
                    </select>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Límite (USD)</label>
                        <input type="number" step="0.01" id="edit-card-limit-usd" class="form-control" placeholder="Opcional">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Límite (DOP)</label>
                        <input type="number" step="0.01" id="edit-card-limit-dop" class="form-control" placeholder="Opcional">
                    </div>
                </div>
                <div class="alert alert-warning">
                    <i class="fas fa-info-circle"></i>
                    <small>Los balances existentes no se modifican al editar la tarjeta.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btn-save-edit-card">
                    <span id="btn-edit-card-text">Guardar cambios</span>
                    <span id="btn-edit-card-spinner" class="spinner-border spinner-border-sm d-none"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: REGISTRAR GASTO                      -->
<!-- ============================================ -->
<div class="modal fade" id="expenseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content cf-modal">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-shopping-cart"></i> Registrar Gasto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="expense-card-id">
                <div class="mb-3">
                    <label class="form-label">Moneda del gasto</label>
                    <select id="expense-currency" class="form-control" required>
                        <option value="DOP">DOP - Peso Dominicano</option>
                        <option value="USD">USD - Dólar Americano</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Monto</label>
                    <input type="number" step="0.01" id="expense-amount" class="form-control" placeholder="0.00" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Categoría</label>
                    <select id="expense-category" class="form-control">
                        <option value="">Seleccionar categoría</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Fecha</label>
                    <input type="date" id="expense-date" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Descripción</label>
                    <textarea id="expense-description" class="form-control" rows="2" placeholder="Opcional"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="btn-add-expense">
                    <span id="btn-expense-text">Registrar Gasto</span>
                    <span id="btn-expense-spinner" class="spinner-border spinner-border-sm d-none"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: CRÉDITO / DEVOLUCIÓN / CASHBACK      -->
<!-- ============================================ -->
<div class="modal fade" id="creditModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content cf-modal">
            <div class="modal-header" style="border-bottom:1px solid var(--cf-border);">
                <h5 class="modal-title">
                    <i class="fas fa-tag me-2" style="color:var(--credit-mid);"></i>
                    Devolución / Cashback
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="credit-card-id">
                <div class="alert" style="background:var(--credit-light);border:1px solid var(--cf-green-bd);color:var(--credit-text);font-size:13px;">
                    <i class="fas fa-info-circle me-1"></i>
                    Registra devoluciones de comercios o cashback del banco. Reduce el saldo de la tarjeta <strong>sin debitar ninguna cuenta</strong>.
                </div>
                <div class="mb-3">
                    <label class="form-label">Moneda</label>
                    <select id="credit-currency" class="form-control" required>
                        <option value="DOP">DOP - Peso Dominicano</option>
                        <option value="USD">USD - Dólar Americano</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Monto</label>
                    <input type="number" step="0.01" id="credit-amount" class="form-control" placeholder="0.00" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Categoría</label>
                    <select id="credit-category" class="form-control">
                        <option value="">Seleccionar categoría</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Fecha</label>
                    <input type="date" id="credit-date" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Descripción</label>
                    <textarea id="credit-description" class="form-control" rows="2" placeholder="Ej: Cashback Visa, Devolución Amazon..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn" id="btn-add-credit"
                        style="background:var(--credit-mid);color:#fff;border:none;">
                    <span id="btn-credit-text">Registrar Crédito</span>
                    <span id="btn-credit-spinner" class="spinner-border spinner-border-sm d-none"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: PAGAR TARJETA                        -->
<!-- ============================================ -->
<div class="modal fade" id="payModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content cf-modal">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-money-bill-wave"></i> Pagar Tarjeta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="pay-card-id">
                <div class="alert alert-info">
                    <small><i class="fas fa-info-circle"></i> Elige la cuenta de origen (RD$ o US$). Lo que pagues en la misma moneda de la cuenta se descuenta 1 a 1; si pagas en otra moneda, te pediremos cuánto se debita de la cuenta.</small>
                </div>
                <div class="mb-3">
                    <label class="form-label">Cuenta de origen</label>
                    <select id="pay-account" class="form-control" required>
                        <option value="">Seleccionar cuenta</option>
                    </select>
                    <small id="no-dop-accounts-msg" class="text-danger d-none">
                        No tienes cuentas en RD$ ni en US$. <a href="?module=accounts">Crea una cuenta primero</a>.
                    </small>
                </div>
                <div class="card mb-3">
                    <div class="card-header bg-light">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="enable-dop-payment">
                            <label class="form-check-label fw-bold" for="enable-dop-payment">Pagar en DOP</label>
                        </div>
                    </div>
                    <div class="card-body d-none" id="dop-payment-section">
                        <label>Monto a pagar en DOP</label>
                        <div class="input-group">
                            <span class="input-group-text">RD$</span>
                            <input type="number" step="0.01" id="pay-dop" class="form-control" placeholder="0.00" value="0">
                        </div>
                    </div>
                </div>
                <div class="card mb-3">
                    <div class="card-header bg-light">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="enable-usd-payment">
                            <label class="form-check-label fw-bold" for="enable-usd-payment">Pagar en USD</label>
                        </div>
                    </div>
                    <div class="card-body d-none" id="usd-payment-section">
                        <div class="mb-2">
                            <label>Monto a pagar en USD</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" step="0.01" id="pay-usd" class="form-control" placeholder="0.00" value="0">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="mb-3 d-none" id="pay-equiv-div">
                    <label class="form-label" id="pay-equiv-label">Monto a debitar de la cuenta</label>
                    <div class="input-group">
                        <span class="input-group-text" id="pay-equiv-sym">RD$</span>
                        <input type="number" step="0.01" id="pay-equiv" class="form-control" placeholder="0.00" value="0">
                    </div>
                    <small class="text-muted" id="pay-equiv-help">Cuánto sale de tu cuenta para cubrir ese pago, porque está en otra moneda.</small>
                </div>
                <div class="mb-3">
                    <label class="form-label">Fecha de pago</label>
                    <input type="date" id="pay-date" class="form-control" required>
                </div>
                <div class="alert alert-secondary" id="total-preview">
                    <strong>Total a descontar:</strong> RD$ 0.00
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success" id="btn-pay-card">
                    <span id="btn-pay-text">Confirmar Pago</span>
                    <span id="btn-pay-spinner" class="spinner-border spinner-border-sm d-none"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: HISTORIAL COMPLETO                   -->
<!-- ============================================ -->
<div class="modal fade" id="transactionsHistoryModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content cf-modal" style="overflow:hidden;">
            <div class="modal-header" style="background:var(--cf-btn-dark);border:none;border-radius:0;padding:14px 20px;">
                <h5 class="modal-title" style="font-size:15px;font-weight:500;color:#fff;">
                    <i class="fas fa-history me-2" style="opacity:.8"></i>
                    Historial — <span id="history-card-name" style="font-weight:700;"></span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0" style="background:var(--cf-surface-2);">
                <input type="hidden" id="history-card-id">

                <!-- Filter toggle -->
                <div class="hist-filter-toggle" id="histFilterToggleBtn">
                    <div class="hist-filter-toggle-left">
                        <svg width="15" height="15" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 4h12M4 8h8M6 12h4"/></svg>
                        <span>Filtros</span>
                        <span class="hist-filters-active-badge d-none" id="hist-filters-badge">activos</span>
                    </div>
                    <svg class="hist-filter-chevron" id="histFilterChevron" width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6l4 4 4-4"/></svg>
                </div>

                <!-- Filter panel -->
                <div class="hist-filter-panel" id="histFiltersPanel" style="display:none;">
                    <div class="hist-filter-grid">
                        <div>
                            <label class="hist-filter-label">Fecha desde</label>
                            <input type="date" id="filter-date-from" class="hist-filter-input">
                        </div>
                        <div>
                            <label class="hist-filter-label">Fecha hasta</label>
                            <input type="date" id="filter-date-to" class="hist-filter-input">
                        </div>
                        <div>
                            <label class="hist-filter-label">Tipo</label>
                            <select id="filter-type" class="hist-filter-input">
                                <option value="">Todos</option>
                                <option value="expense">Gastos</option>
                                <option value="credit">Créditos / Dev.</option>
                                <option value="payment">Pagos</option>
                            </select>
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;margin-top:2px;">
                        <button class="hist-btn-apply" id="btn-apply-filters">
                            <i class="fas fa-filter me-1"></i> Aplicar
                        </button>
                        <button class="hist-btn-clear" id="btn-clear-filters">Limpiar</button>
                    </div>
                </div>

                <!-- Records info bar -->
                <div class="hist-controls-bar">
                    <span class="hist-records-info" id="hist-records-info"></span>
                </div>

                <!-- Content area -->
                <div id="hist-content-area">
                    <div class="hist-loading">
                        <div class="spinner-border spinner-border-sm text-secondary"></div>
                        <span>Cargando transacciones…</span>
                    </div>
                </div>

                <!-- Pagination -->
                <div id="history-pagination" class="hist-pagination"></div>
            </div>
            <div class="modal-footer" style="padding:12px 20px;border-top:1px solid var(--cf-border);background:var(--cf-surface);">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- SCRIPTS -->

<script src="assets/js/modules/cards.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/cards.js') ?>"></script>

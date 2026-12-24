<!-- modules/categories.php -->

<style>
/* =============================================
   VARIABLES & BASE
   ============================================= */
:root {
    --cat-radius: 16px;
    --soft-border: 1px solid var(--cf-border);
    --muted: var(--cf-muted);
    --success-light: var(--cf-green-bg);
    --success-mid: #1D9E75;
    --danger-light: var(--cf-red-bg);
    --danger-mid: #e24b4a;
    --info-light: var(--cf-blue-bg);
    --info-mid: var(--cf-blue-ink);
    --disabled-bg: var(--cf-surface-2);
    --disabled-text: #aaaaaa;
}

/* =============================================
   SECTION LABEL
   ============================================= */
/* =============================================
   COLUMNAS
   ============================================= */
.cat-columns {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    padding: 0 0 24px;
}
@media (max-width: 575px) { .cat-columns { grid-template-columns: 1fr; } }

.cat-column-panel {
    background: var(--cf-surface);
    border: var(--soft-border);
    border-radius: var(--cat-radius);
    overflow: hidden;
}
.cat-column-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 14px;
    border-bottom: var(--soft-border);
}
.cat-column-title {
    font-size: 13px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 6px;
}
.cat-column-title .dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
.dot-income  { background: var(--success-mid); }
.dot-expense { background: var(--danger-mid); }
.cat-count-badge {
    font-size: 11px;
    font-weight: 500;
    background: var(--cf-border);
    color: var(--muted);
    padding: 1px 8px;
    border-radius: 20px;
}

/* =============================================
   SEPARADOR "DESHABILITADAS"
   ============================================= */
.cat-disabled-divider {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px 4px;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--cf-faint);
}
.cat-disabled-divider::before,
.cat-disabled-divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: var(--cf-border);
}

/* =============================================
   ITEM DE CATEGORÍA
   ============================================= */
.cat-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 14px;
    border-bottom: 1px solid var(--cf-surface-2);
    transition: background 0.12s;
    gap: 8px;
}
.cat-item:last-child { border-bottom: none; }
.cat-item:hover { background: var(--cf-surface-2); }

/* Deshabilitada */
.cat-item.cat-disabled {
    background: var(--disabled-bg);
    opacity: .75;
}
.cat-item.cat-disabled .cat-item-name {
    color: var(--disabled-text);
    text-decoration: line-through;
    text-decoration-color: var(--cf-faint);
}

.cat-item-left { display: flex; align-items: center; gap: 8px; flex: 1; min-width: 0; }
.cat-item-name { font-size: 13px; font-weight: 500; color: var(--cf-ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cat-parent-badge {
    font-size: 10px;
    color: var(--muted);
    background: var(--cf-border);
    padding: 1px 7px;
    border-radius: 20px;
    display: inline-flex;
    align-items: center;
    gap: 3px;
    flex-shrink: 0;
}

/* Badge "Deshabilitada" */
.cat-off-badge {
    font-size: 9px;
    font-weight: 600;
    color: var(--cf-faint);
    background: var(--cf-border);
    border: 1px solid var(--cf-border);
    padding: 1px 6px;
    border-radius: 20px;
    flex-shrink: 0;
    letter-spacing: .04em;
    text-transform: uppercase;
}

/* =============================================
   ACCIONES DEL ÍTEM
   (solo botón toggle; eliminar fue removido)
   ============================================= */
.cat-actions {
    display: flex;
    align-items: center;
    gap: 2px;
    flex-shrink: 0;
}
.cat-action-btn {
    background: none;
    border: none;
    padding: 5px 7px;
    border-radius: 7px;
    cursor: pointer;
    font-size: 12px;
    transition: color 0.15s, background 0.15s;
    color: var(--cf-faint);
    line-height: 1;
}
/* Toggle habilitar/deshabilitar */
.cat-action-btn.toggle-btn:hover { color: #f59e0b; background: var(--cf-amber-bg); }
.cat-item.cat-disabled .cat-action-btn.toggle-btn { color: #10b981; }
.cat-item.cat-disabled .cat-action-btn.toggle-btn:hover { color: #059669; background: var(--cf-green-bg); }

/* =============================================
   EMPTY STATE
   ============================================= */
.cat-empty {
    padding: 28px 16px;
    text-align: center;
    color: var(--muted);
    font-size: 13px;
}
.cat-empty i { font-size: 1.4rem; display: block; margin-bottom: 6px; opacity: 0.25; }

/* =============================================
   SKELETON
   ============================================= */
.cat-skeleton-item {
    height: 40px;
    background: var(--cf-surface-2);
    border-radius: 8px;
    margin: 8px 14px;
    animation: catPulse 1.4s infinite;
}
@keyframes catPulse { 0%,100%{opacity:1} 50%{opacity:.5} }
</style>

<div class="cf-bar">
    <div>
        <div class="cf-bar-label">Categorías</div>
        <div class="cf-bar-stats">
            <div class="cf-stat"><small>Total</small><b id="cat-sum-total">—</b></div>
            <div class="cf-stat"><small>Ingresos</small><b class="is-ok" id="cat-sum-income">—</b></div>
            <div class="cf-stat"><small>Gastos</small><b class="is-danger" id="cat-sum-expense">—</b></div>
            <div class="cf-stat"><small>Deshabilitadas</small><b class="is-faint" id="cat-sum-disabled">—</b></div>
        </div>
    </div>
    <button class="cf-bar-btn" data-bs-toggle="modal" data-bs-target="#categoryModal"><i class="fas fa-plus"></i> Nueva</button>
</div>

<div class="cf-section-label">Mis categorías</div>

<!-- COLUMNAS -->
<div class="cat-columns">

    <!-- INGRESOS -->
    <div class="cat-column-panel">
        <div class="cat-column-header">
            <span class="cat-column-title">
                <span class="dot dot-income"></span> Ingresos
            </span>
            <span class="cat-count-badge" id="badge-income">—</span>
        </div>
        <div id="list-income">
            <div class="cat-skeleton-item"></div>
            <div class="cat-skeleton-item"></div>
            <div class="cat-skeleton-item" style="width:70%;"></div>
        </div>
    </div>

    <!-- GASTOS -->
    <div class="cat-column-panel">
        <div class="cat-column-header">
            <span class="cat-column-title">
                <span class="dot dot-expense"></span> Gastos
            </span>
            <span class="cat-count-badge" id="badge-expense">—</span>
        </div>
        <div id="list-expense">
            <div class="cat-skeleton-item"></div>
            <div class="cat-skeleton-item"></div>
            <div class="cat-skeleton-item" style="width:60%;"></div>
        </div>
    </div>

</div>

<!-- MODAL: NUEVA CATEGORÍA -->
<div class="modal fade" id="categoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content cf-modal">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-tag"></i> Nueva Categoría</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Nombre</label>
                    <input type="text" id="cat-name" class="form-control"
                           placeholder="Ej: Alimentación, Salario, Transporte" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Tipo</label>
                    <select id="cat-type" class="form-control" required>
                        <option value="income">Ingreso</option>
                        <option value="expense">Gasto</option>
                    </select>
                </div>
                <div class="mb-3" style="display:none;">
                    <label class="form-label">Categoría Padre <span class="text-muted">(opcional)</span></label>
                    <select id="cat-parent" class="form-control">
                        <option value="">Ninguna</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btn-add-category">
                    <span id="btn-cat-text">Crear</span>
                    <span id="btn-cat-spinner" class="spinner-border spinner-border-sm d-none"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/modules/categories.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/categories.js') ?>"></script>
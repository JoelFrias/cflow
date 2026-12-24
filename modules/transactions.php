<?php
// modules/transactions.php

$ajax_url          = 'ajax/transactions.php';
$ajax_category_url = 'ajax/create_category.php';
?>

<!-- ============================================ -->
<!-- MÓDULO DE TRANSACCIONES — DISEÑO LIMPIO      -->
<!-- ============================================ -->
<div id="transactions-module">

    <!-- ── Resumen del período ── -->
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-bottom:18px;display:none" id="summary-bar">
        <div class="sum-card">
            <div class="sum-label">Ingresos</div>
            <div class="sum-val sum-inc" id="sum-income">RD$ —</div>
        </div>
        <div class="sum-card">
            <div class="sum-label">Gastos</div>
            <div class="sum-val sum-exp" id="sum-expense">RD$ —</div>
        </div>
        <div class="sum-card">
            <div class="sum-label">Balance</div>
            <div class="sum-val sum-bal" id="sum-balance">RD$ —</div>
        </div>
    </div>

    <!-- ── Filtros colapsables ── -->
    <div class="tx-filter-header" id="filterToggleBtn">
        <div style="display:flex;align-items:center;gap:8px;font-size:13px;color:var(--bs-secondary-color,var(--cf-muted))">
            <svg width="15" height="15" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 4h12M4 8h8M6 12h4"/></svg>
            <span>Filtros</span>
            <span class="badge-active d-none" id="filters-active-badge">activos</span>
        </div>
        <svg class="filter-chevron" id="filterChevron" width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6l4 4 4-4"/></svg>
    </div>

    <div id="filtersPanel" style="display:none;">
        <div class="tx-filter-body">
            <div class="filter-grid">
                <div class="filter-full">
                    <label class="filter-label">Buscar</label>
                    <div style="position:relative">
                        <input type="text" id="filter-search" class="filter-input" placeholder="Descripción, cuenta o categoría…">
                        <button id="clearSearchBtn" style="display:none;position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#999;font-size:14px;padding:2px 4px">✕</button>
                    </div>
                </div>
                <div>
                    <label class="filter-label">Cuenta</label>
                    <select id="filter-account" class="filter-input">
                        <option value="">Todas las cuentas</option>
                    </select>
                </div>
                <div>
                    <label class="filter-label">Tipo</label>
                    <select id="filter-type" class="filter-input">
                        <option value="">Todos</option>
                        <option value="income">Ingresos</option>
                        <option value="expense">Gastos</option>
                        <option value="transfer">Transferencias</option>
                    </select>
                </div>
                <div>
                    <label class="filter-label">Categoría</label>
                    <select id="filter-category" class="filter-input">
                        <option value="">Todas las categorías</option>
                    </select>
                </div>
                <div>
                    <label class="filter-label">Desde</label>
                    <input type="date" id="filter-date-from" class="filter-input">
                </div>
                <div>
                    <label class="filter-label">Hasta</label>
                    <input type="date" id="filter-date-to" class="filter-input">
                </div>
                <div>
                    <label class="filter-label">Monto mín.</label>
                    <input type="number" step="0.01" id="filter-min-amount" class="filter-input" placeholder="0.00">
                </div>
                <div>
                    <label class="filter-label">Monto máx.</label>
                    <input type="number" step="0.01" id="filter-max-amount" class="filter-input" placeholder="999999">
                </div>
            </div>
            <div style="display:flex;gap:8px;margin-top:12px">
                <button type="button" class="btn-apply" onclick="TransactionModule.applyFilters()">Aplicar</button>
                <button type="button" class="btn-clear" onclick="TransactionModule.clearFilters()">Limpiar</button>
            </div>
        </div>
    </div>

    <!-- ── Barra de controles ── -->
    <div class="tx-controls-bar">
        <div style="display:flex;align-items:center;gap:8px">
            <select id="limitSelect" class="filter-input" style="width:auto;padding:5px 10px;font-size:12px">
                <option value="10">10</option>
                <option value="25">25</option>
                <option value="50">50</option>
                <option value="100">100</option>
            </select>
            <span id="records-info" style="font-size:12px;color:#888"></span>
        </div> <!-- Temporalmente desactivado
        <button class="btn-new-tx" data-bs-toggle="modal" data-bs-target="#transactionModal">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
            Nueva
        </button> -->
    </div>

    <!-- ── Hint móvil ── -->
    <div class="swipe-hint" id="swipeHint" style="display:none">
        Desliza cada fila → para ver detalles
    </div>

    <!-- ── Lista / Tabla ── -->
    <div id="transactions-table-container">
        <div class="tx-loading">
            <div class="spinner-border spinner-border-sm text-secondary" role="status"></div>
            <span>Cargando transacciones…</span>
        </div>
    </div>

    <!-- ── Paginación ── -->
    <div id="pagination-container" style="margin-top:14px"></div>

</div>

<!-- ============================================ -->
<!-- MODAL: NUEVA TRANSACCIÓN                     -->
<!-- ============================================ -->
<div class="modal fade" id="transactionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content tx-modal-content">
            <div class="modal-header tx-modal-header">
                <h5 class="modal-title" style="font-size:16px;font-weight:500">Nueva Transacción</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">

                <!-- Tipo -->
                <div class="mb-3">
                    <label class="form-label tx-form-label">Tipo</label>
                    <div class="tx-type-row">
                        <label class="tx-type-card income-card" id="labelIncome">
                            <input type="radio" name="type" value="income" class="d-none" id="typeIncome">
                            <span class="tx-type-icon tx-icon-inc">
                                <!-- Flecha abajo (ingreso) -->
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="9"/>
                                    <path d="M12 8v8M8.5 14.5l3.5 3.5 3.5-3.5"/>
                                </svg>
                            </span>
                            <span class="tx-type-text text-success">Ingreso</span>
                        </label>
                        <label class="tx-type-card expense-card selected" id="labelExpense">
                            <input type="radio" name="type" value="expense" class="d-none" id="typeExpense" checked>
                            <span class="tx-type-icon tx-icon-exp">
                                <!-- Flecha arriba (gasto) -->
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="9"/>
                                    <path d="M12 16V8M8.5 11.5l3.5-3.5 3.5 3.5"/>
                                </svg>
                            </span>
                            <span class="tx-type-text text-danger">Gasto</span>
                        </label>
                        <label class="tx-type-card transfer-card" id="labelTransfer">
                            <input type="radio" name="type" value="transfer" class="d-none" id="typeTransfer">
                            <span class="tx-type-icon tx-icon-trf">
                                <!-- Doble flecha (transferencia) -->
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M5 8h14M15 4l4 4-4 4"/>
                                    <path d="M19 16H5M9 12l-4 4 4 4"/>
                                </svg>
                            </span>
                            <span class="tx-type-text text-primary">Transferencia</span>
                        </label>
                    </div>
                </div>

                <!-- ── Cuenta origen (cards) ── -->
                <div class="mb-3">
                    <label class="form-label tx-form-label" id="labelAccountOrigin">Cuenta</label>
                    <div class="account-cards-grid" id="account-cards-origin">
                        <div style="color:var(--cf-faint);font-size:13px;padding:10px 0">Cargando cuentas…</div>
                    </div>
                    <input type="hidden" id="modal-account-id">
                </div>

                <!-- ── Cuenta destino (cards — solo transferencia) ── -->
                <div class="mb-3 d-none" id="transferToDiv">
                    <label class="form-label tx-form-label">Cuenta destino</label>
                    <div class="account-cards-grid" id="account-cards-dest"></div>
                    <input type="hidden" id="modal-transfer-to">
                </div>

                <!-- ── Categoría (oculta en transferencias) ── -->
                <div class="mb-3" id="categoryDiv">
                    <label class="form-label tx-form-label">Categoría</label>
                    <div style="display:flex;gap:8px">
                        <select id="modal-category-id" class="form-control tx-form-control">
                            <option value="">Seleccionar categoría</option>
                        </select>
                        <button type="button" class="btn-add-cat" data-bs-toggle="modal" data-bs-target="#quickCategoryModal" title="Nueva categoría">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                        </button>
                    </div>
                </div>

                <!-- Monto -->
                <div class="mb-3">
                    <label class="form-label tx-form-label">Monto</label>
                    <input type="number" step="0.01" id="modal-amount" class="form-control tx-form-control" placeholder="0.00">
                </div>
                <div class="mb-3 d-none" id="modal-equiv-div">
                    <label class="form-label tx-form-label" id="modal-equiv-label">Equivalente en RD$</label>
                    <input type="number" step="0.01" id="modal-equiv" class="form-control tx-form-control" placeholder="0.00">
                </div>

                <!-- Descripción -->
                <div class="mb-1">
                    <label class="form-label tx-form-label">Descripción <span style="font-weight:400;color:var(--cf-faint)">(opcional)</span></label>
                    <textarea id="modal-description" class="form-control tx-form-control" rows="2"
                              placeholder="Ej: Compra en supermercado…"></textarea>
                </div>

                <input type="hidden" id="modal-date">
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn-save-tx" id="btn-save-tx-new" onclick="TransactionModule.addTransaction()">Guardar</button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: CREAR CATEGORÍA RÁPIDA               -->
<!-- ============================================ -->
<div class="modal fade" id="quickCategoryModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content tx-modal-content">
            <div class="modal-header tx-modal-header">
                <h5 class="modal-title" style="font-size:15px;font-weight:500">Nueva Categoría</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <div class="mb-3">
                    <label class="form-label tx-form-label">Nombre</label>
                    <input type="text" id="quickCategoryName" class="form-control tx-form-control" placeholder="Ej: Transporte…">
                </div>
                <div class="mb-1">
                    <label class="form-label tx-form-label">Tipo</label>
                    <select id="quickCategoryType" class="form-control tx-form-control">
                        <option value="income">Ingreso</option>
                        <option value="expense">Gasto</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn-save-tx" id="btn-save-tx-cat" onclick="TransactionModule.createQuickCategory()">Crear</button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: EDITAR TRANSACCIÓN                    -->
<!-- ============================================ -->
<div class="modal fade" id="editTransactionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content tx-modal-content">
            <div class="modal-header tx-modal-header">
                <h5 class="modal-title" style="font-size:16px;font-weight:500">
                    Editar Transacción
                    <span id="edit-tx-id-badge" style="font-size:12px;color:var(--cf-faint);font-weight:400;margin-left:6px"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <input type="hidden" id="edit-transaction-id">

                <!-- Tipo -->
                <div class="mb-3">
                    <label class="form-label tx-form-label">Tipo</label>
                    <div class="tx-type-row" id="edit-type-row">
                        <label class="tx-type-card income-card" id="edit-labelIncome">
                            <input type="radio" name="edit-type" value="income" class="d-none" id="edit-typeIncome">
                            <span class="tx-type-icon tx-icon-inc">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="9"/>
                                    <path d="M12 8v8M8.5 14.5l3.5 3.5 3.5-3.5"/>
                                </svg>
                            </span>
                            <span class="tx-type-text text-success">Ingreso</span>
                        </label>
                        <label class="tx-type-card expense-card" id="edit-labelExpense">
                            <input type="radio" name="edit-type" value="expense" class="d-none" id="edit-typeExpense">
                            <span class="tx-type-icon tx-icon-exp">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="9"/>
                                    <path d="M12 16V8M8.5 11.5l3.5-3.5 3.5 3.5"/>
                                </svg>
                            </span>
                            <span class="tx-type-text text-danger">Gasto</span>
                        </label>
                        <label class="tx-type-card transfer-card" id="edit-labelTransfer">
                            <input type="radio" name="edit-type" value="transfer" class="d-none" id="edit-typeTransfer">
                            <span class="tx-type-icon tx-icon-trf">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M5 8h14M15 4l4 4-4 4"/>
                                    <path d="M19 16H5M9 12l-4 4 4 4"/>
                                </svg>
                            </span>
                            <span class="tx-type-text text-primary">Transferencia</span>
                        </label>
                    </div>
                </div>

                <!-- Cuenta origen -->
                <div class="mb-3">
                    <label class="form-label tx-form-label" id="edit-labelAccountOrigin">Cuenta</label>
                    <div class="account-cards-grid" id="edit-account-cards-origin"></div>
                    <input type="hidden" id="edit-modal-account-id">
                </div>

                <!-- Cuenta destino (solo transferencia) -->
                <div class="mb-3 d-none" id="edit-transferToDiv">
                    <label class="form-label tx-form-label">Cuenta destino</label>
                    <div class="account-cards-grid" id="edit-account-cards-dest"></div>
                    <input type="hidden" id="edit-modal-transfer-to">
                </div>

                <!-- Categoría -->
                <div class="mb-3" id="edit-categoryDiv">
                    <label class="form-label tx-form-label">Categoría</label>
                    <select id="edit-modal-category-id" class="form-control tx-form-control">
                        <option value="">Seleccionar categoría</option>
                    </select>
                </div>

                <!-- Monto -->
                <div class="mb-3">
                    <label class="form-label tx-form-label">Monto</label>
                    <input type="number" step="0.01" id="edit-modal-amount" class="form-control tx-form-control" placeholder="0.00">
                </div>
                <div class="mb-3 d-none" id="edit-modal-equiv-div">
                    <label class="form-label tx-form-label" id="edit-modal-equiv-label">Equivalente en RD$</label>
                    <input type="number" step="0.01" id="edit-modal-equiv" class="form-control tx-form-control" placeholder="0.00">
                </div>

                <!-- Fecha -->
                <div class="mb-3">
                    <label class="form-label tx-form-label">Fecha</label>
                    <input type="date" id="edit-modal-date" class="form-control tx-form-control">
                </div>

                <!-- Descripción -->
                <div class="mb-1">
                    <label class="form-label tx-form-label">
                        Descripción <span style="font-weight:400;color:var(--cf-faint)">(opcional)</span>
                    </label>
                    <textarea id="edit-modal-description" class="form-control tx-form-control" rows="2"
                              placeholder="Ej: Compra en supermercado…"></textarea>
                </div>

            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn-save-tx" id="btn-save-tx-edit" onclick="TransactionModule.updateTransaction()">
                    Guardar cambios
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- ESTILOS                                      -->
<!-- ============================================ -->
<style>
/* ── Variables locales ── */
#transactions-module {
    --tx-radius: 10px;
    --tx-border: var(--cf-border);
    --tx-bg-page: var(--cf-surface-2);
    --tx-inc: #1D9E75;
    --tx-exp: #D85A30;
    --tx-trf: #3b82f6;
    --tx-inc-bg: var(--cf-green-bg);
    --tx-exp-bg: var(--cf-red-bg);
    --tx-trf-bg: var(--cf-blue-bg);
    --tx-inc-text: var(--cf-green-ink);
    --tx-exp-text: var(--cf-red-ink);
    --tx-trf-text: var(--cf-blue-ink);
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;
}

/* ── Resumen ── */
.sum-card {
    background: var(--cf-surface);
    border: 1px solid var(--tx-border);
    border-radius: var(--tx-radius);
    padding: 12px 14px;
}
.sum-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--cf-faint);
    margin-bottom: 4px;
}
.sum-val { font-size: 15px; font-weight: 600; }
.sum-inc  { color: var(--tx-inc); }
.sum-exp  { color: var(--tx-exp); }
.sum-bal  { color: var(--cf-ink-2); }

/* ── Filtros ── */
.tx-filter-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: var(--cf-surface);
    border: 1px solid var(--tx-border);
    border-radius: var(--tx-radius);
    padding: 10px 14px;
    margin-bottom: 6px;
    cursor: pointer;
    user-select: none;
    transition: background .15s;
}
.tx-filter-header:hover { background: var(--cf-surface-2); }
.filter-chevron { transition: transform .2s; color: var(--cf-faint); }
.filter-chevron.open { transform: rotate(180deg); }
.badge-active {
    background: var(--cf-blue-bg);
    color: var(--cf-blue-ink);
    border: 1px solid var(--cf-blue-bd);
    font-size: 10px;
    padding: 1px 7px;
    border-radius: 20px;
}
.tx-filter-body {
    background: var(--cf-surface);
    border: 1px solid var(--tx-border);
    border-radius: var(--tx-radius);
    padding: 16px;
    margin-bottom: 10px;
}
.filter-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}
.filter-full { grid-column: 1 / -1; }
.filter-label {
    display: block;
    font-size: 11px;
    color: var(--cf-faint);
    margin-bottom: 4px;
    text-transform: uppercase;
    letter-spacing: .04em;
}
.filter-input {
    width: 100%;
    font-size: 13px;
    padding: 7px 10px;
    border: 1px solid var(--tx-border);
    border-radius: 8px;
    background: var(--cf-surface-2);
    color: var(--cf-ink-2);
    outline: none;
    transition: border-color .15s;
}
.filter-input:focus { border-color: var(--cf-blue-bd); background: var(--cf-surface); }
.btn-apply {
    flex: 1;
    padding: 8px 0;
    background: var(--cf-btn-dark);
    color: #fff;
    border: none;
    border-radius: 8px;
    font-size: 13px;
    cursor: pointer;
    transition: background .15s;
}
.btn-apply:hover { background: var(--cf-btn-dark-h); }
.btn-clear {
    padding: 8px 14px;
    background: var(--cf-surface-3);
    color: var(--cf-muted);
    border: 1px solid var(--tx-border);
    border-radius: 8px;
    font-size: 13px;
    cursor: pointer;
    transition: background .15s;
}
.btn-clear:hover { background: var(--cf-border); }

/* ── Barra de controles ── */
.tx-controls-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 10px;
}
.btn-new-tx {
    display: flex;
    align-items: center;
    gap: 5px;
    padding: 7px 16px;
    background: var(--cf-btn-dark);
    color: #fff;
    border: none;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    transition: background .15s;
}
.btn-new-tx:hover { background: var(--cf-btn-dark-h); }

/* ── Hint de deslizamiento ── */
.swipe-hint {
    text-align: center;
    font-size: 11px;
    color: var(--cf-faint);
    margin-bottom: 8px;
    letter-spacing: .02em;
}

/* ── Loading ── */
.tx-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 40px 0;
    color: var(--cf-faint);
    font-size: 14px;
}
.tx-empty {
    text-align: center;
    padding: 50px 20px;
    color: var(--cf-faint);
    font-size: 14px;
}
.tx-empty-icon {
    font-size: 32px;
    margin-bottom: 8px;
    opacity: .4;
}

/* ── Lista de transacciones (MÓVIL) ── */
.tx-list {
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.tx-item {
    border-radius: var(--tx-radius);
    background: var(--cf-surface);
    border: 1px solid var(--tx-border);
    overflow: hidden;
}
.tx-scroll {
    display: flex;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    scrollbar-width: none;
    -ms-overflow-style: none;
}
.tx-scroll::-webkit-scrollbar { display: none; }
.tx-panel {
    flex: 0 0 100%;
    scroll-snap-align: start;
    padding: 12px 14px;
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 64px;
}
.tx-panel-extra {
    flex: 0 0 100%;
    scroll-snap-align: start;
    padding: 12px 14px;
    display: flex;
    align-items: center;
    gap: 10px;
    background: var(--cf-surface-2);
    border-left: 1px solid var(--tx-border);
}
.tx-dot {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.dot-inc { background: var(--tx-inc-bg); color: var(--tx-inc-text); }
.dot-exp { background: var(--tx-exp-bg); color: var(--tx-exp-text); }
.dot-trf { background: var(--tx-trf-bg); color: var(--tx-trf-text); }
.tx-main { flex: 1; min-width: 0; }
.tx-cat {
    font-size: 13px;
    font-weight: 500;
    color: var(--cf-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.tx-date { font-size: 11px; color: var(--cf-faint); margin-top: 2px; }
.tx-amount { text-align: right; flex-shrink: 0; }
.tx-amt-main { font-size: 15px; font-weight: 600; }
.amt-inc { color: var(--tx-inc); }
.amt-exp { color: var(--tx-exp); }
.amt-trf { color: var(--tx-trf); }
.tx-amt-sub { font-size: 10px; color: var(--cf-faint); margin-top: 2px; }
.tx-extra-col { flex: 1; min-width: 0; }
.ex-label {
    font-size: 9px;
    color: var(--cf-faint);
    text-transform: uppercase;
    letter-spacing: .05em;
    margin-bottom: 2px;
}
.ex-val {
    font-size: 12px;
    color: var(--cf-ink-2);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.ex-val.wrap {
    white-space: normal;
    word-break: break-word;
    line-height: 1.4;
}
.ex-divider { width: 1px; height: 30px; background: var(--tx-border); flex-shrink: 0; }

/* ── Botón eliminar (normal) ── */
.btn-del-row {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    border: 1px solid var(--cf-red-bd);
    background: var(--cf-red-bg);
    color: #dc2626;
    font-size: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: background .15s;
}
.btn-del-row:hover { background: var(--cf-red-bg); }

/* ── Botón tarjeta (móvil) ── */
.btn-card-info-row {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    border: 1px solid var(--cf-blue-bd);
    background: var(--cf-blue-bg);
    color: #3b82f6;
    font-size: 15px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: background .15s;
    line-height: 1;
}
.btn-card-info-row:hover { background: var(--cf-blue-bg); }

/* ── Botón bloqueado por antigüedad (móvil) ── */
.btn-locked-row {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    border: 1px solid var(--cf-border);
    background: var(--cf-surface-2);
    color: var(--cf-border-2);
    font-size: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: not-allowed;
    flex-shrink: 0;
}

/* ── Ruta de transferencia (móvil) ── */
.ex-route {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 11px;
    color: var(--cf-ink-2);
    flex-wrap: wrap;
}
.ex-route-arrow {
    color: var(--tx-trf);
    font-size: 12px;
    font-weight: 700;
    flex-shrink: 0;
}
.ex-route-name {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 70px;
}

/* ── Dots de posición ── */
.tx-dots {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    padding: 4px 0 3px;
}
.tx-dot-ind {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: var(--cf-border-2);
    transition: background .2s;
}
.tx-dot-ind.active { background: var(--cf-muted); }

/* ═══════════════════════════════════════════════
   TABLA DESKTOP — DISEÑO REFINADO
   ═══════════════════════════════════════════════ */
.tx-table-wrap { overflow-x: auto; }

.tx-desktop-card {
    background: var(--cf-surface);
    border: 1px solid var(--cf-border);
    border-radius: 16px;
    overflow: hidden;
    box-shadow:
        0 1px 2px rgba(0,0,0,.04),
        0 4px 16px rgba(0,0,0,.05);
}

.tx-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.tx-table thead tr {
    background: var(--cf-surface-2);
    border-bottom: 1px solid var(--cf-surface-3);
}
.tx-table thead th {
    padding: 11px 16px;
    text-align: left;
    font-size: 10.5px;
    font-weight: 600;
    color: var(--cf-faint);
    text-transform: uppercase;
    letter-spacing: .06em;
    white-space: nowrap;
}
.tx-table thead th:first-child { padding-left: 20px; }
.tx-table thead th:last-child  { padding-right: 20px; text-align: center; }

.tx-table tbody tr {
    border-bottom: 1px solid var(--cf-surface-3);
    transition: background .1s;
}
.tx-table tbody tr:last-child { border-bottom: none; }
.tx-table tbody tr:hover { background: var(--cf-surface-2); }

.tx-table td {
    padding: 13px 16px;
    color: var(--cf-ink-2);
    vertical-align: middle;
}
.tx-table td:first-child { padding-left: 20px; }
.tx-table td:last-child  { padding-right: 20px; text-align: center; }

.tx-table .tx-id {
    color: #c4c9d4;
    font-size: 11px;
    font-weight: 500;
    letter-spacing: .02em;
}
.tx-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 500;
}
.badge-inc { background: var(--tx-inc-bg); color: var(--tx-inc-text); }
.badge-exp { background: var(--tx-exp-bg); color: var(--tx-exp-text); }
.badge-trf { background: var(--tx-trf-bg); color: var(--tx-trf-text); }
.tx-table .amt-col { font-weight: 600; white-space: nowrap; }

.tx-table .tx-desc-cell {
    color: var(--cf-muted);
    max-width: 220px;
    word-break: break-word;
    white-space: normal;
    font-size: 12px;
    line-height: 1.5;
}
.tx-desc-empty { color: var(--cf-border-2); font-style: italic; font-size: 12px; }

.tx-route-wrap {
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.tx-route-line {
    display: flex;
    align-items: center;
    gap: 5px;
    font-size: 12px;
    color: var(--cf-ink-2);
}
.tx-route-dot-from,
.tx-route-dot-to {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    flex-shrink: 0;
}
.tx-route-dot-from { background: var(--tx-trf); }
.tx-route-dot-to   { background: #60a5fa; }
.tx-route-connector {
    display: flex;
    align-items: center;
    padding-left: 2.5px;
    height: 6px;
}
.tx-route-connector-line {
    width: 1px;
    height: 8px;
    background: var(--cf-blue-bd);
}
.tx-route-label {
    font-size: 9.5px;
    font-weight: 600;
    letter-spacing: .04em;
    text-transform: uppercase;
    color: var(--cf-faint);
    min-width: 20px;
}
.tx-route-name {
    color: var(--cf-ink-2);
    font-size: 12px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 150px;
}

.tx-account-name {
    font-size: 13px;
    color: var(--cf-ink-2);
}

/* ── Botones de acción en desktop ── */
.tx-table .btn-del-table {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    border: 1px solid var(--cf-red-bd);
    background: var(--cf-red-bg);
    color: #dc2626;
    font-size: 12px;
    cursor: pointer;
    transition: background .15s;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.tx-table .btn-del-table:hover { background: var(--cf-red-bg); }

.tx-table .btn-card-info-table {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    border: 1px solid var(--cf-blue-bd);
    background: var(--cf-blue-bg);
    color: #3b82f6;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    transition: background .15s;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
}
.tx-table .btn-card-info-table:hover { background: var(--cf-blue-bg); }

.tx-table .btn-locked-table {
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

/* ── Paginación ── */
.tx-pagination {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    flex-wrap: wrap;
}
.pag-btn {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    border: 1px solid var(--tx-border);
    background: var(--cf-surface);
    color: var(--cf-muted);
    font-size: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all .12s;
    text-decoration: none;
}
.pag-btn:hover { background: var(--cf-surface-3); color: var(--cf-ink); }
.pag-btn.active { background: var(--cf-btn-dark); color: #fff; border-color: var(--cf-ink-2); }
.pag-btn.disabled { opacity: .4; pointer-events: none; }

/* ── Modal ── */
.tx-modal-content {
    border: none;
    border-radius: 14px;
    box-shadow: 0 20px 60px rgba(0,0,0,.12);
}
.tx-modal-header {
    padding: 18px 24px 12px;
    border-bottom: 1px solid var(--cf-surface-3);
}
.tx-form-label {
    font-size: 12px !important;
    font-weight: 500 !important;
    color: var(--cf-muted) !important;
    text-transform: uppercase;
    letter-spacing: .04em;
    margin-bottom: 5px !important;
}
.tx-form-control {
    border: 1px solid var(--cf-border) !important;
    border-radius: 8px !important;
    font-size: 14px !important;
    padding: 8px 12px !important;
    background: var(--cf-surface-2) !important;
    transition: border-color .15s, background .15s;
}
.tx-form-control:focus {
    border-color: var(--cf-blue-bd) !important;
    background: var(--cf-surface) !important;
    box-shadow: 0 0 0 3px rgba(165,180,252,.15) !important;
}
.btn-add-cat {
    width: 42px;
    height: 42px;
    flex-shrink: 0;
    border: 1px dashed var(--cf-border-2);
    border-radius: 8px;
    background: var(--cf-surface-2);
    color: var(--cf-muted);
    font-size: 18px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all .15s;
}
.btn-add-cat:hover { border-color: var(--cf-faint); color: var(--cf-ink-2); }
.btn-save-tx {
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
.btn-save-tx:hover { background: var(--cf-btn-dark-h); }
.btn-save-tx:disabled { opacity: .7; cursor: not-allowed; }

/* ── Selector de tipo ── */
.tx-type-row {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 8px;
}
.tx-type-card {
    cursor: pointer;
    border-radius: 10px;
    border: 2px solid var(--cf-border);
    background: var(--cf-surface-2);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 12px 6px 10px;
    gap: 7px;
    transition: border-color .2s, background .2s, box-shadow .2s;
    user-select: none;
}
.tx-type-card:hover { background: var(--cf-surface-3); }
/* Icono: circulo con fondo de color */
.tx-type-icon {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: transform .15s;
}
.tx-type-card:hover .tx-type-icon { transform: scale(1.05); }
.tx-icon-inc { background: var(--tx-inc-bg);  color: var(--tx-inc); }
.tx-icon-exp { background: var(--tx-exp-bg);  color: var(--tx-exp); }
.tx-icon-trf { background: var(--tx-trf-bg);  color: var(--tx-trf); }
.tx-type-text { font-size: 12px; font-weight: 600; }
.income-card.selected   { border-color: var(--tx-inc); background: var(--tx-inc-bg); box-shadow: 0 0 0 3px rgba(29,158,117,.1); }
.expense-card.selected  { border-color: var(--tx-exp); background: var(--tx-exp-bg); box-shadow: 0 0 0 3px rgba(216,90,48,.1); }
.transfer-card.selected { border-color: var(--tx-trf); background: var(--tx-trf-bg); box-shadow: 0 0 0 3px rgba(59,130,246,.1); }

/* ── Cards de selección de cuenta ── */
.account-cards-grid {
    display: flex;
    flex-wrap: nowrap;
    gap: 7px;
    overflow-x: auto;
    padding-bottom: 4px;
    scrollbar-width: none;
    -ms-overflow-style: none;
}
.account-cards-grid::-webkit-scrollbar { display: none; }
.account-card-item {
    cursor: pointer;
    border-radius: 10px;
    border: 2px solid var(--cf-border);
    background: var(--cf-surface-2);
    padding: 10px 12px;
    transition: border-color .18s, background .18s, box-shadow .18s;
    user-select: none;
    position: relative;
    overflow: hidden;
    flex: 0 0 140px;   /* ancho fijo, nunca se encoge */
}
.account-card-item:hover {
    background: var(--cf-surface-3);
    border-color: var(--cf-border-2);
}
.account-card-item.selected {
    border-color: var(--cf-ink-2);
    background: var(--cf-surface-2);
    box-shadow: 0 0 0 3px rgba(55,65,81,.1);
}
/* Indicador de selección (esquina superior derecha) */
.account-card-item.selected::after {
    content: '';
    position: absolute;
    top: 6px;
    right: 6px;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--cf-btn-dark);
}
.acc-card-name {
    font-size: 12px;
    font-weight: 600;
    color: var(--cf-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    margin-bottom: 3px;
}
.acc-card-bal {
    font-size: 11px;
    color: var(--cf-muted);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.acc-card-cur {
    font-size: 9px;
    color: var(--cf-faint);
    text-transform: uppercase;
    letter-spacing: .05em;
    margin-top: 2px;
    font-weight: 600;
}
/* Variante para cuenta destino (borde azul cuando seleccionada) */
.account-card-item.selected-dest {
    border-color: var(--tx-trf);
    background: var(--tx-trf-bg);
    box-shadow: 0 0 0 3px rgba(59,130,246,.1);
}
.account-card-item.selected-dest::after {
    background: var(--tx-trf);
}
.account-card-empty {
    color: var(--cf-faint);
    font-size: 13px;
    padding: 10px 0;
    grid-column: 1 / -1;
}

/* ── Responsive: ocultar lista / tabla según pantalla ── */
.tx-mobile-list  { display: flex; flex-direction: column; gap: 2px; }
.tx-desktop-wrap { display: none; }

@media (min-width: 768px) {
    .tx-mobile-list  { display: none !important; }
    .tx-desktop-wrap { display: block !important; }
    .swipe-hint      { display: none !important; }
    #summary-bar     { grid-template-columns: 1fr 1fr 1fr; }
    .sum-val         { font-size: 18px; }
    .account-cards-grid { gap: 9px; }
    .account-card-item  { flex: 0 0 160px; }
}

/* ── Botón editar (móvil) ── */
.btn-edit-row {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    border: 1px solid var(--cf-blue-bd);
    background: var(--cf-blue-bg);
    color: #3b82f6;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    flex-shrink: 0;
    transition: background .15s;
}
.btn-edit-row:hover { background: var(--cf-blue-bg); }

/* ── Botón editar (desktop) ── */
.tx-table .btn-edit-table {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    border: 1px solid var(--cf-blue-bd);
    background: var(--cf-blue-bg);
    color: #3b82f6;
    cursor: pointer;
    transition: background .15s;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.tx-table .btn-edit-table:hover { background: var(--cf-blue-bg); }

/* ── Grupo de botones de acción ── */
.tx-btn-group {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
}

/* ── Badge de "editable" en el panel extra móvil ── */
.tx-edit-badge {
    font-size: 9px;
    padding: 2px 6px;
    border-radius: 20px;
    background: var(--cf-blue-bg);
    color: #3b82f6;
    border: 1px solid var(--cf-blue-bd);
    white-space: nowrap;
    align-self: flex-start;
    margin-top: 2px;
}

</style>

<!-- ============================================ -->
<!-- JAVASCRIPT                                   -->
<!-- ============================================ -->
<script src="assets/js/modules/transactions.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/transactions.js') ?>"></script>
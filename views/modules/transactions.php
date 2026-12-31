<?php
// views/modules/transactions.php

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
                    <label class="filter-label" for="filter-search">Buscar</label>
                    <div style="position:relative">
                        <input type="text" id="filter-search" maxlength="100" class="filter-input" placeholder="Descripción, cuenta o categoría…">
                        <button id="clearSearchBtn" style="display:none;position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--cf-muted);font-size:14px;padding:2px 4px">✕</button>
                    </div>
                </div>
                <div>
                    <label class="filter-label" for="filter-account">Cuenta</label>
                    <select id="filter-account" class="filter-input">
                        <option value="">Todas las cuentas</option>
                    </select>
                </div>
                <div>
                    <label class="filter-label" for="filter-type">Tipo</label>
                    <select id="filter-type" class="filter-input">
                        <option value="">Todos</option>
                        <option value="income">Ingresos</option>
                        <option value="expense">Gastos</option>
                        <option value="transfer">Transferencias</option>
                    </select>
                </div>
                <div>
                    <label class="filter-label" for="filter-category">Categoría</label>
                    <select id="filter-category" class="filter-input">
                        <option value="">Todas las categorías</option>
                    </select>
                </div>
                <div>
                    <label class="filter-label" for="filter-date-from">Desde</label>
                    <input type="date" id="filter-date-from" class="filter-input">
                </div>
                <div>
                    <label class="filter-label" for="filter-date-to">Hasta</label>
                    <input type="date" id="filter-date-to" class="filter-input">
                </div>
                <div>
                    <label class="filter-label" for="filter-min-amount">Monto mín.</label>
                    <input type="number" step="0.01" id="filter-min-amount" class="filter-input" placeholder="0.00">
                </div>
                <div>
                    <label class="filter-label" for="filter-max-amount">Monto máx.</label>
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
            <select id="limitSelect" class="filter-input" aria-label="Registros por página" style="width:auto;padding:5px 10px;font-size:12px">
                <option value="10">10</option>
                <option value="25">25</option>
                <option value="50">50</option>
                <option value="100">100</option>
            </select>
            <span id="records-info" style="font-size:12px;color:var(--cf-muted)" aria-live="polite"></span>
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
                <h2 class="modal-title h5" style="font-size:16px;font-weight:500">Nueva Transacción</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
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
                    <div class="account-cards-grid" id="account-cards-origin" role="group" aria-labelledby="labelAccountOrigin" tabindex="0">
                        <div style="color:var(--cf-faint);font-size:13px;padding:10px 0">Cargando cuentas…</div>
                    </div>
                    <input type="hidden" id="modal-account-id">
                </div>

                <!-- ── Cuenta destino (cards — solo transferencia) ── -->
                <div class="mb-3 d-none" id="transferToDiv">
                    <label class="form-label tx-form-label" id="labelAccountDest">Cuenta destino</label>
                    <div class="account-cards-grid" id="account-cards-dest" role="group" aria-labelledby="labelAccountDest" tabindex="0"></div>
                    <input type="hidden" id="modal-transfer-to">
                </div>

                <!-- ── Categoría (oculta en transferencias) ── -->
                <div class="mb-3" id="categoryDiv">
                    <label class="form-label tx-form-label" for="modal-category-id">Categoría</label>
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
                    <label class="form-label tx-form-label" for="modal-amount">Monto</label>
                    <input type="number" step="0.01" id="modal-amount" class="form-control tx-form-control" placeholder="0.00">
                </div>
                <div class="mb-3 d-none" id="modal-equiv-div">
                    <label class="form-label tx-form-label" id="modal-equiv-label" for="modal-equiv">Equivalente en RD$</label>
                    <input type="number" step="0.01" id="modal-equiv" class="form-control tx-form-control" placeholder="0.00">
                </div>

                <div class="form-check mb-3 d-none" id="modal-tax-div">
                    <input type="checkbox" class="form-check-input" id="modal-tax">
                    <label class="form-check-label" for="modal-tax">Agregar cobro de impuesto (0.20 % DGII)</label>
                    <div class="form-text">Se anota como un gasto aparte. Entre tus propias cuentas no se cobra.</div>
                </div>

                <!-- Descripción -->
                <div class="mb-1">
                    <label class="form-label tx-form-label" for="modal-description">Descripción <span style="font-weight:400;color:var(--cf-faint)">(opcional)</span></label>
                    <textarea id="modal-description" maxlength="255" class="form-control tx-form-control" rows="2"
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
                <h2 class="modal-title h5" style="font-size:15px;font-weight:500">Nueva Categoría</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <div class="mb-3">
                    <label class="form-label tx-form-label" for="quickCategoryName">Nombre</label>
                    <input type="text" id="quickCategoryName" maxlength="100" class="form-control tx-form-control" placeholder="Ej: Transporte…">
                </div>
                <div class="mb-1">
                    <label class="form-label tx-form-label" for="quickCategoryType">Tipo</label>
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
                <h2 class="modal-title h5" style="font-size:16px;font-weight:500">
                    Editar Transacción
                    <span id="edit-tx-id-badge" style="font-size:12px;color:var(--cf-faint);font-weight:400;margin-left:6px"></span>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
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
                    <div class="account-cards-grid" id="edit-account-cards-origin" role="group" aria-labelledby="edit-labelAccountOrigin" tabindex="0"></div>
                    <input type="hidden" id="edit-modal-account-id">
                </div>

                <!-- Cuenta destino (solo transferencia) -->
                <div class="mb-3 d-none" id="edit-transferToDiv">
                    <label class="form-label tx-form-label" id="edit-labelAccountDest">Cuenta destino</label>
                    <div class="account-cards-grid" id="edit-account-cards-dest" role="group" aria-labelledby="edit-labelAccountDest" tabindex="0"></div>
                    <input type="hidden" id="edit-modal-transfer-to">
                </div>

                <!-- Categoría -->
                <div class="mb-3" id="edit-categoryDiv">
                    <label class="form-label tx-form-label" for="edit-modal-category-id">Categoría</label>
                    <select id="edit-modal-category-id" class="form-control tx-form-control">
                        <option value="">Seleccionar categoría</option>
                    </select>
                </div>

                <!-- Monto -->
                <div class="mb-3">
                    <label class="form-label tx-form-label" for="edit-modal-amount">Monto</label>
                    <input type="number" step="0.01" id="edit-modal-amount" class="form-control tx-form-control" placeholder="0.00">
                </div>
                <div class="mb-3 d-none" id="edit-modal-equiv-div">
                    <label class="form-label tx-form-label" id="edit-modal-equiv-label" for="edit-modal-equiv">Equivalente en RD$</label>
                    <input type="number" step="0.01" id="edit-modal-equiv" class="form-control tx-form-control" placeholder="0.00">
                </div>

                <!-- Fecha -->
                <div class="mb-3">
                    <label class="form-label tx-form-label" for="edit-modal-date">Fecha</label>
                    <input type="date" id="edit-modal-date" class="form-control tx-form-control">
                </div>

                <!-- Descripción -->
                <div class="mb-1">
                    <label class="form-label tx-form-label" for="edit-modal-description">
                        Descripción <span style="font-weight:400;color:var(--cf-faint)">(opcional)</span>
                    </label>
                    <textarea id="edit-modal-description" maxlength="255" class="form-control tx-form-control" rows="2"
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

<!-- ============================================ -->
<!-- JAVASCRIPT                                   -->
<!-- ============================================ -->
<script src="<?= asset('assets/js/modules/transactions.js') ?>"></script>
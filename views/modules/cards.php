<?php
// views/modules/cards.php - Tarjetas de crédito (las de débito antiguas se siguen mostrando)

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
?>

<div class="cf-bar">
    <div class="cf-bar-stats">
        <div class="cf-stat"><small><i class="fas fa-coins" aria-hidden="true"></i> Deuda DOP</small><b class="is-danger" id="sum-dop">—</b></div>
        <div class="cf-stat"><small><i class="fas fa-dollar-sign" aria-hidden="true"></i> Deuda USD</small><b class="is-danger" id="sum-usd">—</b></div>
        <div class="cf-stat"><small><i class="fas fa-credit-card" aria-hidden="true"></i> Tarjetas</small><b id="sum-count">—</b></div>
        <div class="cf-stat"><small><i class="fas fa-calendar-day" aria-hidden="true"></i> Próximo pago</small><b id="sum-next">—</b></div>
    </div>
    <button class="cf-bar-btn" data-bs-toggle="modal" data-bs-target="#createCardModal"><i class="fas fa-plus" aria-hidden="true"></i> Nueva tarjeta</button>
</div>

<?php if (!in_array('debit_card', (array) ($prefs['closed'] ?? []), true)): // se cierra para siempre (lib/prefs.php) ?>
<div class="cc-note" id="debit-note">
    <span class="cc-note-icon"><i class="fas fa-circle-info" aria-hidden="true"></i></span>
    <div>
        <strong>¿Tu tarjeta es de débito?</strong>
        No hace falta agregarla aquí, porque el dinero sale de tu cuenta. Agrega en <a href="?module=accounts">Cuentas</a>
        la cuenta a la que está asociada y registra ahí sus movimientos.
    </div>
    <button type="button" class="cc-note-close" aria-label="Cerrar este aviso y no volver a mostrarlo" title="No volver a mostrar"><i class="fas fa-times" aria-hidden="true"></i></button>
</div>
<?php endif; ?>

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
        <button class="detail-tab active" onclick="switchTab(event,'tab-cycle')">Corte y pago</button>
        <button class="detail-tab" onclick="switchTab(event,'tab-history')">Últimos movimientos</button>
    </div>
    <div id="tab-cycle">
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
                <h2 class="modal-title h5"><i class="fas fa-plus-circle"></i> Nueva tarjeta de crédito</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label" for="card-name">Nombre de la tarjeta</label>
                    <input type="text" id="card-name" maxlength="100" class="form-control" placeholder="Ej: Visa Platinum" required>
                </div>
                <p class="cc-hint">Solo de crédito. Las compras con débito se registran en la cuenta asociada a esa tarjeta.</p>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="card-limit-usd">Límite (USD)</label>
                        <input type="number" step="0.01" id="card-limit-usd" class="form-control" placeholder="Opcional">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="card-limit-dop">Límite (DOP)</label>
                        <input type="number" step="0.01" id="card-limit-dop" class="form-control" placeholder="Opcional">
                    </div>
                </div>
                <div class="row cc-dates-fields d-none">
                    <div class="col-6 mb-3">
                        <span class="form-label d-block" id="card-cut-label">Día de corte</span>
                        <input type="hidden" id="card-cut-day">
                        <button type="button" class="form-control cc-daybtn" id="card-cut-btn" data-day-for="card-cut-day"
                                aria-controls="card-daygrid" aria-expanded="false" aria-describedby="card-cut-label">Elegir día</button>
                    </div>
                    <div class="col-6 mb-3">
                        <span class="form-label d-block" id="card-due-label">Día límite de pago</span>
                        <input type="hidden" id="card-due-day">
                        <button type="button" class="form-control cc-daybtn" id="card-due-btn" data-day-for="card-due-day"
                                aria-controls="card-daygrid" aria-expanded="false" aria-describedby="card-due-label">Elegir día</button>
                    </div>
                    <div class="col-12"><div class="cc-daygrid d-none" id="card-daygrid" role="group"></div></div>
                    <div class="col-12"><p class="cc-hint">Salen en tu estado de cuenta. Con ellas ves el balance al corte y recibes avisos.</p></div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="card-initial-usd">Deuda actual (USD)</label>
                        <input type="number" step="0.01" min="0" id="card-initial-usd" class="form-control" placeholder="0.00">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="card-initial-dop">Deuda actual (DOP)</label>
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
                <h2 class="modal-title h5"><i class="fas fa-pencil-alt me-2"></i>Editar Tarjeta</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="edit-card-id">
                <div class="mb-3">
                    <label class="form-label" for="edit-card-name">Nombre de la tarjeta</label>
                    <input type="text" id="edit-card-name" maxlength="100" class="form-control" placeholder="Ej: Visa Platinum" required>
                </div>
                <div class="mb-3 d-none" id="edit-color-wrap">
                    <span class="form-label d-block" id="edit-color-label">Color de la tarjeta</span>
                    <input type="hidden" id="edit-card-color">
                    <div class="cc-colors" id="edit-colors" role="group" aria-labelledby="edit-color-label"></div>
                </div>
                <div class="mb-3 d-none" id="edit-type-wrap">
                    <label class="form-label" for="edit-card-type">Tipo</label>
                    <select id="edit-card-type" class="form-control" required>
                        <option value="debit_card">Débito (como está)</option>
                        <option value="credit_card">Tarjeta de Crédito</option>
                    </select>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="edit-card-limit-usd">Límite (USD)</label>
                        <input type="number" step="0.01" id="edit-card-limit-usd" class="form-control" placeholder="Opcional">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="edit-card-limit-dop">Límite (DOP)</label>
                        <input type="number" step="0.01" id="edit-card-limit-dop" class="form-control" placeholder="Opcional">
                    </div>
                </div>
                <div class="row cc-dates-fields d-none">
                    <div class="col-6 mb-3">
                        <span class="form-label d-block" id="edit-card-cut-label">Día de corte</span>
                        <input type="hidden" id="edit-card-cut-day">
                        <button type="button" class="form-control cc-daybtn" id="edit-card-cut-btn" data-day-for="edit-card-cut-day"
                                aria-controls="edit-card-daygrid" aria-expanded="false" aria-describedby="edit-card-cut-label">Elegir día</button>
                    </div>
                    <div class="col-6 mb-3">
                        <span class="form-label d-block" id="edit-card-due-label">Día límite de pago</span>
                        <input type="hidden" id="edit-card-due-day">
                        <button type="button" class="form-control cc-daybtn" id="edit-card-due-btn" data-day-for="edit-card-due-day"
                                aria-controls="edit-card-daygrid" aria-expanded="false" aria-describedby="edit-card-due-label">Elegir día</button>
                    </div>
                    <div class="col-12"><div class="cc-daygrid d-none" id="edit-card-daygrid" role="group"></div></div>
                    <div class="col-12"><p class="cc-hint">Salen en tu estado de cuenta. Con ellas ves el balance al corte y recibes avisos.</p></div>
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
                <h2 class="modal-title h5"><i class="fas fa-shopping-cart"></i> Registrar Gasto</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="expense-card-id">
                <div class="mb-3">
                    <label class="form-label" for="expense-currency">Moneda del gasto</label>
                    <select id="expense-currency" class="form-control" required>
                        <option value="DOP">DOP - Peso Dominicano</option>
                        <option value="USD">USD - Dólar Americano</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="expense-amount">Monto</label>
                    <input type="number" step="0.01" id="expense-amount" class="form-control" placeholder="0.00" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="expense-category">Categoría</label>
                    <select id="expense-category" class="form-control">
                        <option value="">Seleccionar categoría</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="expense-date">Fecha</label>
                    <input type="date" id="expense-date" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="expense-description">Descripción</label>
                    <textarea id="expense-description" maxlength="255" class="form-control" rows="2" placeholder="Opcional"></textarea>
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
                <h2 class="modal-title h5">
                    <i class="fas fa-tag me-2" style="color:var(--credit-mid);"></i>
                    Devolución / Cashback
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="credit-card-id">
                <div class="alert" style="background:var(--credit-light);border:1px solid var(--cf-green-bd);color:var(--credit-text);font-size:13px;">
                    <i class="fas fa-info-circle me-1"></i>
                    Registra devoluciones de comercios o cashback del banco. Reduce el saldo de la tarjeta <strong>sin debitar ninguna cuenta</strong>.
                </div>
                <div class="mb-3">
                    <label class="form-label" for="credit-currency">Moneda</label>
                    <select id="credit-currency" class="form-control" required>
                        <option value="DOP">DOP - Peso Dominicano</option>
                        <option value="USD">USD - Dólar Americano</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="credit-amount">Monto</label>
                    <input type="number" step="0.01" id="credit-amount" class="form-control" placeholder="0.00" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="credit-category">Categoría</label>
                    <select id="credit-category" class="form-control">
                        <option value="">Seleccionar categoría</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="credit-date">Fecha</label>
                    <input type="date" id="credit-date" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="credit-description">Descripción</label>
                    <textarea id="credit-description" maxlength="255" class="form-control" rows="2" placeholder="Ej: Cashback Visa, Devolución Amazon..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn" id="btn-add-credit"
                        style="background:var(--cf-teal-solid);color:#fff;border:none;">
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
                <h2 class="modal-title h5"><i class="fas fa-money-bill-wave"></i> Pagar Tarjeta</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="pay-card-id">
                <div class="alert alert-info">
                    <small><i class="fas fa-info-circle"></i> Elige la cuenta de origen (RD$ o US$). Lo que pagues en la misma moneda de la cuenta se descuenta 1 a 1; si pagas en otra moneda, te pediremos cuánto se debita de la cuenta.</small>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="pay-account">Cuenta de origen</label>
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
                        <label for="pay-dop">Monto a pagar en DOP</label>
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
                            <label for="pay-usd">Monto a pagar en USD</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" step="0.01" id="pay-usd" class="form-control" placeholder="0.00" value="0">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="mb-3 d-none" id="pay-equiv-div">
                    <label class="form-label" id="pay-equiv-label" for="pay-equiv">Monto a debitar de la cuenta</label>
                    <div class="input-group">
                        <span class="input-group-text" id="pay-equiv-sym">RD$</span>
                        <input type="number" step="0.01" id="pay-equiv" class="form-control" placeholder="0.00" value="0">
                    </div>
                    <small class="text-muted" id="pay-equiv-help">Cuánto sale de tu cuenta para cubrir ese pago, porque está en otra moneda.</small>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="pay-date">Fecha de pago</label>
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
                <h2 class="modal-title h5" style="font-size:15px;font-weight:500;color:#fff;">
                    <i class="fas fa-history me-2" style="opacity:.8"></i>
                    Historial — <span id="history-card-name" style="font-weight:700;"></span>
                </h2>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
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
                            <label class="hist-filter-label" for="filter-date-from">Fecha desde</label>
                            <input type="date" id="filter-date-from" class="hist-filter-input">
                        </div>
                        <div>
                            <label class="hist-filter-label" for="filter-date-to">Fecha hasta</label>
                            <input type="date" id="filter-date-to" class="hist-filter-input">
                        </div>
                        <div>
                            <label class="hist-filter-label" for="filter-type">Tipo</label>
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

<script src="<?= asset('assets/js/modules/cards.js') ?>"></script>

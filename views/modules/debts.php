<?php
// views/modules/debts.php
$ajax_url = 'ajax/debts.php';
?>

<!-- ============================================ -->
<!-- MÓDULO DE DEUDAS — DISEÑO LIMPIO             -->
<!-- ============================================ -->
<div id="debts-module">

    <!-- ── Barra superior ── -->
    <div class="cf-bar">
        <div class="cf-bar-stats">
            <div class="cf-stat is-wide"><small><i class="fas fa-hand-holding-usd" aria-hidden="true"></i> Por pagar</small><b class="is-danger" id="debt-st-pending-amount">—</b></div>
            <div class="cf-stat"><small><i class="fas fa-list-ul" aria-hidden="true"></i> Deudas</small><b id="debt-st-total">—</b></div>
            <div class="cf-stat"><small><i class="fas fa-hourglass-half" aria-hidden="true"></i> Pendientes</small><b id="debt-st-pending">—</b></div>
        </div>
        <button class="cf-bar-btn" data-bs-toggle="modal" data-bs-target="#debtModal"><i class="fas fa-plus" aria-hidden="true"></i> Registrar deuda</button>
    </div>

    <div class="cf-section-label">Mis deudas</div>

    <!-- ── Lista de deudas ── -->
    <div id="debts-list-container" data-paginate="8" data-paginate-items=".db-grid > *">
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
                <h2 class="modal-title h5" style="font-size:16px;font-weight:500">Registrar Nueva Deuda</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <div class="mb-3">
                    <label class="db-form-label" for="debt-creditor">Acreedor</label>
                    <input type="text" id="debt-creditor" maxlength="150" class="form-control db-form-control"
                           placeholder="Ej: Banco Popular, Préstamo personal">
                </div>
                <div class="mb-3">
                    <label class="db-form-label" for="debt-total">Monto Total (RD$)</label>
                    <input type="number" step="0.01" id="debt-total" class="form-control db-form-control" placeholder="0.00">
                </div>
                <div class="mb-3">
                    <label class="db-form-label" for="debt-interest">Tasa de interés anual (%) <span style="font-weight:400;color:var(--cf-faint)">opcional</span></label>
                    <input type="number" step="0.01" id="debt-interest" class="form-control db-form-control" placeholder="0">
                </div>
                <div class="mb-1">
                    <label class="db-form-label" for="debt-due-date">Fecha de Vencimiento</label>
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
                    <h2 class="modal-title h5" style="font-size:16px;font-weight:500" id="history-creditor-name">Historial</h2>
                    <div style="font-size:12px;color:var(--cf-faint);margin-top:2px">Pagos registrados</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">

                <!-- Resumen rápido -->
                <div id="history-summary-bar" style="display:none;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-bottom:18px">
                    <div class="db-sum-card">
                        <div class="db-sum-label">Total pagado</div>
                        <div class="db-sum-val" style="color:var(--cf-income)" id="hist-total-paid">—</div>
                    </div>
                    <div class="db-sum-card">
                        <div class="db-sum-label">Pagos</div>
                        <div class="db-sum-val" style="color:var(--cf-ink-2)" id="hist-count">—</div>
                    </div>
                    <div class="db-sum-card">
                        <div class="db-sum-label">Promedio</div>
                        <div class="db-sum-val" style="color:var(--cf-transfer)" id="hist-avg">—</div>
                    </div>
                </div>

                <!-- Filtros -->
                <div class="db-hist-filters">
                    <div>
                        <label class="db-form-label" for="history-date-from">Desde</label>
                        <input type="date" id="history-date-from" class="db-form-control">
                    </div>
                    <div>
                        <label class="db-form-label" for="history-date-to">Hasta</label>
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

<!-- ============================================ -->
<!-- JAVASCRIPT                                   -->
<!-- ============================================ -->
<script src="<?= asset('assets/js/modules/debts.js') ?>"></script>
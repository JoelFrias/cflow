<?php
// views/modules/accounts.php

$stmt = $pdo->query("SELECT * FROM currencies ORDER BY code");
$currencies = $stmt->fetchAll();
?>

<!-- ============================================ -->
<!-- MÓDULO DE CUENTAS — DISEÑO LIMPIO            -->
<!-- ============================================ -->
<div id="accounts-module">

    <!-- ── Balance total ── -->
    <div class="cf-bar">
        <div class="cf-bar-stats">
            <div class="cf-stat is-wide"><small><i class="fas fa-wallet" aria-hidden="true"></i> Balance total</small><b id="balance-total-value">—</b></div>
            <div class="cf-stat"><small><i class="fas fa-dollar-sign" aria-hidden="true"></i> En dólares</small><b id="balance-total-usd">—</b></div>
            <div class="cf-stat"><small><i class="fas fa-layer-group" aria-hidden="true"></i> Cuentas</small><b id="acc-count">—</b></div>
        </div>
        <button class="cf-bar-btn" data-bs-toggle="modal" data-bs-target="#createAccountModal"><i class="fas fa-plus" aria-hidden="true"></i> Nueva cuenta</button>
    </div>

    <div class="cf-section-label">Mis cuentas</div>

    <!-- ── Grid de cuentas ── -->
    <div id="accounts-list">
        <div class="cf-loading"><div class="spinner-border spinner-border-sm text-secondary" role="status"></div>Cargando cuentas…</div>
    </div>

</div>

<!-- ============================================ -->
<!-- MODAL: CREAR CUENTA                          -->
<!-- ============================================ -->
<div class="modal fade" id="createAccountModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content acc-modal-content">
            <div class="modal-header acc-modal-header">
                <h2 class="modal-title h5" style="font-size:16px;font-weight:500">Nueva Cuenta</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <div class="mb-3">
                    <label class="acc-form-label" for="acc-name">Nombre</label>
                    <input type="text" id="acc-name" maxlength="100" class="form-control acc-form-control"
                           placeholder="Ej: Banco Popular, Efectivo Casa, PayPal">
                </div>
                <div class="mb-3">
                    <label class="acc-form-label" for="acc-type">Tipo</label>
                    <select id="acc-type" class="form-control acc-form-control">
                        <option value="cash">Efectivo</option>
                        <option value="bank">Cuenta Bancaria</option>
                        <option value="wallet">Wallet Digital</option>
                    </select>
                    <div style="font-size:11px;color:var(--cf-faint);margin-top:4px">Las tarjetas se gestionan en el módulo "Tarjetas"</div>
                </div>
                <div class="mb-3">
                    <label class="acc-form-label" for="acc-currency">Moneda</label>
                    <select id="acc-currency" class="form-control acc-form-control">
                        <?php foreach($currencies as $cur): ?>
                        <option value="<?= htmlspecialchars($cur['code']) ?>">
                            <?= htmlspecialchars($cur['name']) ?> (<?= htmlspecialchars($cur['symbol']) ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-1">
                    <label class="acc-form-label" for="acc-balance">Saldo inicial</label>
                    <input type="number" step="0.01" id="acc-balance" class="form-control acc-form-control" value="0">
                </div>
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn-save-acc" id="btn-create-account">
                    <span id="btn-create-text">Crear Cuenta</span>
                    <span id="btn-create-spinner" class="spinner-border spinner-border-sm d-none" role="status"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: EDITAR CUENTA                         -->
<!-- ============================================ -->
<div class="modal fade" id="editAccountModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content acc-modal-content">
            <div class="modal-header acc-modal-header">
                <h2 class="modal-title h5" style="font-size:16px;font-weight:500">Editar Cuenta</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <input type="hidden" id="edit-account-id">
                <div class="mb-3">
                    <label class="acc-form-label" for="edit-acc-name">Nombre</label>
                    <input type="text" id="edit-acc-name" maxlength="100" class="form-control acc-form-control">
                </div>
                <div class="mb-3">
                    <label class="acc-form-label" for="edit-acc-type">Tipo</label>
                    <select id="edit-acc-type" class="form-control acc-form-control">
                        <option value="cash">Efectivo</option>
                        <option value="bank">Cuenta Bancaria</option>
                        <option value="wallet">Wallet Digital</option>
                    </select>
                </div>
                <div class="mb-1">
                    <label class="acc-form-label" for="edit-acc-currency">Moneda</label>
                    <select id="edit-acc-currency" class="form-control acc-form-control">
                        <?php foreach($currencies as $cur): ?>
                        <option value="<?= htmlspecialchars($cur['code']) ?>">
                            <?= htmlspecialchars($cur['name']) ?> (<?= htmlspecialchars($cur['symbol']) ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn-save-acc" id="btn-update-account">
                    <span id="btn-update-text">Guardar Cambios</span>
                    <span id="btn-update-spinner" class="spinner-border spinner-border-sm d-none" role="status"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: HISTORIAL DE CUENTA                   -->
<!-- ============================================ -->
<div class="modal fade" id="accountHistoryModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content acc-modal-content">
            <div class="modal-header acc-modal-header">
                <div>
                    <h2 class="modal-title h5" style="font-size:16px;font-weight:500" id="acc-history-name">Historial</h2>
                    <div style="font-size:12px;color:var(--cf-faint);margin-top:2px">Transacciones de la cuenta</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <input type="hidden" id="acc-history-id">

                <!-- Resumen rápido -->
                <div id="acc-history-summary" style="display:none;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-bottom:18px">
                    <div class="acc-sum-card">
                        <div class="acc-sum-label">Ingresos</div>
                        <div class="acc-sum-val" style="color:var(--cf-income)" id="acc-summary-income">—</div>
                    </div>
                    <div class="acc-sum-card">
                        <div class="acc-sum-label">Egresos</div>
                        <div class="acc-sum-val" style="color:var(--cf-expense)" id="acc-summary-expense">—</div>
                    </div>
                    <div class="acc-sum-card">
                        <div class="acc-sum-label">Neto del período</div>
                        <div class="acc-sum-val" id="acc-summary-net">—</div>
                    </div>
                </div>

                <!-- Filtros -->
                <div class="acc-history-filters">
                    <div>
                        <label class="acc-form-label" for="acc-filter-date-from">Desde</label>
                        <input type="date" id="acc-filter-date-from" class="acc-form-control">
                    </div>
                    <div>
                        <label class="acc-form-label" for="acc-filter-date-to">Hasta</label>
                        <input type="date" id="acc-filter-date-to" class="acc-form-control">
                    </div>
                    <div>
                        <label class="acc-form-label" for="acc-filter-type">Tipo</label>
                        <select id="acc-filter-type" class="acc-form-control">
                            <option value="">Todos</option>
                            <option value="income">Ingreso</option>
                            <option value="expense">Gasto</option>
                            <option value="transfer">Transferencia</option>
                        </select>
                    </div>
                    <div style="display:flex;align-items:flex-end">
                        <button class="btn-apply-hist" id="btn-acc-apply-filters">Aplicar</button>
                    </div>
                </div>

                <!-- Hint móvil -->
                <div class="acc-swipe-hint" id="accSwipeHint" style="display:none">
                    Desliza cada fila → para ver más
                </div>

                <!-- Contenido -->
                <div id="acc-history-container">
                    <div class="acc-loading">
                        <div class="spinner-border spinner-border-sm text-secondary" role="status"></div>
                        <span>Cargando transacciones…</span>
                    </div>
                </div>

                <!-- Paginación + contador -->
                <div id="acc-history-count" style="font-size:11px;color:var(--cf-faint);text-align:right;margin-top:8px"></div>
                <div id="acc-pagination" style="margin-top:10px"></div>
            </div>
            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: ESTADO DE CUENTA                      -->
<!-- ============================================ -->
<div class="modal fade" id="statementModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:460px">
        <div class="modal-content acc-modal-content">

            <div class="modal-header acc-modal-header">
                <div>
                    <h2 class="modal-title h5" style="font-size:16px;font-weight:600;color:var(--cf-ink)">
                        Estado de Cuenta
                    </h2>
                    <div style="font-size:12px;color:var(--cf-faint);margin-top:2px" id="stmt-account-label">—</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body" style="padding:20px 24px">
                <input type="hidden" id="stmt-account-id">

                <!-- Instrucción -->
                <p class="stmt-hint">
                    Selecciona el mes y año para generar el estado. Puedes agregar
                    varios períodos y se abrirá un PDF por cada uno.
                </p>

                <!-- Lista de períodos -->
                <div id="stmt-periods-list"></div>

                <!-- Botón agregar -->
                <button class="stmt-btn-add" id="btn-stmt-add-period" type="button">
                    <span style="font-size:15px;line-height:1">+</span>
                    Agregar otro período
                </button>
            </div>

            <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border);gap:8px">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="stmt-btn-generate" id="btn-stmt-generate">
                    <span id="stmt-gen-text">&#128196; Generar PDF(s)</span>
                    <span id="stmt-gen-spinner" class="spinner-border spinner-border-sm d-none" role="status"></span>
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
<script src="<?= asset('assets/js/modules/accounts.js') ?>"></script>
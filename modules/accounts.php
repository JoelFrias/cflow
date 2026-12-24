<?php
// modules/accounts.php

$stmt = $pdo->query("SELECT * FROM currencies ORDER BY code");
$currencies = $stmt->fetchAll();
?>

<!-- ============================================ -->
<!-- MÓDULO DE CUENTAS — DISEÑO LIMPIO            -->
<!-- ============================================ -->
<div id="accounts-module">

    <!-- ── Balance total ── -->
    <div class="acc-total-bar">
        <div>
            <div class="acc-total-label">Balance Total</div>
            <div class="acc-total-value" id="balance-total-value">—</div>
        </div>
        <button class="btn-new-acc" data-bs-toggle="modal" data-bs-target="#createAccountModal">
            <span style="font-size:16px;line-height:1">+</span> Nueva Cuenta
        </button>
    </div>

    <!-- ── Grid de cuentas ── -->
    <div id="accounts-list">
        <div class="acc-loading">
            <div class="spinner-border spinner-border-sm text-secondary" role="status"></div>
            <span>Cargando cuentas…</span>
        </div>
    </div>

</div>

<!-- ============================================ -->
<!-- MODAL: CREAR CUENTA                          -->
<!-- ============================================ -->
<div class="modal fade" id="createAccountModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content acc-modal-content">
            <div class="modal-header acc-modal-header">
                <h5 class="modal-title" style="font-size:16px;font-weight:500">Nueva Cuenta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <div class="mb-3">
                    <label class="acc-form-label">Nombre</label>
                    <input type="text" id="acc-name" class="form-control acc-form-control"
                           placeholder="Ej: Banco Popular, Efectivo Casa, PayPal">
                </div>
                <div class="mb-3">
                    <label class="acc-form-label">Tipo</label>
                    <select id="acc-type" class="form-control acc-form-control">
                        <option value="cash">Efectivo</option>
                        <option value="bank">Cuenta Bancaria</option>
                        <option value="wallet">Wallet Digital</option>
                    </select>
                    <div style="font-size:11px;color:var(--cf-faint);margin-top:4px">Las tarjetas se gestionan en el módulo "Tarjetas"</div>
                </div>
                <div class="mb-3">
                    <label class="acc-form-label">Moneda</label>
                    <select id="acc-currency" class="form-control acc-form-control">
                        <?php foreach($currencies as $cur): ?>
                        <option value="<?= htmlspecialchars($cur['code']) ?>">
                            <?= htmlspecialchars($cur['name']) ?> (<?= htmlspecialchars($cur['symbol']) ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-1">
                    <label class="acc-form-label">Saldo inicial</label>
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
                <h5 class="modal-title" style="font-size:16px;font-weight:500">Editar Cuenta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <input type="hidden" id="edit-account-id">
                <div class="mb-3">
                    <label class="acc-form-label">Nombre</label>
                    <input type="text" id="edit-acc-name" class="form-control acc-form-control">
                </div>
                <div class="mb-3">
                    <label class="acc-form-label">Tipo</label>
                    <select id="edit-acc-type" class="form-control acc-form-control">
                        <option value="cash">Efectivo</option>
                        <option value="bank">Cuenta Bancaria</option>
                        <option value="wallet">Wallet Digital</option>
                    </select>
                </div>
                <div class="mb-1">
                    <label class="acc-form-label">Moneda</label>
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
                    <h5 class="modal-title" style="font-size:16px;font-weight:500" id="acc-history-name">Historial</h5>
                    <div style="font-size:12px;color:var(--cf-faint);margin-top:2px">Transacciones de la cuenta</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:20px 24px">
                <input type="hidden" id="acc-history-id">

                <!-- Resumen rápido -->
                <div id="acc-history-summary" style="display:none;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-bottom:18px">
                    <div class="acc-sum-card">
                        <div class="acc-sum-label">Ingresos</div>
                        <div class="acc-sum-val" style="color:#1D9E75" id="acc-summary-income">—</div>
                    </div>
                    <div class="acc-sum-card">
                        <div class="acc-sum-label">Egresos</div>
                        <div class="acc-sum-val" style="color:#D85A30" id="acc-summary-expense">—</div>
                    </div>
                    <div class="acc-sum-card">
                        <div class="acc-sum-label">Neto del período</div>
                        <div class="acc-sum-val" id="acc-summary-net">—</div>
                    </div>
                </div>

                <!-- Filtros -->
                <div class="acc-history-filters">
                    <div>
                        <label class="acc-form-label">Desde</label>
                        <input type="date" id="acc-filter-date-from" class="acc-form-control">
                    </div>
                    <div>
                        <label class="acc-form-label">Hasta</label>
                        <input type="date" id="acc-filter-date-to" class="acc-form-control">
                    </div>
                    <div>
                        <label class="acc-form-label">Tipo</label>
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
                    <h5 class="modal-title" style="font-size:16px;font-weight:600;color:var(--cf-ink)">
                        Estado de Cuenta
                    </h5>
                    <div style="font-size:12px;color:var(--cf-faint);margin-top:2px" id="stmt-account-label">—</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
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
<style>
#accounts-module {
    --acc-radius: 10px;
    --acc-border: var(--cf-border);
    --acc-inc: #1D9E75;
    --acc-exp: #D85A30;
    --acc-trf: #3b82f6;
    --acc-inc-bg: var(--cf-green-bg);
    --acc-exp-bg: var(--cf-red-bg);
    --acc-trf-bg: var(--cf-blue-bg);
    --acc-inc-text: var(--cf-green-ink);
    --acc-exp-text: var(--cf-red-ink);
    --acc-trf-text: var(--cf-blue-ink);
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;
}

/* ── Barra de total ── */
.acc-total-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: var(--cf-surface);
    border: 1px solid var(--acc-border);
    border-radius: var(--acc-radius);
    padding: 16px 20px;
    margin-bottom: 16px;
}
.acc-total-label {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--cf-faint);
    margin-bottom: 4px;
}
.acc-total-value {
    font-size: 22px;
    font-weight: 600;
    color: var(--cf-ink);
}
.btn-new-acc {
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
.btn-new-acc:hover { background: var(--cf-btn-dark-h); }

/* ── Loading / empty ── */
.acc-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 48px 0;
    color: var(--cf-faint);
    font-size: 14px;
}
.acc-empty {
    text-align: center;
    padding: 56px 20px;
    color: var(--cf-faint);
}
.acc-empty-icon {
    font-size: 36px;
    margin-bottom: 10px;
    opacity: .35;
}
.acc-empty p { font-size: 14px; margin-bottom: 14px; }

/* ── Grid de cuentas ── */
.acc-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 10px;
}

/* ── Tarjeta de cuenta ── */
.acc-card {
    background: var(--cf-surface);
    border: 1px solid var(--acc-border);
    border-radius: var(--acc-radius);
    padding: 16px 18px;
    transition: box-shadow .15s, border-color .15s;
    position: relative;
}
.acc-card:hover {
    border-color: var(--cf-border-2);
    box-shadow: 0 2px 12px rgba(0,0,0,.05);
}
.acc-card-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 10px;
}
.acc-card-name {
    font-size: 14px;
    font-weight: 600;
    color: var(--cf-ink);
    line-height: 1.3;
    max-width: 170px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.acc-card-actions {
    display: flex;
    gap: 4px;
    flex-shrink: 0;
}
.acc-action-btn {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    border: 1px solid var(--acc-border);
    background: var(--cf-surface-2);
    color: var(--cf-muted);
    font-size: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all .12s;
}
.acc-action-btn:hover { background: var(--cf-surface-3); color: var(--cf-ink-2); border-color: var(--cf-border-2); }
.acc-action-btn.del:hover { background: var(--cf-red-bg); color: #dc2626; border-color: var(--cf-red-bd); }
.acc-card-badges {
    display: flex;
    gap: 6px;
    margin-bottom: 12px;
}
.acc-pill {
    font-size: 10px;
    font-weight: 500;
    padding: 2px 9px;
    border-radius: 20px;
    letter-spacing: .03em;
}
.pill-type { background: var(--cf-surface-3); color: var(--cf-muted); border: 1px solid var(--cf-border); }
.pill-currency { background: var(--cf-blue-bg); color: var(--cf-blue-ink); border: 1px solid var(--cf-blue-bd); }
.acc-card-balance {
    font-size: 22px;
    font-weight: 700;
    color: var(--cf-ink);
    letter-spacing: -.01em;
}
.acc-card-balance-label {
    font-size: 10px;
    color: var(--cf-faint);
    margin-top: 2px;
    text-transform: uppercase;
    letter-spacing: .04em;
}

/* ── Modal ── */
.acc-modal-content {
    border: none;
    border-radius: 14px;
    box-shadow: 0 20px 60px rgba(0,0,0,.12);
}
.acc-modal-header {
    padding: 18px 24px 12px;
    border-bottom: 1px solid var(--cf-surface-3);
}
.acc-form-label {
    display: block;
    font-size: 11px !important;
    font-weight: 600 !important;
    color: var(--cf-faint) !important;
    text-transform: uppercase;
    letter-spacing: .04em;
    margin-bottom: 5px !important;
}
.acc-form-control {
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
.acc-form-control:focus {
    border-color: var(--cf-blue-bd) !important;
    background: var(--cf-surface) !important;
    box-shadow: 0 0 0 3px rgba(165,180,252,.15) !important;
}
.btn-save-acc {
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
.btn-save-acc:hover { background: var(--cf-btn-dark-h); }

/* ── Historial: resumen ── */
.acc-sum-card {
    background: var(--cf-surface-2);
    border: 1px solid var(--acc-border);
    border-radius: var(--acc-radius);
    padding: 12px 14px;
}
.acc-sum-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--cf-faint);
    margin-bottom: 4px;
}
.acc-sum-val { font-size: 16px; font-weight: 600; }

/* ── Historial: filtros ── */
.acc-history-filters {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr auto;
    gap: 10px;
    margin-bottom: 14px;
    align-items: end;
}
@media (max-width: 767px) {
    .acc-history-filters { grid-template-columns: 1fr 1fr; }
    #acc-history-summary { grid-template-columns: 1fr !important; }
}
.btn-apply-hist {
    padding: 8px 18px;
    background: var(--cf-btn-dark);
    color: #fff;
    border: none;
    border-radius: 8px;
    font-size: 13px;
    cursor: pointer;
    white-space: nowrap;
    transition: background .15s;
    height: 38px;
}
.btn-apply-hist:hover { background: var(--cf-btn-dark-h); }

/* ── Historial: hint móvil ── */
.acc-swipe-hint {
    text-align: center;
    font-size: 11px;
    color: var(--cf-faint);
    margin-bottom: 8px;
    letter-spacing: .02em;
}

/* ── Historial: lista móvil ── */
.acc-hist-list {
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.acc-hist-item {
    border-radius: 8px;
    background: var(--cf-surface);
    border: 1px solid var(--acc-border);
    overflow: hidden;
}
.acc-hist-scroll {
    display: flex;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    scrollbar-width: none;
    -ms-overflow-style: none;
}
.acc-hist-scroll::-webkit-scrollbar { display: none; }
.acc-hist-panel {
    flex: 0 0 100%;
    scroll-snap-align: start;
    padding: 11px 14px;
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 60px;
}
.acc-hist-panel-extra {
    flex: 0 0 100%;
    scroll-snap-align: start;
    padding: 11px 14px;
    display: flex;
    align-items: center;
    gap: 10px;
    background: var(--cf-surface-2);
}
.acc-hist-dot {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    font-size: 14px;
    font-weight: 700;
}
.hdot-inc { background: var(--acc-inc-bg); color: var(--acc-inc-text); }
.hdot-exp { background: var(--acc-exp-bg); color: var(--acc-exp-text); }
.hdot-trf { background: var(--acc-trf-bg); color: var(--acc-trf-text); }
.acc-hist-main { flex: 1; min-width: 0; }
.acc-hist-cat {
    font-size: 13px;
    font-weight: 500;
    color: var(--cf-ink);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.acc-hist-date { font-size: 11px; color: var(--cf-faint); margin-top: 2px; }
.acc-hist-amt { text-align: right; flex-shrink: 0; }
.acc-hist-amt-main { font-size: 14px; font-weight: 600; }
.hamt-inc { color: var(--acc-inc); }
.hamt-exp { color: var(--acc-exp); }
.hamt-trf { color: var(--acc-trf); }
.acc-hist-extra-col { flex: 1; min-width: 0; }
.acc-ex-label {
    font-size: 9px;
    color: var(--cf-faint);
    text-transform: uppercase;
    letter-spacing: .05em;
    margin-bottom: 2px;
}
.acc-ex-val {
    font-size: 12px;
    color: var(--cf-ink-2);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.acc-ex-divider { width: 1px; height: 28px; background: var(--acc-border); flex-shrink: 0; }
.acc-hist-dots {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    padding: 4px 0 3px;
}
.acc-dot-ind { width: 5px; height: 5px; border-radius: 50%; background: var(--cf-border-2); transition: background .2s; }
.acc-dot-ind.active { background: var(--cf-muted); }

/* ── Historial: tabla desktop ── */
.acc-hist-table-wrap { overflow-x: auto; display: none; }
.acc-hist-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.acc-hist-table thead tr { border-bottom: 2px solid var(--cf-surface-3); }
.acc-hist-table thead th {
    padding: 9px 12px;
    text-align: left;
    font-size: 10px;
    font-weight: 600;
    color: var(--cf-faint);
    text-transform: uppercase;
    letter-spacing: .05em;
    white-space: nowrap;
}
.acc-hist-table tbody tr {
    border-bottom: 1px solid var(--cf-surface-2);
    transition: background .1s;
}
.acc-hist-table tbody tr:last-child { border-bottom: none; }
.acc-hist-table tbody tr:hover { background: var(--cf-surface-2); }
.acc-hist-table td { padding: 10px 12px; color: var(--cf-ink-2); vertical-align: middle; }
.acc-badge {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 500;
}
.abadge-inc { background: var(--acc-inc-bg); color: var(--acc-inc-text); }
.abadge-exp { background: var(--acc-exp-bg); color: var(--acc-exp-text); }
.abadge-trf { background: var(--acc-trf-bg); color: var(--acc-trf-text); }

/* ── Paginación ── */
.acc-pagination {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    flex-wrap: wrap;
}
.acc-pag-btn {
    width: 32px; height: 32px;
    border-radius: 8px;
    border: 1px solid var(--acc-border);
    background: var(--cf-surface);
    color: var(--cf-muted);
    font-size: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all .1s;
    text-decoration: none;
}
.acc-pag-btn:hover { background: var(--cf-surface-3); color: var(--cf-ink); }
.acc-pag-btn.active { background: var(--cf-btn-dark); color: #fff; border-color: var(--cf-ink-2); }
.acc-pag-btn.disabled { opacity: .4; pointer-events: none; }

/* ── Responsive ── */
@media (min-width: 768px) {
    .acc-hist-list { display: none !important; }
    .acc-hist-table-wrap { display: block !important; }
    .acc-swipe-hint { display: none !important; }
}

/* ── Modal Estado de Cuenta ── */
.stmt-hint {
    font-size: 12px;
    color: var(--cf-faint);
    margin-bottom: 14px;
    line-height: 1.5;
}

/* Fila de período */
.stmt-period-row {
    display: grid;
    grid-template-columns: 1fr 1fr auto;
    gap: 8px;
    align-items: end;
    margin-bottom: 10px;
    animation: stmtFadeIn .2s ease;
}
@keyframes stmtFadeIn {
    from { opacity:0; transform:translateY(-6px); }
    to   { opacity:1; transform:translateY(0); }
}
.stmt-period-row .acc-form-label { margin-bottom: 4px !important; }
.stmt-remove-btn {
    width: 34px;
    height: 36px;
    border: 1px solid var(--cf-red-bd);
    background: var(--cf-red-bg);
    color: #dc2626;
    border-radius: 8px;
    font-size: 14px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all .12s;
    flex-shrink: 0;
}
.stmt-remove-btn:hover { background: var(--cf-red-bg); }

/* Botón agregar período */
.stmt-btn-add {
    display: flex;
    align-items: center;
    gap: 6px;
    background: var(--cf-surface-3);
    border: 1px dashed var(--cf-border-2);
    border-radius: 8px;
    padding: 8px 14px;
    font-size: 13px;
    color: var(--cf-muted);
    cursor: pointer;
    width: 100%;
    justify-content: center;
    transition: all .15s;
    margin-top: 4px;
}
.stmt-btn-add:hover { background: var(--cf-border); color: var(--cf-ink-2); border-color: var(--cf-faint); }

/* Botón generar */
.stmt-btn-generate {
    padding: 8px 22px;
    background: #1e3a5f;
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
.stmt-btn-generate:hover { background: #162d4a; }
.stmt-btn-generate:disabled { opacity: .6; cursor: not-allowed; }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT                                   -->
<!-- ============================================ -->
<script src="assets/js/modules/accounts.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/accounts.js') ?>"></script>
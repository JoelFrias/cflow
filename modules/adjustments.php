<?php
// modules/adjustments.php — Ajustes de saldos (los datos se cargan por AJAX desde ajax/adjustments.php)
?>
<style>
.ad-note { font-size: 12.5px; color: var(--cf-muted); line-height: 1.5; margin: -4px 2px 14px; }
.ad-note b { color: var(--cf-ink-2); font-weight: 600; }

.ad-list { display: flex; flex-direction: column; gap: 8px; margin-bottom: 20px; }
.ad-row {
    display: flex; align-items: center; justify-content: space-between; gap: 10px 14px; flex-wrap: wrap;
    background: var(--cf-surface); border: 1px solid var(--cf-border); border-radius: 10px; padding: 12px 14px;
}
.ad-main { flex: 1 1 200px; min-width: 0; }
.ad-name { font-size: 14px; font-weight: 600; color: var(--cf-ink); overflow-wrap: anywhere; }
.ad-sub  { font-size: 11.5px; color: var(--cf-faint); margin-top: 2px; overflow-wrap: anywhere; }
.ad-amt  { font-size: 14px; font-weight: 600; color: var(--cf-ink); white-space: normal; overflow-wrap: break-word; text-align: right; }
.ad-amt small { display: block; font-size: 10.5px; font-weight: 500; color: var(--cf-faint); text-transform: uppercase; letter-spacing: .04em; }
.ad-amts { display: flex; gap: 6px 18px; flex-wrap: wrap; justify-content: flex-end; }
.ad-btn {
    height: 34px; padding: 0 14px; border-radius: 8px; border: 1px solid var(--cf-border);
    background: var(--cf-surface-2); color: var(--cf-ink-2); font-size: 12.5px; font-weight: 500;
    display: inline-flex; align-items: center; gap: 6px; cursor: pointer; white-space: nowrap; transition: all .12s;
}
.ad-btn:hover { background: var(--cf-surface-3); border-color: var(--cf-border-2); }
.ad-btn.is-primary { background: var(--cf-blue-bg); border-color: var(--cf-blue-bd); color: var(--cf-blue-ink); }
.ad-btn.is-danger:hover { background: var(--cf-red-bg); border-color: var(--cf-red-bd); color: var(--cf-red-ink); }
.ad-btn:disabled { opacity: .6; cursor: not-allowed; }

.ad-delta { font-size: 14px; font-weight: 700; white-space: nowrap; }
.ad-delta.up   { color: var(--cf-green-ink); }
.ad-delta.down { color: var(--cf-red-ink); }

/* Modal */
.ad-cur { background: var(--cf-surface-2); border-radius: 10px; padding: 10px 14px; margin-bottom: 14px; }
.ad-cur small { display: block; font-size: 10.5px; text-transform: uppercase; letter-spacing: .05em; color: var(--cf-faint); }
.ad-cur b { font-size: 18px; color: var(--cf-ink); overflow-wrap: break-word; }
.ad-diff { font-size: 13px; margin-top: 6px; min-height: 18px; font-weight: 600; }
.ad-form-label { font-size: 12px; font-weight: 500; color: var(--cf-muted); margin-bottom: 5px; display: block; }
@media (max-width: 575px) {
    .ad-row { align-items: stretch; }
    .ad-amts, .ad-amt { text-align: left; justify-content: flex-start; }
    .ad-btn { height: 38px; }
}
</style>

<div class="cf-bar">
    <div>
        <div class="cf-bar-label">Ajustes de saldos</div>
        <div class="cf-bar-stats">
            <div class="cf-stat"><small>Cuentas</small><b id="ad-st-acc">–</b></div>
            <div class="cf-stat"><small>Tarjetas</small><b id="ad-st-card">–</b></div>
            <div class="cf-stat"><small>Ajustes hechos</small><b id="ad-st-hist">–</b></div>
        </div>
    </div>
</div>

<p class="ad-note">
    Usa esta sección cuando el saldo de una <b>cuenta</b> o la deuda de una <b>tarjeta</b> no coincide con la realidad.
    Los ajustes <b>no cuentan como ingreso ni gasto</b>: no cambian Inicio, los reportes, los presupuestos ni la tendencia de balance.
    El balance total sí refleja el saldo ya corregido.
</p>

<div class="cf-section-label">Cuentas</div>
<div class="ad-list" id="ad-accounts"><div class="cf-loading"><div class="spinner-border spinner-border-sm text-secondary"></div>Cargando…</div></div>

<div class="cf-section-label">Tarjetas</div>
<div class="ad-list" id="ad-cards"></div>

<div class="cf-section-label">Historial de ajustes</div>
<div class="ad-list" id="ad-history"></div>

<!-- ============================================ -->
<!-- MODAL: AJUSTAR                              -->
<!-- ============================================ -->
<div class="modal fade" id="adjModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content cf-modal">
            <div class="modal-header">
                <h5 class="modal-title" id="adj-title">Ajustar saldo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 d-none" id="adj-currency-div">
                    <label class="ad-form-label" for="adj-currency">Moneda a ajustar</label>
                    <select id="adj-currency" class="form-control">
                        <option value="DOP">Pesos (RD$)</option>
                        <option value="USD">Dólares (US$)</option>
                    </select>
                </div>
                <div class="ad-cur">
                    <small id="adj-current-label">Saldo actual</small>
                    <b id="adj-current">–</b>
                </div>
                <div class="mb-3">
                    <label class="ad-form-label" for="adj-new" id="adj-new-label">Saldo real</label>
                    <input type="number" id="adj-new" class="form-control" step="0.01" min="0" inputmode="decimal" placeholder="0.00">
                    <div class="ad-diff" id="adj-diff"></div>
                </div>
                <div class="mb-3">
                    <label class="ad-form-label" for="adj-date">Fecha</label>
                    <input type="date" id="adj-date" class="form-control" value="<?= date('Y-m-d') ?>">
                </div>
                <div class="mb-1">
                    <label class="ad-form-label" for="adj-note">Motivo <span style="font-weight:400;color:var(--cf-faint)">(opcional)</span></label>
                    <input type="text" id="adj-note" class="form-control" maxlength="200" placeholder="Ej: Conté el efectivo">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" id="adj-save" class="btn btn-primary">
                    <span id="adj-save-text">Guardar ajuste</span>
                    <span id="adj-save-spinner" class="spinner-border spinner-border-sm d-none"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/modules/adjustments.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/adjustments.js') ?>"></script>

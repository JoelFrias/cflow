<?php
// modules/adjustments.php — Ajustes de saldos (los datos se cargan por AJAX desde ajax/adjustments.php)
?>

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
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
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

<script src="<?= asset('assets/js/modules/adjustments.js') ?>"></script>

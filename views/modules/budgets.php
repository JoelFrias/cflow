<?php
// views/modules/budgets.php — Presupuestos mensuales por categoría de gasto.
?>

<div class="cf-bar">
    <div class="cf-bar-stats">
        <div class="cf-stat is-wide"><small><i class="fas fa-chart-pie" aria-hidden="true"></i> Presupuestado</small><b class="is-faint" id="bd-budget-stat">RD$ 0.00</b></div>
        <div class="cf-stat"><small><i class="fas fa-receipt" aria-hidden="true"></i> Gastado</small><b class="is-faint" id="bd-spent-stat">RD$ 0.00</b></div>
        <div class="cf-stat"><small><i class="fas fa-tags" aria-hidden="true"></i> Categorías</small><b id="bd-count">0</b></div>
    </div>
    <div class="cf-bar-tools">
        <label class="cf-sr-only" for="bd-month">Mes</label>
        <input type="month" id="bd-month" class="cf-bar-input">
        <button type="button" class="cf-bar-btn" id="bd-new"><i class="fas fa-plus" aria-hidden="true"></i> Nuevo</button>
    </div>
</div>

<div class="cf-section-label">Presupuesto del mes</div>
<div id="bd-summary" class="bd-card bd-summary" hidden></div>
<div id="bd-list" class="bd-grid" aria-live="polite"><div class="cf-loading" style="grid-column:1/-1">Cargando presupuestos…</div></div>

<div class="modal fade" id="bdModal" tabindex="-1" aria-labelledby="bdModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="bd-form" style="border:none;border-radius:14px">
      <div class="modal-header"><h2 class="modal-title h5" id="bdModalTitle">Presupuesto mensual</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label" for="bd-cat">Categoría de gasto</label>
          <select id="bd-cat" class="form-select" required></select>
          <div class="form-text">Incluye las subcategorías. Si ya existe, se actualiza su monto.</div></div>
        <div class="mb-1"><label class="form-label" for="bd-amount">Límite mensual (RD$)</label>
          <input type="number" id="bd-amount" class="form-control" min="0.01" step="0.01" inputmode="decimal" required></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary" id="bd-save">Guardar</button></div>
    </form>
  </div>
</div>

<script src="<?= asset('assets/js/modules/budgets.js') ?>"></script>

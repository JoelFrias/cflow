<?php
// modules/budgets.php — Presupuestos mensuales por categoría de gasto.
?>
<style>
.bd-head { display:flex; flex-wrap:wrap; gap:12px; align-items:center; justify-content:space-between; margin-bottom:18px; }
.bd-head h1 { font-size:1.25rem; font-weight:700; margin:0; color:var(--cf-text); }
.bd-head h1 i { color:var(--cf-primary); margin-right:8px; }
.bd-tools { display:flex; gap:10px; align-items:center; }
.bd-month { border:1px solid var(--cf-border); border-radius:10px; padding:8px 12px; font-size:14px; background:var(--cf-surface); }
.bd-new { background:var(--cf-primary); color:#fff; border:0; border-radius:10px; padding:9px 16px; font-weight:600; }
.bd-new:hover { filter:brightness(1.08); }
.bd-card { background:var(--cf-surface); border:1px solid var(--cf-border); border-radius:var(--cf-radius); box-shadow:var(--cf-shadow); padding:18px 20px; }
.bd-summary { margin-bottom:18px; }
.bd-summary .bd-big { font-size:1.6rem; font-weight:700; font-variant-numeric:tabular-nums; }
.bd-summary .bd-sub { color:var(--cf-text-sub); font-size:.85rem; }
.bd-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(300px,1fr)); gap:14px; }
.bd-item-top { display:flex; justify-content:space-between; align-items:flex-start; gap:8px; margin-bottom:10px; }
.bd-item-name { font-weight:600; color:var(--cf-text); }
.bd-badge { font-size:11px; font-weight:700; border-radius:999px; padding:3px 9px; }
.bd-badge.ok   { background:var(--cf-green-bg); color:var(--cf-green-ink); }
.bd-badge.warn { background:var(--cf-amber-bg); color:var(--cf-amber-ink); }
.bd-badge.over { background:var(--cf-red-bg); color:var(--cf-red-ink); }
.bd-bar { height:10px; background:var(--cf-surface-3); border-radius:999px; overflow:hidden; }
.bd-bar > i { display:block; height:100%; border-radius:999px; transition:width .5s; }
.bd-bar .ok   { background:var(--cf-income); }
.bd-bar .warn { background:#d97706; }
.bd-bar .over { background:var(--cf-danger); }
.bd-nums { display:flex; justify-content:space-between; font-size:.82rem; color:var(--cf-text-sub); margin-top:8px; font-variant-numeric:tabular-nums; }
.bd-nums strong { color:var(--cf-text); }
.bd-actions { display:flex; gap:6px; margin-top:12px; }
.bd-actions button { border:1px solid var(--cf-border); background:var(--cf-surface); border-radius:8px; padding:5px 10px; font-size:12px; color:var(--cf-text-sub); }
.bd-actions button:hover { border-color:var(--cf-primary); color:var(--cf-primary); }
.bd-empty { text-align:center; padding:40px 20px; color:var(--cf-text-sub); }
.bd-empty i { font-size:2.2rem; color:var(--cf-blue-bd); margin-bottom:12px; display:block; }
</style>

<div class="bd-head">
    <h1><i class="fas fa-chart-pie" aria-hidden="true"></i>Presupuestos</h1>
    <div class="bd-tools">
        <label class="cf-sr-only" for="bd-month">Mes</label>
        <input type="month" id="bd-month" class="bd-month">
        <button type="button" class="bd-new" id="bd-new"><i class="fas fa-plus" aria-hidden="true"></i> Nuevo</button>
    </div>
</div>

<div id="bd-summary" class="bd-card bd-summary" hidden></div>
<div id="bd-list" class="bd-grid" aria-live="polite"></div>

<div class="modal fade" id="bdModal" tabindex="-1" aria-labelledby="bdModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="bd-form" style="border:none;border-radius:14px">
      <div class="modal-header"><h5 class="modal-title" id="bdModalTitle">Presupuesto mensual</h5>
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

<script src="assets/js/modules/budgets.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/budgets.js') ?>"></script>

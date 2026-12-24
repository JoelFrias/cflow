<?php
// modules/recurring.php — Transacciones recurrentes (suscripciones, salario, alquiler…).
?>
<style>
.rc-list { display:grid; gap:12px; }
.rc-card { background:var(--cf-surface); border:1px solid var(--cf-border); border-radius:var(--cf-radius); box-shadow:var(--cf-shadow); padding:16px 18px;
           display:grid; grid-template-columns:1fr auto; gap:6px 16px; align-items:center; }
.rc-card.paused { opacity:.6; }
.rc-title { font-weight:600; color:var(--cf-text); }
.rc-meta { color:var(--cf-text-sub); font-size:.82rem; }
.rc-amount { font-weight:700; font-size:1.05rem; text-align:right; font-variant-numeric:tabular-nums; }
.rc-amount.income { color:var(--cf-income); } .rc-amount.expense { color:var(--cf-expense); }
.rc-actions { grid-column:1 / -1; display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
.rc-actions button { border:1px solid var(--cf-border); background:var(--cf-surface); border-radius:8px; padding:5px 10px; font-size:12px; color:var(--cf-text-sub); }
.rc-actions button:hover { border-color:var(--cf-primary); color:var(--cf-primary); }
.rc-err { background:var(--cf-red-bg); color:var(--cf-red-ink); border-radius:8px; padding:6px 10px; font-size:12px; }
.rc-pill { font-size:11px; font-weight:700; border-radius:999px; padding:2px 9px; background:var(--cf-blue-bg); color:var(--cf-purple-ink); margin-left:6px; }
</style>

<div class="cf-bar">
    <div>
        <div class="cf-bar-label">Transacciones recurrentes</div>
        <div class="cf-bar-stats">
            <div class="cf-stat"><small>Activas</small><b id="rc-st-active">0</b></div>
            <div class="cf-stat"><small>En pausa</small><b id="rc-st-paused" class="is-faint">0</b></div>
            <div class="cf-stat"><small>Con error</small><b id="rc-st-err" class="is-ok">0</b></div>
        </div>
    </div>
    <div class="cf-bar-tools">
        <button type="button" class="cf-bar-btn is-ghost" id="rc-run" title="Genera lo que esté vencido"><i class="fas fa-play" aria-hidden="true"></i> Ejecutar pendientes</button>
        <button type="button" class="cf-bar-btn" id="rc-new"><i class="fas fa-plus" aria-hidden="true"></i> Nueva</button>
    </div>
</div>

<div class="cf-section-label">Mis recurrencias</div>
<div id="rc-list" class="rc-list" aria-live="polite"><div class="cf-loading">Cargando recurrencias…</div></div>

<div class="modal fade" id="rcModal" tabindex="-1" aria-labelledby="rcModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="rc-form" style="border:none;border-radius:14px">
      <div class="modal-header"><h5 class="modal-title" id="rcModalTitle">Nueva recurrencia</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
      <div class="modal-body">
        <div class="btn-group w-100 mb-3" role="group" aria-label="Tipo">
          <input type="radio" class="btn-check" name="rc-type" id="rc-t-exp" value="expense" checked>
          <label class="btn btn-outline-danger" for="rc-t-exp">Gasto</label>
          <input type="radio" class="btn-check" name="rc-type" id="rc-t-inc" value="income">
          <label class="btn btn-outline-success" for="rc-t-inc">Ingreso</label>
        </div>
        <div class="row g-3">
          <div class="col-12"><label class="form-label" for="rc-desc">Descripción</label>
            <input id="rc-desc" class="form-control" maxlength="200" placeholder="Netflix, alquiler, salario…"></div>
          <div class="col-6"><label class="form-label" for="rc-amount">Monto</label>
            <input type="number" id="rc-amount" class="form-control" min="0.01" step="0.01" inputmode="decimal" required></div>
          <div class="col-6"><label class="form-label" for="rc-freq">Frecuencia</label>
            <select id="rc-freq" class="form-select">
              <option value="monthly">Mensual</option><option value="biweekly">Quincenal (14 días)</option>
              <option value="weekly">Semanal</option><option value="yearly">Anual</option></select></div>
          <div class="col-6"><label class="form-label" for="rc-account">Cuenta</label><select id="rc-account" class="form-select" required></select></div>
          <div class="col-6"><label class="form-label" for="rc-cat">Categoría</label><select id="rc-cat" class="form-select" required></select></div>
          <div class="col-6"><label class="form-label" for="rc-start">Primera fecha</label><input type="date" id="rc-start" class="form-control" required></div>
          <div class="col-6"><label class="form-label" for="rc-end">Termina (opcional)</label><input type="date" id="rc-end" class="form-control"></div>
        </div>
        <div class="form-text mt-2">Si la primera fecha es hoy o anterior, se registra de inmediato. Si falta saldo, queda pendiente y se reintenta al abrir la app.</div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary" id="rc-save">Crear</button></div>
    </form>
  </div>
</div>

<script src="assets/js/modules/recurring.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/recurring.js') ?>"></script>

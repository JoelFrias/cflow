<?php
// modules/dashboard.php
// Solo frontend — datos via AJAX desde ajax/dashboard.php (lógica en assets/js/modules/dashboard.js)
?>

<style>
/* ══ Inicio: mismo lenguaje visual que Cuentas / Metas (tokens --cf-*) ══ */
#db {
  --blue: #2563eb; --green: #059669; --red: #dc2626; --amber: #d97706; --purple: #7c3aed;
  --text: var(--cf-ink); --sub: var(--cf-muted); --muted: var(--cf-faint);
  --border: var(--cf-border); --surface: var(--cf-surface);
  --r: 10px;
  color: var(--cf-ink);
  font-variant-numeric: tabular-nums;
}
#db .num { font-variant-numeric: tabular-nums; }

/* ── Encabezado ── */
.db-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
.db-greeting { font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); margin-bottom: 2px; }
.db-title { font-size: 20px; font-weight: 700; letter-spacing: -.02em; }
.period-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.period-sel, .date-in {
  font: inherit; font-size: 13px; background: var(--surface); border: 1px solid var(--border); color: var(--cf-ink);
  border-radius: 8px; padding: 7px 12px; outline: none;
}
.period-sel:focus, .date-in:focus { border-color: var(--blue); }
.custom-range { display: none; align-items: center; gap: 6px; flex-wrap: wrap; }
.custom-range.on { display: flex; }
.btn-apply { font: inherit; font-size: 13px; font-weight: 500; background: var(--cf-btn-dark); color: #fff; border: 0; border-radius: 8px; padding: 7px 16px; cursor: pointer; }
.range-tag { font-size: 11px; color: var(--muted); white-space: nowrap; }

/* ── Aviso de recordatorios ── */
#reminder-notif {
  display: none; align-items: center; gap: 12px; background: var(--cf-blue-bg); border: 1px solid var(--cf-blue-bd);
  border-radius: var(--r); padding: 11px 14px; margin-bottom: 14px;
}
.notif-icon { color: #3b82f6; flex-shrink: 0; }
.notif-text { font-size: 13px; color: var(--cf-blue-ink); flex: 1; line-height: 1.5; }
.notif-text a { color: var(--blue); font-weight: 600; text-decoration: none; white-space: nowrap; }
.notif-close { background: none; border: none; cursor: pointer; color: var(--cf-faint); padding: 2px 4px; }

/* ── Tarjeta base ── */
.card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--r); }
.card-body { padding: 16px 18px; }
.sec-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 8px; }
.sec-title { font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 7px; }
.sec-title i { font-size: 12px; opacity: .85; }
.sec-link { font-size: 12px; font-weight: 500; color: var(--blue); text-decoration: none; white-space: nowrap; }
.sec-link:hover { text-decoration: underline; }
.card-label { font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); }

/* ── Resumen (balance + indicadores del período) ── */
.db-summary { padding: 18px 20px; margin-bottom: 12px; }
.db-summary-top { display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; }
.db-balance { font-size: 28px; font-weight: 700; letter-spacing: -.02em; line-height: 1.15; margin-top: 2px; }
.db-balance-sub { font-size: 12px; color: var(--muted); margin-top: 2px; }
.db-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-top: 16px; }
.db-stat { background: var(--cf-surface-2); border-radius: 8px; padding: 11px 13px; min-width: 0; }
.db-stat small { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); }
.db-stat b { display: block; font-size: clamp(12px, 3.6vw, 17px); font-weight: 650; margin-top: 2px; white-space: normal; overflow-wrap: break-word; line-height: 1.2; }
.db-stat span { display: block; font-size: 11px; color: var(--muted); margin-top: 1px; }
.db-stat.income b { color: var(--green); } .db-stat.expense b { color: var(--red); }
.db-stat.pos b { color: var(--green); } .db-stat.neg b { color: var(--red); }
.db-stat.owed b { color: var(--amber); }

/* ── Acciones rápidas ── */
.qa-row { display: flex; gap: 8px; overflow-x: auto; scrollbar-width: none; margin-bottom: 16px; padding-bottom: 2px; }
.qa-row::-webkit-scrollbar { display: none; }
.qa-btn {
  display: inline-flex; align-items: center; gap: 8px; flex-shrink: 0; padding: 8px 14px; border-radius: 20px;
  background: var(--surface); border: 1px solid var(--border); color: var(--cf-ink); font: inherit; font-size: 13px;
  font-weight: 500; text-decoration: none; cursor: pointer; transition: border-color .15s, background .15s;
}
.qa-btn:hover { border-color: var(--cf-border-2); background: var(--cf-surface-2); color: var(--cf-ink); }
.qa-btn i { font-size: 12px; }
.qa-btn.blue i { color: var(--blue); } .qa-btn.purple i { color: var(--purple); } .qa-btn.amber i { color: var(--amber); }
.qa-btn.red i { color: var(--red); } .qa-btn.green i { color: var(--green); } .qa-btn.teal i { color: #0d9488; }

/* ── Pestañas ── */
.db-tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--border); margin-bottom: 14px; overflow-x: auto; scrollbar-width: none; }
.db-tabs::-webkit-scrollbar { display: none; }
.db-tab {
  display: inline-flex; align-items: center; gap: 7px; background: none; border: 0; border-bottom: 2px solid transparent;
  padding: 10px 14px; font: inherit; font-size: 13px; font-weight: 500; color: var(--sub); cursor: pointer; white-space: nowrap; margin-bottom: -1px;
}
.db-tab:hover { color: var(--cf-ink); }
.db-tab.active { color: var(--cf-ink); font-weight: 600; border-bottom-color: var(--blue); }
.db-tab .cnt { font-size: 11px; font-weight: 600; min-width: 18px; padding: 1px 6px; border-radius: 10px; background: var(--cf-red-bg); color: var(--red); text-align: center; }
.db-pane { display: none; }
.db-pane.active { display: block; animation: dbIn .2s ease both; }
@keyframes dbIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }

.db-grid { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); align-items: start; }
.db-grid.wide { grid-template-columns: 1.6fr 1fr; }
.db-grid.two { grid-template-columns: 1fr 1fr; }
.db-col { display: flex; flex-direction: column; gap: 12px; min-width: 0; }
.db-span { grid-column: 1 / -1; }

/* ── Listas ── */
.row-item { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 0; border-bottom: 1px solid var(--border); }
.row-item:last-child { border-bottom: 0; padding-bottom: 0; }
.row-item:first-child { padding-top: 0; }
.row-main { min-width: 0; display: flex; align-items: center; gap: 11px; }
.row-ico { width: 32px; height: 32px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 12px; }
.row-ico.income { background: var(--cf-green-bg); color: var(--green); } .row-ico.expense { background: var(--cf-red-bg); color: var(--red); }
.row-ico.blue { background: var(--cf-blue-bg); color: var(--blue); } .row-ico.amber { background: var(--cf-amber-bg); color: var(--amber); }
.row-ico.purple { background: var(--cf-purple-bg); color: var(--purple); }
.row-lbl { font-size: 13px; font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.row-sub { font-size: 11px; color: var(--muted); margin-top: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.row-sub.late { color: var(--red); font-weight: 500; }
.row-amt { font-size: 13px; font-weight: 600; white-space: nowrap; }
.row-amt.income { color: var(--green); } .row-amt.expense { color: var(--red); }
.pill { font-size: 10px; font-weight: 600; padding: 1px 7px; border-radius: 10px; background: var(--cf-surface-3); color: var(--sub); }
.pill.red { background: var(--cf-red-bg); color: var(--red); } .pill.amber { background: var(--cf-amber-bg); color: var(--amber); } .pill.green { background: var(--cf-green-bg); color: var(--green); }

/* ── Progreso ── */
.prog-wrap { margin-bottom: 14px; } .prog-wrap:last-child { margin-bottom: 0; }
.prog-top { display: flex; justify-content: space-between; gap: 8px; font-size: 13px; margin-bottom: 5px; font-weight: 500; }
.prog-bg { background: var(--cf-surface-3); border-radius: 99px; height: 6px; overflow: hidden; }
.prog-fill { height: 100%; border-radius: 99px; background: var(--blue); transition: width .5s ease; }
.prog-fill.green { background: var(--green); } .prog-fill.warn { background: var(--amber); } .prog-fill.danger { background: var(--red); }
.prog-sub { font-size: 11px; color: var(--muted); margin-top: 4px; }

/* ── Perspectiva ── */
.insight-item { display: flex; gap: 10px; align-items: flex-start; padding: 8px 0; border-bottom: 1px solid var(--border); }
.insight-item:last-child { border-bottom: 0; padding-bottom: 0; } .insight-item:first-child { padding-top: 0; }
.insight-dot { width: 8px; height: 8px; border-radius: 50%; margin-top: 6px; flex-shrink: 0; background: var(--cf-faint); }
.insight-dot.red { background: var(--red); } .insight-dot.amber { background: var(--amber); } .insight-dot.green { background: var(--green); } .insight-dot.blue { background: var(--blue); }
.insight-text { font-size: 13px; line-height: 1.5; color: var(--sub); } .insight-text strong { color: var(--cf-ink); font-weight: 600; }

/* ── Cuentas ── */
.acc-mini-bal { font-weight: 600; font-size: 13px; white-space: nowrap; }

/* ── Gráficas ── */
.chart-wrap { position: relative; width: 100%; height: 250px; }
.chart-wrap.short { height: 220px; }

/* ── Estado vacío (siempre con mensaje + acción, nunca una gráfica/tabla vacía) ── */
.empty { text-align: center; padding: 22px 8px; color: var(--muted); font-size: 13px; line-height: 1.5; }
.empty i { display: block; font-size: 22px; margin-bottom: 8px; opacity: .45; }
.empty a { display: inline-block; margin-top: 8px; font-size: 12px; font-weight: 600; color: var(--blue); text-decoration: none; }
.empty a:hover { text-decoration: underline; }
.empty.ok i { color: var(--green); opacity: .9; }

/* ── Skeleton ── */
.sk { background: linear-gradient(90deg, var(--cf-surface-3) 25%, var(--cf-surface-2) 50%, var(--cf-surface-3) 75%); background-size: 200% 100%; animation: sk 1.3s infinite; border-radius: 6px; }
@keyframes sk { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }
.sk-line { height: 13px; margin-bottom: 8px; } .sk-val { height: 26px; width: 55%; margin-bottom: 4px; } .sk-sm { height: 10px; width: 40%; }

/* ── Tip ── */
.tip { display: flex; gap: 9px; align-items: center; font-size: 12px; color: var(--muted); margin: 2px 2px 14px; }
.tip i { color: var(--amber); }

@media (max-width: 991px) { .db-grid.wide, .db-grid.two { grid-template-columns: 1fr; } }
@media (max-width: 767px) { .db-stats { grid-template-columns: repeat(2, 1fr); } .db-balance { font-size: 24px; } .db-grid { grid-template-columns: 1fr; } }
@media (max-width: 575px) { .db-summary { padding: 16px; } .chart-wrap { height: 220px; } }
</style>

<div id="db">

  <!-- ── Aviso de recordatorios pendientes ── -->
  <div id="reminder-notif">
    <i class="fas fa-bell notif-icon"></i>
    <span class="notif-text">
      Tienes <strong id="notif-count">0</strong> recordatorio(s) pendiente(s).
      <a href="?module=reminders">Ver recordatorios →</a>
    </span>
    <button class="notif-close" onclick="dismissReminderNotif()" title="Cerrar"><i class="fas fa-times"></i></button>
  </div>

  <!-- ── Encabezado + período ── -->
  <div class="db-head">
    <div>
      <div class="db-greeting" id="db-greeting">Buenos días</div>
      <div class="db-title">Resumen financiero</div>
    </div>
    <div class="period-row">
      <select class="period-sel" id="period-select" aria-label="Período">
        <option value="current_month" selected>Este mes</option>
        <option value="prev_month">Mes anterior</option>
        <option value="current_year">Año actual</option>
        <option value="prev_year">Año anterior</option>
        <option value="custom">Personalizado</option>
      </select>
      <div class="custom-range" id="custom-range">
        <input type="date" class="date-in" id="date-from">
        <span style="color:var(--muted)">—</span>
        <input type="date" class="date-in" id="date-to">
        <button class="btn-apply" id="btn-apply">Aplicar</button>
      </div>
      <span class="range-tag" id="range-label"></span>
    </div>
  </div>

  <!-- ── Resumen: balance + indicadores del período ── -->
  <div class="card db-summary">
    <div class="db-summary-top">
      <div>
        <div class="card-label">Balance total</div>
        <div class="db-balance" id="kpi-balance"><div class="sk sk-val" style="width:180px;height:32px"></div></div>
        <div class="db-balance-sub" id="kpi-balance-sub"></div>
      </div>
      <button class="cf-bar-btn" onclick="DashQuickTx.open()"><i class="fas fa-plus"></i> Nueva transacción</button>
    </div>
    <div class="db-stats" id="kpi-grid">
      <?php for ($i = 0; $i < 4; $i++): ?>
      <div class="db-stat"><div class="sk sk-sm" style="margin-bottom:8px"></div><div class="sk sk-val" style="width:80%"></div></div>
      <?php endfor; ?>
    </div>
  </div>

  <!-- ── Tip del día (debajo del balance) ── -->
  <div class="tip"><i class="fas fa-lightbulb"></i><span id="tip-text"></span></div>

  <!-- ── Acciones rápidas ── -->
  <div class="qa-row" aria-label="Acciones rápidas">
    <a href="?module=accounts" class="qa-btn purple"><i class="fas fa-wallet"></i> Cuentas</a>
    <a href="?module=cards" class="qa-btn teal"><i class="fas fa-credit-card"></i> Tarjetas</a>
    <a href="?module=debts" class="qa-btn red"><i class="fas fa-hand-holding-usd"></i> Pagar deuda</a>
    <a href="?module=goals" class="qa-btn green"><i class="fas fa-piggy-bank"></i> Nueva meta</a>
    <a href="?module=budgets" class="qa-btn blue"><i class="fas fa-chart-pie"></i> Presupuestos</a>
    <a href="?module=recurring" class="qa-btn amber"><i class="fas fa-redo"></i> Recurrentes</a>
    <a href="?module=reminders" class="qa-btn amber"><i class="fas fa-bell"></i> Recordatorio</a>
  </div>

  <!-- ── Pestañas ── -->
  <div class="db-tabs" role="tablist">
    <button class="db-tab active" role="tab" data-tab="overview" aria-selected="true"><i class="fas fa-home"></i> Resumen</button>
    <button class="db-tab" role="tab" data-tab="analysis" aria-selected="false"><i class="fas fa-chart-bar"></i> Análisis</button>
    <button class="db-tab" role="tab" data-tab="pending" aria-selected="false"><i class="fas fa-tasks"></i> Pendientes <span class="cnt" id="pending-count" style="display:none"></span></button>
  </div>

  <!-- ═══ Resumen ═══ -->
  <section class="db-pane active" id="pane-overview" role="tabpanel">
    <div class="db-grid wide">
      <div class="card"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-history" style="color:var(--blue)"></i> Últimas transacciones</span>
          <a href="?module=transactions" class="sec-link">Ver todas</a>
        </div>
        <div id="tx-container"><div class="sk sk-line"></div><div class="sk sk-line" style="width:75%"></div><div class="sk sk-line" style="width:60%"></div></div>
      </div></div>

      <div class="db-col">
        <div class="card"><div class="card-body">
          <div class="sec-head"><span class="sec-title"><i class="fas fa-lightbulb" style="color:var(--amber)"></i> Perspectiva del período</span></div>
          <div id="insight-list">
            <div class="insight-item"><div class="sk sk-line" style="width:80%"></div></div>
            <div class="insight-item"><div class="sk sk-line" style="width:65%"></div></div>
          </div>
        </div></div>

        <div class="card"><div class="card-body">
          <div class="sec-head">
            <span class="sec-title"><i class="fas fa-wallet" style="color:var(--purple)"></i> Mis cuentas</span>
            <a href="?module=accounts" class="sec-link">Gestionar</a>
          </div>
          <div id="accounts-container"><div class="sk sk-line"></div><div class="sk sk-line" style="width:70%"></div></div>
        </div></div>
      </div>
    </div>
  </section>

  <!-- ═══ Análisis ═══ -->
  <section class="db-pane" id="pane-analysis" role="tabpanel">
    <div class="db-grid two">
      <div class="card"><div class="card-body">
        <div class="sec-head"><span class="sec-title"><i class="fas fa-chart-bar" style="color:var(--blue)"></i> Gastos por categoría</span></div>
        <div id="cat-box"></div>
      </div></div>
      <div class="card"><div class="card-body">
        <div class="sec-head"><span class="sec-title"><i class="fas fa-chart-line" style="color:var(--blue)"></i> Tendencia de balance <span class="pill">RD$</span></span></div>
        <div id="bal-box"></div>
      </div></div>
      <div class="card db-span"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-exchange-alt" style="color:var(--blue)"></i> Flujo mensual <span id="cashflow-year" style="color:var(--muted);font-weight:400;font-size:12px"></span></span>
        </div>
        <div id="cash-box"></div>
      </div></div>
    </div>
  </section>

  <!-- ═══ Pendientes ═══ -->
  <section class="db-pane" id="pane-pending" role="tabpanel">
    <div class="db-grid">
      <div class="card"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-exclamation-circle" style="color:var(--amber)"></i> Deudas</span>
          <a href="?module=debts" class="sec-link">Gestionar</a>
        </div>
        <div id="debts-container"><div class="sk sk-val"></div><div class="sk sk-sm"></div></div>
      </div></div>
      <div class="card"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-bell" style="color:var(--blue)"></i> Recordatorios</span>
          <a href="?module=reminders" class="sec-link">Ver todos</a>
        </div>
        <div id="reminders-container"><div class="sk sk-line"></div><div class="sk sk-line" style="width:70%"></div></div>
      </div></div>
      <div class="card"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-redo" style="color:var(--amber)"></i> Próximos recurrentes</span>
          <a href="?module=recurring" class="sec-link">Gestionar</a>
        </div>
        <div id="recurring-container"><div class="sk sk-line"></div><div class="sk sk-line" style="width:70%"></div></div>
      </div></div>
      <div class="card"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-chart-pie" style="color:var(--purple)"></i> Presupuestos del mes</span>
          <a href="?module=budgets" class="sec-link">Gestionar</a>
        </div>
        <div id="budgets-container"><div class="sk sk-line"></div><div class="sk sk-line" style="width:70%"></div></div>
      </div></div>
      <div class="card"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-piggy-bank" style="color:var(--green)"></i> Metas de ahorro</span>
          <a href="?module=goals" class="sec-link">Ver todas</a>
        </div>
        <div id="goals-container"><div class="sk sk-line"></div><div class="sk sk-line" style="width:70%"></div></div>
      </div></div>
    </div>
  </section>

</div>

<!-- ════════════════════════════════════════════
     MODAL NUEVA TRANSACCIÓN  (reemplaza el bloque anterior)
     Cambios:
       · Nuevas tarjetas: Crédito Ajuste / Débito Ajuste
       · Badge informativo para ajustes
       · Botón Guardar con id="dtx-save-btn" (necesario para el bloqueo)
       · Animación de spinner en CSS
════════════════════════════════════════════ -->
<div class="modal fade" id="dashTxModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border:none;border-radius:14px;box-shadow:0 20px 60px rgba(0,0,0,.12)">
      <div class="modal-header" style="padding:18px 24px 12px;border-bottom:1px solid var(--cf-surface-3)">
        <h5 class="modal-title" style="font-size:16px;font-weight:500">Nueva Transacción</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="padding:20px 24px">

        <!-- Tipo -->
        <div class="mb-3">
          <label class="dtx-form-label">Tipo</label>
          <div class="dtx-type-row">

            <!-- Ingreso -->
            <label class="dtx-type-card dtx-income-card" id="dtx-labelIncome">
              <input type="radio" name="dtx-type" value="income" class="d-none" id="dtx-typeIncome">
              <span class="dtx-type-icon dtx-icon-inc">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8.5 14.5l3.5 3.5 3.5-3.5"/></svg>
              </span>
              <span class="dtx-type-text" style="color:#1D9E75">Ingreso</span>
            </label>

            <!-- Gasto -->
            <label class="dtx-type-card dtx-expense-card dtx-selected" id="dtx-labelExpense">
              <input type="radio" name="dtx-type" value="expense" class="d-none" id="dtx-typeExpense" checked>
              <span class="dtx-type-icon dtx-icon-exp">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 16V8M8.5 11.5l3.5-3.5 3.5 3.5"/></svg>
              </span>
              <span class="dtx-type-text" style="color:#D85A30">Gasto</span>
            </label>

            <!-- Transferencia -->
            <label class="dtx-type-card dtx-transfer-card" id="dtx-labelTransfer">
              <input type="radio" name="dtx-type" value="transfer" class="d-none" id="dtx-typeTransfer">
              <span class="dtx-type-icon dtx-icon-trf">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8h14M15 4l4 4-4 4"/><path d="M19 16H5M9 12l-4 4 4 4"/></svg>
              </span>
              <span class="dtx-type-text" style="color:#3b82f6">Transferencia</span>
            </label>

            <!-- Crédito Ajuste (no contabiliza) -->
            <label class="dtx-type-card dtx-cadj-card" id="dtx-labelCAdj">
              <input type="radio" name="dtx-type" value="credit_adjustment" class="d-none" id="dtx-typeCAdj">
              <span class="dtx-type-icon dtx-icon-cadj">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12l7-7 7 7"/><circle cx="12" cy="12" r="9" stroke-dasharray="3 3"/></svg>
              </span>
              <span class="dtx-type-text" style="color:#0891b2">Crédito<br>Ajuste</span>
            </label>

            <!-- Débito Ajuste (no contabiliza) -->
            <label class="dtx-type-card dtx-dadj-card" id="dtx-labelDAdj">
              <input type="radio" name="dtx-type" value="debit_adjustment" class="d-none" id="dtx-typeDAdj">
              <span class="dtx-type-icon dtx-icon-dadj">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7 7 7-7"/><circle cx="12" cy="12" r="9" stroke-dasharray="3 3"/></svg>
              </span>
              <span class="dtx-type-text" style="color:#9333ea">Débito<br>Ajuste</span>
            </label>

          </div>
        </div>

        <!-- Badge: aviso de ajuste (oculto por defecto) -->
        <div id="dtx-adj-badge" style="display:none;align-items:center;gap:9px;
             background:var(--cf-blue-bg);border:1px solid var(--cf-blue-bd);border-radius:9px;
             padding:9px 13px;margin-bottom:14px;font-size:.78rem;color:#0369a1;line-height:1.5">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0">
            <circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>
          </svg>
          <span>Esta transacción es un <strong>ajuste contable</strong>: se guardará en el historial pero <strong>no afectará</strong> los KPIs, gráficas ni reportes del dashboard.</span>
        </div>

        <!-- Cuenta origen -->
        <div class="mb-3">
          <label class="dtx-form-label" id="dtx-labelOrigin">Cuenta</label>
          <div class="dtx-acc-grid" id="dtx-acc-origin">
            <div style="color:var(--cf-faint);font-size:13px;padding:10px 0">Cargando cuentas…</div>
          </div>
          <input type="hidden" id="dtx-account-id">
        </div>

        <!-- Cuenta destino (solo transferencia) -->
        <div class="mb-3 d-none" id="dtx-transferToDiv">
          <label class="dtx-form-label">Cuenta destino</label>
          <div class="dtx-acc-grid" id="dtx-acc-dest"></div>
          <input type="hidden" id="dtx-transfer-to">
        </div>

        <!-- Categoría -->
        <div class="mb-3" id="dtx-categoryDiv">
          <label class="dtx-form-label">Categoría</label>
          <select id="dtx-category-id" class="dtx-form-control"></select>
        </div>

        <!-- Monto -->
        <div class="mb-3">
          <label class="dtx-form-label">Monto</label>
          <input type="number" step="0.01" id="dtx-amount" class="dtx-form-control" placeholder="0.00">
        </div>
        <div class="mb-3 d-none" id="dtx-equiv-div">
          <label class="dtx-form-label" id="dtx-equiv-label">Equivalente en RD$</label>
          <input type="number" step="0.01" id="dtx-equiv" class="dtx-form-control" placeholder="0.00">
        </div>

        <!-- Descripción -->
        <div class="mb-1">
          <label class="dtx-form-label">Descripción <span style="font-weight:400;color:var(--cf-faint)">(opcional)</span></label>
          <textarea id="dtx-description" class="dtx-form-control" rows="2" placeholder="Ej: Compra en supermercado…"></textarea>
        </div>

        <input type="hidden" id="dtx-date">
      </div>

      <div class="modal-footer" style="padding:14px 24px;border-top:1px solid var(--cf-border)">
        <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancelar</button>
        <button type="button" id="dtx-save-btn" onclick="DashQuickTx.save()"
          style="padding:8px 22px;background:var(--cf-btn-dark);color:#fff;border:none;border-radius:8px;
                 font-size:14px;font-weight:500;cursor:pointer;min-width:100px;
                 transition:opacity .2s,background .2s">
          Guardar
        </button>
      </div>
    </div>
  </div>
</div>
<style>
/* ══ MODAL NUEVA TRANSACCIÓN — estilos únicos (reemplaza los 3 bloques anteriores) ══ */

/* ── Formulario ─────────────────────────────────────── */
.dtx-form-label {
  display: block; font-size: 12px; font-weight: 500; color: var(--cf-muted);
  text-transform: uppercase; letter-spacing: .04em; margin-bottom: 5px;
}
.dtx-form-control {
  width: 100%; font-size: 14px; padding: 8px 12px;
  border: 1px solid var(--cf-border); border-radius: 8px;
  background: var(--cf-surface-2); color: var(--cf-ink-2); outline: none;
  transition: border-color .15s, background .15s; font-family: inherit;
}
.dtx-form-control:focus {
  border-color: var(--cf-blue-bd); background: var(--cf-surface);
  box-shadow: 0 0 0 3px rgba(165,180,252,.15);
}

/* ── Fila de tipos: UNA sola fila con scroll horizontal ─ */
.dtx-type-row {
  display: flex !important;
  flex-wrap: nowrap !important;
  gap: 8px;
  overflow-x: auto;
  padding-bottom: 6px;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: none;
  -ms-overflow-style: none;
}
.dtx-type-row::-webkit-scrollbar { display: none; }

/* ── Tarjeta de tipo: ancho fijo, nunca se encoge ─────── */
.dtx-type-card {
  cursor: pointer;
  border-radius: 10px;
  border: 2px solid var(--cf-border);
  background: var(--cf-surface-2);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 12px 6px 10px;
  gap: 7px;
  transition: border-color .2s, background .2s, box-shadow .2s;
  user-select: none;
  flex: 0 0 88px;
  min-width: 88px;
  width: 88px;
  box-sizing: border-box;
}
.dtx-type-card:hover { background: var(--cf-surface-3); }

/* ── Iconos ─────────────────────────────────────────── */
.dtx-type-icon {
  width: 44px; height: 44px; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  transition: transform .15s;
}
.dtx-type-card:hover .dtx-type-icon { transform: scale(1.05); }
.dtx-icon-inc  { background: var(--cf-green-bg); color: #1D9E75; }
.dtx-icon-exp  { background: var(--cf-red-bg); color: #D85A30; }
.dtx-icon-trf  { background: var(--cf-blue-bg); color: #3b82f6; }
.dtx-icon-cadj { background: var(--cf-blue-bg); color: #0891b2; }
.dtx-icon-dadj { background: var(--cf-purple-bg); color: #9333ea; }

.dtx-type-text { font-size: 11px; font-weight: 600; text-align: center; line-height: 1.3; }

/* ── Estados seleccionados ──────────────────────────── */
.dtx-income-card.dtx-selected   { border-color: #1D9E75; background: var(--cf-green-bg); box-shadow: 0 0 0 3px rgba(29,158,117,.1); }
.dtx-expense-card.dtx-selected  { border-color: #D85A30; background: var(--cf-red-bg); box-shadow: 0 0 0 3px rgba(216,90,48,.1); }
.dtx-transfer-card.dtx-selected { border-color: #3b82f6; background: var(--cf-blue-bg); box-shadow: 0 0 0 3px rgba(59,130,246,.1); }
.dtx-cadj-card.dtx-selected     { border-color: #0891b2; background: var(--cf-blue-bg); box-shadow: 0 0 0 3px rgba(8,145,178,.1); }
.dtx-dadj-card.dtx-selected     { border-color: #9333ea; background: var(--cf-purple-bg); box-shadow: 0 0 0 3px rgba(147,51,234,.1); }

/* ── Cuentas ────────────────────────────────────────── */
.dtx-acc-grid {
  display: flex; flex-wrap: nowrap; gap: 7px;
  overflow-x: auto; padding-bottom: 4px;
  scrollbar-width: none; -ms-overflow-style: none;
}
.dtx-acc-grid::-webkit-scrollbar { display: none; }
.dtx-acc-card {
  cursor: pointer; border-radius: 10px; border: 2px solid var(--cf-border);
  background: var(--cf-surface-2); padding: 10px 12px;
  transition: border-color .18s, background .18s, box-shadow .18s;
  user-select: none; position: relative; overflow: hidden; flex: 0 0 140px;
}
.dtx-acc-card:hover { background: var(--cf-surface-3); border-color: var(--cf-border-2); }
.dtx-acc-card.dtx-sel-origin { border-color: var(--cf-ink-2); background: var(--cf-surface-2); box-shadow: 0 0 0 3px rgba(55,65,81,.1); }
.dtx-acc-card.dtx-sel-origin::after {
  content: ''; position: absolute; top: 6px; right: 6px;
  width: 8px; height: 8px; border-radius: 50%; background: var(--cf-btn-dark);
}
.dtx-acc-card.dtx-sel-dest { border-color: #3b82f6; background: var(--cf-blue-bg); box-shadow: 0 0 0 3px rgba(59,130,246,.1); }
.dtx-acc-card.dtx-sel-dest::after {
  content: ''; position: absolute; top: 6px; right: 6px;
  width: 8px; height: 8px; border-radius: 50%; background: #3b82f6;
}
.dtx-acc-name { font-size: 12px; font-weight: 600; color: var(--cf-ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-bottom: 3px; }
.dtx-acc-bal  { font-size: 11px; color: var(--cf-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.dtx-acc-cur  { font-size: 9px; color: var(--cf-faint); text-transform: uppercase; letter-spacing: .05em; margin-top: 2px; font-weight: 600; }

/* ── Spinner del botón Guardar ──────────────────────── */
@keyframes dtxSpin {
  from { transform: rotate(0deg); }
  to   { transform: rotate(360deg); }
}
#dtx-save-btn:disabled { opacity: .7; cursor: not-allowed; }
</style>
<!-- ════════════════════════════════════════════
     SCRIPTS
════════════════════════════════════════════ -->
<script src="assets/js/modules/dashboard.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/modules/dashboard.js') ?>"></script>
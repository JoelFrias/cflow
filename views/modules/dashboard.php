<?php
// views/modules/dashboard.php
// Solo frontend — datos via AJAX desde ajax/dashboard.php (lógica en assets/js/modules/dashboard.js)
?>


<div id="db">

  <!-- ── Encabezado + período ── -->
  <div class="db-head">
    <div>
      <div class="db-greeting" id="db-greeting">Buenos días</div>
      <?= cf_page_title('dashboard', 'Resumen financiero') ?>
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
      <button type="button" class="db-custom-btn" data-bs-toggle="modal" data-bs-target="#dbCustomModal"><i class="fas fa-sliders-h" aria-hidden="true"></i> Personalizar</button>
    </div>
  </div>

  <div id="db-onboard"></div>

  <!-- Cada data-block se puede ocultar y reordenar dentro de su data-zone (assets/js/dashboard-layout.js) -->
  <div data-zone="main" class="db-blocks">

  <!-- ── Avisos (debajo del título) ── -->
  <div data-block="avisos" data-label="Avisos de pagos, presupuestos y recordatorios">
    <div id="reminder-notif">
      <i class="fas fa-bell notif-icon"></i>
      <span class="notif-text">
        Tienes <strong id="notif-count">0</strong> recordatorio(s) pendiente(s).
        <a href="?module=reminders">Ver recordatorios →</a>
      </span>
      <button class="notif-close" onclick="dismissReminderNotif()" title="Cerrar"><i class="fas fa-times"></i></button>
    </div>
    <div id="db-card-alert"></div>
    <div id="db-budget-alert"></div>
  </div>

  <!-- ── Resumen: balance + indicadores del período ── -->
  <div class="card db-summary" data-block="balance" data-label="Balance del período">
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
  <div class="tip" data-block="consejo" data-label="Consejo del día"><i class="fas fa-lightbulb"></i><span id="tip-text"></span></div>

  <!-- ── Acciones rápidas ── -->
  <div class="qa-row" aria-label="Acciones rápidas" data-block="acciones" data-label="Acciones rápidas">
    <a href="?module=accounts" class="qa-btn purple"><i class="fas fa-wallet"></i> Cuentas</a>
    <a href="?module=cards" class="qa-btn teal"><i class="fas fa-credit-card"></i> Tarjetas</a>
    <a href="?module=debts" class="qa-btn red"><i class="fas fa-hand-holding-usd"></i> Pagar deuda</a>
    <a href="?module=goals" class="qa-btn green"><i class="fas fa-piggy-bank"></i> Nueva meta</a>
    <a href="?module=budgets" class="qa-btn blue"><i class="fas fa-chart-pie"></i> Presupuestos</a>
    <a href="?module=recurring" class="qa-btn amber"><i class="fas fa-redo"></i> Recurrentes</a>
    <a href="?module=reminders" class="qa-btn amber"><i class="fas fa-bell"></i> Recordatorio</a>
  </div>

  <!-- ── Pestañas ── -->
  <div data-block="secciones" data-label="Pestañas (Resumen, Análisis y Pendientes)">
  <div class="db-tabs" role="tablist">
    <button class="db-tab active" role="tab" data-tab="overview" aria-selected="true"><i class="fas fa-home"></i> Resumen</button>
    <button class="db-tab" role="tab" data-tab="analysis" aria-selected="false"><i class="fas fa-chart-bar"></i> Análisis</button>
    <button class="db-tab" role="tab" data-tab="pending" aria-selected="false"><i class="fas fa-tasks"></i> Pendientes <span class="cnt" id="pending-count" style="display:none"></span></button>
  </div>

  <!-- ═══ Resumen ═══ -->
  <section class="db-pane active" id="pane-overview" role="tabpanel">
    <div class="db-grid wide" data-zone="overview">
      <div class="card" data-block="movimientos" data-label="Últimos movimientos"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-history" style="color:var(--blue)"></i> Últimos movimientos</span>
          <a href="?module=transactions" class="sec-link">Ver todos</a>
        </div>
        <div id="tx-container"><div class="sk sk-line"></div><div class="sk sk-line" style="width:75%"></div><div class="sk sk-line" style="width:60%"></div></div>
      </div></div>

      <div class="db-col">
        <div class="card" data-block="perspectiva" data-label="Perspectiva del período"><div class="card-body">
          <div class="sec-head"><span class="sec-title"><i class="fas fa-lightbulb" style="color:var(--amber)"></i> Perspectiva del período</span></div>
          <div id="insight-list">
            <div class="insight-item"><div class="sk sk-line" style="width:80%"></div></div>
            <div class="insight-item"><div class="sk sk-line" style="width:65%"></div></div>
          </div>
        </div></div>

        <div class="card" data-block="cuentas" data-label="Mis cuentas"><div class="card-body">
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
    <div class="db-grid two" data-zone="analysis">
      <div class="card" data-block="categorias" data-label="Gastos por categoría"><div class="card-body">
        <div class="sec-head"><span class="sec-title"><i class="fas fa-chart-bar" style="color:var(--blue)"></i> Gastos por categoría</span></div>
        <div id="cat-box"></div>
      </div></div>
      <div class="card" data-block="tendencia" data-label="Tendencia de balance"><div class="card-body">
        <div class="sec-head"><span class="sec-title"><i class="fas fa-chart-line" style="color:var(--blue)"></i> Tendencia de balance <span class="pill">RD$</span></span></div>
        <div id="bal-box"></div>
      </div></div>
      <div class="card db-span" data-block="flujo" data-label="Flujo mensual"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-exchange-alt" style="color:var(--blue)"></i> Flujo mensual <span id="cashflow-year" style="color:var(--muted);font-weight:400;font-size:12px"></span></span>
        </div>
        <div id="cash-box"></div>
      </div></div>
    </div>
  </section>

  <!-- ═══ Pendientes ═══ -->
  <section class="db-pane" id="pane-pending" role="tabpanel">
    <div class="db-grid" data-zone="pending">
      <div class="card" data-block="deudas" data-label="Deudas"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-exclamation-circle" style="color:var(--amber)"></i> Deudas</span>
          <a href="?module=debts" class="sec-link">Gestionar</a>
        </div>
        <div id="debts-container"><div class="sk sk-val"></div><div class="sk sk-sm"></div></div>
      </div></div>
      <div class="card" data-block="recordatorios" data-label="Recordatorios"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-bell" style="color:var(--blue)"></i> Recordatorios</span>
          <a href="?module=reminders" class="sec-link">Ver todos</a>
        </div>
        <div id="reminders-container"><div class="sk sk-line"></div><div class="sk sk-line" style="width:70%"></div></div>
      </div></div>
      <div class="card" data-block="recurrentes" data-label="Próximos recurrentes"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-redo" style="color:var(--amber)"></i> Próximos recurrentes</span>
          <a href="?module=recurring" class="sec-link">Gestionar</a>
        </div>
        <div id="recurring-container"><div class="sk sk-line"></div><div class="sk sk-line" style="width:70%"></div></div>
      </div></div>
      <div class="card" data-block="presupuestos" data-label="Presupuestos del mes"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-chart-pie" style="color:var(--purple)"></i> Presupuestos del mes</span>
          <a href="?module=budgets" class="sec-link">Gestionar</a>
        </div>
        <div id="budgets-container"><div class="sk sk-line"></div><div class="sk sk-line" style="width:70%"></div></div>
      </div></div>
      <div class="card" data-block="metas" data-label="Metas de ahorro"><div class="card-body">
        <div class="sec-head">
          <span class="sec-title"><i class="fas fa-piggy-bank" style="color:var(--green)"></i> Metas de ahorro</span>
          <a href="?module=goals" class="sec-link">Ver todas</a>
        </div>
        <div id="goals-container"><div class="sk sk-line"></div><div class="sk sk-line" style="width:70%"></div></div>
      </div></div>
    </div>
  </section>
  </div><!-- /secciones -->

  </div><!-- /zona principal -->

</div>

<!-- ── Personalizar Inicio ── -->
<div class="modal fade" id="dbCustomModal" tabindex="-1" aria-labelledby="dbCustomTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content cf-modal">
      <div class="modal-header">
        <h2 class="modal-title" id="dbCustomTitle">Personalizar Inicio</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <p class="dbc-help">Enciende lo que quieras ver y muévelo con las flechas.</p>
        <div id="db-custom-list"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light me-auto" id="db-custom-reset">Restablecer</button>
        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Listo</button>
      </div>
    </div>
  </div>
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
        <h2 class="modal-title h5" style="font-size:16px;font-weight:500">Nueva Transacción</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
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
              <span class="dtx-type-text" style="color:var(--cf-income)">Ingreso</span>
            </label>

            <!-- Gasto -->
            <label class="dtx-type-card dtx-expense-card dtx-selected" id="dtx-labelExpense">
              <input type="radio" name="dtx-type" value="expense" class="d-none" id="dtx-typeExpense" checked>
              <span class="dtx-type-icon dtx-icon-exp">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 16V8M8.5 11.5l3.5-3.5 3.5 3.5"/></svg>
              </span>
              <span class="dtx-type-text" style="color:var(--cf-expense)">Gasto</span>
            </label>

            <!-- Transferencia -->
            <label class="dtx-type-card dtx-transfer-card" id="dtx-labelTransfer">
              <input type="radio" name="dtx-type" value="transfer" class="d-none" id="dtx-typeTransfer">
              <span class="dtx-type-icon dtx-icon-trf">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8h14M15 4l4 4-4 4"/><path d="M19 16H5M9 12l-4 4 4 4"/></svg>
              </span>
              <span class="dtx-type-text" style="color:var(--cf-transfer)">Transferencia</span>
            </label>

          </div>
        </div>

        <!-- Cuenta origen -->
        <div class="mb-3">
          <label class="dtx-form-label" id="dtx-labelOrigin">Cuenta</label>
          <div class="dtx-acc-grid" id="dtx-acc-origin" role="group" aria-labelledby="dtx-labelOrigin" tabindex="0">
            <div style="color:var(--cf-faint);font-size:13px;padding:10px 0">Cargando cuentas…</div>
          </div>
          <input type="hidden" id="dtx-account-id">
        </div>

        <!-- Cuenta destino (solo transferencia) -->
        <div class="mb-3 d-none" id="dtx-transferToDiv">
          <label class="dtx-form-label" id="dtx-labelDest">Cuenta destino</label>
          <div class="dtx-acc-grid" id="dtx-acc-dest" role="group" aria-labelledby="dtx-labelDest" tabindex="0"></div>
          <input type="hidden" id="dtx-transfer-to">
        </div>

        <!-- Categoría -->
        <div class="mb-3" id="dtx-categoryDiv">
          <label class="dtx-form-label" for="dtx-category-id">Categoría</label>
          <select id="dtx-category-id" class="dtx-form-control"></select>
        </div>

        <!-- Monto -->
        <div class="mb-3">
          <label class="dtx-form-label" for="dtx-amount">Monto</label>
          <input type="number" step="0.01" id="dtx-amount" class="dtx-form-control" placeholder="0.00">
        </div>
        <div class="mb-3 d-none" id="dtx-equiv-div">
          <label class="dtx-form-label" id="dtx-equiv-label" for="dtx-equiv">Equivalente en RD$</label>
          <input type="number" step="0.01" id="dtx-equiv" class="dtx-form-control" placeholder="0.00">
        </div>

        <div class="form-check mb-3 d-none" id="dtx-tax-div">
            <input type="checkbox" class="form-check-input" id="dtx-tax">
            <label class="form-check-label" for="dtx-tax">Agregar cobro de impuesto (0.20 % DGII)</label>
            <div class="form-text">Se anota como un gasto aparte. Entre tus propias cuentas no se cobra.</div>
        </div>

        <!-- Descripción -->
        <div class="mb-1">
          <label class="dtx-form-label" for="dtx-description">Descripción <span style="font-weight:400;color:var(--cf-faint)">(opcional)</span></label>
          <textarea id="dtx-description" maxlength="255" class="dtx-form-control" rows="2" placeholder="Ej: Compra en supermercado…"></textarea>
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
<!-- ════════════════════════════════════════════
     SCRIPTS
════════════════════════════════════════════ -->
<script src="<?= asset('assets/js/dashboard-layout.js') ?>"></script>
<script src="<?= asset('assets/js/modules/dashboard.js') ?>"></script>
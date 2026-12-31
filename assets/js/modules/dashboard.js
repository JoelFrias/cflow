// assets/js/modules/dashboard.js — extraído de views/modules/dashboard.php (sin cambios de lógica).
// Escape HTML para todo dato de usuario que se inserta con innerHTML/plantillas
function esc(s) { return CF.esc(s); }
/* ── Config Chart.js ─────────────────────────────────── */
(window.cfApplyChartTheme || function(){ Chart.defaults.color = '#71717a'; Chart.defaults.borderColor = '#e8e5df'; })();
Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
Chart.defaults.font.size   = 11;

const AJAX = 'ajax/dashboard.php';

let chartCat  = null;
let chartBal  = null;
let chartCash = null;

/* ── Helpers ─────────────────────────────────────────── */
const $   = id => document.getElementById(id);
const fmt = v  => CF.money(v);
const fmtd = d => { const [y,m,day] = d.split('-'); return `${day}/${m}/${y}`; };
const fmtUSD = v => CF.money(v, 'USD');

const toLocalDate = CF.isoDate;   // fecha local, nunca la de UTC (ver core.js)

/* ── Saludo según hora ────────────────────────────────── */
const hr = new Date().getHours();
$('db-greeting').textContent = hr < 12 ? 'Buenos días' : hr < 19 ? 'Buenas tardes' : 'Buenas noches';

/* ── Tip del día ─────────────────────────────────────── */
const TIPS = [
  'Ahorra aunque sea una pequeña cantidad cada semana.',
  'Guarda primero y gasta después, no al revés.',
  'Separa el dinero del ahorro en otra cuenta.',
  'Evita gastar todo lo que ganas.',
  'Ten siempre un fondo para emergencias.',
  'Aprovecha ofertas solo si realmente necesitas el producto.',
  'Reduce gastos innecesarios poco a poco.',
  'Lleva control de lo que gastas diariamente.',
  'Evita compras impulsivas.',
  'Ahorra cualquier dinero extra que recibas.',
  'Establece una meta de ahorro mensual.',
  'No toques tus ahorros sin una razón importante.',
  'Usa listas antes de salir a comprar.',
  'Revisa tus gastos cada semana.',
  'Empieza con metas pequeñas y ve aumentando.',
  'Evita endeudarte si no es necesario.',
  'Paga siempre a tiempo para evitar recargos.',
  'Prioriza pagar las deudas más urgentes.',
  'No tomes nuevas deudas mientras pagas otras.',
  'Paga más del mínimo siempre que puedas.',
  'Organiza todas tus deudas en una lista.',
  'Evita usar la tarjeta si ya tienes deudas.',
  'Negocia pagos si no puedes cumplir.',
  'Reduce gastos para pagar deudas más rápido.',
  'No ignores las deudas, enfréntalas.',
  'Ten un plan claro para salir de deudas.',
  'Usa ingresos extra para abonar a deudas.',
  'Evita préstamos rápidos con altos intereses.',
  'No uses una deuda para pagar otra sin estrategia.',
  'Celebra cada deuda que logres pagar.',
  'El dinero es una herramienta, no un fin.',
  'La disciplina vale más que ganar mucho dinero.',
  'No compres por presión social.',
  'Aprende a diferenciar necesidad de deseo.',
  'Ser constante es más importante que empezar perfecto.',
  'Tus hábitos financieros definen tu futuro.',
  'No necesitas ganar más para empezar a ahorrar.',
  'Pequeños cambios hacen grandes diferencias.',
  'El control del dinero empieza con la conciencia.',
  'Evita compararte con otros.',
  'Piensa antes de gastar.',
  'Construye hábitos, no excusas.',
  'El progreso es mejor que la perfección.',
  'Educarte financieramente es una inversión.',
  'La paciencia es clave para mejorar tus finanzas.'
];
$('tip-text').textContent = TIPS[Math.floor(Math.random() * TIPS.length)];

/* ── Estado del período ──────────────────────────────── */
let period   = 'current_month';
let dateFrom = '';
let dateTo   = '';

function payload() {
  const p = { period, today: CF.today() };
  if (period === 'custom') { p.date_from = dateFrom; p.date_to = dateTo; }
  return p;
}

/* Estado vacío: siempre un mensaje claro (y una acción), nunca una tabla o gráfica vacía */
function emptyBox(icon, text, linkHref, linkText, ok) {
  return `<div class="empty${ok ? ' ok' : ''}"><i class="fas ${icon}"></i>${text}${linkHref ? `<br><a href="${linkHref}">${linkText}</a>` : ''}</div>`;
}
const daysUntil  = iso => Math.round((new Date(iso + 'T00:00:00') - new Date(CF.today() + 'T00:00:00')) / 86400000);

/* ── Resumen: balance + indicadores ───────────────────── */
function skeletonKPIs() {
  $('kpi-balance').innerHTML = '<div class="sk sk-val" style="width:180px;height:32px"></div>';
  $('kpi-balance-sub').textContent = '';
  $('kpi-grid').innerHTML = Array(4).fill(0).map(() =>
    `<div class="db-stat"><div class="sk sk-sm" style="margin-bottom:8px"></div><div class="sk sk-val" style="width:80%"></div></div>`).join('');
}

function renderKPIs(d) {
    $('range-label').textContent = `${fmtd(d.date_from)} – ${fmtd(d.date_to)}`;

    $('kpi-balance').textContent = fmt(d.total_dop);
    $('kpi-balance-sub').textContent = Number(d.total_usd) !== 0 ? `Además ${fmtUSD(d.total_usd)} en cuentas USD` : 'Suma de tus cuentas en RD$';

    const ratio = d.total_income > 0 ? ((d.total_expense / d.total_income) * 100).toFixed(0) + '% de los ingresos' : 'Sin ingresos en el período';
    const pos = d.net_cashflow >= 0;
    const owedUsd = Number(d.total_owed_usd) > 0 ? `<span>+ ${fmtUSD(d.total_owed_usd)} en tarjetas USD</span>` : '<span>Deudas + tarjetas</span>';
    $('kpi-grid').innerHTML = `
      <div class="db-stat income"><small>Ingresos</small><b>${fmt(d.total_income)}</b><span>Del período</span></div>
      <div class="db-stat expense"><small>Gastos</small><b>${fmt(d.total_expense)}</b><span>${ratio}</span></div>
      <div class="db-stat ${pos ? 'pos' : 'neg'}"><small>Flujo neto</small><b>${pos ? '' : '–'}${fmt(Math.abs(d.net_cashflow))}</b><span>${pos ? 'Superávit' : 'Déficit'}</span></div>
      <div class="db-stat owed"><small>Total adeudado</small><b>${fmt(d.total_owed)}</b>${owedUsd}</div>`;

    renderInsights(d);
}

/* ── Perspectiva ──────────────────────────────────────── */
function renderInsights(d) {
  const insights = [];
  if (d.total_income > 0) {
    const ratio = (d.total_expense / d.total_income) * 100;
    if (ratio >= 100)      insights.push({ dot: 'red',   text: `Tus gastos <strong>superan tus ingresos</strong> en un ${(ratio - 100).toFixed(0)}% este período. Considera reducir gastos no esenciales.` });
    else if (ratio >= 80)  insights.push({ dot: 'amber', text: `Tus gastos representan el <strong>${ratio.toFixed(0)}% de tus ingresos</strong>. Margen de ahorro ajustado.` });
    else                   insights.push({ dot: 'green', text: `Tus gastos representan el <strong>${ratio.toFixed(0)}% de tus ingresos</strong>. Buen margen de ahorro este período.` });
  } else {
    insights.push({ dot: 'blue', text: 'No hay ingresos registrados en el período seleccionado.' });
  }

  if (d.total_owed > 0) {
    const pct = d.total_dop > 0 ? ((d.total_owed / d.total_dop) * 100).toFixed(0) : null;
    const usd = d.total_owed_usd > 0 ? ` (más ${fmtUSD(d.total_owed_usd)})` : '';
    insights.push({ dot: 'amber', text: `Tienes <strong>${fmt(d.total_owed)}</strong>${usd} en deudas y tarjetas${pct ? ', equivalente al ' + pct + '% de tu balance' : ''}.` });
  } else {
    insights.push({ dot: 'green', text: 'Sin saldo deudor en tarjetas ni deudas pendientes. ¡Buen trabajo!' });
  }

  if (d.total_expense > 0 && d.date_from && d.date_to) {
    const days = Math.max(1, Math.round((new Date(d.date_to + 'T00:00:00') - new Date(d.date_from + 'T00:00:00')) / 86400000) + 1);
    insights.push({ dot: 'blue', text: `Tu gasto promedio es de <strong>${fmt(d.total_expense / days)}</strong> por día.` });
  } else {
    insights.push({ dot: 'muted', text: 'Sin gastos en el período. Empieza registrando tus movimientos.' });
  }

  $('insight-list').innerHTML = insights.map(i => `
    <div class="insight-item"><div class="insight-dot ${i.dot}"></div><div class="insight-text">${i.text}</div></div>`).join('');
}

/* ── Últimos movimientos (de todos los módulos) ───────── */
const KIND_TITLE = { debt_payment: 'Pago de deuda', card_payment: 'Pago de tarjeta', goal_contribution: 'Abono a meta', opening_balance: 'Saldo inicial' };
const KIND_ICON  = { debt_payment: 'fa-hand-holding-usd', card_payment: 'fa-credit-card', goal_contribution: 'fa-piggy-bank' };
function renderTx(d) {
  const c = $('tx-container');
    if (!d.transactions.length) {
      c.innerHTML = emptyBox('fa-receipt', 'Aún no hay movimientos en este período.', null, '');
      c.insertAdjacentHTML('beforeend', '<div style="text-align:center"><a href="#" class="sec-link" onclick="DashQuickTx.open();return false">Registrar el primero</a></div>');
      return;
    }
    c.innerHTML = d.transactions.map(t => {
      const trf = t.type === 'transfer', inc = t.type === 'income';
      const tone = trf ? 'blue' : inc ? 'income' : 'expense';
      const icon = KIND_ICON[t.kind] || (trf ? 'fa-exchange-alt' : inc ? 'fa-arrow-down' : 'fa-arrow-up');
      const title = KIND_TITLE[t.kind] || (trf ? 'Transferencia' : t.category_name ?? 'Sin categoría');
      // «Pago de deuda: Banco» bajo el título «Pago de deuda» se queda en «Banco»
      let note = t.description || '';
      if (note === title) note = '';
      else if (note.startsWith(title + ':')) note = note.slice(title.length + 1).trim();
      const account = (t.account_name ?? '') + (t.dest_name ? ' → ' + t.dest_name : '');
      const cur = t.original_currency_code && t.original_currency_code !== 'DOP' ? ` <span class="pill">${esc(t.original_currency_code)}</span>` : '';
      return `<div class="row-item">
        <div class="row-main">
          <span class="row-ico ${tone}"><i class="fas ${icon}"></i></span>
          <div style="min-width:0">
            <div class="row-lbl">${esc(title)}${cur}</div>
            <div class="row-sub">${fmtd(t.date)} · ${esc(account)}${note ? ' · ' + esc(note) : ''}</div>
          </div>
        </div>
        <div class="row-amt ${trf ? '' : tone}">${trf ? '' : inc ? '+ ' : '– '}${esc(t.symbol)}${CF.fmt(t.original_amount)}</div>
      </div>`;
    }).join('');
}

/* ── Cuentas ──────────────────────────────────────────── */
const ACC_TYPES = { cash: 'Efectivo', bank: 'Banco', wallet: 'Wallet', savings: 'Ahorro' };
function renderAccounts(d) {
  const c = $('accounts-container');
    if (!d.accounts.length) {
      c.innerHTML = emptyBox('fa-wallet', 'Todavía no tienes cuentas.', '?module=accounts', 'Crear mi primera cuenta');
      return;
    }
    c.innerHTML = d.accounts.map(a => {
      const money = a.currency_code === 'USD' ? fmtUSD(a.balance) : fmt(a.balance);
      return `<div class="row-item">
        <div class="row-main"><span class="row-ico purple"><i class="fas fa-wallet"></i></span>
          <div style="min-width:0"><div class="row-lbl">${esc(a.name)}</div><div class="row-sub">${ACC_TYPES[a.type] || esc(a.type)} · ${esc(a.currency_code)}</div></div></div>
        <div class="acc-mini-bal" style="${a.balance < 0 ? 'color:var(--red)' : ''}">${money}</div>
      </div>`;
    }).join('') + (d.cards_count ? `<div class="row-sub" style="margin-top:10px">${d.cards_count} tarjeta(s) · <a class="sec-link" href="?module=cards">ver tarjetas</a></div>` : '');
}

/* ── Gráficas (se crean al abrir "Análisis"; si no hay datos, mensaje en lugar de gráfica) ── */
const PAL = ['#3b82f6','#10b981','#f59e0b','#ef4444','#8b5cf6','#ec4899','#06b6d4','#84cc16','#f97316','#6366f1'];
const axisMoney = v => 'RD$ ' + v.toLocaleString();

function mountChart(boxId, canvasId, cls) {
  $(boxId).innerHTML = `<div class="chart-wrap ${cls || ''}"><canvas id="${canvasId}"></canvas></div>`;
  return $(canvasId);
}

function renderCatChart(d) {
    if (chartCat) { chartCat.destroy(); chartCat = null; }
    if (!d.labels.length) {
      $('cat-box').innerHTML = emptyBox('fa-chart-bar', 'Sin gastos en este período.', '#', 'Registrar un gasto');
      $('cat-box').querySelector('a').onclick = e => { e.preventDefault(); DashQuickTx.open(); };
      return;
    }
    chartCat = new Chart(mountChart('cat-box', 'chartCategory'), {
      type: 'bar',
      data: { labels: d.labels, datasets: [{ data: d.values, backgroundColor: PAL.slice(0, d.labels.length), borderRadius: 5, borderWidth: 0 }] },
      options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: { callbacks: { label: ctx => fmt(ctx.raw) } } },
        scales: { x: { grid: { color: Chart.defaults.borderColor }, ticks: { callback: axisMoney } }, y: { grid: { display: false } } }
      }
    });
}

function renderBalChart(d) {
    if (chartBal) { chartBal.destroy(); chartBal = null; }
    if (!d.has_movements) {
      $('bal-box').innerHTML = emptyBox('fa-chart-line', 'Sin movimientos en cuentas RD$ durante este período, el balance no cambió.');
      return;
    }
    const canvas = mountChart('bal-box', 'chartBalance');
    const grad = canvas.getContext('2d').createLinearGradient(0, 0, 0, 250);
    grad.addColorStop(0, 'rgba(37,99,235,.14)'); grad.addColorStop(1, 'rgba(37,99,235,0)');
    chartBal = new Chart(canvas, {
      type: 'line',
      data: { labels: d.labels, datasets: [{ data: d.balances, borderColor: '#2563eb', backgroundColor: grad, borderWidth: 2,
        pointRadius: d.labels.length > 50 ? 0 : 3, pointHoverRadius: 5, fill: true, tension: .4 }] },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: { callbacks: { label: ctx => fmt(ctx.raw) } } },
        scales: { x: { grid: { color: Chart.defaults.borderColor } }, y: { grid: { color: Chart.defaults.borderColor }, ticks: { callback: axisMoney } } }
      }
    });
}

function renderCashChart(d) {
    $('cashflow-year').textContent = d.year;
    if (chartCash) { chartCash.destroy(); chartCash = null; }
    if (!d.has_movements) {
      $('cash-box').innerHTML = emptyBox('fa-exchange-alt', `Sin ingresos ni gastos registrados en ${d.year}.`);
      return;
    }
    chartCash = new Chart(mountChart('cash-box', 'chartCashflow', 'short'), {
      type: 'bar',
      data: {
        labels: d.cashflow.map(r => r.month),
        datasets: [
          { label: 'Ingresos', data: d.cashflow.map(r => r.income),  backgroundColor: 'rgba(16,185,129,.7)', borderRadius: 4, borderWidth: 0 },
          { label: 'Gastos',   data: d.cashflow.map(r => r.expense), backgroundColor: 'rgba(239,68,68,.7)',   borderRadius: 4, borderWidth: 0 }
        ]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { labels: { boxWidth: 10, padding: 16, font: { size: 11 } } }, tooltip: { callbacks: { label: ctx => `${ctx.dataset.label}: ${fmt(ctx.raw)}` } } },
        scales: { x: { grid: { color: Chart.defaults.borderColor } }, y: { grid: { color: Chart.defaults.borderColor }, ticks: { callback: axisMoney } } }
      }
    });
}

/* ── Pendientes ───────────────────────────────────────── */
const pendingParts = { debts: 0, reminders: 0 };
function updatePendingBadge() {
  const n = pendingParts.debts + pendingParts.reminders, b = $('pending-count');
  b.textContent = n; b.style.display = n > 0 ? '' : 'none';
}

function renderDebts(d) {
  const c = $('debts-container');
    pendingParts.debts = (d.upcoming_debts || []).length; updatePendingBadge();
    if (!d.pending_count) { c.innerHTML = emptyBox('fa-check-circle', 'Sin deudas pendientes.', null, '', true); return; }
    const upcoming = d.upcoming_debts.map(dbt => {
      const days = daysUntil(dbt.due_date);
      const when = days < 0 ? `Vencida hace ${-days} d` : days === 0 ? 'Vence hoy' : `Vence en ${days} d`;
      return `<div class="row-item">
        <div class="row-main"><span class="row-ico ${days <= 3 ? 'expense' : 'amber'}"><i class="fas fa-hand-holding-usd"></i></span>
          <div style="min-width:0"><div class="row-lbl">${esc(dbt.creditor)}</div><div class="row-sub ${days < 0 ? 'late' : ''}">${when} · ${fmtd(dbt.due_date)}</div></div></div>
        <div class="row-amt expense">${fmt(dbt.remaining)}</div></div>`;
    }).join('');
    c.innerHTML = `
      <div style="margin-bottom:12px">
        <div style="font-size:20px;font-weight:700;color:var(--red)">${fmt(d.pending_amount)}</div>
        <div class="row-sub">${d.pending_count} deuda(s) activa(s)</div>
      </div>
      ${upcoming || '<div class="row-sub">Ninguna vence en los próximos 30 días.</div>'}`;
}

function renderReminders(d) {
  const c = $('reminders-container');
    pendingParts.reminders = d.reminders.length; updatePendingBadge();
    if (!d.reminders.length) { c.innerHTML = emptyBox('fa-check-circle', 'Sin recordatorios pendientes.', '?module=reminders', 'Crear recordatorio', true); return; }
    const today = CF.today();
    c.innerHTML = d.reminders.map(r => {
      const late = r.reminder_date < today;
      return `<div class="row-item">
        <div class="row-main"><span class="row-ico ${late ? 'expense' : 'blue'}"><i class="fas fa-bell"></i></span>
          <div style="min-width:0"><div class="row-lbl">${esc(r.title)}</div>
          <div class="row-sub ${late ? 'late' : ''}">${fmtd(r.reminder_date)}${late ? ' · vencido' : ''}${r.is_recurring ? ' · se repite' : ''}</div></div></div>
      </div>`;
    }).join('');
}

const FREQ = { weekly: 'Semanal', biweekly: 'Quincenal', monthly: 'Mensual', yearly: 'Anual' };
function renderRecurring(d) {
  const c = $('recurring-container');
    if (!d.recurring.length) { c.innerHTML = emptyBox('fa-redo', 'No tienes movimientos recurrentes activos.', '?module=recurring', 'Crear uno'); return; }
    c.innerHTML = d.recurring.map(r => {
      const inc = r.type === 'income', days = daysUntil(r.next_date);
      return `<div class="row-item">
        <div class="row-main"><span class="row-ico ${inc ? 'income' : 'expense'}"><i class="fas fa-redo"></i></span>
          <div style="min-width:0"><div class="row-lbl">${esc(r.description || r.category_name)}</div>
          <div class="row-sub">${FREQ[r.frequency] || esc(r.frequency)} · ${fmtd(r.next_date)}${days >= 0 ? ` · en ${days} d` : ''}</div></div></div>
        <div class="row-amt ${inc ? 'income' : 'expense'}">${inc ? '+' : '–'} ${fmt(r.amount)}</div></div>`;
    }).join('');
}

function renderBudgets(d) {
  const c = $('budgets-container');
    if (!d.count) { c.innerHTML = emptyBox('fa-chart-pie', 'Aún no defines presupuestos para este mes.', '?module=budgets', 'Crear presupuesto'); return; }
    const pct = d.total_budget > 0 ? Math.round(d.total_spent / d.total_budget * 100) : 0;
    c.innerHTML = `<div class="row-sub" style="margin-bottom:12px">Gastado ${fmt(d.total_spent)} de ${fmt(d.total_budget)} (${pct}%)</div>` +
      d.budgets.map(b => `<div class="prog-wrap">
        <div class="prog-top"><span>${esc(b.category_name)}</span><span style="color:var(--muted)">${Math.round(b.percent)}%</span></div>
        <div class="prog-bg"><div class="prog-fill ${b.status === 'over' ? 'danger' : b.status === 'warn' ? 'warn' : 'green'}" style="width:${Math.min(100, b.percent)}%"></div></div>
        <div class="prog-sub">${fmt(b.spent)} / ${fmt(b.amount_dop)}${b.remaining < 0 ? ' · excedido' : ''}</div></div>`).join('');
}

function renderGoals(d) {
  const c = $('goals-container');
    if (!d.goals.length) { c.innerHTML = emptyBox('fa-piggy-bank', 'Aún no tienes metas de ahorro.', '?module=goals', 'Crear una meta'); return; }
    c.innerHTML = d.goals.map(g => {
      const pct = g.target_amount > 0 ? Math.min(100, (g.current_amount / g.target_amount) * 100) : 0;
      return `<div class="prog-wrap">
        <div class="prog-top"><span>${esc(g.name)}</span><span style="color:var(--muted)">${pct.toFixed(0)}%</span></div>
        <div class="prog-bg"><div class="prog-fill ${pct >= 100 ? 'green' : ''}" style="width:${pct}%"></div></div>
        <div class="prog-sub">${fmt(g.current_amount)} / ${fmt(g.target_amount)}${g.deadline ? ' · ' + fmtd(g.deadline) : ''}</div></div>`;
    }).join('');
}

/* ── Avisos de arriba: primeros pasos y presupuestos al límite ── */
function renderOnboarding(o) {
  const box = $('db-onboard');
  if (o.has_account && o.has_transaction) { box.innerHTML = ''; return; }
  const step = (n, done, href, title, sub) =>
    `<li><a class="cf-step ${done ? 'done' : ''}" href="${href}">
       <span class="cf-step-n">${done ? '✓' : n}</span>
       <span><strong>${title}</strong><small>${sub}</small></span></a></li>`;
  box.innerHTML = `<section class="cf-onboard" aria-label="Primeros pasos">
    <h2>¡Bienvenido a CFlow! Empieza en 3 pasos</h2>
    <p>Con esto tu panel empezará a mostrar balances, gastos y tendencias.</p>
    <ol class="cf-steps">
      ${step(1, o.has_account, '?module=accounts', 'Crea tu primera cuenta', 'Efectivo, banco o billetera, en DOP o USD')}
      ${step(2, false, '?module=categories', 'Revisa tus categorías', 'Ya hay categorías base; añade las tuyas si quieres')}
      ${step(3, o.has_transaction, o.has_account ? '?module=transactions&new=1' : '?module=accounts', 'Registra tu primera transacción', 'Un ingreso o un gasto (atajo: tecla N)')}
    </ol></section>`;
}

/* Pagos de tarjeta vencidos (rojo) o por vencer. Solo avisa la fecha límite de pago, nunca el corte. */
function renderCardAlerts(list) {
  const style = { danger: ['danger', 'fa-circle-exclamation'], warn: ['warning', 'fa-clock'] };
  $('db-card-alert').innerHTML = (list || []).map(a =>
    `<div class="alert alert-${style[a.level][0]} d-flex align-items-start gap-2" role="${a.level === 'danger' ? 'alert' : 'status'}">
       <i class="fas ${style[a.level][1]} mt-1" aria-hidden="true"></i><div><strong>${esc(a.name)}:</strong> ${esc(a.text)} <a href="?module=cards">Ver tarjetas</a></div></div>`
  ).join('');
}

function renderBudgetAlerts(hot) {
  $('db-budget-alert').innerHTML = !hot.length ? '' :
    `<div class="alert alert-warning d-flex align-items-start gap-2" role="status">
       <i class="fas fa-chart-pie mt-1" aria-hidden="true"></i><div><strong>Presupuestos:</strong> ` +
    hot.map(b => `${esc(b.category_name)} al <strong>${b.percent.toFixed(0)}%</strong>${b.status === 'over' ? ' (excedido)' : ''}`).join(' · ') +
    ` · <a href="?module=budgets">Ver presupuestos</a></div></div>`;
}

/* ── Pestañas ─────────────────────────────────────────── */
let chartsDirty = true;
let chartSeq = 0;
function renderCharts() {
  const seq = ++chartSeq;
  chartsDirty = false;
  post('get_charts', payload()).then(d => {
    if (seq !== chartSeq) return;                 // ya se pidió otro período
    if (!d.success) { chartsDirty = true; return; }
    renderCatChart(d.categories); renderBalChart(d.trend); renderCashChart(d.cashflow);
  }).catch(() => { chartsDirty = true; });
}

function activateTab(name) {
  const wanted = document.querySelector(`.db-tab[data-tab="${name}"]`);
  if (!wanted || wanted.hidden) name = document.querySelector('.db-tab:not([hidden])')?.dataset.tab || 'overview';
  document.querySelectorAll('.db-tab').forEach(t => { const on = t.dataset.tab === name; t.classList.toggle('active', on); t.setAttribute('aria-selected', on); });
  document.querySelectorAll('.db-pane').forEach(p => p.classList.toggle('active', p.id === 'pane-' + name));
  try { sessionStorage.setItem('db-tab', name); } catch (e) {}
  if (name === 'analysis' && chartsDirty) renderCharts();
}
document.querySelectorAll('.db-tab').forEach(t => t.addEventListener('click', () => activateTab(t.dataset.tab)));

/* ── POST helper ─────────────────────────────────────  */
function post(action, extra = {}) {
  const fd = new FormData();
  fd.append('action', action);
  for (const [k, v] of Object.entries(extra)) fd.append(k, v);
  return fetch(AJAX, { method: 'POST', body: fd }).then(r => {
    if (r.status === 401) location.reload();      // sesión caducada: al recargar sale el inicio de sesión
    return r.json();
  });
}

/* ── Notificación de recordatorios pendientes ───────────
   Muestra una vez cada 5 horas usando localStorage.
   Si hay recordatorios pendientes, aparece un banner
   en la parte superior del dashboard.                    */
const NOTIF_KEY      = 'reminder_dismissed_at';
const NOTIF_COOLDOWN = 5 * 60 * 60 * 1000; // 5 horas en ms

function renderReminderNotif(reminders) {
  const notif = $('reminder-notif');
  if (!reminders.length) { notif.style.display = 'none'; return; }
  try {
    const lastDismissed = parseInt(localStorage.getItem(NOTIF_KEY) || '0');
    if (Date.now() - lastDismissed < NOTIF_COOLDOWN) return; // aún en cooldown
  } catch (e) { /* localStorage no disponible */ return; }

  $('notif-count').textContent = reminders.length;
  notif.style.opacity = '';
  notif.style.display = 'flex';
}

function dismissReminderNotif() {
  try { localStorage.setItem(NOTIF_KEY, String(Date.now())); } catch (e) {}
  const notif = $('reminder-notif');
  if (notif) { notif.style.opacity = '0'; notif.style.transition = 'opacity .3s'; setTimeout(() => notif.style.display = 'none', 300); }
}

/* ── Carga principal: UNA petición para todo lo que se ve al abrir ── */
let loadSeq = 0;
let lastLoad = 0;

/** quiet = refresco en segundo plano: actualiza las cifras sin volver a pintar los esqueletos. */
function load({ quiet = false } = {}) {
  const seq = ++loadSeq;
  lastLoad = Date.now();
  if (!quiet) skeletonKPIs();
  // Las gráficas solo se dibujan con la pestaña "Análisis" visible (Chart.js necesita tamaño real)
  chartsDirty = true;
  if ($('pane-analysis').classList.contains('active')) renderCharts();

  post('get_summary', payload()).then(d => {
    if (seq !== loadSeq) return;                  // llegó tarde: ya hay otra carga en curso
    if (!d.success) throw new Error(d.message);
    renderKPIs(d.kpis);
    renderTx(d.recent);
    renderAccounts(d.accounts);
    renderDebts(d.debts);
    renderReminders(d.reminders);
    renderRecurring(d.recurring);
    renderBudgets(d.budgets);
    renderGoals(d.goals);
    renderOnboarding(d.onboarding);
    renderBudgetAlerts(d.budget_alerts);
    renderCardAlerts(d.card_alerts);
    renderReminderNotif(d.reminders.reminders);
  }).catch(e => {
    if (seq !== loadSeq) return;
    lastLoad = 0;                                 // se reintenta al volver a la app
    CF.error('No se pudo actualizar el Inicio. Revisa tu conexión.', e, { tag: 'Inicio' });
  });
}

/*
 * El teléfono deja la página en memoria al cambiar de app: al volver se refresca sola. No hay consultas
 * periódicas (con la pantalla quieta el servidor no recibe nada) y como mucho una vez cada 30 s.
 */
const STALE_MS = 30000;
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'visible' && Date.now() - lastLoad > STALE_MS) load({ quiet: true });
});
window.addEventListener('pageshow', e => { if (e.persisted) load({ quiet: true }); });   // botón «atrás»

/* ── Eventos de período ──────────────────────────────  */
const periodSel   = $('period-select');
const customRange = $('custom-range');
const dateFromEl  = $('date-from');
const dateToEl    = $('date-to');

// ✅ Usa fecha LOCAL para evitar el bug de UTC/toISOString
const _today = new Date();
dateToEl.value   = toLocalDate(_today);
dateFromEl.value = toLocalDate(new Date(_today.getFullYear(), _today.getMonth(), 1));

periodSel.addEventListener('change', () => {
  period = periodSel.value;
  customRange.classList.toggle('on', period === 'custom');
  if (period !== 'custom') load();
});

$('btn-apply').addEventListener('click', () => {
  dateFrom = dateFromEl.value;
  dateTo   = dateToEl.value;
  if (dateFrom && dateTo) load();
});

/* ── Init ────────────────────────────────────────────  */
load();
try { activateTab(sessionStorage.getItem('db-tab') || 'overview'); } catch (e) { activateTab('overview'); }

/* ══════════════════════════════════════════════════════
   DashQuickTx — Modal de transacción rápida en dashboard
══════════════════════════════════════════════════════ */
/* ══════════════════════════════════════════════════════════════
   DashQuickTx — Modal de transacción rápida en dashboard
   Cambios:
     · Nuevos tipos: credit_adjustment / debit_adjustment
     · Bloqueo anti-doble-envío con flag _saving + spinner
══════════════════════════════════════════════════════════════ */
const DashQuickTx = (() => {
  const AJAX = 'ajax/transactions.php';

  let _accounts    = [];
  let _incCats     = [];
  let _expCats     = [];
  let _adjIncCats  = [];   // categorías de ajuste crédito (income + is_adjustment=1)
  let _adjExpCats  = [];   // categorías de ajuste débito  (expense + is_adjustment=1)
  let _modalInst   = null;
  let _saving      = false; // ← bandera anti-doble-envío

  // esc() es el global de este archivo (CF.esc)
  function fmtBal(n) { return CF.fmt(n); }
  function err(msg) { CF.toast('error', msg, { title: 'Error' }); }
  function ok(msg) { CF.success(msg, { title: '¡Listo!' }); }

  // ── Estado del botón Guardar ──────────────────────────────
  function setBtnLoading(loading) {
    const btn = document.getElementById('dtx-save-btn');
    if (!btn) return;
    if (loading) {
      btn.disabled = true;
      btn.innerHTML = `<span style="display:inline-flex;align-items:center;gap:7px">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"
             style="animation:dtxSpin .7s linear infinite">
          <path d="M21 12a9 9 0 1 1-6.219-8.56"/>
        </svg>
        Guardando…
      </span>`;
    } else {
      btn.disabled = false;
      btn.innerHTML = 'Guardar';
    }
  }

  async function loadFormData() {
    try {
      const res  = await fetch(`${AJAX}?action=get_form_data`);
      const data = await res.json();
      if (!data.success) throw new Error(data.message);
      _accounts = data.accounts;

      // Separar categorías normales de las de ajuste
      _incCats    = (data.income_categories  || []).filter(c => !c.is_adjustment || c.is_adjustment == 0);
      _expCats    = (data.expense_categories || []).filter(c => !c.is_adjustment || c.is_adjustment == 0);
      _adjIncCats = (data.income_categories  || []).filter(c =>  c.is_adjustment == 1);
      _adjExpCats = (data.expense_categories || []).filter(c =>  c.is_adjustment == 1);
    } catch(e) {
      err('No se pudieron cargar cuentas/categorías: ' + e.message);
    }
  }

  function renderAccCards(containerId, hiddenId, selId, excludeId, isDest) {
    const wrap   = document.getElementById(containerId);
    const hidden = document.getElementById(hiddenId);
    if (!wrap || !hidden) return;

    const list = excludeId
      ? _accounts.filter(a => parseInt(a.id) !== parseInt(excludeId))
      : _accounts;

    if (!list.length) {
      wrap.innerHTML = '<div style="color:var(--cf-faint);font-size:13px;padding:10px 0">Sin cuentas disponibles.</div>';
      hidden.value = '';
      return;
    }

    const selCls = isDest ? 'dtx-sel-dest' : 'dtx-sel-origin';
    wrap.innerHTML = list.map(a => {
      const isSel = selId !== null && parseInt(a.id) === parseInt(selId);
      return `<div class="dtx-acc-card ${isSel ? selCls : ''}"
                   data-id="${a.id}"
                   onclick="DashQuickTx.pickAcc('${containerId}','${hiddenId}',${a.id},${isDest})">
                <div class="dtx-acc-name">${esc(a.name)}</div>
                <div class="dtx-acc-bal">${esc(a.symbol||'')} ${fmtBal(a.balance)}</div>
                <div class="dtx-acc-cur">${esc(a.currency_code)}</div>
              </div>`;
    }).join('');

    const valid = list.find(a => parseInt(a.id) === parseInt(selId));
    hidden.value = valid ? selId : '';
  }

  function pickAcc(containerId, hiddenId, accountId, isDest) {
    const selCls = isDest ? 'dtx-sel-dest' : 'dtx-sel-origin';
    document.querySelectorAll(`#${containerId} .dtx-acc-card`)
      .forEach(c => c.classList.remove('dtx-sel-origin','dtx-sel-dest'));
    const card = document.querySelector(`#${containerId} [data-id="${accountId}"]`);
    if (card) card.classList.add(selCls);
    document.getElementById(hiddenId).value = accountId;

    if (containerId === 'dtx-acc-origin') {
      const type = document.querySelector('input[name="dtx-type"]:checked')?.value;
      if (type === 'transfer') {
        const curDest = document.getElementById('dtx-transfer-to').value || null;
        const newDest = (curDest && parseInt(curDest) === parseInt(accountId)) ? null : curDest;
        renderAccCards('dtx-acc-dest','dtx-transfer-to', newDest ? parseInt(newDest) : null, accountId, true);
      }
    }
  }

  // ── Construir el <select> de categorías según tipo ────────
  function buildCatSelect(type) {
    const sel = document.getElementById('dtx-category-id');
    sel.innerHTML = '<option value="">Seleccionar categoría</option>';

    let cats = [];
    if (type === 'income') {
      cats = _incCats;
    } else if (type === 'expense') {
      cats = _expCats;
    } else if (type === 'credit_adjustment') {
      cats = _adjIncCats;
    } else if (type === 'debit_adjustment') {
      cats = _adjExpCats;
    }

    if (!cats.length) {
      // Fallback: todas las de ese tipo base
      const base = (type === 'credit_adjustment') ? 'income' : 'expense';
      cats = base === 'income' ? _incCats : _expCats;
    }

    cats.forEach(c => {
      const o = document.createElement('option');
      o.value = c.id; o.textContent = c.name;
      sel.appendChild(o);
    });
    if (cats.length) sel.value = cats[0].id;
  }

  function onTypeChange(type) {
    const isTransfer   = type === 'transfer';
    const isAdjustment = type === 'credit_adjustment' || type === 'debit_adjustment';

    document.getElementById('dtx-transferToDiv').classList.toggle('d-none', !isTransfer);
    document.getElementById('dtx-categoryDiv').classList.toggle('d-none', isTransfer);

    const originLabel = document.getElementById('dtx-labelOrigin');
    originLabel.textContent = isTransfer ? 'Cuenta origen' : 'Cuenta';

    // Mostrar badge informativo si es ajuste
    const badge = document.getElementById('dtx-adj-badge');
    if (badge) badge.style.display = isAdjustment ? 'flex' : 'none';

    if (isTransfer) {
      document.getElementById('dtx-category-id').value = '1';
      const originId = document.getElementById('dtx-account-id').value || null;
      renderAccCards('dtx-acc-dest','dtx-transfer-to', null, originId ? parseInt(originId) : null, true);
    } else {
      buildCatSelect(type);
    }
  }

  // ── El tipo real enviado al backend ──────────────────────
  // credit_adjustment → income, debit_adjustment → expense
  function resolveBackendType(type) {
    if (type === 'credit_adjustment') return 'income';
    if (type === 'debit_adjustment')  return 'expense';
    return type;
  }

  async function open() {
    if (!_accounts.length) await loadFormData();

    document.querySelectorAll('.dtx-type-card').forEach(c => c.classList.remove('dtx-selected'));
    document.getElementById('dtx-labelExpense').classList.add('dtx-selected');
    document.getElementById('dtx-typeExpense').checked = true;

    document.getElementById('dtx-transferToDiv').classList.add('d-none');
    document.getElementById('dtx-categoryDiv').classList.remove('d-none');
    document.getElementById('dtx-labelOrigin').textContent = 'Cuenta';
    document.getElementById('dtx-amount').value      = '';
    document.getElementById('dtx-description').value = '';
    document.getElementById('dtx-tax').checked       = false;

    const badge = document.getElementById('dtx-adj-badge');
    if (badge) badge.style.display = 'none';

    // Fecha local correcta (sin bug UTC)
    document.getElementById('dtx-date').value = toLocalDate(new Date());

    renderAccCards('dtx-acc-origin','dtx-account-id', null, null, false);
    buildCatSelect('expense');

    _saving = false;
    setBtnLoading(false);

    if (!_modalInst) {
      _modalInst = new bootstrap.Modal(document.getElementById('dashTxModal'));
    }
    _modalInst.show();
  }

  // Sin tasa de cambio: si la cuenta es USD (o la transferencia cruza monedas) el usuario indica el equivalente
  function equivInfo() {
    const type = document.querySelector('input[name="dtx-type"]:checked')?.value;
    const src  = _accounts.find(a => String(a.id) === document.getElementById('dtx-account-id').value);
    const dst  = _accounts.find(a => String(a.id) === document.getElementById('dtx-transfer-to').value);
    if (!src) return null;
    if (type === 'transfer') {
      return dst && dst.currency_code !== src.currency_code ? { label: `Monto que recibe la cuenta destino (${dst.currency_code})` } : null;
    }
    return src.currency_code !== 'DOP' ? { label: `Equivalente en RD$ de este monto en ${src.currency_code}` } : null;
  }
  function updateEquiv() {
    const info = equivInfo();
    document.getElementById('dtx-equiv-div').classList.toggle('d-none', !info);
    if (info) document.getElementById('dtx-equiv-label').textContent = info.label;
    const type = document.querySelector('input[name="dtx-type"]:checked')?.value;
    document.getElementById('dtx-tax-div').classList.toggle('d-none', type !== 'expense' && type !== 'transfer');
  }
  document.getElementById('dashTxModal').addEventListener('click',  () => setTimeout(updateEquiv, 0));
  document.getElementById('dashTxModal').addEventListener('shown.bs.modal', updateEquiv);

  async function save() {
    // ── Bloqueo anti-doble-envío ──────────────────────────
    if (_saving) return;
    _saving = true;
    setBtnLoading(true);

    const type       = document.querySelector('input[name="dtx-type"]:checked')?.value;
    const accountId  = document.getElementById('dtx-account-id').value;
    const transferTo = document.getElementById('dtx-transfer-to').value;
    const categoryId = document.getElementById('dtx-category-id').value;
    const amount     = document.getElementById('dtx-amount').value;
    const date       = document.getElementById('dtx-date').value;
    const desc       = document.getElementById('dtx-description').value;

    // Validaciones con desbloqueo en caso de fallo de validación
    if (!accountId) {
      err('Selecciona una cuenta de origen.');
      _saving = false; setBtnLoading(false); return;
    }
    if (type === 'transfer' && !transferTo) {
      err('Selecciona una cuenta destino.');
      _saving = false; setBtnLoading(false); return;
    }
    if (!amount || parseFloat(amount) <= 0) {
      err('El monto debe ser mayor a 0.');
      _saving = false; setBtnLoading(false); return;
    }

    const backendType = resolveBackendType(type);
    if (equivInfo() && !(parseFloat(document.getElementById('dtx-equiv').value) > 0)) {
      err(document.getElementById('dtx-equiv-label').textContent + ' es obligatorio.');
      _saving = false; setBtnLoading(false); return;
    }

    try {
      const params = new URLSearchParams({
        action:           'add_transaction',
        account_id:       accountId,
        category_id:      categoryId,
        type:             backendType,
        amount,
        date,
        description:      desc,
        transfer_to:      transferTo,
        equivalent_amount: equivInfo() ? document.getElementById('dtx-equiv').value : '',
        add_tax: (backendType !== 'income' && document.getElementById('dtx-tax').checked) ? '1' : '',
      });
      const res  = await fetch(AJAX, {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: params,
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.message);

      ok(data.message);
      _modalInst?.hide();
      _accounts = [];          // los saldos cambiaron: se releen al volver a abrir
      load({ quiet: true });   // refrescar dashboard
    } catch(e) {
      err(e.message);
    } finally {
      // Desbloquear siempre, éxito o error
      _saving = false;
      setBtnLoading(false);
    }
  }

  // ── Eventos de tipo ────────────────────────────────────────
  document.querySelectorAll('.dtx-type-card').forEach(card => {
    card.addEventListener('click', () => {
      document.querySelectorAll('.dtx-type-card').forEach(c => c.classList.remove('dtx-selected'));
      card.classList.add('dtx-selected');
      card.querySelector('input[type="radio"]').checked = true;
      onTypeChange(card.querySelector('input[type="radio"]').value);
    });
  });

  return { open, save, pickAcc };
})();

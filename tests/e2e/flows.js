// tests/e2e/flows.js — Flujo funcional completo en navegador real (Chrome headless).
// A diferencia de smoke.js (que solo comprueba que las pantallas cargan), aquí se HACE de todo:
// cuentas, transacciones, tarjetas, ajustes, deudas, metas, presupuestos, recurrentes, recordatorios,
// exportar y estado de cuenta; y se verifican saldos reales. Protege las refactorizaciones de JS/ajax.
//
//   BASE=http://127.0.0.1:8099 CHROME="…/Google Chrome" node tests/e2e/flows.js
// Crea un usuario desechable @x.com (ver tests/e2e/README.md para limpiarlo).
const L = require('./lib');
const { check, sleep, api, go } = L;

const num = v => Math.round(parseFloat(v) * 100) / 100;
const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

(async () => {
  const browser = await L.launch();
  const { page, user } = await L.loginNewUser(browser);
  console.log('Usuario de prueba:', user.username);
  const errors = [];
  page.on('pageerror', e => errors.push('JS: ' + e.message));
  page.on('response', r => { if (r.status() >= 400) errors.push(`HTTP ${r.status()} ${r.url().slice(0, 80)}`); });

  const accounts = async () => (await api(page, 'ajax/accounts.php', { action: 'get_accounts' })).accounts || [];
  const byName = async n => (await accounts()).find(a => a.name === n);
  const bal = async n => num((await byName(n))?.balance);
  const kpi = async () => api(page, 'ajax/dashboard.php', { action: 'get_kpis', period: 'month' });
  const raw = url => page.evaluate(async u => { const r = await fetch(u); const b = new Uint8Array(await r.arrayBuffer());
    return { status: r.status, type: r.headers.get('content-type') || '', head: String.fromCharCode(...b.slice(0, 5)), text: new TextDecoder().decode(b.slice(0, 400)) }; }, url);

  /* ── 1. Cuentas (interfaz) ─────────────────────────────── */
  console.log('\n== Cuentas ==');
  await go(page, 'accounts');
  await page.evaluate(() => bootstrap.Modal.getOrCreateInstance(document.getElementById('createAccountModal')).show());
  await sleep(600);
  await page.type('#acc-name', 'Banco E2E');
  await page.select('#acc-type', 'bank');
  await page.$eval('#acc-balance', el => { el.value = ''; }); await page.type('#acc-balance', '5000');
  await page.evaluate(() => document.getElementById('btn-create-account').click());
  await sleep(1500);
  check(await bal('Banco E2E') === 5000, 'crear cuenta desde el modal: saldo 5,000');
  const caja = await api(page, 'ajax/accounts.php', { action: 'create_account', name: 'Caja E2E', type: 'cash', currency_code: 'DOP', initial_balance: '0' });
  check(caja.success, 'crear cuenta (API) Caja E2E');
  const usd = await api(page, 'ajax/accounts.php', { action: 'create_account', name: 'Dólares E2E', type: 'bank', currency_code: 'USD', initial_balance: '100' });
  check(usd.success && await bal('Dólares E2E') === 100, 'crear cuenta en USD con 100');
  const bad = await api(page, 'ajax/accounts.php', { action: 'create_account', name: '', type: 'cash', currency_code: 'DOP', initial_balance: '0' });
  check(!bad.success, 'rechaza cuenta sin nombre');

  /* ── 2. Transacciones ──────────────────────────────────── */
  console.log('\n== Transacciones ==');
  await go(page, 'transactions');
  await page.evaluate(() => CFlowUI.openNewTransaction());
  await sleep(800);
  const bancoId = (await byName('Banco E2E')).id;
  await page.evaluate(id => document.querySelector(`#account-cards-origin [data-id="${id}"]`)?.click(), bancoId);
  await sleep(200);
  await page.type('#modal-amount', '250');
  await page.evaluate(() => document.getElementById('btn-save-tx-new').click());
  await sleep(1500);
  check(await bal('Banco E2E') === 4750, 'gasto de 250 desde el modal (UI) descuenta el saldo: 4,750');
  const form = await api(page, 'ajax/transactions.php', { action: 'get_form_data' });
  check(form.success && form.expense_categories.length > 0 && form.income_categories.length > 0, 'get_form_data trae categorías de gasto e ingreso');
  const banco = await byName('Banco E2E'), cajaA = await byName('Caja E2E');
  const expCat = form.expense_categories.find(c => String(c.is_adjustment) !== '1').id;
  const incCat = form.income_categories.find(c => String(c.is_adjustment) !== '1').id;
  const b0 = num(banco.balance);
  const inc = await api(page, 'ajax/transactions.php', { action: 'add_transaction', account_id: banco.id, category_id: incCat, type: 'income', amount: '1000', date: today, description: 'ingreso e2e' });
  check(inc.success && await bal('Banco E2E') === b0 + 1000, 'ingreso de 1,000 suma al saldo');
  const trf = await api(page, 'ajax/transactions.php', { action: 'add_transaction', account_id: banco.id, type: 'transfer', transfer_to: cajaA.id, amount: '500', date: today, description: 'transferencia e2e' });
  check(trf.success && await bal('Banco E2E') === b0 + 500 && (await bal('Caja E2E')) === num(cajaA.balance) + 500, 'transferencia de 500 mueve saldo entre cuentas');
  const over = await api(page, 'ajax/transactions.php', { action: 'add_transaction', account_id: banco.id, category_id: expCat, type: 'expense', amount: '99999999', date: today });
  check(!over.success && /insuficiente/i.test(over.message), 'rechaza gasto mayor al saldo');
  const usdTx = await api(page, 'ajax/transactions.php', { action: 'add_transaction', account_id: (await byName('Dólares E2E')).id, category_id: expCat, type: 'expense', amount: '10', date: today });
  check(!usdTx.success && /equivalente/i.test(usdTx.message), 'gasto en USD exige equivalente en RD$');
  const usdOk = await api(page, 'ajax/transactions.php', { action: 'add_transaction', account_id: (await byName('Dólares E2E')).id, category_id: expCat, type: 'expense', amount: '10', date: today, equivalent_amount: '600' });
  check(usdOk.success && await bal('Dólares E2E') === 90, 'gasto en USD con equivalente descuenta 10 US$');
  const list = await api(page, 'ajax/transactions.php', { action: 'get_transactions', page: 1, limit: 10 }, 'GET');
  check(list.success && list.transactions.length >= 4, 'listado de transacciones con datos');
  const ids = list.transactions.filter(t => t.description === 'ingreso e2e').map(t => t.id);
  const ed = await api(page, 'ajax/transactions.php', { action: 'edit_transaction', transaction_id: ids[0], account_id: banco.id, category_id: incCat, type: 'income', amount: '1200', date: today, description: 'ingreso e2e' });
  check(ed.success && await bal('Banco E2E') === b0 + 700, 'editar el ingreso a 1,200 ajusta el saldo (+200)');
  const del = await api(page, 'ajax/transactions.php', { action: 'delete_transaction', transaction_id: ids[0] });
  check(del.success && await bal('Banco E2E') === b0 - 500, 'eliminar el ingreso revierte el saldo');

  /* ── 3. Categorías / presupuestos / recurrentes ────────── */
  console.log('\n== Categorías, presupuestos y recurrentes ==');
  const cat = await api(page, 'ajax/categories.php', { action: 'add_category', name: 'Cat E2E', type: 'expense' });
  check(cat.success, 'crear categoría');
  const cats = await api(page, 'ajax/categories.php', { action: 'get_categories' });
  check(JSON.stringify(cats).includes('Cat E2E'), 'la categoría aparece en el listado');
  const catId = (await api(page, 'ajax/transactions.php', { action: 'get_form_data' })).expense_categories.find(c => c.name === 'Cat E2E')?.id;
  const bs = await api(page, 'ajax/budgets.php', { action: 'set', category_id: catId, amount: '500' });
  const bl = await api(page, 'ajax/budgets.php', { action: 'list' });
  check(bs.success && JSON.stringify(bl).includes('Cat E2E'), 'presupuesto creado y listado');
  const future = new Date(Date.now() + 40 * 86400000).toISOString().slice(0, 10);
  const rc = await api(page, 'ajax/recurring.php', { action: 'create', account_id: banco.id, category_id: expCat, type: 'expense', amount: '10', frequency: 'monthly', start_date: future, description: 'recurrente e2e' });
  const rl = await api(page, 'ajax/recurring.php', { action: 'list' });
  check(rc.success && JSON.stringify(rl).includes('recurrente e2e'), 'recurrente creada y listada');
  const rid = rc.id;
  check((await api(page, 'ajax/recurring.php', { action: 'toggle', id: rid })).success, 'pausar/activar recurrente');
  check((await api(page, 'ajax/recurring.php', { action: 'delete', id: rid })).success, 'eliminar recurrente');

  /* ── 4. Tarjetas (interfaz + API) ──────────────────────── */
  console.log('\n== Tarjetas ==');
  const k0 = await kpi();
  await go(page, 'cards');
  await page.evaluate(() => bootstrap.Modal.getOrCreateInstance(document.getElementById('createCardModal')).show());
  await sleep(600);
  await page.type('#card-name', 'Visa E2E');
  await page.select('#card-type', 'credit_card');
  await page.type('#card-limit-dop', '70000'); await page.type('#card-limit-usd', '1000');
  await page.type('#card-initial-dop', '500'); await page.type('#card-initial-usd', '10');
  await page.evaluate(() => document.getElementById('btn-create-card').click());
  await sleep(1800);
  let cards = (await api(page, 'ajax/cards.php', { action: 'get_cards' })).cards || [];
  let visa = cards.find(c => c.name === 'Visa E2E');
  check(visa && num(visa.balance_dop) === 500 && num(visa.balance_usd) === 10, 'crear tarjeta con deuda inicial (UI): 500 DOP + 10 USD');
  const k1 = await kpi();
  check(num(k1.total_expense) === num(k0.total_expense), 'la deuda inicial NO cuenta como gasto del período');
  const m = await api(page, 'ajax/cards.php', { action: 'create_card', name: 'Master E2E', type: 'credit_card', credit_limit_dop: '100' });
  check(m.success, 'crear tarjeta con límite 100 (API)');
  cards = (await api(page, 'ajax/cards.php', { action: 'get_cards' })).cards;
  const master = cards.find(c => c.name === 'Master E2E');
  // gasto por la interfaz que excede el límite → aviso y confirmación
  await page.evaluate(id => openExpenseModal(id), master.id);
  await sleep(700);
  await page.type('#expense-amount', '500');
  await page.evaluate(() => document.getElementById('btn-add-expense').click());
  await sleep(800);
  const warn = await page.evaluate(() => document.querySelector('.swal2-popup')?.innerText || '');
  check(/límite/i.test(warn), 'gasto que excede el límite muestra aviso (no bloquea)');
  await page.evaluate(() => document.querySelector('.swal2-confirm')?.click());
  await sleep(1500);
  cards = (await api(page, 'ajax/cards.php', { action: 'get_cards' })).cards;
  check(num(cards.find(c => c.name === 'Master E2E').balance_dop) === 500, 'tras confirmar, el gasto de 500 queda registrado');
  visa = cards.find(c => c.name === 'Visa E2E');
  const ex = await api(page, 'ajax/cards.php', { action: 'add_card_expense', card_id: visa.id, currency: 'DOP', amount: '300', category_id: expCat, date: today, description: 'gasto tarjeta e2e' });
  check(ex.success, 'gasto en tarjeta (API)');
  const cr = await api(page, 'ajax/cards.php', { action: 'add_card_credit', card_id: visa.id, currency: 'DOP', amount: '50', category_id: incCat, date: today, description: 'devolución e2e' });
  check(cr.success, 'crédito/devolución en tarjeta (API)');
  const bBefore = await bal('Banco E2E');
  const pay = await api(page, 'ajax/cards.php', { action: 'pay_card', card_id: visa.id, account_id: (await byName('Banco E2E')).id, pay_dop: '200', pay_usd: '0', payment_date: today });
  visa = (await api(page, 'ajax/cards.php', { action: 'get_cards' })).cards.find(c => c.name === 'Visa E2E');
  check(pay.success && num(visa.balance_dop) === 550 && await bal('Banco E2E') === bBefore - 200, 'pagar tarjeta: deuda 550 y la cuenta baja 200');
  const hist = await api(page, 'ajax/cards.php', { action: 'get_card_transactions', card_id: visa.id });
  check(hist.success && hist.transactions.length >= 4, 'historial de la tarjeta (saldo inicial, gasto, crédito, pago)');

  /* ── 5. Ajustes de saldo (interfaz) ────────────────────── */
  console.log('\n== Ajustes de saldos ==');
  const kA = await kpi(), balA = await bal('Banco E2E');
  await go(page, 'adjustments', 1200);
  await page.evaluate(() => [...document.querySelectorAll('#bal-accounts .bal-row')].find(r => r.innerText.includes('Banco E2E')).querySelector('[data-kind=account]').click());
  await sleep(700);
  await page.type('#adj-new', String(balA + 400));
  await page.type('#adj-note', 'ajuste e2e');
  await page.evaluate(() => document.getElementById('adj-save').click());
  await sleep(1800);
  const kB = await kpi();
  check(await bal('Banco E2E') === balA + 400, 'ajustar saldo desde la pantalla: +400');
  check(num(kB.total_income) === num(kA.total_income) && num(kB.total_expense) === num(kA.total_expense), 'el ajuste NO cambia ingresos ni gastos del período');
  check(await page.evaluate(() => document.querySelectorAll('#bal-history .bal-row').length) === 1, 'el ajuste aparece en el historial');
  await page.evaluate(() => document.querySelector('#bal-history [data-revert]').click());
  await sleep(600);
  await page.evaluate(() => document.querySelector('.swal2-confirm')?.click());
  await sleep(1500);
  check(await bal('Banco E2E') === balA, 'revertir el ajuste devuelve el saldo');
  const adjTx = await api(page, 'ajax/adjustments.php', { action: 'adjust_card', card_id: visa.id, currency: 'DOP', new_debt: '100', date: today, note: 'ajuste tarjeta e2e' });
  check(adjTx.success && num((await api(page, 'ajax/cards.php', { action: 'get_cards' })).cards.find(c => c.name === 'Visa E2E').balance_dop) === 100, 'ajustar la deuda de una tarjeta');
  const hid = (await api(page, 'ajax/adjustments.php', { action: 'get_data' })).history.find(h => h.is_card)?.id;
  const delAdj = await api(page, 'ajax/transactions.php', { action: 'delete_transaction', transaction_id: hid });
  check(!delAdj.success && /Ajustes de saldos/.test(delAdj.message), 'un ajuste no se puede borrar desde Transacciones');
  await api(page, 'ajax/adjustments.php', { action: 'revert', id: hid });

  /* ── 6. Deudas y metas ─────────────────────────────────── */
  console.log('\n== Deudas y metas ==');
  const bD = await bal('Banco E2E');
  const d = await api(page, 'ajax/debts.php', { action: 'add_debt', creditor: 'Préstamo E2E', total_amount: '1000', interest_rate: '0', due_date: future });
  check(d.success, 'crear deuda');
  const pd = await api(page, 'ajax/debts.php', { action: 'pay_debt', debt_id: d.debt_id, account_id: (await byName('Banco E2E')).id, amount: '300', payment_date: today });
  check(pd.success && await bal('Banco E2E') === bD - 300, 'pagar 300 de la deuda descuenta de la cuenta');
  const dl = await api(page, 'ajax/debts.php', { action: 'get_debts' });
  const debt = (dl.debts || []).find(x => x.creditor === 'Préstamo E2E');
  check(debt && num(debt.paid_amount) === 300 && num(debt.pending) === 700, 'deuda: pagado 300, pendiente 700');
  const g = await api(page, 'ajax/goals.php', { action: 'add_goal', name: 'Meta E2E', target_amount: '1000', deadline: future });
  const gl = await api(page, 'ajax/goals.php', { action: 'get_goals' });
  const goal = (gl.goals || []).find(x => x.name === 'Meta E2E');
  check(g.success && !!goal, 'crear meta de ahorro');
  const bG = await bal('Banco E2E');
  const gc = await api(page, 'ajax/goals.php', { action: 'add_contribution', goal_id: goal.id, account_id: (await byName('Banco E2E')).id, amount: '200', contribution_date: today });
  check(gc.success && await bal('Banco E2E') === bG - 200, 'abonar 200 a la meta descuenta de la cuenta');

  /* ── 7. Recordatorios (interfaz) ───────────────────────── */
  console.log('\n== Recordatorios ==');
  await go(page, 'reminders');
  await page.evaluate(() => bootstrap.Modal.getOrCreateInstance(document.getElementById('reminderModal')).show());
  await sleep(600);
  await page.type('#rem-title', 'Recordatorio E2E');
  await page.evaluate(() => document.getElementById('btn-save-reminder').click());
  await sleep(1500);
  check(await page.evaluate(() => document.body.innerText.includes('Recordatorio E2E')), 'crear recordatorio desde el modal');

  /* ── 8. Inicio coherente ───────────────────────────────── */
  console.log('\n== Inicio ==');
  await go(page, 'dashboard', 1800);
  const kf = await kpi();
  const sumDop = (await accounts()).filter(a => a.currency_code === 'DOP').reduce((s, a) => s + num(a.balance), 0);
  check(Math.abs(num(kf.total_dop) - sumDop) < 0.01, `balance total del Inicio (${kf.total_dop}) = suma de cuentas en RD$ (${sumDop})`);
  check(await page.evaluate(() => /RD\$/.test(document.getElementById('kpi-balance')?.innerText || '')), 'el balance se pinta en pantalla');
  for (const a of ['get_summary', 'get_charts', 'get_balance_trend', 'get_cashflow_chart', 'get_expenses_by_category', 'get_recent_transactions', 'get_debts', 'get_reminders', 'get_savings_goals', 'get_accounts', 'get_budgets', 'get_upcoming_recurring']) {
    const r = await api(page, 'ajax/dashboard.php', { action: a, period: 'month' });
    check(r.success, `dashboard · ${a}`);
  }

  /* ── 9. Perfil, exportar y estado de cuenta ────────────── */
  console.log('\n== Perfil, exportación y PDF ==');
  const prof = await api(page, 'ajax/profile.php', { action: 'get_profile' });
  check(prof.success && JSON.stringify(prof).includes(user.username), 'perfil del usuario');
  const csv = await raw('ajax/export.php');
  check(csv.status === 200 && /csv/.test(csv.type), 'exportar CSV de transacciones');
  const now = new Date();
  const pdf = await raw(`ajax/generate_statement.php?account_id=${(await byName('Banco E2E')).id}&month=${now.getMonth() + 1}&year=${now.getFullYear()}`);
  check(pdf.status === 200 && pdf.head === '%PDF-', 'estado de cuenta en PDF');

  /* ── 10. Avisos (assets/js/core.js → window.CF) ────────── */
  console.log('\n== Avisos (core.js) ==');
  const toast = () => page.evaluate(() => { const p = document.querySelector('.swal2-popup.swal2-toast'); return p ? { icon: (p.className.match(/swal2-icon-(\w+)/) || [])[1], text: p.innerText.replace(/\n+/g, ' | ').trim() } : null; });
  const closeToast = async () => { await page.evaluate(() => Swal.close()); await sleep(250); };
  check(await page.evaluate(() => Object.keys(window.CF).sort().join(',')) === 'error,esc,fmt,isoDate,jsArg,money,success,toast,today', 'window.CF expone solo sus 9 funciones');
  for (const [m, e, o] of [['cards', "showError('Prueba error', 'detalle')", "showSuccess('Prueba ok')"], ['accounts', "accShowError('Prueba error','det')", "accShowSuccess('Prueba ok')"],
                           ['goals', "glShowError('Prueba error','det')", "glShowSuccess('Prueba ok')"], ['categories', "showCatError('Prueba error')", "showCatSuccess('Prueba ok')"],
                           ['reminders', "showToast('error','Prueba error')", "showToast('success','Prueba ok')"]]) {
    await go(page, m, 500);
    await page.evaluate(e); await sleep(250); const te = await toast(); await closeToast();
    await page.evaluate(o); await sleep(250); const to = await toast(); await closeToast();
    check(te?.icon === 'error' && te.text === 'Prueba error' && to?.icon === 'success' && to.text === 'Prueba ok', `${m}: aviso de error y de éxito`);
  }
  await go(page, 'transactions', 600);
  await page.evaluate(() => CFlowUI.openNewTransaction()); await sleep(800);
  await page.evaluate(() => document.getElementById('btn-save-tx-new').click()); await sleep(600);
  let tv = await toast(); check(tv?.icon === 'error' && tv.text === 'Error | Selecciona una cuenta de origen.', 'transacciones: guardar vacío avisa «Error | …»'); await closeToast();
  await go(page, 'dashboard', 900);
  await page.evaluate(() => DashQuickTx.open()); await sleep(800);
  await page.evaluate(() => document.getElementById('dtx-save-btn').click()); await sleep(600);
  tv = await toast(); check(tv?.icon === 'error' && tv.text === 'Error | Selecciona una cuenta de origen.', 'inicio: transacción rápida vacía avisa «Error | …»'); await closeToast();

  /* ── Resumen ───────────────────────────────────────────── */
  const real = errors.filter(e => !/favicon/i.test(e));
  check(real.length === 0, 'sin errores de JS ni respuestas HTTP ≥ 400 durante todo el flujo' + (real.length ? ' → ' + real.join(' | ') : ''));
  await browser.close();
  console.log(L.failed() ? `\n${L.failed()} comprobaciones fallaron` : '\nTodo OK');
  process.exit(L.failed() ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

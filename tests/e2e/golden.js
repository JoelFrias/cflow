// tests/e2e/golden.js — Respuestas de referencia («golden») de los endpoints ajax/.
// Siembra un conjunto de datos FIJO (fechas fijas) con un usuario desechable, llama a cada acción de
// lectura y a las escrituras principales, normaliza lo que cambia entre corridas (ids, marcas de tiempo,
// usuario) y lo compara con tests/e2e/golden.json. Es el contrato que no pueden romper las etapas de
// refactorización de ajax/ y lib/ (formato de respuesta, claves, montos, textos, orden).
//
//   node tests/e2e/golden.js            compara; sale con 1 si algo cambió
//   GOLDEN=update node tests/e2e/golden.js    regenera golden.json (solo si el cambio es intencional)
//
// Entradas con shape:true dependen de la fecha de hoy (días restantes, mes actual…): se compara
// solo la ESTRUCTURA (claves y tipos), no los valores.
const fs = require('fs');
const path = require('path');
const L = require('./lib');
const { seed, RANGE, D } = require('./seed');
const { api } = L;

const FILE = path.join(__dirname, 'golden.json');
const UPDATE = process.env.GOLDEN === 'update';

const shapeOf = v => Array.isArray(v) ? (v.length ? ['<lista>', shapeOf(v[0])] : '<lista vacía>')
  : v && typeof v === 'object' ? Object.fromEntries(Object.keys(v).sort().map(k => [k, shapeOf(v[k])]))
  : v === null ? 'null' : typeof v;

(async () => {
  const browser = await L.launch();
  const { page, user } = await L.loginNewUser(browser, { prefix: 'gold' });
  const out = {};
  const rec = (name, resp, opts = {}) => {
    let v = JSON.parse(JSON.stringify(resp));
    const s = JSON.stringify(v).split(user.username).join('<usuario>').split(user.email).join('<correo>').split(user.name).join('<nombre>');
    v = L.normalize(JSON.parse(s.replace(/#\d+/g, '#<n>')));
    out[name] = opts.shape ? { __shape__: shapeOf(v) } : v;
  };
  const call = async (name, url, params, opts = {}) => { const r = await api(page, url, params, opts.method || 'POST'); rec(name, r, opts); return r; };

  const { A, visa, goalId, debt } = await seed(page, call);

  /* ── Lecturas ── */
  await call('accounts get_accounts', 'ajax/accounts.php', { action: 'get_accounts' });
  await call('transactions get_form_data', 'ajax/transactions.php', { action: 'get_form_data' });
  await call('transactions get_transactions', 'ajax/transactions.php', { action: 'get_transactions', page: 1, limit: 100 }, { method: 'GET' });
  await call('transactions get_transactions filtro gastos', 'ajax/transactions.php', { action: 'get_transactions', page: 1, limit: 10, filter_type: 'expense' }, { method: 'GET' });
  await call('transactions get_transactions filtro texto', 'ajax/transactions.php', { action: 'get_transactions', page: 1, limit: 10, filter_search: 'Super' }, { method: 'GET' });
  await call('transactions get_transactions fecha inválida', 'ajax/transactions.php', { action: 'get_transactions', filter_date_from: '2026-02-31' }, { method: 'GET' });
  await call('transactions get_transactions rango invertido', 'ajax/transactions.php', { action: 'get_transactions', filter_date_from: '2026-05-02', filter_date_to: '2026-05-01' }, { method: 'GET' });
  await call('transactions get_transactions combinados', 'ajax/transactions.php', { action: 'get_transactions', page: 1, limit: 25, filter_type: 'expense', filter_min_amount: 1, filter_max_amount: 99999, filter_date_from: '2000-01-01', filter_date_to: '2999-12-31' }, { method: 'GET' });
  await call('transactions get_transactions límite y página raros', 'ajax/transactions.php', { action: 'get_transactions', page: -3, limit: 7 }, { method: 'GET' });
  await call('cards get_cards', 'ajax/cards.php', { action: 'get_cards' });
  await call('cards get_card_transactions', 'ajax/cards.php', { action: 'get_card_transactions', card_id: visa });
  for (const t of ['expense', 'credit', 'payment', 'otro'])
    await call('cards get_card_transactions tipo ' + t, 'ajax/cards.php', { action: 'get_card_transactions', card_id: visa, type: t });
  await call('cards get_card_transactions desde-hasta', 'ajax/cards.php', { action: 'get_card_transactions', card_id: visa, date_from: D.c, date_to: D.c });
  await call('cards get_card_transactions rango vacío', 'ajax/cards.php', { action: 'get_card_transactions', card_id: visa, date_from: '2099-01-01' });
  await call('cards get_card_transactions id inválido', 'ajax/cards.php', { action: 'get_card_transactions', card_id: 0 });
  await call('cards get_card_transactions tarjeta inexistente', 'ajax/cards.php', { action: 'get_card_transactions', card_id: 999999999 });
  await call('cards get_card_transactions una cuenta que no es tarjeta', 'ajax/cards.php', { action: 'get_card_transactions', card_id: A('Banco') });
  await call('adjustments get_data', 'ajax/adjustments.php', { action: 'get_data' });
  await call('budgets list', 'ajax/budgets.php', { action: 'list' }, { shape: true });
  await call('recurring list', 'ajax/recurring.php', { action: 'list' }, { shape: true });
  await call('categories get_categories', 'ajax/categories.php', { action: 'get_categories' });
  await call('debts get_debts', 'ajax/debts.php', { action: 'get_debts' }, { shape: true });
  await call('debts get_payment_history', 'ajax/debts.php', { action: 'get_payment_history', debt_id: debt.debt_id });
  await call('debts get_charges', 'ajax/debts.php', { action: 'get_charges', debt_id: debt.debt_id });
  await call('goals get_goals', 'ajax/goals.php', { action: 'get_goals' }, { shape: true });
  await call('goals get_history', 'ajax/goals.php', { action: 'get_history', goal_id: goalId });
  await call('profile get_profile', 'ajax/profile.php', { action: 'get_profile' });
  for (const a of ['get_kpis', 'get_expenses_by_category', 'get_balance_trend', 'get_recent_transactions', 'get_accounts', 'get_budgets'])
    await call('dashboard ' + a, 'ajax/dashboard.php', { action: a, ...RANGE }, a === 'get_budgets' ? { shape: true } : {});
  // Rango personalizado: se corrige en el servidor (invertido, inválido, de más de 5 años). Deterministas.
  await call('dashboard rango invertido', 'ajax/dashboard.php', { action: 'get_kpis', period: 'custom', date_from: RANGE.date_to, date_to: RANGE.date_from });
  await call('dashboard rango inválido (usa el mes actual)', 'ajax/dashboard.php', { action: 'get_kpis', period: 'custom', date_from: '2026-02-31', date_to: 'x' }, { shape: true });
  await call('dashboard rango de 20 años (se recorta a 5)', 'ajax/dashboard.php', { action: 'get_kpis', period: 'custom', date_from: '2000-01-01', date_to: RANGE.date_to });
  await call('dashboard tendencia rango invertido', 'ajax/dashboard.php', { action: 'get_balance_trend', period: 'custom', date_from: RANGE.date_to, date_to: RANGE.date_from });
  for (const p of ['prev_month', 'current_year', 'prev_year', 'nope'])
    await call('dashboard periodo ' + p, 'ajax/dashboard.php', { action: 'get_kpis', period: p }, { shape: true });
  for (const a of ['get_cashflow_chart', 'get_debts', 'get_reminders', 'get_savings_goals', 'get_upcoming_recurring'])
    await call('dashboard ' + a, 'ajax/dashboard.php', { action: a, ...RANGE }, { shape: true });

  /* ── Errores del contrato (sin sesión, sin CSRF, método incorrecto) ── */
  const cookie = (await page.cookies()).map(c => `${c.name}=${c.value}`).join('; ');
  const raw = async (name, url, init) => {
    const r = await fetch(L.BASE + '/' + url, { redirect: 'manual', ...init });
    const t = await r.text(); let b; try { b = JSON.parse(t); } catch (e) { b = t.slice(0, 80); }
    out[name] = { status: r.status, body: L.normalize(b) };
  };
  const form1 = body => ({ method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body });
  await raw('error: sin sesión (accounts)', 'ajax/accounts.php', form1('action=get_accounts'));
  await raw('error: sin sesión (cards)', 'ajax/cards.php', form1('action=get_cards'));
  await raw('error: sin sesión (adjustments)', 'ajax/adjustments.php', form1('action=get_data'));
  await raw('error: sin token CSRF (cards)', 'ajax/cards.php', { ...form1('action=get_cards'), headers: { 'Content-Type': 'application/x-www-form-urlencoded', Cookie: cookie } });
  await raw('error: sin token CSRF (reminders)', 'ajax/reminders.php', { ...form1('action=add&title=x'), headers: { 'Content-Type': 'application/x-www-form-urlencoded', Cookie: cookie } });
  await raw('error: método GET (reminders)', 'ajax/reminders.php?action=add', { headers: { Cookie: cookie } });
  await raw('error: método GET (adjustments)', 'ajax/adjustments.php?action=get_data', { headers: { Cookie: cookie } });
  const csrf = await page.evaluate(() => window.CSRF_TOKEN || document.querySelector('meta[name=csrf-token]')?.content || '');
  const ck = { 'Content-Type': 'application/x-www-form-urlencoded', Cookie: cookie, 'X-CSRF-Token': csrf };
  await raw('error: acción desconocida (cards)', 'ajax/cards.php', { method: 'POST', headers: ck, body: 'action=nope' });
  await raw('error: acción desconocida (adjustments)', 'ajax/adjustments.php', { method: 'POST', headers: ck, body: 'action=nope' });
  await raw('error: exportar sin sesión', 'ajax/export.php', {});

  // Orden de las comprobaciones de CADA endpoint: CSRF (403) → sesión (401) → método (405) → acción.
  // Protege la etapa E4 (arranque común de ajax/): si cambia el orden, cambian estos códigos.
  const ENDPOINTS = [['accounts', 'get_accounts'], ['adjustments', 'get_data'], ['budgets', 'list'], ['cards', 'get_cards'], ['categories', 'get_categories'],
    ['create_category', ''], ['dashboard', 'get_kpis'], ['debts', 'get_debts'], ['goals', 'get_goals'], ['profile', 'get_profile'],
    ['recurring', 'list'], ['reminders', 'add'], ['transactions', 'get_transactions']];
  for (const [ep, act] of ENDPOINTS) {
    await raw(`error: GET sin sesión · ${ep}`, `ajax/${ep}.php?action=${act}`, {});
    await raw(`error: POST sin sesión ni token · ${ep}`, `ajax/${ep}.php`, form1(`action=${act}`));
    await raw(`error: POST con sesión, acción vacía · ${ep}`, `ajax/${ep}.php`, { method: 'POST', headers: ck, body: 'action=' });
  }

  await browser.close();

  const text = JSON.stringify(out, null, 1) + '\n';
  if (UPDATE) { fs.writeFileSync(FILE, text); console.log(`golden.json actualizado: ${Object.keys(out).length} entradas`); return; }
  if (!fs.existsSync(FILE)) { console.error('No existe tests/e2e/golden.json (ejecuta con GOLDEN=update)'); process.exit(2); }
  const gold = JSON.parse(fs.readFileSync(FILE, 'utf8'));
  const diffs = [];
  const cmp = (a, b, p) => {
    if (JSON.stringify(a) === JSON.stringify(b)) return;
    if (a && b && typeof a === 'object' && typeof b === 'object' && Array.isArray(a) === Array.isArray(b)) {
      for (const k of new Set([...Object.keys(a), ...Object.keys(b)])) cmp(a[k], b[k], p + '.' + k);
    } else diffs.push(`${p}\n      esperado: ${JSON.stringify(a)?.slice(0, 110)}\n      obtenido: ${JSON.stringify(b)?.slice(0, 110)}`);
  };
  for (const k of new Set([...Object.keys(gold), ...Object.keys(out)])) cmp(gold[k], out[k], k);
  if (diffs.length) { console.log(`✗ ${diffs.length} diferencias contra golden.json:\n  ` + diffs.slice(0, 25).join('\n  ')); process.exit(1); }
  console.log(`✓ ${Object.keys(gold).length} respuestas idénticas a golden.json`);
})().catch(e => { console.error(e); process.exit(1); });

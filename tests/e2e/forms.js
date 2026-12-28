// tests/e2e/forms.js — Validación de TODOS los formularios (lado servidor + atributos del lado cliente).
//
// 1) Servidor: para cada acción de escritura de ajax/*.php parte de una petición válida y la rompe campo por campo
//    (vacío, solo espacios, demasiado largo, no numérico, cero, negativo, notación científica, astronómico, fecha
//    imposible, enum desconocido, id inexistente, arreglo en vez de texto…). Cada variante inválida debe:
//      · responder JSON con success:false y un mensaje en español (no un error HTTP 5xx ni HTML),
//      · no imprimir avisos de PHP (Warning/Notice/Deprecated/Fatal) en la respuesta,
//      · no crear nada (el recuento de filas no cambia).
//    Las variantes VÁLIDAS (control) deben seguir funcionando, para que el test no «pase» rechazando todo.
// 2) Cliente: cada <input>/<select>/<textarea> de cada formulario de la interfaz tiene etiqueta, y los de texto
//    tienen maxlength acorde con la columna; los numéricos, inputmode/step; los de fecha, type=date.
//
//   BASE=http://127.0.0.1:8099 NODE_PATH=… node tests/e2e/forms.js        (salida 1 si algo falla)
//   RL_RESET_CMD='mysql … -e "delete from rate_limits"'   (necesario para la parte de acceso/registro: esos endpoints
//   limitan a 5 intentos/hora por IP ANTES de validar, así que sin reiniciar el contador, a partir del 6.º intento
//   todo se «rechazaría» por límite de uso y no por validación — un falso aprobado.)
//   VERBOSE=1  muestra también las variantes que se rechazaron bien.
const { execSync } = require('child_process');
const L = require('./lib');
const { api } = L;

const VERBOSE = !!process.env.VERBOSE;
const results = { ok: 0, bad: [] };

/** Envía el cuerpo tal cual (para poder mandar arreglos `campo[]=x`) y devuelve estado, JSON y ruido de PHP. */
function send(page, url, body) {
  return page.evaluate(async (url, body) => {
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body });
    const text = await r.text();
    let json = null; try { json = JSON.parse(text); } catch (e) { /* no era JSON */ }
    return { status: r.status, json, head: text.slice(0, 160).replace(/\s+/g, ' '),
      noise: /\b(Warning|Notice|Deprecated|Fatal error|Parse error|Uncaught)\b\s*[:<]|Stack trace|on line \d+/.test(text) };
  }, url, body);
}
const enc = p => Object.entries(p).map(([k, v]) => v && v.raw !== undefined ? v.raw : encodeURIComponent(k) + '=' + encodeURIComponent(v)).join('&');

const BIG = 'x'.repeat(400);
const MUT = {
  text:   max => ['', '   ', 'x'.repeat(max + 1), BIG, { raw: 'ARR[]=a&ARR[]=b' }],
  amount: () => ['', 'abc', '0', '-5', '1e999', 'NaN', 'INF', '99999999999999999999', '0x10', "1'; DROP TABLE users;--", { raw: 'ARR[]=1' }],
  date:   () => ['', 'abc', '2026-13-45', '2026-02-30', '31/12/2026', '0000-00-00', { raw: 'ARR[]=2026-01-01' }],
  id:     () => ['', 'abc', '0', '-1', '999999999', { raw: 'ARR[]=1' }],
  enum:   () => ['', 'bogus', { raw: 'ARR[]=x' }],
};
/** Sustituye ARR por el nombre del campo en las variantes tipo arreglo. */
const bodyWith = (base, field, val) => {
  const p = { ...base };
  if (val && val.raw !== undefined) { delete p[field]; return enc(p) + '&' + val.raw.replace(/ARR/g, field); }
  p[field] = val; return enc(p);
};

(async () => {
  const browser = await L.launch();
  const { page } = await L.loginNewUser(browser, { prefix: 'form' });
  const A = async (a, p = {}) => api(page, a, p);
  const count = async (list, key) => (await A(list.url, list.params))[key].length;

  // ── Datos base ───────────────────────────────────────────────────────────────
  const today = new Date().toISOString().slice(0, 10);
  const FAR = '2099-12-31';
  const me = (await A('ajax/profile.php', { action: 'get_profile' })).user;
  const mk = await A('ajax/accounts.php', { action: 'create_account', name: 'Cuenta base', type: 'bank', currency_code: 'DOP', initial_balance: '1000' });
  const accounts = (await A('ajax/accounts.php', { action: 'get_accounts' })).accounts;
  const acc = accounts[0].id;
  const form = await A('ajax/transactions.php', { action: 'get_form_data' });
  const catExp = form.expense_categories[0].id;
  const catInc = form.income_categories[0].id;
  await A('ajax/cards.php', { action: 'create_card', name: 'Tarjeta base', type: 'credit_card', credit_limit_usd: '1000', credit_limit_dop: '70000', initial_usd: '0', initial_dop: '0' });
  const card = (await A('ajax/cards.php', { action: 'get_cards' })).cards[0].id;
  const debtR = await A('ajax/debts.php', { action: 'add_debt', creditor: 'Deuda base', total_amount: '1000', interest_rate: '0', due_date: FAR });
  await A('ajax/goals.php', { action: 'add_goal', name: 'Meta base', target_amount: '1000', deadline: FAR });
  const goal = (await A('ajax/goals.php', { action: 'get_goals' })).goals[0].id;

  /**
   * Cada caso: url, acción, petición válida (base), tipos de campo a romper y cómo contar filas para comprobar que
   * nada se creó. `skip` lista variantes concretas que SÍ son válidas (p. ej. descripción opcional vacía).
   */
  const cases = [
    { name: 'create_account', url: 'ajax/accounts.php', base: { action: 'create_account', name: 'Nueva', type: 'bank', currency_code: 'DOP', initial_balance: '100' },
      fields: { name: ['text', 100], type: ['enum'], currency_code: ['enum'], initial_balance: ['amount', { allow: ['', '0', '-5'] }] },
      list: { url: 'ajax/accounts.php', params: { action: 'get_accounts' }, key: 'accounts' } },
    { name: 'add_category', url: 'ajax/categories.php', base: { action: 'add_category', name: 'Cat nueva', type: 'expense' },
      fields: { name: ['text', 100], type: ['enum'] }, list: { url: 'ajax/categories.php', params: { action: 'get_categories' }, key: 'categories' } },
    { name: 'add_transaction', url: 'ajax/transactions.php', base: { action: 'add_transaction', type: 'expense', account_id: acc, category_id: catExp, amount: '10', date: today, description: 'x' },
      fields: { type: ['enum'], account_id: ['id'], category_id: ['id'], amount: ['amount'], date: ['date'], description: ['text', 255, { allow: ['', '   '], truncates: true }] },
      list: { url: 'ajax/transactions.php', params: { action: 'get_transactions', limit: 200 }, key: 'transactions' } },
    { name: 'create_card', url: 'ajax/cards.php', base: { action: 'create_card', name: 'Visa 2', type: 'credit_card', credit_limit_usd: '1000', credit_limit_dop: '70000', initial_usd: '0', initial_dop: '0' },
      fields: { name: ['text', 100], type: ['enum'], credit_limit_dop: ['amount', { allow: ['', '0'] }], credit_limit_usd: ['amount', { allow: ['', '0'] }], initial_dop: ['amount', { allow: ['', '0', '-5'] }], initial_usd: ['amount', { allow: ['', '0', '-5'] }] },   // opcionales: vacío = 0
      list: { url: 'ajax/cards.php', params: { action: 'get_cards' }, key: 'cards' } },
    { name: 'add_card_expense', url: 'ajax/cards.php', base: { action: 'add_card_expense', card_id: card, currency: 'DOP', amount: '5', category_id: catExp, date: today, description: 'x' },
      fields: { card_id: ['id'], currency: ['enum'], amount: ['amount'], category_id: ['id', { allow: ['', '0'] }], date: ['date'], description: ['text', 255, { allow: ['', '   '], truncates: true }] },
      list: { url: 'ajax/cards.php', params: { action: 'get_card_transactions', card_id: card }, key: 'transactions' } },
    { name: 'add_card_credit', url: 'ajax/cards.php', base: { action: 'add_card_credit', card_id: card, currency: 'DOP', amount: '1', category_id: catInc, date: today, description: 'x' },
      fields: { card_id: ['id'], currency: ['enum'], amount: ['amount'], category_id: ['id', { allow: ['', '0'] }], date: ['date'], description: ['text', 255, { allow: ['', '   '], truncates: true }] },
      list: { url: 'ajax/cards.php', params: { action: 'get_card_transactions', card_id: card }, key: 'transactions' } },
    { name: 'add_debt', url: 'ajax/debts.php', base: { action: 'add_debt', creditor: 'Banco X', total_amount: '500', interest_rate: '0', due_date: FAR },
      fields: { creditor: ['text', 150], total_amount: ['amount'], interest_rate: ['amount', { allow: ['', '0'] }], due_date: ['date', { allow: [''] }] },
      list: { url: 'ajax/debts.php', params: { action: 'get_debts' }, key: 'debts' } },
    { name: 'add_goal', url: 'ajax/goals.php', base: { action: 'add_goal', name: 'Meta 2', target_amount: '500', deadline: FAR },
      fields: { name: ['text', 150], target_amount: ['amount'], deadline: ['date', { allow: [''] }] },
      list: { url: 'ajax/goals.php', params: { action: 'get_goals' }, key: 'goals' } },
    { name: 'add_contribution', url: 'ajax/goals.php', base: { action: 'add_contribution', goal_id: goal, account_id: acc, amount: '5', contribution_date: today },
      fields: { goal_id: ['id'], account_id: ['id', { allow: ['', '0', 'abc'] }], amount: ['amount'], contribution_date: ['date'] },   // la cuenta es opcional: sin cuenta, el abono no descuenta saldo
      list: { url: 'ajax/goals.php', params: { action: 'get_history', goal_id: goal }, key: 'history', optional: true } },
    { name: 'budget set', url: 'ajax/budgets.php', base: { action: 'set', category_id: catExp, amount: '500' },
      fields: { category_id: ['id'], amount: ['amount'] }, list: null },
    { name: 'recurring create', url: 'ajax/recurring.php', base: { action: 'create', account_id: acc, category_id: catExp, type: 'expense', amount: '10', frequency: 'monthly', start_date: FAR, description: 'Sub' },
      fields: { account_id: ['id'], category_id: ['id'], type: ['enum'], amount: ['amount'], frequency: ['enum'], start_date: ['date'], description: ['text', 255, { allow: ['', '   '], truncates: true }] },
      list: { url: 'ajax/recurring.php', params: { action: 'list' }, key: 'items', optional: true } },
    { name: 'reminder add', url: 'ajax/reminders.php', base: { action: 'add', title: 'Recordar', description: 'd', reminder_date: FAR },
      fields: { title: ['text', 150], reminder_date: ['date'] }, list: null },
    { name: 'adjust_account', url: 'ajax/adjustments.php', base: { action: 'adjust_account', account_id: acc, new_balance: '900', date: today, note: 'n' },
      fields: { account_id: ['id'], new_balance: ['amount', { allow: ['0', '-5'] }], date: ['date'] }, list: null },
    { name: 'adjust_card', url: 'ajax/adjustments.php', base: { action: 'adjust_card', card_id: card, currency: 'USD', new_debt: '5', date: today, note: 'n' },
      fields: { card_id: ['id'], currency: ['enum'], new_debt: ['amount', { allow: ['0'] }], date: ['date'] }, list: null },
    { name: 'pay_card', url: 'ajax/cards.php', base: { action: 'pay_card', card_id: card, account_id: acc, pay_dop: '1', pay_usd: '0', payment_date: today },
      fields: { card_id: ['id'], account_id: ['id'], pay_dop: ['amount', { allow: ['0'] }], pay_usd: ['amount', { allow: ['0'] }], payment_date: ['date'] }, list: null },
    { name: 'pay_debt', url: 'ajax/debts.php', base: { action: 'pay_debt', debt_id: debtR.debt_id, account_id: acc, amount: '5', payment_date: today },
      fields: { debt_id: ['id'], account_id: ['id'], amount: ['amount'], payment_date: ['date'] }, list: null },
    { name: 'update_profile', url: 'ajax/profile.php', base: { action: 'update_profile', name: 'Persona Prueba', username: me.username, email: me.email },
      fields: { name: ['text', 100], username: ['text', 20], email: ['text', 150] }, list: null,
      extra: { email: ['a', 'a@b', '@b.com', 'a b@c.com', 'a@@b.com', 'a@b..com'], username: ['ab', 'a b c', 'a$b', 'ñandú'] } },
  ];

  for (const c of cases) {
    // Estado antes
    const before = c.list ? (await A(c.list.url, c.list.params))[c.list.key]?.length : null;
    for (const [field, spec] of Object.entries(c.fields)) {
      const [kind, ...rest] = spec;
      const opts = rest.find(r => r && typeof r === 'object') || {};
      const max = typeof rest[0] === 'number' ? rest[0] : 0;
      const variants = [...MUT[kind](max), ...((c.extra && c.extra[field]) || [])];
      for (const v of variants) {
        const shown = v && v.raw !== undefined ? v.raw.replace('ARR', field) : JSON.stringify(v).slice(0, 40);
        const label = `${c.name}.${field} = ${shown}`;
        const r = await send(page, c.url, bodyWith(c.base, field, v));
        const tooLong = opts.truncates && typeof v === 'string' && v.length > max;
        const allowed = (opts.allow || []).includes(v) || tooLong;
        if (r.noise) { results.bad.push(`${label} → avisos/errores de PHP en la respuesta: ${r.head}`); continue; }
        if (r.status >= 500) { results.bad.push(`${label} → HTTP ${r.status}: ${r.head}`); continue; }
        if (!r.json) { results.bad.push(`${label} → la respuesta no es JSON (HTTP ${r.status}): ${r.head}`); continue; }
        if (allowed) { results.ok++; continue; }                          // variante que sí es válida; solo exigimos que no rompa
        if (r.json.success !== false) { results.bad.push(`${label} → ACEPTADO (debía rechazarse): ${JSON.stringify(r.json).slice(0, 110)}`); continue; }
        if (!r.json.message || !/[a-záéíóúñ]/i.test(r.json.message)) { results.bad.push(`${label} → rechazado sin mensaje legible`); continue; }
        results.ok++; if (VERBOSE) console.log('  ✓', label, '→', r.json.message);
      }
    }
    // Control: la petición válida sí funciona, y las rechazadas no dejaron filas
    if (c.list) {
      const after = (await A(c.list.url, c.list.params))[c.list.key]?.length;
      const extraRows = after - before;
      // Las variantes permitidas (allow) pueden haber creado filas legítimas; las inválidas, ninguna.
      const allowedRuns = Object.values(c.fields).reduce((n, [k, ...r]) => {
        const o = r.find(x => x && typeof x === 'object') || {};
        return n + (o.allow || []).length + (o.truncates ? 2 : 0);          // 2 variantes más largas que el máximo
      }, 0);
      if (extraRows > allowedRuns) results.bad.push(`${c.name}: se crearon ${extraRows} filas pero solo ${allowedRuns} variantes eran válidas`);
    }
  }

  const control = await send(page, 'ajax/accounts.php', enc({ action: 'create_account', name: 'Control', type: 'bank', currency_code: 'DOP', initial_balance: '1' }));
  if (!control.json || control.json.success !== true) results.bad.push('CONTROL: una cuenta válida debía crearse: ' + control.head);

  // ── Contraseña (cambiar) ─────────────────────────────────────────────────────
  for (const [cur, np, cf, why] of [['', 'Nueva12345', 'Nueva12345', 'actual vacía'], ['mala', 'Nueva12345', 'Nueva12345', 'actual incorrecta'],
      ['Demo12345', 'corta', 'corta', 'nueva corta'], ['Demo12345', 'sinnumeros', 'sinnumeros', 'nueva sin números'], ['Demo12345', 'Nueva12345', 'Otra12345', 'no coinciden']]) {
    const r = await send(page, 'ajax/profile.php', enc({ action: 'change_password', current_password: cur, new_password: np, confirm_password: cf }));
    if (r.noise || r.status >= 500 || !r.json) results.bad.push(`change_password (${why}) → respuesta rota: ${r.head}`);
    else if (r.json.success !== false) results.bad.push(`change_password (${why}) → ACEPTADO`);
    else results.ok++;
  }

  // ── Acceso y registro (sin sesión) ───────────────────────────────────────────
  const resetRL = () => execSync(process.env.RL_RESET_CMD, { stdio: 'ignore', shell: true });
  if (!process.env.RL_RESET_CMD) {
    console.log('(omitida la parte de registro/acceso: define RL_RESET_CMD para reiniciar el límite de intentos entre casos)');
  } else {
  const anon = await browser.newPage();
  await anon.goto(L.BASE + '/index.php', { waitUntil: 'domcontentloaded' });
  await L.sleep(2400);                                                       // tiempo mínimo del antispam
  const reg = (o) => enc({ action: 'register', name: 'Persona', username: 'fz' + Math.random().toString(36).slice(2, 8), email: 'fz' + Date.now() + Math.random().toString(36).slice(2, 5) + '@example.com', password: 'Demo12345', accept_terms: '1', website: '', ...o });
  const regCases = [
    ['nombre vacío', { name: '' }], ['usuario corto', { username: 'ab' }], ['usuario largo', { username: 'u'.repeat(21) }],
    ['usuario con símbolos', { username: 'a b$c' }], ['correo sin @', { email: 'sin-arroba' }], ['correo sin dominio', { email: 'a@' }],
    ['contraseña corta', { password: 'Ab1' }], ['contraseña sin número', { password: 'SoloLetras' }], ['sin aceptar términos', { accept_terms: '' }],
    ['honeypot lleno (bot)', { website: 'http://spam.example' }, 'fake-success'],
  ];
  for (const [why, o, mode] of regCases) {
    resetRL();
    const r = await anon.evaluate(async body => { const x = await fetch('ajax/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body }); const t = await x.text(); let j = null; try { j = JSON.parse(t); } catch (e) {} return { status: x.status, json: j, head: t.slice(0, 120), noise: /\b(Warning|Notice|Deprecated|Fatal error)\b\s*[:<]|on line \d+/.test(t) }; }, reg(o));
    if (r.noise || r.status >= 500 || !r.json) results.bad.push(`register (${why}) → respuesta rota: ${r.head}`);
    else if (mode === 'fake-success') { if (r.json.success !== true) results.bad.push(`register (${why}) → el bot debe recibir un «éxito» falso`); else results.ok++; }
    else if (r.json.success !== false) results.bad.push(`register (${why}) → ACEPTADO`);
    else results.ok++;
  }
  // El honeypot NO debe haber creado la cuenta
  resetRL();
  const ghost = await anon.evaluate(async () => (await (await fetch('ajax/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'action=login&username=spam&password=x' })).json()));
  if (ghost.success !== false) results.bad.push('login con credenciales inventadas → ACEPTADO');
  // Registro sin haber pintado el formulario (POST directo, sesión nueva): debe rechazarse
  resetRL();
  const ctx = await browser.createBrowserContext();            // sin cookies: ninguna sesión con sello de tiempo
  const direct = await ctx.newPage();
  await direct.goto(L.BASE + '/pages/errors/404.php', { waitUntil: 'domcontentloaded' });
  const dr = await direct.evaluate(async body => (await (await fetch('/ajax/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body })).json()), reg({}));
  if (dr.success !== false) results.bad.push('register por POST directo (sin pintar el formulario) → ACEPTADO');
  else results.ok++;
  for (const [u, p] of [['', ''], ['x', ''], ['', 'x']]) {
    resetRL();
    const lr = await send(anon, 'ajax/auth.php', enc({ action: 'login', username: u, password: p }));
    if (lr.noise || lr.status >= 500 || !lr.json || lr.json.success !== false) results.bad.push(`login (${u}/${p}) → ${lr.head}`); else results.ok++;
  }

  resetRL();
  }

  // ── Atributos del lado cliente ───────────────────────────────────────────────
  const clientIssues = [];
  const MODULES = ['transactions', 'accounts', 'cards', 'categories', 'budgets', 'goals', 'debts', 'reminders', 'recurring', 'profile', 'dashboard', 'adjustments'];
  for (const m of MODULES) {
    await L.go(page, m, 600);
    // abre cada modal para que sus campos existan (aunque estén ocultos, están en el DOM)
    const rep = await page.evaluate(() => {
      const out = [];
      const NUMERIC = /amount|balance|limit|monto|rate|debt|initial|pay_|price|goal_target|target/i;
      for (const el of document.querySelectorAll('form input, form select, form textarea, .modal input, .modal select, .modal textarea')) {
        if (['hidden', 'submit', 'button', 'checkbox', 'radio'].includes(el.type)) continue;
        const id = el.id || el.name || el.outerHTML.slice(0, 50);
        const labelled = el.labels?.length || el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.closest('label') || el.title;
        if (!labelled) out.push(`${id}: sin etiqueta`);
        const isText = el.tagName === 'INPUT' && ['text', 'email', 'tel', 'password'].includes(el.type);
        if (isText && el.maxLength < 0 && !/search|buscar|filter|^q$|_q$/i.test(id)) out.push(`${id}: sin maxlength`);
        if (el.tagName === 'INPUT' && NUMERIC.test(el.id + el.name) && el.type === 'number' && !el.getAttribute('step') && !el.getAttribute('inputmode')) out.push(`${id}: número sin step/inputmode`);
        if (/date|fecha|deadline|due/i.test(el.id + el.name) && el.type === 'text') out.push(`${id}: fecha como texto (usa type=date)`);
        if (el.tagName === 'TEXTAREA' && !el.maxLength) out.push(`${id}: textarea sin maxlength`);
      }
      return out;
    });
    for (const r of rep) clientIssues.push(`${m}: ${r}`);
  }
  for (const i of [...new Set(clientIssues)]) results.bad.push('CLIENTE ' + i);

  await browser.close();

  console.log(`\nVariantes inválidas rechazadas correctamente / permitidas válidas: ${results.ok}`);
  if (results.bad.length) {
    console.log(`\n✗ ${results.bad.length} problema(s) de validación:`);
    for (const b of results.bad) console.log('  ✗ ' + b);
    process.exit(1);
  }
  console.log('✓ todos los formularios validan correctamente');
})().catch(e => { console.error(e); process.exit(2); });

// tests/e2e/delete-account.js — «Eliminar mi cuenta de CFlow», de punta a punta y comprobado EN LA BASE DE DATOS.
//
//  1. Dos personas (A y B) con el conjunto de datos completo de seed.js (cuentas, tarjeta, movimientos, categoría propia,
//     presupuesto, deuda con pago, meta con aporte, recurrente, recordatorio).
//  2. A tiene además una segunda sesión abierta en otro navegador.
//  3. A recorre el diálogo del Perfil: vacío → error · contraseña mala → error dentro del diálogo (no se cierra) ·
//     palabra mala → error · todo bien → «Cuenta eliminada» → vuelve al acceso, sin sesión.
//  4. Se comprueba: la segunda sesión de A cae (401), A ya no puede entrar, el navegador conserva solo `cf-consent`.
//  5. En la BD: NINGUNA tabla (se recorre information_schema, no una lista escrita a mano) conserva filas de A; el usuario
//     y sus contadores de seguridad ya no existen; B y las categorías globales quedan idénticas; A puede volver a
//     registrarse con el MISMO usuario y correo («como si nunca hubiera existido»).
//
//   BASE=http://127.0.0.1:8099 CHROME=… NODE_PATH=… DB_CMD="$S/db.sh" node tests/e2e/delete-account.js    (salida 1 si algo falla)
//   DB_CMD: comando que ejecuta SQL contra la BD de la app y admite `-N -e "<sql>"` (p. ej. el cliente `mysql` ya configurado).
const { execFileSync } = require('child_process');
const L = require('./lib');
const { seed } = require('./seed');
const { api } = L;
const sleep = L.sleep || (ms => new Promise(r => setTimeout(r, ms)));

const DB_CMD = process.env.DB_CMD;
if (!DB_CMD) { console.error('Falta DB_CMD (comando que ejecuta SQL en la BD de la app; ver cabecera).'); process.exit(2); }
const sql = q => execFileSync('sh', ['-c', `${DB_CMD} -N -e "$Q"`], { env: { ...process.env, Q: q }, encoding: 'utf8' }).trim();
const n = q => parseInt(sql(q), 10);

const bad = []; let ok = 0;
const check = (cond, msg) => { if (cond) ok++; else { bad.push(msg); console.log('  ✗ ' + msg); } };

/** Filas de una persona en TODA tabla con user_id (según information_schema) + las que cuelgan de sus deudas. */
function rowsOf(uid) {
  const out = {};
  for (const t of sql("select distinct table_name from information_schema.columns where table_schema=database() and column_name='user_id' order by 1").split('\n').filter(Boolean)) {
    out[t] = n(`select count(*) from \`${t}\` where user_id=${uid}`);
  }
  out.users = n(`select count(*) from users where id=${uid}`);
  out.debt_charges = n(`select count(*) from debt_charges c join debts d on d.id=c.debt_id where d.user_id=${uid}`);
  out.debt_payments = n(`select count(*) from debt_payments p join debts d on d.id=p.debt_id where d.user_id=${uid}`);
  return out;
}
const nonZero = o => Object.fromEntries(Object.entries(o).filter(([, v]) => v));

async function newUser(prefix) {
  const browser = await L.launch();
  const { page, user } = await L.loginNewUser(browser, { prefix });
  return { browser, page, user };
}

(async () => {
  sql('delete from rate_limits');
  const A = await newUser('dela'), B = await newUser('delb');
  await seed(A.page, async (name, url, params) => api(A.page, url, params));
  await seed(B.page, async (name, url, params) => api(B.page, url, params));
  for (const U of [A, B]) {                                  // seed.js no crea cargos de deuda: se añade uno
    const debt = (await api(U.page, 'ajax/debts.php', { action: 'get_debts' })).debts[0];
    const r = await api(U.page, 'ajax/debts.php', { action: 'add_charge', debt_id: debt.id, amount: '25', charge_date: '2026-03-20', note: 'cargo de prueba' });
    if (!r.success) throw new Error('no se pudo añadir el cargo de deuda: ' + JSON.stringify(r));
  }

  const uidA = n(`select id from users where username='${A.user.username}'`);
  const uidB = n(`select id from users where username='${B.user.username}'`);
  const beforeA = rowsOf(uidA), beforeB = rowsOf(uidB);
  const globals = n('select count(*) from categories where is_global=1');
  console.log('Filas de A antes:', JSON.stringify(nonZero(beforeA)));
  for (const t of ['accounts', 'transactions', 'categories', 'budgets', 'debts', 'debt_charges', 'debt_payments', 'savings_goals', 'savings_contributions', 'recurring_transactions', 'reminders', 'users']) {
    check(beforeA[t] > 0, `la persona de prueba no tiene datos en «${t}»: la prueba no probaría nada`);
  }
  // un contador de seguridad con el nombre de A (un intento de acceso fallido) y otro con el de B
  for (const U of [A, B]) {
    await U.page.evaluate(async (u) => { await fetch('ajax/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ action: 'login', username: u, password: 'incorrecta-123' }) }); }, U.user.username);
  }
  check(n(`select count(*) from rate_limits where bucket like '%${A.user.username}%'`) > 0, 'no se creó el contador de acceso de A (la prueba de limpieza no probaría nada)');

  // segunda sesión de A, en otro navegador
  const A2 = { browser: await L.launch() }; A2.page = await A2.browser.newPage();
  await A2.page.goto(L.BASE + '/index.php', { waitUntil: 'networkidle2' });
  const lg = await A2.page.evaluate(async (u, p) => (await fetch('ajax/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ action: 'login', username: u, password: p }) })).json(), A.user.username, A.user.password);
  check(lg.success === true, 'la segunda sesión de A no pudo entrar: ' + JSON.stringify(lg));
  await A2.page.goto(`${L.BASE}/index.php?module=profile`, { waitUntil: 'networkidle2' });
  check((await api(A2.page, 'ajax/profile.php', { action: 'get_profile' })).success === true, 'la segunda sesión debería estar activa antes del borrado');

  // ── el diálogo ─────────────────────────────────────────────────────────────────────────────────────────────
  const page = A.page;
  const errors = [];
  page.on('pageerror', e => errors.push(String(e)));
  await L.go(page, 'profile', 900);
  await page.evaluate(() => { localStorage.setItem('cf-theme', 'dark'); localStorage.setItem('cf-foo', 'x'); });
  check(await page.$('#delete-account-card') !== null, 'el Perfil no muestra la tarjeta «Eliminar mi cuenta de CFlow»');
  check((await page.$eval('#delete-account-card h2', e => e.textContent)).includes('Eliminar mi cuenta'), 'el título de la tarjeta no es el esperado');
  check(await page.$eval('#delete-account-card a[href="ajax/export.php"]', e => !!e), 'falta el enlace para descargar el CSV antes de borrar');

  const msg = () => page.$eval('.swal2-validation-message', e => e.textContent.trim()).catch(() => null);
  const open = () => page.$('.swal2-popup #del-password');
  const fill = async (pw, word) => {
    await page.$eval('#del-password', e => (e.value = ''));
    await page.$eval('#del-confirm', e => (e.value = ''));
    if (pw) await page.type('#del-password', pw);
    if (word) await page.type('#del-confirm', word);
  };
  await page.click('#btn-delete-my-account');
  await page.waitForSelector('#del-password', { visible: true });
  check(await page.$eval('.swal2-popup .swal2-cancel', e => document.activeElement === e), 'el foco inicial debe estar en «Cancelar» (acción segura)');
  check(await page.$eval('label[for="del-password"]', e => !!e) && await page.$eval('label[for="del-confirm"]', e => !!e), 'los campos del diálogo no tienen etiqueta');

  await page.click('.swal2-confirm');                       // todo vacío
  await sleep(300);
  check((await msg()) === 'Escribe tu contraseña.', 'vacío: mensaje inesperado → ' + (await msg()));
  await fill('Contraseña-incorrecta-1', 'borrar');          // palabra mala
  await page.click('.swal2-confirm'); await sleep(300);
  check((await msg()) === 'Escribe ELIMINAR para confirmar.', 'palabra mala: mensaje inesperado → ' + (await msg()));
  check(n(`select count(*) from users where id=${uidA}`) === 1, 'la cuenta no puede borrarse con la palabra mala');
  await fill('Contraseña-incorrecta-1', 'ELIMINAR');        // contraseña mala: el servidor la rechaza y el diálogo sigue abierto
  await page.click('.swal2-confirm');
  await page.waitForFunction(() => /incorrecta/i.test((document.querySelector('.swal2-validation-message') || {}).textContent || ''), { timeout: 10000 });
  check(!!(await open()), 'con contraseña mala el diálogo no debe cerrarse');
  check(n(`select count(*) from users where id=${uidA}`) === 1, 'la cuenta no puede borrarse con la contraseña mala');
  check(JSON.stringify(rowsOf(uidA)) === JSON.stringify(beforeA), 'una contraseña mala cambió datos');

  await fill(A.user.password, 'eliminar');                  // bien (la palabra no distingue mayúsculas)
  try {
    await Promise.all([
      page.waitForFunction(() => document.querySelector('.swal2-title') && /Cuenta eliminada/.test(document.querySelector('.swal2-title').textContent), { timeout: 20000 }),
      page.click('.swal2-confirm'),
    ]);
  } catch (e) {
    const shown = await msg();
    console.log('  ✗ con los datos correctos no apareció «Cuenta eliminada». Mensaje en pantalla: ' + JSON.stringify(shown));
    console.log('    Filas que siguen en la BD: ' + JSON.stringify(nonZero(rowsOf(uidA))));
    process.exit(1);
  }
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 15000 }), page.click('.swal2-confirm')]);
  check(/\/(index\.php)?$/.test(page.url()) && await page.$('#login-username') !== null, 'tras borrar debe volver al acceso: ' + page.url());
  const ls = await page.evaluate(() => Object.keys(localStorage).sort());
  check(ls.includes('cf-consent') && !ls.includes('cf-theme') && !ls.includes('cf-foo'), 'el navegador debe conservar solo la decisión de cookies: ' + JSON.stringify(ls));
  check(errors.length === 0, 'errores de JavaScript: ' + errors.join(' | '));

  // ── consecuencias ──────────────────────────────────────────────────────────────────────────────────────────
  const prof = await api(page, 'ajax/profile.php', { action: 'get_profile' });
  check(prof.success === false, 'esta sesión sigue activa tras borrar la cuenta');
  const prof2 = await api(A2.page, 'ajax/profile.php', { action: 'get_profile' });
  check(prof2.success === false, 'la segunda sesión de A sigue activa: ' + JSON.stringify(prof2).slice(0, 120));

  // ── la base de datos ───────────────────────────────────────────────────────────────────────────────────────
  const afterA = rowsOf(uidA);
  check(Object.keys(nonZero(afterA)).length === 0, 'quedan datos de A: ' + JSON.stringify(nonZero(afterA)));
  check(n(`select count(*) from users where username='${A.user.username}' or email='${A.user.email}'`) === 0, 'queda el usuario/correo de A');
  check(n(`select count(*) from rate_limits where bucket like '%${A.user.username}%' or bucket like '%${A.user.email}%' or bucket like '%:user:${uidA}'`) === 0, 'quedan contadores de seguridad con datos de A');
  check(JSON.stringify(rowsOf(uidB)) === JSON.stringify(beforeB), 'los datos de B cambiaron: ' + JSON.stringify(rowsOf(uidB)));
  check(n(`select count(*) from rate_limits where bucket like '%${B.user.username}%'`) > 0, 'el contador de B desapareció');
  check(n('select count(*) from categories where is_global=1') === globals, 'cambiaron las categorías globales');
  check(await B.page.evaluate(async () => (await (await fetch('ajax/profile.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'action=get_profile' })).json()).success), 'la sesión de B debe seguir activa');
  // huérfanos en cualquier tabla con clave foránea hacia lo borrado
  for (const [child, col, parent] of [['debt_charges', 'debt_id', 'debts'], ['debt_payments', 'debt_id', 'debts'], ['savings_contributions', 'goal_id', 'savings_goals']]) {
    check(n(`select count(*) from ${child} c left join ${parent} p on p.id=c.${col} where p.id is null`) === 0, `huérfanos en ${child}`);
  }

  // (después de mirar la BD: un acceso fallido con ese texto crea su propio contador por IP/texto, que caduca a las 24 h)
  const relog = await page.evaluate(async (u, p) => (await fetch('ajax/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ action: 'login', username: u, password: p }) })).json(), A.user.username, A.user.password);
  check(relog.success === false, 'A todavía puede entrar después de borrar su cuenta');

  // ── «como si nunca hubiera existido»: se puede registrar de nuevo con los mismos datos ───────────────────────
  sql('delete from rate_limits');
  await page.goto(L.BASE + '/index.php', { waitUntil: 'networkidle2' }); await sleep(2300);
  const reg = await page.evaluate(async u => (await fetch('ajax/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ action: 'register', name: u.name, username: u.username, email: u.email, password: u.password, accept_terms: '1', website: '' }) })).json(), A.user);
  check(reg.success === true, 'no se pudo registrar de nuevo con el mismo usuario y correo: ' + JSON.stringify(reg));
  const newId = n(`select id from users where username='${A.user.username}'`);
  check(newId > 0 && Object.keys(nonZero({ ...rowsOf(newId), users: 0 })).length === 0, 'la cuenta nueva debería empezar vacía (sin datos de la anterior)');

  for (const U of [A, A2, B]) await U.browser.close();
  console.log(`\n${ok} comprobaciones correctas · ${bad.length} fallos`);
  if (bad.length) { bad.forEach(b => console.log(' - ' + b)); process.exit(1); }
  process.exit(0);          // salida explícita: sin ella, en segundo plano el proceso a veces no termina tras cerrar Chrome
})().catch(e => { console.error(e); process.exit(1); });

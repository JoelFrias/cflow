// tests/e2e/smoke.js — Prueba de humo en navegador real (Chrome headless).
// Detecta errores de JS, respuestas HTTP >= 400 y verifica interacciones clave.
//
// Uso (con la app sirviéndose y un usuario existente):
//   npm i --no-save puppeteer-core
//   BASE=http://127.0.0.1:8099 E2E_USER=demo E2E_PASS=secreto \
//   CHROME="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" node tests/e2e/smoke.js
const puppeteer = require('puppeteer-core');

const BASE = process.env.BASE || 'http://127.0.0.1:8099';
const USER = process.env.E2E_USER, PASS = process.env.E2E_PASS;
const CHROME = process.env.CHROME || '/usr/bin/google-chrome';
const MODULES = ['dashboard', 'transactions', 'accounts', 'cards', 'goals', 'debts', 'reminders', 'budgets', 'recurring', 'adjustments', 'categories', 'profile', 'suggestions', 'voice'];
const sleep = ms => new Promise(r => setTimeout(r, ms));
let failures = 0;
const check = (ok, msg) => { console.log((ok ? '  ✓ ' : '  ✗ ') + msg); if (!ok) failures++; };

(async () => {
  if (!USER || !PASS) { console.error('Define E2E_USER y E2E_PASS'); process.exit(2); }
  const browser = await require('./lib').launch();      // ya con la decisión de cookies tomada (el aviso tapa clics)
  for (const [name, w, h] of [['desktop', 1366, 900], ['móvil', 390, 844]]) {
    console.log(`\n== ${name} ==`);
    const page = await browser.newPage();
    await page.setViewport({ width: w, height: h });
    let errors = [];
    page.on('pageerror', e => errors.push('JS: ' + e.message));
    page.on('response', r => { if (r.status() >= 400) errors.push(`HTTP ${r.status()} ${r.url().slice(0, 90)}`); });

    await page.goto(BASE + '/index.php', { waitUntil: 'networkidle2' });
    if (await page.$('#login-username')) {
      await page.type('#login-username', USER); await page.type('#login-password', PASS);
      await page.evaluate(() => document.querySelector('#login-btn').click());
      await sleep(2500);
    }
    for (const m of MODULES) {
      errors = [];
      await page.goto(`${BASE}/index.php?module=${m}`, { waitUntil: 'networkidle2' });
      await sleep(600);
      check(errors.length === 0, `módulo ${m} sin errores` + (errors.length ? ' → ' + errors.join(' | ') : ''));
      check(!!(await page.$('main#mainContent')) && !!(await page.$('.cf-skip-link')), `${m}: landmark <main> y enlace "saltar al contenido"`);
    }

    // FAB abre "Nueva transacción"
    await page.goto(`${BASE}/index.php?module=transactions`, { waitUntil: 'networkidle2' });
    await page.click('.cf-fab'); await sleep(700);
    check(!!(await page.$('#transactionModal.show')), 'FAB abre el modal de nueva transacción');
    await page.keyboard.press('Escape'); await sleep(500);

    // Atajo N (solo desktop tiene teclado físico, pero el handler es el mismo)
    await page.evaluate(() => document.activeElement && document.activeElement.blur());
    await page.keyboard.press('n'); await sleep(700);
    check(!!(await page.$('#transactionModal.show')), 'tecla N abre el modal');
    await page.keyboard.press('Escape'); await sleep(500);

    // Chip de período filtra
    await page.evaluate(() => { const c = document.querySelector('.cf-chip'); c && c.click(); });
    await sleep(900);
    check(await page.evaluate(() => !!document.querySelector('.cf-chip.active')), 'chip de período aplicado');

    // FAB desde otra pantalla redirige a transacciones con el modal
    await page.goto(`${BASE}/index.php?module=goals`, { waitUntil: 'networkidle2' });
    await page.click('.cf-fab'); await sleep(2200);
    check(page.url().includes('module=transactions') && !!(await page.$('#transactionModal.show')), 'FAB desde Metas lleva a Transacciones y abre el modal');
    await page.close();
  }
  await browser.close();
  console.log(failures ? `\n${failures} fallo(s)` : '\nTodo OK');
  process.exit(failures ? 1 : 0);
})();

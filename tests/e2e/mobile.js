// tests/e2e/mobile.js — Auditoría de la versión móvil con datos «incómodos»: nombres largos y montos grandes.
//
//   npm i --no-save puppeteer-core
//   node tests/e2e/mobile.js                     audita todos los módulos a 320, 360 y 390 px
//   ONLY=goals,debts node tests/e2e/mobile.js    solo esos módulos
//   WIDTHS=360 node tests/e2e/mobile.js
//   SHOTS=carpeta node tests/e2e/mobile.js       además guarda una captura por módulo y ancho
//
// Busca lo que más molesta en un teléfono:
//   · desborde horizontal de la página (hay que hacer scroll de lado);
//   · elementos que se salen de la pantalla por la derecha;
//   · TÍTULOS recortados con «…» o cortados porque los botones de acción les quitan el espacio;
//   · controles táctiles menores de 32 px (el mínimo WCAG 2.2 AA es 24 px; Apple recomienda 44).
// Sale con código 1 si encuentra desbordes, elementos fuera de pantalla o títulos recortados.
const fs = require('fs');
const path = require('path');
const L = require('./lib');
const { seed } = require('./seed');

const ONLY = (process.env.ONLY || '').split(',').filter(Boolean);
const MODULES = fs.readdirSync(path.join(__dirname, '../../modules')).filter(f => f.endsWith('.php')).map(f => f.slice(0, -4)).sort()
  .filter(m => !ONLY.length || ONLY.includes(m));
const WIDTHS = (process.env.WIDTHS || '320,360,390').split(',').map(Number);
const SHOTS = process.env.SHOTS || '';
const MIN_TAP = 32;

// Datos con nombres largos (los que rompen las tarjetas) y montos grandes.
async function seedLong(page) {
  const call = (url, p) => L.api(page, url, p);
  const LONG = 'Cuenta de ahorros para las vacaciones familiares de 2027';
  await call('ajax/accounts.php', { action: 'create_account', name: LONG, type: 'bank', currency_code: 'DOP', initial_balance: '1234567.89' });
  await call('ajax/accounts.php', { action: 'create_account', name: 'Cuenta en dólares del banco popular dominicano', type: 'bank', currency_code: 'USD', initial_balance: '98765.43' });
  const accounts = (await call('ajax/accounts.php', { action: 'get_accounts' })).accounts;
  const acc = accounts.find(a => a.name === LONG).id;
  const form = await call('ajax/transactions.php', { action: 'get_form_data' });
  const ali = form.expense_categories.find(c => c.name === 'Alimentación').id;
  await call('ajax/categories.php', { action: 'add_category', name: 'Entretenimiento, salidas y regalos con amigos y familia', type: 'expense' });
  await call('ajax/transactions.php', { action: 'add_transaction', account_id: acc, category_id: ali, type: 'expense', amount: '15432.10', date: '2026-12-01', description: 'Compra grande en el supermercado para la cena de Navidad con toda la familia' });
  await call('ajax/cards.php', { action: 'create_card', name: 'Tarjeta de crédito Visa Platinum Banco Popular', type: 'credit_card', credit_limit_usd: '10000', credit_limit_dop: '650000', initial_usd: '1500', initial_dop: '85000' });
  await call('ajax/debts.php', { action: 'add_debt', creditor: 'Préstamo del banco para la remodelación de la casa familiar', total_amount: '1500000', interest_rate: '12', due_date: '2030-01-01' });
  await call('ajax/goals.php', { action: 'add_goal', name: 'Meta de Ahorro 2027 para el viaje familiar a Europa', target_amount: '300000', deadline: '2027-12-31' });
  await call('ajax/budgets.php', { action: 'set', category_id: ali, amount: '25000' });
  await call('ajax/recurring.php', { action: 'create', account_id: acc, category_id: ali, type: 'expense', amount: '1999.99', frequency: 'monthly', start_date: '2030-01-01', description: 'Suscripción anual del servicio de streaming de películas y series' });
  await call('ajax/reminders.php', { action: 'add', title: 'Pagar la mensualidad del colegio de los niños y el seguro médico', description: 'Recordatorio con un título muy largo para ver cómo se comporta', reminder_date: '2030-01-01' });
}

/** Se ejecuta DENTRO de la página: devuelve lista de hallazgos. */
function inspect({ minTap }) {
  const out = [];
  const vw = window.innerWidth;
  const label = el => {
    let s = el.tagName.toLowerCase();
    if (el.id) s += '#' + el.id;
    const c = [...el.classList].slice(0, 3).join('.');
    if (c) s += '.' + c;
    return s;
  };
  const visible = el => { const r = el.getBoundingClientRect(); const cs = getComputedStyle(el); return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none'; };
  const inFixedChrome = el => !!el.closest('.mobile-bottom-nav, .cf-cookie, .mobile-topbar, .cf-fab, .modal, .swal2-container');

  if (document.documentElement.scrollWidth > vw + 1) out.push({ kind: 'overflow', msg: `la página mide ${document.documentElement.scrollWidth}px en una pantalla de ${vw}px` });

  const seen = new Set();
  for (const el of document.querySelectorAll('main *, .main-content *')) {
    if (!visible(el) || inFixedChrome(el)) continue;
    const r = el.getBoundingClientRect(), cs = getComputedStyle(el);
    // 1) se sale por la derecha (ignora lo que vive dentro de un contenedor con scroll horizontal propio)
    if (r.right > vw + 1 && !el.closest('.tx-scroll, .table-responsive, .pub-table-wrap, .cat-tabs, .acc-tabs, .rm-tabs, [data-scroll-x]')) {
      const sc = el.closest('*'); let p = el.parentElement, scrolls = false;
      while (p && p !== document.body) { const o = getComputedStyle(p).overflowX; if ((o === 'auto' || o === 'scroll' || o === 'hidden') && p.scrollWidth > p.clientWidth) { scrolls = true; break; } p = p.parentElement; }
      if (!scrolls && !seen.has('o' + label(el))) { seen.add('o' + label(el)); out.push({ kind: 'offscreen', msg: `${label(el)} termina en x=${Math.round(r.right)} (pantalla ${vw}px)` }); }
    }
    // 2) texto recortado con puntos suspensivos
    if (cs.textOverflow === 'ellipsis' && el.scrollWidth > el.clientWidth + 1 && el.textContent.trim()) {
      const k = 'e' + label(el);
      if (!seen.has(k)) { seen.add(k); out.push({ kind: 'truncated', msg: `${label(el)} «${el.textContent.trim().slice(0, 48)}…» (${el.clientWidth}px de ${el.scrollWidth}px)` }); }
    }
    // 3) controles táctiles pequeños
    if (el.matches('button, a[href], [role="button"], select, input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"])') && !el.closest('.cf-legal')) {
      if ((r.width < minTap || r.height < minTap) && !el.matches('input[type="range"]')) {
        const k = 't' + label(el);
        if (!seen.has(k)) { seen.add(k); out.push({ kind: 'tap', msg: `${label(el)} mide ${Math.round(r.width)}×${Math.round(r.height)}px «${(el.getAttribute('aria-label') || el.textContent || '').trim().slice(0, 24)}»` }); }
      }
    }
  }
  return out;
}

(async () => {
  const browser = await L.launch({ banner: true });   // con el aviso de cookies visible, como la primera visita
  const { page } = await L.loginNewUser(browser, { prefix: 'mob' });
  await seed(page, (name, url, params) => L.api(page, url, params));
  await seedLong(page);
  if (SHOTS) fs.mkdirSync(SHOTS, { recursive: true });

  let hard = 0, soft = 0;
  for (const w of WIDTHS) {
    await page.setViewport({ width: w, height: 800, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
    for (const m of MODULES) {
      await L.go(page, m, 1400);
      const found = await page.evaluate(inspect, { minTap: MIN_TAP });
      const bad = found.filter(f => f.kind !== 'tap'), taps = found.filter(f => f.kind === 'tap');
      hard += bad.length; soft += taps.length;
      if (bad.length || taps.length) {
        console.log(`\n${m} @${w}px`);
        for (const f of bad) console.log(`  ✗ ${f.kind.padEnd(9)} ${f.msg}`);
        for (const f of taps.slice(0, 6)) console.log(`  · tap       ${f.msg}`);
        if (taps.length > 6) console.log(`  · tap       … y ${taps.length - 6} más`);
      }
      if (SHOTS) {
        const full = await page.evaluate(() => Math.max(document.documentElement.scrollHeight, document.body.scrollHeight));
        await page.setViewport({ width: w, height: Math.min(full, 6000), isMobile: true, hasTouch: true, deviceScaleFactor: 1 });
        await L.sleep(300);
        await page.screenshot({ path: path.join(SHOTS, `${m}-${w}.png`) });
        await page.setViewport({ width: w, height: 800, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
      }
    }
  }
  await browser.close();
  console.log(`\n${MODULES.length} módulos × ${WIDTHS.length} anchos · ${hard} problema(s) de diseño · ${soft} control(es) táctil(es) pequeño(s)`);
  process.exit(hard ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

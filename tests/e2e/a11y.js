// tests/e2e/a11y.js — Auditoría de accesibilidad con axe-core (WCAG 2 A/AA): contraste de color, textos
// alternativos, etiquetas de formulario, nombres de botones, idiomas, títulos…
//
//   npm i --no-save puppeteer-core axe-core
//   node tests/e2e/a11y.js                  todas las pantallas, claro/oscuro, móvil/escritorio
//   ONLY=goals,cards node tests/e2e/a11y.js solo esos módulos
//   THEMES=dark SIZES=m node tests/e2e/a11y.js
//
// Sale con código 1 si hay violaciones (útil como comprobación antes de publicar).
// Las páginas públicas (acceso, privacidad, términos, 404…) se auditan sin sesión.
const fs = require('fs');
const path = require('path');
const L = require('./lib');
const { seed } = require('./seed');

const axeSource = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const ONLY = (process.env.ONLY || '').split(',').filter(Boolean);
const MODULES = fs.readdirSync(path.join(__dirname, '../../modules')).filter(f => f.endsWith('.php')).map(f => f.slice(0, -4)).sort()
  .filter(m => !ONLY.length || ONLY.includes(m));
const PUBLIC = (process.env.PUBLIC || 'index.php,privacidad.php,terminos.php,pages/errors/404.php,pages/errors/403.php,pages/errors/500.php').split(',').filter(Boolean);
const THEMES = (process.env.THEMES || 'light,dark').split(',');
const SIZES = { m: [390, 844, true], d: [1280, 900, false] };
const SIZE_KEYS = (process.env.SIZES || 'm,d').split(',');

const found = new Map();   // clave → { rule, impact, help, nodes:Set, where:Set }

async function audit(page, label) {
  await page.evaluate(src => { if (!window.axe) (0, eval)(src); }, axeSource);
  const res = await page.evaluate(() => axe.run(document, {
    runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice'] },
    // Reglas de «mejores prácticas» que no aplican a una app (no es contenido editorial con encabezados/landmarks propios).
    rules: {
      'region': { enabled: false }, 'landmark-one-main': { enabled: false }, 'page-has-heading-one': { enabled: false },
      // Decisión de producto: el zoom por pellizco está bloqueado a propósito (evita el zoom automático de iOS y los
      // saltos de layout). Los campos usan 16 px, así que no hace falta zoom para escribir. Se deja constancia aquí.
      'meta-viewport': { enabled: false },
    },
  }));
  for (const v of res.violations) {
    for (const n of v.nodes) {
      const sel = n.target.join(' ');
      const key = v.id + '|' + sel;
      const chk = n.any[0] || n.all[0] || n.none[0] || {};
      if (!found.has(key)) found.set(key, { rule: v.id, impact: v.impact, help: v.help, sel, detail: chk.message || '', data: chk.data || null, html: (n.html || '').slice(0, 160), where: new Set() });
      found.get(key).where.add(label);
    }
  }
  return res.violations.length;
}

// Los modales de Bootstrap están en el DOM pero ocultos, y axe solo mira lo visible: se muestra cada uno por separado
// (sin animación ni fondo) para auditar también sus formularios.
async function auditModals(page, label) {
  const ids = await page.evaluate(() => [...document.querySelectorAll('.modal[id]')].map(m => m.id));
  for (const id of ids) {
    await page.evaluate(id => {
      const st = document.getElementById('__a11y_modal') || Object.assign(document.head.appendChild(document.createElement('style')), { id: '__a11y_modal' });
      st.textContent = '.modal{transition:none!important}.modal.fade .modal-dialog{transition:none!important;transform:none!important}';
      const m = document.getElementById(id); m.classList.add('show'); m.style.display = 'block'; m.removeAttribute('aria-hidden');
    }, id);
    await audit(page, `${label}#${id}`);
    await page.evaluate(id => { const m = document.getElementById(id); m.classList.remove('show'); m.style.display = ''; m.setAttribute('aria-hidden', 'true'); }, id);
  }
  return ids.length;
}

// El diálogo de «Eliminar mi cuenta» es de SweetAlert2 (no un .modal de Bootstrap): se abre de verdad y se audita tal cual y
// con su mensaje de validación visible. (Los clics se hacen con click() del DOM: el aviso de cookies puede tapar el botón.)
async function auditDeleteDialog(page, label) {
  await page.evaluate(() => document.querySelector('#btn-delete-my-account').click());
  await page.waitForSelector('.swal2-popup #del-password', { visible: true });
  await L.sleep(700);                                            // animación de entrada
  await audit(page, `${label}#swal-delete`);
  await page.evaluate(() => document.querySelector('.swal2-confirm').click());   // sin datos → «Escribe tu contraseña.»
  await page.waitForSelector('.swal2-validation-message', { visible: true });
  await L.sleep(300);
  await audit(page, `${label}#swal-delete-error`);
  await page.evaluate(() => document.querySelector('.swal2-cancel').click());
  await page.waitForSelector('.swal2-popup', { hidden: true });
  return 2;
}

async function setTheme(page, theme) { await page.evaluate(t => localStorage.setItem('cf-theme', t), theme); }

(async () => {
  const browser = await L.launch({ banner: true });   // con el aviso de cookies visible, como la primera visita
  const { page, user } = await L.loginNewUser(browser, { prefix: 'axe' });
  await seed(page, (name, url, params) => L.api(page, url, params));
  let pages = 0;

  // ── Pantallas con sesión ──
  for (const theme of THEMES) {
    await setTheme(page, theme);
    for (const sk of SIZE_KEYS) {
      const [w, h, mobile] = SIZES[sk];
      await page.setViewport({ width: w, height: h, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1 });
      for (const m of MODULES) {
        await L.go(page, m, 1500);
        await audit(page, `${m}/${sk}/${theme}`); pages++;
        pages += await auditModals(page, `${m}/${sk}/${theme}`);
        if (m === 'profile') pages += await auditDeleteDialog(page, `${m}/${sk}/${theme}`);
      }
    }
  }

  // ── Páginas públicas (sin sesión) ──
  const ctx = await browser.createBrowserContext();
  const pub = await ctx.newPage();
  for (const theme of THEMES) {
    for (const sk of SIZE_KEYS) {
      const [w, h, mobile] = SIZES[sk];
      await pub.setViewport({ width: w, height: h, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1 });
      for (const p of PUBLIC) {
        await pub.goto(L.BASE + '/' + p, { waitUntil: 'networkidle2' });
        await pub.evaluate(t => { try { localStorage.setItem('cf-theme', t); } catch (e) {} document.documentElement.setAttribute('data-bs-theme', t); }, theme);
        await L.sleep(300);
        await audit(pub, `${p}/${sk}/${theme}`); pages++;
      }
    }
  }
  await browser.close();

  if (process.env.OUT) fs.writeFileSync(process.env.OUT, JSON.stringify([...found.values()].map(v => ({ ...v, where: [...v.where] })), null, 1));
  const list = [...found.values()].sort((a, b) => a.rule.localeCompare(b.rule) || a.sel.localeCompare(b.sel));
  const byRule = {};
  for (const v of list) (byRule[v.rule] ||= []).push(v);
  for (const [rule, vs] of Object.entries(byRule)) {
    console.log(`\n■ ${rule} (${vs[0].impact}) — ${vs[0].help} · ${vs.length} elemento(s)`);
    for (const v of vs.slice(0, 40)) console.log(`   ${v.sel.slice(0, 90)}\n      ${[...v.where].slice(0, 4).join(', ')}${v.where.size > 4 ? ' …+' + (v.where.size - 4) : ''} · ${v.detail.slice(0, 150)}`);
    if (vs.length > 40) console.log(`   … y ${vs.length - 40} más`);
  }
  console.log(`\n${pages} pantallas auditadas · ${list.length} problema(s) distintos`);
  process.exit(list.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

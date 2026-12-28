// tests/e2e/shots.js — Capturas de pantalla por módulo para comparar el ASPECTO antes/después de una etapa
// (sobre todo E2: mover CSS fuera de los módulos). Cada módulo se captura a 390 px (móvil) y 1280 px (escritorio),
// en tema claro y oscuro, con datos fijos (seed.js).
//
//   node tests/e2e/shots.js <carpeta>                    guarda las capturas (p. ej. antes/)
//   node tests/e2e/shots.js --compare <carpetaA> <carpetaB>   compara byte a byte; lista las que difieren
//
// Determinismo: se congelan Date y Math.random, se desactivan animaciones/transiciones y las de Chart.js.
// Compara siempre capturas tomadas el MISMO DÍA (el servidor calcula "este mes" con su fecha real).
const fs = require('fs');
const path = require('path');

const ONLY = (process.env.ONLY || '').split(',').filter(Boolean);        // ONLY=dashboard,cards para repetir solo algunos
const MODULES = fs.readdirSync(path.join(__dirname, '../../modules')).filter(f => f.endsWith('.php')).map(f => f.slice(0, -4)).sort()
  .filter(m => !ONLY.length || ONLY.includes(m));
const SIZES = [['m', 390, 844, true], ['d', 1280, 900, false]];
const THEMES = ['light', 'dark'];

// El usuario de prueba es nuevo en cada corrida: se sustituyen sus datos visibles por valores fijos.
async function scrub(page, user) {
  await page.evaluate(u => {
    const map = [[u.email, 'prueba@x.com'], [u.name, 'Usuario de Prueba'], [u.username, 'usuario_prueba']];
    const fix = t => map.reduce((acc, [from, to]) => acc.split(from).join(to), t);
    const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    for (let n; (n = w.nextNode());) {
      if (/^\s*#\d+\s*$/.test(n.nodeValue)) n.nodeValue = '#000';              // ids autoincrementales (#351 → #000)
      else if (n.nodeValue.includes('shot') || n.nodeValue.includes('E2E')) n.nodeValue = fix(n.nodeValue);
    }
    document.querySelectorAll('input,textarea').forEach(el => { if (el.value) el.value = fix(el.value); });
  }, user);
}

async function compare(a, b) {
  const fa = fs.readdirSync(a).filter(f => f.endsWith('.png')).sort(), fb = fs.readdirSync(b).filter(f => f.endsWith('.png')).sort();
  const only = [...fa.filter(f => !fb.includes(f)).map(f => 'solo en A: ' + f), ...fb.filter(f => !fa.includes(f)).map(f => 'solo en B: ' + f)];
  const diff = fa.filter(f => fb.includes(f) && !fs.readFileSync(path.join(a, f)).equals(fs.readFileSync(path.join(b, f))));
  console.log(`${fa.length} capturas en A, ${fb.length} en B`);
  if (only.length) console.log('✗ ' + only.join('\n✗ '));
  if (diff.length) console.log(`✗ ${diff.length} difieren:\n  ` + diff.join('\n  '));
  if (!only.length && !diff.length) console.log('✓ todas idénticas');
  process.exit(only.length || diff.length ? 1 : 0);
}

(async () => {
  const args = process.argv.slice(2);
  if (args[0] === '--compare') return compare(args[1], args[2]);
  const L = require('./lib');                 // solo el modo de captura necesita puppeteer
  const { seed } = require('./seed');
  const dir = args[0];
  if (!dir) { console.error('Uso: node tests/e2e/shots.js <carpeta>  |  --compare <A> <B>'); process.exit(2); }
  fs.mkdirSync(dir, { recursive: true });

  const browser = await L.launch();
  const { page, user } = await L.loginNewUser(browser, { prefix: 'shot' });
  await seed(page, (name, url, params) => L.api(page, url, params));     // datos fijos; no se registran respuestas

  // Congelar el tiempo y el azar en cada documento nuevo, y apagar las animaciones.
  const now = new Date(); now.setHours(12, 0, 0, 0);
  await page.evaluateOnNewDocument(fixed => {
    const RealDate = Date;
    class FrozenDate extends RealDate {
      constructor(...a) { if (a.length === 0) super(fixed); else super(...a); }
      static now() { return fixed; }
    }
    window.Date = FrozenDate;
    let s = 12345; Math.random = () => (s = (s * 16807) % 2147483647) / 2147483647;
    let _chart;
    Object.defineProperty(window, 'Chart', { configurable: true, get: () => _chart, set: v => { _chart = v; try { v.defaults.animation = false; } catch (e) {} } });
    document.addEventListener('DOMContentLoaded', () => {
      const st = document.createElement('style');
      st.textContent = '*,*::before,*::after{animation:none!important;transition:none!important;caret-color:transparent!important;scroll-behavior:auto!important}';
      document.head.appendChild(st);
    });
  }, now.getTime());

  let n = 0;
  for (const theme of THEMES) {
    await page.evaluate(t => localStorage.setItem('cf-theme', t), theme);      // se aplica en la siguiente navegación
    for (const [tag, w, h, mobile] of SIZES) {
      await page.setViewport({ width: w, height: h, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1 });
      for (const m of MODULES) {
        await L.go(page, m, 1500);
        await scrub(page, user);
        await page.evaluate(async () => { await document.fonts.ready; window.scrollTo(0, 0); });
        // Captura «página completa» SIN fullPage: con fullPage Chrome recompone los elementos position:fixed
        // (barra lateral, barra inferior, FAB) con ruido de subpíxeles y las capturas no son reproducibles.
        // En su lugar se ajusta el viewport a la altura real del documento y se captura normal.
        const full = await page.evaluate(() => Math.max(document.documentElement.scrollHeight, document.body.scrollHeight));
        await page.setViewport({ width: w, height: Math.min(Math.max(full, h), 9000), isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1 });
        await L.sleep(500);
        await page.screenshot({ path: path.join(dir, `${m}-${tag}-${theme}.png`) });
        await page.setViewport({ width: w, height: h, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1 });
        n++;
      }
    }
  }
  await browser.close();
  console.log(`✓ ${n} capturas en ${dir}`);
})().catch(e => { console.error(e); process.exit(1); });

// tests/e2e/links.js — Rastreador de enlaces rotos en un navegador real.
//
// Recorre las páginas públicas y los 12 módulos con sesión iniciada y, en cada una, comprueba:
//   · todo <a href>, <link href>, <script src>, <img src>, <source>, <iframe> del MISMO sitio responde < 400,
//   · todo enlace #ancla apunta a un id que existe en esa página,
//   · los enlaces ?module=… llevan a un módulo que carga,
//   · robots.txt, sitemap.xml (cada <loc>), site.webmanifest (cada icono) y /favicon.ico responden bien,
//   · NINGUNA página lanza errores de JavaScript ni escribe console.error (p. ej. una función no definida deja un módulo vacío
//     y ni los tests de accesibilidad ni los de diseño lo notan),
//   · una URL inexistente da 404 con la página bonita (no la del hosting) y una carpeta privada da 403 bonito,
//   · los enlaces externos se LISTAN (no se visitan: no enviamos tráfico a terceros desde las pruebas).
//
//   BASE=http://127.0.0.1:8099 NODE_PATH=… node tests/e2e/links.js        (salida 1 si hay enlaces rotos)
const L = require('./lib');
const { seed } = require('./seed');

const PUBLIC = ['index.php', 'privacidad.php', 'terminos.php', 'pages/errors/404.php', 'pages/errors/403.php', 'pages/errors/500.php'];
const MODULES = ['dashboard', 'transactions', 'accounts', 'cards', 'categories', 'budgets', 'goals', 'debts', 'reminders', 'recurring', 'profile', 'adjustments'];
const broken = [];
const jsErrors = new Set();
const external = new Set();
const checked = new Map();                       // url absoluta → estado (caché: no repetir peticiones)
let pages = 0, links = 0;

async function status(page, url) {
  if (checked.has(url)) return checked.get(url);
  const st = await page.evaluate(async u => {
    try { const r = await fetch(u, { redirect: 'follow', credentials: 'same-origin' }); return r.status; } catch (e) { return 0; }
  }, url);
  checked.set(url, st);
  return st;
}

async function audit(page, label, expectStatus = 200) {
  pages++;
  const origin = new URL(page.url()).origin;
  const found = await page.evaluate(() => {
    const abs = u => { try { return new URL(u, document.baseURI).href; } catch (e) { return null; } };
    const urls = [];
    const add = (sel, attr, kind) => document.querySelectorAll(sel).forEach(el => { const v = el.getAttribute(attr); if (v) urls.push({ kind, raw: v, url: abs(v), text: (el.textContent || el.getAttribute('aria-label') || '').trim().slice(0, 30) }); });
    add('a[href]', 'href', 'a'); add('link[href]', 'href', 'link'); add('script[src]', 'src', 'script');
    add('img[src]', 'src', 'img'); add('source[src]', 'src', 'source'); add('iframe[src]', 'src', 'iframe'); add('form[action]', 'action', 'form');
    const ids = [...document.querySelectorAll('[id]')].map(e => e.id);
    return { urls, ids };
  });
  for (const u of found.urls) {
    links++;
    if (!u.url || /^(mailto:|tel:|javascript:|data:|blob:)/i.test(u.raw)) continue;
    const abs = new URL(u.url);
    if (abs.origin !== origin) { if (/^https?:$/.test(abs.protocol) && u.kind === 'a') external.add(abs.href); continue; }
    if (u.raw.startsWith('#') || (abs.pathname === new URL(page.url()).pathname && abs.hash && !abs.search)) {
      const id = decodeURIComponent(abs.hash.slice(1));
      if (id && !found.ids.includes(id)) broken.push(`${label}: ancla ${u.raw} sin destino`);
      continue;
    }
    if (abs.hash && !abs.search) {                                   // /privacidad.php#cookies: la página existe y el id también
      const base = abs.origin + abs.pathname;
      const st = await status(page, base);
      if (st >= 400 || st === 0) broken.push(`${label}: «${u.text}» → ${u.raw} (HTTP ${st})`);
      continue;
    }
    const st = await status(page, abs.href);
    if (st >= 400 || st === 0) broken.push(`${label}: <${u.kind}> «${u.text}» → ${u.raw} (HTTP ${st})`);
  }
  // el logout es un enlace que cierra la sesión: se comprueba al final, no aquí
  return found;
}

(async () => {
  const browser = await L.launch();
  const { page } = await L.loginNewUser(browser, { prefix: 'link' });
  // Con datos de verdad: muchos fallos de JS solo aparecen al pintar filas/tarjetas/metas que existen.
  await seed(page, (name, url, params) => L.api(page, url, params));
  let where = 'inicio de sesión';
  const watch = pg => {
    pg.on('pageerror', e => jsErrors.add(`${where}: ${e.message.slice(0, 160)}`));
    pg.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) jsErrors.add(`${where}: console.error ${m.text().slice(0, 160)}`); });
  };
  watch(page);

  // ── Zona privada: los 12 módulos ───────────────────────────────────────────
  for (const m of MODULES) {
    where = `módulo ${m}`;
    const resp = await page.goto(`${L.BASE}/index.php?module=${m}`, { waitUntil: 'networkidle2' });
    await L.sleep(700);
    if (resp.status() !== 200) broken.push(`módulo ${m}: HTTP ${resp.status()}`);
    await audit(page, `módulo ${m}`);
  }
  // un módulo inexistente no debe romper ni mostrar un error técnico
  const bogus = await page.goto(`${L.BASE}/index.php?module=no-existe`, { waitUntil: 'networkidle2' });
  const bogusTxt = await page.evaluate(() => document.body.innerText);
  if (bogus.status() >= 500 || /Warning|Fatal error|Stack trace/.test(bogusTxt)) broken.push(`?module=no-existe → HTTP ${bogus.status()} con texto técnico`);

  // ── Públicas (con otra pestaña sin sesión) ─────────────────────────────────
  const anon = await browser.newPage();
  watch(anon);
  for (const p of PUBLIC) {
    where = p;
    const want = { 'pages/errors/404.php': 404, 'pages/errors/403.php': 403, 'pages/errors/500.php': 500 }[p] || 200;
    const resp = await anon.goto(`${L.BASE}/${p}`, { waitUntil: 'networkidle2' });
    if (resp.status() !== want) broken.push(`${p}: HTTP ${resp.status()} (esperado ${want})`);
    await audit(anon, p);
  }

  // ── robots, sitemap, manifiesto, favicon ───────────────────────────────────
  await anon.goto(`${L.BASE}/privacidad.php`, { waitUntil: 'domcontentloaded' });
  const text = async u => anon.evaluate(async u => { const r = await fetch(u); return { s: r.status, t: await r.text(), ct: r.headers.get('content-type') || '' }; }, u);
  const robots = await text('/robots.txt');
  if (robots.s !== 200 || !/^Sitemap:/m.test(robots.t)) broken.push('robots.txt: no responde o no declara el sitemap');
  const sm = await text('/sitemap.xml');
  if (sm.s !== 200 || !/xml/.test(sm.ct)) broken.push(`sitemap.xml: HTTP ${sm.s} (${sm.ct})`);
  const locs = [...sm.t.matchAll(/<loc>([^<]+)<\/loc>/g)].map(m => m[1]);
  for (const loc of locs) {
    const path = new URL(loc).pathname;                              // el sitemap lleva el dominio de producción: se prueba la ruta en local
    const st = await status(anon, L.BASE + path);
    if (st !== 200) broken.push(`sitemap.xml: ${loc} → ${path} responde HTTP ${st}`);
  }
  const man = await text('/assets/site.webmanifest');
  if (man.s !== 200 || !/manifest|json/.test(man.ct)) broken.push(`site.webmanifest: HTTP ${man.s} (${man.ct})`);
  else for (const ic of JSON.parse(man.t).icons || []) { const st = await status(anon, L.BASE + ic.src); if (st !== 200) broken.push(`site.webmanifest: icono ${ic.src} → HTTP ${st}`); }
  for (const f of ['/favicon.ico', '/apple-touch-icon.png', '/assets/img/og-image.jpg', '/assets/img/icon.svg']) {
    const st = await status(anon, L.BASE + f); if (st !== 200) broken.push(`${f}: HTTP ${st}`);
  }

  // ── Páginas de error de verdad (dependen de .htaccess: el servidor `php -S` de desarrollo lo ignora) ───────
  //    HTACCESS=1 node tests/e2e/links.js  contra Apache o producción (BASE=https://…). El HTML de las páginas de
  //    error ya se comprueba arriba (404.php/403.php/500.php); aquí se comprueba que el SERVIDOR las use.
  if (process.env.HTACCESS) {
    const code = async u => (await anon.goto(L.BASE + u, { waitUntil: 'domcontentloaded' })).status();
    const html = () => anon.evaluate(() => document.body ? document.body.innerText : '');
    for (const u of ['/esta/ruta/no/existe', '/nada.php', '/assets/img/no-existe.png']) {
      const c = await code(u); if (c !== 404) broken.push(`${u}: HTTP ${c} (esperado 404)`);
    }
    if (!/No encontramos esa página/.test(await (async () => { await code('/esta/ruta/no/existe'); return html(); })())) broken.push('/esta/ruta/no/existe: no muestra la página 404 de CFlow (¿el hosting la reemplaza?)');
    for (const priv of ['/lib/session.php', '/views/main_layout.php', '/config/database.php', '/.env', '/tests/AntispamTest.php', '/docs/PLAN_MEJORAS.md', '/vendor/autoload.php', '/third_party/fpdf/fpdf.php', '/bin/make-sql.php']) {
      const c = await code(priv);
      const t = await html();
      if (c !== 403 && c !== 404) broken.push(`${priv}: HTTP ${c} (debe ser 403/404, nunca el contenido)`);
      if (/DB_PASS|<\?php/.test(t)) broken.push(`${priv}: ¡muestra código o secretos!`);
    }
    const dir = await code('/assets/css/'); if (dir === 200) broken.push('/assets/css/: lista el contenido de la carpeta (Options -Indexes)');
  } else {
    console.log('(omitidas las comprobaciones 404/403 del servidor: dependen de .htaccess; usa HTACCESS=1 contra Apache o producción)');
  }
  // Un ajax sin sesión responde JSON de error, no HTML ni 500
  const aj = await anon.goto(`${L.BASE}/ajax/accounts.php?action=get_accounts`, { waitUntil: 'domcontentloaded' });
  if (aj.status() >= 500) broken.push(`/ajax/accounts.php sin sesión: HTTP ${aj.status()}`);

  // ── Cierre de sesión (al final: destruye la sesión) ────────────────────────
  await page.goto(`${L.BASE}/index.php?module=dashboard`, { waitUntil: 'networkidle2' });
  const out = await page.goto(`${L.BASE}/logout.php`, { waitUntil: 'networkidle2' });
  if (out.status() >= 400 || !/index\.php|\/$/.test(page.url())) broken.push(`logout.php: termina en ${page.url()} (HTTP ${out.status()})`);

  await browser.close();

  for (const e of jsErrors) broken.push('JS ' + e);
  console.log(`Páginas revisadas: ${pages} · enlaces/recursos revisados: ${links} · URLs distintas consultadas: ${checked.size}`);
  console.log(`Enlaces externos (no se visitan): ${external.size ? '\n  ' + [...external].sort().join('\n  ') : 'ninguno'}`);
  if (broken.length) {
    console.log(`\n✗ ${broken.length} problema(s):`);
    for (const b of [...new Set(broken)]) console.log('  ✗ ' + b);
    process.exit(1);
  }
  console.log('✓ sin enlaces rotos');
})().catch(e => { console.error(e); process.exit(2); });

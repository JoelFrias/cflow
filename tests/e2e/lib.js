// tests/e2e/lib.js — Utilidades comunes de los scripts de navegador (flows.js, golden.js, shots.js).
// Requiere: npm i --no-save puppeteer-core · la app sirviéndose (php -S 127.0.0.1:8099) y su BD.
//   BASE   URL de la app (por defecto http://127.0.0.1:8099)
//   CHROME ruta de Chrome/Chromium
// Cada script crea un usuario DESECHABLE (@x.com). Limpieza: ver tests/e2e/README.md.
const puppeteer = require('puppeteer-core');

const BASE = process.env.BASE || 'http://127.0.0.1:8099';
const CHROME = process.env.CHROME || '/usr/bin/google-chrome';
const sleep = ms => new Promise(r => setTimeout(r, ms));

/**
 * Por defecto las pestañas entran como una persona que YA decidió sobre las cookies (localStorage «cf-consent»):
 * si no, el aviso de la primera visita tapa botones y rompe los clics de las pruebas de flujo.
 * { banner: true } deja el aviso visible (a11y.js y mobile.js lo auditan tal como lo ve una visita nueva).
 */
async function launch({ banner = false } = {}) {
  const browser = await puppeteer.launch({ executablePath: CHROME, headless: 'new', args: ['--no-sandbox'] });
  if (!banner) {
    const newPage = browser.newPage.bind(browser);
    browser.newPage = async (...a) => {
      const page = await newPage(...a);
      await page.evaluateOnNewDocument(() => { try { localStorage.setItem('cf-consent', 'denied'); } catch (e) {} });
      return page;
    };
  }
  return browser;
}

/** Registra un usuario nuevo y entra por el formulario. Devuelve { page, user }. */
async function loginNewUser(browser, { width = 1280, height = 900, mobile = false, prefix = 'e2e' } = {}) {
  const page = await browser.newPage();
  await page.setViewport({ width, height, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1 });
  const id = prefix + Date.now().toString(36) + Math.random().toString(36).slice(2, 5);
  const user = { name: 'E2E ' + id, username: id, email: id + '@x.com', password: 'Demo12345' };
  await page.goto(BASE + '/index.php', { waitUntil: 'networkidle2' });
  await sleep(2300);   // antispam: el servidor rechaza un registro enviado < 2 s después de pintar el formulario (lib/antispam.php)
  const reg = await page.evaluate(async u => {
    const r = await fetch('ajax/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ action: 'register', name: u.name, username: u.username, email: u.email, password: u.password, accept_terms: '1', website: '' }) });
    return r.json();
  }, user);
  if (!reg.success) throw new Error('No se pudo registrar el usuario de prueba: ' + (reg.message || JSON.stringify(reg)) +
    '\n(¿límite de intentos? vacía la tabla rate_limits; ver tests/e2e/README.md)');
  await page.type('#login-username', user.username);
  await page.type('#login-password', user.password);
  await page.evaluate(() => document.querySelector('#login-btn').click());
  await page.waitForSelector('main#mainContent', { timeout: 15000 });
  return { page, user };
}

/** Llama a un endpoint desde la página (el fetch del layout añade el token CSRF). */
function api(page, url, params = {}, method = 'POST') {
  return page.evaluate(async (url, params, method) => {
    const qs = new URLSearchParams(params).toString();
    const r = await fetch(method === 'GET' ? url + '?' + qs : url, method === 'GET' ? {} : {
      method, headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: qs });
    const text = await r.text();
    try { return JSON.parse(text); } catch (e) { return { success: false, message: 'NO JSON (HTTP ' + r.status + '): ' + text.slice(0, 120) }; }
  }, url, params, method);
}

/** Va a un módulo y espera a que termine de cargar. */
async function go(page, module, wait = 700) {
  await page.goto(`${BASE}/index.php?module=${module}`, { waitUntil: 'networkidle2' });
  await sleep(wait);
}

/**
 * Normaliza una respuesta JSON para compararla entre ejecuciones: ids autoincrementales, marcas de
 * tiempo y fechas cambian en cada corrida; los montos, claves, textos y el orden NO.
 */
// claves que contienen un id autoincremental aunque su nombre no termine en _id
const ID_KEY = /(^|_)id$|^transfer_to_account$/;
function normalize(v, key = '') {
  if (Array.isArray(v)) return v.map(x => normalize(x, key));
  if (v && typeof v === 'object') {
    const o = {};
    for (const k of Object.keys(v).sort()) o[k] = normalize(v[k], k);
    return o;
  }
  if (typeof v === 'string') {
    if (/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/.test(v)) return '<fecha>';
    if (/^\d{2}\/\d{2}(\/\d{4})?$/.test(v)) return '<fecha>';
    if (/(^|_)(token|csrf)/i.test(key)) return '<token>';
    return v.replace(/\b\d{4}-\d{2}-\d{2}\b/g, '<fecha>');
  }
  if ((typeof v === 'number' || typeof v === 'string') && ID_KEY.test(key)) return '<id>';
  if (typeof v === 'number' && /(created|updated)_at|timestamp/i.test(key)) return '<ts>';
  return v;
}
// los ids numéricos llegan como string desde MySQL ("12"): también se normalizan
const normalizeDeep = (v, key = '') => {
  const n = normalize(v, key);
  const walk = (x, k) => Array.isArray(x) ? x.map(y => walk(y, k)) :
    (x && typeof x === 'object') ? Object.fromEntries(Object.entries(x).map(([kk, vv]) => [kk, walk(vv, kk)])) :
    (ID_KEY.test(k) && x !== null && x !== '' && /^\d+$/.test(String(x))) ? '<id>' : x;
  return walk(n, key);
};

let failures = 0;
const check = (ok, msg) => { console.log((ok ? '  ✓ ' : '  ✗ ') + msg); if (!ok) failures++; };
const failed = () => failures;

module.exports = { BASE, CHROME, sleep, launch, loginNewUser, api, go, normalize: normalizeDeep, check, failed };

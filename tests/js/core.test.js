// tests/js/core.test.js — pruebas de assets/js/core.js con el runner integrado de Node (node --test tests/js/*.test.js).
// Compara CF.* contra las implementaciones que cada módulo tenía copiadas, para demostrar que son equivalentes.
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function load() {
  const calls = [], errors = [];
  const win = {};
  const ctx = vm.createContext({ window: win, Swal: { fire: cfg => { calls.push(cfg); return Promise.resolve({}); } },
                                 console: { error: (...a) => errors.push(a), log() {} }, String, Number, JSON, Object, Math });
  vm.runInContext(fs.readFileSync(path.join(__dirname, '../../assets/js/core.js'), 'utf8'), ctx);
  return { CF: win.CF, calls, errors, win };
}

// ── implementaciones ANTIGUAS (copiadas tal cual de los módulos antes de E3) ──
const old5 = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
const old4 = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const oldJsArg = s => JSON.stringify(String(s ?? '')).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/'/g, '&#039;');

const plain = x => JSON.parse(JSON.stringify(x));   // los objetos del contexto vm tienen otro prototipo

function rng(seed) { let s = seed; return () => (s = (s * 16807) % 2147483647) / 2147483647; }
const ALPHABET = ['&', '<', '>', '"', "'", 'a', 'Z', '0', ' ', '\\', '/', '\n', 'é', 'ñ', '🙂', ';', '#', '&amp;', '</script>'];
function* strings(n) { const r = rng(7); for (let i = 0; i < n; i++) { let t = ''; for (let k = Math.floor(r() * 12); k >= 0; k--) t += ALPHABET[Math.floor(r() * ALPHABET.length)]; yield t; } }

test('expone un único global: window.CF (congelado)', () => {
  const { win } = load();
  assert.deepEqual(Object.keys(win), ['CF']);
  assert.ok(Object.isFrozen(win.CF));
  assert.deepEqual(Object.keys(win.CF).sort(), ['error', 'esc', 'fmt', 'isoDate', 'jsArg', 'money', 'success', 'toast', 'today']);
});

test('esc: idéntico a la versión de 5 caracteres que tenían los módulos (5 000 entradas)', () => {
  const { CF } = load();
  for (const s of strings(5000)) assert.equal(CF.esc(s), old5(s), JSON.stringify(s));
  for (const v of [null, undefined, 0, 12.5, false, true, '']) assert.equal(CF.esc(v), old5(v));
});

test('esc: es exactamente la versión de 4 caracteres más «’ → &#039;» (3 000 entradas)', () => {
  const { CF } = load();
  for (const s of strings(3000)) assert.equal(CF.esc(s), old4(s).replace(/'/g, '&#039;'), JSON.stringify(s));
  assert.equal(CF.esc(`a'b`), 'a&#039;b');
  assert.equal(old4(`a'b`), `a'b`);
});

test('esc: ningún dato de usuario puede abrir una etiqueta ni cerrar un atributo', () => {
  const { CF } = load();
  const out = CF.esc(`<img src=x onerror="alert('x')">`);
  assert.doesNotMatch(out, /[<>"']/);
});

test('jsArg: idéntico a la versión de cards/goals/debts (5 000 entradas) y seguro en onclick', () => {
  const { CF } = load();
  for (const s of strings(5000)) assert.equal(CF.jsArg(s), oldJsArg(s), JSON.stringify(s));
  const arg = CF.jsArg(`it's "x" </script>`);
  assert.doesNotMatch(arg, /[<>"']/);
  // el navegador decodifica el atributo y obtiene un literal JS válido con el valor original
  const decoded = arg.replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
  assert.equal(JSON.parse(decoded), `it's "x" </script>`);
});

test('fmt: 2 decimales con separadores es-DO y en-US dan el mismo texto', () => {
  const { CF } = load();
  const r = rng(3);
  const values = [0, 0.005, 0.5, 1, 12.3, 999.99, 1000, 1234.5, 99999.995, -1234.5, 1e9, 123456789.12, '1234.50', '0', null, ''];
  for (let i = 0; i < 2000; i++) values.push(Math.round((r() - 0.3) * 1e8) / 100);
  for (const v of values) {
    const antiguaEn = Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const antiguaEs = Number(v).toLocaleString('es-DO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    assert.equal(CF.fmt(v), antiguaEs);
    assert.equal(CF.fmt(v), antiguaEn, `es-DO ≠ en-US para ${v}`);
  }
  assert.equal(CF.fmt(1234.5), '1,234.50');
  assert.equal(CF.fmt(null), '0.00');
  assert.equal(CF.fmt(undefined), 'NaN');      // dato ausente: se nota en pantalla en vez de mostrar un monto falso
});

test('money: símbolo + monto (idéntico al fmt/fmtUSD del Inicio y al money de Presupuestos)', () => {
  const { CF } = load();
  assert.equal(CF.money(1500), 'RD$ 1,500.00');
  assert.equal(CF.money(20, 'USD'), 'US$ 20.00');
  assert.equal(CF.money('12.5', 'DOP'), 'RD$ 12.50');
  assert.equal(CF.money(5, 'EUR'), 'EUR 5.00');
  for (const v of [0, 1.5, 1234.567, 98765.4]) {
    assert.equal(CF.money(v), 'RD$ ' + Number(v).toLocaleString('es-DO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    assert.equal(CF.money(v, 'USD'), 'US$ ' + Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
  }
});

test('toast/error/success: opciones, tiempos y registro en consola', () => {
  const { CF, calls, errors } = load();
  CF.success('Guardado');
  assert.deepEqual(plain(calls.at(-1)), { toast: true, position: 'top-start', icon: 'success', showConfirmButton: false, timerProgressBar: true, timer: 3500, title: 'Guardado' });
  CF.error('Falló', 'detalle técnico', { tag: 'Cards' });
  assert.equal(calls.at(-1).icon, 'error'); assert.equal(calls.at(-1).timer, 5000); assert.equal(calls.at(-1).title, 'Falló');
  assert.deepEqual(errors.at(-1), ['[Cards]', 'detalle técnico']);
  CF.error('solo mensaje'); assert.deepEqual(errors.at(-1), ['[CFlow]', 'solo mensaje']);
  // estilo «título + texto» (perfil, transacciones, inicio)
  CF.success('Hecho', { title: '¡Listo!' });
  assert.equal(calls.at(-1).title, '¡Listo!'); assert.equal(calls.at(-1).text, 'Hecho');
  // opciones libres (botón Deshacer) y tiempo propio; «tag» nunca llega a Swal
  CF.toast('success', 'Borrada', { showConfirmButton: true, confirmButtonText: 'Deshacer', timer: 8000, tag: 'X' });
  assert.equal(calls.at(-1).confirmButtonText, 'Deshacer'); assert.equal(calls.at(-1).timer, 8000); assert.equal('tag' in calls.at(-1), false);
});

test('isoDate / today: fecha local, no la de UTC', () => {
  const zona = process.env.TZ;
  process.env.TZ = 'America/Santo_Domingo';
  try {
    const { CF } = load();
    const noche = new Date(2026, 11, 31, 21, 30);                     // 9:30 p. m. en RD = 1 de enero en UTC
    assert.equal(noche.toISOString().slice(0, 10), '2027-01-01');
    assert.equal(CF.isoDate(noche), '2026-12-31');
    assert.equal(CF.isoDate(new Date(2026, 0, 5)), '2026-01-05');
    assert.match(CF.today(), /^\d{4}-\d{2}-\d{2}$/);
  } finally {
    if (zona === undefined) delete process.env.TZ; else process.env.TZ = zona;
  }
});

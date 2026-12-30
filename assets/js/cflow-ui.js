// assets/js/cflow-ui.js — Comportamiento común: botón rápido, atajos de teclado, chips de período.
(function () {
  'use strict';
  const params = new URLSearchParams(location.search);
  const mod = params.get('module') || 'dashboard';

  const isTyping = el => el && (/^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) || el.isContentEditable);
  const anyModalOpen = () => document.querySelector('.modal.show, .swal2-container');

  // ── Abrir "Nueva transacción" desde cualquier pantalla ──────────────────
  function openNewTransaction() {
    // En el Dashboard el modal debe prepararse (cuentas, categorías, fecha) con DashQuickTx.open();
    // abrirlo directamente lo deja en "Cargando cuentas…" sin poder guardar.
    if (typeof DashQuickTx !== 'undefined' && document.getElementById('dashTxModal')) { DashQuickTx.open(); return; }
    const m = document.getElementById('transactionModal') || document.getElementById('dashTxModal');
    if (m && window.bootstrap) { bootstrap.Modal.getOrCreateInstance(m).show(); return; }
    location.href = '?module=transactions&new=1';
  }
  window.CFlowUI = { openNewTransaction };

  // ?new=1 → abrir el modal al llegar a Transacciones
  if (mod === 'transactions' && params.get('new') === '1') {
    window.addEventListener('load', () => setTimeout(openNewTransaction, 300));
  }

  // ── FAB ────────────────────────────────────────────────────────────────
  if (mod !== 'profile') {
    const fab = document.createElement('button');
    fab.type = 'button';
    fab.className = 'cf-fab';
    fab.setAttribute('aria-label', 'Nueva transacción (atajo: N)');
    fab.innerHTML = '<i class="fas fa-plus" aria-hidden="true"></i><span class="cf-fab-tip">Nueva transacción · N</span>';
    fab.addEventListener('click', openNewTransaction);
    document.body.appendChild(fab);

    if (window.CFVoiceModal) {                       // habla aquí mismo, sin salir de la pantalla
      const voice = document.createElement('button');
      voice.type = 'button';
      voice.className = 'cf-fab cf-fab-voice';
      voice.setAttribute('aria-label', 'Registrar por voz');
      voice.innerHTML = '<i class="fas fa-microphone" aria-hidden="true"></i><span class="cf-fab-tip">Registrar por voz</span>';
      voice.addEventListener('click', CFVoiceModal.open);
      document.body.appendChild(voice);
    }
  }

  // ── Atajos: N = nueva transacción · / = buscar ─────────────────────────
  document.addEventListener('keydown', function (e) {
    if (e.ctrlKey || e.metaKey || e.altKey || isTyping(e.target) || anyModalOpen()) return;
    if (e.key === 'n' || e.key === 'N') { e.preventDefault(); openNewTransaction(); }
    if (e.key === '/') {
      const s = document.getElementById('filter-search');
      if (s) {
        e.preventDefault();
        const panel = s.closest('.collapse'); if (panel && !panel.classList.contains('show')) panel.classList.add('show');
        s.focus();
      }
    }
  });

  // ── Chips de período en Transacciones ──────────────────────────────────
  function periodChips() {
    if (mod !== 'transactions') return;
    const from = document.getElementById('filter-date-from');
    const to   = document.getElementById('filter-date-to');
    const apply = document.querySelector('.btn-apply');
    if (!from || !to || !apply) return;

    const iso = CF.isoDate;
    const now = new Date();
    const ranges = {
      'Hoy':         [now, now],
      '7 días':      [new Date(now.getTime() - 6 * 864e5), now],
      'Este mes':    [new Date(now.getFullYear(), now.getMonth(), 1), now],
      'Mes anterior':[new Date(now.getFullYear(), now.getMonth() - 1, 1), new Date(now.getFullYear(), now.getMonth(), 0)],
      'Este año':    [new Date(now.getFullYear(), 0, 1), now],
    };
    const wrap = document.createElement('div');
    wrap.className = 'cf-chips';
    wrap.setAttribute('role', 'group');
    wrap.setAttribute('aria-label', 'Períodos rápidos');
    Object.entries(ranges).forEach(([label, [a, b]]) => {
      const c = document.createElement('button');
      c.type = 'button'; c.className = 'cf-chip'; c.textContent = label;
      c.addEventListener('click', () => {
        from.value = iso(a); to.value = iso(b);
        wrap.querySelectorAll('.cf-chip').forEach(x => x.classList.toggle('active', x === c));
        apply.click();
      });
      wrap.appendChild(c);
    });
    from.closest('div').parentElement.parentElement.insertBefore(wrap, from.closest('div').parentElement);
  }
  document.addEventListener('DOMContentLoaded', periodChips);
  // ── Exportar CSV (Transacciones) con los filtros actuales ───────────────
  function exportButton() {
    if (mod !== 'transactions') return;
    const bar = document.querySelector('.tx-controls-bar');
    if (!bar) return;
    const btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'cf-chip'; btn.style.marginLeft = 'auto';
    btn.innerHTML = '<i class="fas fa-file-csv" aria-hidden="true"></i> Exportar CSV';
    btn.addEventListener('click', () => {
      const val = id => (document.getElementById(id) || {}).value || '';
      const q = new URLSearchParams({
        date_from: val('filter-date-from'), date_to: val('filter-date-to'),
        account: val('filter-account'), category: val('filter-category'), type: val('filter-type'),
      });
      location.href = 'ajax/export.php?' + q.toString();
    });
    bar.appendChild(btn);
  }
  document.addEventListener('DOMContentLoaded', exportButton);

})();

/* ── Tema claro/oscuro ─────────────────────────────────────── */
(function () {
  const root = document.documentElement;
  const get  = () => root.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
  window.cfApplyChartTheme = function () {
    if (!window.Chart) return;
    const dark = get() === 'dark';
    Chart.defaults.color       = dark ? '#a3acba' : '#71717a';
    Chart.defaults.borderColor = dark ? '#323a4a' : '#e8e5df';
  };
  function paint() {
    const dark = get() === 'dark';
    document.querySelectorAll('.cf-theme-toggle i').forEach(i => { i.className = 'fas ' + (dark ? 'fa-sun' : 'fa-moon'); });
    document.querySelectorAll('.cf-theme-toggle').forEach(b => b.setAttribute('aria-pressed', dark ? 'true' : 'false'));
    // Dentro de la app, la barra de estado del teléfono va del mismo color que la barra superior
    const bar = document.body.dataset.cfArea === 'app' && document.querySelector('meta[name="theme-color"]');
    if (bar) bar.content = dark ? '#1b1f27' : '#ffffff';
    window.cfApplyChartTheme();
  }
  function set(t) {
    root.setAttribute('data-bs-theme', t);
    try { localStorage.setItem('cf-theme', t); } catch (e) {}
    paint();
    // Los gráficos ya dibujados se rehacen con los nuevos colores
    if (window.Chart && Chart.instances) Object.values(Chart.instances).forEach(c => { try { c.options.scales && Object.values(c.options.scales).forEach(sc => { if (sc.ticks) sc.ticks.color = Chart.defaults.color; if (sc.grid) sc.grid.color = Chart.defaults.borderColor; }); c.update('none'); } catch (e) {} });
  }
  document.addEventListener('click', e => {
    if (e.target.closest('.cf-theme-toggle')) set(get() === 'dark' ? 'light' : 'dark');
  });
  document.addEventListener('DOMContentLoaded', paint);
  if (window.matchMedia) matchMedia('(prefers-color-scheme: dark)').addEventListener('change', e => {
    let saved = null; try { saved = localStorage.getItem('cf-theme'); } catch (x) {}
    if (!saved) set(e.matches ? 'dark' : 'light');
  });
})();

/* ── SweetAlert2 trata `title` como HTML: se escapa para que nombres con < > & (de categorías, cuentas…) no inyecten marcado ── */
(function () {
  if (!window.Swal || Swal.__cfSafe) return;
  const orig = Swal.fire.bind(Swal);
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  Swal.fire = function (a, b, c) {
    if (a && typeof a === 'object' && typeof a.title === 'string') a = Object.assign({}, a, { title: esc(a.title) });
    return orig(a, b, c);
  };
  Swal.__cfSafe = true;
})();

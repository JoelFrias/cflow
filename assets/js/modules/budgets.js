// assets/js/modules/budgets.js — extraído de modules/budgets.php (sin cambios de lógica).
(function () {
  const API = 'ajax/budgets.php';
  const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
  const money = n => 'RD$ ' + Number(n).toLocaleString('es-DO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const label = { ok: 'En rango', warn: 'Cerca del límite', over: 'Excedido' };
  let state = { budgets: [], categories: [] };

  const toast = (icon, title) => Swal.fire({ toast: true, position: 'top-start', icon, title, showConfirmButton: false, timer: 3000 });
  async function call(action, data) {
    const r = await fetch(API, { method: 'POST', body: new URLSearchParams({ action, ...data }) });
    return r.json();
  }

  async function load() {
    const month = document.getElementById('bd-month').value;
    const j = await (await fetch(`${API}?action=list&month=${encodeURIComponent(month)}`)).json();
    if (!j.success) { toast('error', j.message); return; }
    state = j; render();
  }

  function render() {
    const list = document.getElementById('bd-list'), sum = document.getElementById('bd-summary');
    if (!state.budgets.length) {
      sum.hidden = true;
      list.innerHTML = `<div class="bd-card bd-empty" style="grid-column:1/-1"><i class="fas fa-chart-pie" aria-hidden="true"></i>
        <strong>Aún no tienes presupuestos</strong><p class="mb-3">Define cuánto quieres gastar al mes en una categoría y CFlow te avisa cuando te acerques al límite.</p>
        <button class="bd-new" type="button" onclick="document.getElementById('bd-new').click()">Crear el primero</button></div>`;
      return;
    }
    const pct = state.total_budget > 0 ? Math.min(100, state.total_spent / state.total_budget * 100) : 0;
    const st = pct >= 100 ? 'over' : pct >= 80 ? 'warn' : 'ok';
    sum.hidden = false;
    sum.innerHTML = `<div class="bd-sub">Gastado este mes de lo presupuestado</div>
      <div class="bd-big">${money(state.total_spent)} <span class="bd-sub">/ ${money(state.total_budget)}</span></div>
      <div class="bd-bar mt-2" role="progressbar" aria-valuenow="${pct.toFixed(0)}" aria-valuemin="0" aria-valuemax="100"><i class="${st}" style="width:${pct}%"></i></div>`;

    list.innerHTML = state.budgets.map(b => `
      <article class="bd-card">
        <div class="bd-item-top"><span class="bd-item-name">${esc(b.category_name)}</span>
          <span class="bd-badge ${b.status}">${label[b.status]} · ${b.percent.toFixed(0)}%</span></div>
        <div class="bd-bar" role="progressbar" aria-valuenow="${Math.min(100,b.percent).toFixed(0)}" aria-valuemin="0" aria-valuemax="100"><i class="${b.status}" style="width:${Math.min(100, b.percent)}%"></i></div>
        <div class="bd-nums"><span>Gastado <strong>${money(b.spent)}</strong></span><span>${b.remaining >= 0 ? 'Quedan' : 'Excedido'} <strong>${money(Math.abs(b.remaining))}</strong></span></div>
        <div class="bd-actions">
          <button type="button" data-edit="${b.category_id}" data-amount="${b.amount_dop}"><i class="fas fa-pen" aria-hidden="true"></i> Editar (${money(b.amount_dop)})</button>
          <button type="button" data-del="${b.id}" aria-label="Eliminar presupuesto de ${esc(b.category_name)}"><i class="fas fa-trash" aria-hidden="true"></i></button>
        </div>
      </article>`).join('');
  }

  function openModal(catId, amount) {
    const sel = document.getElementById('bd-cat');
    sel.innerHTML = state.categories.map(c => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
    if (catId) sel.value = catId;
    document.getElementById('bd-amount').value = amount || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('bdModal')).show();
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('bd-month').value = new Date().toISOString().slice(0, 7);
    document.getElementById('bd-month').addEventListener('change', load);
    document.getElementById('bd-new').addEventListener('click', () => openModal());
    document.getElementById('bd-list').addEventListener('click', async e => {
      const ed = e.target.closest('[data-edit]'), del = e.target.closest('[data-del]');
      if (ed) openModal(ed.dataset.edit, ed.dataset.amount);
      if (del) {
        const ok = await Swal.fire({ title: '¿Eliminar presupuesto?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc2626' });
        if (!ok.isConfirmed) return;
        const j = await call('delete', { id: del.dataset.del });
        toast(j.success ? 'success' : 'error', j.message); if (j.success) load();
      }
    });
    document.getElementById('bd-form').addEventListener('submit', async e => {
      e.preventDefault();
      const btn = document.getElementById('bd-save'); btn.disabled = true;
      const j = await call('set', { category_id: document.getElementById('bd-cat').value, amount: document.getElementById('bd-amount').value });
      btn.disabled = false;
      toast(j.success ? 'success' : 'error', j.message);
      if (j.success) { bootstrap.Modal.getInstance(document.getElementById('bdModal')).hide(); load(); }
    });
    load();
  });
})();

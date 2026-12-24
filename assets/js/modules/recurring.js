// assets/js/modules/recurring.js — extraído de modules/recurring.php (sin cambios de lógica).
(function () {
  const API = 'ajax/recurring.php';
  const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
  const fmt = n => Number(n).toLocaleString('es-DO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const freqLabel = { weekly: 'Cada semana', biweekly: 'Cada 14 días', monthly: 'Cada mes', yearly: 'Cada año' };
  const fdate = d => d ? d.split('-').reverse().join('/') : '';
  let formData = null;

  const toast = (icon, title) => Swal.fire({ toast: true, position: 'top-start', icon, title, showConfirmButton: false, timer: 3200 });
  const call = async (action, data = {}) => (await fetch(API, { method: 'POST', body: new URLSearchParams({ action, ...data }) })).json();

  async function load() {
    const box = document.getElementById('rc-list');
    let j;
    try { j = await cfJson(API + '?action=list'); }
    catch (err) { toast('error', err.message); cfShowError(box, 'No se pudieron cargar las recurrencias.', err.message, load); return; }
    const act = j.rules.filter(r => r.is_active == 1).length;
    document.getElementById('rc-st-active').textContent = act;
    document.getElementById('rc-st-paused').textContent = j.rules.length - act;
    const errs = j.rules.filter(r => r.last_error).length;
    const eEl = document.getElementById('rc-st-err');
    eEl.textContent = errs; eEl.className = errs ? 'is-danger' : 'is-ok';
    document.getElementById('rc-st-paused').className = (j.rules.length - act) ? '' : 'is-faint';
    if (!j.rules.length) {
      box.innerHTML = cfEmpty('fa-redo-alt', 'Sin recurrencias. Automatiza lo que se repite: suscripciones, alquiler, salario…', { label: 'Crear la primera', id: 'rc-new-empty' });
      document.getElementById('rc-new-empty').addEventListener('click', () => document.getElementById('rc-new').click());
      return;
    }
    box.innerHTML = j.rules.map(r => `
      <article class="rc-card ${r.is_active == 1 ? '' : 'paused'}">
        <div><div class="rc-title">${esc(r.description || r.category_name)}<span class="rc-pill">${freqLabel[r.frequency]}</span></div>
          <div class="rc-meta">${esc(r.category_name)} · ${esc(r.account_name)} · ${r.is_active == 1 ? 'Próxima: ' + fdate(r.next_date) : 'En pausa'}${r.end_date ? ' · hasta ' + fdate(r.end_date) : ''}</div></div>
        <div class="rc-amount ${r.type}">${r.type === 'income' ? '+' : '−'} ${fmt(r.amount)} <small>${esc(r.currency_code)}</small></div>
        <div class="rc-actions">
          ${r.last_error ? `<span class="rc-err" role="alert"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> ${esc(r.last_error)}</span>` : ''}
          <button type="button" data-toggle="${r.id}">${r.is_active == 1 ? '<i class="fas fa-pause" aria-hidden="true"></i> Pausar' : '<i class="fas fa-play" aria-hidden="true"></i> Reanudar'}</button>
          <button type="button" data-del="${r.id}" aria-label="Eliminar recurrencia"><i class="fas fa-trash" aria-hidden="true"></i></button>
        </div>
      </article>`).join('');
  }

  function fillCats() {
    const type = document.querySelector('input[name=rc-type]:checked').value;
    const cats = type === 'income' ? formData.income_categories : formData.expense_categories;
    document.getElementById('rc-cat').innerHTML = cats.filter(c => !+c.is_adjustment).map(c => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
  }

  async function openModal() {
    if (!formData) formData = await (await fetch('ajax/transactions.php?action=get_form_data')).json();
    document.getElementById('rc-account').innerHTML = formData.accounts.map(a => `<option value="${a.id}">${esc(a.name)} (${esc(a.currency_code)})</option>`).join('');
    document.getElementById('rc-start').value = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    fillCats();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('rcModal')).show();
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('rc-new').addEventListener('click', openModal);
    document.querySelectorAll('input[name=rc-type]').forEach(r => r.addEventListener('change', fillCats));
    document.getElementById('rc-run').addEventListener('click', async () => {
      const j = await call('run_now'); toast(j.success ? 'info' : 'error', j.message); load();
    });
    document.getElementById('rc-list').addEventListener('click', async e => {
      const t = e.target.closest('[data-toggle]'), d = e.target.closest('[data-del]');
      if (t) { const j = await call('toggle', { id: t.dataset.toggle }); if (!j.success) toast('error', j.message); load(); }
      if (d) {
        const ok = await Swal.fire({ title: '¿Eliminar recurrencia?', text: 'Las transacciones ya generadas se conservan.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc2626' });
        if (!ok.isConfirmed) return;
        const j = await call('delete', { id: d.dataset.del }); toast(j.success ? 'success' : 'error', j.message); load();
      }
    });
    document.getElementById('rc-form').addEventListener('submit', async e => {
      e.preventDefault();
      const btn = document.getElementById('rc-save'); btn.disabled = true;
      const j = await call('create', {
        type: document.querySelector('input[name=rc-type]:checked').value,
        description: document.getElementById('rc-desc').value, amount: document.getElementById('rc-amount').value,
        frequency: document.getElementById('rc-freq').value, account_id: document.getElementById('rc-account').value,
        category_id: document.getElementById('rc-cat').value, start_date: document.getElementById('rc-start').value,
        end_date: document.getElementById('rc-end').value,
      });
      btn.disabled = false;
      toast(j.success ? 'success' : 'error', j.success && j.generated ? `Creada y registrada (${j.generated})` : j.message);
      if (j.success) { bootstrap.Modal.getInstance(document.getElementById('rcModal')).hide(); e.target.reset(); load(); }
    });
    load();
  });
})();

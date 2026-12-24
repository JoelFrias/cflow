// assets/js/modules/debts.js — extraído de modules/debts.php (sin cambios de lógica).
let _historyDebtId = null;

const DebtModule = (() => {

    const AJAX_URL = 'ajax/debts.php';
    let _debts    = [];
    let _accounts = [];
    let _histPayments = [];
    let _histPage     = 1;
    const HIST_PAGE   = 15;

    // ─── Helpers ──────────────────────────────────

    function fmt(n) {
        return parseFloat(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function dbEsc(str) {
        return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
    /* Literal JS seguro para usar dentro de onclick="...": JSON + escape de atributo HTML */
    function jsArg(s) {
        return JSON.stringify(String(s ?? '')).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/'/g,'&#039;');
    }
    function dbEscJs(str) {
        return String(str ?? '').replace(/\\/g,'\\\\').replace(/'/g,"\\'");
    }
    function showError(msg, full) {
        console.error('[DebtModule]', full ?? msg);
        Swal.fire({ toast:true, position:'top-start', icon:'error', title:msg,
            showConfirmButton:false, timer:5000, timerProgressBar:true });
    }
    function showSuccess(msg) {
        Swal.fire({ toast:true, position:'top-start', icon:'success', title:msg,
            showConfirmButton:false, timer:3500, timerProgressBar:true });
    }
    async function request(action, data = {}) {
        const res = await fetch(AJAX_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action, ...data }),
        });
        const raw = await res.text();
        let json;
        try { json = JSON.parse(raw); }
        catch (e) {
            console.error('[DebtModule] No-JSON:\n', raw);
            throw Object.assign(new Error('Respuesta inválida del servidor. Revisa la consola.'), { fullMessage: raw });
        }
        if (!json.success) {
            console.error('[DebtModule ERROR]', json.full_message ?? json.message);
            throw Object.assign(new Error(json.message ?? 'Error desconocido.'), { fullMessage: json.full_message ?? json.message });
        }
        return json;
    }

    // ─── Renderizar tarjeta de deuda ─────────────

    function renderDebtCard(debt) {
        const progress  = Math.min(100, (parseFloat(debt.paid_amount) / parseFloat(debt.total_amount)) * 100);
        const isPaid    = debt.status === 'paid' || progress >= 99.9;
        const today     = new Date().toISOString().split('T')[0];
        const isOverdue = !isPaid && !!debt.due_date && debt.due_date < today;
        const dueFmt    = debt.due_date ? new Date(debt.due_date + 'T00:00:00').toLocaleDateString('es-DO', { day:'2-digit', month:'short', year:'numeric' }) : 'Sin fecha';

        const cardClass   = isPaid ? 'paid' : isOverdue ? 'overdue' : '';
        const fillClass   = isPaid ? 'paid' : '';
        const pillHtml    = isPaid
            ? '<span class="db-pill pill-paid">✓ Pagada</span>'
            : isOverdue
            ? '<span class="db-pill pill-overdue">Vencida</span>'
            : '<span class="db-pill pill-pending">Pendiente</span>';

        const interestNote = parseFloat(debt.interest_rate) > 0
            ? `<span>· ${debt.interest_rate}% interés</span>`
            : '';

        const editBtns = `<button class="db-action-btn" onclick="DebtModule.editDebt(${debt.id})" title="Editar">✎</button>
               <button class="db-action-btn" onclick="DebtModule.charges(${debt.id})" title="Intereses y cargos">% Cargos</button>`;
        const actionBtns = isPaid
            ? `<button class="db-action-btn" onclick="DebtModule.showHistory(${debt.id}, ${jsArg(debt.creditor)})">≡ Historial</button>${editBtns}`
            : `<button class="db-action-btn pay" onclick="DebtModule.showPayModal(${debt.id}, ${jsArg(debt.creditor)}, ${debt.pending})">Pagar</button>
               <button class="db-action-btn" onclick="DebtModule.showHistory(${debt.id}, ${jsArg(debt.creditor)})">≡ Historial</button>
               ${editBtns}
               <button class="db-action-btn del" onclick="DebtModule.confirmDelete(${debt.id}, ${jsArg(debt.creditor)})">✕</button>`;

        return `
        <div class="db-card ${cardClass}" id="debt-card-${debt.id}">
            <div class="db-card-top">
                <div class="db-card-info">
                    <div class="db-card-name">${dbEsc(debt.creditor)}</div>
                    <div class="db-card-meta">
                        <span>${dueFmt}</span>
                        ${interestNote}
                        ${pillHtml}
                    </div>
                </div>
                <div class="db-card-actions">${actionBtns}</div>
            </div>

            <div class="db-progress-row">
                <span style="font-size:11px;color:var(--cf-faint)">Pagado</span>
                <span class="db-progress-pct" id="progress-label-${debt.id}">${progress.toFixed(1)}%</span>
            </div>
            <div class="db-progress-track">
                <div class="db-progress-fill ${fillClass}" id="progress-bar-${debt.id}" style="width:${progress}%"></div>
            </div>

            <div class="db-stats">
                <div class="db-stat">
                    <div class="db-stat-label">Total</div>
                    <div class="db-stat-val">RD$ ${fmt(debt.total_amount)}</div>
                </div>
                <div class="db-stat">
                    <div class="db-stat-label">Pagado</div>
                    <div class="db-stat-val green">RD$ ${fmt(debt.paid_amount)}</div>
                </div>
                <div class="db-stat">
                    <div class="db-stat-label">Pendiente</div>
                    <div class="db-stat-val red" id="pending-${debt.id}">RD$ ${fmt(debt.pending)}</div>
                </div>
            </div>
        </div>`;
    }

    function renderDebts(debts) {
        const container = document.getElementById('debts-list-container');
        if (!debts.length) {
            container.innerHTML = `<div class="db-empty">
                <div class="db-empty-icon">✅</div>
                <p>No tienes deudas registradas</p>
                <button class="db-btn-new" data-bs-toggle="modal" data-bs-target="#debtModal">
                    <span>+</span> Registrar primera deuda
                </button>
            </div>`;
            return;
        }
        container.innerHTML = '<div class="db-grid">' + debts.map(renderDebtCard).join('') + '</div>';

        // Resumen en barra
        const total   = debts.length;
        const paid    = debts.filter(d => d.status === 'paid' || (parseFloat(d.paid_amount)/parseFloat(d.total_amount)) >= 0.999).length;
        const pending = total - paid;
        const totalPending = debts.reduce((sum, d) => sum + parseFloat(d.pending ?? 0), 0);
        document.getElementById('db-summary-text').textContent =
            `${total} deuda${total!==1?'s':''} · ${pending} pendiente${pending!==1?'s':''} · RD$ ${fmt(totalPending)} por pagar`;
    }

    // ─── Cargar deudas ────────────────────────────

    async function loadDebts() {
        try {
            const data = await request('get_debts');
            _debts    = data.debts;
            _accounts = data.accounts;
            renderDebts(_debts);
        } catch (err) {
            showError(err.message, err.fullMessage);
        }
    }

    // ─── Agregar deuda ────────────────────────────

    async function addDebt() {
        const creditor = document.getElementById('debt-creditor').value.trim();
        const total    = document.getElementById('debt-total').value;
        const interest = document.getElementById('debt-interest').value || 0;
        const due_date = document.getElementById('debt-due-date').value;

        if (!creditor || !total || parseFloat(total) <= 0) {
            showError('Completa los campos requeridos correctamente.'); return;
        }
        try {
            const data = await request('add_debt', { creditor, total_amount: total, interest_rate: interest, due_date });
            showSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('debtModal'))?.hide();
            document.getElementById('debt-creditor').value = '';
            document.getElementById('debt-total').value    = '';
            document.getElementById('debt-interest').value = '';
            await loadDebts();
        } catch (err) {
            showError(err.message, err.fullMessage);
        }
    }

    // ─── Modal de pago ────────────────────────────

    function showPayModal(debtId, creditorName, pendingAmount) {
        const accountsHtml = _accounts.length
            ? _accounts.map(acc => `<option value="${acc.id}">${dbEsc(acc.name)} (${acc.currency_code}) — Saldo: ${acc.symbol} ${fmt(acc.balance)}</option>`).join('')
            : '<option disabled>No hay cuentas DOP disponibles</option>';

        Swal.fire({
            title: `Pagar: ${creditorName}`,
            width: '480px',
            customClass: { popup: 'db-swal-popup' },
            html: `
            <div style="text-align:left">
                <div style="background:var(--cf-green-bg);border:1px solid var(--cf-green-bd);border-radius:8px;padding:10px 14px;margin-bottom:16px;font-size:13px;color:var(--cf-green-ink)">
                    Pendiente: <strong>RD$ ${fmt(pendingAmount)}</strong>
                </div>
                <div style="margin-bottom:12px">
                    <label style="font-size:11px;font-weight:600;color:var(--cf-faint);text-transform:uppercase;letter-spacing:.04em;display:block;margin-bottom:5px">Cuenta de Origen</label>
                    <select id="swal-account-id" style="width:100%;padding:8px 12px;border:1px solid var(--cf-border);border-radius:8px;font-size:14px;background:var(--cf-surface-2)">${accountsHtml}</select>
                </div>
                <div style="margin-bottom:12px">
                    <label style="font-size:11px;font-weight:600;color:var(--cf-faint);text-transform:uppercase;letter-spacing:.04em;display:block;margin-bottom:5px">Monto a Pagar (RD$)</label>
                    <input type="number" id="swal-amount" step="0.01" max="${pendingAmount}" placeholder="0.00"
                           style="width:100%;padding:8px 12px;border:1px solid var(--cf-border);border-radius:8px;font-size:14px;background:var(--cf-surface-2)">
                </div>
                <div>
                    <label style="font-size:11px;font-weight:600;color:var(--cf-faint);text-transform:uppercase;letter-spacing:.04em;display:block;margin-bottom:5px">Fecha de Pago</label>
                    <input type="date" id="swal-date" value="${new Date().toISOString().split('T')[0]}"
                           style="width:100%;padding:8px 12px;border:1px solid var(--cf-border);border-radius:8px;font-size:14px;background:var(--cf-surface-2)">
                </div>
            </div>`,
            showCancelButton: true,
            confirmButtonText: 'Confirmar Pago',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#374151',
            cancelButtonColor: '#9ca3af',
            preConfirm: () => {
                const account_id   = document.getElementById('swal-account-id').value;
                const amount       = parseFloat(document.getElementById('swal-amount').value);
                const payment_date = document.getElementById('swal-date').value;
                if (!account_id) { Swal.showValidationMessage('Selecciona una cuenta.'); return false; }
                if (isNaN(amount) || amount <= 0) { Swal.showValidationMessage('Ingresa un monto válido.'); return false; }
                if (amount > pendingAmount) { Swal.showValidationMessage(`No puede exceder RD$ ${fmt(pendingAmount)}.`); return false; }
                return { debt_id: debtId, account_id, amount, payment_date };
            },
        }).then(async result => {
            if (!result.isConfirmed) return;
            Swal.fire({ title: 'Procesando…', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
            try {
                const data = await request('pay_debt', result.value);
                Swal.close();
                showSuccess(data.message);
                updateDebtCard(debtId, data);
                await loadDebts();
            } catch (err) {
                Swal.close();
                showError(err.message, err.fullMessage);
            }
        });
    }

    function updateDebtCard(debtId, data) {
        const debt = _debts.find(d => d.id == debtId);
        if (!debt) { loadDebts(); return; }
        debt.paid_amount = parseFloat(data.new_paid);
        debt.pending     = parseFloat(data.pending);
        if (data.is_fully_paid) debt.status = 'paid';

        const el = document.getElementById(`debt-card-${debtId}`);
        if (el) el.outerHTML = renderDebtCard(debt);
    }

    // ─── Eliminar deuda ───────────────────────────

    function confirmDelete(debtId, creditorName) {
        Swal.fire({
            title: '¿Eliminar deuda?',
            text: `¿Seguro que deseas eliminar la deuda con "${creditorName}"?`,
            icon: 'warning', showCancelButton: true,
            confirmButtonColor: '#dc2626', cancelButtonColor: '#6b7280',
            confirmButtonText: 'Sí, eliminar', cancelButtonText: 'Cancelar',
        }).then(async result => {
            if (!result.isConfirmed) return;
            try {
                const data = await request('delete_debt', { debt_id: debtId });
                showSuccess(data.message);
                document.getElementById(`debt-card-${debtId}`)?.remove();
                _debts = _debts.filter(d => d.id != debtId);
                if (!_debts.length) renderDebts([]);
                else {
                    const totalPending = _debts.reduce((s,d)=>s+parseFloat(d.pending??0),0);
                    const paid = _debts.filter(d=>d.status==='paid').length;
                    document.getElementById('db-summary-text').textContent =
                        `${_debts.length} deuda${_debts.length!==1?'s':''} · ${_debts.length-paid} pendiente${_debts.length-paid!==1?'s':''} · RD$ ${fmt(totalPending)} por pagar`;
                }
            } catch (err) {
                showError(err.message, err.fullMessage);
            }
        });
    }

    // ─── Historial de pagos ───────────────────────

    function showHistory(debtId, creditorName) {
        _historyDebtId = debtId;
        _histPayments  = [];
        _histPage      = 1;
        document.getElementById('history-creditor-name').textContent = creditorName;
        document.getElementById('history-date-from').value = '';
        document.getElementById('history-date-to').value   = '';
        document.getElementById('history-total-footer').textContent = '';
        document.getElementById('history-summary-bar').style.display = 'none';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('paymentHistoryModal')).show();
        loadHistory(debtId);
    }

    async function loadHistory(debtId, dateFrom = '', dateTo = '') {
        document.getElementById('history-table-container').innerHTML =
            '<div class="db-loading"><div class="spinner-border spinner-border-sm text-secondary" role="status"></div><span>Cargando…</span></div>';

        try {
            const data = await request('get_payment_history', { debt_id: debtId, date_from: dateFrom, date_to: dateTo });
            _histPayments = data.payments || [];
            _histPage     = 1;

            if (_histPayments.length) {
                let total = 0;
                _histPayments.forEach(p => { total += parseFloat(p.amount); });
                const avg = total / _histPayments.length;
                document.getElementById('hist-total-paid').textContent = 'RD$ ' + fmt(total);
                document.getElementById('hist-count').textContent = _histPayments.length + ' pago' + (_histPayments.length!==1?'s':'');
                document.getElementById('hist-avg').textContent   = 'RD$ ' + fmt(avg);
                const sumBar = document.getElementById('history-summary-bar');
                sumBar.style.display = 'grid';
                sumBar.style.gridTemplateColumns = '1fr 1fr 1fr';
                sumBar.style.gap = '10px';
                sumBar.style.marginBottom = '18px';

                const hint = document.getElementById('dbHistHint');
                if (hint) hint.style.display = window.innerWidth < 768 ? 'block' : 'none';
            } else {
                document.getElementById('history-summary-bar').style.display = 'none';
            }

            renderHistPage();
        } catch (err) {
            showError(err.message, err.fullMessage);
        }
    }

    function renderHistPage() {
        const container = document.getElementById('history-table-container');
        const footerEl  = document.getElementById('history-total-footer');

        if (!_histPayments.length) {
            container.innerHTML = `<div class="db-empty"><div class="db-empty-icon" style="font-size:28px;opacity:.3">📭</div><p>Sin pagos registrados</p></div>`;
            footerEl.textContent = '';
            return;
        }

        const total      = _histPayments.length;
        const totalPages = Math.ceil(total / HIST_PAGE);
        const start      = (_histPage - 1) * HIST_PAGE;
        const end        = Math.min(start + HIST_PAGE, total);
        const slice      = _histPayments.slice(start, end);

        // ── MÓVIL ──
        const mobileHtml = '<div class="db-hist-list">' + slice.map((p, idx) => {
            const uid = `dbh${_histPage}_${idx}`;
            const dt  = new Date(p.payment_date + 'T00:00:00').toLocaleDateString('es-DO', { day:'2-digit', month:'2-digit', year:'numeric' });
            return `
            <div class="db-hist-item">
                <div class="db-hist-scroll" id="${uid}">
                    <div class="db-hist-panel">
                        <div class="db-hist-dot">↑</div>
                        <div class="db-hist-main">
                            <div class="db-hist-date">${dt}</div>
                            <div class="db-hist-sub">${dbEsc(p.account_name || '—')}</div>
                        </div>
                        <div class="db-hist-amt">${dbEsc(p.symbol || 'RD$')} ${fmt(p.amount)}</div>
                    </div>
                    <div class="db-hist-panel-extra">
                        <div class="db-hist-extra-col">
                            <div class="db-ex-label">Cuenta</div>
                            <div class="db-ex-val">${dbEsc(p.account_name || '—')}</div>
                        </div>
                        <div class="db-ex-divider"></div>
                        <button class="db-btn-revert" onclick="DebtModule.confirmRevertPayment(${p.id}, ${p.amount})">
                            ↩ Revertir
                        </button>
                    </div>
                </div>
                <div class="db-hist-dots">
                    <div class="db-dot-ind active" id="dbd0-${uid}"></div>
                    <div class="db-dot-ind" id="dbd1-${uid}"></div>
                </div>
            </div>`;
        }).join('') + '</div>';

        // ── DESKTOP ──
        let totalAmt = 0;
        const desktopRows = slice.map((p, i) => {
            totalAmt += parseFloat(p.amount);
            const dt = new Date(p.payment_date + 'T00:00:00').toLocaleDateString('es-DO', { day:'2-digit', month:'short', year:'numeric' });
            return `<tr id="payment-row-${p.id}">
                <td style="color:var(--cf-faint);font-size:11px">${start+i+1}</td>
                <td style="white-space:nowrap;color:var(--cf-faint);font-size:12px">${dt}</td>
                <td>${dbEsc(p.account_name || '—')}</td>
                <td style="font-weight:600;color:#1D9E75">${dbEsc(p.symbol||'RD$')} ${fmt(p.amount)}</td>
                <td><button class="db-tbl-revert" onclick="DebtModule.confirmRevertPayment(${p.id}, ${p.amount})">↩ Revertir</button></td>
            </tr>`;
        }).join('');

        const desktopHtml = `<div class="db-hist-table-wrap">
            <table class="db-hist-table">
                <thead><tr>
                    <th>#</th><th>Fecha</th><th>Cuenta</th><th>Monto</th><th></th>
                </tr></thead>
                <tbody>${desktopRows}</tbody>
                <tfoot><tr>
                    <td colspan="3">Total (${total} pago${total!==1?'s':''})</td>
                    <td style="color:#1D9E75">RD$ ${fmt(totalAmt)}</td>
                    <td></td>
                </tr></tfoot>
            </table>
        </div>`;

        container.innerHTML = mobileHtml + desktopHtml;

        // Dots scroll móvil
        slice.forEach((_, idx) => {
            const uid = `dbh${_histPage}_${idx}`;
            const sc  = document.getElementById(uid);
            if (!sc) return;
            sc.addEventListener('scroll', () => {
                const at = sc.scrollLeft > sc.scrollWidth * 0.3;
                document.getElementById('dbd0-' + uid)?.classList.toggle('active', !at);
                document.getElementById('dbd1-' + uid)?.classList.toggle('active', at);
            });
        });

        footerEl.textContent = `${start+1}–${end} de ${total} pagos`;

        // Paginación
        let pagEl = document.getElementById('db-hist-pag');
        if (!pagEl) {
            pagEl = document.createElement('div');
            pagEl.id = 'db-hist-pag';
            container.insertAdjacentElement('afterend', pagEl);
        }
        if (totalPages <= 1) { pagEl.innerHTML = ''; return; }
        let ph = '<div class="db-pagination">';
        ph += `<a class="db-pag-btn ${_histPage<=1?'disabled':''}" href="#" onclick="DebtModule._changePage(1);return false;">«</a>`;
        ph += `<a class="db-pag-btn ${_histPage<=1?'disabled':''}" href="#" onclick="DebtModule._changePage(${_histPage-1});return false;">‹</a>`;
        const s=Math.max(1,_histPage-2), e=Math.min(totalPages,_histPage+2);
        if(s>1) ph+=`<span class="db-pag-btn disabled">…</span>`;
        for(let i=s;i<=e;i++) ph+=`<a class="db-pag-btn ${i===_histPage?'active':''}" href="#" onclick="DebtModule._changePage(${i});return false;">${i}</a>`;
        if(e<totalPages) ph+=`<span class="db-pag-btn disabled">…</span>`;
        ph += `<a class="db-pag-btn ${_histPage>=totalPages?'disabled':''}" href="#" onclick="DebtModule._changePage(${_histPage+1});return false;">›</a>`;
        ph += `<a class="db-pag-btn ${_histPage>=totalPages?'disabled':''}" href="#" onclick="DebtModule._changePage(${totalPages});return false;">»</a>`;
        ph += '</div>';
        pagEl.innerHTML = ph;
    }

    function _changePage(p) {
        const total = Math.ceil(_histPayments.length / HIST_PAGE);
        if (p < 1 || p > total) return;
        _histPage = p;
        renderHistPage();
    }

    function applyHistoryFilter() {
        if (!_historyDebtId) return;
        loadHistory(_historyDebtId,
            document.getElementById('history-date-from').value,
            document.getElementById('history-date-to').value);
    }

    function clearHistoryFilter() {
        document.getElementById('history-date-from').value = '';
        document.getElementById('history-date-to').value   = '';
        if (_historyDebtId) loadHistory(_historyDebtId);
    }

    // ─── Revertir pago ────────────────────────────

    function confirmRevertPayment(paymentId, amount) {
        Swal.fire({
            title: '¿Revertir pago?',
            html: `Se eliminará el pago de <strong>RD$ ${fmt(amount)}</strong> y el dinero volverá a la cuenta de origen.`,
            icon: 'warning', showCancelButton: true,
            confirmButtonColor: '#dc2626', cancelButtonColor: '#6b7280',
            confirmButtonText: 'Sí, revertir', cancelButtonText: 'Cancelar',
        }).then(async result => {
            if (!result.isConfirmed) return;
            try {
                const data = await request('delete_payment', { payment_id: paymentId });
                showSuccess(data.message);

                // Quitar fila de móvil y desktop
                document.getElementById(`payment-row-${paymentId}`)?.remove();
                _histPayments = _histPayments.filter(p => p.id != paymentId);

                // Actualizar resumen
                if (_histPayments.length) {
                    let total = 0;
                    _histPayments.forEach(p => { total += parseFloat(p.amount); });
                    document.getElementById('hist-total-paid').textContent = 'RD$ ' + fmt(total);
                    document.getElementById('hist-count').textContent = _histPayments.length + ' pago' + (_histPayments.length!==1?'s':'');
                    document.getElementById('hist-avg').textContent   = 'RD$ ' + fmt(total/_histPayments.length);
                } else {
                    document.getElementById('history-summary-bar').style.display = 'none';
                }

                // Re-renderizar con datos actualizados
                renderHistPage();

                // Actualizar tarjeta de deuda en fondo
                const debt = _debts.find(d => d.id == data.debt_id);
                if (debt) {
                    debt.paid_amount = parseFloat(data.new_paid);
                    debt.pending     = parseFloat(debt.total_amount) - parseFloat(data.new_paid);
                    if (debt.status === 'paid' && data.new_paid < debt.total_amount) debt.status = 'pending';
                    const el = document.getElementById(`debt-card-${data.debt_id}`);
                    if (el) el.outerHTML = renderDebtCard(debt);
                }
            } catch (err) {
                showError(err.message, err.fullMessage);
            }
        });
    }

    // ─── Editar deuda ─────────────────────────────

    async function editDebt(id) {
        const d = _debts.find(x => x.id == id);
        if (!d) return;
        const r = await Swal.fire({
            title: 'Editar deuda',
            html: `<div style="text-align:left;font-size:13px">
                <label>Acreedor</label><input id="ed-cred" class="swal2-input" style="margin:4px 0 10px;width:100%" value="${dbEsc(d.creditor)}">
                <label>Monto total (RD$) — pagado: ${fmt(d.paid_amount)}</label><input id="ed-total" type="number" step="0.01" class="swal2-input" style="margin:4px 0 10px;width:100%" value="${d.total_amount}">
                <label>Interés anual (%)</label><input id="ed-int" type="number" step="0.01" class="swal2-input" style="margin:4px 0 10px;width:100%" value="${d.interest_rate}">
                <label>Vencimiento</label><input id="ed-due" type="date" class="swal2-input" style="margin:4px 0;width:100%" value="${d.due_date || ''}"></div>`,
            showCancelButton: true, confirmButtonText: 'Guardar', cancelButtonText: 'Cancelar',
            preConfirm: () => ({
                creditor: document.getElementById('ed-cred').value.trim(), total_amount: document.getElementById('ed-total').value,
                interest_rate: document.getElementById('ed-int').value || 0, due_date: document.getElementById('ed-due').value,
            }),
        });
        if (!r.isConfirmed) return;
        try {
            const data = await request('edit_debt', { debt_id: id, ...r.value });
            showSuccess(data.message);
            await loadDebts();
        } catch (err) { showError(err.message, err.fullMessage); }
    }

    // ─── Intereses y cargos ───────────────────────

    async function charges(id) {
        const d = _debts.find(x => x.id == id);
        if (!d) return;
        let list = [];
        try { list = (await request('get_charges', { debt_id: id })).charges; } catch (err) { showError(err.message, err.fullMessage); return; }
        const monthly = (parseFloat(d.pending) * parseFloat(d.interest_rate) / 100 / 12);
        const hint = monthly > 0 ? `<div style="font-size:12px;color:var(--cf-muted);margin-bottom:8px">Interés mensual aproximado según tu tasa: <b>RD$ ${fmt(monthly)}</b></div>` : '';
        const rows = list.length ? list.map(c => `<div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid var(--cf-surface-3);font-size:13px">
                <span>${dbEsc(c.charge_date)} · ${dbEsc(c.note || 'Cargo')}</span>
                <span><b>RD$ ${fmt(c.amount)}</b> <button class="db-action-btn del" data-cid="${c.id}" style="margin-left:6px">✕</button></span></div>`).join('')
            : '<div style="font-size:13px;color:var(--cf-faint);padding:6px 0">Sin cargos registrados.</div>';
        const r = await Swal.fire({
            title: 'Intereses y cargos',
            html: `<div style="text-align:left">${hint}<div id="chg-list" style="max-height:160px;overflow:auto;margin-bottom:12px">${rows}</div>
                <label style="font-size:13px">Nuevo cargo (RD$)</label><input id="chg-amt" type="number" step="0.01" class="swal2-input" style="margin:4px 0 8px;width:100%" value="${monthly > 0 ? monthly.toFixed(2) : ''}">
                <input id="chg-note" class="swal2-input" style="margin:0 0 8px;width:100%" placeholder="Nota (Ej: interés de enero)">
                <input id="chg-date" type="date" class="swal2-input" style="margin:0;width:100%" value="${new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0,10)}"></div>`,
            showCancelButton: true, confirmButtonText: 'Sumar a la deuda', cancelButtonText: 'Cerrar',
            didOpen: () => document.querySelectorAll('#chg-list [data-cid]').forEach(b => b.addEventListener('click', async () => {
                try { const x = await request('delete_charge', { charge_id: b.dataset.cid }); Swal.close(); showSuccess(x.message); await loadDebts(); }
                catch (err) { showError(err.message, err.fullMessage); }
            })),
            preConfirm: () => ({ amount: document.getElementById('chg-amt').value, note: document.getElementById('chg-note').value, charge_date: document.getElementById('chg-date').value }),
        });
        if (!r.isConfirmed) return;
        if (!(parseFloat(r.value.amount) > 0)) { showError('Indica el monto del cargo.'); return; }
        try {
            const data = await request('add_charge', { debt_id: id, ...r.value });
            showSuccess(data.message);
            await loadDebts();
        } catch (err) { showError(err.message, err.fullMessage); }
    }

    // ─── Init ─────────────────────────────────────

    document.getElementById('debt-due-date').value =
        new Date(Date.now() + 30 * 864e5).toISOString().split('T')[0];

    loadDebts();

    return { editDebt, charges, addDebt, showPayModal, confirmDelete, loadDebts, showHistory,
             applyHistoryFilter, clearHistoryFilter, confirmRevertPayment, _changePage };
})();

console.log('[DebtModule] Módulo cargado.');

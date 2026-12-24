// assets/js/modules/accounts.js — extraído de modules/accounts.php (sin cambios de lógica).
const ACCOUNTS_AJAX_URL = 'ajax/accounts.php';

const ACC_TYPE_NAMES = { cash: 'Efectivo', bank: 'Banco', wallet: 'Wallet' };

// ─── Helpers ──────────────────────────────────

function accShowError(msg, full) {
    console.error('[Accounts]', full ?? msg);
    Swal.fire({ toast: true, position: 'top-start', icon: 'error', title: msg,
        showConfirmButton: false, timer: 4000, timerProgressBar: true });
}
function accShowSuccess(msg) {
    Swal.fire({ toast: true, position: 'top-start', icon: 'success', title: msg,
        showConfirmButton: false, timer: 3000, timerProgressBar: true });
}
function accEsc(str) {
    return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}
function accFmt(n, sym) {
    return (sym ? accEsc(sym) + ' ' : '') +
        parseFloat(n).toLocaleString('es-DO', { minimumFractionDigits: 2 });
}

// ─── Renderizar tarjeta ────────────────────────

function renderAccountCard(acc) {
    const typeName = ACC_TYPE_NAMES[acc.type] || acc.type;
    const balance  = parseFloat(acc.balance).toLocaleString('es-DO', { minimumFractionDigits: 2 });
    const dataAcc  = accEsc(JSON.stringify(acc).replace(/'/g, "&#39;"));

    return `
    <div class="acc-card" id="account-card-${acc.id}">
        <div class="acc-card-top">
            <div class="acc-card-name" title="${accEsc(acc.name)}">${accEsc(acc.name)}</div>
            <div class="acc-card-actions">
                <button class="acc-action-btn btn-statement-account"
                        data-id="${acc.id}" data-name="${accEsc(acc.name)}" title="Estado de Cuenta"
                        style="font-size:13px">
                    <i class="fa-regular fa-file"></i>
                </button>
                <button class="acc-action-btn btn-edit-account"
                        data-account='${dataAcc}' title="Editar">
                    <i class="fa-regular fa-pen-to-square"></i>
                </button>
                <button class="acc-action-btn del btn-delete-account"
                        data-id="${acc.id}" data-name="${accEsc(acc.name)}" title="Eliminar">
                    <i class="fa-solid fa-x"></i>
                </button>
            </div>
        </div>
        <div class="acc-card-badges">
            <span class="acc-pill pill-type">${typeName}</span>
            <span class="acc-pill pill-currency">${accEsc(acc.currency_code)}</span>
        </div>
        <div class="acc-card-balance">${accEsc(acc.symbol)} ${balance}</div>
        <div class="acc-card-balance-label">Saldo actual</div>
    </div>`;
}

function renderEmptyState() {
    return `<div class="acc-empty" id="accounts-empty">
        <div class="acc-empty-icon">🏦</div>
        <p>No tienes cuentas registradas aún</p>
        <button class="btn-new-acc" data-bs-toggle="modal" data-bs-target="#createAccountModal">
            <span>+</span> Crear primera cuenta
        </button>
    </div>`;
}

// ─── Cargar cuentas ────────────────────────────

function loadAccounts() {
    fetch(ACCOUNTS_AJAX_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=get_accounts',
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) {
            accShowError(data.message, data.full_message);
            document.getElementById('accounts-list').innerHTML = renderEmptyState();
            return;
        }
        const totalDop = parseFloat(data.total_dop).toLocaleString('es-DO', { minimumFractionDigits: 2 });
        const totalUsd = parseFloat(data.total_usd || 0);
        document.getElementById('balance-total-value').textContent = 'RD$ ' + totalDop + (totalUsd ? '  ·  US$ ' + totalUsd.toLocaleString('en-US', { minimumFractionDigits: 2 }) : '');

        const list = document.getElementById('accounts-list');
        if (!data.accounts.length) {
            list.innerHTML = renderEmptyState();
        } else {
            list.innerHTML = '<div class="acc-grid">' + data.accounts.map(renderAccountCard).join('') + '</div>';
            attachCardEvents();
        }
    })
    .catch(err => {
        accShowError('No se pudieron cargar las cuentas.', err.message);
        document.getElementById('accounts-list').innerHTML = renderEmptyState();
    });
}

// ─── Eventos de tarjetas ──────────────────────

function attachCardEvents() {
    document.querySelectorAll('.btn-edit-account').forEach(btn => {
        btn.addEventListener('click', e => {
            e.stopPropagation();
            openEditModal(JSON.parse(btn.dataset.account));
        });
    });
    document.querySelectorAll('.btn-delete-account').forEach(btn => {
        btn.addEventListener('click', e => {
            e.stopPropagation();
            deleteAccount(btn.dataset.id, btn.dataset.name);
        });
    });
    document.querySelectorAll('.btn-statement-account').forEach(btn => {
    btn.addEventListener('click', e => {
        e.stopPropagation();
        openStatementModal(btn.dataset.id, btn.dataset.name);
    });
});
}

// ─── Historial ────────────────────────────────

let _accTxAll   = [];
let _accPage    = 1;
let _accSymbol  = '';
const ACC_PAGE  = 10;

function loadAccountTx(id) {
    const container = document.getElementById('acc-history-container');
    container.innerHTML = '<div class="acc-loading"><div class="spinner-border spinner-border-sm text-secondary" role="status"></div><span>Cargando…</span></div>';
    document.getElementById('acc-history-summary').style.display = 'none';

    fetch(ACCOUNTS_AJAX_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({
            action:     'get_account_transactions',
            account_id: id,
            date_from:  document.getElementById('acc-filter-date-from').value,
            date_to:    document.getElementById('acc-filter-date-to').value,
            type:       document.getElementById('acc-filter-type').value,
        }),
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) { accShowError(data.message, data.full_message); return; }

        _accTxAll  = data.transactions || [];
        _accSymbol = data.currency_symbol || '';
        _accPage   = 1;

        // Resumen
        let inc = 0, exp = 0;
        _accTxAll.forEach(t => {
            const a = parseFloat(t.amount) || 0;
            if (t.type === 'income')  inc += a;
            if (t.type === 'expense') exp += a;
        });
        if (_accTxAll.length) {
            const net   = inc - exp;
            const s     = _accSymbol;
            const fmt2  = v => v.toLocaleString('es-DO', { minimumFractionDigits: 2 });
            document.getElementById('acc-summary-income').textContent  = s + ' ' + fmt2(inc);
            document.getElementById('acc-summary-expense').textContent = s + ' ' + fmt2(exp);
            const netEl = document.getElementById('acc-summary-net');
            netEl.textContent = s + ' ' + fmt2(Math.abs(net));
            netEl.style.color = net >= 0 ? '#1D9E75' : '#D85A30';
            const sumBar = document.getElementById('acc-history-summary');
            sumBar.style.display = 'grid';
            sumBar.style.gridTemplateColumns = '1fr 1fr 1fr';
            sumBar.style.gap = '10px';
            sumBar.style.marginBottom = '18px';
        }

        // Hint móvil
        const hint = document.getElementById('accSwipeHint');
        if (hint) hint.style.display = window.innerWidth < 768 && _accTxAll.length ? 'block' : 'none';

        renderAccPage();
    })
    .catch(err => {
        accShowError('Error de conexión.', err.message);
        document.getElementById('acc-history-container').innerHTML =
            '<div class="acc-empty"><p style="color:#D85A30">Error al cargar transacciones.</p></div>';
    });
}

function renderAccPage() {
    const container = document.getElementById('acc-history-container');
    const countEl   = document.getElementById('acc-history-count');
    const paginEl   = document.getElementById('acc-pagination');

    if (!_accTxAll.length) {
        container.innerHTML = `<div class="acc-empty">
            <div class="acc-empty-icon" style="font-size:28px;opacity:.3">📭</div>
            <p>No hay transacciones que coincidan</p></div>`;
        countEl.textContent  = '';
        paginEl.innerHTML    = '';
        return;
    }

    const total      = _accTxAll.length;
    const totalPages = Math.ceil(total / ACC_PAGE);
    const start      = (_accPage - 1) * ACC_PAGE;
    const end        = Math.min(start + ACC_PAGE, total);
    const slice      = _accTxAll.slice(start, end);

    const dotCls = { income: 'hdot-inc', expense: 'hdot-exp', transfer: 'hdot-trf' };
    const amtCls = { income: 'hamt-inc', expense: 'hamt-exp', transfer: 'hamt-trf' };
    const icons  = { income: '↓', expense: '↑', transfer: '⇄' };
    const signs  = { income: '+', expense: '−', transfer: '' };

    // ── MÓVIL ──
    const mobileHtml = '<div class="acc-hist-list">' + slice.map(t => {
        const d   = dotCls[t.type] || 'hdot-trf';
        const a   = amtCls[t.type] || 'hamt-trf';
        const ico = icons[t.type]  || '⇄';
        const sgn = signs[t.type]  || '';
        const sym = accEsc(t.currency_symbol || _accSymbol);
        const amt = parseFloat(t.amount).toLocaleString('es-DO', { minimumFractionDigits: 2 });
        const dt  = t.date ? new Date(t.date + 'T00:00:00').toLocaleDateString('es-DO', { day:'2-digit', month:'2-digit', year:'numeric' }) : '—';
        return `
        <div class="acc-hist-item">
            <div class="acc-hist-scroll" id="ahs${t.id}">
                <div class="acc-hist-panel">
                    <div class="acc-hist-dot ${d}">${ico}</div>
                    <div class="acc-hist-main">
                        <div class="acc-hist-cat">${accEsc(t.category_name || 'Sin categoría')}</div>
                        <div class="acc-hist-date">${dt}</div>
                    </div>
                    <div class="acc-hist-amt">
                        <div class="acc-hist-amt-main ${a}">${sgn} ${sym} ${amt}</div>
                    </div>
                </div>
                <div class="acc-hist-panel-extra">
                    <div class="acc-hist-extra-col">
                        <div class="acc-ex-label">Descripción</div>
                        <div class="acc-ex-val">${accEsc(t.description || '—')}</div>
                    </div>
                    <div class="acc-ex-divider"></div>
                    <div class="acc-hist-extra-col">
                        <div class="acc-ex-label">Tipo</div>
                        <div class="acc-ex-val">${t.type === 'income' ? 'Ingreso' : t.type === 'expense' ? 'Gasto' : 'Transferencia'}</div>
                    </div>
                </div>
            </div>
            <div class="acc-hist-dots">
                <div class="acc-dot-ind active" id="ahd0-${t.id}"></div>
                <div class="acc-dot-ind" id="ahd1-${t.id}"></div>
            </div>
        </div>`;
    }).join('') + '</div>';

    // ── DESKTOP ──
    const desktopRows = slice.map(t => {
        const bCls = t.type === 'income' ? 'abadge-inc' : t.type === 'expense' ? 'abadge-exp' : 'abadge-trf';
        const aCls = amtCls[t.type] || 'hamt-trf';
        const sgn  = signs[t.type] || '';
        const sym  = accEsc(t.currency_symbol || _accSymbol);
        const amt  = parseFloat(t.amount).toLocaleString('es-DO', { minimumFractionDigits: 2 });
        const lbl  = t.type === 'income' ? 'Ingreso' : t.type === 'expense' ? 'Gasto' : 'Transferencia';
        const dt   = t.date ? new Date(t.date + 'T00:00:00').toLocaleDateString('es-DO', { day:'2-digit', month:'short', year:'numeric' }) : '—';
        return `<tr>
            <td style="white-space:nowrap;color:var(--cf-faint);font-size:12px">${dt}</td>
            <td>${accEsc(t.description || '—')}</td>
            <td>${accEsc(t.category_name || '—')}</td>
            <td><span class="acc-badge ${bCls}">${lbl}</span></td>
            <td style="text-align:right" class="${aCls}">${sgn} ${sym} ${amt}</td>
        </tr>`;
    }).join('');

    const desktopHtml = `<div class="acc-hist-table-wrap">
        <table class="acc-hist-table">
            <thead><tr>
                <th>Fecha</th><th>Descripción</th><th>Categoría</th><th>Tipo</th>
                <th style="text-align:right">Monto</th>
            </tr></thead>
            <tbody>${desktopRows}</tbody>
        </table>
    </div>`;

    container.innerHTML = mobileHtml + desktopHtml;

    // Dots scroll móvil
    slice.forEach(t => {
        const sc = document.getElementById('ahs' + t.id);
        if (!sc) return;
        sc.addEventListener('scroll', () => {
            const at = sc.scrollLeft > sc.scrollWidth * 0.3;
            document.getElementById('ahd0-' + t.id)?.classList.toggle('active', !at);
            document.getElementById('ahd1-' + t.id)?.classList.toggle('active', at);
        });
    });

    // Contador
    countEl.textContent = `${start + 1}–${end} de ${total} transacciones`;

    // Paginación
    if (totalPages <= 1) { paginEl.innerHTML = ''; return; }
    let ph = '<div class="acc-pagination">';
    ph += `<a class="acc-pag-btn ${_accPage<=1?'disabled':''}" href="#" onclick="changeAccPage(1);return false;">«</a>`;
    ph += `<a class="acc-pag-btn ${_accPage<=1?'disabled':''}" href="#" onclick="changeAccPage(${_accPage-1});return false;">‹</a>`;
    const s2 = Math.max(1, _accPage-2), e2 = Math.min(totalPages, _accPage+2);
    if (s2>1) ph += `<span class="acc-pag-btn disabled">…</span>`;
    for (let i=s2; i<=e2; i++)
        ph += `<a class="acc-pag-btn ${i===_accPage?'active':''}" href="#" onclick="changeAccPage(${i});return false;">${i}</a>`;
    if (e2<totalPages) ph += `<span class="acc-pag-btn disabled">…</span>`;
    ph += `<a class="acc-pag-btn ${_accPage>=totalPages?'disabled':''}" href="#" onclick="changeAccPage(${_accPage+1});return false;">›</a>`;
    ph += `<a class="acc-pag-btn ${_accPage>=totalPages?'disabled':''}" href="#" onclick="changeAccPage(${totalPages});return false;">»</a>`;
    ph += '</div>';
    paginEl.innerHTML = ph;
}

function changeAccPage(p) {
    const total = Math.ceil(_accTxAll.length / ACC_PAGE);
    if (p < 1 || p > total) return;
    _accPage = p;
    renderAccPage();
    document.getElementById('acc-history-container').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

document.getElementById('btn-acc-apply-filters').addEventListener('click', () => {
    const id = document.getElementById('acc-history-id').value;
    if (id) loadAccountTx(id);
});

// ─── Editar cuenta ────────────────────────────

function openEditModal(acc) {
    document.getElementById('edit-account-id').value   = acc.id;
    document.getElementById('edit-acc-name').value     = acc.name;
    document.getElementById('edit-acc-type').value     = acc.type;
    document.getElementById('edit-acc-currency').value = acc.currency_code;
    new bootstrap.Modal(document.getElementById('editAccountModal')).show();
}

document.getElementById('btn-update-account').addEventListener('click', function () {
    const id       = document.getElementById('edit-account-id').value;
    const name     = document.getElementById('edit-acc-name').value.trim();
    const type     = document.getElementById('edit-acc-type').value;
    const currency = document.getElementById('edit-acc-currency').value;
    if (!name) { accShowError('El nombre es obligatorio.'); return; }

    const txt = document.getElementById('btn-update-text');
    const spn = document.getElementById('btn-update-spinner');
    txt.textContent = 'Guardando…'; spn.classList.remove('d-none'); this.disabled = true;

    fetch(ACCOUNTS_AJAX_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action:'update_account', account_id:id, name, type, currency_code:currency }),
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) { accShowError(data.message, data.full_message); return; }
        accShowSuccess(data.message);
        bootstrap.Modal.getInstance(document.getElementById('editAccountModal')).hide();
        loadAccounts();
    })
    .catch(err => accShowError('No se pudo actualizar la cuenta.', err.message))
    .finally(() => {
        txt.textContent = 'Guardar Cambios'; spn.classList.add('d-none');
        document.getElementById('btn-update-account').disabled = false;
    });
});

// ─── Eliminar cuenta ──────────────────────────

function deleteAccount(id, name) {
    Swal.fire({
        title: '¿Eliminar cuenta?',
        html: `¿Seguro que deseas eliminar <strong>${accEsc(name)}</strong>?<br>Esta acción no se puede deshacer.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#6b7280',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
    }).then(result => {
        if (!result.isConfirmed) return;
        fetch(ACCOUNTS_AJAX_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action:'delete_account', account_id:id }),
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) { accShowError(data.message, data.full_message); return; }
            accShowSuccess(data.message);
            loadAccounts();
        })
        .catch(err => accShowError('Error al eliminar la cuenta.', err.message));
    });
}

// ─── Crear cuenta ─────────────────────────────

document.getElementById('btn-create-account').addEventListener('click', function () {
    const name     = document.getElementById('acc-name').value.trim();
    const type     = document.getElementById('acc-type').value;
    const currency = document.getElementById('acc-currency').value;
    const balance  = document.getElementById('acc-balance').value || '0';
    if (!name) { accShowError('El nombre de la cuenta es obligatorio.'); return; }

    const txt = document.getElementById('btn-create-text');
    const spn = document.getElementById('btn-create-spinner');
    txt.textContent = 'Creando…'; spn.classList.remove('d-none'); this.disabled = true;

    fetch(ACCOUNTS_AJAX_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action:'create_account', name, type, currency_code:currency, initial_balance:balance }),
    })
    .then(r => r.json())
    .then(data => {
        if (!data.success) { accShowError(data.message, data.full_message); return; }
        accShowSuccess(data.message);
        bootstrap.Modal.getInstance(document.getElementById('createAccountModal')).hide();
        document.getElementById('acc-name').value    = '';
        document.getElementById('acc-balance').value = '0';
        loadAccounts();
    })
    .catch(err => accShowError('No se pudo crear la cuenta.', err.message))
    .finally(() => {
        txt.textContent = 'Crear Cuenta'; spn.classList.add('d-none');
        document.getElementById('btn-create-account').disabled = false;
    });
});

// ─── Estado de Cuenta ────────────────────────────────────────

const STMT_MONTHS = [
    'Enero','Febrero','Marzo','Abril','Mayo','Junio',
    'Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'
];

let _stmtRowCount = 0;

function buildMonthOptions(selectedMonth) {
    return STMT_MONTHS.map((m, i) => {
        const val = i + 1;
        const sel = val === selectedMonth ? ' selected' : '';
        return `<option value="${val}"${sel}>${m}</option>`;
    }).join('');
}

function buildYearOptions(selectedYear) {
    const currentYear = new Date().getFullYear();
    let opts = '';
    for (let y = currentYear; y >= currentYear - 5; y--) {
        const sel = y === selectedYear ? ' selected' : '';
        opts += `<option value="${y}"${sel}>${y}</option>`;
    }
    return opts;
}

function addStatementPeriodRow(month, year) {
    _stmtRowCount++;
    const id      = _stmtRowCount;
    const now     = new Date();
    const selMonth = month ?? (now.getMonth() + 1);
    const selYear  = year  ?? now.getFullYear();

    const row = document.createElement('div');
    row.className = 'stmt-period-row';
    row.dataset.rowId = id;

    row.innerHTML = `
        <div>
            <label class="acc-form-label">Mes</label>
            <select class="acc-form-control stmt-month-sel" id="stmt-month-${id}">
                ${buildMonthOptions(selMonth)}
            </select>
        </div>
        <div>
            <label class="acc-form-label">Año</label>
            <select class="acc-form-control stmt-year-sel" id="stmt-year-${id}">
                ${buildYearOptions(selYear)}
            </select>
        </div>
        <button class="stmt-remove-btn" onclick="removeStatementRow(${id})" title="Quitar">✕</button>
    `;

    document.getElementById('stmt-periods-list').appendChild(row);
    updateRemoveButtons();
}

function removeStatementRow(id) {
    const row = document.querySelector(`.stmt-period-row[data-row-id="${id}"]`);
    if (row) {
        row.style.transition = 'opacity .15s, transform .15s';
        row.style.opacity = '0';
        row.style.transform = 'translateY(-4px)';
        setTimeout(() => { row.remove(); updateRemoveButtons(); }, 150);
    }
}

function updateRemoveButtons() {
    const rows = document.querySelectorAll('.stmt-period-row');
    rows.forEach(r => {
        const btn = r.querySelector('.stmt-remove-btn');
        if (btn) btn.style.visibility = rows.length > 1 ? 'visible' : 'hidden';
    });
}

function openStatementModal(accountId, accountName) {
    document.getElementById('stmt-account-id').value         = accountId;
    document.getElementById('stmt-account-label').textContent = accountName;
    document.getElementById('stmt-periods-list').innerHTML   = '';
    _stmtRowCount = 0;

    // Fila inicial con mes/año actual
    addStatementPeriodRow();

    new bootstrap.Modal(document.getElementById('statementModal')).show();
}

// Botón para agregar más períodos
document.getElementById('btn-stmt-add-period').addEventListener('click', () => {
    addStatementPeriodRow();
});

// Botón generar
document.getElementById('btn-stmt-generate').addEventListener('click', function () {
    const accountId = document.getElementById('stmt-account-id').value;
    if (!accountId) return;

    const rows = document.querySelectorAll('.stmt-period-row');
    if (!rows.length) {
        accShowError('Agrega al menos un período.');
        return;
    }

    // Recopilar períodos seleccionados
    const periods = [];
    const seen    = new Set();
    let hasDupe   = false;

    rows.forEach(row => {
        const rowId = row.dataset.rowId;
        const month = document.getElementById(`stmt-month-${rowId}`).value;
        const year  = document.getElementById(`stmt-year-${rowId}`).value;
        const key   = `${month}-${year}`;
        if (seen.has(key)) { hasDupe = true; return; }
        seen.add(key);
        periods.push({ month, year });
    });

    if (hasDupe) {
        accShowError('Hay períodos duplicados. Por favor verifica la selección.');
        return;
    }

    // Feedback visual
    const btn = this;
    const txt = document.getElementById('stmt-gen-text');
    const spn = document.getElementById('stmt-gen-spinner');
    btn.disabled = true;
    txt.textContent = 'Abriendo…';
    spn.classList.remove('d-none');

    // Abrir un tab por cada período (con pequeño delay entre cada uno
    // para evitar que el bloqueador de popups los detenga)
    periods.forEach((p, idx) => {
        setTimeout(() => {
            const url = `ajax/generate_statement.php?account_id=${encodeURIComponent(accountId)}`
                      + `&month=${encodeURIComponent(p.month)}`
                      + `&year=${encodeURIComponent(p.year)}`;
            window.open(url, '_blank');

            // Restaurar botón al terminar el último
            if (idx === periods.length - 1) {
                setTimeout(() => {
                    btn.disabled = false;
                    txt.textContent = 'Generar PDF(s)';
                    spn.classList.add('d-none');
                }, 400);
            }
        }, idx * 350);   // 350ms entre tabs para no disparar bloqueador
    });
});

// ─── Init ─────────────────────────────────────
loadAccounts();

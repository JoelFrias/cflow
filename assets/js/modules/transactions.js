// assets/js/modules/transactions.js — extraído de modules/transactions.php (sin cambios de lógica).
const TransactionModule = (() => {

    const AJAX_URL     = 'ajax/transactions.php';
    const CAT_AJAX_URL = 'ajax/create_category.php';

    let _state = {
        page: 1, limit: 10,
        filter_account: '', filter_category: '', filter_type: '',
        filter_min_amount: '', filter_max_amount: '',
        filter_date_from: '', filter_date_to: '', filter_search: '',
    };

    let _accounts    = [];
    let _incomeCats  = [];
    let _expenseCats = [];
    let _transactions = [];

    // ─── Utilidades ───────────────────────────────

    function showError(msg, full) {
        console.error('[TransactionModule]', full ?? msg);
        Swal.fire({ title: 'Error', text: msg, icon: 'error',
            toast: true, position: 'top-start',
            showConfirmButton: false, timer: 5000, timerProgressBar: true });
    }

    function showSuccess(msg) {
        Swal.fire({ title: '¡Listo!', text: msg, icon: 'success',
            toast: true, position: 'top-start',
            showConfirmButton: false, timer: 3500, timerProgressBar: true });
    }

    async function request(action, data = {}, method = 'POST') {
        const isGet = method === 'GET';
        const params = new URLSearchParams({ action, ...data });
        const url = isGet ? `${AJAX_URL}?${params}` : AJAX_URL;
        const res = await fetch(url, isGet ? {} : {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params,
        });
        const raw = await res.text();
        let json;
        try { json = JSON.parse(raw); }
        catch (e) {
            console.error('[TransactionModule] Respuesta no-JSON:\n', raw);
            throw Object.assign(new Error('Respuesta inválida del servidor. Revisa la consola.'), { fullMessage: raw });
        }
        if (!json.success) {
            console.error('[TransactionModule ERROR]', json.full_message ?? json.message);
            throw Object.assign(new Error(json.message ?? 'Error desconocido.'), { fullMessage: json.full_message ?? json.message });
        }
        return json;
    }

    function fmt(n) {
        return parseFloat(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function esc(str) {
        return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    // ─── Restricciones de eliminación ─────────────

    function isOlderThan3Days(dateStr) {
        const txDate = new Date(dateStr + 'T00:00:00');
        const today  = new Date();
        today.setHours(0, 0, 0, 0);
        return (today - txDate) / 86400000 > 3;
    }

    function isEditableByAge(t) {
        if (isCardAccount(t.account_type)) return false;
        if (t.created_at) {
            const ts = new Date(t.created_at.replace(' ', 'T'));
            return (Date.now() - ts.getTime()) <= 86400000;
        }
        // Fallback (sin columna created_at): solo permite el día actual
        const today = new Date().toISOString().split('T')[0];
        return t.date === today;
    }

    function isCardAccount(accountType) {
        return accountType === 'debit_card' || accountType === 'credit_card';
    }

    function showCardInfo() {
        Swal.fire({
            title: 'Transacción de tarjeta',
            text: 'Para eliminar transacciones de tarjetas debe hacerlo desde el módulo de tarjetas.',
            icon: 'info',
            confirmButtonColor: '#374151',
            confirmButtonText: 'Entendido',
        });
    }

    function getActionBtn(t, mode) {
        const isDesktop = mode === 'desktop';

        // ── Tarjeta: solo botón info ──
        if (isCardAccount(t.account_type)) {
            const btn = isDesktop
                ? `<button class="btn-card-info-table" onclick="TransactionModule.showCardInfo()" title="Gestionar desde módulo de tarjetas">?</button>`
                : `<button class="btn-card-info-row"   onclick="TransactionModule.showCardInfo()" title="Transacción de tarjeta">?</button>`;
            return `<div class="tx-btn-group">${btn}</div>`;
        }

        // ── Movimientos de sistema (saldo inicial, pago de deuda/tarjeta, abono a meta): se gestionan desde su módulo ──
        if (t.kind && t.kind !== 'normal') {
            const why = { opening_balance: 'Saldo inicial: ajusta la cuenta con una transacción de ajuste', debt_payment: 'Pago de deuda: se gestiona en Deudas',
                          card_payment: 'Pago de tarjeta: se gestiona en Tarjetas', goal_contribution: 'Abono a meta: se gestiona en Metas' }[t.kind] || 'Movimiento de sistema';
            const lock = `<svg width="13" height="13" viewBox="0 0 16 16" fill="currentColor"><path d="M11 7V5a3 3 0 0 0-6 0v2H3v8h10V7h-2zm-4-2a1 1 0 0 1 2 0v2H7V5z"/></svg>`;
            return `<div class="tx-btn-group"><button class="${isDesktop ? 'btn-locked-table' : 'btn-locked-row'}" title="${why}" disabled>${lock}</button></div>`;
        }

        // ── Botón editar (solo si < 24 h) ──
        const pencilIcon = `<svg width="${isDesktop ? 12 : 13}" height="${isDesktop ? 12 : 13}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>`;
        const editBtn = isEditableByAge(t)
            ? (isDesktop
                ? `<button class="btn-edit-table" onclick="TransactionModule.openEditModal(${t.id})" title="Editar transacción">${pencilIcon}</button>`
                : `<button class="btn-edit-row"   onclick="TransactionModule.openEditModal(${t.id})" title="Editar">${pencilIcon}</button>`)
            : '';

        // ── Botón eliminar (con límite de 3 días) ──
        const lockIcon = `<svg width="${isDesktop ? 12 : 13}" height="${isDesktop ? 12 : 13}" viewBox="0 0 16 16" fill="currentColor"><path d="M11 7V5a3 3 0 0 0-6 0v2H3v8h10V7h-2zm-4-2a1 1 0 0 1 2 0v2H7V5z"/></svg>`;
        const deleteBtn = !isOlderThan3Days(t.date)
            ? (isDesktop
                ? `<button class="btn-del-table" onclick="TransactionModule.confirmDelete(${t.id})" title="Eliminar transacción">✕</button>`
                : `<button class="btn-del-row"   onclick="TransactionModule.confirmDelete(${t.id})" title="Eliminar">✕</button>`)
            : (isDesktop
                ? `<button class="btn-locked-table" title="No eliminable: más de 3 días" disabled>${lockIcon}</button>`
                : `<button class="btn-locked-row"   title="No eliminable: más de 3 días" disabled>${lockIcon}</button>`);

        return `<div class="tx-btn-group">${editBtn}${deleteBtn}</div>`;
    }

    // ─── Resumen ──────────────────────────────────

    function updateSummary(transactions) {
        let inc = 0, exp = 0;
        transactions.forEach(t => {
            if (t.excluded_from_reports == 1) return;           // saldo inicial, pagos de tarjeta/deuda, abonos a metas
            if (t.type === 'income')  inc += parseFloat(t.converted_amount_dop ?? 0);
            if (t.type === 'expense') exp += parseFloat(t.converted_amount_dop ?? 0);
        });
        const bal = inc - exp;
        document.getElementById('sum-income').textContent  = 'RD$ ' + fmt(inc);
        document.getElementById('sum-expense').textContent = 'RD$ ' + fmt(exp);
        const balEl = document.getElementById('sum-balance');
        balEl.textContent = 'RD$ ' + fmt(bal);
        balEl.className = 'sum-val ' + (bal >= 0 ? 'sum-inc' : 'sum-exp');
    }

    // ─── SVG íconos para la lista ──────────────────

    function listIcon(type) {
        if (type === 'income') {
            return `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5"/><path d="M5 12l7 7 7-7"/></svg>`;
        }
        if (type === 'expense') {
            return `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12l7-7 7 7"/></svg>`;
        }
        // transfer
        return `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8h14M15 4l4 4-4 4"/><path d="M19 16H5M9 12l-4 4 4 4"/></svg>`;
    }

    // ─── Render MÓVIL (tarjetas deslizables) ──────

    function renderMobile(transactions) {
        if (!transactions.length) return '<div class="tx-empty"><div class="tx-empty-icon">📭</div>Sin transacciones</div>';

        return '<div class="tx-mobile-list">' + transactions.map(t => {
            const dotCls = t.type === 'income' ? 'dot-inc' : t.type === 'expense' ? 'dot-exp' : 'dot-trf';
            const amtCls = t.type === 'income' ? 'amt-inc' : t.type === 'expense' ? 'amt-exp' : 'amt-trf';
            const dateFmt = new Date(t.date + 'T00:00:00').toLocaleDateString('es-DO', { day:'2-digit', month:'2-digit', year:'numeric' });

            const accountSection = t.type === 'transfer'
                ? `<div class="tx-extra-col" style="min-width:0">
                       <div class="ex-label">Ruta</div>
                       <div class="ex-route">
                           <span class="ex-route-name">${esc(t.account_name ?? '?')}</span>
                           <span class="ex-route-arrow">→</span>
                           <span class="ex-route-name">${esc(t.transfer_to_account_name ?? '?')}</span>
                       </div>
                   </div>`
                : `<div class="tx-extra-col">
                       <div class="ex-label">Cuenta</div>
                       <div class="ex-val">${esc(t.account_name ?? '-')}</div>
                   </div>`;

            return `
            <div class="tx-item">
                <div class="tx-scroll" id="sc${t.id}">
                    <div class="tx-panel">
                        <div class="tx-dot ${dotCls}">${listIcon(t.type)}</div>
                        <div class="tx-main">
                            <div class="tx-cat">${esc(t.category_name ?? 'Sin categoría')}</div>
                            <div class="tx-date">${dateFmt}</div>
                        </div>
                        <div class="tx-amount">
                            <div class="tx-amt-main ${amtCls}">${esc(t.symbol ?? '')} ${fmt(t.original_amount)}</div>
                            <div class="tx-amt-sub">${t.converted_amount_dop == null ? '—' : 'RD$ ' + fmt(t.converted_amount_dop)}</div>
                        </div>
                    </div>
                    <div class="tx-panel-extra">
                        ${accountSection}
                        <div class="ex-divider"></div>
                        <div class="tx-extra-col">
                            <div class="ex-label">Descripción</div>
                            <div class="ex-val wrap">${esc(t.description || '—')}</div>
                        </div>
                        <div class="ex-divider"></div>
                        ${getActionBtn(t, 'mobile')}
                    </div>
                </div>
                <div class="tx-dots">
                    <div class="tx-dot-ind active" id="md0-${t.id}"></div>
                    <div class="tx-dot-ind" id="md1-${t.id}"></div>
                </div>
            </div>`;
        }).join('') + '</div>';
    }

    // ─── Render DESKTOP (tabla limpia) ────────────

    function renderDesktop(transactions) {
        if (!transactions.length) return '';

        const rows = transactions.map(t => {
            const badgeCls = t.type === 'income' ? 'badge-inc' : t.type === 'expense' ? 'badge-exp' : 'badge-trf';
            const label    = t.type === 'income' ? 'Ingreso' : t.type === 'expense' ? 'Gasto' : 'Transferencia';
            const amtCls   = t.type === 'income' ? 'amt-inc' : t.type === 'expense' ? 'amt-exp' : 'amt-trf';
            const dateFmt  = new Date(t.date + 'T00:00:00').toLocaleDateString('es-DO', { day:'2-digit', month:'2-digit', year:'numeric' });

            const accountCell = t.type === 'transfer'
                ? `<div class="tx-route-wrap">
                       <div class="tx-route-line">
                           <div class="tx-route-dot-from"></div>
                           <span class="tx-route-label">De</span>
                           <span class="tx-route-name" title="${esc(t.account_name ?? '')}">${esc(t.account_name ?? '—')}</span>
                       </div>
                       <div class="tx-route-connector"><div class="tx-route-connector-line"></div></div>
                       <div class="tx-route-line">
                           <div class="tx-route-dot-to"></div>
                           <span class="tx-route-label">A</span>
                           <span class="tx-route-name" title="${esc(t.transfer_to_account_name ?? '')}">${esc(t.transfer_to_account_name ?? '?')}</span>
                       </div>
                   </div>`
                : `<span class="tx-account-name">${esc(t.account_name ?? '—')}</span>`;

            const descCell = t.description
                ? `<div class="tx-desc-cell">${esc(t.description)}</div>`
                : `<span class="tx-desc-empty">—</span>`;

            return `
            <tr id="tr-${t.id}">
                <td class="tx-id">#${t.id}</td>
                <td style="white-space:nowrap">${dateFmt}</td>
                <td>${accountCell}</td>
                <td>${esc(t.category_name ?? '—')}</td>
                <td><span class="tx-badge ${badgeCls}">${label}</span></td>
                <td class="amt-col ${amtCls}">${esc(t.symbol ?? '')} ${fmt(t.original_amount)} <span style="font-size:10px;font-weight:400;color:var(--cf-faint)">${esc(t.original_currency ?? '')}</span></td>
                <td style="color:var(--cf-faint);white-space:nowrap">${t.converted_amount_dop == null ? '—' : 'RD$ ' + fmt(t.converted_amount_dop)}</td>
                <td>${descCell}</td>
                <td>${getActionBtn(t, 'desktop')}</td>
            </tr>`;
        }).join('');

        return `<div class="tx-desktop-wrap">
            <div class="tx-desktop-card">
                <div class="tx-table-wrap">
                    <table class="tx-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Fecha</th>
                                <th>Cuenta / Ruta</th>
                                <th>Categoría</th>
                                <th>Tipo</th>
                                <th>Monto</th>
                                <th>DOP</th>
                                <th>Descripción</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>
            </div>
        </div>`;
    }

    // ─── Renderizar contenedor ────────────────────

    function renderTable(transactions) {
        const container = document.getElementById('transactions-table-container');

        if (!transactions.length) {
            container.innerHTML = '<div class="tx-empty"><div class="tx-empty-icon">📭</div>No hay transacciones que coincidan</div>';
            return;
        }

        container.innerHTML = renderMobile(transactions) + renderDesktop(transactions);

        transactions.forEach(t => {
            const sc = document.getElementById('sc' + t.id);
            if (!sc) return;
            sc.addEventListener('scroll', () => {
                const at = sc.scrollLeft > sc.scrollWidth * 0.3;
                document.getElementById('md0-' + t.id)?.classList.toggle('active', !at);
                document.getElementById('md1-' + t.id)?.classList.toggle('active', at);
            });
        });

        const hint = document.getElementById('swipeHint');
        if (hint) hint.style.display = window.innerWidth < 768 ? 'block' : 'none';
    }

    // ─── Paginación ───────────────────────────────

    function renderPagination(totalPages, currentPage) {
        const container = document.getElementById('pagination-container');
        if (totalPages <= 1) { container.innerHTML = ''; return; }

        const prev = currentPage - 1;
        const next = currentPage + 1;
        let items = '';

        items += `<a class="pag-btn ${currentPage <= 1 ? 'disabled' : ''}" href="#" onclick="TransactionModule.goToPage(1);return false;">«</a>`;
        items += `<a class="pag-btn ${currentPage <= 1 ? 'disabled' : ''}" href="#" onclick="TransactionModule.goToPage(${prev});return false;">‹</a>`;

        const start = Math.max(1, currentPage - 2);
        const end   = Math.min(totalPages, currentPage + 2);
        if (start > 1) items += `<span class="pag-btn disabled">…</span>`;
        for (let i = start; i <= end; i++) {
            items += `<a class="pag-btn ${i === currentPage ? 'active' : ''}" href="#" onclick="TransactionModule.goToPage(${i});return false;">${i}</a>`;
        }
        if (end < totalPages) items += `<span class="pag-btn disabled">…</span>`;

        items += `<a class="pag-btn ${currentPage >= totalPages ? 'disabled' : ''}" href="#" onclick="TransactionModule.goToPage(${next});return false;">›</a>`;
        items += `<a class="pag-btn ${currentPage >= totalPages ? 'disabled' : ''}" href="#" onclick="TransactionModule.goToPage(${totalPages});return false;">»</a>`;

        container.innerHTML = `<div class="tx-pagination">${items}</div>`;
    }

    // ─── Cargar transacciones ─────────────────────

    async function loadTransactions() {
        document.getElementById('transactions-table-container').innerHTML =
            '<div class="tx-loading"><div class="spinner-border spinner-border-sm text-secondary" role="status"></div><span>Cargando…</span></div>';

        try {
            const data = await request('get_transactions', _state, 'GET');
            _transactions = data.transactions;

            renderTable(data.transactions);
            renderPagination(data.total_pages, data.page);
            updateSummary(data.transactions);

            const from = (_state.page - 1) * _state.limit + 1;
            const to   = Math.min(_state.page * _state.limit, data.total_records);
            document.getElementById('records-info').textContent =
                data.total_records > 0 ? `${from}–${to} de ${data.total_records}` : 'Sin resultados';

            const hasFilters = Object.entries(_state)
                .filter(([k]) => k.startsWith('filter_'))
                .some(([, v]) => v !== '');
            document.getElementById('filters-active-badge').classList.toggle('d-none', !hasFilters);

        } catch (err) {
            showError(err.message, err.fullMessage);
        }
    }

    // ─── Cards de cuentas ─────────────────────────

    /**
     * Renderiza las cards de selección de cuenta.
     * @param {string}      containerId   - ID del div contenedor
     * @param {string}      hiddenInputId - ID del input hidden donde se guarda el valor
     * @param {number|null} selectedId    - ID de la cuenta actualmente seleccionada
     * @param {number|null} excludeId     - ID de cuenta a excluir (para destino en transferencias)
     * @param {boolean}     isDest        - Si es la selección de cuenta destino (estilo azul)
     */
    function renderAccountCards(containerId, hiddenInputId, selectedId = null, excludeId = null, isDest = false) {
        const container = document.getElementById(containerId);
        const hidden    = document.getElementById(hiddenInputId);
        if (!container || !hidden) return;

        const filtered = excludeId
            ? _accounts.filter(a => parseInt(a.id) !== parseInt(excludeId))
            : _accounts;

        if (!filtered.length) {
            container.innerHTML = '<div class="account-card-empty">No hay cuentas disponibles.</div>';
            hidden.value = '';
            return;
        }

        const selClass = isDest ? 'selected-dest' : 'selected';

        container.innerHTML = filtered.map(a => {
            const isSelected = selectedId !== null && parseInt(a.id) === parseInt(selectedId);
            return `<div class="account-card-item ${isSelected ? selClass : ''}"
                         data-id="${a.id}"
                         onclick="TransactionModule.selectAccountCard('${containerId}','${hiddenInputId}',${a.id},${isDest})">
                        <div class="acc-card-name">${esc(a.name)}</div>
                        <div class="acc-card-bal">${esc(a.symbol || '')} ${fmt(a.balance)}</div>
                        <div class="acc-card-cur">${esc(a.currency_code)}</div>
                    </div>`;
        }).join('');

        // Si había un selectedId válido, reflejarlo en el hidden input
        const validSelected = filtered.find(a => parseInt(a.id) === parseInt(selectedId));
        hidden.value = validSelected ? selectedId : '';
    }

    /**
     * Maneja el clic en una card de cuenta.
     */
    function selectAccountCard(containerId, hiddenInputId, accountId, isDest = false) {
        const selClass = isDest ? 'selected-dest' : 'selected';

        document.querySelectorAll(`#${containerId} .account-card-item`).forEach(c => {
            c.classList.remove('selected', 'selected-dest');
        });

        const card = document.querySelector(`#${containerId} [data-id="${accountId}"]`);
        if (card) card.classList.add(selClass);
        document.getElementById(hiddenInputId).value = accountId;

        // Refrescar destino al cambiar origen (tanto en modal nuevo como en edición)
        const originContainers = { 'account-cards-origin': false, 'edit-account-cards-origin': true };
        if (containerId in originContainers) {
            const isEdit   = originContainers[containerId];
            const typeInput = isEdit
                ? document.querySelector('#edit-type-row input[name="edit-type"]:checked')
                : document.querySelector('input[name="type"]:checked');
            if (typeInput?.value === 'transfer') {
                const destContainer = isEdit ? 'edit-account-cards-dest'  : 'account-cards-dest';
                const destHidden    = isEdit ? 'edit-modal-transfer-to'   : 'modal-transfer-to';
                const currentDest   = document.getElementById(destHidden).value || null;
                const newDest       = (currentDest && parseInt(currentDest) === parseInt(accountId)) ? null : currentDest;
                renderAccountCards(destContainer, destHidden, newDest ? parseInt(newDest) : null, accountId, true);
            }
        }
    }

    // ─── Categorías modal (rebuild dinámico — compatible iOS/Android) ──

    /**
     * Reconstruye las opciones del select de categoría del modal
     * según el tipo seleccionado. Evita el uso de display:none en
     * <optgroup> que no funciona en iOS/Android.
     */
    function filterModalCategories(type) {
        const select = document.getElementById('modal-category-id');
        select.innerHTML = '<option value="">Seleccionar categoría</option>';

        let cats = [];
        if (type === 'income')  cats = _incomeCats;
        if (type === 'expense') cats = _expenseCats;

        // Las categorías de ajuste son internas (las crea el sistema): no se ofrecen al crear
        cats = cats.filter(c => !(parseInt(c.is_adjustment) === 1));

        cats.forEach(c => {
            const opt = document.createElement('option');
            opt.value       = c.id;
            opt.textContent = c.name;
            select.appendChild(opt);
        });

        if (cats.length > 0) select.value = cats[0].id;
    }

    // Categorías para el modal de edición
    function filterEditModalCategories(type, selectedId = null) {
        const select = document.getElementById('edit-modal-category-id');
        select.innerHTML = '<option value="">Seleccionar categoría</option>';
        const cats = type === 'income' ? _incomeCats : _expenseCats;
        cats.forEach(c => {
            const opt = new Option(c.name, c.id);
            if (selectedId !== null && parseInt(c.id) === parseInt(selectedId)) opt.selected = true;
            select.appendChild(opt);
        });
    }

    // Abrir modal de edición pre-rellenado
    function openEditModal(id) {
        const t = _transactions.find(tx => parseInt(tx.id) === parseInt(id));
        if (!t) { showError('Datos de transacción no disponibles. Recarga la página.'); return; }

        // ID visible en el título
        document.getElementById('edit-transaction-id').value     = t.id;
        document.getElementById('edit-tx-id-badge').textContent  = `#${t.id}`;

        // Seleccionar tipo
        document.querySelectorAll('#edit-type-row .tx-type-card').forEach(c => c.classList.remove('selected'));
        const labelMap = { income: 'edit-labelIncome', expense: 'edit-labelExpense', transfer: 'edit-labelTransfer' };
        document.getElementById(labelMap[t.type])?.classList.add('selected');
        const radioEdit = document.querySelector(`#edit-type-row input[value="${t.type}"]`);
        if (radioEdit) radioEdit.checked = true;

        const isTransfer = t.type === 'transfer';
        document.getElementById('edit-transferToDiv').classList.toggle('d-none', !isTransfer);
        document.getElementById('edit-categoryDiv').classList.toggle('d-none', isTransfer);
        document.getElementById('edit-labelAccountOrigin').textContent = isTransfer ? 'Cuenta origen' : 'Cuenta';

        // Cards de cuenta origen
        renderAccountCards('edit-account-cards-origin', 'edit-modal-account-id', parseInt(t.account_id));

        // Cards destino / categoría
        if (isTransfer) {
            renderAccountCards(
                'edit-account-cards-dest', 'edit-modal-transfer-to',
                t.transfer_to_account ? parseInt(t.transfer_to_account) : null,
                parseInt(t.account_id), true
            );
            document.getElementById('edit-modal-category-id').value = '1';
        } else {
            filterEditModalCategories(t.type, t.category_id ? parseInt(t.category_id) : null);
        }

        // Monto, fecha, descripción
        document.getElementById('edit-modal-amount').value      = t.original_amount;
        document.getElementById('edit-modal-equiv').value       = isTransfer ? (t.dest_amount ?? '') : (t.converted_amount_dop ?? '');
        setTimeout(() => updateEquiv(true), 0);
        document.getElementById('edit-modal-date').value        = t.date;
        document.getElementById('edit-modal-description').value = t.description || '';

        new bootstrap.Modal(document.getElementById('editTransactionModal')).show();
    }

    // Enviar edición al servidor
    async function _updateTransaction() {
        const transaction_id = document.getElementById('edit-transaction-id').value;
        const type           = document.querySelector('#edit-type-row input[name="edit-type"]:checked')?.value;
        const account_id     = document.getElementById('edit-modal-account-id').value;
        const transfer_to    = document.getElementById('edit-modal-transfer-to').value;
        const category_id    = document.getElementById('edit-modal-category-id').value;
        const amount         = document.getElementById('edit-modal-amount').value;
        const date           = document.getElementById('edit-modal-date').value;
        const description    = document.getElementById('edit-modal-description').value;

        if (!account_id) { showError('Selecciona una cuenta de origen.'); return; }
        if (type === 'transfer' && !transfer_to) { showError('Selecciona una cuenta destino.'); return; }
        if (!amount || parseFloat(amount) <= 0)  { showError('El monto debe ser mayor a 0.'); return; }
        if (equivNeeded(true) && !(parseFloat(document.getElementById('edit-modal-equiv').value) > 0)) { showError(document.getElementById('edit-modal-equiv-label').textContent + ' es obligatorio.'); return; }

        try {
            const data = await request('edit_transaction', {
                transaction_id, account_id, category_id, type,
                amount, date, description,
                transfer_to: transfer_to || '',
                equivalent_amount: equivNeeded(true) ? document.getElementById('edit-modal-equiv').value : '',
            });
            showSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('editTransactionModal'))?.hide();
            await loadTransactions();
        } catch (err) {
            showError(err.message, err.fullMessage);
        }
    }

    /**
     * Reconstruye las opciones del select de categoría del panel de filtros
     * según el tipo de filtro activo.
     */
    function updateFilterCategories(type) {
        const select   = document.getElementById('filter-category');
        const prevVal  = select.value;
        select.innerHTML = '<option value="">Todas las categorías</option>';

        if (type === '' || type === 'income') {
            if (type === '') {
                // Mostrar ambos grupos con optgroup (sin display:none, solo visibles)
                if (_incomeCats.length) {
                    const grp = document.createElement('optgroup');
                    grp.label = 'Ingresos';
                    _incomeCats.forEach(c => grp.appendChild(new Option(c.name, c.id)));
                    select.appendChild(grp);
                }
            } else {
                _incomeCats.forEach(c => select.appendChild(new Option(c.name, c.id)));
            }
        }

        if (type === '' || type === 'expense') {
            if (type === '') {
                if (_expenseCats.length) {
                    const grp = document.createElement('optgroup');
                    grp.label = 'Gastos';
                    _expenseCats.forEach(c => grp.appendChild(new Option(c.name, c.id)));
                    select.appendChild(grp);
                }
            } else {
                _expenseCats.forEach(c => select.appendChild(new Option(c.name, c.id)));
            }
        }

        // Para 'transfer': sin categorías (las transferencias no tienen)
        // El select queda solo con "Todas las categorías"

        // Intentar restaurar valor previo si sigue disponible
        if (prevVal) select.value = prevVal;
    }

    // ─── Cargar datos de formulario ───────────────

    async function loadFormData() {
        try {
            const data = await request('get_form_data', {}, 'GET');
            _accounts    = data.accounts;
            _incomeCats  = data.income_categories;
            _expenseCats = data.expense_categories;

            // Filtro de cuentas
            document.getElementById('filter-account').innerHTML =
                '<option value="">Todas las cuentas</option>' +
                _accounts.map(a => `<option value="${a.id}">${esc(a.name)} (${a.currency_code})</option>`).join('');

            // Render inicial de cards de cuentas (sin selección)
            renderAccountCards('account-cards-origin', 'modal-account-id');

            // Categorías del filtro
            updateFilterCategories('');

            // Categorías del modal (por defecto expense)
            filterModalCategories('expense');

        } catch (err) {
            showError(err.message, err.fullMessage);
        }
    }

    // ─── Filtros ──────────────────────────────────

    function applyFilters() {
        _state.page              = 1;
        _state.filter_account    = document.getElementById('filter-account').value;
        _state.filter_category   = document.getElementById('filter-category').value;
        _state.filter_type       = document.getElementById('filter-type').value;
        _state.filter_min_amount = document.getElementById('filter-min-amount').value;
        _state.filter_max_amount = document.getElementById('filter-max-amount').value;
        _state.filter_date_from  = document.getElementById('filter-date-from').value;
        _state.filter_date_to    = document.getElementById('filter-date-to').value;
        _state.filter_search     = document.getElementById('filter-search').value.trim();
        loadTransactions();
    }

    function clearFilters() {
        _state = { ..._state, page: 1,
            filter_account:'', filter_category:'', filter_type:'',
            filter_min_amount:'', filter_max_amount:'',
            filter_date_from:'', filter_date_to:'', filter_search:'' };
        ['filter-account','filter-type',
         'filter-min-amount','filter-max-amount',
         'filter-date-from','filter-date-to','filter-search']
            .forEach(id => { document.getElementById(id).value = ''; });
        document.getElementById('clearSearchBtn').style.display = 'none';

        // Reconstruir el select de categorías para mostrar todos los tipos
        updateFilterCategories('');

        loadTransactions();
    }

    function goToPage(p) { _state.page = p; loadTransactions(); }

    // ─── Agregar transacción ──────────────────────

    // ─── Equivalente (sin tasa de cambio: el usuario lo indica) ───
    // Sale cuando la cuenta es en USD (ingreso/gasto) o la transferencia cruza monedas.
    function equivInfo(edit) {
        const p    = edit ? 'edit-modal-' : 'modal-';
        const type = edit ? document.querySelector('#edit-type-row input[name="edit-type"]:checked')?.value
                          : document.querySelector('input[name="type"]:checked')?.value;
        const src  = _accounts.find(a => String(a.id) === document.getElementById(p + 'account-id').value);
        const dst  = _accounts.find(a => String(a.id) === document.getElementById(p + 'transfer-to').value);
        if (!src) return null;
        if (type === 'transfer') {
            if (!dst || dst.currency_code === src.currency_code) return null;
            return { label: `Monto que recibe la cuenta destino (${dst.currency_code})` };
        }
        return src.currency_code !== 'DOP' ? { label: `Equivalente en RD$ de este monto en ${src.currency_code}` } : null;
    }
    function equivNeeded(edit) { return equivInfo(edit) !== null; }
    function updateEquiv(edit) {
        const info = equivInfo(edit), p = edit ? 'edit-modal-' : 'modal-';
        document.getElementById(p + 'equiv-div').classList.toggle('d-none', !info);
        if (info) document.getElementById(p + 'equiv-label').textContent = info.label;
    }
    ['transactionModal', 'editTransactionModal'].forEach(id => {
        const el = document.getElementById(id);
        const edit = id === 'editTransactionModal';
        ['click', 'change'].forEach(ev => el.addEventListener(ev, () => setTimeout(() => updateEquiv(edit), 0)));
        el.addEventListener('shown.bs.modal', () => updateEquiv(edit));
    });

    /**
     * Bloquea un botón mientras corre una operación: spinner + texto, y evita el doble clic
     * (que duplicaría la transacción). Siempre lo restaura al terminar, con éxito o error.
     */
    async function busy(btnId, label, fn) {
        const btn = document.getElementById(btnId);
        if (!btn) return fn();
        if (btn.dataset.busy === '1') return;
        btn.dataset.busy = '1';
        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>${label}`;
        try { return await fn(); }
        finally { btn.disabled = false; btn.dataset.busy = ''; btn.innerHTML = original; }
    }

    const addTransaction      = () => busy('btn-save-tx-new',  'Guardando…', _addTransaction);
    const updateTransaction   = () => busy('btn-save-tx-edit', 'Guardando…', _updateTransaction);
    const createQuickCategory = () => busy('btn-save-tx-cat',  'Creando…',   _createQuickCategory);

    async function _addTransaction() {
        const type        = document.querySelector('input[name="type"]:checked')?.value;
        const account_id  = document.getElementById('modal-account-id').value;
        const transfer_to = document.getElementById('modal-transfer-to').value;
        // Para transferencias, se fuerza category_id = 1 (establecido al cambiar tipo)
        const category_id = document.getElementById('modal-category-id').value;
        const amount      = document.getElementById('modal-amount').value;
        const date        = document.getElementById('modal-date').value;
        const description = document.getElementById('modal-description').value;

        if (!account_id) { showError('Selecciona una cuenta de origen.'); return; }
        if (type === 'transfer' && !transfer_to) { showError('Selecciona una cuenta destino.'); return; }
        if (!amount || parseFloat(amount) <= 0) { showError('El monto debe ser mayor a 0.'); return; }
        if (equivNeeded(false) && !(parseFloat(document.getElementById('modal-equiv').value) > 0)) { showError(document.getElementById('modal-equiv-label').textContent + ' es obligatorio.'); return; }

        try {
            const data = await request('add_transaction', {
                account_id, category_id, type, amount, date, description,
                transfer_to,
                equivalent_amount: equivNeeded(false) ? document.getElementById('modal-equiv').value : '',
            });
            showSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('transactionModal'))?.hide();
            document.getElementById('modal-amount').value      = '';
            document.getElementById('modal-description').value = '';
            await loadTransactions();
        } catch (err) {
            showError(err.message, err.fullMessage);
        }
    }

    // ─── Eliminar transacción ─────────────────────

    function confirmDelete(id) {
        Swal.fire({
            title: '¿Eliminar transacción?',
            text: 'Podrás deshacerlo unos segundos después de eliminarla.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#6b7280',
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
        }).then(async result => {
            if (!result.isConfirmed) return;
            try {
                const backup = _transactions.find(x => parseInt(x.id) === parseInt(id));
                const data = await request('delete_transaction', { transaction_id: id });
                offerUndo(backup, data.message);
                document.getElementById(`tr-${id}`)?.remove();
                const mobileItem = document.getElementById(`sc${id}`)?.closest('.tx-item');
                if (mobileItem) mobileItem.remove();
                const tbody = document.querySelector('.tx-table tbody');
                if (tbody && tbody.children.length === 0) await loadTransactions();
            } catch (err) {
                showError(err.message, err.fullMessage);
            }
        });
    }

    // ─── Deshacer eliminación: se vuelve a crear la misma transacción ───
    function offerUndo(t, msg) {
        if (!t) { showSuccess(msg); return; }
        Swal.fire({
            toast: true, position: 'top-start', icon: 'success', title: msg,
            showConfirmButton: true, confirmButtonText: 'Deshacer', showCloseButton: true,
            timer: 8000, timerProgressBar: true,
        }).then(async r => {
            if (!r.isConfirmed) return;
            try {
                const isTransfer = t.type === 'transfer';
                const equiv = isTransfer ? (t.dest_amount ?? '') : (t.converted_amount_dop ?? '');
                await request('add_transaction', {
                    account_id: t.account_id, category_id: t.category_id ?? '', type: t.type,
                    amount: t.original_amount, date: t.date, description: t.description ?? '',
                    transfer_to: t.transfer_to_account ?? '',
                    equivalent_amount: equiv,   // el servidor lo ignora si no hace falta
                });
                showSuccess('Transacción restaurada.');
                await loadTransactions();
            } catch (err) {
                showError('No se pudo deshacer: ' + err.message, err.fullMessage);
            }
        });
    }

    // ─── Crear categoría rápida ───────────────────

    async function _createQuickCategory() {
        const name = document.getElementById('quickCategoryName').value.trim();
        const type = document.getElementById('quickCategoryType').value;
        if (!name) { showError('El nombre de la categoría es requerido.'); return; }

        Swal.fire({ title: 'Creando…', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

        try {
            const res  = await fetch(CAT_AJAX_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ name, type }),
            });
            const json = JSON.parse(await res.text());
            if (!json.success) throw Object.assign(new Error(json.message), { fullMessage: json.full_message ?? json.message });

            Swal.close();
            showSuccess('Categoría creada.');
            bootstrap.Modal.getInstance(document.getElementById('quickCategoryModal'))?.hide();
            document.getElementById('quickCategoryName').value = '';

            // Agregar a la lista interna y reconstruir el select del modal
            const newCat = { id: json.category_id, name };
            if (type === 'income') {
                _incomeCats.push(newCat);
            } else {
                _expenseCats.push(newCat);
            }

            // Reconstruir opciones del modal (aplica al tipo actual)
            const currentType = document.querySelector('input[name="type"]:checked')?.value;
            filterModalCategories(currentType);

            // Seleccionar la nueva categoría si coincide con el tipo activo
            if (currentType === type) {
                document.getElementById('modal-category-id').value = json.category_id;
            }

            // Actualizar también el select del filtro
            updateFilterCategories(document.getElementById('filter-type').value);

        } catch (err) {
            Swal.close();
            showError(err.message, err.fullMessage);
        }
    }

    // ─── Event listeners ─────────────────────────

    // Toggle filtros
    document.getElementById('filterToggleBtn').addEventListener('click', () => {
        const panel   = document.getElementById('filtersPanel');
        const chevron = document.getElementById('filterChevron');
        const open    = panel.style.display !== 'none';
        panel.style.display = open ? 'none' : 'block';
        chevron.classList.toggle('open', !open);
    });

    // Selector de tipo en modal
    document.querySelectorAll('.tx-type-card').forEach(card => {
        card.addEventListener('click', () => {
            document.querySelectorAll('.tx-type-card').forEach(c => c.classList.remove('selected'));
            card.classList.add('selected');
            card.querySelector('input[type="radio"]').checked = true;
            const type = card.querySelector('input[type="radio"]').value;

            const isTransfer = type === 'transfer';

            // Mostrar/ocultar cuenta destino
            document.getElementById('transferToDiv').classList.toggle('d-none', !isTransfer);

            // Mostrar/ocultar categoría
            document.getElementById('categoryDiv').classList.toggle('d-none', isTransfer);

            if (isTransfer) {
                // Transferencia: categoría = 1 fija (no visible)
                document.getElementById('modal-category-id').value = '1';

                // Label de la cuenta origen
                document.getElementById('labelAccountOrigin').textContent = 'Cuenta origen';

                // Refrescar cards destino (excluyendo la origen actual)
                const originId = document.getElementById('modal-account-id').value || null;
                renderAccountCards('account-cards-dest', 'modal-transfer-to', null, originId ? parseInt(originId) : null, true);
            } else {
                document.getElementById('labelAccountOrigin').textContent = 'Cuenta';

                // Reconstruir categorías según tipo
                filterModalCategories(type);
            }
        });
    });

    // Reset modal al abrir — por defecto: GASTO
    document.getElementById('transactionModal').addEventListener('shown.bs.modal', () => {
        // Activar tipo "gasto"
        document.querySelectorAll('.tx-type-card').forEach(c => c.classList.remove('selected'));
        document.getElementById('labelExpense').classList.add('selected');
        document.getElementById('typeExpense').checked = true;

        // Ocultar cuenta destino y mostrar categoría
        document.getElementById('transferToDiv').classList.add('d-none');
        document.getElementById('categoryDiv').classList.remove('d-none');
        document.getElementById('labelAccountOrigin').textContent = 'Cuenta';

        // Reconstruir categorías para gasto
        filterModalCategories('expense');

        // Fecha de hoy
        document.getElementById('modal-date').value = new Date().toISOString().split('T')[0];

        // Refrescar cards de cuentas sin selección
        renderAccountCards('account-cards-origin', 'modal-account-id');
    });

    // Filtro: cuando cambia el tipo, actualizar las categorías disponibles
    document.getElementById('filter-type').addEventListener('change', function () {
        updateFilterCategories(this.value);
        // Limpiar valor de categoría si ya no aplica
        document.getElementById('filter-category').value = '';
    });

    // Búsqueda: mostrar/ocultar botón limpiar
    document.getElementById('filter-search').addEventListener('input', function () {
        document.getElementById('clearSearchBtn').style.display = this.value ? '' : 'none';
    });
    document.getElementById('clearSearchBtn').addEventListener('click', () => {
        document.getElementById('filter-search').value = '';
        document.getElementById('clearSearchBtn').style.display = 'none';
    });

    // Limit selector
    document.getElementById('limitSelect').addEventListener('change', function () {
        _state.limit = parseInt(this.value);
        _state.page  = 1;
        loadTransactions();
    });

    // Redimensionar: ocultar/mostrar hint móvil
    window.addEventListener('resize', () => {
        const hint = document.getElementById('swipeHint');
        if (hint) hint.style.display = window.innerWidth < 768 ? 'block' : 'none';
    });

    // Selector de tipo en modal de EDICIÓN
    document.querySelectorAll('#edit-type-row .tx-type-card').forEach(card => {
        card.addEventListener('click', () => {
            document.querySelectorAll('#edit-type-row .tx-type-card').forEach(c => c.classList.remove('selected'));
            card.classList.add('selected');
            card.querySelector('input[type="radio"]').checked = true;
            const type = card.querySelector('input[type="radio"]').value;
            const isTransfer = type === 'transfer';

            document.getElementById('edit-transferToDiv').classList.toggle('d-none', !isTransfer);
            document.getElementById('edit-categoryDiv').classList.toggle('d-none', isTransfer);
            document.getElementById('edit-labelAccountOrigin').textContent = isTransfer ? 'Cuenta origen' : 'Cuenta';

            if (isTransfer) {
                document.getElementById('edit-modal-category-id').value = '1';
                const originId = document.getElementById('edit-modal-account-id').value || null;
                renderAccountCards('edit-account-cards-dest', 'edit-modal-transfer-to',
                    null, originId ? parseInt(originId) : null, true);
            } else {
                filterEditModalCategories(type);
            }
        });
    });

    // ─── Init ─────────────────────────────────────

    document.getElementById('modal-date').value = new Date().toISOString().split('T')[0];
    Promise.all([loadFormData(), loadTransactions()]);

    return {
    applyFilters, clearFilters, goToPage,
    addTransaction, confirmDelete,
    createQuickCategory, showCardInfo,
    selectAccountCard,
    openEditModal,
    updateTransaction,
};

})();

console.log('[TransactionModule] Módulo cargado.');

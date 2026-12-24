/* Literal JS seguro para usar dentro de onclick="...": JSON + escape de atributo HTML */
function jsArg(s) {
    return JSON.stringify(String(s ?? '')).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/'/g,'&#039;');
}
// assets/js/modules/cards.js — extraído de modules/cards.php (sin cambios de lógica).
const CARDS_AJAX_URL = 'ajax/cards.php';

// Estado global
let _categories        = [];
let _incomeCategories  = [];   // para el modal de crédito/devolución
let _payAccounts       = [];
let _allCards          = [];
let _activeCardIdx     = 0;
let _sliderScrollHandler = null; // referencia al listener de scroll para evitar duplicados

// Historial
let _historyTransactions = [];
let _historyPage         = 1;
const HISTORY_PAGE_SIZE  = 5;

/* ============================================
   HELPERS
   ============================================ */
function showError(message, fullMessage = null) {
    console.error('[Cards]', fullMessage || message);
    Swal.fire({ toast:true, position:'top-start', icon:'error', title:message,
        showConfirmButton:false, timer:4500, timerProgressBar:true });
}
function showSuccess(message) {
    Swal.fire({ toast:true, position:'top-start', icon:'success', title:message,
        showConfirmButton:false, timer:3000, timerProgressBar:true });
}
function fmt(n) {
    return parseFloat(n).toLocaleString('es-DO', { minimumFractionDigits:2 });
}
function escapeHtml(str) {
    if (str == null) return '';
    return String(str)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;')
        .replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}
function setLoading(btnId, textId, spinnerId, loading) {
    const btn = document.getElementById(btnId);
    const textEl = document.getElementById(textId);
    const spinnerEl = document.getElementById(spinnerId);
    if (!btn || !textEl || !spinnerEl) return;
    btn.disabled = loading;
    if (loading) { textEl.dataset.original = textEl.textContent; textEl.textContent = 'Procesando...'; }
    else { textEl.textContent = textEl.dataset.original || textEl.textContent; }
    spinnerEl.classList.toggle('d-none', !loading);
}
function localDateStr() {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth()+1).padStart(2,'0')}-${String(now.getDate()).padStart(2,'0')}`;
}
function ajaxPost(body) {
    return fetch(CARDS_AJAX_URL, {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams(body).toString(),
    }).then(async r => {
        const raw = await r.text();
        try { return JSON.parse(raw); }
        catch (e) { throw new Error('El servidor respondió con un error (HTTP ' + r.status + ').'); }
    });
}

/* ============================================
   HTML INTERNO COMPARTIDO (slider + grid)
   ============================================ */
function buildCardInnerHTML(card) {
    const pctUsd = card.credit_limit_usd ? Math.min(100,(card.balance_usd/card.credit_limit_usd)*100) : 0;
    const pctDop = card.credit_limit_dop ? Math.min(100,(card.balance_dop/card.credit_limit_dop)*100) : 0;
    const classUsd = pctUsd>90?'bar-danger':pctUsd>70?'bar-warn':'bar-ok';
    const classDop = pctDop>90?'bar-danger':pctDop>70?'bar-warn':'bar-ok';
    const typeBadge = card.type==='credit_card'?'badge-credit':'badge-debit';
    const typeLabel = card.type==='credit_card'?'Crédito':'Débito';

    let alertHtml = '';
    if (card.credit_limit_usd && pctUsd>=100)
        alertHtml += `<div class="card-limit-alert alert-over"><i class="fas fa-exclamation-circle"></i> Límite USD excedido</div>`;
    else if (card.credit_limit_usd && pctUsd>=80)
        alertHtml += `<div class="card-limit-alert alert-near"><i class="fas fa-exclamation-triangle"></i> Cerca del límite USD (${Math.round(pctUsd)}%)</div>`;
    if (card.credit_limit_dop && pctDop>=100)
        alertHtml += `<div class="card-limit-alert alert-over"><i class="fas fa-exclamation-circle"></i> Límite DOP excedido</div>`;
    else if (card.credit_limit_dop && pctDop>=80)
        alertHtml += `<div class="card-limit-alert alert-near"><i class="fas fa-exclamation-triangle"></i> Cerca del límite DOP (${Math.round(pctDop)}%)</div>`;

    const usdExtra = card.credit_limit_usd
        ? `<div class="mini-progress"><div class="mini-bar ${classUsd}" style="width:${pctUsd}%"></div></div>
           <div class="card-limit-hint">Lím: $${fmt(card.credit_limit_usd)} &middot; Disp: $${fmt(card.credit_limit_usd-card.balance_usd)}</div>`
        : '';
    const dopExtra = card.credit_limit_dop
        ? `<div class="mini-progress"><div class="mini-bar ${classDop}" style="width:${pctDop}%"></div></div>
           <div class="card-limit-hint">Lím: RD$${fmt(card.credit_limit_dop)} &middot; Disp: RD$${fmt(card.credit_limit_dop-card.balance_dop)}</div>`
        : '';

    const canDelete = parseFloat(card.balance_usd)===0 && parseFloat(card.balance_dop)===0;
    const deleteBtn = canDelete
        ? `<button class="card-action-btn" style="flex:0 0 36px;" title="Eliminar tarjeta"
               onclick="confirmDelete(${card.id},${jsArg(card.name)})">
               <i class="fas fa-trash" style="font-size:11px;color:#e24b4a;"></i>
           </button>`
        : '';

    return `
        ${alertHtml}
        <div class="card-header-row">
            <span class="card-type-badge ${typeBadge}">${typeLabel}</span>
            <button class="card-edit-btn" onclick="openEditModal(${card.id})" title="Editar tarjeta">
                <i class="fas fa-pencil-alt"></i>
            </button>
        </div>
        <div class="card-name">${escapeHtml(card.name)}</div>
        <div class="balances-row">
            <div class="balance-box">
                <div class="bal-label">USD</div>
                <div class="bal-amount ${parseFloat(card.balance_usd)>0?'bal-debt':'bal-zero'}">
                    $${fmt(card.balance_usd)}
                </div>
                ${usdExtra}
            </div>
            <div class="balance-box">
                <div class="bal-label">DOP</div>
                <div class="bal-amount ${parseFloat(card.balance_dop)>0?'bal-debt':'bal-zero'}">
                    RD$${fmt(card.balance_dop)}
                </div>
                ${dopExtra}
            </div>
        </div>
        <div class="card-actions-row">
            <button class="card-action-btn btn-expense" onclick="openExpenseModal(${card.id})">
                <i class="fas fa-plus" style="font-size:10px;"></i> Gasto
            </button>
            <button class="card-action-btn btn-credit" onclick="openCreditModal(${card.id})">
                <i class="fas fa-tag" style="font-size:10px;"></i> Crédito
            </button>
            <button class="card-action-btn btn-pay" onclick="openPayModal(${card.id})">
                <i class="fas fa-money-bill-wave" style="font-size:10px;"></i> Pagar
            </button>
            <button class="card-action-btn" onclick="openHistoryModal(${card.id},${jsArg(card.name)})">
                <i class="fas fa-history" style="font-size:10px;"></i>
            </button>
            ${deleteBtn}
        </div>
    `;
}

/* ============================================
   SUMMARY STRIP
   ============================================ */
function renderSummaryStrip(data) {
    const credito = data.cards.filter(c=>c.type==='credit_card').length;
    const debito  = data.cards.filter(c=>c.type==='debit_card').length;
    document.getElementById('sum-count').textContent = data.cards.length;
    document.getElementById('sum-dop').textContent   = 'RD$ ' + fmt(data.total_balance_dop);
    document.getElementById('sum-usd').textContent   = '$ '   + fmt(data.total_balance_usd);
    document.getElementById('sum-types').textContent = `${credito} / ${debito}`;
}

/* ============================================
   ALERTAS GLOBALES
   ============================================ */
function renderAlerts(data) {
    let html = '';
    if (data.cards_over_limit && data.cards_over_limit.length > 0) {
        const items = data.cards_over_limit.map(a=>`<li>${escapeHtml(a.name)} — ${a.percent}% (${a.currency})</li>`).join('');
        html += `<div class="alert alert-danger py-2"><i class="fas fa-exclamation-circle"></i> <strong>Límite excedido:</strong><ul class="mb-0 mt-1">${items}</ul></div>`;
    }
    if (data.cards_near_limit && data.cards_near_limit.length > 0) {
        const items = data.cards_near_limit.map(a=>`<li>${escapeHtml(a.name)} — ${a.percent}% (${a.currency})</li>`).join('');
        html += `<div class="alert alert-warning py-2"><i class="fas fa-exclamation-triangle"></i> <strong>Cerca del límite:</strong><ul class="mb-0 mt-1">${items}</ul></div>`;
    }
    document.getElementById('limit-alerts').innerHTML = html;
}

/* ============================================
   MOBILE SLIDER
   ============================================ */
function cardsEmptyHtml() {
    return cfEmpty('fa-credit-card', 'No tienes tarjetas registradas', { label: 'Crear primera tarjeta', modal: '#createCardModal' });
}

/* Fallo al cargar: reemplaza los "esqueletos" animados por un mensaje con Reintentar */
function cardsLoadFailed(message, detail) {
    const html = cfError(message, detail);
    document.getElementById('cards-slider').innerHTML = `<div style="flex:0 0 calc(100vw - 30px);">${html}</div>`;
    document.getElementById('cards-desktop').innerHTML = `<div style="grid-column:1/-1;">${html}</div>`;
    document.getElementById('dot-indicators').innerHTML = '';
    document.getElementById('card-detail-panel').style.display = 'none';
    document.querySelectorAll('#cards-slider [data-cf-retry], #cards-desktop [data-cf-retry]').forEach(b =>
        b.addEventListener('click', () => loadCards()));
}

function renderMobileSlider(cards, initialIdx = 0) {
    const slider = document.getElementById('cards-slider');
    const dotsEl = document.getElementById('dot-indicators');
    const panel  = document.getElementById('card-detail-panel');

    if (cards.length === 0) {
        slider.innerHTML = `<div style="flex:1 0 100%;">${cardsEmptyHtml()}</div>`;
        dotsEl.innerHTML = '';
        panel.style.display = 'none';
        return;
    }

    // Clampar índice por si las cards cambiaron de cantidad
    initialIdx = Math.max(0, Math.min(initialIdx, cards.length - 1));

    slider.innerHTML = cards.map((card, idx) =>
        `<div class="card-slide ${idx === initialIdx ? 'is-active' : ''}" data-idx="${idx}">
            ${buildCardInnerHTML(card)}
        </div>`
    ).join('');

    dotsEl.innerHTML = cards.map((_, i) =>
        `<div class="dot ${i === initialIdx ? 'active' : ''}"></div>`
    ).join('');

    panel.style.display = '';
    _activeCardIdx = initialIdx;
    renderMobileDetailPanel(cards[initialIdx]);

    // Restaurar posición de scroll sin animación
    if (initialIdx > 0) {
        requestAnimationFrame(() => {
            const slideW = slider.firstElementChild
                ? slider.firstElementChild.offsetWidth + 12
                : 1;
            slider.scrollLeft = initialIdx * slideW;
        });
    }

    // Remover listener previo antes de agregar uno nuevo (evita acumulación)
    if (_sliderScrollHandler) {
        slider.removeEventListener('scroll', _sliderScrollHandler);
    }
    _sliderScrollHandler = () => {
        const slideW = slider.firstElementChild ? slider.firstElementChild.offsetWidth + 12 : 1;
        const idx    = Math.round(slider.scrollLeft / slideW);
        if (idx !== _activeCardIdx && cards[idx]) {
            _activeCardIdx = idx;
            document.querySelectorAll('.card-slide').forEach((c,i) => c.classList.toggle('is-active', i===idx));
            document.querySelectorAll('#dot-indicators .dot').forEach((d,i) => d.classList.toggle('active', i===idx));
            renderMobileDetailPanel(cards[idx]);
        }
    };
    slider.addEventListener('scroll', _sliderScrollHandler, { passive: true });
}

/* ============================================
   DESKTOP GRID
   ============================================ */
function renderDesktopGrid(cards) {
    const grid = document.getElementById('cards-desktop');
    if (cards.length === 0) {
        grid.innerHTML = `<div style="grid-column:1/-1;">${cardsEmptyHtml()}</div>`;
        return;
    }
    grid.innerHTML = cards.map(card =>
        `<div class="card-desktop-item" id="card-item-${card.id}">
            ${buildCardInnerHTML(card)}
        </div>`
    ).join('');
}

/* ============================================
   PANEL DETALLE MÓVIL
   ============================================ */
function renderMobileDetailPanel(card) {
    const pctUsd = card.credit_limit_usd ? Math.min(100,(card.balance_usd/card.credit_limit_usd)*100) : null;
    const pctDop = card.credit_limit_dop ? Math.min(100,(card.balance_dop/card.credit_limit_dop)*100) : null;

    let limHtml = '';
    if (pctUsd !== null) {
        limHtml += `
            <div class="detail-row"><span class="dl">Límite USD</span><span class="dr">$${fmt(card.credit_limit_usd)}</span></div>
            <div class="detail-row"><span class="dl">Utilizado USD</span>
                <span class="dr ${pctUsd>90?'text-danger':pctUsd>70?'text-warning':'text-success'}">${Math.round(pctUsd)}%</span></div>
            <div class="detail-row"><span class="dl">Disponible USD</span><span class="dr">$${fmt(card.credit_limit_usd-card.balance_usd)}</span></div>`;
    }
    if (pctDop !== null) {
        limHtml += `
            <div class="detail-row"><span class="dl">Límite DOP</span><span class="dr">RD$${fmt(card.credit_limit_dop)}</span></div>
            <div class="detail-row"><span class="dl">Utilizado DOP</span>
                <span class="dr ${pctDop>90?'text-danger':pctDop>70?'text-warning':'text-success'}">${Math.round(pctDop)}%</span></div>
            <div class="detail-row"><span class="dl">Disponible DOP</span><span class="dr">RD$${fmt(card.credit_limit_dop-card.balance_dop)}</span></div>`;
    }
    if (!limHtml) limHtml = `<div class="detail-row"><span class="dl">Sin límites definidos</span></div>`;
    document.getElementById('tab-limits').innerHTML = limHtml;

    document.getElementById('tab-history').innerHTML =
        `<div class="detail-row"><div class="spinner-border spinner-border-sm text-primary me-2"></div> Cargando...</div>`;

    ajaxPost({ action:'get_card_transactions', card_id:card.id })
        .then(data => {
            const tabHist = document.getElementById('tab-history');
            if (!data.success || !data.transactions || data.transactions.length === 0) {
                tabHist.innerHTML = `<div class="detail-row"><span class="dl">Sin movimientos recientes</span></div>`;
                return;
            }
            const recent = data.transactions.slice(0, 5);
            tabHist.innerHTML = recent.map(t => {
                const isExp = t.row_type === 'expense';
                const isCre = t.row_type === 'credit';
                const signo = isExp ? '+' : '-';
                const cls   = isExp ? 'text-danger' : (isCre ? 'text-teal' : 'text-success');
                const style = isExp ? 'color:#e24b4a' : (isCre ? 'color:var(--credit-mid)' : 'color:var(--success-mid)');
                const badgeCls = isExp ? 'tx-gasto' : (isCre ? 'tx-credito' : 'tx-pago');
                const badgeLbl = isExp ? 'Gasto' : (isCre ? 'Crédito' : 'Pago');
                const fecha = new Date(t.date+'T00:00:00').toLocaleDateString('es-DO',{day:'numeric',month:'short'});
                const desc  = escapeHtml(t.description||(t.row_type==='payment'?'Pago de tarjeta':''));
                return `<div class="tx-row">
                    <div>
                        <div class="tx-meta">${desc || badgeLbl}</div>
                        <div class="tx-date">${fecha}</div>
                    </div>
                    <div>
                        <div class="tx-amount" style="${style}">${signo} ${t.currency_symbol||''}${fmt(t.amount)}</div>
                        <span class="tx-badge ${badgeCls}">${badgeLbl}</span>
                    </div>
                </div>`;
            }).join('') + `
                <div class="detail-row" style="justify-content:center;">
                    <span style="font-size:12px;color:var(--cf-blue-ink);cursor:pointer;"
                          onclick="openHistoryModal(${card.id},${jsArg(card.name)})">
                        Ver historial completo →
                    </span>
                </div>`;
        })
        .catch(() => {
            document.getElementById('tab-history').innerHTML =
                `<div class="detail-row"><span class="dl text-danger">Error al cargar</span></div>`;
        });
}

function switchTab(event, panelId) {
    document.querySelectorAll('.detail-tab').forEach(t => t.classList.remove('active'));
    event.target.classList.add('active');
    ['tab-limits','tab-history'].forEach(id => {
        document.getElementById(id).style.display = id===panelId ? 'block' : 'none';
    });
}

/* ============================================
   CARGAR DATOS
   ============================================ */
function loadCards() {
    // Guardar ID de la tarjeta activa para restaurar posición tras el reload
    const savedCardId = (_allCards.length > 0 && _activeCardIdx < _allCards.length)
        ? _allCards[_activeCardIdx].id
        : null;

    ajaxPost({ action:'get_cards' })
        .then(data => {
            if (!data.success) {
                showError(data.message, data.full_message);
                if (!_allCards.length) cardsLoadFailed('No se pudieron cargar las tarjetas.', data.message);
                return;
            }
            _categories       = data.categories;
            _incomeCategories = data.income_categories || [];
            _payAccounts      = data.pay_accounts || [];
            _allCards         = data.cards;

            // Buscar el índice de la tarjeta que estaba activa antes del reload
            let targetIdx = 0;
            if (savedCardId !== null) {
                const found = data.cards.findIndex(c => c.id == savedCardId);
                if (found >= 0) targetIdx = found;
            }
            _activeCardIdx = targetIdx;

            renderSummaryStrip(data);
            renderAlerts(data);
            renderMobileSlider(data.cards, targetIdx);
            renderDesktopGrid(data.cards);
        })
        .catch(err => {
            showError('No se pudieron cargar las tarjetas.', err.message);
            if (!_allCards.length) cardsLoadFailed('No se pudieron cargar las tarjetas.', err.message);
        });
}

/* ============================================
   CREAR TARJETA
   ============================================ */
document.getElementById('btn-create-card').addEventListener('click', function () {
    const name     = document.getElementById('card-name').value.trim();
    const type     = document.getElementById('card-type').value;
    const limitUsd = document.getElementById('card-limit-usd').value;
    const limitDop = document.getElementById('card-limit-dop').value;
    const iniUsd   = document.getElementById('card-initial-usd').value;
    const iniDop   = document.getElementById('card-initial-dop').value;
    if (!name) { showError('El nombre de la tarjeta es obligatorio.'); return; }
    if (parseFloat(iniUsd) < 0 || parseFloat(iniDop) < 0) { showError('El balance actual no puede ser negativo.'); return; }

    setLoading('btn-create-card','btn-create-card-text','btn-create-card-spinner',true);
    ajaxPost({ action:'create_card', name, type, credit_limit_usd:limitUsd, credit_limit_dop:limitDop, initial_usd:iniUsd, initial_dop:iniDop })
        .then(data => {
            if (!data.success) { showError(data.message, data.full_message); return; }
            showSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('createCardModal')).hide();
            document.getElementById('card-name').value = '';
            document.getElementById('card-limit-usd').value = '';
            document.getElementById('card-limit-dop').value = '';
            document.getElementById('card-initial-usd').value = '';
            document.getElementById('card-initial-dop').value = '';
            loadCards();
        })
        .catch(err => showError('Error de red al crear la tarjeta.', err.message))
        .finally(() => setLoading('btn-create-card','btn-create-card-text','btn-create-card-spinner',false));
});

/* ============================================
   EDITAR TARJETA
   ============================================ */
function openEditModal(cardId) {
    const card = _allCards.find(c => c.id == cardId);
    if (!card) { showError('No se encontró la tarjeta.'); return; }

    document.getElementById('edit-card-id').value         = card.id;
    document.getElementById('edit-card-name').value       = card.name;
    document.getElementById('edit-card-type').value       = card.type;
    document.getElementById('edit-card-limit-usd').value  = card.credit_limit_usd || '';
    document.getElementById('edit-card-limit-dop').value  = card.credit_limit_dop || '';

    new bootstrap.Modal(document.getElementById('editCardModal')).show();
}

document.getElementById('btn-save-edit-card').addEventListener('click', function () {
    const cardId   = document.getElementById('edit-card-id').value;
    const name     = document.getElementById('edit-card-name').value.trim();
    const type     = document.getElementById('edit-card-type').value;
    const limitUsd = document.getElementById('edit-card-limit-usd').value;
    const limitDop = document.getElementById('edit-card-limit-dop').value;

    if (!name) { showError('El nombre de la tarjeta es obligatorio.'); return; }

    setLoading('btn-save-edit-card','btn-edit-card-text','btn-edit-card-spinner',true);
    ajaxPost({ action:'edit_card', card_id:cardId, name, type, credit_limit_usd:limitUsd, credit_limit_dop:limitDop })
        .then(data => {
            if (!data.success) { showError(data.message, data.full_message); return; }
            showSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('editCardModal')).hide();
            loadCards();
        })
        .catch(err => showError('Error de red al guardar los cambios.', err.message))
        .finally(() => setLoading('btn-save-edit-card','btn-edit-card-text','btn-edit-card-spinner',false));
});

/* ============================================
   MODAL GASTO
   ============================================ */
function openExpenseModal(cardId) {
    document.getElementById('expense-card-id').value     = cardId;
    document.getElementById('expense-amount').value      = '';
    document.getElementById('expense-description').value = '';
    document.getElementById('expense-date').value        = localDateStr();
    const sel = document.getElementById('expense-category');
    sel.innerHTML = '<option value="">Seleccionar categoría</option>' +
        _categories.map(c=>`<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
    new bootstrap.Modal(document.getElementById('expenseModal')).show();
}

document.getElementById('btn-add-expense').addEventListener('click', function () {
    const cardId      = document.getElementById('expense-card-id').value;
    const currency    = document.getElementById('expense-currency').value;
    const amount      = document.getElementById('expense-amount').value;
    const categoryId  = document.getElementById('expense-category').value;
    const date        = document.getElementById('expense-date').value;
    const description = document.getElementById('expense-description').value.trim();
    if (!amount || parseFloat(amount) <= 0) { showError('El monto debe ser mayor a 0.'); return; }

    // Aviso (no bloqueo) si el gasto deja la deuda por encima del límite de crédito
    const card  = _allCards.find(c => String(c.id) === String(cardId));
    const limit = card ? parseFloat(currency === 'USD' ? card.credit_limit_usd : card.credit_limit_dop) : 0;
    const after = card ? parseFloat(currency === 'USD' ? card.balance_usd : card.balance_dop) + parseFloat(amount) : 0;
    const proceed = (limit > 0 && after > limit)
        ? Swal.fire({
            icon: 'warning',
            title: 'Excedes el límite de la tarjeta',
            html: `La deuda quedaría en <b>${currency === 'USD' ? '$' : 'RD$'}${fmt(after)}</b> y el límite es <b>${currency === 'USD' ? '$' : 'RD$'}${fmt(limit)}</b>.<br>¿Deseas continuar de todos modos?`,
            showCancelButton: true, confirmButtonText: 'Sí, continuar', cancelButtonText: 'Cancelar',
            confirmButtonColor: '#d33',
        }).then(r => r.isConfirmed)
        : Promise.resolve(true);

    proceed.then(go => { if (go) submitExpense(); });

    function submitExpense() {
    setLoading('btn-add-expense','btn-expense-text','btn-expense-spinner',true);
    ajaxPost({ action:'add_card_expense', card_id:cardId, currency, amount, category_id:categoryId, date, description })
        .then(data => {
            if (!data.success) { showError(data.message, data.full_message); return; }
            showSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('expenseModal')).hide();
            loadCards();
        })
        .catch(err => showError('Error de red al registrar el gasto.', err.message))
        .finally(() => setLoading('btn-add-expense','btn-expense-text','btn-expense-spinner',false));
    }
});

/* ============================================
   MODAL CRÉDITO / DEVOLUCIÓN / CASHBACK
   ============================================ */
function openCreditModal(cardId) {
    document.getElementById('credit-card-id').value     = cardId;
    document.getElementById('credit-amount').value      = '';
    document.getElementById('credit-description').value = '';
    document.getElementById('credit-date').value        = localDateStr();
    const sel = document.getElementById('credit-category');
    sel.innerHTML = '<option value="">Seleccionar categoría</option>' +
        _incomeCategories.map(c=>`<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
    new bootstrap.Modal(document.getElementById('creditModal')).show();
}

document.getElementById('btn-add-credit').addEventListener('click', function () {
    const cardId      = document.getElementById('credit-card-id').value;
    const currency    = document.getElementById('credit-currency').value;
    const amount      = document.getElementById('credit-amount').value;
    const categoryId  = document.getElementById('credit-category').value;
    const date        = document.getElementById('credit-date').value;
    const description = document.getElementById('credit-description').value.trim();
    if (!amount || parseFloat(amount) <= 0) { showError('El monto debe ser mayor a 0.'); return; }

    setLoading('btn-add-credit','btn-credit-text','btn-credit-spinner',true);
    ajaxPost({ action:'add_card_credit', card_id:cardId, currency, amount, category_id:categoryId, date, description })
        .then(data => {
            if (!data.success) { showError(data.message, data.full_message); return; }
            showSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('creditModal')).hide();
            loadCards();
        })
        .catch(err => showError('Error de red al registrar el crédito.', err.message))
        .finally(() => setLoading('btn-add-credit','btn-credit-text','btn-credit-spinner',false));
});

/* ============================================
   MODAL PAGO
   ============================================ */
function openPayModal(cardId) {
    document.getElementById('pay-card-id').value = cardId;
    document.getElementById('pay-date').value     = localDateStr();
    document.getElementById('pay-dop').value      = '0';
    document.getElementById('pay-usd').value      = '0';
    document.getElementById('pay-equiv').value    = '0';
    document.getElementById('enable-dop-payment').checked = false;
    document.getElementById('enable-usd-payment').checked = false;
    document.getElementById('dop-payment-section').classList.add('d-none');
    document.getElementById('usd-payment-section').classList.add('d-none');

    const sel   = document.getElementById('pay-account');
    const noMsg = document.getElementById('no-dop-accounts-msg');
    sel.innerHTML = '<option value="">Seleccionar cuenta</option>';
    if (_payAccounts.length === 0) {
        noMsg.classList.remove('d-none');
    } else {
        noMsg.classList.add('d-none');
        _payAccounts.forEach(acc => {
            const sym = acc.currency_code === 'USD' ? 'US$' : 'RD$';
            sel.innerHTML += `<option value="${acc.id}">${escapeHtml(acc.name)} (${acc.currency_code}) - Saldo: ${sym} ${fmt(acc.balance)}</option>`;
        });
    }
    updatePayUI();
    new bootstrap.Modal(document.getElementById('payModal')).show();
}

/* Situación del pago: moneda de la cuenta, parte "misma moneda" (1 a 1) y parte "otra moneda" (pide equivalente) */
function payState() {
    const acc = _payAccounts.find(a => String(a.id) === String(document.getElementById('pay-account').value));
    const usd = parseFloat(document.getElementById('pay-usd').value) || 0;
    const dop = parseFloat(document.getElementById('pay-dop').value) || 0;
    const cur = acc ? acc.currency_code : null;
    const same  = cur === 'USD' ? usd : (cur === 'DOP' ? dop : 0);
    const cross = cur === 'USD' ? dop : (cur === 'DOP' ? usd : 0);
    const equiv = cross > 0 ? (parseFloat(document.getElementById('pay-equiv').value) || 0) : 0;
    return { acc, cur, usd, dop, same, cross, equiv, sym: cur === 'USD' ? 'US$' : 'RD$' };
}

function updatePayUI() {
    const s = payState();
    const div = document.getElementById('pay-equiv-div');
    div.classList.toggle('d-none', !(s.cross > 0));
    if (s.cross > 0) {
        document.getElementById('pay-equiv-sym').textContent = s.sym;
        document.getElementById('pay-equiv-label').textContent = s.cur === 'DOP'
            ? `RD$ a debitar para pagar US$ ${fmt(s.usd)}`
            : `US$ a debitar para pagar RD$ ${fmt(s.dop)}`;
    }
    document.getElementById('total-preview').innerHTML = s.acc
        ? `<strong>Total a descontar de la cuenta:</strong> ${s.sym} ${fmt(s.same + s.equiv)}`
        : `<strong>Total a descontar:</strong> elige una cuenta`;
}

document.getElementById('enable-dop-payment').addEventListener('change', function () {
    document.getElementById('dop-payment-section').classList.toggle('d-none', !this.checked);
    if (!this.checked) document.getElementById('pay-dop').value = '0';
    updatePayUI();
});
document.getElementById('enable-usd-payment').addEventListener('change', function () {
    document.getElementById('usd-payment-section').classList.toggle('d-none', !this.checked);
    if (!this.checked) document.getElementById('pay-usd').value = '0';
    updatePayUI();
});
['pay-account','pay-dop','pay-usd','pay-equiv'].forEach(id => {
    const el = document.getElementById(id);
    el.addEventListener('input', updatePayUI);
    el.addEventListener('change', updatePayUI);
});

document.getElementById('btn-pay-card').addEventListener('click', function () {
    const cardId      = document.getElementById('pay-card-id').value;
    const accountId   = document.getElementById('pay-account').value;
    const payUsd      = document.getElementById('pay-usd').value || '0';
    const payDop      = document.getElementById('pay-dop').value || '0';
    const paymentDate = document.getElementById('pay-date').value;
    const s = payState();
    if (!accountId) { showError('Debes seleccionar una cuenta de origen.'); return; }
    if (parseFloat(payUsd)<=0 && parseFloat(payDop)<=0) { showError('Debes ingresar al menos un monto.'); return; }
    if (s.cross > 0 && !(s.equiv > 0)) { showError(`Indica cuánto se debita de la cuenta en ${s.sym} (la deuda y la cuenta están en monedas distintas).`); return; }

    setLoading('btn-pay-card','btn-pay-text','btn-pay-spinner',true);
    ajaxPost({ action:'pay_card', card_id:cardId, account_id:accountId,
        pay_usd:payUsd, pay_dop:payDop, equiv_amount:s.cross > 0 ? s.equiv : 0, payment_date:paymentDate })
        .then(data => {
            if (!data.success) { showError(data.message, data.full_message); return; }
            bootstrap.Modal.getInstance(document.getElementById('payModal')).hide();
            Swal.fire({ title:'¡Pago exitoso!', html:data.summary.join('<br>'), icon:'success' });
            loadCards();
        })
        .catch(err => showError('Error de red al procesar el pago.', err.message))
        .finally(() => setLoading('btn-pay-card','btn-pay-text','btn-pay-spinner',false));
});

/* ============================================
   ELIMINAR TARJETA
   ============================================ */
function confirmDelete(cardId, cardName) {
    Swal.fire({
        title:'¿Eliminar tarjeta?',
        text:`¿Eliminar "${cardName}"? Solo es posible si no tiene deuda.`,
        icon:'warning', showCancelButton:true,
        confirmButtonColor:'#d33', cancelButtonText:'Cancelar', confirmButtonText:'Sí, eliminar',
    }).then(result => {
        if (!result.isConfirmed) return;
        ajaxPost({ action:'delete_card', card_id:cardId })
            .then(data => {
                if (!data.success) { showError(data.message, data.full_message); return; }
                showSuccess(data.message);
                loadCards();
            })
            .catch(err => showError('Error de red al eliminar.', err.message));
    });
}

/* ============================================
   HISTORIAL COMPLETO
   ============================================ */
document.getElementById('histFilterToggleBtn').addEventListener('click', function () {
    const panel   = document.getElementById('histFiltersPanel');
    const chevron = document.getElementById('histFilterChevron');
    const open    = panel.style.display !== 'none';
    panel.style.display = open ? 'none' : 'block';
    chevron.classList.toggle('open', !open);
});

document.getElementById('btn-apply-filters').addEventListener('click', function () {
    const cardId = document.getElementById('history-card-id').value;
    if (cardId) {
        updateHistFilterBadge();
        loadCardTransactions(cardId);
    }
});
document.getElementById('btn-clear-filters').addEventListener('click', function () {
    document.getElementById('filter-date-from').value = '';
    document.getElementById('filter-date-to').value   = '';
    document.getElementById('filter-type').value       = '';
    document.getElementById('hist-filters-badge').classList.add('d-none');
    const cardId = document.getElementById('history-card-id').value;
    if (cardId) loadCardTransactions(cardId);
});

function updateHistFilterBadge() {
    const hasFilters =
        document.getElementById('filter-date-from').value ||
        document.getElementById('filter-date-to').value   ||
        document.getElementById('filter-type').value;
    document.getElementById('hist-filters-badge').classList.toggle('d-none', !hasFilters);
}

function openHistoryModal(cardId, cardName) {
    document.getElementById('history-card-id').value         = cardId;
    document.getElementById('history-card-name').textContent = cardName;
    document.getElementById('filter-date-from').value = '';
    document.getElementById('filter-date-to').value   = '';
    document.getElementById('filter-type').value       = '';
    document.getElementById('hist-filters-badge').classList.add('d-none');
    document.getElementById('history-pagination').innerHTML = '';
    document.getElementById('histFiltersPanel').style.display = 'none';
    document.getElementById('histFilterChevron').classList.remove('open');
    _historyTransactions = [];
    _historyPage = 1;
    new bootstrap.Modal(document.getElementById('transactionsHistoryModal')).show();
    loadCardTransactions(cardId);
}

function loadCardTransactions(cardId, resetPage = true) {
    if (resetPage) _historyPage = 1;
    const area    = document.getElementById('hist-content-area');
    const pagDiv  = document.getElementById('history-pagination');
    const recInfo = document.getElementById('hist-records-info');
    area.innerHTML = `<div class="hist-loading">
        <div class="spinner-border spinner-border-sm text-secondary"></div>
        <span>Cargando transacciones…</span>
    </div>`;
    pagDiv.innerHTML    = '';
    recInfo.textContent = '';

    ajaxPost({
        action:'get_card_transactions', card_id:cardId,
        date_from: document.getElementById('filter-date-from').value,
        date_to:   document.getElementById('filter-date-to').value,
        type:      document.getElementById('filter-type').value,
    }).then(data => {
        if (!data.success) {
            showError(data.message, data.full_message);
            area.innerHTML = `<div class="hist-empty"><span class="hist-empty-icon">⚠️</span>Error al cargar.</div>`;
            return;
        }
        _historyTransactions = data.transactions || [];
        renderHistoryPage();
    }).catch(err => {
        showError('Error de conexión', err.message);
        area.innerHTML = `<div class="hist-empty"><span class="hist-empty-icon">⚠️</span>Error de red.</div>`;
    });
}

/* SVG icons for history list */
function histIcon(type) {
    if (type === 'expense') {
        // Flecha arriba → aumentó la deuda
        return `<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12l7-7 7 7"/></svg>`;
    }
    if (type === 'credit') {
        // Tag/etiqueta → cashback / devolución
        return `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>`;
    }
    // Flecha abajo → pago
    return `<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5"/><path d="M5 12l7 7 7-7"/></svg>`;
}

/* Delete button */
function histDeleteBtn(t, mode) {
    const today   = new Date(); today.setHours(0,0,0,0);
    const txDate  = new Date(t.date+'T00:00:00');
    const diffDays = Math.round((today - txDate) / 86400000);
    const canDel   = diffDays >= -1 && diffDays <= 3;
    const cardId   = document.getElementById('history-card-id').value;

    if (!canDel) {
        const lockSvg = `<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor"><path d="M11 7V5a3 3 0 0 0-6 0v2H3v8h10V7h-2zm-4-2a1 1 0 0 1 2 0v2H7V5z"/></svg>`;
        return mode === 'desktop'
            ? `<button class="btn-locked-hist" title="Solo eliminable los primeros 3 días" disabled>${lockSvg}</button>`
            : `<button class="btn-locked-hist" title="Solo eliminable los primeros 3 días" disabled style="width:28px;height:28px;font-size:11px;">${lockSvg}</button>`;
    }
    const trashSvg = `<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>`;
    return mode === 'desktop'
        ? `<button class="btn-del-hist" onclick="confirmDeleteTransaction(${t.id},${cardId})" title="Eliminar y revertir">${trashSvg}</button>`
        : `<button class="btn-del-hist" onclick="confirmDeleteTransaction(${t.id},${cardId})" title="Eliminar y revertir" style="width:28px;height:28px;">${trashSvg}</button>`;
}

/* Mobile list */
function renderHistMobile(transactions) {
    if (!transactions.length) return '';
    return `<div class="hist-mobile-list">` +
        transactions.map(t => {
            const isExp  = t.row_type === 'expense';
            const isCre  = t.row_type === 'credit';
            const dotCls = isExp ? 'hdot-exp' : (isCre ? 'hdot-cre' : 'hdot-pay');
            const amtCls = isExp ? 'hamt-exp' : (isCre ? 'hamt-cre' : 'hamt-pay');
            const signo  = isExp ? '+' : '-';
            const badgeCls = isExp ? 'hbadge-exp' : (isCre ? 'hbadge-cre' : 'hbadge-pay');
            const badgeLbl = isExp ? 'Gasto' : (isCre ? 'Crédito' : 'Pago');
            const fecha    = new Date(t.date+'T00:00:00').toLocaleDateString('es-DO',{day:'2-digit',month:'2-digit',year:'numeric'});
            const desc     = escapeHtml(t.description || (isExp ? 'Gasto' : (isCre ? 'Crédito/Devolución' : 'Pago de tarjeta')));
            const cat      = t.category_name ? escapeHtml(t.category_name) : (isExp ? 'Sin categoría' : (isCre ? 'Crédito' : 'Pago'));
            const sym      = escapeHtml(t.currency_symbol || '');
            return `
            <div class="hist-item">
                <div class="hist-item-inner">
                    <div class="hist-dot-icon ${dotCls}">${histIcon(t.row_type)}</div>
                    <div class="hist-main">
                        <div class="hist-desc">${desc}</div>
                        <div class="hist-cat">${cat} &middot; <span class="hist-date">${fecha}</span></div>
                    </div>
                    <div class="hist-amount-col">
                        <div class="hist-amt-main ${amtCls}">${signo} ${sym}${fmt(t.amount)}</div>
                        <div style="text-align:right;margin-top:3px;">
                            <span class="hist-type-badge ${badgeCls}">${badgeLbl}</span>
                        </div>
                    </div>
                    <div style="margin-left:8px;flex-shrink:0;">${histDeleteBtn(t, 'mobile')}</div>
                </div>
            </div>`;
        }).join('') + `</div>`;
}

/* Desktop table */
function renderHistDesktop(transactions) {
    if (!transactions.length) return '';
    const rows = transactions.map(t => {
        const isExp    = t.row_type === 'expense';
        const isCre    = t.row_type === 'credit';
        const badgeCls = isExp ? 'hbadge-exp' : (isCre ? 'hbadge-cre' : 'hbadge-pay');
        const badgeLbl = isExp ? 'Gasto' : (isCre ? 'Crédito' : 'Pago');
        const amtCls   = isExp ? 'hamt-exp' : (isCre ? 'hamt-cre' : 'hamt-pay');
        const signo    = isExp ? '+' : '-';
        const fecha    = new Date(t.date+'T00:00:00').toLocaleDateString('es-DO',{day:'2-digit',month:'short',year:'numeric'});
        const desc     = escapeHtml(t.description || (isExp ? '—' : (isCre ? 'Crédito/Devolución' : 'Pago de tarjeta')));
        const cat      = t.category_name ? escapeHtml(t.category_name) : '—';
        const sym      = escapeHtml(t.currency_symbol || '');
        const balAfter = parseFloat(t.balance_after||0).toLocaleString('es-DO',{minimumFractionDigits:2});
        return `<tr>
            <td style="white-space:nowrap;color:var(--cf-faint);font-size:12px;">${fecha}</td>
            <td class="hist-tbl-desc">${desc}</td>
            <td style="font-size:12px;color:var(--cf-ink-2);">${cat}</td>
            <td><span class="hist-tbl-badge ${badgeCls}">${badgeLbl}</span></td>
            <td class="hist-tbl-amt ${amtCls}">${signo} ${sym} ${fmt(t.amount)}</td>
            <td class="hist-tbl-muted" style="white-space:nowrap;">${escapeHtml(t.balance_symbol || t.currency_symbol || '')} ${balAfter}</td>
            <td>${histDeleteBtn(t, 'desktop')}</td>
        </tr>`;
    }).join('');

    return `<div class="hist-desktop-wrap">
        <div class="hist-desktop-card">
            <div style="overflow-x:auto;">
                <table class="hist-table">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Descripción</th>
                            <th>Categoría</th>
                            <th>Tipo</th>
                            <th>Monto</th>
                            <th>Balance</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>
        </div>
    </div>`;
}

/* Render page */
function renderHistoryPage() {
    const area    = document.getElementById('hist-content-area');
    const pagDiv  = document.getElementById('history-pagination');
    const recInfo = document.getElementById('hist-records-info');

    if (_historyTransactions.length === 0) {
        area.innerHTML = `<div class="hist-empty">
            <span class="hist-empty-icon">📭</span>
            No hay transacciones que coincidan con los filtros.
        </div>`;
        pagDiv.innerHTML    = '';
        recInfo.textContent = 'Sin resultados';
        return;
    }

    const totalPages = Math.ceil(_historyTransactions.length / HISTORY_PAGE_SIZE);
    const start      = (_historyPage - 1) * HISTORY_PAGE_SIZE;
    const end        = Math.min(start + HISTORY_PAGE_SIZE, _historyTransactions.length);
    const pageTx     = _historyTransactions.slice(start, end);

    area.innerHTML = renderHistMobile(pageTx) + renderHistDesktop(pageTx);
    recInfo.textContent = `Mostrando ${start+1}–${end} de ${_historyTransactions.length} transacción(es)`;

    if (totalPages <= 1) { pagDiv.innerHTML = ''; return; }

    const prev = _historyPage - 1;
    const next = _historyPage + 1;
    let pHtml  = '';
    pHtml += `<button class="hpag-btn ${_historyPage<=1?'disabled':''}" onclick="changeHistoryPage(1)">«</button>`;
    pHtml += `<button class="hpag-btn ${_historyPage<=1?'disabled':''}" onclick="changeHistoryPage(${prev})">‹</button>`;
    const st = Math.max(1, _historyPage - 2);
    const en = Math.min(totalPages, _historyPage + 2);
    if (st > 1) pHtml += `<button class="hpag-btn disabled">…</button>`;
    for (let i = st; i <= en; i++) {
        pHtml += `<button class="hpag-btn ${i===_historyPage?'active':''}" onclick="changeHistoryPage(${i})">${i}</button>`;
    }
    if (en < totalPages) pHtml += `<button class="hpag-btn disabled">…</button>`;
    pHtml += `<button class="hpag-btn ${_historyPage>=totalPages?'disabled':''}" onclick="changeHistoryPage(${next})">›</button>`;
    pHtml += `<button class="hpag-btn ${_historyPage>=totalPages?'disabled':''}" onclick="changeHistoryPage(${totalPages})">»</button>`;
    pagDiv.innerHTML = pHtml;
}

function changeHistoryPage(page) {
    const totalPages = Math.ceil(_historyTransactions.length / HISTORY_PAGE_SIZE);
    if (page < 1 || page > totalPages) return;
    _historyPage = page;
    renderHistoryPage();
    document.getElementById('hist-content-area').scrollIntoView({ behavior:'smooth', block:'nearest' });
}

function confirmDeleteTransaction(txId, cardId) {
    Swal.fire({
        title:'¿Eliminar transacción?',
        html:`Esta acción <strong>revertirá los balances</strong> de la tarjeta y cuenta de origen.<br><br>¿Continuar?`,
        icon:'warning', showCancelButton:true,
        confirmButtonColor:'#d33', cancelButtonText:'Cancelar', confirmButtonText:'Sí, eliminar y revertir',
    }).then(result => {
        if (!result.isConfirmed) return;
        ajaxPost({ action:'delete_card_transaction', transaction_id:txId, card_id:cardId })
            .then(data => {
                if (!data.success) { showError(data.message, data.full_message); return; }
                showSuccess(data.message);
                _historyTransactions = _historyTransactions.filter(t => t.id != txId);
                const totalPages = Math.ceil(_historyTransactions.length / HISTORY_PAGE_SIZE);
                if (_historyPage > totalPages && totalPages > 0) _historyPage = totalPages;
                renderHistoryPage();
                loadCards();
            })
            .catch(err => showError('Error de red al eliminar.', err.message));
    });
}

/* ============================================
   INICIO
   ============================================ */
loadCards();

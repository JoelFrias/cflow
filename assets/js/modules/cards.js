/* Literal JS seguro para usar dentro de onclick="...": JSON + escape de atributo HTML */
function jsArg(s) { return CF.jsArg(s); }
// assets/js/modules/cards.js — extraído de views/modules/cards.php (sin cambios de lógica).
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
function showError(message, fullMessage = null) { CF.error(message, fullMessage || undefined, { tag: 'Cards' }); }
function showSuccess(message) { CF.success(message); }
function fmt(n) { return CF.fmt(n); }
function escapeHtml(str) { return CF.esc(str); }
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
let _cycleReady = false;   // false mientras no esté corrida la migración de las fechas
let _openCardId = null;    // pantallas grandes: la tarjeta con la información desplegada
let _colorReady = false;   // false mientras no esté corrida la migración del color
// en el orden de .cc-color-N (cards.css)
const COLOR_NAMES = ['Azul','Turquesa','Morado','Gris','Vino','Negro','Rojo','Naranja','Verde','Dorado','Rosa','Celeste'];
const cardColor = card => Number(card.color) || card.id % 5 + 1;   // sin elegir: uno automático

const STATUS = {
    danger: { cls:'danger', icon:'fa-circle-exclamation' },
    warn:   { cls:'warn',   icon:'fa-clock' },
    info:   { cls:'info',   icon:'fa-calendar-day' },
    ok:     { cls:'ok',     icon:'fa-circle-check' },
};
const MONTHS = ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'];
const fmtDay = d => `${Number(d.slice(8, 10))} ${MONTHS[Number(d.slice(5, 7)) - 1]}`;
const inDays = n => n === 0 ? 'hoy' : n === 1 ? 'mañana' : n > 1 ? `en ${n} días` : n === -1 ? 'ayer' : `hace ${-n} días`;
function amounts(a) {
    const parts = [];
    if (a.DOP > 0) parts.push('RD$ ' + fmt(a.DOP));
    if (a.USD > 0) parts.push('US$ ' + fmt(a.USD));
    return parts.join(' · ') || 'RD$ ' + fmt(0);
}

function buildUsage(card, cur, symbol) {
    const limit = parseFloat(card['credit_limit_' + cur]) || 0;
    if (!limit) return '';
    const debt = parseFloat(card['balance_' + cur]);
    const pct  = Math.max(0, Math.min(100, debt / limit * 100));
    const cls  = pct > 90 ? 'is-full' : pct > 70 ? 'is-high' : '';
    return `<div class="cc-usage">
        <div class="cc-usage-text"><span>Disponible ${symbol} ${fmt(limit - debt)}</span><span>de ${fmt(limit)}</span></div>
        <div class="cc-track"><div class="cc-fill ${cls}" style="width:${pct}%"></div></div>
    </div>`;
}

/* La «tarjeta plástica»: nombre, deuda y disponible */
/* $desplegable: en pantallas grandes la tarjeta se toca para ver su información */
function buildCardFace(card, desplegable = false) {
    const credit = card.type === 'credit_card';
    const open   = card.id == _openCardId;
    // cerrada no se ve el aviso de abajo: lo urgente va escrito en la propia tarjeta
    const status = card.cycle?.status;
    const flag   = !desplegable ? '' : status === 'overdue' ? '<span class="cc-flag is-late">Pago vencido</span>'
        : status === 'due_soon' ? `<span class="cc-flag is-near">Vence ${inDays(card.cycle.days_to_pay)}</span>` : '';
    return `<div class="cc-face cc-color-${cardColor(card)}">
        ${desplegable ? `<button class="cc-open" onclick="setOpenCard(${open ? 'null' : card.id})" aria-expanded="${open}"
            aria-controls="card-panel-${card.id}" aria-label="Ver la información de ${escapeHtml(card.name)}"></button>` : ''}
        <div class="cc-face-top">
            <span class="cc-chip" aria-hidden="true"></span>
            <span class="cc-kind">${credit ? 'Crédito' : 'Débito'}</span>
            ${flag}
            <button class="cc-edit" onclick="openEditModal(${card.id})" title="Editar tarjeta" aria-label="Editar ${escapeHtml(card.name)}">
                <i class="fas fa-pencil-alt" aria-hidden="true"></i>
            </button>
            ${desplegable ? '<i class="fas fa-chevron-down cc-chevron" aria-hidden="true"></i>' : ''}
        </div>
        <div class="cc-name">${escapeHtml(card.name)}</div>
        <div class="cc-debts">
            <div><small>Debes en pesos</small><b>RD$ ${fmt(card.balance_dop)}</b></div>
            <div><small>Debes en dólares</small><b>US$ ${fmt(card.balance_usd)}</b></div>
        </div>
        ${buildUsage(card, 'dop', 'RD$')}${buildUsage(card, 'usd', 'US$')}
    </div>`;
}

/* Lo más urgente del pago, en una línea */
function buildCardStatus(card) {
    const line = (level, text) => `<div class="cc-status cc-status-${STATUS[level].cls}">
        <i class="fas ${STATUS[level].icon}" aria-hidden="true"></i><span>${escapeHtml(text)}</span></div>`;
    const cycle = card.cycle;
    if (!cycle) return '';
    let html = cycle.messages.map(m => line(m.level, m.text)).join('');
    if (cycle.status === 'pending') html = line('info', `Paga ${amounts(cycle.statement.pending)} antes del ${fmtDay(cycle.pay_by)}.`) + html;
    if (cycle.status === 'ok') html = line('ok', 'Al día: no hay nada pendiente del último corte.') + html;
    return html;
}

/* Fechas y balance al corte */
function buildCardCycle(card) {
    if (card.type !== 'credit_card' || !_cycleReady) return '';
    const c = card.cycle;
    if (!c) {
        return `<div class="cc-nodates">
            <p>Agrega el día de corte y el de pago para ver el balance al corte y recibir avisos.</p>
            <button class="card-action-btn" onclick="openEditModal(${card.id})"><i class="fas fa-calendar-plus"></i> Agregar fechas</button>
        </div>`;
    }
    const date = (label, day, days, urgent) => `<div class="cc-date ${urgent}">
        <small>${label}</small><b>${fmtDay(day)}</b><span>${inDays(days)}</span></div>`;
    const row = (label, value, strong) => `<div class="cc-row ${strong || ''}"><span>${label}</span><b>${value}</b></div>`;
    const s = c.statement;
    const owes = s && (s.pending.DOP > 0 || s.pending.USD > 0);
    return `<div class="cc-dates">
            ${date('Próximo corte', c.next_cut, c.days_to_cut, '')}
            ${date('Fecha límite de pago', c.pay_by, c.days_to_pay, c.status === 'overdue' ? 'is-late' : c.status === 'due_soon' ? 'is-near' : '')}
        </div>
        <div class="cc-statement">
            ${s ? row(`Balance al corte del ${fmtDay(s.cut)}`, amounts(s.balance))
                + row('Pagado y devuelto desde el corte', amounts(s.paid))
                + row('Pendiente del corte', amounts(s.pending), owes ? 'is-owed' : 'is-clear')
              : row('Balance al corte', `Se calcula el ${fmtDay(c.next_cut)}`)}
            ${row('Consumo desde el último corte', amounts(c.spent))}
        </div>`;
}

function buildCardActions(card) {
    const canDelete = parseFloat(card.balance_usd) === 0 && parseFloat(card.balance_dop) === 0;
    const button = (cls, icon, label, call) => `<button class="card-action-btn ${cls}" onclick="${call}">
        <i class="fas ${icon}" aria-hidden="true"></i><span>${label}</span></button>`;
    return `<div class="card-actions-row">
        ${button('btn-pay', 'fa-money-bill-wave', 'Pagar', `openPayModal(${card.id})`)}
        ${button('btn-expense', 'fa-plus', 'Gasto', `openExpenseModal(${card.id})`)}
        ${button('btn-credit', 'fa-tag', 'Crédito', `openCreditModal(${card.id})`)}
        ${button('', 'fa-history', 'Historial', `openHistoryModal(${card.id},${jsArg(card.name)})`)}
        ${canDelete ? button('btn-remove', 'fa-trash', 'Eliminar', `confirmDelete(${card.id},${jsArg(card.name)})`) : ''}
    </div>
    <a class="cc-report-link" href="?module=cards&id=${Number(card.id)}">
        <span><i class="fas fa-chart-column" aria-hidden="true"></i> Movimientos y gráficas</span>
        <i class="fas fa-chevron-right" aria-hidden="true"></i>
    </a>`;
}

/* Selector de día: una cuadrícula como un calendario, solo con números */
function syncDayButtons() {
    document.querySelectorAll('[data-day-for]').forEach(button => {
        const value = document.getElementById(button.dataset.dayFor).value;
        button.textContent = value ? `Día ${value}` : 'Elegir día';
        button.classList.toggle('is-empty', !value);
    });
}
function closeDayGrids() {
    document.querySelectorAll('.cc-daygrid').forEach(grid => grid.classList.add('d-none'));
    document.querySelectorAll('[data-day-for]').forEach(button => {
        button.classList.remove('is-open');
        button.setAttribute('aria-expanded', 'false');
    });
}

/* ============================================
   SUMMARY STRIP
   ============================================ */
function renderSummaryStrip(data) {
    // la fecha de pago más cercana entre las tarjetas que tienen algo pendiente
    const next = data.cards.map(c => c.cycle).filter(c => c && c.status !== 'ok').map(c => c.pay_by).sort()[0];
    document.getElementById('sum-count').textContent = data.cards.length;
    document.getElementById('sum-dop').textContent   = 'RD$ ' + fmt(data.total_balance_dop);
    document.getElementById('sum-usd').textContent   = 'US$ ' + fmt(data.total_balance_usd);
    const nextEl = document.getElementById('sum-next');
    nextEl.textContent = next ? fmtDay(next) : '—';
    nextEl.classList.toggle('is-danger', data.cards.some(c => c.cycle?.status === 'overdue'));
}

/* ============================================
   ALERTAS GLOBALES
   ============================================ */
function renderAlerts(data) {
    // pagos vencidos o por vencer de cualquier tarjeta (los de cada una salen también en ella)
    let html = data.cards.flatMap(c => (c.cycle?.messages || []).filter(m => m.level === 'danger')
        .map(m => `<div class="alert alert-danger py-2" role="alert"><i class="fas fa-circle-exclamation"></i> <strong>${escapeHtml(c.name)}:</strong> ${escapeHtml(m.text)}</div>`)).join('');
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
            ${buildCardFace(card)}${buildCardStatus(card)}${buildCardActions(card)}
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
        `<div class="card-desktop-item ${card.id == _openCardId ? 'is-open' : ''}" id="card-item-${card.id}" data-card="${card.id}">
            ${buildCardFace(card, true)}
            <div class="cc-panel" id="card-panel-${card.id}" ${card.id == _openCardId ? '' : 'hidden'}>
                ${buildCardStatus(card)}${buildCardCycle(card)}${buildCardActions(card)}
            </div>
        </div>`
    ).join('');
}

/* Despliega la información de una tarjeta (o ninguna), encima de lo que haya debajo */
function setOpenCard(id) {
    _openCardId = id;
    document.querySelectorAll('.card-desktop-item').forEach(item => {
        const open   = item.dataset.card == id;
        const button = item.querySelector('.cc-open');
        item.classList.toggle('is-open', open);
        item.querySelector('.cc-panel').hidden = !open;
        button.setAttribute('aria-expanded', String(open));
        button.setAttribute('onclick', `setOpenCard(${open ? 'null' : item.dataset.card})`);
        if (open) item.querySelector('.cc-panel').scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    });
}
// se cierra al tocar fuera o con Esc (pero no al usar las ventanas que se abren desde ella)
document.addEventListener('click', e => {
    if (_openCardId === null || !e.target.isConnected) return;
    if (!e.target.closest('.card-desktop-item, .modal, .swal2-container')) setOpenCard(null);
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && _openCardId !== null && !document.querySelector('.modal.show, .swal2-container')) setOpenCard(null);
});

/* ============================================
   PANEL DETALLE MÓVIL
   ============================================ */
function renderMobileDetailPanel(card) {
    document.getElementById('tab-cycle').innerHTML = buildCardCycle(card)
        || `<div class="detail-row"><span class="dl">${card.type === 'debit_card'
            ? 'Las tarjetas de débito no tienen corte ni fecha de pago.' : 'Las fechas de corte y pago estarán disponibles pronto.'}</span></div>`;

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
                const style = isExp ? 'color:var(--cf-danger)' : (isCre ? 'color:var(--credit-mid)' : 'color:var(--success-mid)');
                const badgeCls = isExp ? 'tx-gasto' : (isCre ? 'tx-credito' : 'tx-pago');
                const badgeLbl = isExp ? 'Gasto' : (isCre ? 'Crédito' : 'Pago');
                const fecha = new Date(t.date+'T00:00:00').toLocaleDateString('es-DO',{day:'numeric',month:'short'});
                // espacio que no se parte: «RD$ 497.20» baja entero a la línea siguiente
                const desc  = escapeHtml(t.description||(t.row_type==='payment'?'Pago de tarjeta':'')).replace(/(RD\$|US\$|\$) +(?=\d)/g, '$1\u00a0');
                return `<div class="tx-row">
                    <div class="tx-main">
                        <div class="tx-meta">${desc || badgeLbl}</div>
                        <div class="tx-date">${fecha}</div>
                    </div>
                    <div class="tx-side">
                        <div class="tx-amount" style="${style}">${signo}\u00a0${t.currency_symbol||''}\u00a0${fmt(t.amount)}</div>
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
    ['tab-cycle','tab-history'].forEach(id => {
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
            _cycleReady       = !!data.cycle_ready;
            _colorReady       = !!data.color_ready;
            document.querySelectorAll('.cc-dates-fields').forEach(el => el.classList.toggle('d-none', !_cycleReady));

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
    const type     = 'credit_card';
    const cutDay   = document.getElementById('card-cut-day').value;
    const dueDay   = document.getElementById('card-due-day').value;
    const limitUsd = document.getElementById('card-limit-usd').value;
    const limitDop = document.getElementById('card-limit-dop').value;
    const iniUsd   = document.getElementById('card-initial-usd').value;
    const iniDop   = document.getElementById('card-initial-dop').value;
    if (!name) { showError('El nombre de la tarjeta es obligatorio.'); return; }
    if (parseFloat(iniUsd) < 0 || parseFloat(iniDop) < 0) { showError('La deuda actual no puede ser negativa.'); return; }

    if (!cutDay !== !dueDay) { showError('Indica las dos fechas (corte y pago), o deja ambas vacías.'); return; }

    setLoading('btn-create-card','btn-create-card-text','btn-create-card-spinner',true);
    ajaxPost({ action:'create_card', name, type, credit_limit_usd:limitUsd, credit_limit_dop:limitDop, initial_usd:iniUsd, initial_dop:iniDop, cut_day:cutDay, due_day:dueDay })
        .then(data => {
            if (!data.success) { showError(data.message, data.full_message); return; }
            showSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('createCardModal')).hide();
            document.getElementById('card-name').value = '';
            document.getElementById('card-limit-usd').value = '';
            document.getElementById('card-limit-dop').value = '';
            document.getElementById('card-initial-usd').value = '';
            document.getElementById('card-initial-dop').value = '';
            document.getElementById('card-cut-day').value = '';
            document.getElementById('card-due-day').value = '';
            syncDayButtons();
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
    const isDebit = card.type === 'debit_card';
    document.getElementById('edit-type-wrap').classList.toggle('d-none', !isDebit);
    document.getElementById('edit-card-cut-day').value    = card.cut_day || '';
    document.getElementById('edit-card-due-day').value    = card.due_day || '';
    closeDayGrids();
    syncDayButtons();
    // vacío = automático: se marca el que se ve, pero no se guarda mientras no se toque otro
    document.getElementById('edit-card-color').value = card.color || '';
    document.getElementById('edit-color-wrap').classList.toggle('d-none', !_colorReady);
    markColor(cardColor(card));
    document.querySelector('#editCardModal .cc-dates-fields').classList.toggle('d-none', isDebit || !_cycleReady);

    // al pasar una de débito a crédito aparecen las fechas
    document.getElementById('edit-card-type').onchange = e =>
        document.querySelector('#editCardModal .cc-dates-fields').classList.toggle('d-none', e.target.value !== 'credit_card' || !_cycleReady);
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
    const cutDay   = document.getElementById('edit-card-cut-day').value;
    const dueDay   = document.getElementById('edit-card-due-day').value;
    const color    = document.getElementById('edit-card-color').value;

    if (type === 'credit_card' && !cutDay !== !dueDay) { showError('Indica las dos fechas (corte y pago), o deja ambas vacías.'); return; }
    if (!name) { showError('El nombre de la tarjeta es obligatorio.'); return; }

    setLoading('btn-save-edit-card','btn-edit-card-text','btn-edit-card-spinner',true);
    ajaxPost({ action:'edit_card', card_id:cardId, name, type, credit_limit_usd:limitUsd, credit_limit_dop:limitDop, cut_day:cutDay, due_day:dueDay, color })
        .then(data => {
            if (!data.success) { showError(data.message, data.full_message); return; }
            showSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('editCardModal')).hide();
            loadCards();
        })
        .catch(err => showError('Error de red al guardar los cambios.', err.message))
        .finally(() => setLoading('btn-save-edit-card','btn-edit-card-text','btn-edit-card-spinner',false));
});

/* Fila deslizable de colores */
function markColor(selected) {
    document.querySelectorAll('#edit-colors .cc-swatch').forEach(s => s.setAttribute('aria-pressed', String(Number(s.dataset.color) === selected)));
}
document.getElementById('edit-colors').innerHTML = COLOR_NAMES.map((name, i) =>
    `<button type="button" class="cc-swatch cc-color-${i + 1}" data-color="${i + 1}" title="${name}" aria-label="Color ${name}" aria-pressed="false"></button>`).join('');
document.getElementById('edit-colors').addEventListener('click', e => {
    const swatch = e.target.closest('.cc-swatch');
    if (!swatch) return;
    document.getElementById('edit-card-color').value = swatch.dataset.color;
    markColor(Number(swatch.dataset.color));
});
// al abrir, la fila queda con el color actual a la vista
document.getElementById('editCardModal').addEventListener('shown.bs.modal', () => {
    const row = document.getElementById('edit-colors'), current = row.querySelector('[aria-pressed="true"]');
    if (current) row.scrollLeft = current.offsetLeft - row.offsetLeft - (row.clientWidth - current.offsetWidth) / 2;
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
        const balAfter = CF.fmt(t.balance_after||0);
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
syncDayButtons();
document.querySelectorAll('.cc-daygrid').forEach(grid => {
    grid.innerHTML = '<span class="cc-daytitle"></span>'
        + Array.from({ length: 31 }, (_, i) => `<button type="button" data-n="${i + 1}">${i + 1}</button>`).join('')
        + '<button type="button" class="cc-daynone" data-n="">Quitar</button>';
    grid.addEventListener('click', e => {
        const day = e.target.closest('[data-n]');
        if (!day) return;
        const input = document.getElementById(grid.dataset.target);
        input.value = day.dataset.n;
        closeDayGrids();
        syncDayButtons();
        document.querySelector(`[data-day-for="${input.id}"]`).focus();
    });
});
document.querySelectorAll('[data-day-for]').forEach(button => button.addEventListener('click', () => {
    const grid   = document.getElementById(button.getAttribute('aria-controls'));
    const reopen = !button.classList.contains('is-open');       // tocar el que está abierto lo cierra
    closeDayGrids();
    if (!reopen) return;
    const value = document.getElementById(button.dataset.dayFor).value;
    grid.dataset.target = button.dataset.dayFor;
    grid.querySelector('.cc-daytitle').textContent = button.dataset.dayFor.includes('cut')
        ? '¿Qué día corta la tarjeta?' : '¿Hasta qué día puedes pagar?';
    grid.querySelectorAll('[data-n]').forEach(d => d.setAttribute('aria-pressed', String(value !== '' && d.dataset.n === value)));
    grid.classList.remove('d-none');
    button.classList.add('is-open');
    button.setAttribute('aria-expanded', 'true');
    grid.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
}));
['createCardModal', 'editCardModal'].forEach(id => document.getElementById(id).addEventListener('hidden.bs.modal', closeDayGrids));

// Aviso de débito: la «x» lo cierra para siempre (prefs.js lo recuerda en la cuenta)
const debitNote = document.getElementById('debit-note');
if (debitNote) {
    const closed = CFPrefs.get('closed') || [];
    if (closed.includes('debit_card')) debitNote.remove();
    else debitNote.querySelector('.cc-note-close').addEventListener('click', () => {
        debitNote.remove();
        CFPrefs.set('closed', [...closed, 'debit_card'], 'close_note', { note: 'debit_card' });
    });
}
loadCards();

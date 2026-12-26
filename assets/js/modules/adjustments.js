// assets/js/modules/adjustments.js — Ajustes de saldos (cuentas y tarjetas)
(function () {
    const URL_ = 'ajax/adjustments.php';
    const TYPE_LABEL = { cash: 'Efectivo', bank: 'Banco', wallet: 'Billetera', debit_card: 'Tarjeta de débito', credit_card: 'Tarjeta de crédito' };
    const SYM = { DOP: 'RD$', USD: 'US$' };

    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    const money = (n, cur) => `${SYM[cur] || ''} ${Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`.trim();
    const dmy = d => String(d).split('-').reverse().join('/');
    const toast = (icon, msg) => Swal.fire({ toast: true, position: 'top-start', icon, title: msg, showConfirmButton: false, timer: 3500, timerProgressBar: true });

    let data = { accounts: [], cards: [], history: [] };
    let target = null;      // { kind: 'account'|'card', id }
    let saving = false;

    async function post(body) {
        return cfJson(URL_, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams(body) });
    }

    /* ── Carga y pintado ───────────────────────────────── */
    async function load() {
        try {
            data = await post({ action: 'get_data' });
            render();
        } catch (e) {
            cfShowError('ad-accounts', 'No se pudieron cargar los datos.', e.message, load);
            $('ad-cards').innerHTML = ''; $('ad-history').innerHTML = '';
        }
    }

    function render() {
        $('ad-st-acc').textContent  = data.accounts.length;
        $('ad-st-card').textContent = data.cards.length;
        $('ad-st-hist').textContent = data.history.length;

        $('ad-accounts').innerHTML = data.accounts.length ? data.accounts.map(a => `
            <div class="ad-row">
                <div class="ad-main">
                    <div class="ad-name">${esc(a.name)}</div>
                    <div class="ad-sub">${esc(TYPE_LABEL[a.type] || a.type)} · ${esc(a.currency_code)}</div>
                </div>
                <div class="ad-amt"><small>Saldo</small>${money(a.balance, a.currency_code)}</div>
                <button type="button" class="ad-btn is-primary" data-kind="account" data-id="${a.id}"><i class="fas fa-sliders-h"></i> Ajustar</button>
            </div>`).join('')
            : cfEmpty('fa-wallet', 'No tienes cuentas para ajustar.');

        $('ad-cards').innerHTML = data.cards.length ? data.cards.map(c => `
            <div class="ad-row">
                <div class="ad-main">
                    <div class="ad-name">${esc(c.name)}</div>
                    <div class="ad-sub">${esc(TYPE_LABEL[c.type] || c.type)}</div>
                </div>
                <div class="ad-amts">
                    <div class="ad-amt"><small>Deuda US$</small>${money(c.balance_usd, 'USD')}</div>
                    <div class="ad-amt"><small>Deuda RD$</small>${money(c.balance_dop, 'DOP')}</div>
                </div>
                <button type="button" class="ad-btn is-primary" data-kind="card" data-id="${c.id}"><i class="fas fa-sliders-h"></i> Ajustar deuda</button>
            </div>`).join('')
            : cfEmpty('fa-credit-card', 'No tienes tarjetas para ajustar.');

        $('ad-history').innerHTML = data.history.length ? data.history.map(h => {
            const up = h.is_card ? h.delta < 0 : h.delta > 0;     // para el usuario: "mejora" su situación
            const sign = h.delta > 0 ? '+' : '−';
            return `
            <div class="ad-row">
                <div class="ad-main">
                    <div class="ad-name">${esc(h.account_name)}</div>
                    <div class="ad-sub">${dmy(h.date)} · ${h.is_card ? 'Deuda de tarjeta' : 'Saldo'} ${esc(h.currency)}${h.description ? ' · ' + esc(h.description) : ''}</div>
                </div>
                <div class="ad-delta ${up ? 'up' : 'down'}">${h.is_card ? 'Deuda ' : ''}${sign}${money(Math.abs(h.delta), h.currency)}</div>
                <button type="button" class="ad-btn is-danger" data-revert="${h.id}"><i class="fas fa-undo"></i> Revertir</button>
            </div>`;
        }).join('')
            : cfEmpty('fa-sliders-h', 'Aún no has hecho ajustes de saldo.');
    }

    /* ── Modal de ajuste ───────────────────────────────── */
    function current() {
        if (!target) return { value: 0, cur: 'DOP' };
        if (target.kind === 'account') {
            const a = data.accounts.find(x => String(x.id) === String(target.id));
            return { value: parseFloat(a.balance), cur: a.currency_code, name: a.name };
        }
        const c = data.cards.find(x => String(x.id) === String(target.id));
        const cur = $('adj-currency').value;
        return { value: parseFloat(cur === 'USD' ? c.balance_usd : c.balance_dop), cur, name: c.name };
    }

    function refreshModal() {
        const c = current();
        const card = target.kind === 'card';
        $('adj-current').textContent = money(c.value, c.cur);
        $('adj-current-label').textContent = card ? 'Deuda actual en el sistema' : 'Saldo actual en el sistema';
        $('adj-new-label').textContent = card ? `Deuda real (${SYM[c.cur]})` : `Saldo real (${SYM[c.cur]})`;
        updateDiff();
    }

    function updateDiff() {
        const c = current(), card = target.kind === 'card';
        const raw = $('adj-new').value;
        const el = $('adj-diff');
        if (raw === '' || !isFinite(parseFloat(raw))) { el.textContent = ''; return; }
        const d = Math.round((parseFloat(raw) - c.value) * 100) / 100;
        if (d === 0) { el.style.color = 'var(--cf-faint)'; el.textContent = 'Igual al actual: no hay nada que ajustar.'; return; }
        const good = card ? d < 0 : d > 0;
        el.style.color = good ? 'var(--cf-green-ink)' : 'var(--cf-red-ink)';
        el.textContent = card
            ? (d > 0 ? `La deuda sube ${money(d, c.cur)}` : `La deuda baja ${money(-d, c.cur)}`)
            : (d > 0 ? `+${money(d, c.cur)} (ajuste a favor)` : `−${money(-d, c.cur)} (ajuste en contra)`);
    }

    function openModal(kind, id) {
        target = { kind, id };
        const card = kind === 'card';
        const c = card ? data.cards.find(x => String(x.id) === String(id)) : data.accounts.find(x => String(x.id) === String(id));
        $('adj-title').textContent = (card ? 'Ajustar deuda · ' : 'Ajustar saldo · ') + c.name;
        $('adj-currency-div').classList.toggle('d-none', !card);
        if (card) $('adj-currency').value = parseFloat(c.balance_usd) > 0 && !(parseFloat(c.balance_dop) > 0) ? 'USD' : 'DOP';
        $('adj-new').value = '';
        $('adj-note').value = '';
        $('adj-date').value = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
        refreshModal();
        bootstrap.Modal.getOrCreateInstance($('adjModal')).show();
        setTimeout(() => $('adj-new').focus(), 350);
    }

    function setSaving(on) {
        saving = on;
        $('adj-save').disabled = on;
        $('adj-save-spinner').classList.toggle('d-none', !on);
        $('adj-save-text').textContent = on ? 'Guardando…' : 'Guardar ajuste';
    }

    async function save() {
        if (saving || !target) return;
        const raw = $('adj-new').value;
        const v = parseFloat(raw);
        if (raw === '' || !isFinite(v) || v < 0) { toast('error', 'Escribe un monto válido (0 o mayor).'); return; }
        if (!$('adj-date').value) { toast('error', 'Indica la fecha del ajuste.'); return; }
        setSaving(true);
        try {
            const base = { date: $('adj-date').value, note: $('adj-note').value.trim() };
            const r = target.kind === 'account'
                ? await post({ action: 'adjust_account', account_id: target.id, new_balance: raw, ...base })
                : await post({ action: 'adjust_card', card_id: target.id, currency: $('adj-currency').value, new_debt: raw, ...base });
            bootstrap.Modal.getInstance($('adjModal'))?.hide();
            toast('success', r.message);
            await load();
        } catch (e) {
            toast('error', e.message);
        } finally {
            setSaving(false);
        }
    }

    function revert(id) {
        Swal.fire({
            title: '¿Revertir este ajuste?',
            text: 'El saldo (o la deuda) volverá a como estaba antes de este ajuste.',
            icon: 'warning', showCancelButton: true,
            confirmButtonText: 'Sí, revertir', cancelButtonText: 'Cancelar', confirmButtonColor: '#dc2626',
        }).then(async r => {
            if (!r.isConfirmed) return;
            try { const res = await post({ action: 'revert', id }); toast('success', res.message); await load(); }
            catch (e) { toast('error', e.message); }
        });
    }

    /* ── Eventos ───────────────────────────────────────── */
    document.addEventListener('click', e => {
        const b = e.target.closest('[data-kind]');
        if (b && b.closest('.ad-list')) { openModal(b.dataset.kind, b.dataset.id); return; }
        const r = e.target.closest('[data-revert]');
        if (r) revert(r.dataset.revert);
    });
    $('adj-new').addEventListener('input', updateDiff);
    $('adj-new').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); save(); } });
    $('adj-currency').addEventListener('change', refreshModal);
    $('adj-save').addEventListener('click', save);

    load();
})();

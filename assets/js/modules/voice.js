// assets/js/modules/voice.js — Registrar por voz (views/modules/voice.php). La nota la interpreta voice-parser.js; aquí
// se revisa, se corrige y se guarda usando los mismos endpoints (y validaciones) que los formularios de siempre.
(() => {
    const el = id => document.getElementById(id);
    const text = el('voz-text'), list = el('voz-list'), footer = el('voz-footer'), saveBtn = el('voz-save');

    const KINDS = { expense: 'Gasto', income: 'Ingreso', transfer: 'Transferencia', card: 'Gasto tarjeta', card_credit: 'Devolución' };
    const ICONS = { expense: 'fa-arrow-down', income: 'fa-arrow-up', transfer: 'fa-exchange-alt', card: 'fa-credit-card', card_credit: 'fa-undo', card_payment: 'fa-credit-card' };
    let data = null, items = [], saving = false;

    // ── Dictado ─────────────────────────────────────────────────────────────
    // En iPhone/iPad el reconocimiento de Safari falla en la app instalada: se usa el micrófono del teclado.
    const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    const mic = el('voz-mic');
    if (isIOS) {
        el('voz-hint').textContent = 'Toca el cuadro, pulsa el micrófono del teclado y habla. Nada se guarda hasta que lo confirmes.';
    } else if (Recognition) {
        let rec = null;
        const label = on => {
            mic.classList.toggle('is-on', on);
            mic.querySelector('span').textContent = on ? 'Detener' : 'Hablar';
        };
        mic.hidden = false;
        mic.addEventListener('click', () => {
            if (rec) { rec.stop(); return; }
            const before = text.value.trim();
            let heard = '', failed = false;
            rec = new Recognition();
            rec.lang = 'es-DO';
            rec.continuous = true;
            rec.interimResults = true;
            rec.onresult = e => {
                heard = Array.from(e.results, r => r[0].transcript.trim()).join('. ');
                text.value = [before, heard].filter(Boolean).join('. ');
            };
            rec.onerror = e => {
                failed = true;
                CF.error(e.error === 'not-allowed' ? 'Permite el micrófono en el navegador para poder hablar.'
                    : e.error === 'no-speech' ? 'No se escuchó nada. Intenta otra vez.'
                    : 'El navegador no pudo escuchar. Puedes escribirlo.', e.error, { tag: 'Voice' });
            };
            rec.onend = () => { rec = null; label(false); if (heard && !failed) review(); };
            rec.start();
            label(true);
        });
    }

    // ── Datos de la persona ─────────────────────────────────────────────────
    async function getJSON(url, options) {
        const res = await fetch(url, options);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'No se pudieron cargar tus cuentas.');
        return json;
    }

    async function load() {
        if (data) return data;
        const [form, cards] = await Promise.all([
            getJSON('ajax/transactions.php?action=get_form_data'),
            getJSON('ajax/cards.php', { method: 'POST', body: new URLSearchParams({ action: 'get_cards' }) }),
        ]);
        data = { accounts: form.accounts, cards: cards.cards, incomeCategories: form.income_categories, expenseCategories: form.expense_categories };
        return data;
    }

    // ── Revisión ────────────────────────────────────────────────────────────
    async function review() {
        const note = text.value.trim();
        if (!note) { CF.error('Di o escribe lo que quieres registrar.'); return; }
        if (items.some(i => i.status === 'unknown')) { CF.error('Resuelve primero el movimiento que quedó sin confirmar.'); return; }
        try {
            await load();
        } catch (e) {
            CF.error(e.message, e, { tag: 'Voice' });
            return;
        }
        items = CFVoice.parse(note, { today: CF.today(), ...data }).map(i => ({ ...i, equivalent: null, status: 'pending', message: '' }));
        if (!items.length) CF.error('No encontré ningún movimiento. Di el monto y en qué fue, por ejemplo «gasté 500 en comida».');
        render();
        list.firstElementChild?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    const usesCard    = i => i.kind === 'card' || i.kind === 'card_credit';
    const usesIncome  = i => i.kind === 'income' || i.kind === 'card_credit';
    const account     = id => data.accounts.find(a => String(a.id) === String(id));
    const categories  = i => (usesIncome(i) ? data.incomeCategories : data.expenseCategories).filter(c => !Number(c.is_adjustment));

    /** Moneda en la que hay que indicar el segundo monto, o null si no hace falta. */
    function equivalentIn(i) {
        const from = account(i.accountId), to = account(i.toAccountId);
        if (i.kind === 'transfer') return from && to && from.currency_code !== to.currency_code ? to.currency_code : null;
        if (i.kind === 'expense' || i.kind === 'income') return from && from.currency_code !== 'DOP' ? 'DOP' : null;
        return null;
    }

    function missing(i) {
        const out = [];
        if (!(i.amount > 0)) out.push('amount');
        if (usesCard(i) && !i.cardId) out.push('cardId');
        if (!usesCard(i) && i.kind !== 'card_payment' && !i.accountId) out.push('accountId');
        if (i.kind === 'transfer' && (!i.toAccountId || String(i.toAccountId) === String(i.accountId))) out.push('toAccountId');
        if (i.kind !== 'transfer' && !i.categoryId) out.push('categoryId');
        if (!i.date) out.push('date');
        if (equivalentIn(i) && !(i.equivalent > 0)) out.push('equivalent');
        return out;
    }

    const options = (rows, selected, empty, label = r => r.name) =>
        `<option value="">${empty}</option>` + rows.map(r =>
            `<option value="${CF.esc(r.id)}"${String(r.id) === String(selected) ? ' selected' : ''}>${CF.esc(label(r))}</option>`).join('');

    function field(n, i, key, label, control, wide = false) {
        const bad = i.showMissing && missing(i).includes(key) ? ' is-missing' : '';
        return `<div class="voz-field${wide ? ' is-wide' : ''}${bad}"><label class="form-label" for="voz-${n}-${key}">${label}</label>${control}</div>`;
    }

    function card(i, n) {
        const head = `<div class="voz-head"><span class="voz-title"><i class="fas ${ICONS[i.kind]}" aria-hidden="true"></i> ${KINDS[i.kind] || 'Pago de tarjeta'}</span>
            ${i.status === 'saved' ? '<span class="voz-ok"><i class="fas fa-check" aria-hidden="true"></i> Guardado</span>'
                : `<button type="button" class="voz-remove" data-remove="${n}" aria-label="Quitar movimiento ${n + 1}"><i class="fas fa-times" aria-hidden="true"></i></button>`}</div>
            <p class="voz-phrase">«${CF.esc(i.phrase)}»</p>`;

        if (i.kind === 'card_payment') {
            return `<div class="voz-item is-skipped">${head}<p class="voz-note">Los pagos de tarjeta se registran en
                <a href="?module=cards">Tarjetas</a>, porque piden la cuenta y la moneda. Este no se guardará desde aquí.</p></div>`;
        }
        if (i.status === 'saved') {
            return `<div class="voz-item is-saved">${head}<p class="voz-note">${CF.esc(i.message)}</p></div>`;
        }

        const id = key => `id="voz-${n}-${key}" data-n="${n}" data-key="${key}"`;
        const money = (key, value) => `<input ${id(key)} class="form-control" inputmode="decimal" value="${value ?? ''}" placeholder="0.00">`;
        const select = (key, html) => `<select ${id(key)} class="form-select">${html}</select>`;
        const fields = [
            field(n, i, 'kind', 'Tipo', select('kind', Object.entries(KINDS).map(([v, t]) => `<option value="${v}"${v === i.kind ? ' selected' : ''}>${t}</option>`).join(''))),
            field(n, i, 'amount', 'Monto', money('amount', i.amount)),
        ];
        if (usesCard(i)) {
            fields.push(field(n, i, 'cardId', 'Tarjeta', select('cardId', options(data.cards, i.cardId, 'Elige la tarjeta'))));
            fields.push(field(n, i, 'currency', 'Moneda', select('currency',
                ['DOP', 'USD'].map(c => `<option value="${c}"${c === i.currency ? ' selected' : ''}>${c === 'DOP' ? 'RD$' : 'US$'}</option>`).join(''))));
        } else {
            const byCurrency = a => `${a.name} (${a.currency_code})`;
            fields.push(field(n, i, 'accountId', i.kind === 'transfer' ? 'Desde' : 'Cuenta', select('accountId', options(data.accounts, i.accountId, 'Elige la cuenta', byCurrency))));
            if (i.kind === 'transfer') fields.push(field(n, i, 'toAccountId', 'Hacia', select('toAccountId', options(data.accounts, i.toAccountId, 'Elige la cuenta', byCurrency))));
        }
        if (i.kind !== 'transfer') {
            fields.push(field(n, i, 'categoryId', 'Categoría' + (i.categoryGuessed ? ' <span class="voz-guess">revísala</span>' : ''),
                select('categoryId', options(categories(i), i.categoryId, 'Elige la categoría'))));
        }
        fields.push(field(n, i, 'date', 'Fecha', `<input type="date" ${id('date')} class="form-control" value="${CF.esc(i.date)}">`));
        const other = equivalentIn(i);
        if (other) {
            fields.push(field(n, i, 'equivalent', i.kind === 'transfer' ? `Cuánto recibe (${other})` : 'Equivalente en RD$', money('equivalent', i.equivalent)));
        }
        fields.push(field(n, i, 'description', 'Descripción', `<input ${id('description')} class="form-control" maxlength="255" value="${CF.esc(i.description)}">`, true));

        // dijo una moneda distinta a la de la cuenta: se avisa, porque el monto se guarda en la de la cuenta
        const acc = account(i.accountId);
        const mismatch = !usesCard(i) && acc && i.currency && i.currency !== acc.currency_code
            ? `<p class="voz-note is-warn">Dijiste ${i.currency}, pero la cuenta es en ${acc.currency_code}: revisa el monto.</p>` : '';
        const problem = i.status === 'error' ? `<p class="voz-note is-error">${CF.esc(i.message)}</p>` : '';
        const unknown = i.status === 'unknown'
            ? `<p class="voz-note is-error">No sabemos si se guardó. Míralo en <a href="?module=transactions" target="_blank" rel="noopener">Transacciones</a> antes de reintentar.
               <button type="button" class="btn btn-sm btn-outline-secondary" data-retry="${n}">No estaba: reintentar</button></p>` : '';
        return `<div class="voz-item${i.status === 'pending' ? '' : ' is-failed'}">${head}<div class="voz-grid">${fields.join('')}</div>${mismatch}${problem}${unknown}</div>`;
    }

    const savable = () => items.filter(i => i.kind !== 'card_payment' && (i.status === 'pending' || i.status === 'error'));

    function render() {
        list.innerHTML = items.map(card).join('');
        const count = savable().length;
        footer.hidden = count === 0;
        saveBtn.disabled = saving;
        saveBtn.innerHTML = saving ? '<span class="spinner-border spinner-border-sm"></span> Guardando…'
            : `<i class="fas fa-check" aria-hidden="true"></i> Registrar ${count === 1 ? '1 movimiento' : count + ' movimientos'}`;
    }

    list.addEventListener('change', e => {
        const { n, key } = e.target.dataset;
        if (key === undefined) return;
        const i = items[n];
        const value = e.target.value;
        if (key === 'amount' || key === 'equivalent') i[key] = Number(value.replace(/,/g, '')) || null;
        else i[key] = value || null;
        if (key === 'categoryId') i.categoryGuessed = false;
        if (key === 'description') { i.description = value; return; }
        if (key === 'kind') {                                   // otro tipo, otros campos
            if (!categories(i).some(c => String(c.id) === String(i.categoryId))) i.categoryId = null;
            if (usesCard(i)) i.currency ||= 'DOP';
        }
        render();
    });

    list.addEventListener('click', e => {
        const remove = e.target.closest('[data-remove]'), retry = e.target.closest('[data-retry]');
        if (remove) items.splice(Number(remove.dataset.remove), 1);
        else if (retry) items[retry.dataset.retry].status = 'pending';
        else return;
        render();
    });

    // ── Guardar ─────────────────────────────────────────────────────────────
    function request(i) {
        if (usesCard(i)) {
            return ['ajax/cards.php', { action: i.kind === 'card' ? 'add_card_expense' : 'add_card_credit', card_id: i.cardId,
                currency: i.currency, amount: i.amount, date: i.date, description: i.description, category_id: i.categoryId }];
        }
        return ['ajax/transactions.php', { action: 'add_transaction', type: i.kind, account_id: i.accountId, amount: i.amount,
            date: i.date, description: i.description, category_id: i.kind === 'transfer' ? '' : i.categoryId,
            transfer_to: i.kind === 'transfer' ? i.toAccountId : '', equivalent_amount: equivalentIn(i) ? i.equivalent : '' }];
    }

    saveBtn.addEventListener('click', async () => {
        const todo = savable();
        todo.forEach(i => { i.showMissing = true; });
        if (todo.some(i => missing(i).length)) {
            render();
            CF.error('Completa lo marcado en rojo antes de registrar.');
            list.querySelector('.is-missing')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        saving = true;
        render();
        for (const i of todo) {                                  // de uno en uno: cada movimiento es independiente
            const [url, body] = request(i);
            try {
                const res = await fetch(url, { method: 'POST', body: new URLSearchParams(body) });
                const json = await res.json();
                i.status = json.success ? 'saved' : 'error';
                i.message = json.message || (json.success ? 'Guardado.' : 'No se pudo guardar.');
            } catch (e) {
                console.error('[Voice]', e);
                i.status = 'unknown';
            }
        }
        saving = false;
        render();
        const left = items.filter(i => i.kind !== 'card_payment' && i.status !== 'saved').length;
        if (left) CF.error(left === 1 ? 'Quedó 1 movimiento sin guardar.' : `Quedaron ${left} movimientos sin guardar.`);
        else { CF.success('¡Listo! Todo quedó registrado.'); text.value = ''; }
    });

    el('voz-review').addEventListener('click', review);
})();

// assets/js/voice-modal.js — Registrar por voz desde cualquier pantalla (views/voice_modal.php). El botón del micrófono
// abre el diálogo y empieza a escuchar; la nota la interpreta voice-parser.js; aquí se revisa, se corrige y se guarda
// usando los mismos endpoints (y validaciones) que los formularios de siempre. Nada se guarda sin confirmar.
window.CFVoiceModal = (() => {
    const el = id => document.getElementById(id);
    const root = el('vozModal');
    if (!root) return null;
    const text = el('voz-text'), list = el('voz-list'), footer = el('voz-footer'), saveBtn = el('voz-save');
    const input = el('voz-input'), status = el('voz-status'), mic = el('voz-mic');
    const help = el('voz-help'), label = el('voz-label'), reviewBtn = el('voz-review');

    const KINDS = { expense: 'Gasto', income: 'Ingreso', transfer: 'Transferencia', card: 'Gasto tarjeta', card_credit: 'Devolución' };
    const ICONS = { expense: 'fa-arrow-down', income: 'fa-arrow-up', transfer: 'fa-exchange-alt', card: 'fa-credit-card', card_credit: 'fa-undo', card_payment: 'fa-credit-card' };
    let data = null, loading = null, items = [], removed = new Set(), saving = false, savedSomething = false;

    // ── Escuchar ────────────────────────────────────────────────────────────
    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    // Algunos teléfonos no dejan escuchar desde la app instalada: se va directo al teclado, pero solo hasta que se
    // cierre la app. Un fallo suelto no puede dejar la voz apagada para siempre.
    const MISSES = 'cf_voz_sin_respuesta';
    const misses = value => {
        try {
            if (value === undefined) return Number(sessionStorage.getItem(MISSES)) || 0;
            sessionStorage.setItem(MISSES, String(value));
        } catch (e) { /* sin almacenamiento: se intenta siempre */ }
        return 0;
    };
    let session = null;
    // Se reutiliza el mismo reconocedor mientras termine bien; si hubo que cortarlo o falló, el siguiente es nuevo
    let engine = null;

    function say(message, listening = false) {
        status.textContent = message;
        status.classList.toggle('is-listening', listening);
        mic.classList.toggle('is-on', listening);
        mic.querySelector('span').textContent = listening ? 'Ya terminé' : 'Hablar';
    }

    /** «Revisar» aparece cuando hay algo que revisar, y el título del cuadro dice para qué sirve. */
    function sync() {
        const written = !!text.value.trim();
        reviewBtn.hidden = !written;
        label.textContent = written ? 'Tu nota (puedes corregirla)' : mic.hidden ? 'Escríbelo aquí' : 'O escríbelo aquí';
    }
    text.addEventListener('input', sync);

    function useKeyboard(why = '') {
        say([why, isIOS ? 'Toca el micrófono del teclado y dilo.' : 'Escríbelo abajo.'].filter(Boolean).join(' '));
        text.focus();
    }

    /** Debe llamarse dentro de un toque: el navegador no deja empezar a escuchar de otra forma. */
    function listen() {
        stopListening();
        const rec = (engine ??= new Recognition());
        const before = text.value.trim();
        let heard = '', started = false, error = '', timer = null, ended = false;

        const finish = () => {                       // una sola vez, aunque el navegador no llegue a avisar
            if (ended) return;
            ended = true;
            clearTimeout(timer);
            session = null;
            if (heard) {
                misses(0);
                mic.hidden = true;                   // ya habló: ahora se corrige el texto y se vuelve a revisar
                say('Esto fue lo que entendí. Si algo está mal, corrígelo y toca «Revisar».');
                sync();
                review();
                return;
            }
            if (error === 'not-allowed') return useKeyboard('No hay permiso para usar el micrófono.');
            if (error === 'service-not-allowed' || !started) { misses(2); return useKeyboard('Este teléfono no deja escuchar desde la app.'); }
            misses(misses() + 1);
            useKeyboard(isIOS ? 'No te escuché.' : 'No te escuché. Toca «Hablar» para intentarlo otra vez.');
        };
        const stop = () => {
            try { rec.stop(); } catch (e) { /* ya estaba detenido */ }
            clearTimeout(timer);
            timer = setTimeout(() => { engine = null; rec.abort?.(); finish(); }, 1500);
        };
        const stopAfter = ms => { clearTimeout(timer); timer = setTimeout(stop, ms); };

        rec.lang = 'es-DO';
        rec.continuous = !isIOS;
        rec.interimResults = true;
        rec.onstart = () => { started = true; };
        rec.onaudiostart = () => { started = true; if (!heard && !isIOS) stopAfter(12000); };   // el micrófono ya está abierto
        rec.onresult = e => {
            started = true;
            heard = Array.from(e.results, r => r[0].transcript.trim()).join('. ');
            text.value = [before, heard].filter(Boolean).join('. ');
            sync();
            // En iPhone, cortar la sesión deja sordas las siguientes: se le deja terminar sola y esto es solo el respaldo
            stopAfter(isIOS ? 12000 : 5000);         // una pausa: ya terminó de hablar
        };
        rec.onerror = e => { error = e.error; engine = null; };
        rec.onend = finish;
        session = { stop, cancel: () => { ended = true; clearTimeout(timer); session = null; engine = null; rec.abort?.(); } };
        text.blur();
        say('Te escucho… habla con calma y toca «Ya terminé» al acabar.', true);
        try {
            rec.start();
        } catch (e) {
            console.error('[Voice]', e);
            engine = null;
            finish();
            return;
        }
        stopAfter(30000);                            // margen para leer y aceptar el permiso
    }

    function stopListening() { session?.cancel(); }

    mic.addEventListener('click', () => (session ? session.stop() : listen()));

    // ── Abrir y cerrar ──────────────────────────────────────────────────────
    function open() {
        if (saving) return;
        items = [];
        removed = new Set();
        savedSomething = false;
        data = loading = null;                       // cuentas y categorías al día cada vez
        text.value = '';
        say('');
        render();
        bootstrap.Modal.getOrCreateInstance(root).show();
        load().catch(e => CF.error(e.message, e, { tag: 'Voice' }));
        mic.hidden = !Recognition;
        sync();
        if (Recognition && misses() < 2) listen();
        else useKeyboard();
    }

    root.addEventListener('hide.bs.modal', e => {
        if (saving) { e.preventDefault(); return; }
        stopListening();
    });
    // lo que se ve detrás quedó viejo: se vuelve a cargar
    root.addEventListener('hidden.bs.modal', () => { if (savedSomething) location.reload(); });

    // ── Datos de la persona ─────────────────────────────────────────────────
    async function getJSON(url, options) {
        const res = await fetch(url, options);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'No se pudieron cargar tus cuentas.');
        return json;
    }

    function load() {
        loading ??= Promise.all([
            getJSON('ajax/transactions.php?action=get_form_data'),
            getJSON('ajax/cards.php', { method: 'POST', body: new URLSearchParams({ action: 'get_cards' }) }),
        ]).then(([form, cards]) => {
            data = { accounts: form.accounts, cards: cards.cards, incomeCategories: form.income_categories, expenseCategories: form.expense_categories };
        }).catch(e => { loading = null; throw e; });
        return loading;
    }

    // ── Revisión ────────────────────────────────────────────────────────────
    async function review() {
        const note = text.value.trim();
        if (!note) { CF.error('Di o escribe lo que quieres registrar.'); return; }
        try {
            await load();
        } catch (e) {
            CF.error(e.message, e, { tag: 'Voice' });
            return;
        }
        // lo que ya se corrigió o se quitó se respeta al añadir más
        const kept = new Map(items.map(i => [i.phrase, i]));
        items = CFVoice.parse(note, { today: CF.today(), ...data })
            .filter(i => !removed.has(i.phrase))
            .map(i => kept.get(i.phrase) ?? { ...i, equivalent: null, status: 'pending', message: '' });
        if (!items.length) CF.error('No encontré ningún movimiento. Di el monto y en qué fue, por ejemplo «gasté 500 en comida».');
        render();
        list.firstElementChild?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    const taxable     = i => i.kind === 'expense' || i.kind === 'transfer';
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
        return `<div class="voz-field voz-f-${key}${wide ? ' is-wide' : ''}${bad}"><label class="form-label" for="voz-${n}-${key}">${label}</label>${control}</div>`;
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
        if (taxable(i)) {
            fields.push(`<div class="voz-field is-wide"><div class="form-check">
                <input type="checkbox" class="form-check-input" ${id('addTax')}${i.addTax ? ' checked' : ''}>
                <label class="form-check-label" for="voz-${n}-addTax">Agregar cobro de impuesto (0.20 % DGII)</label></div></div>`);
        }

        // dijo una moneda distinta a la de la cuenta: se avisa, porque el monto se guarda en la de la cuenta
        const acc = account(i.accountId);
        const mismatch = !usesCard(i) && acc && i.currency && i.currency !== acc.currency_code
            ? `<p class="voz-note is-warn">Dijiste ${i.currency}, pero la cuenta es en ${acc.currency_code}: revisa el monto.</p>` : '';
        const noCategory = i.categoryMissing && i.categoryGuessed
            ? `<p class="voz-note is-warn">No tienes una categoría «${CF.esc(i.categoryMissing)}»: revisa la que elegí.</p>` : '';
        const noTax = i.addTax && usesCard(i) ? '<p class="voz-note is-warn">A los consumos con tarjeta no se les agrega el impuesto.</p>' : '';
        const problem = i.status === 'error' ? `<p class="voz-note is-error">${CF.esc(i.message)}</p>` : '';
        const unknown = i.status === 'unknown'
            ? `<p class="voz-note is-error">No sabemos si se guardó. Míralo en <a href="?module=transactions" target="_blank" rel="noopener">Transacciones</a> antes de reintentar.
               <button type="button" class="btn btn-sm btn-outline-secondary" data-retry="${n}">No estaba: reintentar</button></p>` : '';
        const names = { amount: 'el monto', cardId: 'la tarjeta', accountId: 'la cuenta', toAccountId: 'la cuenta de destino',
            categoryId: 'la categoría', date: 'la fecha', equivalent: 'el equivalente' };
        const todo = missing(i).map(k => names[k]);
        const hint = todo.length ? `<p class="voz-todo"><i class="fas fa-hand-point-down" aria-hidden="true"></i> Falta ${todo.join(', ')}.</p>` : '';
        return `<div class="voz-item${i.status === 'pending' ? '' : ' is-failed'}">${head}${hint}<div class="voz-grid">${fields.join('')}</div>${mismatch}${noCategory}${noTax}${problem}${unknown}</div>`;
    }

    const savable = () => items.filter(i => i.kind !== 'card_payment' && (i.status === 'pending' || i.status === 'error'));

    function render() {
        list.innerHTML = items.map(card).join('');
        // Una vez que se intentó guardar ya no se vuelve a leer la nota: repetiría lo guardado
        const tried = items.some(i => i.status !== 'pending');
        input.hidden = saving || tried;
        help.hidden = items.length > 0;              // ya sabe cómo se usa: lo que importa es revisar
        root.classList.toggle('has-items', items.length > 0);
        const count = savable().length;
        const done = tried && !saving && count === 0;
        footer.hidden = !(count || saving || done);
        saveBtn.disabled = saving;
        saveBtn.innerHTML = saving ? '<span class="spinner-border spinner-border-sm"></span> Guardando…'
            : done ? 'Cerrar'
            : `<i class="fas fa-check" aria-hidden="true"></i> Registrar ${count === 1 ? '1 movimiento' : count + ' movimientos'}`;
    }

    list.addEventListener('change', e => {
        const { n, key } = e.target.dataset;
        if (key === undefined) return;
        const i = items[n];
        const value = e.target.value;
        if (key === 'description') { i.description = value; return; }
        if (key === 'addTax') { i.addTax = e.target.checked; return; }
        if (key === 'amount' || key === 'equivalent') i[key] = Number(value.replace(/,/g, '')) || null;
        else i[key] = value || null;
        if (key === 'categoryId') i.categoryGuessed = false;
        if (key === 'kind') {                                   // otro tipo, otros campos
            if (!categories(i).some(c => String(c.id) === String(i.categoryId))) i.categoryId = null;
            if (usesCard(i)) i.currency ||= 'DOP';
        }
        render();
    });

    list.addEventListener('click', e => {
        const remove = e.target.closest('[data-remove]'), retry = e.target.closest('[data-retry]');
        if (remove) removed.add(items.splice(Number(remove.dataset.remove), 1)[0].phrase);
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
            transfer_to: i.kind === 'transfer' ? i.toAccountId : '', equivalent_amount: equivalentIn(i) ? i.equivalent : '',
            add_tax: taxable(i) && i.addTax ? '1' : '' }];
    }

    saveBtn.addEventListener('click', async () => {
        const todo = savable();
        if (!todo.length) { bootstrap.Modal.getOrCreateInstance(root).hide(); return; }
        stopListening();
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
                if (json.success) savedSomething = true;
            } catch (e) {
                console.error('[Voice]', e);
                i.status = 'unknown';
                savedSomething = true;                           // puede que sí: al cerrar se vuelve a cargar
            }
        }
        saving = false;
        render();
        const left = items.filter(i => i.kind !== 'card_payment' && i.status !== 'saved').length;
        if (left) CF.error(left === 1 ? 'Quedó 1 movimiento sin guardar.' : `Quedaron ${left} movimientos sin guardar.`);
        else CF.success('¡Listo! Todo quedó registrado.');
    });

    el('voz-review').addEventListener('click', () => {
        if (session && text.value.trim()) mic.hidden = true;     // tocó «Revisar» mientras hablaba
        stopListening();
        say('');
        review();
    });

    return { open };
})();

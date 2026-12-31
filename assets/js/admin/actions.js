// assets/js/admin/actions.js — Acciones del panel y la gráfica del resumen.
(() => {
    const token  = document.querySelector('meta[name="csrf-token"]').content;
    const status = document.getElementById('action-status');
    const dialog = document.getElementById('password-dialog');
    const field  = document.getElementById('password-input');

    function askPassword(message) {
        document.getElementById('password-message').textContent = message;
        field.value = '';
        dialog.returnValue = '';
        dialog.showModal();
        return new Promise(resolve => dialog.addEventListener('close',
            () => resolve(dialog.returnValue === 'ok' ? field.value : null), { once: true }));
    }

    /** La respuesta del servidor, pidiendo la contraseña si hace falta. Null si la persona cancela. */
    async function post(action, fields) {
        const body = new FormData();
        body.append('action', action);
        for (const [key, value] of Object.entries(fields)) body.append(key, value);
        const res = await fetch('/ajax/admin.php', { method: 'POST', body, headers: { 'X-CSRF-Token': token } });
        if (res.status === 404) { location.replace('/'); return null; }          // la sesión caducó
        const data = await res.json();
        if (data.need_password) {
            const password = await askPassword(data.message);
            return password === null ? null : post(action, { ...fields, password });
        }
        if (!data.success) throw new Error(data.message);
        return data;
    }

    const confirmBox = document.getElementById('confirm-dialog');
    function ask(message, danger) {
        document.getElementById('confirm-message').textContent = message;
        const ok = document.getElementById('confirm-ok');
        ok.classList.toggle('adm-danger-solid', danger);
        confirmBox.returnValue = '';
        confirmBox.showModal();
        return new Promise(resolve => confirmBox.addEventListener('close', () => resolve(confirmBox.returnValue === 'ok'), { once: true }));
    }

    async function fill(id) {
        for (let done = 0, total = 1; done < total;) {
            const data = await post('test_fill', { id });
            if (!data) return;
            ({ done, total } = data);
            status.textContent = `Generando movimientos… ${done} de ${total}`;
        }
    }

    function busy(on) {
        for (const el of document.querySelectorAll('[data-act], .adm-form button')) el.disabled = on;
    }

    async function run(action, fields) {
        busy(true);
        status.textContent = 'Trabajando…';
        try {
            const data = await post(action, fields);
            if (data) {
                if (data.redirect) { location.assign(data.redirect); return; }
                if (data.download) {                     // la página se queda: solo baja el archivo
                    location.assign(data.download);
                    document.querySelector('[data-form=backup_prepare]').reset();
                    status.textContent = 'Descargando la copia…';
                    busy(false);
                    return;
                }
                if (data.fill) await fill(data.id);
                location.assign(location.pathname + location.search);   // arriba del todo, donde sale el aviso del servidor
                return;
            }
            status.textContent = '';
        } catch (e) {
            status.textContent = e instanceof SyntaxError || e instanceof TypeError ? 'No se pudo conectar. Intenta de nuevo.' : e.message;
            status.scrollIntoView({ block: 'nearest' });
        }
        busy(false);
    }

    document.getElementById('delete-form')?.addEventListener('submit', e => {
        e.preventDefault();
        const form  = e.target;
        const typed = form.elements.confirm.value.trim();
        if (typed !== form.dataset.user) {
            status.textContent = `Escribe exactamente «${form.dataset.user}» para borrarla.`;
            status.scrollIntoView({ block: 'nearest' });
            return;
        }
        run('user_delete', { id: form.dataset.id, confirm: typed });
    });

    // Menú «Más» del teléfono y tema claro u oscuro (la misma preferencia que la app)
    for (const opener of document.querySelectorAll('[data-open]')) {
        opener.addEventListener('click', () => document.getElementById(opener.dataset.open).showModal());
    }
    document.getElementById('more-sheet')?.addEventListener('click', e => { if (e.target === e.currentTarget) e.currentTarget.close(); });
    for (const button of document.querySelectorAll('[data-theme-toggle]')) {
        button.addEventListener('click', () => {
            const theme = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', theme);
            try { localStorage.setItem('cf-theme', theme); } catch { /* sin almacenamiento: dura esta página */ }
        });
    }

    // Gráfica: el valor de la barra tocada, enfocada o bajo el puntero
    const tip = document.getElementById('chart-tip');
    for (const bar of document.querySelectorAll('.adm-bar')) {
        const show = () => {
            const value = document.createElement('strong');
            value.textContent = bar.dataset.value;
            tip.replaceChildren(value, ` · ${bar.dataset.day}`);
            tip.hidden = false;
            const room = bar.parentElement.clientWidth - tip.offsetWidth;
            tip.style.left = `${Math.max(0, Math.min(room, bar.offsetLeft + bar.offsetWidth / 2 - tip.offsetWidth / 2))}px`;
        };
        for (const type of ['pointerenter', 'focus', 'click']) bar.addEventListener(type, show);
        for (const type of ['pointerleave', 'blur']) bar.addEventListener(type, () => { tip.hidden = true; });
    }

    document.getElementById('test-form')?.addEventListener('submit', e => {
        e.preventDefault();
        const form = e.target;
        if (!form.elements.username.value.trim()) { form.elements.username.focus(); return; }
        run('test_create', Object.fromEntries(new FormData(form)));
    });

    // formularios con data-form="acción" (responder, avisos, categorías…); si falla, lo escrito se queda ahí
    document.addEventListener('submit', e => {
        const form = e.target.closest('[data-form]');
        if (!form) return;
        e.preventDefault();
        run(form.dataset.form, Object.fromEntries(new FormData(form)));
    });

    document.addEventListener('click', async e => {
        const button = e.target.closest('[data-act]');
        if (!button) return;
        const danger = /suspend|delete|category_toggle/.test(button.dataset.act);
        if (button.dataset.confirm && !await ask(button.dataset.confirm, danger)) return;
        const { act, confirm: _question, ...fields } = button.dataset;       // el resto de data-* son los datos
        if (act === 'test_reset') fields.profile = button.parentElement.querySelector('select').value;
        run(act, fields);
    });
})();

// assets/js/admin/tests.js — Sección «Cuentas de prueba» del panel.
(() => {
    const token  = document.querySelector('meta[name="csrf-token"]').content;
    const status = document.getElementById('test-status');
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

    async function fill(id) {
        for (let done = 0, total = 1; done < total;) {
            const data = await post('test_fill', { id });
            if (!data) return;
            ({ done, total } = data);
            status.textContent = `Generando movimientos… ${done} de ${total}`;
        }
    }

    function busy(on) {
        for (const el of document.querySelectorAll('[data-act], #test-form button')) el.disabled = on;
    }

    async function run(action, fields) {
        busy(true);
        status.textContent = 'Trabajando…';
        try {
            const data = await post(action, fields);
            if (data) {
                if (data.redirect) { location.assign(data.redirect); return; }
                if (data.fill) await fill(data.id);
                location.reload();                       // el aviso de lo que pasó lo pone el servidor
                return;
            }
            status.textContent = '';
        } catch (e) {
            status.textContent = e instanceof SyntaxError || e instanceof TypeError ? 'No se pudo conectar. Intenta de nuevo.' : e.message;
            status.scrollIntoView({ block: 'nearest' });
        }
        busy(false);
    }

    document.getElementById('test-form').addEventListener('submit', e => {
        e.preventDefault();
        const form = e.target;
        if (!form.elements.username.value.trim()) { form.elements.username.focus(); return; }
        run('test_create', Object.fromEntries(new FormData(form)));
    });

    document.addEventListener('click', e => {
        const button = e.target.closest('[data-act]');
        if (!button || (button.dataset.confirm && !confirm(button.dataset.confirm))) return;
        const fields = {};
        if (button.dataset.id) fields.id = button.dataset.id;
        if (button.dataset.act === 'test_reset') fields.profile = button.parentElement.querySelector('select').value;
        run(button.dataset.act, fields);
    });
})();

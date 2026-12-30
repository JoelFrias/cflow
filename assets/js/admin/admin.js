// assets/js/admin/admin.js — Pantallas del código de seguridad del panel.
(() => {
    const form = document.getElementById('code-form');
    if (!form) return;

    const input  = document.getElementById('code');
    const msg    = document.getElementById('code-msg');
    const button = form.querySelector('[type=submit]');
    const token  = document.querySelector('meta[name="csrf-token"]').content;

    document.getElementById('use-recovery')?.addEventListener('click', e => {
        document.getElementById('code-help').textContent = 'Escribe uno de tus códigos de recuperación (ejemplo: ABCDE-FGHIJ).';
        input.inputMode = 'text';                 // el teclado numérico del iPhone no tiene letras
        input.autocomplete = 'off';
        input.value = '';
        input.focus();
        e.target.hidden = true;
    });

    function showRecovery(codes) {
        const list = document.getElementById('recovery-list');
        for (const code of codes) list.appendChild(document.createElement('li')).textContent = code;
        document.getElementById('enroll-steps').hidden = true;
        document.getElementById('recovery').hidden = false;
        document.getElementById('copy-codes').addEventListener('click', async e => {
            try {
                await navigator.clipboard.writeText(codes.join('\n'));
                e.target.textContent = 'Copiados';
            } catch {
                e.target.textContent = 'No se pudo copiar: anótalos';
            }
        });
    }

    form.addEventListener('submit', async e => {
        e.preventDefault();
        if (!input.value.trim()) { input.focus(); return; }
        msg.textContent = '';
        button.disabled = true;
        try {
            const body = new FormData(form);
            body.append('action', form.dataset.step);
            const res = await fetch('/ajax/admin.php', { method: 'POST', body, headers: { 'X-CSRF-Token': token } });
            if (res.status === 404) { location.replace('/'); return; }     // pasó el tiempo: a entrar otra vez
            const data = await res.json();
            if (data.success) {
                if (data.recovery) showRecovery(data.recovery);
                else location.replace('/admin');
                return;
            }
            msg.textContent = data.message;
            input.select();
        } catch {
            msg.textContent = 'No se pudo conectar. Intenta de nuevo.';
        }
        button.disabled = false;
    });
})();

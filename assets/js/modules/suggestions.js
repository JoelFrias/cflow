// assets/js/modules/suggestions.js — errores y sugerencias (views/modules/suggestions.php).
(() => {
    const message = document.getElementById('rep-message');
    const count   = document.getElementById('rep-count');
    const button  = document.getElementById('rep-send');
    const type    = () => document.querySelector('input[name="rep-type"]:checked').value;
    const PLACEHOLDERS = { bug: '¿Qué estabas haciendo y qué pasó?', idea: '¿Qué te gustaría que hiciera CFlow?' };

    document.querySelectorAll('input[name="rep-type"]').forEach(r =>
        r.addEventListener('change', () => { message.placeholder = PLACEHOLDERS[type()]; }));
    message.addEventListener('input', () => { count.textContent = `${message.value.length} / ${message.maxLength}`; });

    button.addEventListener('click', async () => {
        const text = message.value.trim();
        if (text.length < 10) {
            CF.error('Cuéntanos un poco más (mínimo 10 caracteres).');
            message.focus();
            return;
        }
        button.disabled = true;
        try {
            const res  = await fetch('ajax/suggestions.php', { method: 'POST', body: new URLSearchParams({ action: 'send', type: type(), message: text }) });
            const data = await res.json();
            if (!data.success) { CF.error(data.message, data.full_message, { tag: 'Suggestions' }); return; }
            CF.success(data.message);
            message.value = '';
            message.dispatchEvent(new Event('input'));
        } catch (e) {
            CF.error('No se pudo enviar. Revisa tu conexión e intenta de nuevo.', e, { tag: 'Suggestions' });
        } finally {
            button.disabled = false;
        }
    });
})();

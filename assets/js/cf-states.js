/* assets/js/cf-states.js — Estados de lista compartidos (vacío / cargando / error).
   Mismo aspecto en todos los módulos (clases .cf-empty / .cf-loading en cflow-ui.css). */
(function () {
    const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');

    /* Lista sin datos. btn: { label, modal?: '#id', id?: 'domId' } */
    window.cfEmpty = function (icon, text, btn) {
        let b = '';
        if (btn) {
            const attrs = (btn.modal ? ` data-bs-toggle="modal" data-bs-target="${esc(btn.modal)}"` : '') + (btn.id ? ` id="${esc(btn.id)}"` : '');
            b = `<button type="button" class="cf-bar-btn"${attrs}><i class="fas fa-plus"></i> ${esc(btn.label)}</button>`;
        }
        return `<div class="cf-empty"><i class="fas ${esc(icon)}" aria-hidden="true"></i><p>${esc(text)}</p>${b}</div>`;
    };

    window.cfLoading = text =>
        `<div class="cf-loading"><div class="spinner-border spinner-border-sm text-secondary" role="status"></div>${esc(text || 'Cargando…')}</div>`;

    /* Fallo al cargar: mensaje visible + botón Reintentar (nunca se queda cargando ni en blanco). */
    window.cfError = function (text, detail) {
        return `<div class="cf-empty is-error" role="alert"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
            <p>${esc(text || 'No se pudo cargar.')}${detail ? `<small>${esc(detail)}</small>` : ''}</p>
            <button type="button" class="cf-bar-btn" data-cf-retry><i class="fas fa-rotate-right"></i> Reintentar</button></div>`;
    };

    /* Pinta el error dentro de `el` y llama a retry() al pulsar Reintentar. */
    window.cfShowError = function (el, text, detail, retry) {
        if (typeof el === 'string') el = document.getElementById(el);
        if (!el) return;
        el.innerHTML = window.cfError(text, detail);
        const b = el.querySelector('[data-cf-retry]');
        if (b && retry) b.addEventListener('click', () => { el.innerHTML = window.cfLoading(); retry(); });
    };

    /* fetch → JSON con errores claros (HTTP, respuesta que no es JSON, success:false). */
    window.cfJson = async function (url, opts) {
        const res = await fetch(url, opts);
        const raw = await res.text();
        let j;
        try { j = JSON.parse(raw); }
        catch (e) { throw new Error('El servidor respondió con un error (HTTP ' + res.status + ').'); }
        if (!j.success) throw new Error(j.message || 'Error desconocido');
        return j;
    };
})();

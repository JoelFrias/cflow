// assets/js/error-report.js — Anota los errores de JavaScript de la app para verlos en el panel de administración.
// Cargar antes que el resto, para que también cuenten los errores de los demás scripts.
(() => {
    const seen = new Set();
    const clean = s => String(s || '').replaceAll(location.origin, '').replace(/\?[^\s:)]*/g, '');

    function report(message, source, line, stack) {
        message = String(message || '').slice(0, 500);
        if (!message || seen.size >= 3 || seen.has(message)) return;
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        if (!token) return;
        seen.add(message);
        const body = new URLSearchParams({ action: 'report', message, location: `${clean(source)}:${line || 0}`, trace: clean(stack).slice(0, 1500) });
        fetch('ajax/client_error.php', { method: 'POST', body, keepalive: true, headers: { 'X-CSRF-Token': token } }).catch(() => {});
    }

    // solo el código propio: ni extensiones del navegador ni librerías de otro dominio («Script error.»)
    window.addEventListener('error', e => {
        if (e.filename?.startsWith(location.origin)) report(e.message, e.filename, e.lineno, e.error?.stack);
    });
    window.addEventListener('unhandledrejection', e => {
        const stack = String(e.reason?.stack || '');
        const at = stack.split('\n').find(l => l.includes(location.origin));
        if (!at) return;                                  // sin conexión, extensiones…
        const [, source, line] = at.match(/(https?:\/\/[^\s)]+?):(\d+):\d+/) || [];
        report(e.reason.message || e.reason, source, line, stack);
    });
})();

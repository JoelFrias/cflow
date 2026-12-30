// assets/js/prefs.js — preferencias de quien usa la app (avisos cerrados, orden del Inicio, novedades vistas).
// Las guarda el servidor (ajax/prefs.php); sin la migración 015 (prefs = null) se quedan en este navegador.
window.CFPrefs = (function () {
    const user = window.CFUSER || { id: 0, prefs: null };
    const key  = 'cf-prefs-' + user.id;
    let local = {};
    try { local = JSON.parse(localStorage.getItem(key) || '{}') || {}; } catch (e) { /* sin almacenamiento */ }
    const data = user.prefs || local;

    return {
        get: name => data[name],
        /** action y params son los de ajax/prefs.php */
        set(name, value, action, params) {
            data[name] = value;
            try { localStorage.setItem(key, JSON.stringify(data)); } catch (e) { /* idem */ }
            if (!user.prefs) return;
            fetch('ajax/prefs.php', { method: 'POST', body: new URLSearchParams({ action, ...params }), keepalive: true })
                .catch(() => { /* se reintenta la próxima vez que cambie */ });
        },
    };
})();

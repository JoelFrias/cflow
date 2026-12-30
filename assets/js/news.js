// assets/js/news.js — abre las novedades que la persona no ha visto y, al cerrarlas, las da por vistas.
(function () {
    const modal = document.getElementById('newsModal');
    if (!modal) return;

    const latest = Number(modal.dataset.latest);
    const seen   = Number(CFPrefs.get('seen') || 0);
    for (const entry of modal.querySelectorAll('.news-entry')) {
        if (Number(entry.dataset.n) <= seen) entry.remove();
    }
    if (!modal.querySelector('.news-entry')) return;

    // con ?new=1 se abre el formulario de una transacción: las novedades esperan a la próxima pantalla
    if (new URLSearchParams(location.search).has('new')) return;

    window.addEventListener('load', () => bootstrap.Modal.getOrCreateInstance(modal).show());
    modal.addEventListener('hidden.bs.modal', () => CFPrefs.set('seen', latest, 'seen_news', { n: latest }));
})();

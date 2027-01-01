// assets/js/paginate.js — Pagina cualquier lista larga, en la app y en el panel. Basta con marcar el contenedor:
//   data-paginate="10"                    → de 10 en 10 (sus hijos)
//   data-paginate-items="tbody > tr"      → qué cuenta como elemento, si no son los hijos directos
// Vuelve a calcular solo cuando la lista cambia (recargar, añadir o borrar).
(function () {
    'use strict';

    function paginate(box) {
        const size = Number(box.dataset.paginate) || 10;
        const selector = box.dataset.paginateItems || ':scope > *';
        let page = 1;

        const nav = document.createElement('nav');
        nav.className = 'cf-pages';
        nav.setAttribute('aria-label', 'Páginas');
        const button = (text, step) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.textContent = text;
            b.addEventListener('click', () => { page += step; show(); box.scrollIntoView({ block: 'nearest' }); });
            return b;
        };
        const prev = button('‹ Anterior', -1), next = button('Siguiente ›', 1);
        const label = document.createElement('span');
        nav.append(prev, label, next);
        box.after(nav);

        function show() {
            const items = box.querySelectorAll(selector);
            const pages = Math.max(1, Math.ceil(items.length / size));
            page = Math.min(Math.max(1, page), pages);
            items.forEach((item, i) => item.classList.toggle('cf-page-off', Math.floor(i / size) !== page - 1));
            nav.hidden = pages === 1;
            label.textContent = `Página ${page} de ${pages}`;
            prev.disabled = page === 1;
            next.disabled = page === pages;
        }

        new MutationObserver(show).observe(box, { childList: true, subtree: true });   // solo hijos: las clases no lo disparan
        show();
    }

    const start = () => document.querySelectorAll('[data-paginate]').forEach(paginate);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();

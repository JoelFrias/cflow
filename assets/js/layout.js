// assets/js/layout.js — comportamiento del layout: cajón «Más» (móvil) y loader de navegación.
// Antes embebido en views/main_layout.php. Los datos del servidor llegan en window.CFLOW (ver el layout).

// ════════════════════════════════════════════
//  DRAWER — MENÚ SECUNDARIO MÓVIL
// ════════════════════════════════════════════
(function () {
    const moreBtn      = document.getElementById('moreBtn');
    const drawer       = document.getElementById('moreDrawer');
    const overlay      = document.getElementById('drawerOverlay');

    if (!moreBtn || !drawer || !overlay) return;

    function openDrawer() {
        drawer.classList.add('open');
        overlay.classList.add('active');
        moreBtn.classList.add('drawer-open');
        document.body.style.overflow = 'hidden';
    }

    function closeDrawer() {
        drawer.classList.remove('open');
        overlay.classList.remove('active');
        moreBtn.classList.remove('drawer-open');
        document.body.style.overflow = '';
    }

    moreBtn.addEventListener('click', function () {
        drawer.classList.contains('open') ? closeDrawer() : openDrawer();
    });

    overlay.addEventListener('click', closeDrawer);

    // Soporte swipe hacia abajo para cerrar
    let touchStartY = 0;
    let startScroll = 0;   // en pantallas bajas el cajón tiene scroll: ahí «hacia abajo» es volver arriba, no cerrar
    drawer.addEventListener('touchstart', function (e) {
        touchStartY = e.touches[0].clientY;
        startScroll = drawer.scrollTop;
    }, { passive: true });

    drawer.addEventListener('touchend', function (e) {
        const diff = e.changedTouches[0].clientY - touchStartY;
        if (diff > 60 && startScroll <= 0) closeDrawer();
    }, { passive: true });

    // Cerrar con ESC
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeDrawer();
    });

    // Si el módulo activo está en el drawer, marcarlo como activo en el botón "Más"
    const drawerModules = window.CFLOW.drawerModules;
    const currentModule = window.CFLOW.module;
    if (drawerModules.includes(currentModule)) {
        moreBtn.classList.add('active');
    }
})();

// ════════════════════════════════════════════
//  LOADER DE NAVEGACIÓN — compatibilidad móvil
// ════════════════════════════════════════════
(function () {
    const loader     = document.getElementById('cfLoader');
    const loaderText = document.getElementById('cfLoaderText');
    if (!loader) return;

    const moduleLabels = window.CFLOW.moduleLabels;

    // ── Mostrar el loader y GARANTIZAR un frame pintado antes de navegar ──
    // En móvil (iOS/Android) el browser no pinta entre el click y la
    // navegación, así que hacemos preventDefault, forzamos dos rAF y
    // luego navegamos manualmente.
    function showLoaderThenGo(text, href) {
        loaderText.textContent = text;

        // Aplicar visibilidad directamente (sin transición CSS) para
        // que el primer frame ya muestre el overlay completo.
        loader.style.transition  = 'none';
        loader.style.opacity     = '1';
        loader.style.visibility  = 'visible';
        loader.style.pointerEvents = 'all';

        // Doble requestAnimationFrame: el primero encola el paint,
        // el segundo se ejecuta DESPUÉS de que el browser ya pintó.
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                window.location.href = href;
            });
        });
    }

    function moduleFromHref(href) {
        try {
            const url = new URL(href, window.location.href);
            const mod = url.searchParams.get('module');
            return mod ? (moduleLabels[mod] || mod) : null;
        } catch { return null; }
    }

    // ── Interceptar clics en enlaces ──
    document.addEventListener('click', function (e) {
        const link = e.target.closest('a[href]');
        if (!link) return;

        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('javascript')) return;

        // Cancelar la navegación nativa del browser
        e.preventDefault();
        e.stopPropagation();

        if (href.includes('logout')) {
            showLoaderThenGo('Cerrando sesión...', href);
            return;
        }

        const label = moduleFromHref(href);
        const text  = label ? ('Cargando ' + label + '...') : 'Cargando...';
        showLoaderThenGo(text, href);

    }, true); // capture phase para interceptar antes de cualquier otro handler

    // ── Ocultar al volver con el botón atrás (bfcache iOS/Android) ──
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            loader.style.opacity     = '0';
            loader.style.visibility  = 'hidden';
            loader.style.pointerEvents = 'none';
        }
    });
})();

// ── Avisos publicados desde el panel: cerrados se quedan cerrados en este navegador ──
(function () {
    let closed = [];
    try { closed = JSON.parse(localStorage.getItem('cf-avisos') || '[]'); } catch (e) { /* sin almacenamiento */ }
    for (const notice of document.querySelectorAll('[data-notice]')) {
        const id = notice.dataset.notice;
        if (closed.includes(id)) { notice.remove(); continue; }
        notice.querySelector('.cf-notice-close').addEventListener('click', function () {
            notice.remove();
            try { localStorage.setItem('cf-avisos', JSON.stringify([...closed, id].slice(-20))); closed.push(id); } catch (e) { /* idem */ }
        });
    }
})();

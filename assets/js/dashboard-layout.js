// assets/js/dashboard-layout.js — el Inicio a gusto de cada quien: qué bloques se ven y en qué orden.
// Los bloques llevan data-block (lista en lib/prefs.php) y se ordenan dentro de su data-zone. Va antes que
// modules/dashboard.js para que la página ya salga como la persona la dejó.
(function () {
    const root   = document.getElementById('db');
    const list   = document.getElementById('db-custom-list');
    const modal  = document.getElementById('dbCustomModal');
    const zones  = [...root.querySelectorAll('[data-zone]')];
    const TITLES = { main: 'Partes del Inicio', overview: 'Pestaña «Resumen»', analysis: 'Pestaña «Análisis»', pending: 'Pestaña «Pendientes»' };

    const blocksOf = zone => [...zone.querySelectorAll('[data-block]')].filter(b => b.closest('[data-zone]') === zone);
    const FACTORY  = zones.flatMap(zone => blocksOf(zone).map(b => b.dataset.block));   // orden de fábrica

    const known = ids => (Array.isArray(ids) ? ids : []).filter(id => FACTORY.includes(id));
    const saved = CFPrefs.get('dashboard');
    let layout  = { order: known(saved?.order), hidden: known(saved?.hidden) };
    let changed = false;

    const rank   = id => { const i = layout.order.indexOf(id); return i >= 0 ? i : FACTORY.length + FACTORY.indexOf(id); };
    const sorted = zone => blocksOf(zone).sort((a, b) => rank(a.dataset.block) - rank(b.dataset.block));

    function apply() {
        for (const zone of zones) {
            const blocks = sorted(zone);
            for (const block of blocks) block.hidden = layout.hidden.includes(block.dataset.block);
            const visible = blocks.filter(b => !b.hidden);

            if (zone.dataset.zone === 'overview') {
                // el primero visible ocupa la columna ancha; los demás van en la de al lado
                const column = zone.querySelector('.db-col');
                column.append(...blocks);
                if (visible[0]) zone.insertBefore(visible[0], column);
                column.hidden = visible.length < 2;
                zone.classList.toggle('is-single', visible.length < 2);
                continue;
            }
            zone.append(...blocks);
            if (zone.dataset.zone === 'analysis') {
                // una gráfica que quedó sola ocupa todo el ancho (el flujo mensual siempre lo ocupa)
                const halves = visible.filter(b => b.dataset.block !== 'flujo');
                for (const block of blocks) block.classList.toggle('db-span', block.dataset.block === 'flujo' || (halves.length === 1 && block === halves[0]));
            }
        }
        // una pestaña sin nada que mostrar desaparece
        for (const tab of root.querySelectorAll('.db-tab')) {
            tab.hidden = !document.getElementById('pane-' + tab.dataset.tab).querySelector('[data-block]:not([hidden])');
        }
    }

    function renderList() {
        list.innerHTML = zones.map(zone => {
            const blocks = sorted(zone);
            const rows = blocks.map((block, i) => {
                const id = block.dataset.block, label = CF.esc(block.dataset.label);
                const move = (step, icon, verb, off) => `<button type="button" class="dbc-move" data-id="${id}" data-step="${step}"
                    aria-label="${verb} ${label}"${off ? ' disabled' : ''}><i class="fas ${icon}" aria-hidden="true"></i></button>`;
                return `<li class="dbc-row">
                    <label class="form-check form-switch dbc-switch">
                        <input type="checkbox" class="form-check-input" role="switch" data-id="${id}"${layout.hidden.includes(id) ? '' : ' checked'}>
                        <span>${label}</span>
                    </label>
                    ${move(-1, 'fa-arrow-up', 'Subir', i === 0)}${move(1, 'fa-arrow-down', 'Bajar', i === blocks.length - 1)}
                </li>`;
            }).join('');
            return `<p class="dbc-title">${TITLES[zone.dataset.zone]}</p><ul class="dbc-list">${rows}</ul>`;
        }).join('');
    }

    function update() {
        changed = true;
        apply();
        if (typeof activateTab === 'function') activateTab(root.querySelector('.db-tab.active')?.dataset.tab);
    }

    list.addEventListener('change', event => {
        const id = event.target.dataset.id;
        layout.hidden = event.target.checked ? layout.hidden.filter(x => x !== id) : [...layout.hidden, id];
        update();
    });

    list.addEventListener('click', event => {
        const button = event.target.closest('.dbc-move');
        if (!button) return;
        const { id, step } = button.dataset;
        layout.order = zones.flatMap(zone => {
            const ids = sorted(zone).map(b => b.dataset.block);
            const from = ids.indexOf(id), to = from + Number(step);
            if (from >= 0 && to >= 0 && to < ids.length) [ids[from], ids[to]] = [ids[to], ids[from]];
            return ids;
        });
        update();
        renderList();
        const again = list.querySelector(`.dbc-move[data-id="${id}"][data-step="${step}"]`);
        (again && !again.disabled ? again : list.querySelector(`.dbc-move[data-id="${id}"]:not(:disabled)`))?.focus();
    });

    document.getElementById('db-custom-reset').addEventListener('click', () => {
        layout = { order: [], hidden: [] };
        update();
        renderList();
    });

    modal.addEventListener('show.bs.modal', renderList);
    modal.addEventListener('hidden.bs.modal', () => {
        if (!changed) return;
        changed = false;
        CFPrefs.set('dashboard', layout, 'save_dashboard', { layout: JSON.stringify(layout) });
    });

    apply();
})();

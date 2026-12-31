// assets/js/modules/categories.js — extraído de views/modules/categories.php (sin cambios de lógica).
const CATEGORIES_AJAX_URL = 'ajax/categories.php';

let _allCategories = [];

/* ── Helpers ─────────────────────────────────────────── */
function showCatError(message) { CF.toast('error', message); }
function showCatSuccess(message) { CF.success(message); }
function escCat(str) { return CF.esc(str); }
function ajaxPost(body) {
    return fetch(CATEGORIES_AJAX_URL, {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams(body).toString(),
    }).then(r => r.json());
}

/* ── Render: un ítem ─────────────────────────────────── */
function renderCategoryItem(cat) {
    const isActive    = cat.is_active === true || cat.is_active == 1;
    const disabledCls = isActive ? '' : 'cat-disabled';

    const parentBadge = cat.parent_name
        ? `<span class="cat-parent-badge">
               <i class="fas fa-sitemap" style="font-size:9px;"></i>
               ${escCat(cat.parent_name)}
           </span>`
        : '';

    const offBadge = isActive ? '' : `<span class="cat-off-badge">Off</span>`;
    const sysBadge = cat.is_system ? `<span class="cat-parent-badge" title="Categoría del sistema: no se edita"><i class="fas fa-lock" style="font-size:9px;"></i> Sistema</span>` : '';

    const toggleIcon  = isActive ? 'fa-eye-slash' : 'fa-eye';
    const toggleTitle = isActive ? 'Deshabilitar' : 'Habilitar';
    const toggleColor = isActive ? '' : 'style="color:var(--cf-income)"';

    return `
        <div class="cat-item ${disabledCls}" id="cat-item-${cat.id}">
            <div class="cat-item-left">
                <span class="cat-item-name">${escCat(cat.name)}</span>
                ${sysBadge}${parentBadge}
                ${offBadge}
            </div>
            <div class="cat-actions">
                ${cat.is_system ? '' : `<button class="cat-action-btn"
                        onclick="renameCategory(${cat.id})"
                        title="Cambiar nombre" aria-label="Cambiar nombre">
                    <i class="fas fa-pen"></i>
                </button>
                <button class="cat-action-btn toggle-btn"
                        onclick="toggleCategory(${cat.id})"
                        title="${toggleTitle}"
                        ${toggleColor}>
                    <i class="fas ${toggleIcon}"></i>
                </button>`}
            </div>
        </div>`;
}

/* ── Render: estado vacío ────────────────────────────── */
function renderEmpty(type) {
    const label = type === 'income' ? 'ingresos' : 'gastos';
    return `<div class="cat-empty" id="${type}-empty">
        <i class="fas fa-tag"></i>
        Sin categorías de ${label}
    </div>`;
}

/* ── Orden único: las propias primero y luego las del sistema, cada grupo por nombre ── */
function compareCategories(a, b) {
    return (a.is_system ? 1 : 0) - (b.is_system ? 1 : 0)
        || a.name.localeCompare(b.name, 'es', { sensitivity: 'base' });
}

/* ── Render: lista completa de un tipo ───────────────── */
function renderList(type, all) {
    const categories = [...all].sort(compareCategories);
    const active   = categories.filter(c => c.type === type && (c.is_active === true || c.is_active == 1));
    const inactive = categories.filter(c => c.type === type && !(c.is_active === true || c.is_active == 1));

    if (!active.length && !inactive.length) return renderEmpty(type);

    let html = active.map(renderCategoryItem).join('');

    if (inactive.length) {
        html += `<div class="cat-disabled-divider">Deshabilitadas</div>`;
        html += inactive.map(renderCategoryItem).join('');
    }

    return html;
}

/* ── Select de categoría padre (solo activas, no de ajuste) ── */
function refreshParentSelect() {
    const sel    = document.getElementById('cat-parent');
    const active = _allCategories.filter(c => c.is_active === true || c.is_active == 1);
    sel.innerHTML = '<option value="">Ninguna</option>' +
        active.map(c =>
            `<option value="${c.id}">[${c.type === 'income' ? 'Ingreso' : 'Gasto'}] ${escCat(c.name)}</option>`
        ).join('');
}

/* ── Summary strip ───────────────────────────────────── */
function updateSummary(categories) {
    const active   = categories.filter(c => c.is_active === true || c.is_active == 1);
    const inactive = categories.filter(c => !(c.is_active === true || c.is_active == 1));
    const incomes  = active.filter(c => c.type === 'income');
    const expenses = active.filter(c => c.type === 'expense');

    document.getElementById('cat-sum-total').textContent    = active.length;
    document.getElementById('cat-sum-income').textContent   = incomes.length;
    document.getElementById('cat-sum-expense').textContent  = expenses.length;
    document.getElementById('cat-sum-disabled').textContent = inactive.length;
    document.getElementById('badge-income').textContent     = incomes.length;
    document.getElementById('badge-expense').textContent    = expenses.length;
}

/* ── Cargar categorías ───────────────────────────────── */
function loadCategories() {
    ajaxPost({ action: 'get_categories' })
        .then(data => {
            if (!data.success) {
                showCatError(data.message);
                document.getElementById('list-income').innerHTML  = renderEmpty('income');
                document.getElementById('list-expense').innerHTML = renderEmpty('expense');
                return;
            }
            // El servidor ya filtra is_adjustment=1; solo llegan las del usuario
            _allCategories = data.categories;
            refreshParentSelect();
            updateSummary(data.categories);
            document.getElementById('list-income').innerHTML  = renderList('income',  data.categories);
            document.getElementById('list-expense').innerHTML = renderList('expense', data.categories);
        })
        .catch(() => {
            showCatError('No se pudieron cargar las categorías.');
            document.getElementById('list-income').innerHTML  = renderEmpty('income');
            document.getElementById('list-expense').innerHTML = renderEmpty('expense');
        });
}

/* ── Crear categoría ─────────────────────────────────── */
document.getElementById('btn-add-category').addEventListener('click', function () {
    const name     = document.getElementById('cat-name').value.trim();
    const type     = document.getElementById('cat-type').value;
    const parentId = document.getElementById('cat-parent').value;
    if (!name) { showCatError('El nombre de la categoría es obligatorio.'); return; }

    const btnText    = document.getElementById('btn-cat-text');
    const btnSpinner = document.getElementById('btn-cat-spinner');
    btnText.textContent = 'Creando...';
    btnSpinner.classList.remove('d-none');
    this.disabled = true;

    ajaxPost({ action: 'add_category', name, type, parent_id: parentId })
        .then(data => {
            if (!data.success) { showCatError(data.message); return; }
            showCatSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('categoryModal')).hide();
            document.getElementById('cat-name').value   = '';
            document.getElementById('cat-parent').value = '';

            _allCategories.push(data.category);
            refreshParentSelect();
            updateSummary(_allCategories);

            const listId = data.category.type === 'income' ? 'list-income' : 'list-expense';
            document.getElementById(listId).innerHTML = renderList(data.category.type, _allCategories);
        })
        .catch(() => showCatError('Error de red al crear la categoría.'))
        .finally(() => {
            btnText.textContent = 'Crear';
            btnSpinner.classList.add('d-none');
            document.getElementById('btn-add-category').disabled = false;
        });
});

/* ── Cambiar nombre (solo las propias) ───────────────── */
function renameCategory(catId) {
    const cat = _allCategories.find(c => c.id == catId);
    if (!cat) return;

    Swal.fire({
        title: 'Cambiar nombre',
        input: 'text',
        inputValue: cat.name,
        inputAttributes: { maxlength: 100, 'aria-label': 'Nombre de la categoría' },
        inputValidator: value => value.trim() ? undefined : 'El nombre es obligatorio.',
        showCancelButton: true,
        cancelButtonText: 'Cancelar',
        confirmButtonText: 'Guardar',
    }).then(result => {
        if (!result.isConfirmed) return;

        ajaxPost({ action: 'rename_category', cat_id: catId, name: result.value.trim() })
            .then(data => {
                if (!data.success) { showCatError(data.message); return; }
                showCatSuccess(data.message);

                cat.name = data.name;
                _allCategories.forEach(c => { if (c.parent_id == catId) c.parent_name = data.name; });
                refreshParentSelect();
                document.getElementById('list-income').innerHTML  = renderList('income',  _allCategories);
                document.getElementById('list-expense').innerHTML = renderList('expense', _allCategories);
            })
            .catch(() => showCatError('Error de red al cambiar el nombre.'));
    });
}

/* ── Toggle habilitar/deshabilitar ───────────────────── */
function toggleCategory(catId) {
    const cat = _allCategories.find(c => c.id == catId);
    if (!cat) return;

    const isActive = cat.is_active === true || cat.is_active == 1;
    const action   = isActive ? 'deshabilitar' : 'habilitar';
    const icon     = isActive ? '🚫' : '✅';

    Swal.fire({
        title: `¿${action.charAt(0).toUpperCase() + action.slice(1)} categoría?`,
        html: `${icon} <strong>${escCat(cat.name)}</strong>${isActive
            ? '<br><small style="color:var(--cf-muted)">No aparecerá en los formularios de nuevas transacciones, pero el historial se conserva.</small>'
            : '<br><small style="color:var(--cf-muted)">Volverá a estar disponible en los formularios.</small>'}`,
        icon: isActive ? 'warning' : 'question',
        showCancelButton: true,
        confirmButtonColor: isActive ? '#f59e0b' : '#10b981',
        cancelButtonText: 'Cancelar',
        confirmButtonText: isActive ? 'Sí, deshabilitar' : 'Sí, habilitar',
    }).then(result => {
        if (!result.isConfirmed) return;

        ajaxPost({ action: 'toggle_category', cat_id: catId })
            .then(data => {
                if (!data.success) { showCatError(data.message); return; }
                showCatSuccess(data.message);

                const idx = _allCategories.findIndex(c => c.id == catId);
                if (idx !== -1) _allCategories[idx].is_active = data.is_active;

                if (!data.is_active) {
                    _allCategories.forEach(c => {
                        if (c.parent_id == catId) c.is_active = false;
                    });
                }

                refreshParentSelect();
                updateSummary(_allCategories);
                document.getElementById('list-income').innerHTML  = renderList('income',  _allCategories);
                document.getElementById('list-expense').innerHTML = renderList('expense', _allCategories);
            })
            .catch(() => showCatError('Error de red al cambiar el estado.'));
    });
}

/* ── Init ────────────────────────────────────────────── */
loadCategories();

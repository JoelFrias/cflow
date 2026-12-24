/* Literal JS seguro para usar dentro de onclick="...": JSON + escape de atributo HTML */
function jsArg(s) {
    return JSON.stringify(String(s ?? '')).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/'/g,'&#039;');
}
// assets/js/modules/goals.js — extraído de modules/goals.php (sin cambios de lógica).
const GOALS_AJAX_URL = 'ajax/goals.php';

// ─── Helpers ──────────────────────────────────

function glShowError(msg, full) {
    console.error('[Goals]', full ?? msg);
    Swal.fire({ toast: true, position: 'top-start', icon: 'error', title: msg,
        showConfirmButton: false, timer: 4500, timerProgressBar: true });
}
function glShowSuccess(msg) {
    Swal.fire({ toast: true, position: 'top-start', icon: 'success', title: msg,
        showConfirmButton: false, timer: 3000, timerProgressBar: true });
}
function glEsc(str) {
    return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}
function glFmt(n) {
    return parseFloat(n).toLocaleString('es-DO', { minimumFractionDigits: 2 });
}
function glPost(body) {
    return fetch(GOALS_AJAX_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(body).toString(),
    }).then(r => r.json());
}
function glGet(params) {
    return fetch(`${GOALS_AJAX_URL}?${new URLSearchParams(params)}`).then(r => r.json());
}
function glSetLoading(btnId, textId, spinnerId, loading, label) {
    document.getElementById(btnId).disabled = loading;
    document.getElementById(textId).textContent = loading ? 'Procesando…' : label;
    document.getElementById(spinnerId).classList.toggle('d-none', !loading);
}

// ─── Renderizar tarjeta de meta ───────────────

function renderGoalCard(goal) {
    const progress   = Math.min(100, (parseFloat(goal.current_amount) / parseFloat(goal.target_amount)) * 100);
    const remaining  = Math.max(0, parseFloat(goal.target_amount) - parseFloat(goal.current_amount));
    const deadline   = new Date(goal.deadline + 'T00:00:00');
    const today      = new Date(); today.setHours(0,0,0,0);
    const daysLeft   = Math.ceil((deadline - today) / 86400000);
    const isCompleted = goal.is_completed == 1 || progress >= 99.9;
    const isOverdue  = !isCompleted && daysLeft < 0;

    const monthsLeft     = Math.max(1, Math.ceil(Math.max(0, daysLeft) / 30));
    const monthlyNeeded  = remaining / monthsLeft;

    const cardClass   = isCompleted ? 'completed' : isOverdue ? 'overdue' : '';
    const fillClass   = isCompleted ? 'done' : isOverdue ? 'overdue' : '';
    const pillHtml    = isCompleted
        ? '<span class="gl-pill pill-done">✓ Completada</span>'
        : isOverdue
        ? '<span class="gl-pill pill-overdue">Vencida</span>'
        : `<span class="gl-pill pill-active">${daysLeft}d restantes</span>`;

    const deadlineFmt = deadline.toLocaleDateString('es-DO', { day:'2-digit', month:'short', year:'numeric' });

    const deleteBtn = (!isCompleted && parseFloat(goal.current_amount) == 0)
        ? `<button class="gl-action-btn del" onclick="confirmDeleteGoal(${goal.id}, ${jsArg(goal.name)})" title="Eliminar">✕</button>`
        : '';

    const monthlyNote = (!isCompleted && remaining > 0 && daysLeft > 0)
        ? `<div class="gl-monthly-note">
               Ahorra <strong>RD$ ${glFmt(monthlyNeeded)}</strong> por mes para cumplir tu meta en ${monthsLeft} mes${monthsLeft !== 1 ? 'es' : ''}.
           </div>`
        : '';

    return `
    <div class="gl-card ${cardClass}" id="goal-card-${goal.id}">
        <div class="gl-card-top">
            <div class="gl-card-info">
                <div class="gl-card-name">${glEsc(goal.name)}</div>
                <div class="gl-card-deadline">
                    <span>${deadlineFmt}</span>
                    ${pillHtml}
                </div>
            </div>
            <div class="gl-card-actions">
                ${!isCompleted ? `<button class="gl-action-btn abonar" onclick="openContributionModal(${goal.id}, ${jsArg(goal.name)})">+ Abonar</button>` : ''}
                <button class="gl-action-btn" onclick="openHistoryModal(${goal.id}, ${jsArg(goal.name)})" title="Historial">≡</button>
                <button class="gl-action-btn" onclick="editGoal(${goal.id})" title="Editar">✎</button>
                ${deleteBtn}
            </div>
        </div>

        <div class="gl-progress-row">
            <span style="font-size:11px;color:var(--cf-faint)">Progreso</span>
            <span class="gl-progress-pct">${progress.toFixed(1)}%</span>
        </div>
        <div class="gl-progress-track">
            <div class="gl-progress-fill ${fillClass}" style="width:${progress}%"></div>
        </div>

        <div class="gl-stats">
            <div class="gl-stat">
                <div class="gl-stat-label">Meta</div>
                <div class="gl-stat-val">RD$ ${glFmt(goal.target_amount)}</div>
            </div>
            <div class="gl-stat">
                <div class="gl-stat-label">Ahorrado</div>
                <div class="gl-stat-val green">RD$ ${glFmt(goal.current_amount)}</div>
            </div>
            <div class="gl-stat">
                <div class="gl-stat-label">Faltan</div>
                <div class="gl-stat-val ${isOverdue ? 'red' : 'amber'}">RD$ ${glFmt(remaining)}</div>
            </div>
        </div>

        ${monthlyNote}
    </div>`;
}

function renderEmptyGoals() {
    return `<div class="gl-empty" id="goals-empty">
        <div class="gl-empty-icon">🎯</div>
        <p>No tienes metas de ahorro definidas aún</p>
        <button class="gl-btn-new" data-bs-toggle="modal" data-bs-target="#createGoalModal">
            <span>+</span> Crear primera meta
        </button>
    </div>`;
}

// ─── Cargar metas ──────────────────────────────

function loadGoals() {
    glPost({ action: 'get_goals' })
        .then(data => {
            document.getElementById('goals-loading')?.remove();
            if (!data.success) {
                glShowError(data.message, data.full_message);
                document.getElementById('goals-list').innerHTML = renderEmptyGoals();
                return;
            }

            _glAccounts = data.accounts || [];
            _glGoals    = data.goals || [];
            const list = document.getElementById('goals-list');
            if (!data.goals.length) {
                list.innerHTML = renderEmptyGoals();
                document.getElementById('gl-summary-text').textContent = 'Sin metas activas';
                return;
            }

            list.innerHTML = '<div class="gl-grid">' + data.goals.map(renderGoalCard).join('') + '</div>';

            // Resumen en barra
            const total     = data.goals.length;
            const completed = data.goals.filter(g => g.is_completed == 1 || (parseFloat(g.current_amount)/parseFloat(g.target_amount)) >= 0.999).length;
            document.getElementById('gl-summary-text').textContent =
                `${total} meta${total !== 1 ? 's' : ''} · ${completed} completada${completed !== 1 ? 's' : ''}`;
        })
        .catch(err => {
            glShowError('No se pudieron cargar las metas.', err.message);
            document.getElementById('goals-list').innerHTML = renderEmptyGoals();
        });
}

// ─── Crear meta ────────────────────────────────

(function() {
    const d = new Date(); d.setMonth(d.getMonth() + 6);
    document.getElementById('goal-deadline').value = d.toISOString().slice(0, 10);
})();

document.getElementById('btn-add-goal').addEventListener('click', function () {
    const name     = document.getElementById('goal-name').value.trim();
    const target   = document.getElementById('goal-target').value;
    const deadline = document.getElementById('goal-deadline').value;

    if (!name)                             { glShowError('El nombre de la meta es obligatorio.'); return; }
    if (!target || parseFloat(target) <= 0) { glShowError('El monto objetivo debe ser mayor a 0.'); return; }
    if (!deadline)                         { glShowError('La fecha límite es obligatoria.'); return; }

    glSetLoading('btn-add-goal', 'btn-goal-text', 'btn-goal-spinner', true, 'Crear Meta');

    glPost({ action: 'add_goal', name, target_amount: target, deadline })
        .then(data => {
            if (!data.success) { glShowError(data.message, data.full_message); return; }
            glShowSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('createGoalModal')).hide();
            document.getElementById('goal-name').value   = '';
            document.getElementById('goal-target').value = '';

            const empty = document.getElementById('goals-empty');
            if (empty) {
                empty.remove();
                document.getElementById('goals-list').innerHTML = '<div class="gl-grid"></div>';
            }
            document.querySelector('.gl-grid')?.insertAdjacentHTML('beforeend', renderGoalCard(data.goal));
            loadGoals(); // refresca el contador
        })
        .catch(err => glShowError('Error de red al crear la meta.', err.message))
        .finally(() => glSetLoading('btn-add-goal', 'btn-goal-text', 'btn-goal-spinner', false, 'Crear Meta'));
});

// ─── Abonar ────────────────────────────────────

function openContributionModal(goalId, goalName) {
    document.getElementById('contribution-goal-id').value      = goalId;
    document.getElementById('contribution-goal-name').textContent = goalName;
    document.getElementById('contribution-amount').value       = '';
    document.getElementById('contribution-notes').value        = '';
    document.getElementById('contribution-account').innerHTML  = '<option value="">No descontar (solo registrar el ahorro)</option>' +
        _glAccounts.map(a => `<option value="${a.id}">${glEsc(a.name)} — RD$ ${glFmt(a.balance)}</option>`).join('');
    document.getElementById('contribution-date').value         = new Date().toISOString().slice(0, 10);
    new bootstrap.Modal(document.getElementById('addContributionModal')).show();
}

document.getElementById('btn-add-contribution').addEventListener('click', function () {
    const goalId = document.getElementById('contribution-goal-id').value;
    const amount = document.getElementById('contribution-amount').value;
    const date   = document.getElementById('contribution-date').value;
    const notes  = document.getElementById('contribution-notes').value.trim();

    if (!amount || parseFloat(amount) <= 0) { glShowError('El monto debe ser mayor a 0.'); return; }
    if (!date) { glShowError('La fecha del abono es obligatoria.'); return; }

    glSetLoading('btn-add-contribution', 'btn-contribution-text', 'btn-contribution-spinner', true, 'Registrar Abono');

    glPost({ action: 'add_contribution', goal_id: goalId, amount, contribution_date: date, notes, account_id: document.getElementById('contribution-account').value })
        .then(data => {
            if (!data.success) { glShowError(data.message, data.full_message); return; }
            glShowSuccess(data.message);
            bootstrap.Modal.getInstance(document.getElementById('addContributionModal')).hide();
            const updated  = data.updated_goal;
            const existing = document.getElementById(`goal-card-${updated.id}`);
            if (existing) existing.outerHTML = renderGoalCard(updated);
            loadGoals();
        })
        .catch(err => glShowError('Error de red al registrar el abono.', err.message))
        .finally(() => glSetLoading('btn-add-contribution', 'btn-contribution-text', 'btn-contribution-spinner', false, 'Registrar Abono'));
});

// ─── Editar meta / revertir abono ──────────────

async function editGoal(id) {
    const g = _glGoals.find(x => x.id == id);
    if (!g) return;
    const r = await Swal.fire({
        title: 'Editar meta',
        html: `<div style="text-align:left;font-size:13px">
            <label>Nombre</label><input id="eg-name" class="swal2-input" style="margin:4px 0 10px;width:100%" value="${glEsc(g.name)}">
            <label>Monto objetivo (RD$) — ahorrado: ${glFmt(g.current_amount)}</label><input id="eg-target" type="number" step="0.01" class="swal2-input" style="margin:4px 0 10px;width:100%" value="${g.target_amount}">
            <label>Fecha límite</label><input id="eg-deadline" type="date" class="swal2-input" style="margin:4px 0;width:100%" value="${g.deadline || ''}"></div>`,
        showCancelButton: true, confirmButtonText: 'Guardar', cancelButtonText: 'Cancelar',
        preConfirm: () => ({ name: document.getElementById('eg-name').value.trim(), target_amount: document.getElementById('eg-target').value, deadline: document.getElementById('eg-deadline').value }),
    });
    if (!r.isConfirmed) return;
    glPost({ action: 'edit_goal', goal_id: id, ...r.value })
        .then(data => { if (!data.success) { glShowError(data.message); return; } glShowSuccess(data.message); loadGoals(); })
        .catch(err => glShowError('Error de red al editar la meta.', err.message));
}

function revertContribution(contributionId) {
    Swal.fire({
        title: '¿Revertir este abono?',
        text: 'Se resta de la meta y, si salió de una cuenta, el dinero vuelve a ella.',
        icon: 'warning', showCancelButton: true, confirmButtonText: 'Sí, revertir', cancelButtonText: 'Cancelar',
    }).then(r => {
        if (!r.isConfirmed) return;
        glPost({ action: 'delete_contribution', contribution_id: contributionId })
            .then(data => {
                if (!data.success) { glShowError(data.message); return; }
                glShowSuccess(data.message);
                bootstrap.Modal.getInstance(document.getElementById('historyModal'))?.hide();
                loadGoals();
            })
            .catch(err => glShowError('Error de red al revertir el abono.', err.message));
    });
}

// ─── Historial ─────────────────────────────────

let _glAccounts = [];
let _glGoals = [];
let _glHistGoal = null;
let _glHistPage = 1;
let _glHistData = [];
const GL_HIST_PAGE = 15;

function openHistoryModal(goalId, goalName) {
    document.getElementById('history-goal-name').textContent = goalName;
    document.getElementById('history-content').innerHTML =
        '<div class="gl-loading"><div class="spinner-border spinner-border-sm text-secondary" role="status"></div><span>Cargando…</span></div>';
    document.getElementById('history-summary').style.display = 'none';
    _glHistData = []; _glHistPage = 1;
    new bootstrap.Modal(document.getElementById('historyModal')).show();

    glGet({ action: 'get_history', goal_id: goalId })
        .then(data => {
            if (!data.success) {
                glShowError(data.message, data.full_message);
                document.getElementById('history-content').innerHTML =
                    '<div class="gl-empty"><p style="color:#D85A30">Error al cargar el historial.</p></div>';
                return;
            }

            _glHistData = data.data || [];
            _glHistGoal = { id: goalId, name: goalName };

            if (!_glHistData.length) {
                document.getElementById('history-content').innerHTML = `
                    <div class="gl-empty">
                        <div class="gl-empty-icon">📭</div>
                        <p>No hay abonos registrados aún</p>
                        <button class="gl-btn-save" onclick="
                            bootstrap.Modal.getInstance(document.getElementById('historyModal')).hide();
                            openContributionModal(${goalId}, '${glEsc(goalName)}')">
                            + Primer abono
                        </button>
                    </div>`;
                return;
            }

            // Resumen
            let total = 0;
            _glHistData.forEach(item => { total += parseFloat(item.amount); });
            const avg = total / _glHistData.length;
            document.getElementById('hist-total').textContent = 'RD$ ' + glFmt(total);
            document.getElementById('hist-count').textContent = _glHistData.length + ' abono' + (_glHistData.length !== 1 ? 's' : '');
            document.getElementById('hist-avg').textContent   = 'RD$ ' + glFmt(avg);
            const sumBar = document.getElementById('history-summary');
            sumBar.style.display = 'grid';
            sumBar.style.gridTemplateColumns = '1fr 1fr 1fr';
            sumBar.style.gap = '10px';
            sumBar.style.marginBottom = '18px';

            // Hint móvil
            const hint = document.getElementById('histSwipeHint');
            if (hint) hint.style.display = window.innerWidth < 768 ? 'block' : 'none';

            renderGlHistPage();
        })
        .catch(err => {
            glShowError('Error de red al cargar el historial.', err.message);
            document.getElementById('history-content').innerHTML =
                '<div class="gl-empty"><p style="color:#D85A30">Error de conexión.</p></div>';
        });
}

function renderGlHistPage() {
    const total      = _glHistData.length;
    const totalPages = Math.ceil(total / GL_HIST_PAGE);
    const start      = (_glHistPage - 1) * GL_HIST_PAGE;
    const end        = Math.min(start + GL_HIST_PAGE, total);
    const slice      = _glHistData.slice(start, end);

    // ── MÓVIL ──
    const mobileHtml = '<div class="gl-hist-list">' + slice.map((item, idx) => {
        const uniqueId = `ghi${_glHistPage}_${idx}`;
        const dt = item.contribution_date
            ? new Date(item.contribution_date + 'T00:00:00').toLocaleDateString('es-DO', { day:'2-digit', month:'2-digit', year:'numeric' })
            : '—';
        return `
        <div class="gl-hist-item">
            <div class="gl-hist-scroll" id="${uniqueId}">
                <div class="gl-hist-panel">
                    <div class="gl-hist-dot">↑</div>
                    <div class="gl-hist-main">
                        <div class="gl-hist-date">${dt}</div>
                        <div class="gl-hist-sub">${glEsc(item.notes || '—')}</div>
                    </div>
                    <div class="gl-hist-amt">RD$ ${glFmt(item.amount)}</div>
                    <button class="gl-action-btn del" onclick="revertContribution(${item.id})" title="Revertir abono" style="margin-left:6px">↶</button>
                </div>
                <div class="gl-hist-panel-extra">
                    <div class="gl-hist-extra-col">
                        <div class="gl-ex-label">Registrado</div>
                        <div class="gl-ex-val">${glEsc(item.created_at || '—')}</div>
                    </div>
                    <div class="gl-ex-divider"></div>
                    <div class="gl-hist-extra-col">
                        <div class="gl-ex-label">Notas</div>
                        <div class="gl-ex-val">${glEsc(item.notes || 'Sin notas')}</div>
                    </div>
                </div>
            </div>
            <div class="gl-hist-dots">
                <div class="gl-dot-ind active" id="ghd0-${uniqueId}"></div>
                <div class="gl-dot-ind" id="ghd1-${uniqueId}"></div>
            </div>
        </div>`;
    }).join('') + '</div>';

    // ── DESKTOP ──
    let totalAmt = 0;
    const desktopRows = slice.map(item => {
        totalAmt += parseFloat(item.amount);
        const dt = item.contribution_date
            ? new Date(item.contribution_date + 'T00:00:00').toLocaleDateString('es-DO', { day:'2-digit', month:'short', year:'numeric' })
            : '—';
        return `<tr>
            <td style="white-space:nowrap;color:var(--cf-faint);font-size:12px">${dt}</td>
            <td style="font-weight:600;color:#1D9E75">RD$ ${glFmt(item.amount)}</td>
            <td style="color:var(--cf-muted)">${glEsc(item.notes || '—')}${item.account_name ? `<div style="font-size:11px;color:var(--cf-faint)">de ${glEsc(item.account_name)}</div>` : ''}</td>
            <td style="color:var(--cf-faint);font-size:11px">${glEsc(item.created_at || '—')}</td>
            <td><button class="gl-action-btn del" onclick="revertContribution(${item.id})" title="Revertir abono">↶</button></td>
        </tr>`;
    }).join('');

    const desktopHtml = `<div class="gl-hist-table-wrap">
        <table class="gl-hist-table">
            <thead><tr>
                <th>Fecha</th><th>Monto</th><th>Notas</th><th>Registrado</th><th></th>
            </tr></thead>
            <tbody>${desktopRows}</tbody>
            <tfoot><tr>
                <td>Total (${total} abono${total !== 1 ? 's' : ''})</td>
                <td style="color:#1D9E75">RD$ ${glFmt(totalAmt)}</td>
                <td colspan="3"></td>
            </tr></tfoot>
        </table>
    </div>`;

    document.getElementById('history-content').innerHTML = mobileHtml + desktopHtml;

    // Dots scroll móvil
    slice.forEach((_, idx) => {
        const uniqueId = `ghi${_glHistPage}_${idx}`;
        const sc = document.getElementById(uniqueId);
        if (!sc) return;
        sc.addEventListener('scroll', () => {
            const at = sc.scrollLeft > sc.scrollWidth * 0.3;
            document.getElementById('ghd0-' + uniqueId)?.classList.toggle('active', !at);
            document.getElementById('ghd1-' + uniqueId)?.classList.toggle('active', at);
        });
    });

    // Paginación
    const pagEl = document.querySelector('#historyModal .modal-body') || document.getElementById('history-content').parentElement;
    let existingPag = document.getElementById('gl-hist-pag');
    if (!existingPag) {
        const pDiv = document.createElement('div');
        pDiv.id = 'gl-hist-pag';
        document.getElementById('history-content').insertAdjacentElement('afterend', pDiv);
        existingPag = pDiv;
    }

    if (totalPages <= 1) { existingPag.innerHTML = ''; return; }
    let ph = '<div class="gl-pagination">';
    ph += `<a class="gl-pag-btn ${_glHistPage<=1?'disabled':''}" href="#" onclick="changeGlHistPage(1);return false;">«</a>`;
    ph += `<a class="gl-pag-btn ${_glHistPage<=1?'disabled':''}" href="#" onclick="changeGlHistPage(${_glHistPage-1});return false;">‹</a>`;
    const s = Math.max(1, _glHistPage-2), e = Math.min(totalPages, _glHistPage+2);
    if (s>1) ph += `<span class="gl-pag-btn disabled">…</span>`;
    for (let i=s; i<=e; i++)
        ph += `<a class="gl-pag-btn ${i===_glHistPage?'active':''}" href="#" onclick="changeGlHistPage(${i});return false;">${i}</a>`;
    if (e<totalPages) ph += `<span class="gl-pag-btn disabled">…</span>`;
    ph += `<a class="gl-pag-btn ${_glHistPage>=totalPages?'disabled':''}" href="#" onclick="changeGlHistPage(${_glHistPage+1});return false;">›</a>`;
    ph += `<a class="gl-pag-btn ${_glHistPage>=totalPages?'disabled':''}" href="#" onclick="changeGlHistPage(${totalPages});return false;">»</a>`;
    ph += '</div>';
    existingPag.innerHTML = ph;
}

function changeGlHistPage(p) {
    const total = Math.ceil(_glHistData.length / GL_HIST_PAGE);
    if (p < 1 || p > total) return;
    _glHistPage = p;
    renderGlHistPage();
}

// ─── Eliminar meta ─────────────────────────────

function confirmDeleteGoal(goalId, goalName) {
    Swal.fire({
        title: '¿Eliminar meta?',
        text: `¿Seguro que deseas eliminar "${goalName}"?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#6b7280',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
    }).then(result => {
        if (!result.isConfirmed) return;
        glPost({ action: 'delete_goal', goal_id: goalId })
            .then(data => {
                if (!data.success) { glShowError(data.message, data.full_message); return; }
                glShowSuccess(data.message);
                document.getElementById(`goal-card-${data.goal_id}`)?.remove();
                if (!document.querySelector('[id^="goal-card-"]')) {
                    document.getElementById('goals-list').innerHTML = renderEmptyGoals();
                }
                loadGoals();
            })
            .catch(err => glShowError('Error de red al eliminar la meta.', err.message));
    });
}

// ─── Init ─────────────────────────────────────
loadGoals();

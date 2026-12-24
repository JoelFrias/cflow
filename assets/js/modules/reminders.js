// assets/js/modules/reminders.js — extraído de modules/reminders.php (sin cambios de lógica).
const AJAX_URL = 'ajax/reminders.php';

/* ============================================
   HELPERS
   ============================================ */
function rmEsc(str) {
    return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function showToast(icon, msg) {
    Swal.fire({ toast:true, position:'top-start', icon, title:msg,
        showConfirmButton:false, timer:3500, timerProgressBar:true });
}
async function rmHandleResponse(res) {
    let data;
    try { data = await res.json(); }
    catch (e) {
        showToast('error', 'Respuesta inválida del servidor'); return null;
    }
    if (!data.success) {
        console.error('[Reminders]', data.message);
        showToast('error', data.message); return null;
    }
    return data;
}

/* ============================================
   ACTUALIZAR SUMMARY STRIP
   ============================================ */
function rmUpdateSummary() {
    const items   = document.querySelectorAll('.rm-item');
    const overdue = document.querySelectorAll('.rm-overdue');
    const ok      = items.length - overdue.length;

    document.getElementById('sum-active').textContent  = items.length;
    document.getElementById('sum-overdue').textContent = overdue.length;
    document.getElementById('sum-ok').textContent      = ok;

    const sumOverEl = document.getElementById('sum-overdue');
    sumOverEl.classList.toggle('is-danger', overdue.length > 0);
    sumOverEl.classList.toggle('is-ok', overdue.length === 0);
}

/* ============================================
   COMPROBAR VACÍO
   ============================================ */
function rmCheckEmpty() {
    const body = document.getElementById('rm-active-body');
    if (!document.querySelectorAll('.rm-item').length) {
        body.innerHTML = `
            <div class="rm-empty" id="rm-empty">
                <i class="fas fa-bell-slash"></i>
                <p>No hay recordatorios pendientes</p>
                <button class="cf-bar-btn" style="margin:0 auto" data-bs-toggle="modal" data-bs-target="#reminderModal">
                    <i class="fas fa-plus"></i> Crear recordatorio
                </button>
            </div>`;
    }
    rmUpdateSummary();
}

/* ============================================
   TOGGLE RECURRENCIA
   ============================================ */
document.getElementById('recurringCheck').addEventListener('change', function () {
    document.getElementById('recurrenceDiv').style.display = this.checked ? 'block' : 'none';
});

/* ============================================
   RENDER ITEM ACTIVO
   ============================================ */
function rmRenderItem(rem) {
    const today     = new Date().setHours(0,0,0,0);
    const remDate   = new Date(rem.reminder_date + 'T00:00:00').setHours(0,0,0,0);
    const isOverdue = remDate < today;
    const dateFmt   = new Date(rem.reminder_date + 'T00:00:00')
        .toLocaleDateString('es-DO', { day:'2-digit', month:'2-digit', year:'numeric' });

    const overduePill = isOverdue ? '<span class="rm-pill rm-pill-overdue">Vencido</span>' : '';
    const recurPill   = rem.is_recurring
        ? `<span class="rm-pill rm-pill-recurring">↻ ${rmEsc({weekly:'Semanal',monthly:'Mensual',yearly:'Anual'}[rem.recurrence_interval] || rem.recurrence_interval)}</span>` : '';
    const descHtml = rem.description
        ? `<div class="rm-item-desc">${rmEsc(rem.description)}</div>` : '';
    const iconColor = isOverdue ? 'var(--danger-mid)' : 'var(--info-mid)';
    const iconBg    = isOverdue ? 'rm-icon-overdue' : 'rm-icon-active';

    const el = document.createElement('div');
    el.className = `rm-item ${isOverdue ? 'rm-overdue' : 'rm-active'}`;
    el.id = `reminder-${rem.id}`;
    el.innerHTML = `
        <div class="rm-item-left">
            <div class="rm-icon-wrap ${iconBg}">
                <i class="fas fa-bell" style="color:${iconColor};font-size:14px;"></i>
            </div>
            <div class="rm-item-info">
                <div class="rm-item-title">${rmEsc(rem.title)}</div>
                <div class="rm-item-meta">
                    <span><i class="fas fa-calendar-alt" style="font-size:9px;margin-right:2px;"></i>${dateFmt}</span>
                    ${overduePill}${recurPill}
                </div>
                ${descHtml}
            </div>
        </div>
        <div class="rm-item-actions">
            <button class="rm-btn-complete btn-complete" data-id="${rem.id}">
                <i class="fas fa-check" style="font-size:10px;"></i> Completar
            </button>
            <button class="rm-btn-del btn-delete" data-id="${rem.id}" title="Eliminar">
                <i class="fas fa-times"></i>
            </button>
        </div>`;
    return el;
}

/* ============================================
   RENDER ITEM HISTORIAL
   ============================================ */
function rmRenderHistItem(rem) {
    const dateFmt = new Date(rem.reminder_date + 'T00:00:00')
        .toLocaleDateString('es-DO', { day:'2-digit', month:'2-digit', year:'numeric' });
    const descHtml = rem.description
        ? `<div class="rm-hist-desc">${rmEsc(rem.description)}</div>` : '';
    const el = document.createElement('div');
    el.className = 'rm-hist-item';
    el.innerHTML = `
        <div class="rm-hist-dot"><i class="fas fa-check" style="font-size:10px;"></i></div>
        <div class="rm-hist-info">
            <div class="rm-hist-title">${rmEsc(rem.title)}</div>
            <div class="rm-hist-date">${dateFmt}</div>
        </div>
        ${descHtml}`;
    return el;
}

/* ============================================
   GUARDAR RECORDATORIO
   ============================================ */
document.getElementById('btn-save-reminder').addEventListener('click', async function () {
    const title       = document.getElementById('rem-title').value.trim();
    const description = document.getElementById('rem-description').value.trim();
    const remDate     = document.getElementById('rem-date').value;
    const isRecurring = document.getElementById('recurringCheck').checked;
    const recurrence  = document.getElementById('rem-recurrence').value;

    if (!title) { showToast('warning', 'El título es requerido'); return; }

    const txt = document.getElementById('btn-save-text');
    const spn = document.getElementById('btn-save-spinner');
    txt.textContent = 'Guardando…'; spn.classList.remove('d-none'); this.disabled = true;

    const fd = new FormData();
    fd.append('action', 'add');
    fd.append('title', title);
    fd.append('description', description);
    fd.append('reminder_date', remDate);
    if (isRecurring) { fd.append('is_recurring', '1'); fd.append('recurrence', recurrence); }

    try {
        const res  = await fetch(AJAX_URL, { method:'POST', body:fd });
        const data = await rmHandleResponse(res);
        if (!data) return;

        // Quitar empty state si existe
        document.getElementById('rm-empty')?.remove();

        const body  = document.getElementById('rm-active-body');
        const newEl = rmRenderItem(data.reminder);
        body.insertBefore(newEl, body.firstChild);

        // Limpiar modal
        document.getElementById('rem-title').value = '';
        document.getElementById('rem-description').value = '';
        document.getElementById('rem-date').value = new Date().toISOString().split('T')[0];
        document.getElementById('recurringCheck').checked = false;
        document.getElementById('recurrenceDiv').style.display = 'none';

        bootstrap.Modal.getInstance(document.getElementById('reminderModal')).hide();
        showToast('success', data.message);
        rmUpdateSummary();
    } catch (err) {
        console.error('[Reminders]', err);
        showToast('error', 'Error de conexión al guardar');
    } finally {
        txt.textContent = 'Guardar'; spn.classList.add('d-none');
        document.getElementById('btn-save-reminder').disabled = false;
    }
});

/* ============================================
   COMPLETAR
   ============================================ */
document.addEventListener('click', function (e) {
    const btn = e.target.closest('.btn-complete');
    if (!btn) return;
    const id = btn.dataset.id;

    Swal.fire({
        title:'¿Completar recordatorio?',
        text:'Se moverá al historial de completados',
        icon:'question', showCancelButton:true,
        confirmButtonColor:'#1D9E75', cancelButtonColor:'#aaa',
        confirmButtonText:'Sí, completar', cancelButtonText:'Cancelar',
    }).then(async result => {
        if (!result.isConfirmed) return;
        const fd = new FormData();
        fd.append('action', 'complete'); fd.append('id', id);
        try {
            const res  = await fetch(AJAX_URL, { method:'POST', body:fd });
            const data = await rmHandleResponse(res);
            if (!data) return;

            const el = document.getElementById(`reminder-${id}`);
            if (el) {
                el.classList.add('removing');
                setTimeout(() => { el.remove(); rmCheckEmpty(); }, 240);
            }

            // Recurrente: el servidor ya creó la siguiente ocurrencia; mostrarla (va al final, por fecha)
            if (data.next) {
                document.getElementById('rm-empty')?.remove();
                document.getElementById('rm-active-body').appendChild(rmRenderItem(data.next));
            }

            const histCard = document.getElementById('history-card');
            const histBody = document.getElementById('history-body');
            histCard.style.display = 'block';

            // Mostrar label si estaba oculto
            let secLabel = document.querySelector('.rm-section-label:last-of-type');
            histBody.insertBefore(rmRenderHistItem(data.reminder), histBody.firstChild);

            // Mantener solo 5 en historial
            const histItems = histBody.querySelectorAll('.rm-hist-item');
            if (histItems.length > 5) histItems[histItems.length - 1].remove();

            showToast('success', data.message);
        } catch (err) {
            showToast('error', 'Error de conexión al completar');
        }
    });
});

/* ============================================
   ELIMINAR
   ============================================ */
document.addEventListener('click', function (e) {
    const btn = e.target.closest('.btn-delete');
    if (!btn) return;
    const id = btn.dataset.id;

    Swal.fire({
        title:'¿Eliminar recordatorio?',
        text:'Esta acción no se puede deshacer',
        icon:'warning', showCancelButton:true,
        confirmButtonColor:'#e24b4a', cancelButtonColor:'#aaa',
        confirmButtonText:'Sí, eliminar', cancelButtonText:'Cancelar',
    }).then(async result => {
        if (!result.isConfirmed) return;
        const fd = new FormData();
        fd.append('action', 'delete'); fd.append('id', id);
        try {
            const res  = await fetch(AJAX_URL, { method:'POST', body:fd });
            const data = await rmHandleResponse(res);
            if (!data) return;

            const el = document.getElementById(`reminder-${id}`);
            if (el) {
                el.classList.add('removing');
                setTimeout(() => { el.remove(); rmCheckEmpty(); }, 240);
            }
            showToast('success', data.message);
        } catch (err) {
            showToast('error', 'Error de conexión al eliminar');
        }
    });
});

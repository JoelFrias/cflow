// assets/js/modules/profile.js — extraído de modules/profile.php (sin cambios de lógica).
const ProfileModule = (() => {

    const AJAX_URL       = 'ajax/profile.php';
    const AJAX_CHECK_URL = 'ajax/auth.php';
    const DEBOUNCE_MS    = 600;

    // Valor original cargado del servidor (para saber si cambió)
    let originalUsername = '';
    let originalEmail    = '';
    const debounceT      = {};

    // ─────────────────────────────────────────────
    // UTILIDADES
    // ─────────────────────────────────────────────

    function showError(friendlyMsg, fullMessage) {
        console.error('[ProfileModule ERROR]', fullMessage ?? friendlyMsg);
        Swal.fire({
            title: 'Error', text: friendlyMsg, icon: 'error',
            toast: true, position: 'top-start',
            showConfirmButton: false, timer: 5000, timerProgressBar: true,
        });
    }

    function showSuccess(msg) {
        Swal.fire({
            title: '¡Éxito!', text: msg, icon: 'success',
            toast: true, position: 'top-start',
            showConfirmButton: false, timer: 3500, timerProgressBar: true,
        });
    }

    async function request(action, data = {}) {
        const body = new URLSearchParams({ action, ...data });
        const res  = await fetch(AJAX_URL, {
            method : 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body,
        });
        const raw = await res.text();
        let json;
        try { json = JSON.parse(raw); }
        catch (e) {
            console.error('[ProfileModule] Respuesta no-JSON:\n', raw);
            throw Object.assign(new Error('El servidor devolvió una respuesta inválida.'), { fullMessage: raw });
        }
        if (!json.success) {
            throw Object.assign(new Error(json.message ?? 'Error desconocido.'), {
                fullMessage: json.full_message ?? json.message,
            });
        }
        return json;
    }

    // ─────────────────────────────────────────────
    // FEEDBACK DE CAMPO
    // ─────────────────────────────────────────────

    function setFeedback(inputId, fbId, state, msg) {
        const input = document.getElementById(inputId);
        const fb    = document.getElementById(fbId);
        if (!input || !fb) return;

        input.classList.remove('is-field-ok', 'is-field-error');
        fb.textContent = msg;
        fb.className   = 'field-feedback';

        if (state === 'ok')    { input.classList.add('is-field-ok');    fb.classList.add('ok'); }
        if (state === 'error') { input.classList.add('is-field-error'); fb.classList.add('err'); }
        if (state === 'info')  { fb.classList.add('info'); }
    }

    function clearFeedback(inputId, fbId) {
        const input = document.getElementById(inputId);
        const fb    = document.getElementById(fbId);
        if (input) input.classList.remove('is-field-ok', 'is-field-error');
        if (fb)    { fb.textContent = ''; fb.className = 'field-feedback'; }
    }

    // ─────────────────────────────────────────────
    // CHECK EN TIEMPO REAL (username / email)
    // Reutiliza ajax/auth.php?action=check
    // Si el valor no cambió respecto al original → no verifica
    // ─────────────────────────────────────────────

    async function checkProfileField(field) {
        clearTimeout(debounceT[field]);

        const inputId = field === 'username' ? 'profile-username' : 'profile-email';
        const fbId    = field === 'username' ? 'fb-username'      : 'fb-email';
        const val     = document.getElementById(inputId).value.trim();
        const original = field === 'username' ? originalUsername : originalEmail;

        clearFeedback(inputId, fbId);
        if (!val) return;

        // Si el valor es el mismo que tenía al cargar → no hay conflicto
        if (val.toLowerCase() === original.toLowerCase()) {
            setFeedback(inputId, fbId, 'ok',
                field === 'email' ? 'Tu email actual ✓' : 'Tu usuario actual ✓');
            return;
        }

        // Validación de formato local
        if (field === 'username' && !/^[a-zA-Z0-9_.\-]{3,20}$/.test(val)) {
            setFeedback(inputId, fbId, 'error', 'Letras, números, . - y _ · 3–20 caracteres');
            return;
        }
        if (field === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
            setFeedback(inputId, fbId, 'error', 'Formato de email inválido');
            return;
        }

        setFeedback(inputId, fbId, 'info', 'Verificando…');

        debounceT[field] = setTimeout(async () => {
            try {
                const res  = await fetch(
                    `${AJAX_CHECK_URL}?action=check&field=${field}&value=${encodeURIComponent(val)}`
                );
                const data = await res.json();

                if (data.exists) {
                    setFeedback(inputId, fbId, 'error',
                        field === 'email'
                            ? 'Este email ya está registrado.'
                            : 'Este usuario ya está en uso.');
                } else {
                    setFeedback(inputId, fbId, 'ok',
                        field === 'email' ? 'Email disponible ✓' : 'Usuario disponible ✓');
                }
            } catch {
                clearFeedback(inputId, fbId);
            }
        }, DEBOUNCE_MS);
    }

    // ─────────────────────────────────────────────
    // VALIDACIÓN DE CONTRASEÑA
    // ─────────────────────────────────────────────

    function evalNewPassword() {
        const val  = document.getElementById('new-password').value;
        const segs = [1,2,3,4].map(i => document.getElementById('pseg' + i));
        let score  = 0;

        if (val.length >= 8)  score++;
        if (val.length >= 12) score++;
        if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
        if (/[\d\W]/.test(val)) score++;

        const cls   = ['', 's-danger', 's-danger', 's-warn', 's-ok'];
        const label = ['', 'Muy débil', 'Débil', 'Aceptable', 'Fuerte'];

        segs.forEach((seg, i) => {
            seg.className = 'strength-seg ' + (i < score ? cls[score] : '');
        });

        if (!val) {
            clearFeedback('new-password', 'fb-new-password');
        } else if (val.length < 8) {
            setFeedback('new-password', 'fb-new-password', 'error', 'Mínimo 8 caracteres');
        } else if (!/[A-Za-z]/.test(val) || !/[0-9]/.test(val)) {
            setFeedback('new-password', 'fb-new-password', 'error', 'Debe incluir letras y números');
        } else {
            setFeedback('new-password', 'fb-new-password',
                score >= 3 ? 'ok' : 'error', label[score]);
        }

        // Re-evaluar confirmación si ya tiene algo
        if (document.getElementById('confirm-password').value) evalConfirmPassword();
    }

    function evalConfirmPassword() {
        const newPwd     = document.getElementById('new-password').value;
        const confirmPwd = document.getElementById('confirm-password').value;

        if (!confirmPwd) { clearFeedback('confirm-password', 'fb-confirm-password'); return; }

        if (newPwd === confirmPwd) {
            setFeedback('confirm-password', 'fb-confirm-password', 'ok', 'Las contraseñas coinciden ✓');
        } else {
            setFeedback('confirm-password', 'fb-confirm-password', 'error', 'Las contraseñas no coinciden');
        }
    }

    // ─────────────────────────────────────────────
    // RENDER INFO CARD
    // ─────────────────────────────────────────────

    function renderInfoCard(user) {
        const since = new Date(user.created_at).toLocaleDateString('es-DO', {
            day: '2-digit', month: '2-digit', year: 'numeric'
        });
        const barName = document.getElementById('bar-name'); if (barName) barName.textContent = user.name;
        document.getElementById('profile-info-card').innerHTML = `
            <i class="fas fa-user-circle fa-5x text-secondary mb-3"></i>
            <h5 id="info-name">${escHtml(user.name)}</h5>
            <p class="text-muted mb-1">
                <i class="fas fa-at"></i> <span id="info-username">${escHtml(user.username)}</span>
            </p>
            <p class="text-muted mb-1">
                <i class="fas fa-envelope"></i> <span id="info-email">${escHtml(user.email)}</span>
            </p>
            <p class="text-muted small">
                <i class="fas fa-calendar-alt"></i> Miembro desde: ${since}
            </p>`;
    }

    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // ─────────────────────────────────────────────
    // CARGAR PERFIL
    // ─────────────────────────────────────────────

    async function loadProfile() {
        try {
            const data = await request('get_profile');
            const user = data.user;

            document.getElementById('profile-name').value     = user.name;
            document.getElementById('profile-username').value = user.username;
            document.getElementById('profile-email').value    = user.email;

            // Guardar originales para comparar en checkProfileField
            originalUsername = user.username;
            originalEmail    = user.email;

            renderInfoCard(user);
        } catch (err) {
            showError(err.message, err.fullMessage);
        }
    }

    // ─────────────────────────────────────────────
    // ACTUALIZAR PERFIL
    // ─────────────────────────────────────────────

    async function updateProfile() {
        const name     = document.getElementById('profile-name').value.trim();
        const username = document.getElementById('profile-username').value.trim();
        const email    = document.getElementById('profile-email').value.trim();

        // Validaciones locales
        if (!name || !username || !email) {
            showError('Todos los campos son requeridos.');
            return;
        }
        if (!/^[a-zA-Z0-9_.\-]{3,20}$/.test(username)) {
            setFeedback('profile-username', 'fb-username', 'error',
                'Letras, números, . - y _ · 3–20 caracteres');
            showError('El nombre de usuario tiene un formato inválido.');
            return;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            setFeedback('profile-email', 'fb-email', 'error', 'Formato de email inválido');
            showError('El email no tiene un formato válido.');
            return;
        }

        // Bloquear si hay errores de disponibilidad marcados
        if (document.getElementById('profile-username').classList.contains('is-field-error') ||
            document.getElementById('profile-email').classList.contains('is-field-error')) {
            showError('Corrige los errores marcados antes de guardar.');
            return;
        }

        const btn = document.getElementById('btn-update-profile');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando…';

        try {
            const data = await request('update_profile', { name, username, email });
            showSuccess(data.message);

            // Actualizar originales tras guardar correctamente
            originalUsername = data.user.username;
            originalEmail    = data.user.email;

            // Actualizar tarjeta lateral
            const infoName     = document.getElementById('info-name');
            const infoUsername = document.getElementById('info-username');
            const infoEmail    = document.getElementById('info-email');
            if (infoName)     infoName.textContent     = data.user.name;
            if (infoUsername) infoUsername.textContent = data.user.username;
            if (infoEmail)    infoEmail.textContent    = data.user.email;

            // Resetear feedback a "ok" con los nuevos valores
            setFeedback('profile-username', 'fb-username', 'ok', 'Tu usuario actual ✓');
            setFeedback('profile-email',    'fb-email',    'ok', 'Tu email actual ✓');

        } catch (err) {
            showError(err.message, err.fullMessage);
        } finally {
            btn.disabled  = false;
            btn.innerHTML = '<i class="fas fa-save"></i> Actualizar Perfil';
        }
    }

    // ─────────────────────────────────────────────
    // CAMBIAR CONTRASEÑA
    // ─────────────────────────────────────────────

    async function changePassword() {
        const current_password = document.getElementById('current-password').value;
        const new_password     = document.getElementById('new-password').value;
        const confirm_password = document.getElementById('confirm-password').value;

        if (!current_password || !new_password || !confirm_password) {
            showError('Todos los campos son requeridos.');
            return;
        }
        if (new_password.length < 8 || !/[A-Za-z]/.test(new_password) || !/[0-9]/.test(new_password)) {
            setFeedback('new-password', 'fb-new-password', 'error', 'Mínimo 8 caracteres, con letras y números');
            showError('La contraseña nueva debe tener al menos 8 caracteres, con letras y números.');
            return;
        }
        if (new_password !== confirm_password) {
            setFeedback('confirm-password', 'fb-confirm-password', 'error', 'Las contraseñas no coinciden');
            showError('Las contraseñas nuevas no coinciden.');
            return;
        }

        const btn = document.getElementById('btn-change-password');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando…';

        try {
            const data = await request('change_password', {
                current_password, new_password, confirm_password,
            });
            showSuccess(data.message);

            document.getElementById('current-password').value = '';
            document.getElementById('new-password').value     = '';
            document.getElementById('confirm-password').value = '';

            // Limpiar barras y feedbacks
            [1,2,3,4].forEach(i => document.getElementById('pseg' + i).className = 'strength-seg');
            clearFeedback('new-password',     'fb-new-password');
            clearFeedback('confirm-password', 'fb-confirm-password');

        } catch (err) {
            showError(err.message, err.fullMessage);
        } finally {
            btn.disabled  = false;
            btn.innerHTML = '<i class="fas fa-key"></i> Cambiar Contraseña';
        }
    }

    // ─────────────────────────────────────────────
    // INIT
    // ─────────────────────────────────────────────
    loadProfile();

    return { updateProfile, changePassword, loadProfile, checkProfileField, evalNewPassword, evalConfirmPassword };
})();

console.log('[ProfileModule] Módulo cargado correctamente.');

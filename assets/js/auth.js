// assets/js/auth.js — lógica de la pantalla de acceso (login / registro / recuperación).
// Antes embebida en index.php.
// ═══════════════════════════════════════════════════════════════
//  CONFIG
// ═══════════════════════════════════════════════════════════════
const API            = 'ajax/auth.php';
const MAX_ATTEMPTS   = 10;
const LOCKOUT_MS     = 2 * 60 * 1000;    // 2 min bloqueo login (igual que ajax/auth.php)
const REG_COOLDOWN   = 5 * 60 * 1000;    // 5 min entre registros por dispositivo
const DEBOUNCE_MS    = 600;

const LS_ATTEMPTS    = 'cflow_login_attempts';
const LS_LOCKOUT     = 'cflow_lockout_until';
const LS_LAST_REG    = 'cflow_last_register';

// ═══════════════════════════════════════════════════════════════
//  HELPERS UI
// ═══════════════════════════════════════════════════════════════
const $ = id => document.getElementById(id);

function showMsg(id, text) {
    const el = $(id);
    el.textContent  = text;
    el.style.display = 'block';
}
function hideMsg(...ids) {
    ids.forEach(id => { $(id).style.display = 'none'; });
}
function setBusy(btnId, busy) {
    $(btnId).classList.toggle('loading', busy);
    $(btnId).disabled = busy;
}

function togglePassword(btn) {
    const input = $(btn.getAttribute('aria-controls'));
    const show  = input.type === 'password';
    input.type  = show ? 'text' : 'password';
    btn.classList.toggle('is-shown', show);
    btn.setAttribute('aria-label', show ? 'Ocultar contraseña' : 'Mostrar contraseña');
}

// ═══════════════════════════════════════════════════════════════
//  TABS
// ═══════════════════════════════════════════════════════════════
function switchTab(name) {
    document.querySelectorAll('.auth-tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.auth-panel').forEach(p => p.classList.remove('active'));
    $('tab-' + name)?.classList.add('active');      // «forgot» no tiene pestaña
    $('panel-' + name).classList.add('active');
}

// ═══════════════════════════════════════════════════════════════
//  LOGIN — RATE LIMIT (localStorage)
// ═══════════════════════════════════════════════════════════════
let lockInterval = null;

function getAttempts()    { return parseInt(localStorage.getItem(LS_ATTEMPTS) || '0'); }
function getLockUntil()   { return Math.min(parseInt(localStorage.getItem(LS_LOCKOUT) || '0'), Date.now() + LOCKOUT_MS); }

function isLocked() {
    const until = getLockUntil();
    if (until && Date.now() < until) return true;
    if (until) {                              // expiró, limpiar
        localStorage.removeItem(LS_LOCKOUT);
        localStorage.removeItem(LS_ATTEMPTS);
    }
    return false;
}

function recordFail(message) {
    const n = getAttempts() + 1;
    localStorage.setItem(LS_ATTEMPTS, n);
    if (n >= MAX_ATTEMPTS) {
        const until = Date.now() + LOCKOUT_MS;
        localStorage.setItem(LS_LOCKOUT, until);
        startCountdown(until);
    } else {
        const left = MAX_ATTEMPTS - n;
        showMsg('login-error', `${message} ${left} intento${left !== 1 ? 's' : ''} restante${left !== 1 ? 's' : ''}.`);
    }
}

function startCountdown(until) {
    hideMsg('login-error', 'login-warn', 'login-success');
    $('lockout-box').style.display = 'block';
    $('login-btn').disabled        = true;

    if (lockInterval) clearInterval(lockInterval);

    const tick = () => {
        const ms = until - Date.now();
        if (ms <= 0) {
            clearInterval(lockInterval);
            lockInterval = null;
            $('lockout-box').style.display = 'none';
            $('login-btn').disabled        = false;
            localStorage.removeItem(LS_LOCKOUT);
            localStorage.removeItem(LS_ATTEMPTS);
            return;
        }
        const m = Math.floor(ms / 60000);
        const s = Math.floor((ms % 60000) / 1000).toString().padStart(2, '0');
        $('lockout-timer').textContent = `${m}:${s}`;
    };
    tick();
    lockInterval = setInterval(tick, 500);
}

// Restaurar bloqueo si la página se recarga estando bloqueado
document.addEventListener('DOMContentLoaded', () => {
    if (isLocked()) startCountdown(getLockUntil());
});

// ═══════════════════════════════════════════════════════════════
//  LOGIN — SUBMIT → AJAX
// ═══════════════════════════════════════════════════════════════
async function doLogin() {
    hideMsg('login-error', 'login-warn', 'login-success');

    if (isLocked()) { startCountdown(getLockUntil()); return; }

    const username = $('login-username').value.trim();
    const password = $('login-password').value;

    if (!username || !password) {
        showMsg('login-warn', 'Completa todos los campos.');
        return;
    }

    setBusy('login-btn', true);
    try {
        const fd = new FormData();
        fd.append('action',   'login');
        fd.append('username', username);
        fd.append('password', password);
        if ($('login-remember').checked) fd.append('remember', '1');

        const res  = await fetch(API, { method: 'POST', body: fd });
        const data = await res.json();

        if (data.success) {
            localStorage.removeItem(LS_ATTEMPTS);
            localStorage.removeItem(LS_LOCKOUT);
            showMsg('login-success', '¡Bienvenido! Redirigiendo…');
            setTimeout(() => { window.location.href = data.redirect || './'; }, 600);
        } else {
            if (data.failed) recordFail(data.message);
            else showMsg('login-error', data.message);
        }
    } catch {
        showMsg('login-error', 'Error de conexión. Intenta de nuevo.');
    } finally {
        setBusy('login-btn', false);
    }
}

// ═══════════════════════════════════════════════════════════════
//  RECUPERAR CONTRASEÑA → AJAX
// ═══════════════════════════════════════════════════════════════
async function doForgot() {
    hideMsg('forgot-error', 'forgot-success');
    const who = $('forgot-who').value.trim();
    if (!who) { showMsg('forgot-error', 'Escribe tu usuario o tu email.'); return; }

    setBusy('forgot-btn', true);
    try {
        const fd = new FormData();
        fd.append('action', 'forgot');
        fd.append('who', who);
        const res  = await fetch(API, { method: 'POST', body: fd });
        const data = await res.json();
        showMsg(data.success ? 'forgot-success' : 'forgot-error', data.message);
    } catch {
        showMsg('forgot-error', 'Error de conexión. Intenta de nuevo.');
    } finally {
        setBusy('forgot-btn', false);
    }
}

// ═══════════════════════════════════════════════════════════════
//  REGISTER — COOLDOWN DE DISPOSITIVO
// ═══════════════════════════════════════════════════════════════
function canRegister() {
    const last = parseInt(localStorage.getItem(LS_LAST_REG) || '0');
    if (!last) return { ok: true };
    const diff = Date.now() - last;
    if (diff < REG_COOLDOWN) {
        const rem = REG_COOLDOWN - diff;
        const m   = Math.floor(rem / 60000);
        const s   = Math.ceil((rem % 60000) / 1000).toString().padStart(2, '0');
        return { ok: false, msg: `Espera ${m}:${s} min antes de crear otra cuenta desde este dispositivo.` };
    }
    return { ok: true };
}

// ═══════════════════════════════════════════════════════════════
//  REGISTER — CHECK EN TIEMPO REAL (username / email) → AJAX
// ═══════════════════════════════════════════════════════════════
const debounceT = {};

async function checkField(field) {
    clearTimeout(debounceT[field]);

    const input = $('reg-' + field);
    const msg   = $('msg-' + field);
    const val   = input.value.trim();

    input.classList.remove('field-error', 'field-ok');
    msg.textContent = '';
    msg.className   = 'field-msg';

    if (!val) return;

    // Validación local inmediata
    if (field === 'username' && !/^[a-zA-Z0-9_.\-]{3,20}$/.test(val)) {
        input.classList.add('field-error');
        msg.textContent = 'Letras, números, . - y _ · 3–20 caracteres';
        msg.className   = 'field-msg err';
        return;
    }
    if (field === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
        input.classList.add('field-error');
        msg.textContent = 'Formato de email inválido';
        msg.className   = 'field-msg err';
        return;
    }

    msg.textContent = 'Verificando…';

    // Consulta al backend con debounce
    debounceT[field] = setTimeout(async () => {
        try {
            const res  = await fetch(`${API}?action=check&field=${field}&value=${encodeURIComponent(val)}`);
            const data = await res.json();

            if (data.exists) {
                input.classList.add('field-error');
                msg.textContent = field === 'email'
                    ? 'Este email ya está registrado.'
                    : 'Este usuario ya está en uso.';
                msg.className = 'field-msg err';
            } else {
                input.classList.add('field-ok');
                msg.textContent = field === 'email' ? 'Email disponible ✓' : 'Usuario disponible ✓';
                msg.className   = 'field-msg ok';
            }
        } catch {
            msg.textContent = '';
        }
    }, DEBOUNCE_MS);
}

// ═══════════════════════════════════════════════════════════════
//  REGISTER — BARRA DE FUERZA DE CONTRASEÑA
// ═══════════════════════════════════════════════════════════════
function evalPassword() {
    const val  = $('reg-password').value;
    const msg  = $('msg-password');
    const segs = [1, 2, 3, 4].map(i => $('seg' + i));
    let score  = 0;

    if (val.length >= 8)  score++;
    if (val.length >= 10) score++;
    if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
    if (/[\d\W]/.test(val)) score++;

    const cls   = ['', 's-danger', 's-danger', 's-warn', 's-ok'];
    const label = ['', 'Muy débil', 'Débil', 'Aceptable', 'Fuerte'];

    segs.forEach((seg, i) => {
        seg.className = 'strength-seg ' + (i < score ? cls[score] : '');
    });

    if (!val) {
        msg.textContent = ''; msg.className = 'field-msg';
    } else if (val.length < 8) {
        msg.textContent = 'Mínimo 8 caracteres, con letras y números'; msg.className = 'field-msg err';
    } else if (!/[A-Za-z]/.test(val) || !/[0-9]/.test(val)) {
        msg.textContent = 'Debe incluir letras y números'; msg.className = 'field-msg err';
    } else {
        msg.textContent = label[score];
        msg.className   = 'field-msg ' + (score >= 3 ? 'ok' : 'err');
    }
}

// ═══════════════════════════════════════════════════════════════
//  REGISTER — SUBMIT → AJAX
// ═══════════════════════════════════════════════════════════════
async function doRegister() {
    hideMsg('reg-error', 'reg-warn', 'reg-success');

    const cooldown = canRegister();
    if (!cooldown.ok) { showMsg('reg-warn', cooldown.msg); return; }

    const name     = $('reg-name').value.trim();
    const username = $('reg-username').value.trim();
    const email    = $('reg-email').value.trim();
    const password = $('reg-password').value;

    // — Validaciones locales completas antes de ir al server —
    if (!name || !username || !email || !password) {
        showMsg('reg-warn', 'Completa todos los campos.');
        return;
    }
    if (!/^[a-zA-Z0-9_.\-]{3,20}$/.test(username)) {
        showMsg('reg-error', 'El usuario solo puede tener letras, números, punto, guion y _ (3–20 caracteres).');
        return;
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        showMsg('reg-error', 'Ingresa un email válido.');
        return;
    }
    if (password.length < 8 || !/[A-Za-z]/.test(password) || !/[0-9]/.test(password)) {
        showMsg('reg-error', 'La contraseña debe tener al menos 8 caracteres, con letras y números.');
        return;
    }
    if ($('reg-username').classList.contains('field-error') ||
        $('reg-email').classList.contains('field-error')) {
        showMsg('reg-error', 'Corrige los errores marcados antes de continuar.');
        return;
    }
    if (!$('reg-terms').checked) {
        showMsg('reg-error', 'Debes aceptar los Términos y la Política de privacidad para crear tu cuenta.');
        $('reg-terms').focus();
        return;
    }

    setBusy('register-btn', true);
    try {
        const fd = new FormData();
        fd.append('action',   'register');
        fd.append('name',     name);
        fd.append('username', username);
        fd.append('email',    email);
        fd.append('password', password);
        fd.append('accept_terms', '1');
        fd.append('website', $('reg-website').value);   // campo trampa antispam: las personas lo dejan vacío

        const res  = await fetch(API, { method: 'POST', body: fd });
        const data = await res.json();

        if (data.success && data.pending) {
            // la cuenta todavía no existe: se crea al confirmar el correo (sin cooldown, para poder corregirlo)
            $('check-email-address').textContent = email;
            switchTab('check-email');
        } else if (data.success) {
            localStorage.setItem(LS_LAST_REG, Date.now());
            localStorage.removeItem(LS_ATTEMPTS);
            localStorage.removeItem(LS_LOCKOUT);
            showMsg('reg-success', '¡Cuenta creada! Entrando…');
            setTimeout(() => { window.location.href = data.redirect || './'; }, 600);
        } else {
            showMsg('reg-error', data.message || 'Error al registrar.');
        }
    } catch {
        showMsg('reg-error', 'Error de conexión. Intenta de nuevo.');
    } finally {
        setBusy('register-btn', false);
    }
}

// ═══════════════════════════════════════════════════════════════
//  ENTER para enviar el formulario activo
// ═══════════════════════════════════════════════════════════════
document.addEventListener('keydown', e => {
    if (e.key !== 'Enter' || e.target.closest('button, a')) return;   // un botón ya responde a Enter por sí mismo
    if ($('panel-login').classList.contains('active'))    doLogin();
    if ($('panel-register').classList.contains('active') && $('reg-name')) doRegister();   // sin formulario si el registro está cerrado
    if ($('panel-forgot')?.classList.contains('active'))  doForgot();
});

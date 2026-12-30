// assets/js/reset.js — contraseña nueva (/restablecer): los mismos avisos que al crear la cuenta o cambiarla en el perfil.
// Las reglas son las de password_policy_error() (lib/security.php), que es quien manda en el servidor.
(() => {
    const form = document.getElementById('reset-form');
    if (!form) return;
    const pass    = document.getElementById('new-password');
    const confirm = document.getElementById('confirm-password');
    const passMsg = document.getElementById('msg-new-password');
    const confMsg = document.getElementById('msg-confirm-password');
    const segs    = form.querySelectorAll('.strength-seg');

    const meetsPolicy = v => v.length >= 8 && /[A-Za-z]/.test(v) && /[0-9]/.test(v);

    // ok: true (verde), false (rojo) o null (sin marcar)
    function feedback(input, msg, ok, text) {
        input.classList.toggle('field-ok', ok === true);
        input.classList.toggle('field-error', ok === false);
        msg.textContent = text;
        msg.className   = 'field-msg' + (ok === null ? '' : ok ? ' ok' : ' err');
    }

    function evalPassword() {
        const val = pass.value;
        let score = 0;
        if (val.length >= 8)  score++;
        if (val.length >= 10) score++;
        if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
        if (/[\d\W]/.test(val)) score++;

        const cls   = ['', 's-danger', 's-danger', 's-warn', 's-ok'];
        const label = ['', 'Muy débil', 'Débil', 'Aceptable', 'Fuerte'];
        segs.forEach((seg, i) => { seg.className = 'strength-seg ' + (i < score ? cls[score] : ''); });

        if (!val)                  feedback(pass, passMsg, null, '');
        else if (val.length < 8)   feedback(pass, passMsg, false, 'Mínimo 8 caracteres');
        else if (!meetsPolicy(val)) feedback(pass, passMsg, false, 'Debe incluir letras y números');
        else                       feedback(pass, passMsg, score >= 3, label[score]);
        evalConfirm();
    }

    function evalConfirm() {
        if (!confirm.value)                    feedback(confirm, confMsg, null, '');
        else if (confirm.value === pass.value) feedback(confirm, confMsg, true, 'Las contraseñas coinciden ✓');
        else                                   feedback(confirm, confMsg, false, 'Las contraseñas no coinciden');
    }

    pass.addEventListener('input', evalPassword);
    confirm.addEventListener('input', evalConfirm);

    form.querySelectorAll('.auth-eye').forEach(btn => btn.addEventListener('click', () => {
        const input = document.getElementById(btn.getAttribute('aria-controls'));
        const show  = input.type === 'password';
        input.type  = show ? 'text' : 'password';
        btn.classList.toggle('is-shown', show);
        btn.setAttribute('aria-label', show ? 'Ocultar contraseña' : 'Mostrar contraseña');
    }));

    form.addEventListener('submit', e => {
        if (!meetsPolicy(pass.value)) {
            e.preventDefault();
            feedback(pass, passMsg, false, 'Mínimo 8 caracteres, con letras y números');
            pass.focus();
        } else if (confirm.value !== pass.value) {
            e.preventDefault();
            feedback(confirm, confMsg, false, 'Las contraseñas no coinciden');
            confirm.focus();
        }
    });
})();

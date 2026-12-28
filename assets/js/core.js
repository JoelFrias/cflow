// assets/js/core.js — Utilidades compartidas por todos los módulos.
//
// Expone UN solo global: window.CF. No define ninguna otra variable global a propósito: los módulos
// declaran sus propias const/function de nivel superior y, si core.js definiera `esc` o `fmt` globales,
// cualquier módulo con una copia local fallaría con «Identifier 'esc' has already been declared»
// y la pantalla se quedaría en blanco.
//
// Se carga en <head> después de cf-states.js y antes de cualquier script de módulo (necesita SweetAlert2).
// Las pruebas están en tests/js/core.test.js (node --test tests/js).
(function (root) {
    'use strict';

    const HTML = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };

    /** Escapa HTML para insertar datos de usuario con innerHTML / plantillas. null/undefined → ''. */
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => HTML[c]);

    /** Literal JS seguro para usar dentro de onclick="…": JSON + escape de atributo HTML. */
    const jsArg = s => esc(JSON.stringify(String(s ?? '')));

    /** Número con 2 decimales y separadores es-DO (1,234.50). Nunca devuelve «NaN» por null/''. */
    const fmt = n => Number(n).toLocaleString('es-DO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const SYMBOL = { DOP: 'RD$', USD: 'US$' };
    /** Monto con símbolo de moneda: money(1500) → «RD$ 1,500.00»; money(20, 'USD') → «US$ 20.00». */
    const money = (n, cur = 'DOP') => (SYMBOL[cur] ?? cur) + ' ' +
        Number(n).toLocaleString(cur === 'USD' ? 'en-US' : 'es-DO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    /**
     * Aviso emergente (toast) arriba a la izquierda.
     *   opciones.title  → título en negrita y el mensaje como texto debajo (estilo «Error» / «¡Listo!»)
     *   opciones.timer  → ms (por defecto 5000 para errores, 3500 para el resto)
     *   opciones.*      → cualquier otra opción se pasa tal cual a Swal.fire (p. ej. el botón «Deshacer»)
     */
    function toast(icon, msg, opciones = {}) {
        const { title, tag, ...swal } = opciones;
        const base = { toast: true, position: 'top-start', icon, showConfirmButton: false, timerProgressBar: true,
                       timer: icon === 'error' ? 5000 : 3500 };
        return Swal.fire(title ? { ...base, title, text: msg, ...swal } : { ...base, title: msg, ...swal });
    }

    /** Toast de error + detalle técnico a la consola con la etiqueta del módulo: error(msg, detalle, { tag: 'Cards' }). */
    function error(msg, detalle, opciones = {}) {
        console.error('[' + (opciones.tag || 'CFlow') + ']', detalle ?? msg);
        return toast('error', msg, opciones);
    }

    const success = (msg, opciones = {}) => toast('success', msg, opciones);

    /**
     * Fecha YYYY-MM-DD en la hora LOCAL del dispositivo. No usar toISOString(): da la fecha en UTC y en RD (UTC-4)
     * desde las 8 p. m. ya es «mañana», así que lo registrado de noche no salía en el Inicio hasta el día siguiente.
     */
    const isoDate = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    const today = () => isoDate(new Date());

    root.CF = Object.freeze({ esc, jsArg, fmt, money, toast, error, success, isoDate, today });
})(window);

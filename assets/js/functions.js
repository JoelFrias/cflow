// assets/js/functions.js — Utilidades globales mínimas.
// (Se eliminó código muerto: viewCardTransactions, markReminderComplete, refreshDashboard,
//  handlers de #transType/#recurringCheck/#paymentCurrency y el auto-refresh, que ningún módulo usaba.)

document.addEventListener('DOMContentLoaded', function () {
    // Tooltips de Bootstrap
    if (window.bootstrap) {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
            new bootstrap.Tooltip(el);
        });
    }

    // Auto-cerrar mensajes flash a los 5 s
    setTimeout(function () {
        document.querySelectorAll('.alert-dismissible, .alert-auto').forEach(function (el) {
            el.style.transition = 'opacity .4s';
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 400);
        });
    }, 5000);
});

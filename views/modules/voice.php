<?php
// views/modules/voice.php — Registrar por voz: se dicta, se revisa y se confirma (assets/js/modules/voice.js).
?>

<div class="voz-box">
    <label class="form-label" for="voz-text">Cuenta lo que gastaste, cobraste o moviste</label>
    <textarea id="voz-text" class="form-control" rows="4" maxlength="1500"
              placeholder="Gasté 500 en comida con la Visa y ayer 300 en taxi en efectivo"></textarea>
    <p class="voz-hint" id="voz-hint">Escribe o dicta con tus palabras. Nada se guarda hasta que lo confirmes.</p>

    <div class="voz-actions">
        <button type="button" class="btn btn-outline-primary" id="voz-mic" hidden><i class="fas fa-microphone" aria-hidden="true"></i> <span>Hablar</span></button>
        <button type="button" class="btn btn-primary" id="voz-review"><i class="fas fa-list-check" aria-hidden="true"></i> Revisar</button>
    </div>

    <details class="voz-help">
        <summary>Ejemplos de lo que entiende</summary>
        <ul>
            <li>«Gasté 1,200 en gasolina con la Visa»</li>
            <li>«Me pagaron 25 mil de sueldo en la cuenta Popular»</li>
            <li>«Pasé 2,000 de la cuenta a efectivo»</li>
            <li>«Ayer pagué 350 en la farmacia y 90 en el metro, todo en efectivo»</li>
        </ul>
        <p>Di el monto, en qué fue y con qué pagaste, usando el nombre de tus cuentas y tarjetas.</p>
    </details>
</div>

<div id="voz-list" aria-live="polite"></div>

<div class="voz-footer" id="voz-footer" hidden>
    <button type="button" class="btn btn-success" id="voz-save"></button>
</div>

<script src="<?= asset('assets/js/voice-parser.js') ?>"></script>
<script src="<?= asset('assets/js/modules/voice.js') ?>"></script>

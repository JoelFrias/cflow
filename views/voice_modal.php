<?php
// views/voice_modal.php — Registrar por voz, disponible en cualquier pantalla (assets/js/voice-modal.js).
// Sin «fade»: el diálogo se abre al instante y el cuadro de texto puede tomar el foco en el mismo toque (iPhone).
?>
<div class="modal" id="vozModal" tabindex="-1" aria-labelledby="vozTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="vozTitle">Registrar por voz</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div id="voz-input">
                    <p class="voz-status" id="voz-status" role="status"></p>
                    <button type="button" class="btn btn-primary voz-mic" id="voz-mic" hidden><i class="fas fa-microphone" aria-hidden="true"></i> <span>Hablar</span></button>
                    <div class="voz-help" id="voz-help">
                        <p>Di <b>cuánto</b>, <b>en qué</b> y <b>con qué</b> pagaste. Por ejemplo:</p>
                        <ul>
                            <li><i class="fas fa-arrow-down" aria-hidden="true"></i> «Gasté 500 en comida en efectivo»</li>
                            <li><i class="fas fa-arrow-up" aria-hidden="true"></i> «Me pagaron 25 mil de sueldo en el banco»</li>
                            <li><i class="fas fa-exchange-alt" aria-hidden="true"></i> «Pasé 1,000 del banco a efectivo»</li>
                        </ul>
                        <p class="voz-safe"><i class="fas fa-shield-alt" aria-hidden="true"></i> Nada se guarda hasta que lo confirmes.</p>
                    </div>
                    <label class="form-label" for="voz-text" id="voz-label">O escríbelo aquí</label>
                    <textarea id="voz-text" class="form-control" rows="3" maxlength="1500" placeholder="Ej.: gasté 300 en taxi"></textarea>
                    <button type="button" class="btn btn-outline-primary voz-review" id="voz-review" hidden><i class="fas fa-list-check" aria-hidden="true"></i> Revisar</button>
                </div>
                <div id="voz-list" aria-live="polite"></div>
            </div>
            <div class="modal-footer" id="voz-footer" hidden>
                <button type="button" class="btn btn-success" id="voz-save"></button>
            </div>
        </div>
    </div>
</div>

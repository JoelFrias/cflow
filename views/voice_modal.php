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
                    <textarea id="voz-text" class="form-control" rows="3" maxlength="1500" aria-label="Lo que vas a registrar"
                              placeholder="Gasté 500 en comida con la Visa y ayer 300 en taxi en efectivo"></textarea>
                    <div class="voz-actions">
                        <button type="button" class="btn btn-outline-primary" id="voz-mic" hidden><i class="fas fa-microphone" aria-hidden="true"></i> <span>Hablar</span></button>
                        <button type="button" class="btn btn-primary" id="voz-review"><i class="fas fa-list-check" aria-hidden="true"></i> Revisar</button>
                    </div>
                </div>
                <div id="voz-list" aria-live="polite"></div>
            </div>
            <div class="modal-footer" id="voz-footer" hidden>
                <button type="button" class="btn btn-success" id="voz-save"></button>
            </div>
        </div>
    </div>
</div>

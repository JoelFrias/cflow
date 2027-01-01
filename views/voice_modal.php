<?php
// views/voice_modal.php — Registrar por voz, disponible en cualquier pantalla (assets/js/voice-modal.js).
// Sin «fade»: el diálogo se abre al instante y el cuadro de texto puede tomar el foco en el mismo toque (iPhone).
?>
<div class="modal voz-sheet" id="vozModal" tabindex="-1" aria-labelledby="vozTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="vozTitle">Registrar por voz</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div id="voz-input">
                    <button type="button" class="voz-mic" id="voz-mic" hidden><i class="fas fa-microphone" aria-hidden="true"></i><span>Hablar</span></button>
                    <p class="voz-status" id="voz-status" role="status"></p>
                    <label class="visually-hidden" for="voz-text" id="voz-label">O escríbelo aquí</label>
                    <textarea id="voz-text" class="form-control" rows="2" maxlength="1500" placeholder="«Gasté 500 en comida»"></textarea>
                    <div class="voz-help" id="voz-help">
                        <ul>
                            <li>Cuánto</li>
                            <li>En qué</li>
                            <li>Con qué pagaste</li>
                        </ul>
                        <p>Nada se guarda hasta que lo confirmes.</p>
                    </div>
                    <button type="button" class="btn voz-review" id="voz-review" hidden>Revisar</button>
                </div>
                <div id="voz-list" aria-live="polite"></div>
            </div>
            <div class="modal-footer" id="voz-footer" hidden>
                <button type="button" class="btn btn-success" id="voz-save"></button>
            </div>
        </div>
    </div>
</div>

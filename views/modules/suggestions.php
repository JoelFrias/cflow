<?php
// views/modules/suggestions.php — Errores y sugerencias (ajax/suggestions.php): llegan al panel y por correo
?>

<div class="rep-card">
    <p class="rep-intro">¿Algo falló o se te ocurre una mejora? Escríbelo aquí. Lo leemos y podemos responderte por correo.</p>

    <fieldset class="rep-types">
        <legend class="form-label">¿Qué quieres enviar?</legend>
        <label class="rep-type"><input type="radio" name="rep-type" value="bug" checked><span><i class="fas fa-bug" aria-hidden="true"></i> Un error</span></label>
        <label class="rep-type"><input type="radio" name="rep-type" value="idea"><span><i class="fas fa-lightbulb" aria-hidden="true"></i> Una sugerencia</span></label>
    </fieldset>

    <label class="form-label" for="rep-message">Tu mensaje</label>
    <textarea id="rep-message" class="form-control" rows="7" maxlength="2000"
              placeholder="¿Qué estabas haciendo y qué pasó?" aria-describedby="rep-hint"></textarea>
    <div class="rep-meta">
        <span id="rep-hint">No escribas contraseñas ni datos de tus tarjetas.</span>
        <span id="rep-count">0 / 2000</span>
    </div>

    <button type="button" class="btn btn-primary" id="rep-send"><i class="fas fa-paper-plane" aria-hidden="true"></i> Enviar</button>
</div>

<script src="<?= asset('assets/js/modules/suggestions.js') ?>"></script>

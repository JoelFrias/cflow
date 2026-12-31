<?php /* Confirmaciones del panel y la contraseña que se pide otra vez antes de lo que no tiene vuelta atrás. */ ?>
<dialog id="confirm-dialog" class="adm-dialog">
    <form method="dialog">
        <p id="confirm-message"></p>
        <div class="adm-dialog-buttons">
            <button type="submit" class="adm-small" value="cancel">Cancelar</button>
            <button type="submit" class="adm-small adm-primary" value="ok" id="confirm-ok">Continuar</button>
        </div>
    </form>
</dialog>
<dialog id="password-dialog" class="adm-dialog">
    <form method="dialog" id="password-form">
        <label for="password-input" id="password-message">Escribe tu contraseña para continuar.</label>
        <input type="password" id="password-input" autocomplete="current-password" required>
        <button type="submit" class="adm-btn" value="ok">Continuar</button>
        <button type="submit" class="adm-link" value="cancel" formnovalidate>Cancelar</button>
    </form>
</dialog>

<?php /* Se pide la contraseña otra vez antes de lo que no tiene vuelta atrás. */ ?>
<dialog id="password-dialog" class="adm-dialog">
    <form method="dialog" id="password-form">
        <label for="password-input" id="password-message">Escribe tu contraseña para continuar.</label>
        <input type="password" id="password-input" autocomplete="current-password" required>
        <button type="submit" class="adm-btn" value="ok">Continuar</button>
        <button type="submit" class="adm-link" value="cancel" formnovalidate>Cancelar</button>
    </form>
</dialog>

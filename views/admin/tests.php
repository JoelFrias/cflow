<?php /* Cuentas de prueba. Recibe $accounts y $flash (lib/demo_data.php). */ ?>
<main class="adm-main">
    <h1>Cuentas de prueba</h1>
<?php if ($flash): ?>
    <p class="adm-flash" role="status"><?= htmlspecialchars($flash) ?></p>
<?php endif; ?>
    <p class="adm-status" id="test-status" role="status"></p>

    <section class="adm-card">
        <h2>Nueva cuenta</h2>
        <form id="test-form" class="adm-form" novalidate>
            <label>Usuario
                <input name="username" maxlength="20" autocomplete="off" autocapitalize="none" spellcheck="false" required>
            </label>
            <label>Contraseña <small>(vacía: se genera una)</small>
                <input name="new_password" maxlength="72" autocomplete="off" autocapitalize="none" spellcheck="false">
            </label>
            <label>Datos
                <select name="profile">
<?php foreach (DEMO_PROFILES as $key => $label): ?>
                    <option value="<?= $key ?>"<?= $key === 'completa' ? ' selected' : '' ?>><?= $label ?></option>
<?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="adm-btn">Crear</button>
        </form>
        <p class="adm-muted">Vacía: recién registrada. Básica: efectivo, banco y tarjeta. Completa: seis meses de todos los módulos. Volumen: <?= number_format(DEMO_VOLUME) ?> movimientos (tarda un poco). No envían correos.</p>
    </section>

    <section class="adm-card">
        <h2>Creadas (<?= count($accounts) ?>)</h2>
<?php if (!$accounts): ?>
        <p class="adm-muted">Todavía no hay ninguna.</p>
<?php else: ?>
        <ul class="adm-list">
<?php foreach ($accounts as $a): $user = htmlspecialchars($a['username']); ?>
            <li>
                <div><strong><?= $user ?></strong> <span class="adm-muted"><?= htmlspecialchars($a['name']) ?> · <?= number_format((int) $a['movements']) ?> movimientos · <?= date('d/m/Y', strtotime($a['created_at'])) ?></span></div>
                <div class="adm-actions">
                    <button type="button" class="adm-small adm-primary" data-act="test_enter" data-id="<?= (int) $a['id'] ?>">Entrar como</button>
                    <select aria-label="Perfil para reiniciar <?= $user ?>">
<?php foreach (DEMO_PROFILES as $key => $label): ?>
                        <option value="<?= $key ?>"<?= $a['name'] === "Prueba $label" ? ' selected' : '' ?>><?= $label ?></option>
<?php endforeach; ?>
                    </select>
                    <button type="button" class="adm-small" data-act="test_reset" data-id="<?= (int) $a['id'] ?>" data-confirm="¿Borrar los datos de <?= $user ?> y generarlos de nuevo?">Reiniciar</button>
                    <button type="button" class="adm-small adm-danger" data-act="test_delete" data-id="<?= (int) $a['id'] ?>" data-confirm="¿Borrar la cuenta <?= $user ?> con todos sus datos?">Borrar</button>
                </div>
            </li>
<?php endforeach; ?>
        </ul>
        <button type="button" class="adm-small adm-danger" data-act="test_delete_all" data-confirm="¿Borrar TODAS las cuentas de prueba?">Borrar todas</button>
<?php endif; ?>
    </section>

    <dialog id="password-dialog" class="adm-dialog">
        <form method="dialog" id="password-form">
            <label for="password-input" id="password-message">Escribe tu contraseña para continuar.</label>
            <input type="password" id="password-input" autocomplete="current-password" required>
            <button type="submit" class="adm-btn" value="ok">Continuar</button>
            <button type="submit" class="adm-link" value="cancel" formnovalidate>Cancelar</button>
        </form>
    </dialog>
</main>

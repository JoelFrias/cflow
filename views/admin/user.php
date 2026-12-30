<?php
/* Ficha de una cuenta. Recibe $user (fila de users) y $detail (admin_user_detail). Sin montos ni descripciones. */
$when = fn(?string $d) => $d ? date('d/m/Y H:i', strtotime($d)) : '—';
$id   = (int) $user['id'];
$name = htmlspecialchars($user['username']);
$u    = $user;
?>
<main class="adm-main">
    <p><a href="/admin?s=usuarios">← Usuarios</a></p>
    <h1><?= $name ?><?php require __DIR__ . '/badges.php'; ?></h1>

    <section class="adm-card">
        <dl class="adm-data">
            <dt>Nombre</dt><dd><?= htmlspecialchars($user['name']) ?></dd>
            <dt>Correo</dt><dd><?= htmlspecialchars($user['email']) ?><br><span class="adm-muted"><?= $user['email_verified_at'] ? 'Confirmado el ' . $when($user['email_verified_at']) : 'Sin confirmar' ?></span></dd>
            <dt>Alta</dt><dd><?= $when($user['created_at']) ?></dd>
            <dt>Última entrada</dt><dd><?= $when($user['last_login_at']) ?></dd>
            <dt>Última visita</dt><dd><?= $when($user['last_seen_at']) ?></dd>
            <dt>Último movimiento</dt><dd><?= $when($detail['last_movement'] ?: null) ?></dd>
            <dt>Cambió la contraseña</dt><dd><?= $when($user['password_changed_at'] ?? null) ?></dd>
        </dl>
    </section>

    <section class="adm-card">
        <h2>Cuánto tiene</h2>
        <dl class="adm-counts">
<?php foreach ($detail['counts'] as $label => $n): ?>
            <div><dt><?= $label ?></dt><dd><?= number_format($n) ?></dd></div>
<?php endforeach; ?>
        </dl>
    </section>

    <section class="adm-card">
        <h2>Acciones</h2>
        <div class="adm-actions">
<?php if ($user['status'] === 'active'): ?>
            <button type="button" class="adm-small adm-danger" data-act="user_suspend" data-id="<?= $id ?>" data-confirm="¿Suspender a <?= $name ?>? No podrá entrar hasta que la reactives.">Suspender</button>
<?php else: ?>
            <button type="button" class="adm-small adm-primary" data-act="user_activate" data-id="<?= $id ?>">Reactivar</button>
<?php endif; ?>
            <button type="button" class="adm-small" data-act="user_sessions" data-id="<?= $id ?>" data-confirm="¿Cerrar las sesiones de <?= $name ?> en todos sus dispositivos?">Cerrar sus sesiones</button>
<?php if (!$user['is_test']): ?>
            <button type="button" class="adm-small" data-act="user_reset" data-id="<?= $id ?>" data-confirm="¿Enviar a <?= $name ?> el correo para cambiar la contraseña?">Enviar cambio de contraseña</button>
<?php endif; ?>
<?php if ($user['email_verified_at'] && !$user['is_test']): ?>
            <button type="button" class="adm-small" data-act="export_send" data-id="<?= $id ?>" data-confirm="¿<?= $name ?> pidió sus datos? Se enviarán a su correo confirmado.">Enviarle sus datos</button>
<?php endif; ?>
<?php if (!$user['email_verified_at']): ?>
<?php if (!$user['is_test']): ?>
            <button type="button" class="adm-small" data-act="user_resend" data-id="<?= $id ?>">Reenviar confirmación</button>
<?php endif; ?>
            <button type="button" class="adm-small" data-act="user_verify" data-id="<?= $id ?>" data-confirm="¿Dar el correo de <?= $name ?> por confirmado sin que lo demuestre?">Marcar como confirmado</button>
<?php endif; ?>
        </div>
    </section>

    <section class="adm-card">
        <h2>Borrar la cuenta</h2>
        <p>Se borran la cuenta y todos sus datos, de inmediato y sin vuelta atrás.</p>
        <form id="delete-form" class="adm-form" data-id="<?= $id ?>" data-user="<?= $name ?>" novalidate>
            <label>Escribe <code><?= $name ?></code> para confirmar
                <input name="confirm" autocomplete="off" autocapitalize="none" spellcheck="false">
            </label>
            <button type="submit" class="adm-small adm-danger">Borrar definitivamente</button>
        </form>
    </section>

<?php if ($detail['history']): ?>
    <section class="adm-card">
        <h2>Lo que has hecho con esta cuenta</h2>
        <ul class="adm-pending">
<?php foreach ($detail['history'] as $a): ?>
            <li><?= $when($a['created_at']) ?> · <?= htmlspecialchars(ADMIN_LOG_LABELS[$a['action']] ?? $a['action']) ?></li>
<?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
</main>

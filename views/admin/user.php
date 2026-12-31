<?php
/* Ficha de una cuenta. Recibe $user (fila de users) y $detail (admin_user_detail). Sin montos ni descripciones. */
$when = fn(?string $d) => $d ? date('d/m/Y H:i', strtotime($d)) : '—';
$id   = (int) $user['id'];
$name = adm_e($user['username']);
$u    = $user;
$countIcons = ['Cuentas' => 'database', 'Tarjetas' => 'lock', 'Movimientos' => 'activity', 'Categorías propias' => 'tag', 'Presupuestos' => 'sliders',
               'Metas' => 'check', 'Deudas' => 'alert', 'Recurrentes' => 'refresh', 'Recordatorios' => 'clock', 'Dispositivos recordados' => 'shield'];
$action = fn(string $icon, string $title, string $help, string $attributes, bool $danger = false) =>
    '<button type="button" class="adm-action' . ($danger ? ' is-danger' : '') . '" ' . $attributes . '><span class="adm-chip-icon is-' . ($danger ? 'red' : 'blue') . '">'
    . adm_icon($icon) . '</span><span class="adm-row-main"><strong>' . $title . '</strong><small>' . $help . '</small></span></button>';
?>
<main class="adm-main">
    <p><a class="adm-back" href="/admin?s=usuarios"><?= adm_icon('back') ?> Usuarios</a></p>

    <section class="adm-card adm-profile">
        <?= adm_avatar($user['username'], 'is-big') ?>
        <div class="adm-row-main">
            <h1><?= $name ?><?php require __DIR__ . '/badges.php'; ?></h1>
            <p><?= adm_e($user['name']) ?></p>
            <p><?= adm_e($user['email']) ?> · <?= $user['email_verified_at'] ? 'confirmado el ' . $when($user['email_verified_at']) : 'sin confirmar' ?></p>
        </div>
    </section>

    <div class="adm-counts">
<?php foreach ($detail['counts'] as $label => $n): ?>
        <div class="adm-count-card"><?= adm_icon($countIcons[$label] ?? 'database') ?><strong><?= number_format($n) ?></strong><span><?= $label ?></span></div>
<?php endforeach; ?>
    </div>

    <div class="adm-cols">
        <div>
            <section class="adm-card">
                <?php adm_card_head('clock', 'Actividad'); ?>
                <dl class="adm-data">
                    <dt>Alta</dt><dd><?= $when($user['created_at']) ?></dd>
                    <dt>Última entrada</dt><dd><?= $when($user['last_login_at']) ?></dd>
                    <dt>Última visita</dt><dd><?= $when($user['last_seen_at']) ?></dd>
                    <dt>Último movimiento</dt><dd><?= $when($detail['last_movement'] ?: null) ?></dd>
                    <dt>Cambió la contraseña</dt><dd><?= $when($user['password_changed_at'] ?? null) ?></dd>
                </dl>
            </section>

<?php if ($detail['history']): ?>
            <section class="adm-card">
                <?php adm_card_head('shield', 'Lo que has hecho con esta cuenta'); ?>
                <ul class="adm-timeline">
<?php foreach ($detail['history'] as $a): ?>
                    <li><strong><?= adm_e(ADMIN_LOG_LABELS[$a['action']] ?? $a['action']) ?></strong><small><?= $when($a['created_at']) ?></small></li>
<?php endforeach; ?>
                </ul>
            </section>
<?php endif; ?>
        </div>

        <div>
            <section class="adm-card">
                <?php adm_card_head('sliders', 'Acciones'); ?>
                <div class="adm-action-list">
<?php
if ($user['status'] === 'active') {
    echo $action('lock', 'Suspender', 'No podrá entrar hasta que la reactives', 'data-act="user_suspend" data-id="' . $id . '" data-confirm="¿Suspender a ' . $name . '? No podrá entrar hasta que la reactives."', true);
} else {
    echo $action('check', 'Reactivar', 'Vuelve a poder entrar', 'data-act="user_activate" data-id="' . $id . '"');
}
echo $action('logout', 'Cerrar sus sesiones', 'En todos sus dispositivos', 'data-act="user_sessions" data-id="' . $id . '" data-confirm="¿Cerrar las sesiones de ' . $name . ' en todos sus dispositivos?"');
if (!$user['is_test']) echo $action('refresh', 'Enviar cambio de contraseña', 'Le llega un enlace por correo', 'data-act="user_reset" data-id="' . $id . '" data-confirm="¿Enviar a ' . $name . ' el correo para cambiar la contraseña?"');
if ($user['email_verified_at'] && !$user['is_test']) echo $action('send', 'Enviarle sus datos', 'A su correo confirmado', 'data-act="export_send" data-id="' . $id . '" data-confirm="¿' . $name . ' pidió sus datos? Se enviarán a su correo confirmado."');
if (!$user['email_verified_at']) {
    if (!$user['is_test']) echo $action('mail', 'Reenviar confirmación', 'El correo para confirmar su dirección', 'data-act="user_resend" data-id="' . $id . '"');
    echo $action('check', 'Marcar como confirmado', 'Sin que lo demuestre', 'data-act="user_verify" data-id="' . $id . '" data-confirm="¿Dar el correo de ' . $name . ' por confirmado sin que lo demuestre?"');
}
?>
                </div>
            </section>

            <section class="adm-card is-danger">
                <?php adm_card_head('trash', 'Borrar la cuenta', 'Se borran la cuenta y todos sus datos, de inmediato y sin vuelta atrás.'); ?>
                <form id="delete-form" class="adm-form" data-id="<?= $id ?>" data-user="<?= $name ?>" novalidate>
                    <label>Escribe <code><?= $name ?></code> para confirmar
                        <input name="confirm" autocomplete="off" autocapitalize="none" spellcheck="false">
                    </label>
                    <button type="submit" class="adm-small adm-danger">Borrar definitivamente</button>
                </form>
            </section>
        </div>
    </div>
</main>

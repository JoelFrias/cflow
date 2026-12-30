<?php /* Bloqueos, seguridad de tu acceso y registro de lo hecho en el panel. Recibe $blocks, $actions y $recovery. */
$when = fn(string $d) => date('d/m H:i', strtotime($d));
$who  = fn(array $b) => $b['user_id'] ? '<a href="/admin?s=usuarios&amp;u=' . $b['user_id'] . '">' . htmlspecialchars($b['who']) . '</a>' : htmlspecialchars($b['who']);
?>
<main class="adm-main">
    <h1>Seguridad</h1>
    <section class="adm-card">
        <h2>Bloqueados ahora</h2>
<?php if (!$blocks['blocked']): ?>
        <p class="adm-muted">Nadie está bloqueado por demasiados intentos.</p>
<?php else: ?>
        <ul class="adm-list">
<?php foreach ($blocks['blocked'] as $b): ?>
            <li>
                <strong><?= $who($b) ?></strong><br>
                <span class="adm-muted"><?= $b['label'] ?> · <?= $b['count'] ?> intentos · último <?= $when($b['last']) ?></span>
                <div class="adm-actions"><button type="button" class="adm-small" data-act="unblock" data-id="<?= $b['id'] ?>">Desbloquear</button></div>
            </li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
    </section>
<?php if ($blocks['failed']): ?>
    <section class="adm-card">
        <h2>Intentos de entrar que fallaron</h2>
        <p class="adm-muted">Últimas 24 horas</p>
        <div class="adm-scroll">
            <table class="adm-table">
                <thead><tr><th>Quién</th><th>Límite</th><th>Intentos</th><th>Último</th></tr></thead>
                <tbody>
<?php foreach ($blocks['failed'] as $b): ?>
                    <tr><td><?= $who($b) ?></td><td><?= $b['label'] ?></td><td><?= $b['count'] ?></td><td><?= $when($b['last']) ?></td></tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
    <section class="adm-card">
        <h2>Tu acceso</h2>
        <p>La sesión se cierra tras 30 minutos sin uso y, como máximo, a las 8 horas.</p>
        <p>Códigos de recuperación sin usar: <strong><?= $recovery ?></strong> de <?= ADMIN_RECOVERY ?>.</p>
    </section>
    <section class="adm-card">
        <h2>Actividad reciente</h2>
        <div class="adm-scroll">
            <table class="adm-table">
                <thead><tr><th>Fecha</th><th>Acción</th><th>Dirección IP</th></tr></thead>
                <tbody>
<?php foreach ($actions as $a): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i', strtotime($a['created_at'])) ?></td>
                        <td>
                            <?= htmlspecialchars(ADMIN_LOG_LABELS[$a['action']] ?? $a['action']) ?><?= $a['details'] !== '' ? ' · ' . htmlspecialchars($a['details']) : '' ?>
<?php if ($a['target_user_id']): ?>
                            · <a href="/admin?s=usuarios&amp;u=<?= (int) $a['target_user_id'] ?>">ver cuenta</a>
<?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($a['ip']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

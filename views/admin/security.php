<?php /* Seguridad de tu acceso y registro de lo hecho en el panel. Recibe $actions y $recovery. */ ?>
<main class="adm-main">
    <h1>Seguridad</h1>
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

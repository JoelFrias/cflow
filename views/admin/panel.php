<?php
/* Inicio del panel. Recibe $actions y $recovery. */
$labels = [
    'entrada'            => 'Entraste al panel',
    'codigo_activado'    => 'Autenticador activado',
    'codigo_incorrecto'  => 'Código incorrecto',
    'recuperacion_usada' => 'Usaste un código de recuperación',
    'prueba_creada'      => 'Creaste una cuenta de prueba',
    'prueba_reiniciada'  => 'Reiniciaste una cuenta de prueba',
    'prueba_borrada'     => 'Borraste una cuenta de prueba',
    'pruebas_borradas'   => 'Borraste las cuentas de prueba',
    'entro_como'         => 'Entraste como',
    'clave_incorrecta'   => 'Contraseña incorrecta al confirmar',
];
?>
<main class="adm-main">
    <h1>Panel</h1>
    <section class="adm-card">
        <h2>Seguridad</h2>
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
                        <td><?= htmlspecialchars($labels[$a['action']] ?? $a['action']) ?><?= $a['details'] !== '' ? ' · ' . htmlspecialchars($a['details']) : '' ?></td>
                        <td><?= htmlspecialchars($a['ip']) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <p class="adm-muted">El resumen de la app, los usuarios y los avisos llegan en las próximas fases.</p>
</main>

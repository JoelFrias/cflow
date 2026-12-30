<?php /* Sección que necesita una migración que aún no se ha corrido. Recibe $title y $migration. */ ?>
<main class="adm-main">
    <h1><?= htmlspecialchars($title) ?></h1>
    <section class="adm-card">
        <p>Falta correr la migración <code>database/migrations/<?= htmlspecialchars($migration) ?></code> en la base de datos.</p>
        <p class="adm-muted">En el hosting se corre una vez en phpMyAdmin. El resto de la aplicación funciona igual mientras tanto.</p>
    </section>
</main>

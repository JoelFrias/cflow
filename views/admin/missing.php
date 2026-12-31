<?php /* Sección que necesita una migración que aún no se ha corrido. Recibe $title y $migration. */ ?>
<main class="adm-main">
    <?php adm_head($title); ?>
    <section class="adm-card is-warn">
        <?php adm_card_head('database', 'Falta un paso en la base de datos'); ?>
        <p>Corre la migración <code>database/migrations/<?= adm_e($migration) ?></code>.</p>
        <p class="adm-hint">En el hosting se corre una vez en phpMyAdmin. El resto de la aplicación funciona igual mientras tanto.</p>
    </section>
</main>

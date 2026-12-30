<?php
/* Novedades desde la última visita (lib/changelog.php). Recibe $news. Se abre y se marca como vista en assets/js/news.js. */
$newsMonths = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
?>
<div class="modal fade" id="newsModal" tabindex="-1" aria-labelledby="newsTitle" aria-hidden="true" data-latest="<?= changelog_latest() ?>">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content cf-modal">
            <div class="modal-header">
                <h2 class="modal-title" id="newsTitle">Novedades en CFlow</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
<?php foreach ($news as $entry): [$y, $m, $d] = array_map('intval', explode('-', $entry['date'])); ?>
                <section class="news-entry" data-n="<?= (int) $entry['n'] ?>">
                    <h3><?= htmlspecialchars($entry['title']) ?></h3>
                    <p class="news-date"><?= $d ?> de <?= $newsMonths[$m - 1] ?> de <?= $y ?></p>
<?php foreach (CHANGELOG_KINDS as $kind => $label): if (empty($entry[$kind])) continue; ?>
                    <p class="news-kind news-<?= $kind ?>"><?= $label ?></p>
                    <ul>
<?php foreach ($entry[$kind] as $text): ?>
                        <li><?= htmlspecialchars($text) ?></li>
<?php endforeach; ?>
                    </ul>
<?php endforeach; ?>
                </section>
<?php endforeach; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Entendido</button>
            </div>
        </div>
    </div>
</div>

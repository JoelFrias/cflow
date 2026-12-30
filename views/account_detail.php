<?php
// views/account_detail.php — Movimientos y gráficas de una cuenta o tarjeta (?module=accounts|cards&id=N).
// Lo incluye main_layout en lugar del módulo; los datos los pide assets/js/account-detail.js a ajax/account_report.php.
require_once __DIR__ . '/../lib/account_report.php';

$detail     = report_account($pdo, (int) $user_id, $detail_id);
$is_card    = $detail ? $detail['is_card'] : $current_module === 'cards';
$back       = $is_card ? 'cards' : 'accounts';
$back_title = CF_MODULES[$back]['title'];
?>
<div class="rp" id="rp">
    <a class="rp-back" href="?module=<?= $back ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> <?= $back_title ?></a>
<?php if (!$detail): ?>
    <?= cf_page_title($back) ?>
    <div class="cf-empty"><i class="fas fa-circle-question" aria-hidden="true"></i><p>Esa <?= $is_card ? 'tarjeta' : 'cuenta' ?> no existe o ya fue eliminada.</p></div>
</div>
<?php return; endif; ?>
    <?= cf_page_title($back, $detail['name']) ?>

    <div class="rp-filters">
        <select class="form-select rp-switch" id="rp-switch" aria-label="Ver otra cuenta o tarjeta">
<?php foreach (report_switch_list($pdo, (int) $user_id) as $group => $items): if (!$items) continue; ?>
            <optgroup label="<?= $group === 'cards' ? 'Tarjetas' : 'Cuentas' ?>">
<?php foreach ($items as $a): ?>
                <option value="?module=<?= $group ?>&amp;id=<?= (int) $a['id'] ?>"<?= (int) $a['id'] === $detail_id ? ' selected' : '' ?>><?= htmlspecialchars($a['name'], ENT_QUOTES) ?></option>
<?php endforeach; ?>
            </optgroup>
<?php endforeach; ?>
        </select>
        <div class="rp-seg" id="rp-currency" role="group" aria-label="Moneda de la tarjeta" hidden>
            <button type="button" data-currency="DOP" aria-pressed="true">RD$</button>
            <button type="button" data-currency="USD" aria-pressed="false">US$</button>
        </div>
        <div class="rp-periods" id="rp-periods" role="group" aria-label="Período">
            <button type="button" class="cf-chip" data-period="month" aria-pressed="false">Este mes</button>
            <button type="button" class="cf-chip" data-period="prev_month" aria-pressed="false">Mes pasado</button>
            <button type="button" class="cf-chip" data-period="3m" aria-pressed="false">3 meses</button>
            <button type="button" class="cf-chip active" data-period="6m" aria-pressed="true">6 meses</button>
            <button type="button" class="cf-chip" data-period="12m" aria-pressed="false">12 meses</button>
            <button type="button" class="cf-chip" data-period="year" aria-pressed="false">Este año</button>
        </div>
    </div>

    <div id="rp-state" role="status"></div>

    <div id="rp-body" hidden data-id="<?= $detail_id ?>">
        <p class="rp-range" id="rp-range"></p>
        <div class="cf-bar"><div class="cf-bar-stats" id="rp-stats"></div></div>
        <p class="rp-note" id="rp-note" hidden></p>

        <section class="rp-card" id="rp-cycle" hidden aria-labelledby="rp-cycle-title">
            <h2 id="rp-cycle-title"><i class="fas fa-calendar-day" aria-hidden="true"></i> Corte y pago</h2>
            <div id="rp-cycle-body"></div>
        </section>

        <div class="rp-grid">
            <section class="rp-card" aria-labelledby="rp-months-title">
                <div class="rp-head">
                    <h2 id="rp-months-title"><i class="fas fa-chart-column" aria-hidden="true"></i> <?= $is_card ? 'Consumos y pagos por mes' : 'Ingresos y gastos por mes' ?></h2>
<?php if (!$is_card): ?>
                    <label class="rp-check"><input type="checkbox" id="rp-transfers"> Incluir transferencias</label>
<?php endif; ?>
                </div>
                <div id="rp-months"></div>
                <details class="rp-details"><summary>Ver en tabla</summary><div class="rp-table" id="rp-months-table"></div></details>
            </section>

            <section class="rp-card" aria-labelledby="rp-trend-title">
                <h2 id="rp-trend-title"><i class="fas fa-chart-line" aria-hidden="true"></i> <?= $is_card ? 'Cómo se ha movido la deuda' : 'Cómo se ha movido el saldo' ?></h2>
                <div id="rp-trend"></div>
                <p class="rp-caption" id="rp-trend-caption"></p>
            </section>

            <section class="rp-card" aria-labelledby="rp-out-title">
                <h2 id="rp-out-title"><i class="fas fa-tags" aria-hidden="true"></i> <?= $is_card ? 'Consumos por categoría' : 'Gastos por categoría' ?></h2>
                <div id="rp-cat-out"></div>
            </section>

<?php if (!$is_card): ?>
            <section class="rp-card" aria-labelledby="rp-in-title">
                <h2 id="rp-in-title"><i class="fas fa-hand-holding-dollar" aria-hidden="true"></i> Ingresos por categoría</h2>
                <div id="rp-cat-in"></div>
            </section>
<?php endif; ?>

            <section class="rp-card" aria-labelledby="rp-top-title">
                <h2 id="rp-top-title"><i class="fas fa-sort-amount-down" aria-hidden="true"></i> <?= $is_card ? 'Consumos más grandes' : 'Gastos más grandes' ?></h2>
                <ul class="rp-list" id="rp-top"></ul>
            </section>
        </div>

        <section class="rp-card" aria-labelledby="rp-mov-title">
            <div class="rp-head">
                <h2 id="rp-mov-title"><i class="fas fa-list" aria-hidden="true"></i> Movimientos <span class="rp-count" id="rp-count"></span></h2>
                <div class="rp-seg" id="rp-filter" role="group" aria-label="Filtrar movimientos">
                    <button type="button" data-filter="all" aria-pressed="true">Todos</button>
                    <button type="button" data-filter="up" aria-pressed="false"><?= $is_card ? 'Consumos' : 'Entradas' ?></button>
                    <button type="button" data-filter="down" aria-pressed="false"><?= $is_card ? 'Pagos' : 'Salidas' ?></button>
                </div>
            </div>
            <ul class="rp-list" id="rp-movements"></ul>
            <button type="button" class="cf-bar-btn is-ghost rp-more" id="rp-more" hidden>Ver más</button>
        </section>
    </div>
</div>
<script src="<?= asset('assets/js/account-detail.js') ?>"></script>

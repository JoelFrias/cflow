<?php
// lib/account_report.php — La pantalla de una cuenta o de una tarjeta: sus movimientos, las cifras del período y las series
// de las gráficas. En una cuenta se sigue el SALDO; en una tarjeta, la DEUDA de una moneda (RD$ o US$).
//
// Ni el saldo de cada día ni el «saldo después» de cada movimiento se guardan: se parte del actual y se deshacen los
// movimientos posteriores (igual que la tendencia del Inicio).

require_once __DIR__ . '/api.php';
require_once __DIR__ . '/adjustments.php';
require_once __DIR__ . '/card_cycle.php';   // card_cycles(), card_day_of_month(), CARD_MONTHS

const REPORT_PERIODS      = ['month', 'prev_month', '3m', '6m', '12m', 'year'];
const REPORT_PAGE         = 20;
const REPORT_CHART_MONTHS = 6;   // la gráfica mensual muestra al menos estos meses, aunque se mire uno solo
const REPORT_CATEGORIES   = 7;   // el resto se suma en «Otras»

/** Grupos que se suman en las cifras y en la gráfica mensual. «other» (saldo inicial y ajustes) no es ni ingreso ni gasto. */
const REPORT_ACCOUNT_GROUPS = ['income', 'expense', 'in', 'out'];
const REPORT_CARD_GROUPS    = ['charge', 'payment', 'refund'];

/** La cuenta o tarjeta de esta persona; null si no existe o no es suya. */
function report_account(PDO $pdo, int $uid, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM accounts WHERE id = ? AND user_id = ?');
    $st->execute([$id, $uid]);
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a) return null;
    $a['is_card'] = in_array($a['type'], ['debit_card', 'credit_card'], true);
    return $a;
}

/** Para el selector: cuentas y tarjetas de la persona. @return array{accounts:array, cards:array} */
function report_switch_list(PDO $pdo, int $uid): array
{
    $st = $pdo->prepare('SELECT id, name, type FROM accounts WHERE user_id = ? ORDER BY name');
    $st->execute([$uid]);
    $out = ['accounts' => [], 'cards' => []];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $out[in_array($a['type'], ['debit_card', 'credit_card'], true) ? 'cards' : 'accounts'][] = $a;
    }
    return $out;
}

/**
 * Fechas del período y del tramo con el que se compara: el mismo, tantos meses antes como dura (del 1 al 15 de marzo
 * se compara con del 1 al 15 de febrero; un mes completo, con el mes anterior completo).
 * @return array{from:string, to:string, prev_from:string, prev_to:string}
 */
function report_range(string $period, DateTimeImmutable $today): array
{
    $first = $today->modify('first day of this month');
    [$from, $to, $months] = match ($period) {
        'month'      => [$first, $today, 1],
        'prev_month' => [$first->modify('-1 month'), $first->modify('-1 day'), 1],
        '3m'         => [$first->modify('-2 months'), $today, 3],
        '12m'        => [$first->modify('-11 months'), $today, 12],
        'year'       => [$today->setDate((int) $today->format('Y'), 1, 1), $today, 12],
        default      => [$first->modify('-5 months'), $today, 6],
    };
    $toMonth = $to->modify('first day of this month')->modify("-$months months");
    $prevTo  = $to->format('j') === $to->format('t') ? $toMonth->modify('last day of this month')
        : card_day_of_month($toMonth, (int) $to->format('j'));

    return [
        'from'      => $from->format('Y-m-d'),
        'to'        => $to->format('Y-m-d'),
        'prev_from' => $from->modify("-$months months")->format('Y-m-d'),
        'prev_to'   => $prevTo->format('Y-m-d'),
    ];
}

/**
 * Qué es un movimiento para ESTA cuenta y cuánto le cambia el saldo (o la deuda, si es tarjeta).
 * null = no la afecta (p. ej. un consumo en US$ cuando se mira la deuda en RD$).
 * @return array{group:string, effect:float}|null
 */
function report_classify(array $t, array $account, string $currency, array $adjustIds): ?array
{
    $id        = (int) $account['id'];
    $amount    = (float) $t['amount'];
    $isOpening = ($t['kind'] ?? 'normal') === 'opening_balance';
    $isAdjust  = (int) $t['excluded_from_reports'] === 1 && ($t['kind'] ?? 'normal') === 'normal'
        && in_array((int) $t['category_id'], $adjustIds, true);

    if ($account['is_card']) {
        if ((int) $t['transfer_to_account'] === $id && $t['type'] !== 'income') {       // pago a la tarjeta
            $paid = (float) ($currency === 'USD' ? $t['payment_usd_amount'] : $t['payment_dop_amount']);
            return $paid > 0 ? ['group' => 'payment', 'effect' => -$paid] : null;
        }
        if ((int) $t['account_id'] !== $id || ($t['currency'] === 'USD' ? 'USD' : 'DOP') !== $currency) return null;
        $effect = $t['type'] === 'income' ? -$amount : $amount;
        $group  = $isOpening || $isAdjust ? 'other' : ($t['type'] === 'income' ? 'refund' : 'charge');
        return ['group' => $group, 'effect' => $effect];
    }

    if ($t['type'] === 'transfer') {
        if ((int) $t['account_id'] === $id) return ['group' => 'out', 'effect' => -$amount];
        return ['group' => 'in', 'effect' => (float) ($t['dest_amount'] ?? $amount)];
    }
    if ((int) $t['account_id'] !== $id) return null;
    $effect = $t['type'] === 'income' ? $amount : -$amount;
    $group  = match (true) {
        $isOpening || $isAdjust                                        => 'other',
        in_array($t['kind'], ['card_payment', 'goal_contribution'], true) => 'out',   // sale dinero, pero no es un gasto nuevo
        (int) $t['excluded_from_reports'] === 1                        => 'other',
        default                                                        => $t['type'],
    };
    return ['group' => $group, 'effect' => $effect];
}

/** Movimientos de la cuenta desde $since (incluidos los de fecha futura), del más antiguo al más nuevo. */
function report_rows(PDO $pdo, int $uid, array $account, string $currency, string $since): array
{
    $st = $pdo->prepare("
        SELECT t.id, t.date, t.type, t.kind, t.amount, t.dest_amount, t.account_id, t.transfer_to_account,
               t.excluded_from_reports, t.category_id, t.description, t.payment_usd_amount, t.payment_dop_amount,
               COALESCE(t.original_currency, t.card_currency, 'DOP') AS currency,
               c.name AS category, s.name AS from_name, d.name AS to_name
        FROM   transactions t
        LEFT JOIN categories c ON c.id = t.category_id
        LEFT JOIN accounts   s ON s.id = t.account_id
        LEFT JOIN accounts   d ON d.id = t.transfer_to_account
        WHERE  t.user_id = ? AND (t.account_id = ? OR t.transfer_to_account = ?) AND t.date >= ?
        ORDER  BY t.date, t.id");
    $st->execute([$uid, $account['id'], $account['id'], $since]);

    $adjustIds = adjust_category_ids($pdo);
    $rows      = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
        if (!($what = report_classify($t, $account, $currency, $adjustIds))) continue;
        $outgoing = (int) $t['account_id'] === (int) $account['id'];
        $rows[] = [
            'id'          => (int) $t['id'],
            'date'        => $t['date'],
            'group'       => $what['group'],
            'effect'      => round($what['effect'], 2),
            'kind'        => $t['kind'],
            'type'        => $t['type'],
            'description' => (string) $t['description'],
            'category'    => $t['category'],
            'other'       => $outgoing ? $t['to_name'] : $t['from_name'],   // la otra cuenta, si la hay
        ];
    }
    return $rows;
}

/** El día desde el que existe la cuenta: cuando se creó o su primer movimiento, lo que sea antes. */
function report_first_day(PDO $pdo, int $uid, array $account): string
{
    $st = $pdo->prepare('SELECT MIN(date) FROM transactions WHERE user_id = ? AND (account_id = ? OR transfer_to_account = ?)');
    $st->execute([$uid, $account['id'], $account['id']]);
    $created = substr((string) $account['created_at'], 0, 10);
    $first   = (string) $st->fetchColumn();
    return $first !== '' && $first < $created ? $first : $created;
}

function report_has_usd(PDO $pdo, int $uid, array $card): bool
{
    if ((float) $card['balance_usd'] != 0.0 || (float) $card['credit_limit_usd'] > 0) return true;
    $st = $pdo->prepare("SELECT 1 FROM transactions WHERE user_id = ? AND
        ((account_id = ? AND COALESCE(original_currency, card_currency, 'DOP') = 'USD') OR (transfer_to_account = ? AND payment_usd_amount > 0))
        LIMIT 1");
    $st->execute([$uid, $card['id'], $card['id']]);
    return (bool) $st->fetchColumn();
}

/** La moneda que se muestra: la de la cuenta; en una tarjeta, la pedida (RD$ si no se pide US$). */
function report_currency(array $account, mixed $wanted): string
{
    if (!$account['is_card']) return (string) ($account['currency_code'] ?: 'DOP');
    return $wanted === 'USD' ? 'USD' : 'DOP';
}

/** Totales por grupo de los movimientos entre dos fechas, en positivo. */
function report_totals(array $rows, array $groups, string $from, string $to): array
{
    $totals = array_fill_keys($groups, 0.0);
    foreach ($rows as $r) {
        if ($r['date'] < $from || $r['date'] > $to || !isset($totals[$r['group']])) continue;
        $totals[$r['group']] += abs($r['effect']);
    }
    return array_map(fn($v) => round($v, 2), $totals);
}

/** Una fila por mes (también los que no tuvieron nada), con su total por grupo. */
function report_months(array $rows, array $groups, string $from, string $to): array
{
    $months = [];
    $years  = substr($from, 0, 4) !== substr($to, 0, 4);   // si abarca dos años, cada mes dice el suyo
    for ($m = new DateTimeImmutable(substr($from, 0, 7) . '-01'); $m->format('Y-m') <= substr($to, 0, 7); $m = $m->modify('+1 month')) {
        $key = $m->format('Y-m');
        $months[$key] = ['key' => $key, 'label' => CARD_MONTHS[(int) $m->format('n')] . ($years ? ' ' . $m->format('y') : '')]
            + report_totals($rows, $groups, "$key-01", min($to, $m->format('Y-m-t')));
    }
    return array_values($months);
}

/**
 * Lo que hay que deshacer de un movimiento para saber el saldo de antes. El saldo inicial no se deshace: es el punto de
 * partida (con gastos anotados con fecha anterior, deshacerlo dejaría saldos negativos que nunca existieron).
 */
function report_undo(array $row): float
{
    return $row['kind'] === 'opening_balance' ? 0.0 : $row['effect'];
}

/**
 * Saldo (o deuda) al final de cada día entre $from y $to: el actual menos todo lo ocurrido después de ese día.
 * @return array{dates:string[], values:float[]}
 */
function report_trend(array $rows, float $current, string $from, string $to): array
{
    $dates = $values = [];
    $i     = count($rows) - 1;
    $value = $current;
    for ($day = new DateTimeImmutable($to); $day->format('Y-m-d') >= $from; $day = $day->modify('-1 day')) {
        $d = $day->format('Y-m-d');
        while ($i >= 0 && $rows[$i]['date'] > $d) $value -= report_undo($rows[$i--]);
        $dates[]  = $d;
        $values[] = round($value, 2);
    }
    return ['dates' => array_reverse($dates), 'values' => array_reverse($values)];
}

/** Suma por categoría de un grupo, de mayor a menor; lo que no cabe va en «Otras». */
function report_categories(array $rows, string $group, string $from, string $to): array
{
    $sums = [];
    foreach ($rows as $r) {
        if ($r['group'] !== $group || $r['date'] < $from || $r['date'] > $to) continue;
        $name = $r['category'] ?: 'Sin categoría';
        $sums[$name] = ($sums[$name] ?? 0.0) + abs($r['effect']);
    }
    arsort($sums);
    $out = [];
    foreach (array_slice($sums, 0, REPORT_CATEGORIES, true) as $name => $total) $out[] = ['name' => (string) $name, 'total' => round($total, 2)];
    $rest = array_sum(array_slice($sums, REPORT_CATEGORIES, null, true));
    if ($rest > 0) $out[] = ['name' => 'Otras', 'total' => round($rest, 2)];
    return $out;
}

/**
 * Una página de movimientos del período, el más nuevo primero, cada uno con el saldo que dejó.
 * $filter: all, up (sube el saldo o la deuda) o down (lo baja).
 */
function report_movements(array $rows, float $current, string $from, string $to, string $filter = 'all', int $page = 1): array
{
    $list  = [];
    $after = $current;
    for ($i = count($rows) - 1; $i >= 0; $i--) {
        $r = $rows[$i];
        $keep = $r['date'] >= $from && $r['date'] <= $to && ($filter === 'all' || ($filter === 'up') === ($r['effect'] > 0));
        if ($keep) $list[] = $r + ['balance' => round($after, 2)];
        $after -= report_undo($r);
    }
    $pages = max(1, (int) ceil(count($list) / REPORT_PAGE));
    $page  = max(1, min($pages, $page));
    return ['items' => array_slice($list, ($page - 1) * REPORT_PAGE, REPORT_PAGE), 'page' => $page, 'pages' => $pages, 'total' => count($list)];
}

/** Todo lo que pinta la pantalla (ajax/account_report.php). */
function report_build(PDO $pdo, int $uid, int $id, string $period, mixed $wantedCurrency, DateTimeImmutable $today): array
{
    $account = report_account($pdo, $uid, $id) ?? throw new ApiException('Esa cuenta no existe.');
    $period  = in_array($period, REPORT_PERIODS, true) ? $period : '6m';
    $isCard  = $account['is_card'];
    $currency = report_currency($account, $wantedCurrency);
    $suffix  = strtolower($currency);
    $current = (float) ($isCard ? $account["balance_$suffix"] : $account['balance']);
    $groups  = $isCard ? REPORT_CARD_GROUPS : REPORT_ACCOUNT_GROUPS;

    $range     = report_range($period, $today);
    $chartFrom = min($range['from'], (new DateTimeImmutable($range['to']))->modify('first day of this month')
        ->modify('-' . (REPORT_CHART_MONTHS - 1) . ' months')->format('Y-m-d'));
    $first     = report_first_day($pdo, $uid, $account);
    $rows      = report_rows($pdo, $uid, $account, $currency, min($chartFrom, $range['prev_from']));
    $start     = max($range['from'], $first);   // antes de existir no hay saldo que dibujar

    $cycle = null;
    if ($account['type'] === 'credit_card' && card_cycle_ready($pdo)) {
        $cycle = card_cycles($pdo, $uid, [$account], $today)[$id] ?? null;
    }

    return [
        'account' => [
            'id'       => $id,
            'name'     => $account['name'],
            'is_card'  => $isCard,
            'currency' => $currency,
            'balance'  => $current,
            'limit'    => $isCard ? (float) $account["credit_limit_$suffix"] : 0.0,
            'has_usd'  => $isCard && report_has_usd($pdo, $uid, $account),
        ],
        'period'     => $period,
        'from'       => $range['from'],
        'to'         => $range['to'],
        'days'       => max(1, (int) (new DateTimeImmutable($start))->diff(new DateTimeImmutable($range['to']))->days + 1),
        'totals'     => report_totals($rows, $groups, $range['from'], $range['to']),
        // solo se compara si la cuenta existía todo el período anterior: contra medio período, el % engaña
        'previous'   => $first <= $range['prev_from'] ? report_totals($rows, $groups, $range['prev_from'], $range['prev_to']) : null,
        'months'     => report_months($rows, $groups, max($chartFrom, substr($first, 0, 7) . '-01'), $range['to']),
        'trend'      => $start <= $range['to'] ? report_trend($rows, $current, $start, $range['to']) : ['dates' => [], 'values' => []],
        'categories' => [
            'out' => report_categories($rows, $isCard ? 'charge' : 'expense', $range['from'], $range['to']),
            'in'  => $isCard ? [] : report_categories($rows, 'income', $range['from'], $range['to']),
        ],
        'top'        => report_top($rows, $isCard ? 'charge' : 'expense', $range['from'], $range['to']),
        'movements'  => report_movements($rows, $current, $range['from'], $range['to']),
        'cycle'      => $cycle,
    ];
}

/** Los cinco gastos (o consumos) más grandes del período. */
function report_top(array $rows, string $group, string $from, string $to): array
{
    $list = array_values(array_filter($rows, fn($r) => $r['group'] === $group && $r['date'] >= $from && $r['date'] <= $to));
    usort($list, fn($a, $b) => [abs($b['effect']), $b['date']] <=> [abs($a['effect']), $a['date']]);
    return array_slice($list, 0, 5);
}

/** Otra página de la lista de movimientos (o la lista filtrada). */
function report_page(PDO $pdo, int $uid, int $id, string $period, mixed $wantedCurrency, string $filter, int $page, DateTimeImmutable $today): array
{
    $account  = report_account($pdo, $uid, $id) ?? throw new ApiException('Esa cuenta no existe.');
    $currency = report_currency($account, $wantedCurrency);
    $range    = report_range(in_array($period, REPORT_PERIODS, true) ? $period : '6m', $today);
    $current  = (float) ($account['is_card'] ? $account['balance_' . strtolower($currency)] : $account['balance']);
    $rows     = report_rows($pdo, $uid, $account, $currency, $range['from']);
    return report_movements($rows, $current, $range['from'], $range['to'], in_array($filter, ['up', 'down'], true) ? $filter : 'all', $page);
}

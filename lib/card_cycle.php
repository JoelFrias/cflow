<?php
// lib/card_cycle.php — Corte y pago de las tarjetas de crédito: fechas, balance al corte y avisos.
// El balance al corte no se guarda: sale de la deuda actual deshaciendo lo registrado después del corte.

const CARD_CUT_WARN_DAYS = 3;   // se avisa desde 3 días antes del corte
const CARD_DUE_WARN_DAYS = 5;   // y desde 5 días antes de la fecha límite de pago
const CARD_MONTHS        = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

/** ¿Está corrida la migración 013? Sin ella las tarjetas funcionan como antes, sin fechas. */
function card_cycle_ready(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT cut_day, due_day FROM accounts LIMIT 0');
        return true;
    } catch (PDOException) {
        return false;
    }
}

/** Días de corte y de pago tal como llegan del formulario: los dos o ninguno. @return array{0:?int, 1:?int} */
function card_days(mixed $cut, mixed $due): array
{
    $cut = trim((string) $cut);
    $due = trim((string) $due);
    if ($cut === '' && $due === '') return [null, null];
    if ($cut === '' || $due === '') throw new ApiException('Indica las dos fechas (corte y pago), o deja ambas vacías.');
    foreach ([$cut, $due] as $day) {
        if (!ctype_digit($day) || (int) $day < 1 || (int) $day > 31) throw new ApiException('El día de corte y el de pago van del 1 al 31.');
    }
    return [(int) $cut, (int) $due];
}

/** El día $day del mes de $month, o el último si el mes es más corto. */
function card_day_of_month(DateTimeImmutable $month, int $day): DateTimeImmutable
{
    return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), min($day, (int) $month->format('t')));
}

/** Fecha de corte: 0 = el próximo (hoy incluido), -1 = el último que ya cerró, -2 = el anterior. */
function card_cut_date(DateTimeImmutable $today, int $cutDay, int $offset): DateTimeImmutable
{
    $month = $today->modify('first day of this month');
    if (card_day_of_month($month, $cutDay) < $today) $month = $month->modify('+1 month');
    return card_day_of_month($month->modify("$offset month"), $cutDay);
}

/** Fecha límite de pago de un corte: el primer $dueDay posterior a él. */
function card_due_date(DateTimeImmutable $cut, int $dueDay): DateTimeImmutable
{
    $month = $cut->modify('first day of this month');
    $due   = card_day_of_month($month, $dueDay);
    return $due > $cut ? $due : card_day_of_month($month->modify('+1 month'), $dueDay);
}

function card_short_date(string $date): string
{
    return (int) substr($date, 8, 2) . ' ' . CARD_MONTHS[(int) substr($date, 5, 2)];
}

function card_in_days(int $days): string
{
    return match (true) { $days === 0 => 'hoy', $days === 1 => 'mañana', default => "en $days días" };
}

/** «RD$ 1,200.00 y US$ 15.00» (solo las monedas con monto). */
function card_amounts(array $amounts): string
{
    $parts = [];
    if (($amounts['DOP'] ?? 0) > 0) $parts[] = 'RD$ ' . number_format($amounts['DOP'], 2);
    if (($amounts['USD'] ?? 0) > 0) $parts[] = 'US$ ' . number_format($amounts['USD'], 2);
    return implode(' y ', $parts);
}

/** Consumo, pagos y devoluciones de la tarjeta con fecha posterior a $date. El saldo inicial no es consumo. */
function card_since(array $rows, int $cardId, string $date): array
{
    $zero = ['DOP' => 0.0, 'USD' => 0.0];
    $sum  = ['spent' => $zero, 'paid' => $zero, 'returned' => $zero, 'payments' => 0];
    foreach ($rows as $r) {
        if ($r['date'] <= $date) continue;
        $cur = $r['currency'] === 'USD' ? 'USD' : 'DOP';
        if ((int) $r['transfer_to_account'] === $cardId) {
            $sum['paid']['DOP'] += (float) $r['payment_dop_amount'];
            $sum['paid']['USD'] += (float) $r['payment_usd_amount'];
            $sum['payments']++;
        } elseif ($r['type'] === 'income') {
            $sum['returned'][$cur] += (float) $r['amount'];
        } elseif (($r['kind'] ?? 'normal') !== 'opening_balance') {
            $sum['spent'][$cur] += (float) $r['amount'];
        }
    }
    return $sum;
}

/**
 * El estado que cerró en $cut: balance, lo abonado después y lo que falta.
 * null si venció antes de que la tarjeta existiera en la app (no hay nada que reclamar).
 */
function card_statement(array $card, array $rows, DateTimeImmutable $cut, int $dueDay): ?array
{
    $due = card_due_date($cut, $dueDay)->format('Y-m-d');
    if ($due < substr((string) $card['created_at'], 0, 10)) return null;

    $since = card_since($rows, (int) $card['id'], $cut->format('Y-m-d'));
    $out   = ['cut' => $cut->format('Y-m-d'), 'due' => $due, 'payments' => $since['payments']];
    foreach (['DOP', 'USD'] as $cur) {
        $abonado = $since['paid'][$cur] + $since['returned'][$cur];
        $balance = max(0.0, round((float) $card['balance_' . strtolower($cur)] - $since['spent'][$cur] + $abonado, 2));
        $out['balance'][$cur] = $balance;
        $out['paid'][$cur]    = round($abonado, 2);
        $out['pending'][$cur] = max(0.0, round($balance - $abonado, 2));
    }
    return $out;
}

/**
 * Situación de una tarjeta hoy. $rows: sus movimientos desde dos cortes atrás.
 * status: overdue (venció y no hay ningún pago registrado desde ese corte), due_soon, pending, partial u ok.
 */
function card_cycle(array $card, array $rows, DateTimeImmutable $today): array
{
    $cutDay  = (int) $card['cut_day'];
    $dueDay  = (int) $card['due_day'];
    $next    = card_cut_date($today, $cutDay, 0);
    $last    = card_cut_date($today, $cutDay, -1);
    $lastDue = card_due_date($last, $dueDay);
    $days    = fn(DateTimeImmutable $to): int => (int) $today->diff($to)->format('%r%a');
    $owes    = fn(?array $s): bool => $s !== null && ($s['pending']['DOP'] > 0 || $s['pending']['USD'] > 0);

    $current = card_statement($card, $rows, $last, $dueDay);
    // El último estado cuya fecha límite ya pasó: el del último corte o, si ese aún no vence, el anterior
    $late    = $lastDue < $today ? $current : card_statement($card, $rows, card_cut_date($today, $cutDay, -2), $dueDay);
    $overdue = $owes($late) && $late['payments'] === 0;
    $toDue   = $days($lastDue);

    $status = match (true) {
        $overdue                                                  => 'overdue',
        $owes($current) && $toDue >= 0 && $toDue <= CARD_DUE_WARN_DAYS => 'due_soon',
        $owes($current) && $toDue >= 0                            => 'pending',
        $owes($current)                                           => 'partial',
        default                                                   => 'ok',
    };

    $payBy = match ($status) {
        'overdue'                        => new DateTimeImmutable($late['due']),
        'due_soon', 'pending', 'partial' => $lastDue,
        default                          => card_due_date($next, $dueDay),
    };

    $messages = [];
    if ($status === 'overdue') {
        $messages[] = ['level' => 'danger', 'text' => 'El pago venció el ' . card_short_date($late['due'])
            . ': faltan ' . card_amounts($late['pending']) . '. Registra el pago.'];
    } elseif ($status === 'due_soon') {
        $messages[] = ['level' => 'warn', 'text' => 'Vence ' . card_in_days($toDue) . ' (' . card_short_date($current['due'])
            . '): faltan ' . card_amounts($current['pending']) . '.'];
    } elseif ($status === 'partial') {
        $messages[] = ['level' => 'warn', 'text' => 'Quedan ' . card_amounts($current['pending']) . ' del corte del '
            . card_short_date($current['cut']) . ' sin pagar.'];
    }
    $toCut = $days($next);
    if ($toCut <= CARD_CUT_WARN_DAYS) {
        $messages[] = ['level' => 'info', 'text' => 'La tarjeta corta ' . card_in_days($toCut) . ' (' . card_short_date($next->format('Y-m-d')) . ').'];
    }

    return [
        'status'      => $status,
        'next_cut'    => $next->format('Y-m-d'),
        'days_to_cut' => $toCut,
        'pay_by'      => $payBy->format('Y-m-d'),
        'days_to_pay' => $days($payBy),
        'statement'   => $current,
        'spent'       => card_since($rows, (int) $card['id'], $last->format('Y-m-d'))['spent'],
        'messages'    => $messages,
    ];
}

/** Situación de cada tarjeta de crédito que tenga fechas. @return array<int, array> por id de tarjeta */
function card_cycles(PDO $pdo, int $uid, array $cards, ?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today');
    $out = [];
    $st  = null;
    foreach ($cards as $card) {
        if ($card['type'] !== 'credit_card' || empty($card['cut_day']) || empty($card['due_day'])) continue;
        $st ??= $pdo->prepare("
            SELECT date, type, kind, transfer_to_account, amount, payment_usd_amount, payment_dop_amount,
                   COALESCE(original_currency, card_currency, 'DOP') AS currency
            FROM   transactions
            WHERE  user_id = ? AND (account_id = ? OR transfer_to_account = ?) AND date > ?");
        $st->execute([$uid, $card['id'], $card['id'], card_cut_date($today, (int) $card['cut_day'], -2)->format('Y-m-d')]);
        $out[(int) $card['id']] = card_cycle($card, $st->fetchAll(PDO::FETCH_ASSOC), $today);
    }
    return $out;
}

/** Avisos para Inicio, lo más urgente primero. @return array<array{name:string, level:string, text:string}> */
function card_alerts(PDO $pdo, int $uid, ?DateTimeImmutable $today = null): array
{
    $st = $pdo->prepare("SELECT * FROM accounts WHERE user_id = ? AND type = 'credit_card' AND is_active = 1 ORDER BY name");
    $st->execute([$uid]);
    $cards  = $st->fetchAll(PDO::FETCH_ASSOC);
    $cycles = card_cycles($pdo, $uid, $cards, $today);

    $alerts = [];
    foreach ($cards as $card) {
        foreach ($cycles[(int) $card['id']]['messages'] ?? [] as $m) $alerts[] = ['name' => $card['name']] + $m;
    }
    $order = ['danger' => 0, 'warn' => 1, 'info' => 2];
    usort($alerts, fn($a, $b) => $order[$a['level']] <=> $order[$b['level']]);
    return $alerts;
}

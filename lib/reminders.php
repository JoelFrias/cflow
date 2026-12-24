<?php
// lib/reminders.php — Recordatorios. Los recurrentes generan su siguiente fecha al completarse.

const REMINDER_INTERVALS = ['weekly', 'monthly', 'yearly'];

function reminder_row(PDO $pdo, int $uid, int $id): array
{
    $st = $pdo->prepare("SELECT * FROM reminders WHERE id = ? AND user_id = ?");
    $st->execute([$id, $uid]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: throw new ApiException('Recordatorio no encontrado.');
}

function reminder_create(PDO $pdo, int $uid, string $title, string $desc, string $date, ?string $interval): array
{
    if ($title === '' || mb_strlen($title) > 150) throw new ApiException('El título es requerido (máx. 150 caracteres).');
    if (mb_strlen($desc) > 2000)                  throw new ApiException('La descripción es demasiado larga (máx. 2000 caracteres).');
    if (!valid_date($date))                       throw new ApiException('La fecha no es válida (YYYY-MM-DD).');
    if ($interval !== null && !in_list($interval, REMINDER_INTERVALS)) throw new ApiException('Intervalo de repetición inválido.');

    $pdo->prepare("INSERT INTO reminders (user_id, title, description, reminder_date, is_recurring, recurrence_interval)
                   VALUES (?,?,?,?,?,?)")->execute([$uid, $title, $desc, $date, $interval !== null ? 1 : 0, $interval]);
    return reminder_row($pdo, $uid, (int) $pdo->lastInsertId());
}

/** Primera ocurrencia posterior a $today (y a $from) según el intervalo. */
function reminder_next_date(string $from, string $interval, string $today): string
{
    $anchor = (int) (new DateTime($from))->format('j');
    $d = $from;
    for ($i = 0; $i < 1000; $i++) {                       // tope de seguridad
        $d = recurring_next_date($d, $interval, $anchor);
        if ($d > $today) return $d;
    }
    return $d;
}

/**
 * Marca como completado. Si es recurrente crea la siguiente ocurrencia (nueva fila) y deja la completada
 * como historial sin repetición.
 * @return array{completed:array, next:?array}
 */
function reminder_complete(PDO $pdo, int $uid, int $id, ?string $today = null): array
{
    $today ??= date('Y-m-d');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM reminders WHERE id = ? AND user_id = ? FOR UPDATE");
        $st->execute([$id, $uid]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r)                    throw new ApiException('Recordatorio no encontrado.');
        if ((int) $r['completed'])  throw new ApiException('Este recordatorio ya estaba completado.');

        $next = null;
        if ((int) $r['is_recurring'] && in_list((string) $r['recurrence_interval'], REMINDER_INTERVALS)) {
            $date = reminder_next_date($r['reminder_date'], $r['recurrence_interval'], $today);
            $pdo->prepare("INSERT INTO reminders (user_id, title, description, reminder_date, is_recurring, recurrence_interval)
                           VALUES (?,?,?,?,1,?)")->execute([$uid, $r['title'], $r['description'], $date, $r['recurrence_interval']]);
            $next = (int) $pdo->lastInsertId();
        }
        $pdo->prepare("UPDATE reminders SET completed = 1, is_recurring = 0 WHERE id = ?")->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }

    return ['completed' => reminder_row($pdo, $uid, $id), 'next' => $next ? reminder_row($pdo, $uid, $next) : null];
}

function reminder_delete(PDO $pdo, int $uid, int $id): void
{
    $st = $pdo->prepare("DELETE FROM reminders WHERE id = ? AND user_id = ?");
    $st->execute([$id, $uid]);
    if ($st->rowCount() === 0) throw new ApiException('Recordatorio no encontrado o sin permiso.');
}

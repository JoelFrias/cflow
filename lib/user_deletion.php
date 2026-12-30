<?php
// lib/user_deletion.php — Eliminación definitiva de la cuenta de una persona y de TODO lo que la base de datos
// guarda de ella, como si nunca se hubiera registrado (derecho de supresión, Ley 172-13 RD).
//
//   user_delete($pdo, $uid, $password, $confirm)   camino de la persona: contraseña + palabra de confirmación
//   user_purge($pdo, $uid)                         borrado sin contraseña (pruebas, herramientas internas)
//
// Todo ocurre en UNA transacción: o se borra todo o no se borra nada. No se deja ningún rastro de la cuenta eliminada
// (ni un registro de auditoría): la ley pide justamente que desaparezca. Lo único que NO se toca son los datos
// compartidos (categorías globales, monedas) y los contadores de seguridad por IP, que caducan solos.
//
// Si se agrega una tabla con datos de usuario, hay que añadirla a user_deletion_plan(): tests/UserDeletionTest.php
// recorre information_schema y FALLA si encuentra una tabla con user_id (o una clave foránea hacia las tablas del
// plan) que el plan no cubra.

const USER_DELETE_WORD = 'ELIMINAR';

/** Contraseña incorrecta al pedir el borrado (se distingue para contar el intento DESPUÉS de deshacer la transacción). */
class UserPasswordException extends ApiException
{
}

/**
 * Pasos del borrado. Casi todas las claves foráneas son ON DELETE CASCADE (borrar al usuario arrastraría sus filas), pero
 * NO nos apoyamos en eso: se borra cada tabla de forma explícita y luego se verifica. Además hay UNA clave sin cascada,
 * debt_payments.account_id → accounts (RESTRICT): los pagos de deuda deben borrarse antes que las cuentas, y por eso
 * «debts»/«debt_payments» van antes que «accounts» (borrar solo al usuario fallaría con un error de clave foránea).
 * Cada paso: [tabla, alias, «FROM … WHERE …» con :u = id del usuario]. De cada paso se derivan el DELETE y el COUNT de
 * verificación, así no pueden desviarse entre sí.
 *
 * @return list<array{0:string,1:string,2:string}>
 */
function user_deletion_plan(): array
{
    return [
        ['transactions',           't', 'transactions t WHERE t.user_id = :u'],
        ['debt_charges',           'c', 'debt_charges c JOIN debts d ON d.id = c.debt_id WHERE d.user_id = :u'],
        ['debt_payments',          'p', 'debt_payments p JOIN debts d ON d.id = p.debt_id WHERE d.user_id = :u'],
        ['debts',                  'd', 'debts d WHERE d.user_id = :u'],
        ['savings_contributions',  'c', 'savings_contributions c WHERE c.user_id = :u'],
        ['savings_goals',          'g', 'savings_goals g WHERE g.user_id = :u'],
        ['recurring_transactions', 'r', 'recurring_transactions r WHERE r.user_id = :u'],
        ['budgets',                'b', 'budgets b WHERE b.user_id = :u'],
        ['reminders',              'r', 'reminders r WHERE r.user_id = :u'],
        ['categories',             'c', 'categories c WHERE c.user_id = :u'],
        ['accounts',               'a', 'accounts a WHERE a.user_id = :u'],
        ['remember_tokens',        't', 'remember_tokens t WHERE t.user_id = :u'],
        ['email_tokens',           't', 'email_tokens t WHERE t.user_id = :u'],
        ['admin_audit',            'l', 'admin_audit l WHERE :u IN (l.target_user_id, l.admin_id)'],
        ['mail_log',               'm', 'mail_log m WHERE m.user_id = :u'],
        ['suggestions',            's', 'suggestions s WHERE s.user_id = :u'],
        ['users',                  'u', 'users u WHERE u.id = :u'],
    ];
}

/** Tablas de funciones que el hosting puede no tener todavía: si no existen, no hay nada que borrar en ellas. */
const USER_DELETE_OPTIONAL = ['remember_tokens', 'email_tokens', 'admin_audit', 'mail_log', 'suggestions'];

/** El plan sin las tablas opcionales que no existan en esta base. */
function user_deletion_plan_for(PDO $pdo): array
{
    return array_values(array_filter(user_deletion_plan(), function (array $step) use ($pdo) {
        if (!in_array($step[0], USER_DELETE_OPTIONAL, true)) return true;
        try {
            $pdo->query("SELECT 1 FROM {$step[0]} LIMIT 0");
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }));
}

/** Nombres de las tablas que cubre el plan (para las pruebas). @return string[] */
function user_deletion_tables(): array
{
    return array_column(user_deletion_plan(), 0);
}

/**
 * Contadores de seguridad que contienen el usuario, el correo o el id de la persona (login fallido, cambio de
 * contraseña, intentos de borrado). Los de IP no se tocan: no dependen de la cuenta y caducan en minutos.
 * @return string[]
 */
function user_deletion_buckets(int $uid, string $username, string $email): array
{
    $keys = ['chpw:user:' . $uid, 'delacc:user:' . $uid, 'forgot:user:' . $uid, 'verify:user:' . $uid, 'suggestion:user:' . $uid, 'totp:user:' . $uid, 'sudo:user:' . $uid];
    foreach (array_unique([mb_strtolower($username), mb_strtolower($email)]) as $who) {
        if ($who !== '') $keys[] = 'login:user:' . $who;
    }
    return array_map('rl_key', $keys);
}

/** Filas que todavía quedan de la persona en cada tabla del plan (solo las que no son 0). @return array<string,int> */
function user_deletion_leftovers(PDO $pdo, int $uid): array
{
    $left = [];
    foreach (user_deletion_plan_for($pdo) as [$table, , $from]) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM $from");
        $st->execute([':u' => $uid]);
        if ($n = (int) $st->fetchColumn()) $left[$table] = $n;
    }
    return $left;
}

/**
 * Borra a la persona: exige la palabra de confirmación y su contraseña. Los intentos fallidos se limitan (5 cada
 * 15 minutos) para que una sesión robada no pueda adivinar la contraseña desde aquí.
 * @throws ApiException con un mensaje apto para mostrar
 */
function user_delete(PDO $pdo, int $uid, string $password, string $confirm): void
{
    if (mb_strtoupper(trim($confirm)) !== USER_DELETE_WORD) {
        throw new ApiException('Escribe ' . USER_DELETE_WORD . ' para confirmar.');
    }
    if ($password === '') throw new ApiException('Escribe tu contraseña para confirmar.');

    rl_ensure_table($pdo);                                   // es DDL: debe ir antes de abrir la transacción
    $bucket = rl_key('delacc:user:' . $uid);
    if ($wait = rl_blocked($pdo, $bucket, 5, 900)) {
        throw new ApiException("Demasiados intentos. Espera {$wait} segundos.");
    }

    try {
        user_run($pdo, $uid, function (array $user) use ($password) {
            if (!password_verify($password, (string) $user['password'])) throw new UserPasswordException('Contraseña incorrecta.');
        });
    } catch (UserPasswordException $e) {
        rl_hit($pdo, $bucket);       // ya sin transacción abierta: dentro, el rollback también deshacería este intento
        throw $e;
    }
}

/** Borrado sin contraseña (pruebas y herramientas internas). Devuelve false si la persona no existe. */
function user_purge(PDO $pdo, int $uid): bool
{
    rl_ensure_table($pdo);
    try {
        user_run($pdo, $uid, null);
    } catch (ApiException $e) {
        return false;
    }
    return true;
}

/** Transacción común: bloquea la fila, valida (si se pide), borra todo, verifica y confirma. */
function user_run(PDO $pdo, int $uid, ?callable $check): void
{
    $pdo->beginTransaction();
    try {
        // FOR UPDATE: mientras dure el borrado nadie puede insertar filas hijas (necesitan leer esta fila por la FK)
        $st = $pdo->prepare('SELECT id, username, email, password FROM users WHERE id = ? LIMIT 1 FOR UPDATE');
        $st->execute([$uid]);
        $user = $st->fetch(PDO::FETCH_ASSOC);
        if (!$user) throw new ApiException('Usuario no encontrado.');
        if ($check) $check($user);

        // Lo que el administrador hizo con esta cuenta sigue en su registro, pero ya sin decir con quién
        if (in_array('admin_audit', array_column(user_deletion_plan_for($pdo), 0), true)) {
            $pdo->prepare("UPDATE admin_audit SET target_user_id = NULL, details = '' WHERE target_user_id = ?")->execute([$uid]);
        }
        foreach (user_deletion_plan_for($pdo) as [, $alias, $from]) {
            $pdo->prepare("DELETE $alias FROM $from")->execute([':u' => $uid]);
        }
        if ($left = user_deletion_leftovers($pdo, $uid)) {
            throw new RuntimeException('Quedaron datos sin borrar: ' . json_encode($left));
        }

        $in = user_deletion_buckets($uid, (string) $user['username'], (string) $user['email']);
        $pdo->prepare('DELETE FROM rate_limits WHERE bucket IN (' . implode(',', array_fill(0, count($in), '?')) . ')')->execute($in);
        $pdo->exec('DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 1 DAY)');   // y de paso, lo caducado

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

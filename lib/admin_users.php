<?php
// lib/admin_users.php — Resumen y usuarios del panel. Solo datos de la cuenta y cantidades: nunca montos, nombres de
// cuentas ni descripciones de una persona. Requiere lib/security.php y lib/admin.php ya cargados.

require_once __DIR__ . '/api.php';
require_once __DIR__ . '/account_email.php';
require_once __DIR__ . '/demo_data.php';

const ADMIN_PAGE_SIZE = 25;

/** Filtros de la lista: etiqueta y condición. Las cuentas de prueba tienen el suyo y no cuentan en los demás. */
const ADMIN_USER_FILTERS = [
    'todos'         => ['Todos', 'u.is_test = 0'],
    'activos'       => ['Activos en 30 días', 'u.is_test = 0 AND u.last_seen_at >= NOW() - INTERVAL 30 DAY'],
    'inactivos'     => ['Sin entrar en 30 días', 'u.is_test = 0 AND (u.last_seen_at IS NULL OR u.last_seen_at < NOW() - INTERVAL 30 DAY)'],
    'sin_confirmar' => ['Correo sin confirmar', 'u.is_test = 0 AND u.email_verified_at IS NULL'],
    'suspendidos'   => ['Suspendidos', "u.is_test = 0 AND u.status <> 'active'"],
    'prueba'        => ['Cuentas Test', 'u.is_test = 1'],
];

/** Números de la app, sin contar administradores ni cuentas de prueba. */
function admin_summary(PDO $pdo): array
{
    $sum = array_map('intval', $pdo->query("SELECT COUNT(*) AS total,
            SUM(created_at >= NOW() - INTERVAL 7 DAY)    AS new7,
            SUM(created_at >= NOW() - INTERVAL 30 DAY)   AS new30,
            SUM(last_seen_at >= NOW() - INTERVAL 7 DAY)  AS active7,
            SUM(last_seen_at >= NOW() - INTERVAL 30 DAY) AS active30,
            SUM(status <> 'active')                      AS suspended,
            SUM(email_verified_at IS NULL)               AS unconfirmed
        FROM users WHERE role = 'user' AND is_test = 0")->fetch(PDO::FETCH_ASSOC));

    try {
        $sum['signups'] = (int) $pdo->query('SELECT COUNT(*) FROM pending_signups WHERE expires_at > NOW()')->fetchColumn();
    } catch (PDOException $e) {
        $sum['signups'] = 0;                                    // sin la migración 009 no hay registros pendientes
    }

    // Movimientos registrados por día (cuándo se anotaron, no la fecha del movimiento)
    $sum['days'] = [];
    for ($i = 29; $i >= 0; $i--) $sum['days'][date('Y-m-d', strtotime("-$i days"))] = 0;
    $st = $pdo->query("SELECT DATE(t.created_at), COUNT(*) FROM transactions t JOIN users u ON u.id = t.user_id
                       WHERE u.role = 'user' AND u.is_test = 0 AND t.kind <> 'opening_balance'
                         AND t.created_at >= CURDATE() - INTERVAL 29 DAY
                       GROUP BY DATE(t.created_at)");
    foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $day => $n) {
        if (isset($sum['days'][$day])) $sum['days'][$day] = (int) $n;
    }
    return $sum;
}

/** @return array{users:array,total:int,page:int,pages:int} */
function admin_users(PDO $pdo, string $search, string $filter, int $page): array
{
    $where  = "u.role = 'user' AND " . (ADMIN_USER_FILTERS[$filter] ?? ADMIN_USER_FILTERS['todos'])[1];
    $params = [];
    if (($search = trim($search)) !== '') {
        $where .= ' AND (u.name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
        $params = array_fill(0, 3, '%' . addcslashes(mb_substr($search, 0, 100), '\\%_') . '%');
    }
    $st = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $where");
    $st->execute($params);
    $total = (int) $st->fetchColumn();
    $pages = max(1, (int) ceil($total / ADMIN_PAGE_SIZE));
    $page  = min(max(1, $page), $pages);

    $st = $pdo->prepare("SELECT u.id, u.name, u.username, u.email, u.created_at, u.last_seen_at, u.status, u.is_test,
                                u.email_verified_at, (SELECT COUNT(*) FROM transactions t WHERE t.user_id = u.id) AS movements
                         FROM users u WHERE $where ORDER BY u.id DESC
                         LIMIT " . ADMIN_PAGE_SIZE . ' OFFSET ' . ($page - 1) * ADMIN_PAGE_SIZE);
    $st->execute($params);
    return ['users' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => $total, 'page' => $page, 'pages' => $pages];
}

/** Una persona (nunca un administrador: ni él mismo puede tocarse desde aquí). */
function admin_user_row(PDO $pdo, int $id): array
{
    $st = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'user'");
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: throw new ApiException('Esa cuenta no existe.');
}

/** Lo que muestra la ficha además de la fila: cantidades, último movimiento y lo que se ha hecho con la cuenta. */
function admin_user_detail(PDO $pdo, int $id): array
{
    $value = function (string $sql) use ($pdo, $id) {
        try {
            $st = $pdo->prepare($sql);
            $st->execute([$id]);
            return $st->fetchColumn();
        } catch (PDOException $e) {
            return null;                                        // tabla de una función aún no instalada
        }
    };
    $counts = [];
    foreach ([
        'Cuentas'                => "accounts WHERE type IN ('cash','bank','wallet') AND user_id = ?",
        'Tarjetas'               => "accounts WHERE type IN ('debit_card','credit_card') AND user_id = ?",
        'Movimientos'            => 'transactions WHERE user_id = ?',
        'Categorías propias'     => 'categories WHERE user_id = ?',
        'Presupuestos'           => 'budgets WHERE user_id = ?',
        'Metas'                  => 'savings_goals WHERE user_id = ?',
        'Deudas'                 => 'debts WHERE user_id = ?',
        'Recurrentes'            => 'recurring_transactions WHERE user_id = ?',
        'Recordatorios'          => 'reminders WHERE user_id = ?',
        'Dispositivos recordados' => 'remember_tokens WHERE expires_at > NOW() AND user_id = ?',
    ] as $label => $from) {
        $counts[$label] = (int) $value("SELECT COUNT(*) FROM $from");
    }
    $st = $pdo->prepare('SELECT * FROM admin_audit WHERE target_user_id = ? ORDER BY id DESC LIMIT 10');
    $st->execute([$id]);
    return ['counts' => $counts, 'last_movement' => $value('SELECT MAX(created_at) FROM transactions WHERE user_id = ?'),
            'history' => $st->fetchAll(PDO::FETCH_ASSOC)];
}

/** Saca a la persona de todas partes: sesiones abiertas y dispositivos con «Mantener sesión iniciada». */
function admin_end_sessions(PDO $pdo, int $id): void
{
    $pdo->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?')->execute([$id]);
    try {
        $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$id]);
    } catch (PDOException $e) {
        // sin la migración 007 no hay dispositivos recordados
    }
}

// ── Acciones (las llama admin_handle(), que ya comprobó el permiso) ─────────

function admin_users_handle(PDO $pdo, array $admin, string $action, array $post): array
{
    $text  = fn(string $key) => is_string($post[$key] ?? null) ? trim($post[$key]) : '';
    $user  = admin_user_row($pdo, (int) $text('id'));
    $id    = (int) $user['id'];
    $who   = $user['username'];
    // el registro apunta a la cuenta por su número: no guarda su usuario ni su correo
    $log   = fn(string $what) => admin_log($pdo, (int) $admin['id'], $what, $id);
    $flash = function (string $message): void { $_SESSION['admin']['flash'] = $message; };
    $mail  = function () use ($pdo, $user): void {
        if ($user['is_test']) throw new ApiException('Es una cuenta de prueba: no se le envían correos.');
        if (!account_email_available($pdo)) throw new ApiException('El envío de correos no está configurado.');
    };

    switch ($action) {
        case 'user_suspend':
            $pdo->prepare("UPDATE users SET status = 'suspended' WHERE id = ?")->execute([$id]);
            admin_end_sessions($pdo, $id);
            $log('usuario_suspendido');
            $flash("$who quedó suspendida: no puede entrar.");
            return [];

        case 'user_activate':
            $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$id]);
            $log('usuario_reactivado');
            $flash("$who ya puede entrar.");
            return [];

        case 'user_sessions':
            admin_end_sessions($pdo, $id);
            $log('sesiones_cerradas');
            $flash("Se cerraron las sesiones de $who.");
            return [];

        case 'user_reset':
            $mail();
            if (!account_send_reset($pdo, $user)) throw new ApiException('No se pudo enviar el correo. Intenta más tarde.');
            $log('restablecimiento_enviado');
            $flash("Se envió a $who el enlace para cambiar la contraseña (vale 1 hora).");
            return [];

        case 'user_resend':
            $mail();
            if ($user['email_verified_at']) throw new ApiException('Su correo ya está confirmado.');
            if (!account_send_verification($pdo, $user)) throw new ApiException('No se pudo enviar el correo. Intenta más tarde.');
            $log('confirmacion_enviada');
            $flash("Se envió a $who el correo de confirmación.");
            return [];

        case 'user_verify':
            $pdo->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')->execute([$id]);
            $log('correo_confirmado');
            $flash("El correo de $who quedó confirmado.");
            return [];

        case 'user_delete':
            if ($text('confirm') !== $who) throw new ApiException("Escribe exactamente «{$who}» para borrarla.");
            if ($user['is_test']) test_account_purge($pdo, $id);
            else user_purge($pdo, $id);
            // de una persona real no queda nada que la identifique, solo que se borró una cuenta
            admin_log($pdo, (int) $admin['id'], 'usuario_borrado', null, $user['is_test'] ? "$who (prueba)" : '');
            $flash("La cuenta $who se borró con todos sus datos.");
            return ['redirect' => '/admin?s=usuarios'];
    }
    throw new ApiException('No encontrado.', [], 404);
}

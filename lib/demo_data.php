<?php
// lib/demo_data.php — Cuentas de prueba del panel: crearlas, llenarlas, reiniciarlas, borrarlas y entrar como ellas.
// Los datos se generan con las mismas funciones que usa la app, así que crearlos también la pone a prueba.
// Todo pasa por test_account_row(): nada de esto puede tocar la cuenta de una persona real.
// Requiere lib/security.php y lib/admin.php ya cargados.

foreach (['api', 'money', 'transactions', 'accounts', 'cards', 'savings', 'debts', 'recurring', 'reminders', 'user_deletion'] as $lib) {
    require_once __DIR__ . "/$lib.php";
}

const DEMO_PROFILES = ['vacia' => 'Vacía', 'basica' => 'Básica', 'completa' => 'Completa', 'volumen' => 'Volumen'];
const DEMO_EMAIL    = '@prueba.invalid';   // dirección que no existe: a estas cuentas nunca se les envía nada
const DEMO_VOLUME   = 3000;                // movimientos del perfil «Volumen»
const DEMO_BATCH    = 200;                 // por petición: el hosting corta las ejecuciones largas

// ── Datos ───────────────────────────────────────────────────────────────────

/** @return array{cash:int,bank:int,card:int} */
function demo_basic(PDO $pdo, int $uid): array
{
    return [
        'cash' => (int) account_create($pdo, $uid, 'Efectivo', 'cash', 'DOP', 5000)['id'],
        'bank' => (int) account_create($pdo, $uid, 'Banco Popular', 'bank', 'DOP', 40000)['id'],
        // corte hace ~17 días y pago en 4: así se ven el balance al corte y el aviso de vencimiento
        'card' => (int) card_create($pdo, $uid, 'Visa Clásica', 'credit_card', 1000, 50000, 0, 0,
            date('j', strtotime('-17 days')), date('j', strtotime('+4 days')))['id'],
    ];
}

/** La categoría de ejemplo o, si desde el panel la desactivaron, otra activa del mismo tipo. */
function demo_category(PDO $pdo, int $id): int
{
    $st = $pdo->prepare('SELECT c.id FROM categories c JOIN categories wanted ON wanted.id = ? AND wanted.type = c.type
                         WHERE c.is_global = 1 AND c.is_adjustment = 0 AND c.is_active = 1 ORDER BY c.id <> wanted.id, c.id LIMIT 1');
    $st->execute([$id]);
    return (int) $st->fetchColumn();
}

/** Un movimiento normal, validado como si llegara del formulario. */
function demo_tx(PDO $pdo, int $uid, string $type, int $account, ?int $category, float $amount, string $date,
                 string $description, ?int $to = null, ?float $equivalent = null): void
{
    tx_create($pdo, $uid, tx_read_input($pdo, $uid, [
        'type' => $type, 'account_id' => $account, 'category_id' => $category === null ? null : demo_category($pdo, $category), 'amount' => (string) $amount,
        'date' => $date, 'description' => $description, 'transfer_to' => $to,
        'equivalent_amount' => $equivalent === null ? '' : (string) $equivalent,
    ]));
}

/** Seis meses de uso de todos los módulos. */
function demo_complete(PDO $pdo, int $uid): void
{
    ['cash' => $cash, 'bank' => $bank, 'card' => $card] = demo_basic($pdo, $uid);
    $usd   = (int) account_create($pdo, $uid, 'Ahorros en dólares', 'bank', 'USD', 500)['id'];
    $today = date('Y-m-d');
    // los saldos iniciales van al principio de la historia, no con fecha de hoy
    $pdo->prepare("UPDATE transactions SET date = ? WHERE user_id = ? AND kind = 'opening_balance'")
        ->execute([date('Y-m-d', strtotime(date('Y-m-01') . ' -5 months')), $uid]);
    $goal  = goal_create($pdo, $uid, 'Fondo de emergencia', 60000, date('Y-m-d', strtotime('+8 months')));
    goal_create($pdo, $uid, 'Viaje de vacaciones', 45000, date('Y-m-d', strtotime('+1 year')));
    $debt  = debt_create($pdo, $uid, 'Préstamo personal', 30000, 12, date('Y-m-d', strtotime('+10 months')));

    for ($back = 5; $back >= 0; $back--) {
        $month = date('Y-m-', strtotime(date('Y-m-01') . " -$back months"));
        // en el orden del mes, para que ninguna cuenta quede en negativo; lo que aún no ha llegado no se crea
        $on = function (int $day, callable $do) use ($month, $today): void {
            $date = $month . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
            if ($date <= $today) $do($date);
        };
        $on(1,  fn($d) => demo_tx($pdo, $uid, 'income', $bank, 1, 22500, $d, 'Quincena'));
        $on(2,  fn($d) => demo_tx($pdo, $uid, 'expense', $bank, 7, 12000, $d, 'Alquiler'));
        $on(3,  fn($d) => demo_tx($pdo, $uid, 'transfer', $bank, null, 6000, $d, 'Retiro en cajero', $cash));
        $on(5,  fn($d) => demo_tx($pdo, $uid, 'expense', $bank, 5, random_int(3000, 4500), $d, 'Supermercado'));
        $on(6,  fn($d) => card_expense($pdo, $uid, $card, 'DOP', random_int(900, 1800), null, $d, 'Restaurante', demo_category($pdo, 5)));
        $on(8,  fn($d) => demo_tx($pdo, $uid, 'expense', $cash, 6, random_int(1500, 2000), $d, 'Gasolina'));
        $on(9,  fn($d) => card_expense($pdo, $uid, $card, 'USD', 15.49, null, $d, 'Netflix', demo_category($pdo, 9)));
        $on(10, fn($d) => demo_tx($pdo, $uid, 'expense', $cash, 8, random_int(400, 900), $d, 'Farmacia'));
        $on(11, fn($d) => goal_contribute($pdo, $uid, $goal, 3000, $d, 'Ahorro del mes', $bank));
        $on(12, fn($d) => demo_tx($pdo, $uid, 'expense', $cash, 5, random_int(500, 900), $d, 'Colmado'));
        $on(13, fn($d) => debt_pay($pdo, $uid, $debt, $bank, 2500, $d));
        $on(14, fn($d) => card_expense($pdo, $uid, $card, 'DOP', random_int(1500, 3500), null, $d, 'Ropa', demo_category($pdo, 11)));
        $on(15, fn($d) => demo_tx($pdo, $uid, 'income', $bank, 1, 22500, $d, 'Quincena'));
        $on(16, fn($d) => demo_tx($pdo, $uid, 'income', $usd, 2, 50, $d, 'Trabajo independiente', null, 3100));
        $on(18, fn($d) => demo_tx($pdo, $uid, 'expense', $cash, 9, random_int(600, 1200), $d, 'Cine'));
        $on(20, fn($d) => demo_tx($pdo, $uid, 'expense', $bank, 5, random_int(2500, 3800), $d, 'Supermercado'));
        $on(21, fn($d) => card_expense($pdo, $uid, $card, 'DOP', random_int(1000, 1600), null, $d, 'Combustible', demo_category($pdo, 6)));
        $on(22, fn($d) => demo_tx($pdo, $uid, 'expense', $bank, 10, 1200, $d, 'Curso en línea'));
        if ($back > 0) {                                    // el mes en curso queda sin pagar: la tarjeta muestra deuda
            $on(27, function ($d) use ($pdo, $uid, $card, $bank) {
                $st = $pdo->prepare('SELECT balance_usd, balance_dop FROM accounts WHERE id = ?');
                $st->execute([$card]);
                $owed = $st->fetch(PDO::FETCH_ASSOC);
                $u = (float) $owed['balance_usd'];
                if ($u + (float) $owed['balance_dop'] > 0) {
                    card_pay($pdo, $uid, $card, $bank, $u, (float) $owed['balance_dop'], round($u * 62, 2), $d);
                }
            });
        }
    }

    foreach ([5 => 12000, 6 => 4000, 9 => 2000] as $category => $amount) budget_set($pdo, $uid, demo_category($pdo, $category), $amount);

    $next = date('Y-m-d', strtotime('first day of next month'));
    foreach (['Internet' => 2450, 'Gimnasio' => 1500] as $what => $amount) {
        recurring_create($pdo, $uid, ['account_id' => $bank, 'category_id' => demo_category($pdo, 11), 'type' => 'expense',
            'amount' => $amount, 'frequency' => 'monthly', 'start_date' => $next, 'description' => $what]);
    }
    reminder_create($pdo, $uid, 'Pagar la luz', '', date('Y-m-d', strtotime('+3 days')), null);
    reminder_create($pdo, $uid, 'Pagar la tarjeta', '', date('Y-m-d', strtotime('-2 days')), null);
    reminder_create($pdo, $uid, 'Revisar el presupuesto', '', $next, 'monthly');
}

/** Una tanda del perfil «Volumen». Devuelve cuántos movimientos tiene ya la cuenta. */
function demo_volume_batch(PDO $pdo, int $uid): int
{
    $count = function () use ($pdo, $uid): int {
        $st = $pdo->prepare('SELECT COUNT(*) FROM transactions WHERE user_id = ?');
        $st->execute([$uid]);
        return (int) $st->fetchColumn();
    };
    $have = $count();
    if ($have >= DEMO_VOLUME) return $have;

    $st = $pdo->prepare("SELECT id FROM accounts WHERE user_id = ? AND type = 'bank' AND currency_code = 'DOP' ORDER BY id LIMIT 1");
    $st->execute([$uid]);
    if (!($bank = (int) $st->fetchColumn())) throw new ApiException('Falta la cuenta de banco: reinicia esta cuenta de prueba.');

    $day     = fn() => date('Y-m-d', strtotime('-' . random_int(0, 729) . ' days'));
    $what    = [5 => 'Comida', 6 => 'Transporte', 7 => 'Casa', 8 => 'Salud', 9 => 'Ocio', 10 => 'Estudios', 11 => 'Varios'];
    $amounts = [];
    for ($i = min(DEMO_BATCH, DEMO_VOLUME - $have) - 1; $i > 0; $i--) $amounts[] = random_int(50, 1500);
    demo_tx($pdo, $uid, 'income', $bank, 1, array_sum($amounts) + 1000, $day(), 'Ingreso de prueba');   // cubre los gastos
    foreach ($amounts as $amount) {
        $category = array_rand($what);
        demo_tx($pdo, $uid, 'expense', $bank, $category, $amount, $day(), $what[$category]);
    }
    return $count();
}

function demo_seed(PDO $pdo, int $uid, string $profile): void
{
    if ($profile === 'completa') demo_complete($pdo, $uid);
    elseif ($profile !== 'vacia') demo_basic($pdo, $uid);      // «volumen» sigue luego, por tandas
}

// ── Las cuentas ─────────────────────────────────────────────────────────────

/** La cuenta de prueba $id. Es la barrera: ninguna acción sigue con una cuenta real o de administrador. */
function test_account_row(PDO $pdo, int $id): array
{
    $st = $pdo->prepare("SELECT * FROM users WHERE id = ? AND is_test = 1 AND role = 'user'");
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: throw new ApiException('Esa no es una cuenta de prueba.');
}

/** @return array<int,array{id:int,username:string,name:string,created_at:string,movements:int}> */
function test_account_list(PDO $pdo): array
{
    return $pdo->query("SELECT u.id, u.username, u.name, u.created_at, u.last_login_at,
                               (SELECT COUNT(*) FROM transactions t WHERE t.user_id = u.id) AS movements
                        FROM users u WHERE u.is_test = 1 AND u.role = 'user' ORDER BY u.id DESC")->fetchAll(PDO::FETCH_ASSOC);
}

function demo_profile(string $profile): string
{
    return isset(DEMO_PROFILES[$profile]) ? $profile : throw new ApiException('Elige un perfil de datos.');
}

/** @return array{id:int,password:string} la contraseña (generada si no se dio) se muestra una sola vez */
function test_account_create(PDO $pdo, string $username, string $password, string $profile): array
{
    demo_profile($profile);
    if (!preg_match('/^[a-zA-Z0-9_.\-]{3,20}$/', $username)) {
        throw new ApiException('Usuario: de 3 a 20 letras, números, puntos o guiones.');
    }
    if ($password === '') $password = demo_password();
    if ($error = password_policy_error($password)) throw new ApiException($error);

    $email = strtolower($username) . DEMO_EMAIL;
    $st = $pdo->prepare('SELECT 1 FROM users WHERE username = ? OR email = ?');
    $st->execute([$username, $email]);
    if ($st->fetchColumn()) throw new ApiException('Ese usuario ya existe.');

    $pdo->prepare('INSERT INTO users (name, username, email, password, is_test, email_verified_at) VALUES (?, ?, ?, ?, 1, NOW())')
        ->execute(['Prueba ' . DEMO_PROFILES[$profile], $username, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $id = (int) $pdo->lastInsertId();
    demo_seed($pdo, $id, $profile);
    return ['id' => $id, 'password' => $password];
}

/** Cambia la contraseña (vacía: se genera) y cierra las sesiones abiertas. Devuelve la nueva, que se muestra una vez. */
function test_account_password(PDO $pdo, int $id, string $password): string
{
    test_account_row($pdo, $id);
    if ($password === '') $password = demo_password();
    if ($error = password_policy_error($password)) throw new ApiException($error);
    $pdo->prepare('UPDATE users SET password = ?, password_changed_at = NOW() WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    require_once __DIR__ . '/admin_users.php';
    admin_end_sessions($pdo, $id);
    return $password;
}

function demo_password(): string
{
    return 'cf' . bin2hex(random_bytes(4)) . random_int(0, 9);
}

/** Borra la cuenta de prueba. Lo que hiciste con ella sigue en el registro (con su usuario), sin apuntar a nadie. */
function test_account_purge(PDO $pdo, int $id): void
{
    test_account_row($pdo, $id);
    $pdo->prepare('UPDATE admin_audit SET target_user_id = NULL WHERE target_user_id = ?')->execute([$id]);
    user_purge($pdo, $id);
}

/** Deja la cuenta como recién creada con ese perfil. Conserva usuario, contraseña y dispositivos recordados. */
function test_account_reset(PDO $pdo, int $id, string $profile): void
{
    demo_profile($profile);
    test_account_row($pdo, $id);
    $pdo->beginTransaction();
    try {
        foreach (user_deletion_plan_for($pdo) as [$table, $alias, $from]) {
            if (in_array($table, ['users', 'admin_audit', 'remember_tokens', 'email_tokens'], true)) continue;
            $pdo->prepare("DELETE $alias FROM $from")->execute([':u' => $id]);
        }
        $pdo->prepare('UPDATE users SET name = ? WHERE id = ?')->execute(['Prueba ' . DEMO_PROFILES[$profile], $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    demo_seed($pdo, $id, $profile);
}

// ── Acciones del panel (las llama admin_handle(), que ya comprobó el permiso) ────────

function demo_handle(PDO $pdo, array $admin, string $action, array $post): array
{
    $text  = fn(string $key) => is_string($post[$key] ?? null) ? trim($post[$key]) : '';
    $id    = (int) $text('id');
    $log   = fn(string $what, ?int $target, string $details) => admin_log($pdo, (int) $admin['id'], $what, $target, $details);
    $flash = function (string $message): void { $_SESSION['admin']['flash'] = $message; };   // se ve al recargar

    switch ($action) {
        case 'test_create':
            $username = $text('username');
            $profile  = $text('profile');
            $new = test_account_create($pdo, $username, $text('new_password'), $profile);
            $log('prueba_creada', $new['id'], "$username · " . DEMO_PROFILES[$profile]);
            $flash("Cuenta creada. Usuario: $username · Contraseña: {$new['password']}");
            return ['id' => $new['id'], 'fill' => $profile === 'volumen'];

        case 'test_password':
            $who = test_account_row($pdo, $id)['username'];
            $password = test_account_password($pdo, $id, $text('new_password'));
            $log('prueba_clave', $id, $who);
            $flash("Contraseña cambiada. Usuario: $who · Contraseña: $password");
            return [];

        case 'test_fill':
            test_account_row($pdo, $id);
            return ['done' => demo_volume_batch($pdo, $id), 'total' => DEMO_VOLUME];

        case 'test_reset':
            $profile = $text('profile');
            test_account_reset($pdo, $id, $profile);
            $who = test_account_row($pdo, $id)['username'];
            $log('prueba_reiniciada', $id, "$who · " . DEMO_PROFILES[$profile]);
            $flash("$who quedó reiniciada con el perfil " . DEMO_PROFILES[$profile] . '.');
            return ['id' => $id, 'fill' => $profile === 'volumen'];

        case 'test_delete':
            $who = test_account_row($pdo, $id)['username'];
            test_account_purge($pdo, $id);
            $log('prueba_borrada', null, $who);
            $flash("$who se borró.");
            return [];

        case 'test_delete_all':
            $all = test_account_list($pdo);
            foreach ($all as $account) test_account_purge($pdo, (int) $account['id']);
            $log('pruebas_borradas', null, count($all) . ' cuentas');
            $flash('Se borraron las cuentas de prueba (' . count($all) . ').');
            return [];

        case 'test_enter':
            admin_impersonate($pdo, $admin, test_account_row($pdo, $id));
            return ['redirect' => '/'];
    }
    throw new ApiException('No encontrado.', [], 404);
}

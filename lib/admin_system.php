<?php
// lib/admin_system.php — Sistema y datos del panel: estado del servidor, limpieza de caducados, copia de la base y envío
// a una persona de sus propios datos. Requiere lib/security.php y lib/admin.php ya cargados.

require_once __DIR__ . '/api.php';
require_once __DIR__ . '/account_email.php';     // correo y account_link
require_once __DIR__ . '/user_deletion.php';     // la lista de tablas con datos de una persona

/**
 * Cómo saber si cada migración está corrida: en el hosting no se suben los .sql, así que se mira lo que crea cada una.
 * [tabla, columna] · con «!» delante, la columna ya no debe existir · un tercer valor debe aparecer en su tipo.
 */
const ADMIN_MIGRATIONS = [
    '001_rate_limits.sql'           => ['rate_limits', 'bucket'],
    '002_integrity.sql'             => ['transactions', 'dest_amount'],
    '003_budgets_recurring.sql'     => ['recurring_transactions', 'id'],
    '004_remove_exchange_rates.sql' => ['!currencies', 'exchange_rate_to_dop'],
    '005_goals_debts.sql'           => ['debt_charges', 'id'],
    '006_opening_balance.sql'       => ['transactions', 'kind', 'opening_balance'],
    '007_remember_tokens.sql'       => ['remember_tokens', 'user_id'],
    '008_account_email.sql'         => ['users', 'email_verified_at'],
    '009_pending_signups.sql'       => ['pending_signups', 'token_hash'],
    '010_admin_base.sql'            => ['users', 'role'],
    '011_admin_ops.sql'             => ['suggestions', 'id'],
    '012_admin_product.sql'         => ['app_settings', 'name'],
    '013_card_dates.sql'            => ['accounts', 'cut_day'],
    '014_card_color.sql'            => ['accounts', 'color'],
    '015_user_prefs.sql'            => ['users', 'ui_prefs'],
    '016_notice_times.sql'          => ['announcements', 'ends_at'],
];

/** Lo que caduca solo y se puede quitar (errores, correos y actividad ya se borran al abrir el panel). */
const ADMIN_CLEANUPS = [
    'email_tokens'    => ['Enlaces de correo vencidos', 'expires_at < NOW()'],
    'remember_tokens' => ['«Mantener sesión iniciada» vencidas', 'expires_at < NOW()'],
    'pending_signups' => ['Registros sin confirmar vencidos', 'expires_at < NOW()'],
    'rate_limits'     => ['Intentos de acceso de hace más de un día', 'created_at < NOW() - INTERVAL 1 DAY'],
    'announcements'   => ['Avisos terminados hace más de 30 días', 'ends_on < CURDATE() - INTERVAL 30 DAY'],
];

/** Tablas que van en la copia sin su contenido: son pases temporales que no hacen falta para restaurar. */
const ADMIN_BACKUP_NO_DATA = ['rate_limits', 'remember_tokens', 'email_tokens', 'pending_signups'];
const ADMIN_BACKUP_END = '-- Copia completa';

/** Lo que se entrega a una persona de cada tabla. Fuera quedan sus pases de entrada y el registro del administrador. */
const ADMIN_EXPORT_NAMES = [
    'users' => 'cuenta', 'accounts' => 'cuentas_y_tarjetas', 'transactions' => 'transacciones', 'categories' => 'categorias_propias',
    'budgets' => 'presupuestos', 'savings_goals' => 'metas_de_ahorro', 'savings_contributions' => 'aportes_a_metas', 'debts' => 'deudas',
    'debt_payments' => 'pagos_de_deudas', 'debt_charges' => 'cargos_de_deudas', 'recurring_transactions' => 'recurrentes',
    'reminders' => 'recordatorios', 'mail_log' => 'correos_enviados', 'suggestions' => 'errores_y_sugerencias',
];
const ADMIN_EXPORT_HIDDEN = ['remember_tokens', 'email_tokens', 'admin_audit'];
const ADMIN_EXPORT_USER = ['id', 'name', 'username', 'email', 'status', 'created_at', 'email_verified_at', 'password_changed_at', 'last_login_at', 'last_seen_at', 'ui_prefs'];

function admin_quote_name(string $name): string
{
    return '`' . str_replace('`', '``', $name) . '`';
}

/** @return string[] */
function admin_tables(PDO $pdo): array
{
    return array_column($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM), 0);
}

/** @return array<string,bool> archivo de migración → corrida */
function admin_migrations_status(PDO $pdo): array
{
    $columns = [];
    $st = $pdo->query('SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()');
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$table, $column, $type]) $columns[strtolower($table)][strtolower($column)] = strtolower($type);

    $out = [];
    foreach (ADMIN_MIGRATIONS as $file => $probe) {
        [$table, $column] = $probe;
        $type = $columns[ltrim($table, '!')][$column] ?? null;
        $out[$file] = str_starts_with($table, '!') ? $type === null : $type !== null && str_contains($type, $probe[2] ?? '');
    }
    return $out;
}

function admin_system_info(PDO $pdo): array
{
    $sizes = [];
    foreach ($pdo->query('SELECT TABLE_NAME, DATA_LENGTH + INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')
                 ->fetchAll(PDO::FETCH_NUM) as [$table, $bytes]) {
        $sizes[$table] = (int) $bytes;
    }
    $tables = [];
    foreach (admin_tables($pdo) as $table) {
        $rows     = (int) $pdo->query('SELECT COUNT(*) FROM ' . admin_quote_name($table))->fetchColumn();
        $tables[] = ['name' => $table, 'rows' => $rows, 'bytes' => $sizes[$table] ?? 0];
    }
    $extensions = ['pdo_mysql', 'mbstring', 'openssl', 'zlib', 'iconv'];
    return [
        'server' => [
            'PHP'                        => PHP_VERSION,
            'Base de datos'              => (string) $pdo->query('SELECT VERSION()')->fetchColumn(),
            'Hora del servidor'          => date('d/m/Y H:i'),
            'Memoria por petición'       => (string) ini_get('memory_limit'),
            'Tiempo máximo por petición' => ((int) ini_get('max_execution_time')) . ' s',
            'Correo'                     => mail_enabled() ? 'Configurado' : 'Sin configurar',
            'Clave del panel (APP_KEY)'  => app_key() !== null ? 'Configurada' : 'Falta',
        ],
        'extensions' => array_combine($extensions, array_map('extension_loaded', $extensions)),
        'tables'     => $tables,
        'bytes'      => array_sum($sizes),
        'migrations' => admin_migrations_status($pdo),
    ];
}

/** @return array<string,array{0:string,1:int}> tabla → [qué es, cuántas filas sobran] */
function admin_cleanup_counts(PDO $pdo): array
{
    $out = [];
    foreach (ADMIN_CLEANUPS as $table => [$label, $where]) {
        try {
            $out[$table] = [$label, (int) $pdo->query("SELECT COUNT(*) FROM $table WHERE $where")->fetchColumn()];
        } catch (PDOException $e) {
            // tabla de una migración aún sin correr
        }
    }
    return $out;
}

function admin_cleanup_run(PDO $pdo): int
{
    $deleted = 0;
    foreach (array_keys(admin_cleanup_counts($pdo)) as $table) $deleted += $pdo->exec("DELETE FROM $table WHERE " . ADMIN_CLEANUPS[$table][1]);
    return $deleted;
}

// ── Copia de la base ────────────────────────────────────────────────────────

/** Escribe la copia por trozos con $write: ni entera en memoria ni guardada en el disco del hosting. */
function admin_backup(PDO $pdo, callable $write): void
{
    $zone = (string) $pdo->query('SELECT @@session.time_zone')->fetchColumn();
    $write('-- Copia de CFlow · ' . date('d/m/Y H:i') . "\n-- Para restaurar: importarla en phpMyAdmin sobre una base de datos VACÍA.\n"
        . "SET NAMES utf8mb4;\nSET time_zone = " . $pdo->quote($zone) . ";\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n");

    $pdo->beginTransaction();                                     // todas las tablas, del mismo instante
    try {
        foreach (admin_tables($pdo) as $table) {
            $t = admin_quote_name($table);
            $write("\n" . $pdo->query("SHOW CREATE TABLE $t")->fetch(PDO::FETCH_NUM)[1] . ";\n");
            if (in_array($table, ADMIN_BACKUP_NO_DATA, true)) continue;

            $columns = $order = [];
            foreach ($pdo->query("SHOW COLUMNS FROM $t")->fetchAll(PDO::FETCH_ASSOC) as $c) {
                if (!preg_match('/(VIRTUAL|STORED) GENERATED/i', (string) $c['Extra'])) $columns[] = admin_quote_name($c['Field']);
                if ($c['Key'] === 'PRI') $order[] = admin_quote_name($c['Field']);
            }
            $list = implode(', ', $columns);
            $sql  = "SELECT $list FROM $t" . ($order ? ' ORDER BY ' . implode(', ', $order) : '');
            for ($offset = 0; ; $offset += 200) {
                $rows = $pdo->query("$sql LIMIT 200 OFFSET $offset")->fetchAll(PDO::FETCH_NUM);
                if ($rows) {
                    $values = array_map(fn(array $row) => '(' . implode(', ', array_map(
                        fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')', $rows);
                    $write("INSERT INTO $t ($list) VALUES\n" . implode(",\n", $values) . ";\n");
                }
                if (count($rows) < 200) break;
            }
        }
        $write("\nSET FOREIGN_KEY_CHECKS = 1;\n" . ADMIN_BACKUP_END . "\n");
    } finally {
        $pdo->commit();
    }
}

/** Permiso de un solo uso (60 s) para la descarga, que va por GET. */
function admin_download_grant(): string
{
    $token = bin2hex(random_bytes(16));
    $_SESSION['admin']['download'] = ['token' => $token, 'until' => time() + 60];
    return $token;
}

function admin_download_claim(string $token): bool
{
    $grant = $_SESSION['admin']['download'] ?? null;
    unset($_SESSION['admin']['download']);
    return $grant !== null && $grant['until'] >= time() && hash_equals($grant['token'], $token);
}

/** Cabeceras y la copia, comprimida si el servidor puede. */
function admin_backup_download(PDO $pdo, array $admin): void
{
    admin_log($pdo, (int) $admin['id'], 'copia_descargada');
    if (function_exists('set_time_limit')) set_time_limit(120);      // en hostings gratuitos suele estar desactivado
    while (ob_get_level()) ob_end_clean();
    $gz = function_exists('deflate_init') ? deflate_init(ZLIB_ENCODING_GZIP) : null;
    header('Content-Type: ' . ($gz ? 'application/gzip' : 'application/sql'));
    header('Content-Disposition: attachment; filename="cflow-copia-' . date('Y-m-d-Hi') . '.sql' . ($gz ? '.gz' : '') . '"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    admin_backup($pdo, function (string $chunk) use ($gz): void {
        echo $gz ? deflate_add($gz, $chunk, ZLIB_NO_FLUSH) : $chunk;
    });
    if ($gz) echo deflate_add($gz, '', ZLIB_FINISH);
}

function admin_last_backup(PDO $pdo): ?string
{
    try {
        return $pdo->query("SELECT MAX(created_at) FROM admin_audit WHERE action = 'copia_descargada'")->fetchColumn() ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

// ── Sus datos, para quien los pide ──────────────────────────────────────────

function admin_export_data(PDO $pdo, int $uid): array
{
    $out = ['generado' => date('Y-m-d H:i')];
    foreach (user_deletion_plan_for($pdo) as [$table, $alias, $from]) {
        if (!isset(ADMIN_EXPORT_NAMES[$table])) continue;
        $st = $pdo->prepare("SELECT $alias.* FROM $from");
        $st->execute([':u' => $uid]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($table === 'users') $rows = array_map(fn(array $r) => array_intersect_key($r, array_flip(ADMIN_EXPORT_USER)), $rows);
        $out[ADMIN_EXPORT_NAMES[$table]] = $rows;
    }
    // para entender los números de categoría de arriba
    $out['categorias_generales'] = $pdo->query('SELECT id, name, type FROM categories WHERE is_global = 1')->fetchAll(PDO::FETCH_ASSOC);
    return $out;
}

/** Va al correo confirmado de la persona: el panel sigue sin ver sus montos. */
function admin_export_send(PDO $pdo, array $admin, int $uid): array
{
    $st = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'user'");
    $st->execute([$uid]);
    $user = $st->fetch(PDO::FETCH_ASSOC) ?: throw new ApiException('Esa cuenta no existe.');
    if ($user['is_test'])            throw new ApiException('Es una cuenta de prueba: no se le envían correos.');
    if (!$user['email_verified_at']) throw new ApiException('Su correo no está confirmado: no se envían datos a una dirección sin comprobar.');
    if (!mail_enabled())             throw new ApiException('El correo no está configurado.');

    $json = json_encode(admin_export_data($pdo, $uid), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (strlen($json) > 10_000_000) throw new ApiException('Sus datos pesan demasiado para enviarlos por correo.');
    [$html, $text] = mail_body('Tus datos de CFlow', 'Adjunto va una copia de lo que CFlow guarda de tu cuenta, porque la pediste.',
        'Abrir CFlow', account_link(''), 'El archivo contiene tus datos financieros: guárdalo en privado. Si no la pediste, responde este correo.');
    $sent = mail_send($user['email'], 'Tus datos de CFlow', $html, $text, mail_env('MAIL_FEEDBACK_TO', mail_env('MAIL_USERNAME')), 'exportacion', $uid,
        ['name' => 'cflow-mis-datos-' . date('Y-m-d') . '.json', 'data' => $json, 'type' => 'application/json']);
    if (!$sent) throw new ApiException('No se pudo enviar. El motivo está en la sección Correo.');
    admin_log($pdo, (int) $admin['id'], 'datos_enviados', $uid);
    $_SESSION['admin']['flash'] = "Sus datos se enviaron al correo confirmado de {$user['username']}.";
    return [];
}

// ── Acciones (las llama admin_handle(), que ya comprobó el permiso) ─────────

function admin_system_handle(PDO $pdo, array $admin, string $action, array $post): array
{
    $text = fn(string $key) => is_string($post[$key] ?? null) ? trim($post[$key]) : '';
    switch ($action) {
        case 'cleanup_run':
            $deleted = admin_cleanup_run($pdo);
            admin_log($pdo, (int) $admin['id'], 'limpieza', null, "$deleted fila(s)");
            $_SESSION['admin']['flash'] = $deleted ? "Limpieza hecha: $deleted fila(s) borradas." : 'No había nada que limpiar.';
            return [];

        case 'backup_prepare':                                   // además de la contraseña, un código nuevo
            if ($error = admin_totp_check($pdo, $admin, $text('code'))) throw new ApiException($error);
            return ['download' => '/ajax/admin_download.php?t=' . admin_download_grant()];

        case 'export_send':
            return admin_export_send($pdo, $admin, (int) $text('id'));
    }
    throw new ApiException('No encontrado.', [], 404);
}

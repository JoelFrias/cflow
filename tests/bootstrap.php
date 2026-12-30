<?php
// tests/bootstrap.php — Crea una BD de pruebas desde cero (schema.sql + migraciones).
// Variables: TEST_DB_HOST, TEST_DB_NAME (por defecto cflow_test), TEST_DB_USER, TEST_DB_PASS.
// Sin ellas, usa DB_HOST/DB_USER/DB_PASS de .env con la base cflow_test.

require __DIR__ . '/../vendor/autoload.php';

$env = [];
$envFile = __DIR__ . '/../.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
        if ($l !== '' && $l[0] !== '#' && str_contains($l, '=')) { [$k, $v] = explode('=', $l, 2); $env[trim($k)] = trim($v); }
    }
}
$cfg = fn(string $k, string $fallback) => getenv($k) !== false ? getenv($k) : $fallback;

$host = $cfg('TEST_DB_HOST', $env['DB_HOST'] ?? '127.0.0.1');
$name = $cfg('TEST_DB_NAME', 'cflow_test');
$user = $cfg('TEST_DB_USER', $env['DB_USER'] ?? 'root');
$pass = $cfg('TEST_DB_PASS', $env['DB_PASS'] ?? '');

if (!preg_match('/test/i', $name)) {
    fwrite(STDERR, "Por seguridad, la base de pruebas debe contener 'test' en su nombre ({$name}).\n");
    exit(2);
}

$pdo = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

// Esquema limpio
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec("DROP TABLE `{$t}`");
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$schema = preg_replace('/^\s*(CREATE DATABASE|USE)\b.*$/mi', '', file_get_contents(__DIR__ . '/../database/schema.sql'));
$schema = preg_replace('/^\s*--.*$/m', '', $schema);
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) as $stmt) {
    if (trim($stmt) !== '') $pdo->exec($stmt);
}

require __DIR__ . '/../lib/migrator.php';
run_migrations($pdo);

$GLOBALS['pdo'] = $pdo;   // las libs usan el $pdo global
$GLOBALS['TEST_DB_CFG'] = ['host' => $host, 'name' => $name, 'user' => $user, 'pass' => $pass];   // para pruebas que crean bases temporales
$_SESSION = [];
require __DIR__ . '/../lib/money.php';
require __DIR__ . '/../lib/api.php';
require __DIR__ . '/../lib/view.php';
require __DIR__ . '/../lib/security.php';
require __DIR__ . '/../lib/adjustments.php';
require __DIR__ . '/../lib/transactions.php';
require __DIR__ . '/../lib/recurring.php';
require __DIR__ . '/../lib/savings.php';
require __DIR__ . '/../lib/debts.php';
require __DIR__ . '/../lib/accounts.php';
require __DIR__ . '/../lib/cards.php';
require __DIR__ . '/../lib/user_deletion.php';
require __DIR__ . '/../lib/account_email.php';
require __DIR__ . '/../lib/suggestions.php';
require __DIR__ . '/../lib/admin.php';
require __DIR__ . '/../lib/categories.php';
require __DIR__ . '/../lib/dashboard.php';
require __DIR__ . '/../lib/account_report.php';
require __DIR__ . '/../lib/reminders.php';
require __DIR__ . '/../lib/statement_pdf.php';   // + lib/statements.php y FPDF
require __DIR__ . '/DbTestCase.php';

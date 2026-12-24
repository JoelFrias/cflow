<?php
// bin/migrate.php — Uso: php bin/migrate.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../lib/migrator.php';

try {
    $ran = run_migrations($pdo);
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
foreach ($ran as $n) echo "Aplicada: {$n}\n";
echo $ran ? count($ran) . " migración(es) aplicada(s).\n" : "Base de datos al día.\n";

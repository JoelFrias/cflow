<?php
// lib/migrator.php — Aplica database/migrations/*.sql pendientes (una sola vez cada una).

/** @return string[] nombres de las migraciones aplicadas en esta llamada */
function run_migrations(PDO $pdo, ?string $dir = null): array
{
    $dir = $dir ?? __DIR__ . '/../database/migrations';

    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        filename VARCHAR(190) PRIMARY KEY,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");

    $applied = $pdo->query("SELECT filename FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN);
    $files   = glob($dir . '/*.sql');
    sort($files);

    $ran = [];
    foreach ($files as $file) {
        $name = basename($file);
        if (in_array($name, $applied, true)) continue;

        $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $stmt) {
            if (trim($stmt) !== '') $pdo->exec($stmt);          // DDL hace commit implícito
        }
        $pdo->prepare("INSERT INTO schema_migrations (filename) VALUES (?)")->execute([$name]);
        $ran[] = $name;
    }
    return $ran;
}

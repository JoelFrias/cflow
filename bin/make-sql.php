<?php
// bin/make-sql.php — Genera el SQL para importar a mano (phpMyAdmin) en el hosting, donde las migraciones
// no se aplican solas. No se conecta a ninguna base de datos: solo une archivos de database/.
//
//   php bin/make-sql.php install [--out archivo.sql] [--create-database] [--no-track]
//       Esquema base + TODAS las migraciones: para una base vacía. Importar UNA sola vez.
//   php bin/make-sql.php upgrade N [--out archivo.sql] [--no-track]
//       Solo las migraciones posteriores a la N (la última que la base ya tiene: 3, 003 o 003_nombre.sql).
//       Importar UNA sola vez, en la base que ya está al día hasta la N.
//   php bin/make-sql.php list
//       Migraciones disponibles.
//
// Sin --out escribe en la salida estándar. Por defecto el archivo termina registrando las migraciones en
// `schema_migrations`, así `php bin/migrate.php` las considera aplicadas; --no-track lo omite.
// Por defecto se quitan CREATE DATABASE / USE del esquema base (en el hosting la base ya existe y se elige
// en phpMyAdmin); --create-database los conserva.

/**
 * @return array<int,array{number:int,name:string,path:string}> migraciones ordenadas por número
 * @throws RuntimeException si dos archivos comparten número o alguno no empieza con un número
 */
function sqlgen_migrations(string $root): array
{
    $out = [];
    $files = glob($root . '/database/migrations/*.sql') ?: [];
    sort($files);
    foreach ($files as $path) {
        $name = basename($path);
        if (!preg_match('/^(\d+)_/', $name, $m)) throw new RuntimeException("La migración «{$name}» debe empezar con un número (p. ej. 007_algo.sql).");
        $n = (int) $m[1];
        if (isset($out[$n])) throw new RuntimeException("Dos migraciones comparten el número {$n}: {$out[$n]['name']} y {$name}.");
        $out[$n] = ['number' => $n, 'name' => $name, 'path' => $path];
    }
    ksort($out);
    return array_values($out);
}

/** El esquema base sin CREATE DATABASE/USE (salvo $keepCreateDatabase) y sin su comentario de cabecera. */
function sqlgen_schema(string $root, bool $keepCreateDatabase = false): string
{
    $sql = (string) file_get_contents($root . '/database/schema.sql');
    if (!$keepCreateDatabase) $sql = preg_replace('/^\s*(CREATE DATABASE|USE)\b.*$/mi', '', $sql);
    // la cabecera de schema.sql dice «aplica las migraciones después»: en este archivo ya van incluidas
    $sql = preg_replace('/\A(?:\s*--[^\n]*\n)+/', '', ltrim((string) $sql, "\n"));
    return trim((string) $sql) . "\n";
}

function sqlgen_block(array $migration): string
{
    return "-- ===== {$migration['name']} =====\n" . trim((string) file_get_contents($migration['path'])) . "\n";
}

/** Registra las migraciones como aplicadas (mismo formato de tabla que lib/migrator.php). */
function sqlgen_track(array $migrations): string
{
    if (!$migrations) return '';
    $values = implode(",\n  ", array_map(fn($m) => "('" . $m['name'] . "')", $migrations));
    return "-- ===== Registro de migraciones (php bin/migrate.php las dará por aplicadas) =====\n"
        . "CREATE TABLE IF NOT EXISTS schema_migrations (\n"
        . "  filename VARCHAR(190) PRIMARY KEY,\n"
        . "  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP\n"
        . ") ENGINE=InnoDB;\n"
        . "INSERT IGNORE INTO schema_migrations (filename) VALUES\n  {$values};\n";
}

function sqlgen_range(array $migrations): string
{
    $first = $migrations[0]['number']; $last = end($migrations)['number'];
    return $first === $last ? sprintf('%03d', $first) : sprintf('%03d-%03d', $first, $last);
}

/** Base vacía → esquema base + todas las migraciones. */
function sqlgen_install(string $root, bool $createDatabase = false, bool $track = true): string
{
    $all = sqlgen_migrations($root);
    $parts = [
        "-- CFlow: instalación completa (esquema base + migraciones " . ($all ? sqlgen_range($all) : 'ninguna') . "). Importar UNA sola vez en una base vacía.\n"
        . "-- Generado con: php bin/make-sql.php install   (no editar a mano; se vuelve a generar)\n",
        sqlgen_schema($root, $createDatabase),
    ];
    foreach ($all as $m) $parts[] = sqlgen_block($m);
    if ($track) $parts[] = sqlgen_track($all);
    return implode("\n", $parts);
}

/**
 * Base que ya tiene hasta la migración $from → solo las siguientes.
 * @return string|null null si no hay nada pendiente
 * @throws InvalidArgumentException si $from no existe
 */
function sqlgen_upgrade(string $root, int $from, bool $track = true): ?string
{
    $all = sqlgen_migrations($root);
    $last = $all ? end($all)['number'] : 0;
    if ($from < 0 || $from > $last) throw new InvalidArgumentException("No existe la migración {$from}: la última es " . sprintf('%03d', $last) . '.');
    $pending = array_values(array_filter($all, fn($m) => $m['number'] > $from));
    if (!$pending) return null;

    $parts = [
        "-- CFlow: actualización desde la migración " . sprintf('%03d', $from) . " (aplica " . sqlgen_range($pending) . "). Importar UNA sola vez,\n"
        . "-- en una base que ya está al día hasta la " . sprintf('%03d', $from) . ". Haz un respaldo antes.\n"
        . "-- Generado con: php bin/make-sql.php upgrade {$from}   (no editar a mano; se vuelve a generar)\n",
    ];
    foreach ($pending as $m) $parts[] = sqlgen_block($m);
    if ($track) $parts[] = sqlgen_track($all);      // se registran todas: las anteriores ya estaban aplicadas
    return implode("\n", $parts);
}

/** «3», «003» o «003_integrity.sql» → 3. */
function sqlgen_parse_number(string $arg): int
{
    if (!preg_match('/^(\d+)(?:_.*)?(?:\.sql)?$/', trim($arg), $m)) throw new InvalidArgumentException("«{$arg}» no es un número de migración (usa 3, 003 o 003_nombre.sql).");
    return (int) $m[1];
}

function sqlgen_main(array $argv): int
{
    $root = dirname(__DIR__);
    $args = array_slice($argv, 1);
    $flags = ['out' => null, 'create-database' => false, 'no-track' => false];
    $pos = [];
    for ($i = 0; $i < count($args); $i++) {
        $a = $args[$i];
        if ($a === '--out')                  { $flags['out'] = $args[++$i] ?? null; if ($flags['out'] === null) { fwrite(STDERR, "--out necesita un nombre de archivo\n"); return 2; } }
        elseif (str_starts_with($a, '--out=')) $flags['out'] = substr($a, 6);
        elseif ($a === '--create-database')  $flags['create-database'] = true;
        elseif ($a === '--no-track')         $flags['no-track'] = true;
        elseif (str_starts_with($a, '--'))   { fwrite(STDERR, "Opción desconocida: {$a}\n"); return 2; }
        else                                 $pos[] = $a;
    }
    $cmd = $pos[0] ?? '';

    try {
        if ($cmd === 'list') {
            foreach (sqlgen_migrations($root) as $m) echo $m['name'], "\n";
            return 0;
        }
        if ($cmd === 'install') {
            $sql = sqlgen_install($root, $flags['create-database'], !$flags['no-track']);
        } elseif ($cmd === 'upgrade') {
            if (!isset($pos[1])) { fwrite(STDERR, "Falta la última migración que la base ya tiene: php bin/make-sql.php upgrade 3\n"); return 2; }
            $sql = sqlgen_upgrade($root, sqlgen_parse_number($pos[1]), !$flags['no-track']);
            if ($sql === null) { fwrite(STDERR, "Nada que actualizar: la base ya está al día con la migración {$pos[1]}.\n"); return 0; }
        } else {
            fwrite(STDERR, "Uso:\n  php bin/make-sql.php install [--out archivo.sql] [--create-database] [--no-track]\n"
                . "  php bin/make-sql.php upgrade N [--out archivo.sql] [--no-track]\n  php bin/make-sql.php list\n");
            return 2;
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
        return 1;
    }

    if ($flags['out'] !== null) {
        if (file_put_contents($flags['out'], $sql) === false) { fwrite(STDERR, "No se pudo escribir {$flags['out']}\n"); return 1; }
        fwrite(STDERR, 'Escrito ' . $flags['out'] . ' (' . number_format(strlen($sql)) . " bytes)\n");
    } else {
        echo $sql;
    }
    return 0;
}

// Solo se ejecuta como script (las pruebas cargan este archivo para usar las funciones sqlgen_*)
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) exit(sqlgen_main($argv));

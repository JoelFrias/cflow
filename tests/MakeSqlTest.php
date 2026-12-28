<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../bin/make-sql.php';

/**
 * bin/make-sql.php: instalación completa y «actualizar desde la migración N» para importar a mano en el hosting.
 * Las pruebas de texto no necesitan base de datos; las de equivalencia crean bases temporales (necesitan permiso
 * CREATE DATABASE: en CI el usuario es root; en local, con el usuario normal se omiten).
 */
class MakeSqlTest extends TestCase
{
    private string $root;
    /** @var string[] */
    private array $scratch = [];

    protected function setUp(): void { $this->root = dirname(__DIR__); }

    protected function tearDown(): void
    {
        foreach ($this->scratch as $db) { try { $this->admin()->exec("DROP DATABASE IF EXISTS `{$db}`"); } catch (Throwable) {} }
        $this->scratch = [];
    }

    // ── Texto ────────────────────────────────────────────────────────────────────────────────────

    public function testMigrationsAreListedInOrderWithUniqueNumbers(): void
    {
        $m = sqlgen_migrations($this->root);
        $this->assertGreaterThanOrEqual(6, count($m));
        $nums = array_column($m, 'number');
        $sorted = $nums; sort($sorted);
        $this->assertSame($sorted, $nums);
        $this->assertSame(count($nums), count(array_unique($nums)));
        $this->assertCount(count(glob($this->root . '/database/migrations/*.sql')), $m, 'ninguna migración queda fuera');
    }

    public function testBadMigrationNamesAreRejected(): void
    {
        $tmp = sys_get_temp_dir() . '/cflow_mig_' . getmypid();
        mkdir("$tmp/database/migrations", 0777, true);
        try {
            file_put_contents("$tmp/database/migrations/001_a.sql", 'SELECT 1;');
            file_put_contents("$tmp/database/migrations/001_b.sql", 'SELECT 2;');
            try { sqlgen_migrations($tmp); $this->fail('número repetido'); } catch (RuntimeException $e) { $this->assertStringContainsString('comparten el número 1', $e->getMessage()); }
            unlink("$tmp/database/migrations/001_b.sql");
            file_put_contents("$tmp/database/migrations/sin_numero.sql", 'SELECT 3;');
            try { sqlgen_migrations($tmp); $this->fail('sin número'); } catch (RuntimeException $e) { $this->assertStringContainsString('debe empezar con un número', $e->getMessage()); }
        } finally { exec('rm -rf ' . escapeshellarg($tmp)); }
    }

    public function testInstallHasSchemaThenEveryMigrationInOrderThenTheTrackingBlock(): void
    {
        $sql = sqlgen_install($this->root);
        $names = array_column(sqlgen_migrations($this->root), 'name');
        $pos = [strpos($sql, 'CREATE TABLE users')];
        foreach ($names as $n) { $p = strpos($sql, "-- ===== {$n} ====="); $this->assertNotFalse($p, $n); $pos[] = $p; }
        $pos[] = strpos($sql, 'schema_migrations');
        $copy = $pos; sort($copy);
        $this->assertSame($copy, $pos, 'orden: esquema, migraciones 001…N, registro');
        $this->assertStringContainsString('instalación completa (esquema base + migraciones 001-' . sprintf('%03d', count($names)) . ')', $sql);
        foreach ($names as $n) $this->assertStringContainsString("('{$n}')", $sql, "registro de {$n}");
        $this->assertDoesNotMatchRegularExpression('/^\s*(CREATE DATABASE|USE)\b/mi', $sql, 'en el hosting la base ya existe');
        $this->assertStringNotContainsString('IMPORTANTE: después de importarlo', $sql, 'la nota de schema.sql no aplica: las migraciones ya van incluidas');
    }

    public function testInstallOptions(): void
    {
        $this->assertMatchesRegularExpression('/^CREATE DATABASE/mi', sqlgen_install($this->root, true));
        $untracked = sqlgen_install($this->root, false, false);
        $this->assertStringNotContainsString('schema_migrations', $untracked);
        $this->assertStringContainsString('CREATE TABLE users', $untracked);
    }

    public function testUpgradeContainsOnlyTheLaterMigrations(): void
    {
        $all = array_column(sqlgen_migrations($this->root), 'name');
        $sql = sqlgen_upgrade($this->root, 3);
        $this->assertNotNull($sql);
        foreach ($all as $i => $n) {
            if ($i + 1 <= 3) $this->assertStringNotContainsString("-- ===== {$n} =====", $sql, "{$n} ya está aplicada");
            else             $this->assertStringContainsString("-- ===== {$n} =====", $sql, "{$n} falta");
        }
        $this->assertStringNotContainsString('CREATE TABLE users', $sql, 'sin el esquema base');
        $this->assertStringContainsString('actualización desde la migración 003 (aplica 004-' . sprintf('%03d', count($all)) . ')', $sql);
        $this->assertStringContainsString("('001_rate_limits.sql')", $sql, 'el registro incluye también las ya aplicadas');
        $this->assertStringNotContainsString('schema_migrations', sqlgen_upgrade($this->root, 3, false));
    }

    public function testUpgradeEdgeCases(): void
    {
        $m = sqlgen_migrations($this->root);
        $last = end($m)['number'];
        $this->assertNull(sqlgen_upgrade($this->root, $last), 'al día: nada que hacer');
        $this->assertNotNull(sqlgen_upgrade($this->root, 0), 'desde cero: todas las migraciones, sin esquema');
        $this->assertStringNotContainsString('CREATE TABLE users', sqlgen_upgrade($this->root, 0));
        foreach ([-1, $last + 1, 999] as $bad) {
            try { sqlgen_upgrade($this->root, $bad); $this->fail("aceptó {$bad}"); } catch (InvalidArgumentException $e) { $this->assertStringContainsString('No existe la migración', $e->getMessage()); }
        }
    }

    public function testMigrationArgumentFormats(): void
    {
        foreach (['3', '003', '003_budgets_recurring.sql', '3_x', ' 3 '] as $arg) $this->assertSame(3, sqlgen_parse_number($arg), $arg);
        foreach (['', 'abc', 'x3', '-1', '3.5'] as $arg) {
            try { sqlgen_parse_number($arg); $this->fail("aceptó «{$arg}»"); } catch (InvalidArgumentException) { $this->addToAssertionCount(1); }
        }
    }

    public function testCommandLine(): void
    {
        $php = escapeshellarg(PHP_BINARY); $script = escapeshellarg($this->root . '/bin/make-sql.php');
        $run = function (string $args) use ($php, $script): array { exec("$php $script $args 2>&1", $out, $code); return [$code, implode("\n", $out)]; };

        [$code, $out] = $run('list');
        $this->assertSame(0, $code); $this->assertStringContainsString('001_rate_limits.sql', $out);
        [$code, $out] = $run('install');
        $this->assertSame(0, $code); $this->assertStringContainsString('CREATE TABLE users', $out);
        [$code, $out] = $run('upgrade 99');
        $this->assertSame(1, $code); $this->assertStringContainsString('No existe la migración 99', $out);
        [$code, $out] = $run('upgrade');
        $this->assertSame(2, $code); $this->assertStringContainsString('Falta la última migración', $out);
        [$code] = $run('nada'); $this->assertSame(2, $code);
        [$code] = $run('install --raro'); $this->assertSame(2, $code);
        [$code, $out] = $run('upgrade ' . count(sqlgen_migrations($this->root)));
        $this->assertSame(0, $code); $this->assertStringContainsString('Nada que actualizar', $out);

        $file = sys_get_temp_dir() . '/cflow_out_' . getmypid() . '.sql';
        try {
            [$code] = $run('install --out ' . escapeshellarg($file));
            $this->assertSame(0, $code);
            $this->assertSame(sqlgen_install($this->root), file_get_contents($file), 'el archivo es igual a lo que devuelve la función');
        } finally { @unlink($file); }
    }

    // ── Equivalencia contra una base de datos real ───────────────────────────────────────────────

    private function admin(): PDO
    {
        static $admin = null;
        $c = $GLOBALS['TEST_DB_CFG'];
        return $admin ??= new PDO("mysql:host={$c['host']};charset=utf8mb4", $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }

    private function scratchDb(string $suffix): PDO
    {
        $db = 'cflow_test_sqlgen_' . $suffix;
        try {
            $this->admin()->exec("DROP DATABASE IF EXISTS `{$db}`");
            $this->admin()->exec("CREATE DATABASE `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (PDOException) {
            $this->markTestSkipped('el usuario de pruebas no puede crear bases de datos (en CI es root)');
        }
        $this->scratch[] = $db;
        $c = $GLOBALS['TEST_DB_CFG'];
        return new PDO("mysql:host={$c['host']};dbname={$db};charset=utf8mb4", $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }

    /** Ejecuta un archivo .sql como lo hace el migrador (sin comentarios de línea, sentencia a sentencia). */
    private function execSql(PDO $pdo, string $sql): void
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $stmt) if (trim($stmt) !== '') $pdo->exec($stmt);
    }

    /** Base «de referencia»: esquema base + migraciones hasta $upTo con el migrador de la app. */
    private function viaMigrator(PDO $pdo, int $upTo): void
    {
        $this->execSql($pdo, sqlgen_schema($this->root));
        $dir = sys_get_temp_dir() . '/cflow_migs_' . getmypid() . '_' . $upTo;
        @mkdir($dir);
        foreach (sqlgen_migrations($this->root) as $m) if ($m['number'] <= $upTo) copy($m['path'], "$dir/{$m['name']}");
        try { run_migrations($pdo, $dir); } finally { exec('rm -rf ' . escapeshellarg($dir)); }
    }

    /** Estructura (tablas, columnas, índices, claves foráneas) y datos de referencia, comparable entre bases. */
    private function snapshot(PDO $pdo): array
    {
        $db = $pdo->query('SELECT DATABASE()')->fetchColumn();
        $q = fn(string $sql) => (function () use ($pdo, $sql, $db) { $st = $pdo->prepare($sql); $st->execute([$db]); return $st->fetchAll(PDO::FETCH_ASSOC); })();
        $snap = [
            'tables'  => $q("SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME"),
            'columns' => $q("SELECT TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION"),
            'indexes' => $q("SELECT TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX"),
            'fks'     => $q("SELECT k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k
                             JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.TABLE_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
                             WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.TABLE_NAME, k.COLUMN_NAME"),
        ];
        // datos base (monedas y categorías del sistema); created_at es la hora de la importación y cambia entre bases
        foreach (['currencies' => 'code', 'categories' => 'id'] as $t => $order) {
            $snap["data:$t"] = array_map(function (array $r) { unset($r['created_at']); return $r; }, $pdo->query("SELECT * FROM `{$t}` ORDER BY `{$order}`")->fetchAll());
        }
        return $snap;
    }

    private function trackedNames(PDO $pdo): array
    {
        $r = $pdo->query('SELECT filename FROM schema_migrations ORDER BY filename')->fetchAll(PDO::FETCH_COLUMN);
        return $r;
    }

    public function testInstallSqlBuildsTheSameDatabaseAsTheMigrator(): void
    {
        $fromSql = $this->scratchDb('install');
        $fromMigrator = $this->scratchDb('reference');
        $this->execSql($fromSql, sqlgen_install($this->root));
        $this->viaMigrator($fromMigrator, PHP_INT_MAX);

        $this->assertSame($this->snapshot($fromMigrator), $this->snapshot($fromSql), 'el SQL generado deja la misma estructura y datos que el migrador');
        $this->assertSame($this->trackedNames($fromMigrator), $this->trackedNames($fromSql), 'y las mismas migraciones registradas');
        $this->assertSame([], run_migrations($fromSql), 'después de importarlo, php bin/migrate.php no encuentra nada pendiente');
    }

    /** @return array<string,array{int}> */
    public static function upgradeStartingPoints(): array
    {
        return ['desde la 001' => [1], 'desde la 003' => [3], 'desde la penúltima' => [5]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('upgradeStartingPoints')]
    public function testUpgradeSqlBringsAnOlderDatabaseToTheSameStateAsAFreshOne(int $from): void
    {
        $old = $this->scratchDb('old');
        $fresh = $this->scratchDb('fresh');
        $this->viaMigrator($old, $from);                          // una base que ya tiene hasta la migración $from
        $this->viaMigrator($fresh, PHP_INT_MAX);
        $before = $this->snapshot($old);

        $sql = sqlgen_upgrade($this->root, $from);
        $this->assertNotNull($sql);
        $this->execSql($old, $sql);

        $this->assertNotSame($before, $this->snapshot($old), 'la actualización cambió algo');
        $this->assertSame($this->snapshot($fresh), $this->snapshot($old), 'tras actualizar queda igual que una instalación nueva');
        $this->assertSame($this->trackedNames($fresh), $this->trackedNames($old));
        $this->assertSame([], run_migrations($old), 'el migrador no tiene nada pendiente');
    }

    public function testUpgradeFromTheBaseSchemaWithoutTrackingTable(): void
    {
        $old = $this->scratchDb('base');
        $fresh = $this->scratchDb('fresh0');
        $this->execSql($old, sqlgen_schema($this->root));         // como las bases instaladas solo con schema.sql: sin schema_migrations
        $this->viaMigrator($fresh, PHP_INT_MAX);
        $this->execSql($old, sqlgen_upgrade($this->root, 0));
        $this->assertSame($this->snapshot($fresh), $this->snapshot($old));
        $this->assertSame($this->trackedNames($fresh), $this->trackedNames($old), 'crea y llena schema_migrations');
    }
}

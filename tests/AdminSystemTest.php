<?php
/** Panel, fase 6: estado, limpieza, copia de la base y envío de sus datos a una persona (lib/admin_system.php). */
class AdminSystemTest extends DbTestCase
{
    private const PASSWORD = 'Secreta123';
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    private array $admin;
    private array $sent = [];
    private string|false $key;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../lib/admin_system.php';
        $_SESSION = [];
        $this->key = getenv('APP_KEY');
        putenv('APP_KEY=' . str_repeat('k', 40));
        $id = $this->makeUser('jefe');
        $this->pdo->prepare("UPDATE users SET role = 'admin', password = ?, totp_secret = ? WHERE id = ?")
            ->execute([password_hash(self::PASSWORD, PASSWORD_DEFAULT), secret_encrypt(self::SECRET), $id]);
        $this->admin = admin_row($this->pdo, $id);
        admin_complete_login($this->pdo, $this->admin);
        $this->sent = [];
        $GLOBALS['CF_MAIL_TRANSPORT'] = function (string $to, string $subject, string $html, string $text, string $replyTo, ?array $attachment = null): bool {
            $this->sent[] = compact('to', 'attachment');
            return true;
        };
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        unset($GLOBALS['CF_MAIL_TRANSPORT']);
        putenv($this->key === false ? 'APP_KEY' : "APP_KEY={$this->key}");
    }

    private function value(string $sql): int
    {
        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    private function backup(): string
    {
        $dump = '';
        admin_backup($this->pdo, function (string $chunk) use (&$dump) { $dump .= $chunk; });
        return $dump;
    }

    private function movement(int $uid, string $description): void
    {
        $account = $this->makeAccount($uid, 'DOP', 1000);
        tx_create($this->pdo, $uid, tx_read_input($this->pdo, $uid, $this->input(['account_id' => $account, 'description' => $description])));
    }

    private function refusal(callable $do): string
    {
        try {
            $do();
            return '';
        } catch (ApiException $e) {
            return $e->getMessage();
        }
    }

    public function testEveryMigrationCanBeCheckedAndAllAreRunHere(): void
    {
        $files = array_map('basename', glob(dirname(__DIR__) . '/database/migrations/*.sql'));
        sort($files);
        $this->assertSame($files, array_keys(ADMIN_MIGRATIONS), 'cada migración nueva necesita su comprobación en ADMIN_MIGRATIONS');
        $this->assertSame(array_fill_keys($files, true), admin_migrations_status($this->pdo));
    }

    public function testSystemInfoCountsRows(): void
    {
        $info = admin_system_info($this->pdo);
        $rows = array_column($info['tables'], 'rows', 'name');
        $this->assertSame(1, $rows['users']);
        $this->assertSame(PHP_VERSION, $info['server']['PHP']);
    }

    public function testCleanupOnlyRemovesWhatExpired(): void
    {
        foreach (['viejo' => '-1 HOUR', 'vigente' => '1 HOUR'] as $name => $offset) {
            $this->pdo->prepare("INSERT INTO pending_signups (token_hash, name, username, email, password, expires_at)
                                 VALUES (?, 'N', ?, 'p@t.test', 'x', ?)")->execute([hash('sha256', $name), $name, date('Y-m-d H:i:s', strtotime($offset))]);
        }
        $this->pdo->exec("INSERT INTO rate_limits (bucket, created_at) VALUES ('login:ip:1', NOW() - INTERVAL 2 DAY), ('login:ip:1', NOW())");
        $this->assertSame(1, admin_cleanup_counts($this->pdo)['pending_signups'][1]);
        admin_handle($this->pdo, 'cleanup_run', []);
        $this->assertSame([1, 1], [$this->value('SELECT COUNT(*) FROM pending_signups'), $this->value('SELECT COUNT(*) FROM rate_limits')]);
    }

    public function testTheBackupRestoresIntoAnEmptyDatabase(): void
    {
        $uid = $this->makeUser('copia');
        $this->movement($uid, "O'Brien; «comillas» \\ barra\nsegunda línea;\n--no es un comentario");
        $this->pdo->exec("INSERT INTO rate_limits (bucket) VALUES ('login:ip:10.0.0.1')");
        $dump = $this->backup();
        $this->assertStringEndsWith(ADMIN_BACKUP_END . "\n", $dump);
        foreach (ADMIN_BACKUP_NO_DATA as $table) $this->assertStringNotContainsString("INSERT INTO `$table`", $dump);

        $source = $this->pdo->query('SELECT DATABASE()')->fetchColumn();
        $copy   = 'test_' . $source . '_restore';         // el usuario local solo puede crear bases «test_…»
        $mode   = $this->pdo->query('SELECT @@session.sql_mode')->fetchColumn();
        try {
            $this->pdo->exec("DROP DATABASE IF EXISTS `$copy`");
            $this->pdo->exec("CREATE DATABASE `$copy`");
        } catch (PDOException $e) {
            $this->markTestSkipped('sin permiso para crear bases de datos');
        }
        try {
            $this->pdo->exec("USE `$copy`");
            foreach (preg_split('/;\n/', preg_replace('/\A(--[^\n]*\n)+/', '', $dump)) as $sql) {
                if (trim($sql) !== '' && trim($sql) !== ADMIN_BACKUP_END) $this->pdo->exec($sql);
            }
            $restored = admin_tables($this->pdo);
            $this->pdo->exec("USE `$source`");
            $this->assertEqualsCanonicalizing(admin_tables($this->pdo), $restored);
            foreach (array_diff($restored, ADMIN_BACKUP_NO_DATA) as $table) {
                $sums = $this->pdo->query("CHECKSUM TABLE `$source`.`$table`, `$copy`.`$table`")->fetchAll(PDO::FETCH_ASSOC);
                $this->assertSame($sums[0]['Checksum'], $sums[1]['Checksum'], "la tabla $table no quedó igual");
            }
        } finally {
            $this->pdo->exec("USE `$source`");
            $this->pdo->exec("DROP DATABASE IF EXISTS `$copy`");
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            $this->pdo->exec('SET SQL_MODE = ' . $this->pdo->quote($mode));
        }
    }

    public function testTheBackupAsksForThePasswordAndAFreshCode(): void
    {
        unset($_SESSION['admin']['sudo']);
        $code = totp_code(self::SECRET, intdiv(time(), 30));
        $this->assertNotSame('', $this->refusal(fn() => admin_handle($this->pdo, 'backup_prepare', ['code' => $code])));
        $this->assertNotSame('', $this->refusal(fn() => admin_handle($this->pdo, 'backup_prepare', ['code' => '000000x', 'password' => self::PASSWORD])));
        $data = admin_handle($this->pdo, 'backup_prepare', ['code' => $code, 'password' => self::PASSWORD]);
        $this->assertStringStartsWith('/ajax/admin_download.php?t=', $data['download']);
        $this->assertNotSame('', $this->refusal(fn() => admin_handle($this->pdo, 'backup_prepare', ['code' => $code])), 'el código no se repite');
    }

    public function testTheDownloadPermissionWorksOnceAndExpires(): void
    {
        $token = admin_download_grant();
        $this->assertFalse(admin_download_claim('otro'));
        $this->assertFalse(admin_download_claim($token), 'un intento fallido lo anula');
        $token = admin_download_grant();
        $this->assertTrue(admin_download_claim($token));
        $this->assertFalse(admin_download_claim($token));
        $token = admin_download_grant();
        $_SESSION['admin']['download']['until'] = time() - 1;
        $this->assertFalse(admin_download_claim($token));
    }

    public function testAPersonReceivesOnlyTheirOwnDataAndNoSecrets(): void
    {
        $uid = $this->makeUser('pide');
        $this->pdo->exec("UPDATE users SET email_verified_at = NOW() WHERE id = $uid");
        $this->movement($uid, 'Lo mío');
        $this->movement($this->makeUser('otra'), 'Lo ajeno');

        admin_handle($this->pdo, 'export_send', ['id' => (string) $uid, 'password' => self::PASSWORD]);
        $this->assertStringStartsWith('pide', $this->sent[0]['to']);
        $json = $this->sent[0]['attachment']['data'];
        $data = json_decode($json, true);
        $this->assertSame(['Lo mío'], array_column($data['transacciones'], 'description'));
        $this->assertStringNotContainsString('Lo ajeno', $json);
        foreach (['password', 'totp_secret', 'totp_recovery', 'session_version'] as $secret) $this->assertArrayNotHasKey($secret, $data['cuenta'][0]);
        $this->assertSame($uid, $this->value("SELECT target_user_id FROM admin_audit WHERE action = 'datos_enviados'"));
    }

    public function testDataNeverGoesToAnUnconfirmedOrTestAddress(): void
    {
        $unconfirmed = $this->makeUser('sinconfirmar');
        $demo = $this->makeUser('demo');
        $this->pdo->exec("UPDATE users SET is_test = 1, email_verified_at = NOW() WHERE id = $demo");
        foreach ([$unconfirmed, $demo, $this->admin['id']] as $id) {
            $this->assertNotSame('', $this->refusal(fn() => admin_handle($this->pdo, 'export_send', ['id' => (string) $id, 'password' => self::PASSWORD])));
        }
        $this->assertSame([], $this->sent);
    }

    public function testEveryTableWithPersonalDataIsEitherDeliveredOrLeftOutOnPurpose(): void
    {
        $this->assertEqualsCanonicalizing(user_deletion_tables(), array_merge(array_keys(ADMIN_EXPORT_NAMES), ADMIN_EXPORT_HIDDEN));
    }

    public function testOnlyAnAdministratorReachesTheseActions(): void
    {
        $_SESSION = [];
        foreach (['cleanup_run', 'backup_prepare', 'export_send'] as $action) {
            try {
                admin_handle($this->pdo, $action, ['id' => '1', 'code' => '123456']);
                $this->fail("$action respondió sin sesión de administrador");
            } catch (ApiException $e) {
                $this->assertSame(404, $e->getCode(), $action);
            }
        }
    }
}

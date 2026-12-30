<?php
/** «Mantener sesión iniciada» (lib/remember.php): la cookie reabre la sesión y deja de valer cuando debe. */
class RememberTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        $_COOKIE = [];
    }

    /** Crea una persona, la recuerda en «este navegador» y deja la sesión vacía, como al volver otro día. */
    private function remembered(): array
    {
        $uid = $this->makeUser('rem');
        $csrf = remember_issue($this->pdo, $uid);
        $_SESSION = [];
        return [$uid, $_COOKIE[REMEMBER_COOKIE], $csrf];
    }

    private function tokens(int $uid): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM remember_tokens WHERE user_id = $uid")->fetchColumn();
    }

    public function testRestoresTheSessionAndOnlyStoresAHash(): void
    {
        [$uid, $cookie, $csrf] = $this->remembered();
        [$selector, $validator] = explode(':', $cookie);
        $row = $this->pdo->query("SELECT * FROM remember_tokens WHERE selector = '$selector'")->fetch();
        $this->assertNotSame($validator, $row['token_hash']);
        $this->assertSame(hash('sha256', $validator), $row['token_hash']);

        $this->assertTrue(remember_restore($this->pdo));
        $this->assertSame($uid, $_SESSION['user_id']);
        $this->assertSame($csrf, $_SESSION['csrf_token'], 'las pestañas abiertas siguen con un token CSRF válido');
        $this->assertSame($cookie, $_COOKIE[REMEMBER_COOKIE]);
    }

    public function testUsingItRenewsThe90Days(): void
    {
        [$uid] = $this->remembered();
        $this->pdo->exec('UPDATE remember_tokens SET expires_at = NOW() + INTERVAL 1 DAY');
        $this->assertTrue(remember_restore($this->pdo));
        $days = (int) $this->pdo->query("SELECT TIMESTAMPDIFF(DAY, NOW(), expires_at) FROM remember_tokens WHERE user_id = $uid")->fetchColumn();
        $this->assertGreaterThanOrEqual(REMEMBER_DAYS - 1, $days);
    }

    /** En el hosting las dos tablas tienen intercalaciones distintas y comparar sus textos en SQL daba el error 1267. */
    public function testWorksWhenTheTablesHaveDifferentCollations(): void
    {
        remember_ensure_table($this->pdo);
        $this->pdo->exec('ALTER TABLE remember_tokens CONVERT TO CHARACTER SET latin1 COLLATE latin1_swedish_ci');
        try {
            [$uid, $cookie] = $this->remembered();
            $this->assertTrue(remember_restore($this->pdo));
            $this->assertSame($uid, $_SESSION['user_id']);
            remember_password_changed($this->pdo, $uid);
            $_SESSION = [];
            $this->assertTrue(remember_restore($this->pdo));
        } finally {
            $this->pdo->exec('DROP TABLE remember_tokens');
            remember_ensure_table($this->pdo);
        }
    }

    /** @return array<string,array{string}> */
    public static function invalidations(): array
    {
        return [
            'validador cambiado'  => ['UPDATE remember_tokens SET token_hash = REPEAT("0", 64)'],
            'caducada'            => ['UPDATE remember_tokens SET expires_at = NOW() - INTERVAL 1 MINUTE'],
            'contraseña cambiada' => ['UPDATE users SET password = "otra"'],
            'cerrada'             => ['DELETE FROM remember_tokens'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidations')]
    public function testACookieThatIsNoLongerValidDoesNotLogInAndIsRemoved(string $sql): void
    {
        $this->remembered();
        $this->pdo->exec($sql);
        $this->assertFalse(remember_restore($this->pdo));
        $this->assertArrayNotHasKey('user_id', $_SESSION);
        $this->assertArrayNotHasKey(REMEMBER_COOKIE, $_COOKIE);
    }

    public function testGarbageCookieIsIgnored(): void
    {
        foreach (['x', "' OR 1=1 --", str_repeat('a', 32) . ':zz', ['a']] as $bad) {
            $_COOKIE[REMEMBER_COOKIE] = $bad;
            $this->assertFalse(remember_restore($this->pdo));
            $this->assertArrayNotHasKey('user_id', $_SESSION);
        }
    }

    public function testForgettingRemovesOnlyThisDevice(): void
    {
        [$uid, $phone] = $this->remembered();
        remember_issue($this->pdo, $uid);                       // otro dispositivo
        $_COOKIE[REMEMBER_COOKIE] = $phone;
        remember_forget($this->pdo);
        $this->assertSame(1, $this->tokens($uid));
        $this->assertArrayNotHasKey(REMEMBER_COOKIE, $_COOKIE);
    }

    public function testPasswordChangeKeepsThisDeviceAndDropsTheOthers(): void
    {
        [$uid] = $this->remembered();
        remember_issue($this->pdo, $uid);                       // «este»: la cookie actual es la del segundo
        $this->pdo->exec("UPDATE users SET password = 'nueva' WHERE id = $uid");
        remember_password_changed($this->pdo, $uid);
        $this->assertSame(1, $this->tokens($uid));
        $this->assertTrue(remember_restore($this->pdo));
    }

    public function testTheTableIsCreatedOnDemandLikeTheMigration(): void
    {
        $columns = fn() => $this->pdo->query('SHOW COLUMNS FROM remember_tokens')->fetchAll();
        $fromMigration = $columns();
        $this->pdo->exec('DROP TABLE remember_tokens');          // como en el hosting, donde nadie aplica la migración
        [$uid] = $this->remembered();
        $this->assertSame($fromMigration, $columns());
        $this->assertSame(1, $this->tokens($uid));
    }

    /** El config/database.php del hosting es propio: la reapertura no puede depender del orden en que carga las cosas. */
    public function testTheSessionIsRestoredWhereTheConnectionSurelyExists(): void
    {
        $src = fn(string $f) => (string) file_get_contents(dirname(__DIR__) . '/' . $f);
        $this->assertStringContainsString('remember_restore($pdo)', $src('lib/security.php'));
        $this->assertStringNotContainsString('remember_restore(', $src('lib/session.php'));
        $index = $src('index.php');
        $this->assertLessThan(strpos($index, 'isLoggedIn()'), strpos($index, "'/lib/security.php'"), 'index.php debe reabrir la sesión antes de mirar si la hay');
    }

    public function testDeletingTheAccountForgetsItsDevices(): void
    {
        [$uid] = $this->remembered();
        $this->assertTrue(user_purge($this->pdo, $uid));
        $this->assertSame(0, $this->tokens($uid));
    }
}

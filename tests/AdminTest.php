<?php
/** Panel de administración (lib/totp.php, lib/admin.php): código de 6 dígitos, sesión y quién puede entrar. */
class AdminTest extends DbTestCase
{
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';   // «12345678901234567890», la clave del RFC 6238

    private string|false $key;

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->key = getenv('APP_KEY');
        putenv('APP_KEY=' . str_repeat('k', 40));
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        putenv($this->key === false ? 'APP_KEY' : "APP_KEY={$this->key}");
    }

    private function makeAdmin(): array
    {
        $id = $this->makeUser('admin');
        $this->pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$id]);
        return admin_row($this->pdo, $id);
    }

    public function testCodesMatchTheOfficialExamples(): void
    {
        $this->assertSame(self::SECRET, totp_base32('12345678901234567890'));
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924',
                  2000000000 => '279037', 20000000000 => '353130'] as $time => $code) {
            $this->assertSame($code, totp_code(self::SECRET, intdiv($time, 30)), "segundo $time");
        }
    }

    public function testACodeHasOneStepOfSlackAndCannotBeReused(): void
    {
        $code = totp_code(self::SECRET, 1000);
        $this->assertSame(1000, totp_match(self::SECRET, $code, 1000 * 30));
        $this->assertSame(1000, totp_match(self::SECRET, $code, 1001 * 30));      // reloj algo adelantado
        $this->assertNull(totp_match(self::SECRET, $code, 1002 * 30));
        $this->assertNull(totp_match(self::SECRET, $code, 1000 * 30, 1000));      // ya usado
        $this->assertNull(totp_match(self::SECRET, 'abc', 1000 * 30));
    }

    public function testEnablingStoresTheSecretEncryptedAndRecoveryCodesWorkOnce(): void
    {
        $admin = $this->makeAdmin();
        $now = 3000;
        $this->assertNull(admin_totp_enable($this->pdo, (int) $admin['id'], self::SECRET, '000000', $now));

        $codes = admin_totp_enable($this->pdo, (int) $admin['id'], self::SECRET, totp_code(self::SECRET, intdiv($now, 30)), $now);
        $this->assertCount(ADMIN_RECOVERY, $codes);
        $row = admin_row($this->pdo, (int) $admin['id']);
        $this->assertStringNotContainsString(self::SECRET, $row['totp_secret']);
        $this->assertSame(self::SECRET, secret_decrypt($row['totp_secret']));
        $this->assertStringNotContainsString($codes[0], $row['totp_recovery']);

        // el código con el que se activó no vale para entrar otra vez
        $this->assertNotNull(admin_totp_check($this->pdo, $row, totp_code(self::SECRET, intdiv($now, 30)), $now));
        $this->assertNull(admin_totp_check($this->pdo, $row, totp_code(self::SECRET, intdiv($now, 30) + 1), $now + 30));

        $typed = strtolower(str_replace('-', ' ', $codes[0]));
        $this->assertNull(admin_totp_check($this->pdo, admin_row($this->pdo, (int) $admin['id']), $typed));
        $this->assertNotNull(admin_totp_check($this->pdo, admin_row($this->pdo, (int) $admin['id']), $codes[0]));
    }

    public function testTooManyWrongCodesBlockEvenTheRightOne(): void
    {
        $admin = $this->makeAdmin();
        admin_totp_enable($this->pdo, (int) $admin['id'], self::SECRET, totp_code(self::SECRET, 100), 3000);
        $row = admin_row($this->pdo, (int) $admin['id']);
        for ($i = 0; $i < 5; $i++) admin_totp_check($this->pdo, $row, 'mal', 3000);
        $this->assertStringContainsString('Demasiados intentos', (string) admin_totp_check($this->pdo, $row, totp_code(self::SECRET, 101), 3030));

        // pasado el cuarto de hora vuelve a dejar, pero 20 fallos en el día bloquean hasta el día siguiente
        $this->pdo->exec('UPDATE rate_limits SET created_at = NOW() - INTERVAL 1 HOUR');
        $this->assertStringNotContainsString('Demasiados', (string) admin_totp_check($this->pdo, $row, 'mal', 3000));
        for ($i = 0; $i < 14; $i++) $this->pdo->prepare("INSERT INTO rate_limits (bucket, created_at) VALUES (?, NOW() - INTERVAL 2 HOUR)")->execute(['totp:user:' . $row['id']]);
        $this->assertStringContainsString('Demasiados intentos', (string) admin_totp_check($this->pdo, $row, totp_code(self::SECRET, 101), 3030));
    }

    public function testTheAdminSessionIsSeparateAndExpires(): void
    {
        $admin = $this->makeAdmin();
        admin_start_login($admin);
        $this->assertArrayNotHasKey('user_id', $_SESSION);
        $this->assertNotNull(admin_pending($this->pdo));
        $this->assertNull(admin_current($this->pdo), 'sin el código todavía no hay sesión de administrador');
        $this->assertNull(admin_pending($this->pdo, time() + ADMIN_PENDING + 1));

        admin_complete_login($this->pdo, $admin);
        $this->assertArrayNotHasKey('user_id', $_SESSION);
        $this->assertNotNull(admin_current($this->pdo));
        $this->assertNull(admin_current($this->pdo, time() + ADMIN_IDLE + 1), 'inactividad');

        admin_complete_login($this->pdo, $admin);
        $_SESSION['admin']['since'] -= ADMIN_LIFETIME;
        $this->assertNull(admin_current($this->pdo), 'duración máxima, aunque se esté usando');
    }

    /** Cada motivo para dejar de ser administrador cierra la sesión abierta. */
    public function testTheAdminSessionEndsWhenTheAccountChanges(): void
    {
        foreach (["role = 'user'", "status = 'suspended'", 'session_version = session_version + 1', 'password_changed_at = NOW()'] as $change) {
            $admin = $this->makeAdmin();
            admin_complete_login($this->pdo, $admin);
            $this->pdo->exec("UPDATE users SET $change WHERE id = " . (int) $admin['id']);
            $this->assertNull(admin_current($this->pdo), $change);
        }
    }

    public function testAnOrdinaryUserIsNeverAnAdmin(): void
    {
        $uid = $this->makeUser('normal');
        $_SESSION = ['user_id' => $uid];
        $this->assertNull(admin_current($this->pdo));
        $this->assertNull(admin_row($this->pdo, $uid));
        $_SESSION = ['admin' => ['id' => $uid, 'since' => time(), 'seen' => time(), 'pw' => null, 'sv' => 0]];   // sesión manipulada
        $this->assertNull(admin_current($this->pdo), 'el rol se lee de la base');
    }

    /** Ninguna acción del panel responde a quien no es administrador, con la sesión que sea. */
    public function testNoPanelActionAnswersToAnyoneElse(): void
    {
        $uid  = $this->makeUser('normal');
        $fake = ['id' => $uid, 'since' => time(), 'seen' => time(), 'at' => time(), 'pw' => null, 'sv' => 0];
        $sessions = ['sin sesión' => [], 'usuario' => ['user_id' => $uid], 'sesión inventada' => ['admin' => $fake, 'admin_pending' => $fake]];
        foreach ([...array_keys(ADMIN_ACTIONS), 'no-existe'] as $action) {
            foreach ($sessions as $who => $session) {
                $_SESSION = $session;
                try {
                    admin_handle($this->pdo, $action, ['code' => '000000']);
                    $this->fail("$action respondió a: $who");
                } catch (ApiException $e) {
                    $this->assertSame(404, $e->getCode(), "$action / $who");
                }
            }
        }
    }

    public function testFirstTimeSetupAndNextLogin(): void
    {
        $admin = $this->makeAdmin();
        admin_start_login($admin);
        $_SESSION['admin_enroll'] = self::SECRET;
        $out = admin_handle($this->pdo, 'enroll', ['code' => totp_code(self::SECRET, intdiv(time(), 30))]);
        $this->assertCount(ADMIN_RECOVERY, $out['recovery']);
        $this->assertNotNull(admin_current($this->pdo));
        $this->assertArrayNotHasKey('admin_enroll', $_SESSION);

        $row = admin_row($this->pdo, (int) $admin['id']);
        admin_start_login($row);
        admin_handle($this->pdo, 'verify', ['code' => $out['recovery'][3]]);
        $this->assertNotNull(admin_current($this->pdo));
        $this->assertSame(['entrada', 'recuperacion_usada', 'entrada', 'codigo_activado'],
            array_column(admin_recent_actions($this->pdo), 'action'));
    }

    public function testSuspendedAndAdminAccountsLoseTheirUserSession(): void
    {
        foreach (["status = 'suspended'", "role = 'admin'", 'session_version = 5'] as $change) {
            $uid = $this->makeUser('s');
            $_SESSION = ['user_id' => $uid, 'pw_changed_at' => null, 'session_version' => 0];
            session_enforce_password_version($this->pdo);
            $this->assertSame($uid, $_SESSION['user_id'] ?? null, 'cuenta normal: la sesión sigue');
            $this->pdo->exec("UPDATE users SET $change WHERE id = $uid");
            session_enforce_password_version($this->pdo);
            $this->assertArrayNotHasKey('user_id', $_SESSION, $change);
        }
    }
}

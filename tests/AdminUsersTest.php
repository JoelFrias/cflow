<?php
/** Resumen y usuarios del panel (lib/admin_users.php). */
class AdminUsersTest extends DbTestCase
{
    private const PASSWORD = 'Secreta123';
    private array $admin;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../lib/admin_users.php';
        $_SESSION = [];
        $id = $this->makeUser('admin');
        $this->pdo->prepare("UPDATE users SET role = 'admin', password = ? WHERE id = ?")->execute([password_hash(self::PASSWORD, PASSWORD_DEFAULT), $id]);
        $this->admin = admin_row($this->pdo, $id);
        admin_complete_login($this->pdo, $this->admin);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        unset($GLOBALS['CF_MAIL_TRANSPORT']);
    }

    private function person(string $name, array $set = []): int
    {
        $id = $this->makeUser($name);
        foreach ($set as $column => $sql) $this->pdo->exec("UPDATE users SET $column = $sql WHERE id = $id");
        return $id;
    }

    private function act(string $action, int $id, array $more = []): array
    {
        return admin_handle($this->pdo, $action, $more + ['id' => (string) $id, 'password' => self::PASSWORD]);
    }

    private function field(int $id, string $column): mixed
    {
        return $this->pdo->query("SELECT $column FROM users WHERE id = $id")->fetchColumn();
    }

    public function testSummaryCountsOnlyRealPeople(): void
    {
        $a = $this->person('a', ['last_seen_at' => 'NOW()', 'email_verified_at' => 'NOW()']);
        $this->person('b', ['created_at' => 'NOW() - INTERVAL 20 DAY', 'last_seen_at' => 'NOW() - INTERVAL 10 DAY', 'status' => "'suspended'"]);
        $test = $this->person('t', ['is_test' => '1', 'last_seen_at' => 'NOW()']);
        foreach ([$a, $test] as $uid) {
            $account = $this->makeAccount($uid, 'DOP', 1000);
            $this->create($uid, ['account_id' => $account]);
        }
        $s = admin_summary($this->pdo);
        $this->assertSame([2, 1, 2, 1, 2, 1, 1], [$s['total'], $s['new7'], $s['new30'], $s['active7'], $s['active30'], $s['suspended'], $s['unconfirmed']]);
        $this->assertCount(30, $s['days']);
        $this->assertSame(1, end($s['days']), 'el movimiento de la cuenta de prueba no cuenta');
        $this->assertSame(1, array_sum($s['days']));
    }

    public function testListSearchesFiltersAndPaginates(): void
    {
        for ($i = 0; $i < ADMIN_PAGE_SIZE + 3; $i++) $this->person('gente');
        $this->person('raro_100%');
        $this->person('prueba', ['is_test' => '1']);
        $all = admin_users($this->pdo, '', 'todos', 1);
        $this->assertSame([ADMIN_PAGE_SIZE + 4, 2, ADMIN_PAGE_SIZE], [$all['total'], $all['pages'], count($all['users'])]);
        $this->assertCount(4, admin_users($this->pdo, '', 'todos', 99)['users'], 'una página que no existe muestra la última');
        $this->assertSame(1, admin_users($this->pdo, '100%', 'todos', 1)['total'], 'los comodines se buscan como texto');
        $this->assertSame(0, admin_users($this->pdo, '%%%', 'todos', 1)['total']);
        $this->assertSame(1, admin_users($this->pdo, '', 'prueba', 1)['total']);
        $this->assertSame($all['total'], admin_users($this->pdo, '', 'no-existe', 1)['total']);
    }

    public function testDetailShowsAmountsOfThingsNeverTheirContent(): void
    {
        $uid = $this->person('a');
        $account = $this->makeAccount($uid, 'DOP', 98765);
        $this->create($uid, ['account_id' => $account, 'amount' => '4321', 'description' => 'algo privado']);
        $detail = admin_user_detail($this->pdo, $uid);
        $this->assertSame([1, 0, 1], [$detail['counts']['Cuentas'], $detail['counts']['Tarjetas'], $detail['counts']['Movimientos']]);
        $seen = json_encode([$detail, admin_users($this->pdo, '', 'todos', 1)]);
        foreach (['98765', '4321', 'algo privado', 'acc-DOP'] as $private) $this->assertStringNotContainsString($private, $seen);
    }

    public function testNoUserActionCanTouchAnAdministrator(): void
    {
        foreach (array_filter(array_keys(ADMIN_ACTIONS), fn($a) => str_starts_with($a, 'user_')) as $action) {
            try {
                $this->act($action, (int) $this->admin['id'], ['confirm' => $this->admin['username']]);
                $this->fail("$action aceptó al administrador");
            } catch (ApiException $e) {
                $this->assertSame('Esa cuenta no existe.', $e->getMessage(), $action);
            }
        }
        $this->assertNotNull(admin_row($this->pdo, (int) $this->admin['id']));
    }

    public function testSuspendReactivateAndCloseSessions(): void
    {
        $uid = $this->person('a');
        $this->pdo->prepare("INSERT INTO remember_tokens (selector, user_id, token_hash, password_fp, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL 1 DAY)")
            ->execute([bin2hex(random_bytes(16)), $uid, str_repeat('0', 64), str_repeat('0', 64)]);

        $this->act('user_suspend', $uid);
        $this->assertSame('suspended', $this->field($uid, 'status'));
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM remember_tokens WHERE user_id = $uid")->fetchColumn());
        $this->act('user_activate', $uid);
        $this->assertSame('active', $this->field($uid, 'status'));

        $version = (int) $this->field($uid, 'session_version');
        $this->act('user_sessions', $uid);
        $this->assertSame($version + 1, (int) $this->field($uid, 'session_version'));
        // incluso una sesión abierta antes de la migración, que no guarda versión
        $_SESSION = ['user_id' => $uid, 'pw_changed_at' => null];
        session_enforce_password_version($this->pdo);
        $this->assertArrayNotHasKey('user_id', $_SESSION);
    }

    public function testMailsAndEmailConfirmation(): void
    {
        $sent = [];
        $GLOBALS['CF_MAIL_TRANSPORT'] = function (string $to) use (&$sent) { $sent[] = $to; return true; };
        $uid = $this->person('a');
        $email = $this->field($uid, 'email');
        $this->act('user_reset', $uid);
        $this->act('user_resend', $uid);
        $this->assertSame([$email, $email], $sent);

        $this->act('user_verify', $uid);
        $this->assertNotNull($this->field($uid, 'email_verified_at'));

        foreach ([['user_resend', $uid], ['user_reset', $this->person('t', ['is_test' => '1'])]] as [$action, $who]) {
            try {
                $this->act($action, $who);
                $this->fail($action);
            } catch (ApiException $e) {
                $this->assertCount(2, $sent);
            }
        }
    }

    public function testDeletingNeedsTheExactUsernameAndLeavesNoPersonalData(): void
    {
        $uid = $this->person('borrame');
        $other = $this->person('otro');
        $username = $this->field($uid, 'username');
        $this->act('user_suspend', $uid);                       // deja una entrada que apunta a la cuenta
        foreach (['', 'otro', strtoupper($username)] as $wrong) {
            try {
                $this->act('user_delete', $uid, ['confirm' => $wrong]);
                $this->fail("borró escribiendo «{$wrong}»");
            } catch (ApiException $e) {
                $this->assertNotFalse($this->field($uid, 'id'));
            }
        }
        $this->assertSame(['redirect' => '/admin?s=usuarios'], $this->act('user_delete', $uid, ['confirm' => $username]));
        $this->assertFalse($this->field($uid, 'id'));
        $this->assertNotFalse($this->field($other, 'id'));
        $log = $this->pdo->query('SELECT * FROM admin_audit')->fetchAll(PDO::FETCH_ASSOC);
        $this->assertStringNotContainsString($username, json_encode($log));
        $this->assertSame([], array_filter($log, fn($l) => $l['target_user_id'] == $uid));
        // lo que se hizo sigue constando, sin decir con quién
        $this->assertContains('usuario_suspendido', array_column($log, 'action'));
        $this->assertContains('usuario_borrado', array_column($log, 'action'));
    }

    public function testEveryLoggedActionHasALabel(): void
    {
        foreach (['lib/admin.php', 'lib/admin_users.php', 'lib/demo_data.php', 'lib/admin_ops.php', 'lib/admin_product.php', 'lib/admin_system.php'] as $file) {
            preg_match_all('/(?:admin_log\(\$pdo, [^,]+, |\$log\()\'([a-z_]+)\'/', file_get_contents(dirname(__DIR__) . "/$file"), $m);
            foreach ($m[1] as $action) $this->assertArrayHasKey($action, ADMIN_LOG_LABELS, "$file: $action");
        }
    }
}

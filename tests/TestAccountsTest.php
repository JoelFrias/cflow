<?php
/** Cuentas de prueba del panel (lib/demo_data.php) y «Entrar como» (lib/admin.php). */
class TestAccountsTest extends DbTestCase
{
    private const PASSWORD = 'Secreta123';

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        require_once __DIR__ . '/../lib/demo_data.php';
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        unset($GLOBALS['CF_MAIL_TRANSPORT']);
    }

    private function loginAdmin(): array
    {
        $id = $this->makeUser('admin');
        $this->pdo->prepare("UPDATE users SET role = 'admin', password = ? WHERE id = ?")->execute([password_hash(self::PASSWORD, PASSWORD_DEFAULT), $id]);
        $admin = admin_row($this->pdo, $id);
        admin_complete_login($this->pdo, $admin);
        return $admin;
    }

    private function newTest(string $profile = 'vacia', string $name = 'demo'): int
    {
        return test_account_create($this->pdo, $name, '', $profile)['id'];
    }

    private function rowCountOf(string $table, int $uid): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM $table WHERE user_id = $uid")->fetchColumn();
    }

    /** El saldo de cada cuenta y la deuda de cada tarjeta salen de sus movimientos. */
    private function assertBalancesAddUp(int $uid): void
    {
        $tx = $this->pdo->query("SELECT * FROM transactions WHERE user_id = $uid")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($this->pdo->query("SELECT * FROM accounts WHERE user_id = $uid")->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $plain = 0.0; $debt = ['DOP' => 0.0, 'USD' => 0.0];
            foreach ($tx as $t) {
                if ($t['account_id'] == $a['id']) {
                    if ($a['type'] === 'credit_card') $debt[$t['card_currency']] += ($t['type'] === 'expense' ? 1 : -1) * $t['amount'];
                    else $plain += ($t['type'] === 'income' ? 1 : -1) * $t['amount'];
                }
                if ($t['transfer_to_account'] == $a['id']) {
                    if ($a['type'] === 'credit_card') { $debt['DOP'] -= $t['payment_dop_amount']; $debt['USD'] -= $t['payment_usd_amount']; }
                    else $plain += $t['dest_amount'] ?? $t['amount'];
                }
            }
            if ($a['type'] === 'credit_card') {
                $this->assertEqualsWithDelta($debt['DOP'], (float) $a['balance_dop'], 0.01, $a['name']);
                $this->assertEqualsWithDelta($debt['USD'], (float) $a['balance_usd'], 0.01, $a['name']);
            } else {
                $this->assertEqualsWithDelta($plain, (float) $a['balance'], 0.01, $a['name']);
                $this->assertGreaterThanOrEqual(0, (float) $a['balance'], $a['name']);
            }
        }
    }

    public function testChangingATestPasswordClosesItsSessions(): void
    {
        $this->loginAdmin();
        $id = $this->newTest();
        $before = test_account_row($this->pdo, $id);
        admin_handle($this->pdo, 'test_password', ['id' => (string) $id, 'new_password' => 'OtraClave456']);
        $after = test_account_row($this->pdo, $id);
        $this->assertTrue(password_verify('OtraClave456', $after['password']));
        $this->assertSame($before['session_version'] + 1, (int) $after['session_version']);

        $generated = test_account_password($this->pdo, $id, '');
        $this->assertTrue(password_verify($generated, test_account_row($this->pdo, $id)['password']));

        $this->expectException(ApiException::class);                   // nunca la de una persona real
        test_account_password($this->pdo, $this->makeUser('real'), 'OtraClave456');
    }

    public function testEachProfileCreatesWhatItSays(): void
    {
        $empty = $this->newTest('vacia', 'vacia');
        $this->assertSame([0, 0], [$this->rowCountOf('accounts', $empty), $this->rowCountOf('transactions', $empty)]);

        $basic = $this->newTest('basica', 'basica');
        $this->assertSame(3, $this->rowCountOf('accounts', $basic));
        $this->assertBalancesAddUp($basic);

        $full = $this->newTest('completa', 'completa');
        foreach (['accounts', 'transactions', 'debts', 'savings_goals', 'savings_contributions', 'recurring_transactions', 'budgets', 'reminders'] as $table) {
            $this->assertGreaterThan(0, $this->rowCountOf($table, $full), $table);
        }
        $this->assertGreaterThan(50, $this->rowCountOf('transactions', $full));
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM transactions WHERE user_id = $full AND kind = 'opening_balance' AND date = CURDATE()")->fetchColumn());
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM transactions WHERE user_id = $full AND date > CURDATE()")->fetchColumn());
        $this->assertBalancesAddUp($full);

        $row = test_account_row($this->pdo, $full);
        $this->assertSame('completa@prueba.invalid', $row['email']);
        $this->assertNotNull($row['email_verified_at']);
    }

    public function testVolumeGrowsInBatchesUpToTheLimit(): void
    {
        $id = $this->newTest('volumen');
        $first = demo_volume_batch($this->pdo, $id);
        $this->assertSame($first + DEMO_BATCH, demo_volume_batch($this->pdo, $id));
        $this->assertBalancesAddUp($id);
    }

    public function testResetLeavesOnlyTheNewProfile(): void
    {
        $other = $this->newTest('basica', 'otra');
        $id = $this->newTest('completa');
        test_account_reset($this->pdo, $id, 'basica');
        $this->assertSame([3, 0, 0], [$this->rowCountOf('accounts', $id), $this->rowCountOf('debts', $id), $this->rowCountOf('reminders', $id)]);
        $this->assertSame('Prueba Básica', test_account_row($this->pdo, $id)['name']);
        $this->assertSame(3, $this->rowCountOf('accounts', $other));
    }

    public function testNoTestActionCanTouchARealOrAdminAccount(): void
    {
        $admin = $this->loginAdmin();
        $real  = $this->makeUser('persona');
        $this->makeAccount($real, 'DOP', 500);
        foreach ([$real, (int) $admin['id'], 999999] as $target) {
            foreach (['test_fill', 'test_reset', 'test_delete', 'test_enter'] as $action) {
                try {
                    admin_handle($this->pdo, $action, ['id' => (string) $target, 'profile' => 'vacia', 'password' => self::PASSWORD]);
                    $this->fail("$action aceptó la cuenta $target");
                } catch (ApiException $e) {
                    $this->assertSame('Esa no es una cuenta de prueba.', $e->getMessage());
                }
            }
        }
        $this->newTest('basica');
        admin_handle($this->pdo, 'test_delete_all', ['password' => self::PASSWORD]);
        $this->assertSame(1, $this->rowCountOf('accounts', $real));
        $this->assertSame([], test_account_list($this->pdo));
        $this->assertNotNull(admin_row($this->pdo, (int) $admin['id']));
    }

    public function testDeletingATestAccountKeepsItsHistory(): void
    {
        $this->loginAdmin();
        $new = admin_handle($this->pdo, 'test_create', ['username' => 'breve', 'profile' => 'basica']);
        admin_handle($this->pdo, 'test_delete', ['id' => (string) $new['id'], 'password' => self::PASSWORD]);
        $this->assertSame(['prueba_borrada', 'prueba_creada', 'entrada'], array_column(admin_recent_actions($this->pdo), 'action'));
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM admin_audit WHERE target_user_id IS NOT NULL')->fetchColumn());
        $this->assertSame([], test_account_list($this->pdo));
    }

    public function testDeletingOrEnteringAsksForThePasswordAgain(): void
    {
        $this->loginAdmin();
        $id = (string) $this->newTest();
        foreach (['test_reset', 'test_delete', 'test_delete_all', 'test_enter'] as $action) {
            foreach (['', 'mala'] as $password) {
                try {
                    admin_handle($this->pdo, $action, ['id' => $id, 'profile' => 'vacia', 'password' => $password]);
                    $this->fail("$action sin la contraseña");
                } catch (ApiException $e) {
                    $this->assertTrue($e->extra['need_password'] ?? false, $action);
                }
            }
            rl_clear($this->pdo, 'sudo:user:' . $_SESSION['admin']['id']);
        }
        admin_handle($this->pdo, 'test_reset', ['id' => $id, 'profile' => 'vacia', 'password' => self::PASSWORD]);
        admin_handle($this->pdo, 'test_reset', ['id' => $id, 'profile' => 'vacia']);          // dentro de los 5 minutos
        $_SESSION['admin']['sudo'] -= ADMIN_SUDO;
        $this->expectException(ApiException::class);
        admin_handle($this->pdo, 'test_delete', ['id' => $id]);
    }

    public function testEnteringAsATestAccountDropsAdminPowersAndGoesBack(): void
    {
        $admin = $this->loginAdmin();
        $id = $this->newTest('basica');
        admin_handle($this->pdo, 'test_enter', ['id' => (string) $id, 'password' => self::PASSWORD]);

        $this->assertSame($id, (int) $_SESSION['user_id']);
        $this->assertArrayNotHasKey('admin', $_SESSION);
        $this->assertNull(admin_current($this->pdo));
        try {
            admin_handle($this->pdo, 'test_create', ['username' => 'otra', 'profile' => 'vacia']);
            $this->fail('una acción del panel respondió estando como otra cuenta');
        } catch (ApiException $e) {
            $this->assertSame(404, $e->getCode());
        }
        admin_impersonation_check($this->pdo);
        session_enforce_password_version($this->pdo);
        $this->assertSame($id, (int) $_SESSION['user_id'], 'sigue dentro');

        admin_impersonation_end();
        $this->assertArrayNotHasKey('user_id', $_SESSION);
        $this->assertSame((int) $admin['id'], (int) admin_current($this->pdo)['id']);
    }

    /** A los 30 minutos, o si la cuenta deja de ser de prueba, vuelve al panel; si el admin deja de serlo, se cierra todo. */
    public function testTheViewEndsByItself(): void
    {
        $admin = $this->loginAdmin();
        $id = $this->newTest();
        $enter = function () use ($admin, $id) {
            admin_complete_login($this->pdo, $admin);
            admin_impersonate($this->pdo, $admin, test_account_row($this->pdo, $id));
        };

        $enter();
        admin_impersonation_check($this->pdo, time() + ADMIN_IMPERSONATION);
        $this->assertArrayNotHasKey('user_id', $_SESSION);
        $this->assertArrayHasKey('admin', $_SESSION);

        $enter();
        $this->pdo->exec("UPDATE users SET is_test = 0 WHERE id = $id");
        admin_impersonation_check($this->pdo);
        $this->assertArrayNotHasKey('user_id', $_SESSION);
        $this->pdo->exec("UPDATE users SET is_test = 1 WHERE id = $id");

        $enter();
        $this->pdo->exec("UPDATE users SET role = 'user' WHERE id = " . (int) $admin['id']);
        admin_impersonation_check($this->pdo);
        $this->assertSame([], $_SESSION);
    }

    public function testTestAccountsNeverSendMail(): void
    {
        $sent = [];
        $GLOBALS['CF_MAIL_TRANSPORT'] = function (string $to) use (&$sent) { $sent[] = $to; return true; };
        $id = $this->newTest();
        // aunque alguien le ponga un correo de verdad desde el perfil
        $this->pdo->exec("UPDATE users SET email = 'real@ejemplo.com', email_verified_at = NULL WHERE id = $id");
        $user = test_account_row($this->pdo, $id);

        $this->assertTrue(account_send_reset($this->pdo, $user));
        $this->assertTrue(account_send_verification($this->pdo, $user));
        $this->assertFalse(account_email_required($this->pdo, $id), 'y no se queda fuera por no confirmar');
        $this->assertTrue(mail_send('quien@prueba.invalid', 'x', 'x', 'x'));
        suggestion_send($this->pdo, $id, 'bug', 'Un mensaje de prueba bastante largo', 'ua');   // queda en el panel
        $this->assertSame([], $sent);
    }

    public function testCreationRejectsBadInput(): void
    {
        $this->makeUser('ocupado');
        $taken = $this->pdo->query("SELECT username FROM users LIMIT 1")->fetchColumn();
        foreach ([['ab', '', 'vacia'], ['con espacio', '', 'vacia'], [$taken, '', 'vacia'], ['nueva', 'corta', 'vacia'], ['nueva', '', 'otro']] as [$u, $p, $profile]) {
            try {
                test_account_create($this->pdo, $u, $p, $profile);
                $this->fail("aceptó $u / $p / $profile");
            } catch (ApiException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $new = test_account_create($this->pdo, 'nueva', '', 'vacia');
        $this->assertNull(password_policy_error($new['password']));
        $this->assertTrue(password_verify($new['password'], test_account_row($this->pdo, $new['id'])['password']));
    }
}

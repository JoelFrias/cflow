<?php
/** Panel, fase 5: mantenimiento, interruptores, avisos y categorías globales (lib/settings.php, lib/admin_product.php). */
class AdminProductTest extends DbTestCase
{
    private const PASSWORD = 'Secreta123';
    private array $admin;
    private array $globals;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../lib/admin_product.php';
        require_once __DIR__ . '/../lib/demo_data.php';
        $this->globals = $this->pdo->query('SELECT id, name, is_active FROM categories WHERE is_global = 1')->fetchAll(PDO::FETCH_ASSOC);
        $_SESSION = [];
        $id = $this->makeUser('jefe');
        $this->pdo->prepare("UPDATE users SET role = 'admin', password = ? WHERE id = ?")->execute([password_hash(self::PASSWORD, PASSWORD_DEFAULT), $id]);
        $this->admin = admin_row($this->pdo, $id);
        admin_complete_login($this->pdo, $this->admin);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        cf_modules_hidden([]);
        // las categorías globales son datos de la instalación: se dejan como estaban
        $ids = implode(',', array_map('intval', array_column($this->globals, 'id')));
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->pdo->exec("DELETE FROM categories WHERE is_global = 1 AND id NOT IN ($ids)");
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $restore = $this->pdo->prepare('UPDATE categories SET name = ?, is_active = ? WHERE id = ?');
        foreach ($this->globals as $c) $restore->execute([$c['name'], $c['is_active'], $c['id']]);
    }

    private function act(string $action, array $post = []): array
    {
        return admin_handle($this->pdo, $action, $post + ['password' => self::PASSWORD]);
    }

    private function refused(callable $do): bool
    {
        try {
            $do();
            return false;
        } catch (ApiException $e) {
            return true;
        }
    }

    private function category(string $name): int
    {
        $st = $this->pdo->prepare('SELECT id FROM categories WHERE is_global = 1 AND name = ?');
        $st->execute([$name]);
        return (int) $st->fetchColumn();
    }

    private function asUser(int $uid): void
    {
        $_SESSION = ['user_id' => $uid];
    }

    public function testEverythingIsOnUntilSomeoneChangesIt(): void
    {
        $this->assertFalse(app_setting_on($this->pdo, 'maintenance'));
        foreach (['registration', 'voice', 'suggestions'] as $name) $this->assertTrue(app_setting_on($this->pdo, $name), $name);
        $this->assertNull(registration_closed($this->pdo));
        $this->assertSame([], app_announcements($this->pdo));
    }

    public function testMaintenanceStopsPeopleButNotTestAccounts(): void
    {
        $person = $this->makeUser('persona');
        $demo = $this->makeUser('demo');
        $this->pdo->exec("UPDATE users SET is_test = 1 WHERE id = $demo");
        $this->act('maintenance_set', ['value' => '1', 'message' => 'Volvemos a las 3']);

        $this->asUser($person);
        $this->assertTrue(maintenance_blocks($this->pdo));
        $this->assertSame('Volvemos a las 3', registration_closed($this->pdo));
        $_SESSION['impersonator'] = 1;
        $this->assertFalse(maintenance_blocks($this->pdo), '«Entrar como» sigue');
        $this->asUser($demo);
        $this->assertFalse(maintenance_blocks($this->pdo));
        $_SESSION = [];
        $this->assertFalse(maintenance_blocks($this->pdo), 'sin sesión se ve la pantalla de entrada');
    }

    public function testTurningOnMaintenanceAsksForThePasswordAgain(): void
    {
        $this->assertTrue($this->refused(fn() => admin_handle($this->pdo, 'maintenance_set', ['value' => '1'])));
        $this->assertFalse(app_setting_on($this->pdo, 'maintenance'));
    }

    public function testClosedRegistrationKeepsThePendingLink(): void
    {
        $this->act('setting_set', ['name' => 'registration', 'value' => '0']);
        $token = str_repeat('a', 64);
        $this->pdo->prepare("INSERT INTO pending_signups (token_hash, name, username, email, password, expires_at)
                             VALUES (?, 'N', 'pendiente', 'p@t.test', 'x', NOW() + INTERVAL 1 HOUR)")->execute([hash('sha256', $token)]);
        $this->assertStringContainsString('cerrado', signup_confirm($this->pdo, $token));
        $this->assertNotNull(signup_pending($this->pdo, $token), 'el enlace sigue valiendo cuando se abra');
        $this->act('setting_set', ['name' => 'registration', 'value' => '1']);
        $this->assertIsArray(signup_confirm($this->pdo, $token));
    }

    public function testSwitchingSuggestionsOff(): void
    {
        $uid = $this->makeUser('sug');
        $this->act('setting_set', ['name' => 'suggestions', 'value' => '0']);
        $this->assertTrue($this->refused(fn() => suggestion_send($this->pdo, $uid, 'idea', 'Una idea bastante larga', 'ua')));
        cf_modules_hidden(['suggestions']);
        $this->assertArrayNotHasKey('suggestions', array_merge(...array_values(cf_menu_groups())));
        $_GET['module'] = 'suggestions';
        $this->assertSame('dashboard', cf_module_current());
        unset($_GET['module']);
        $this->assertTrue($this->refused(fn() => $this->act('setting_set', ['name' => 'maintenance', 'value' => '1'])), 'el mantenimiento va por su propia acción');
    }

    public function testNoticesRespectTheirHours(): void
    {
        $day = fn(string $shift) => date('Y-m-d', strtotime($shift));
        $post = ['level' => 'info', 'from' => $day('-1 day'), 'until' => $day('+1 day'), 'from_time' => '08:30', 'until_time' => '17:45'];
        $this->act('notice_add', ['message' => 'Con sus horas'] + $post);
        $row = $this->pdo->query('SELECT starts_at, ends_at FROM announcements')->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(['starts_at' => '08:30:00', 'ends_at' => '17:45:59'], $row);
        $this->assertSame(['Con sus horas'], array_column(app_announcements($this->pdo), 'message'));

        // empezó hoy más tarde: todavía no se ve
        $this->pdo->exec("UPDATE announcements SET starts_on = CURDATE() + INTERVAL 1 DAY, starts_at = '00:00:00'");
        $this->assertSame([], app_announcements($this->pdo));
        $this->assertSame('Programado', admin_notices($this->pdo)[0]['state']);

        foreach ([['from_time' => '25:00'], ['from' => $day('+1 day'), 'from_time' => '18:00', 'until_time' => '09:00']] as $bad) {
            $this->assertTrue($this->refused(fn() => $this->act('notice_add', $bad + ['message' => 'Un aviso válido'] + $post)), json_encode($bad));
        }
    }

    public function testNoticesShowOnlyInsideTheirDates(): void
    {
        $today = date('Y-m-d');
        $day = fn(string $shift) => date('Y-m-d', strtotime($shift));
        $this->act('notice_add', ['message' => 'Visible hoy mismo', 'level' => 'info', 'from' => $today, 'until' => $today]);
        $this->act('notice_add', ['message' => 'Todavía no toca', 'level' => 'warning', 'from' => $day('+2 days'), 'until' => $day('+3 days')]);
        $this->assertSame(['Visible hoy mismo'], array_column(app_announcements($this->pdo), 'message'));
        $this->assertSame(['Programado', 'Visible'], array_column(admin_notices($this->pdo), 'state'));

        foreach ([['corto' => 1], ['from' => $day('+5 days')], ['until' => $day('-1 day'), 'from' => $day('-2 days')], ['level' => 'otro'], ['from' => 'ayer']] as $bad) {
            $post = $bad + ['message' => isset($bad['corto']) ? 'no' : 'Un aviso válido', 'level' => 'info', 'from' => $today, 'until' => $today];
            $this->assertTrue($this->refused(fn() => $this->act('notice_add', $post)), json_encode($bad));
        }
        $this->act('notice_delete', ['id' => (string) admin_notices($this->pdo)[0]['id']]);
        $this->assertCount(1, admin_notices($this->pdo));
    }

    public function testGlobalCategoriesCanBeAddedRenamedAndRetired(): void
    {
        $this->act('category_add', ['name' => 'Mascotas', 'type' => 'expense']);
        $id = $this->category('Mascotas');
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($this->refused(fn() => $this->act('category_add', ['name' => 'mascotas', 'type' => 'expense'])));
        $this->assertTrue($this->refused(fn() => $this->act('category_add', ['name' => 'Pago de deuda', 'type' => 'expense'])), 'nombre de una de ajuste');

        $this->act('category_rename', ['id' => (string) $id, 'name' => 'Animales']);
        $this->assertSame($id, $this->category('Animales'));
        $this->act('category_toggle', ['id' => (string) $id]);
        $this->assertFalse(category_usable($this->pdo, $id, $this->admin['id']));
    }

    public function testAdjustmentAndPersonalCategoriesAreOutOfReach(): void
    {
        $uid = $this->makeUser('dueno');
        $this->pdo->prepare("INSERT INTO categories (user_id, name, type, is_global) VALUES (?, 'Mía', 'expense', 0)")->execute([$uid]);
        foreach ([(int) $this->pdo->lastInsertId(), $this->category('Pago de deuda')] as $id) {
            $this->assertTrue($this->refused(fn() => $this->act('category_toggle', ['id' => (string) $id])));
            $this->assertTrue($this->refused(fn() => $this->act('category_rename', ['id' => (string) $id, 'name' => 'Otra'])));
        }
    }

    public function testOneActiveCategoryOfEachTypeRemains(): void
    {
        $income = $this->pdo->query("SELECT id FROM categories WHERE is_global = 1 AND is_adjustment = 0 AND is_active = 1 AND type = 'income'")->fetchAll(PDO::FETCH_COLUMN);
        $last = array_pop($income);
        foreach ($income as $id) $this->act('category_toggle', ['id' => (string) $id]);
        $this->assertTrue($this->refused(fn() => $this->act('category_toggle', ['id' => (string) $last])));
    }

    public function testRetiringACategoryBreaksNeitherRecurringRulesNorTestData(): void
    {
        $uid = $this->makeUser('rec');
        $account = $this->makeAccount($uid, 'DOP', 5000);
        $food = $this->category('Alimentación');
        recurring_create($this->pdo, $uid, ['account_id' => $account, 'category_id' => $food, 'type' => 'expense',
            'amount' => 100, 'frequency' => 'monthly', 'start_date' => date('Y-m-d'), 'description' => 'Fija']);
        $this->act('category_toggle', ['id' => (string) $food]);

        $this->assertSame(['created' => 1, 'failed' => 0], recurring_run_due($this->pdo, $uid));
        $this->assertTrue($this->refused(fn() => tx_read_input($this->pdo, $uid, $this->input(['account_id' => $account, 'category_id' => $food]))));
        $this->assertGreaterThan(0, test_account_create($this->pdo, 'prueba_completa', '', 'completa')['id']);
    }

    public function testOnlyAnAdministratorReachesTheseActions(): void
    {
        $_SESSION = [];
        foreach (['maintenance_set', 'setting_set', 'notice_add', 'notice_delete', 'category_add', 'category_rename', 'category_toggle'] as $action) {
            try {
                admin_handle($this->pdo, $action, ['id' => '1', 'value' => '1']);
                $this->fail("$action respondió sin sesión de administrador");
            } catch (ApiException $e) {
                $this->assertSame(404, $e->getCode(), $action);
            }
        }
    }
}

<?php
/**
 * Eliminar mi cuenta: la persona desaparece de la base de datos "como si nunca hubiera existido" (lib/user_deletion.php).
 * Lo comprobado aquí no depende del plan de borrado: se vuelve a recorrer information_schema para buscar CUALQUIER
 * tabla con datos de usuario.
 */
class UserDeletionTest extends DbTestCase
{
    private const PASSWORD = 'Secreta123';

    /** @var string[] */
    private array $triggers = [];

    protected function tearDown(): void
    {
        foreach ($this->triggers as $t) $this->pdo->exec("DROP TRIGGER IF EXISTS `$t`");
        $this->triggers = [];
        parent::tearDown();
    }

    private function sql(string $sql, array $p = []): int
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($p);
        return (int) $this->pdo->lastInsertId();
    }

    /** Una persona con datos en TODAS las tablas. @return array{uid:int, username:string, email:string, ids:array<string,int>} */
    private function seedPerson(string $tag): array
    {
        $uid = $this->makeUser($tag);
        $this->sql('UPDATE users SET password = ? WHERE id = ?', [password_hash(self::PASSWORD, PASSWORD_DEFAULT, ['cost' => 4]), $uid]);
        $u = $this->pdo->query("SELECT username, email FROM users WHERE id = $uid")->fetch(PDO::FETCH_ASSOC);

        $bank   = $this->sql("INSERT INTO accounts (user_id, name, type, currency_code, balance) VALUES (?, 'Banco', 'bank', 'DOP', 1000)", [$uid]);
        $card   = $this->sql("INSERT INTO accounts (user_id, name, type, currency_code) VALUES (?, 'Visa', 'credit_card', 'DOP')", [$uid]);
        $parent = $this->sql("INSERT INTO categories (user_id, name, type) VALUES (?, 'Padre', 'expense')", [$uid]);
        $child  = $this->sql("INSERT INTO categories (user_id, name, type, parent_id) VALUES (?, 'Hija', 'expense', ?)", [$uid, $parent]);
        $this->sql('INSERT INTO budgets (user_id, category_id, amount_dop) VALUES (?, ?, 500)', [$uid, $child]);
        $tx1 = $this->sql("INSERT INTO transactions (user_id, account_id, category_id, type, amount, date, description) VALUES (?, ?, ?, 'expense', 25, CURDATE(), 'Cena privada')", [$uid, $bank, $child]);
        $this->sql("INSERT INTO transactions (user_id, account_id, type, amount, date, transfer_to_account) VALUES (?, ?, 'transfer', 10, CURDATE(), ?)", [$uid, $bank, $card]);
        $debt = $this->sql("INSERT INTO debts (user_id, creditor, total_amount) VALUES (?, 'Banco X', 900)", [$uid]);
        $this->sql("INSERT INTO debt_charges (debt_id, amount, charge_date, note) VALUES (?, 10, CURDATE(), 'cargo')", [$debt]);
        $this->sql("INSERT INTO debt_payments (debt_id, account_id, amount, payment_date) VALUES (?, ?, 50, CURDATE())", [$debt, $bank]);
        $goal = $this->sql("INSERT INTO savings_goals (user_id, name, target_amount) VALUES (?, 'Viaje', 3000)", [$uid]);
        $this->sql("INSERT INTO savings_contributions (goal_id, user_id, account_id, amount, contribution_date) VALUES (?, ?, ?, 100, CURDATE())", [$goal, $uid, $bank]);
        $this->sql("INSERT INTO recurring_transactions (user_id, account_id, category_id, type, amount, frequency, anchor_day, next_date) VALUES (?, ?, ?, 'expense', 5, 'monthly', 1, CURDATE())", [$uid, $bank, $child]);
        $this->sql("INSERT INTO reminders (user_id, title, reminder_date) VALUES (?, 'Pagar luz', CURDATE())", [$uid]);

        $this->sql("INSERT INTO remember_tokens (selector, user_id, token_hash, password_fp, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL 1 DAY)", [bin2hex(random_bytes(16)), $uid, str_repeat('0', 64), str_repeat('0', 64)]);

        $this->sql("INSERT INTO email_tokens (token_hash, user_id, purpose, email, expires_at) VALUES (?, ?, 'verify', ?, NOW() + INTERVAL 1 DAY)", [hash('sha256', $tag . $uid), $uid, $u['email']]);

        // contadores de seguridad que contienen a la persona
        $this->sql("INSERT INTO admin_audit (admin_id, action, target_user_id) VALUES (999999, 'prueba', ?)", [$uid]);
        $this->sql("INSERT INTO mail_log (user_id, kind, recipient, ok, created_at) VALUES (?, 'confirmar', 'xx***@x', 1, NOW())", [$uid]);
        $this->sql("INSERT INTO suggestions (user_id, type, message, created_at) VALUES (?, 'idea', 'una idea privada', NOW())", [$uid]);
        foreach (['login:user:' . mb_strtolower($u['username']), 'login:user:' . mb_strtolower($u['email']), 'chpw:user:' . $uid, 'delacc:user:' . $uid, 'forgot:user:' . $uid, 'verify:user:' . $uid, 'suggestion:user:' . $uid, 'totp:user:' . $uid, 'sudo:user:' . $uid] as $b) {
            $this->sql('INSERT INTO rate_limits (bucket) VALUES (?)', [$b]);
        }
        return ['uid' => $uid, 'username' => $u['username'], 'email' => $u['email'], 'ids' => compact('bank', 'card', 'parent', 'child', 'debt', 'goal', 'tx1')];
    }

    /** Todas las tablas de la BD con una columna user_id (independiente del plan de borrado). @return string[] */
    private function tablesWithUserId(): array
    {
        return $this->pdo->query("SELECT DISTINCT table_name FROM information_schema.columns
                                  WHERE table_schema = DATABASE() AND column_name = 'user_id' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Filas de la persona en cada tabla, mirando TODA la BD sin usar el plan. @return array<string,int> */
    private function rowsOf(int $uid): array
    {
        $out = [];
        foreach ($this->tablesWithUserId() as $t) {
            $out[$t] = (int) $this->pdo->query("SELECT COUNT(*) FROM `$t` WHERE user_id = $uid")->fetchColumn();
        }
        $out['users'] = (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE id = $uid")->fetchColumn();
        // tablas que cuelgan de las deudas, sin user_id propio
        $out['debt_charges']  = (int) $this->pdo->query("SELECT COUNT(*) FROM debt_charges c JOIN debts d ON d.id = c.debt_id WHERE d.user_id = $uid")->fetchColumn();
        $out['debt_payments'] = (int) $this->pdo->query("SELECT COUNT(*) FROM debt_payments p JOIN debts d ON d.id = p.debt_id WHERE d.user_id = $uid")->fetchColumn();
        $out['admin_audit']   = (int) $this->pdo->query("SELECT COUNT(*) FROM admin_audit WHERE $uid IN (target_user_id, admin_id)")->fetchColumn();
        ksort($out);
        return $out;
    }

    private function totalRows(): array
    {
        $out = [];
        foreach ($this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $out[$t] = (int) $this->pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
        }
        ksort($out);
        return $out;
    }

    // ── El borrado ───────────────────────────────────────────────────────────────

    public function testSeedReallyTouchesEveryTable(): void
    {
        $a = $this->seedPerson('a');
        $rows = $this->rowsOf($a['uid']);
        foreach (user_deletion_tables() as $t) {
            $this->assertGreaterThan(0, $rows[$t] ?? 0, "la prueba no sembró datos en «{$t}»: no probaría nada");
        }
    }

    public function testDeletesEverythingOfThePersonAndNothingOfAnyoneElse(): void
    {
        $a = $this->seedPerson('a');
        $b = $this->seedPerson('b');
        $globalCats = (int) $this->pdo->query('SELECT COUNT(*) FROM categories WHERE is_global = 1')->fetchColumn();
        $currencies = (int) $this->pdo->query('SELECT COUNT(*) FROM currencies')->fetchColumn();
        $bBefore = $this->rowsOf($b['uid']);
        $this->sql("INSERT INTO rate_limits (bucket) VALUES ('login:ip:203.0.113.9')");

        user_delete($this->pdo, $a['uid'], self::PASSWORD, 'ELIMINAR');

        $left = array_filter($this->rowsOf($a['uid']));
        $this->assertSame([], $left, 'quedan datos de la persona eliminada: ' . json_encode($left));
        $this->assertSame([], user_deletion_leftovers($this->pdo, $a['uid']));
        $this->assertSame($bBefore, $this->rowsOf($b['uid']), 'los datos de otra persona no pueden cambiar');
        $this->assertSame($globalCats, (int) $this->pdo->query('SELECT COUNT(*) FROM categories WHERE is_global = 1')->fetchColumn(), 'las categorías globales son de todos');
        $this->assertSame($currencies, (int) $this->pdo->query('SELECT COUNT(*) FROM currencies')->fetchColumn());

        // no queda ninguna fila huérfana apuntando a lo borrado
        foreach (['debt_charges' => 'debts', 'debt_payments' => 'debts', 'savings_contributions' => 'savings_goals'] as $child => $parent) {
            $col = $child === 'savings_contributions' ? 'goal_id' : 'debt_id';
            $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM $child c LEFT JOIN $parent p ON p.id = c.$col WHERE p.id IS NULL")->fetchColumn(), "huérfanos en $child");
        }
    }

    public function testNothingIsLeftBehindForTheEmailOrUsername(): void
    {
        $a = $this->seedPerson('a');
        user_delete($this->pdo, $a['uid'], self::PASSWORD, 'eliminar ');   // mayúsculas/espacios no importan
        foreach (['username', 'email'] as $col) {
            $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE $col = " . $this->pdo->quote($a[$col]))->fetchColumn());
        }
        // y se puede volver a registrar con los mismos datos: es como si nunca hubiera existido
        $this->pdo->prepare("INSERT INTO users (name, username, email, password) VALUES ('Otra vez', ?, ?, 'x')")->execute([$a['username'], $a['email']]);
        $this->assertGreaterThan(0, (int) $this->pdo->lastInsertId());
    }

    public function testSecurityCountersOfThePersonAreRemovedButNotOthersNorIp(): void
    {
        $a = $this->seedPerson('a');
        $b = $this->seedPerson('b');
        $this->sql("INSERT INTO rate_limits (bucket) VALUES ('login:ip:203.0.113.9')");
        $before = (int) $this->pdo->query('SELECT COUNT(*) FROM rate_limits')->fetchColumn();

        user_delete($this->pdo, $a['uid'], self::PASSWORD, 'ELIMINAR');

        $buckets = $this->pdo->query('SELECT bucket FROM rate_limits')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame($before - 9, count($buckets), 'se borran exactamente los 9 contadores de la persona');
        foreach ($buckets as $bk) {
            $this->assertStringNotContainsString(mb_strtolower($a['username']), $bk);
            $this->assertStringNotContainsString(mb_strtolower($a['email']), $bk);
            $this->assertNotSame('chpw:user:' . $a['uid'], $bk);
        }
        $this->assertContains('login:user:' . mb_strtolower($b['username']), $buckets, 'los contadores de otra persona se quedan');
        $this->assertContains('login:ip:203.0.113.9', $buckets, 'los de IP no dependen de la cuenta y caducan solos');
    }

    public function testLongLoginBucketsAreFoundToo(): void
    {
        // el login acorta con hash las claves de más de 150 caracteres: el borrado debe usar la misma función
        $uid = $this->makeUser('l');
        $this->pdo->prepare('UPDATE users SET username = ?, email = ? WHERE id = ?')->execute(['u' . str_repeat('x', 18), 'longaddress' . str_repeat('a', 120) . '@t.test', $uid]);
        $email = $this->pdo->query("SELECT email FROM users WHERE id = $uid")->fetchColumn();
        $this->pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash(self::PASSWORD, PASSWORD_DEFAULT, ['cost' => 4]), $uid]);
        rl_hit($this->pdo, 'login:user:' . mb_strtolower($email));
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM rate_limits')->fetchColumn());
        user_delete($this->pdo, $uid, self::PASSWORD, 'ELIMINAR');
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM rate_limits')->fetchColumn());
    }

    // ── Lo que NO debe borrar ────────────────────────────────────────────────────

    public function testWrongPasswordDeletesNothingAndCountsTheAttempt(): void
    {
        $a = $this->seedPerson('a');
        $before = $this->totalRows();
        try {
            user_delete($this->pdo, $a['uid'], 'otra-clave', 'ELIMINAR');
            $this->fail('debía rechazar la contraseña');
        } catch (ApiException $e) {
            $this->assertSame('Contraseña incorrecta.', $e->getMessage());
        }
        $afterRows = $this->totalRows();
        $this->assertSame($before['rate_limits'] + 1, $afterRows['rate_limits'], 'el intento fallido queda registrado (fuera de la transacción)');
        unset($before['rate_limits'], $afterRows['rate_limits']);
        $this->assertSame($before, $afterRows, 'una contraseña incorrecta no borra ni modifica nada');
    }

    public function testRepeatedWrongPasswordsLockTheEndpointEvenForTheRightPassword(): void
    {
        $a = $this->seedPerson('a');
        for ($i = 0; $i < 5; $i++) {
            try { user_delete($this->pdo, $a['uid'], 'mala' . $i, 'ELIMINAR'); } catch (ApiException $e) {}
        }
        try {
            user_delete($this->pdo, $a['uid'], self::PASSWORD, 'ELIMINAR');
            $this->fail('debía estar bloqueado');
        } catch (ApiException $e) {
            $this->assertStringContainsString('Demasiados intentos', $e->getMessage());
        }
        $this->assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE id = {$a['uid']}")->fetchColumn(), 'la cuenta sigue existiendo');
    }

    public function testConfirmationWordAndPasswordAreRequired(): void
    {
        $a = $this->seedPerson('a');
        $attempts = fn() => (int) $this->pdo->query('SELECT COUNT(*) FROM rate_limits WHERE bucket = ' . $this->pdo->quote('delacc:user:' . $a['uid']))->fetchColumn();
        $attemptsBefore = $attempts();
        foreach ([['', 'ELIMINAR', 'contraseña'], [self::PASSWORD, '', 'ELIMINAR'], [self::PASSWORD, 'borrar', 'ELIMINAR'], [self::PASSWORD, 'ELIMINARR', 'ELIMINAR']] as [$pw, $word, $expect]) {
            try {
                user_delete($this->pdo, $a['uid'], $pw, $word);
                $this->fail("debía exigir confirmación ({$pw}/{$word})");
            } catch (ApiException $e) {
                $this->assertStringContainsStringIgnoringCase($expect, $e->getMessage());
            }
        }
        $this->assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE id = {$a['uid']}")->fetchColumn());
        $this->assertSame($attemptsBefore, $attempts(), 'faltar la palabra no cuenta como intento de contraseña');
    }

    public function testUnknownUserFails(): void
    {
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Usuario no encontrado.');
        user_delete($this->pdo, 999999, self::PASSWORD, 'ELIMINAR');
    }

    public function testPurgeReturnsFalseForUnknownUserAndTrueOtherwise(): void
    {
        $a = $this->seedPerson('a');
        $this->assertFalse(user_purge($this->pdo, 999999));
        $this->assertTrue(user_purge($this->pdo, $a['uid']));
        $this->assertSame([], array_filter($this->rowsOf($a['uid'])));
        $this->assertFalse(user_purge($this->pdo, $a['uid']), 'ya no existe');
    }

    // ── Todo o nada ──────────────────────────────────────────────────────────────

    public function testAFailureInTheMiddleRollsEverythingBack(): void
    {
        $a = $this->seedPerson('a');
        $b = $this->seedPerson('b');
        $before = $this->totalRows();
        // el último paso (borrar el usuario) falla: lo anterior debe deshacerse
        try {
            $this->pdo->exec("CREATE TRIGGER cf_test_fail_delete BEFORE DELETE ON users FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'boom'");
            $this->triggers[] = 'cf_test_fail_delete';
        } catch (PDOException $e) {
            $this->markTestSkipped('el usuario de la BD no puede crear triggers: ' . $e->getMessage());
        }
        try {
            user_delete($this->pdo, $a['uid'], self::PASSWORD, 'ELIMINAR');
            $this->fail('debía fallar');
        } catch (PDOException $e) {
            $this->assertStringContainsString('boom', $e->getMessage());
        }
        $this->assertFalse($this->pdo->inTransaction(), 'no debe quedar una transacción abierta');
        $this->assertSame($before, $this->totalRows(), 'si falla, no se pierde NADA (ni siquiera lo que ya se había borrado)');
        $this->assertGreaterThan(0, $this->rowsOf($a['uid'])['transactions']);
        $this->assertGreaterThan(0, $this->rowsOf($b['uid'])['transactions']);
    }

    // ── La lista de tablas no puede quedarse atrás ───────────────────────────────

    public function testEveryTableWithUserDataIsCoveredByThePlan(): void
    {
        $plan = user_deletion_tables();
        foreach ($this->tablesWithUserId() as $t) {
            $this->assertContains($t, $plan, "la tabla «{$t}» tiene user_id pero user_deletion_plan() no la borra: agrégala");
        }
        // cualquier tabla con clave foránea hacia usuarios, o hacia una tabla del plan, también tiene que estar en el plan
        $rows = $this->pdo->query("SELECT table_name AS child, referenced_table_name AS parent FROM information_schema.key_column_usage
                                   WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as ['child' => $child, 'parent' => $parent]) {
            if (in_array($parent, $plan, true) && $parent !== 'categories') {
                $this->assertContains($child, $plan, "«{$child}» depende de «{$parent}» y no se borra: quedarían filas huérfanas o el borrado fallaría");
            }
        }
    }

    public function testPlanOrderRespectsRestrictForeignKeys(): void
    {
        // hoy solo debt_payments.account_id → accounts es RESTRICT; si una migración agrega otra, este test exige el orden correcto
        $plan = user_deletion_tables();
        $rows = $this->pdo->query("SELECT k.table_name AS child, k.referenced_table_name AS parent
                                   FROM information_schema.key_column_usage k
                                   JOIN information_schema.referential_constraints r ON r.constraint_name = k.constraint_name AND r.constraint_schema = k.table_schema AND r.table_name = k.table_name
                                   WHERE k.table_schema = DATABASE() AND k.referenced_table_name IS NOT NULL AND r.delete_rule IN ('RESTRICT', 'NO ACTION')")->fetchAll(PDO::FETCH_ASSOC);
        $checked = 0;
        foreach ($rows as ['child' => $child, 'parent' => $parent]) {
            $i = array_search($child, $plan, true); $j = array_search($parent, $plan, true);
            if ($i === false || $j === false || $child === $parent) continue;
            $checked++;
            $this->assertLessThan($j, $i, "«{$child}» (RESTRICT) debe borrarse ANTES que «{$parent}»");
        }
        $this->assertGreaterThanOrEqual(1, $checked, 'la prueba debería haber revisado al menos la clave RESTRICT de debt_payments → accounts');
        $this->assertSame('users', end($plan), 'el usuario se borra al final');
    }

    // ── Script manual (para quien no puede entrar y pide el borrado por correo) ──────────────────

    /** Ejecuta docs/borrar-usuario.sql sustituyendo la línea «SET @who». @return array<int,array<string,mixed>> filas de la comprobación final */
    private function runManualScript(string $who): array
    {
        $sql = (string) file_get_contents(dirname(__DIR__) . '/docs/borrar-usuario.sql');
        $sql = preg_replace("/^SET @who = '[^']*';/m", 'SET @who = ' . $this->pdo->quote($who) . ';', $sql, 1, $n);
        $this->assertSame(1, $n, 'el script debe empezar con SET @who = …');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        $check = [];
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '') continue;
            if (stripos($stmt, 'SELECT') === 0) $check = $this->pdo->query($stmt)->fetchAll(PDO::FETCH_ASSOC);
            else $this->pdo->exec($stmt);
        }
        return $check;
    }

    public function testManualScriptDeletesExactlyWhatTheAppDeletes(): void
    {
        $sql = (string) file_get_contents(dirname(__DIR__) . '/docs/borrar-usuario.sql');
        foreach (user_deletion_plan() as [$table, $alias, $from]) {
            $this->assertStringContainsString("DELETE $alias FROM " . str_replace(':u', '@uid', $from) . ';', $sql, "el script manual no coincide con el plan para «{$table}»");
        }

        $a = $this->seedPerson('a');
        $b = $this->seedPerson('b');
        $bBefore = $this->rowsOf($b['uid']);
        $buckets = (int) $this->pdo->query('SELECT COUNT(*) FROM rate_limits')->fetchColumn();
        $globalCats = (int) $this->pdo->query('SELECT COUNT(*) FROM categories WHERE is_global = 1')->fetchColumn();

        $check = $this->runManualScript($a['email']);       // por correo (también acepta el usuario)

        $this->assertNotEmpty($check, 'el script debe terminar con la consulta de comprobación');
        foreach ($check as $row) $this->assertSame(0, (int) $row['filas'], "la comprobación final de «{$row['tabla']}» debe dar 0");
        $this->assertSame([], array_filter($this->rowsOf($a['uid'])), 'quedan datos tras el script manual');
        $this->assertSame($bBefore, $this->rowsOf($b['uid']));
        $this->assertSame($buckets - 9, (int) $this->pdo->query('SELECT COUNT(*) FROM rate_limits')->fetchColumn(), 'borra los 9 contadores de la persona');
        $this->assertSame($globalCats, (int) $this->pdo->query('SELECT COUNT(*) FROM categories WHERE is_global = 1')->fetchColumn());
    }

    public function testManualScriptAcceptsTheUsernameAndDoesNothingIfThePersonDoesNotExist(): void
    {
        $a = $this->seedPerson('a');
        $before = $this->totalRows();
        $this->runManualScript('nadie@no-existe.test');
        $this->assertSame($before, $this->totalRows(), 'una persona inexistente no borra nada (@uid = NULL)');

        $this->runManualScript($a['username']);
        $this->assertSame([], array_filter($this->rowsOf($a['uid'])));
    }

    // ── Integración con el resto de la app ───────────────────────────────────────

    public function testEndpointRequiresPasswordWordAndEndsTheSession(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__) . '/ajax/profile.php');
        $this->assertStringContainsString("case 'delete_my_account':", $src);
        $this->assertStringContainsString("ajax_boot(['user_deletion'", $src);
        $this->assertMatchesRegularExpression("/user_delete\\(\\\$pdo, \\\$user_id, .*current_password.*confirm_text/s", $src);
        $this->assertLessThan(strpos($src, "json_ok('Tu cuenta y todos tus datos"), strpos($src, 'session_end();'), 'la sesión se cierra antes de responder');
        $this->assertStringContainsString("function session_end()", (string) file_get_contents(dirname(__DIR__) . '/lib/session.php'));
        $this->assertStringContainsString('session_end();', (string) file_get_contents(dirname(__DIR__) . '/pages/logout.php'));
    }

    public function testNoOtherCodeDeletesUsersRows(): void
    {
        // un único camino para borrar personas: así las pruebas de arriba cubren todo
        $hits = [];
        foreach (array_merge(glob(dirname(__DIR__) . '/ajax/*.php'), glob(dirname(__DIR__) . '/lib/*.php'), glob(dirname(__DIR__) . '/views/modules/*.php'), [dirname(__DIR__) . '/index.php']) as $f) {
            if (preg_match('/DELETE\s+(u\s+)?FROM\s+users\b/i', (string) file_get_contents($f)) && basename($f) !== 'user_deletion.php') $hits[] = basename($f);
        }
        $this->assertSame([], $hits, 'solo lib/user_deletion.php puede borrar usuarios');
    }
}

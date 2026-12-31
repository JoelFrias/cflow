<?php
/** Panel, fase 4: errores, correos, sugerencias y bloqueos (lib/app_log.php, lib/admin_ops.php). */
class AdminOpsTest extends DbTestCase
{
    private array $sent = [];
    private bool $delivers = true;

    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__) . '/lib/admin_ops.php';
        app_log_pdo($this->pdo);
        $this->sent = [];
        $this->delivers = true;
        $_SESSION = [];
        $GLOBALS['CF_MAIL_TRANSPORT'] = function (string $to, string $subject, string $html, string $text, string $replyTo): bool {
            $this->sent[] = compact('to', 'subject', 'html', 'text');
            return $this->delivers;
        };
        putenv('MAIL_USERNAME=app@example.com');
        putenv('MAIL_PASSWORD=x');
        $_ENV['MAIL_USERNAME'] = 'app@example.com';
        $_ENV['MAIL_PASSWORD'] = 'x';
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['CF_MAIL_TRANSPORT'], $_ENV['MAIL_USERNAME'], $_ENV['MAIL_PASSWORD']);
        putenv('MAIL_USERNAME');
        putenv('MAIL_PASSWORD');
    }

    private function admin(): array
    {
        $id = $this->makeUser('jefe');
        $this->pdo->exec("UPDATE users SET role = 'admin', email_verified_at = NOW() WHERE id = $id");
        return $this->row("SELECT * FROM users WHERE id = $id");
    }

    private function row(string $sql): array
    {
        return $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function value(string $sql): int
    {
        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    public function testErrorMessagesLoseWhatCouldIdentifySomeone(): void
    {
        $clean = app_log_scrub("SQLSTATE[23000]: 1062 Duplicate entry 'ana@correo.com' for key 'email' — monto 15,300.50 de «Cuenta de Ana» en \"Banco Popular\"");
        foreach (['ana@', '15,300', '15300', 'Cuenta de Ana', 'Banco Popular'] as $private) $this->assertStringNotContainsString($private, $clean);
        $this->assertStringContainsString("key 'email'", $clean, 'los nombres de columnas se conservan');
        $this->assertStringContainsString('SQLSTATE[N]', $clean);
        $this->assertSame("Undefined array key \"total\"", app_log_scrub('Undefined array key "total"'));
        $this->assertStringContainsString("can't read", app_log_scrub("can't read property 'x' of undefined"));
    }

    public function testEqualErrorsAreGroupedAndAResolvedOneReopens(): void
    {
        app_error_record('php', 'Fallo con el monto 100.00', 'lib/x.php:1');
        app_error_record('php', 'Fallo con el monto 999.99', 'lib/x.php:1');
        $this->assertSame(1, $this->value('SELECT COUNT(*) FROM app_errors'));
        $this->assertSame(2, $this->value('SELECT hits FROM app_errors'));
        $this->pdo->exec('UPDATE app_errors SET resolved_at = NOW()');
        app_error_record('php', 'Fallo con el monto 5.00', 'lib/x.php:1');
        $this->assertSame(0, $this->value('SELECT COUNT(*) FROM app_errors WHERE resolved_at IS NOT NULL'));
    }

    public function testTheErrorTableHasACap(): void
    {
        for ($i = 0; $i < APP_ERRORS_MAX + 5; $i++) app_error_record('js', 'Error distinto', "assets/js/x.js:$i");
        $this->assertSame(APP_ERRORS_MAX, $this->value('SELECT COUNT(*) FROM app_errors'));
    }

    public function testAnUnexpectedExceptionIsRecordedWithoutArguments(): void
    {
        app_log_exception(new RuntimeException('Se rompió'));
        $row = $this->row('SELECT * FROM app_errors');
        $this->assertStringContainsString('RuntimeException: Se rompió', $row['message']);
        $this->assertStringContainsString('tests/AdminOpsTest.php:', $row['location']);
        $this->assertStringNotContainsString(dirname(__DIR__), $row['location'] . $row['trace']);
    }

    public function testValidationMessagesAreNotErrors(): void
    {
        app_log_exception(new Exception('Monto inválido.'));
        app_log_exception(new ApiException('Elige una cuenta.'));
        $this->assertSame(0, $this->value('SELECT COUNT(*) FROM app_errors'));
    }

    public function testEverySendIsNotedWithTheAddressPartlyHidden(): void
    {
        $this->assertTrue(mail_send('persona@example.com', 'a', 'b', 'c', '', 'confirmar', 7));
        $this->delivers = false;
        $this->assertFalse(mail_send('persona@example.com', 'a', 'b', 'c', '', 'restablecer'));
        mail_send('demo@prueba.invalid', 'a', 'b', 'c');          // las cuentas de prueba no envían ni se anotan
        $rows = $this->pdo->query('SELECT * FROM mail_log ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(2, $rows);
        $this->assertSame(['pe***@example.com', 'confirmar', '1', '7'], [$rows[0]['recipient'], $rows[0]['kind'], (string) $rows[0]['ok'], (string) $rows[0]['user_id']]);
        $this->assertSame('0', (string) $rows[1]['ok']);
    }

    public function testASuggestionIsKeptEvenIfTheMailFails(): void
    {
        $uid = $this->makeUser('sug');
        $this->delivers = false;
        suggestion_send($this->pdo, $uid, 'idea', 'Me gustaría un modo de viaje', 'Safari');
        $row = $this->row('SELECT * FROM suggestions');
        $this->assertSame([(string) $uid, 'idea', 'nueva'], [(string) $row['user_id'], $row['type'], $row['status']]);
        $this->assertSame(1, $this->value("SELECT COUNT(*) FROM mail_log WHERE ok = 0 AND kind = 'sugerencia'"));
        $alerts = admin_alerts($this->pdo);
        $this->assertSame([1, 1], [$alerts['suggestions'], $alerts['mail_failed']]);
    }

    public function testATestAccountSuggestionIsKeptWithoutMail(): void
    {
        $uid = $this->makeUser('demo');
        $this->pdo->exec("UPDATE users SET is_test = 1 WHERE id = $uid");
        suggestion_send($this->pdo, $uid, 'bug', 'Probando desde la cuenta de prueba', 'Safari');
        $this->assertSame(1, $this->value('SELECT COUNT(*) FROM suggestions'));
        $this->assertSame([], $this->sent);
    }

    public function testStatusAndReply(): void
    {
        $admin = $this->admin();
        $uid = $this->makeUser('sug');
        suggestion_send($this->pdo, $uid, 'bug', 'No guarda <b>nada</b> al pulsar', 'Safari');
        $id = $this->value('SELECT id FROM suggestions');
        $this->sent = [];

        admin_ops_handle($this->pdo, $admin, 'suggestion_reply', ['id' => (string) $id, 'message' => 'Ya lo arreglamos <ya>']);
        $this->assertStringContainsString('&lt;ya&gt;', $this->sent[0]['html']);
        $this->assertStringNotContainsString('nada', $this->sent[0]['text'], 'sin correo confirmado no se cita el mensaje');
        $this->assertSame('en_curso', $this->row('SELECT status FROM suggestions')['status']);

        admin_ops_handle($this->pdo, $admin, 'suggestion_status', ['id' => (string) $id, 'status' => 'hecha']);
        $this->assertSame([], admin_suggestions($this->pdo, 'pendientes'));
        $this->assertCount(1, admin_suggestions($this->pdo, 'hecha'));
        $this->expectException(ApiException::class);
        admin_ops_handle($this->pdo, $admin, 'suggestion_status', ['id' => (string) $id, 'status' => 'inventada']);
    }

    public function testBlocksAreListedWithoutExposingWhatWasTypedAndCanBeLifted(): void
    {
        $admin = $this->admin();
        $uid = $this->makeUser('olvidadizo');
        $name = $this->row("SELECT username FROM users WHERE id = $uid")['username'];
        for ($i = 0; $i < 10; $i++) rl_hit($this->pdo, 'login:user:' . $name);
        for ($i = 0; $i < 10; $i++) rl_hit($this->pdo, 'login:user:micontrasena123');
        rl_hit($this->pdo, 'login:ip:10.0.0.9');

        $blocks = admin_blocks($this->pdo);
        $this->assertCount(2, $blocks['blocked']);
        $this->assertCount(1, $blocks['failed']);
        $who = array_column($blocks['blocked'], 'who');
        $this->assertContains($name, $who);
        $this->assertContains('mi*** (no es ninguna cuenta)', $who);

        $mine = $blocks['blocked'][array_search($name, $who, true)];
        admin_ops_handle($this->pdo, $admin, 'unblock', ['id' => $mine['id']]);
        $this->assertSame(0, rl_blocked($this->pdo, 'login:user:' . $name, 10, 120));
        $this->assertSame($uid, $this->value("SELECT target_user_id FROM admin_audit WHERE action = 'desbloqueo'"));
        $this->expectException(ApiException::class);
        admin_ops_handle($this->pdo, $admin, 'unblock', ['id' => $mine['id']]);
    }

    public function testEveryRateLimitInTheCodeIsKnownToThePanel(): void
    {
        $src = '';
        foreach (array_merge(glob(dirname(__DIR__) . '/ajax/*.php'), glob(dirname(__DIR__) . '/lib/*.php')) as $f) {
            if (basename($f) !== 'admin_ops.php') $src .= file_get_contents($f);
        }
        preg_match_all("/'([a-z]+:(?:user:|ip:)?)'/", $src, $m);
        foreach (array_unique($m[1]) as $prefix) $this->assertArrayHasKey($prefix, ADMIN_LIMITS, "Falta «{$prefix}» en ADMIN_LIMITS");
        $this->assertGreaterThanOrEqual(12, count(array_unique($m[1])));
    }

    public function testResolvingAnErrorAndCleaningUpOldOnes(): void
    {
        $admin = $this->admin();
        app_error_record('js', 'Uno', 'a.js:1');
        app_error_record('js', 'Dos', 'a.js:2');
        $first = $this->row("SELECT fingerprint FROM app_errors WHERE message = 'Uno'")['fingerprint'];
        admin_ops_handle($this->pdo, $admin, 'error_resolve', ['id' => $first]);
        $this->assertCount(1, admin_errors($this->pdo)['open']);
        $this->pdo->exec('UPDATE app_errors SET last_seen = NOW() - INTERVAL 31 DAY');
        app_log_cleanup($this->pdo);
        $this->assertSame(0, $this->value('SELECT COUNT(*) FROM app_errors'));
    }

    public function testOnlyAnAdministratorReachesTheseActions(): void
    {
        foreach (['error_resolve', 'mail_test', 'suggestion_status', 'suggestion_reply', 'unblock'] as $action) {
            try {
                admin_handle($this->pdo, $action, ['id' => '1']);
                $this->fail("$action respondió sin sesión de administrador");
            } catch (ApiException $e) {
                $this->assertSame(404, $e->getCode(), $action);
            }
        }
    }

    public function testTheTestMailGoesToTheAdministrator(): void
    {
        $admin = $this->admin();
        admin_ops_handle($this->pdo, $admin, 'mail_test', []);
        $this->assertSame($admin['email'], $this->sent[0]['to']);
        $this->assertSame(1, $this->value("SELECT COUNT(*) FROM mail_log WHERE kind = 'prueba'"));
    }
}

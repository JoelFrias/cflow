<?php
/** Recuperar contraseña y confirmar email (lib/account_email.php). El envío se sustituye por una lista en memoria. */
class AccountEmailTest extends DbTestCase
{
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->sent = [];
        $GLOBALS['CF_MAIL_TRANSPORT'] = function (string $to, string $subject, string $html, string $text): bool {
            $this->sent[] = compact('to', 'subject', 'html', 'text');
            return true;
        };
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['CF_MAIL_TRANSPORT']);
    }

    private function user(): array
    {
        $uid = $this->makeUser('mail');
        return $this->pdo->query("SELECT * FROM users WHERE id = $uid")->fetch();
    }

    /** El token del último correo enviado. */
    private function token(): string
    {
        preg_match('/token=([a-f0-9]{64})/', end($this->sent)['text'], $m);
        return $m[1] ?? '';
    }

    public function testResetChangesThePasswordOnceAndConfirmsTheEmail(): void
    {
        $u = $this->user();
        $this->assertTrue(account_send_reset($this->pdo, $u));
        $this->assertSame($u['email'], $this->sent[0]['to']);
        $this->assertStringContainsString(site_base_url() . '/restablecer?token=', $this->sent[0]['text']);
        $token = $this->token();
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM email_tokens WHERE token_hash = '$token'")->fetchColumn(), 'solo se guarda el hash');

        $this->assertNotNull(account_reset_password($this->pdo, $token, 'Nueva1234', 'Otra1234'), 'no coinciden');
        $this->assertNotNull(account_reset_password($this->pdo, $token, 'corta', 'corta'), 'no cumple la política');
        $this->assertNull(account_reset_password($this->pdo, $token, 'Nueva1234', 'Nueva1234'));

        $after = $this->pdo->query("SELECT * FROM users WHERE id = {$u['id']}")->fetch();
        $this->assertTrue(password_verify('Nueva1234', $after['password']));
        $this->assertNotNull($after['password_changed_at']);
        $this->assertNotNull($after['email_verified_at']);
        $this->assertNotNull(account_reset_password($this->pdo, $token, 'Otra56789', 'Otra56789'), 'el enlace sirve una sola vez');
    }

    /** @return array<string,array{string}> */
    public static function invalidations(): array
    {
        return [
            'caducado'        => ['UPDATE email_tokens SET expires_at = NOW() - INTERVAL 1 MINUTE'],
            'cambió de email' => ['UPDATE users SET email = "otro@t.test"'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidations')]
    public function testExpiredOrStaleLinksDoNothing(string $sql): void
    {
        account_send_reset($this->pdo, $this->user());
        $this->pdo->exec($sql);
        $this->assertNull(email_token_user($this->pdo, $this->token(), 'reset'));
        $this->assertNotNull(account_reset_password($this->pdo, $this->token(), 'Nueva1234', 'Nueva1234'));
    }

    public function testANewRequestCancelsThePreviousLink(): void
    {
        $u = $this->user();
        account_send_reset($this->pdo, $u);
        $first = $this->token();
        account_send_reset($this->pdo, $u);
        $this->assertNull(email_token_user($this->pdo, $first, 'reset'));
        $this->assertNotNull(email_token_user($this->pdo, $this->token(), 'reset'));
    }

    public function testVerificationLinkConfirmsOnlyTheEmail(): void
    {
        $u = $this->user();
        account_send_verification($this->pdo, $u);
        $token = $this->token();
        $this->assertNotNull(account_reset_password($this->pdo, $token, 'Nueva1234', 'Nueva1234'), 'un enlace de confirmar no cambia la contraseña');
        $this->assertTrue(account_verify_email($this->pdo, $token));
        $this->assertNotNull($this->pdo->query("SELECT email_verified_at FROM users WHERE id = {$u['id']}")->fetchColumn());
        $this->assertFalse(account_verify_email($this->pdo, $token));
    }

    public function testEmailsDoNotCarryTextTypedByThePerson(): void
    {
        $u = $this->user();
        $this->pdo->exec("UPDATE users SET name = 'Visita spam.example' WHERE id = {$u['id']}");
        account_send_verification($this->pdo, $u);
        account_send_reset($this->pdo, $u);
        signup_send($this->pdo, 'Visita spam.example', 'otra.persona', 'x@t.test', 'hash');
        foreach ($this->sent as $mail) $this->assertStringNotContainsString('spam.example', $mail['html'] . $mail['text']);
    }

    public function testAnUnconfirmedAccountMustConfirmItsEmail(): void
    {
        $u   = $this->user();
        $uid = (int) $u['id'];
        $this->assertTrue(account_email_required($this->pdo, $uid));

        $this->assertNotNull(account_request_verification($this->pdo, $uid, 'no-es-correo'));
        $other = $this->user();
        $this->assertNotNull(account_request_verification($this->pdo, $uid, $other['email']), 'no puede usar el correo de otro');
        $this->assertSame([], $this->sent);

        // corrige un correo mal escrito y confirma
        $this->assertNull(account_request_verification($this->pdo, $uid, 'bueno@t.test'));
        $this->assertSame('bueno@t.test', $this->sent[0]['to']);
        $this->assertTrue(account_verify_email($this->pdo, $this->token()));
        $this->assertFalse(account_email_required($this->pdo, $uid));

        unset($GLOBALS['CF_MAIL_TRANSPORT']);
        if (!mail_enabled()) $this->assertFalse(account_email_required($this->pdo, (int) $other['id']), 'sin correo no se exige');
    }

    public function testEveryEntryPointWithASessionAsksForTheConfirmedEmail(): void
    {
        $root = dirname(__DIR__);
        $guarded = ['index.php', 'lib/ajax.php', 'ajax/export.php', 'ajax/generate_statement.php'];
        foreach ($guarded as $file) {
            $this->assertStringContainsString('account_email_required(', (string) file_get_contents("$root/$file"), $file);
        }
        foreach (glob("$root/ajax/*.php") as $file) {
            // auth: aún no hay sesión; admin y admin_download: sesión de administrador, que nunca es de una persona
            if (in_array('ajax/' . basename($file), $guarded, true) || in_array(basename($file), ['auth.php', 'admin.php', 'admin_download.php'], true)) continue;
            $this->assertStringContainsString('ajax_boot(', (string) file_get_contents($file), basename($file) . ' debe usar ajax_boot');
        }
    }

    private function signup(string $username = 'nueva', string $email = 'nueva@t.test', string $password = 'Secreta123'): string
    {
        $this->assertTrue(signup_send($this->pdo, 'Persona Nueva', $username, $email, password_hash($password, PASSWORD_DEFAULT)));
        return $this->token();
    }

    private function countUsers(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    public function testTheAccountIsCreatedOnlyWhenTheEmailIsConfirmed(): void
    {
        $token = $this->signup();
        $this->assertSame(0, $this->countUsers(), 'registrarse todavía no crea la cuenta');
        $this->assertStringContainsString('/verificar?token=', $this->sent[0]['text']);
        $this->assertNotNull(signup_pending($this->pdo, $token));

        $user = signup_confirm($this->pdo, $token);
        $this->assertIsArray($user);
        $this->assertSame('nueva', $user['username']);
        $this->assertNotNull($user['email_verified_at']);
        $this->assertTrue(password_verify('Secreta123', $user['password']));
        $this->assertIsString(signup_confirm($this->pdo, $token), 'el enlace sirve una sola vez');
        $this->assertSame(1, $this->countUsers());
    }

    public function testASecondSignupDoesNotCancelTheFirstLinkAndConfirmingRemovesBoth(): void
    {
        $mine  = $this->signup('mia', 'nueva@t.test');
        $other = $this->signup('ajena', 'nueva@t.test');
        $this->assertNotNull(signup_pending($this->pdo, $mine), 'otro registro no cambia el mío por el suyo');
        $this->assertSame('mia', signup_confirm($this->pdo, $mine)['username']);
        $this->assertNull(signup_pending($this->pdo, $other));
    }

    public function testExpiredOrTakenSignupsCreateNothing(): void
    {
        $token = $this->signup();
        $this->pdo->exec('UPDATE pending_signups SET expires_at = NOW() - INTERVAL 1 MINUTE');
        $this->assertIsString(signup_confirm($this->pdo, $token));
        $this->assertSame(0, $this->countUsers());

        $token = $this->signup('repetida', 'a@t.test');
        $this->pdo->exec("INSERT INTO users (name, username, email, password) VALUES ('Antes', 'repetida', 'b@t.test', 'x')");
        $this->assertIsString(signup_confirm($this->pdo, $token));
        $this->assertSame(1, $this->countUsers());
    }

    public function testOnlyTheRightPasswordLearnsThatTheSignupIsPending(): void
    {
        $this->signup();
        $this->assertTrue(signup_awaiting($this->pdo, 'nueva', 'Secreta123'));
        $this->assertTrue(signup_awaiting($this->pdo, 'nueva@t.test', 'Secreta123'));
        $this->assertFalse(signup_awaiting($this->pdo, 'nueva', 'Otra12345'));
    }

    public function testWithoutTheSignupMigrationRegistrationStaysAsBefore(): void
    {
        $this->assertTrue(signup_confirm_available($this->pdo));
        $this->pdo->exec('DROP TABLE pending_signups');
        try {
            $this->assertFalse(signup_confirm_available($this->pdo));
            $this->assertNull(signup_pending($this->pdo, str_repeat('a', 64)));
        } finally {
            $sql = (string) file_get_contents(__DIR__ . '/../database/migrations/009_pending_signups.sql');
            $this->pdo->exec(rtrim(trim(preg_replace('/^--.*$/m', '', $sql)), ';'));
        }
    }

    /** Sin la migración 008 (o sin las tablas de sesión recordada) no se ofrece nada y borrar la cuenta sigue funcionando. */
    public function testEverythingElseWorksBeforeTheMigrationIsRun(): void
    {
        $u = $this->user();
        $this->pdo->exec('DROP TABLE email_tokens');
        $this->pdo->exec('DROP TABLE remember_tokens');
        try {
            $this->assertFalse(account_email_available($this->pdo));
            $this->assertTrue(user_purge($this->pdo, (int) $u['id']));
        } finally {
            preg_match('/CREATE TABLE IF NOT EXISTS email_tokens.*?;/s', (string) file_get_contents(__DIR__ . '/../database/migrations/008_account_email.sql'), $m);
            $this->pdo->exec(rtrim($m[0], ';'));
            remember_ensure_table($this->pdo);
        }
    }

    public function testLocalLinksPointToTheSiteBeingBrowsed(): void
    {
        $server = $_SERVER;
        try {
            $_SERVER['REMOTE_ADDR'] = '::1';
            $_SERVER['HTTP_HOST']   = 'localhost:8000';
            $this->assertSame('http://localhost:8000/verificar?token=x', account_link('verificar?token=x'));
            $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
            $this->assertSame(site_url('verificar?token=x'), account_link('verificar?token=x'));
            $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
            $_SERVER['HTTP_HOST']   = 'otro-sitio.example';
            $this->assertSame(site_url('verificar?token=x'), account_link('verificar?token=x'));
        } finally {
            $_SERVER = $server;
        }
    }
}

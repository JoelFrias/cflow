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
        foreach ($this->sent as $mail) $this->assertStringNotContainsString('spam.example', $mail['html'] . $mail['text']);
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
}

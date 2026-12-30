<?php
/** «Errores y sugerencias» (lib/suggestions.php). El envío se sustituye por una lista en memoria. */
class SuggestionsTest extends DbTestCase
{
    private array $sent = [];
    private bool $delivers = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sent = [];
        $this->delivers = true;
        $GLOBALS['CF_MAIL_TRANSPORT'] = function (string $to, string $subject, string $html, string $text, string $replyTo): bool {
            $this->sent[] = compact('subject', 'html', 'text', 'replyTo');
            return $this->delivers;
        };
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['CF_MAIL_TRANSPORT']);
    }

    private function fails(int $uid, string $type, string $message): bool
    {
        try {
            suggestion_send($this->pdo, $uid, $type, $message, 'Prueba');
            return false;
        } catch (ApiException $e) {
            return true;
        }
    }

    public function testTheMessageArrivesWithReplyToTheSenderAndEscaped(): void
    {
        $uid = $this->makeUser('sug');
        $user = $this->pdo->query("SELECT * FROM users WHERE id = $uid")->fetch();
        suggestion_send($this->pdo, $uid, 'bug', 'No guarda <b>nada</b> al pulsar', 'Safari iPhone');

        $mail = $this->sent[0];
        $this->assertStringContainsString('Error de ' . $user['username'], $mail['subject']);
        $this->assertSame($user['email'], $mail['replyTo']);
        $this->assertStringContainsString('&lt;b&gt;nada&lt;/b&gt;', $mail['html']);
        $this->assertStringContainsString('Safari iPhone', $mail['text']);
    }

    public function testBadInputSendsNothing(): void
    {
        $uid = $this->makeUser('sug');
        $this->assertTrue($this->fails($uid, 'otra', 'Un mensaje suficientemente largo'));
        $this->assertTrue($this->fails($uid, 'idea', 'corto'));
        $this->assertTrue($this->fails($uid, 'idea', str_repeat('a', SUGGESTION_MAX + 1)));
        $this->assertSame([], $this->sent);
    }

    public function testWithoutThePanelTablesAMailFailureIsReported(): void
    {
        $uid = $this->makeUser('sug');
        $this->pdo->exec('RENAME TABLE suggestions TO suggestions_aparte');
        try {
            $this->delivers = false;
            $this->assertTrue($this->fails($uid, 'idea', 'Este envío no sale del servidor'));
        } finally {
            $this->pdo->exec('RENAME TABLE suggestions_aparte TO suggestions');
        }
    }

    public function testAtMostFivePerHour(): void
    {
        $uid = $this->makeUser('sug');
        $this->delivers = false;
        $this->assertFalse($this->fails($uid, 'idea', 'No sale por correo, pero queda guardada'));
        $this->delivers = true;
        for ($i = 0; $i < 4; $i++) $this->assertFalse($this->fails($uid, 'idea', "Sugerencia número $i"));
        $this->assertTrue($this->fails($uid, 'idea', 'La sexta ya no pasa'));
        $this->assertCount(5, $this->sent);
    }
}

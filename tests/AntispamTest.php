<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../lib/antispam.php';

/** Antispam del registro: campo trampa + tiempo mínimo (lib/antispam.php). La decisión es una función pura. */
class AntispamTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private function verdict(array $post, array $session, int $min = 2): string
    {
        return antispam_verdict($post, $session, self::NOW, $min);
    }

    public function testHumanPasses(): void
    {
        $this->assertSame('ok', $this->verdict(['website' => ''], ['form_rendered_at' => self::NOW - 10]));
        $this->assertSame('ok', $this->verdict([], ['form_rendered_at' => self::NOW - 10]), 'sin el campo trampa en el POST (JS antiguo en caché) también es válido');
    }

    public function testFilledHoneypotIsABot(): void
    {
        $this->assertSame('bot', $this->verdict(['website' => 'http://spam.example'], ['form_rendered_at' => self::NOW - 60]));
        $this->assertSame('bot', $this->verdict(['website' => 'x'], []), 'el honeypot manda aunque tampoco haya sesión');
    }

    public function testWhitespaceOnlyHoneypotIsNotABot(): void
    {
        $this->assertSame('ok', $this->verdict(['website' => '   '], ['form_rendered_at' => self::NOW - 5]), 'un autocompletado raro con espacios no debe bloquear a una persona');
    }

    public function testDirectPostWithoutRenderingTheFormIsRejected(): void
    {
        $this->assertSame('missing', $this->verdict(['website' => ''], []));
    }

    public function testTooFastIsRejectedAndTheLimitIsInclusive(): void
    {
        $this->assertSame('too_fast', $this->verdict([], ['form_rendered_at' => self::NOW]));
        $this->assertSame('too_fast', $this->verdict([], ['form_rendered_at' => self::NOW - 1]));
        $this->assertSame('ok', $this->verdict([], ['form_rendered_at' => self::NOW - 2]), 'justo en el mínimo ya pasa');
    }

    public function testMinimumIsConfigurable(): void
    {
        $this->assertSame('ok', $this->verdict([], ['form_rendered_at' => self::NOW], 0));
        $this->assertSame('too_fast', $this->verdict([], ['form_rendered_at' => self::NOW - 4], 5));
    }

    public function testExpiredForm(): void
    {
        $this->assertSame('ok', $this->verdict([], ['form_rendered_at' => self::NOW - ANTISPAM_MAX_SECONDS]));
        $this->assertSame('expired', $this->verdict([], ['form_rendered_at' => self::NOW - ANTISPAM_MAX_SECONDS - 1]));
    }

    public function testTamperedTimestampsAreRejected(): void
    {
        $this->assertSame('missing', $this->verdict([], ['form_rendered_at' => self::NOW + 500]), 'fecha en el futuro');
        $this->assertSame('missing', $this->verdict([], ['form_rendered_at' => 0]));
        $this->assertSame('missing', $this->verdict([], ['form_rendered_at' => -5]));
        $this->assertSame('missing', $this->verdict([], ['form_rendered_at' => (string) (self::NOW - 10)]), 'solo se acepta un entero que puso el servidor');
        $this->assertSame('missing', $this->verdict([], ['form_rendered_at' => null]));
    }

    public function testMessagesAreInSpanishAndDifferByCause(): void
    {
        $this->assertStringContainsString('rápido', antispam_message('too_fast'));
        $this->assertStringContainsString('caducó', antispam_message('expired'));
        $this->assertStringContainsString('caducó', antispam_message('missing'));
    }

    public function testStampStoresTheCurrentTimeInTheSession(): void
    {
        $saved = $_SESSION ?? [];
        $_SESSION = [];
        try {
            $before = time();
            antispam_stamp();
            $this->assertIsInt($_SESSION['form_rendered_at']);
            $this->assertGreaterThanOrEqual($before, $_SESSION['form_rendered_at']);
            $this->assertLessThanOrEqual(time(), $_SESSION['form_rendered_at']);
        } finally {
            $_SESSION = $saved;
        }
    }

    public function testRegisterEndpointAndFormUseTheAntispam(): void
    {
        $auth = file_get_contents(__DIR__ . '/../ajax/auth.php');
        $this->assertStringContainsString('antispam_verdict(', $auth, 'el registro debe consultar el antispam');
        $this->assertLessThan(strpos($auth, 'INSERT INTO users'), strpos($auth, 'antispam_verdict('), 'el antispam va ANTES de crear la cuenta');
        $this->assertStringContainsString("'accept_terms'", $auth, 'el servidor exige aceptar los términos');
        $index = file_get_contents(__DIR__ . '/../index.php');
        $this->assertStringContainsString('antispam_stamp()', $index, 'index.php anota cuándo se pintó el formulario');
        $this->assertStringContainsString('name="' . ANTISPAM_FIELD . '"', $index, 'el campo trampa está en el formulario');
        $this->assertMatchesRegularExpression('/class="auth-hp"[^>]*aria-hidden="true"/', $index, 'el campo trampa está oculto para lectores de pantalla');
        $this->assertMatchesRegularExpression('/tabindex="-1"[^>]*autocomplete="off"|autocomplete="off"[^>]*tabindex="-1"/', $index);
        $js = file_get_contents(__DIR__ . '/../assets/js/auth.js');
        $this->assertStringContainsString("'website'", $js);
        $this->assertStringContainsString("'accept_terms'", $js);
    }
}

<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../lib/site.php';

/** lib/site.php: configuración pública, redirección HTTPS, metadatos SEO y aviso de cookies. */
class SiteTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__);
    }

    private function capture(callable $fn): string
    {
        ob_start();
        try { $fn(); } finally { $out = (string) ob_get_clean(); }
        return $out;
    }

    // ── Secretos fuera del navegador ──────────────────────────────────────────────

    public function testSiteEnvRefusesAnyKeyOutsideTheWhitelist(): void
    {
        foreach (['DB_PASS' => 'topsecret', 'DB_USER' => 'root', 'FTP_PASSWORD' => 'ftp-secret', 'APP_KEY' => 'k'] as $k => $v) {
            putenv("$k=$v");
            try {
                $this->assertSame('por-defecto', site_env($k, 'por-defecto'), "{$k} no debe poder leerse desde lib/site.php");
            } finally {
                putenv($k);
            }
        }
    }

    public function testWhitelistHasOnlyPublicValues(): void
    {
        foreach (SITE_PUBLIC_KEYS as $k) {
            $this->assertDoesNotMatchRegularExpression('/PASS|SECRET|TOKEN|PRIVATE|(^|_)KEY$|^DB_|^FTP_/i', $k, "«{$k}» parece un secreto: no puede estar en la lista pública");
        }
    }

    public function testEverySiteEnvCallInTheProjectUsesAWhitelistedKey(): void
    {
        $bad = [];
        foreach ($this->projectPhpFiles() as $rel) {
            if (preg_match_all('/\bsite_env\(\s*[\'"]([A-Za-z0-9_]+)[\'"]/', (string) file_get_contents(self::$root . '/' . $rel), $m)) {
                foreach ($m[1] as $key) if (!in_array($key, SITE_PUBLIC_KEYS, true)) $bad[] = "{$rel} → {$key}";
            }
        }
        $this->assertSame([], $bad, 'site_env() pide claves fuera de la lista pública:' . "\n" . implode("\n", $bad));
    }

    /** @return string[] */
    private function projectPhpFiles(): array
    {
        $out = [];
        foreach (['', 'ajax/', 'lib/', 'views/', 'views/modules/', 'pages/', 'pages/errors/'] as $d) {
            foreach (glob(self::$root . '/' . $d . '*.php') as $f) $out[] = $d . basename($f);
        }
        return $out;
    }

    // ── Validación de lo que viene de .env ────────────────────────────────────────

    public function testBaseUrlNormalization(): void
    {
        $this->assertSame('https://cflow.xo.je', site_normalize_base_url('https://cflow.xo.je/'));
        $this->assertSame('https://cflow.xo.je', site_normalize_base_url('  https://cflow.xo.je///  '));
        $this->assertSame('http://localhost:8099', site_normalize_base_url('http://localhost:8099'));
        foreach (['', 'javascript:alert(1)', 'https://evil.com/ruta', 'https://a b.com', 'ftp://x.com', 'https://x.com?y=1', 'https://x.com"><script>', '//x.com'] as $bad) {
            $this->assertSame(SITE_DEFAULT_URL, site_normalize_base_url($bad), "«{$bad}» no es una dirección base válida");
        }
    }

    public function testAnalyticsIdNormalization(): void
    {
        $this->assertSame('G-ABC123DEF4', site_normalize_ga_id(' g-abc123def4 '));
        foreach (['', 'G-', 'G-123', 'UA-12345678-1', 'G-ABC"><script>', 'GTM-ABCDE12', 'G-ABC123DEF4567890'] as $bad) {
            $this->assertSame('', site_normalize_ga_id($bad), "«{$bad}» no es un ID de medición válido");
        }
    }

    public function testContactEmailMustBeValid(): void
    {
        // site_contact_email() solo devuelve correos válidos; sin configurar devuelve ''
        $e = site_contact_email();
        $this->assertTrue($e === '' || filter_var($e, FILTER_VALIDATE_EMAIL) !== false);
    }

    // ── HTTPS obligatorio ─────────────────────────────────────────────────────────

    public function testPlainHttpIsRedirectedToHttps(): void
    {
        $this->assertSame('https://cflow.xo.je/index.php?module=cards', cf_https_redirect_target(['HTTP_HOST' => 'cflow.xo.je', 'REQUEST_URI' => '/index.php?module=cards']));
        $this->assertSame('https://cflow.xo.je/', cf_https_redirect_target(['HTTP_HOST' => 'CFlow.XO.je', 'REQUEST_URI' => '/']), 'el host se normaliza a minúsculas');
        $this->assertSame('https://cflow.xo.je/', cf_https_redirect_target(['HTTP_HOST' => 'cflow.xo.je', 'HTTPS' => 'off', 'REQUEST_URI' => '/']), 'HTTPS=off cuenta como http');
    }

    public function testNoRedirectWhenAlreadyHttpsSoThereCanBeNoLoop(): void
    {
        $this->assertNull(cf_https_redirect_target(['HTTP_HOST' => 'cflow.xo.je', 'HTTPS' => 'on', 'REQUEST_URI' => '/']));
        $this->assertNull(cf_https_redirect_target(['HTTP_HOST' => 'cflow.xo.je', 'HTTPS' => '1', 'REQUEST_URI' => '/']));
        $this->assertNull(cf_https_redirect_target(['HTTP_HOST' => 'cflow.xo.je', 'HTTP_X_FORWARDED_PROTO' => 'https', 'REQUEST_URI' => '/']), 'detrás de un proxy que termina el TLS');
        $this->assertNull(cf_https_redirect_target(['HTTP_HOST' => 'cflow.xo.je', 'HTTP_X_FORWARDED_PROTO' => 'HTTPS', 'REQUEST_URI' => '/']), 'sin distinguir mayúsculas');
    }

    public function testNoRedirectInLocalDevelopment(): void
    {
        foreach (['localhost', 'localhost:8099', '127.0.0.1:8099', '127.0.0.1', '[::1]:8080'] as $host) {
            $this->assertNull(cf_https_redirect_target(['HTTP_HOST' => $host, 'REQUEST_URI' => '/']), $host);
        }
    }

    public function testRedirectNeverReflectsAnAttackerControlledTarget(): void
    {
        $base = (string) parse_url(SITE_DEFAULT_URL, PHP_URL_HOST);
        // Host con caracteres raros / puerto: no se refleja, se usa el del sitio
        $this->assertSame("https://$base/", cf_https_redirect_target(['HTTP_HOST' => 'evil.com:99999/x', 'REQUEST_URI' => '/']));
        $this->assertSame("https://$base/", cf_https_redirect_target(['HTTP_HOST' => "a.com\r\nSet-Cookie: x=1", 'REQUEST_URI' => '/']));
        // REQUEST_URI que empieza por // no puede convertirse en https://host//otro-sitio ni en redirección abierta
        $this->assertSame('https://cflow.xo.je/', cf_https_redirect_target(['HTTP_HOST' => 'cflow.xo.je', 'REQUEST_URI' => '//evil.com/x']));
        $this->assertSame('https://cflow.xo.je/', cf_https_redirect_target(['HTTP_HOST' => 'cflow.xo.je', 'REQUEST_URI' => 'evil.com']));
        $this->assertSame('https://cflow.xo.je/', cf_https_redirect_target(['HTTP_HOST' => 'cflow.xo.je', 'REQUEST_URI' => '']));
    }

    public function testSessionBootstrapUsesTheRedirectBeforeStartingTheSession(): void
    {
        $s = (string) file_get_contents(self::$root . '/lib/session.php');
        $this->assertStringContainsString('cf_https_redirect_target(', $s);
        $this->assertLessThan(strpos($s, 'session_start();'), strpos($s, 'cf_https_redirect_target('), 'la redirección va antes de abrir la sesión (no se crean cookies por http)');
    }

    // ── Metadatos SEO ─────────────────────────────────────────────────────────────

    public function testHeadOfAPublicPage(): void
    {
        $html = $this->capture(fn() => site_head(['title' => 'Política de privacidad · CFlow', 'description' => 'Qué datos guarda CFlow.', 'path' => 'privacidad.php']));
        $this->assertStringContainsString('<title>Política de privacidad · CFlow</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="Qué datos guarda CFlow.">', $html);
        $this->assertStringContainsString('<meta name="robots" content="index,follow">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="' . site_base_url() . '/privacidad.php">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="' . site_base_url() . '/privacidad.php">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="' . site_base_url() . '/assets/img/og-image.jpg">', $html);
        $this->assertStringContainsString('<meta property="og:image:width" content="1200">', $html);
        $this->assertStringContainsString('<meta property="og:locale" content="es_DO">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
        $this->assertMatchesRegularExpression('/<meta property="og:image:alt" content="[^"]{10,}">/', $html, 'la imagen para compartir lleva texto alternativo');
        $this->assertStringContainsString('<meta name="theme-color" content="#1a1a2e">', $html);
        $this->assertStringContainsString('rel="manifest" href="/assets/site.webmanifest" crossorigin="use-credentials"', $html, 'sin credenciales, InfinityFree devuelve su página de desafío en vez del JSON');
        $this->assertStringContainsString('rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png"', $html);
        $this->assertStringContainsString('href="/assets/img/icon.svg"', $html);
    }

    public function testHomeCanonicalIsTheRootWithoutIndexPhp(): void
    {
        $html = $this->capture(fn() => site_head(['path' => '']));
        $this->assertStringContainsString('<link rel="canonical" href="' . site_base_url() . '/">', $html);
        $this->assertStringContainsString('<title>' . SITE_TITLE . '</title>', $html);
    }

    public function testPrivateAreaIsNotIndexedNorShared(): void
    {
        $html = $this->capture(fn() => site_head(['title' => 'CFlow - Inicio', 'robots' => 'noindex,nofollow', 'path' => null]));
        $this->assertStringContainsString('<meta name="robots" content="noindex,nofollow">', $html);
        $this->assertStringNotContainsString('rel="canonical"', $html);
        $this->assertStringNotContainsString('og:', $html);
        $this->assertStringNotContainsString('twitter:', $html);
        $this->assertStringContainsString('rel="icon"', $html, 'la pestaña de la aplicación sí lleva icono');
    }

    public function testTitleAndDescriptionAreEscaped(): void
    {
        $html = $this->capture(fn() => site_head(['title' => 'A "B" <script>', 'description' => "Quote\" and <b>tag</b> & 'apos'", 'path' => 'x.php']));
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>tag', $html);
        $this->assertStringContainsString('A &quot;B&quot; &lt;script&gt;', $html);
    }

    public function testDefaultTitleAndDescriptionHaveSearchEngineFriendlyLengths(): void
    {
        $this->assertLessThanOrEqual(60, mb_strlen(SITE_TITLE), 'Google corta los títulos a ~60 caracteres');
        $this->assertGreaterThanOrEqual(15, mb_strlen(SITE_TITLE));
        $this->assertLessThanOrEqual(160, mb_strlen(SITE_DESCRIPTION), 'Google corta las descripciones a ~160');
        $this->assertGreaterThanOrEqual(70, mb_strlen(SITE_DESCRIPTION));
    }

    public function testGoogleSiteVerificationOnlyAcceptsPlainTokens(): void
    {
        $src = (string) file_get_contents(self::$root . '/lib/site.php');
        $this->assertStringContainsString("preg_match('/^[A-Za-z0-9_-]{20,100}\$/', \$verify)", $src);
    }

    // ── Aviso de cookies y analítica ──────────────────────────────────────────────

    public function testBannerWithoutAnalyticsOnlyInforms(): void
    {
        $html = $this->capture(fn() => site_consent(''));
        $this->assertStringContainsString('id="cf-cookie-banner"', $html);
        $this->assertStringContainsString('role="region"', $html);
        $this->assertStringContainsString('hidden', $html, 'empieza oculto: consent.js lo muestra solo si no hay decisión guardada');
        $this->assertStringContainsString('Entendido', $html);
        $this->assertStringNotContainsString('Aceptar analítica', $html);
        $this->assertStringContainsString('href="/privacidad.php#cookies"', $html);
        $this->assertStringNotContainsString('googletagmanager', $html, 'sin ID configurado no hay referencia a Google');
        $cfg = $this->bannerConfig($html);
        $this->assertSame('', $cfg['ga']);
    }

    public function testBannerWithAnalyticsAsksForConsentAndNeverLoadsGoogleItself(): void
    {
        $html = $this->capture(fn() => site_consent('g-abc123def4'));
        $this->assertStringContainsString('data-cf-consent="granted"', $html);
        $this->assertStringContainsString('data-cf-consent="denied"', $html);
        $this->assertStringContainsString('Aceptar analítica', $html);
        $this->assertStringContainsString('Solo esenciales', $html);
        $this->assertStringNotContainsString('googletagmanager', $html, 'el script de Google lo inyecta consent.js SOLO tras aceptar');
        $this->assertStringNotContainsString('<script async', $html);
        $this->assertSame('G-ABC123DEF4', $this->bannerConfig($html)['ga']);
    }

    public function testInvalidAnalyticsIdIsDiscarded(): void
    {
        $html = $this->capture(fn() => site_consent('"></script><script>alert(1)</script>'));
        $this->assertSame('', $this->bannerConfig($html)['ga']);
        $this->assertStringNotContainsString('alert(1)', $html);
    }

    public function testConsentScriptOnlyLoadsGoogleAfterConsent(): void
    {
        $js = (string) file_get_contents(self::$root . '/assets/js/consent.js');
        $code = preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m', '#\s//[^\n]*#'], '', $js);   // sin comentarios
        $this->assertStringContainsString("'granted'", $js);
        // gtag.js se descarga únicamente dentro de loadAnalytics(), que solo se llama con consentimiento
        $this->assertSame(1, substr_count($js, 'googletagmanager.com'));
        $this->assertGreaterThan(strpos($js, 'function loadAnalytics'), strpos($js, 'googletagmanager.com'));
        $this->assertLessThan(strpos($js, 'function stopAnalytics'), strpos($js, 'googletagmanager.com'));
        $this->assertStringContainsString("saved === 'granted'", $js);
        // nunca se envían ids de usuario, montos ni correo
        $this->assertDoesNotMatchRegularExpression('/user_id|userId|email|amount|monto|balance/i', $code);
        $this->assertStringContainsString('allow_ad_personalization_signals: false', $js);
    }

    public function testLegalLinksIncludePrivacyTermsAndCookiePreferences(): void
    {
        $html = site_legal_links();
        $this->assertStringContainsString('href="/privacidad.php"', $html);
        $this->assertStringContainsString('href="/terminos.php"', $html);
        $this->assertStringContainsString('data-cf-cookie-prefs', $html);
        $this->assertStringContainsString('aria-label="Información legal"', $html);
    }

    /** @return array{ga:string,privacy:string} */
    private function bannerConfig(string $html): array
    {
        $this->assertSame(1, preg_match('#<script id="cf-site-config" type="application/json">(.*?)</script>#s', $html, $m), 'falta la configuración JSON');
        $cfg = json_decode($m[1], true);
        $this->assertIsArray($cfg, 'la configuración debe ser JSON válido');
        return $cfg;
    }
}

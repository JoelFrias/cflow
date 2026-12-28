<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../lib/site.php';

/**
 * Archivos y páginas que ven buscadores, redes sociales y navegadores: robots.txt, sitemap.xml, manifiesto,
 * iconos, imagen para compartir, páginas legales y de error, textos alternativos y reglas de .htaccess.
 */
class SeoFilesTest extends TestCase
{
    private static string $root;
    /** Páginas que se renderizan de verdad (php CLI) para comprobar su HTML. */
    private const PAGES = ['pages/privacidad.php', 'pages/terminos.php', 'pages/errors/404.php', 'pages/errors/403.php', 'pages/errors/500.php'];

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__);
    }

    private function path(string $rel): string
    {
        return self::$root . '/' . $rel;
    }

    private function render(string $page): string
    {
        $out = shell_exec('cd ' . escapeshellarg(self::$root) . ' && ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($page) . ' 2>&1');
        $this->assertIsString($out);
        return $out;
    }

    // ── robots.txt y sitemap.xml ──────────────────────────────────────────────────

    public function testRobotsTxt(): void
    {
        $t = file_get_contents($this->path('robots.txt'));
        $this->assertStringContainsString('User-agent: *', $t);
        $this->assertStringContainsString('Sitemap: ' . SITE_DEFAULT_URL . '/sitemap.xml', $t);
        foreach (['/ajax/', '/views/', '/pages/', '/logout.php', '/deploy-check.php', '/*?module='] as $private) {
            $this->assertStringContainsString("Disallow: $private", $t, "robots.txt debe bloquear $private");
        }
        foreach (['/privacidad.php', '/terminos.php', '/assets/'] as $open) {
            $this->assertStringContainsString("Allow: $open", $t, "robots.txt debe permitir $open (el CSS/JS tiene que poder leerse para indexar bien)");
            $this->assertStringNotContainsString("Disallow: $open", $t);
        }
        $this->assertStringNotContainsString("Disallow: /\n", $t, 'no debe bloquear todo el sitio');
    }

    public function testSitemapListsExactlyThePublicPages(): void
    {
        $xml = simplexml_load_file($this->path('sitemap.xml'));
        $this->assertNotFalse($xml, 'sitemap.xml debe ser XML válido');
        $locs = [];
        foreach ($xml->url as $u) {
            $loc = (string) $u->loc;
            $this->assertStringStartsWith(SITE_DEFAULT_URL . '/', $loc);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $u->lastmod, "lastmod de $loc");
            $locs[] = substr($loc, strlen(SITE_DEFAULT_URL) + 1);
        }
        $expected = array_keys(SITE_PUBLIC_PAGES);
        sort($locs); sort($expected);
        $this->assertSame($expected, $locs, 'sitemap.xml y SITE_PUBLIC_PAGES deben coincidir');
        foreach ($locs as $rel) $this->assertFileExists($this->path($rel === '' ? 'index.php' : "pages/$rel"), "el sitemap lista «{$rel}» pero no existe");
    }

    public function testPublicPagesAreNotBlockedInRobots(): void
    {
        $t = (string) file_get_contents($this->path('robots.txt'));
        foreach (SITE_PUBLIC_PAGES as $rel => $_) {
            if ($rel === '') continue;
            $this->assertDoesNotMatchRegularExpression('#^Disallow:\s*/' . preg_quote($rel, '#') . '#m', $t, $rel);
        }
    }

    // ── Iconos, manifiesto e imagen para compartir ────────────────────────────────

    public function testManifestIconsExistAndHaveTheDeclaredSize(): void
    {
        $m = json_decode((string) file_get_contents($this->path('assets/site.webmanifest')), true);
        $this->assertIsArray($m, 'site.webmanifest debe ser JSON válido');
        foreach (['name', 'short_name', 'start_url', 'display', 'theme_color', 'background_color', 'icons'] as $k) $this->assertArrayHasKey($k, $m);
        $this->assertSame('/', $m['start_url']);
        $purposes = [];
        foreach ($m['icons'] as $icon) {
            $file = $this->path(ltrim($icon['src'], '/'));
            $this->assertFileExists($file, $icon['src']);
            [$w, $h] = getimagesize($file);
            $this->assertSame($icon['sizes'], "{$w}x{$h}", $icon['src']);
            $purposes[] = $icon['purpose'] ?? 'any';
        }
        $this->assertContains('maskable', $purposes, 'hace falta un icono «maskable» para Android');
        $this->assertContains('any', $purposes);
        $this->assertContains('512x512', array_column($m['icons'], 'sizes'));
        $this->assertContains('192x192', array_column($m['icons'], 'sizes'));
    }

    public function testFaviconIcoHasSeveralSizes(): void
    {
        $b = (string) file_get_contents($this->path('assets/img/favicon.ico'));
        [, $type, $count] = array_values(unpack('v3', substr($b, 0, 6)));
        $this->assertSame(1, $type, 'no es un .ico');
        $this->assertGreaterThanOrEqual(2, $count);
        $sizes = [];
        for ($i = 0; $i < $count; $i++) $sizes[] = ord($b[6 + 16 * $i]) ?: 256;
        $this->assertContains(16, $sizes);
        $this->assertContains(32, $sizes);
    }

    public function testShareImageHasTheRightFormat(): void
    {
        $f = $this->path('assets/img/og-image.jpg');
        $info = getimagesize($f);
        $this->assertSame([1200, 630], [$info[0], $info[1]], 'Open Graph recomienda 1200×630');
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertLessThan(300 * 1024, filesize($f), 'WhatsApp/Facebook ignoran imágenes de más de ~300 KB');
    }

    public function testIconFilesAndSizes(): void
    {
        foreach (['apple-touch-icon.png' => [180, 180], 'favicon-32.png' => [32, 32], 'icon-192.png' => [192, 192], 'icon-512.png' => [512, 512], 'icon-maskable-512.png' => [512, 512]] as $file => $dim) {
            $info = getimagesize($this->path("assets/img/$file"));
            $this->assertSame($dim, [$info[0], $info[1]], $file);
            $this->assertSame(IMAGETYPE_PNG, $info[2], $file);
        }
        $svg = simplexml_load_file($this->path('assets/img/icon.svg'));
        $this->assertNotFalse($svg, 'icon.svg debe ser XML válido');
        $this->assertSame('CFlow', (string) $svg->title, 'el SVG lleva <title> (texto alternativo)');
    }

    public function testEveryIconReferencedByTheHeadExists(): void
    {
        ob_start(); site_icons(); $html = (string) ob_get_clean();
        $this->assertGreaterThanOrEqual(4, preg_match_all('#(?:href)="(/[^"]+)"#', $html, $m));
        foreach ($m[1] as $href) $this->assertFileExists($this->path(ltrim($href, '/')), $href);
    }

    public function testImagesAreCompressed(): void
    {
        $heavy = [];
        foreach (glob($this->path('assets/img/*')) as $f) {
            $limit = str_ends_with($f, '.webp') ? 100 * 1024 : 300 * 1024;
            if (is_file($f) && filesize($f) > $limit) $heavy[] = basename($f) . ' (' . round(filesize($f) / 1024) . ' KB)';
        }
        $this->assertSame([], $heavy, 'imágenes demasiado pesadas: comprímelas (WebP/JPEG) antes de subirlas');
        $this->assertFileExists($this->path('assets/img/login-bg.webp'));
        $css = (string) file_get_contents($this->path('assets/css/auth.css'));
        $this->assertStringNotContainsString('unsplash.com', $css, 'el fondo se aloja en el propio sitio (más rápido y sin enviar la IP del visitante a un tercero)');
    }

    // ── Páginas públicas y de error (renderizadas) ────────────────────────────────

    public function testPagesRenderWithTitleDescriptionAndLanguage(): void
    {
        foreach (self::PAGES as $page) {
            $h = $this->render($page);
            $this->assertStringContainsString('<html lang="es">', $h, $page);
            $this->assertSame(1, preg_match('#<title>([^<]+)</title>#', $h, $t), "$page: falta <title>");
            $this->assertLessThanOrEqual(65, mb_strlen(html_entity_decode($t[1])), "$page: título demasiado largo");
            $this->assertSame(1, preg_match('#<meta name="description" content="([^"]+)"#', $h, $d), "$page: falta la descripción");
            $this->assertGreaterThanOrEqual(30, mb_strlen(html_entity_decode($d[1])), "$page: descripción muy corta");
            $this->assertLessThanOrEqual(170, mb_strlen(html_entity_decode($d[1])), "$page: descripción muy larga");
            $this->assertSame(1, substr_count($h, '<h1'), "$page: debe tener exactamente un <h1>");
            $this->assertStringContainsString('id="cf-cookie-banner"', $h, "$page: sin aviso de cookies");
            $this->assertStringContainsString('href="/privacidad.php"', $h, "$page: sin enlace a privacidad");
            $this->assertStringContainsString('name="viewport"', $h);
        }
    }

    public function testLegalPagesAreIndexableWithCanonicalAndSocialTags(): void
    {
        foreach (['pages/privacidad.php', 'pages/terminos.php'] as $page) {
            $h = $this->render($page);
            $this->assertStringContainsString('<meta name="robots" content="index,follow">', $h, $page);
            $this->assertStringContainsString('<link rel="canonical" href="' . site_base_url() . '/' . basename($page) . '">', $h, $page);
            foreach (['og:title', 'og:description', 'og:image', 'og:url', 'twitter:card'] as $tag) $this->assertStringContainsString($tag, $h, "$page sin $tag");
        }
    }

    public function testErrorPagesAreNotIndexableAndHaveNoCanonical(): void
    {
        foreach (['pages/errors/404.php', 'pages/errors/403.php', 'pages/errors/500.php'] as $page) {
            $h = $this->render($page);
            $this->assertStringContainsString('<meta name="robots" content="noindex,nofollow">', $h, $page);
            $this->assertStringNotContainsString('rel="canonical"', $h, $page);
            $this->assertStringNotContainsString('og:title', $h, $page);
            $this->assertStringContainsString('href="/"', $h, "$page: debe ofrecer volver al inicio");
        }
        $this->assertStringContainsString('No encontramos esa página', $this->render('pages/errors/404.php'));
        $this->assertStringContainsString('Acceso denegado', $this->render('pages/errors/403.php'));
        $this->assertStringContainsString('Algo salió mal', $this->render('pages/errors/500.php'));
    }

    public function testErrorPagesUseRootRelativeAssetsSoTheyWorkUnderAnyUrl(): void
    {
        foreach (['pages/errors/404.php', 'pages/errors/403.php', 'pages/errors/500.php'] as $page) {
            $h = $this->render($page);
            preg_match_all('~(?:href|src)="([^"\#]+)"~', $h, $m);
            foreach ($m[1] as $url) {
                if (preg_match('~^(https?:|mailto:|/|\#)~', $url)) continue;
                $this->fail("$page: la URL relativa «$url» se rompería bajo /otra/ruta/que/no/existe");
            }
        }
    }

    public function testErrorPagesDoNotNeedTheDatabase(): void
    {
        foreach (['pages/errors/404.php', 'pages/errors/403.php', 'pages/errors/500.php', 'lib/public_page.php', 'lib/site.php'] as $f) {
            $src = (string) file_get_contents($this->path($f));
            $this->assertDoesNotMatchRegularExpression('~require(_once)?\s+[^;]*(database|session)\.php|new\s+PDO|session_start\s*\(~', $src, "{$f} no debe depender de la base de datos ni de la sesión (la 500 puede ser justo por la base de datos)");
        }
    }

    public function testPrivacyPolicyMentionsWhatTheAppReallyDoes(): void
    {
        $h = $this->render('pages/privacidad.php');
        foreach (['PHPSESSID', 'cf-theme', 'cf-consent', '172-13', 'InfinityFree', 'jsDelivr', 'No vendemos tus datos', 'contraseña se guarda cifrada', 'acceso', 'supresión'] as $needle) {
            $this->assertStringContainsString($needle, $h, "la política de privacidad debe mencionar «{$needle}»");
        }
        $this->assertStringContainsString('id="cookies"', $h, 'el aviso de cookies enlaza a #cookies');
        // la supresión es autoservicio (botón en Mi Perfil): los textos legales deben describirlo, no pedir un correo
        $this->assertStringContainsString('Eliminar mi cuenta de CFlow', $h, 'la política debe decir dónde está el botón de eliminar la cuenta');
        $this->assertStringContainsString('de forma definitiva', $h);
        $this->assertStringContainsString('copias de seguridad', $h, 'hay que ser honesto: el proveedor de alojamiento puede conservar copias');
        $terms = $this->render('pages/terminos.php');
        $this->assertStringContainsString('Eliminar mi cuenta de CFlow', $terms, 'los términos deben apuntar al botón de eliminar la cuenta');
        $this->assertStringNotContainsString('pedir la eliminación', $terms, 'el método antiguo (pedirlo por correo) ya no es el principal');
        $this->assertStringNotContainsString('unsplash', strtolower($h));
    }

    public function testNoImageWithoutAlt(): void
    {
        $missing = [];
        $files = array_merge(['index.php', 'pages/logout.php'], array_map(fn($f) => 'views/' . basename($f), glob($this->path('views/*.php'))),
            array_map(fn($f) => 'views/modules/' . basename($f), glob($this->path('views/modules/*.php'))),
            array_map(fn($f) => 'assets/js/modules/' . basename($f), glob($this->path('assets/js/modules/*.js'))),
            ['assets/js/auth.js', 'assets/js/layout.js', 'assets/js/core.js', 'assets/js/cflow-ui.js', 'lib/public_page.php', 'lib/site.php'] + self::PAGES);
        foreach (array_merge($files, self::PAGES) as $rel) {
            $src = (string) @file_get_contents($this->path($rel));
            if (preg_match_all('/<img\b[^>]*>/i', $src, $m)) {
                foreach ($m[0] as $tag) if (!preg_match('/\balt\s*=/i', $tag)) $missing[] = "$rel: " . substr($tag, 0, 80);
            }
        }
        $this->assertSame([], $missing, "imágenes sin atributo alt:\n" . implode("\n", $missing));
    }

    // ── .htaccess ─────────────────────────────────────────────────────────────────

    public function testHtaccessErrorDocumentsPointToExistingPages(): void
    {
        $h = (string) file_get_contents($this->path('.htaccess'));
        foreach ([403, 404, 500] as $code) {
            $this->assertSame(1, preg_match('#^ErrorDocument ' . $code . ' (/\S+)$#m', $h, $m), "falta ErrorDocument $code");
            $this->assertFileExists($this->path(ltrim($m[1], '/')));
        }
    }

    /**
     * Una regla del tipo «si NO es https, redirige» produce un bucle infinito (el sitio queda caído) cuando hay un
     * proxy delante que termina el TLS. La redirección de .htaccess solo puede ser «en positivo».
     */
    public function testHtaccessHttpsRuleCannotLoop(): void
    {
        $h = (string) file_get_contents($this->path('.htaccess'));
        $this->assertStringContainsString('RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]', $h);
        $this->assertDoesNotMatchRegularExpression('/RewriteCond\s+%\{HTTPS\}/i', $h, 'no condiciones sobre %{HTTPS}: detrás de un proxy siempre dice «off»');
        $this->assertDoesNotMatchRegularExpression('/RewriteCond\s+%\{SERVER_PORT\}/i', $h);
        $this->assertDoesNotMatchRegularExpression('/RewriteCond\s+\S+\s+!=?\s*https/i', $h, 'condiciones negativas sobre https = riesgo de bucle');
        $this->assertDoesNotMatchRegularExpression('/RewriteCond\s+%\{HTTP:X-Forwarded-Proto\}\s+!/i', $h);
        $this->assertStringContainsString('RewriteCond %{HTTP:X-Forwarded-Proto} =http [OR]', $h);
        $this->assertStringContainsString('RewriteCond %{HTTP_HOST} !^(localhost|127', $h, 'en local no se redirige');
        // todo RewriteCond con comillas es sospechoso: ya provocó un error 500 global (Apache: «bad flag delimiters»)
        $this->assertDoesNotMatchRegularExpression('/^\s*RewriteCond\s+\S+\s+"[^"]*"[^"\s]/m', $h, 'comillas mal cerradas en un RewriteCond (error 500 en todo el sitio)');
    }

    public function testHtaccessStillBlocksInternalFoldersAndSecrets(): void
    {
        $h = (string) file_get_contents($this->path('.htaccess'));
        foreach (['config', 'lib', 'third_party', 'views', 'docs', 'bin', 'tests', 'vendor'] as $dir) {
            $this->assertMatchesRegularExpression('#^RedirectMatch 403 \^/\([^)]*\b' . $dir . '\b#m', $h, $dir);
        }
        $this->assertStringContainsString('\.env', $h);
        $this->assertStringContainsString('Options -Indexes', $h);
    }
}

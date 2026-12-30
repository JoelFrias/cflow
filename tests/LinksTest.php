<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../lib/view.php';

/**
 * Enlaces rotos (análisis estático): cada href/src/action/url() local, cada ?module=… y cada ancla #sección que
 * aparece en plantillas, JS y CSS debe apuntar a algo que existe — y no a una carpeta que .htaccess bloquea.
 * El recorrido real del sitio en un navegador está en tests/e2e/links.js.
 */
class LinksTest extends TestCase
{
    private static string $root;
    private const BLOCKED = ['config', 'database', 'lib', 'libs', 'third_party', 'views', 'docs', 'bin', 'tests', 'vendor', 'logs'];

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__);
    }

    /** @return string[] plantillas HTML (PHP) y JS que generan marcado */
    private function markupFiles(): array
    {
        $out = ['index.php', 'pages/logout.php', 'pages/admin.php', 'pages/errors/404.php', 'pages/errors/403.php', 'pages/errors/500.php', 'pages/privacidad.php', 'pages/terminos.php', 'lib/site.php', 'lib/public_page.php'];
        foreach (['views', 'views/modules', 'views/admin'] as $d) foreach (glob(self::$root . "/$d/*.php") as $f) $out[] = "$d/" . basename($f);
        foreach (['assets/js', 'assets/js/modules', 'assets/js/admin'] as $d) foreach (glob(self::$root . "/$d/*.js") as $f) $out[] = "$d/" . basename($f);
        return $out;
    }

    /** Archivo que sirve una ruta pública (las de CF_PAGE_URLS van sin «.php» y están en pages/). */
    private function file(string $path): string
    {
        return in_array($path, CF_PAGE_URLS, true) ? "pages/$path.php" : $path;
    }

    private function src(string $rel): string
    {
        return (string) file_get_contents(self::$root . '/' . $rel);
    }

    /** Resuelve un enlace local a una ruta del proyecto (relativa a la raíz), o null si no es local/estático. */
    private function resolve(string $url, string $fromFile): ?string
    {
        $url = trim($url);
        if ($url === '' || $url[0] === '#' || $url[0] === '?') return null;
        if (preg_match('~^(https?:|//|mailto:|tel:|javascript:|data:|blob:)~i', $url)) return null;
        if (preg_match('~[<{$\'"]|<\\?~', $url)) return null;                          // valores dinámicos (PHP / plantillas JS / concatenación)
        $path = preg_replace('~[?#].*$~', '', $url);
        if ($path === '' || str_ends_with($path, '/') && $path === '/') return '';
        if ($path[0] === '/') return ltrim($path, '/');
        $dir = dirname($fromFile);
        // las páginas se sirven desde la raíz (index.php incluye views/; pages/ se reescribe): las rutas relativas parten de la raíz
        return ($dir === '.' || str_starts_with($fromFile, 'views/') || str_starts_with($fromFile, 'pages/') || str_starts_with($fromFile, 'assets/js/')) ? $path : $dir . '/' . $path;
    }

    public function testEveryLocalLinkAndResourceExists(): void
    {
        $broken = [];
        foreach ($this->markupFiles() as $rel) {
            $src = $this->src($rel);
            if (!preg_match_all('~\b(?:href|src|action|poster)\s*=\s*"([^"]*)"~i', $src, $m)) continue;
            foreach ($m[1] as $url) {
                $path = $this->resolve($url, $rel);
                if ($path === null || $path === '') continue;
                if (!file_exists(self::$root . '/' . $this->file($path))) $broken[] = "{$rel} → {$url}";
            }
        }
        $this->assertSame([], array_values(array_unique($broken)), "enlaces a archivos que no existen:\n" . implode("\n", array_unique($broken)));
    }

    public function testNoLinkPointsIntoABlockedFolder(): void
    {
        $bad = [];
        foreach ($this->markupFiles() as $rel) {
            preg_match_all('~\b(?:href|src|action)\s*=\s*"([^"]*)"~i', $this->src($rel), $m);
            foreach ($m[1] as $url) {
                $path = $this->resolve($url, $rel);
                if ($path === null || $path === '') continue;
                if (in_array(strtok($path, '/'), self::BLOCKED, true)) $bad[] = "{$rel} → {$url} (esa carpeta devuelve 403)";
            }
        }
        $this->assertSame([], $bad, implode("\n", $bad));
    }

    public function testEveryCssUrlExists(): void
    {
        $broken = [];
        foreach (glob(self::$root . '/assets/css/{,modules/}*.css', GLOB_BRACE) as $f) {
            $rel = substr($f, strlen(self::$root) + 1);
            preg_match_all('~url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)~i', (string) file_get_contents($f), $m);
            foreach ($m[1] as $url) {
                if (preg_match('~^(https?:|//|data:|#)~i', $url)) continue;
                $target = $url[0] === '/' ? ltrim($url, '/') : dirname($rel) . '/' . $url;
                $target = preg_replace('~[?#].*$~', '', $target);
                $norm = [];
                foreach (explode('/', $target) as $part) { if ($part === '..') array_pop($norm); elseif ($part !== '.') $norm[] = $part; }
                if (!file_exists(self::$root . '/' . implode('/', $norm))) $broken[] = "{$rel} → {$url}";
            }
        }
        $this->assertSame([], $broken, "url() rotas en CSS:\n" . implode("\n", $broken));
    }

    public function testEveryModuleLinkTargetsARegisteredModule(): void
    {
        $bad = [];
        foreach ($this->markupFiles() as $rel) {
            preg_match_all('~[?&]module=([A-Za-z0-9_-]+)~', $this->src($rel), $m);
            foreach ($m[1] as $id) if (!cf_module_valid($id)) $bad[] = "{$rel} → ?module={$id}";
        }
        $this->assertSame([], array_values(array_unique($bad)), "enlaces a módulos que no existen:\n" . implode("\n", array_unique($bad)));
    }

    public function testInPageAnchorsHaveTheirTarget(): void
    {
        $bad = [];
        foreach (['pages/privacidad.php', 'pages/terminos.php', 'views/main_layout.php', 'index.php', 'lib/public_page.php'] as $rel) {
            $src = $this->src($rel);
            preg_match_all('~\bhref\s*=\s*"#([A-Za-z][\w-]*)"~', $src, $m);
            foreach (array_unique($m[1]) as $id) {
                if (!preg_match('~\bid\s*=\s*"' . preg_quote($id, '~') . '"~', $src)) $bad[] = "{$rel} → #{$id}";
            }
        }
        $this->assertSame([], $bad, "anclas sin destino:\n" . implode("\n", $bad));
        // los enlaces a otra página con ancla (/privacidad#cookies) también deben existir
        $priv = $this->src('pages/privacidad.php');
        foreach (['cookies', 'derechos', 'datos'] as $id) $this->assertStringContainsString("id=\"{$id}\"", $priv);
        $this->assertStringContainsString('/privacidad#cookies', $this->src('lib/site.php'));
    }

    public function testExternalLinksThatOpenANewTabAreSafe(): void
    {
        $bad = [];
        foreach ($this->markupFiles() as $rel) {
            preg_match_all('~<a\b[^>]*target="_blank"[^>]*>~i', $this->src($rel), $m);
            foreach ($m[0] as $tag) if (!preg_match('~rel="[^"]*noopener~i', $tag)) $bad[] = "{$rel}: " . substr($tag, 0, 90);
        }
        $this->assertSame([], $bad, "target=\"_blank\" sin rel=\"noopener\":\n" . implode("\n", $bad));
    }

    public function testEveryPublicPageIsReachableFromTheLoginScreen(): void
    {
        $login = $this->src('index.php') . $this->src('lib/site.php');
        foreach (array_keys(SITE_PUBLIC_PAGES ?? []) as $page) {
            if ($page === '') continue;
            $this->assertStringContainsString($page, $login, "{$page} debe estar enlazada desde el acceso/pie");
        }
    }
}

<?php
use PHPUnit\Framework\TestCase;

/**
 * Red de seguridad para reorganizar archivos (Fase 7, E0): detecta rutas rotas ANTES de desplegar.
 * Comprueba solo literales (no rutas armadas con variables):
 *   · cada require/include apunta a un archivo que existe
 *   · cada assets/… y ajax/…php citado en PHP/JS/CSS existe
 *   · (el registro de módulos se comprueba en ModulesRegistryTest)
 *   · .htaccess bloquea las carpetas internas
 *   · TODO lo que la app necesita en producción llega al servidor (reglas de bin/build-deploy.py)
 */
class PathsTest extends TestCase
{
    private const ROOT_FILES = ['index.php', 'bin/router.php', 'pages/logout.php', 'pages/admin.php', 'pages/deploy-check.php', 'pages/privacidad.php', 'pages/terminos.php',
                                'pages/errors/404.php', 'pages/errors/403.php', 'pages/errors/500.php'];
    /** Archivos estáticos de la raíz que el sitio necesita (buscadores, navegadores, iconos de iOS). */
    private const ROOT_STATIC = ['robots.txt', 'sitemap.xml', 'assets/site.webmanifest'];
    /** Se sube a mano al hosting (no versionado); en CI solo existe el ejemplo. */
    private const MANUAL = ['config/database.php'];

    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__);
    }

    /** @return string[] rutas relativas a la raíz de los .php propios (sin vendor/ ni código de terceros) */
    private function phpFiles(): array
    {
        $out = self::ROOT_FILES;
        foreach (['ajax', 'lib', 'views', 'views/modules', 'config'] as $d) {
            foreach (glob(self::$root . "/$d/*.php") as $f) $out[] = "$d/" . basename($f);
        }
        return array_values(array_unique($out));
    }

    /** @return string[] archivos de código cliente + PHP donde se citan assets/ajax */
    private function sourceFiles(): array
    {
        $out = $this->phpFiles();
        foreach (['assets/js', 'assets/js/modules', 'assets/css'] as $d) {
            foreach (array_merge(glob(self::$root . "/$d/*.js"), glob(self::$root . "/$d/*.css")) as $f) $out[] = "$d/" . basename($f);
        }
        return $out;
    }

    private function read(string $rel): string
    {
        return (string) file_get_contents(self::$root . '/' . $rel);
    }

    private function exists(string $rel): bool
    {
        return file_exists(self::$root . '/' . $rel)
            || (in_array($rel, self::MANUAL, true) && file_exists(self::$root . '/config/database.example.php'));
    }

    /** Normaliza a-b/../c → a-c sin tocar el disco. */
    private function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $p) {
            if ($p === '' || $p === '.') continue;
            if ($p === '..') { array_pop($parts); continue; }
            $parts[] = $p;
        }
        return implode('/', $parts);
    }

    /** @return array<int,array{file:string,target:string}> requires literales resueltos a ruta relativa a la raíz */
    private function requireTargets(): array
    {
        $found = [];
        foreach ($this->phpFiles() as $file) {
            $dir = dirname($file) === '.' ? '' : dirname($file);
            $src = $this->read($file);
            // require_once __DIR__ . '/x.php'  → relativo al directorio del archivo
            preg_match_all("/\b(?:require|include)(?:_once)?\s*\(?\s*__DIR__\s*\.\s*['\"]([^'\"\$]+)['\"]/", $src, $m);
            foreach ($m[1] as $p) $found[] = ['file' => $file, 'target' => $this->normalize($dir . '/' . $p)];
            // require_once $root . '/lib/x.php' (lib/ajax.php: $root = raíz del proyecto)
            preg_match_all("/\b(?:require|include)(?:_once)?\s*\(?\s*\\\$root\s*\.\s*['\"]([^'\"\\\$]+)['\"]/", $src, $m);
            foreach ($m[1] as $p) $found[] = ['file' => $file, 'target' => $this->normalize($p)];
            // require_once '../lib/x.php' → los endpoints se ejecutan con su carpeta como directorio de trabajo
            preg_match_all("/\b(?:require|include)(?:_once)?\s*\(?\s*['\"]([^'\"\$]+\.php)['\"]/", $src, $m);
            foreach ($m[1] as $p) {
                $base = in_array($dir, ['ajax', ''], true) ? $dir : '';        // views/ se incluye desde la raíz
                $found[] = ['file' => $file, 'target' => $this->normalize($base . '/' . $p)];
            }
        }
        return $found;
    }

    public function testEveryRequireTargetExists(): void
    {
        $req = $this->requireTargets();
        $this->assertGreaterThan(40, count($req), 'el escáner no encontró los require esperados');
        $missing = [];
        foreach ($req as $r) if (!$this->exists($r['target'])) $missing[] = "{$r['file']} → {$r['target']}";
        $this->assertSame([], $missing, "require/include a archivos que no existen:\n" . implode("\n", $missing));
    }

    public function testEveryAssetCitedExists(): void
    {
        $re = '#(?<![A-Za-z0-9_.\-/])/?(assets/[A-Za-z0-9_./\-]+\.(?:js|css|png|jpe?g|gif|svg|ico|webp|woff2?))#';
        $cited = [];
        foreach ($this->sourceFiles() as $file) {
            preg_match_all($re, $this->read($file), $m);
            foreach ($m[1] as $p) $cited[$p][] = $file;
        }
        $this->assertGreaterThan(15, count($cited), 'el escáner no encontró los assets esperados');
        $missing = [];
        foreach ($cited as $p => $files) if (!$this->exists($p)) $missing[] = "$p (citado en " . implode(', ', array_unique($files)) . ')';
        $this->assertSame([], $missing, "assets citados que no existen:\n" . implode("\n", $missing));
    }

    public function testEveryAjaxEndpointCitedExists(): void
    {
        $cited = [];
        foreach ($this->sourceFiles() as $file) {
            preg_match_all('#(?<![A-Za-z0-9_.\-/])(ajax/[A-Za-z0-9_]+\.php)#', $this->read($file), $m);
            foreach ($m[1] as $p) $cited[$p][] = $file;
        }
        $this->assertGreaterThan(8, count($cited));
        $missing = [];
        foreach ($cited as $p => $files) if (!$this->exists($p)) $missing[] = "$p (citado en " . implode(', ', array_unique($files)) . ')';
        $this->assertSame([], $missing, "endpoints citados que no existen:\n" . implode("\n", $missing));
    }

    public function testHtaccessBlocksInternalFolders(): void
    {
        $ht = $this->read('.htaccess');
        $this->assertSame(1, preg_match('/RedirectMatch\s+403\s+\^\/\(([^)]+)\)/', $ht, $m), 'no se encontró el RedirectMatch de carpetas internas');
        $blocked = explode('|', $m[1]);
        // «libs» ya no existe en el repositorio, pero el servidor conserva la carpeta vieja: sigue bloqueada
        foreach (['config', 'database', 'lib', 'libs', 'third_party', 'views', 'docs', 'bin', 'tests', 'vendor'] as $dir) {
            $this->assertContains($dir, $blocked, ".htaccess no bloquea /$dir/");
        }
        // toda carpeta de primer nivel con código PHP que no sea pública por diseño debe estar bloqueada
        $public = ['ajax', 'assets', 'pages'];
        foreach (glob(self::$root . '/*', GLOB_ONLYDIR) as $d) {
            $name = basename($d);
            if (in_array($name, $public, true) || in_array($name, $blocked, true)) continue;
            $hasPhp = glob("$d/*.php") || glob("$d/*/*.php");
            $this->assertFalse((bool) $hasPhp, "/$name/ tiene PHP y no está en el RedirectMatch de .htaccess");
        }
    }

    /** La raíz es la carpeta pública: ahí solo va index.php; lo demás vive en su carpeta. */
    public function testRootOnlyHoldsTheEntryPoint(): void
    {
        $this->assertSame(['index.php'], array_map('basename', glob(self::$root . '/*.php')));
        foreach (['layout', 'modules'] as $old) $this->assertDirectoryDoesNotExist(self::$root . "/$old", "$old/ está ahora en views/");
    }

    public function testEveryPublicPageUrlHasItsFileAndRewrite(): void
    {
        $ht = $this->read('.htaccess');
        $list = implode('|', CF_PAGE_URLS);
        $this->assertStringContainsString("RewriteRule ^($list)(\\.php)?$ /pages/$1.php [L]", $ht, 'falta la reescritura hacia pages/ (o no coincide con CF_PAGE_URLS)');
        $this->assertStringContainsString("/($list)\\.php[?\\ ]", $ht, 'la redirección desde «.php» debe cubrir las mismas páginas');
        foreach (CF_PAGE_URLS as $page) $this->assertFileExists(self::$root . "/pages/$page.php");
    }

    /** Tras mover libs/ → third_party/, docs/ y bin/start.sh no puede quedar ninguna referencia a las rutas antiguas. */
    public function testNoReferencesToTheOldPaths(): void
    {
        $this->assertDirectoryDoesNotExist(self::$root . '/libs', 'libs/ se movió a third_party/');
        $this->assertFileDoesNotExist(self::$root . '/start.sh');
        $this->assertFileDoesNotExist(self::$root . '/PLAN_MEJORAS.md');
        $this->assertFileExists(self::$root . '/third_party/fpdf/fpdf.php');
        $this->assertFileExists(self::$root . '/docs/PLAN_MEJORAS.md');
        $this->assertFileExists(self::$root . '/bin/start.sh');

        $files = array_merge($this->phpFiles(), ['bin/build-deploy.py', 'bin/start.sh', '.github/workflows/ci.yml', '.github/workflows/deploy.yml', 'README.md', 'tests/e2e/README.md']);
        foreach ($files as $rel) {
            $src = $this->read($rel);
            // «cdnjs.cloudflare.com/ajax/libs/…» es una URL externa, no la carpeta
            $src = preg_replace('#https?://\S+#', '', $src);
            $this->assertDoesNotMatchRegularExpression('#(?<![\w.])libs/fpdf#', $src, "$rel apunta a libs/fpdf (ahora third_party/fpdf)");
            $this->assertStringNotContainsString("'/../libs/", $src, "$rel apunta a libs/");
            $this->assertDoesNotMatchRegularExpression('#(?:\./|\b(?:ba|z)?sh\s+)start\.sh#', $src, "$rel manda ejecutar start.sh de la raíz (ahora bin/start.sh)");
        }
    }

    /**
     * Lo más peligroso de mover carpetas: que el archivo exista en el repositorio pero la regla de
     * publicación (bin/build-deploy.py) lo deje fuera → falla solo en producción.
     */
    public function testEverythingTheAppNeedsIsPublished(): void
    {
        if (!is_dir(self::$root . '/.git') || trim((string) @shell_exec('command -v python3 2>/dev/null')) === '') {
            $this->markTestSkipped('requiere git y python3');
        }
        $dest = sys_get_temp_dir() . '/cflow_deploy_' . getmypid();
        $out = [];
        exec('cd ' . escapeshellarg(self::$root) . ' && python3 bin/build-deploy.py ' . escapeshellarg($dest) . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));

        try {
            $needed = [];
            foreach ($this->requireTargets() as $r) $needed[$r['target']] = "require en {$r['file']}";
            foreach ($this->phpFiles() as $f) $needed[$f] = 'archivo PHP de la app';
            foreach (glob(self::$root . '/assets/{css,js,js/modules,img}/*', GLOB_BRACE) as $f) {
                if (is_file($f)) $needed[substr($f, strlen(self::$root) + 1)] = 'asset';
            }
            foreach (array_merge(['.htaccess'], self::ROOT_STATIC) as $f) $needed[$f] = 'archivo de raíz';

            $unpublished = [];
            foreach ($needed as $path => $why) {
                if (in_array($path, self::MANUAL, true) || $path === 'bin/router.php') continue;   // router: solo local            // se sube a mano
                if (!file_exists("$dest/$path")) $unpublished[] = "$path ($why)";
            }
            $this->assertSame([], $unpublished, "se usan pero NO se publican:\n" . implode("\n", $unpublished));

            $manifest = json_decode((string) file_get_contents("$dest/deploy-manifest.json"), true);
            $this->assertIsArray($manifest);
            foreach ($manifest as $path => $size) {
                $this->assertFileExists("$dest/$path");
                $this->assertSame($size, filesize("$dest/$path"), "tamaño distinto en el manifiesto: $path");
            }
            // FPDF: solo lo que se usa al generar el PDF; su documentación, tutoriales y herramientas no suben
            $this->assertArrayHasKey('third_party/fpdf/fpdf.php', $manifest);
            foreach (array_keys($manifest) as $path) {
                $this->assertDoesNotMatchRegularExpression('#^third_party/fpdf/(doc|tutorial|makefont)/|^third_party/fpdf/[^/]*\.(htm|css|txt)$#', $path, "se publicaría documentación de FPDF: $path");
            }
            foreach (['tests/', 'bin/', 'vendor/', 'database/', 'docs/', '.github/', 'config/database.php'] as $private) {
                foreach (array_keys($manifest) as $path) {
                    $this->assertStringStartsNotWith($private, $path, "se publicaría algo privado: $path");
                }
            }
        } finally {
            exec('rm -rf ' . escapeshellarg($dest));
        }
    }
}

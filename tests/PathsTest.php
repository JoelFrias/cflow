<?php
use PHPUnit\Framework\TestCase;

/**
 * Red de seguridad para reorganizar archivos (Fase 7, E0): detecta rutas rotas ANTES de desplegar.
 * Comprueba solo literales (no rutas armadas con variables):
 *   · cada require/include apunta a un archivo que existe
 *   · cada assets/… y ajax/…php citado en PHP/JS/CSS existe
 *   · registro de módulos consistente (lista válida ↔ switch ↔ archivos ↔ menús)
 *   · .htaccess bloquea las carpetas internas
 *   · TODO lo que la app necesita en producción llega al servidor (reglas de bin/build-deploy.py)
 */
class PathsTest extends TestCase
{
    private const ROOT_FILES = ['index.php', 'logout.php', 'deploy-check.php'];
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
        foreach (['ajax', 'lib', 'layout', 'modules', 'config'] as $d) {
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
            // require_once '../lib/x.php' → los endpoints se ejecutan con su carpeta como directorio de trabajo
            preg_match_all("/\b(?:require|include)(?:_once)?\s*\(?\s*['\"]([^'\"\$]+\.php)['\"]/", $src, $m);
            foreach ($m[1] as $p) {
                $base = in_array($dir, ['ajax', ''], true) ? $dir : '';        // layout/ y modules/ se incluyen desde la raíz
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

    /** Lista válida, switch de rutas, archivos de módulo y su JS deben coincidir. */
    public function testModuleRegistryIsConsistent(): void
    {
        $layout = $this->read('layout/main_layout.php');
        $this->assertSame(1, preg_match('/\$valid_modules\s*=\s*\[([^\]]+)\]/', $layout, $m));
        preg_match_all("/'([a-z_]+)'/", $m[1], $ids);
        $valid = $ids[1];

        preg_match_all("/case '([a-z_]+)':\s*\\\$module_path\s*=\s*'(modules\/[a-z_]+\.php)'/", $layout, $cases, PREG_SET_ORDER);
        $routes = [];
        foreach ($cases as $c) $routes[$c[1]] = $c[2];

        $files = array_map(fn($f) => basename($f, '.php'), glob(self::$root . '/modules/*.php'));
        sort($files);
        $sorted = $valid; sort($sorted);
        $this->assertSame($files, $sorted, 'modules/*.php ≠ $valid_modules');
        $routed = array_values(array_diff(array_keys($routes), ['dashboard'])); sort($routed);
        $this->assertSame(array_values(array_diff($sorted, ['dashboard'])), $routed, 'el switch de rutas no cubre exactamente los módulos válidos (dashboard es el default)');

        foreach ($valid as $id) {
            $expected = "modules/$id.php";
            if ($id !== 'dashboard') $this->assertSame($expected, $routes[$id] ?? null, "ruta del módulo $id");
            $this->assertFileExists(self::$root . "/$expected");
            $this->assertFileExists(self::$root . "/assets/js/modules/$id.js", "falta el JS del módulo $id");
            $this->assertStringContainsString("assets/js/modules/$id.js", $this->read($expected), "modules/$id.php no carga su JS");
        }

        preg_match_all('/\?module=([a-z_]+)/', $layout, $links);
        $this->assertSame([], array_values(array_diff(array_unique($links[1]), $valid)), 'enlaces del menú a módulos que no existen');
    }

    public function testModuleListMatchesSmokeTest(): void
    {
        $this->assertSame(1, preg_match('/const MODULES = \[([^\]]+)\]/', $this->read('tests/e2e/smoke.js'), $m));
        preg_match_all("/'([a-z_]+)'/", $m[1], $ids);
        $smoke = $ids[1]; sort($smoke);
        $files = array_map(fn($f) => basename($f, '.php'), glob(self::$root . '/modules/*.php'));
        sort($files);
        $this->assertSame($files, $smoke, 'tests/e2e/smoke.js no cubre exactamente los módulos de modules/');
    }

    public function testHtaccessBlocksInternalFolders(): void
    {
        $ht = $this->read('.htaccess');
        $this->assertSame(1, preg_match('/RedirectMatch\s+403\s+\^\/\(([^)]+)\)/', $ht, $m), 'no se encontró el RedirectMatch de carpetas internas');
        $blocked = explode('|', $m[1]);
        foreach (['config', 'database', 'lib', 'bin', 'tests', 'vendor'] as $dir) {
            $this->assertContains($dir, $blocked, ".htaccess no bloquea /$dir/");
        }
        // toda carpeta de primer nivel con código PHP que no sea pública por diseño debe estar bloqueada
        $public = ['ajax', 'assets', 'layout', 'modules'];
        foreach (glob(self::$root . '/*', GLOB_ONLYDIR) as $d) {
            $name = basename($d);
            if (in_array($name, $public, true) || in_array($name, $blocked, true)) continue;
            $hasPhp = glob("$d/*.php") || glob("$d/*/*.php");
            $this->assertFalse((bool) $hasPhp, "/$name/ tiene PHP y no está en el RedirectMatch de .htaccess");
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
            foreach (array_merge(['.htaccess', 'deploy-check.php'], []) as $f) $needed[$f] = 'archivo de raíz';

            $unpublished = [];
            foreach ($needed as $path => $why) {
                if (in_array($path, self::MANUAL, true)) continue;            // se sube a mano
                if (!file_exists("$dest/$path")) $unpublished[] = "$path ($why)";
            }
            $this->assertSame([], $unpublished, "se usan pero NO se publican:\n" . implode("\n", $unpublished));

            $manifest = json_decode((string) file_get_contents("$dest/deploy-manifest.json"), true);
            $this->assertIsArray($manifest);
            foreach ($manifest as $path => $size) {
                $this->assertFileExists("$dest/$path");
                $this->assertSame($size, filesize("$dest/$path"), "tamaño distinto en el manifiesto: $path");
            }
            foreach (['tests/', 'bin/', 'vendor/', 'database/', '.github/', 'config/database.php'] as $private) {
                foreach (array_keys($manifest) as $path) {
                    $this->assertStringStartsNotWith($private, $path, "se publicaría algo privado: $path");
                }
            }
        } finally {
            exec('rm -rf ' . escapeshellarg($dest));
        }
    }
}

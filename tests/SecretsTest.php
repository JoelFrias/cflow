<?php
use PHPUnit\Framework\TestCase;

/**
 * «Secretos fuera del frontend»: nada que llegue al navegador (HTML, JS, CSS, manifiestos) puede contener
 * credenciales, y los archivos con secretos no se versionan ni se publican.
 */
class SecretsTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = dirname(__DIR__);
    }

    /** @return string[] todo lo que el servidor entrega al navegador tal cual o como plantilla (relativo a la raíz) */
    private function browserFacingFiles(): array
    {
        $out = ['index.php', 'pages/logout.php', 'pages/admin.php', 'pages/errors/404.php', 'pages/errors/403.php', 'pages/errors/500.php', 'pages/privacidad.php', 'pages/terminos.php',
                'robots.txt', 'sitemap.xml', 'assets/site.webmanifest', 'lib/site.php', 'lib/public_page.php'];
        foreach (['views/*.php', 'views/modules/*.php', 'views/admin/*.php', 'assets/js/admin/*.js', 'assets/js/*.js', 'assets/js/modules/*.js', 'assets/css/*.css', 'assets/css/modules/*.css'] as $glob) {
            foreach (glob(self::$root . '/' . $glob) as $f) $out[] = substr($f, strlen(self::$root) + 1);
        }
        return $out;
    }

    public function testBrowserFacingFilesContainNoCredentialsOrKeys(): void
    {
        $patterns = [
            'clave privada'              => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
            'AWS access key'             => '/\bAKIA[0-9A-Z]{16}\b/',
            'token de GitHub'            => '/\b(ghp|gho|ghs|ghu|github_pat)_[A-Za-z0-9_]{20,}/',
            'Stripe secret'              => '/\bsk_(live|test)_[A-Za-z0-9]{10,}/',
            'token de Slack'             => '/\bxox[abprs]-[A-Za-z0-9-]{10,}/',
            'API key de Google'          => '/\bAIza[0-9A-Za-z_\-]{35}\b/',
            'JWT'                        => '/\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}/',
            'cadena de conexión'         => '#(mysql|mysqli|postgres(ql)?|mongodb)(\+srv)?://[^\s"\']+:[^\s"\']+@#i',
            'URL con usuario:clave'      => '#\bftps?://[^\s/"\']+:[^\s/"\']+@#i',
            'asignación de contraseña'   => '/\b(db_?pass(word)?|passwd|secret(_key)?|api_?key|auth_?token|private_?key)\s*[:=]\s*[\'"][^\'"\s]{6,}[\'"]/i',
        ];
        $found = [];
        foreach ($this->browserFacingFiles() as $rel) {
            $src = (string) file_get_contents(self::$root . '/' . $rel);
            foreach ($patterns as $name => $rx) if (preg_match($rx, $src, $m)) $found[] = "{$rel}: {$name} → " . substr($m[0], 0, 40);
        }
        $this->assertSame([], $found, "posibles secretos en archivos que llegan al navegador:\n" . implode("\n", $found));
    }

    public function testBrowserFacingFilesNeverReadTheEnvironment(): void
    {
        $found = [];
        foreach ($this->browserFacingFiles() as $rel) {
            if (!preg_match('/\.(php|js)$/', $rel)) continue;
            $src = (string) file_get_contents(self::$root . '/' . $rel);
            // sin comentarios: se permite MENCIONAR .env en la documentación del código
            $code = preg_replace(['#/\*.*?\*/#s', '#(^|\s)//[^\n]*#', '#(^|\s)\#[^\n]*#'], '$1', $src);
            if (preg_match('/\bgetenv\s*\(|\$_ENV\b|\$_SERVER\[\s*[\'"]DB_|\bDB_(HOST|USER|PASS|NAME)\b|\bFTP_(HOST|USER|PASSWORD|PORT)\b|\.env\b/', $code, $m)) {
                // lib/site.php SÍ lee .env, pero solo claves de la lista blanca (SiteTest lo comprueba)
                if ($rel === 'lib/site.php') continue;
                $found[] = "{$rel}: {$m[0]}";
            }
        }
        $this->assertSame([], $found, "archivos del navegador que leen variables de entorno:\n" . implode("\n", $found));
    }

    public function testOnlyTheCsrfTokenAndPublicConfigAreExposedToTheBrowser(): void
    {
        $layout = (string) file_get_contents(self::$root . '/views/main_layout.php');
        // lo único que se serializa hacia JS es CFLOW (módulo, lista de módulos, etiquetas): sin datos de sesión ni de BD
        $this->assertSame(1, preg_match('/window\.CFLOW\s*=\s*<\?=\s*cf_json\(\[(.*?)\]\)\s*\?>/s', $layout, $m));
        preg_match_all('~\'(\w+)\'\s*=>~', $m[1], $keys);
        $this->assertSame(['module', 'drawerModules', 'moduleLabels'], $keys[1], 'CFLOW solo debe llevar module, drawerModules y moduleLabels');
        foreach (['$_SESSION[\'user_id\']', 'password', 'DB_'] as $needle) {
            $this->assertStringNotContainsString($needle, $m[1], "CFLOW no debe exponer {$needle}");
        }
    }

    public function testEnvExampleHasOnlyPlaceholders(): void
    {
        $lines = file(self::$root . '/.env.example', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $checked = 0;
        foreach ($lines as $l) {
            if ($l[0] === '#' || !str_contains($l, '=')) continue;
            [$k, $v] = explode('=', $l, 2);
            if (!preg_match('/PASS|USER|HOST|PORT|NAME/', $k)) continue;
            $checked++;
            $this->assertTrue($v === '' || str_starts_with($v, 'Tu'), "{$k} en .env.example debe ser un marcador («Tu…»), no un valor real");
        }
        $this->assertGreaterThan(4, $checked);
    }

    public function testSecretFilesAreNotTrackedByGit(): void
    {
        if (!is_dir(self::$root . '/.git') || trim((string) @shell_exec('command -v git 2>/dev/null')) === '') $this->markTestSkipped('requiere git');
        $tracked = array_filter(explode("\n", (string) shell_exec('cd ' . escapeshellarg(self::$root) . ' && git ls-files 2>/dev/null')));
        $bad = array_filter($tracked, fn($f) => preg_match('#(^|/)\.env($|\.(?!example$))|^config/database\.php$|\.(pem|key|p12|pfx)$|(^|/)id_rsa#', $f));
        $this->assertSame([], array_values($bad), 'archivos con secretos versionados en git: ' . implode(', ', $bad));
        $ignore = (string) file_get_contents(self::$root . '/.gitignore');
        $this->assertMatchesRegularExpression('/^\.env$/m', $ignore);
        $this->assertMatchesRegularExpression('/^database\.php$/m', $ignore);
    }

    public function testSecretFilesAreNeverPublished(): void
    {
        if (!is_dir(self::$root . '/.git') || trim((string) @shell_exec('command -v python3 2>/dev/null')) === '') $this->markTestSkipped('requiere git y python3');
        $dest = sys_get_temp_dir() . '/cflow_secrets_' . getmypid();
        exec('cd ' . escapeshellarg(self::$root) . ' && python3 bin/build-deploy.py ' . escapeshellarg($dest) . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
        try {
            $manifest = json_decode((string) file_get_contents("$dest/deploy-manifest.json"), true);
            $bad = array_filter(array_keys($manifest), fn($p) => preg_match('#(^|/)\.env|^config/database\.php$|(^|/)\.git|^tests/|^bin/|^vendor/|^docs/|^database/|\.md$|^composer\.#', $p));
            $this->assertSame([], array_values($bad), 'se publicaría: ' . implode(', ', $bad));
            $this->assertFileDoesNotExist("$dest/.env");
            $this->assertFileDoesNotExist("$dest/config/database.php");
        } finally {
            exec('rm -rf ' . escapeshellarg($dest));
        }
    }

    public function testSessionCookieAndHeadersAreHardened(): void
    {
        $s = (string) file_get_contents(self::$root . '/lib/session.php');
        foreach (["'httponly' => true", "'samesite' => 'Lax'", "'secure'   => \$isHttps", 'Strict-Transport-Security', 'X-Content-Type-Options: nosniff', 'X-Frame-Options', 'Referrer-Policy', 'Permissions-Policy', 'use_strict_mode'] as $needle) {
            $this->assertStringContainsString($needle, $s, "lib/session.php debe configurar {$needle}");
        }
        $this->assertStringContainsString("ini_set('display_errors', '0')", $s, 'los errores de PHP no se muestran al visitante');
        $h = (string) file_get_contents(self::$root . '/.htaccess');
        $this->assertStringContainsString('Options -Indexes', $h);
        $this->assertStringContainsString('X-Content-Type-Options', $h);
    }

    public function testNoDebugLeftInProductionScripts(): void
    {
        $found = [];
        foreach (glob(self::$root . '/assets/js/{,modules/}*.js', GLOB_BRACE) as $f) {
            $src = (string) file_get_contents($f);
            if (preg_match('/\bconsole\.(log|debug)\s*\(|\bdebugger\b/', $src)) $found[] = basename($f);
        }
        $this->assertSame([], $found, 'console.log/debugger en scripts de producción: ' . implode(', ', $found));
        $this->assertSame([], glob(self::$root . '/assets/{js,css}/{,modules/}*.map', GLOB_BRACE), 'los source maps no se publican');
    }
}

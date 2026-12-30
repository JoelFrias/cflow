<?php
use PHPUnit\Framework\TestCase;

/**
 * E4: todos los endpoints JSON de ajax/ arrancan igual (lib/ajax.php) y responden igual (lib/api.php).
 * El comportamiento (orden CSRF → sesión → método, códigos y mensajes) lo fija tests/e2e/golden.js.
 */
class AjaxLayerTest extends TestCase
{
    /** No pasan por el arranque JSON: auth no exige sesión; export responde CSV; generate_statement, PDF. */
    private const EXEMPT = ['admin.php', 'admin_download.php', 'auth.php', 'export.php', 'generate_statement.php'];

    private function endpoints(): array
    {
        $all = glob(dirname(__DIR__) . '/ajax/*.php');
        $json = array_values(array_filter($all, fn($f) => !in_array(basename($f), self::EXEMPT, true)));
        $this->assertGreaterThanOrEqual(13, count($json));
        return $json;
    }

    public function testEveryJsonEndpointBootsThroughAjaxBoot(): void
    {
        foreach ($this->endpoints() as $f) {
            $src = file_get_contents($f);
            $n = basename($f);
            $this->assertStringContainsString("require_once __DIR__ . '/../lib/ajax.php';", $src, "$n debe cargar lib/ajax.php con __DIR__");
            $this->assertMatchesRegularExpression('/\]\s*=\s*ajax_boot\(/', $src, "$n debe arrancar con ajax_boot()");
            foreach (['csrf_enforce(', 'redirectIfNotLoggedIn(', "header('Content-Type: application/json')", 'echo json_encode', 'jsonResponse(', 'function fail('] as $old) {
                $this->assertStringNotContainsString($old, $src, "$n todavía usa el estilo antiguo: $old");
            }
        }
    }

    public function testNoEndpointDependsOnTheWorkingDirectory(): void
    {
        foreach (glob(dirname(__DIR__) . '/ajax/*.php') as $f) {
            $this->assertDoesNotMatchRegularExpression("#(?:require|include)(?:_once)?\\s*\\(?\\s*['\"]\\.\\./#", file_get_contents($f), basename($f) . ": require relativo al directorio de trabajo (usar __DIR__)");
        }
    }

    public function testUnknownActionsUseTheSharedResponse(): void
    {
        foreach ($this->endpoints() as $f) {
            $src = file_get_contents($f);
            if (!str_contains($src, 'switch ($action)')) continue;     // create_category.php: una sola acción
            $this->assertStringContainsString('ajax_unknown_action();', $src, basename($f) . ' debe terminar su switch con ajax_unknown_action()');
            $this->assertDoesNotMatchRegularExpression('/no reconocida|desconocida/u', preg_replace('#//.*#', '', $src), basename($f) . ' define su propio mensaje de acción desconocida');
        }
    }

    public function testBootOrderIsCsrfThenSessionThenMethod(): void
    {
        // se quitan los comentarios: mencionan estos mismos nombres
        $src = preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m'], '', file_get_contents(dirname(__DIR__) . '/lib/ajax.php'));
        $p = fn(string $needle) => strpos($src, $needle);
        foreach (["config/database.php", 'csrf_enforce();', 'isLoggedIn()', "'post_only'"] as $n) $this->assertNotFalse($p($n), $n);
        $this->assertLessThan($p('csrf_enforce();'), $p("config/database.php"), 'la configuración (sesión PHP) antes del CSRF');
        $this->assertLessThan($p('isLoggedIn()'), $p('csrf_enforce();'), 'CSRF antes que la sesión');
        $this->assertLessThan($p("'post_only'"), $p('isLoggedIn()'), 'la sesión antes que el método');
    }

    /** Un nombre mal escrito en ajax_boot([...]) sería un error fatal solo en ese endpoint. */
    public function testLibsRequestedByEachEndpointExist(): void
    {
        $seen = 0;
        foreach ($this->endpoints() as $f) {
            $this->assertSame(1, preg_match('/ajax_boot\(\s*(\[[^\]]*\])?/', file_get_contents($f), $m), basename($f));
            preg_match_all("/'([a-z_]+)'/", $m[1] ?? '', $libs);
            foreach ($libs[1] as $lib) { $seen++; $this->assertFileExists(dirname(__DIR__) . "/lib/$lib.php", basename($f) . " pide lib/$lib.php"); }
        }
        $this->assertGreaterThan(15, $seen);
    }

    public function testApiHelpersShapes(): void
    {
        // json_* terminan con exit: se comprueban en un subproceso para no matar PHPUnit
        $php = escapeshellarg(PHP_BINARY);
        $exec = fn(string $fn) => shell_exec("cd " . escapeshellarg(dirname(__DIR__)) . " && $php -r " . escapeshellarg("require 'lib/api.php'; $fn;"));
        $this->assertSame('{"success":true,"message":"ok","x":1}', $exec("json_ok('ok', ['x' => 1])"));
        $this->assertSame('{"success":true,"x":1}', $exec("json_data(['x' => 1])"), 'json_data no añade «message»');
        $this->assertSame('{"success":false,"message":"mal"}', $exec("json_fail('mal')"));
    }
}

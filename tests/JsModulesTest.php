<?php
use PHPUnit\Framework\TestCase;

/**
 * E3: los helpers JS compartidos viven una sola vez en assets/js/core.js (window.CF).
 * Estas pruebas impiden que vuelvan a copiarse en los módulos y que se rompa el orden de carga.
 */
class JsModulesTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void { self::$root = dirname(__DIR__); }

    private function moduleScripts(): array
    {
        $files = glob(self::$root . '/assets/js/modules/*.js');
        $this->assertCount(count(CF_MODULES), $files, 'un JS por módulo registrado');
        return $files;
    }

    public function testModulesDoNotReimplementSharedHelpers(): void
    {
        $forbidden = [
            '/replace\(\s*\/&\/g/'                   => 'escape HTML propio (usar CF.esc / CF.jsArg)',
            '/toast\s*:\s*true/'                      => 'toast de SweetAlert propio (usar CF.toast / CF.error / CF.success)',
            '/toLocaleString\(\s*[\'"][a-z]{2}-/i'   => 'formato de número propio (usar CF.fmt / CF.money)',
        ];
        foreach ($this->moduleScripts() as $f) {
            $src = file_get_contents($f);
            foreach ($forbidden as $re => $why) {
                $this->assertSame(0, preg_match($re, $src), basename($f) . ": $why");
            }
        }
    }

    public function testEveryModuleUsesTheSharedCore(): void
    {
        foreach ($this->moduleScripts() as $f) {
            $this->assertMatchesRegularExpression('/\bCF\.(esc|fmt|money|toast|error|success|jsArg)\b/', file_get_contents($f), basename($f) . ' no usa window.CF');
        }
    }

    /** toISOString() da la fecha en UTC: en RD, desde las 8 p. m. es «mañana» y el Inicio no mostraba lo registrado. */
    public function testDatesAreNeverTakenFromUtc(): void
    {
        foreach (array_merge($this->moduleScripts(), glob(self::$root . '/assets/js/*.js')) as $f) {
            $this->assertDoesNotMatchRegularExpression('/\.toISOString\s*\(/', file_get_contents($f), basename($f) . ': usar CF.today() / CF.isoDate(d)');
        }
    }

    public function testCoreDefinesOnlyOneGlobalAndNoModuleRedefinesIt(): void
    {
        $core = file_get_contents(self::$root . '/assets/js/core.js');
        $this->assertSame(1, preg_match_all('/\broot\.\w+\s*=/', $core), 'core.js debe asignar un único global');
        $this->assertStringContainsString('root.CF =', $core);
        foreach (array_merge($this->moduleScripts(), glob(self::$root . '/assets/js/*.js')) as $f) {
            if (basename($f) === 'core.js') continue;
            $this->assertDoesNotMatchRegularExpression('/\bwindow\.CF\s*=[^=]/', file_get_contents($f), basename($f) . ' redefine window.CF');
        }
    }

    /** core.js necesita SweetAlert2 y debe estar antes que cualquier script que lo use. */
    public function testCoreIsLoadedBeforeAnyModuleScript(): void
    {
        $layout = file_get_contents(self::$root . '/layout/main_layout.php');
        $pos = fn(string $needle) => strpos($layout, $needle);
        $this->assertNotFalse($pos("assets/js/core.js"));
        $this->assertLessThan($pos('assets/js/core.js'), $pos('sweetalert2'));
        $this->assertLessThan($pos('assets/js/core.js'), $pos('assets/js/cf-states.js'));
        $this->assertLessThan($pos('<body'), $pos('assets/js/core.js'), 'core.js va en <head>, antes de los módulos (que se incluyen en <body>)');
        // la pantalla de acceso no usa módulos: no necesita core.js
        $this->assertStringNotContainsString('core.js', file_get_contents(self::$root . '/index.php'));
    }
}

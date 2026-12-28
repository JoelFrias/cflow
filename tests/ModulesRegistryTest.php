<?php
use PHPUnit\Framework\TestCase;

/** Registro único de módulos (lib/view.php): lo que el menú, el router y los tests comparten. */
class ModulesRegistryTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void { self::$root = dirname(__DIR__); }

    private function moduleFiles(): array
    {
        $ids = array_map(fn($f) => basename($f, '.php'), glob(self::$root . '/modules/*.php'));
        sort($ids);
        return $ids;
    }

    public function testEveryRegisteredModuleHasItsPhpAndJsFiles(): void
    {
        foreach (array_keys(CF_MODULES) as $id) {
            $this->assertFileExists(self::$root . '/' . cf_module_file($id), "falta modules/$id.php");
            $this->assertFileExists(self::$root . "/assets/js/modules/$id.js", "falta el JS del módulo $id");
            $this->assertStringContainsString("asset('assets/js/modules/$id.js')", file_get_contents(self::$root . '/' . cf_module_file($id)), "modules/$id.php no carga su JS con asset()");
        }
    }

    public function testRegistryMatchesTheModulesFolderAndTheSmokeTest(): void
    {
        $ids = array_keys(CF_MODULES); sort($ids);
        $this->assertSame($this->moduleFiles(), $ids, 'cada modules/*.php debe estar en CF_MODULES y al revés');

        $this->assertSame(1, preg_match('/const MODULES = \[([^\]]+)\]/', file_get_contents(self::$root . '/tests/e2e/smoke.js'), $m));
        preg_match_all("/'([a-z_]+)'/", $m[1], $smoke);
        $smoke = $smoke[1]; sort($smoke);
        $this->assertSame($ids, $smoke, 'tests/e2e/smoke.js debe probar exactamente los módulos registrados');
    }

    public function testEntriesAreWellFormed(): void
    {
        foreach (CF_MODULES as $id => $m) {
            $this->assertMatchesRegularExpression('/^[a-z_]+$/', $id);
            $this->assertNotSame('', $m['title'], $id);
            $this->assertMatchesRegularExpression('/^fa-[a-z-]+$/', $m['icon'], $id);
            $this->assertIsBool($m['bottom'], $id);
        }
        $this->assertSame('dashboard', array_key_first(CF_MODULES), 'el Inicio es el módulo por defecto y va primero');
    }

    public function testMobileBottomBarHasFourFixedItemsAndTheRestGoInTheDrawer(): void
    {
        $this->assertSame(['dashboard', 'transactions', 'accounts', 'cards'], array_keys(cf_modules_zone(true)));
        $drawer = array_keys(cf_modules_zone(false));
        $this->assertCount(count(CF_MODULES) - 4, $drawer);
        $this->assertSame([], array_intersect($drawer, array_keys(cf_modules_zone(true))));
    }

    public function testCurrentModuleFallsBackToDashboardOnAnythingInvalid(): void
    {
        foreach (['nope', '', '../etc/passwd', 'DASHBOARD', ['accounts'], 123, null] as $bad) {
            $_GET = ['module' => $bad];
            $this->assertSame('dashboard', cf_module_current(), 'valor: ' . json_encode($bad));
        }
        $_GET = ['module' => 'cards'];
        $this->assertSame('cards', cf_module_current());
        $_GET = [];
        $this->assertSame('dashboard', cf_module_current());
        $this->assertFalse(cf_module_valid(['accounts']));
        $this->assertTrue(cf_module_valid('adjustments'));
    }

    public function testTabTitlesAndLabels(): void
    {
        $this->assertSame('Inicio', cf_module_tab('dashboard'));
        $this->assertSame('Ajustes de saldos', cf_module_tab('adjustments'));
        $this->assertSame('Cards', cf_module_tab('cards'));     // por defecto ucfirst(id)
        $labels = cf_module_labels();
        $this->assertSame(array_keys(CF_MODULES), array_keys($labels));
        $this->assertSame('Ajustes de saldos', $labels['adjustments']);
    }

    public function testAssetAddsTheFileModificationTimeAsVersion(): void
    {
        $url = asset('assets/css/cflow-ui.css');
        $this->assertMatchesRegularExpression('#^assets/css/cflow-ui\.css\?v=\d+$#', $url);
        $this->assertSame('assets/css/cflow-ui.css?v=' . filemtime(self::$root . '/assets/css/cflow-ui.css'), $url);
        $this->assertSame('assets/nope.css?v=0', asset('assets/nope.css'), 'un archivo inexistente no debe romper la página');
    }

    public function testJsonForScriptsCannotBreakOutOfTheScriptTag(): void
    {
        $out = cf_json(['</script><b>' => "a'b\"c&d"]);
        $this->assertStringNotContainsString('</script>', $out);
        $this->assertStringNotContainsString('<', $out);
        $this->assertSame(['</script><b>' => "a'b\"c&d"], json_decode($out, true));
        $this->assertSame('"Categorías"', cf_json('Categorías'), 'acentos sin escapar');
    }
}

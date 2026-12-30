<?php
use PHPUnit\Framework\TestCase;

/** Registro único de módulos (lib/view.php): lo que el menú, el router y los tests comparten. */
class ModulesRegistryTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void { self::$root = dirname(__DIR__); }

    private function moduleFiles(): array
    {
        $ids = array_map(fn($f) => basename($f, '.php'), glob(self::$root . '/views/modules/*.php'));
        sort($ids);
        return $ids;
    }

    public function testEveryRegisteredModuleHasItsPhpAndJsFiles(): void
    {
        foreach (array_keys(CF_MODULES) as $id) {
            $this->assertFileExists(self::$root . '/' . cf_module_file($id), "falta views/modules/$id.php");
            $this->assertFileExists(self::$root . "/assets/js/modules/$id.js", "falta el JS del módulo $id");
            $this->assertStringContainsString("asset('assets/js/modules/$id.js')", file_get_contents(self::$root . '/' . cf_module_file($id)), "modules/$id.php no carga su JS con asset()");
        }
    }

    public function testRegistryMatchesTheModulesFolderAndTheSmokeTest(): void
    {
        $ids = array_keys(CF_MODULES); sort($ids);
        $this->assertSame($this->moduleFiles(), $ids, 'cada views/modules/*.php debe estar en CF_MODULES y al revés');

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

    public function testDrawerSeparatesModulesFromTools(): void
    {
        $this->assertSame(['goals', 'debts', 'reminders', 'budgets', 'recurring'], array_keys(cf_modules_drawer(false)));
        $this->assertSame(['voice', 'adjustments', 'categories', 'suggestions', 'profile'], array_keys(cf_modules_drawer(true)));
    }

    public function testPageTitleUsesTheRegistryAndEscapesACustomText(): void
    {
        $this->assertStringContainsString('<span>Deudas</span></h1>', cf_page_title('debts'));
        $this->assertStringContainsString('&lt;b&gt;', cf_page_title('dashboard', '<b>'));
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
        $this->assertSame('Tarjetas', cf_module_tab('cards'));   // por defecto, el título en español
        $this->assertSame('Metas de Ahorro', cf_module_tab('goals'));
        $labels = cf_module_labels();
        $this->assertSame(array_keys(CF_MODULES), array_keys($labels));
        $this->assertSame('Ajustes de saldos', $labels['adjustments']);
    }

    /** E2: ninguna plantilla lleva <style> embebido; todo el CSS vive en assets/css/. */
    public function testNoInlineStylesInTemplates(): void
    {
        $files = array_merge(glob(self::$root . '/views/modules/*.php'), [self::$root . '/views/main_layout.php', self::$root . '/index.php']);
        $this->assertGreaterThan(12, count($files));
        foreach ($files as $f) $this->assertStringNotContainsString('<style', file_get_contents($f), basename($f) . ' tiene <style> embebido');
        $this->assertLessThan(450, count(file(self::$root . '/views/main_layout.php')), 'views/main_layout.php debe seguir siendo corto');
    }

    /** El CSS de un módulo solo se carga en ese módulo (clases repetidas entre módulos chocarían). */
    public function testModuleCssIsLoadedOnlyForTheActiveModule(): void
    {
        foreach (array_keys(CF_MODULES) as $id) {
            $css = cf_module_css($id);
            $this->assertNotNull($css, "falta assets/css/modules/$id.css");
            $this->assertMatchesRegularExpression("#^assets/css/modules/$id\\.css\\?v=\\d+$#", $css);
        }
        $this->assertNull(cf_module_css('no_existe'));

        $layout = file_get_contents(self::$root . '/views/main_layout.php');
        $this->assertStringContainsString('cf_module_css($current_module)', $layout);
        $this->assertDoesNotMatchRegularExpression('#glob\\(|assets/css/modules/\\*#', $layout, 'nunca cargar todos los CSS de módulos a la vez');
    }

    /** Los datos que el layout pasa a assets/js/layout.js deben ser los que ese archivo lee. */
    public function testLayoutJsOnlyReadsKeysTheLayoutProvides(): void
    {
        $layout = file_get_contents(self::$root . '/views/main_layout.php');
        $this->assertSame(1, preg_match("/window\\.CFLOW = <\\?= cf_json\\(\\[(.*?)\\]\\) \\?>/s", $layout, $m), 'window.CFLOW no se encontró en el layout');
        preg_match_all("/'(\\w+)'\\s*=>/", $m[1], $provided);
        preg_match_all('/window\\.CFLOW\\.(\\w+)/', file_get_contents(self::$root . '/assets/js/layout.js'), $read);
        $this->assertNotEmpty($read[1]);
        $this->assertSame([], array_values(array_diff(array_unique($read[1]), $provided[1])), 'layout.js lee claves de CFLOW que el layout no define');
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

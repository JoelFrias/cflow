<?php
use PHPUnit\Framework\TestCase;

/** El menú lateral se arma a partir de CF_MODULES: ningún módulo puede quedarse sin entrada. */
class MenuTest extends TestCase
{
    public function testEveryModuleIsInTheSidebarExactlyOnce(): void
    {
        require_once __DIR__ . '/../lib/view.php';
        $listed = array_merge(...array_values(array_map('array_keys', cf_menu_groups())));
        $expected = array_values(array_diff(array_keys(CF_MODULES), ['profile']));   // Mi Perfil va en el pie
        sort($listed);
        sort($expected);
        $this->assertSame($expected, $listed);
        $this->assertStringContainsString('?module=profile', (string) file_get_contents(__DIR__ . '/../views/main_layout.php'));
    }
}

<?php
use PHPUnit\Framework\TestCase;

/** La comprobación antibots del hosting descarta los datos de un POST: «Salir» tiene que ir en la dirección. */
class LogoutTest extends TestCase
{
    public function testEveryLogoutFormSendsItsTokenInTheAddress(): void
    {
        $found = 0;
        foreach (['views/main_layout.php', 'pages/verificar.php'] as $file) {
            preg_match_all('~<form[^>]*action="/?logout"[^>]*>\s*<input[^\n]*~', (string) file_get_contents(__DIR__ . '/../' . $file), $forms);
            foreach ($forms[0] as $form) {
                $this->assertStringContainsString('method="get"', $form, $file);
                $this->assertStringContainsString('name="t" value="<?= logout_token() ?>"', $form, $file);
                $found++;
            }
        }
        $this->assertSame(4, $found, 'menú lateral, botón de usuario y cajón del móvil, y pantalla de confirmar correo');
    }

    /** Con «php -S» sin bin/router.php, /logout llega a index.php: tiene que pasárselo a la página y no pintar el inicio. */
    public function testIndexServesTheCleanAddressesWhenThereIsNoRewrite(): void
    {
        $index = (string) file_get_contents(__DIR__ . '/../index.php');
        $this->assertStringContainsString('in_array($page, CF_PAGE_URLS, true)', $index);
        $this->assertLessThan(strpos($index, "include 'views/main_layout.php'"), strpos($index, 'CF_PAGE_URLS'));
    }

    public function testTheLogoutTokenIsNotTheCsrfToken(): void
    {
        require_once __DIR__ . '/../lib/security.php';
        $_SESSION = ['csrf_token' => str_repeat('a', 64)];
        $this->assertNotSame($_SESSION['csrf_token'], logout_token());
        $this->assertSame(logout_token(), logout_token());
        $_SESSION = [];
    }
}

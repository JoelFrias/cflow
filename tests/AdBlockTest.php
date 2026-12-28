<?php
use PHPUnit\Framework\TestCase;

/**
 * Los bloqueadores de anuncios ocultan en cualquier web elementos con clases o ids como .ad-row o #ad-banner. Pasó con
 * Ajustes de saldos (prefijo «ad-» de «adjustments»): en la PC con bloqueador salían vacías las listas.
 */
class AdBlockTest extends TestCase
{
    public function testNoClassOrIdLooksLikeAnAdvert(): void
    {
        $root = dirname(__DIR__);
        $found = [];
        foreach (['index.php', 'views/*.php', 'views/modules/*.php', 'pages/*.php', 'lib/*.php', 'assets/js/*.js',
                  'assets/js/modules/*.js', 'assets/css/*.css', 'assets/css/modules/*.css'] as $pattern) {
            foreach (glob("$root/$pattern") as $file) {
                // sin comentarios: se permite nombrar las clases prohibidas al explicar el motivo
                $code = preg_replace(['#/\*.*?\*/#s', '#(^|\s)//[^\n]*#'], '$1', (string) file_get_contents($file));
                if (preg_match_all('/(?<![A-Za-z0-9_-])(?:ads?|advert)-[a-z][\w-]*/', $code, $m)) {
                    $found[] = substr($file, strlen($root) + 1) . ': ' . implode(', ', array_unique($m[0]));
                }
            }
        }
        $this->assertSame([], $found, "nombres que un bloqueador de anuncios ocultaría:\n" . implode("\n", $found));
    }
}

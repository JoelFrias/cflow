<?php
use PHPUnit\Framework\TestCase;

/**
 * deploy-check.php compara el tamaño en disco con el manifiesto del despliegue. El hosting vuelve a codificar las
 * imágenes raster poco después de subirlas (og-image.jpg pasó de 54 538 a 89 212 bytes), así que para ellas solo
 * puede exigirse que existan y no estén vacías; para el resto el tamaño debe coincidir exactamente.
 */
class DeployCheckTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/cflow_deploycheck_' . getmypid() . '_' . uniqid();
        mkdir($this->dir . '/assets/img', 0777, true);
        mkdir($this->dir . '/pages');
        copy(dirname(__DIR__) . '/pages/deploy-check.php', $this->dir . '/pages/deploy-check.php');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function run_check(array $manifest, array $files): array
    {
        foreach ($files as $rel => $bytes) file_put_contents("{$this->dir}/$rel", str_repeat('x', $bytes));
        file_put_contents($this->dir . '/deploy-manifest.json', json_encode($manifest));
        $out = (string) shell_exec('cd ' . escapeshellarg($this->dir) . ' && ' . escapeshellarg(PHP_BINARY) . ' pages/deploy-check.php');
        $json = json_decode(substr($out, (int) strpos($out, '{')), true);
        $this->assertIsArray($json, 'deploy-check debe responder JSON: ' . $out);
        return $json;
    }

    public function testExactSizesPass(): void
    {
        $r = $this->run_check(['a.txt' => 3, 'assets/img/x.svg' => 10], ['a.txt' => 3, 'assets/img/x.svg' => 10]);
        $this->assertTrue($r['ok']);
        $this->assertSame(2, $r['checked']);
    }

    public function testNonImageWithWrongSizeFails(): void
    {
        $r = $this->run_check(['a.php' => 9], ['a.php' => 4]);
        $this->assertFalse($r['ok']);
        $this->assertSame(['a.php (4 de 9 bytes)'], $r['bad']);
    }

    public function testRasterImagesMayBeReEncodedByTheHost(): void
    {
        $manifest = ['assets/img/og-image.jpg' => 54538, 'assets/img/icon-192.png' => 8555, 'assets/img/bg.webp' => 37582, 'assets/img/a.GIF' => 100, 'assets/img/b.jpeg' => 100];
        $files = ['assets/img/og-image.jpg' => 89212, 'assets/img/icon-192.png' => 9230, 'assets/img/bg.webp' => 51708, 'assets/img/a.GIF' => 50, 'assets/img/b.jpeg' => 300];
        $r = $this->run_check($manifest, $files);
        $this->assertTrue($r['ok'], 'tamaños distintos en imágenes raster no son un fallo: ' . json_encode($r['bad']));
    }

    public function testEmptyOrMissingRasterImagesStillFail(): void
    {
        $r = $this->run_check(['assets/img/a.png' => 500, 'assets/img/b.jpg' => 500, 'assets/img/c.webp' => 500], ['assets/img/a.png' => 0, 'assets/img/b.jpg' => 10]);
        $this->assertFalse($r['ok']);
        $this->assertSame(['assets/img/a.png (vacía: 0 bytes)', 'assets/img/c.webp (falta)'], $r['bad'], 'el FTP gratuito trunca archivos a 0 bytes: eso sí debe detectarse');
    }

    public function testIcoAndSvgAreStillCheckedExactly(): void
    {
        // el hosting no los toca: se comparan al byte
        $r = $this->run_check(['assets/img/favicon.ico' => 3274, 'assets/img/icon.svg' => 500], ['assets/img/favicon.ico' => 3000, 'assets/img/icon.svg' => 500]);
        $this->assertSame(['assets/img/favicon.ico (3000 de 3274 bytes)'], $r['bad']);
    }

    public function testWorkflowDoesNotVerifyRasterSizes(): void
    {
        $w = (string) file_get_contents(dirname(__DIR__) . '/.github/workflows/deploy.yml');
        $this->assertSame(2, substr_count($w, '$SKIP_RASTER'), 'verificación y reparación excluyen las imágenes raster');
        $this->assertStringContainsString('mirror -R --no-perms --parallel=1 --verbose _deploy /htdocs', $w, 'la subida completa sí las incluye');
        foreach (['png', 'jpg', 'jpeg', 'webp', 'gif'] as $ext) $this->assertStringContainsString("-X '*.$ext'", $w);
    }
}

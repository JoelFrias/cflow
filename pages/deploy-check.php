<?php
// deploy-check.php — Verifica que los archivos subidos por FTP estén completos.
// Compara el tamaño en disco con deploy-manifest.json (lo genera el workflow de despliegue).
// Solo devuelve rutas con problema; no expone contenido ni credenciales.
header('Content-Type: application/json');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$root = dirname(__DIR__);                 // el manifiesto y las rutas que lista son de la raíz
$manifestFile = $root . '/deploy-manifest.json';
$manifest = is_readable($manifestFile) ? json_decode((string) file_get_contents($manifestFile), true) : null;
if (!is_array($manifest)) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'checked' => 0, 'bad' => ['deploy-manifest.json (falta o ilegible)']]);
    exit;
}

$bad = [];
foreach ($manifest as $path => $size) {
    $full = $root . '/' . $path;
    clearstatcache(true, $full);
    $actual = is_file($full) ? filesize($full) : -1;
    // El hosting vuelve a codificar las imágenes raster (JPEG/PNG/WebP/GIF) poco después de subirlas, así que su tamaño
    // en disco nunca coincide con el del repositorio (p. ej. og-image.jpg 54 538 → 89 212 bytes). Para ellas solo se
    // exige que existan y no estén vacías, que es lo que pasa cuando el FTP gratuito trunca un archivo.
    if (preg_match('/\.(png|jpe?g|webp|gif)$/i', $path)) {
        if ($actual <= 0) $bad[] = $path . ($actual < 0 ? ' (falta)' : ' (vacía: 0 bytes)');
        continue;
    }
    if ($actual !== (int) $size) $bad[] = $path . ($actual < 0 ? ' (falta)' : " ($actual de $size bytes)");
}
echo json_encode(['ok' => !$bad, 'checked' => count($manifest), 'bad' => $bad]);

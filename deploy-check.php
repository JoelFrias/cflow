<?php
// deploy-check.php — Verifica que los archivos subidos por FTP estén completos.
// Compara el tamaño en disco con deploy-manifest.json (lo genera el workflow de despliegue).
// Solo devuelve rutas con problema; no expone contenido ni credenciales.
header('Content-Type: application/json');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$manifestFile = __DIR__ . '/deploy-manifest.json';
$manifest = is_readable($manifestFile) ? json_decode((string) file_get_contents($manifestFile), true) : null;
if (!is_array($manifest)) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'checked' => 0, 'bad' => ['deploy-manifest.json (falta o ilegible)']]);
    exit;
}

$bad = [];
foreach ($manifest as $path => $size) {
    $full = __DIR__ . '/' . $path;
    clearstatcache(true, $full);
    $actual = is_file($full) ? filesize($full) : -1;
    if ($actual !== (int) $size) $bad[] = $path . ($actual < 0 ? ' (falta)' : " ($actual de $size bytes)");
}
echo json_encode(['ok' => !$bad, 'checked' => count($manifest), 'bad' => $bad]);

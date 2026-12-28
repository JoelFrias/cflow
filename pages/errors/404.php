<?php
// 404.php — Página no encontrada (Apache la usa con «ErrorDocument 404», ver .htaccess).
require_once __DIR__ . '/../../lib/public_page.php';
public_error_page(404, 'No encontramos esa página', 'La dirección no existe o fue movida. Revisa que esté bien escrita o vuelve al inicio.');

<?php
// 403.php — Acceso denegado (Apache la usa con «ErrorDocument 403», ver .htaccess).
require_once __DIR__ . '/../../lib/public_page.php';
public_error_page(403, 'Acceso denegado', 'No tienes permiso para ver esta página. Si crees que es un error, vuelve al inicio e inténtalo de nuevo.');

<?php
// 500.php — Error del servidor (Apache la usa con «ErrorDocument 500», ver .htaccess).
require_once __DIR__ . '/../../lib/public_page.php';
public_error_page(500, 'Algo salió mal', 'Tuvimos un problema en el servidor. Ya quedó registrado; inténtalo de nuevo en unos minutos.');

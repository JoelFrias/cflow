<?php
// bin/router.php — Solo para el servidor local (`php -S host:puerto bin/router.php`): php -S no lee .htaccess, así que
// aquí se repite la reescritura de las direcciones públicas que se sirven desde pages/.
require_once __DIR__ . '/../lib/view.php';   // CF_PAGE_URLS

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
foreach (CF_PAGE_URLS as $page) {
    if ($path === "/$page" || $path === "/$page.php") {
        require dirname(__DIR__) . "/pages/$page.php";
        return true;
    }
}
return false;   // el resto lo sirve php -S tal cual

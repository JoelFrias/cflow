#!/bin/zsh
# Inicia MariaDB (si hace falta) y el servidor PHP en http://localhost:8080
cd "$(dirname "$0")/.."
brew services start mariadb >/dev/null 2>&1
echo "CFlow en http://localhost:8080  (Ctrl+C para detener)"
php -S localhost:8080 bin/router.php

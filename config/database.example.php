<?php
// config/database.example.php — copia a config/database.php (ignorado por git).

// Carga simple de .env
$envFile = __DIR__ . '/../.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $_ENV[trim($k)] = trim($v);
    }
}
$env = fn(string $k, string $d = '') => $_ENV[$k] ?? getenv($k) ?: $d;

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=%s',
            $env('DB_HOST', 'localhost'), $env('DB_NAME', 'cflow'), $env('DB_CHARSET', 'utf8mb4')),
        $env('DB_USER', 'root'),
        $env('DB_PASS', ''),
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    error_log('DB connection error: ' . $e->getMessage());
    http_response_code(500);
    exit('Error de conexión a la base de datos.');
}

// La zona horaria (PHP y MySQL) y la sesión se configuran en lib/session.php
require_once __DIR__ . '/../lib/session.php';
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function isLoggedIn(): bool {
    return !empty($_SESSION['user_id']);
}

function redirectIfNotLoggedIn(): void {
    if (!isLoggedIn()) {
        $isAjax = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/ajax/');
        if ($isAjax) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Sesión expirada.']);
        } else {
            header('Location: index.php');
        }
        exit();
    }
}

<?php
declare(strict_types=1);

// Helper: never called directly. Provides config, DB connection, JSON output, CORS.

function config(): array {
    static $cfg = null;
    if ($cfg === null) {
        $serverPath = __DIR__ . '/../../config.php';
        $localPath = __DIR__ . '/config.local.php';
        if (is_file($serverPath)) {
            $cfg = require $serverPath;
        } elseif (is_file($localPath)) {
            $cfg = require $localPath;
        } else {
            json_response(500, ['error' => 'No database config. Copy api/config.local.example.php to api/config.local.php.']);
        }
        if (!is_array($cfg) || !isset($cfg['db_host'], $cfg['db_name'], $cfg['db_user'], $cfg['db_pass'])) {
            json_response(500, ['error' => 'Database config is incomplete.']);
        }
    }
    return $cfg;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $c = config();
        $dsn = "mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function json_response(int $status, array $data): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function read_json_body(): array {
    $data = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($data) ? $data : [];
}

function send_cors(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        $allowedOrigin = config()['frontend_origin'] ?? null;

        if ($allowedOrigin !== null && $origin !== $allowedOrigin) {
            json_response(403, ['error' => 'Origin not allowed.']);
        }
        if ($allowedOrigin !== null) {
            header("Access-Control-Allow-Origin: $allowedOrigin");
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type');
            header('Vary: Origin');
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

set_exception_handler(function (Throwable $e): void {
    error_log($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    json_response(500, ['error' => 'Server error.']);
});

send_cors(); // runs for every file that includes this helper

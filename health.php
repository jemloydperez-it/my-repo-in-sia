<?php
declare(strict_types=1);
require_once __DIR__ . '/_db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(405, ['error' => 'Method not allowed.']);
}

try {
    db()->query('SELECT 1');
    json_response(200, ['status' => 'ok', 'database' => 'connected']);
} catch (Throwable $e) {
    error_log($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    json_response(500, ['status' => 'error', 'database' => 'unreachable']);
}
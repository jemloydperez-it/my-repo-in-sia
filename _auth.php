<?php
declare(strict_types=1);
require_once __DIR__ . '/_db.php';

const REGISTRAR_EMAIL = 'registrar@lcc.edu';

function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

function set_authenticated_user(array $user): void {
    start_session();
    session_regenerate_id(true);
    $_SESSION['user'] = $user;
}

function require_login(): array {
    start_session();
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user) || !isset($user['student_id'], $user['role'])) {
        json_response(401, ['error' => 'Login required.']);
    }
    if ($user['role'] === 'student') {
        $stmt = db()->prepare('SELECT is_active FROM students WHERE student_id = ?');
        $stmt->execute([(int)$user['student_id']]);
        if (!(int)$stmt->fetchColumn()) {
            $_SESSION = [];
            session_destroy();
            json_response(401, ['error' => 'Student account is inactive.']);
        }
    }
    return $user;
}

function require_registrar(): array {
    $user = require_login();
    if ($user['role'] !== 'registrar') {
        json_response(403, ['error' => 'Registrar access required.']);
    }
    return $user;
}

function require_self_or_registrar(int $studentId): array {
    $user = require_login();
    if ($user['role'] !== 'registrar' && (int)$user['student_id'] !== $studentId) {
        json_response(403, ['error' => 'You may only access your own student record.']);
    }
    return $user;
}

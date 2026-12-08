<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';

switch ($_SERVER['REQUEST_METHOD']) {
    case 'POST': // Log in
        $in = read_json_body();
        $identifier = trim((string)($in['identifier'] ?? $in['email'] ?? $in['username'] ?? ''));
        $emailIdentifier = strtolower($identifier);
        $password = (string)($in['password'] ?? '');
        if ($identifier === '' || $password === '') {
            json_response(422, ['error' => 'Email and password are required.']);
        }

        $cfg = config();
        $registrarEmail = REGISTRAR_EMAIL;
        $registrarPasswordHash = (string)($cfg['registrar_password_hash'] ?? '');
        if ($registrarPasswordHash === '') {
            $environmentHash = getenv('DANGALLUMINA_REGISTRAR_PASSWORD_HASH');
            $registrarPasswordHash = $environmentHash === false ? '' : $environmentHash;
        }

        $isAdmin = $emailIdentifier === strtolower($registrarEmail);

        if ($isAdmin) {
            if ($emailIdentifier !== strtolower($registrarEmail)) {
                json_response(401, ['error' => 'Email or password is incorrect.']);
            }
            if ($registrarPasswordHash === '' || !password_verify($password, $registrarPasswordHash)) {
                json_response(401, ['error' => 'Email or password is incorrect.']);
            }
            $row = [
                'student_id' => 0,
                'student_number' => null,
                'first_name' => 'Registrar',
                'last_name' => '',
                'email' => $registrarEmail,
                'role' => 'registrar',
            ];
        } else {
            $stmt = db()->prepare(
                'SELECT s.student_id, s.student_number, s.first_name, s.last_name, s.email,
                        u.password_hash, u.role
                 FROM users u
                 INNER JOIN students s ON s.student_id = u.student_id
                 WHERE LOWER(s.email) = ? AND u.role = ?'
            );
            $stmt->execute([$emailIdentifier, 'student']);
            $row = $stmt->fetch();

            if (
                !$row
                || !is_string($row['password_hash'])
                || !password_verify($password, $row['password_hash'])
            ) {
                json_response(401, ['error' => 'Email or password is incorrect.']);
            }
            unset($row['password_hash']);
            $row['student_id'] = (int)$row['student_id'];
        }

        set_authenticated_user($row);
        json_response(200, ['user' => $row]);

    case 'GET': // Who is logged in?
        json_response(200, ['user' => require_login()]);

    case 'DELETE': // Log out
        start_session();
        $cookie = session_get_cookie_params();
        $_SESSION = [];
        session_destroy();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'] ?? 'Lax',
        ]);
        json_response(200, ['message' => 'Logged out.']);

    default:
        json_response(405, ['error' => 'Method not allowed.']);
}
<?php
declare(strict_types=1);
require_once __DIR__ . '/_rules.php';
require_once __DIR__ . '/_auth.php';

$pdo = db();

const STUDENT_FIELDS = ['student_number', 'first_name', 'last_name', 'email'];
const STUDENT_STATUSES = ['enrolled', 'graduated', 'withdrawn'];

function clean_student(array $in): array {
    if (array_key_exists('role', $in)) {
        json_response(422, ['error' => 'Role is not editable here.']);
    }

    $data = [];
    foreach (STUDENT_FIELDS as $field) {
        $data[$field] = trim((string)($in[$field] ?? ''));
        if ($data[$field] === '') {
            json_response(422, ['error' => "$field is required."]);
        }
    }

    $data['email'] = strtolower($data['email']);
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        json_response(422, ['error' => 'Email is not valid.']);
    }
    if ($data['email'] === REGISTRAR_EMAIL) {
        json_response(409, ['error' => 'The Registrar email is reserved.']);
    }

    // Status is optional; the database defaults it to 'enrolled'
    if (array_key_exists('status', $in)) {
        $status = (string)$in['status'];
        if (!in_array($status, STUDENT_STATUSES, true)) {
            json_response(422, ['error' => 'Status must be enrolled, graduated, or withdrawn.']);
        }
        $data['status'] = $status;
    }

    if (array_key_exists('password', $in) && trim((string)$in['password']) !== '') {
        $password = (string)$in['password'];
        if (strlen($password) < 6) {
            json_response(422, ['error' => 'Password must be at least 6 characters.']);
        }
        $data['password'] = $password;
    }

    return $data;
}

function assert_unique_number(PDO $pdo, string $number, ?int $exceptId = null): void {
    $stmt = $pdo->prepare('SELECT student_id FROM students WHERE student_number = ?');
    $stmt->execute([$number]);
    $found = $stmt->fetchColumn();
    if ($found !== false && (int)$found !== $exceptId) {
        json_response(409, ['error' => "Student number $number already exists."]);
    }
}

function assert_unique_email(PDO $pdo, string $email, ?int $exceptId = null): void {
    $stmt = $pdo->prepare('SELECT student_id FROM students WHERE email = ?');
    $stmt->execute([$email]);
    $found = $stmt->fetchColumn();
    if ($found !== false && (int)$found !== $exceptId) {
        json_response(409, ['error' => "Email $email is already in use."]);
    }
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if (isset($_GET['id'])) {
            $id = (int)$_GET['id'];
            require_self_or_registrar($id);
            $stmt = $pdo->prepare(
                'SELECT student_id, student_number, first_name, last_name, email, status
                 FROM students WHERE student_id = ?'
            );
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) json_response(404, ['error' => 'Student not found.']);
            json_response(200, ['student' => $row]);
        }

        require_registrar();
        $rows = $pdo->query(
            'SELECT student_id, student_number, first_name, last_name, email, status
             FROM students ORDER BY last_name, first_name'
        )->fetchAll();
        json_response(200, ['students' => $rows]);

    case 'POST':
        require_registrar();
        $data = clean_student(read_json_body());
        assert_unique_number($pdo, $data['student_number']);
        assert_unique_email($pdo, $data['email']);

        $password = (string)($data['password'] ?? 'password123');
        unset($data['password']);

        $cols = array_keys($data);
        $pdo->beginTransaction();
        try {
            $sql = 'INSERT INTO students (' . implode(', ', $cols) . ') VALUES ('
                 . implode(', ', array_fill(0, count($cols), '?')) . ')';
            $pdo->prepare($sql)->execute(array_values($data));
            $studentId = (int)$pdo->lastInsertId();
            $pdo->prepare(
                'INSERT INTO users (username, password_hash, role, student_id) VALUES (?, ?, ?, ?)'
            )->execute([
                $data['email'],
                password_hash($password, PASSWORD_DEFAULT),
                'student',
                $studentId,
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        json_response(201, ['message' => 'Student added.', 'student_id' => $studentId]);

    case 'PUT':
        require_registrar();
        $id = (int)($_GET['id'] ?? 0);
        if (!student_exists($id)) json_response(404, ['error' => 'Student not found.']);

        $data = clean_student(read_json_body());
        assert_unique_number($pdo, $data['student_number'], $id);
        assert_unique_email($pdo, $data['email'], $id);

        $password = $data['password'] ?? null;
        unset($data['password']);
        $sets = implode(', ', array_map(fn($c) => "$c = ?", array_keys($data)));
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE students SET $sets WHERE student_id = ?")
                ->execute([...array_values($data), $id]);
            $userStmt = $pdo->prepare(
                'SELECT user_id FROM users WHERE student_id = ? AND role = ?'
            );
            $userStmt->execute([$id, 'student']);
            if ($userStmt->fetchColumn() !== false) {
                $pdo->prepare('UPDATE users SET username = ? WHERE student_id = ?')
                    ->execute([$data['email'], $id]);
            } else {
                $pdo->prepare(
                    'INSERT INTO users (username, password_hash, role, student_id) VALUES (?, ?, ?, ?)'
                )->execute([
                    $data['email'],
                    password_hash($password ?? 'password123', PASSWORD_DEFAULT),
                    'student',
                    $id,
                ]);
            }
            if ($password !== null) {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE student_id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        json_response(200, ['message' => 'Student updated.']);

    case 'DELETE':
        require_registrar();
        $id = (int)($_GET['id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM students WHERE student_id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) json_response(404, ['error' => 'Student not found.']);
        json_response(200, ['message' => 'Student deleted.']);

    default:
        json_response(405, ['error' => 'Method not allowed.']);
}
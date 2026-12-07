<?php
declare(strict_types=1);
require_once __DIR__ . '/_rules.php';
require_once __DIR__ . '/_auth.php';

$pdo = db();

function clean_student(array $in, bool $isNew): array {
    $data = [];
    foreach (['student_number', 'first_name', 'last_name', 'email'] as $field) {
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
    if (isset($in['role']) && $in['role'] !== 'student') {
        json_response(422, ['error' => 'Student records must use the student role.']);
    }
    $data['role'] = 'student';

    if (array_key_exists('password', $in)) {
        json_response(422, ['error' => 'Students must set their own password when registering.']);
    }
    if ($isNew) {
        $data['password'] = null;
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
                'SELECT student_id, student_number, first_name, last_name, email, role
                 FROM students WHERE student_id = ?'
            );
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) json_response(404, ['error' => 'Student not found.']);
            json_response(200, ['student' => $row]);
        }
        require_registrar();
        $rows = $pdo->query(
            'SELECT student_id, student_number, first_name, last_name, email, role, is_active
             FROM students ORDER BY last_name, first_name'
        )->fetchAll();
        foreach ($rows as &$row) {
            $row['is_active'] = (bool)$row['is_active'];
        }
        unset($row);
        json_response(200, ['students' => $rows]);

    case 'POST':
        require_registrar();
        $data = clean_student(read_json_body(), true);
        assert_unique_number($pdo, $data['student_number']);
        assert_unique_email($pdo, $data['email']);

        $cols = array_keys($data);
        $sql = 'INSERT INTO students (' . implode(', ', $cols) . ') VALUES ('
             . implode(', ', array_fill(0, count($cols), '?')) . ')';
        $pdo->prepare($sql)->execute(array_values($data));
        json_response(201, ['message' => 'Student added.', 'student_id' => (int)$pdo->lastInsertId()]);

    case 'PUT':
        require_registrar();
        $id = (int)($_GET['id'] ?? 0);
        if (!student_exists($id)) json_response(404, ['error' => 'Student not found.']);

        $data = clean_student(read_json_body(), false);
        assert_unique_number($pdo, $data['student_number'], $id);
        assert_unique_email($pdo, $data['email'], $id);

        $sets = implode(', ', array_map(fn($c) => "$c = ?", array_keys($data)));
        $pdo->prepare("UPDATE students SET $sets WHERE student_id = ?")
            ->execute([...array_values($data), $id]);
        json_response(200, ['message' => 'Student updated.']);

    case 'PATCH':
        require_registrar();
        $id = (int)($_GET['id'] ?? 0);
        $in = read_json_body();
        if (!array_key_exists('is_active', $in) || !in_array($in['is_active'], [true, false, 0, 1], true)) {
            json_response(422, ['error' => 'is_active must be true or false.']);
        }
        $stmt = $pdo->prepare(
            'UPDATE students SET is_active = ? WHERE student_id = ? AND role = ?'
        );
        $stmt->execute([(int)$in['is_active'], $id, 'student']);
        if ($stmt->rowCount() === 0) {
            $check = $pdo->prepare('SELECT 1 FROM students WHERE student_id = ? AND role = ?');
            $check->execute([$id, 'student']);
            if (!$check->fetchColumn()) json_response(404, ['error' => 'Student not found.']);
        }
        json_response(200, ['message' => 'Student status updated.']);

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
<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(405, ['error' => 'Method not allowed.']);
}

$in = read_json_body();
$studentNumber = trim((string)($in['student_number'] ?? ''));
$firstName = trim((string)($in['first_name'] ?? ''));
$lastName = trim((string)($in['last_name'] ?? ''));
$email = strtolower(trim((string)($in['email'] ?? '')));
$password = (string)($in['password'] ?? '');

foreach ([
    'student number' => $studentNumber,
    'first name' => $firstName,
    'last name' => $lastName,
    'email' => $email,
    'password' => $password,
] as $field => $value) {
    if ($value === '') {
        json_response(422, ['error' => ucfirst($field) . ' is required.']);
    }
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(422, ['error' => 'Email is not valid.']);
}
if ($email === REGISTRAR_EMAIL) {
    json_response(409, ['error' => 'The Registrar email is reserved.']);
}
if (strlen($password) < 8) {
    json_response(422, ['error' => 'Password must be at least 8 characters.']);
}

$pdo = db();
$pdo->beginTransaction();
$stmt = $pdo->prepare(
    'SELECT student_id, student_number, first_name, last_name, email, password
     FROM students
     WHERE student_number = ? OR LOWER(email) = ?
     FOR UPDATE'
);
$stmt->execute([$studentNumber, $email]);
$matches = $stmt->fetchAll();

if (count($matches) > 1) {
    $pdo->rollBack();
    json_response(409, ['error' => 'Student number or email is already in use.']);
}

if ($matches) {
    $existing = $matches[0];
    if (
        $existing['student_number'] !== $studentNumber
        || strtolower($existing['email']) !== $email
    ) {
        $pdo->rollBack();
        json_response(409, ['error' => 'Student number or email is already in use.']);
    }
    if ($existing['password'] !== null) {
        $pdo->rollBack();
        json_response(409, ['error' => 'This student account is already registered.']);
    }
    if (
        strtolower($existing['first_name']) !== strtolower($firstName)
        || strtolower($existing['last_name']) !== strtolower($lastName)
    ) {
        $pdo->rollBack();
        json_response(409, ['error' => 'Student details do not match the existing record.']);
    }

    $studentId = (int)$existing['student_id'];
    $update = $pdo->prepare('UPDATE students SET password = ? WHERE student_id = ? AND password IS NULL');
    $update->execute([password_hash($password, PASSWORD_DEFAULT), $studentId]);
    if ($update->rowCount() !== 1) {
        $pdo->rollBack();
        json_response(409, ['error' => 'This student account is already registered.']);
    }
    $user = [
        'student_id' => $studentId,
        'student_number' => $existing['student_number'],
        'first_name' => $existing['first_name'],
        'last_name' => $existing['last_name'],
        'email' => $existing['email'],
        'role' => 'student',
    ];
} else {
    $stmt = $pdo->prepare(
        'INSERT INTO students (student_number, first_name, last_name, email, password, role)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $studentNumber,
        $firstName,
        $lastName,
        $email,
        password_hash($password, PASSWORD_DEFAULT),
        'student',
    ]);
    $user = [
        'student_id' => (int)$pdo->lastInsertId(),
        'student_number' => $studentNumber,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'email' => $email,
        'role' => 'student',
    ];
}

$pdo->commit();
set_authenticated_user($user);
json_response(201, ['user' => $user]);

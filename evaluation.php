<?php
declare(strict_types=1);
require_once __DIR__ . '/_rules.php';
require_once __DIR__ . '/_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(405, ['error' => 'Method not allowed.']);
}

$studentId = (int)($_GET['student_id'] ?? 0);
if ($studentId <= 0) {
    json_response(422, ['error' => 'student_id is required.']);
}
require_self_or_registrar($studentId);

$pdo = db();

$s = $pdo->prepare('SELECT student_id, student_number, first_name, last_name FROM students WHERE student_id = ?');
$s->execute([$studentId]);
$student = $s->fetch();
if (!$student) json_response(404, ['error' => 'Student not found.']);

$g = $pdo->prepare('SELECT subject, units, grade FROM grades WHERE student_id = ?');
$g->execute([$studentId]);
$grades = $g->fetchAll();

$criteriaStmt = $pdo->prepare(
    'SELECT honor_name, minimum_gwa, maximum_gwa, lowest_grade_allowed
     FROM honors_criteria WHERE status = ? ORDER BY minimum_gwa'
);
$criteriaStmt->execute(['active']);
$criteria = $criteriaStmt->fetchAll();

json_response(200, [
    'student'    => $student,
    'grades'     => $grades,
    'evaluation' => evaluate_honors($grades, $criteria),
]);
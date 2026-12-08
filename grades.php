<?php
declare(strict_types=1);
require_once __DIR__ . '/_rules.php';
require_once __DIR__ . '/_auth.php';

$pdo = db();

function read_grade_input(): array {
    $in = read_json_body();
    $subject = trim((string)($in['subject'] ?? ''));
    if ($subject === '') {
        json_response(422, ['error' => 'subject is required.']);
    }
    return [
        'subject' => $subject,
        'units'   => validate_units($in['units'] ?? null),
        'grade'   => validate_grade($in['grade'] ?? null),
        'student_id' => (int)($in['student_id'] ?? 0),
    ];
}

function assert_no_duplicate_subject(PDO $pdo, int $studentId, string $subject, ?int $exceptGradeId = null): void {
    $stmt = $pdo->prepare('SELECT grade_id FROM grades WHERE student_id = ? AND subject = ?');
    $stmt->execute([$studentId, $subject]);
    $found = $stmt->fetchColumn();
    if ($found !== false && (int)$found !== $exceptGradeId) {
        json_response(409, ['error' => "$subject is already recorded for this student. Update it instead."]);
    }
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        $studentId = (int)($_GET['student_id'] ?? 0);
        if ($studentId <= 0) json_response(422, ['error' => 'student_id is required.']);
        require_self_or_registrar($studentId);

        $stmt = $pdo->prepare(
            'SELECT grade_id, student_id, subject, units, grade FROM grades
             WHERE student_id = ? ORDER BY subject'
        );
        $stmt->execute([$studentId]);
        json_response(200, ['grades' => $stmt->fetchAll()]);

    case 'POST':
        require_registrar();
        $g = read_grade_input();
        if (!student_exists($g['student_id'])) json_response(404, ['error' => 'Student not found.']);
        assert_no_duplicate_subject($pdo, $g['student_id'], $g['subject']);

        $pdo->prepare('INSERT INTO grades (student_id, subject, units, grade) VALUES (?, ?, ?, ?)')
            ->execute([$g['student_id'], $g['subject'], $g['units'], $g['grade']]);
        json_response(201, ['message' => 'Grade added.', 'grade_id' => (int)$pdo->lastInsertId()]);

    case 'PUT':
        require_registrar();
        $id = (int)($_GET['id'] ?? 0);
        $existing = $pdo->prepare('SELECT student_id FROM grades WHERE grade_id = ?');
        $existing->execute([$id]);
        $row = $existing->fetch();
        if (!$row) json_response(404, ['error' => 'Grade not found.']);

        $g = read_grade_input();
        $studentId = (int)$row['student_id']; // the student never changes
        assert_no_duplicate_subject($pdo, $studentId, $g['subject'], $id);

        $pdo->prepare('UPDATE grades SET subject = ?, units = ?, grade = ? WHERE grade_id = ?')
            ->execute([$g['subject'], $g['units'], $g['grade'], $id]);
        json_response(200, ['message' => 'Grade updated.']);

    case 'DELETE':
        require_registrar();
        $stmt = $pdo->prepare('DELETE FROM grades WHERE grade_id = ?');
        $stmt->execute([(int)($_GET['id'] ?? 0)]);
        if ($stmt->rowCount() === 0) json_response(404, ['error' => 'Grade not found.']);
        json_response(200, ['message' => 'Grade deleted.']);

    default:
        json_response(405, ['error' => 'Method not allowed.']);
}
<?php
declare(strict_types=1);
require_once __DIR__ . '/_rules.php';
require_once __DIR__ . '/_auth.php';

$pdo = db();

function read_criteria_input(): array {
    $in = read_json_body();
    $name = trim((string)($in['honor_name'] ?? ''));
    if ($name === '') {
        json_response(422, ['error' => 'honor_name is required.']);
    }
    $min = validate_grade($in['minimum_gwa'] ?? null);
    $max = validate_grade($in['maximum_gwa'] ?? null);
    $low = validate_grade($in['lowest_grade_allowed'] ?? null);
    if ($min > $max) {
        json_response(422, ['error' => 'minimum_gwa cannot be higher than maximum_gwa.']);
    }
    return ['honor_name' => $name, 'minimum_gwa' => $min,
            'maximum_gwa' => $max, 'lowest_grade_allowed' => $low];
}

function assert_unique_honor(PDO $pdo, string $name, ?int $exceptId = null): void {
    $stmt = $pdo->prepare('SELECT criteria_id FROM honors_criteria WHERE honor_name = ?');
    $stmt->execute([$name]);
    $found = $stmt->fetchColumn();
    if ($found !== false && (int)$found !== $exceptId) {
        json_response(409, ['error' => "The honor \"$name\" already exists."]);
    }
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        require_registrar();
        $rows = $pdo->query(
            'SELECT criteria_id, honor_name, minimum_gwa, maximum_gwa, lowest_grade_allowed
             FROM honors_criteria ORDER BY minimum_gwa'
        )->fetchAll();
        json_response(200, ['honors_criteria' => $rows]);

    case 'POST':
        require_registrar();
        $c = read_criteria_input();
        assert_unique_honor($pdo, $c['honor_name']);
        $pdo->prepare(
            'INSERT INTO honors_criteria (honor_name, minimum_gwa, maximum_gwa, lowest_grade_allowed)
             VALUES (?, ?, ?, ?)'
        )->execute([$c['honor_name'], $c['minimum_gwa'], $c['maximum_gwa'], $c['lowest_grade_allowed']]);
        json_response(201, ['message' => 'Honors criteria added.', 'criteria_id' => (int)$pdo->lastInsertId()]);

    case 'PUT':
        require_registrar();
        $id = (int)($_GET['id'] ?? 0);
        $c = read_criteria_input();
        assert_unique_honor($pdo, $c['honor_name'], $id);
        $stmt = $pdo->prepare(
            'UPDATE honors_criteria SET honor_name = ?, minimum_gwa = ?, maximum_gwa = ?, lowest_grade_allowed = ?
             WHERE criteria_id = ?'
        );
        $stmt->execute([$c['honor_name'], $c['minimum_gwa'], $c['maximum_gwa'], $c['lowest_grade_allowed'], $id]);
        if ($stmt->rowCount() === 0) {
            $check = $pdo->prepare('SELECT 1 FROM honors_criteria WHERE criteria_id = ?');
            $check->execute([$id]);
            if (!$check->fetchColumn()) json_response(404, ['error' => 'Honors criteria not found.']);
        }
        json_response(200, ['message' => 'Honors criteria updated.']);

    case 'DELETE':
        require_registrar();
        $stmt = $pdo->prepare('DELETE FROM honors_criteria WHERE criteria_id = ?');
        $stmt->execute([(int)($_GET['id'] ?? 0)]);
        if ($stmt->rowCount() === 0) json_response(404, ['error' => 'Honors criteria not found.']);
        json_response(200, ['message' => 'Honors criteria deleted.']);

    default:
        json_response(405, ['error' => 'Method not allowed.']);
}
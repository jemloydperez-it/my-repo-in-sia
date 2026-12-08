<?php
declare(strict_types=1);
require_once __DIR__ . '/_db.php';

// Helper: all grading rules live here. Never called directly.
// Scale: 1.00 is the best grade, 5.00 is failing.

const GRADE_BEST = 1.00;
const GRADE_FAIL = 5.00;

function validate_grade(mixed $grade): float {
    if (!is_numeric($grade) || $grade < GRADE_BEST || $grade > GRADE_FAIL) {
        json_response(422, ['error' => 'Grade must be a number from 1.00 to 5.00.']);
    }
    return round((float)$grade, 2);
}

function validate_units(mixed $units): int {
    if (!is_numeric($units)) {
        json_response(422, ['error' => 'Units must be a positive whole number.']);
    }
    $value = (float)$units;
    if (!is_finite($value) || $value <= 0 || floor($value) !== $value || $value > PHP_INT_MAX) {
        json_response(422, ['error' => 'Units must be a positive whole number.']);
    }
    return (int)$value;
}

function student_exists(int $studentId): bool {
    $stmt = db()->prepare('SELECT 1 FROM students WHERE student_id = ?');
    $stmt->execute([$studentId]);
    return (bool)$stmt->fetchColumn();
}

// GWA = sum(units x grade) / sum(units)
function compute_gwa(array $grades): float {
    $totalUnits = 0;
    $weighted = 0.0;
    foreach ($grades as $g) {
        $totalUnits += (int)$g['units'];
        $weighted   += (int)$g['units'] * (float)$g['grade'];
    }
    return $totalUnits > 0 ? round($weighted / $totalUnits, 2) : 0.0;
}

// Returns the highest honor the student qualifies for, or the reasons they do not.
function evaluate_honors(array $grades, array $criteria): array {
    if (count($grades) === 0) {
        return ['gwa' => 0.0, 'honor' => null, 'eligible' => false,
                'reasons' => ['No grades have been recorded yet.']];
    }
    if (count($criteria) === 0) {
        return ['gwa' => compute_gwa($grades), 'honor' => null, 'eligible' => false,
                'reasons' => ['The Registrar has not set any honors criteria.']];
    }

    $gwa = compute_gwa($grades);

    // Check the highest honor first (lowest minimum GWA).
    usort($criteria, fn($a, $b) => (float)$a['minimum_gwa'] <=> (float)$b['minimum_gwa']);

    $failures = [];
    foreach ($criteria as $c) {
        $min     = (float)$c['minimum_gwa'];
        $max     = (float)$c['maximum_gwa'];
        $lowest  = (float)$c['lowest_grade_allowed'];
        $reasons = [];

        if ($gwa < $min || $gwa > $max) {
            $reasons[] = "Your GWA of $gwa is outside the range $min to $max for {$c['honor_name']}.";
        }
        foreach ($grades as $g) {
            if ((float)$g['grade'] > $lowest) {
                $reasons[] = "{$g['subject']} has a grade of {$g['grade']}, which is lower than the minimum allowed ($lowest) for {$c['honor_name']}.";
            }
        }

        if (count($reasons) === 0) {
            return ['gwa' => $gwa, 'honor' => $c['honor_name'], 'eligible' => true, 'reasons' => []];
        }
        $failures[] = $reasons;
    }

    // Not eligible for any honor: show the reasons from the closest criterion.
    usort($failures, fn($a, $b) => count($a) <=> count($b));
    return ['gwa' => $gwa, 'honor' => null, 'eligible' => false, 'reasons' => $failures[0]];
}
<?php

header('Content-Type: application/json');
require_once __DIR__ . '/check_session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/availability.php';
require_once __DIR__ . '/lib/courses.php';
require_once __DIR__ . '/lib/semester.php';

$userId = require_login();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$pdo = get_db();

if (!empty($input['remove_course_id'])) {
    $stmt = $pdo->prepare('DELETE FROM user_courses WHERE user_id = ? AND course_id = ?');
    $stmt->execute([$userId, (int) $input['remove_course_id']]);

    // Progress only applies to courses I am currently taking.
    ensure_standing_tables($pdo);
    $pdo->prepare('DELETE FROM course_progress WHERE user_id = ? AND course_id = ?')
        ->execute([$userId, (int) $input['remove_course_id']]);
}

if (isset($input['courses']) && is_array($input['courses'])) {
    foreach ($input['courses'] as $course) {
        $code = trim($course['course_code'] ?? '');
        $section = trim($course['section'] ?? '');
        $name = trim($course['course_name'] ?? '');
        if ($code === '') {
            continue;
        }

        $courseId = find_or_create_course($pdo, $code, $section, $name);

        enroll_in_current_term($pdo, $userId, $courseId);
    }
}

if (array_key_exists('preferred_locations', $input) || array_key_exists('availability', $input)) {
    $locations = trim($input['preferred_locations'] ?? '');
    $availability = encode_availability($input['availability'] ?? []);

    $stmt = $pdo->prepare('UPDATE users SET preferred_locations = ?, availability = ? WHERE id = ?');
    $stmt->execute([$locations, $availability, $userId]);
}

echo json_encode(['success' => true]);

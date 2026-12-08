<?php

header('Content-Type: application/json');
require_once __DIR__ . '/check_session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/grades.php';
require_once __DIR__ . '/lib/semester.php';

function fail(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode(['error' => $message]);
    exit;
}

$userId = require_login();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$courseId = (int) ($input['course_id'] ?? 0);
$willing = parse_available_flag($input['willing'] ?? null);

if ($courseId <= 0 || $willing === null) {
    fail(422, 'Choose yes or no for one of your current courses.');
}

$pdo = get_db();
ensure_standing_tables($pdo);
$term = current_term($pdo);

$stmt = $pdo->prepare('
    SELECT p.status FROM user_courses uc
    LEFT JOIN course_progress p ON p.user_id = uc.user_id AND p.course_id = uc.course_id
    WHERE uc.user_id = ? AND uc.course_id = ? AND uc.term = ?
');
$stmt->execute([$userId, $courseId, $term]);
$row = $stmt->fetch();
if ($row === false) {
    fail(404, 'That course is not in your current courses.');
}
$progress = $row['status'] ?? null;
if ($willing && !willing_allowed($progress)) {
    fail(409, 'Mark the course as Passing first. Only students who are passing can offer to help.');
}

$pdo->prepare('UPDATE course_progress SET willing_to_help = ? WHERE user_id = ? AND course_id = ?')
    ->execute([$willing ? 1 : 0, $userId, $courseId]);

echo json_encode(['success' => true, 'willing_to_help' => $willing]);

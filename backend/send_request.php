<?php

header('Content-Type: application/json');
require_once __DIR__ . '/check_session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/courses.php';
require_once __DIR__ . '/lib/safety.php';

function fail(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode(['error' => $message]);
    exit;
}

$userId = require_login();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$receiverId = (int) ($input['receiver_id'] ?? 0);

if ($receiverId <= 0 || $receiverId === $userId) {
    fail(422, 'Pick another student to send a request to.');
}

$pdo = get_db();

$stmt = $pdo->prepare('SELECT 1 FROM users WHERE id = ?');
$stmt->execute([$receiverId]);
if (!$stmt->fetchColumn()) {
    fail(404, 'That student no longer exists.');
}

// Only classmates, or a student who passed a course you are failing (or the reverse), can be
// sent a request. This also keeps strangers from being spammed. A block gives the same answer,
// so a blocked student cannot tell they were blocked.
$courseId = is_blocked_either($pdo, $userId, $receiverId) ? null : connection_course_id($pdo, $userId, $receiverId);
if ($courseId === null) {
    fail(403, 'You can only send requests to students who share a course with you or can help with one.');
}

$stmt = $pdo->prepare('
    SELECT 1 FROM buddy_requests
    WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)
');
$stmt->execute([$userId, $receiverId, $receiverId, $userId]);
if ($stmt->fetchColumn()) {
    fail(409, 'There is already a request between you two.');
}

$pdo->prepare('INSERT INTO buddy_requests (sender_id, receiver_id, course_id) VALUES (?, ?, ?)')
    ->execute([$userId, $receiverId, $courseId]);

echo json_encode(['success' => true, 'request_status' => 'pending']);

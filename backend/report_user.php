<?php

header('Content-Type: application/json');
require_once __DIR__ . '/check_session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/grades.php';
require_once __DIR__ . '/lib/safety.php';

function fail(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode(['error' => $message]);
    exit;
}

$userId = require_login();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$targetId = (int) ($input['user_id'] ?? 0);
$reason = clean_report_reason($input['reason'] ?? null);
$alsoBlock = parse_available_flag($input['block'] ?? false) === true;

if ($targetId <= 0 || $targetId === $userId) {
    fail(422, 'Choose a student to report.');
}
if ($reason === null) {
    fail(422, 'Tell us what happened in ' . REPORT_REASON_MIN . ' to ' . REPORT_REASON_MAX . ' characters.');
}

$pdo = get_db();
ensure_safety_tables($pdo);

$stmt = $pdo->prepare('SELECT 1 FROM users WHERE id = ?');
$stmt->execute([$targetId]);
if (!$stmt->fetchColumn()) {
    fail(404, 'That student no longer exists.');
}

$pdo->prepare('INSERT INTO user_reports (reporter_id, reported_id, reason) VALUES (?, ?, ?)')
    ->execute([$userId, $targetId, $reason]);
if ($alsoBlock) {
    block_student($pdo, $userId, $targetId);
}

echo json_encode(['success' => true, 'blocked' => $alsoBlock]);

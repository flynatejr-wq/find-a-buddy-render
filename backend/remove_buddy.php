<?php

header('Content-Type: application/json');
require_once __DIR__ . '/check_session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/sessions.php';

function fail(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode(['error' => $message]);
    exit;
}

$userId = require_login();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$buddyId = (int) ($input['user_id'] ?? 0);
if ($buddyId <= 0 || $buddyId === $userId) {
    fail(422, 'Choose a buddy to remove.');
}

$pdo = get_db();
ensure_sessions_table($pdo);

// Ends the buddy connection. Either student can send a new request later.
$stmt = $pdo->prepare("
    DELETE FROM buddy_requests
    WHERE status = 'accepted' AND ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
");
$stmt->execute([$userId, $buddyId, $buddyId, $userId]);
if ($stmt->rowCount() === 0) {
    fail(404, 'That student is not one of your buddies.');
}
$pdo->prepare('DELETE FROM study_sessions WHERE (proposer_id = ? AND buddy_id = ?) OR (proposer_id = ? AND buddy_id = ?)')
    ->execute([$userId, $buddyId, $buddyId, $userId]);

echo json_encode(['success' => true]);

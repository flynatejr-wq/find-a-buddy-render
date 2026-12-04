<?php

header('Content-Type: application/json');
require_once __DIR__ . '/check_session.php';
require_once __DIR__ . '/db.php';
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
$action = $input['action'] ?? '';

if ($targetId <= 0 || $targetId === $userId || !in_array($action, ['block', 'unblock'], true)) {
    fail(422, 'Choose a student to block or unblock.');
}

$pdo = get_db();
$stmt = $pdo->prepare('SELECT 1 FROM users WHERE id = ?');
$stmt->execute([$targetId]);
if (!$stmt->fetchColumn()) {
    fail(404, 'That student no longer exists.');
}

if ($action === 'block') {
    block_student($pdo, $userId, $targetId);
} else {
    unblock_student($pdo, $userId, $targetId);
}

echo json_encode(['success' => true, 'blocked' => $action === 'block']);

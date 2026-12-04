<?php

header('Content-Type: application/json');
require_once __DIR__ . '/check_session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/safety.php';

$userId = require_login();
$pdo = get_db();
ensure_safety_tables($pdo);

// Students I have blocked (first name only, same as everywhere else in the app).
$stmt = $pdo->prepare('
    SELECT u.id, u.first_name
    FROM user_blocks b
    JOIN users u ON u.id = b.blocked_id
    WHERE b.blocker_id = ?
    ORDER BY u.first_name
');
$stmt->execute([$userId]);

echo json_encode(['blocked' => array_map(fn($r) => ['user_id' => (int) $r['id'], 'first_name' => $r['first_name']], $stmt->fetchAll())]);

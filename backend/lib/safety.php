<?php

require_once __DIR__ . '/sessions.php';

const LOGIN_FAILURE_LIMIT = 10;      // wrong passwords allowed for one account...
const LOGIN_WINDOW_SECONDS = 900;    // ...within this many seconds (15 minutes)
const REPORT_REASON_MIN = 10;
const REPORT_REASON_MAX = 500;

/** True once an account has had too many failed sign-in attempts recently. */
function login_failure_limit_reached(int $recentFailures): bool
{
    return $recentFailures >= LOGIN_FAILURE_LIMIT;
}

/** Returns the trimmed report reason, or null if it is too short, too long or not text. */
function clean_report_reason($value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $value = trim($value);
    $length = mb_strlen($value);
    if ($length < REPORT_REASON_MIN || $length > REPORT_REASON_MAX) {
        return null;
    }
    return $value;
}

/** Creates the blocking, reporting and sign-in failure tables if they do not exist (MySQL and Postgres). */
function ensure_safety_tables(PDO $pdo): void
{
    $isPostgres = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
    $id = $isPostgres ? 'SERIAL PRIMARY KEY' : 'INT AUTO_INCREMENT PRIMARY KEY';

    $pdo->exec('CREATE TABLE IF NOT EXISTS user_blocks (
        blocker_id INT NOT NULL,
        blocked_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (blocker_id, blocked_id),
        FOREIGN KEY (blocker_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (blocked_id) REFERENCES users(id) ON DELETE CASCADE
    )');
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_reports (
        id $id,
        reporter_id INT NOT NULL,
        reported_id INT NOT NULL,
        reason VARCHAR(500) NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'open',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (reported_id) REFERENCES users(id) ON DELETE CASCADE
    )");
    // Failed sign-ins by email address. Rows older than the window are never counted.
    $pdo->exec('CREATE TABLE IF NOT EXISTS login_failures (
        email VARCHAR(255) NOT NULL,
        failed_at BIGINT NOT NULL
    )');

    if ($isPostgres) {
        // Same lockdown as schema.postgres.sql: the public web API must not reach these tables.
        foreach (['user_blocks', 'user_reports', 'login_failures'] as $table) {
            $pdo->exec("ALTER TABLE $table ENABLE ROW LEVEL SECURITY");
        }
    }
}

function recent_login_failures(PDO $pdo, string $email, int $now): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_failures WHERE email = ? AND failed_at > ?');
    $stmt->execute([$email, $now - LOGIN_WINDOW_SECONDS]);
    return (int) $stmt->fetchColumn();
}

function record_login_failure(PDO $pdo, string $email, int $now): void
{
    $pdo->prepare('INSERT INTO login_failures (email, failed_at) VALUES (?, ?)')->execute([$email, $now]);
    // Old rows are no longer needed; keep the table small.
    $pdo->prepare('DELETE FROM login_failures WHERE failed_at <= ?')->execute([$now - LOGIN_WINDOW_SECONDS]);
}

function clear_login_failures(PDO $pdo, string $email): void
{
    $pdo->prepare('DELETE FROM login_failures WHERE email = ?')->execute([$email]);
}

/**
 * Blocks another student. Any request or study session between the two is removed, so the
 * pair is no longer buddies and cannot message each other.
 */
function block_student(PDO $pdo, int $blocker, int $blocked): void
{
    ensure_safety_tables($pdo);
    ensure_sessions_table($pdo);
    $insert = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
        ? 'INSERT INTO user_blocks (blocker_id, blocked_id) VALUES (?, ?) ON CONFLICT DO NOTHING'
        : 'INSERT IGNORE INTO user_blocks (blocker_id, blocked_id) VALUES (?, ?)';
    $pdo->prepare($insert)->execute([$blocker, $blocked]);

    $pdo->prepare('DELETE FROM buddy_requests WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)')
        ->execute([$blocker, $blocked, $blocked, $blocker]);
    $pdo->prepare('DELETE FROM study_sessions WHERE (proposer_id = ? AND buddy_id = ?) OR (proposer_id = ? AND buddy_id = ?)')
        ->execute([$blocker, $blocked, $blocked, $blocker]);
}

function unblock_student(PDO $pdo, int $blocker, int $blocked): void
{
    ensure_safety_tables($pdo);
    $pdo->prepare('DELETE FROM user_blocks WHERE blocker_id = ? AND blocked_id = ?')->execute([$blocker, $blocked]);
}

/** True if either student has blocked the other. */
function is_blocked_either(PDO $pdo, int $a, int $b): bool
{
    ensure_safety_tables($pdo);
    $stmt = $pdo->prepare('SELECT 1 FROM user_blocks WHERE (blocker_id = ? AND blocked_id = ?) OR (blocker_id = ? AND blocked_id = ?)');
    $stmt->execute([$a, $b, $b, $a]);
    return (bool) $stmt->fetchColumn();
}

/** Ids of every student who has blocked me or whom I have blocked. */
function blocked_user_ids(PDO $pdo, int $userId): array
{
    ensure_safety_tables($pdo);
    $stmt = $pdo->prepare('SELECT blocked_id FROM user_blocks WHERE blocker_id = ? UNION SELECT blocker_id FROM user_blocks WHERE blocked_id = ?');
    $stmt->execute([$userId, $userId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

<?php

require_once __DIR__ . '/grades.php';

/**
 * Semesters. Every course a student is taking is tagged with a term such as "Fall 2026".
 * Matching, the planner and Rowdy only use the current term, so last term's classes stop
 * matching people. The site's current term is set by the admin; if it has never been set,
 * it is worked out from today's date.
 */

/** The term a date falls in: Spring (Jan-May), Summer (Jun-Jul) or Fall (Aug-Dec). */
function term_for_time(int $timestamp): string
{
    $year = (int) date('Y', $timestamp);
    $month = (int) date('n', $timestamp);
    if ($month <= 5) {
        return "Spring $year";
    }
    return ($month <= 7 ? 'Summer ' : 'Fall ') . $year;
}

/** Returns a tidy term such as "Fall 2026", or null if the input is not one. */
function clean_term($value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $value = trim(preg_replace('/\s+/', ' ', $value));
    if (!preg_match('/^(spring|summer|fall) (20\d{2})$/i', $value, $m)) {
        return null;
    }
    return ucfirst(strtolower($m[1])) . ' ' . $m[2];
}

function stored_term(PDO $pdo): ?string
{
    $stmt = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'current_term'");
    $stmt->execute();
    $value = $stmt->fetchColumn();
    return $value === false ? null : (string) $value;
}

/**
 * The site's current term. The first call in a request also prepares the tables: it adds the
 * term column to course rows made before semesters existed, and tags those rows as this term.
 */
function current_term(PDO $pdo): string
{
    static $ready = false;
    if (!$ready) {
        $ready = true;
        $pdo->exec('CREATE TABLE IF NOT EXISTS site_settings (
            setting_key VARCHAR(50) NOT NULL PRIMARY KEY,
            setting_value VARCHAR(100) NOT NULL
        )');
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $pdo->exec('ALTER TABLE site_settings ENABLE ROW LEVEL SECURITY');
        }
        ensure_column($pdo, 'user_courses', 'term', 'VARCHAR(20) NULL');
        $pdo->prepare('UPDATE user_courses SET term = ? WHERE term IS NULL')
            ->execute([stored_term($pdo) ?? term_for_time(time())]);
    }
    return stored_term($pdo) ?? term_for_time(time());
}

function set_current_term(PDO $pdo, string $term): void
{
    current_term($pdo); // makes sure the table exists
    $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
        ? "INSERT INTO site_settings (setting_key, setting_value) VALUES ('current_term', ?)
           ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value"
        : "INSERT INTO site_settings (setting_key, setting_value) VALUES ('current_term', ?)
           ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)";
    $pdo->prepare($sql)->execute([$term]);
}

/** Adds a course to a student's current courses for the current term (moving it there if it was an older term). */
function enroll_in_current_term(PDO $pdo, int $userId, int $courseId): void
{
    $term = current_term($pdo);
    $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
        ? 'INSERT INTO user_courses (user_id, course_id, term) VALUES (?, ?, ?)
           ON CONFLICT (user_id, course_id) DO UPDATE SET term = EXCLUDED.term'
        : 'INSERT INTO user_courses (user_id, course_id, term) VALUES (?, ?, ?)
           ON DUPLICATE KEY UPDATE term = VALUES(term)';
    $pdo->prepare($sql)->execute([$userId, $courseId, $term]);
}

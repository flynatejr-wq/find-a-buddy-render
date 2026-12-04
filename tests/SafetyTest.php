<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../backend/lib/safety.php';

class SafetyTest extends TestCase
{
    public function test_sign_in_is_refused_after_too_many_recent_failures(): void
    {
        $this->assertFalse(login_failure_limit_reached(LOGIN_FAILURE_LIMIT - 1));
        $this->assertTrue(login_failure_limit_reached(LOGIN_FAILURE_LIMIT));
        $this->assertTrue(login_failure_limit_reached(LOGIN_FAILURE_LIMIT + 5));
    }

    public function test_the_limit_window_is_fifteen_minutes(): void
    {
        $this->assertSame(900, LOGIN_WINDOW_SECONDS);
    }

    public function test_a_report_reason_is_trimmed(): void
    {
        $this->assertSame('He keeps messaging me late at night', clean_report_reason('  He keeps messaging me late at night  '));
    }

    public function test_a_report_reason_must_say_something(): void
    {
        $this->assertNull(clean_report_reason('too short'));
        $this->assertNull(clean_report_reason('         '));
        $this->assertNull(clean_report_reason(null));
        $this->assertNull(clean_report_reason(['a long enough reason']));
    }

    public function test_a_report_reason_has_a_maximum_length(): void
    {
        $this->assertNotNull(clean_report_reason(str_repeat('a', REPORT_REASON_MAX)));
        $this->assertNull(clean_report_reason(str_repeat('a', REPORT_REASON_MAX + 1)));
    }

    public function test_multibyte_reasons_are_measured_in_characters(): void
    {
        $this->assertNotNull(clean_report_reason(str_repeat('é', REPORT_REASON_MIN)));
        $this->assertNull(clean_report_reason(str_repeat('é', REPORT_REASON_MIN - 1)));
    }
}

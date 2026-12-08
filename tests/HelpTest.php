<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../backend/lib/grades.php';

class HelpTest extends TestCase
{
    public function test_only_a_passing_student_can_offer_help_in_a_current_course(): void
    {
        $this->assertTrue(willing_allowed('passing'));
        $this->assertFalse(willing_allowed('failing'));
        $this->assertFalse(willing_allowed(null));
    }
}

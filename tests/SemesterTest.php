<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../backend/lib/semester.php';

class SemesterTest extends TestCase
{
    private function at(string $date): int
    {
        return strtotime($date . ' 12:00:00');
    }

    public function test_january_to_may_is_spring(): void
    {
        $this->assertSame('Spring 2027', term_for_time($this->at('2027-01-15')));
        $this->assertSame('Spring 2027', term_for_time($this->at('2027-05-31')));
    }

    public function test_june_and_july_is_summer(): void
    {
        $this->assertSame('Summer 2027', term_for_time($this->at('2027-06-01')));
        $this->assertSame('Summer 2027', term_for_time($this->at('2027-07-31')));
    }

    public function test_august_to_december_is_fall(): void
    {
        $this->assertSame('Fall 2027', term_for_time($this->at('2027-08-01')));
        $this->assertSame('Fall 2027', term_for_time($this->at('2027-12-31')));
    }

    public function test_a_term_is_cleaned_to_one_format(): void
    {
        $this->assertSame('Fall 2026', clean_term('  fall   2026 '));
        $this->assertSame('Spring 2027', clean_term('Spring 2027'));
    }

    public function test_a_bad_term_is_rejected(): void
    {
        foreach (['Winter 2027', 'Fall 26', 'Fall 1999', 'Fall 2027 extra', '', null, 2027] as $bad) {
            $this->assertNull(clean_term($bad), var_export($bad, true));
        }
    }
}

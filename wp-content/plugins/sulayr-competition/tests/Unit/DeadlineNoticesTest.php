<?php
use PHPUnit\Framework\TestCase;
use SulayrCompetition\Calc\DeadlineNotices;

class DeadlineNoticesTest extends TestCase {

    private function due( string $today, string $created = '2027-01-01', bool $early = false, bool $day = false, string $deadline = '2027-03-12' ): string {
        return DeadlineNotices::due( $deadline, $created, 5, $today, $early, $day );
    }

    public function test_early_notice_window(): void {
        $this->assertSame( '', $this->due( '2027-03-06' ) );
        $this->assertSame( 'early', $this->due( '2027-03-07' ) );
        $this->assertSame( 'early', $this->due( '2027-03-11' ) );
        $this->assertSame( '', $this->due( '2027-03-08', '2027-01-01', true ) );
    }

    public function test_last_day_notice(): void {
        $this->assertSame( 'day', $this->due( '2027-03-12', '2027-01-01', true ) );
        $this->assertSame( 'day', $this->due( '2027-03-12' ) );
        $this->assertSame( '', $this->due( '2027-03-12', '2027-01-01', true, true ) );
        $this->assertSame( '', $this->due( '2027-03-13' ) );
    }

    public function test_late_mark_only_gets_the_last_day(): void {
        $this->assertSame( 'early', $this->due( '2027-03-07', '2027-03-07' ) );
        $this->assertSame( '', $this->due( '2027-03-09', '2027-03-08' ) );
        $this->assertSame( 'day', $this->due( '2027-03-12', '2027-03-08' ) );
        $this->assertSame( 'day', $this->due( '2027-03-12', '2027-03-12' ) );
    }

    public function test_without_deadline(): void {
        $this->assertSame( '', $this->due( '2027-03-12', '2027-01-01', false, false, '' ) );
        $this->assertFalse( DeadlineNotices::is_open( '', 5, '2027-03-12' ) );
    }

    public function test_zero_days_of_notice(): void {
        $this->assertSame( '', DeadlineNotices::due( '2027-03-12', '2027-01-01', 0, '2027-03-11', false, false ) );
        $this->assertSame( 'day', DeadlineNotices::due( '2027-03-12', '2027-01-01', 0, '2027-03-12', false, false ) );
    }

    public function test_window_across_the_year(): void {
        $this->assertSame( 'early', $this->due( '2026-12-29', '2026-12-01', false, false, '2027-01-03' ) );
        $this->assertSame( '', $this->due( '2026-12-28', '2026-12-01', false, false, '2027-01-03' ) );
    }

    public function test_strip_stays_open_until_the_deadline(): void {
        $this->assertFalse( DeadlineNotices::is_open( '2027-03-12', 5, '2027-03-06' ) );
        $this->assertTrue( DeadlineNotices::is_open( '2027-03-12', 5, '2027-03-07' ) );
        $this->assertTrue( DeadlineNotices::is_open( '2027-03-12', 5, '2027-03-12' ) );
        $this->assertFalse( DeadlineNotices::is_open( '2027-03-12', 5, '2027-03-13' ) );
    }
}

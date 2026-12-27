<?php
use PHPUnit\Framework\TestCase;
use SulayrCompetition\Calc\MonthGrid;

class MonthGridTest extends TestCase {

    public function test_pick(): void {
        $dates = [ '2027-03-14', '2027-06-06' ];
        $this->assertSame( '2027-05', MonthGrid::pick( '2027-05', 2027, '2027-01-10', $dates ) );
        $this->assertSame( '2027-01', MonthGrid::pick( '2026-05', 2027, '2027-01-10', $dates ) );
        $this->assertSame( '2027-01', MonthGrid::pick( '2027-13', 2027, '2027-01-10', $dates ) );
        $this->assertSame( '2027-03', MonthGrid::pick( '', 2027, '2026-12-27', $dates ) );
        $this->assertSame( '2027-01', MonthGrid::pick( '', 2027, '2026-12-27', [] ) );
    }

    public function test_weeks(): void {
        // August 2027 starts on a Sunday: six weeks.
        $weeks = MonthGrid::weeks( '2027-08', [ '2027-08-01' => [ 'x' ] ] );
        $this->assertCount( 6, $weeks );
        $this->assertNull( $weeks[0][5] );
        $this->assertSame( [ 'number' => 1, 'date' => '2027-08-01', 'items' => [ 'x' ] ], $weeks[0][6] );
        $this->assertSame( 31, $weeks[5][1]['number'] );
        $this->assertCount( 7, $weeks[5] );
        // February 2027 starts on a Monday: exactly four weeks.
        $this->assertCount( 4, MonthGrid::weeks( '2027-02', [] ) );
    }

    public function test_shift(): void {
        $this->assertSame( '2026-12', MonthGrid::shift( '2027-01', -1 ) );
        $this->assertSame( '2028-01', MonthGrid::shift( '2027-12', 1 ) );
    }
}

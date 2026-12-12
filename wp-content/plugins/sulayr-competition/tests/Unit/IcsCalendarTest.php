<?php
namespace SulayrCompetition\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SulayrCompetition\Calc\IcsCalendar;

class IcsCalendarTest extends TestCase {

    private function build( array $event ): string {
        return IcsCalendar::build( 'Prueba', [ $event + [ 'uid' => 'a@b', 'date' => '2027-12-31', 'title' => 'X' ] ], '20270101T000000Z' );
    }

    public function test_whole_day_event_ends_the_next_day(): void {
        $ics = $this->build( [] );
        $this->assertStringContainsString( "DTSTART;VALUE=DATE:20271231\r\nDTEND;VALUE=DATE:20280101\r\n", $ics );
        $this->assertStringStartsWith( "BEGIN:VCALENDAR\r\n", $ics );
        $this->assertStringEndsWith( "END:VCALENDAR\r\n", $ics );
    }

    public function test_text_is_escaped(): void {
        $this->assertStringContainsString( 'SUMMARY:a\\, b\; c\\\\d\\ne', $this->build( [ 'title' => "a, b; c\\d\ne" ] ) );
    }

    public function test_a_line_break_cannot_add_properties(): void {
        $ics = $this->build( [ 'title' => "a\r\nEND:VEVENT", 'url' => "https://a.b/\r\nX-EVIL:1" ] );
        $this->assertSame( 1, preg_match_all( '/^END:VEVENT/m', $ics ) );
        $this->assertStringNotContainsString( "\r\nX-EVIL", $ics );
    }

    public function test_long_lines_are_folded_without_breaking_characters(): void {
        $title = '🎯 [A] ' . str_repeat( 'Triatlón de Almuñécar ', 12 );
        $ics = $this->build( [ 'title' => $title ] );
        foreach ( explode( "\r\n", $ics ) as $line ) {
            $this->assertLessThanOrEqual( 75, strlen( $line ) );
            $this->assertTrue( mb_check_encoding( $line, 'UTF-8' ) );
        }
        $this->assertStringContainsString( 'SUMMARY:' . $title, str_replace( "\r\n ", '', $ics ) );
    }

    public function test_empty_calendar(): void {
        $this->assertStringNotContainsString( 'VEVENT', IcsCalendar::build( 'Prueba', [], '20270101T000000Z' ) );
    }
}

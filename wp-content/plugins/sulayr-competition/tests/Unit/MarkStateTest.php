<?php
use PHPUnit\Framework\TestCase;
use SulayrCompetition\Calc\MarkState;

class MarkStateTest extends TestCase {

    private function state( array $o = [] ): string {
        $o += [ 'date' => '2027-04-11', 'cancelled' => false, 'outcome' => '', 'ranking' => '', 'result' => '', 'today' => '2027-04-11' ];

        return MarkState::resolve( $o['date'], $o['cancelled'], $o['outcome'], $o['ranking'], $o['result'], $o['today'] );
    }

    public function test_cancelled_wins_over_everything(): void {
        $this->assertSame( MarkState::CANCELLED, $this->state( [ 'cancelled' => true, 'outcome' => 'hecha', 'ranking' => 'publicada', 'result' => 'finalizado' ] ) );
    }

    public function test_published_result_wins_over_the_manual_outcome(): void {
        $this->assertSame( MarkState::DONE, $this->state( [ 'outcome' => 'no_hecha', 'ranking' => 'publicada', 'result' => 'finalizado' ] ) );
        foreach ( [ 'dnf', 'dsq', 'dns', 'nc' ] as $status ) {
            $state = $this->state( [ 'outcome' => 'hecha', 'ranking' => 'publicada', 'result' => $status ] );
            $this->assertSame( $status, $state );
            $this->assertSame( MarkState::TONE_BAD, MarkState::tone( $state ) );
        }
    }

    public function test_draft_results_do_not_count(): void {
        $this->assertSame( MarkState::PENDING, $this->state( [ 'ranking' => 'borrador', 'result' => 'finalizado' ] ) );
        $this->assertSame( MarkState::DONE, $this->state( [ 'outcome' => 'hecha', 'ranking' => 'borrador', 'result' => 'dnf' ] ) );
    }

    public function test_published_without_result_keeps_the_state(): void {
        $this->assertSame( MarkState::DONE, $this->state( [ 'outcome' => 'hecha', 'ranking' => 'publicada' ] ) );
        $this->assertSame( MarkState::UNCONFIRMED, $this->state( [ 'ranking' => 'publicada', 'today' => '2027-04-12' ] ) );
    }

    public function test_pending_until_the_day_and_unconfirmed_the_next_one(): void {
        $this->assertSame( MarkState::PENDING, $this->state( [ 'today' => '2027-04-10' ] ) );
        $this->assertSame( MarkState::PENDING, $this->state() );
        $this->assertSame( MarkState::UNCONFIRMED, $this->state( [ 'today' => '2027-04-12' ] ) );
    }

    public function test_manual_outcomes(): void {
        $this->assertSame( MarkState::DONE, $this->state( [ 'outcome' => 'hecha', 'today' => '2027-05-01' ] ) );
        $this->assertSame( MarkState::NOT_DONE, $this->state( [ 'outcome' => 'no_hecha', 'today' => '2027-05-01' ] ) );
    }

    public function test_postponed_mark_goes_back_to_pending(): void {
        // The postponement clears the outcome and moves the date.
        $this->assertSame( MarkState::PENDING, $this->state( [ 'date' => '2027-06-20', 'today' => '2027-04-12' ] ) );
    }

    public function test_confirmation_window(): void {
        $this->assertFalse( MarkState::can_confirm( '2027-12-27', false, '2027-12-26' ) );
        $this->assertTrue( MarkState::can_confirm( '2027-12-27', false, '2027-12-27' ) );
        $this->assertTrue( MarkState::can_confirm( '2027-12-27', false, '2028-01-30' ) );
        $this->assertFalse( MarkState::can_confirm( '2027-12-27', false, '2028-01-31' ) );
        $this->assertTrue( MarkState::can_confirm( '2027-02-01', false, '2028-01-30' ) );
        $this->assertFalse( MarkState::can_confirm( '2027-12-27', true, '2028-01-02' ) );
    }

    public function test_tones(): void {
        $this->assertSame( MarkState::TONE_OK, MarkState::tone( MarkState::DONE ) );
        $this->assertSame( MarkState::TONE_NEUTRAL, MarkState::tone( MarkState::PENDING ) );
        $this->assertSame( MarkState::TONE_BAD, MarkState::tone( MarkState::UNCONFIRMED ) );
        $this->assertSame( MarkState::TONE_BAD, MarkState::tone( MarkState::NOT_DONE ) );
        $this->assertSame( MarkState::TONE_CANCELLED, MarkState::tone( MarkState::CANCELLED ) );
    }
}

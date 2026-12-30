<?php
use PHPUnit\Framework\TestCase;
use SulayrCompetition\Calc\CoachView;
use SulayrCompetition\Calc\MarkState;

class CoachViewTest extends TestCase {

    private static function a_mark( array $data = [] ): object {
        return (object) ( $data + [ 'id' => '7', 'user_id' => '99', 'origin' => 'club', 'club_type' => 'pactada', 'priority' => 'A', 'note' => 'Prima de 100', 'registered' => '1', 'outcome' => '' ] );
    }

    public function test_kind(): void {
        $this->assertSame( CoachView::PAST, CoachView::kind( 2025, 2026 ) );
        $this->assertSame( CoachView::CURRENT, CoachView::kind( 2026, 2026 ) );
        $this->assertSame( CoachView::NEXT, CoachView::kind( 2027, 2026 ) );
        $this->assertSame( '', CoachView::kind( 2028, 2026 ) );
    }

    public function test_seasons(): void {
        $this->assertSame( [ 2027, 2026, 2024 ], CoachView::seasons( [ 2024, 2027, 2028, 2027 ], 2026 ) );
    }

    public function test_pick(): void {
        $seasons = [ 2027, 2026, 2025 ];
        $this->assertSame( 2025, CoachView::pick( '2025', $seasons, 2027, 2026 ) );
        foreach ( [ '', '2030', '-1', '2025x', '<script>' ] as $requested ) {
            $this->assertSame( 2027, CoachView::pick( $requested, $seasons, 2027, 2026 ) );
        }
        // The next competition may be of a season that cannot be shown yet.
        $this->assertSame( 2026, CoachView::pick( '', $seasons, 2029, 2026 ) );
    }

    public function test_mark_only_has_the_allowed_fields(): void {
        $result = (object) [ 'status' => 'finalizado', 'position_sex' => '12', 'position_age_group' => '3', 'points_absolute' => '845.00' ];
        $this->assertSame(
            [ 'priority' => 'A', 'club' => true, 'registered' => true, 'state' => 'done', 'position' => '12.º' ],
            CoachView::mark( self::a_mark(), MarkState::DONE, $result )
        );
    }

    public function test_an_agreed_mark_is_the_same_as_a_goal(): void {
        $this->assertSame(
            CoachView::mark( self::a_mark( [ 'club_type' => 'objetivo', 'note' => '' ] ), MarkState::PENDING, null ),
            CoachView::mark( self::a_mark(), MarkState::PENDING, null )
        );
    }

    public function test_position(): void {
        $result = (object) [ 'position_sex' => null ];
        $this->assertSame( '', CoachView::mark( self::a_mark(), MarkState::DONE, $result )['position'] );
        $this->assertSame( '', CoachView::mark( self::a_mark(), MarkState::DONE, null )['position'] );
        $this->assertSame( '', CoachView::mark( self::a_mark(), MarkState::DNF, (object) [ 'position_sex' => '4' ] )['position'] );
        $this->assertFalse( CoachView::mark( self::a_mark( [ 'origin' => 'athlete' ] ), MarkState::PENDING, null )['club'] );
    }

    public function test_name_never_shows_an_email(): void {
        $this->assertSame( 'Ana López', CoachView::name( ' Ana ', ' López' ) );
        $this->assertSame( '', CoachView::name( '', '' ) );
        $this->assertSame( '', CoachView::name( 'ana@example.com', '' ) );
    }
}

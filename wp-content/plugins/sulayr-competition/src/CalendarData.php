<?php
namespace SulayrCompetition;

use SulayrCompetition\Calc\MarkState;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Marks with their competition and their state, ready to show. Loads everything in bulk (K30).
 */
class CalendarData {

    /**
     * @param object[] $marks Marks of any athlete and competition.
     * @return array<int, array{mark: object, competition: Competition, state: string, tone: string, has_result: bool, result: ?object, can_confirm: bool}>
     *         By date. Marks of competitions that are not published are left out.
     */
    public static function rows( array $marks ): array {
        $today = Clock::today();
        $competitions = Competitions::by_ids( array_column( $marks, 'competition_id' ) );

        $rows = [];
        foreach ( $marks as $mark ) {
            $competition = $competitions[ (int) $mark->competition_id ] ?? null;
            if ( null === $competition || false === $competition->is_published() ) {
                continue;
            }
            $state = MarkState::resolve( $competition->date, $competition->cancelled, (string) $mark->outcome, '', '', $today );
            $rows[] = [
                'mark' => $mark,
                'competition' => $competition,
                'state' => $state,
                'tone' => MarkState::tone( $state ),
                'has_result' => false,
                'result' => null,
                'can_confirm' => MarkState::can_confirm( $competition->date, $competition->cancelled, $today ),
            ];
        }
        usort( $rows, function ( $a, $b ) {
            return Competitions::compare( $a['competition'], $b['competition'] );
        } );

        return $rows;
    }

    /**
     * Rows of an athlete in a season.
     */
    public static function season( int $user_id, int $season ): array {
        return self::filter_season( self::rows( Marks::for_user( $user_id ) ), $season );
    }

    public static function filter_season( array $rows, int $season ): array {
        return array_values( array_filter( $rows, function ( $row ) use ( $season ) {
            return $row['competition']->season() === $season;
        } ) );
    }
}

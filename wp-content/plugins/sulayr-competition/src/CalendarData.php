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
        $ranking_ids = array_map( function ( Competition $c ) {
            return $c->ranking_id;
        }, $competitions );
        $statuses = Ranking::statuses( $ranking_ids );
        $results = Ranking::results( array_keys( $statuses ), array_column( $marks, 'user_id' ) );

        $rows = [];
        foreach ( $marks as $mark ) {
            $competition = $competitions[ (int) $mark->competition_id ] ?? null;
            if ( null === $competition || false === $competition->is_published() ) {
                continue;
            }
            $ranking_status = (string) ( $statuses[ $competition->ranking_id ] ?? '' );
            $result = $results[ $competition->ranking_id ][ (int) $mark->user_id ] ?? null;
            $result_status = null !== $result ? (string) $result->status : '';
            $has_result = MarkState::has_result( $ranking_status, $result_status );
            $state = MarkState::resolve( $competition->date, $competition->cancelled, (string) $mark->outcome, $ranking_status, $result_status, $today );
            $rows[] = [
                'mark' => $mark,
                'competition' => $competition,
                'state' => $state,
                'tone' => MarkState::tone( $state ),
                'has_result' => $has_result,
                'result' => $has_result ? $result : null,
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

    /**
     * Totals of some rows, without the cancelled ones (K22).
     *
     * @return array{total: int, ok: int, bad: int, pending: int, registered: int}
     */
    public static function totals( array $rows ): array {
        $out = [ 'total' => 0, 'ok' => 0, 'bad' => 0, 'pending' => 0, 'registered' => 0 ];
        $keys = [ MarkState::TONE_OK => 'ok', MarkState::TONE_BAD => 'bad', MarkState::TONE_NEUTRAL => 'pending' ];
        foreach ( $rows as $row ) {
            if ( false === isset( $keys[ $row['tone'] ] ) ) {
                continue;
            }
            $out['total']++;
            $out[ $keys[ $row['tone'] ] ]++;
            $out['registered'] += (int) $row['mark']->registered;
        }

        return $out;
    }

    /**
     * Only the marks of the club.
     */
    public static function club_only( array $rows ): array {
        return array_values( array_filter( $rows, function ( $row ) {
            return Marks::ORIGIN_CLUB === $row['mark']->origin;
        } ) );
    }
}

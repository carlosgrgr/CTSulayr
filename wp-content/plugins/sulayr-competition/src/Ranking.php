<?php
namespace SulayrCompetition;

use ClubTriatlonSulayr\Modules\Ranking\Calc\Keys;
use ClubTriatlonSulayr\Modules\Ranking\Competitions as RankingCompetitions;
use ClubTriatlonSulayr\Modules\Ranking\Database\RankingSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * What the calendar reads from the ranking of the club (K30): nothing is copied.
 */
class Ranking {

    /**
     * Status of some ranking competitions. The deleted ones are left out.
     *
     * @param int[] $ids
     * @return array<int, string> Id => borrador or publicada.
     */
    public static function statuses( array $ids ): array {
        global $wpdb;

        $ids = array_filter( array_unique( array_map( 'intval', $ids ) ) );
        if ( empty( $ids ) ) {
            return [];
        }
        $table = RankingSchema::table( RankingSchema::COMPETITIONS );
        $in = implode( ',', $ids );

        return array_column( $wpdb->get_results( "SELECT id, status FROM {$table} WHERE id IN ({$in})" ), 'status', 'id' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integers.
    }

    /**
     * Results of some athletes in some competitions, in one query.
     *
     * @param int[] $ids      Ranking competitions.
     * @param int[] $user_ids Athletes.
     * @return array<int, array<int, object>> Competition => athlete => result.
     */
    public static function results( array $ids, array $user_ids ): array {
        global $wpdb;

        $ids = array_filter( array_unique( array_map( 'intval', $ids ) ) );
        $user_ids = array_filter( array_unique( array_map( 'intval', $user_ids ) ) );
        if ( empty( $ids ) || empty( $user_ids ) ) {
            return [];
        }
        $table = RankingSchema::table( RankingSchema::RESULTS );
        $in = implode( ',', $ids );
        $users = implode( ',', $user_ids );

        $out = [];
        foreach ( $wpdb->get_results( "SELECT * FROM {$table} WHERE competition_id IN ({$in}) AND user_id IN ({$users})" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integers.
            $out[ (int) $row->competition_id ][ (int) $row->user_id ] = $row;
        }

        return $out;
    }

    public static function exists( int $id ): bool {
        return $id > 0 && null !== RankingCompetitions::get( $id );
    }

    public static function is_published( int $id ): bool {
        return Keys::COMPETITION_PUBLISHED === ( self::statuses( [ $id ] )[ $id ] ?? '' );
    }

    /**
     * When a competition was published for the last time, or ''.
     */
    public static function published_at( int $id ): string {
        global $wpdb;

        $table = RankingSchema::table( RankingSchema::LOG );

        return (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX( created_at ) FROM {$table} WHERE competition_id = %d AND field = 'publicar'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }
}

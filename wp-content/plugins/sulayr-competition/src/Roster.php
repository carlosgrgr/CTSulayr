<?php
namespace SulayrCompetition;

use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Ranking\RankingRoster;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Who uses the calendar: athletes that are active or frozen (K10). The same people as in the ranking.
 */
class Roster {

    public static function is_active( int $user_id ): bool {
        return $user_id > 0 && RankingRoster::is_visible( $user_id );
    }

    /**
     * @return array<int, array> User id => data of RankingRoster::info(), by first name.
     */
    public static function members(): array {
        return RankingRoster::members();
    }

    /**
     * Orders by first name something that does not come from members() or section().
     *
     * @param array<int, mixed> $members Anything by user id.
     * @return array<int, mixed>
     */
    public static function by_name( array $members ): array {
        $names = [];
        foreach ( array_keys( $members ) as $user_id ) {
            $names[ $user_id ] = RankingRoster::info( $user_id )['sort'];
        }
        uksort( $members, function ( $a, $b ) use ( $names ) {
            return strcmp( $names[ $a ], $names[ $b ] );
        } );

        return $members;
    }

    public static function name( int $user_id ): string {
        return $user_id > 0 ? RankingRoster::info( $user_id )['name'] : __( 'Sistema', 'sulayr-competition' );
    }

    /**
     * Members that have the service of the competition section today (K39). All of them if no service is set, or if it no longer exists.
     *
     * @return array<int, array>
     */
    public static function section(): array {
        global $wpdb;

        $service_id = (int) Settings::get( 'section_service' );
        if ( false === isset( Settings::services()[ $service_id ] ) ) {
            return self::members();
        }

        $table = MembersSchema::table( MembersSchema::SERVICES );
        $today = Clock::today();
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$table} WHERE service_id = %d AND start_date <= %s AND ( end_date IS NULL OR end_date >= %s )", $service_id, $today, $today ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return array_intersect_key( self::members(), array_flip( array_map( 'intval', $ids ) ) );
    }
}

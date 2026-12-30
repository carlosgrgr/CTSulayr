<?php
namespace SulayrCompetition;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\MemberSummary;
use ClubTriatlonSulayr\Modules\Ranking\RankingRoster;
use SulayrCompetition\Calc\CoachView;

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

    /**
     * True if the service of the competition section is set and still exists.
     */
    public static function has_section_service(): bool {
        return isset( Settings::services()[ (int) Settings::get( 'section_service' ) ] );
    }

    /**
     * Athletes of the competition section in a season, for the coach (K58). Without the service, nobody (K59): never all of them, as section() does.
     *
     * @return array<int, true> By user id, in order of first name.
     */
    public static function for_season( int $season ): array {
        if ( false === self::has_section_service() ) {
            return [];
        }

        $service_id = (int) Settings::get( 'section_service' );
        switch ( CoachView::kind( $season, Clock::season() ) ) {
            case CoachView::PAST:
                // Whoever had it that year, whatever their status is now.
                $ids = self::with_service( $service_id, $season . '-01-01', $season . '-12-31' );
                break;
            case CoachView::CURRENT:
                $ids = array_filter( self::with_service( $service_id, Clock::today(), Clock::today() ), function ( int $user_id ) {
                    return CustomFields::STATUS_ACTIVE === ( self::members()[ $user_id ]['status'] ?? '' );
                } );
                break;
            case CoachView::NEXT:
                $ids = self::projected( $service_id, $season . '-01-01' );
                break;
            default:
                $ids = [];
        }
        // Rows of a deleted account may remain.
        $ids = array_filter( $ids, function ( int $user_id ) {
            return false !== get_userdata( $user_id );
        } );

        return self::by_name( array_fill_keys( $ids, true ) );
    }

    /**
     * Members with a service on any day between two dates, whatever their status.
     *
     * @return int[]
     */
    private static function with_service( int $service_id, string $from, string $to ): array {
        global $wpdb;

        $table = MembersSchema::table( MembersSchema::SERVICES );

        return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$table} WHERE service_id = %d AND start_date <= %s AND ( end_date IS NULL OR end_date >= %s )", $service_id, $to, $from ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    /**
     * Members that will be active with a service on a future date, with the changes already scheduled.
     *
     * Only the ones that have it in their history or have a change of services on the way are projected, one by one.
     *
     * @return int[]
     */
    private static function projected( int $service_id, string $date ): array {
        global $wpdb;

        $table = MembersSchema::table( MembersSchema::REQUESTS );
        $changing = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$table} WHERE type = %s AND status = %s AND applied_at IS NULL AND effective_date <= %s", MemberChanges::TYPE_SERVICES, MemberChanges::STATUS_APPROVED, $date ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ids = array_unique( array_merge( self::with_service( $service_id, $date, $date ), array_map( 'intval', $changing ) ) );

        return array_filter( $ids, function ( int $user_id ) use ( $service_id, $date ) {
            $summary = MemberSummary::projected( $user_id, $date );

            return CustomFields::STATUS_ACTIVE === $summary['status'] && in_array( $service_id, array_column( $summary['items'], 'service_id' ), true );
        } );
    }
}

<?php
namespace SulayrCompetition;

use ClubTriatlonSulayr\Modules\Members\Join\MemberMailer;
use ClubTriatlonSulayr\Modules\Ranking\Front\RankingAccount;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Email with the result, once per athlete and competition (K37 c).
 */
class ResultNotices {

    private const COLUMN = 'result_notice_at';

    /** Entry of the log that remembers the email even if the mark is removed and added again. */
    private const LOG_FIELD = 'result_email';

    public function __construct() {
        // After RankingLink has saved the link, which goes in sulayr_ranking_competition_saved.
        add_action( 'sulayr_ranking_results_saved', [ self::class, 'send_for_ranking' ] );
    }

    /**
     * @param int $ranking_id Ranking competition, with its data already committed.
     */
    public static function send_for_ranking( $ranking_id ): int {
        $competition = RankingLink::linked_to( (int) $ranking_id );

        return null !== $competition ? self::send( [ $competition ] ) : 0;
    }

    /**
     * The ones that did not go out with the hook, for example because the email failed (spec section 10).
     */
    public static function send_pending(): int {
        return self::send( Competitions::query( [ 'meta_query' => [ [ 'key' => Competitions::META_RANKING_ID, 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' ] ] ] ) );
    }

    /**
     * @param Competition[] $competitions Linked ones.
     * @return int Emails sent.
     */
    private static function send( array $competitions ): int {
        $ids = [];
        foreach ( $competitions as $competition ) {
            if ( $competition->is_published() && false === $competition->cancelled && $competition->ranking_id > 0 ) {
                $ids[] = $competition->id;
            }
        }
        $marks = array_filter( Marks::for_competitions( $ids ), function ( $mark ) {
            return null === $mark->result_notice_at;
        } );

        $sent = 0;
        $published_at = [];
        foreach ( CalendarData::rows( $marks ) as $row ) {
            if ( false === $row['has_result'] ) {
                continue;
            }
            $mark = $row['mark'];
            $competition = $row['competition'];
            $user_id = (int) $mark->user_id;
            $published_at[ $competition->ranking_id ] = $published_at[ $competition->ranking_id ] ?? Ranking::published_at( $competition->ranking_id );

            // Nobody gets it if they added the competition with the results already published, or if they have left the club.
            $is_late = '' !== $published_at[ $competition->ranking_id ] && $mark->created_at > $published_at[ $competition->ranking_id ];
            if ( $is_late || false === Roster::is_active( $user_id ) || self::was_sent( $competition->id, $user_id ) ) {
                Marks::set_notice( (int) $mark->id, self::COLUMN );
                continue;
            }

            if ( Mailer::send( 'calendar_result', $user_id, [
                'competicion' => $competition->name,
                'resultado' => Labels::result( $row ),
                'enlace_ranking_html' => MemberMailer::button( self::ranking_url( $user_id, $competition->season() ), __( 'Ver en el ranking', 'sulayr-competition' ) ),
            ] ) ) {
                Marks::set_notice( (int) $mark->id, self::COLUMN );
                Log::record( Log::MARK, (int) $mark->id, $competition->id, $user_id, self::LOG_FIELD, '', Labels::result( $row ) );
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Page of the athlete in the ranking.
     */
    public static function ranking_url( int $user_id, int $season ): string {
        return add_query_arg( [ 'deportista' => $user_id, 'temporada' => $season ], RankingAccount::url() );
    }

    private static function was_sent( int $competition_id, int $user_id ): bool {
        global $wpdb;

        $table = Schema::table( Schema::LOG );

        return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE competition_id = %d AND user_id = %d AND field = %s LIMIT 1", $competition_id, $user_id, self::LOG_FIELD ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }
}

<?php
namespace SulayrCompetition;

use SulayrCompetition\Calc\DeadlineNotices;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Daily task at 09:10, club time (spec section 10). Running it twice the same day sends nothing twice:
 * each notice is stored in its mark, and only if wp_mail() accepted it.
 */
class DailyTask {

    public const HOOK = 'sulayr_competition_daily';
    public const LAST_RUN_OPTION = 'sulayr_competition_daily_last_run';

    private const TIME = '09:10';

    public function __construct() {
        add_action( 'init', [ $this, 'schedule' ], 30 );
        add_action( self::HOOK, [ self::class, 'run' ] );
    }

    /**
     * WP-Cron repeats every 24 hours, so the hour moves when the clocks change: then it is scheduled again.
     */
    public function schedule(): void {
        $next = wp_next_scheduled( self::HOOK );
        if ( false !== $next ) {
            // One that is due now runs first, whatever its hour.
            if ( $next <= time() || self::TIME === wp_date( 'H:i', $next ) ) {
                return;
            }
            wp_clear_scheduled_hook( self::HOOK );
        }

        $start = new \DateTimeImmutable( 'today ' . self::TIME, wp_timezone() );
        if ( $start->getTimestamp() <= time() ) {
            $start = new \DateTimeImmutable( 'tomorrow ' . self::TIME, wp_timezone() );
        }
        wp_schedule_event( $start->getTimestamp(), 'daily', self::HOOK );
    }

    /**
     * @return array{deadline: int, result: int}|null Emails sent, or null if it is already running.
     */
    public static function run(): ?array {
        global $wpdb;

        $lock = $wpdb->prefix . self::HOOK;
        if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) ) {
            return null;
        }
        try {
            $result = [ 'deadline' => self::send_deadline_notices(), 'result' => ResultNotices::send_pending() ];
            update_option( self::LAST_RUN_OPTION, [ 'at' => Clock::now(), 'result' => $result ], false );
        } finally {
            $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
        }

        return $result;
    }

    /**
     * One email per member with all the competitions whose notice is due today (K32, K33).
     *
     * @return int Emails sent.
     */
    private static function send_deadline_notices(): int {
        $today = Clock::today();
        $days = (int) Settings::get( 'notice_days' );
        $competitions = Competitions::query( [
            'meta_query' => [ [ 'key' => Competitions::META_DEADLINE, 'value' => [ $today, Calc\Dates::add_days( $today, $days ) ], 'compare' => 'BETWEEN' ] ],
        ] );

        $by_user = [];
        foreach ( Marks::for_competitions( array_keys( $competitions ) ) as $mark ) {
            $competition = $competitions[ (int) $mark->competition_id ];
            if ( $competition->cancelled || 1 === (int) $mark->registered ) {
                continue;
            }
            $due = DeadlineNotices::due( $competition->deadline, substr( $mark->created_at, 0, 10 ), $days, $today, null !== $mark->deadline_notice_early_at, null !== $mark->deadline_notice_day_at );
            if ( '' !== $due ) {
                $by_user[ (int) $mark->user_id ][] = [ 'mark' => $mark, 'competition' => $competition, 'due' => $due ];
            }
        }

        $sent = 0;
        foreach ( $by_user as $user_id => $notices ) {
            if ( false === Roster::is_active( $user_id ) || false === self::wants_emails( $user_id ) ) {
                continue;
            }
            usort( $notices, function ( $a, $b ) {
                return strcmp( $a['competition']->deadline, $b['competition']->deadline ) ?: Competitions::compare( $a['competition'], $b['competition'] );
            } );
            if ( false === Mailer::send( 'calendar_deadline', $user_id, [ 'competiciones_html' => self::list_html( $notices ) ] ) ) {
                continue;
            }
            $sent++;
            foreach ( $notices as $notice ) {
                Marks::set_notice( (int) $notice['mark']->id, DeadlineNotices::DAY === $notice['due'] ? 'deadline_notice_day_at' : 'deadline_notice_early_at' );
            }
        }

        return $sent;
    }

    private static function list_html( array $notices ): string {
        $items = '';
        foreach ( $notices as $notice ) {
            $competition = $notice['competition'];
            $items .= sprintf(
                '<li><strong>%s</strong> (%s): %s%s</li>',
                esc_html( $competition->name ),
                esc_html( Labels::date( $competition->date ) ),
                /* translators: %s: date. */
                esc_html( DeadlineNotices::DAY === $notice['due'] ? __( 'la inscripción cierra hoy', 'sulayr-competition' ) : sprintf( __( 'la inscripción cierra el %s', 'sulayr-competition' ), Labels::long_date( $competition->deadline ) ) ),
                '' !== $competition->url ? sprintf( ' · <a href="%s">%s</a>', esc_url( $competition->url ), esc_html__( 'Web de la FATRI', 'sulayr-competition' ) ) : ''
            );
        }

        return '<ul>' . $items . '</ul>';
    }

    public static function wants_emails( int $user_id ): bool {
        return '0' !== (string) get_user_meta( $user_id, Marks::META_EMAILS, true );
    }
}

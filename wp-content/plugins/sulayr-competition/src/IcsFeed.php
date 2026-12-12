<?php
namespace SulayrCompetition;

use SulayrCompetition\Calc\IcsCalendar;
use SulayrCompetition\Calc\MarkState;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Private iCal subscription of an athlete (K44, spec section 11).
 *
 * The token is the only credential, and it is stored as it is, so that «Copiar enlace» always works.
 * Only its owner sees it: never in the log or in wp-admin.
 */
class IcsFeed {

    public const META_TOKEN = 'sulayr_calendar_ics_token';

    /** Hashes of the tokens of anonymized members: their calendars stay empty instead of failing. */
    private const RETIRED_OPTION = 'sulayr_competition_ics_retired';

    private const REST_NAMESPACE = 'sulayr-competition/v1';
    private const LENGTH = 32;

    public function __construct() {
        add_action( 'rest_api_init', [ $this, 'register' ] );
        add_filter( 'rest_pre_serve_request', [ $this, 'serve' ], 10, 3 );
    }

    public function register(): void {
        register_rest_route( self::REST_NAMESPACE, '/ics/(?P<token>[A-Za-z0-9]{' . self::LENGTH . '})', [
            'methods' => \WP_REST_Server::READABLE,
            'callback' => [ $this, 'respond' ],
            // The token authenticates.
            'permission_callback' => '__return_true',
        ] );
    }

    /**
     * Subscription URL of an athlete. It creates the token the first time.
     */
    public static function url( int $user_id ): string {
        $token = (string) get_user_meta( $user_id, self::META_TOKEN, true );
        if ( '' === $token ) {
            $token = self::regenerate( $user_id );
        }

        return rest_url( self::REST_NAMESPACE . '/ics/' . $token );
    }

    /**
     * New token: the previous URL stops working.
     */
    public static function regenerate( int $user_id ): string {
        $token = wp_generate_password( self::LENGTH, false );
        update_user_meta( $user_id, self::META_TOKEN, $token );

        return $token;
    }

    /**
     * Empties the token of an anonymized member.
     */
    public static function retire( int $user_id ): void {
        $token = (string) get_user_meta( $user_id, self::META_TOKEN, true );
        if ( '' !== $token ) {
            update_option( self::RETIRED_OPTION, array_merge( (array) get_option( self::RETIRED_OPTION, [] ), [ hash( 'sha256', $token ) ] ), false );
        }
        delete_user_meta( $user_id, self::META_TOKEN );
    }

    /**
     * @return \WP_REST_Response|\WP_Error
     */
    public function respond( \WP_REST_Request $request ) {
        $token = (string) $request['token'];
        $user_id = self::find_user( $token );
        if ( 0 === $user_id && false === in_array( hash( 'sha256', $token ), (array) get_option( self::RETIRED_OPTION, [] ), true ) ) {
            return new \WP_Error( 'sulayr_calendar_not_found', __( 'Este calendario no existe.', 'sulayr-competition' ), [ 'status' => 404 ] );
        }

        return new \WP_REST_Response( self::content( $user_id ) );
    }

    /**
     * Prints the file as it is instead of as JSON.
     *
     * @param bool              $served  Already served.
     * @param \WP_HTTP_Response $result  Response.
     * @param \WP_REST_Request  $request Request.
     */
    public function serve( $served, $result, $request ): bool {
        if ( $served || 0 !== strpos( $request->get_route(), '/' . self::REST_NAMESPACE . '/ics/' ) ) {
            return (bool) $served;
        }
        nocache_headers();
        header( 'X-Robots-Tag: noindex' );
        if ( 200 !== $result->get_status() ) {
            return false;
        }
        header( 'Content-Type: text/calendar; charset=utf-8' );
        header( 'Content-Disposition: inline; filename="calendario-sulayr.ics"' );
        if ( 'HEAD' !== $request->get_method() ) {
            echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/calendar.
        }

        return true;
    }

    /**
     * Calendar of an athlete: this season and the next one. Empty if they have left the club.
     */
    public static function content( int $user_id ): string {
        $events = [];
        $domain = (string) wp_parse_url( home_url(), PHP_URL_HOST );
        $rows = Roster::is_active( $user_id ) ? CalendarData::rows( Marks::for_user( $user_id ) ) : [];
        foreach ( $rows as $row ) {
            $competition = $row['competition'];
            if ( false === Marks::is_open_season( $competition->season() ) ) {
                continue;
            }
            $id = $competition->id . '-' . $user_id . '@' . $domain;
            $events[] = [
                'uid' => 'competition-' . $id,
                'date' => $competition->date,
                'title' => self::title( $row ),
                'location' => $competition->location,
                'description' => implode( "\n", array_filter( [ Labels::type( $competition ), implode( ', ', $competition->categories ), Labels::badge( $row['mark'] ), $row['mark']->note ] ) ),
                'url' => $competition->url,
            ];
            if ( '' !== $competition->deadline && false === $competition->cancelled && 0 === (int) $row['mark']->registered ) {
                $events[] = [
                    'uid' => 'deadline-' . $id,
                    'date' => $competition->deadline,
                    /* translators: %s: competition. */
                    'title' => sprintf( __( 'Cierra la inscripción: %s', 'sulayr-competition' ), $competition->name ),
                    'url' => $competition->url,
                ];
            }
        }

        return IcsCalendar::build( __( 'Competiciones Sulayr', 'sulayr-competition' ), $events, gmdate( 'Ymd\THis\Z' ) );
    }

    /**
     * State, priority, name and result: «✔ [A] Triatlón de Motril · 12.º · 845,00 pts».
     */
    private static function title( array $row ): string {
        $name = ( '' !== $row['mark']->priority ? '[' . $row['mark']->priority . '] ' : '' ) . $row['competition']->name;
        switch ( $row['state'] ) {
            case MarkState::CANCELLED:
                return Labels::state( $row ) . ' · ' . $name;
            case MarkState::PENDING:
                return '🎯 ' . $name;
            case MarkState::DONE:
                return implode( ' · ', array_filter( [ '✔ ' . $name, Labels::short_result( $row ) ] ) );
            default:
                return '✖ ' . $name . ' · ' . Labels::state( $row );
        }
    }

    /**
     * Member with that token, or 0. MySQL compares without case, so it is checked again here.
     */
    private static function find_user( string $token ): int {
        global $wpdb;

        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s", self::META_TOKEN, $token ) );
        foreach ( $rows as $row ) {
            if ( hash_equals( (string) $row->meta_value, $token ) ) {
                return (int) $row->user_id;
            }
        }

        return 0;
    }
}

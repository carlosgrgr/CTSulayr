<?php
namespace SulayrCompetition\Front;

use ClubTriatlonSulayr\Modules\Ranking\RankingRoster;
use SulayrCompetition\Admin\CompetitionAdmin;
use SulayrCompetition\Calc\CoachView;
use SulayrCompetition\Calc\MonthGrid;
use SulayrCompetition\CalendarData;
use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Clock;
use SulayrCompetition\CoachLink;
use SulayrCompetition\Competition;
use SulayrCompetition\Competitions;
use SulayrCompetition\Labels;
use SulayrCompetition\Marks;
use SulayrCompetition\Plugin;
use SulayrCompetition\Roster;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Whole season of the competition section for its coach, who has no user (K56 to K66). Read only.
 *
 * It does not use the theme, wp_head() or wp_footer(): the tracking codes would record the key, which is in the URL.
 * The templates only get what data() returns; never pass them marks, results or users.
 */
class CoachCalendar {

    public const QUERY_VAR = 'sulayr_coach_key';
    public const RULES_VERSION_OPTION = 'sulayr_competition_coach_rules_version';

    private const RULES_VERSION = 1;

    public function __construct() {
        add_action( 'init', [ $this, 'add_rule' ], 20 );
        add_filter( 'query_vars', [ $this, 'add_query_var' ] );
        // Before the main query, the theme and the redirections of WordPress to similar URLs.
        add_action( 'parse_request', [ $this, 'serve' ], 1 );
    }

    /**
     * WooCommerceIntegration of the club plugin flushes the rules when it finds its option.
     */
    public function add_rule(): void {
        add_rewrite_rule( '^' . CoachLink::PATH . '(?:/(.*))?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
        if ( self::RULES_VERSION !== (int) get_option( self::RULES_VERSION_OPTION ) ) {
            update_option( self::RULES_VERSION_OPTION, self::RULES_VERSION );
            update_option( 'sulayr_wc_flush_rewrite_rules', '1' );
        }
    }

    public function add_query_var( array $vars ): array {
        $vars[] = self::QUERY_VAR;

        return $vars;
    }

    /**
     * @param \WP $wp Request.
     */
    public function serve( $wp ): void {
        if ( false === isset( $wp->query_vars[ self::QUERY_VAR ] ) ) {
            return;
        }
        $key = $wp->query_vars[ self::QUERY_VAR ];
        $season = wp_unslash( $_GET['temporada'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read only; CoachView::pick().
        list( $status, $html ) = self::respond( is_string( $key ) ? untrailingslashit( $key ) : '', is_string( $season ) ? $season : '' );

        // LiteSpeed: not stored, and its optimizations do not touch the page.
        defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
        do_action( 'litespeed_control_set_nocache', 'coach calendar' );
        do_action( 'litespeed_disable_all', 'coach calendar' );

        status_header( $status );
        nocache_headers();
        foreach ( self::headers() as $name => $value ) {
            header( $name . ': ' . $value );
        }
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template.
        exit;
    }

    /**
     * @return array<string, string>
     */
    public static function headers(): array {
        return [
            'Content-Type' => 'text/html; charset=utf-8',
            'X-LiteSpeed-Cache-Control' => 'no-cache',
            'X-Robots-Tag' => 'noindex, nofollow',
            // The links to the FATRI must not send the key.
            'Referrer-Policy' => 'no-referrer',
        ];
    }

    /**
     * @return array{0: int, 1: string} HTTP status and page.
     */
    public static function respond( string $key, string $season ): array {
        $page = [ 'assets' => self::assets() ];
        if ( false === CoachLink::matches( $key ) ) {
            return [ 404, Template::render( 'coach', $page + [ 'data' => null ] ) ];
        }

        return [ 200, Template::render( 'coach', $page + [ 'data' => self::data( $season ) ] ) ];
    }

    /**
     * Everything the page shows, and nothing else (K61, K62).
     */
    public static function data( string $requested ): array {
        $current = Clock::season();
        $seasons = CoachView::seasons( CompetitionAdmin::seasons(), $current );
        $season = CoachView::pick( $requested, $seasons, Competitions::next_season(), $current );

        $members = Roster::for_season( $season );
        $names = [];
        $keys = [];
        foreach ( array_keys( $members ) as $user_id ) {
            $info = RankingRoster::info( $user_id );
            // The page has its own numbers, not the ids of the users.
            $keys[ $user_id ] = count( $keys ) + 1;
            $names[ $keys[ $user_id ] ] = CoachView::name( $info['first'], $info['last'] ) ?: __( 'Deportista sin nombre', 'sulayr-competition' );
        }

        list( $competitions, $going ) = self::going( $season, $keys, $names );
        $items = [];
        $by_date = [];
        $categories = [];
        foreach ( $competitions as $competition ) {
            $item = self::item( $competition, $going[ $competition->id ] );
            $items[ substr( $competition->date, 0, 7 ) ][] = $item;
            $by_date[ $competition->date ][] = $item;
            $categories += $competition->categories;
        }

        $months = [];
        for ( $number = 1; $number <= 12; $number++ ) {
            $month = sprintf( '%d-%02d', $season, $number );
            $months[] = [
                'id' => $month,
                'title' => ucfirst( date_i18n( 'F', strtotime( $month . '-01' ) ) ),
                'weeks' => MonthGrid::weeks( $month, $by_date ),
                'items' => $items[ $month ] ?? [],
            ];
        }

        return [
            'season' => $season,
            'seasons' => $seasons,
            'today' => Clock::today(),
            'configured' => Roster::has_section_service(),
            'athletes' => $names,
            // In the order of the club.
            'categories' => array_intersect_key( array_map( function ( $category ) {
                return $category['name'];
            }, CategoryStyles::all() ), $categories ),
            'legend' => CategoryStyles::legend( $competitions ),
            'months' => $months,
            'total' => count( $competitions ),
        ];
    }

    /**
     * Competitions with someone of the section (K60), and who goes, by name.
     *
     * @param array<int, int>    $keys  User id => number in the page.
     * @param array<int, string> $names Number in the page => name.
     * @return array{0: Competition[], 1: array<int, array[]>}
     */
    private static function going( int $season, array $keys, array $names ): array {
        if ( empty( $keys ) ) {
            return [ [], [] ];
        }
        $marks = array_filter( Marks::for_competitions( array_keys( Competitions::for_season( $season ) ) ), function ( $mark ) use ( $keys ) {
            return isset( $keys[ (int) $mark->user_id ] );
        } );

        $competitions = [];
        $going = [];
        foreach ( CalendarData::rows( $marks ) as $row ) {
            $id = $row['competition']->id;
            $athlete = $keys[ (int) $row['mark']->user_id ];
            $competitions[ $id ] = $row['competition'];
            $going[ $id ][ $athlete ] = [
                'athlete' => $athlete,
                'name' => $names[ $athlete ],
                'icon' => Labels::state_icon( $row['state'] ),
                'label' => Labels::state( $row ),
            ] + CoachView::mark( $row['mark'], $row['state'], $row['result'] );
        }
        // The numbers follow the order of the names (K54).
        foreach ( $going as &$people ) {
            ksort( $people );
        }
        unset( $people );

        return [ array_values( $competitions ), $going ];
    }

    private static function item( Competition $competition, array $going ): array {
        return [
            'id' => 'competicion-' . $competition->id,
            'name' => $competition->name,
            'date' => $competition->date,
            'location' => $competition->location,
            'type' => Labels::type( $competition ),
            'deadline' => $competition->deadline,
            'url' => $competition->url,
            'cancelled' => $competition->cancelled,
            'categories' => $competition->categories,
            'tags' => CategoryStyles::tags( $competition, 'cc-cat' ),
            'css' => CategoryStyles::css( $competition ),
            'going' => $going,
        ];
    }

    /**
     * Files of the page. The fonts and the logo belong to the theme of the club; without them it still works.
     *
     * @return array{css: string[], js: string, logo: string, share: string}
     */
    private static function assets(): array {
        $theme = function ( string $file ): string {
            $path = get_stylesheet_directory() . $file;

            return is_readable( $path ) ? add_query_arg( 'ver', filemtime( $path ), get_stylesheet_directory_uri() . $file ) : '';
        };
        $own = function ( string $file ): string {
            return add_query_arg( 'ver', Plugin::asset_version( $file ), SULAYR_COMPETITION_URL . $file );
        };

        return [
            'css' => array_filter( [ $theme( '/assets/css/fonts.css' ), $own( 'assets/css/coach.css' ) ] ),
            'js' => $own( 'assets/js/coach.js' ),
            'logo' => $theme( '/assets/img/CTSulayrlogo.png' ),
            'share' => $own( 'assets/img/coach-share.png' ),
        ];
    }
}

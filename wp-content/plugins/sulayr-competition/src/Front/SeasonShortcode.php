<?php
namespace SulayrCompetition\Front;

use SulayrCompetition\Calc\MonthGrid;
use SulayrCompetition\Calc\Text;
use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Clock;
use SulayrCompetition\Competition;
use SulayrCompetition\Competitions;
use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * [sulayr_calendario_competiciones provincia="Granada" vista="lista" temporada="2027"] (K67 to K71, spec section 20).
 *
 * Public season: every published competition. It never reads marks, so nothing about the athletes can reach the page.
 */
class SeasonShortcode {

    public const TAG = 'sulayr_calendario_competiciones';
    /** Tag of the pages in the LiteSpeed cache, to purge them when a competition changes. */
    public const CACHE_TAG = 'sulayr_competitions';

    private const VIEW_LIST = 'lista';
    private const HANDLE = 'sulayr-season';

    /** Calendars of the page: the ids of each one are different. */
    private static int $instances = 0;

    public function __construct() {
        add_shortcode( self::TAG, [ $this, 'render' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'maybe_enqueue' ] );

        add_action( 'sulayr_competition_changed', [ self::class, 'purge' ] );
        add_action( 'save_post_' . CompetitionPostType::POST_TYPE, [ self::class, 'purge' ] );
        add_action( 'delete_post_' . CompetitionPostType::POST_TYPE, [ self::class, 'purge' ] );
        foreach ( [ 'created_', 'edited_', 'delete_' ] as $hook ) {
            add_action( $hook . CompetitionPostType::TAXONOMY, [ self::class, 'purge' ] );
        }
    }

    /**
     * Without LiteSpeed nobody listens.
     */
    public static function purge(): void {
        do_action( 'litespeed_purge', self::CACHE_TAG );
    }

    /**
     * In the head, so that the page does not move when the styles arrive.
     */
    public function maybe_enqueue(): void {
        $post = is_singular() ? get_post() : null;
        if ( $post instanceof \WP_Post && has_shortcode( $post->post_content, self::TAG ) ) {
            self::enqueue();
        }
    }

    private static function enqueue(): void {
        wp_enqueue_style( self::HANDLE, SULAYR_COMPETITION_URL . 'assets/css/season.css', [], Plugin::asset_version( 'assets/css/season.css' ) );
        wp_enqueue_script( self::HANDLE, SULAYR_COMPETITION_URL . 'assets/js/season.js', [], Plugin::asset_version( 'assets/js/season.js' ), true );
    }

    /**
     * @param array|string $atts provincia, vista ("meses" or "lista") and temporada (year; by default, the one of the next competition).
     */
    public function render( $atts ): string {
        $atts = shortcode_atts( [ 'provincia' => '', 'vista' => '', 'temporada' => '' ], (array) $atts, self::TAG );
        $season = 1 === preg_match( '/^\d{4}$/', (string) $atts['temporada'] ) ? (int) $atts['temporada'] : Competitions::next_season();

        self::enqueue();
        do_action( 'litespeed_tag_add', self::CACHE_TAG );

        $is_list = self::VIEW_LIST === Text::normalize( (string) $atts['vista'] );

        return Template::render( $is_list ? 'season-list' : 'season-year', self::data( $season, (string) $atts['provincia'], ++self::$instances ) );
    }

    /**
     * Everything the templates get.
     */
    public static function data( int $season, string $province, int $instance = 1 ): array {
        $competitions = array_filter( Competitions::for_season( $season ), function ( Competition $competition ) use ( $province ) {
            return '' === trim( $province ) || Text::has_words( $competition->location, $province );
        } );

        $by_date = [];
        $by_month = [];
        $categories = [];
        foreach ( $competitions as $competition ) {
            $by_date[ $competition->date ][] = $competition;
            $by_month[ substr( $competition->date, 0, 7 ) ][] = $competition;
            $categories += $competition->categories;
        }

        $months = [];
        for ( $number = 1; $number <= 12; $number++ ) {
            $month = sprintf( '%d-%02d', $season, $number );
            $months[] = [
                'title' => ucfirst( date_i18n( 'F', strtotime( $month . '-01' ) ) ),
                'weeks' => MonthGrid::weeks( $month, $by_date ),
                'items' => $by_month[ $month ] ?? [],
            ];
        }

        return [
            'season' => $season,
            'prefix' => 'temporada-' . $instance,
            'today' => Clock::today(),
            'competitions' => $competitions,
            'months' => $months,
            // In the order of the club.
            'categories' => array_intersect_key( array_map( function ( $category ) {
                return $category['name'];
            }, CategoryStyles::all() ), $categories ),
            // «Sin color» only means something in wp-admin.
            'legend' => array_map( function ( $category ) {
                return '' === $category['color'] ? [ 'name' => __( 'Otras categorías', 'sulayr-competition' ), 'color' => '' ] : $category;
            }, CategoryStyles::legend( $competitions ) ),
        ];
    }
}

<?php
namespace SulayrCompetition\Front;

use SulayrCompetition\Clock;
use SulayrCompetition\Competitions;
use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Marks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * [sulayr_proximas_pruebas limite="5" categoria="circuito-andaluz"] (K46, spec section 12).
 *
 * Public: how many members go to each competition, never who.
 */
class UpcomingShortcode {

    public const TAG = 'sulayr_proximas_pruebas';

    private const DEFAULT_LIMIT = 5;
    private const MAX_LIMIT = 50;

    public function __construct() {
        add_shortcode( self::TAG, [ $this, 'render' ] );
    }

    /**
     * @param array|string $atts limite and categoria.
     */
    public function render( $atts ): string {
        $atts = shortcode_atts( [ 'limite' => self::DEFAULT_LIMIT, 'categoria' => '' ], (array) $atts, self::TAG );
        $limit = absint( $atts['limite'] );
        $limit = $limit > 0 ? min( self::MAX_LIMIT, $limit ) : self::DEFAULT_LIMIT;

        $args = [
            'meta_query' => [ 'date' => [ 'key' => Competitions::META_DATE, 'value' => Clock::today(), 'compare' => '>=' ] ],
            'orderby' => [ 'date' => 'ASC', 'title' => 'ASC' ],
        ];
        $category = sanitize_title( (string) $atts['categoria'] );
        if ( '' !== $category ) {
            $args['tax_query'] = [ [ 'taxonomy' => CompetitionPostType::TAXONOMY, 'field' => 'slug', 'terms' => [ $category ] ] ];
        }
        $competitions = Competitions::query( $args );
        $going = array_filter( array_map( 'count', Marks::going( array_keys( $competitions ) ) ) );
        $items = array_slice( array_filter( $competitions, function ( $competition ) use ( $going ) {
            return false === $competition->cancelled && isset( $going[ $competition->id ] );
        } ), 0, $limit );

        CalendarAccount::enqueue_style();

        return Template::render( 'upcoming', [ 'competitions' => $items, 'going' => $going ] );
    }
}

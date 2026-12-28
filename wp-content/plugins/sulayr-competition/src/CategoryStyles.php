<?php
namespace SulayrCompetition;

use SulayrCompetition\Calc\CategoryPalette;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Colour and order of the categories (K51, K52). The colour of a competition is always the one of a category; its state never has colour.
 */
class CategoryStyles {

    public const META_COLOR = 'sulayr_category_color';
    public const META_ORDER = 'sulayr_category_order';
    /** Set once the initial colours exist, so that a removed one does not come back. */
    public const SEEDED_OPTION = 'sulayr_competition_colors_seeded';

    /** Initial colours by normalized name: [ colour, order ]. */
    private const INITIAL = [
        'campeonato de espana' => [ 'red', 10 ],
        'copa de espana' => [ 'red', 10 ],
        'nacional' => [ 'red', 10 ],
        'cto de andalucia' => [ 'green', 20 ],
        'circuito andaluz' => [ 'blue', 30 ],
        'circuito provincial' => [ 'orange', 40 ],
        'provincial' => [ 'orange', 40 ],
    ];

    /** @var array<string, array{id: int, name: string, color: string, order: int}>|null */
    private static ?array $all = null;

    public function __construct() {
        // After the initial categories (26).
        add_action( 'init', [ $this, 'maybe_seed' ], 27 );
        foreach ( [ 'created_', 'edited_', 'delete_' ] as $hook ) {
            add_action( $hook . CompetitionPostType::TAXONOMY, [ self::class, 'flush' ], 1 );
        }
    }

    public function maybe_seed(): void {
        if ( '1' === (string) get_option( self::SEEDED_OPTION ) ) {
            return;
        }
        foreach ( self::all() as $category ) {
            $initial = self::INITIAL[ Calc\Text::normalize( $category['name'] ) ] ?? null;
            if ( null !== $initial && '' === $category['color'] ) {
                self::save( $category['id'], $initial[0], $initial[1] );
            }
        }
        update_option( self::SEEDED_OPTION, '1' );
    }

    /**
     * Every category by slug, in order of priority.
     *
     * @return array<string, array{id: int, name: string, color: string, order: int}>
     */
    public static function all(): array {
        if ( null === self::$all ) {
            self::$all = [];
            $terms = get_terms( [ 'taxonomy' => CompetitionPostType::TAXONOMY, 'hide_empty' => false ] );
            foreach ( is_array( $terms ) ? $terms : [] as $term ) {
                $color = (string) get_term_meta( $term->term_id, self::META_COLOR, true );
                $order = (int) get_term_meta( $term->term_id, self::META_ORDER, true );
                self::$all[ $term->slug ] = [
                    'id' => (int) $term->term_id,
                    'name' => html_entity_decode( $term->name, ENT_QUOTES ),
                    'color' => CategoryPalette::is_valid( $color ) ? $color : '',
                    'order' => $order > 0 ? $order : CategoryPalette::LAST,
                ];
            }
            uasort( self::$all, [ CategoryPalette::class, 'compare' ] );
        }

        return self::$all;
    }

    public static function flush(): void {
        self::$all = null;
    }

    /**
     * @param string $color Key of the palette, or '' for none.
     * @param int    $order 1 to 998; anything else leaves it without order.
     */
    public static function save( int $term_id, string $color, int $order ): void {
        $values = [
            self::META_COLOR => CategoryPalette::is_valid( $color ) ? $color : '',
            self::META_ORDER => $order > 0 && $order < CategoryPalette::LAST ? (string) $order : '',
        ];
        foreach ( $values as $key => $value ) {
            if ( '' === $value ) {
                delete_term_meta( $term_id, $key );
            } else {
                update_term_meta( $term_id, $key, $value );
            }
        }
        self::flush();
    }

    /**
     * Category that colours a competition: slug, or '' if none has a colour.
     */
    public static function category_of( Competition $competition ): string {
        return CategoryPalette::winner( array_intersect_key( self::all(), $competition->categories ) );
    }

    /**
     * Value of the style attribute that colours a card or a chip. '' without colour: the CSS has a grey by default.
     */
    public static function css( Competition $competition ): string {
        return self::color_css( self::all()[ self::category_of( $competition ) ]['color'] ?? '' );
    }

    public static function color_css( string $color ): string {
        return CategoryPalette::is_valid( $color ) ? sprintf( '--cat:%s;--cat-tint:%s', CategoryPalette::COLORS[ $color ], CategoryPalette::tint( $color ) ) : '';
    }

    /**
     * Dot with a colour of the palette. Always next to a text.
     */
    public static function dot( string $color ): string {
        return sprintf( '<i class="sulayr-cat-dot" style="%s" aria-hidden="true"></i>', esc_attr( self::color_css( $color ) ) );
    }

    /**
     * Categories of a competition, each one with its dot. Escaped HTML.
     */
    public static function tags( Competition $competition, string $class ): string {
        $html = '';
        foreach ( $competition->categories as $slug => $name ) {
            $html .= sprintf( '<span class="%s">%s%s</span> ', esc_attr( $class ), self::dot( self::all()[ $slug ]['color'] ?? '' ), esc_html( $name ) );
        }

        return $html;
    }

    /**
     * Categories that colour some competitions, for the legend.
     *
     * @param Competition[] $competitions Competitions of the screen.
     * @return array<int, array{name: string, color: string}> The last one has no colour, if a competition has none.
     */
    public static function legend( array $competitions ): array {
        $used = [];
        foreach ( $competitions as $competition ) {
            $used[ self::category_of( $competition ) ] = true;
        }
        $legend = array_values( array_intersect_key( self::all(), $used ) );
        if ( isset( $used[''] ) && ! empty( $legend ) ) {
            $legend[] = [ 'name' => __( 'Sin color', 'sulayr-competition' ), 'color' => '' ];
        }

        return $legend;
    }

    /**
     * @return array<string, string> Key => visible name.
     */
    public static function color_names(): array {
        return [
            'navy' => __( 'Azul marino', 'sulayr-competition' ),
            'blue' => __( 'Azul', 'sulayr-competition' ),
            'sky' => __( 'Celeste', 'sulayr-competition' ),
            'turquoise' => __( 'Turquesa', 'sulayr-competition' ),
            'teal' => __( 'Verde azulado', 'sulayr-competition' ),
            'green' => __( 'Verde', 'sulayr-competition' ),
            'lime' => __( 'Lima', 'sulayr-competition' ),
            'yellow' => __( 'Amarillo', 'sulayr-competition' ),
            'orange' => __( 'Naranja', 'sulayr-competition' ),
            'red' => __( 'Rojo', 'sulayr-competition' ),
            'burgundy' => __( 'Granate', 'sulayr-competition' ),
            'pink' => __( 'Rosa', 'sulayr-competition' ),
            'lavender' => __( 'Lavanda', 'sulayr-competition' ),
            'purple' => __( 'Morado', 'sulayr-competition' ),
            'brown' => __( 'Marrón', 'sulayr-competition' ),
        ];
    }
}

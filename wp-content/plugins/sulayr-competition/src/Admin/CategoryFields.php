<?php
namespace SulayrCompetition\Admin;

use SulayrCompetition\Calc\CategoryPalette;
use SulayrCompetition\CategoryStyles;
use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Roles;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Colour and order in Competiciones → Categorías (K51, K52).
 */
class CategoryFields {

    public const FIELD = 'sulayr_category';
    private const NONCE = 'sulayr_category_style';
    private const NONCE_FIELD = 'sulayr_category_nonce';

    public function __construct() {
        $taxonomy = CompetitionPostType::TAXONOMY;

        add_action( "{$taxonomy}_add_form_fields", [ $this, 'render_add' ] );
        add_action( "{$taxonomy}_edit_form_fields", [ $this, 'render_edit' ] );
        add_action( "created_{$taxonomy}", [ $this, 'save' ] );
        add_action( "edited_{$taxonomy}", [ $this, 'save' ] );
        add_filter( "manage_edit-{$taxonomy}_columns", [ $this, 'columns' ] );
        add_filter( "manage_{$taxonomy}_custom_column", [ $this, 'column' ], 10, 3 );
    }

    public function render_add(): void {
        printf( '<div class="form-field"><strong>%s</strong>%s</div>', esc_html__( 'Color', 'sulayr-competition' ), $this->color_field( '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
        printf( '<div class="form-field"><label for="sulayr-category-order">%s</label>%s</div>', esc_html__( 'Orden', 'sulayr-competition' ), $this->order_field( CategoryPalette::LAST ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
    }

    public function render_edit( \WP_Term $term ): void {
        $category = CategoryStyles::all()[ $term->slug ] ?? [ 'color' => '', 'order' => CategoryPalette::LAST ];
        printf( '<tr class="form-field"><th scope="row">%s</th><td>%s</td></tr>', esc_html__( 'Color', 'sulayr-competition' ), $this->color_field( $category['color'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
        printf( '<tr class="form-field"><th scope="row"><label for="sulayr-category-order">%s</label></th><td>%s</td></tr>', esc_html__( 'Orden', 'sulayr-competition' ), $this->order_field( $category['order'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
    }

    /**
     * Only from its own form: the CSV import and the settings also create categories.
     *
     * @param int $term_id Category.
     */
    public function save( $term_id ): void {
        $input = wp_unslash( $_POST[ self::FIELD ] ?? null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated against the palette.
        $nonce = sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ?? '' ) );
        if ( false === is_array( $input ) || false === wp_verify_nonce( $nonce, self::NONCE ) || false === current_user_can( Roles::MANAGE ) ) {
            return;
        }
        CategoryStyles::save( (int) $term_id, MarkFields::text( $input, 'color' ), absint( MarkFields::text( $input, 'order' ) ) );
    }

    public function columns( array $columns ): array {
        $out = [];
        foreach ( $columns as $key => $label ) {
            $out[ $key ] = $label;
            if ( 'name' === $key ) {
                $out['sulayr_color'] = __( 'Color', 'sulayr-competition' );
                $out['sulayr_order'] = __( 'Orden', 'sulayr-competition' );
            }
        }
        unset( $out['description'] );

        return $out;
    }

    /**
     * @param string $html    Content.
     * @param string $column  Column.
     * @param int    $term_id Category.
     */
    public function column( $html, $column, $term_id ): string {
        $category = array_column( CategoryStyles::all(), null, 'id' )[ (int) $term_id ] ?? null;
        if ( null === $category ) {
            return (string) $html;
        }
        if ( 'sulayr_color' === $column ) {
            return '' !== $category['color'] ? CategoryStyles::dot( $category['color'] ) . esc_html( CategoryStyles::color_names()[ $category['color'] ] ) : '—';
        }
        if ( 'sulayr_order' === $column ) {
            return CategoryPalette::LAST === $category['order'] ? '—' : (string) $category['order'];
        }

        return (string) $html;
    }

    private function color_field( string $selected ): string {
        $html = wp_nonce_field( self::NONCE, self::NONCE_FIELD, false, false );
        $html .= sprintf( '<fieldset class="sulayr-cat-palette"><legend class="screen-reader-text">%s</legend>', esc_html__( 'Color', 'sulayr-competition' ) );
        foreach ( [ '' => __( 'Sin color', 'sulayr-competition' ) ] + CategoryStyles::color_names() as $key => $name ) {
            $html .= sprintf( '<label><input type="radio" name="%s[color]" value="%s"%s> %s%s</label>', esc_attr( self::FIELD ), esc_attr( $key ), checked( $selected, $key, false ), CategoryStyles::dot( $key ), esc_html( $name ) );
        }

        return $html . '</fieldset><p class="description">' . esc_html__( 'Color de sus competiciones en los calendarios. El estado (hecha, pendiente…) se ve con un icono, no con un color.', 'sulayr-competition' ) . '</p>';
    }

    private function order_field( int $order ): string {
        return sprintf( '<input type="number" id="sulayr-category-order" name="%s[order]" min="1" max="%d" step="1" value="%s" class="small-text">', esc_attr( self::FIELD ), CategoryPalette::LAST - 1, CategoryPalette::LAST === $order ? '' : esc_attr( (string) $order ) )
            . '<p class="description">' . esc_html__( 'Si una competición tiene varias categorías, se ve con el color de la que tenga el número más bajo. Sin número, va la última.', 'sulayr-competition' ) . '</p>';
    }
}

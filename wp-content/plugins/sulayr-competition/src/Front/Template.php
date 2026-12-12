<?php
namespace SulayrCompetition\Front;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Renders the files in templates/. Each one escapes what it prints.
 */
class Template {

    public static function render( string $name, array $vars = [] ): string {
        ob_start();
        ( static function ( string $__file, array $__vars ) {
            extract( $__vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Own variables.
            include $__file;
        } )( SULAYR_COMPETITION_DIR . 'templates/' . $name . '.php', $vars );

        return (string) ob_get_clean();
    }

    /**
     * Opening of a form of the calendar, with its nonce. No ids: the page has many forms.
     *
     * @param string               $action Action of CalendarActions.
     * @param array<string, mixed> $hidden Other hidden fields.
     * @param string               $class  CSS class.
     */
    public static function form( string $action, array $hidden = [], string $class = 'sulayr-cal-form' ): string {
        $html = sprintf( '<form method="post" class="%s">', esc_attr( $class ) );
        $hidden = [ CalendarActions::FIELD => $action, '_wpnonce' => wp_create_nonce( CalendarActions::NONCE ) ] + $hidden;
        foreach ( $hidden as $name => $value ) {
            $html .= sprintf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( (string) $value ) );
        }

        return $html;
    }

    /**
     * Select with its options.
     *
     * @param array<string, string> $options  Value => text.
     */
    public static function select( string $name, array $options, string $selected, string $label ): string {
        $html = sprintf( '<select name="%s" aria-label="%s">', esc_attr( $name ), esc_attr( $label ) );
        foreach ( $options as $value => $text ) {
            $html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( $selected, (string) $value, false ), esc_html( $text ) );
        }

        return $html . '</select>';
    }

    /**
     * @return array<string, string> Options of the priority.
     */
    public static function priorities(): array {
        return [ '' => __( 'Sin prioridad', 'sulayr-competition' ), 'A' => __( 'Prioridad A', 'sulayr-competition' ), 'B' => __( 'Prioridad B', 'sulayr-competition' ), 'C' => __( 'Prioridad C', 'sulayr-competition' ) ];
    }
}

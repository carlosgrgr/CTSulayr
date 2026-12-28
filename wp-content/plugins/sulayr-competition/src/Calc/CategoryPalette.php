<?php
namespace SulayrCompetition\Calc;

/**
 * Closed palette of the categories (K51). Pure PHP: no WordPress.
 *
 * The text always goes in the dark brand colour over the tint, so every colour is readable.
 */
class CategoryPalette {

    /** Key stored in the database => colour of the border and the dots. */
    public const COLORS = [
        'navy' => '#1B2A6B',
        'blue' => '#1F5FD0',
        'sky' => '#38A9E8',
        'turquoise' => '#2CCFC0',
        'teal' => '#0B8378',
        'green' => '#2E9E3F',
        'lime' => '#9BBF12',
        'yellow' => '#EFC100',
        'orange' => '#EE7D0C',
        'red' => '#D01F2E',
        'burgundy' => '#8C1C45',
        'pink' => '#E455A4',
        'lavender' => '#B79AE8',
        'purple' => '#7A3DB8',
        'brown' => '#8A5A33',
    ];

    /** Weight of the colour in its tint; the rest is white. */
    private const TINT = 0.2;

    /** Order of a category without one: after all the others. */
    public const LAST = 999;

    public static function is_valid( string $key ): bool {
        return isset( self::COLORS[ $key ] );
    }

    /**
     * Light background of a colour.
     */
    public static function tint( string $key ): string {
        $out = '#';
        foreach ( str_split( substr( self::COLORS[ $key ], 1 ), 2 ) as $channel ) {
            $out .= sprintf( '%02X', (int) round( 255 - ( 255 - hexdec( $channel ) ) * self::TINT ) );
        }

        return $out;
    }

    /**
     * Category that gives its colour to a competition: the lowest order among the ones with a colour.
     *
     * @param array<string, array{name: string, color: string, order: int}> $categories By slug.
     * @return string Slug, or '' if none has a colour.
     */
    public static function winner( array $categories ): string {
        $colored = array_filter( $categories, function ( $category ) {
            return self::is_valid( $category['color'] );
        } );
        uasort( $colored, [ self::class, 'compare' ] );

        return (string) ( array_key_first( $colored ) ?? '' );
    }

    public static function compare( array $a, array $b ): int {
        return $a['order'] <=> $b['order'] ?: strcasecmp( $a['name'], $b['name'] );
    }
}

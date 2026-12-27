<?php
use PHPUnit\Framework\TestCase;
use SulayrCompetition\Calc\CategoryPalette;

class CategoryPaletteTest extends TestCase {

    private static function luminance( string $hex ): float {
        $c = array_map( function ( $channel ) {
            $v = hexdec( $channel ) / 255;
            return $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
        }, str_split( substr( $hex, 1 ), 2 ) );

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    public function test_the_text_is_readable_over_every_tint(): void {
        $text = self::luminance( '#0B1638' );
        foreach ( array_keys( CategoryPalette::COLORS ) as $key ) {
            $this->assertMatchesRegularExpression( '/^#[0-9A-F]{6}$/', CategoryPalette::tint( $key ) );
            $this->assertGreaterThan( 7, ( self::luminance( CategoryPalette::tint( $key ) ) + 0.05 ) / ( $text + 0.05 ), $key );
        }
    }

    public function test_the_lowest_order_with_a_colour_wins(): void {
        $c = function ( string $name, string $color, int $order ) {
            return [ 'name' => $name, 'color' => $color, 'order' => $order ];
        };
        $this->assertSame( 'b', CategoryPalette::winner( [ 'a' => $c( 'A', 'blue', 30 ), 'b' => $c( 'B', 'green', 20 ), 'c' => $c( 'C', '', 1 ) ] ) );
        $this->assertSame( 'a', CategoryPalette::winner( [ 'b' => $c( 'B', 'green', 20 ), 'a' => $c( 'A', 'blue', 20 ) ] ) );
        $this->assertSame( '', CategoryPalette::winner( [ 'c' => $c( 'C', '', 1 ), 'd' => $c( 'D', 'invented', 1 ) ] ) );
        $this->assertSame( '', CategoryPalette::winner( [] ) );
    }
}

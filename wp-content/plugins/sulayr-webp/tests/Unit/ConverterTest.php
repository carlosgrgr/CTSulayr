<?php
use PHPUnit\Framework\TestCase;
use SulayrWebp\Converter;
use SulayrWebp\IccProfile;
use SulayrWebp\Result;

class ConverterTest extends TestCase {

    private string $dir;

    protected function setUp(): void {
        $this->dir = sys_get_temp_dir() . '/sulayr-webp-' . bin2hex( random_bytes( 4 ) );
        mkdir( $this->dir );
    }

    protected function tearDown(): void {
        array_map( 'unlink', glob( $this->dir . '/*' ) );
        rmdir( $this->dir );
    }

    public function test_jpeg_becomes_a_smaller_webp_with_the_same_size(): void {
        $source = $this->jpeg();
        $this->assertSame( Result::Created, $this->convert( $source ) );
        $info = getimagesize( $source . '.webp' );
        $this->assertSame( [ 300, 200, IMAGETYPE_WEBP ], array_slice( $info, 0, 3 ) );
        $this->assertLessThan( filesize( $source ), filesize( $source . '.webp' ) );
        $this->assertCount( 2, glob( $this->dir . '/*' ), 'No temporary files left' );
    }

    public function test_colour_profile_is_kept(): void {
        $profile = $this->profile( 'RGB ' );
        // Split in two segments, in the wrong order.
        $source = $this->jpeg( $this->icc_segment( 2, 2, substr( $profile, 100 ) ) . $this->icc_segment( 1, 2, substr( $profile, 0, 100 ) ) );
        $this->assertSame( $profile, IccProfile::from_jpeg( file_get_contents( $source ) ) );
        $this->assertSame( Result::Created, $this->convert( $source ) );

        $webp = file_get_contents( $source . '.webp' );
        $this->assertSame( strlen( $webp ) - 8, unpack( 'V', $webp, 4 )[1] );
        $this->assertSame( 'VP8X', substr( $webp, 12, 4 ) );
        $this->assertSame( 'ICCP', substr( $webp, 30, 4 ) );
        $this->assertSame( $profile, substr( $webp, 38, unpack( 'V', $webp, 34 )[1] ) );
        $this->assertSame( [ 300, 200 ], array_slice( getimagesize( $source . '.webp' ), 0, 2 ) );
        $this->assertNotFalse( imagecreatefromwebp( $source . '.webp' ) );
    }

    public function test_grey_profile_is_not_supported(): void {
        $source = $this->jpeg( $this->icc_segment( 1, 1, $this->profile( 'GRAY' ) ) );
        $this->assertSame( Result::Unsupported, $this->convert( $source ) );
        $this->assertFileDoesNotExist( $source . '.webp' );
    }

    /**
     * The original has its top left corner red. Where it has to be after applying the orientation.
     *
     * @dataProvider orientations
     */
    public function test_exif_orientation_goes_to_the_pixels( int $orientation, int $width, int $height, bool $right, bool $bottom ): void {
        $source = $this->jpeg( $this->orientation_segment( $orientation ) );
        $this->assertSame( Result::Created, $this->convert( $source ) );
        $image = imagecreatefromwebp( $source . '.webp' );
        $this->assertSame( [ $width, $height ], [ imagesx( $image ), imagesy( $image ) ] );
        foreach ( [ false, true ] as $x ) {
            foreach ( [ false, true ] as $y ) {
                $colour = imagecolorsforindex( $image, imagecolorat( $image, $x ? $width - 15 : 15, $y ? $height - 15 : 15 ) );
                $is_red = $colour['red'] > 200 && $colour['green'] < 60 && $colour['blue'] < 60;
                $this->assertSame( $x === $right && $y === $bottom, $is_red );
            }
        }
    }

    public static function orientations(): array {
        return [
            '1' => [ 1, 300, 200, false, false ],
            '2' => [ 2, 300, 200, true, false ],
            '3' => [ 3, 300, 200, true, true ],
            '4' => [ 4, 300, 200, false, true ],
            '5' => [ 5, 200, 300, false, false ],
            '6' => [ 6, 200, 300, true, false ],
            '7' => [ 7, 200, 300, true, true ],
            '8' => [ 8, 200, 300, false, true ],
        ];
    }

    /**
     * @dataProvider png_kinds
     */
    public function test_flat_png_is_lossless_and_keeps_its_transparency( bool $palette ): void {
        $source = $this->dir . '/logo.png';
        $image  = $palette ? imagecreate( 200, 100 ) : imagecreatetruecolor( 200, 100 );
        imagealphablending( $image, false );
        imagesavealpha( $image, true );
        imagefill( $image, 0, 0, imagecolorallocatealpha( $image, 0, 0, 0, 127 ) );
        imagefilledellipse( $image, 100, 50, 80, 60, imagecolorallocate( $image, 240, 90, 40 ) );
        // Uncompressed, so the WebP is always smaller.
        imagepng( $image, $source, 0 );

        $this->assertSame( Result::Created, $this->convert( $source ) );
        $webp = imagecreatefromwebp( $source . '.webp' );
        $this->assertSame( 127, imagecolorsforindex( $webp, imagecolorat( $webp, 0, 0 ) )['alpha'] );
        $this->assertSame( [ 'red' => 240, 'green' => 90, 'blue' => 40, 'alpha' => 0 ], imagecolorsforindex( $webp, imagecolorat( $webp, 100, 50 ) ) );
    }

    public function test_png_with_a_photo_is_lossy_and_keeps_its_transparency(): void {
        $source = $this->dir . '/poster.png';
        $image  = imagecreatetruecolor( 300, 200 );
        imagealphablending( $image, false );
        imagesavealpha( $image, true );
        mt_srand( 1 );
        for ( $x = 0; $x < 300; $x++ ) {
            for ( $y = 0; $y < 200; $y++ ) {
                $level = 100 + intdiv( $x, 3 ) + mt_rand( -6, 6 );
                imagesetpixel( $image, $x, $y, imagecolorallocatealpha( $image, $level, $level, $level, $y < 50 ? 127 : 0 ) );
            }
        }
        imagepng( $image, $source );

        $this->assertSame( Result::Created, $this->convert( $source ) );
        // The first chunk with pixels: "VP8 " is lossy and "VP8L", lossless.
        $this->assertStringContainsString( 'VP8 ', file_get_contents( $source . '.webp' ) );
        $this->assertLessThan( filesize( $source ) / 2, filesize( $source . '.webp' ) );
        $webp = imagecreatefromwebp( $source . '.webp' );
        $this->assertSame( 127, imagecolorsforindex( $webp, imagecolorat( $webp, 150, 10 ) )['alpha'] );
        $this->assertSame( 0, imagecolorsforindex( $webp, imagecolorat( $webp, 150, 150 ) )['alpha'] );
        $this->assertEqualsWithDelta( 150, imagecolorsforindex( $webp, imagecolorat( $webp, 150, 150 ) )['red'], 15 );
    }

    public static function png_kinds(): array {
        return [ 'true colour' => [ false ], 'palette' => [ true ] ];
    }

    public function test_larger_webp_is_discarded(): void {
        $source = $this->dir . '/noise.jpg';
        $image  = imagecreatetruecolor( 64, 64 );
        mt_srand( 1 );
        for ( $i = 0; $i < 4096; $i++ ) {
            imagesetpixel( $image, $i % 64, intdiv( $i, 64 ), mt_rand( 0, 0xFFFFFF ) );
        }
        imagejpeg( $image, $source, 5 );
        $this->assertSame( Result::Larger, $this->convert( $source ) );
        $this->assertFileDoesNotExist( $source . '.webp' );
    }

    public function test_broken_and_unknown_files(): void {
        file_put_contents( $this->dir . '/text.jpg', 'not an image' );
        $this->assertSame( Result::Failed, $this->convert( $this->dir . '/text.jpg' ) );
        imagegif( imagecreatetruecolor( 10, 10 ), $this->dir . '/a.gif' );
        $this->assertSame( Result::Unsupported, $this->convert( $this->dir . '/a.gif' ) );
        file_put_contents( $this->dir . '/animated.png', str_replace( 'IDAT', 'acTLIDAT', $this->png_bytes() ) );
        $this->assertSame( Result::Unsupported, $this->convert( $this->dir . '/animated.png' ) );
    }

    private function convert( string $source ): Result {
        return Converter::convert( $source, $source . '.webp' );
    }

    private function png_bytes(): string {
        ob_start();
        imagepng( imagecreatetruecolor( 10, 10 ) );
        return ob_get_clean();
    }

    /**
     * White image with the top left corner red, and extra segments after the start marker.
     */
    private function jpeg( string $segments = '' ): string {
        $image = imagecreatetruecolor( 300, 200 );
        imagefill( $image, 0, 0, 0xFFFFFF );
        imagefilledrectangle( $image, 0, 0, 40, 40, 0xFF0000 );
        ob_start();
        imagejpeg( $image, null, 95 );
        $bytes  = ob_get_clean();
        $source = $this->dir . '/photo.jpg';
        file_put_contents( $source, substr( $bytes, 0, 2 ) . $segments . substr( $bytes, 2 ) );
        return $source;
    }

    private function profile( string $space ): string {
        return str_repeat( 'x', 16 ) . $space . str_repeat( 'y', 181 );
    }

    private function icc_segment( int $number, int $total, string $data ): string {
        $body = "ICC_PROFILE\0" . chr( $number ) . chr( $total ) . $data;
        return "\xFF\xE2" . pack( 'n', strlen( $body ) + 2 ) . $body;
    }

    private function orientation_segment( int $orientation ): string {
        $body = "Exif\0\0MM\0\x2A" . pack( 'N', 8 ) . pack( 'n', 1 ) . pack( 'nnNnn', 0x0112, 3, 1, $orientation, 0 ) . pack( 'N', 0 );
        return "\xFF\xE1" . pack( 'n', strlen( $body ) + 2 ) . $body;
    }
}

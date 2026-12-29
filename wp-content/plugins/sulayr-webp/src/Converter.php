<?php
namespace SulayrWebp;

use GdImage;

/**
 * Converts one JPEG or PNG file. Plain PHP with GD, without WordPress.
 *
 * PNG files are logos, screenshots and posters with text: they get more quality than photos, or
 * lossless compression when it takes less space, as in flat graphics.
 */
class Converter {

    public const JPEG_QUALITY = 75;
    public const PNG_QUALITY  = 90;

    // Limit of the WebP format.
    private const MAX_SIDE = 16383;

    public static function convert( string $source, string $target ): Result {
        $info = @getimagesize( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        if ( false === $info ) {
            return Result::Failed;
        }
        [ $width, $height, $type ] = $info;
        if ( false === in_array( $type, [ IMAGETYPE_JPEG, IMAGETYPE_PNG ], true ) || max( $width, $height ) > self::MAX_SIDE || false === self::fits_in_memory( $width, $height ) ) {
            return Result::Unsupported;
        }

        $bytes   = (string) file_get_contents( $source );
        $profile = '';
        if ( IMAGETYPE_JPEG === $type ) {
            $profile = IccProfile::from_jpeg( $bytes );
            // CMYK, or a grey profile that does not fit an RGB image.
            if ( 4 === ( $info['channels'] ?? 3 ) || ( '' !== $profile && false === IccProfile::is_rgb( $profile ) ) ) {
                return Result::Unsupported;
            }
        } elseif ( self::png_is_special( $bytes ) ) {
            return Result::Unsupported;
        }

        $image = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        if ( false === $image ) {
            return Result::Failed;
        }
        $original_size = strlen( $bytes );
        unset( $bytes );

        if ( IMAGETYPE_JPEG === $type ) {
            $image = self::apply_orientation( $image, $source );
        }
        $webp = self::encode( $image, IMAGETYPE_PNG === $type ? self::PNG_QUALITY : self::JPEG_QUALITY );
        if ( IMAGETYPE_PNG === $type ) {
            $lossless = self::encode( $image, IMG_WEBP_LOSSLESS );
            if ( null !== $lossless && ( null === $webp || strlen( $lossless ) <= strlen( $webp ) ) ) {
                $webp = $lossless;
            }
        }
        if ( null !== $webp && '' !== $profile ) {
            $webp = IccProfile::embed( $webp, $profile, imagesx( $image ), imagesy( $image ) );
        }
        if ( null === $webp ) {
            return Result::Failed;
        }
        if ( strlen( $webp ) >= $original_size ) {
            return Result::Larger;
        }
        return self::write( $target, $webp ) ? Result::Created : Result::Failed;
    }

    private static function encode( GdImage $image, int $quality ): ?string {
        imagepalettetotruecolor( $image );
        imagealphablending( $image, false );
        imagesavealpha( $image, true );
        ob_start();
        $done = imagewebp( $image, null, $quality );
        $webp = (string) ob_get_clean();
        return $done && '' !== $webp ? $webp : null;
    }

    /**
     * Animated PNGs would lose the animation, and PNGs with a colour profile, their colours.
     */
    private static function png_is_special( string $png ): bool {
        $header = substr( $png, 0, (int) strpos( $png, 'IDAT' ) );
        return str_contains( $header, 'acTL' ) || str_contains( $header, 'iCCP' );
    }

    /**
     * The WebP has no EXIF data, so the rotation the browser would apply has to be in the pixels.
     */
    private static function apply_orientation( GdImage $image, string $source ): GdImage {
        $exif        = function_exists( 'exif_read_data' ) ? @exif_read_data( $source ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
        $orientation = (int) ( $exif['Orientation'] ?? 1 );
        $angle       = match ( $orientation ) {
            3, 4    => 180,
            5, 6    => 270,
            7, 8    => 90,
            default => 0,
        };
        if ( 0 !== $angle ) {
            $image = imagerotate( $image, $angle, 0 );
        }
        if ( in_array( $orientation, [ 2, 4, 5, 7 ], true ) ) {
            imageflip( $image, IMG_FLIP_HORIZONTAL );
        }
        return $image;
    }

    /**
     * Running out of memory cannot be caught and would break an upload.
     */
    private static function fits_in_memory( int $width, int $height ): bool {
        $limit = ini_parse_quantity( (string) ini_get( 'memory_limit' ) );
        // Four bytes per pixel, for the image, its rotated copy and the encoder.
        return $limit <= 0 || memory_get_usage() + $width * $height * 12 < $limit;
    }

    /**
     * Writes aside and renames, so a half-written file is never served.
     */
    private static function write( string $target, string $webp ): bool {
        $temporary = $target . '.' . bin2hex( random_bytes( 4 ) ) . '.tmp';
        if ( strlen( $webp ) === @file_put_contents( $temporary, $webp ) && chmod( $temporary, 0644 ) && rename( $temporary, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
            return true;
        }
        @unlink( $temporary ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        return false;
    }
}

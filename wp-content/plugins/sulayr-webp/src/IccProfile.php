<?php
namespace SulayrWebp;

/**
 * Colour profiles. GD drops them, and without its profile a Display P3 photo (iPhone) looks dull.
 */
class IccProfile {

    private const JPEG_MARKER = "ICC_PROFILE\0";

    /**
     * The profile of a JPEG, which may be split in several APP2 segments. Empty if it has none.
     */
    public static function from_jpeg( string $jpeg ): string {
        $chunks = [];
        $length = strlen( $jpeg );
        $offset = 2;
        while ( $offset + 4 <= $length && "\xFF" === $jpeg[ $offset ] ) {
            $marker = ord( $jpeg[ $offset + 1 ] );
            if ( 0xFF === $marker ) {
                ++$offset;
                continue;
            }
            // Start of scan: no more headers.
            if ( 0xDA === $marker ) {
                break;
            }
            $size = unpack( 'n', $jpeg, $offset + 2 )[1];
            if ( $size < 2 ) {
                break;
            }
            $data = substr( $jpeg, $offset + 4, $size - 2 );
            if ( 0xE2 === $marker && str_starts_with( $data, self::JPEG_MARKER ) && strlen( $data ) > 14 ) {
                $chunks[ ord( $data[12] ) ] = substr( $data, 14 );
            }
            $offset += 2 + $size;
        }
        ksort( $chunks );
        return implode( '', $chunks );
    }

    public static function is_rgb( string $profile ): bool {
        return 'RGB ' === substr( $profile, 16, 4 );
    }

    /**
     * Adds the profile to a simple lossy WebP, the format GD writes for an image without transparency.
     * Null if the file has another structure.
     */
    public static function embed( string $webp, string $profile, int $width, int $height ): ?string {
        if ( 'RIFF' !== substr( $webp, 0, 4 ) || 'WEBPVP8 ' !== substr( $webp, 8, 8 ) ) {
            return null;
        }
        $has_icc = "\x20\0\0\0";
        $canvas  = substr( pack( 'V', $width - 1 ), 0, 3 ) . substr( pack( 'V', $height - 1 ), 0, 3 );
        $body    = 'WEBP' . self::chunk( 'VP8X', $has_icc . $canvas ) . self::chunk( 'ICCP', $profile ) . substr( $webp, 12 );
        return 'RIFF' . pack( 'V', strlen( $body ) ) . $body;
    }

    private static function chunk( string $name, string $data ): string {
        return $name . pack( 'V', strlen( $data ) ) . $data . ( strlen( $data ) % 2 ? "\0" : '' );
    }
}

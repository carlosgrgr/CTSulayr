<?php
namespace SulayrCompetition\Calc;

/**
 * Text comparison without WordPress: names never depend on case or accents.
 */
class Text {

    private const ACCENTS = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c',
        'Á' => 'a', 'À' => 'a', 'Ä' => 'a', 'Â' => 'a', 'Ã' => 'a', 'É' => 'e', 'È' => 'e', 'Ë' => 'e', 'Ê' => 'e',
        'Í' => 'i', 'Ì' => 'i', 'Ï' => 'i', 'Î' => 'i', 'Ó' => 'o', 'Ò' => 'o', 'Ö' => 'o', 'Ô' => 'o', 'Õ' => 'o',
        'Ú' => 'u', 'Ù' => 'u', 'Ü' => 'u', 'Û' => 'u', 'Ñ' => 'n', 'Ç' => 'c',
    ];

    /**
     * Lower case, without accents and with single spaces.
     */
    public static function normalize( string $text ): string {
        $text = strtolower( strtr( $text, self::ACCENTS ) );

        return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
    }

    /**
     * Link in a comparable form: no case, no trailing slash.
     */
    public static function normalize_url( string $url ): string {
        return rtrim( strtolower( trim( $url ) ), '/' );
    }

    /**
     * Similarity of two names, from 0 to 100, ignoring punctuation and word order.
     */
    public static function similarity( string $a, string $b ): float {
        $a = self::sorted_words( $a );
        $b = self::sorted_words( $b );
        if ( '' === $a || '' === $b ) {
            return 0.0;
        }
        similar_text( $a, $b, $percent );

        return (float) $percent;
    }

    /**
     * Whether a text contains some whole words, in the same order: «Granada» is in «Guadix (Granada)».
     */
    public static function has_words( string $text, string $words ): bool {
        $plain = function ( string $value ): string {
            return ' ' . trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', self::normalize( $value ) ) ) . ' ';
        };

        return '' !== trim( $plain( $words ) ) && false !== strpos( $plain( $text ), $plain( $words ) );
    }

    private static function sorted_words( string $text ): string {
        $words = preg_split( '/[^a-z0-9]+/', self::normalize( $text ), -1, PREG_SPLIT_NO_EMPTY );
        $words = array_diff( (array) $words, [ 'de', 'del', 'la', 'el', 'los', 'las', 'y' ] );
        sort( $words );

        return implode( ' ', $words );
    }
}

<?php
namespace SulayrCompetition\Calc;

/**
 * Y-m-d dates without WordPress. Two Y-m-d strings compare as text.
 */
class Dates {

    /**
     * True if it is a real Y-m-d date.
     */
    public static function is_valid( string $date ): bool {
        return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m )
            && (int) $m[1] >= 2000 && (int) $m[1] <= 2100
            && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
    }

    /**
     * DD/MM/AAAA to Y-m-d, or '' if it is not a real date.
     */
    public static function from_spanish( string $text ): string {
        if ( 1 !== preg_match( '/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', trim( $text ), $m ) ) {
            return '';
        }
        $date = sprintf( '%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1] );

        return self::is_valid( $date ) ? $date : '';
    }

    /**
     * Season of a date: its calendar year (K6).
     */
    public static function season( string $date ): int {
        return (int) substr( $date, 0, 4 );
    }

    public static function add_days( string $date, int $days ): string {
        return ( new \DateTimeImmutable( $date ) )->modify( sprintf( '%+d day', $days ) )->format( 'Y-m-d' );
    }
}

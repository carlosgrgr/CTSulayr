<?php
namespace SulayrCompetition\Calc;

/**
 * Month grid of the calendars. Pure PHP: no WordPress.
 */
class MonthGrid {

    /**
     * Month to show: the requested one if it is of the season, or the current one, or the first with something.
     *
     * @param string   $requested Y-m, or anything else.
     * @param string   $today     Y-m-d.
     * @param string[] $dates     Dates with something, in order.
     * @return string Y-m.
     */
    public static function pick( string $requested, int $season, string $today, array $dates ): string {
        if ( 1 === preg_match( '/^(\d{4})-(0[1-9]|1[0-2])$/', $requested, $m ) && (int) $m[1] === $season ) {
            return $requested;
        }
        if ( Dates::season( $today ) === $season ) {
            return substr( $today, 0, 7 );
        }

        return isset( $dates[0] ) ? substr( $dates[0], 0, 7 ) : $season . '-01';
    }

    /**
     * Weeks from Monday to Sunday. The days of other months are null.
     *
     * @param string               $month Y-m.
     * @param array<string, array> $items Date => items of the day.
     * @return array<int, array<int, array{number: int, date: string, items: array}|null>>
     */
    public static function weeks( string $month, array $items ): array {
        $start = new \DateTimeImmutable( $month . '-01' );
        $days = array_fill( 0, (int) $start->format( 'N' ) - 1, null );
        for ( $day = 1; $day <= (int) $start->format( 't' ); $day++ ) {
            $date = sprintf( '%s-%02d', $month, $day );
            $days[] = [ 'number' => $day, 'date' => $date, 'items' => $items[ $date ] ?? [] ];
        }

        return array_chunk( array_pad( $days, (int) ceil( count( $days ) / 7 ) * 7, null ), 7 );
    }

    /**
     * Month before or after another.
     *
     * @param int $step -1 or 1.
     */
    public static function shift( string $month, int $step ): string {
        return ( new \DateTimeImmutable( $month . '-01' ) )->modify( sprintf( '%+d month', $step ) )->format( 'Y-m' );
    }
}

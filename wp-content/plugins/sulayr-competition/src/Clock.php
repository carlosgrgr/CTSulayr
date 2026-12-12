<?php
namespace SulayrCompetition;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Club date. The checks in tests/wp/ can set another day.
 */
class Clock {

    private static string $today = '';

    public static function today(): string {
        return '' !== self::$today ? self::$today : current_time( 'Y-m-d' );
    }

    public static function now(): string {
        return self::today() . ' ' . current_time( 'H:i:s' );
    }

    /**
     * Current season: the calendar year (K6).
     */
    public static function season(): int {
        return (int) substr( self::today(), 0, 4 );
    }

    /**
     * Sets «today» for a check; '' goes back to the real date.
     */
    public static function use_today( string $date ): void {
        self::$today = $date;
    }
}

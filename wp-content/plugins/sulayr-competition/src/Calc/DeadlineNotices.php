<?php
namespace SulayrCompetition\Calc;

/**
 * When an entry deadline notice is due (K32, K36). Pure PHP: no WordPress.
 */
class DeadlineNotices {

    public const EARLY = 'early';
    public const DAY = 'day';

    /**
     * Email due today for a mark: EARLY, DAY or ''.
     *
     * @param string $deadline   Entry deadline, Y-m-d or ''.
     * @param string $created    Day the mark was created, Y-m-d.
     * @param int    $days       Days of notice.
     * @param string $today      Y-m-d.
     * @param bool   $early_sent The early notice was already sent.
     * @param bool   $day_sent   The notice of the last day was already sent.
     */
    public static function due( string $deadline, string $created, int $days, string $today, bool $early_sent, bool $day_sent ): string {
        if ( '' === $deadline || $today > $deadline ) {
            return '';
        }
        if ( $today === $deadline ) {
            return $day_sent ? '' : self::DAY;
        }

        $from = Dates::add_days( $deadline, -$days );

        // A mark created after the early notice date only gets the one of the last day.
        return $today >= $from && $created <= $from && false === $early_sent ? self::EARLY : '';
    }

    /**
     * True while the notice shows in the member's calendar, whatever emails were sent.
     */
    public static function is_open( string $deadline, int $days, string $today ): bool {
        return '' !== $deadline && $today <= $deadline && $today >= Dates::add_days( $deadline, -$days );
    }
}

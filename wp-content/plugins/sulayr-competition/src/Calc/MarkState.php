<?php
namespace SulayrCompetition\Calc;

/**
 * State of a mark (spec section 4). Pure PHP: no WordPress.
 */
class MarkState {

    public const CANCELLED = 'cancelled';
    public const DONE = 'done';
    public const NOT_DONE = 'not_done';
    public const PENDING = 'pending';
    public const UNCONFIRMED = 'unconfirmed';
    /** States that only come from the ranking. The values match the ranking result statuses. */
    public const DNF = 'dnf';
    public const DSQ = 'dsq';
    public const DNS = 'dns';
    public const NC = 'nc';

    public const TONE_NEUTRAL = 'neutral';
    public const TONE_OK = 'ok';
    public const TONE_BAD = 'bad';
    public const TONE_CANCELLED = 'cancelled';

    /** Values of the outcome column, set by hand. */
    public const OUTCOME_DONE = 'hecha';
    public const OUTCOME_NOT_DONE = 'no_hecha';

    /** Values of the ranking tables of the club plugin. */
    private const RANKING_PUBLISHED = 'publicada';
    private const RANKING_FINISHED = 'finalizado';

    /** Last day to confirm the competitions of a season, in the next year (K18). */
    private const CONFIRM_UNTIL = '01-30';

    /**
     * First rule that matches wins.
     *
     * @param string $date           Competition date, Y-m-d.
     * @param bool   $cancelled      Competition cancelled.
     * @param string $outcome        OUTCOME_* or ''.
     * @param string $ranking_status Status of the linked ranking competition, or '' if none.
     * @param string $result_status  Status of the member's ranking result, or '' if none.
     * @param string $today          Y-m-d.
     */
    public static function resolve( string $date, bool $cancelled, string $outcome, string $ranking_status, string $result_status, string $today ): string {
        if ( $cancelled ) {
            return self::CANCELLED;
        }
        if ( self::has_result( $ranking_status, $result_status ) ) {
            return self::RANKING_FINISHED === $result_status ? self::DONE : $result_status;
        }
        if ( self::OUTCOME_DONE === $outcome ) {
            return self::DONE;
        }
        if ( self::OUTCOME_NOT_DONE === $outcome ) {
            return self::NOT_DONE;
        }

        return $date >= $today ? self::PENDING : self::UNCONFIRMED;
    }

    /**
     * True if the ranking decides the state (K19): published and with a result.
     */
    public static function has_result( string $ranking_status, string $result_status ): bool {
        return self::RANKING_PUBLISHED === $ranking_status
            && in_array( $result_status, [ self::RANKING_FINISHED, self::DNF, self::DSQ, self::DNS, self::NC ], true );
    }

    public static function tone( string $state ): string {
        switch ( $state ) {
            case self::DONE:
                return self::TONE_OK;
            case self::PENDING:
                return self::TONE_NEUTRAL;
            case self::CANCELLED:
                return self::TONE_CANCELLED;
            default:
                return self::TONE_BAD;
        }
    }

    /**
     * Last day to say «La hice» or «No la hice» for a competition date.
     */
    public static function confirm_deadline( string $date ): string {
        return ( Dates::season( $date ) + 1 ) . '-' . self::CONFIRM_UNTIL;
    }

    /**
     * True if the outcome can be set by hand today (K18, K22).
     */
    public static function can_confirm( string $date, bool $cancelled, string $today ): bool {
        return false === $cancelled && $date <= $today && $today <= self::confirm_deadline( $date );
    }
}

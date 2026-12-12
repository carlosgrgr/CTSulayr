<?php
namespace SulayrCompetition;

use SulayrCompetition\Calc\DeadlineNotices;
use SulayrCompetition\Calc\MarkState;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * What the strip shows and the badge counts (K25, K36). They do not depend on the email preference (K35).
 */
class Alerts {

    /**
     * @param int $user_id Athlete.
     * @return array{deadlines: array, unconfirmed: array} Rows of CalendarData.
     */
    public static function for_user( int $user_id ): array {
        $today = Clock::today();
        $days = (int) Settings::get( 'notice_days' );
        $out = [ 'deadlines' => [], 'unconfirmed' => [] ];
        foreach ( CalendarData::rows( Marks::for_user( $user_id ) ) as $row ) {
            $competition = $row['competition'];
            if ( MarkState::UNCONFIRMED === $row['state'] && $row['can_confirm'] ) {
                $out['unconfirmed'][] = $row;
            }
            if ( false === $competition->cancelled && 0 === (int) $row['mark']->registered && DeadlineNotices::is_open( $competition->deadline, $days, $today ) ) {
                $out['deadlines'][] = $row;
            }
        }

        return $out;
    }

    public static function count( int $user_id ): int {
        return array_sum( array_map( 'count', self::for_user( $user_id ) ) );
    }
}

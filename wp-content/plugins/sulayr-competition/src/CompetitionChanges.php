<?php
namespace SulayrCompetition;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * What follows a change in a competition: log, marks and emails (K37 b, K43, spec 3.2).
 */
class CompetitionChanges {

    private const LOGGED = [ 'name', 'date', 'location', 'categories', 'modality', 'distance', 'deadline', 'url', 'cancelled' ];

    /**
     * @param Competition|null $before Null if it is new.
     * @param Competition|null $after  As it is now.
     */
    public static function process( ?Competition $before, ?Competition $after ): void {
        if ( null === $after ) {
            return;
        }
        do_action( 'sulayr_competition_changed', $after->id );
        if ( null === $before || '' === $before->date ) {
            Log::record( Log::COMPETITION, $after->id, $after->id, 0, 'created', '', $after->name . ' · ' . $after->date );
            return;
        }

        foreach ( self::LOGGED as $field ) {
            $old = is_bool( $before->$field ) ? (int) $before->$field : $before->$field;
            $new = is_bool( $after->$field ) ? (int) $after->$field : $after->$field;
            if ( $old !== $new ) {
                Log::record( Log::COMPETITION, $after->id, $after->id, 0, $field, $old, $new );
            }
        }

        RankingLink::forget_deleted( $after );

        if ( $before->deadline !== $after->deadline ) {
            Marks::reset_deadline_notices( $after->id );
        }

        $date_changed = $before->date !== $after->date;
        if ( $date_changed && $after->date > Clock::today() ) {
            Marks::reset_outcomes( $after->id );
        }

        if ( $after->cancelled && false === $before->cancelled ) {
            foreach ( Marks::user_ids( $after->id ) as $user_id ) {
                Mailer::send( 'calendar_cancelled', $user_id, [ 'competicion' => $after->name, 'fecha' => Labels::date( $after->date ) ] );
            }
        } elseif ( $date_changed && false === $after->cancelled ) {
            foreach ( Marks::user_ids( $after->id ) as $user_id ) {
                Mailer::send( 'calendar_changed', $user_id, [
                    'competicion' => $after->name,
                    'fecha_antes' => Labels::date( $before->date ),
                    'fecha_ahora' => Labels::date( $after->date ),
                ] );
            }
        }
    }
}

<?php
namespace SulayrCompetition\Front;

use SulayrCompetition\Calc\MarkState;
use SulayrCompetition\Marks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * What the athlete can do in their calendar (spec section 5). Marks checks the owner and the rules.
 */
class CalendarActions {

    public const FIELD = 'sulayr_calendar_action';
    public const NONCE = 'sulayr_calendar';

    /**
     * @param int   $user_id Athlete, already checked.
     * @param array $input   Form, without slashes.
     * @return array{0: string, 1: string} «success» or «error», and the text.
     */
    public static function run( int $user_id, array $input ): array {
        $text = function ( string $key ) use ( $input ): string {
            return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
        };
        $mark_id = absint( $text( 'mark_id' ) );

        switch ( $text( self::FIELD ) ) {
            case 'add':
                return self::result( Marks::add_own( $user_id, absint( $text( 'competition_id' ) ), $text( 'priority' ) ), __( 'Añadida a tu calendario.', 'sulayr-competition' ) );
            case 'remove':
                return self::result( Marks::remove_own( $user_id, $mark_id ), __( 'Quitada de tu calendario.', 'sulayr-competition' ) );
            case 'priority':
                return self::result( Marks::set_own_priority( $user_id, $mark_id, $text( 'priority' ) ), __( 'Prioridad guardada.', 'sulayr-competition' ) );
            case 'outcome':
                $outcome = $text( 'outcome' );
                return self::result( Marks::set_own_outcome( $user_id, $mark_id, $outcome ), MarkState::OUTCOME_DONE === $outcome ? __( 'Apuntada como hecha.', 'sulayr-competition' ) : __( 'Apuntada como no hecha.', 'sulayr-competition' ) );
            default:
                return [ 'error', __( 'Acción no válida.', 'sulayr-competition' ) ];
        }
    }

    private static function result( string $error, string $success ): array {
        return '' === $error ? [ 'success', $success ] : [ 'error', $error ];
    }
}

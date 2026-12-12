<?php
namespace SulayrCompetition\Front;

use SulayrCompetition\Calc\MarkState;
use SulayrCompetition\IcsFeed;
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
            case 'registered':
                $registered = '1' === $text( 'registered' );
                return self::result( Marks::set_own_registered( $user_id, $mark_id, $registered ), $registered ? __( 'Apuntado como inscrito: no te avisaremos más del cierre.', 'sulayr-competition' ) : __( 'Ya no sales como inscrito.', 'sulayr-competition' ) );
            case 'emails':
                update_user_meta( $user_id, Marks::META_EMAILS, '1' === $text( 'emails' ) ? '1' : '0' );
                return self::result( '', '1' === $text( 'emails' ) ? __( 'Recibirás los emails de cierre de inscripción.', 'sulayr-competition' ) : __( 'Ya no recibirás emails de cierre de inscripción. Los avisos seguirán saliendo aquí.', 'sulayr-competition' ) );
            case 'ics':
                IcsFeed::regenerate( $user_id );
                return self::result( '', __( 'Enlace nuevo creado. El anterior ya no funciona: cámbialo donde lo tuvieras suscrito.', 'sulayr-competition' ) );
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

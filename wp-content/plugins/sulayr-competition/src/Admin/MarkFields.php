<?php
namespace SulayrCompetition\Admin;

use SulayrCompetition\Assignments;
use SulayrCompetition\Calc\MarkState;
use SulayrCompetition\CalendarData;
use SulayrCompetition\Competitions;
use SulayrCompetition\Labels;
use SulayrCompetition\Marks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Fields of a mark, shared by «Asignar deportistas», the marks of a competition and the season of an athlete.
 */
class MarkFields {

    /**
     * Type, priority and note of a mark of the club.
     */
    public static function club( string $name, string $type, string $priority, string $note ): string {
        return self::select( $name . '[type]', Labels::club_types(), $type, __( 'Tipo', 'sulayr-competition' ) )
            . ' ' . self::select( $name . '[priority]', [ '' => '—', 'A' => 'A', 'B' => 'B', 'C' => 'C' ], $priority, __( 'Prioridad', 'sulayr-competition' ) )
            . sprintf( ' <input type="text" class="sulayr-calendar-note" name="%s[note]" value="%s" maxlength="255" aria-label="%s" placeholder="%s">', esc_attr( $name ), esc_attr( $note ), esc_attr__( 'Nota', 'sulayr-competition' ), esc_attr__( 'Nota (la ve el deportista)', 'sulayr-competition' ) );
    }

    public static function remove( string $name ): string {
        return sprintf( '<label class="sulayr-calendar-check"><input type="checkbox" name="%s[remove]" value="1"> %s</label>', esc_attr( $name ), esc_html__( 'Quitar', 'sulayr-competition' ) );
    }

    /**
     * State, and «Hecha» or «No la hice» if it can be set by hand (K21).
     */
    public static function outcome( string $name, array $row ): string {
        $html = self::state( $row );
        if ( $row['can_confirm'] && false === $row['has_result'] ) {
            $html .= ' ' . self::select( $name . '[outcome]', [
                '' => __( 'Sin marcar', 'sulayr-competition' ),
                MarkState::OUTCOME_DONE => __( 'Hecha', 'sulayr-competition' ),
                MarkState::OUTCOME_NOT_DONE => __( 'No la hice', 'sulayr-competition' ),
            ], (string) $row['mark']->outcome, __( 'Hecha o no hecha', 'sulayr-competition' ) );
        }

        return $html;
    }

    public static function state( array $row ): string {
        // DNF, DSQ, DNS and NC are already the state.
        $by = MarkState::DONE === $row['state'] && $row['has_result'] ? Labels::result( $row ) : Labels::confirmed_by( $row );

        return sprintf( '<span class="sulayr-calendar-state is-%s">%s</span>%s', esc_attr( $row['tone'] ), esc_html( Labels::state( $row ) ), '' !== $by ? ' <span class="description">' . esc_html( $by ) . '</span>' : '' );
    }

    public static function select( string $name, array $options, string $selected, string $label ): string {
        $html = sprintf( '<select name="%s" aria-label="%s">', esc_attr( $name ), esc_attr( $label ) );
        foreach ( $options as $value => $text ) {
            $html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( $selected, (string) $value, false ), esc_html( $text ) );
        }

        return $html . '</select>';
    }

    /**
     * Saves the rows of a form. Marks that are not in $allowed are ignored.
     *
     * @param array       $input       Mark id => type, priority, note, remove and outcome, without slashes.
     * @param object[]    $allowed     Marks that the screen shows.
     * @param Assignments $assignments Where the changes of the club go.
     * @return string[] Errors.
     */
    public static function save_rows( array $input, array $allowed, Assignments $assignments ): array {
        $errors = [];
        foreach ( CalendarData::rows( $allowed ) as $row ) {
            $fields = $input[ (int) $row['mark']->id ] ?? null;
            if ( false === is_array( $fields ) ) {
                continue;
            }
            if ( isset( $fields['outcome'] ) && (string) $row['mark']->outcome !== $fields['outcome'] ) {
                $error = Marks::set_outcome( $row['mark'], self::text( $fields, 'outcome' ) );
                if ( '' !== $error ) {
                    $errors[] = $row['competition']->name . ': ' . $error;
                }
            }
            if ( Marks::ORIGIN_CLUB !== $row['mark']->origin ) {
                continue;
            }
            if ( '1' === self::text( $fields, 'remove' ) ) {
                $assignments->unassign( $row['mark'], $row['competition'] );
            } elseif ( isset( $fields['type'] ) ) {
                $assignments->assign( (int) $row['mark']->user_id, $row['competition'], self::text( $fields, 'type' ), self::text( $fields, 'priority' ), self::text( $fields, 'note' ) );
            }
        }

        return $errors;
    }

    public static function text( array $fields, string $key ): string {
        return isset( $fields[ $key ] ) && is_scalar( $fields[ $key ] ) ? sanitize_text_field( (string) $fields[ $key ] ) : '';
    }

    /**
     * Competition requested in the URL, or an error page.
     */
    public static function requested_competition(): \SulayrCompetition\Competition {
        $competition = Competitions::get( absint( $_REQUEST['competicion'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The forms check their nonce.
        if ( null === $competition || false === $competition->is_published() ) {
            wp_die( esc_html__( 'Esa competición no existe o no está publicada.', 'sulayr-competition' ), '', [ 'response' => 404, 'back_link' => true ] );
        }

        return $competition;
    }

    /**
     * Result of a save, for the notice.
     */
    public static function redirect( string $url, int $changed, array $errors ): void {
        if ( ! empty( $errors ) ) {
            Menu::redirect( $url, 'warning', ...array_merge( [ __( 'Guardado, salvo esto:', 'sulayr-competition' ) ], $errors ) );
        }
        Menu::redirect( $url, 'success', 0 === $changed ? __( 'Guardado.', 'sulayr-competition' ) : sprintf(
            /* translators: %d: number of marks. */
            _n( 'Guardado: %d marca del club añadida, cambiada o quitada.', 'Guardado: %d marcas del club añadidas, cambiadas o quitadas.', $changed, 'sulayr-competition' ),
            $changed
        ) );
    }
}

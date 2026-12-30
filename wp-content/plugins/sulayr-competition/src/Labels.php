<?php
namespace SulayrCompetition;

use ClubTriatlonSulayr\Modules\Ranking\Calc\Keys;
use ClubTriatlonSulayr\Modules\Ranking\Labels as RankingLabels;
use SulayrCompetition\Calc\MarkState;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Visible names of the keys stored in the database.
 */
class Labels {

    public static function date( string $date ): string {
        return '' !== $date ? date_i18n( 'd/m/Y', strtotime( $date ) ) : '—';
    }

    /**
     * «11 de abril»
     */
    public static function long_date( string $date ): string {
        return date_i18n( 'j \d\e F', strtotime( $date ) );
    }

    public static function origins(): array {
        return [
            Marks::ORIGIN_ATHLETE => __( 'Del deportista', 'sulayr-competition' ),
            Marks::ORIGIN_CLUB => __( 'Del club', 'sulayr-competition' ),
        ];
    }

    public static function club_types(): array {
        return [
            Marks::TYPE_GOAL => __( 'Objetivo', 'sulayr-competition' ),
            Marks::TYPE_AGREED => __( 'Pactada', 'sulayr-competition' ),
        ];
    }

    /**
     * Badge of a mark, as the athlete sees it.
     */
    public static function badge( object $mark ): string {
        if ( Marks::ORIGIN_CLUB !== $mark->origin ) {
            return __( 'Mía', 'sulayr-competition' );
        }

        /* translators: %s: Objetivo or Pactada. */
        return sprintf( __( 'Club · %s', 'sulayr-competition' ), self::club_types()[ $mark->club_type ] ?? $mark->club_type );
    }

    /**
     * State of a row of CalendarData::rows().
     */
    public static function state( array $row ): string {
        $mark = $row['mark'];
        switch ( $row['state'] ) {
            case MarkState::CANCELLED:
                return __( 'Cancelada', 'sulayr-competition' );
            case MarkState::PENDING:
                return __( 'Pendiente', 'sulayr-competition' );
            case MarkState::UNCONFIRMED:
                return __( 'Sin confirmar', 'sulayr-competition' );
            case MarkState::NOT_DONE:
                return __( 'No presentado', 'sulayr-competition' );
            case MarkState::DONE:
                return __( 'Hecha', 'sulayr-competition' );
            default:
                return strtoupper( $row['state'] );
        }
    }

    /**
     * Icon of a state: the colours belong to the categories (K51).
     */
    public static function state_icon( string $state ): string {
        switch ( $state ) {
            case MarkState::DONE:
                return '✓';
            case MarkState::PENDING:
                return '○';
            case MarkState::UNCONFIRMED:
                return '?';
            case MarkState::CANCELLED:
                return '–';
            default:
                return '✕';
        }
    }

    /**
     * State of a row with its icon. Escaped HTML.
     */
    public static function state_badge( array $row, string $class ): string {
        return sprintf( '<span class="%s is-%s"><span aria-hidden="true">%s</span> %s</span>', esc_attr( $class ), esc_attr( $row['tone'] ), esc_html( self::state_icon( $row['state'] ) ), esc_html( self::state( $row ) ) );
    }

    /**
     * Who confirmed it, when it does not come from the ranking.
     */
    public static function confirmed_by( array $row ): string {
        $mark = $row['mark'];
        if ( $row['has_result'] || '' === (string) $mark->outcome || false === in_array( $row['state'], [ MarkState::DONE, MarkState::NOT_DONE ], true ) ) {
            return '';
        }

        return (int) $mark->outcome_by === (int) $mark->user_id ? __( 'Confirmada por el deportista', 'sulayr-competition' ) : __( 'Confirmada por el club', 'sulayr-competition' );
    }

    /**
     * Result of the ranking: «12.º · 3.º en su grupo de edad · 845,00 puntos» or «DNF». '' without a result.
     */
    public static function result( array $row ): string {
        if ( false === $row['has_result'] ) {
            return '';
        }
        $result = $row['result'];
        if ( Keys::STATUS_FINISHED !== $result->status ) {
            return RankingLabels::status_short( $result->status );
        }

        return implode( ' · ', array_filter( [
            null !== $result->position_sex ? $result->position_sex . '.º' : '',
            /* translators: %d: position. */
            null !== $result->position_age_group ? sprintf( __( '%d.º en su grupo de edad', 'sulayr-competition' ), $result->position_age_group ) : '',
            /* translators: %s: points. */
            sprintf( __( '%s puntos', 'sulayr-competition' ), RankingLabels::points( $result->points_absolute ) ),
        ] ) );
    }

    /**
     * The same for a calendar title: «12.º · 845,00 pts». '' without a result.
     */
    public static function short_result( array $row ): string {
        if ( false === $row['has_result'] || Keys::STATUS_FINISHED !== $row['result']->status ) {
            return self::result( $row );
        }

        return implode( ' · ', array_filter( [
            null !== $row['result']->position_sex ? $row['result']->position_sex . '.º' : '',
            /* translators: %s: points. */
            sprintf( __( '%s pts', 'sulayr-competition' ), RankingLabels::points( $row['result']->points_absolute ) ),
        ] ) );
    }

    /**
     * «Triatlón · Sprint»
     */
    public static function type( Competition $competition ): string {
        return implode( ' · ', array_filter( [
            RankingLabels::modalities()[ $competition->modality ] ?? '',
            RankingLabels::distances()[ $competition->distance ] ?? '',
        ] ) );
    }

    public static function modalities(): array {
        return RankingLabels::modalities();
    }

    public static function distances(): array {
        return RankingLabels::distances();
    }

    /**
     * Fields of the log and of the import.
     */
    public static function fields(): array {
        return [
            'created' => __( 'Alta', 'sulayr-competition' ),
            'removed' => __( 'Borrado', 'sulayr-competition' ),
            'name' => __( 'Nombre', 'sulayr-competition' ),
            'date' => __( 'Fecha', 'sulayr-competition' ),
            'location' => __( 'Lugar', 'sulayr-competition' ),
            'categories' => __( 'Categorías', 'sulayr-competition' ),
            'modality' => __( 'Modalidad', 'sulayr-competition' ),
            'distance' => __( 'Distancia', 'sulayr-competition' ),
            'deadline' => __( 'Cierre de inscripción', 'sulayr-competition' ),
            'url' => __( 'Enlace FATRI', 'sulayr-competition' ),
            'cancelled' => __( 'Cancelada', 'sulayr-competition' ),
            'ranking_id' => __( 'Enlace con el ranking', 'sulayr-competition' ),
            'origin' => __( 'Origen', 'sulayr-competition' ),
            'club_type' => __( 'Tipo', 'sulayr-competition' ),
            'priority' => __( 'Prioridad', 'sulayr-competition' ),
            'note' => __( 'Nota', 'sulayr-competition' ),
            'registered' => __( 'Inscrito', 'sulayr-competition' ),
            'outcome' => __( 'Hecha o no hecha', 'sulayr-competition' ),
            'result_email' => __( 'Email de resultado', 'sulayr-competition' ),
            CoachLink::LOG_FIELD => __( 'Enlace para el entrenador', 'sulayr-competition' ),
        ];
    }

    /**
     * Official help pages to subscribe to the calendar of an athlete.
     *
     * @return array<int, array{name: string, url: string, hint: string}>
     */
    public static function calendar_guides(): array {
        return [
            [
                'name' => 'Google Calendar',
                'url' => 'https://support.google.com/calendar/answer/37100?hl=es&co=GENIE.Platform%3DDesktop',
                'hint' => __( 'hazlo desde un ordenador, en «Otros calendarios → Desde URL». Después sale también en el móvil.', 'sulayr-competition' ),
            ],
            [
                'name' => __( 'iPhone', 'sulayr-competition' ),
                'url' => 'https://support.apple.com/es-es/guide/iphone/iph3d1110d4/ios',
                'hint' => __( 'en la app Calendario, «Añadir calendario de suscripción».', 'sulayr-competition' ),
            ],
            [
                'name' => 'Outlook',
                'url' => 'https://support.microsoft.com/es-es/outlook/import-or-subscribe-to-a-calendar-in-outlook-com-or-outlook-on-the-web',
                'hint' => __( '«Agregar calendario → Suscribirse desde web». No subas un archivo: no se actualizaría.', 'sulayr-competition' ),
            ],
        ];
    }
}

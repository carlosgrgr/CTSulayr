<?php
namespace SulayrCompetition;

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
        ];
    }
}

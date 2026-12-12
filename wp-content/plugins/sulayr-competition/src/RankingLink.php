<?php
namespace SulayrCompetition;

use SulayrCompetition\Calc\Dates;
use SulayrCompetition\Calc\Text;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Link between a competition of the calendar and one of the ranking (K28, K49, spec 9.1).
 *
 * It is chosen in the form of the ranking, and stored in the one of the calendar.
 */
class RankingLink {

    private const FIELD = 'calendar_id';

    /** Similarity of the names, 0 to 100, from which a competition is proposed. */
    private const SIMILAR = 70.0;

    public function __construct() {
        add_action( 'sulayr_ranking_competition_form', [ $this, 'render' ] );
        add_action( 'sulayr_ranking_competition_saved', [ $this, 'save' ], 10, 2 );
    }

    /**
     * Competition of the calendar linked to one of the ranking.
     */
    public static function linked_to( int $ranking_id ): ?Competition {
        if ( $ranking_id <= 0 ) {
            return null;
        }
        $found = Competitions::query( [ 'post_status' => 'any', 'meta_query' => [ [ 'key' => Competitions::META_RANKING_ID, 'value' => $ranking_id ] ] ] );

        return array_values( $found )[0] ?? null;
    }

    /**
     * @param object $competition Row of the ranking, or the data of the form (without id if it is new).
     */
    public function render( $competition ): void {
        $ranking_id = (int) ( $competition->id ?? 0 );
        $date = (string) ( $competition->race_date ?? '' );
        $current = self::linked_to( $ranking_id );
        $options = self::options( $date, $ranking_id );
        if ( null !== $current ) {
            $options = [ $current->id => $current ] + $options;
        }

        $field = self::FIELD;
        $proposed = false;
        if ( isset( $competition->$field ) ) {
            // The form comes back with an error: keep what was chosen.
            $selected = (int) $competition->$field;
        } elseif ( null !== $current ) {
            $selected = $current->id;
        } else {
            $selected = self::propose( $competition, $options );
            $proposed = $selected > 0;
        }

        echo '<div class="sulayr-brand-block"><h2>' . esc_html__( 'Competición del calendario', 'sulayr-competition' ) . '</h2>';
        printf( '<p><select name="competition[%s]" aria-label="%s"><option value="0">%s</option>', esc_attr( $field ), esc_attr__( 'Competición del calendario', 'sulayr-competition' ), esc_html__( '— Sin enlazar —', 'sulayr-competition' ) );
        foreach ( $options as $option ) {
            printf( '<option value="%d"%s>%s</option>', (int) $option->id, selected( $selected, $option->id, false ), esc_html( implode( ' · ', array_filter( [ Labels::date( $option->date ), $option->name, Labels::type( $option ) ] ) ) ) );
        }
        echo '</select></p><p class="description">';
        if ( $proposed ) {
            echo '<strong>' . esc_html__( 'Propuesta porque coinciden la fecha y el nombre: compruébala antes de guardar.', 'sulayr-competition' ) . '</strong> ';
        }
        echo esc_html__( 'Al publicar, quienes la tienen en su calendario ven ahí su resultado y reciben un email.', 'sulayr-competition' ) . '</p></div>';
    }

    /**
     * @param int   $ranking_id Ranking competition.
     * @param array $data       Data saved, plus the other fields of the form.
     */
    public function save( $ranking_id, $data ): void {
        // Saved by something that does not know the link: nothing changes.
        if ( false === is_array( $data ) || false === array_key_exists( self::FIELD, $data ) ) {
            return;
        }
        $ranking_id = (int) $ranking_id;
        $chosen_id = is_scalar( $data[ self::FIELD ] ) ? absint( $data[ self::FIELD ] ) : 0;
        $current = self::linked_to( $ranking_id );
        if ( $chosen_id === ( null !== $current ? $current->id : 0 ) ) {
            return;
        }

        $options = self::options( (string) ( $data['race_date'] ?? '' ), $ranking_id );
        if ( $chosen_id > 0 && ! isset( $options[ $chosen_id ] ) ) {
            Admin\Menu::notice( 'warning', [ __( 'No se ha enlazado con el calendario: la competición elegida es de otra temporada, está cancelada o ya está enlazada.', 'sulayr-competition' ) ] );
            return;
        }

        if ( null !== $current ) {
            self::set( $current, 0 );
        }
        if ( $chosen_id > 0 ) {
            self::set( $options[ $chosen_id ], $ranking_id );
        }
    }

    /**
     * Forgets the link to a ranking competition that was deleted.
     */
    public static function forget_deleted( Competition $competition ): void {
        if ( $competition->ranking_id > 0 && false === Ranking::exists( $competition->ranking_id ) ) {
            self::set( $competition, 0 );
        }
    }

    private static function set( Competition $competition, int $ranking_id ): void {
        if ( $ranking_id > 0 ) {
            update_post_meta( $competition->id, Competitions::META_RANKING_ID, $ranking_id );
        } else {
            delete_post_meta( $competition->id, Competitions::META_RANKING_ID );
        }
        Log::record( Log::COMPETITION, $competition->id, $competition->id, 0, 'ranking_id', $competition->ranking_id ?: '', $ranking_id ?: '' );
    }

    /**
     * Competitions of the season that can be linked. Without a date yet, the ones of this season and the last one.
     *
     * @return array<int, Competition>
     */
    private static function options( string $date, int $ranking_id ): array {
        $all = Dates::is_valid( $date )
            ? Competitions::for_season( (int) substr( $date, 0, 4 ) )
            : Competitions::for_season( Clock::season() ) + Competitions::for_season( Clock::season() - 1 );
        $existing = Ranking::statuses( array_map( function ( Competition $c ) {
            return $c->ranking_id;
        }, $all ) );

        return array_filter( $all, function ( Competition $c ) use ( $existing, $ranking_id ) {
            return false === $c->cancelled && ( $ranking_id === $c->ranking_id || ! isset( $existing[ $c->ranking_id ] ) );
        } );
    }

    /**
     * The only one with the same date, a similar name and the same modality and distance, if it has them. With several, none.
     *
     * @param object        $ranking Data of the form of the ranking.
     * @param Competition[] $options
     */
    private static function propose( $ranking, array $options ): int {
        $found = array_filter( $options, function ( Competition $c ) use ( $ranking ) {
            return $c->date === (string) ( $ranking->race_date ?? '' )
                && in_array( $c->modality, [ '', (string) ( $ranking->modality ?? '' ) ], true )
                && in_array( $c->distance, [ '', (string) ( $ranking->distance ?? '' ) ], true )
                && Text::similarity( $c->name, (string) ( $ranking->name ?? '' ) ) >= self::SIMILAR;
        } );

        return 1 === count( $found ) ? (int) array_keys( $found )[0] : 0;
    }
}

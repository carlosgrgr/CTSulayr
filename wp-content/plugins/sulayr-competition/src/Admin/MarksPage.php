<?php
namespace SulayrCompetition\Admin;

use SulayrCompetition\Assignments;
use SulayrCompetition\CalendarData;
use SulayrCompetition\Labels;
use SulayrCompetition\Marks;
use SulayrCompetition\Roles;
use SulayrCompetition\Roster;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Who has a competition, and how it went (K42).
 */
class MarksPage {

    public const SLUG = 'sulayr-calendar-marcas';
    private const ACTION_SAVE = 'sulayr_calendar_save_outcomes';

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register' ], 30 );
        add_action( 'admin_post_' . self::ACTION_SAVE, [ $this, 'handle_save' ] );
    }

    public static function url( int $competition_id ): string {
        return Menu::url( self::SLUG, [ 'competicion' => $competition_id ] );
    }

    public function register(): void {
        Menu::add_hidden( __( 'Ficha de la competición', 'sulayr-competition' ), self::SLUG, [ $this, 'render' ] );
    }

    public function handle_save(): void {
        check_admin_referer( self::ACTION_SAVE );
        Menu::require_cap();
        $competition = MarkFields::requested_competition();

        $errors = MarkFields::save_rows( (array) ( wp_unslash( $_POST )['mark'] ?? [] ), Marks::for_competitions( [ $competition->id ] ), new Assignments() );
        MarkFields::redirect( self::url( $competition->id ), 0, $errors );
    }

    public function render(): void {
        Menu::require_cap( Roles::MANAGE );
        $competition = MarkFields::requested_competition();
        $rows = CalendarData::rows( Marks::for_competitions( [ $competition->id ] ) );
        usort( $rows, function ( $a, $b ) {
            return strcasecmp( remove_accents( Roster::name( (int) $a['mark']->user_id ) ), remove_accents( Roster::name( (int) $b['mark']->user_id ) ) );
        } );

        Menu::open( $competition->name, __( 'Ficha de la competición', 'sulayr-competition' ) );
        echo '<p>' . esc_html( implode( ' · ', array_filter( [
            Labels::date( $competition->date ),
            $competition->location,
            Labels::type( $competition ),
            implode( ', ', $competition->categories ),
            '' !== $competition->deadline ? sprintf( __( 'la inscripción cierra el %s', 'sulayr-competition' ), Labels::date( $competition->deadline ) ) : '',
            $competition->cancelled ? __( 'CANCELADA', 'sulayr-competition' ) : '',
        ] ) ) ) . '</p>';
        Menu::competition_links( $competition, self::SLUG );

        if ( empty( $rows ) ) {
            echo '<p>' . esc_html__( 'Nadie la tiene marcada.', 'sulayr-competition' ) . '</p></div>';
            return;
        }

        Menu::form( self::ACTION_SAVE, [ 'competicion' => $competition->id ] );
        echo '<div class="sulayr-table-scroll"><table class="widefat striped"><thead><tr>';
        foreach ( [ __( 'Deportista', 'sulayr-competition' ), __( 'Origen', 'sulayr-competition' ), __( 'Tipo', 'sulayr-competition' ), __( 'Prioridad', 'sulayr-competition' ), __( 'Nota', 'sulayr-competition' ), __( 'Inscrito', 'sulayr-competition' ), __( 'Estado', 'sulayr-competition' ) ] as $th ) {
            echo '<th scope="col">' . esc_html( $th ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        $editable = false;
        foreach ( $rows as $row ) {
            $mark = $row['mark'];
            $editable = $editable || ( $row['can_confirm'] && false === $row['has_result'] );
            printf(
                '<tr><td><a href="%s"><strong>%s</strong></a>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_url( ObjectivesPage::url( [ 'deportista' => (int) $mark->user_id, 'temporada' => $competition->season() ] ) ),
                esc_html( Roster::name( (int) $mark->user_id ) ),
                Roster::is_active( (int) $mark->user_id ) ? '' : ' <span class="description">' . esc_html__( '(de baja)', 'sulayr-competition' ) . '</span>',
                esc_html( Labels::origins()[ $mark->origin ] ?? $mark->origin ),
                esc_html( Labels::club_types()[ $mark->club_type ] ?? '—' ),
                esc_html( $mark->priority ?: '—' ),
                esc_html( $mark->note ?: '—' ),
                esc_html( 1 === (int) $mark->registered ? __( 'Sí', 'sulayr-competition' ) : '—' ),
                MarkFields::outcome( 'mark[' . (int) $mark->id . ']', $row ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in MarkFields.
            );
        }
        echo '</tbody></table></div>';
        if ( $editable ) {
            printf( '<p class="submit"><button class="button button-primary sulayr-cta">%s</button></p>', esc_html__( 'Guardar estados', 'sulayr-competition' ) );
        }
        echo '</form></div>';
    }
}

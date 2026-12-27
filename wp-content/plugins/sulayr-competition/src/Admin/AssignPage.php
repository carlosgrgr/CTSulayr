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
 * Asignar deportistas, for one competition (K39).
 */
class AssignPage {

    public const SLUG = 'sulayr-calendar-asignar';
    private const ACTION_SAVE = 'sulayr_calendar_assign';

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register' ], 30 );
        add_action( 'admin_post_' . self::ACTION_SAVE, [ $this, 'handle_save' ] );
    }

    public static function url( int $competition_id, array $args = [] ): string {
        return Menu::url( self::SLUG, [ 'competicion' => $competition_id ] + $args );
    }

    public function register(): void {
        Menu::add_hidden( __( 'Asignar deportistas', 'sulayr-competition' ), self::SLUG, [ $this, 'render' ] );
    }

    public function handle_save(): void {
        check_admin_referer( self::ACTION_SAVE );
        Menu::require_cap();
        $competition = MarkFields::requested_competition();
        $input = wp_unslash( $_POST );

        $assignments = new Assignments();
        $errors = MarkFields::save_rows( (array) ( $input['mark'] ?? [] ), Marks::for_competitions( [ $competition->id ] ), $assignments );
        $common = (array) ( $input['new'] ?? [] );
        foreach ( array_unique( array_map( 'absint', array_filter( (array) ( $input['users'] ?? [] ), 'is_scalar' ) ) ) as $user_id ) {
            $error = $assignments->assign( $user_id, $competition, MarkFields::text( $common, 'type' ), MarkFields::text( $common, 'priority' ), MarkFields::text( $common, 'note' ) );
            if ( '' !== $error ) {
                $errors[] = $error;
            }
        }

        MarkFields::redirect( self::url( $competition->id, [ 'todos' => '1' === ( $input['todos'] ?? '' ) ? '1' : '' ] ), $assignments->finish(), $errors );
    }

    public function render(): void {
        Menu::require_cap( Roles::MANAGE );
        $competition = MarkFields::requested_competition();
        $all = '1' === sanitize_key( wp_unslash( $_GET['todos'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only filter.

        $rows = CalendarData::rows( Marks::for_competitions( [ $competition->id ] ) );
        $own = [];
        $club = [];
        foreach ( $rows as $row ) {
            if ( Marks::ORIGIN_CLUB === $row['mark']->origin ) {
                $club[ (int) $row['mark']->user_id ] = $row;
            } else {
                $own[ (int) $row['mark']->user_id ] = $row;
            }
        }
        $club = Roster::by_name( $club );
        $members = Roster::by_name( array_diff_key( $all ? Roster::members() : Roster::section(), $club ) );

        Menu::open( __( 'Asignar deportistas', 'sulayr-competition' ), $competition->name . ' · ' . Labels::date( $competition->date ) );
        Menu::competition_links( $competition, self::SLUG );
        Menu::form( self::ACTION_SAVE, [ 'competicion' => $competition->id, 'todos' => $all ? '1' : '' ] );

        if ( ! empty( $club ) ) {
            echo '<h2>' . esc_html__( 'Asignados por el club', 'sulayr-competition' ) . '</h2><div class="sulayr-table-scroll"><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Deportista', 'sulayr-competition' ) . '</th><th scope="col">' . esc_html__( 'Tipo, prioridad y nota', 'sulayr-competition' ) . '</th><th scope="col">' . esc_html__( 'Quitar', 'sulayr-competition' ) . '</th></tr></thead><tbody>';
            foreach ( $club as $user_id => $row ) {
                $mark = $row['mark'];
                $name = 'mark[' . (int) $mark->id . ']';
                printf( '<tr><td><strong>%s</strong></td><td>%s</td><td>%s</td></tr>', esc_html( Roster::name( $user_id ) ), MarkFields::club( $name, $mark->club_type, $mark->priority, $mark->note ), MarkFields::remove( $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in MarkFields.
            }
            echo '</tbody></table></div>';
        }

        echo '<h2>' . esc_html__( 'Asignar a más deportistas', 'sulayr-competition' ) . '</h2>';
        if ( $competition->cancelled ) {
            echo '<p>' . esc_html__( 'La competición está cancelada: no se puede asignar a nadie más.', 'sulayr-competition' ) . '</p>';
        } else {
            printf( '<p><a href="%s">%s</a></p>', esc_url( self::url( $competition->id, [ 'todos' => $all ? '' : '1' ] ) ), esc_html( $all ? __( 'Ver solo la sección de competición', 'sulayr-competition' ) : __( 'Ver todos los socios', 'sulayr-competition' ) ) );
            echo '<p class="sulayr-calendar-filters">' . MarkFields::club( 'new', Marks::TYPE_GOAL, '', '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in MarkFields.
            echo '<p class="description">' . esc_html__( 'El tipo, la prioridad y la nota se aplican a todos los que marques. Cada uno recibe un email.', 'sulayr-competition' ) . '</p>';
            Menu::search_box( 'sulayr-calendar-members', __( 'Buscar deportista', 'sulayr-competition' ) );
            echo '<ul id="sulayr-calendar-members" class="sulayr-calendar-members">';
            foreach ( $members as $user_id => $info ) {
                printf( '<li><label><input type="checkbox" name="users[]" value="%d"> %s%s</label></li>', (int) $user_id, esc_html( $info['name'] ), isset( $own[ $user_id ] ) ? ' <span class="description">' . esc_html__( '(ya la tiene en su calendario)', 'sulayr-competition' ) . '</span>' : '' );
            }
            echo '</ul>';
            if ( empty( $members ) ) {
                echo '<p>' . esc_html__( 'No queda nadie por asignar en esta lista.', 'sulayr-competition' ) . '</p>';
            }
        }
        printf( '<p class="submit"><button class="button button-primary sulayr-cta">%s</button></p></form></div>', esc_html__( 'Guardar', 'sulayr-competition' ) );
    }
}

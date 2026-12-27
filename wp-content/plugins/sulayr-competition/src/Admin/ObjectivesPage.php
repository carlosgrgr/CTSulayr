<?php
namespace SulayrCompetition\Admin;

use ClubTriatlonSulayr\Modules\Members\Admin\SortableTable;
use SulayrCompetition\Assignments;
use SulayrCompetition\CalendarData;
use SulayrCompetition\Clock;
use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Competitions;
use SulayrCompetition\Labels;
use SulayrCompetition\Marks;
use SulayrCompetition\Roles;
use SulayrCompetition\Roster;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Objetivos de temporada: a row per member (K40) and the whole season of one of them (K41).
 */
class ObjectivesPage {

    public const SLUG = 'sulayr-calendar-objetivos';
    private const ACTION_SAVE = 'sulayr_calendar_save_athlete';
    private const COLUMNS = [ 'deportista', 'club', 'hechas', 'rojas', 'pendientes', 'inscritas' ];

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register' ], 10 );
        add_action( 'admin_post_' . self::ACTION_SAVE, [ $this, 'handle_save' ] );
        add_filter( 'sulayr_member_page_links', [ $this, 'member_page_link' ], 10, 2 );
    }

    /**
     * Link from the page of a member of the club plugin (K55).
     *
     * @param array $links   Links: label and url.
     * @param int   $user_id Member.
     */
    public function member_page_link( $links, $user_id ): array {
        if ( current_user_can( Roles::MANAGE ) && user_can( (int) $user_id, 'athlete' ) ) {
            $links[] = [
                'label' => __( 'Objetivos de temporada', 'sulayr-competition' ),
                'url' => self::url( [ 'deportista' => (int) $user_id, 'temporada' => Competitions::next_season() ] ),
            ];
        }

        return (array) $links;
    }

    /**
     * @param array $args temporada, deportista and todos.
     */
    public static function url( array $args = [] ): string {
        return Menu::url( self::SLUG, $args );
    }

    public function register(): void {
        add_submenu_page( Menu::PARENT, __( 'Objetivos de temporada', 'sulayr-competition' ), __( 'Objetivos de temporada', 'sulayr-competition' ), Roles::MANAGE, self::SLUG, [ $this, 'render' ] );
    }

    public function handle_save(): void {
        check_admin_referer( self::ACTION_SAVE );
        Menu::require_cap();

        $input = wp_unslash( $_POST );
        $user_id = absint( $input['deportista'] ?? 0 );
        $season = absint( $input['temporada'] ?? 0 );

        $assignments = new Assignments();
        $errors = MarkFields::save_rows( (array) ( $input['mark'] ?? [] ), Marks::for_user( $user_id ), $assignments );
        $common = (array) ( $input['new'] ?? [] );
        foreach ( Competitions::by_ids( array_filter( (array) ( $input['competitions'] ?? [] ), 'is_scalar' ) ) as $competition ) {
            $error = $assignments->assign( $user_id, $competition, MarkFields::text( $common, 'type' ), MarkFields::text( $common, 'priority' ), MarkFields::text( $common, 'note' ) );
            if ( '' !== $error ) {
                $errors[] = $error;
            }
        }

        MarkFields::redirect( self::url( [ 'deportista' => $user_id, 'temporada' => $season ] ), $assignments->finish(), $errors );
    }

    public function render(): void {
        Menu::require_cap( Roles::MANAGE );
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read only filters.
        $season = absint( $_GET['temporada'] ?? 0 );
        $season = $season >= 2000 ? $season : Clock::season();
        $user_id = absint( $_GET['deportista'] ?? 0 );
        $all = '1' === sanitize_key( wp_unslash( $_GET['todos'] ?? '' ) );
        // phpcs:enable

        if ( $user_id > 0 && user_can( $user_id, 'athlete' ) ) {
            $this->render_athlete( $user_id, $season );
        } else {
            $this->render_list( $season, $all );
        }
    }

    private function render_list( int $season, bool $all ): void {
        $by_user = [];
        foreach ( CalendarData::club_only( CalendarData::rows( Marks::for_competitions( array_keys( Competitions::for_season( $season ) ) ) ) ) as $row ) {
            $by_user[ (int) $row['mark']->user_id ][] = $row;
        }

        $rows = [];
        foreach ( $all ? Roster::members() : Roster::section() as $user_id => $info ) {
            $totals = CalendarData::totals( $by_user[ $user_id ] ?? [] );
            $rows[] = [
                'user_id' => $user_id,
                'name' => $info['name'],
                'sort' => [ 'deportista' => $info['sort'], 'club' => $totals['total'], 'hechas' => $totals['ok'], 'rojas' => $totals['bad'], 'pendientes' => $totals['pending'], 'inscritas' => $totals['registered'] ],
            ];
        }
        list( $column, $dir ) = SortableTable::requested( self::COLUMNS, 'deportista' );
        $rows = SortableTable::sort( $rows, $column, $dir, [ 'deportista' ] );

        Menu::open( __( 'Objetivos de temporada', 'sulayr-competition' ) );
        echo '<form method="get" class="sulayr-calendar-filters">';
        printf( '<input type="hidden" name="post_type" value="%s"><input type="hidden" name="page" value="%s">', esc_attr( CompetitionPostType::POST_TYPE ), esc_attr( self::SLUG ) );
        $this->render_season_select( $season );
        printf( '<label><input type="checkbox" name="todos" value="1"%s> %s</label> <button class="button">%s</button></form>', checked( $all, true, false ), esc_html__( 'Ver todos los socios', 'sulayr-competition' ), esc_html__( 'Filtrar', 'sulayr-competition' ) );
        echo '<p class="description">' . esc_html__( 'Cuenta las marcas del club, sin las competiciones canceladas.', 'sulayr-competition' ) . '</p>';
        if ( empty( $rows ) ) {
            echo '<p>' . esc_html__( 'No hay socios en la sección de competición. Marca «Ver todos los socios».', 'sulayr-competition' ) . '</p></div>';
            return;
        }

        Menu::search_box( 'sulayr-calendar-objectives', __( 'Buscar deportista', 'sulayr-competition' ) );
        $labels = [ __( 'Deportista', 'sulayr-competition' ), __( 'Del club', 'sulayr-competition' ), __( 'Hechas', 'sulayr-competition' ), __( 'No hechas o sin confirmar', 'sulayr-competition' ), __( 'Pendientes', 'sulayr-competition' ), __( 'Inscritas', 'sulayr-competition' ) ];
        $base = array_filter( [ 'post_type' => CompetitionPostType::POST_TYPE, 'page' => self::SLUG, 'temporada' => $season, 'todos' => $all ? '1' : '' ] );
        echo '<div class="sulayr-table-scroll"><table class="widefat striped"><thead><tr>';
        foreach ( self::COLUMNS as $i => $key ) {
            // SortableTable links to admin.php, but the pages under a post type live in edit.php.
            echo str_replace( esc_url( admin_url( 'admin.php' ) ), esc_url( admin_url( 'edit.php' ) ), SortableTable::th( $labels[ $i ], $key, $column, $dir, $base ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
        }
        echo '</tr></thead><tbody id="sulayr-calendar-objectives">';
        foreach ( $rows as $row ) {
            printf( '<tr><td><a href="%s"><strong>%s</strong></a></td>', esc_url( self::url( [ 'deportista' => $row['user_id'], 'temporada' => $season ] ) ), esc_html( $row['name'] ) );
            foreach ( array_slice( self::COLUMNS, 1 ) as $key ) {
                echo '<td>' . (int) $row['sort'][ $key ] . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div></div>';
    }

    private function render_athlete( int $user_id, int $season ): void {
        $rows = CalendarData::season( $user_id, $season );
        $totals = CalendarData::totals( CalendarData::club_only( $rows ) );

        Menu::open( Roster::name( $user_id ), __( 'Objetivos de temporada', 'sulayr-competition' ) );
        printf( '<p><a href="%s">← %s</a> · <a href="%s">%s</a></p>', esc_url( self::url( [ 'temporada' => $season ] ) ), esc_html__( 'Todos los deportistas', 'sulayr-competition' ), esc_url( LogPage::url( [ 'deportista' => $user_id ] ) ), esc_html__( 'Registro', 'sulayr-competition' ) );
        echo '<form method="get" class="sulayr-calendar-filters">';
        printf( '<input type="hidden" name="post_type" value="%s"><input type="hidden" name="page" value="%s"><input type="hidden" name="deportista" value="%d">', esc_attr( CompetitionPostType::POST_TYPE ), esc_attr( self::SLUG ), (int) $user_id );
        $this->render_season_select( $season );
        printf( '<button class="button">%s</button></form>', esc_html__( 'Ver', 'sulayr-competition' ) );
        /* translators: 1: total, 2: done, 3: not done or not confirmed, 4: pending. */
        echo '<p>' . esc_html( sprintf( __( 'Marcas del club: %1$d · hechas %2$d · no hechas o sin confirmar %3$d · pendientes %4$d', 'sulayr-competition' ), $totals['total'], $totals['ok'], $totals['bad'], $totals['pending'] ) ) . '</p>';

        Menu::form( self::ACTION_SAVE, [ 'deportista' => $user_id, 'temporada' => $season ] );
        if ( empty( $rows ) ) {
            echo '<p>' . esc_html__( 'No tiene competiciones en esta temporada.', 'sulayr-competition' ) . '</p>';
        } else {
            echo '<div class="sulayr-table-scroll"><table class="widefat striped"><thead><tr>';
            foreach ( [ __( 'Fecha', 'sulayr-competition' ), __( 'Competición', 'sulayr-competition' ), __( 'Origen', 'sulayr-competition' ), __( 'Tipo, prioridad y nota', 'sulayr-competition' ), __( 'Inscrito', 'sulayr-competition' ), __( 'Estado', 'sulayr-competition' ), __( 'Quitar', 'sulayr-competition' ) ] as $th ) {
                echo '<th scope="col">' . esc_html( $th ) . '</th>';
            }
            echo '</tr></thead><tbody>';
            foreach ( $rows as $row ) {
                $mark = $row['mark'];
                $name = 'mark[' . (int) $mark->id . ']';
                $is_club = Marks::ORIGIN_CLUB === $mark->origin;
                printf(
                    '<tr><td>%s</td><td><a href="%s"><strong>%s</strong></a></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                    esc_html( Labels::date( $row['competition']->date ) ),
                    esc_url( MarksPage::url( $row['competition']->id ) ),
                    esc_html( $row['competition']->name ),
                    esc_html( Labels::origins()[ $mark->origin ] ?? $mark->origin ),
                    $is_club ? MarkFields::club( $name, $mark->club_type, $mark->priority, $mark->note ) : esc_html( '' !== $mark->priority ? sprintf( __( 'Prioridad %s', 'sulayr-competition' ), $mark->priority ) : '—' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in MarkFields.
                    esc_html( 1 === (int) $mark->registered ? __( 'Sí', 'sulayr-competition' ) : '—' ),
                    MarkFields::outcome( $name, $row ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in MarkFields.
                    $is_club ? MarkFields::remove( $name ) : '—' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in MarkFields.
                );
            }
            echo '</tbody></table></div>';
        }

        $this->render_add( $user_id, $season, $rows );
        printf( '<p class="submit"><button class="button button-primary sulayr-cta">%s</button></p></form></div>', esc_html__( 'Guardar', 'sulayr-competition' ) );
    }

    /**
     * Competitions that the club can still assign to the athlete.
     */
    private function render_add( int $user_id, int $season, array $rows ): void {
        if ( false === Marks::is_open_season( $season ) || false === Roster::is_active( $user_id ) ) {
            return;
        }
        $origin = [];
        foreach ( $rows as $row ) {
            $origin[ $row['competition']->id ] = $row['mark']->origin;
        }

        echo '<h2>' . esc_html__( 'Añadir marcas del club', 'sulayr-competition' ) . '</h2>';
        echo '<p class="sulayr-calendar-filters">' . MarkFields::club( 'new', Marks::TYPE_GOAL, '', '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in MarkFields.
        echo '<p class="description">' . esc_html__( 'El tipo, la prioridad y la nota se aplican a todas las que marques. El deportista recibe un solo email con todos los cambios.', 'sulayr-competition' ) . '</p>';
        Menu::search_box( 'sulayr-calendar-competitions', __( 'Buscar competición', 'sulayr-competition' ) );
        echo '<ul id="sulayr-calendar-competitions" class="sulayr-calendar-members">';
        foreach ( Competitions::for_season( $season ) as $competition ) {
            if ( $competition->cancelled || Marks::ORIGIN_CLUB === ( $origin[ $competition->id ] ?? '' ) ) {
                continue;
            }
            printf( '<li><label><input type="checkbox" name="competitions[]" value="%d"> %s%s</label></li>', (int) $competition->id, esc_html( Labels::date( $competition->date ) . ' · ' . $competition->name ), isset( $origin[ $competition->id ] ) ? ' <span class="description">' . esc_html__( '(ya la tiene en su calendario)', 'sulayr-competition' ) . '</span>' : '' );
        }
        echo '</ul>';
    }

    private function render_season_select( int $season ): void {
        $years = CompetitionAdmin::seasons( $season );
        echo '<label>' . esc_html__( 'Temporada', 'sulayr-competition' ) . ' ' . MarkFields::select( 'temporada', array_combine( $years, $years ), (string) $season, __( 'Temporada', 'sulayr-competition' ) ) . '</label> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in MarkFields.
    }
}

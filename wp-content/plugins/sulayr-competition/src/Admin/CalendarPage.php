<?php
namespace SulayrCompetition\Admin;

use SulayrCompetition\Calc\MarkState;
use SulayrCompetition\Calc\MonthGrid;
use SulayrCompetition\CalendarData;
use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Clock;
use SulayrCompetition\Competition;
use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Competitions;
use SulayrCompetition\Front\CalendarAccount;
use SulayrCompetition\Front\Template;
use SulayrCompetition\Labels;
use SulayrCompetition\Marks;
use SulayrCompetition\Roles;
use SulayrCompetition\Roster;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Calendario: the competitions of every athlete in a season, by month or as a list (K50). Read only.
 */
class CalendarPage {

    public const SLUG = 'sulayr-calendar-calendario';

    private const VIEW_MONTH = 'mes';
    private const VIEW_LIST = 'lista';

    /** Up to this number of athletes, their names are open in the list. */
    private const OPEN_NAMES = 4;

    /** @var array<string, string> Parameters of the URL, clean. */
    private array $filters = [];
    private int $season = 0;

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register' ], 9 );
        // After the styles of Menu.
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ], 11 );
    }

    public static function url( array $args = [] ): string {
        return Menu::url( self::SLUG, $args );
    }

    public function register(): void {
        // Right after the list of competitions.
        add_submenu_page( Menu::PARENT, __( 'Calendario de los deportistas', 'sulayr-competition' ), __( 'Calendario', 'sulayr-competition' ), Roles::MANAGE, self::SLUG, [ $this, 'render' ], 1 );
    }

    public function enqueue(): void {
        global $plugin_page;

        if ( self::SLUG === $plugin_page ) {
            CalendarAccount::enqueue_style();
        }
    }

    public function render(): void {
        Menu::require_cap( Roles::MANAGE );
        $this->read_filters();

        $members = '1' === $this->filters['seccion'] ? Roster::section() : Roster::members();
        $items = $this->items( $members );

        Menu::open( __( 'Calendario de los deportistas', 'sulayr-competition' ) );
        echo '<div class="sulayr-cal">';
        $this->render_filters();
        $this->render_tabs( $items );
        echo Template::render( 'legend', [ 'legend' => CategoryStyles::legend( array_column( $items, 'competition' ) ) ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template.
        if ( self::VIEW_LIST === $this->filters['vista'] ) {
            $this->render_list( $items );
        } else {
            echo Template::render( 'month', [ 'month' => $this->month( $items ) ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template.
        }
        echo '</div></div>';
    }

    private function read_filters(): void {
        foreach ( [ 'temporada', 'vista', 'mes', 'deportista', 'categoria', 'estado', 'seccion', 'sin_nadie' ] as $name ) {
            $this->filters[ $name ] = MarkFields::text( wp_unslash( $_GET ), $name ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only filters.
        }
        $season = absint( $this->filters['temporada'] );
        $this->season = $season >= 2000 && $season <= 9999 ? $season : Clock::season();
        $this->filters['temporada'] = (string) $this->season;
        $this->filters['vista'] = self::VIEW_LIST === $this->filters['vista'] ? self::VIEW_LIST : self::VIEW_MONTH;
        if ( false === isset( self::states()[ $this->filters['estado'] ] ) ) {
            $this->filters['estado'] = '';
        }
        if ( false === isset( CategoryStyles::all()[ $this->filters['categoria'] ] ) ) {
            $this->filters['categoria'] = '';
        }
        $user_id = absint( $this->filters['deportista'] );
        $this->filters['deportista'] = Roster::is_active( $user_id ) ? (string) $user_id : '';
    }

    /**
     * Competitions with the marks that match the filters, by date.
     *
     * @param array<int, array> $members Athletes that count, by id.
     * @return array<int, array{competition: Competition, rows: array}>
     */
    private function items( array $members ): array {
        $category = $this->filters['categoria'];
        $competitions = array_filter( Competitions::for_season( $this->season ), function ( Competition $c ) use ( $category ) {
            return '' === $category || isset( $c->categories[ $category ] );
        } );

        $athlete = (int) $this->filters['deportista'];
        // An athlete chosen by name shows up even if they are not in the section.
        $members = $athlete > 0 ? [ $athlete => true ] : $members;
        $rows = [];
        foreach ( CalendarData::rows( Marks::for_competitions( array_keys( $competitions ) ) ) as $row ) {
            if ( isset( $members[ (int) $row['mark']->user_id ] ) && ( '' === $this->filters['estado'] || self::state_group( $row['state'] ) === $this->filters['estado'] ) ) {
                $rows[ $row['competition']->id ][] = $row;
            }
        }

        $with_empty = '1' === $this->filters['sin_nadie'] && 0 === $athlete && '' === $this->filters['estado'];
        $items = [];
        foreach ( $competitions as $id => $competition ) {
            if ( isset( $rows[ $id ] ) || $with_empty ) {
                $items[] = [ 'competition' => $competition, 'rows' => self::sort_by_name( $rows[ $id ] ?? [] ) ];
            }
        }

        return $items;
    }

    private static function sort_by_name( array $rows ): array {
        $names = [];
        foreach ( $rows as $row ) {
            $id = (int) $row['mark']->user_id;
            $names[ $id ] = remove_accents( Roster::name( $id ) );
        }
        usort( $rows, function ( $a, $b ) use ( $names ) {
            return strcasecmp( $names[ (int) $a['mark']->user_id ], $names[ (int) $b['mark']->user_id ] );
        } );

        return $rows;
    }

    /**
     * Options of the state filter.
     */
    private static function states(): array {
        return [
            MarkState::PENDING => __( 'Pendiente', 'sulayr-competition' ),
            MarkState::DONE => __( 'Hecha', 'sulayr-competition' ),
            MarkState::UNCONFIRMED => __( 'Sin confirmar', 'sulayr-competition' ),
            MarkState::NOT_DONE => __( 'No presentado, DNF, DSQ, DNS o NC', 'sulayr-competition' ),
            MarkState::CANCELLED => __( 'Cancelada', 'sulayr-competition' ),
        ];
    }

    /**
     * The states that only come from the ranking go with «No presentado».
     */
    private static function state_group( string $state ): string {
        return isset( self::states()[ $state ] ) ? $state : MarkState::NOT_DONE;
    }

    /**
     * URL of this screen with the current filters.
     */
    private function link( array $changes ): string {
        return self::url( $changes + $this->filters );
    }

    private function render_filters(): void {
        $athletes = [ '' => __( 'Todos los deportistas', 'sulayr-competition' ) ];
        foreach ( Roster::by_name( Roster::members() ) as $user_id => $info ) {
            $athletes[ $user_id ] = $info['name'];
        }
        $categories = [ '' => __( 'Todas las categorías', 'sulayr-competition' ) ] + array_map( function ( $category ) {
            return $category['name'];
        }, CategoryStyles::all() );
        $years = CompetitionAdmin::seasons( $this->season );

        echo '<form method="get" class="sulayr-calendar-filters">';
        printf(
            '<input type="hidden" name="post_type" value="%s"><input type="hidden" name="page" value="%s"><input type="hidden" name="vista" value="%s"><input type="hidden" name="mes" value="%s">',
            esc_attr( CompetitionPostType::POST_TYPE ),
            esc_attr( self::SLUG ),
            esc_attr( $this->filters['vista'] ),
            esc_attr( $this->filters['mes'] )
        );
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Template.
        echo Template::select( 'temporada', array_combine( $years, $years ), (string) $this->season, __( 'Temporada', 'sulayr-competition' ) );
        echo Template::select( 'deportista', $athletes, $this->filters['deportista'], __( 'Deportista', 'sulayr-competition' ) );
        echo Template::select( 'categoria', $categories, $this->filters['categoria'], __( 'Categoría', 'sulayr-competition' ) );
        echo Template::select( 'estado', [ '' => __( 'Todos los estados', 'sulayr-competition' ) ] + self::states(), $this->filters['estado'], __( 'Estado', 'sulayr-competition' ) );
        // phpcs:enable
        printf( '<label><input type="checkbox" name="seccion" value="1"%s> %s</label>', checked( $this->filters['seccion'], '1', false ), esc_html__( 'Solo la sección de competición', 'sulayr-competition' ) );
        printf( '<label title="%s"><input type="checkbox" name="sin_nadie" value="1"%s> %s</label>', esc_attr__( 'No se aplica si eliges un deportista o un estado.', 'sulayr-competition' ), checked( $this->filters['sin_nadie'], '1', false ), esc_html__( 'Mostrar también las que no tiene nadie', 'sulayr-competition' ) );
        printf( '<button class="button">%s</button> <a href="%s">%s</a></form>', esc_html__( 'Filtrar', 'sulayr-competition' ), esc_url( self::url( [ 'temporada' => $this->season, 'vista' => $this->filters['vista'] ] ) ), esc_html__( 'Quitar filtros', 'sulayr-competition' ) );
    }

    private function render_tabs( array $items ): void {
        echo '<div class="sulayr-cal-bar"><div class="sulayr-cal-tabs">';
        foreach ( [ self::VIEW_MONTH => __( 'Mes', 'sulayr-competition' ), self::VIEW_LIST => __( 'Lista', 'sulayr-competition' ) ] as $view => $label ) {
            printf( '<a href="%s"%s>%s</a>', esc_url( $this->link( [ 'vista' => $view ] ) ), $view === $this->filters['vista'] ? ' aria-current="page"' : '', esc_html( $label ) );
        }
        $athletes = [];
        foreach ( $items as $item ) {
            foreach ( $item['rows'] as $row ) {
                $athletes[ (int) $row['mark']->user_id ] = true;
            }
        }
        /* translators: 1: season, 2: number of competitions, 3: number of athletes. */
        echo '</div><p class="sulayr-cal-note">' . esc_html( sprintf( __( 'Temporada %1$d · competiciones: %2$d · deportistas: %3$d', 'sulayr-competition' ), $this->season, count( $items ), count( $athletes ) ) ) . '</p></div>';
    }

    private function month( array $items ): array {
        $dates = array_map( function ( $item ) {
            return $item['competition']->date;
        }, $items );
        $month = MonthGrid::pick( $this->filters['mes'], $this->season, Clock::today(), $dates );

        $by_date = [];
        $shown = [];
        foreach ( $items as $item ) {
            $chip = $this->chip( $item );
            $by_date[ $item['competition']->date ][] = $chip;
            if ( 0 === strpos( $item['competition']->date, $month ) ) {
                $shown[] = $chip;
            }
        }

        $seasons = CompetitionAdmin::seasons( $this->season );
        $link = function ( int $step ) use ( $month, $seasons ): string {
            $target = MonthGrid::shift( $month, $step );
            $season = (int) substr( $target, 0, 4 );

            return in_array( $season, $seasons, false ) ? $this->link( [ 'temporada' => (string) $season, 'mes' => $target ] ) : ''; // phpcs:ignore WordPress.PHP.StrictInArray.FoundNonStrictFalse -- Years as int or text.
        };

        return [
            'title' => date_i18n( 'F Y', strtotime( $month . '-01' ) ),
            'weeks' => MonthGrid::weeks( $month, $by_date ),
            'previous' => $link( -1 ),
            'next' => $link( 1 ),
            'today' => Clock::today(),
            'items' => $shown,
        ];
    }

    /**
     * Item of the month: how many athletes go, or the state if only one was chosen.
     */
    private function chip( array $item ): array {
        $count = count( $item['rows'] );
        if ( '' !== $this->filters['deportista'] && 1 === $count ) {
            $lead = Labels::state_icon( $item['rows'][0]['state'] );
            $state = Labels::state( $item['rows'][0] );
        } else {
            $lead = (string) $count;
            $names = array_map( function ( $row ) {
                return Roster::name( (int) $row['mark']->user_id );
            }, $item['rows'] );
            $state = self::count_label( $count ) . ( $count > 0 ? ': ' . implode( ', ', $names ) : '' );
            if ( $item['competition']->cancelled ) {
                $state = __( 'Cancelada', 'sulayr-competition' ) . ' · ' . $state;
            }
        }

        return [ 'competition' => $item['competition'], 'url' => MarksPage::url( $item['competition']->id ), 'lead' => $lead, 'state' => $state ];
    }

    private static function count_label( int $count ): string {
        /* translators: %d: number of athletes. */
        return 0 === $count ? __( 'Nadie', 'sulayr-competition' ) : sprintf( _n( '%d deportista', '%d deportistas', $count, 'sulayr-competition' ), $count );
    }

    private function render_list( array $items ): void {
        if ( empty( $items ) ) {
            echo '<p>' . esc_html__( 'No hay competiciones con esos filtros.', 'sulayr-competition' ) . '</p>';
            return;
        }

        echo '<div class="sulayr-table-scroll"><table class="widefat striped sulayr-calendar-season"><thead><tr>';
        foreach ( [ __( 'Fecha', 'sulayr-competition' ), __( 'Competición', 'sulayr-competition' ), __( 'Categorías', 'sulayr-competition' ), __( 'Deportistas', 'sulayr-competition' ) ] as $th ) {
            echo '<th scope="col">' . esc_html( $th ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ( $items as $item ) {
            $c = $item['competition'];
            printf(
                '<tr style="%s"%s><td>%s</td><td><a href="%s"><strong>%s</strong></a><br><span class="description">%s</span></td><td>%s</td><td>',
                esc_attr( CategoryStyles::css( $c ) ),
                $c->cancelled ? ' class="is-cancelled"' : '',
                esc_html( Labels::date( $c->date ) ),
                esc_url( MarksPage::url( $c->id ) ),
                esc_html( $c->name ),
                esc_html( implode( ' · ', array_filter( [ $c->location, Labels::type( $c ), $c->cancelled ? __( 'Cancelada', 'sulayr-competition' ) : '' ] ) ) ),
                CategoryStyles::tags( $c, 'sulayr-cat' ) ?: '—' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
            );
            $count = count( $item['rows'] );
            if ( 0 === $count ) {
                echo esc_html( self::count_label( 0 ) );
            } else {
                printf( '<details%s><summary>%s</summary><ul>', $count <= self::OPEN_NAMES ? ' open' : '', esc_html( self::count_label( $count ) ) );
                foreach ( $item['rows'] as $row ) {
                    $user_id = (int) $row['mark']->user_id;
                    printf(
                        '<li><a href="%s">%s</a> %s</li>',
                        esc_url( ObjectivesPage::url( [ 'deportista' => $user_id, 'temporada' => $this->season ] ) ),
                        esc_html( Roster::name( $user_id ) ),
                        Labels::state_badge( $row, 'sulayr-calendar-state' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
                    );
                }
                echo '</ul></details>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}

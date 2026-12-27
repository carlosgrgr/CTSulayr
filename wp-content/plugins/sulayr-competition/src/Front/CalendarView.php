<?php
namespace SulayrCompetition\Front;

use ClubTriatlonSulayr\Modules\Ranking\Labels as RankingLabels;
use ClubTriatlonSulayr\Modules\Ranking\RankingRoster;
use ClubTriatlonSulayr\Modules\Ranking\RankingService;
use ClubTriatlonSulayr\Modules\Ranking\RankingSettings;
use SulayrCompetition\Calc\MonthGrid;
use SulayrCompetition\Calc\Text;
use SulayrCompetition\Alerts;
use SulayrCompetition\CalendarData;
use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Clock;
use SulayrCompetition\Competition;
use SulayrCompetition\Competitions;
use SulayrCompetition\DailyTask;
use SulayrCompetition\IcsFeed;
use SulayrCompetition\Labels;
use SulayrCompetition\Marks;
use SulayrCompetition\ResultNotices;
use SulayrCompetition\Roster;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Screens of the Calendario tab (spec section 6): season, add competitions and one competition.
 */
class CalendarView {

    private int $user_id;
    private array $query;
    private array $notice;

    /**
     * @param int   $user_id Athlete, already checked.
     * @param array $query   GET parameters, without slashes.
     * @param array $notice  Type and text of the last action, or empty.
     */
    public function __construct( int $user_id, array $query, array $notice = [] ) {
        $this->user_id = $user_id;
        $this->query = $query;
        $this->notice = $notice;
    }

    public function render(): string {
        $html = '';
        if ( 2 === count( $this->notice ) ) {
            $html .= sprintf( '<div class="sulayr-cal-notice is-%s" role="status">%s</div>', esc_attr( $this->notice[0] ), esc_html( $this->notice[1] ) );
        }

        $competition = Competitions::get( absint( $this->param( 'competicion' ) ) );
        if ( null !== $competition && $competition->is_published() ) {
            $html .= $this->competition( $competition );
        } elseif ( 'anadir' === $this->param( 'seccion' ) ) {
            $html .= $this->add();
        } else {
            $html .= $this->season();
        }

        return '<div class="sulayr-cal">' . $html . '</div>';
    }

    /**
     * Main screen: the competitions of the athlete in a season, as a list and as a month.
     */
    private function season(): string {
        $seasons = $this->seasons();
        $season = $this->requested_season( $seasons );
        $view = in_array( $this->param( 'vista' ), [ 'lista', 'mes' ], true ) ? $this->param( 'vista' ) : '';
        $rows = CalendarData::season( $this->user_id, $season );

        return Template::render( 'season', [
            'summary' => $this->summary( $rows, $season ),
            'ics_url' => IcsFeed::url( $this->user_id ),
            'alerts' => Alerts::for_user( $this->user_id ),
            'emails' => DailyTask::wants_emails( $this->user_id ),
            'season' => $season,
            'seasons' => $seasons,
            'view' => $view,
            'read_only' => $season < Clock::season(),
            'rows' => $rows,
            'going' => array_map( 'count', Marks::going( self::ids( $rows ) ) ),
            'legend' => CategoryStyles::legend( array_column( $rows, 'competition' ) ),
            'month' => $this->month( $rows, $season, $seasons, $view ),
        ] );
    }

    /**
     * Totals, goals of the club and position in the ranking.
     */
    private function summary( array $rows, int $season ): string {
        $position = RankingService::standings( $season )['positions'][ $this->user_id ] ?? [];
        $ranking = null;
        if ( isset( $position['absolute'] ) ) {
            $ranking = [
                'absolute' => (int) $position['absolute']['rank'],
                'points' => RankingLabels::points( $position['absolute']['total'] ),
                'group' => (int) ( $position['group']['rank'] ?? 0 ),
                'group_label' => isset( $position['group'] ) ? RankingSettings::groups( $season )->label( (string) $position['group']['group'] ) : '',
                'url' => ResultNotices::ranking_url( $this->user_id, $season ),
            ];
        }

        return Template::render( 'summary', [
            'totals' => CalendarData::totals( $rows ),
            'club' => CalendarData::totals( CalendarData::club_only( $rows ) ),
            'ranking' => $ranking,
        ] );
    }

    /**
     * Data of templates/month.php.
     */
    private function month( array $rows, int $season, array $seasons, string $view ): array {
        $dates = array_map( function ( $row ) {
            return $row['competition']->date;
        }, $rows );
        $month = MonthGrid::pick( $this->param( 'mes' ), $season, Clock::today(), $dates );

        $by_date = [];
        $shown = [];
        foreach ( $rows as $row ) {
            $item = [
                'competition' => $row['competition'],
                'url' => CalendarAccount::url( [ 'competicion' => $row['competition']->id ] ),
                'lead' => trim( Labels::state_icon( $row['state'] ) . ' ' . $row['mark']->priority ),
                'state' => Labels::state( $row ),
            ];
            $by_date[ $row['competition']->date ][] = $item;
            if ( 0 === strpos( $row['competition']->date, $month ) ) {
                $shown[] = $item;
            }
        }

        $link = function ( int $step ) use ( $month, $seasons, $view ): string {
            $target = MonthGrid::shift( $month, $step );
            $year = substr( $target, 0, 4 );

            return in_array( (int) $year, $seasons, true )
                ? CalendarAccount::url( array_filter( [ 'temporada' => $year, 'mes' => $target, 'vista' => $view ] ) ) . '#sulayr-cal-month'
                : '';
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
     * Competitions of a season that can be added, with filters.
     */
    private function add(): string {
        $open = [ Clock::season(), Clock::season() + 1 ];
        $season = (int) $this->param( 'temporada' );
        $season = in_array( $season, $open, true ) ? $season : $open[0];

        $all = array_filter( Competitions::for_season( $season ), function ( Competition $c ) {
            return false === $c->cancelled;
        } );
        $categories = [];
        foreach ( $all as $c ) {
            $categories += $c->categories;
        }
        asort( $categories );

        $filters = [];
        foreach ( [ 'categoria', 'modalidad', 'distancia', 'mes', 'buscar' ] as $name ) {
            $filters[ $name ] = $this->param( $name );
        }
        $search = Text::normalize( $filters['buscar'] );
        $found = array_filter( $all, function ( Competition $c ) use ( $filters, $search ) {
            return ( '' === $filters['categoria'] || isset( $c->categories[ $filters['categoria'] ] ) )
                && ( '' === $filters['modalidad'] || $filters['modalidad'] === $c->modality )
                && ( '' === $filters['distancia'] || $filters['distancia'] === $c->distance )
                && ( '' === $filters['mes'] || (int) $filters['mes'] === (int) substr( $c->date, 5, 2 ) )
                && ( '' === $search || false !== strpos( Text::normalize( $c->name . ' ' . $c->location ), $search ) );
        } );

        $mine = [];
        foreach ( Marks::for_user( $this->user_id ) as $mark ) {
            $mine[ (int) $mark->competition_id ] = true;
        }
        $past = array_filter( $found, function ( Competition $c ) {
            return $c->date < Clock::today();
        } );

        $months = [];
        for ( $m = 1; $m <= 12; $m++ ) {
            $months[ (string) $m ] = ucfirst( date_i18n( 'F', mktime( 12, 0, 0, $m, 1, $season ) ) );
        }

        return Template::render( 'add', [
            'season' => $season,
            'seasons' => $open,
            'filters' => $filters,
            'categories' => $categories,
            'months' => $months,
            'upcoming' => array_diff_key( $found, $past ),
            'past' => $past,
            'mine' => $mine,
            'going' => array_map( 'count', Marks::going( array_keys( $found ) ) ),
        ] );
    }

    /**
     * One competition: data, who goes and the mark of the athlete.
     */
    private function competition( Competition $competition ): string {
        $mark = Marks::find( $competition->id, $this->user_id );
        $row = null !== $mark ? ( CalendarData::rows( [ $mark ] )[0] ?? null ) : null;

        $people = [];
        foreach ( Marks::going( [ $competition->id ] )[ $competition->id ] as $user_id ) {
            $name = Roster::name( $user_id );
            $people[] = [ 'name' => $name, 'photo' => RankingRoster::photo_url( $user_id ), 'initials' => RankingRoster::initials( $name ), 'sort' => RankingRoster::info( $user_id )['sort'] ];
        }
        usort( $people, function ( $a, $b ) {
            return strcmp( $a['sort'], $b['sort'] );
        } );

        return Template::render( 'competition', [
            'competition' => $competition,
            'row' => $row,
            'people' => $people,
            'can_add' => null === $mark && false === $competition->cancelled && Marks::is_open_season( $competition->season() ),
            'read_only' => $competition->season() < Clock::season(),
        ] );
    }

    /**
     * Current season, the next one and the ones with marks.
     *
     * @return int[]
     */
    private function seasons(): array {
        $seasons = array_unique( array_merge( [ Clock::season(), Clock::season() + 1 ], Marks::seasons( $this->user_id ) ) );
        rsort( $seasons );

        return $seasons;
    }

    private function requested_season( array $seasons ): int {
        $season = (int) $this->param( 'temporada' );

        return in_array( $season, $seasons, true ) ? $season : Clock::season();
    }

    private function param( string $name ): string {
        return isset( $this->query[ $name ] ) && is_scalar( $this->query[ $name ] ) ? sanitize_text_field( (string) $this->query[ $name ] ) : '';
    }

    /**
     * @return int[]
     */
    private static function ids( array $rows ): array {
        return array_map( function ( $row ) {
            return $row['competition']->id;
        }, $rows );
    }
}

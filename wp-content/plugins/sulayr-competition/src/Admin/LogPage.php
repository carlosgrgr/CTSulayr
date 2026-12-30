<?php
namespace SulayrCompetition\Admin;

use SulayrCompetition\Calc\MarkState;
use SulayrCompetition\CoachLink;
use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Competitions;
use SulayrCompetition\Labels;
use SulayrCompetition\Log;
use SulayrCompetition\Roles;
use SulayrCompetition\Roster;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Competiciones → Registro: who changed what (K9).
 */
class LogPage {

    public const SLUG = 'sulayr-calendar-registro';

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register' ], 15 );
    }

    /**
     * @param array $filters competicion, deportista, autor and pagina.
     */
    public static function url( array $filters = [] ): string {
        return Menu::url( self::SLUG, $filters );
    }

    public function register(): void {
        add_submenu_page( Menu::PARENT, __( 'Registro del calendario', 'sulayr-competition' ), __( 'Registro', 'sulayr-competition' ), Roles::MANAGE, self::SLUG, [ $this, 'render' ] );
    }

    public function render(): void {
        Menu::require_cap( Roles::MANAGE );
        $filters = [];
        foreach ( [ 'competicion', 'deportista', 'autor' ] as $name ) {
            $filters[ $name ] = absint( $_GET[ $name ] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only filter.
        }
        $page = max( 1, absint( $_GET['pagina'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only filter.
        $data = Log::query( [ 'competition_id' => $filters['competicion'], 'user_id' => $filters['deportista'], 'author_id' => $filters['autor'] ], $page );

        Menu::open( __( 'Registro', 'sulayr-competition' ) );
        $this->render_filters( $filters );
        if ( empty( $data['rows'] ) ) {
            echo '<p>' . esc_html__( 'No hay entradas.', 'sulayr-competition' ) . '</p></div>';
            return;
        }

        echo '<div class="sulayr-table-scroll"><table class="widefat striped"><thead><tr>';
        foreach ( [ __( 'Fecha', 'sulayr-competition' ), __( 'Autor', 'sulayr-competition' ), __( 'Competición', 'sulayr-competition' ), __( 'Deportista', 'sulayr-competition' ), __( 'Campo', 'sulayr-competition' ), __( 'Antes', 'sulayr-competition' ), __( 'Después', 'sulayr-competition' ), __( 'Nota', 'sulayr-competition' ) ] as $th ) {
            echo '<th scope="col">' . esc_html( $th ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ( $data['rows'] as $row ) {
            printf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html( date_i18n( 'd/m/Y H:i', strtotime( (string) $row->created_at ) ) ),
                esc_html( Roster::name( (int) $row->author_id ) ),
                esc_html( self::competition_name( (int) $row->competition_id ) ),
                esc_html( (int) $row->user_id > 0 ? Roster::name( (int) $row->user_id ) : '—' ),
                esc_html( Labels::fields()[ $row->field ] ?? $row->field ),
                esc_html( self::value( $row->field, $row->old_value ) ),
                esc_html( self::value( $row->field, $row->new_value ) ),
                esc_html( $row->note )
            );
        }
        echo '</tbody></table></div>';

        $pages = (int) ceil( $data['total'] / Log::PER_PAGE );
        if ( $pages > 1 ) {
            echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( (string) paginate_links( [ 'base' => add_query_arg( 'pagina', '%#%', self::url( $filters ) ), 'format' => '', 'current' => $page, 'total' => $pages ] ) ) . '</div></div>';
        }
        echo '</div>';
    }

    private function render_filters( array $filters ): void {
        $competitions = [];
        foreach ( Competitions::query( [ 'post_status' => 'any', 'orderby' => 'title', 'order' => 'ASC' ] ) as $competition ) {
            $competitions[ $competition->id ] = $competition->name . ' · ' . Labels::date( $competition->date );
        }
        $people = function ( string $column ): array {
            $names = [];
            foreach ( Log::people( $column ) as $user_id ) {
                $names[ $user_id ] = Roster::name( $user_id );
            }
            asort( $names );
            return $names;
        };

        echo '<form method="get" class="sulayr-calendar-filters">';
        printf( '<input type="hidden" name="post_type" value="%s"><input type="hidden" name="page" value="%s">', esc_attr( CompetitionPostType::POST_TYPE ), esc_attr( self::SLUG ) );
        foreach ( [
            'competicion' => [ __( 'Competición', 'sulayr-competition' ), $competitions ],
            'deportista' => [ __( 'Deportista', 'sulayr-competition' ), $people( 'user_id' ) ],
            'autor' => [ __( 'Autor', 'sulayr-competition' ), $people( 'author_id' ) ],
        ] as $name => list( $label, $options ) ) {
            echo '<label>' . esc_html( $label ) . ' ' . MarkFields::select( $name, [ '' => __( 'Todos', 'sulayr-competition' ) ] + $options, $filters[ $name ] > 0 ? (string) $filters[ $name ] : '', $label ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in MarkFields.
        }
        printf( '<button class="button">%s</button>', esc_html__( 'Filtrar', 'sulayr-competition' ) );
        if ( array_sum( $filters ) > 0 ) {
            printf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Quitar filtros', 'sulayr-competition' ) );
        }
        echo '</form>';
    }

    private static function competition_name( int $id ): string {
        if ( $id <= 0 ) {
            return '—';
        }
        $competition = Competitions::get( $id );

        /* translators: %d: id. */
        return null !== $competition ? $competition->name : sprintf( __( 'Competición %d (borrada)', 'sulayr-competition' ), $id );
    }

    /**
     * Stored value with its visible name.
     */
    private static function value( string $field, string $value ): string {
        if ( '' === $value ) {
            return '—';
        }
        if ( in_array( $field, [ 'date', 'deadline' ], true ) ) {
            return Labels::date( $value );
        }
        if ( in_array( $field, [ 'cancelled', 'registered' ], true ) ) {
            return '1' === $value ? __( 'Sí', 'sulayr-competition' ) : __( 'No', 'sulayr-competition' );
        }
        $names = [
            'modality' => Labels::modalities(),
            'distance' => Labels::distances(),
            'origin' => Labels::origins(),
            'club_type' => Labels::club_types(),
            CoachLink::LOG_FIELD => [ CoachLink::CREATED => __( 'Creado', 'sulayr-competition' ), CoachLink::REGENERATED => __( 'Regenerado', 'sulayr-competition' ), CoachLink::DISABLED => __( 'Desactivado', 'sulayr-competition' ) ],
            'outcome' => [ MarkState::OUTCOME_DONE => __( 'Hecha', 'sulayr-competition' ), MarkState::OUTCOME_NOT_DONE => __( 'No la hice', 'sulayr-competition' ) ],
        ];
        if ( in_array( $field, [ 'created', 'removed' ], true ) ) {
            // A competition is «name · date»; its name is not translated.
            if ( 1 === preg_match( '/^(.*) · (\d{4}-\d{2}-\d{2})$/u', $value, $m ) ) {
                return $m[1] . ' · ' . Labels::date( $m[2] );
            }

            return strtr( $value, $names['origin'] + $names['club_type'] );
        }

        return $names[ $field ][ $value ] ?? $value;
    }
}

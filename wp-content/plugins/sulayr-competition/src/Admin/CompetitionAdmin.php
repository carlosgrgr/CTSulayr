<?php
namespace SulayrCompetition\Admin;

use SulayrCompetition\Calc\Dates;
use SulayrCompetition\CategoryStyles;
use SulayrCompetition\Clock;
use SulayrCompetition\Competition;
use SulayrCompetition\CompetitionChanges;
use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Competitions;
use SulayrCompetition\Labels;
use SulayrCompetition\Marks;
use SulayrCompetition\Ranking;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * List and form of the competitions (spec section 7).
 *
 * The form saves all or nothing: with an error, a published competition keeps everything it had
 * and a new one stays as a draft.
 */
class CompetitionAdmin {

    private const FIELD = 'sulayr_competition';
    private const NONCE = 'sulayr_competition_save';
    private const NONCE_FIELD = 'sulayr_competition_nonce';
    private const STATE_TRANSIENT = 'sulayr_calendar_form_';
    /** Value of the season filter that shows every season. */
    private const ALL = 'todas';

    /** Competition before the save in course. */
    private ?Competition $before = null;

    /** Clean data and errors of the form in course, or null if it is not a save of the form. */
    private ?array $form = null;

    /** @var array<int, array{club: int, total: int}>|null Marks of the listed competitions. */
    private ?array $counts = null;

    public function __construct() {
        $type = CompetitionPostType::POST_TYPE;

        add_filter( "manage_{$type}_posts_columns", [ $this, 'columns' ] );
        add_action( "manage_{$type}_posts_custom_column", [ $this, 'column' ], 10, 2 );
        add_filter( "manage_edit-{$type}_sortable_columns", [ $this, 'sortable_columns' ] );
        add_filter( "bulk_actions-edit-{$type}", [ $this, 'bulk_actions' ] );
        add_filter( 'post_row_actions', [ $this, 'row_actions' ], 10, 2 );
        add_filter( 'disable_months_dropdown', [ $this, 'disable_months' ], 10, 2 );
        add_action( 'restrict_manage_posts', [ $this, 'filters' ] );
        add_action( 'pre_get_posts', [ $this, 'apply_filters' ] );

        add_action( "add_meta_boxes_{$type}", [ $this, 'meta_boxes' ] );
        add_filter( 'wp_insert_post_data', [ $this, 'check_before_save' ], 10, 2 );
        add_action( 'pre_post_update', [ $this, 'remember' ] );
        add_action( "save_post_{$type}", [ $this, 'save' ] );
        add_filter( 'post_updated_messages', [ $this, 'messages' ] );
        add_filter( 'redirect_post_location', [ $this, 'redirect_location' ], 10, 2 );
    }

    // --- List ---------------------------------------------------------------

    public function columns( array $columns ): array {
        return [
            'cb' => $columns['cb'] ?? '',
            'title' => __( 'Competición', 'sulayr-competition' ),
            'sulayr_date' => __( 'Fecha', 'sulayr-competition' ),
            'sulayr_categories' => __( 'Categorías', 'sulayr-competition' ),
            'sulayr_modality' => __( 'Modalidad', 'sulayr-competition' ),
            'sulayr_distance' => __( 'Distancia', 'sulayr-competition' ),
            'sulayr_deadline' => __( 'Cierre', 'sulayr-competition' ),
            'sulayr_marks' => __( 'Marcas (club / total)', 'sulayr-competition' ),
            'sulayr_ranking' => __( 'Ranking', 'sulayr-competition' ),
            'sulayr_cancelled' => __( 'Cancelada', 'sulayr-competition' ),
        ];
    }

    public function column( $column, $post_id ): void {
        $c = Competitions::get( (int) $post_id );
        if ( null === $c ) {
            return;
        }
        $values = [
            'sulayr_date' => Labels::date( $c->date ),
            'sulayr_modality' => Labels::modalities()[ $c->modality ] ?? '—',
            'sulayr_distance' => Labels::distances()[ $c->distance ] ?? '—',
            'sulayr_deadline' => Labels::date( $c->deadline ),
            'sulayr_ranking' => Ranking::exists( $c->ranking_id ) ? __( 'Enlazada', 'sulayr-competition' ) : '—',
            'sulayr_cancelled' => $c->cancelled ? __( 'Sí', 'sulayr-competition' ) : '—',
        ];
        if ( 'sulayr_marks' === $column ) {
            $count = $this->mark_counts()[ $c->id ] ?? [ 'club' => 0, 'total' => 0 ];
            echo esc_html( $count['club'] . ' / ' . $count['total'] );
            return;
        }
        if ( 'sulayr_categories' === $column ) {
            echo CategoryStyles::tags( $c, 'sulayr-cat' ) ?: '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
            return;
        }
        echo esc_html( $values[ $column ] ?? '' );
    }

    public function sortable_columns( array $columns ): array {
        return [ 'title' => 'title', 'sulayr_date' => [ 'sulayr_date', false ] ];
    }

    /**
     * No bulk edit or bulk trash: a date change sends emails and a marked competition cannot be deleted.
     */
    public function bulk_actions( array $actions ): array {
        unset( $actions['edit'], $actions['trash'] );

        return $actions;
    }

    public function row_actions( array $actions, \WP_Post $post ): array {
        if ( CompetitionPostType::POST_TYPE === $post->post_type ) {
            unset( $actions['inline hide-if-no-js'], $actions['view'] );
            $competition = 'publish' === $post->post_status ? Competitions::get( (int) $post->ID ) : null;
            foreach ( null !== $competition ? Menu::competition_actions( $competition ) : [] as $slug => list( $label, $url ) ) {
                if ( 'editar' !== $slug && LogPage::SLUG !== $slug ) {
                    $actions[ $slug ] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $label ) );
                }
            }
        }

        return $actions;
    }

    public function disable_months( $disable, $post_type ): bool {
        return CompetitionPostType::POST_TYPE === $post_type ? true : (bool) $disable;
    }

    public function filters( $post_type ): void {
        if ( CompetitionPostType::POST_TYPE !== $post_type ) {
            return;
        }
        $season = $this->requested_season();
        $category = absint( $_GET['categoria'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only filter.

        echo '<select name="temporada" aria-label="' . esc_attr__( 'Temporada', 'sulayr-competition' ) . '">';
        printf( '<option value="%s"%s>%s</option>', esc_attr( self::ALL ), selected( $season, 0, false ), esc_html__( 'Todas las temporadas', 'sulayr-competition' ) );
        foreach ( self::seasons( $season ) as $year ) {
            printf( '<option value="%1$d"%2$s>%1$d</option>', (int) $year, selected( $season, $year, false ) );
        }
        echo '</select><select name="categoria" aria-label="' . esc_attr__( 'Categoría', 'sulayr-competition' ) . '"><option value="">' . esc_html__( 'Todas las categorías', 'sulayr-competition' ) . '</option>';
        foreach ( CompetitionPostType::categories() as $id => $name ) {
            printf( '<option value="%d"%s>%s</option>', (int) $id, selected( $category, $id, false ), esc_html( $name ) );
        }
        echo '</select>';
    }

    public function apply_filters( \WP_Query $query ): void {
        global $pagenow;

        if ( false === is_admin() || 'edit.php' !== $pagenow || false === $query->is_main_query() || CompetitionPostType::POST_TYPE !== $query->get( 'post_type' ) ) {
            return;
        }

        $season = $this->requested_season();
        if ( $season > 0 ) {
            $query->set( 'meta_query', [ 'sulayr_date' => [ 'key' => Competitions::META_DATE, 'value' => [ $season . '-01-01', $season . '-12-31' ], 'compare' => 'BETWEEN' ] ] );
        }
        $category = absint( $_GET['categoria'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only filter.
        if ( $category > 0 ) {
            $query->set( 'tax_query', [ [ 'taxonomy' => CompetitionPostType::TAXONOMY, 'terms' => [ $category ] ] ] );
        }

        $orderby = (string) $query->get( 'orderby' );
        if ( $season > 0 && in_array( $orderby, [ '', 'sulayr_date' ], true ) ) {
            $query->set( 'orderby', 'sulayr_date' );
            $query->set( 'order', 'DESC' === strtoupper( (string) $query->get( 'order' ) ) && '' !== $orderby ? 'DESC' : 'ASC' );
        } elseif ( 'sulayr_date' === $orderby ) {
            $query->set( 'meta_key', Competitions::META_DATE );
            $query->set( 'orderby', 'meta_value' );
        }
    }

    /**
     * Season of the filter; 0 = all. The current one by default, except in drafts and trash, which may have no date.
     */
    private function requested_season(): int {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read only filters.
        $value = sanitize_key( wp_unslash( $_GET['temporada'] ?? '' ) );
        $status = sanitize_key( wp_unslash( $_GET['post_status'] ?? '' ) );
        // phpcs:enable
        if ( self::ALL === $value || ( '' === $value && in_array( $status, [ 'draft', 'trash' ], true ) ) ) {
            return 0;
        }

        return absint( $value ) >= 2000 ? absint( $value ) : Clock::season();
    }

    /**
     * Seasons with competitions, the current one and the next one, newest first.
     *
     * @param int $extra Another one to include (0 = none).
     * @return int[]
     */
    public static function seasons( int $extra = 0 ): array {
        global $wpdb;

        $years = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT LEFT( meta_value, 4 ) FROM {$wpdb->postmeta} WHERE meta_key = %s", Competitions::META_DATE ) ) );
        $years = array_unique( array_filter( array_merge( $years, [ Clock::season(), Clock::season() + 1, $extra ] ) ) );
        rsort( $years );

        return $years;
    }

    private function mark_counts(): array {
        if ( null === $this->counts ) {
            global $wp_query;

            $this->counts = [];
            foreach ( Marks::for_competitions( wp_list_pluck( $wp_query->posts, 'ID' ) ) as $mark ) {
                $id = (int) $mark->competition_id;
                $this->counts[ $id ] = $this->counts[ $id ] ?? [ 'club' => 0, 'total' => 0 ];
                $this->counts[ $id ]['total']++;
                $this->counts[ $id ]['club'] += Marks::ORIGIN_CLUB === $mark->origin ? 1 : 0;
            }
        }

        return $this->counts;
    }

    // --- Form -----------------------------------------------------------------

    public function meta_boxes(): void {
        add_meta_box( 'sulayr-competition-data', __( 'Datos de la competición', 'sulayr-competition' ), [ $this, 'render_data' ], null, 'normal', 'high' );
    }

    public function render_data( \WP_Post $post ): void {
        $competition = Competitions::get( (int) $post->ID ) ?? new Competition();
        $state = get_transient( self::STATE_TRANSIENT . get_current_user_id() . '_' . $post->ID );
        delete_transient( self::STATE_TRANSIENT . get_current_user_id() . '_' . $post->ID );
        $values = is_array( $state ) ? $state : array_merge( $competition->to_csv_fields(), [ 'cancelled' => $competition->cancelled ] );
        $chosen = array_map( [ \SulayrCompetition\Calc\Text::class, 'normalize' ], (array) $values['categories'] );

        wp_nonce_field( self::NONCE . '_' . $post->ID, self::NONCE_FIELD );
        $field = function ( string $label, string $html, string $help = '' ) {
            printf( '<tr><th scope="row">%s</th><td>%s%s</td></tr>', esc_html( $label ), $html, '' !== $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped below.
        };
        $input = function ( string $type, string $name, string $label, string $extra = '' ) use ( $values ): string {
            return sprintf( '<input type="%1$s" name="%2$s[%3$s]" value="%4$s" aria-label="%5$s" %6$s>', esc_attr( $type ), esc_attr( self::FIELD ), esc_attr( $name ), esc_attr( (string) $values[ $name ] ), esc_attr( $label ), $extra );
        };
        $select = function ( string $name, array $options, string $label ) use ( $values ): string {
            $html = sprintf( '<select name="%s[%s]" aria-label="%s"><option value="">—</option>', esc_attr( self::FIELD ), esc_attr( $name ), esc_attr( $label ) );
            foreach ( $options as $value => $text ) {
                $html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $values[ $name ], $value, false ), esc_html( $text ) );
            }
            return $html . '</select>';
        };
        $categories = '';
        foreach ( CompetitionPostType::categories() as $name ) {
            $categories .= sprintf( '<label class="sulayr-calendar-check"><input type="checkbox" name="%s[categories][]" value="%s"%s> %s</label>', esc_attr( self::FIELD ), esc_attr( $name ), checked( in_array( \SulayrCompetition\Calc\Text::normalize( $name ), $chosen, true ), true, false ), esc_html( $name ) );
        }

        echo '<div class="sulayr-brand">';
        if ( $competition->is_published() ) {
            Menu::competition_links( $competition, 'editar' );
        }
        echo '<table class="form-table" role="presentation"><tbody>';
        $field( __( 'Fecha', 'sulayr-competition' ), $input( 'date', 'date', __( 'Fecha', 'sulayr-competition' ), 'required' ), __( 'Si cambias la fecha, se avisa por email a quienes la tienen en su calendario.', 'sulayr-competition' ) );
        $field( __( 'Lugar', 'sulayr-competition' ), $input( 'text', 'location', __( 'Lugar', 'sulayr-competition' ), 'class="regular-text" maxlength="190"' ) );
        $field( __( 'Categorías', 'sulayr-competition' ), '' !== $categories ? $categories : esc_html__( 'No hay categorías. Añádelas en Competiciones → Categorías.', 'sulayr-competition' ) );
        $field( __( 'Modalidad', 'sulayr-competition' ), $select( 'modality', Labels::modalities(), __( 'Modalidad', 'sulayr-competition' ) ) );
        $field( __( 'Distancia', 'sulayr-competition' ), $select( 'distance', Labels::distances(), __( 'Distancia', 'sulayr-competition' ) ) );
        $field( __( 'Cierre de inscripción', 'sulayr-competition' ), $input( 'date', 'deadline', __( 'Cierre de inscripción', 'sulayr-competition' ) ), __( 'Opcional. Sin ella no hay avisos de inscripción.', 'sulayr-competition' ) );
        $field( __( 'Enlace FATRI', 'sulayr-competition' ), $input( 'url', 'url', __( 'Enlace FATRI', 'sulayr-competition' ), 'class="large-text"' ) );
        $field( __( 'Cancelar competición', 'sulayr-competition' ), sprintf( '<label><input type="checkbox" name="%s[cancelled]" value="1"%s> %s</label>', esc_attr( self::FIELD ), checked( (bool) $values['cancelled'], true, false ), esc_html__( 'Está cancelada', 'sulayr-competition' ) ), __( 'Sale tachada en los calendarios y deja de contar. Una competición que alguien tiene marcada no se puede borrar: se cancela.', 'sulayr-competition' ) );
        echo '</tbody></table></div>';
    }

    /**
     * Validates the form before WordPress writes the post.
     *
     * @param array $data    Post about to be saved, with slashes.
     * @param array $postarr Original data.
     */
    public function check_before_save( $data, $postarr ): array {
        $id = (int) ( $postarr['ID'] ?? 0 );
        if ( CompetitionPostType::POST_TYPE !== $data['post_type'] || $id <= 0 ) {
            return $data;
        }

        // Only drafts and published: a scheduled or private competition makes no sense here.
        if ( in_array( $data['post_status'], [ 'future', 'private', 'pending' ], true ) ) {
            $data['post_status'] = 'pending' === $data['post_status'] ? 'draft' : 'publish';
        }
        $data['post_password'] = '';

        $this->form = $this->read_form( $id, (string) wp_unslash( $data['post_title'] ) );
        if ( null === $this->form ) {
            return $data;
        }

        $current = get_post( $id );
        $is_published = $current instanceof \WP_Post && 'publish' === $current->post_status;
        if ( ! empty( $this->form['errors'] ) ) {
            $data['post_status'] = $is_published ? 'publish' : 'draft';
            if ( $is_published ) {
                $data['post_title'] = wp_slash( $current->post_title );
            }
        } elseif ( $is_published && 'draft' === $data['post_status'] && Marks::exist_for( $id ) ) {
            $data['post_status'] = 'publish';
        }

        return $data;
    }

    /**
     * @param int $post_id Post about to be updated.
     */
    public function remember( $post_id ): void {
        $this->before = Competitions::get( (int) $post_id );
    }

    /**
     * @param int $post_id Competition.
     */
    public function save( $post_id ): void {
        $form = $this->form;
        $before = $this->before;
        $this->form = null;
        if ( null === $form || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
            return;
        }

        $state_key = self::STATE_TRANSIENT . get_current_user_id() . '_' . $post_id;
        if ( ! empty( $form['errors'] ) ) {
            set_transient( $state_key, $form['data'], 5 * MINUTE_IN_SECONDS );
            Menu::notice( 'error', array_merge( [ __( 'No se ha guardado. Corrige estos datos:', 'sulayr-competition' ) ], $form['errors'] ) );
            return;
        }

        delete_transient( $state_key );
        Competitions::write_fields( (int) $post_id, $form['data'] );
        CompetitionChanges::process( $before, Competitions::get( (int) $post_id ) );
    }

    /**
     * Clean data of the form and its errors. Null if this save does not come from the form.
     *
     * @return array{data: array, errors: string[]}|null
     */
    private function read_form( int $post_id, string $title ): ?array {
        if (
            ! isset( $_POST[ self::NONCE_FIELD ], $_POST[ self::FIELD ] )
            || (int) ( $_POST['post_ID'] ?? 0 ) !== $post_id
            || false === wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE . '_' . $post_id )
            || false === current_user_can( 'edit_post', $post_id )
        ) {
            return null;
        }

        $raw = (array) wp_unslash( $_POST[ self::FIELD ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cleaned below.
        $text = function ( string $key ) use ( $raw ): string {
            return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? sanitize_text_field( (string) $raw[ $key ] ) : '';
        };
        $data = [
            'date' => $text( 'date' ),
            'location' => $text( 'location' ),
            'modality' => isset( Labels::modalities()[ $text( 'modality' ) ] ) ? $text( 'modality' ) : '',
            'distance' => isset( Labels::distances()[ $text( 'distance' ) ] ) ? $text( 'distance' ) : '',
            'deadline' => $text( 'deadline' ),
            'url' => esc_url_raw( $text( 'url' ), [ 'http', 'https' ] ),
            'cancelled' => '1' === $text( 'cancelled' ),
            'categories' => array_values( array_intersect( CompetitionPostType::categories(), array_map( 'sanitize_text_field', array_filter( (array) ( $raw['categories'] ?? [] ), 'is_scalar' ) ) ) ),
        ];

        $errors = [];
        if ( '' === trim( $title ) ) {
            $errors[] = __( 'Escribe el nombre de la competición.', 'sulayr-competition' );
        }
        if ( false === Dates::is_valid( $data['date'] ) ) {
            $errors[] = __( 'Escribe una fecha válida.', 'sulayr-competition' );
        }
        if ( '' !== $data['deadline'] && false === Dates::is_valid( $data['deadline'] ) ) {
            $errors[] = __( 'La fecha del cierre de inscripción no es válida.', 'sulayr-competition' );
        } elseif ( '' !== $data['deadline'] && $data['deadline'] > $data['date'] ) {
            $errors[] = __( 'El cierre de inscripción no puede ser posterior a la competición.', 'sulayr-competition' );
        }
        if ( '' === $data['url'] && '' !== $text( 'url' ) ) {
            $errors[] = __( 'El enlace de la FATRI no es válido.', 'sulayr-competition' );
        }

        return [ 'data' => $data, 'errors' => $errors ];
    }

    public function messages( array $messages ): array {
        $saved = __( 'Competición guardada.', 'sulayr-competition' );
        $messages[ CompetitionPostType::POST_TYPE ] = array_fill( 1, 8, $saved ) + [ 10 => __( 'Borrador guardado.', 'sulayr-competition' ) ];

        return $messages;
    }

    /**
     * Without the «saved» message when the form had errors.
     */
    public function redirect_location( $location, $post_id ): string {
        return false !== get_transient( self::STATE_TRANSIENT . get_current_user_id() . '_' . $post_id ) ? remove_query_arg( 'message', $location ) : $location;
    }
}

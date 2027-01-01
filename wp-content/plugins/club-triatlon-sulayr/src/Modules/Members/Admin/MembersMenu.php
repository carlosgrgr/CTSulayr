<?php
namespace ClubTriatlonSulayr\Modules\Members\Admin;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServicePostType;
use ClubTriatlonSulayr\Modules\PostTypes\WalletPostType;
use ClubTriatlonSulayr\Modules\Wallet\WalletBalancePage;
use ClubTriatlonSulayr\Modules\Members\Join\JoinRequests;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MembersDailyTask;
use ClubTriatlonSulayr\Modules\Members\MemberSummary;
use ClubTriatlonSulayr\Modules\Members\Documents\MemberDocumentsBlock;
use ClubTriatlonSulayr\Modules\Members\MemberConsents;
use ClubTriatlonSulayr\Modules\Members\MemberFields;
use ClubTriatlonSulayr\Modules\Members\MemberLog;
use ClubTriatlonSulayr\Modules\Members\MemberNotes;
use ClubTriatlonSulayr\Modules\Members\MemberTypes;
use ClubTriatlonSulayr\Modules\Members\Receipts\ReceiptCalculator;
use ClubTriatlonSulayr\Modules\Members\MemberTasks;
use ClubTriatlonSulayr\Modules\Members\MemberRoles;
use ClubTriatlonSulayr\Modules\Members\MemberServices;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\ServiceRoster;
use ClubTriatlonSulayr\Modules\Members\StatusPeriods;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;
use ClubTriatlonSulayr\Modules\Payments\ChargeMethod;
use ClubTriatlonSulayr\Services\HelperService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Menú «Socios» de wp-admin: listado y ficha de solo lectura.
 *
 * Los gestores de socios no tienen edit_users en multisite, así que la ficha
 * vive aquí y no en user-edit.php. Solicitudes y alta están en RequestsPage
 * (parte B); los recibos, en ReceiptsPage, y los listados, en ListsPage
 * (parte D).
 */
class MembersMenu {

    public const SLUG = 'sulayr-socios';

    public const ACTION_TASK_DONE = 'sulayr_member_task_done';
    public const ACTION_TASKS_DONE = 'sulayr_member_tasks_done';
    private const ACTION_RUN_DAILY = 'sulayr_members_run_daily';
    private const ACTION_EXPORT = 'sulayr_members_export';
    private const ACTION_SEASON_DISMISS = 'sulayr_season_notice_dismiss';

    private MemberActions $actions;
    private MemberDataForm $data_form;
    private ReceiptsPage $receipts;
    private ListsPage $lists;
    private MemberNotesBlock $notes;
    private MemberDocumentsBlock $documents;

    /**
     * __construct()
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register' ], 9 );
        add_action( 'admin_menu', [ $this, 'register_add_new_links' ], 11 );
        // Después de las páginas de opciones de ACF (prioridad 99).
        add_action( 'admin_menu', [ $this, 'order_submenu' ], 1000 );
        add_filter( 'submenu_file', [ $this, 'highlight_parent' ] );
        add_action( 'admin_head', [ $this, 'print_menu_css' ] );
        add_action( 'all_admin_notices', [ $this, 'print_wallet_tabs' ] );
        add_action( 'edit_user_profile', [ $this, 'render_profile_link' ], 1 );
        add_action( 'admin_post_' . self::ACTION_TASK_DONE, [ $this, 'handle_task_done' ] );
        add_action( 'admin_post_' . self::ACTION_TASKS_DONE, [ $this, 'handle_tasks_done' ] );
        add_action( 'admin_post_' . self::ACTION_RUN_DAILY, [ $this, 'handle_run_daily' ] );
        add_action( 'admin_post_' . self::ACTION_EXPORT, [ $this, 'handle_export' ] );
        add_action( 'admin_post_' . self::ACTION_SEASON_DISMISS, [ $this, 'handle_season_dismiss' ] );
        add_action( 'admin_notices', [ $this, 'render_season_notice' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
        new BrandStyles();
        $this->actions = new MemberActions();
        $this->data_form = new MemberDataForm();
        $this->receipts = new ReceiptsPage();
        $this->lists = new ListsPage();
        $this->notes = new MemberNotesBlock();
        $this->documents = new MemberDocumentsBlock();
    }

    /**
     * Script del listado y de la ficha (spec 22, G3 a G6 y G12).
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function enqueue(): void {
        $page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo decide si se carga.
        if ( self::SLUG !== $page ) {
            return;
        }

        wp_enqueue_script( 'sulayr-members', SULAYR_ADMIN_ASSETS . '/js/members.js', [], \ClubTriatlonSulayr\App\App::asset_version( 'admin/js/members.js' ), true );
        if ( isset( $_GET['socio'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo decide si se carga.
            wp_enqueue_script( 'sulayr-change-preview', SULAYR_ADMIN_ASSETS . '/js/change-preview.js', [], \ClubTriatlonSulayr\App\App::asset_version( 'admin/js/change-preview.js' ), true );
        }
    }

    /**
     * Aviso de fin de temporada (spec 21, S14) en las pantallas de Socios:
     * quién sigue en un servicio que solo asigna un gestor.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function render_season_notice(): void {
        $page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo decide si se pinta.
        if ( 0 !== strpos( $page, self::SLUG ) || false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            return;
        }

        $notice = ServiceRoster::season_notice( get_current_user_id() );
        if ( null === $notice ) {
            return;
        }

        $parts = [];
        foreach ( $notice['members'] as $service => $names ) {
            $parts[] = '<strong>' . esc_html( $service ) . '</strong> (' . count( $names ) . '): ' . esc_html( implode( ', ', $names ) );
        }
        printf(
            '<div class="notice notice-warning"><p>%1$s</p><p>%2$s</p><p><a class="button" href="%3$s">%4$s</a> <a class="button-link" href="%5$s">%6$s</a></p></div>',
            esc_html( sprintf( __( 'Fin de temporada el %s. Estos socios siguen en servicios que solo asigna un gestor; no se quitan solos:', SULAYR_TEXTDOMAIN ), MemberDates::show( $notice['end'] ) ) ),
            implode( '<br>', $parts ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado arriba.
            esc_url( ListsPage::service_url() ),
            esc_html__( 'Ver por servicio', SULAYR_TEXTDOMAIN ),
            esc_url( wp_nonce_url( add_query_arg( 'action', self::ACTION_SEASON_DISMISS, admin_url( 'admin-post.php' ) ), self::ACTION_SEASON_DISMISS ) ),
            esc_html__( 'Descartar hasta la próxima temporada', SULAYR_TEXTDOMAIN )
        );
    }

    /**
     * Descarta el aviso de fin de temporada para el gestor actual.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function handle_season_dismiss(): void {
        check_admin_referer( self::ACTION_SEASON_DISMISS );
        if ( false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', SULAYR_TEXTDOMAIN ), 403 );
        }

        ServiceRoster::dismiss_season_notice( get_current_user_id() );
        wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . self::SLUG ) );
        exit;
    }

    /**
     * Ejecuta la tarea diaria a mano (PROD no tiene WP-CLI). Es idempotente.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function handle_run_daily(): void {
        check_admin_referer( self::ACTION_RUN_DAILY );
        if ( false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', SULAYR_TEXTDOMAIN ), 403 );
        }

        $r = MembersDailyTask::run();
        RequestsPage::set_notice( 'success', sprintf(
            /* translators: 1: cambios aplicados, 2: vueltas de congelación, 3: altas activadas, 4: solicitudes caducadas, 5: retribuciones de la junta, 6: recibos generados, 7: cobros con tarjeta, 8: cobros fallidos, 9: documentos borrados. */
            __( 'Tarea diaria ejecutada: %1$d cambios aplicados, %2$d vueltas de congelación, %3$d altas activadas, %4$d solicitudes caducadas, %5$d retribuciones de la junta apuntadas, %6$d recibos generados, %7$d cobros con tarjeta (%8$d fallidos) y %9$d documentos de antiguos socios borrados.', SULAYR_TEXTDOMAIN ),
            $r['applied'],
            $r['returned'],
            $r['updated'],
            $r['purged'],
            $r['board'],
            $r['receipts'],
            $r['tpv']['charged'],
            $r['tpv']['failed'],
            $r['documents']
        ) );
        wp_safe_redirect( HomePage::url() );
        exit;
    }

    /**
     * Marca varios pasos como hechos desde «Tareas pendientes» (spec 24, I11).
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function handle_tasks_done(): void {
        check_admin_referer( self::ACTION_TASKS_DONE );
        if ( false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', SULAYR_TEXTDOMAIN ), 403 );
        }

        $ids = array_filter( array_map( 'absint', (array) wp_unslash( $_POST['task_ids'] ?? [] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint en cada valor.
        foreach ( $ids as $id ) {
            MemberTasks::mark_done( $id );
        }
        if ( empty( $ids ) ) {
            RequestsPage::set_notice( 'error', __( 'No has marcado ningún paso.', SULAYR_TEXTDOMAIN ) );
        } else {
            RequestsPage::set_notice( 'success', sprintf( _n( '%d paso marcado como hecho.', '%d pasos marcados como hechos.', count( $ids ), SULAYR_TEXTDOMAIN ), count( $ids ) ) );
        }
        wp_safe_redirect( esc_url_raw( wp_unslash( $_POST['back'] ?? add_query_arg( 'page', ListsPage::TASKS_SLUG, admin_url( 'admin.php' ) ) ) ) );
        exit;
    }

    /**
     * Un paso hecho, desde la ficha o desde «Tareas pendientes».
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function handle_task_done(): void {
        $task_id = isset( $_POST['task_id'] ) ? absint( $_POST['task_id'] ) : 0;
        check_admin_referer( self::ACTION_TASK_DONE . '_' . $task_id );
        if ( false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', SULAYR_TEXTDOMAIN ), 403 );
        }

        $task = MemberTasks::mark_done( $task_id );
        $url = null !== $task ? self::member_url( (int) $task->user_id ) . '#pasos' : add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) );
        // Desde «Tareas pendientes» se vuelve a esa lista.
        if ( ! empty( $_POST['back'] ) ) {
            $url = esc_url_raw( wp_unslash( $_POST['back'] ) );
        }
        wp_safe_redirect( $url );
        exit;
    }

    /**
     * Menú principal y página del listado.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function register(): void {
        // El globo de solicitudes también en el menú padre. El primer submenú se queda sin él.
        add_menu_page(
            __( 'Socios', SULAYR_TEXTDOMAIN ),
            __( 'Socios', SULAYR_TEXTDOMAIN ) . RequestsPage::bubble(),
            MemberRoles::MANAGE_MEMBERS,
            self::SLUG,
            [ $this, 'render' ],
            'dashicons-groups',
            3
        );

        add_submenu_page(
            self::SLUG,
            __( 'Socios', SULAYR_TEXTDOMAIN ),
            __( 'Socios', SULAYR_TEXTDOMAIN ),
            MemberRoles::MANAGE_MEMBERS,
            self::SLUG,
            [ $this, 'render' ]
        );

        // Inicio (spec 24, I6): primera entrada, así el menú padre lleva a ella.
        add_submenu_page(
            self::SLUG,
            __( 'Inicio', SULAYR_TEXTDOMAIN ),
            __( 'Inicio', SULAYR_TEXTDOMAIN ),
            MemberRoles::MANAGE_MEMBERS,
            HomePage::SLUG,
            function () {
                HomePage::render( self::ACTION_RUN_DAILY );
            }
        );
    }

    /**
     * Enlaces «Añadir» de los CPT que cuelgan de este menú.
     *
     * WordPress solo deja abrir post-new.php de un CPT colgado de otra página
     * si existe como submenú; sin esto, quien no tiene edit_posts (el gestor
     * de socios) ve «no tienes permisos».
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function register_add_new_links(): void {
        $links = [
            ServicePostType::POST_TYPE_NAME => __( 'Añadir servicio', SULAYR_TEXTDOMAIN ),
            WalletPostType::POST_TYPE_NAME => __( 'Añadir movimiento', SULAYR_TEXTDOMAIN ),
        ];

        foreach ( $links as $post_type => $label ) {
            $object = get_post_type_object( $post_type );
            if ( null === $object ) {
                continue;
            }

            add_submenu_page( self::SLUG, $label, $label, $object->cap->create_posts, 'post-new.php?post_type=' . $post_type );
        }
    }

    /**
     * Ordena el submenú: socios, catálogo, monedero y, al final, ajustes.
     * Lo que no esté en la lista se queda detrás, en su orden.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function order_submenu(): void {
        global $submenu;

        if ( empty( $submenu[ self::SLUG ] ) ) {
            return;
        }

        $order = [
            HomePage::SLUG,
            self::SLUG,
            RequestsPage::SLUG,
            RequestsPage::NEW_SLUG,
            ReceiptsPage::SLUG,
            ListsPage::TASKS_SLUG,
            ListsPage::COACH_SLUG,
            ListsPage::SERVICE_SLUG,
            ListsPage::WELCOME_SLUG,
            'edit.php?post_type=' . ServicePostType::POST_TYPE_NAME,
            'post-new.php?post_type=' . ServicePostType::POST_TYPE_NAME,
            'edit.php?post_type=' . WalletPostType::POST_TYPE_NAME,
            'post-new.php?post_type=' . WalletPostType::POST_TYPE_NAME,
            WalletBalancePage::PAGE_SLUG,
            MemberSettings::PAGE_SLUG,
        ];
        $position = array_flip( $order );

        // Clave de orden: posición en la lista y, para desempatar, la posición original.
        $keyed = [];
        foreach ( array_values( $submenu[ self::SLUG ] ) as $i => $item ) {
            $keyed[] = [ $position[ $item[2] ] ?? count( $order ), $i, $item ];
        }
        sort( $keyed );

        // Eight entries (spec 24, I5): the rest stay registered and are reached through
        // buttons and tabs; hidden with a class so WordPress keeps their page title.
        $items = array_column( $keyed, 2 );
        $hidden = array_keys( self::HIDDEN_PARENTS );
        $labels = [
            ListsPage::TASKS_SLUG => __( 'Listados', SULAYR_TEXTDOMAIN ),
            'edit.php?post_type=' . ServicePostType::POST_TYPE_NAME => __( 'Servicios', SULAYR_TEXTDOMAIN ),
            'edit.php?post_type=' . WalletPostType::POST_TYPE_NAME => __( 'Monedero', SULAYR_TEXTDOMAIN ),
        ];
        foreach ( $items as $i => $item ) {
            if ( in_array( $item[2], $hidden, true ) ) {
                $items[ $i ][4] = trim( ( $item[4] ?? '' ) . ' sulayr-menu-hidden' );
            }
            if ( isset( $labels[ $item[2] ] ) ) {
                // Conserva el globo de pasos pendientes.
                $items[ $i ][0] = $labels[ $item[2] ] . ( false !== strpos( (string) $item[0], '<span' ) ? ' ' . substr( (string) $item[0], strpos( (string) $item[0], '<span' ) ) : '' );
            }
        }

        $submenu[ self::SLUG ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordenar el submenú propio.
    }

    /** Entradas ocultas del menú y la entrada que se marca al estar en ellas (spec 24, I5). */
    private const HIDDEN_PARENTS = [
        RequestsPage::NEW_SLUG => self::SLUG,
        ListsPage::COACH_SLUG => ListsPage::TASKS_SLUG,
        ListsPage::SERVICE_SLUG => ListsPage::TASKS_SLUG,
        ListsPage::WELCOME_SLUG => ListsPage::TASKS_SLUG,
        'post-new.php?post_type=' . ServicePostType::POST_TYPE_NAME => 'edit.php?post_type=' . ServicePostType::POST_TYPE_NAME,
        'post-new.php?post_type=' . WalletPostType::POST_TYPE_NAME => 'edit.php?post_type=' . WalletPostType::POST_TYPE_NAME,
        WalletBalancePage::PAGE_SLUG => 'edit.php?post_type=' . WalletPostType::POST_TYPE_NAME,
    ];

    /**
     * Marca en el menú la entrada visible de una página oculta.
     *
     * @param   string|null $submenu_file Entrada marcada.
     * @return 	string|null
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function highlight_parent( $submenu_file ) {
        global $plugin_page;

        $current = (string) ( $plugin_page ?? '' );
        if ( '' === $current ) {
            $current = (string) $submenu_file;
        }
        if ( '' === $current ) {
            $screen = get_current_screen();
            if ( null !== $screen && '' !== (string) $screen->post_type ) {
                $current = 'edit.php?post_type=' . $screen->post_type;
            }
        }

        return self::HIDDEN_PARENTS[ $current ] ?? $submenu_file;
    }

    /**
     * Oculta las entradas que dejan el menú.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function print_menu_css(): void {
        echo '<style>#adminmenu .sulayr-menu-hidden{display:none}</style>';
    }

    /**
     * «Monedero» tabs (spec 24, I5) on the wallet movements list and on
     * «Estado del monedero».
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function print_wallet_tabs(): void {
        global $plugin_page;

        $screen = get_current_screen();
        $tabs = [
            'edit.php?post_type=' . WalletPostType::POST_TYPE_NAME => __( 'Movimientos', SULAYR_TEXTDOMAIN ),
            'admin.php?page=' . WalletBalancePage::PAGE_SLUG => __( 'Estado del monedero', SULAYR_TEXTDOMAIN ),
        ];
        $current = '';
        if ( WalletBalancePage::PAGE_SLUG === $plugin_page ) {
            $current = 'admin.php?page=' . WalletBalancePage::PAGE_SLUG;
        } elseif ( null !== $screen && 'edit' === $screen->base && WalletPostType::POST_TYPE_NAME === $screen->post_type ) {
            $current = 'edit.php?post_type=' . $screen->post_type;
        }
        if ( '' === $current || false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            return;
        }

        echo '<div class="wrap sulayr-tabs-wrap"><nav class="nav-tab-wrapper sulayr-tabs" aria-label="' . esc_attr__( 'Monedero', SULAYR_TEXTDOMAIN ) . '">';
        foreach ( $tabs as $url => $label ) {
            printf( '<a href="%s" class="nav-tab%s"%s>%s</a>', esc_url( admin_url( $url ) ), $url === $current ? ' nav-tab-active' : '', $url === $current ? ' aria-current="page"' : '', esc_html( $label ) );
        }
        echo '</nav></div>';
    }

    /**
     * URL de la ficha de un socio.
     *
     * @param   int $user_id Socio.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function member_url( int $user_id ): string {
        return add_query_arg( [ 'page' => self::SLUG, 'socio' => $user_id ], admin_url( 'admin.php' ) );
    }

    /**
     * Enlace a la ficha desde la pantalla de edición de usuario.
     *
     * @param   \WP_User $user Usuario.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function render_profile_link( \WP_User $user ): void {
        if ( false === current_user_can( MemberRoles::MANAGE_MEMBERS ) || false === in_array( 'athlete', (array) $user->roles, true ) ) {
            return;
        }

        // Los campos antiguos (tarifa, natación, estado...) están ocultos: esto es lo que vale.
        $summary = MemberSummary::for_user( $user->ID );
        $types = MemberSettings::member_types();
        printf(
            '<div class="notice notice-info inline"><p><strong>%1$s</strong> %2$s · %3$s · %4$s</p><p>%5$s <a class="button" href="%6$s">%7$s</a></p></div>',
            esc_html__( 'Socio:', SULAYR_TEXTDOMAIN ),
            esc_html( StatusPeriods::label( $summary['status'] ) ),
            esc_html( $types[ $summary['type'] ] ?? ( $summary['type'] ?: '—' ) ),
            esc_html( implode( ', ', $summary['services'] ) ?: __( 'sin servicios', SULAYR_TEXTDOMAIN ) ),
            esc_html__( 'Servicios, tipo, estado, congelaciones y bajas se cambian en la ficha de socio.', SULAYR_TEXTDOMAIN ),
            esc_url( self::member_url( $user->ID ) ),
            esc_html__( 'Ver ficha de socio', SULAYR_TEXTDOMAIN )
        );
    }

    /**
     * Página: listado o ficha.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function render(): void {
        if ( false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', SULAYR_TEXTDOMAIN ) );
        }

        $member_id = isset( $_GET['socio'] ) ? absint( $_GET['socio'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo lectura.

        echo '<div class="wrap sulayr-members sulayr-brand">';
        RequestsPage::print_notice();
        if ( $member_id > 0 ) {
            $this->render_member( $member_id );
        } else {
            $this->render_list();
        }
        echo '</div>';
    }

    /**
     * Listado de socios con búsqueda y filtros (spec 22, G3 a G11).
     *
     * Pinta todos los deportistas y oculta los que no cumplen los filtros de
     * la URL; el JavaScript (`admin/js/members.js`) filtra al escribir, sin
     * recargar. Sin JavaScript, el formulario de filtros recarga la página.
     *
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function render_list(): void {
        $statuses = self::list_statuses();
        $today = current_time( 'Y-m-d' );
        $rows = MemberListData::rows( $today );
        $filters = self::list_filters();
        $types = MemberSettings::member_types();
        $retention_years = max( 1, (int) MemberSettings::get( 'retention_former_years' ) );

        // Contadores por estado con el resto de filtros (G5) y avisos de cabecera.
        $counts = array_fill_keys( array_keys( $statuses ), 0 );
        $retention_count = 0;
        foreach ( $rows as $row ) {
            if ( $row['retention'] ) {
                $retention_count++;
            }
            if ( isset( $counts[ $row['status'] ] ) && self::row_matches( $row, $filters, true ) ) {
                $counts[ $row['status'] ]++;
            }
        }

        $status_rank = array_flip( array_keys( $statuses ) );
        foreach ( $rows as $id => $row ) {
            $rows[ $id ]['sort'] = [
                'numero' => is_numeric( $row['number'] ) ? (int) $row['number'] : $row['number'],
                'nombre' => $row['name'],
                'tipo' => $row['type_label'],
                'estado' => $status_rank[ $row['status'] ] ?? count( $status_rank ),
                'servicios' => implode( ', ', $row['services'] ),
            ];
        }
        $sort_columns = [ 'numero', 'nombre', 'tipo', 'estado', 'servicios' ];
        [ $sort_by, $sort_dir ] = SortableTable::requested( $sort_columns, 'numero' );
        $rows = SortableTable::sort( $rows, $sort_by, $sort_dir, [ 'nombre', 'numero' ] );

        // «Nueva alta» pasa de entrada del menú a botón (spec 24, I5).
        printf( '<p class="sulayr-eyebrow">%s</p><h1 class="sulayr-title-actions">%s <a class="page-title-action" href="%s">%s</a></h1>', esc_html( (string) MemberSettings::get( 'club_name' ) ), esc_html__( 'Socios', SULAYR_TEXTDOMAIN ), esc_url( RequestsPage::new_url() ), esc_html__( 'Nueva alta', SULAYR_TEXTDOMAIN ) );

        if ( $retention_count > 0 ) {
            printf(
                '<div class="notice notice-warning inline"><p>%s <a href="%s">%s</a></p></div>',
                esc_html( sprintf( _n( '%1$d antiguo socio lleva más de %2$d años de baja (plazo de conservación de datos). El sistema no borra nada.', '%1$d antiguos socios llevan más de %2$d años de baja (plazo de conservación de datos). El sistema no borra nada.', $retention_count, SULAYR_TEXTDOMAIN ), $retention_count, $retention_years ) ),
                esc_url( add_query_arg( [ 'page' => self::SLUG, 'estado' => CustomFields::STATUS_LEFT, 'situacion' => 'conservacion' ], admin_url( 'admin.php' ) ) ),
                esc_html__( 'Ver cuáles', SULAYR_TEXTDOMAIN )
            );
        }

        // Altas, cambios y bajas pendientes, como el globo del menú (G11).
        $pending = RequestsPage::pending_count();
        if ( $pending > 0 ) {
            printf(
                '<div class="notice notice-info inline"><p><a href="%s">%s</a></p></div>',
                esc_url( RequestsPage::url() ),
                esc_html( sprintf( _n( 'Hay %d solicitud pendiente.', 'Hay %d solicitudes pendientes.', $pending, SULAYR_TEXTDOMAIN ), $pending ) )
            );
        }

        $this->render_list_filters( $filters, $statuses, $counts, $types, $retention_count > 0, $retention_years );

        $base = array_merge( [ 'page' => self::SLUG ], self::filter_args( $filters ) );
        $headings = [
            'seleccion' => '',
            'numero' => __( 'Nº', SULAYR_TEXTDOMAIN ),
            'nombre' => __( 'Nombre', SULAYR_TEXTDOMAIN ),
            'tipo' => __( 'Tipo', SULAYR_TEXTDOMAIN ),
            'estado' => __( 'Estado', SULAYR_TEXTDOMAIN ),
            'servicios' => __( 'Servicios vigentes', SULAYR_TEXTDOMAIN ),
            '' => __( 'Avisos', SULAYR_TEXTDOMAIN ),
        ];
        // Contador de resultados: lo rellena el servidor tras el bucle y members.js al filtrar.
        printf( '<p class="sulayr-members-count" aria-live="polite" data-one="%s" data-many="%s" data-of="%s"></p>', esc_attr__( '1 socio', SULAYR_TEXTDOMAIN ), esc_attr__( '%d socios', SULAYR_TEXTDOMAIN ), esc_attr__( 'de %d', SULAYR_TEXTDOMAIN ) );
        // Selección (spec 24, I9): lo marcado o, sin marcar nada, lo que se ve.
        printf(
            '<div class="sulayr-selection" id="sulayr-member-selection" data-visible="%1$s" data-checked="%2$s" data-copied="%3$s"><button type="button" class="button sulayr-copy-emails">%4$s</button> <form method="post" action="%5$s" class="sulayr-inline">%6$s<input type="hidden" name="action" value="%7$s"><input type="hidden" name="ids" value=""><button type="submit" class="button">%8$s</button></form> <span class="sulayr-selection-status description" aria-live="polite"></span></div>',
            esc_attr__( 'Sin marcar nada: se usan todos los que se ven.', SULAYR_TEXTDOMAIN ),
            esc_attr__( '%d marcados.', SULAYR_TEXTDOMAIN ),
            esc_attr__( '%d emails copiados. Pégalos en CCO.', SULAYR_TEXTDOMAIN ),
            esc_html__( 'Copiar emails', SULAYR_TEXTDOMAIN ),
            esc_url( admin_url( 'admin-post.php' ) ),
            wp_nonce_field( self::ACTION_EXPORT, '_wpnonce', true, false ),
            esc_attr( self::ACTION_EXPORT ),
            esc_html__( 'Exportar CSV', SULAYR_TEXTDOMAIN )
        );
        echo '<div class="sulayr-table-scroll"><table class="wp-list-table widefat fixed striped sulayr-t-members" id="sulayr-members-table"><thead><tr>';
        foreach ( $headings as $key => $heading ) {
            if ( 'seleccion' === $key ) {
                printf( '<td class="check-column sulayr-check-column"><label class="screen-reader-text" for="sulayr-select-all">%1$s</label><input type="checkbox" id="sulayr-select-all" class="sulayr-select-all"></td>', esc_html__( 'Marcar todos los que se ven', SULAYR_TEXTDOMAIN ) );
                continue;
            }
            echo SortableTable::th( $heading, (string) $key, $sort_by, $sort_dir, $base, 'numero' === $key ? ' style="width:64px"' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado dentro.
        }
        echo '</tr></thead><tbody>';
        $visible = 0;
        foreach ( $rows as $row ) {
            $show = self::row_matches( $row, $filters, false );
            if ( $show ) {
                $visible++;
            }
            $flags = array_keys( array_filter( [
                'deuda' => $row['debt']['amount'] > 0,
                'impagado' => $row['debt']['unpaid'],
                'solicitud' => null !== $row['pending'],
                'cambio' => null !== $row['next'],
                'conservacion' => $row['retention'],
            ] ) );
            printf(
                '<tr data-id="%1$d" data-search="%2$s" data-status="%3$s" data-type="%4$s" data-services="%5$s" data-flags="%6$s" data-method="%7$s"%8$s><th scope="row" class="check-column sulayr-check-column"><input type="checkbox" class="sulayr-select-row" value="%1$d" data-email="%12$s" aria-label="%11$s"></th><td>%9$s</td><td><a href="%10$s" class="sulayr-member-link"><strong>%11$s</strong></a><br><span class="sulayr-member-email">%12$s</span>%17$s</td><td>%13$s</td><td>%14$s</td><td>%15$s</td><td>%16$s</td></tr>',
                (int) $row['id'],
                esc_attr( $row['search'] ),
                esc_attr( $row['status'] ),
                esc_attr( $row['type'] ),
                esc_attr( implode( ' ', $row['service_keys'] ) ),
                esc_attr( implode( ' ', $flags ) ),
                esc_attr( $row['method'] ),
                $show ? '' : ' hidden',
                esc_html( $row['number'] ),
                esc_url( add_query_arg( 'nav', 1, self::member_url( (int) $row['id'] ) ) ),
                esc_html( $row['name'] ),
                esc_html( $row['email'] ),
                esc_html( $row['type_label'] ),
                self::status_badge( $row['status'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado dentro.
                esc_html( implode( ', ', $row['services'] ) ?: '—' ),
                self::flags_html( $row ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado dentro.
                self::row_links( (int) $row['id'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado dentro.
            );
        }
        echo '</tbody></table></div>';
        printf( '<p class="sulayr-members-empty"%s>%s</p>', $visible > 0 ? ' hidden' : '', esc_html__( 'No hay socios con estos filtros.', SULAYR_TEXTDOMAIN ) );
        // Sin JavaScript, el contador sale en el sitio de la tabla.
        printf( '<noscript><p>%s</p></noscript>', esc_html( sprintf( _n( '%d socio', '%d socios', $visible, SULAYR_TEXTDOMAIN ), $visible ) ) );
    }

    /**
     * Enlaces por fila a las secciones de la ficha (spec 24, I9).
     *
     * @param   int $user_id Socio.
     * @return 	string HTML.
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function row_links( int $user_id ): string {
        $url = add_query_arg( 'nav', 1, self::member_url( $user_id ) );
        $links = [
            'recibos' => __( 'Recibos', SULAYR_TEXTDOMAIN ),
            'acciones' => __( 'Cambiar', SULAYR_TEXTDOMAIN ),
            'pasos' => __( 'Pasos', SULAYR_TEXTDOMAIN ),
        ];
        $html = [];
        foreach ( $links as $anchor => $label ) {
            $html[] = sprintf( '<a href="%s">%s</a>', esc_url( $url . '#' . $anchor ), esc_html( $label ) );
        }

        return '<span class="sulayr-row-links">' . implode( ' · ', $html ) . '</span>';
    }

    /**
     * CSV de la selección del listado (spec 24, I9), sin guardar nada en disco.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function handle_export(): void {
        check_admin_referer( self::ACTION_EXPORT );
        if ( false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', SULAYR_TEXTDOMAIN ), 403 );
        }

        $ids = array_filter( array_map( 'absint', explode( ',', (string) wp_unslash( $_POST['ids'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint en cada valor.
        $rows = MemberListData::rows( current_time( 'Y-m-d' ) );
        $statuses = self::list_statuses();

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="socios-' . current_time( 'Y-m-d' ) . '.csv"' );
        $out = fopen( 'php://output', 'w' );
        fwrite( $out, "\xEF\xBB\xBF" );
        fputcsv( $out, [ __( 'Nº', SULAYR_TEXTDOMAIN ), __( 'Nombre', SULAYR_TEXTDOMAIN ), __( 'Email', SULAYR_TEXTDOMAIN ), __( 'Teléfono', SULAYR_TEXTDOMAIN ), __( 'DNI', SULAYR_TEXTDOMAIN ), __( 'Tipo', SULAYR_TEXTDOMAIN ), __( 'Estado', SULAYR_TEXTDOMAIN ), __( 'Servicios vigentes', SULAYR_TEXTDOMAIN ), __( 'Avisos', SULAYR_TEXTDOMAIN ) ], ';', '"', '\\' );
        foreach ( $ids as $id ) {
            if ( ! isset( $rows[ $id ] ) ) {
                continue;
            }
            $row = $rows[ $id ];
            fputcsv( $out, [
                $row['number'],
                $row['name'],
                $row['email'],
                $row['phone'],
                $row['dni'],
                $row['type_label'],
                $statuses[ $row['status'] ] ?? $row['status'],
                implode( ', ', $row['services'] ),
                trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( str_replace( '</span>', '</span> · ', self::flags_html( $row ) ) ) ), ' ·' ),
            ], ';', '"', '\\' );
        }
        fclose( $out );
        exit;
    }

    /**
     * Formulario de búsqueda y filtros (G3 a G5).
     *
     * @param   array $filters         Filtros actuales.
     * @param   array $statuses        Estados y sus nombres.
     * @param   array $counts          Socios por estado con los demás filtros.
     * @param   array $types           Tipos de socio.
     * @param   bool  $retention       Si hay antiguos socios fuera del plazo de conservación.
     * @param   int   $retention_years Plazo de conservación en años.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function render_list_filters( array $filters, array $statuses, array $counts, array $types, bool $retention, int $retention_years ): void {
        printf( '<form method="get" class="sulayr-member-filters" id="sulayr-member-filters"><input type="hidden" name="page" value="%s">', esc_attr( self::SLUG ) );
        [ $sort_by, $sort_dir ] = SortableTable::requested( [ 'numero', 'nombre', 'tipo', 'estado', 'servicios' ], 'numero' );
        foreach ( SortableTable::args( $sort_by, $sort_dir, 'numero' ) as $name => $value ) {
            printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
        }

        printf(
            '<p class="sulayr-filter-search"><label for="sulayr-member-search" class="screen-reader-text">%1$s</label><input type="search" id="sulayr-member-search" name="q" value="%2$s" placeholder="%3$s" autocomplete="off"> <span class="description sulayr-search-all"%4$s>%5$s</span></p>',
            esc_html__( 'Buscar socio', SULAYR_TEXTDOMAIN ),
            esc_attr( $filters['q'] ),
            esc_attr__( 'Buscar por nombre, email, nº, DNI o teléfono', SULAYR_TEXTDOMAIN ),
            '' === $filters['q'] ? ' hidden' : '',
            esc_html__( 'Buscando en todos los estados.', SULAYR_TEXTDOMAIN )
        );

        echo '<div class="sulayr-filter-row"><fieldset class="sulayr-filter-status"><legend>' . esc_html__( 'Estado', SULAYR_TEXTDOMAIN ) . '</legend>';
        foreach ( $statuses as $key => $label ) {
            printf(
                '<label class="sulayr-check"><input type="checkbox" name="estado[]" value="%1$s"%2$s> %3$s <span class="count" data-count-status="%1$s">(%4$d)</span></label>',
                esc_attr( $key ),
                checked( in_array( $key, $filters['estado'], true ), true, false ),
                esc_html( $label ),
                (int) $counts[ $key ]
            );
        }
        echo '</fieldset>';

        echo '<label class="sulayr-filter-field">' . esc_html__( 'Tipo', SULAYR_TEXTDOMAIN ) . ' <select name="tipo"><option value="">' . esc_html__( 'Todos', SULAYR_TEXTDOMAIN ) . '</option>';
        foreach ( $types as $key => $label ) {
            printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $filters['tipo'], $key, false ), esc_html( $label ) );
        }
        echo '</select></label>';

        echo '<label class="sulayr-filter-field">' . esc_html__( 'Servicio', SULAYR_TEXTDOMAIN ) . ' <select name="servicio"><option value="">' . esc_html__( 'Todos', SULAYR_TEXTDOMAIN ) . '</option>';
        foreach ( ServiceCatalog::all() as $service ) {
            printf( '<option value="%d"%s>%s</option>', (int) $service->id, selected( $filters['servicio'], (string) $service->id, false ), esc_html( $service->title ) );
            foreach ( $service->options as $option_key => $option_label ) {
                $value = (int) $service->id . ':' . $option_key;
                printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $filters['servicio'], $value, false ), esc_html( $service->title . ' · ' . $option_label ) );
            }
        }
        echo '</select></label>';

        echo '<label class="sulayr-filter-field">' . esc_html__( 'Cobro', SULAYR_TEXTDOMAIN ) . ' <select name="cobro"><option value="">' . esc_html__( 'Todos', SULAYR_TEXTDOMAIN ) . '</option>';
        foreach ( ChargeMethod::choices() as $key => $label ) {
            printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $filters['cobro'], $key, false ), esc_html( $label ) );
        }
        echo '</select></label></div>';

        $situations = self::situations( $retention_years );
        if ( false === $retention && false === in_array( 'conservacion', $filters['situacion'], true ) ) {
            unset( $situations['conservacion'] );
        }
        echo '<div class="sulayr-filter-row"><fieldset class="sulayr-filter-situation"><legend>' . esc_html__( 'Situación', SULAYR_TEXTDOMAIN ) . '</legend>';
        foreach ( $situations as $key => $label ) {
            printf(
                '<label class="sulayr-check"><input type="checkbox" name="situacion[]" value="%s"%s> %s</label>',
                esc_attr( $key ),
                checked( in_array( $key, $filters['situacion'], true ), true, false ),
                esc_html( $label )
            );
        }
        printf(
            '</fieldset><p class="sulayr-filter-actions"><button type="submit" class="button sulayr-filter-submit">%s</button> <a class="button-link sulayr-filter-reset" href="%s">%s</a></p></div></form>',
            esc_html__( 'Filtrar', SULAYR_TEXTDOMAIN ),
            esc_url( add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) ),
            esc_html__( 'Quitar filtros', SULAYR_TEXTDOMAIN )
        );
    }

    /**
     * Estados del filtro, en el orden de la columna.
     *
     * @return 	array<string, string>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function list_statuses(): array {
        return [
            CustomFields::STATUS_ACTIVE => StatusPeriods::label( CustomFields::STATUS_ACTIVE ),
            CustomFields::STATUS_FROZEN => StatusPeriods::label( CustomFields::STATUS_FROZEN ),
            CustomFields::STATUS_PENDING => StatusPeriods::label( CustomFields::STATUS_PENDING ),
            CustomFields::STATUS_LEFT => StatusPeriods::label( CustomFields::STATUS_LEFT ),
        ];
    }

    /**
     * Opciones de «Situación» (G5).
     *
     * @param   int $retention_years Plazo de conservación en años.
     * @return 	array<string, string>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function situations( int $retention_years ): array {
        return [
            'deuda' => __( 'Con deuda', SULAYR_TEXTDOMAIN ),
            'impagado' => __( 'Con impagado', SULAYR_TEXTDOMAIN ),
            'solicitud' => __( 'Con solicitud pendiente', SULAYR_TEXTDOMAIN ),
            'cambio' => __( 'Con cambio programado', SULAYR_TEXTDOMAIN ),
            /* translators: %d: años del plazo de conservación. */
            'conservacion' => sprintf( __( 'Más de %d años de baja', SULAYR_TEXTDOMAIN ), $retention_years ),
        ];
    }

    /**
     * Filtros pedidos en la URL (G6). Acepta los enlaces antiguos (`estado=todos`, `conservacion=1`).
     *
     * @return 	array{q: string, estado: string[], tipo: string, servicio: string, situacion: string[], cobro: string}
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function list_filters(): array {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Filtros de lectura.
        $list = function ( string $name ): array {
            $value = wp_unslash( $_GET[ $name ] ?? '' );
            $items = is_array( $value ) ? $value : explode( ',', (string) $value );

            return array_values( array_filter( array_map( 'sanitize_key', $items ) ) );
        };

        $statuses = array_keys( self::list_statuses() );
        $estado = $list( 'estado' );
        if ( in_array( 'todos', $estado, true ) ) {
            $estado = $statuses;
        }
        $estado = array_values( array_intersect( $statuses, $estado ) );
        if ( empty( $estado ) && ! isset( $_GET['estado'] ) ) {
            $estado = [ CustomFields::STATUS_ACTIVE ];
        }

        $situacion = array_values( array_intersect( array_keys( self::situations( 1 ) ), $list( 'situacion' ) ) );
        if ( ! empty( $_GET['conservacion'] ) ) {
            $situacion[] = 'conservacion';
            $estado = [ CustomFields::STATUS_LEFT ];
        }

        $servicio = sanitize_text_field( wp_unslash( $_GET['servicio'] ?? '' ) );
        $cobro = sanitize_key( wp_unslash( $_GET['cobro'] ?? '' ) );

        $filters = [
            'q' => trim( sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ) ),
            'estado' => $estado,
            'tipo' => sanitize_key( wp_unslash( $_GET['tipo'] ?? '' ) ),
            'servicio' => 1 === preg_match( '/^\d+(:[a-z0-9_-]+)?$/', $servicio ) ? $servicio : '',
            'situacion' => array_values( array_unique( $situacion ) ),
            'cobro' => isset( ChargeMethod::choices()[ $cobro ] ) ? $cobro : '',
        ];
        // phpcs:enable

        return $filters;
    }

    /**
     * Filtros como argumentos de URL, para los enlaces de orden.
     *
     * @param   array $filters Filtros.
     * @return 	array<string, string>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function filter_args( array $filters ): array {
        return array_filter( [
            'q' => $filters['q'],
            'estado' => [ CustomFields::STATUS_ACTIVE ] === $filters['estado'] ? '' : ( implode( ',', $filters['estado'] ) ?: 'ninguno' ),
            'tipo' => $filters['tipo'],
            'servicio' => $filters['servicio'],
            'situacion' => implode( ',', $filters['situacion'] ),
            'cobro' => $filters['cobro'],
        ], 'strlen' );
    }

    /**
     * ¿Cumple el socio los filtros? Misma lógica que `members.js`.
     *
     * Con texto en la búsqueda, el estado no filtra (G4).
     *
     * @param   array $row           Fila de MemberListData.
     * @param   array $filters       Filtros.
     * @param   bool  $ignore_status Para los contadores por estado.
     * @return 	bool
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function row_matches( array $row, array $filters, bool $ignore_status ): bool {
        $query = MemberListData::normalize( $filters['q'] );
        if ( '' !== $query ) {
            foreach ( explode( ' ', $query ) as $word ) {
                if ( false === strpos( $row['search'], $word ) ) {
                    return false;
                }
            }
        } elseif ( false === $ignore_status && false === in_array( $row['status'], $filters['estado'], true ) ) {
            return false;
        }

        if ( '' !== $filters['tipo'] && $row['type'] !== $filters['tipo'] ) {
            return false;
        }
        if ( '' !== $filters['servicio'] && false === in_array( $filters['servicio'], $row['service_keys'], true ) ) {
            return false;
        }
        if ( '' !== $filters['cobro'] && $row['method'] !== $filters['cobro'] ) {
            return false;
        }

        $flags = [
            'deuda' => $row['debt']['amount'] > 0,
            'impagado' => $row['debt']['unpaid'],
            'solicitud' => null !== $row['pending'],
            'cambio' => null !== $row['next'],
            'conservacion' => $row['retention'],
        ];
        foreach ( $filters['situacion'] as $flag ) {
            if ( empty( $flags[ $flag ] ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Distintivo de estado (G7).
     *
     * @param   string $status Estado.
     * @return 	string HTML.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function status_badge( string $status ): string {
        return sprintf( '<span class="sulayr-member-status sulayr-member-status-%s">%s</span>', esc_attr( $status ), esc_html( StatusPeriods::label( $status ) ) );
    }

    /**
     * Fecha límite de una solicitud pendiente, con su color (G22).
     *
     * @param   string $effective Fecha calculada, Y-m-d.
     * @return 	string HTML.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function deadline_html( string $effective ): string {
        $deadline = MemberChanges::deadline( $effective, current_time( 'Y-m-d' ) );
        $colors = [ MemberChanges::DEADLINE_OK => 'info', MemberChanges::DEADLINE_SOON => 'warning', MemberChanges::DEADLINE_LATE => 'danger' ];

        return sprintf( '<span class="sulayr-flag sulayr-flag-%s sulayr-deadline">%s</span>', esc_attr( $colors[ $deadline['state'] ] ), esc_html( MemberChanges::deadline_text( $deadline, $effective ) ) );
    }

    /**
     * Columna «Avisos» (G7 a G9, G22).
     *
     * @param   array $row Fila de MemberListData.
     * @return 	string HTML.
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function flags_html( array $row ): string {
        $url = self::member_url( (int) $row['id'] );
        $flag = function ( string $color, string $text, string $anchor = '' ) use ( $url ): string {
            $html = sprintf( '<span class="sulayr-flag sulayr-flag-%s">%s</span>', esc_attr( $color ), esc_html( $text ) );

            return '' !== $anchor ? sprintf( '<a href="%s" class="sulayr-flag-link">%s</a>', esc_url( $url . '#' . $anchor ), $html ) : $html;
        };

        $flags = [];
        if ( '' !== $row['note'] ) {
            $flags[] = sprintf( '<a href="%1$s" class="sulayr-flag-link" title="%2$s"><span class="sulayr-flag sulayr-flag-warning">%3$s</span></a>', esc_url( $url . '#notas' ), esc_attr( $row['note'] ), esc_html__( 'Nota', SULAYR_TEXTDOMAIN ) );
        }
        if ( null !== $row['pending'] ) {
            $deadline = $row['pending']['deadline'];
            $label = MemberChanges::TYPE_LEAVE === $row['pending']['type'] ? __( 'Solicitud de baja', SULAYR_TEXTDOMAIN ) : __( 'Solicitud de cambio', SULAYR_TEXTDOMAIN );
            $colors = [ MemberChanges::DEADLINE_OK => 'info', MemberChanges::DEADLINE_SOON => 'warning', MemberChanges::DEADLINE_LATE => 'danger' ];
            $text = MemberChanges::DEADLINE_LATE === $deadline['state']
                ? sprintf( __( '%s · vencida', SULAYR_TEXTDOMAIN ), $label )
                : sprintf( __( '%1$s · hasta el %2$s', SULAYR_TEXTDOMAIN ), $label, MemberDates::show( $deadline['date'] ) );
            $flags[] = sprintf( '<a href="%s" class="sulayr-flag-link"><span class="sulayr-flag sulayr-flag-%s">%s</span></a>', esc_url( RequestsPage::change_url( (int) $row['pending']['id'] ) ), esc_attr( $colors[ $deadline['state'] ] ), esc_html( $text ) );
        }
        if ( null !== $row['next'] ) {
            $texts = [
                MemberChanges::TYPE_LEAVE => __( 'Baja el %s', SULAYR_TEXTDOMAIN ),
                MemberChanges::TYPE_FREEZE => __( 'Congela el %s', SULAYR_TEXTDOMAIN ),
            ];
            $flags[] = $flag( 'info', sprintf( $texts[ $row['next']['type'] ] ?? __( 'Cambia el %s', SULAYR_TEXTDOMAIN ), MemberDates::show( $row['next']['date'] ) ), 'acciones' );
        }
        if ( '' !== $row['returns'] ) {
            $flags[] = $flag( 'info', sprintf( __( 'Vuelve el %s', SULAYR_TEXTDOMAIN ), MemberDates::show( $row['returns'] ) ) );
        }
        if ( $row['debt']['amount'] > 0 ) {
            $money = number_format_i18n( $row['debt']['amount'], 2 ) . ' €';
            $flags[] = $row['debt']['unpaid']
                ? $flag( 'danger', sprintf( __( 'Impagado %s', SULAYR_TEXTDOMAIN ), $money ), 'recibos' )
                : $flag( 'neutral', sprintf( __( 'Pendiente %s', SULAYR_TEXTDOMAIN ), $money ), 'recibos' );
        }
        if ( null !== $row['card'] ) {
            $cards = [
                'none' => [ 'warning', __( 'Sin tarjeta', SULAYR_TEXTDOMAIN ) ],
                'expired' => [ 'danger', __( 'Tarjeta caducada', SULAYR_TEXTDOMAIN ) ],
                'soon' => [ 'warning', sprintf( __( 'Tarjeta caduca %s', SULAYR_TEXTDOMAIN ), $row['card']['expiry'] ) ],
            ];
            $flags[] = $flag( $cards[ $row['card']['state'] ][0], $cards[ $row['card']['state'] ][1] );
        }
        if ( $row['tasks'] > 0 ) {
            $flags[] = $flag( 'neutral', sprintf( _n( '%d paso', '%d pasos', $row['tasks'], SULAYR_TEXTDOMAIN ), $row['tasks'] ), 'pasos' );
        }

        return implode( ' ', $flags );
    }

    /**
     * Ficha de solo lectura.
     *
     * @param   int $user_id Socio.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function render_member( int $user_id ): void {
        $user = get_userdata( $user_id );
        if ( false === $user || false === in_array( 'athlete', (array) $user->roles, true ) ) {
            echo '<p>' . esc_html__( 'Socio no encontrado.', SULAYR_TEXTDOMAIN ) . '</p>';
            return;
        }

        $meta = function ( string $key ) use ( $user_id ): string {
            return (string) get_user_meta( $user_id, $key, true );
        };
        $date = function ( string $value ): string {
            if ( '' === $value || CustomFields::MEMBER_LEAVE_DATE_UNKNOWN === $value ) {
                return CustomFields::MEMBER_LEAVE_DATE_UNKNOWN === $value ? __( 'Desconocida', SULAYR_TEXTDOMAIN ) : '—';
            }
            $time = strtotime( $value );
            return false !== $time ? date_i18n( 'd/m/Y', $time ) : $value;
        };

        $types = MemberSettings::member_types();
        $type = $meta( CustomFields::MEMBER_TYPE );
        $status = $meta( CustomFields::USER_PROFILE_ATHLETE_STATUS ) ?: CustomFields::STATUS_ACTIVE;

        // «Volver» al mismo listado y «Anterior»/«Siguiente» los pone members.js si se viene del listado (G12).
        printf(
            '<p class="sulayr-member-top"><a class="sulayr-back-link" href="%1$s">← %2$s</a> <span id="sulayr-member-nav" class="sulayr-member-nav" data-prev="%3$s" data-next="%4$s" hidden></span></p>',
            esc_url( add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) ),
            esc_html__( 'Volver a socios', SULAYR_TEXTDOMAIN ),
            esc_attr__( 'Anterior', SULAYR_TEXTDOMAIN ),
            esc_attr__( 'Siguiente', SULAYR_TEXTDOMAIN )
        );
        $number = $meta( CustomFields::MEMBER_NUMBER );
        printf(
            '<p class="sulayr-eyebrow">%s</p><h1>%s</h1><p class="sulayr-member-badges">%s <span class="sulayr-flag sulayr-flag-info">%s</span></p>',
            esc_html( '' !== $number ? sprintf( __( 'Socio nº %s', SULAYR_TEXTDOMAIN ), $number ) : __( 'Socio', SULAYR_TEXTDOMAIN ) ),
            esc_html( HelperService::get_user_full_name( $user_id ) ?: $user->display_name ),
            self::status_badge( $status ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado dentro.
            esc_html( $types[ $type ] ?? ( $type ?: '—' ) )
        );

        // Nota destacada (spec 24, I7), arriba del resumen.
        $pinned = MemberNotes::pinned( $user_id );
        if ( null !== $pinned ) {
            printf( '<div class="notice notice-warning inline sulayr-pinned-note"><p><strong>%s</strong> %s <a href="#notas">%s</a></p></div>', esc_html__( 'Nota:', SULAYR_TEXTDOMAIN ), esc_html( (string) $pinned->body ), esc_html__( 'Ver notas', SULAYR_TEXTDOMAIN ) );
        }

        // Resumen de situación (spec 23, H9).
        echo MemberSituation::html( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado dentro.

        // Índice de secciones (spec 24, I2).
        $sections = self::member_sections();
        if ( false === current_user_can( MemberRoles::VIEW_LOG ) ) {
            unset( $sections['s-registro'] );
        }
        echo '<nav class="sulayr-member-index" aria-label="' . esc_attr__( 'Secciones de la ficha', SULAYR_TEXTDOMAIN ) . '">';
        foreach ( $sections as $anchor => $label ) {
            printf( '<a href="#%s">%s</a>', esc_attr( $anchor ), esc_html( $label ) );
        }
        /**
         * Enlaces de otros plugins en el índice de la ficha. Salen de la página: se abren en otra pestaña y llevan un icono.
         *
         * @param array<int, array{label: string, url: string}> $links   Enlaces.
         * @param int                                           $user_id Socio.
         */
        foreach ( (array) apply_filters( 'sulayr_member_page_links', [], $user_id ) as $link ) {
            printf(
                '<a class="sulayr-member-index-external" href="%s" target="_blank" rel="noopener">%s<span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text"> %s</span></a>',
                esc_url( $link['url'] ),
                esc_html( $link['label'] ),
                esc_html__( '(se abre en otra pestaña)', SULAYR_TEXTDOMAIN )
            );
        }
        echo '</nav>';

        $birth = $meta( CustomFields::USER_PROFILE_BIRTH );
        $birth_iso = MemberDates::acf_to_iso( $birth );
        $age = '';
        if ( '' !== $birth_iso ) {
            $years = (int) ( new \DateTimeImmutable( $birth_iso ) )->diff( new \DateTimeImmutable( current_time( 'Y-m-d' ) ) )->y;
            $age = sprintf( _n( '%d año', '%d años', $years, SULAYR_TEXTDOMAIN ), $years ) . ( $years < 18 ? ' · ' . __( 'menor', SULAYR_TEXTDOMAIN ) : '' );
        }
        $image = MemberConsents::latest( $user_id, MemberConsents::IMAGE );

        $data = [
            __( 'Email', SULAYR_TEXTDOMAIN ) => $user->user_email ?: '—',
            __( 'Teléfono', SULAYR_TEXTDOMAIN ) => $meta( CustomFields::USER_PROFILE_PHONE ) ?: '—',
            __( 'DNI', SULAYR_TEXTDOMAIN ) => $meta( CustomFields::USER_PROFILE_DNI ) ?: '—',
            __( 'Sexo', SULAYR_TEXTDOMAIN ) => MemberFields::sex_label( $meta( CustomFields::MEMBER_SEX ) ),
            __( 'Fecha de nacimiento', SULAYR_TEXTDOMAIN ) => $date( $birth ) . ( '' !== $age ? ' (' . $age . ')' : '' ),
            __( 'Fecha de alta', SULAYR_TEXTDOMAIN ) => $date( $meta( CustomFields::USER_PROFILE_JOIN_DATE ) ),
            __( 'Fecha de baja', SULAYR_TEXTDOMAIN ) => $date( $meta( CustomFields::MEMBER_LEAVE_DATE ) ),
            __( 'Talla de camiseta', SULAYR_TEXTDOMAIN ) => $meta( CustomFields::MEMBER_TSHIRT_SIZE ) ?: '—',
            __( 'Medio de cobro', SULAYR_TEXTDOMAIN ) => ChargeMethod::label( ChargeMethod::get( $user_id ) ),
            __( 'Consentimiento de imagen', SULAYR_TEXTDOMAIN ) => null === $image ? __( 'Sin registrar', SULAYR_TEXTDOMAIN ) : ( (int) $image->accepted ? __( 'Sí', SULAYR_TEXTDOMAIN ) : __( 'No', SULAYR_TEXTDOMAIN ) ),
        ];
        if ( '' === $meta( CustomFields::MEMBER_LEAVE_DATE ) ) {
            unset( $data[ __( 'Fecha de baja', SULAYR_TEXTDOMAIN ) ] );
        }
        $guardian = array_filter( [
            $meta( CustomFields::MEMBER_GUARDIAN . '_name' ),
            $meta( CustomFields::MEMBER_GUARDIAN . '_dni' ),
            $meta( CustomFields::MEMBER_GUARDIAN . '_phone' ),
            $meta( CustomFields::MEMBER_GUARDIAN . '_email' ),
        ] );
        if ( ! empty( $guardian ) ) {
            $data[ __( 'Tutor', SULAYR_TEXTDOMAIN ) ] = implode( ' · ', $guardian );
        }
        $board_payment = $meta( CustomFields::MEMBER_BOARD_PAYMENT );
        if ( '' !== $board_payment && 0.0 !== (float) $board_payment ) {
            $data[ __( 'Retribución mensual (junta)', SULAYR_TEXTDOMAIN ) ] = number_format_i18n( (float) $board_payment, 2 ) . ' €';
        }

        // Datos en rejilla compacta (varias columnas en PC, una en el móvil).
        self::open_section( 's-datos', $sections['s-datos'] );
        echo '<dl class="sulayr-member-facts">';
        foreach ( $data as $label => $value ) {
            printf( '<div%s><dt>%s</dt><dd>%s</dd></div>', __( 'Tutor', SULAYR_TEXTDOMAIN ) === $label ? ' class="sulayr-fact-wide"' : '', esc_html( $label ), esc_html( $value ) );
        }
        echo '</dl>';

        $this->data_form->render( $user_id );
        if ( current_user_can( 'edit_user', $user_id ) ) {
            printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( get_edit_user_link( $user_id ) ), esc_html__( 'Editar usuario', SULAYR_TEXTDOMAIN ) );
        }
        $this->render_consents( $user_id );
        $this->notes->render( $user_id );
        echo '</section>';

        self::open_section( 's-servicios', $sections['s-servicios'] );
        $this->render_services( $user_id, $type ?: ServiceCatalog::GENERAL );
        $this->actions->render( $user_id );
        $this->render_history( $user_id );
        echo '</section>';

        self::open_section( 's-recibos', $sections['s-recibos'] );
        $this->receipts->render_member_block( $user_id );
        echo '</section>';

        self::open_section( 's-documentos', $sections['s-documentos'] );
        $this->documents->render( $user_id );
        echo '</section>';

        self::open_section( 's-seguimiento', $sections['s-seguimiento'] );
        $this->render_tasks( $user_id );
        $this->lists->render_member_block( $user_id );
        $this->render_requests( $user_id );
        echo '</section>';

        if ( isset( $sections['s-registro'] ) ) {
            self::open_section( 's-registro', $sections['s-registro'] );
            $this->render_log( $user_id );
            echo '</section>';
        }
    }

    /**
     * Secciones de la ficha (spec 24, I2).
     *
     * @return 	array<string, string> ancla => nombre.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function member_sections(): array {
        return [
            's-datos' => __( 'Datos', SULAYR_TEXTDOMAIN ),
            's-servicios' => __( 'Servicios y estado', SULAYR_TEXTDOMAIN ),
            's-recibos' => __( 'Recibos y pagos', SULAYR_TEXTDOMAIN ),
            's-documentos' => __( 'Documentos del socio', SULAYR_TEXTDOMAIN ),
            's-seguimiento' => __( 'Seguimiento', SULAYR_TEXTDOMAIN ),
            's-registro' => __( 'Registro', SULAYR_TEXTDOMAIN ),
        ];
    }

    /**
     * Abre una sección de la ficha con su título.
     *
     * @param   string $anchor Ancla.
     * @param   string $label  Título.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function open_section( string $anchor, string $label ): void {
        printf( '<section id="%1$s" class="sulayr-member-section"><h2 class="sulayr-section-title">%2$s <a class="sulayr-to-top" href="#wpbody">%3$s</a></h2>', esc_attr( $anchor ), esc_html( $label ), esc_html__( 'Subir', SULAYR_TEXTDOMAIN ) );
    }

    /**
     * Servicios vigentes con el precio de hoy (spec 24, I3).
     *
     * @param   int    $user_id Socio.
     * @param   string $type    Tipo de socio actual.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function render_services( int $user_id, string $type ): void {
        $today = current_time( 'Y-m-d' );
        echo '<h3>' . esc_html__( 'Servicios vigentes', SULAYR_TEXTDOMAIN ) . '</h3>';
        $open = array_values( array_filter( MemberServices::for_user( $user_id ), function ( $row ) use ( $today ) {
            return null === $row->end_date || (string) $row->end_date >= $today;
        } ) );
        if ( empty( $open ) ) {
            echo '<p>' . esc_html__( 'Sin servicios vigentes.', SULAYR_TEXTDOMAIN ) . '</p>';
            return;
        }

        echo '<table class="widefat striped sulayr-t-dates"><thead><tr><th>' . esc_html__( 'Servicio', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Desde', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Hasta', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Precio hoy', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Origen', SULAYR_TEXTDOMAIN ) . '</th></tr></thead><tbody>';
        foreach ( $open as $row ) {
            $service = ServiceCatalog::get( (int) $row->service_id );
            $price = null !== $service ? ServiceCatalog::price_with( $service, $type, $today, array_column( MemberServices::active_on( $user_id, $today ), 'service_id' ) ) : null;
            printf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html( MemberServices::label( (int) $row->service_id, (string) $row->option_key ) ),
                esc_html( MemberDates::show( (string) $row->start_date ) ),
                esc_html( null === $row->end_date ? __( 'Vigente', SULAYR_TEXTDOMAIN ) : MemberDates::show( (string) $row->end_date ) ),
                esc_html( null !== $price ? number_format_i18n( $price['amount'], 2 ) . ' €' : '—' ),
                esc_html( (string) $row->origin )
            );
        }
        echo '</tbody></table>';
    }

    /**
     * Historial plegado: servicios cerrados con el precio de entonces,
     * estados y tipo de socio (spec 24, I3).
     *
     * @param   int $user_id Socio.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function render_history( int $user_id ): void {
        $today = current_time( 'Y-m-d' );
        $closed = array_values( array_filter( MemberServices::for_user( $user_id ), function ( $row ) use ( $today ) {
            return null !== $row->end_date && (string) $row->end_date < $today;
        } ) );
        $periods = StatusPeriods::for_user( $user_id );
        $types = MemberTypes::for_user( $user_id );
        $labels = MemberSettings::member_types();
        $show = function ( $value, string $empty ): string {
            return null === $value || '' === (string) $value ? $empty : MemberDates::show( (string) $value );
        };

        printf( '<details class="sulayr-actions-box sulayr-history" id="historial"><summary>%s</summary>', esc_html( sprintf( __( 'Historial (%1$d servicios cerrados, %2$d estados, %3$d tipos)', SULAYR_TEXTDOMAIN ), count( $closed ), count( $periods ), count( $types ) ) ) );

        echo '<h4>' . esc_html__( 'Servicios cerrados', SULAYR_TEXTDOMAIN ) . '</h4>';
        if ( empty( $closed ) ) {
            echo '<p>' . esc_html__( 'Ninguno.', SULAYR_TEXTDOMAIN ) . '</p>';
        } else {
            echo '<table class="widefat striped sulayr-t-dates"><thead><tr><th>' . esc_html__( 'Servicio', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Desde', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Hasta', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Precio entonces', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Origen', SULAYR_TEXTDOMAIN ) . '</th></tr></thead><tbody>';
            foreach ( array_reverse( $closed ) as $row ) {
                $service = ServiceCatalog::get( (int) $row->service_id );
                $start = (string) $row->start_date;
                // El precio del catálogo el día que empezó, con el tipo de ese mes (como el recibo).
                $price = null !== $service ? ServiceCatalog::price_with( $service, ReceiptCalculator::type_for_month( $user_id, substr( $start, 0, 7 ) ), $start, array_column( MemberServices::active_on( $user_id, $start ), 'service_id' ) ) : null;
                printf(
                    '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                    esc_html( MemberServices::label( (int) $row->service_id, (string) $row->option_key ) ),
                    esc_html( MemberDates::show( $start ) ),
                    esc_html( MemberDates::show( (string) $row->end_date ) ),
                    esc_html( null !== $price ? number_format_i18n( $price['amount'], 2 ) . ' €' : '—' ),
                    esc_html( (string) $row->origin )
                );
            }
            echo '</tbody></table>';
        }

        echo '<h4>' . esc_html__( 'Estados', SULAYR_TEXTDOMAIN ) . '</h4>';
        if ( empty( $periods ) ) {
            echo '<p>' . esc_html__( 'Sin periodos registrados.', SULAYR_TEXTDOMAIN ) . '</p>';
        } else {
            echo '<table class="widefat striped sulayr-t-dates"><thead><tr><th>' . esc_html__( 'Estado', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Desde', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Hasta', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Motivo', SULAYR_TEXTDOMAIN ) . '</th></tr></thead><tbody>';
            foreach ( $periods as $row ) {
                printf(
                    '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                    esc_html( StatusPeriods::label( (string) $row->status ) ),
                    esc_html( $show( $row->start_date, __( 'Desconocida', SULAYR_TEXTDOMAIN ) ) ),
                    esc_html( $show( $row->end_date, __( 'En curso', SULAYR_TEXTDOMAIN ) ) ),
                    esc_html( (string) $row->reason )
                );
            }
            echo '</tbody></table>';
        }

        echo '<h4>' . esc_html__( 'Tipo de socio', SULAYR_TEXTDOMAIN ) . '</h4>';
        if ( empty( $types ) ) {
            echo '<p>' . esc_html__( 'Sin historial de tipo.', SULAYR_TEXTDOMAIN ) . '</p>';
        } else {
            echo '<table class="widefat striped sulayr-t-dates"><thead><tr><th>' . esc_html__( 'Tipo', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Desde', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Hasta', SULAYR_TEXTDOMAIN ) . '</th></tr></thead><tbody>';
            foreach ( $types as $row ) {
                printf(
                    '<tr><td>%s</td><td>%s</td><td>%s</td></tr>',
                    esc_html( $labels[ (string) $row->member_type ] ?? (string) $row->member_type ),
                    esc_html( $show( $row->start_date, __( 'Desconocida', SULAYR_TEXTDOMAIN ) ) ),
                    esc_html( $show( $row->end_date, __( 'En curso', SULAYR_TEXTDOMAIN ) ) )
                );
            }
            echo '</tbody></table>';
        }
        echo '</details>';
    }

    /**
     * Pasos del socio, con botón para marcarlos como hechos.
     *
     * @param   int $user_id Socio.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function render_tasks( int $user_id ): void {
        echo '<h3 id="pasos">' . esc_html__( 'Pasos', SULAYR_TEXTDOMAIN ) . '</h3>';
        $tasks = MemberTasks::for_user( $user_id );
        if ( empty( $tasks ) ) {
            echo '<p>' . esc_html__( 'Sin pasos.', SULAYR_TEXTDOMAIN ) . '</p>';
            return;
        }

        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Paso', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'De', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Creado', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Hecho', SULAYR_TEXTDOMAIN ) . '</th></tr></thead><tbody>';
        foreach ( $tasks as $task ) {
            if ( null === $task->done_at ) {
                $done = sprintf(
                    '<form method="post" action="%1$s">%2$s<input type="hidden" name="action" value="%3$s"><input type="hidden" name="task_id" value="%4$d"><button type="submit" class="button button-small">%5$s</button></form>',
                    esc_url( admin_url( 'admin-post.php' ) ),
                    wp_nonce_field( self::ACTION_TASK_DONE . '_' . (int) $task->id, '_wpnonce', true, false ),
                    esc_attr( self::ACTION_TASK_DONE ),
                    (int) $task->id,
                    esc_html__( 'Marcar hecho', SULAYR_TEXTDOMAIN )
                );
            } else {
                $by = (int) $task->done_by > 0 ? get_userdata( (int) $task->done_by ) : false;
                $done = esc_html( date_i18n( 'd/m/Y H:i', strtotime( (string) $task->done_at ) ) . ( false !== $by ? ' · ' . $by->display_name : '' ) );
            }
            printf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html( (string) $task->label ),
                esc_html( (string) $task->context ),
                esc_html( date_i18n( 'd/m/Y', strtotime( (string) $task->created_at ) ) ),
                $done // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado arriba.
            );
        }
        echo '</tbody></table>';
    }

    /**
     * Consentimientos del socio (todas las filas, la última manda).
     *
     * @param   int $user_id Socio.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function render_consents( int $user_id ): void {
        echo '<h3>' . esc_html__( 'Consentimientos', SULAYR_TEXTDOMAIN ) . '</h3>';
        $rows = MemberConsents::rows( $user_id );
        if ( empty( $rows ) ) {
            echo '<p>' . esc_html__( 'Sin consentimientos guardados.', SULAYR_TEXTDOMAIN ) . '</p>';
            return;
        }

        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Fecha', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Consentimiento', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Resultado', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Registrado por', SULAYR_TEXTDOMAIN ) . '</th></tr></thead><tbody>';
        foreach ( array_reverse( $rows ) as $row ) {
            $by = (int) $row->created_by > 0 ? get_userdata( (int) $row->created_by ) : false;
            printf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html( date_i18n( 'd/m/Y H:i', strtotime( (string) $row->created_at ) ) ),
                esc_html( MemberConsents::label( (string) $row->type ) ),
                esc_html( MemberConsents::describe( (bool) $row->accepted, (string) $row->version, (string) $row->given_by ) ),
                esc_html( false !== $by ? $by->display_name : __( 'Formulario público', SULAYR_TEXTDOMAIN ) )
            );
        }
        echo '</tbody></table>';
    }

    /**
     * Solicitudes del socio: altas y cambios o bajas, con su estado (spec 24, I2).
     *
     * @param   int $user_id Socio.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function render_requests( int $user_id ): void {
        echo '<h3 id="solicitudes">' . esc_html__( 'Solicitudes', SULAYR_TEXTDOMAIN ) . '</h3>';
        $rows = [];
        foreach ( JoinRequests::list( JoinRequests::STATUS_APPROVED ) as $request ) {
            if ( (int) $request->user_id === $user_id ) {
                $rows[] = [ (string) $request->created_at, __( 'Alta', SULAYR_TEXTDOMAIN ), '#' . (int) $request->id, __( 'Aprobada', SULAYR_TEXTDOMAIN ), RequestsPage::url( (int) $request->id ) ];
            }
        }
        foreach ( MemberChanges::for_user( $user_id ) as $change ) {
            if ( MemberChanges::BY_MEMBER !== ( $change->fields['origin'] ?? '' ) ) {
                continue;
            }
            $rows[] = [ (string) $change->created_at, ucfirst( MemberChanges::type_label( (string) $change->type ) ), MemberChanges::describe( $change ), MemberChanges::status_label( (string) $change->status ), RequestsPage::change_url( (int) $change->id ) ];
        }
        if ( empty( $rows ) ) {
            echo '<p>' . esc_html__( 'Sin solicitudes.', SULAYR_TEXTDOMAIN ) . '</p>';
            return;
        }
        rsort( $rows );
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Recibida', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Tipo', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Qué pide', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Estado', SULAYR_TEXTDOMAIN ) . '</th></tr></thead><tbody>';
        foreach ( $rows as $row ) {
            printf( '<tr><td>%s</td><td>%s</td><td><a href="%s">%s</a></td><td>%s</td></tr>', esc_html( date_i18n( 'd/m/Y', strtotime( $row[0] ) ) ), esc_html( $row[1] ), esc_url( $row[4] ), esc_html( $row[2] ), esc_html( $row[3] ) );
        }
        echo '</tbody></table>';
    }

    /** Filas del registro que se ven de entrada; «Ver más» enseña otras tantas (spec 24, I4). */
    private const LOG_PAGE = 50;

    /** Filas que se cargan sin pedir «Ver todo el registro». */
    private const LOG_LIMIT = 1000;

    /**
     * Registro de cambios del socio, filtrable por área y autor (spec 24, I4).
     *
     * @param   int $user_id Socio.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function render_log( int $user_id ): void {
        $all = isset( $_GET['registro'] ) && 'todo' === sanitize_key( wp_unslash( $_GET['registro'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo lectura.
        $entries = MemberLog::get_for_user( $user_id, $all ? PHP_INT_MAX : self::LOG_LIMIT + 1 );
        $more = false === $all && count( $entries ) > self::LOG_LIMIT;
        if ( $more ) {
            array_pop( $entries );
        }
        if ( empty( $entries ) ) {
            echo '<p>' . esc_html__( 'Sin cambios registrados.', SULAYR_TEXTDOMAIN ) . '</p>';
            return;
        }

        $areas = array_values( array_unique( array_map( function ( $entry ) {
            return (string) $entry->area;
        }, $entries ) ) );
        sort( $areas );
        printf( '<details class="sulayr-log" id="registro"%s><summary>%s</summary>', $all ? ' open' : '', esc_html( sprintf( _n( 'Registro de cambios (%d fila)', 'Registro de cambios (%d filas)', count( $entries ), SULAYR_TEXTDOMAIN ), count( $entries ) ) ) );
        printf( '<p class="sulayr-log-filters" data-page="%d"><label>%s <select data-log-filter="area"><option value="">%s</option>', self::LOG_PAGE, esc_html__( 'Área', SULAYR_TEXTDOMAIN ), esc_html__( 'Todas', SULAYR_TEXTDOMAIN ) );
        foreach ( $areas as $area ) {
            printf( '<option value="%1$s">%1$s</option>', esc_attr( $area ) );
        }
        printf(
            '</select></label> <label>%1$s <select data-log-filter="author"><option value="">%2$s</option><option value="sistema">%3$s</option><option value="persona">%4$s</option></select></label></p>',
            esc_html__( 'Autor', SULAYR_TEXTDOMAIN ),
            esc_html__( 'Todos', SULAYR_TEXTDOMAIN ),
            esc_html__( 'Sistema', SULAYR_TEXTDOMAIN ),
            esc_html__( 'Personas', SULAYR_TEXTDOMAIN )
        );

        echo '<div class="sulayr-table-scroll"><table class="widefat striped sulayr-t-log"><thead><tr><th style="width:140px">' . esc_html__( 'Fecha', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Quién', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Área', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Campo', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Antes', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Después', SULAYR_TEXTDOMAIN ) . '</th><th>' . esc_html__( 'Nota', SULAYR_TEXTDOMAIN ) . '</th></tr></thead><tbody>';
        foreach ( $entries as $i => $entry ) {
            $author = (int) $entry->author_id > 0 ? get_userdata( (int) $entry->author_id ) : false;
            // Email enviado (H19): asunto y resultado, «No enviado» en rojo.
            $mail = MemberLog::AREA_MAIL === (string) $entry->area;
            $after = esc_html( (string) $entry->new_value );
            if ( $mail ) {
                $after = sprintf( '<span class="sulayr-flag sulayr-flag-%s">%s</span>', __( 'Enviado', SULAYR_TEXTDOMAIN ) === (string) $entry->new_value ? 'info' : 'danger', $after );
            }
            printf(
                '<tr data-area="%1$s" data-author="%2$s"%3$s><td>%4$s</td><td>%5$s</td><td>%1$s</td><td>%6$s</td><td>%7$s</td><td>%8$s</td><td>%9$s</td></tr>',
                esc_attr( (string) $entry->area ),
                (int) $entry->author_id > 0 ? 'persona' : 'sistema',
                $i >= self::LOG_PAGE ? ' hidden' : '',
                esc_html( date_i18n( 'd/m/Y H:i', strtotime( (string) $entry->created_at ) ) ),
                esc_html( false !== $author ? $author->display_name : __( 'Sistema', SULAYR_TEXTDOMAIN ) ),
                esc_html( ( $mail ? __( 'Email: ', SULAYR_TEXTDOMAIN ) : '' ) . MemberLog::field_label( (string) $entry->field ) ),
                esc_html( (string) $entry->old_value ),
                $after, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado arriba.
                esc_html( (string) $entry->note )
            );
        }
        echo '</tbody></table></div>';
        printf( '<p><button type="button" class="button sulayr-log-more"%s>%s</button>', count( $entries ) > self::LOG_PAGE ? '' : ' hidden', esc_html__( 'Ver más', SULAYR_TEXTDOMAIN ) );
        if ( $more ) {
            printf( ' <a class="button" href="%s">%s</a>', esc_url( add_query_arg( 'registro', 'todo', self::member_url( $user_id ) ) . '#registro' ), esc_html( sprintf( __( 'Ver todo el registro (más de %d filas)', SULAYR_TEXTDOMAIN ), self::LOG_LIMIT ) ) );
        }
        echo '</p></details>';
    }
}

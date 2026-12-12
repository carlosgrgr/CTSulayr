<?php
/**
 * Phase 1 with WordPress: schema, role, CSV import, marks of the athlete, states, date change and screens. Local only.
 *
 *   wp eval-file wp-content/plugins/sulayr-competition/tests/wp/check-phase-1.php
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Admin\ManagerAccess;
use ClubTriatlonSulayr\Modules\Members\MemberRoles;
use SulayrCompetition\Admin\CompetitionAdmin;
use SulayrCompetition\Admin\ImportPage;
use SulayrCompetition\Admin\Menu;
use SulayrCompetition\Admin\SettingsPage;
use SulayrCompetition\Calc\CsvDiff;
use SulayrCompetition\Calc\MarkState;
use SulayrCompetition\CalendarData;
use SulayrCompetition\Clock;
use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Competitions;
use SulayrCompetition\Front\CalendarAccount;
use SulayrCompetition\Front\CalendarActions;
use SulayrCompetition\Front\CalendarView;
use SulayrCompetition\Marks;
use SulayrCompetition\Plugin;
use SulayrCompetition\Roles;
use SulayrCompetition\Schema;

require __DIR__ . '/lib.php';

( new CalendarChecks() )->run( function ( CalendarChecks $t ) {
    global $wpdb;

    // The classes of wp-admin are not loaded by WP-CLI.
    new Menu();
    new CompetitionAdmin();
    new ImportPage();
    new SettingsPage();
    $admin = $t->admin();
    wp_set_current_user( $admin );

    // --- Schema, role and capability ---
    foreach ( [ Schema::MARKS, Schema::LOG ] as $table ) {
        $t->check( "Tabla {$table}", Schema::table( $table ) === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Schema::table( $table ) ) ) );
    }
    $unique = $wpdb->get_results( 'SHOW INDEX FROM ' . Schema::table( Schema::MARKS ) . " WHERE Key_name = 'competition_user' AND Non_unique = 0" ); // phpcs:ignore
    $t->check( 'Clave única competición + deportista', 2 === count( $unique ) );
    $t->check( 'Capacidad en administrador, gestor de ranking y gestor deportivo', get_role( 'administrator' )->has_cap( Roles::MANAGE ) && get_role( MemberRoles::ROLE_RANKING_MANAGER )->has_cap( Roles::MANAGE ) && get_role( Roles::ROLE )->has_cap( Roles::MANAGE ) );
    $t->check( 'Sin la capacidad: athlete y gestor de socios', false === get_role( 'athlete' )->has_cap( Roles::MANAGE ) && false === get_role( MemberRoles::ROLE_MEMBER_MANAGER )->has_cap( Roles::MANAGE ) );
    $t->check( 'El gestor deportivo no gestiona el ranking', false === get_role( Roles::ROLE )->has_cap( MemberRoles::MANAGE_RANKING ) );
    $t->check( 'CPT no público y con interfaz', false === get_post_type_object( CompetitionPostType::POST_TYPE )->public && get_post_type_object( CompetitionPostType::POST_TYPE )->show_ui );

    $a = $t->athlete( 'a', 'Ana', 'Calendario Uno' );
    $b = $t->athlete( 'b', 'Bea', 'Calendario Dos', CustomFields::STATUS_FROZEN );
    $left = $t->athlete( 'left', 'Leo', 'Calendario Baja', CustomFields::STATUS_LEFT );
    $sport = $t->athlete( 'sport', 'Sara', 'Calendario Gestora' );
    $member_manager = $t->athlete( 'mm', 'Mario', 'Calendario Socios' );
    get_userdata( $sport )->add_role( Roles::ROLE );
    get_userdata( $member_manager )->add_role( MemberRoles::ROLE_MEMBER_MANAGER );

    $t->check( 'Gestor deportivo: entra en wp-admin y gestiona competiciones', MemberRoles::can_use_admin( get_userdata( $sport ) ) && user_can( $sport, Roles::MANAGE ) );
    $t->check( 'Un deportista no entra en wp-admin', false === MemberRoles::can_use_admin( get_userdata( $a ) ) );
    $t->check( 'Gestor de socios sin acceso a competiciones', false === user_can( $member_manager, Roles::MANAGE ) );
    $t->check( 'Casilla «Gestor deportivo» en la ficha de usuario', isset( apply_filters( 'sulayr_manager_roles', MemberRoles::extra_roles() )[ Roles::ROLE ] ) );
    wp_set_current_user( $sport );
    $t->check( '«Gestión del club» lleva al gestor deportivo a Competiciones', apply_filters( 'sulayr_manager_admin_url', admin_url() ) === Menu::url() );
    wp_set_current_user( $a );
    $t->check( '«Gestión del club» no cambia para los demás', apply_filters( 'sulayr_manager_admin_url', admin_url() ) === admin_url() );

    // --- Import (criteria 1 and 14) ---
    wp_set_current_user( $sport );
    // Own names and links: the demo file may be imported already.
    $csv = str_replace( [ 'demostración', '(demo)', '/fatri/' ], [ 'comprobación', '(prueba)', '/fatri-prueba/' ], (string) file_get_contents( SULAYR_COMPETITION_DIR . 'assets/demo/demo-competiciones-2027.csv' ) );
    $known = array_keys( Competitions::all_for_import() );
    $statuses = function ( array $diff ) {
        $counts = array_count_values( array_column( $diff, 'status' ) );
        ksort( $counts );
        return $counts;
    };
    $import = function ( string $content, array $decisions = [] ) {
        $rows = ImportPage::parse( $content )['rows'];
        return ImportPage::apply( $rows, $decisions, ImportPage::fingerprint( ImportPage::simulate( $rows ) ) );
    };
    $track = function () use ( $t, &$known ) {
        foreach ( array_diff( array_keys( Competitions::all_for_import() ), $known ) as $id ) {
            $t->track_post( $id );
            $known[] = $id;
        }
    };
    $simulation = ImportPage::simulate( ImportPage::parse( $csv )['rows'] );
    $t->check( 'CSV: la simulación da 15 nuevas y no guarda nada', [ CsvDiff::NEW => 15 ] === $statuses( $simulation ) && [] === array_diff( array_keys( Competitions::all_for_import() ), $known ), $statuses( $simulation ) );
    $t->check( 'CSV: una simulación antigua no se aplica', '' !== ImportPage::apply( ImportPage::parse( $csv )['rows'], [], 'otra' )['error'] );
    $result = $import( $csv );
    $track();
    $t->check( 'CSV: crea 15 competiciones', 15 === $result['new'] && '' === $result['error'], $result );
    $t->check( 'CSV: repetirlo da «Sin cambios»', [ CsvDiff::SAME => 15 ] === $statuses( ImportPage::simulate( ImportPage::parse( $csv )['rows'] ) ) );
    $motril = null;
    foreach ( Competitions::for_season( 2027 ) as $c ) {
        $motril = 'Triatlón de comprobación de Motril' === $c->name ? $c : $motril;
    }
    $t->check( 'CSV: datos completos', null !== $motril && '2027-04-11' === $motril->date && '2027-04-02' === $motril->deadline && 'triatlon' === $motril->modality && 'sprint' === $motril->distance && 'Motril (Granada)' === $motril->location && 2 === count( $motril->categories ) );

    Clock::use_today( '2027-01-10' );
    wp_set_current_user( $a );
    $t->check( 'Marca de prueba en Motril', '' === Marks::add_own( $a, $motril->id, 'A' ) );
    wp_set_current_user( $b );
    Marks::add_own( $b, $motril->id, '' );
    wp_set_current_user( $sport );
    $t->take_mails();
    $changed_csv = str_replace( 'Triatlón de comprobación de Motril;11/04/2027', 'Triatlón de comprobación de Motril;18/04/2027', $csv );
    $diff = ImportPage::simulate( ImportPage::parse( $changed_csv )['rows'] );
    $t->check( 'CSV: cambiar la fecha da una «Cambiada»', [ CsvDiff::CHANGED => 1, CsvDiff::SAME => 14 ] === $statuses( $diff ), $statuses( $diff ) );
    $t->check( 'CSV: simular no envía emails', [] === $t->mails );
    $import( $changed_csv );
    $t->check( 'CSV: aplicar el cambio de fecha avisa a quien la tiene', 2 === count( $t->mails ) && 1 === count( $t->mails_to( 'a' ) ) && 1 === count( $t->mails_to( 'b' ) ) );
    $mail = $t->mails_to( 'a' )[0] ?? [ 'subject' => '', 'message' => '' ];
    $t->check( 'Email de cambio de fecha: nombre, fechas y enlace', false !== strpos( $mail['subject'], 'Motril' ) && false !== strpos( $mail['message'], 'Ana' ) && false !== strpos( $mail['message'], '11/04/2027' ) && false !== strpos( $mail['message'], '18/04/2027' ) && false !== strpos( $mail['message'], CalendarAccount::url() ) && false === strpos( $mail['message'], '{' . 'enlace' ), $mail );
    $logged = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sulayr_member_log WHERE user_id = %d AND new_value LIKE %s", $a, '%calendar_changed%' ) ) + (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sulayr_member_log WHERE user_id = %d AND field LIKE %s", $a, '%calendar_changed%' ) );
    $t->check( 'El email queda en el registro del socio (MemberLog)', $logged > 0 );
    $t->take_mails();
    $t->check( 'El cambio de fecha queda en el registro, con la nota de la importación', 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::table( Schema::LOG ) . " WHERE competition_id = %d AND field = 'date' AND old_value = '2027-04-11' AND new_value = '2027-04-18' AND note = 'Importación CSV' AND author_id = %d", $motril->id, $sport ) ) ); // phpcs:ignore

    // Row without link: doubtful, and «it is the same» keeps the marks.
    $head = "nombre;fecha;lugar;categorias;modalidad;distancia;fecha_limite_inscripcion;url_fatri\n";
    $import( $head . "Prueba sin enlace;10/05/2027;Baza;;triatlon;sprint;01/05/2027;\n" );
    $track();
    $no_link = (int) end( $known );
    wp_set_current_user( $a );
    Marks::add_own( $a, $no_link, 'B' );
    wp_set_current_user( $sport );
    $moved = $head . "Prueba sin enlace;17/05/2027;;;;;;\n";
    $diff = ImportPage::simulate( ImportPage::parse( $moved )['rows'] );
    $t->check( 'CSV sin enlace: el cambio de fecha sale como «Dudosa»', [ CsvDiff::DOUBTFUL => 1 ] === $statuses( $diff ) );
    $t->check( 'CSV sin enlace: no se aplica con dudosas sin decidir', '' !== $import( $moved )['error'] && '2027-05-10' === Competitions::get( $no_link )->date );
    $line = (int) key( $diff );
    $result = $import( $moved, [ $line => (string) $no_link ] );
    $after = Competitions::get( $no_link );
    $t->check( 'CSV sin enlace: «Es la misma» conserva las marcas y cambia la fecha', 1 === $result['changed'] && '2027-05-17' === $after->date && null !== Marks::find( $no_link, $a ), $result );
    $t->check( 'CSV: una celda vacía no borra nada', 'Baza' === $after->location && 'triatlon' === $after->modality && '2027-05-01' === $after->deadline );

    $shared = $head . "Evento doble (sprint);06/06/2027;Loja;Categoría nueva de prueba;triatlon;sprint;;https://example.org/doble\nEvento doble (estándar);06/06/2027;Loja;;triatlon;estandar;;https://example.org/doble\nFila mala;99/99/2027;;;;;;\n";
    $result = $import( $shared );
    $track();
    $t->check( 'CSV: dos pruebas con el mismo enlace son dos competiciones, y la fila con error no entra', 2 === $result['new'] && 1 === $result['errors'], $result );
    $t->check( 'CSV: repetir las del enlace compartido da «Sin cambios»', [ CsvDiff::ERROR => 1, CsvDiff::SAME => 2 ] === $statuses( ImportPage::simulate( ImportPage::parse( $shared )['rows'] ) ) );
    $t->check( 'CSV: crea las categorías que no existen', in_array( 'Categoría nueva de prueba', CompetitionPostType::categories(), true ) );
    $t->take_mails();

    // --- Marks of the athlete (criterion 2) ---
    wp_set_current_user( $a );
    $race = $t->competition( 'Triatlón & prueba «uno»', '2027-03-20', [ 'deadline' => '2027-03-10', 'location' => 'Motril' ] );
    $t->check( 'El nombre con «&» se conserva', 'Triatlón & prueba «uno»' === Competitions::get( $race )->name );
    $form = function ( int $user, array $data ) {
        return CalendarActions::run( $user, $data );
    };
    $t->check( 'Añadir con prioridad', 'success' === $form( $a, [ CalendarActions::FIELD => 'add', 'competition_id' => (string) $race, 'priority' => 'b' ] )[0] );
    $mark = Marks::find( $race, $a );
    $t->check( 'La marca es del deportista con prioridad B', 'athlete' === $mark->origin && 'B' === $mark->priority && $a === (int) $mark->created_by );
    $t->check( 'No se puede añadir dos veces', 'error' === $form( $a, [ CalendarActions::FIELD => 'add', 'competition_id' => (string) $race ] )[0] );
    $t->check( 'Cambiar la prioridad', 'success' === $form( $a, [ CalendarActions::FIELD => 'priority', 'mark_id' => $mark->id, 'priority' => 'C' ] )[0] && 'C' === Marks::get( (int) $mark->id )->priority );
    $t->check( 'Una prioridad inventada queda vacía', 'success' === $form( $a, [ CalendarActions::FIELD => 'priority', 'mark_id' => $mark->id, 'priority' => 'Z' ] )[0] && '' === Marks::get( (int) $mark->id )->priority );
    $t->check( 'Otro socio no puede cambiarla', 'error' === $form( $b, [ CalendarActions::FIELD => 'priority', 'mark_id' => $mark->id, 'priority' => 'A' ] )[0] && '' === Marks::get( (int) $mark->id )->priority );
    $t->check( 'Otro socio no puede quitarla', 'error' === $form( $b, [ CalendarActions::FIELD => 'remove', 'mark_id' => $mark->id ] )[0] && null !== Marks::get( (int) $mark->id ) );
    $t->check( 'Otro socio no puede confirmarla', 'error' === $form( $b, [ CalendarActions::FIELD => 'outcome', 'mark_id' => $mark->id, 'outcome' => 'hecha' ] )[0] );
    $t->check( 'Una acción desconocida da error', 'error' === $form( $a, [ CalendarActions::FIELD => 'otra' ] )[0] );
    $t->check( 'No se añade una competición que no existe ni un borrador', '' !== Marks::add_own( $a, 999999999, '' ) );
    $far = $t->competition( 'Prueba lejana', '2029-03-20' );
    $old = $t->competition( 'Prueba antigua', '2026-03-20' );
    $t->check( 'Solo se añade de esta temporada y la siguiente', '' !== Marks::add_own( $a, $far, '' ) && '' !== Marks::add_own( $a, $old, '' ) );

    // Nonce and member status, as the page checks them.
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/mi-cuenta/calendario/';
    $account = new CalendarAccount();
    $_POST = [ CalendarActions::FIELD => 'remove', 'mark_id' => $mark->id ];
    $_REQUEST = $_POST;
    $t->check( 'Sin nonce no se hace nada', '' !== $t->died( function () use ( $account ) { $account->handle(); } ) && null !== Marks::get( (int) $mark->id ) );
    $_REQUEST['_wpnonce'] = wp_create_nonce( CalendarActions::NONCE );
    $t->check( 'Con nonce se quita y vuelve a la misma página', false !== strpos( $t->redirected( function () use ( $account ) { $account->handle(); } ), '/mi-cuenta/calendario/' ) && null === Marks::get( (int) $mark->id ) );
    $_POST = [ CalendarActions::FIELD => 'add', 'competition_id' => $race ];
    wp_set_current_user( $left );
    $_REQUEST = $_POST + [ '_wpnonce' => wp_create_nonce( CalendarActions::NONCE ) ];
    $account->handle();
    $t->check( 'Un socio de baja no puede añadir', null === Marks::find( $race, $left ) );
    $_POST = [];
    $_REQUEST = [];
    $_SERVER['REQUEST_METHOD'] = 'GET';

    $menu = function ( int $user ) use ( $account ) {
        wp_set_current_user( $user );
        return isset( $account->add_menu_item( [ 'dashboard' => 'x', 'customer-logout' => 'y' ] )[ CalendarAccount::ENDPOINT ] );
    };
    $t->check( 'Pestaña: activo y congelado sí, baja no', $menu( $a ) && $menu( $b ) && false === $menu( $left ) );
    $t->check( 'La baja no ve el contenido aunque entre por la URL', '' === $t->output( function () use ( $account ) { $account->render(); } ) );
    $t->status( $b, CustomFields::STATUS_LEFT );
    $t->check( 'Al darse de baja pierde la pestaña y conserva sus marcas', false === $menu( $b ) && null !== Marks::find( $motril->id, $b ) );
    $t->check( '«Quién va» no cuenta a los de baja', [ $a ] === Marks::going( [ $motril->id ] )[ $motril->id ] );
    wp_set_current_user( $sport );
    Competitions::save( $motril->id, [ 'date' => '2027-04-25' ] );
    $t->check( 'Los de baja no reciben emails', 1 === count( $t->mails ) && [] === $t->mails_to( 'b' ) );
    $t->take_mails();
    $t->status( $b, CustomFields::STATUS_FROZEN );
    $t->check( 'Al volver recupera la pestaña', $menu( $b ) );

    // --- States (criteria 4 and 13) ---
    wp_set_current_user( $a );
    Marks::add_own( $a, $race, 'A' );
    $mark_id = (int) Marks::find( $race, $a )->id;
    $state = function ( int $id ) {
        return CalendarData::rows( [ Marks::get( $id ) ] )[0]['state'];
    };
    Clock::use_today( '2027-03-19' );
    $t->check( 'La víspera no se puede confirmar', '' !== Marks::set_own_outcome( $a, $mark_id, 'hecha' ) && MarkState::PENDING === $state( $mark_id ) );
    Clock::use_today( '2027-03-20' );
    $t->check( 'El mismo día sí', '' === Marks::set_own_outcome( $a, $mark_id, 'hecha' ) && MarkState::DONE === $state( $mark_id ) );
    $t->check( 'Queda quién la confirmó', $a === (int) Marks::get( $mark_id )->outcome_by );
    $t->check( 'Un valor inventado no entra', '' !== Marks::set_own_outcome( $a, $mark_id, 'otra' ) && 'hecha' === Marks::get( $mark_id )->outcome );
    $t->check( '«No la hice»', '' === Marks::set_own_outcome( $a, $mark_id, 'no_hecha' ) && MarkState::NOT_DONE === $state( $mark_id ) );
    Marks::set_own_outcome( $a, $mark_id, 'hecha' );

    wp_set_current_user( $sport );
    Clock::use_today( '2027-03-25' );
    $t->take_mails();
    Competitions::save( $race, [ 'date' => '2027-06-20' ] );
    $t->check( 'Aplazar a una fecha futura: vuelve a «Pendiente» y avisa', MarkState::PENDING === $state( $mark_id ) && null === Marks::get( $mark_id )->outcome_at && 1 === count( $t->take_mails() ) );
    $t->check( 'El cambio de la marca queda en el registro', 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::table( Schema::LOG ) . " WHERE entity = 'mark' AND entity_id = %d AND field = 'outcome' AND old_value = 'hecha' AND new_value = ''", $mark_id ) ) ); // phpcs:ignore
    Competitions::save( $race, [ 'location' => 'Otro sitio' ] );
    $t->check( 'Cambiar solo el lugar no envía emails', [] === $t->take_mails() );

    $december = $t->competition( 'Carrera de diciembre', '2027-12-27' );
    Clock::use_today( '2027-12-01' );
    wp_set_current_user( $a );
    Marks::add_own( $a, $december, '' );
    $december_mark = (int) Marks::find( $december, $a )->id;
    Clock::use_today( '2027-12-28' );
    $t->check( 'Al día siguiente sin marcar: «Sin confirmar»', MarkState::UNCONFIRMED === $state( $december_mark ) );
    Clock::use_today( '2028-01-31' );
    $t->check( '27 de diciembre: el 31 de enero ya no se confirma', '' !== Marks::set_own_outcome( $a, $december_mark, 'hecha' ) );
    Clock::use_today( '2028-01-30' );
    $t->check( '27 de diciembre: el 30 de enero todavía sí', '' === Marks::set_own_outcome( $a, $december_mark, 'hecha' ) );
    $t->check( 'Temporada pasada: no se quita ni se prioriza', '' !== Marks::remove_own( $a, $december_mark ) && '' !== Marks::set_own_priority( $a, $december_mark, 'A' ) );
    Clock::use_today( '2027-07-01' );
    $past = $t->competition( 'Prueba ya celebrada', '2027-05-02' );
    $t->check( 'Se puede añadir una ya pasada de esta temporada y marcarla hecha', '' === Marks::add_own( $a, $past, '' ) && '' === Marks::set_own_outcome( $a, (int) Marks::find( $past, $a )->id, 'hecha' ) );

    // --- Screens of the athlete ---
    $screen = function ( array $query, int $user ) {
        return ( new CalendarView( $user, $query ) )->render();
    };
    Clock::use_today( '2027-03-01' );
    $html = $screen( [], $a );
    $t->check( 'Lista: nombre escapado, estado, origen y cuadrícula', false !== strpos( $html, 'Triatlón &amp; prueba «uno»' ) && false !== strpos( $html, 'Pendiente' ) && false !== strpos( $html, '>Mía<' ) && false !== strpos( $html, 'sulayr-cal-grid' ) );
    $t->check( 'Vista solo lista y solo mes', false === strpos( $screen( [ 'vista' => 'lista' ], $a ), 'sulayr-cal-grid' ) && false === strpos( $screen( [ 'vista' => 'mes' ], $a ), 'sulayr-cal-list' ) );
    $june = $screen( [ 'vista' => 'mes', 'mes' => '2027-06', 'temporada' => '2027' ], $a );
    $t->check( 'Cuadrícula de junio con su competición', false !== strpos( $june, 'sulayr-cal-chip' ) && false !== stripos( $june, 'junio 2027' ) );
    $t->check( 'Temporada inventada: muestra la actual', false !== strpos( $screen( [ 'temporada' => '1999' ], $a ), 'Mis competiciones 2027' ) );
    $add = $screen( [ 'seccion' => 'anadir', 'temporada' => '2027' ], $a );
    $t->check( 'Añadir: las suyas salen como añadidas y las demás con botón', false !== strpos( $add, 'En tu calendario' ) && false !== strpos( $add, 'Añadir a mi calendario' ) );
    $found = $screen( [ 'seccion' => 'anadir', 'temporada' => '2027', 'buscar' => 'COMPROBACION DE ALMUNECAR' ], $a );
    $t->check( 'Añadir: busca sin acentos ni mayúsculas', 1 === substr_count( $found, '<article' ) && false !== strpos( $found, 'Almuñécar' ) );
    $t->check( 'Añadir: filtro por modalidad y mes', 1 === substr_count( $screen( [ 'seccion' => 'anadir', 'temporada' => '2027', 'modalidad' => 'acuatlon', 'mes' => '3', 'buscar' => 'comprobacion' ], $a ), '<article' ) );
    $sheet = $screen( [ 'competicion' => (string) $motril->id ], $b );
    $t->check( 'Ficha: «Quién va» con los dos nombres', false !== strpos( $sheet, 'Ana Calendario Uno' ) && false !== strpos( $sheet, 'Bea Calendario Dos' ) && false !== strpos( $sheet, 'Quién va (2)' ) );
    $t->check( 'Ficha: no enseña la prioridad de otros', false === strpos( $sheet, 'is-priority' ) );
    $t->check( 'Parámetros como array no rompen nada', false !== strpos( $screen( [ 'temporada' => [ 'x' ], 'competicion' => [ '1' ] ], $a ), 'sulayr-cal' ) );

    // --- wp-admin ---
    wp_set_current_user( $sport );
    set_current_screen( 'edit-' . CompetitionPostType::POST_TYPE );
    $t->check( 'Importar CSV: pantalla con el ejemplo', false !== strpos( $t->output( function () { ( new ImportPage() )->render(); } ), 'demo-competiciones-2027.csv' ) );
    $t->check( 'Ajustes: el gestor deportivo no entra', '' !== $t->died( function () { ( new SettingsPage() )->render(); } ) );
    wp_set_current_user( $member_manager );
    $t->check( 'Importar CSV: un gestor de socios no entra', '' !== $t->died( function () { ( new ImportPage() )->render(); } ) );
    $t->check( 'Aplicar la importación sin permiso no hace nada', '' !== $t->died( function () use ( $t ) { $t->post_form( 'sulayr_calendar_import_apply', [] ); } ) );
    wp_set_current_user( $admin );
    $t->check( 'Ajustes: el administrador sí', false !== strpos( $t->output( function () { ( new SettingsPage() )->render(); } ), 'Cambio de fecha' ) );
    $t->post_form( 'sulayr_calendar_save_settings', [ 'settings' => [ 'notice_days' => '7', 'section_service' => '0', 'categories' => "Circuito andaluz\nCategoría de ajustes", 'email_calendar_changed_subject' => 'Asunto {competicion}', 'email_calendar_changed_body' => '<p>Hola</p><script>alert(1)</script>' ] ] );
    $t->check( 'Ajustes: se guardan limpios', 7 === (int) \SulayrCompetition\Settings::get( 'notice_days' ) && 'Asunto {competicion}' === \SulayrCompetition\Settings::get( 'email_calendar_changed_subject' ) && false === strpos( \SulayrCompetition\Settings::get( 'email_calendar_changed_body' ), '<script' ) && in_array( 'Categoría de ajustes', CompetitionPostType::categories(), true ) );
    $t->post_form( 'sulayr_calendar_save_settings', [ 'settings' => [] ] );
    $t->check( 'Ajustes vacíos: vuelven los de por defecto', 5 === (int) \SulayrCompetition\Settings::get( 'notice_days' ) && false !== strpos( \SulayrCompetition\Settings::get( 'email_calendar_changed_subject' ), 'Cambio de fecha' ) );

    // Form of the competition, as post.php sends it.
    wp_set_current_user( $sport );
    $save = function ( int $id, string $title, array $fields, string $status = 'publish' ) {
        $_POST = wp_slash( [ 'post_ID' => (string) $id, 'sulayr_competition' => $fields, 'sulayr_competition_nonce' => wp_create_nonce( 'sulayr_competition_save_' . $id ) ] );
        wp_update_post( wp_slash( [ 'ID' => $id, 'post_title' => $title, 'post_status' => $status ] ) );
        $_POST = [];
    };
    $draft = wp_insert_post( [ 'post_type' => CompetitionPostType::POST_TYPE, 'post_status' => 'auto-draft', 'post_title' => 'Borrador' ] );
    $t->track_post( $draft );
    $save( $draft, 'Creada a mano', [ 'date' => '' ] );
    $t->check( 'Formulario: sin fecha queda en borrador', 'draft' === get_post_status( $draft ) );
    $save( $draft, 'Creada a mano', [ 'date' => '2027-08-10', 'deadline' => '2027-08-11' ] );
    $t->check( 'Formulario: un cierre posterior a la prueba no se guarda', 'draft' === get_post_status( $draft ) && '' === Competitions::get( $draft )->date );
    $save( $draft, 'Creada a mano', [ 'date' => '2027-08-10', 'deadline' => '2027-08-01', 'modality' => 'triatlon', 'categories' => [ 'Circuito andaluz', 'Inventada' ] ] );
    $c = Competitions::get( $draft );
    $t->check( 'Formulario: se publica con sus datos', $c->is_published() && '2027-08-10' === $c->date && [ 'Circuito andaluz' ] === array_values( $c->categories ) );
    wp_set_current_user( $a );
    Marks::add_own( $a, $draft, '' );
    $t->take_mails();
    $save( $draft, 'Pirata', [ 'date' => '2027-09-10' ] );
    $t->check( 'Formulario: un deportista no cambia los datos', '2027-08-10' === Competitions::get( $draft )->date );
    wp_set_current_user( $sport );
    $save( $draft, 'Creada a mano', [ 'date' => '2027-08-20', 'modality' => 'triatlon' ] );
    $t->check( 'Formulario: cambiar la fecha avisa una vez', 1 === count( $t->mails_to( 'a' ) ) );
    $save( $draft, '', [ 'date' => '2027-08-30' ] );
    $t->check( 'Formulario: con errores, la publicada no cambia', 'publish' === get_post_status( $draft ) && 'Creada a mano' === Competitions::get( $draft )->name && '2027-08-20' === Competitions::get( $draft )->date );
    $save( $draft, 'Creada a mano', [ 'date' => '2027-08-20' ], 'draft' );
    $t->check( 'Formulario: con marcas no puede volver a borrador', 'publish' === get_post_status( $draft ) );

    // Deleting (K43).
    $t->check( 'Con marcas: ni permiso ni borrado', false === current_user_can( 'delete_post', $draft ) && ! wp_trash_post( $draft ) && ! wp_delete_post( $draft, true ) && null !== Competitions::get( $draft ) );
    $t->check( 'Sin marcas: se puede borrar', current_user_can( 'delete_post', $far ) && false !== wp_delete_post( $far, true ) );
    $box = $t->output( function () use ( $draft ) { ( new CompetitionAdmin() )->render_data( get_post( $draft ) ); } );
    $t->check( 'Formulario: se pinta con sus datos', false !== strpos( $box, '2027-08-20' ) && false !== strpos( $box, 'Cancelar competición' ) );

    // --- Privacy and dependency (criterion 12) ---
    do_action( 'sulayr_member_anonymize', $b );
    $t->check( 'sulayr_member_anonymize borra sus marcas', [] === Marks::for_user( $b ) && [] !== Marks::for_user( $a ) );
    $t->check( 'El club está listo, y sin él solo hay un aviso', Plugin::club_is_ready() && false !== strpos( $t->output( function () use ( $admin ) { wp_set_current_user( $admin ); Plugin::render_missing_club_notice(); } ), 'necesita el plugin Club Triatlon Sulayr' ) );
} );

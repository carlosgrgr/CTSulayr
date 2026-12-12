<?php
/**
 * Phase 2 with WordPress: assignments, season objectives, marks of a competition, log and cancellation. Local only.
 *
 *   wp eval-file wp-content/plugins/sulayr-competition/tests/wp/check-phase-2.php
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServicePostType;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use SulayrCompetition\Admin\AssignPage;
use SulayrCompetition\Admin\LogPage;
use SulayrCompetition\Admin\MarksPage;
use SulayrCompetition\Admin\ObjectivesPage;
use SulayrCompetition\Calc\MarkState;
use SulayrCompetition\CalendarData;
use SulayrCompetition\Clock;
use SulayrCompetition\Competitions;
use SulayrCompetition\Front\CalendarActions;
use SulayrCompetition\Front\CalendarView;
use SulayrCompetition\Log;
use SulayrCompetition\Marks;
use SulayrCompetition\Roles;
use SulayrCompetition\Roster;
use SulayrCompetition\Settings;

require __DIR__ . '/lib.php';

( new CalendarChecks() )->run( function ( CalendarChecks $t ) {
    global $wpdb;

    $assign_page = new AssignPage();
    $marks_page = new MarksPage();
    $objectives = new ObjectivesPage();
    $log_page = new LogPage();

    Clock::use_today( '2027-03-01' );
    wp_set_current_user( $t->admin() );
    $a = $t->athlete( 'a', 'Ana', 'Objetivo Uno' );
    $b = $t->athlete( 'b', 'Bea', 'Objetivo Dos' );
    $left = $t->athlete( 'left', 'Leo', 'Objetivo Baja', CustomFields::STATUS_LEFT );
    $sport = $t->athlete( 'sport', 'Sara', 'Objetivo Gestora' );
    get_userdata( $sport )->add_role( Roles::ROLE );
    $race = $t->competition( 'Prueba <b>asignada</b> & más', '2027-04-11' );
    $other = $t->competition( 'Otra prueba', '2027-05-16' );

    $assign = function ( int $competition, array $users, array $new = [], array $mark = [] ) use ( $t ) {
        return $t->post_form( 'sulayr_calendar_assign', [ 'competicion' => (string) $competition, 'users' => $users, 'new' => $new + [ 'type' => 'objetivo', 'priority' => '', 'note' => '' ], 'mark' => $mark ] );
    };
    $fields = function ( string $type, string $priority, string $note, array $extra = [] ) {
        return $extra + [ 'type' => $type, 'priority' => $priority, 'note' => $note ];
    };

    // --- Permissions ---
    wp_set_current_user( $a );
    Marks::add_own( $a, $race, 'B' );
    $mark_id = (int) Marks::find( $race, $a )->id;
    $t->check( 'Un deportista no puede asignar', '' !== $t->died( function () use ( $assign, $race, $b ) { $assign( $race, [ (string) $b ] ); } ) && null === Marks::find( $race, $b ) );
    foreach ( [ 'Asignar' => $assign_page, 'Ficha' => $marks_page, 'Objetivos' => $objectives, 'Registro' => $log_page ] as $name => $page ) {
        $t->check( "{$name}: un deportista no entra", '' !== $t->died( function () use ( $page ) { $page->render(); } ) );
    }
    wp_set_current_user( $sport );
    $_POST = [ 'competicion' => $race, 'users' => [ $b ] ];
    $_REQUEST = $_POST;
    $t->check( 'Asignar sin nonce no hace nada', '' !== $t->died( function () { do_action( 'admin_post_sulayr_calendar_assign' ); } ) && null === Marks::find( $race, $b ) );
    $_POST = [];
    $_REQUEST = [];

    // --- Assign (criterion 3, K14, K37 a) ---
    $t->take_mails();
    $url = $assign( $race, [ (string) $a, (string) $b, (string) $left ], [ 'type' => 'objetivo', 'priority' => 'A', 'note' => 'Prima <i>50</i> €' ] );
    $mark = Marks::get( $mark_id );
    $t->check( 'Asignar vuelve a la pantalla', false !== strpos( $url, AssignPage::SLUG ) );
    $t->check( 'La marca del deportista pasa a ser del club y guarda su prioridad', 'club' === $mark->origin && 'objetivo' === $mark->club_type && 'A' === $mark->priority && 'B' === $mark->athlete_priority && 1 === (int) $mark->athlete_had_mark );
    $t->check( 'Al que no la tenía se le crea', 'club' === ( Marks::find( $race, $b )->origin ?? '' ) && 0 === (int) Marks::find( $race, $b )->athlete_had_mark );
    $t->check( 'A un socio de baja no se le asigna', null === Marks::find( $race, $left ) );
    $t->check( 'Un email por socio', 2 === count( $t->mails ) && 1 === count( $t->mails_to( 'a' ) ) && 1 === count( $t->mails_to( 'b' ) ) );
    $body = $t->mails_to( 'a' )[0]['message'] ?? '';
    $t->check( 'Email: competición escapada, tipo, prioridad y nota', false !== strpos( $body, 'Prueba &lt;b&gt;asignada' ) || false !== strpos( $body, 'Prueba asignada &amp; más' ), substr( $body, 0, 1500 ) );
    $t->check( 'Email: detalle de la asignación', false !== strpos( $body, 'añadida, Objetivo, prioridad A' ) && false !== strpos( $body, '11/04/2027' ) && false === strpos( $body, '{cambios' ) );
    $t->take_mails();

    $run = function ( int $user, array $data ) {
        return CalendarActions::run( $user, $data )[0];
    };
    wp_set_current_user( $a );
    $t->check( 'El deportista no puede quitar una marca del club', 'error' === $run( $a, [ CalendarActions::FIELD => 'remove', 'mark_id' => $mark_id ] ) && null !== Marks::get( $mark_id ) );
    $t->check( 'El deportista no puede cambiar su prioridad', 'error' === $run( $a, [ CalendarActions::FIELD => 'priority', 'mark_id' => $mark_id, 'priority' => 'C' ] ) && 'A' === Marks::get( $mark_id )->priority );
    $html = ( new CalendarView( $a, [] ) )->render();
    $t->check( 'El deportista ve «Club · Objetivo» y la nota, sin botón de quitar', false !== strpos( $html, 'Club · Objetivo' ) && false !== strpos( $html, 'Nota del club' ) && false === strpos( $html, 'Quitar de mi calendario' ) );
    $sheet = ( new CalendarView( $b, [ 'competicion' => (string) $race ] ) )->render();
    $t->check( '«Quién va» muestra a los del club sin tipo, prioridad ni nota ajenos', false !== strpos( $sheet, 'Ana Objetivo Uno' ) && 1 === substr_count( $sheet, 'Club · Objetivo' ) && 1 === substr_count( $sheet, 'Nota del club' ) );

    wp_set_current_user( $sport );
    $url = $assign( $race, [], [], [ $mark_id => $fields( 'objetivo', 'A', 'Solo cambia la nota' ) ] );
    $t->check( 'Cambiar solo la nota no envía email', 'Solo cambia la nota' === Marks::get( $mark_id )->note && [] === $t->take_mails() );
    $assign( $race, [], [], [ $mark_id => $fields( 'pactada', 'C', 'Solo cambia la nota' ) ] );
    $t->check( 'Cambiar tipo y prioridad envía un email', 'pactada' === Marks::get( $mark_id )->club_type && 1 === count( $t->mails ) && false !== strpos( $t->mails[0]['message'], 'cambiada, Pactada, prioridad C' ) );
    $t->take_mails();
    $assign( $race, [], [], [ $mark_id => $fields( 'pactada', 'C', 'Solo cambia la nota' ) ] );
    $t->check( 'Guardar sin cambios no envía nada', [] === $t->take_mails() );
    $t->check( 'Cambiar una del club no toca lo guardado del deportista', 'B' === Marks::get( $mark_id )->athlete_priority );

    $foreign = (int) Marks::find( $race, $b )->id;
    $assign( $other, [], [], [ $foreign => $fields( 'pactada', 'C', 'x', [ 'remove' => '1' ] ) ] );
    $t->check( 'No se tocan marcas de otra competición', 'objetivo' === Marks::get( $foreign )->club_type && [] === $t->take_mails() );

    $assign( $race, [], [], [ $mark_id => $fields( 'pactada', 'C', '', [ 'remove' => '1' ] ), $foreign => $fields( 'objetivo', 'A', '', [ 'remove' => '1' ] ) ] );
    $mark = Marks::get( $mark_id );
    $t->check( 'Al quitarla el club vuelve a ser del deportista con su prioridad', 'athlete' === $mark->origin && 'B' === $mark->priority && '' === $mark->note && '' === $mark->club_type && 0 === (int) $mark->athlete_had_mark );
    $t->check( 'Si no la tenía antes, desaparece', null === Marks::get( $foreign ) );
    $t->check( 'Quitar también avisa', 1 === count( $t->mails_to( 'a' ) ) && 1 === count( $t->mails_to( 'b' ) ) && false !== strpos( $t->mails_to( 'b' )[0]['message'], 'quitada' ) );
    $t->take_mails();

    // --- Section of competition (K39) ---
    $service = wp_insert_post( [ 'post_type' => ServicePostType::POST_TYPE_NAME, 'post_status' => 'publish', 'post_title' => 'Servicio de prueba del calendario' ] );
    $t->on_clean( function () use ( $service, $wpdb ) {
        $wpdb->delete( MembersSchema::table( MembersSchema::SERVICES ), [ 'service_id' => $service ] );
        wp_delete_post( $service, true );
    } );
    Settings::save( [ 'section_service' => $service ] );
    foreach ( [ [ $a, '2027-01-01', null ], [ $b, '2026-01-01', '2027-02-28' ], [ $left, '2027-01-01', null ] ] as list( $user, $start, $end ) ) {
        $wpdb->insert( MembersSchema::table( MembersSchema::SERVICES ), [ 'user_id' => $user, 'service_id' => $service, 'start_date' => $start, 'end_date' => $end, 'created_at' => Clock::now() ] );
    }
    $t->check( 'La sección son los socios con el servicio vigente', [ $a ] === array_keys( Roster::section() ), array_keys( Roster::section() ) );
    $t->check( 'Asignar sin competición: error', '' !== $t->died( function () use ( $assign_page ) { $assign_page->render(); } ) );
    $_REQUEST = [ 'competicion' => (string) $race ];
    $page = $t->output( function () use ( $assign_page ) { $assign_page->render(); } );
    $t->check( 'Asignar: por defecto solo la sección', false !== strpos( $page, 'Ana Objetivo Uno' ) && false === strpos( $page, 'Bea Objetivo Dos' ) && false !== strpos( $page, 'ya la tiene en su calendario' ) );
    $page = $t->output( function () use ( $assign_page ) { $assign_page->render(); }, [ 'todos' => '1' ] );
    $t->check( 'Asignar: «Ver todos los socios»', false !== strpos( $page, 'Bea Objetivo Dos' ) && false === strpos( $page, 'Leo Objetivo Baja' ) );

    Settings::save( [ 'section_service' => 999999999 ] );
    $t->check( 'Si el servicio elegido ya no existe, salen todos', isset( Roster::section()[ $b ] ) );
    Settings::save( [ 'section_service' => $service ] );

    // --- Objectives (K40, K41) ---
    $save = function ( int $user, array $data ) use ( $t ) {
        return $t->post_form( 'sulayr_calendar_save_athlete', $data + [ 'deportista' => (string) $user, 'temporada' => '2027' ] );
    };
    $t->take_mails();
    $save( $a, [ 'competitions' => [ (string) $race, (string) $other ], 'new' => [ 'type' => 'objetivo', 'priority' => 'A', 'note' => '' ] ] );
    $t->check( 'Desde el deportista: varias marcas y un solo email con todas', 2 === count( CalendarData::club_only( CalendarData::season( $a, 2027 ) ) ) && 1 === count( $t->mails ) && 2 === substr_count( $t->mails[0]['message'], 'añadida, Objetivo' ) );
    $t->take_mails();
    Clock::use_today( '2027-04-20' );
    $save( $a, [ 'mark' => [ $mark_id => $fields( 'objetivo', 'A', '', [ 'outcome' => 'hecha' ] ) ] ] );
    $t->check( 'Un gestor marca «Hecha»', 'hecha' === Marks::get( $mark_id )->outcome && $sport === (int) Marks::get( $mark_id )->outcome_by && [] === $t->take_mails() );
    $t->check( 'Al deportista le sale «Confirmada por el club»', false !== strpos( ( new CalendarView( $a, [] ) )->render(), 'Confirmada por el club' ) );
    $future = (int) Marks::find( $other, $a )->id;
    $save( $a, [ 'mark' => [ $future => $fields( 'objetivo', 'A', '', [ 'outcome' => 'hecha' ] ) ] ] );
    $t->check( 'Un gestor tampoco puede confirmar una futura', '' === Marks::get( $future )->outcome );
    $list = $t->output( function () use ( $objectives ) { $objectives->render(); }, [ 'temporada' => '2027' ] );
    $t->check( 'Lista: la sección, con sus totales', 1 === preg_match( '#Ana Objetivo Uno</strong></a></td><td>2</td><td>1</td><td>0</td><td>1</td><td>0</td>#', $list ) && false === strpos( $list, 'Bea Objetivo Dos' ), wp_strip_all_tags( $list ) );
    $t->check( 'Lista: se ordena por columnas, en edit.php', false !== strpos( $list, 'edit.php?post_type=sulayr_competition' ) && false !== strpos( $list, 'orden=hechas' ) && false === strpos( $list, 'admin.php?post_type' ) );
    $page = $t->output( function () use ( $objectives ) { $objectives->render(); }, [ 'temporada' => '2027', 'deportista' => (string) $a ] );
    $t->check( 'Pantalla del deportista con su temporada', false !== strpos( $page, 'Otra prueba' ) && false !== strpos( $page, 'mark[' . $mark_id . '][remove]' ) );

    // --- Marks of a competition (K42) ---
    $_REQUEST = [ 'competicion' => (string) $race ];
    $page = $t->output( function () use ( $marks_page ) { $marks_page->render(); } );
    $t->check( 'Ficha: deportista, origen, tipo y estado, con el nombre escapado', false !== strpos( $page, 'Ana Objetivo Uno' ) && false !== strpos( $page, 'Del club' ) && false !== strpos( $page, 'Hecha' ) && false === strpos( $page, '<b>asignada' ) );
    $t->post_form( 'sulayr_calendar_save_outcomes', [ 'competicion' => (string) $race, 'mark' => [ $mark_id => [ 'outcome' => 'no_hecha' ] ] ] );
    $t->check( 'Ficha: guardar «No la hice» no cambia lo demás', 'no_hecha' === Marks::get( $mark_id )->outcome && 'club' === Marks::get( $mark_id )->origin && 'A' === Marks::get( $mark_id )->priority );

    // --- Log (K9) ---
    $entries = Log::query( [ 'user_id' => $a ] );
    $t->check( 'Registro: origen, tipo, prioridad, nota y resultado', [] === array_diff( [ 'created', 'origin', 'club_type', 'priority', 'note', 'outcome' ], array_column( $entries['rows'], 'field' ) ), array_count_values( array_column( $entries['rows'], 'field' ) ) );
    $t->check( 'Registro: filtro por autor', [] === array_diff( array_column( Log::query( [ 'author_id' => $sport, 'user_id' => $a ] )['rows'], 'author_id' ), [ (string) $sport ] ) );
    $page = $t->output( function () use ( $log_page ) { $log_page->render(); }, [ 'deportista' => (string) $a ] );
    $t->check( 'Registro: pantalla filtrada, sin las de otros socios', false !== strpos( $page, 'Del club' ) && false !== strpos( $page, 'Ana Objetivo Uno</td>' ) && false === strpos( $page, 'Bea Objetivo Dos</td>' ) );

    // --- Cancel (criterion 8, K22, K43) ---
    $t->take_mails();
    Competitions::save( $other, [ 'cancelled' => true ] );
    $t->check( 'Cancelar avisa a quien la tiene', 1 === count( $t->mails ) && false !== strpos( $t->mails[0]['subject'], 'Cancelada: Otra prueba' ) );
    $t->take_mails();
    $row = CalendarData::rows( [ Marks::get( $future ) ] )[0];
    $t->check( 'Sale tachada y no cuenta', MarkState::CANCELLED === $row['state'] && 0 === CalendarData::totals( [ $row ] )['total'] && false !== strpos( ( new CalendarView( $a, [] ) )->render(), 'is-cancelled' ) );
    Competitions::save( $other, [ 'cancelled' => true, 'location' => 'Otro lugar' ] );
    Competitions::save( $other, [ 'date' => '2027-05-30' ] );
    $t->check( 'Tocar una ya cancelada no avisa otra vez', [] === $t->take_mails() );
    Clock::use_today( '2027-06-01' );
    wp_set_current_user( $a );
    $t->check( 'Una cancelada no se puede marcar como hecha ni añadir', '' !== Marks::set_own_outcome( $a, $future, 'hecha' ) && '' !== Marks::add_own( $b, $other, '' ) );
    $t->check( 'Una cancelada con marcas no se puede borrar', ! wp_delete_post( $other, true ) );
    wp_set_current_user( $sport );
    $assign( $other, [ (string) $b ] );
    $t->check( 'Una cancelada no se asigna a nadie más', null === Marks::find( $other, $b ) );
    Clock::use_today( '2028-03-01' );
    $assign( $race, [ (string) $b ] );
    $t->check( 'Tampoco una de una temporada pasada', null === Marks::find( $race, $b ) );
} );

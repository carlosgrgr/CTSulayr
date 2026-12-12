<?php
/**
 * Phase 4 with WordPress: link with the ranking, results in the calendar and result email. Local only.
 *
 * It saves through the form of the ranking (CompetitionEditPage::handle_save()), as a manager does.
 *
 *   wp eval-file wp-content/plugins/sulayr-competition/tests/wp/check-phase-4.php
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\MemberRoles;
use ClubTriatlonSulayr\Modules\Ranking\Admin\CompetitionEditPage;
use ClubTriatlonSulayr\Modules\Ranking\Competitions as RankingCompetitions;
use ClubTriatlonSulayr\Modules\Ranking\Database\RankingSchema;
use ClubTriatlonSulayr\Modules\Ranking\RankingService;
use SulayrCompetition\Admin\CompetitionAdmin;
use SulayrCompetition\Admin\MarksPage;
use SulayrCompetition\Admin\Menu;
use SulayrCompetition\Calc\MarkState;
use SulayrCompetition\CalendarData;
use SulayrCompetition\Clock;
use SulayrCompetition\Competitions;
use SulayrCompetition\DailyTask;
use SulayrCompetition\Front\CalendarView;
use SulayrCompetition\IcsFeed;
use SulayrCompetition\Marks;
use SulayrCompetition\Roles;

require __DIR__ . '/lib.php';

( new CalendarChecks() )->run( function ( CalendarChecks $t ) {
    global $wpdb;

    $log_table = RankingSchema::table( RankingSchema::LOG );
    $ranking_table = RankingSchema::table( RankingSchema::COMPETITIONS );
    $ranking_log = (int) $wpdb->get_var( "SELECT COALESCE( MAX( id ), 0 ) FROM {$log_table}" ); // phpcs:ignore
    $ranking_max = (int) $wpdb->get_var( "SELECT COALESCE( MAX( id ), 0 ) FROM {$ranking_table}" ); // phpcs:ignore
    $last_run = get_option( DailyTask::LAST_RUN_OPTION );
    $t->on_clean( function () use ( $wpdb, $log_table, $ranking_table, $ranking_log, $ranking_max, $last_run ) {
        foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$ranking_table} WHERE id > %d", $ranking_max ) ) as $id ) { // phpcs:ignore
            RankingCompetitions::delete( (int) $id );
        }
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$log_table} WHERE id > %d", $ranking_log ) ); // phpcs:ignore
        RankingService::bump_cache();
        false === $last_run ? delete_option( DailyTask::LAST_RUN_OPTION ) : update_option( DailyTask::LAST_RUN_OPTION, $last_run, false );
    } );

    $edit = new CompetitionEditPage();
    $admin = $t->admin();
    wp_set_current_user( $admin );
    $today = current_time( 'Y-m-d' );
    $season = (int) substr( $today, 0, 4 );
    $ana = $t->athlete( 'ana', 'Ana', 'Ranking Uno' );
    $ben = $t->athlete( 'ben', 'Ben', 'Ranking Dos' );
    $cai = $t->athlete( 'cai', 'Cai', 'Ranking Tres' );
    $dan = $t->athlete( 'dan', 'Dan', 'Ranking Cuatro' );
    $lea = $t->athlete( 'lea', 'Lea', 'Ranking Baja' );

    $race = $t->competition( 'Triatlón de Villaprueba', $today, [ 'modality' => 'triatlon', 'distance' => 'sprint' ] );
    $relay = $t->competition( 'Triatlón de Villaprueba (relevos)', $today, [ 'modality' => 'triatlon', 'distance' => 'supersprint' ] );
    $next_year = $t->competition( 'Triatlón de Villaprueba', ( $season + 1 ) . '-06-01' );
    $marks = [];
    foreach ( [ 'ana' => $ana, 'ben' => $ben, 'cai' => $cai, 'lea' => $lea ] as $name => $user ) {
        wp_set_current_user( $user );
        Marks::add_own( $user, $race, '' );
        $marks[ $name ] = (int) Marks::find( $race, $user )->id;
    }
    Marks::set_own_outcome( $ana, $marks['ana'], 'no_hecha' );
    Marks::set_own_outcome( $cai, $marks['cai'], 'hecha' );
    wp_set_current_user( $admin );

    // --- Drop-down (K28, spec 9.1) ---
    $form = function ( array $data ) use ( $t ) {
        return $t->output( function () use ( $data ) { do_action( 'sulayr_ranking_competition_form', (object) $data ); } );
    };
    $selected = function ( string $html ) {
        return 1 === preg_match( '/<option value="(\d+)" selected/', $html, $m ) ? (int) $m[1] : 0;
    };
    $base = [ 'name' => 'TRIATLON VILLAPRUEBA', 'race_date' => $today, 'modality' => 'triatlon', 'distance' => 'sprint' ];
    $html = $form( $base );
    $t->check( 'Propone la de la misma fecha, nombre parecido, modalidad y distancia', $race === $selected( $html ) && false !== strpos( $html, 'Propuesta porque' ) );
    $t->check( 'Solo salen las de la misma temporada', false !== strpos( $html, 'value="' . $relay . '"' ) && false === strpos( $html, 'value="' . $next_year . '"' ) );
    $t->check( 'Con un nombre distinto no propone nada', 0 === $selected( $form( [ 'name' => 'Acuabike Otra Cosa' ] + $base ) ) );
    $t->check( 'Con otra fecha tampoco', 0 === $selected( $form( [ 'race_date' => $season . '-01-01' ] + $base ) ) );
    Competitions::save( $relay, [ 'distance' => '' ] );
    $t->check( 'Con dos parecidas no elige ninguna', 0 === $selected( $form( $base ) ) );
    Competitions::save( $relay, [ 'distance' => 'supersprint' ] );
    $t->check( 'Tras un error de validación conserva lo elegido', 0 === $selected( $form( $base + [ 'calendar_id' => '0' ] ) ) && $relay === $selected( $form( $base + [ 'calendar_id' => (string) $relay ] ) ) );
    $_GET = [];
    $page = $t->output( function () use ( $edit ) { $edit->render(); } );
    $t->check( 'El desplegable sale en «Añadir competición» del ranking, dentro del formulario', strpos( $page, 'competition[calendar_id]' ) > strpos( $page, 'sulayr-ranking-form' ) && strpos( $page, 'competition[calendar_id]' ) < strpos( $page, 'class="submit"' ) );

    // --- Save through the form of the ranking ---
    $fired = [];
    add_action( 'sulayr_ranking_competition_saved', function ( $id ) use ( &$fired ) { $fired[] = [ 'saved', $id ]; }, 1 );
    add_action( 'sulayr_ranking_results_saved', function ( $id ) use ( &$fired, $wpdb, $ranking_table ) {
        // Another connection only sees what is committed.
        $other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
        $fired[] = [ 'results', $id, $other->get_var( $other->prepare( "SELECT status FROM {$ranking_table} WHERE id = %d", $id ) ) ]; // phpcs:ignore
        $other->close();
    }, 1 );
    $result = function ( int $user, string $status, string $position = '' ) {
        return [ 'user_id' => (string) $user, 'status' => $status, 'time' => 'finalizado' === $status ? '1:12:00' : '', 'race_category' => 'SNM', 'position_sex' => $position, 'position_age_group' => '' !== $position ? '3' : '' ];
    };
    $references = [
        [ 'scope' => 'absoluta', 'sex' => 'm', 'winner_time' => '1:00:00', 'participants' => '40' ],
        [ 'scope' => 'grupo', 'sex' => 'm', 'age_group' => 'senior', 'winner_time' => '1:00:00' ],
    ];
    $save = function ( int $id, string $do, array $results, $calendar_id ) use ( $t, &$fired, $base, $references ) {
        $fired = [];
        $t->take_mails();
        $competition = $base + [ 'location' => 'Villaprueba', 'format' => 'individual', 'notes' => '', 'interest_bonus' => '0', 'interest_label' => '' ];
        if ( null !== $calendar_id ) {
            $competition['calendar_id'] = (string) $calendar_id;
        }
        $url = $t->post_form( 'sulayr_ranking_save_competition', [ 'id' => (string) $id, 'do' => $do, 'competition' => $competition, 'references' => $references, 'results' => $results ], 'sulayr_ranking_save_competition_' . $id );
        return 1 === preg_match( '/[?&]id=(\d+)/', $url, $m ) ? (int) $m[1] : 0;
    };
    $row = function ( string $name ) use ( $marks ) {
        return CalendarData::rows( [ Marks::get( $marks[ $name ] ) ] )[0];
    };
    $results = [ $result( $ana, 'finalizado', '12' ), $result( $ben, 'dnf' ), $result( $lea, 'finalizado', '20' ) ];

    $ranking_id = $save( 0, 'save', $results, $race );
    $t->check( 'Guardar en borrador crea la del ranking y la enlaza', $ranking_id > 0 && $ranking_id === Competitions::get( $race )->ranking_id, [ $ranking_id, \ClubTriatlonSulayr\Modules\Ranking\Admin\Notices::take_state()['errors'] ?? null ] );
    $t->check( 'Los dos ganchos, en orden y con los datos ya confirmados', [ [ 'saved', $ranking_id ], [ 'results', $ranking_id, 'borrador' ] ] === $fired, $fired );
    $t->check( 'En borrador no hay emails ni resultados en el calendario', [] === $t->mails && MarkState::NOT_DONE === $row( 'ana' )['state'] );

    // The ranking keeps the results of who leaves the club.
    $t->status( $lea, CustomFields::STATUS_LEFT );

    // A save that fails: nothing is sent.
    $break = function ( $query ) {
        return 0 === strpos( $query, 'UPDATE' ) && false !== strpos( $query, RankingSchema::RESULTS ) ? 'UPDATE tabla_que_no_existe SET x = 1' : $query;
    };
    add_filter( 'query', $break );
    $wpdb->suppress_errors( true );
    $save( $ranking_id, 'publish', [ $result( $ana, 'finalizado', '15' ), $result( $ben, 'dnf' ), $result( $lea, 'finalizado', '20' ) ], 0 );
    $wpdb->suppress_errors( false );
    remove_filter( 'query', $break );
    $t->check( 'Si el guardado falla: ni ganchos, ni email, ni cambia el enlace', [] === $fired && [] === $t->mails && $ranking_id === Competitions::get( $race )->ranking_id && 'borrador' === RankingCompetitions::get( $ranking_id )->status, $fired );
    delete_transient( 'sulayr_ranking_form_' . $admin );

    // --- Publish (criteria 5 and 6) ---
    $t->mail_result = false;
    $save( $ranking_id, 'publish', $results, $race );
    $t->mail_result = true;
    $t->check( 'Publicada', 'publicada' === RankingCompetitions::get( $ranking_id )->status && 'publicada' === ( $fired[1][2] ?? '' ), $fired );
    $t->check( 'Si el email falla queda pendiente', null === Marks::get( $marks['ana'] )->result_notice_at );
    $t->take_mails();
    wp_set_current_user( 0 );
    $sent = DailyTask::run()['result'];
    $t->check( 'La tarea diaria envía los que fallaron, una vez', 2 === $sent && 1 === count( $t->mails_to( 'ana' ) ) && 1 === count( $t->mails_to( 'ben' ) ) && 0 === DailyTask::run()['result'], $sent );
    $mail = $t->mails_to( 'ana' )[0] ?? [ 'subject' => '', 'message' => '' ];
    $t->check( 'Email: posición, puntos y enlace al ranking', false !== strpos( $mail['message'], '12.º' ) && false !== strpos( $mail['message'], 'puntos' ) && false !== strpos( $mail['message'], 'ranking-interno' ) && false !== strpos( $mail['subject'], 'Villaprueba' ) );
    $t->check( 'Email: siglas', false !== strpos( $t->mails_to( 'ben' )[0]['message'] ?? '', 'DNF' ) );
    $t->check( 'Sin resultado o de baja no hay email', [] === $t->mails_to( 'cai' ) && [] === $t->mails_to( 'lea' ) );

    $t->check( 'El resultado manda sobre lo marcado a mano', MarkState::DONE === $row( 'ana' )['state'] && $row( 'ana' )['has_result'] && 'no_hecha' === $row( 'ana' )['mark']->outcome );
    $t->check( 'DNF en rojo con sus siglas', MarkState::DNF === $row( 'ben' )['state'] && MarkState::TONE_BAD === $row( 'ben' )['tone'] );
    $t->check( 'Quien no sale en los resultados conserva su estado', MarkState::DONE === $row( 'cai' )['state'] && false === $row( 'cai' )['has_result'] );
    wp_set_current_user( $ana );
    $t->check( 'Con resultado ya no se puede marcar a mano', '' !== Marks::set_own_outcome( $ana, $marks['ana'], 'hecha' ) );
    $html = ( new CalendarView( $ana, [] ) )->render();
    $t->check( 'Pantalla: posición y puntos, sin «La hice»', false !== strpos( $html, '12.º · 3.º en su grupo de edad' ) && false === strpos( $html, 'value="no_hecha"' ) );

    $t->check( 'iCal: posición y puntos, o las siglas', 1 === preg_match( '/SUMMARY:✔ .*12\.º · [\d.]+\\\\,\d\d pts/u', str_replace( "\r\n ", '', IcsFeed::content( $ana ) ) ) && false !== strpos( str_replace( "\r\n ", '', IcsFeed::content( $ben ) ), ' · DNF' ) );

    // --- Corrections ---
    wp_set_current_user( $admin );
    $save( $ranking_id, 'save', [ $result( $ana, 'dsq' ), $result( $ben, 'finalizado', '30' ), $result( $lea, 'finalizado', '20' ) ], null );
    $t->check( 'Una corrección se ve al momento y no reenvía el email', MarkState::DSQ === $row( 'ana' )['state'] && MarkState::DONE === $row( 'ben' )['state'] && [] === $t->mails );
    $t->check( 'Sin el campo del calendario el enlace no cambia', $ranking_id === Competitions::get( $race )->ranking_id );
    $fired = [];
    RankingService::recalculate_competition( $ranking_id );
    $t->check( 'Recalcular no lanza los ganchos', [] === $fired );

    // --- Nobody gets it with the results already published (K37 c) ---
    wp_set_current_user( $dan );
    Marks::add_own( $dan, $race, '' );
    $t->check( 'Al apuntarse con resultados publicados, el aviso queda como enviado', null !== Marks::find( $race, $dan )->result_notice_at );
    wp_set_current_user( $ana );
    Marks::remove_own( $ana, $marks['ana'] );
    wp_set_current_user( $admin );
    $with_dan = [ $result( $ana, 'finalizado', '12' ), $result( $ben, 'dnf' ), $result( $dan, 'finalizado', '9' ) ];
    $save( $ranking_id, 'unpublish', $with_dan, $race );
    $t->check( 'De vuelta a borrador, el calendario deja de usar el resultado', false === $row( 'ben' )['has_result'] );
    wp_set_current_user( $ana );
    Marks::add_own( $ana, $race, '' );
    $marks['ana'] = (int) Marks::find( $race, $ana )->id;
    wp_set_current_user( $admin );
    $save( $ranking_id, 'publish', $with_dan, $race );
    $t->check( 'Publicar otra vez no repite ningún email, ni al quitar la marca y volver a ponerla', [] === $t->mails && null !== Marks::get( $marks['ana'] )->result_notice_at );

    // Linked later: the ones who had it before the results get the email; the ones who added it after, no.
    $late = $t->competition( 'Prueba enlazada tarde', $today );
    wp_set_current_user( $ben );
    Marks::add_own( $ben, $late, '' );
    Marks::add_own( $cai, $late, '' );
    $published = $wpdb->get_var( $wpdb->prepare( "SELECT MAX( created_at ) FROM {$log_table} WHERE competition_id = %d AND field = 'publicar'", $ranking_id ) ); // phpcs:ignore
    $wpdb->update( $wpdb->prefix . 'sulayr_competition_marks', [ 'created_at' => gmdate( 'Y-m-d H:i:s', strtotime( $published ) - 3600 ) ], [ 'id' => (int) Marks::find( $late, $ben )->id ] );
    $wpdb->update( $wpdb->prefix . 'sulayr_competition_marks', [ 'created_at' => gmdate( 'Y-m-d H:i:s', strtotime( $published ) + 60 ) ], [ 'id' => (int) Marks::find( $late, $cai )->id ] );
    wp_set_current_user( $admin );
    $save( $ranking_id, 'save', [ $result( $cai, 'finalizado', '5' ), $result( $ben, 'dnf' ) ], $late );
    $t->check( 'Cambiar el enlace lo quita de la anterior', 0 === Competitions::get( $race )->ranking_id && $ranking_id === Competitions::get( $late )->ranking_id );
    $t->check( 'Enlazada tarde: solo avisa a quien la tenía antes de publicarse', 1 === count( $t->mails ) && 1 === count( $t->mails_to( 'ben' ) ), array_column( $t->mails, 'to' ) );

    // --- Not valid links ---
    $save( $ranking_id, 'save', [ $result( $ben, 'dnf' ) ], $next_year );
    $t->check( 'Una de otra temporada no se enlaza', 0 === Competitions::get( $next_year )->ranking_id && $ranking_id === Competitions::get( $late )->ranking_id );
    $t->check( 'Y sale un aviso propio', false !== strpos( $t->output( function () { ( new Menu() )->render_notice(); } ), 'No se ha enlazado' ) );
    $second = $save( 0, 'save', [], $late );
    $t->check( 'Una ya enlazada no se enlaza con otra', $second > 0 && $ranking_id === Competitions::get( $late )->ranking_id && false === strpos( $form( [ 'id' => $second ] + $base ), 'value="' . $late . '"' ) );
    $save( $ranking_id, 'save', [ $result( $ben, 'dnf' ) ], 0 );
    $t->check( '«Sin enlazar» quita el enlace', 0 === Competitions::get( $late )->ranking_id );
    $save( $ranking_id, 'save', [ $result( $ben, 'dnf' ) ], $race );

    // --- A cancelled one, queries in bulk and a deleted one ---
    $t->check( 'Una cancelada manda sobre el resultado', MarkState::CANCELLED === ( function () use ( $race, $row ) { Competitions::save( $race, [ 'cancelled' => true ] ); $state = $row( 'ben' )['state']; Competitions::save( $race, [ 'cancelled' => false ] ); return $state; } )() );
    $all = Marks::for_competitions( [ $race, $late ] );
    CalendarData::rows( $all );
    $before = $wpdb->num_queries;
    CalendarData::rows( array_slice( $all, 0, 1 ) );
    $one = $wpdb->num_queries - $before;
    $before = $wpdb->num_queries;
    CalendarData::rows( $all );
    $many = $wpdb->num_queries - $before;
    $t->check( 'Los resultados se leen en bloque: las mismas consultas con una marca que con todas', count( $all ) > 3 && $many <= $one + 1, [ count( $all ), $one, $many ] );
    RankingCompetitions::delete( $ranking_id );
    $t->check( 'Borrada la del ranking, el calendario sigue con lo marcado a mano', MarkState::PENDING === $row( 'ben' )['state'] && $race === $selected( $form( $base ) ) );
    Competitions::save( $race, [ 'location' => 'Otro' ] );
    $t->check( 'Y el enlace se limpia al editar la del calendario', 0 === Competitions::get( $race )->ranking_id );

    // --- «Importar resultados» (K31) ---
    $actions = function ( int $competition ) {
        return isset( Menu::competition_actions( Competitions::get( $competition ) )['resultados'] );
    };
    $sport = $t->athlete( 'sport', 'Sara', 'Ranking Gestora' );
    get_userdata( $sport )->add_role( Roles::ROLE );
    $manager = $t->athlete( 'manager', 'Rosa', 'Ranking Gestora' );
    get_userdata( $manager )->add_role( MemberRoles::ROLE_RANKING_MANAGER );
    wp_set_current_user( $sport );
    $t->check( 'El gestor deportivo no ve «Importar resultados»', false === $actions( $race ) );
    $_REQUEST = [ 'competicion' => (string) $race ];
    $t->check( 'Tampoco en la ficha', false === strpos( $t->output( function () { ( new MarksPage() )->render(); } ), 'Importar resultados' ) );
    wp_set_current_user( $manager );
    $t->check( 'El gestor de ranking sí, y solo en las celebradas', $actions( $race ) && false === $actions( $next_year ) );
    $t->check( 'Y en la ficha', false !== strpos( $t->output( function () { ( new MarksPage() )->render(); } ), 'sulayr-ranking-importar' ) );
    $_REQUEST = [];
} );

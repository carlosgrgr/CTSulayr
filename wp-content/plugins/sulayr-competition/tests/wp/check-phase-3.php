<?php
/**
 * Phase 3 with WordPress: daily task, entry deadline notices, «Ya estoy inscrito», strip, badge and preference. Local only.
 *
 *   wp eval-file wp-content/plugins/sulayr-competition/tests/wp/check-phase-3.php
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use SulayrCompetition\Admin\SettingsPage;
use SulayrCompetition\Alerts;
use SulayrCompetition\Clock;
use SulayrCompetition\Competitions;
use SulayrCompetition\DailyTask;
use SulayrCompetition\Front\CalendarActions;
use SulayrCompetition\Front\CalendarView;
use SulayrCompetition\Marks;
use SulayrCompetition\Roles;
use SulayrCompetition\Settings;

require __DIR__ . '/lib.php';

( new CalendarChecks() )->run( function ( CalendarChecks $t ) {
    global $wpdb;

    $last_run = get_option( DailyTask::LAST_RUN_OPTION );
    $t->on_clean( function () use ( $last_run ) {
        false === $last_run ? delete_option( DailyTask::LAST_RUN_OPTION ) : update_option( DailyTask::LAST_RUN_OPTION, $last_run, false );
    } );
    $settings_page = new SettingsPage();
    $admin = $t->admin();

    // A season in which nobody has anything: the real marks are not touched.
    Clock::use_today( '2041-03-01' );
    wp_set_current_user( $admin );
    $a = $t->athlete( 'a', 'Ana', 'Aviso Uno' );
    $b = $t->athlete( 'b', 'Bea', 'Aviso Dos', CustomFields::STATUS_FROZEN );
    $left = $t->athlete( 'left', 'Leo', 'Aviso Baja' );
    update_user_meta( $a, CustomFields::MEMBER_GUARDIAN . '_email', 'cal_test_tutor@example.invalid' );
    $one = $t->competition( 'Prueba aviso uno', '2041-04-20', [ 'deadline' => '2041-04-10', 'url' => 'https://example.org/uno' ] );
    $two = $t->competition( 'Prueba aviso dos', '2041-04-21', [ 'deadline' => '2041-04-10' ] );
    $none = $t->competition( 'Prueba sin cierre', '2041-04-22' );
    $mark = function ( int $user, int $competition ) {
        wp_set_current_user( $user );
        Marks::add_own( $user, $competition, '' );
        return (int) Marks::find( $competition, $user )->id;
    };
    $a_one = $mark( $a, $one );
    $a_two = $mark( $a, $two );
    $mark( $a, $none );
    $b_one = $mark( $b, $one );
    $mark( $left, $one );
    $t->status( $left, CustomFields::STATUS_LEFT );
    $run = function ( string $day ) use ( $t ) {
        Clock::use_today( $day );
        wp_set_current_user( 0 );
        $t->take_mails();
        return DailyTask::run()['deadline'];
    };

    // --- Notices (criterion 7) ---
    $t->check( 'Seis días antes no sale nada', 0 === $run( '2041-04-04' ) && [] === $t->mails );
    $t->mail_result = false;
    $t->check( 'Si el email falla no se marca como enviado', 0 === $run( '2041-04-05' ) && null === Marks::get( $a_one )->deadline_notice_early_at );
    $t->mail_result = true;
    $t->check( 'Cinco días antes: un email por socio con todas sus competiciones', 2 === $run( '2041-04-05' ) && 1 === count( $t->mails_to( 'a' ) ) && 1 === count( $t->mails_to( 'b' ) ) );
    $body = $t->mails_to( 'a' )[0]['message'] ?? '';
    $t->check( 'El email lleva las dos, la fecha del cierre y el enlace FATRI, y no la que no tiene cierre', false !== strpos( $body, 'Prueba aviso uno' ) && false !== strpos( $body, 'Prueba aviso dos' ) && false !== strpos( $body, '10 de abril' ) && false !== strpos( $body, 'https://example.org/uno' ) && false === strpos( $body, 'Prueba sin cierre' ) );
    $t->check( 'También va al tutor', in_array( 'cal_test_tutor@example.invalid', $t->mails_to( 'a' )[0]['to'], true ) );
    $t->check( 'Al de baja no', [] === $t->mails_to( 'left' ) );
    $t->check( 'Ejecutarla otra vez el mismo día no envía nada', 0 === $run( '2041-04-05' ) && [] === $t->mails );
    $t->check( 'Al día siguiente tampoco', 0 === $run( '2041-04-06' ) );

    Clock::use_today( '2041-04-07' );
    $c = $t->athlete( 'c', 'Cris', 'Aviso Tres' );
    $c_one = $mark( $c, $one );
    $t->check( 'Quien se apunta a tres días del cierre no recibe el temprano', 0 === $run( '2041-04-07' ) );

    wp_set_current_user( $a );
    $act = function ( int $user, array $data ) {
        wp_set_current_user( $user );
        return CalendarActions::run( $user, $data )[0];
    };
    $t->check( 'Otro socio no puede marcar la inscripción', 'error' === $act( $b, [ CalendarActions::FIELD => 'registered', 'mark_id' => $a_one, 'registered' => '1' ] ) );
    $t->check( '«Ya estoy inscrito»', 'success' === $act( $a, [ CalendarActions::FIELD => 'registered', 'mark_id' => $a_one, 'registered' => '1' ] ) && 1 === (int) Marks::get( $a_one )->registered );
    $act( $b, [ CalendarActions::FIELD => 'emails' ] );
    $t->check( 'Desactivar los emails guarda «0»', '0' === get_user_meta( $b, Marks::META_EMAILS, true ) );

    $t->check( 'El día del cierre: solo a quien no está inscrito ni los desactivó', 2 === $run( '2041-04-10' ) && 1 === count( $t->mails_to( 'a' ) ) && 1 === count( $t->mails_to( 'c' ) ) && [] === $t->mails_to( 'b' ) );
    $body = $t->mails_to( 'a' )[0]['message'] ?? '';
    $t->check( 'Solo lleva la que falta, y dice que cierra hoy', false === strpos( $body, 'Prueba aviso uno' ) && false !== strpos( $body, 'Prueba aviso dos' ) && false !== strpos( $body, 'cierra hoy' ) );
    $t->check( 'Dos veces el día del cierre no repite', 0 === $run( '2041-04-10' ) );
    $t->check( 'Pasado el cierre no sale nada', 0 === $run( '2041-04-11' ) );

    // --- A new deadline starts the notices again ---
    wp_set_current_user( $admin );
    Competitions::save( $two, [ 'deadline' => '2041-04-17' ] );
    $t->check( 'Cambiar la fecha límite vacía los avisos', null === Marks::get( $a_two )->deadline_notice_early_at && null === Marks::get( $a_two )->deadline_notice_day_at );
    $t->check( 'Y vuelve a avisar', 1 === $run( '2041-04-12' ) && 1 === count( $t->mails_to( 'a' ) ) );
    wp_set_current_user( $admin );
    Competitions::save( $two, [ 'cancelled' => true ] );
    $t->check( 'Una cancelada no avisa', 0 === $run( '2041-04-17' ) );

    // --- Strip and badge (criterion 4) ---
    $screen = function ( int $user ) {
        return ( new CalendarView( $user, [] ) )->render();
    };
    Clock::use_today( '2041-04-06' );
    $t->check( 'Franja: con los emails desactivados el aviso sigue saliendo', 1 === Alerts::count( $b ) && false !== strpos( $screen( $b ), 'Cierra la inscripción de' ) && false !== strpos( $screen( $b ), '10 de abril' ) );
    $t->check( 'Franja: inscrito, no sale', 0 === Alerts::count( $a ) && false === strpos( $screen( $a ), 'sulayr-cal-alerts' ) );
    Clock::use_today( '2041-04-20' );
    $t->check( 'El día de la prueba todavía no cuenta como sin confirmar', 0 === Alerts::count( $b ) );
    Clock::use_today( '2041-04-21' );
    $t->check( 'Al día siguiente cuenta en el globo y sale en la franja', 1 === Alerts::count( $b ) && false !== strpos( $screen( $b ), '¿Hiciste' ) );
    Clock::use_today( '2042-01-30' );
    $t->check( 'El 30 de enero la temporada anterior sigue contando', 1 === Alerts::count( $b ) );
    Clock::use_today( '2042-01-31' );
    $t->check( 'El 31 ya no', 0 === Alerts::count( $b ) && false === strpos( $screen( $b ), '¿Hiciste' ) );
    Clock::use_today( '2041-04-21' );
    $act( $b, [ CalendarActions::FIELD => 'outcome', 'mark_id' => $b_one, 'outcome' => 'hecha' ] );
    $t->check( 'Al confirmarla desaparece', 0 === Alerts::count( $b ) );
    $t->check( 'Celebrada la prueba, ya no se toca la inscripción', 'error' === $act( $c, [ CalendarActions::FIELD => 'registered', 'mark_id' => $c_one, 'registered' => '1' ] ) );
    $t->check( 'Casilla de los emails en la pantalla', 1 === preg_match( '/name="emails" value="1">/', $screen( $b ) ) && 1 === preg_match( "/name=\"emails\" value=\"1\" checked/", $screen( $a ) ) );

    // --- Cron and «Ejecutar ahora» ---
    $next = wp_next_scheduled( DailyTask::HOOK );
    $t->check( 'Programada a las 09:10, hora del club', false !== $next && '09:10' === wp_date( 'H:i', $next ) );
    wp_clear_scheduled_hook( DailyTask::HOOK );
    wp_schedule_event( $next + HOUR_IN_SECONDS, 'daily', DailyTask::HOOK );
    ( new DailyTask() )->schedule();
    $t->check( 'Si el cambio de hora la mueve, vuelve a las 09:10', '09:10' === wp_date( 'H:i', wp_next_scheduled( DailyTask::HOOK ) ) );
    Clock::use_today( '2041-03-20' );
    $three = $t->competition( 'Prueba aviso tres', '2041-06-20', [ 'deadline' => '2041-06-10' ] );
    $mark( $a, $three );
    Clock::use_today( '2041-06-10' );
    $t->take_mails();
    $sport = $t->athlete( 'sport', 'Sara', 'Aviso Gestora' );
    get_userdata( $sport )->add_role( Roles::ROLE );
    wp_set_current_user( $sport );
    $t->check( '«Ejecutar ahora»: el gestor deportivo no puede', '' !== $t->died( function () use ( $t ) { $t->post_form( 'sulayr_calendar_run_daily', [] ); } ) && [] === $t->mails );
    wp_set_current_user( $admin );
    $t->post_form( 'sulayr_calendar_run_daily', [] );
    $first = count( $t->take_mails() );
    $t->post_form( 'sulayr_calendar_run_daily', [] );
    $t->check( '«Ejecutar ahora» dos veces: la segunda no envía nada', 1 === $first && [] === $t->take_mails() );
    $t->check( 'Ajustes: muestra la tarea', false !== strpos( $t->output( function () use ( $settings_page ) { $settings_page->render(); } ), 'Ejecutar ahora' ) );

    $other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
    $other->get_var( $other->prepare( 'SELECT GET_LOCK( %s, 0 )', $wpdb->prefix . DailyTask::HOOK ) );
    $t->check( 'Si ya se está ejecutando, la segunda no hace nada', null === DailyTask::run() );
    $other->close();

    do_action( 'sulayr_member_anonymize', $b );
    $t->check( 'Anonimizar borra también la preferencia', '' === get_user_meta( $b, Marks::META_EMAILS, true ) );
} );

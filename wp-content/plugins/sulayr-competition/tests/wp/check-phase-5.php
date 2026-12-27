<?php
/**
 * Phase 5 with WordPress: iCal subscription, season summary and public shortcode. Local only.
 *
 *   wp eval-file wp-content/plugins/sulayr-competition/tests/wp/check-phase-5.php
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Ranking\RankingService;
use SulayrCompetition\Assignments;
use SulayrCompetition\Clock;
use SulayrCompetition\Competitions;
use SulayrCompetition\Front\CalendarActions;
use SulayrCompetition\Front\CalendarView;
use SulayrCompetition\IcsFeed;
use SulayrCompetition\Marks;

require __DIR__ . '/lib.php';

( new CalendarChecks() )->run( function ( CalendarChecks $t ) {
    global $wpdb;

    $retired = get_option( 'sulayr_competition_ics_retired' );
    $t->on_clean( function () use ( $retired ) {
        false === $retired ? delete_option( 'sulayr_competition_ics_retired' ) : update_option( 'sulayr_competition_ics_retired', $retired, false );
    } );

    // A season in which nobody has anything.
    Clock::use_today( '2041-03-01' );
    $admin = $t->admin();
    wp_set_current_user( $admin );
    $a = $t->athlete( 'a', 'Anastasia', 'Feed Uno' );
    $b = $t->athlete( 'b', 'Bonifacio', 'Feed Dos' );
    $left = $t->athlete( 'left', 'Leocadio', 'Feed Baja' );
    $make = function ( string $name, string $date, array $data = [] ) use ( $t ) {
        return $t->competition( $name, $date, $data );
    };
    $past = $make( 'Feed pasada', '2041-02-10' );
    $red = $make( 'Feed en rojo', '2041-02-20' );
    $goal = $make( 'Feed, objetivo', '2041-04-20', [ 'deadline' => '2041-04-10', 'url' => 'https://example.org/feed', 'location' => 'Motril', 'categories' => [ 'Circuito andaluz' ] ] );
    $cancelled = $make( 'Feed cancelada', '2041-05-01' );
    $next = $make( 'Feed siguiente', '2042-02-01' );
    $later = $make( 'Feed solo de baja', '2041-06-01' );
    $empty = $make( 'Feed sin nadie', '2041-03-15' );
    foreach ( [ $past, $red, $cancelled, $next ] as $id ) {
        wp_set_current_user( $a );
        Marks::add_own( $a, $id, '' );
    }
    Marks::set_own_outcome( $a, (int) Marks::find( $past, $a )->id, 'hecha' );
    Marks::add_own( $b, $goal, 'C' );
    Marks::add_own( $left, $goal, '' );
    Marks::add_own( $left, $later, '' );
    wp_set_current_user( $admin );
    $assignments = new Assignments();
    $assignments->assign( $a, Competitions::get( $goal ), 'objetivo', 'A', 'Nota del gestor' );
    $assignments->finish();
    Competitions::save( $cancelled, [ 'cancelled' => true ] );
    $t->status( $left, CustomFields::STATUS_LEFT );

    // --- iCal (criterion 10) ---
    wp_set_current_user( $a );
    $url = IcsFeed::url( $a );
    $token = basename( $url );
    $get = function ( string $token ) {
        wp_set_current_user( 0 );
        return rest_do_request( new WP_REST_Request( 'GET', '/sulayr-competition/v1/ics/' . $token ) );
    };
    $t->check( 'Token de 32 caracteres, guardado tal cual y siempre el mismo', 1 === preg_match( '/^[A-Za-z0-9]{32}$/', $token ) && $token === get_user_meta( $a, IcsFeed::META_TOKEN, true ) && $url === IcsFeed::url( $a ) );
    $response = $get( $token );
    $ics = str_replace( "\r\n ", '', (string) $response->get_data() );
    $domain = wp_parse_url( home_url(), PHP_URL_HOST );
    $t->check( 'Sin sesión y con el token: 200', 200 === $response->get_status() && 0 === strpos( $ics, 'BEGIN:VCALENDAR' ) );
    $t->check( 'Pendiente con su prioridad', false !== strpos( $ics, 'SUMMARY:🎯 [A] Feed\, objetivo' ) && false !== strpos( $ics, 'DTSTART;VALUE=DATE:20410420' ) );
    $t->check( 'UID estable', false !== strpos( $ics, "UID:competition-{$goal}-{$a}@{$domain}\r\n" ) );
    $t->check( 'Hecha, en rojo y cancelada', false !== strpos( $ics, 'SUMMARY:✔ Feed pasada' ) && false !== strpos( $ics, 'SUMMARY:✖ Feed en rojo · Sin confirmar' ) && false !== strpos( $ics, 'SUMMARY:Cancelada · Feed cancelada' ) );
    $t->check( 'La temporada siguiente también', false !== strpos( $ics, 'Feed siguiente' ) );
    $t->check( 'Cierre de inscripción el día del cierre', false !== strpos( $ics, 'SUMMARY:Cierra la inscripción: Feed\, objetivo' ) && false !== strpos( $ics, 'DTSTART;VALUE=DATE:20410410' ) );
    $t->check( 'Sin datos de otros socios', false === strpos( $ics, 'Bonifacio' ) && false === strpos( $ics, 'Leocadio' ) );
    wp_set_current_user( $a );
    Marks::set_own_registered( $a, (int) Marks::find( $goal, $a )->id, true );
    $t->check( 'Inscrito: sin el evento del cierre', false === strpos( (string) $get( $token )->get_data(), 'Cierra la inscripción' ) );
    $t->check( 'Un token que no existe da error', 404 === $get( str_repeat( 'x', 32 ) )->get_status() && 404 === $get( 'corto' )->get_status() );
    $other_case = strtr( $token, array_combine( array_merge( range( 'a', 'z' ), range( 'A', 'Z' ) ), array_merge( range( 'A', 'Z' ), range( 'a', 'z' ) ) ) );
    $t->check( 'Mayúsculas y minúsculas cuentan', 404 === $get( $other_case )->get_status() );

    ob_start();
    $served = ( new IcsFeed() )->serve( false, $get( $token ), new WP_REST_Request( 'GET', '/sulayr-competition/v1/ics/' . $token ) );
    $out = (string) ob_get_clean();
    $t->check( 'Se sirve como texto, no como JSON', $served && 0 === strpos( $out, 'BEGIN:VCALENDAR' ) );

    wp_set_current_user( $a );
    $t->check( 'El socio ve su enlace', false !== strpos( ( new CalendarView( $a, [] ) )->render(), $token ) );
    $t->check( 'Los demás no', false === strpos( ( new CalendarView( $b, [] ) )->render(), $token ) );
    CalendarActions::run( $a, [ CalendarActions::FIELD => 'ics' ] );
    $new = basename( IcsFeed::url( $a ) );
    $t->check( '«Regenerar»: el anterior da error y el nuevo funciona', $new !== $token && 404 === $get( $token )->get_status() && 200 === $get( $new )->get_status() );
    $t->check( 'El token no sale en el registro', 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sulayr_competition_log WHERE CONCAT( old_value, new_value, note ) LIKE %s OR CONCAT( old_value, new_value, note ) LIKE %s", '%' . $token . '%', '%' . $new . '%' ) ) );

    $left_token = IcsFeed::regenerate( $left );
    $t->check( 'De baja: calendario vacío, sin error', 200 === $get( $left_token )->get_status() && false === strpos( (string) $get( $left_token )->get_data(), 'VEVENT' ) );
    $b_token = IcsFeed::regenerate( $b );

    // --- Summary (K45) ---
    wp_set_current_user( $a );
    $text = function () use ( $a ) {
        $html = ( new CalendarView( $a, [] ) )->render();
        preg_match( '#<dl class="sulayr-cal-summary">.*?</dl>#s', $html, $m );
        return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[0] ?? '' ) ) );
    };
    $t->check( 'Resumen: hechas, en rojo y pendientes, sin la cancelada', false !== strpos( $text(), '1 hecha 1 sin hacer o confirmar · 1 pendientes' ), $text() );
    $t->check( 'Resumen: objetivos del club', false !== strpos( $text(), '0 de 1 cumplidos' ) );
    $t->check( 'Resumen: sin clasificación no hay ranking', false === strpos( $text(), 'Ranking' ) );
    Clock::use_today( '2041-04-20' );
    Marks::set_own_outcome( $a, (int) Marks::find( $goal, $a )->id, 'hecha' );
    $standings = RankingService::standings( 2041 );
    $standings['positions'][ $a ] = [ 'absolute' => [ 'rank' => 4, 'total' => 1234.5, 'counted' => 1, 'results' => 1, 'of' => 9 ], 'group' => [ 'rank' => 2, 'total' => 900.0, 'group' => 'senior', 'of' => 3 ] ];
    $constant = ( new ReflectionClass( RankingService::class ) )->getConstants();
    $cache = $constant['CACHE_PREFIX'] . '2041_' . (int) get_option( $constant['CACHE_VERSION_OPTION'], 1 );
    set_transient( $cache, $standings, MINUTE_IN_SECONDS );
    $t->check( 'Resumen: objetivo cumplido, puntos y las dos posiciones', false !== strpos( $text(), '1 de 1 cumplidos' ) && false !== strpos( $text(), '4.º' ) && false !== strpos( $text(), '1.234,50 puntos' ) && false !== strpos( $text(), '2.º en' ), $text() );
    delete_transient( $cache );
    Clock::use_today( '2041-03-01' );

    // --- Shortcode (K46) ---
    wp_set_current_user( 0 );
    $short = function ( string $atts = '' ) {
        return do_shortcode( "[sulayr_proximas_pruebas {$atts}]" );
    };
    $html = $short();
    $t->check( 'Shortcode: próximas con cuántos van', false !== strpos( $html, 'Feed, objetivo' ) && false !== strpos( $html, 'Van 2 del club' ) && false !== strpos( $html, 'https://example.org/feed' ) && false !== strpos( $html, 'Motril' ) );
    $t->check( 'Shortcode: en orden de fecha', strpos( $html, 'Feed, objetivo' ) < strpos( $html, 'Feed siguiente' ) && false !== strpos( $html, 'Va 1 del club' ) );
    $t->check( 'Shortcode: sin nombres ni notas', false === strpos( $html, 'Anastasia' ) && false === strpos( $html, 'Bonifacio' ) && false === strpos( $html, 'Nota del gestor' ) );
    $t->check( 'Shortcode: ni pasadas, ni canceladas, ni sin nadie, ni solo con socios de baja', false === strpos( $html, 'Feed pasada' ) && false === strpos( $html, 'Feed cancelada' ) && false === strpos( $html, 'Feed sin nadie' ) && false === strpos( $html, 'Feed solo de baja' ) );
    $t->check( 'Shortcode: limite y categoria', 1 === substr_count( $short( 'limite="1"' ), '<article' ) && 1 === substr_count( $short( 'categoria="circuito-andaluz"' ), '<article' ) && 0 === substr_count( $short( 'categoria="no-existe"' ), '<article' ) );
    $t->check( 'Shortcode: un límite inválido usa el de por defecto', 2 === substr_count( $short( 'limite="hola"' ), '<article' ) );

    // --- Anonymize ---
    do_action( 'sulayr_member_anonymize', $b );
    $t->check( 'Anonimizado: token borrado y calendario vacío', '' === get_user_meta( $b, IcsFeed::META_TOKEN, true ) && 200 === $get( $b_token )->get_status() && false === strpos( (string) $get( $b_token )->get_data(), 'VEVENT' ) );
    $t->check( 'El token no se guarda en claro al anonimizar', false === strpos( (string) wp_json_encode( get_option( 'sulayr_competition_ics_retired' ) ), $b_token ) );
} );

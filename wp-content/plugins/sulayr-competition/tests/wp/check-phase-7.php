<?php
/**
 * Calendar of the coach (K56 to K66, criteria of spec 19.5). Local only.
 *
 *   wp eval-file wp-content/plugins/sulayr-competition/tests/wp/check-phase-7.php
 *
 * It also opens the page over HTTP on the local site. The browser part (filters, 360 px) is not here.
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServicePostType;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Ranking\Database\RankingSchema;
use SulayrCompetition\Admin\CalendarPage;
use SulayrCompetition\Admin\LogPage;
use SulayrCompetition\Assignments;
use SulayrCompetition\Clock;
use SulayrCompetition\CoachLink;
use SulayrCompetition\Competitions;
use SulayrCompetition\Front\CoachCalendar;
use SulayrCompetition\Log;
use SulayrCompetition\Marks;
use SulayrCompetition\Roles;
use SulayrCompetition\Roster;
use SulayrCompetition\Settings;

require __DIR__ . '/lib.php';

( new CalendarChecks() )->run( function ( CalendarChecks $t ) {
    global $wpdb;

    $link_before = get_option( CoachLink::OPTION );
    $t->on_clean( function () use ( $link_before ) {
        delete_option( CoachLink::OPTION );
        if ( false !== $link_before ) {
            add_option( CoachLink::OPTION, $link_before, '', false );
        }
    } );
    delete_option( CoachLink::OPTION );

    // --- Data ---
    $people = [];
    $t->on_clean( function () use ( &$people, $wpdb ) {
        foreach ( $people as $user_id ) {
            foreach ( [ MembersSchema::SERVICES, MembersSchema::STATUS_PERIODS, MembersSchema::REQUESTS ] as $table ) {
                $wpdb->delete( MembersSchema::table( $table ), [ 'user_id' => $user_id ] );
            }
        }
    } );
    $person = function ( string $login, string $first, string $status = CustomFields::STATUS_ACTIVE ) use ( $t, &$people ) {
        return $people[ $login ] = $t->athlete( $login, $first, 'Entrenador', $status );
    };
    $service = wp_insert_post( [ 'post_type' => ServicePostType::POST_TYPE_NAME, 'post_status' => 'publish', 'post_title' => 'Coach test section' ] );
    $other = wp_insert_post( [ 'post_type' => ServicePostType::POST_TYPE_NAME, 'post_status' => 'publish', 'post_title' => 'Coach test other' ] );
    $t->track_post( $service );
    $t->track_post( $other );
    Settings::save( [ 'section_service' => $service ] );
    $has = function ( int $user_id, int $service_id, string $start, ?string $end = null ) use ( $wpdb ) {
        $wpdb->insert( MembersSchema::table( MembersSchema::SERVICES ), [ 'user_id' => $user_id, 'service_id' => $service_id, 'start_date' => $start, 'end_date' => $end, 'created_at' => '2041-01-01 00:00:00' ] );
    };
    $period = function ( int $user_id, string $status, string $start, ?string $planned_end = null ) use ( $wpdb ) {
        $wpdb->insert( MembersSchema::table( MembersSchema::STATUS_PERIODS ), [ 'user_id' => $user_id, 'status' => $status, 'start_date' => $start, 'planned_end_date' => $planned_end, 'created_at' => '2041-01-01 00:00:00' ] );
    };
    $change = function ( int $user_id, string $type, array $data, string $date, string $status = MemberChanges::STATUS_APPROVED ) use ( $wpdb ) {
        $wpdb->insert( MembersSchema::table( MembersSchema::REQUESTS ), [ 'type' => $type, 'user_id' => $user_id, 'status' => $status, 'data' => wp_json_encode( $data ), 'effective_date' => $date, 'created_at' => '2042-01-01 00:00:00' ] );
    };
    $services = function ( int ...$ids ) {
        return [ 'services' => array_map( function ( $id ) { return [ 'service_id' => $id, 'option_key' => '' ]; }, $ids ) ];
    };

    Clock::use_today( '2042-05-10' );
    $admin = $t->admin();
    wp_set_current_user( $admin );
    $ana = $person( 'ana', 'Ána' );
    $ben = $person( 'ben', 'Ben' );
    $frozen = $person( 'frozen', 'Fede', CustomFields::STATUS_FROZEN );
    $back = $person( 'back', 'Gema', CustomFields::STATUS_FROZEN );
    $left = $person( 'left', 'Lucas', CustomFields::STATUS_LEFT );
    $gone = $person( 'gone', 'Olga' );
    $leaving = $person( 'leaving', 'Quique' );
    $dropping = $person( 'dropping', 'Rita' );
    $joining = $person( 'joining', 'Sara' );
    $asking = $person( 'asking', 'Tomás' );
    $future = $person( 'future', 'Vera', CustomFields::STATUS_PENDING );
    $outside = $person( 'outside', 'Zoe' );
    $has( $ana, $service, '2041-01-01' );
    $has( $ben, $service, '2042-02-01' );
    $has( $frozen, $service, '2041-06-01' );
    $period( $frozen, CustomFields::STATUS_FROZEN, '2042-04-01' );
    $has( $back, $service, '2041-06-01' );
    $period( $back, CustomFields::STATUS_FROZEN, '2042-04-01', '2042-09-30' );
    $has( $left, $service, '2041-01-01', '2041-12-31' );
    $has( $gone, $service, '2041-03-01', '2041-03-01' );
    $has( $leaving, $service, '2042-01-01' );
    $change( $leaving, MemberChanges::TYPE_LEAVE, [], '2043-01-01' );
    $has( $dropping, $service, '2042-01-01' );
    $change( $dropping, MemberChanges::TYPE_SERVICES, $services( $other ), '2043-01-01' );
    $has( $joining, $other, '2042-01-01' );
    $change( $joining, MemberChanges::TYPE_SERVICES, $services( $other, $service ), '2042-10-01' );
    $has( $asking, $other, '2042-01-01' );
    $change( $asking, MemberChanges::TYPE_SERVICES, $services( $service ), '2043-01-01', MemberChanges::STATUS_PENDING );
    $has( $future, $service, '2042-09-01' );
    $period( $future, CustomFields::STATUS_ACTIVE, '2042-09-01' );
    $has( $outside, $other, '2041-01-01' );

    // --- Who (K58, criterion 3) ---
    $who = function ( int $season ) use ( &$people ) {
        return array_map( function ( $id ) use ( &$people ) { return array_search( $id, $people, true ); }, array_keys( Roster::for_season( $season ) ) );
    };
    $t->check( 'Pasada: quien tuvo el servicio ese año, también congelados y bajas', [ 'ana', 'frozen', 'back', 'left', 'gone' ] === $who( 2041 ), $who( 2041 ) );
    $t->check( 'Pasada: el año anterior no hay nadie', [] === $who( 2040 ), $who( 2040 ) );
    $t->check( 'Actual: solo activos que lo tienen hoy', [ 'ana', 'ben', 'leaving', 'dropping' ] === $who( 2042 ), $who( 2042 ) );
    $t->check( 'Siguiente: con los cambios programados, la vuelta de congelados y las altas futuras', [ 'ana', 'ben', 'back', 'joining', 'future' ] === $who( 2043 ), $who( 2043 ) );
    $t->check( 'Más allá de la siguiente: nadie', [] === $who( 2044 ) );

    // --- Marks ---
    $race = $t->competition( 'Coach <b>carrera</b>', '2042-05-17', [ 'location' => 'Motril', 'url' => 'https://example.invalid/fatri', 'deadline' => '2042-05-12', 'categories' => [ 'Coach cat' ] ] );
    $done = $t->competition( 'Coach con resultado', '2042-04-05' );
    $alone = $t->competition( 'Coach solo fuera', '2042-06-01' );
    $empty = $t->competition( 'Coach sin nadie', '2042-06-02' );
    $off = $t->competition( 'Coach cancelada', '2042-07-05' );
    $old = $t->competition( 'Coach antigua', '2041-05-05' );
    $next = $t->competition( 'Coach siguiente', '2043-03-01' );
    $assignments = new Assignments();
    $assignments->assign( $ana, Competitions::get( $race ), Marks::TYPE_AGREED, 'A', 'Nota secreta 123' );
    $assignments->assign( $ben, Competitions::get( $race ), Marks::TYPE_GOAL, 'A', '' );
    $assignments->finish();
    Marks::set_own_registered( $ben, (int) Marks::find( $race, $ben )->id, true );
    foreach ( [ [ $leaving, $race ], [ $ana, $done ], [ $ben, $done ], [ $dropping, $done ], [ $outside, $alone ], [ $frozen, $alone ], [ $ana, $off ], [ $ben, $next ], [ $dropping, $next ] ] as list( $user_id, $id ) ) {
        Marks::add_own( $user_id, $id, 'B' );
    }
    foreach ( [ $left, $ana, $outside ] as $user_id ) {
        $wpdb->insert( SulayrCompetition\Schema::table( SulayrCompetition\Schema::MARKS ), [ 'competition_id' => $old, 'user_id' => $user_id, 'created_at' => '2041-01-01 00:00:00' ] );
    }
    Competitions::save( $off, [ 'cancelled' => true ] );
    foreach ( [ $ana, $ben ] as $user_id ) {
        update_user_meta( $user_id, 'billing_phone', '600123987' );
    }

    // --- Published result ---
    $wpdb->insert( RankingSchema::table( RankingSchema::COMPETITIONS ), [ 'name' => 'Coach ranking', 'race_date' => '2042-04-05', 'season' => 2042, 'modality' => 'triatlon', 'distance' => 'sprint', 'status' => 'publicada', 'created_at' => '2042-04-06 00:00:00' ] );
    $ranking = (int) $wpdb->insert_id;
    $t->on_clean( function () use ( $ranking, $wpdb ) {
        $wpdb->delete( RankingSchema::table( RankingSchema::COMPETITIONS ), [ 'id' => $ranking ] );
        $wpdb->delete( RankingSchema::table( RankingSchema::RESULTS ), [ 'competition_id' => $ranking ] );
    } );
    foreach ( [ [ $ana, 'finalizado', 12, 845.67 ], [ $ben, 'dnf', null, 0 ] ] as list( $user_id, $status, $position, $points ) ) {
        $wpdb->insert( RankingSchema::table( RankingSchema::RESULTS ), [ 'competition_id' => $ranking, 'user_id' => $user_id, 'status' => $status, 'position_sex' => $position, 'points_absolute' => $points, 'created_at' => '2042-04-06 00:00:00' ] );
    }
    update_post_meta( $done, Competitions::META_RANKING_ID, $ranking );

    // --- Link (K56, K57, criteria 1, 2 and 12) ---
    $status = function ( string $key ) {
        return CoachCalendar::respond( $key, '' )[0];
    };
    $key = function () {
        return (string) get_option( CoachLink::OPTION, '' );
    };
    $t->check( 'Sin enlace: cualquier clave da 404', 404 === $status( '' ) && 404 === $status( str_repeat( 'a', 32 ) ) && '' === CoachLink::url() );
    update_option( CoachLink::OPTION, '', false );
    $t->check( 'Opción vacía: una clave vacía no entra', 404 === $status( '' ) );
    delete_option( CoachLink::OPTION );

    new CalendarPage();
    $post = function ( string $operation, string $nonce = '' ) use ( $t ) {
        return $t->post_form( 'sulayr_calendar_coach_link', [ 'operacion' => $operation ], $nonce );
    };
    wp_set_current_user( $ana );
    $t->check( 'Sin permiso no se crea', '' !== $t->died( function () use ( $post ) { $post( 'crear' ); } ) && '' === $key() );
    $t->check( 'Sin permiso no se ve el bloque', '' !== $t->died( function () use ( $t ) { $t->output( function () { ( new CalendarPage() )->render(); } ); } ) );
    $sport = $t->athlete( 'sport', 'Silvia', 'Gestora' );
    ( new WP_User( $sport ) )->add_role( Roles::ROLE );
    wp_set_current_user( $sport );
    $t->check( 'Sin nonce no se crea', '' !== $t->died( function () use ( $post ) { $post( 'crear', 'otro' ); } ) && '' === $key() );
    $block = function () use ( $t ) {
        return $t->output( function () { ( new CalendarPage() )->render(); } );
    };
    $html = $block();
    $t->check( 'Bloque sin enlace: solo «Crear enlace»', false !== strpos( $html, 'Crear enlace' ) && false === strpos( $html, 'Regenerar' ) );
    $log_from = (int) $wpdb->get_var( 'SELECT MAX( id ) FROM ' . SulayrCompetition\Schema::table( SulayrCompetition\Schema::LOG ) ); // phpcs:ignore
    $keys = [];
    $t->check( 'Crear', '' !== $post( 'crear' ) && 1 === preg_match( '/^[A-Za-z0-9]{32}$/', $key() ) );
    $keys[] = $key();
    $post( 'crear' );
    $t->check( 'Crear otra vez no cambia la clave', $keys[0] === $key() );
    $autoload = (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", CoachLink::OPTION ) );
    $t->check( 'Sin autocarga', in_array( $autoload, [ 'no', 'off' ], true ), $autoload );
    $html = $block();
    $t->check( 'Bloque con enlace: el enlace y sus botones', false !== strpos( $html, CoachLink::url() ) && false !== strpos( $html, 'Copiar enlace' ) && false !== strpos( $html, 'Regenerar' ) && false !== strpos( $html, 'Desactivar' ) );
    $t->check( 'La clave abre; con otras mayúsculas o cortada, no', 200 === $status( $keys[0] ) && 404 === $status( strtoupper( $keys[0] ) ) && 404 === $status( substr( $keys[0], 0, 31 ) ) );
    $post( 'regenerar' );
    $keys[] = $key();
    $t->check( 'Regenerar: el anterior da 404 y el nuevo funciona', $keys[0] !== $keys[1] && 404 === $status( $keys[0] ) && 200 === $status( $keys[1] ) );
    $post( 'desactivar' );
    $t->check( 'Desactivar: no funciona ninguno', 404 === $status( $keys[0] ) && 404 === $status( $keys[1] ) && '' === $key() );
    $post( 'regenerar' );
    $t->check( 'Regenerar sin enlace no crea uno', '' === $key() );
    $entries = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . SulayrCompetition\Schema::table( SulayrCompetition\Schema::LOG ) . ' WHERE id > %d ORDER BY id', $log_from ) ); // phpcs:ignore
    $t->check( 'Registro: quién y qué', [ 'created', 'regenerated', 'disabled' ] === array_column( $entries, 'new_value' ) && [ (string) $sport ] === array_values( array_unique( array_column( $entries, 'author_id' ) ) ), $entries );
    $dump = wp_json_encode( $entries ) . $t->output( function () { ( new LogPage() )->render(); } );
    $t->check( 'Registro: nunca la clave', false === strpos( $dump, $keys[0] ) && false === strpos( $dump, $keys[1] ) && false !== strpos( $dump, 'Regenerado' ) );

    // --- Page (criteria 3 to 7) ---
    CoachLink::create();
    wp_set_current_user( 0 );
    $page = function ( string $season = '' ) use ( $key ) {
        return CoachCalendar::respond( $key(), $season )[1];
    };
    $row = function ( string $html, int $competition, string $name ) {
        $from = strpos( $html, 'id="competicion-' . $competition . '"' );
        $article = false === $from ? '' : substr( $html, $from, strpos( $html, '</article>', $from ) - $from );
        return 1 === preg_match( '/<li[^>]*>\s*<strong>' . preg_quote( $name, '/' ) . '<\/strong>.*?<\/li>/s', $article, $m ) ? trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[0] ) ) ) : '';
    };
    $html = $page();
    $t->check( 'Se abre en la temporada de la próxima competición', false !== strpos( $html, '<h1>Temporada 2042</h1>' ) );
    preg_match( '/<head>.*<\/head>/s', $html, $head );
    preg_match( '/property="og:image" content="([^"]+)"/', $html, $image );
    $t->check( 'Previsualización: título e imagen, sin la clave ni nombres', false !== strpos( $html, 'og:title" content="Calendario Sulayr · Sección de competición"' ) && false === strpos( $head[0], $key() ) && false === strpos( $head[0], 'Entrenador' ), $head[0] );
    $share = wp_remote_get( html_entity_decode( $image[1] ?? '' ) );
    $size = getimagesizefromstring( wp_remote_retrieve_body( $share ) );
    $t->check( 'Previsualización: la imagen existe y mide 1200 × 630', [ 1200, 630 ] === array_slice( (array) $size, 0, 2 ) );
    $t->check( 'Previsualización: un enlace no válido no la tiene', false === strpos( CoachCalendar::respond( 'x', '' )[1], 'og:' ) );
    $t->check( '12 meses y una ficha por competición con alguien de la sección', 12 === substr_count( $html, '<section class="cc-month' ) && 3 === substr_count( $html, '<article' ) && 3 === substr_count( $html, 'class="cc-chip' ), substr_count( $html, '<article' ) );
    $t->check( 'No salen las que solo tienen socios de fuera, ni sus nombres', false === strpos( $html, 'Coach solo fuera' ) && false === strpos( $html, 'Coach sin nadie' ) && false === strpos( $html, 'Zoe' ) && false === strpos( $html, 'Fede' ) );
    $t->check( 'Nombre escapado', false === strpos( $html, '<b>carrera' ) );
    $t->check( 'Una «Pactada» se ve igual que un «Objetivo»', 'Ána Entrenador ○ Pendiente Prioridad A Objetivo del club' === $row( $html, $race, 'Ána Entrenador' ) && 'Ben Entrenador ○ Pendiente Prioridad A Objetivo del club Inscrito' === $row( $html, $race, 'Ben Entrenador' ), [ $row( $html, $race, 'Ána Entrenador' ), $row( $html, $race, 'Ben Entrenador' ) ] );
    $t->check( 'Una marca propia', 'Quique Entrenador ○ Pendiente Prioridad B' === $row( $html, $race, 'Quique Entrenador' ), $row( $html, $race, 'Quique Entrenador' ) );
    $t->check( 'Por nombre, sin contar las tildes', strpos( $html, '<strong>Ána' ) < strpos( $html, '<strong>Ben' ) );
    $t->check( 'Resultado: puesto y siglas', 'Ána Entrenador ✓ Hecha · 12.º Prioridad B' === $row( $html, $done, 'Ána Entrenador' ) && 'Ben Entrenador ✕ DNF Prioridad B' === $row( $html, $done, 'Ben Entrenador' ) && 'Rita Entrenador ? Sin confirmar Prioridad B' === $row( $html, $done, 'Rita Entrenador' ), [ $row( $html, $done, 'Ána Entrenador' ), $row( $html, $done, 'Ben Entrenador' ) ] );
    $t->check( 'Cancelada, tachada', 1 === substr_count( $html, 'cc-chip is-cancelled' ) && 1 === substr_count( $html, 'cc-item is-cancelled' ) );
    $t->check( 'Detalle: lugar, cierre y FATRI', false !== strpos( $html, 'Motril' ) && false !== strpos( $html, '12/05/2042' ) && false !== strpos( $html, 'https://example.invalid/fatri' ) );
    $past = $page( '2041' );
    $t->check( 'Temporada pasada: también quien es baja, y no quien no estaba', false !== strpos( $past, 'Lucas Entrenador' ) && false !== strpos( $past, 'Coach antigua' ) && false === strpos( $past, 'Zoe' ) );
    $following = $page( '2043' );
    $t->check( 'Temporada siguiente: sin quien la deja el 1 de enero', '' !== $row( $following, $next, 'Ben Entrenador' ) && false === strpos( $following, 'Rita' ) && false === strpos( $following, 'Lucas' ) );
    $t->check( 'Parámetros inventados no rompen nada', $html === $page( '"><script>' ) && $html === $page( '2099' ) );

    // --- What never goes out (K62, criterion 6) ---
    foreach ( [ 'actual' => $html, 'pasada' => $past, 'siguiente' => $following ] as $label => $source ) {
        $found = array_values( array_filter( [ 'pactad', 'Nota secreta', 'example.invalid"', '@', 'cal_test', '600123987', '845', 'punto', 'ranking', 'club_type', 'Prima', 'secure.gravatar', '-user', 'googletagmanager', 'gtag', 'google-analytics', 'fonts.googleapis' ], function ( $word ) use ( $source ) {
            return false !== stripos( $source, $word );
        } ) );
        $t->check( "Código fuente ({$label}): nada de lo que no se puede ver", [] === $found, $found );
    }
    foreach ( [ 'assets/js/coach.js', 'assets/css/coach.css' ] as $file ) {
        $t->check( "{$file}: sin «Pactada»", false === stripos( (string) file_get_contents( SULAYR_COMPETITION_DIR . $file ), 'pactad' ) );
    }
    update_user_meta( $ben, 'first_name', '' );
    update_user_meta( $ben, 'last_name', '' );
    ClubTriatlonSulayr\Modules\Ranking\RankingRoster::flush();
    $nameless = $page();
    $t->check( 'Sin nombre no sale el usuario ni el email', false !== strpos( $nameless, 'Deportista sin nombre' ) && false === strpos( $nameless, 'cal_test' ) );
    update_user_meta( $ben, 'first_name', 'Ben' );
    update_user_meta( $ben, 'last_name', 'Entrenador' );
    ClubTriatlonSulayr\Modules\Ranking\RankingRoster::flush();

    // --- Bulk reads ---
    $queries = $wpdb->num_queries;
    $page();
    $few = $wpdb->num_queries - $queries;
    foreach ( range( 1, 5 ) as $n ) {
        $extra = $person( 'extra' . $n, 'Extra' . $n );
        $has( $extra, $service, '2042-01-01' );
        Marks::add_own( $extra, $race, '' );
    }
    $page();
    $queries = $wpdb->num_queries;
    $page();
    $t->check( 'Más deportistas, las mismas consultas', $wpdb->num_queries - $queries <= $few, [ $few, $wpdb->num_queries - $queries ] );

    // --- Over HTTP, with the real date (criteria 1, 2, 9 and 10) ---
    Clock::use_today( '' );
    $season = Clock::season();
    $live = $person( 'live', 'Hugo' );
    $has( $live, $service, $season . '-01-01' );
    $live_race = $t->competition( 'Coach por HTTP', $season . '-12-31' );
    $get = function ( string $url ) {
        $response = wp_remote_get( $url, [ 'redirection' => 0, 'timeout' => 30 ] );
        if ( is_wp_error( $response ) ) {
            throw new RuntimeException( $response->get_error_message() );
        }
        return $response;
    };
    $url = add_query_arg( 'temporada', $season, CoachLink::url() );
    $first = $get( $url );
    $body = wp_remote_retrieve_body( $first );
    $t->check( 'HTTP: se abre sin sesión', 200 === wp_remote_retrieve_response_code( $first ) && false !== strpos( $body, "Temporada {$season}" ) && false === strpos( $body, 'Coach por HTTP' ) );
    $header = function ( string $name ) use ( $first ) {
        return implode( ', ', (array) wp_remote_retrieve_header( $first, $name ) );
    };
    $t->check( 'HTTP: cabeceras', false !== strpos( $header( 'cache-control' ), 'no-store' ) && 'no-cache' === $header( 'x-litespeed-cache-control' ) && 'noindex, nofollow' === $header( 'x-robots-tag' ) && 'no-referrer' === $header( 'referrer-policy' ), wp_remote_retrieve_headers( $first )->getAll() );
    preg_match_all( '/<script\b[^>]*>/', $body, $scripts );
    $t->check( 'HTTP: un solo script, el suyo, y nada añadido por otros', 1 === count( $scripts[0] ) && false !== strpos( $scripts[0][0], 'coach.js' ) && 1 === preg_match( '/^<!DOCTYPE html>.*<\/html>$/s', trim( $body ) ) && false === stripos( $body, 'gtm' ) );
    Marks::add_own( $live, $live_race, '' );
    $t->check( 'HTTP: una marca nueva sale al recargar', false !== strpos( wp_remote_retrieve_body( $get( $url ) ), 'Coach por HTTP' ) );
    $old_url = CoachLink::url();
    CoachLink::regenerate();
    $code = function ( string $url ) use ( $get ) {
        return wp_remote_retrieve_response_code( $get( $url ) );
    };
    $t->check( 'HTTP: regenerado', 404 === $code( $old_url ) && 200 === $code( CoachLink::url() ) );
    $new_url = CoachLink::url();
    CoachLink::disable();
    $t->check( 'HTTP: desactivado, con otra clave y sin clave', 404 === $code( $new_url ) && 404 === $code( home_url( '/calendario-entrenador/x/y/' ) ) && 404 === $code( home_url( '/calendario-entrenador/' ) ) && 404 === $code( home_url( '/calendario-entrenador' ) ) );
    $t->check( 'No está en robots.txt', false === strpos( wp_remote_retrieve_body( $get( home_url( '/robots.txt' ) ) ), 'entrenador' ) );

    // --- Without the service (K59, criterion 4) ---
    CoachLink::create();
    Clock::use_today( '2042-05-10' );
    $draft = function ( $value ) { Settings::save( [ 'section_service' => $value ] ); };
    foreach ( [ 'sin configurar' => 0, 'borrado' => 999999999 ] as $label => $value ) {
        $draft( $value );
        wp_set_current_user( 0 );
        $none = $page();
        $t->check( "Servicio {$label}: nadie, y la página lo dice", [] === Roster::for_season( 2042 ) && false === strpos( $none, '<article' ) && false === strpos( $none, '<option' ) && false === strpos( $none, 'Entrenador<' ) && false !== strpos( $none, 'no está configurado' ) );
        wp_set_current_user( $sport );
        $t->check( "Servicio {$label}: aviso al gestor", false !== strpos( $block(), 'esa página no enseña a nadie' ) );
    }
    $draft( $service );
    $t->check( 'Con el servicio no hay aviso', false === strpos( $block(), 'esa página no enseña a nadie' ) );
} );

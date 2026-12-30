<?php
/**
 * Check of the per-plan listing in «Sulayr Info» (SPEC-ALTAS §21.6, S16 to S19). Local only.
 *
 *   wp eval-file wp-content/plugins/club-triatlon-sulayr/tests/wp/check-plan-groups.php
 *
 * Creates its own services and members, renders the real wp-admin page for
 * «Mes actual» and «Mes siguiente», and goes through criteria S-j to S-m.
 * Emails are intercepted. Deletes everything at the end.
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServicePostType;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\MemberServices;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\MemberTypes;
use ClubTriatlonSulayr\Modules\Members\StatusPeriods;
use ClubTriatlonSulayr\Modules\SettingsPages\SulayrSettingsPage;
use ClubTriatlonSulayr\Services\UserService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$fails = 0;
$check = function ( string $label, bool $ok ) use ( &$fails ) {
    echo ( $ok ? 'OK    ' : 'FALLO ' ) . $label . "\n";
    if ( ! $ok ) {
        $fails++;
    }
};

$catch_mail = function () {
    return true;
};
add_filter( 'pre_wp_mail', $catch_mail );

global $wpdb;
$users = [];
$services = [];
$today = current_time( 'Y-m-d' );
$since = ( new DateTimeImmutable( $today ) )->modify( 'first day of -3 months' )->format( 'Y-m-d' );
$next = MemberDates::first_of_month_after( $today );
$admin = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
wp_set_current_user( (int) ( $admin[0] ?? 1 ) );

$base = ServiceCatalog::base();
$coach = ServiceCatalog::get_by_slug( 'entrenamiento-generico' );
if ( null === $base || null === $coach || ! isset( $coach->options['sprint'], $coach->options['olimpico'] ) ) {
    echo "Faltan los servicios cuota-base o entrenamiento-generico (con sprint y olimpico) en el catálogo.\n";
    remove_filter( 'pre_wp_mail', $catch_mail );
    return;
}
$type = (string) array_keys( MemberSettings::member_types() )[0];
$page = new SulayrSettingsPage( new UserService() );
$GLOBALS['title'] = 'Sulayr Info'; // wp-admin sets it; the template prints it.

/** Renders the page and returns [ 'total' => int, 'groups' => [ title => [ 'count' => int, 'items' => string[] ] ] ]. */
$render = function ( bool $next_month ) use ( $page ): array {
    $_GET = [ 'page' => SulayrSettingsPage::MENU_SLUG, 'action' => 'by_plan' ];
    if ( $next_month ) {
        $_GET['mes'] = 'siguiente';
    }
    ob_start();
    $page->render_settings_page();
    $html = (string) ob_get_clean();
    $_GET = [];

    preg_match( '/<h2 class="sulayr-athletes-title">.*?\((\d+)\)\s*<\/h2>/s', $html, $m );
    $out = [ 'total' => (int) ( $m[1] ?? -1 ), 'groups' => [] ];
    foreach ( array_slice( preg_split( '/<h4 [^>]*>/', $html ), 1 ) as $chunk ) {
        [ $head, $body ] = explode( '</h4>', $chunk, 2 );
        $head = trim( html_entity_decode( $head ) );
        preg_match( '/^(.*?)\s*\((\d+)\)$/s', $head, $h );
        $items = [];
        foreach ( array_slice( explode( '<span class="sulayr-athletes-list-item', $body ), 1 ) as $item ) {
            $items[] = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( '<span class="' . $item ) ) ) );
        }
        $out['groups'][ trim( $h[1] ?? $head, '* ' ) ] = [ 'count' => (int) ( $h[2] ?? -1 ), 'items' => $items ];
    }
    return $out;
};
/** Titles of the groups where a member shows up. */
$where = function ( array $list, string $login ): array {
    $found = [];
    foreach ( $list['groups'] as $title => $group ) {
        foreach ( $group['items'] as $item ) {
            if ( false !== strpos( $item, $login . '@' ) ) {
                $found[] = $title;
            }
        }
    }
    return $found;
};
/** Position of a member inside a group, or -1. */
$position = function ( array $list, string $title, string $login ): int {
    foreach ( $list['groups'][ $title ]['items'] ?? [] as $i => $item ) {
        if ( false !== strpos( $item, $login . '@' ) ) {
            return $i;
        }
    }
    return -1;
};

try {
    $service = function ( string $title, int $order, array $flags ) use ( &$services ): int {
        $id = wp_insert_post( [ 'post_type' => ServicePostType::POST_TYPE_NAME, 'post_status' => 'publish', 'post_title' => $title, 'menu_order' => $order ], true );
        if ( is_wp_error( $id ) ) {
            throw new RuntimeException( $id->get_error_message() );
        }
        $services[] = (int) $id;
        foreach ( $flags as $flag ) {
            update_post_meta( $id, $flag, '1' );
        }
        ServiceCatalog::flush();
        return (int) $id;
    };
    $member = function ( string $login, string $first, array $member_services, string $status = CustomFields::STATUS_ACTIVE ) use ( &$users, $since, $type ): int {
        $id = wp_insert_user( [ 'user_login' => $login, 'user_email' => $login . '@example.invalid', 'user_pass' => wp_generate_password(), 'first_name' => $first, 'last_name' => 'Prueba Grupos', 'role' => 'athlete' ] );
        if ( is_wp_error( $id ) ) {
            throw new RuntimeException( $id->get_error_message() );
        }
        $users[] = (int) $id;
        update_user_meta( $id, CustomFields::USER_PROFILE_ATHLETE_STATUS, $status );
        StatusPeriods::open( $id, $status, $since );
        MemberTypes::set( $id, $type, $since );
        foreach ( $member_services as $service_id => $option ) {
            MemberServices::open( $id, (int) $service_id, (string) $option, $since, MemberServices::ORIGIN_MANAGER );
        }
        return (int) $id;
    };

    // Created in the opposite order to the catalogue on purpose.
    $second = 'ZZ Seleccion Prueba';
    $first = 'ZZ Competicion Prueba';
    $other_coach = 'ZZ Entreno Prueba';
    $second_id = $service( $second, 9002, [ CustomFields::SERVICE_MANAGER_ONLY ] );
    $first_id = $service( $first, 9001, [ CustomFields::SERVICE_MANAGER_ONLY ] );
    $other_id = $service( $other_coach, 9003, [ CustomFields::SERVICE_COACH_LIST ] );

    // Before anybody has a manager-only service.
    foreach ( [ 'basic' => [ $base->id => '' ], 'sprint' => [ $base->id => '', $coach->id => 'sprint' ], 'olimpic' => [ $base->id => '', $coach->id => 'olimpico' ], 'other' => [ $base->id => '', $other_id => '' ] ] as $key => $list ) {
        $member( "pg_test_{$key}_z", 'Zoe', $list );
        $member( "pg_test_{$key}_a", 'Álvaro', $list );
        $member( "pg_test_{$key}_b", 'beatriz', $list );
    }
    $a = $member( 'pg_test_comp_a', 'Álvaro', [ $base->id => '' ] );
    $z = $member( 'pg_test_comp_z', 'Zoe', [ $base->id => '' ] );
    $both = $member( 'pg_test_both', 'Bruno', [ $base->id => '', $coach->id => 'sprint' ] );
    $switch = $member( 'pg_test_switch', 'Carla', [ $base->id => '', $coach->id => 'olimpico' ] );
    $member( 'pg_test_frozen', 'Fran', [ $base->id => '', $first_id => '' ], CustomFields::STATUS_FROZEN );

    $before = $render( false );
    $check( 'S-l. Un congelado con el servicio no sale', [] === $where( $before, 'pg_test_frozen' ) );
    $check( 'S-l. Sin nadie activo en el servicio, no sale el grupo', ! isset( $before['groups'][ $first ] ) && ! isset( $before['groups'][ $second ] ) );
    $check( 'S-j. Sin el servicio salía en «Básica»', [ 'Básica' ] === $where( $before, 'pg_test_comp_a' ) );

    foreach ( [ $z, $a, $both ] as $id ) {
        MemberServices::open( $id, $first_id, '', $since, MemberServices::ORIGIN_MANAGER );
    }
    MemberServices::open( $both, $second_id, '', $since, MemberServices::ORIGIN_MANAGER );

    $now = $render( false );
    $check( 'S-j. Con el servicio sale solo en su grupo', [ $first ] === $where( $now, 'pg_test_comp_a' ) && [ $first ] === $where( $now, 'pg_test_comp_z' ) );
    $check( 'S-j. El total es el mismo que antes', $before['total'] > 0 && $before['total'] === $now['total'] );
    $check( 'S-j. La suma de los grupos es el total', $now['total'] === array_sum( array_column( $now['groups'], 'count' ) ) );
    $check( 'S16. El título lleva cuántos son', 3 === $now['groups'][ $first ]['count'] && 3 === count( $now['groups'][ $first ]['items'] ) );
    $titles = array_keys( $now['groups'] );
    $check( 'S16. Detrás de Entrenamientos y delante de «Otros»', array_search( $first, $titles, true ) === array_search( 'Entrenamientos olímpico', $titles, true ) + 1 && array_search( 'Otros', $titles, true ) === array_search( $first, $titles, true ) + 1 );
    $check( 'S17. Con dos servicios y Entrenamientos, sale una vez y en el primero del catálogo', [ $first ] === $where( $now, 'pg_test_both' ) && ! isset( $now['groups'][ $second ] ) );

    // S-k. Change scheduled for the 1st of next month.
    $result = MemberChanges::schedule( $switch, MemberChanges::TYPE_SERVICES, [ 'services' => [ [ 'service_id' => $base->id, 'option_key' => '' ], [ 'service_id' => $first_id, 'option_key' => '' ] ] ], $next );
    $check( 'S-k. Se programa el cambio', ! is_wp_error( $result ) );
    $now = $render( false );
    $after = $render( true );
    $check( 'S-k. «Mes actual» lo enseña en Entrenamientos', [ 'Entrenamientos olímpico' ] === $where( $now, 'pg_test_switch' ) );
    $check( 'S-k. «Mes siguiente» lo enseña en el grupo del servicio', [ $first ] === $where( $after, 'pg_test_switch' ) );
    $item = $after['groups'][ $first ]['items'][ $position( $after, $first, 'pg_test_switch' ) ] ?? '';
    $check( 'S-k. Va marcado como cambio, con lo que tenía antes', false !== strpos( $item, 'Cambio' ) && false !== strpos( $item, 'antes: ' ) );
    $check( 'S-l. Tampoco sale el congelado en «Mes siguiente»', [] === $where( $after, 'pg_test_frozen' ) );

    // S-m. In every group.
    foreach ( [ 'Básica' => 'basic', 'Entrenamientos sprint' => 'sprint', 'Entrenamientos olímpico' => 'olimpic', 'Otros' => 'other' ] as $title => $key ) {
        $pos = array_map( function ( $letter ) use ( $position, $now, $title, $key ) {
            return $position( $now, $title, "pg_test_{$key}_{$letter}" );
        }, [ 'a', 'b', 'z' ] );
        $check( "S-m. «Álvaro», «beatriz», «Zoe» en «{$title}»", -1 < $pos[0] && $pos[0] < $pos[1] && $pos[1] < $pos[2] );
    }
    $check( 'S-m. «Álvaro», «Bruno», «Zoe» en el grupo del servicio', 0 === $position( $now, $first, 'pg_test_comp_a' ) && 1 === $position( $now, $first, 'pg_test_both' ) && 2 === $position( $now, $first, 'pg_test_comp_z' ) );
} catch ( Throwable $e ) {
    $check( 'Excepción: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine(), false );
} finally {
    $_GET = [];
    require_once ABSPATH . 'wp-admin/includes/user.php';
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    foreach ( $users as $id ) {
        foreach ( [ MembersSchema::REQUESTS, MembersSchema::TASKS, MembersSchema::LOG, MembersSchema::MEMBER_TYPES, MembersSchema::SERVICES, MembersSchema::STATUS_PERIODS, MembersSchema::NOTES ] as $table ) {
            $wpdb->delete( MembersSchema::table( $table ), [ 'user_id' => $id ], [ '%d' ] );
        }
        is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id );
    }
    foreach ( $services as $id ) {
        wp_delete_post( $id, true );
    }
    ServiceCatalog::flush();
    remove_filter( 'pre_wp_mail', $catch_mail );
}

$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_login LIKE 'pg\\_test\\_%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title LIKE 'ZZ % Prueba'" );
$check( 'Sin restos en la base de datos', 0 === $left );

echo "\n" . ( 0 === $fails ? 'Todo correcto.' : "{$fails} comprobaciones fallidas." ) . "\n";

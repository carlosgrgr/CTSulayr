<?php
/**
 * Access redirects of the member (docs/club/SPEC-REDIRECCIONES-DE-ACCESO.md), with WordPress. Local only: it creates and deletes its own data.
 *
 *   wp eval-file wp-content/plugins/club-triatlon-sulayr/tests/wp/check-access-redirects.php
 */

use ClubTriatlonSulayr\Modules\Members\MemberRoles;
use ClubTriatlonSulayr\Services\UserService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$fails = 0;
$check = function ( string $label, bool $ok ) use ( &$fails ) {
    echo ( $ok ? 'OK    ' : 'FALLO ' ) . $label . "\n";
    $fails += $ok ? 0 : 1;
};
add_filter( 'pre_wp_mail', '__return_true', PHP_INT_MAX );
// The redirect ends in exit: the exception stops it before and carries the target.
add_filter( 'wp_redirect', function ( $location ) {
    throw new RuntimeException( 'redirect:' . $location );
}, PHP_INT_MAX );

$service = new UserService();
$account = home_url( '/mi-cuenta/' );
$users = [];
try {
    $check( 'Mi cuenta con home_url() y barra final', $account === UserService::account_url() );

    // --- N1: link after resetting the password ---
    $_GET['action'] = 'resetpass';
    ob_start();
    $service->reset_page_login_link();
    $html = str_replace( '\/', '/', (string) ob_get_clean() );
    $check( 'N1: el enlace «Acceder» lleva a Mi cuenta', false !== strpos( $html, "'" . $account . "'" ) );
    $_GET['action'] = 'login';
    ob_start();
    $service->reset_page_login_link();
    $check( 'N1: en las demás pantallas de acceso no se toca nada', '' === trim( (string) ob_get_clean() ) );
    unset( $_GET['action'] );

    // --- N2: wp-admin ---
    foreach ( [ 'member', 'manager' ] as $key ) {
        $id = wp_insert_user( [ 'user_login' => "access_test_{$key}", 'user_email' => "access_test_{$key}@example.invalid", 'user_pass' => wp_generate_password(), 'role' => 'athlete' ] );
        if ( is_wp_error( $id ) ) {
            throw new RuntimeException( $id->get_error_message() );
        }
        $users[ $key ] = $id;
    }
    ( new WP_User( $users['manager'] ) )->add_role( MemberRoles::ROLE_MEMBER_MANAGER );
    $enter_admin = function ( int $id ) use ( $service ): string {
        wp_set_current_user( $id );
        try {
            $service->redirect_athlete_to_profile();
        } catch ( RuntimeException $e ) {
            return $e->getMessage();
        }
        return '';
    };
    set_current_screen( 'dashboard' );
    $check( 'N2: un deportista que entra en wp-admin va a Mi cuenta', 'redirect:' . $account === $enter_admin( $users['member'] ) );
    $check( 'N2: un gestor entra en wp-admin', '' === $enter_admin( $users['manager'] ) );

    // --- N3: logging out ---
    wp_parse_str( (string) wp_parse_url( html_entity_decode( wc_logout_url() ), PHP_URL_QUERY ), $query );
    $check( 'N3: «Cerrar sesión» de Mi cuenta lleva a la portada', home_url( '/' ) === ( $query['redirect_to'] ?? '' ) );

    // --- N4: login, and no code left that leads to the old pages ---
    $check( 'N4: el acceso de un deportista lleva a Mi cuenta', $account === $service->redirect_after_login( admin_url(), '', get_userdata( $users['member'] ) ) );
    $old = [];
    foreach ( [ 'src', 'templates' ] as $dir ) {
        foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( SULAYR_DIR . $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
            if ( 'php' === $file->getExtension() && 1 === preg_match( '#/iniciar-sesion|(home|site)_url\([^;]*(/perfil-deportista|TEMPLATE_LOGIN|TEMPLATE_MY_PROFILE)#', (string) file_get_contents( $file->getPathname() ) ) ) {
                $old[] = $file->getFilename();
            }
        }
    }
    $check( 'N4: ningún código lleva a las páginas antiguas ' . implode( ', ', $old ), [] === $old );
} catch ( Throwable $e ) {
    $check( 'Excepción: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine(), false );
} finally {
    wp_set_current_user( 0 );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    foreach ( $users as $id ) {
        wpmu_delete_user( $id );
    }
}

echo "\n" . ( 0 === $fails ? 'Todo correcto.' : "{$fails} comprobaciones fallidas." ) . "\n";
exit( $fails > 0 ? 1 : 0 );

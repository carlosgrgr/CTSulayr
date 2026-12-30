<?php
/**
 * Documents uploaded by a member (SPEC-DOCUMENTOS §14), with WordPress. Local only: it creates and deletes its own data, and no email goes out.
 *
 *   wp eval-file wp-content/plugins/club-triatlon-sulayr/tests/wp/check-member-documents.php
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Documents\MemberDocuments;
use ClubTriatlonSulayr\Modules\Members\MemberConsents;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$fails = 0;
$check = function ( string $label, bool $ok ) use ( &$fails ) {
    echo ( $ok ? 'OK    ' : 'FALLO ' ) . $label . "\n";
    $fails += $ok ? 0 : 1;
};
$mails = [];
add_filter( 'pre_wp_mail', function ( $return, $atts ) use ( &$mails ) {
    $mails[] = $atts;
    return true;
}, PHP_INT_MAX, 2 );
foreach ( [ 'subject', 'body' ] as $part ) {
    add_filter( "acf/load_value/name=email_member_document_{$part}", '__return_null', 99 );
}

global $wpdb;
$user = 0;
$tmp = [];
$make = function ( string $content ) use ( &$tmp ): string {
    $path = wp_tempnam( 'member-document' );
    file_put_contents( $path, $content );
    $tmp[] = $path;
    return $path;
};
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

try {
    wp_set_current_user( 1 );
    $user = wp_insert_user( [ 'user_login' => 'memberdoc_test', 'user_email' => 'memberdoc_test@example.invalid', 'user_pass' => wp_generate_password(), 'first_name' => 'Ana', 'last_name' => 'Prueba', 'role' => 'athlete' ] );
    if ( is_wp_error( $user ) ) {
        throw new RuntimeException( $user->get_error_message() );
    }
    $pdf = $make( "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n" );
    $by = MemberConsents::BY_MEMBER;
    $consents = function () use ( $user ): int {
        return count( array_filter( MemberConsents::rows( $user ), function ( $r ) {
            return MemberConsents::DOCUMENTS === $r->type && 1 === (int) $r->accepted;
        } ) );
    };

    // --- Rejected ---
    $check( 'Sin título: error', is_wp_error( MemberDocuments::add( $user, '  ', $pdf, true, $by ) ) );
    $check( 'Sin casilla: error', is_wp_error( MemberDocuments::add( $user, 'A', $pdf, false, $by ) ) );
    $check( 'Archivo que no es PDF, JPG ni PNG: error', is_wp_error( MemberDocuments::add( $user, 'A', $make( '<?php echo 1;' ), true, $by ) ) );
    $check( 'Archivo vacío: error', is_wp_error( MemberDocuments::add( $user, 'A', $make( '' ), true, $by ) ) );
    $check( 'Más de 10 MB: error', is_wp_error( MemberDocuments::add( $user, 'A', $make( "%PDF-1.4\n" . str_repeat( 'a', 10 * MB_IN_BYTES ) ), true, $by ) ) );
    $check( 'Tutor que no existe: error', is_wp_error( MemberDocuments::add( $user, 'A', $pdf, true, MemberConsents::BY_GUARDIAN ) ) );
    $check( 'Nada guardado, ni consentimiento ni email', [] === MemberDocuments::for_user( $user ) && 0 === $consents() && [] === $mails );

    // --- Stored ---
    $id = MemberDocuments::add( $user, 'Apto <b>médico</b> secreto', $pdf, true, $by );
    $doc = is_int( $id ) ? MemberDocuments::get( $id ) : null;
    $check( 'Documento guardado, con su consentimiento', null !== $doc && 1 === $consents() && (int) $doc->consent_id > 0 );
    $file = MemberDocuments::file( $doc );
    $path = $file['path'] ?? '';
    $check( 'Archivo idéntico, con nombre aleatorio y PDF', '' !== $path && md5_file( $pdf ) === md5_file( $path ) && 1 === preg_match( '/^[0-9a-f]{40}\.pdf$/', basename( $path ) ) && 'application/pdf' === $file['mime'] );
    $check( 'Carpeta cerrada', is_file( MemberDocuments::base_path() . '.htaccess' ) );
    $http = wp_remote_get( wp_get_upload_dir()['baseurl'] . '/' . MemberDocuments::DIRECTORY . '/' . $doc->file );
    $check( 'La URL directa da 403', 403 === wp_remote_retrieve_response_code( $http ) );
    $check( 'No está en la biblioteca de medios', 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", '%' . $wpdb->esc_like( $doc->file ) . '%' ) ) );
    $mail = $mails[0] ?? [ 'to' => [], 'subject' => '', 'message' => '' ];
    $check( 'Un email, solo al club, con enlace a la ficha', 1 === count( $mails ) && 1 === count( (array) $mail['to'] ) && false !== strpos( $mail['message'], 'socio=' . $user ) && 0 === preg_match( '/\{[a-z_]+\}/', $mail['subject'] . wp_strip_all_tags( $mail['message'] ) ) );
    $log = wp_json_encode( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . MembersSchema::table( MembersSchema::LOG ) . ' WHERE user_id = %d', $user ) ), JSON_UNESCAPED_UNICODE );
    $check( 'El título no sale en el email ni en el registro', false === strpos( $mail['subject'] . $mail['message'] . $log, 'secreto' ) && false !== strpos( $log, 'Subido' ) );
    $check( 'Nombre de descarga en ASCII', 1 === preg_match( '/^[A-Za-z0-9._-]+\.pdf$/', MemberDocuments::filename( $doc ) ) );

    // --- Age ---
    update_user_meta( $user, CustomFields::USER_PROFILE_BIRTH, wp_date( 'Ymd', strtotime( '-13 years' ) ) );
    $check( '13 años sin tutor: nadie puede aceptar', [] === MemberDocuments::consent_givers( $user ) && is_wp_error( MemberDocuments::add( $user, 'A', $pdf, true, $by ) ) );
    update_user_meta( $user, CustomFields::MEMBER_GUARDIAN . '_name', 'Luis Tutor' );
    $check( '13 años con tutor: solo el tutor', [ MemberConsents::BY_GUARDIAN ] === MemberDocuments::consent_givers( $user ) );
    $second = MemberDocuments::add( $user, 'B', $pdf, true, MemberConsents::BY_GUARDIAN );
    $check( 'El tutor puede subir', is_int( $second ) );
    update_user_meta( $user, CustomFields::USER_PROFILE_BIRTH, wp_date( 'Ymd', strtotime( '-14 years' ) ) );
    $check( '14 años con tutor: cualquiera de los dos', 2 === count( MemberDocuments::consent_givers( $user ) ) );

    // --- Delete ---
    $check( 'Borrar quita el archivo y la fila', MemberDocuments::delete( $id ) && false === is_file( $path ) && null === MemberDocuments::get( $id ) );

    // --- Limit ---
    $results = [];
    while ( count( $results ) < MemberDocuments::MAX_PER_MEMBER ) {
        $results[] = MemberDocuments::add( $user, 'C', $pdf, true, $by );
    }
    $check( 'Máximo 20 documentos', 20 === count( MemberDocuments::for_user( $user ) ) && is_wp_error( end( $results ) ) );

    // --- Retention ---
    $set = function ( string $status, string $left ) use ( $user ) {
        update_user_meta( $user, CustomFields::USER_PROFILE_ATHLETE_STATUS, $status );
        update_user_meta( $user, CustomFields::MEMBER_LEAVE_DATE, $left );
        MemberDocuments::purge_former( 12 );
        return count( MemberDocuments::for_user( $user ) );
    };
    $now = new DateTimeImmutable( current_time( 'Y-m-d' ) );
    $check( 'Activo con una baja antigua: no se borra', 20 === $set( 'active', '2020-01-31' ) );
    $check( 'Baja sin fecha conocida: no se borra', 20 === $set( 'baja', CustomFields::MEMBER_LEAVE_DATE_UNKNOWN ) );
    $check( 'Baja de hace menos de un año: no se borra', 20 === $set( 'baja', $now->modify( '-12 months +1 day' )->format( 'Y-m-d' ) ) );
    $files = array_map( function ( $d ) {
        return MemberDocuments::base_path() . $d->file;
    }, MemberDocuments::for_user( $user ) );
    $check( 'Baja de hace un año: se borran con sus archivos', 0 === $set( 'baja', $now->modify( '-12 months' )->format( 'Y-m-d' ) ) && [] === array_filter( $files, 'is_file' ) );

    // --- Deleted user ---
    $last = MemberDocuments::add( $user, 'D', $pdf, true, $by );
    $path = MemberDocuments::file( MemberDocuments::get( $last ) )['path'];
    do_action( 'wpmu_delete_user', $user );
    $check( 'Borrar el usuario borra sus documentos', false === is_file( $path ) && [] === MemberDocuments::for_user( $user ) );
} finally {
    if ( is_int( $user ) && $user > 0 ) {
        MemberDocuments::delete_all( $user );
        require_once ABSPATH . 'wp-admin/includes/ms.php';
        wpmu_delete_user( $user );
        foreach ( [ MembersSchema::LOG, MembersSchema::CONSENTS ] as $table ) {
            $wpdb->delete( MembersSchema::table( $table ), [ 'user_id' => $user ] );
        }
    }
    array_map( 'unlink', array_filter( $tmp, 'is_file' ) );
}
echo 0 === $fails ? "\nTodo correcto.\n" : "\n{$fails} fallos.\n";

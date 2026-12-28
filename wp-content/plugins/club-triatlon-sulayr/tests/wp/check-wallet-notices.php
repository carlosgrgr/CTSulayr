<?php
/**
 * Email of each new wallet movement, with WordPress. Local only: it creates and deletes its own data, and no email goes out.
 *
 *   wp eval-file wp-content/plugins/club-triatlon-sulayr/tests/wp/check-wallet-notices.php
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\Receipts\WalletLedger;
use ClubTriatlonSulayr\Modules\Wallet\WalletNotices;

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
// Default text, even if another one is saved.
foreach ( [ 'subject', 'body' ] as $part ) {
    add_filter( "acf/load_value/name=email_wallet_movement_{$part}", '__return_null', 99 );
}
$flush = function () use ( &$mails ) {
    $mails = [];
    WalletNotices::flush();
    return $mails;
};

global $wpdb;
$posts = [];
$user = 0;
try {
    wp_set_current_user( 1 );
    $user = wp_insert_user( [ 'user_login' => 'wallet_test', 'user_email' => 'wallet_test@example.invalid', 'user_pass' => wp_generate_password(), 'first_name' => 'Ana', 'last_name' => 'Prueba', 'role' => 'athlete' ] );
    if ( is_wp_error( $user ) ) {
        throw new RuntimeException( $user->get_error_message() );
    }
    update_user_meta( $user, CustomFields::MEMBER_GUARDIAN . '_email', 'wallet_guardian@example.invalid' );

    // --- Automatic movements ---
    $posts[] = $in = WalletLedger::add( $user, 1036.5, 'Reunión de la <b>junta</b> & más', '2026-12-28' );
    $sent = $flush();
    $html = (string) ( $sent[0]['message'] ?? '' );
    $text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES );
    $check( 'Ingreso: un email, al socio y a su tutor', 1 === count( $sent ) && [ 'wallet_test@example.invalid', 'wallet_guardian@example.invalid' ] === $sent[0]['to'] );
    $check( 'Asunto con el importe y su signo', 'Nuevo movimiento en tu monedero: +1.036,50 €' === ( $sent[0]['subject'] ?? '' ) );
    $check( 'Texto: nombre, tipo, fecha y saldo', false !== strpos( $text, 'Hola Ana:' ) && false !== strpos( $text, 'un ingreso en' ) && false !== strpos( $text, 'Fecha: 28/12/2026' ) && false !== strpos( $text, 'saldo actual es de 1.036,50 €' ) );
    $check( 'El concepto sale escapado', false !== strpos( $html, '&lt;b&gt;junta&lt;/b&gt;' ) );
    $check( 'Botón a Mi monedero y ningún marcador sin rellenar', false !== strpos( $html, '/mi-monedero/' ) && 0 === preg_match( '/\{[a-z_]+\}/', $text ) );
    $check( 'Queda en el registro del socio', 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . MembersSchema::table( MembersSchema::LOG ) . ' WHERE user_id = %d AND field LIKE %s', $user, '%wallet_movement' ) ) );
    $check( 'No se repite', [] === $flush() );

    $posts[] = WalletLedger::add( $user, -1050, 'Pedido', '2026-12-28' );
    $sent = $flush();
    $text = wp_strip_all_tags( (string) ( $sent[0]['message'] ?? '' ) );
    $check( 'Cargo: signo menos y saldo negativo', false !== strpos( $text, 'un cargo en' ) && false !== strpos( $text, 'Importe: −1.050,00 €' ) && false !== strpos( $text, 'es de −13,50 €' ) );

    // --- By hand: draft of the editor, then published, with the fields saved afterwards ---
    $posts[] = $hand = wp_insert_post( [ 'post_type' => 'sulayr_wallet', 'post_status' => 'auto-draft', 'post_title' => 'A mano' ] );
    $check( 'Un borrador no avisa', [] === $flush() );
    wp_update_post( [ 'ID' => $hand, 'post_status' => 'publish' ] );
    foreach ( [ CustomFields::WALLET_ATHLETE => $user, CustomFields::WALLET_AMOUNT => '-5', CustomFields::WALLET_CONCEPT => 'Gorro', CustomFields::WALLET_DATE => '20261227' ] as $name => $value ) {
        update_field( $name, $value, $hand );
    }
    $sent = $flush();
    $check( 'A mano: avisa con los campos ya guardados', 1 === count( $sent ) && false !== strpos( $sent[0]['subject'], '−5,00 €' ) && false !== strpos( $sent[0]['message'], 'Gorro' ) );
    update_post_meta( $hand, CustomFields::WALLET_AMOUNT, '-6' );
    wp_update_post( [ 'ID' => $hand, 'post_title' => 'Editado' ] );
    $check( 'Editar no avisa', [] === $flush() );

    // --- Movements from before this feature: no mark ---
    delete_post_meta( $in, WalletNotices::META_NOTICE );
    wp_update_post( [ 'ID' => $in, 'post_title' => 'Antiguo editado' ] );
    $check( 'Editar uno antiguo no avisa', [] === $flush() );
    wp_trash_post( $in );
    wp_untrash_post( $in );
    wp_update_post( [ 'ID' => $in, 'post_status' => 'publish' ] );
    $check( 'Borrar y restaurar uno antiguo no avisa', [] === $flush() );

    // --- Nothing to say ---
    $posts[] = WalletLedger::add( $user, 0, 'Cero', '2026-12-28' );
    $posts[] = WalletLedger::add( 999999999, 5, 'Sin socio', '2026-12-28' );
    $posts[] = $gone = WalletLedger::add( $user, 5, 'Borrado', '2026-12-28' );
    wp_delete_post( $gone, true );
    $check( 'Importe cero, socio inexistente o movimiento ya borrado: sin email', [] === $flush() );
    $check( 'El texto se puede editar en Ajustes', isset( MemberSettings::email_labels()['wallet_movement'] ) && false !== acf_get_field( 'field_sulayr_members_email_wallet_movement_body' ) );
} catch ( Throwable $e ) {
    $check( 'Excepción: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine(), false );
} finally {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    foreach ( array_filter( $posts, 'is_int' ) as $id ) {
        wp_delete_post( $id, true );
    }
    if ( is_int( $user ) && $user > 0 ) {
        $wpdb->delete( MembersSchema::table( MembersSchema::LOG ), [ 'user_id' => $user ], [ '%d' ] );
        wpmu_delete_user( $user );
    }
}

echo "\n" . ( 0 === $fails ? 'Todo correcto.' : "{$fails} comprobaciones fallidas." ) . "\n";
exit( $fails > 0 ? 1 : 0 );

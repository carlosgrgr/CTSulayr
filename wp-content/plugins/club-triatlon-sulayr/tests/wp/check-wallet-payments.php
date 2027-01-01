<?php
/**
 * Members paying receipts with their wallet (SPEC-COBROS §18). Local only: it simulates April 2001, creates and deletes its own data, and never calls Redsys or sends email.
 *
 *   wp eval-file wp-content/plugins/club-triatlon-sulayr/tests/wp/check-wallet-payments.php
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;
use ClubTriatlonSulayr\Modules\Members\Receipts\WalletLedger;
use ClubTriatlonSulayr\Modules\Payments\CardCharges;
use ClubTriatlonSulayr\Modules\Payments\CardPayments;
use ClubTriatlonSulayr\Modules\Payments\ChargeMethod;
use ClubTriatlonSulayr\Modules\Payments\MonthlyCharges;
use ClubTriatlonSulayr\Modules\Payments\PaymentCards;
use ClubTriatlonSulayr\Modules\Payments\Redsys\RedsysConfig;
use ClubTriatlonSulayr\Modules\Payments\Redsys\RedsysSignature;
use ClubTriatlonSulayr\Modules\Payments\TpvTransactions;
use ClubTriatlonSulayr\Modules\Payments\WalletAccount;
use ClubTriatlonSulayr\Modules\Payments\WalletPayments;
use ClubTriatlonSulayr\Modules\PostTypes\WalletPostType;
use ClubTriatlonSulayr\Modules\Wallet\WalletNotices;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;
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
// Default texts and charge day, even if others are saved.
foreach ( [ 'email_wallet_movement_subject', 'email_wallet_movement_body', 'email_tpv_notice_subject', 'email_tpv_notice_body', 'tpv_charge_day' ] as $name ) {
    add_filter( "acf/load_value/name={$name}", '__return_null', 99 );
}

$test_key = 'sq7HjrUOBfKmC576ILgskD5srU870gJ7'; // Public Redsys test key.
$charged = [];
$code = '0000';
CardCharges::use_transport( function ( $url, $body ) use ( &$charged, &$code, $test_key ) {
    $params = RedsysSignature::decode_params( (string) json_decode( $body, true )['Ds_MerchantParameters'] );
    $charged[] = (int) $params['DS_MERCHANT_AMOUNT'];
    $encoded = strtr( RedsysSignature::encode_params( [
        'Ds_Amount' => $params['DS_MERCHANT_AMOUNT'],
        'Ds_Currency' => '978',
        'Ds_Order' => $params['DS_MERCHANT_ORDER'],
        'Ds_MerchantCode' => '999008881',
        'Ds_Terminal' => '1',
        'Ds_Response' => $code,
        'Ds_AuthorisationCode' => '0000' === $code ? '112233' : '',
    ] ), '+/', '-_' );
    return [ 'code' => 200, 'body' => (string) wp_json_encode( [
        'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
        'Ds_MerchantParameters' => $encoded,
        'Ds_Signature' => strtr( ( new RedsysSignature( $test_key ) )->sign( (string) $params['DS_MERCHANT_ORDER'], $encoded ), '+/', '-_' ),
    ] ) ];
} );

$users = [];
$receipt_ids = [];
$member = function ( string $name, string $method, bool $card, float $balance, string $status = 'active' ) use ( &$users ) {
    $id = wp_insert_user( [ 'user_login' => 'wpay_' . $name, 'user_email' => "wpay_{$name}@example.invalid", 'user_pass' => wp_generate_password(), 'first_name' => ucfirst( $name ), 'last_name' => 'Prueba', 'role' => 'athlete' ] );
    if ( is_wp_error( $id ) ) {
        throw new RuntimeException( $id->get_error_message() );
    }
    $users[ $name ] = $id;
    update_user_meta( $id, ChargeMethod::META, $method );
    update_user_meta( $id, CustomFields::USER_PROFILE_ATHLETE_STATUS, $status );
    if ( $card ) {
        PaymentCards::save( $id, 'REF-' . $name, 'TXN-' . $name, '454881******0003', '3012', 0 );
    }
    if ( $balance > 0 ) {
        WalletLedger::add( $id, $balance, 'Ingreso de prueba', '2001-03-01' );
    }
    return $id;
};
$receipt = function ( int $user_id, float $total, string $period = '2001-04' ) use ( $wpdb, &$receipt_ids ) {
    $wpdb->insert( Receipts::table(), [ 'number' => "WP-{$user_id}-{$period}", 'user_id' => $user_id, 'period' => $period, 'total' => $total, 'status' => Receipts::STATUS_PENDING, 'generated_by' => 0, 'generated_at' => current_time( 'mysql' ) ] );
    $receipt_ids[] = $id = (int) $wpdb->insert_id;
    $wpdb->insert( Receipts::lines_table(), [ 'receipt_id' => $id, 'user_id' => $user_id, 'type' => 'manual', 'concept' => 'Cuota de prueba', 'amount' => $total, 'created_at' => current_time( 'mysql' ) ] );
    return $id;
};
$left = fn( int $id ): float => Receipts::outstanding( Receipts::get( $id ) );
$error = fn( $result ): string => is_wp_error( $result ) ? $result->get_error_code() : '';
$pay = function ( int $receipt_id, string $amount, ?int $shown = null ) use ( $left ) {
    $user_id = (int) Receipts::get( $receipt_id )->user_id;
    wp_set_current_user( $user_id );
    return WalletPayments::pay( $user_id, $receipt_id, $amount, $shown ?? WalletPayments::cents( $left( $receipt_id ) ) );
};
$form = function ( int $receipt_id ): string {
    $screen = ( new ReflectionClass( WalletAccount::class ) )->newInstanceWithoutConstructor();
    ob_start();
    $screen->render( Receipts::get( $receipt_id ) );
    return (string) ob_get_clean();
};
$text = fn( string $html ): string => html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES );
$mails_to = function ( int $user_id ) use ( &$mails, $text ): string {
    $email = get_userdata( $user_id )->user_email;
    return implode( "\n", array_map( fn( $mail ) => $text( (string) $mail['message'] ), array_filter( $mails, fn( $mail ) => in_array( $email, (array) $mail['to'], true ) ) ) );
};
$saved_option = get_option( MonthlyCharges::OPTION, [] );
$month = date_i18n( 'F', strtotime( '2001-04-05' ) );

try {
    // --- Amounts ---
    $valid = [ '20' => 20.0, '20,5' => 20.5, '20.50' => 20.5, ' 1.036,50 €' => 1036.5, '1.036' => 1036.0, '0,01' => 0.01 ];
    $check( 'Importes válidos', array_values( $valid ) === array_map( fn( $t ) => WalletPayments::parse_amount( (string) $t ), array_keys( $valid ) ) );
    $check( 'Importes no válidos', [ null ] === array_values( array_unique( array_map( [ WalletPayments::class, 'parse_amount' ], [ '', '-5', '20,555', 'abc', '1e3', '1,2,3', '0x10' ] ), SORT_REGULAR ) ) );

    CardPayments::use_config( new RedsysConfig( '999008881', '1', $test_key ) );
    $ana = $member( 'ana', ChargeMethod::TPV, true, 20 );
    $bea = $member( 'bea', ChargeMethod::TPV, true, 100 );
    $leo = $member( 'leo', ChargeMethod::OTHER, false, 30, CustomFields::STATUS_LEFT );
    $eva = $member( 'eva', ChargeMethod::TPV, true, 0 );
    $ivo = $member( 'ivo', ChargeMethod::TPV, true, 10 );
    $r_ana = $receipt( $ana, 47 );
    $r_bea = $receipt( $bea, 47 );
    $r_leo = $receipt( $leo, 47 );
    $r_eva = $receipt( $eva, 47 );
    $r_ivo = $receipt( $ivo, 47 );
    $r_old = $receipt( $ana, 15, '2001-03' );
    WalletNotices::flush();

    // --- Before the approval ---
    MonthlyCharges::use_today( '2001-04-01' );
    $check( 'Sin aprobar: el del mes cerrado y sin formulario', 'sulayr_wallet_closed' === $error( $pay( $r_ana, '5' ) ) && '' === $form( $r_ana ) );
    $check( 'Sin aprobar: el atrasado sí se puede pagar', '' !== $form( $r_old ) && '' === $error( $pay( $r_old, '2,50' ) ) && 12.5 === $left( $r_old ) );

    // --- Approved: notice email ---
    WalletNotices::flush();
    $mails = [];
    MonthlyCharges::approve( '2001-04', 1 );
    MonthlyCharges::run();
    $check( 'Aviso previo con saldo: importe y último día', false !== strpos( $mails_to( $ana ), 'Tienes 17,50 € en tu monedero' ) && false !== strpos( $mails_to( $ana ), "hasta el 4 de {$month}, incluido" ) );
    $check( 'Aviso previo sin saldo: sin párrafo ni marcador', '' !== $mails_to( $eva ) && false === strpos( $mails_to( $eva ), 'monedero' ) );

    // --- Form ---
    MonthlyCharges::use_today( '2001-04-02' );
    $html = $form( $r_ana );
    $check( 'Formulario: máximo puesto, saldo y lo que irá a la tarjeta', false !== strpos( $html, 'value="17,50"' ) && false !== strpos( $text( $html ), 'Saldo: 17,50 €' ) && false !== strpos( $text( $html ), "Quedarán 29,50 €, que cargaremos en tu tarjeta el 5 de {$month}." ) );
    $check( 'Formulario: el saldo cubre todo', false !== strpos( $text( $form( $r_bea ) ), 'no cargaremos nada en tu tarjeta' ) && false !== strpos( $form( $r_bea ), 'value="47,00"' ) );
    $check( 'Formulario de una baja con otro medio: sin tarjeta', false !== strpos( $text( $form( $r_leo ) ), 'Quedarán 17,00 € pendientes de pago.' ) );
    $check( 'Sin saldo no hay formulario', '' === $form( $r_eva ) );

    // --- Limits ---
    $check( 'Más que el saldo: no', 'sulayr_payment_wallet' === $error( $pay( $r_ana, '17,51' ) ) );
    $check( 'Más que lo pendiente: no', 'sulayr_payment_amount' === $error( $pay( $r_bea, '47,01' ) ) );
    $check( 'Cero o texto: no', 'sulayr_wallet_amount' === $error( $pay( $r_bea, '0' ) ) && 'sulayr_wallet_amount' === $error( $pay( $r_bea, 'todo' ) ) );
    $check( 'El recibo de otro socio: no', 'sulayr_wallet_receipt' === $error( WalletPayments::pay( $ana, $r_bea, '5', 4700 ) ) );
    $check( 'Nada de eso ha tocado los recibos ni los saldos', 47.0 === $left( $r_ana ) && 47.0 === $left( $r_bea ) && 17.5 === WalletLedger::balance( $ana ) && 100.0 === WalletLedger::balance( $bea ) );

    // --- Partial, in full and repeated ---
    $mails = [];
    $pay( $r_ana, '17,50' );
    WalletNotices::flush();
    $check( 'Pago parcial: queda el resto, saldo a cero y estado parcial', 29.5 === $left( $r_ana ) && 0.0 === WalletLedger::balance( $ana ) && Receipts::STATUS_PARTIAL === Receipts::get( $r_ana )->status );
    $check( 'Email del monedero: cuánto queda y cuándo se carga', 1 === count( $mails ) && false !== strpos( $mails_to( $ana ), "quedan 29,50 €, que cargaremos en tu tarjeta el 5 de {$month}." ) );
    $payment = Receipts::payments( $r_ana )[0];
    $check( 'El pago queda a nombre del socio', Receipts::METHOD_WALLET === $payment->method && $ana === (int) $payment->created_by && '2001-04-02' === $payment->paid_on );

    $mails = [];
    $pay( $r_bea, '20' );
    $check( 'Repetir el mismo formulario no paga dos veces', 'sulayr_wallet_changed' === $error( $pay( $r_bea, '20', 4700 ) ) && 27.0 === $left( $r_bea ) && 80.0 === WalletLedger::balance( $bea ) );
    $pay( $r_bea, '27' );
    WalletNotices::flush();
    $check( 'Pago total: recibo pagado, sin formulario, y lo dice el email', Receipts::STATUS_PAID === Receipts::get( $r_bea )->status && '' === $form( $r_bea ) && false !== strpos( $mails_to( $bea ), 'queda pagado.' ) );
    $check( 'Pagado: no admite más', 'sulayr_wallet_paid' === $error( $pay( $r_bea, '1' ) ) );
    $check( 'Una baja con otro medio también paga', '' === $error( $pay( $r_leo, '30' ) ) && 17.0 === $left( $r_leo ) );

    // --- Email text saved without the placeholder ---
    $old_text = fn() => '<p>Saldo: {saldo}</p>';
    add_filter( 'acf/load_value/name=email_wallet_movement_body', $old_text, 100 );
    WalletLedger::add( $leo, 5, 'Otro ingreso', '2001-04-02' );
    WalletNotices::flush();
    $mails = [];
    $pay( $r_leo, '1' );
    WalletNotices::flush();
    $check( 'Texto guardado sin el marcador: sale al final', false !== strpos( $mails_to( $leo ), 'quedan 16,00 € pendientes de pago.' ) );
    $mails = [];
    WalletLedger::add( $leo, -1, 'Pedido', '2001-04-02' );
    WalletNotices::flush();
    $check( 'Un cargo que no es de un recibo no lo dice', '' !== $mails_to( $leo ) && false === strpos( $mails_to( $leo ), 'recibo' ) );
    remove_filter( 'acf/load_value/name=email_wallet_movement_body', $old_text, 100 );

    // --- With a card payment in progress ---
    wp_set_current_user( $ivo );
    $start = CardPayments::start( $ivo, $r_ivo, true );
    $check( 'Con la página del banco abierta: se espera', is_array( $start ) && 'sulayr_wallet_busy' === $error( $pay( $r_ivo, '5' ) ) && '' === $form( $r_ivo ) );
    $wpdb->update( TpvTransactions::table(), [ 'created_at' => '2001-01-01 00:00:00' ], [ 'id' => (int) $start['transaction']->id ] );
    $check( 'Abandonada más de 30 minutos: ya se puede', '' !== $form( $r_ivo ) );

    // Another connection holding the locks, as a simultaneous request would.
    $other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
    $other->query( $other->prepare( 'SELECT GET_LOCK(%s, 0)', TpvTransactions::lock_name( $r_ivo ) ) );
    $check( 'Cobro con tarjeta a la vez: no paga con el monedero', 'sulayr_wallet_busy' === $error( $pay( $r_ivo, '5' ) ) );
    $check( 'Pago con monedero a la vez: no abre la página del banco', 'sulayr_tpv_in_flight' === $error( CardPayments::start( $ivo, $r_ivo, true ) ) );
    $other->query( $other->prepare( 'SELECT RELEASE_LOCK(%s)', TpvTransactions::lock_name( $r_ivo ) ) );
    $other->query( $other->prepare( 'SELECT GET_LOCK(%s, 0)', 'sulayr_wallet_' . $ivo ) );
    $check( 'Otro pago con el mismo monedero a la vez: no', 'sulayr_payment_wallet' === $error( $pay( $r_ivo, '5' ) ) && 47.0 === $left( $r_ivo ) );
    $other->close();

    // --- Approval cancelled ---
    MonthlyCharges::unapprove( '2001-04' );
    $check( 'Aprobación anulada: se cierra y los pagos hechos siguen', 'sulayr_wallet_closed' === $error( $pay( $r_ivo, '5' ) ) && 29.5 === $left( $r_ana ) );
    MonthlyCharges::approve( '2001-04', 1 );

    // --- Charge day ---
    MonthlyCharges::use_today( '2001-04-04' );
    $check( 'El día 4 sigue abierto', '' !== $form( $r_ivo ) );
    MonthlyCharges::use_today( '2001-04-05' );
    $check( 'El día 5, antes del cobro: cerrado', 'sulayr_wallet_closed' === $error( $pay( $r_ivo, '5' ) ) && '' === $form( $r_ivo ) );
    $mails = [];
    $code = '0190';
    MonthlyCharges::run();
    sort( $charged );
    $check( 'El cobro carga solo lo que falta y nada al que ya pagó', [ 2950, 4700, 4700 ] === $charged );
    $check( 'Aprobado el mismo día del cobro: sin párrafo del monedero', '' !== $mails_to( $ivo ) && false === strpos( $mails_to( $ivo ), 'monedero' ) );
    $check( 'Cobro fallido: se abre otra vez, sin prometer un cargo', false !== strpos( $text( $form( $r_ivo ) ), 'Quedarán 37,00 € pendientes de pago.' ) );
    $pay( $r_ivo, '10' );
    $charged = [];
    $code = '0000';
    MonthlyCharges::use_today( '2001-04-08' );
    MonthlyCharges::run();
    sort( $charged );
    $check( 'El reintento carga solo el resto', [ 2950, 3700, 4700 ] === $charged && Receipts::STATUS_PAID === Receipts::get( $r_ivo )->status );

    // --- A manager undoes it ---
    wp_set_current_user( 1 );
    $twenty = array_values( array_filter( Receipts::payments( $r_bea ), fn( $row ) => 20.0 === (float) $row->amount ) )[0];
    Receipts::delete_payment( (int) $twenty->id, 'Prueba' );
    $check( 'Borrar el pago devuelve el importe al monedero', 20.0 === $left( $r_bea ) && 73.0 === WalletLedger::balance( $bea ) );
} catch ( Throwable $e ) {
    $check( 'Excepción: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine(), false );
} finally {
    WalletNotices::flush();
    MonthlyCharges::use_today( null );
    CardPayments::use_config( null );
    CardCharges::use_transport( null );
    update_option( MonthlyCharges::OPTION, $saved_option, false );
    wp_clear_scheduled_hook( MonthlyCharges::HOOK_NOW );
    wp_set_current_user( 1 );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    if ( is_multisite() ) {
        require_once ABSPATH . 'wp-admin/includes/ms.php';
    }
    foreach ( $receipt_ids as $id ) {
        $wpdb->delete( Receipts::lines_table(), [ 'receipt_id' => $id ] );
        $wpdb->delete( Receipts::payments_table(), [ 'receipt_id' => $id ] );
        $wpdb->delete( TpvTransactions::table(), [ 'receipt_id' => $id ] );
        $wpdb->delete( Receipts::table(), [ 'id' => $id ] );
    }
    foreach ( $users as $id ) {
        foreach ( get_posts( [ 'post_type' => WalletPostType::POST_TYPE_NAME, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => CustomFields::WALLET_ATHLETE, 'meta_value' => (string) $id ] ) as $post_id ) {
            wp_delete_post( $post_id, true );
        }
        is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id );
        foreach ( [ MembersSchema::LOG, MembersSchema::CONSENTS, MembersSchema::PAYMENT_CARDS ] as $table ) {
            $wpdb->delete( MembersSchema::table( $table ), [ 'user_id' => $id ], [ '%d' ] );
        }
    }
}

echo "\n" . ( 0 === $fails ? 'Todo correcto.' : "{$fails} comprobaciones fallidas." ) . "\n";
exit( $fails > 0 ? 1 : 0 );

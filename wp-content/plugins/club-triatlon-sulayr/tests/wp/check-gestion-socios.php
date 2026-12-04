<?php
/**
 * Comprobación de la gestión de socios, fase 1 (SPEC-ALTAS §22.5). Solo en local.
 *
 *   wp eval-file wp-content/plugins/club-triatlon-sulayr/tests/wp/check-gestion-socios.php
 *
 * Crea socios, recibos y solicitudes de prueba, intercepta los emails y
 * comprueba G-c y G-g a G-o: deuda del listado, edición de datos desde la
 * ficha, cambio de email por el gestor y por el socio, nombre bloqueado en
 * Mi cuenta, sincronización con reservas (si está activo), recálculo del
 * ranking y fecha límite de las solicitudes. Lo borra todo al terminar.
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Admin\MemberDataForm;
use ClubTriatlonSulayr\Modules\Members\Admin\MemberListData;
use ClubTriatlonSulayr\Modules\Members\Admin\MembersMenu;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Join\ReservationsSync;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\AccountDetails;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\MemberLog;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;
use ClubTriatlonSulayr\Modules\Payments\ChargeMethod;
use ClubTriatlonSulayr\Modules\Payments\PaymentCards;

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

$mails = [];
$catch_mail = function ( $return, $atts ) use ( &$mails ) {
    $mails[] = $atts;
    return true;
};
add_filter( 'pre_wp_mail', $catch_mail, 10, 2 );
$mail_to = function ( string $email ) use ( &$mails ): array {
    return array_values( array_filter( $mails, function ( $m ) use ( $email ) {
        return in_array( $email, (array) $m['to'], true );
    } ) );
};

global $wpdb;
$users = [];
$receipt_ids = [];
$request_ids = [];
$today = current_time( 'Y-m-d' );
$swimmers = $wpdb->base_prefix . '2_sulayr_swim_swimmers';
$reservations = class_exists( '\\SulayrReservas\\Sync\\SyncService' ) && $swimmers === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $swimmers ) );
$admin = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
wp_set_current_user( (int) ( $admin[0] ?? 1 ) );

// DNI válido a partir de un número.
$dni = function ( int $n ): string {
    return sprintf( '%08d', $n ) . 'TRWAGMYFPDXBNJZSQVHLCKE'[ $n % 23 ];
};

try {
    $make = function ( string $login, string $first, string $last, string $role = 'athlete', int $dni_number = 0 ) use ( &$users, $dni ) {
        $id = wp_insert_user( [ 'user_login' => $login, 'user_email' => $login . '@example.invalid', 'user_pass' => 'Prueba-' . $login, 'first_name' => $first, 'last_name' => $last, 'role' => $role ] );
        if ( is_wp_error( $id ) ) {
            throw new RuntimeException( $id->get_error_message() );
        }
        $users[] = (int) $id;
        if ( 'athlete' === $role ) {
            update_user_meta( $id, CustomFields::USER_PROFILE_ATHLETE_STATUS, CustomFields::STATUS_ACTIVE );
            update_user_meta( $id, CustomFields::USER_PROFILE_DNI, $dni( $dni_number ) );
            update_user_meta( $id, CustomFields::USER_PROFILE_PHONE, '600000' . substr( (string) $dni_number, -3 ) );
            update_user_meta( $id, CustomFields::USER_PROFILE_BIRTH, '19900115' );
            update_user_meta( $id, CustomFields::MEMBER_SEX, CustomFields::SEX_MALE );
            // Con natación, para que reservas le cree ficha.
            update_user_meta( $id, CustomFields::USER_PROFILE_SWIMMING, '1' );
        }
        return (int) $id;
    };
    $a = $make( 'gs_test_a', 'Ana', 'Prueba Gestión', 'athlete', 99000101 );
    $b = $make( 'gs_test_b', 'Bruno', 'Prueba Gestión', 'athlete', 99000102 );
    $customer = $make( 'gs_test_cliente', 'Clara', 'Cliente Tienda', 'customer' );

    // G-c. Deuda: impagado (mes pasado, pagado en parte) y pendiente (mes siguiente).
    $receipts_table = MembersSchema::table( MembersSchema::RECEIPTS );
    $payments_table = MembersSchema::table( MembersSchema::RECEIPT_PAYMENTS );
    $receipt = function ( int $user_id, string $period, float $total, float $paid ) use ( $wpdb, $receipts_table, $payments_table, &$receipt_ids ) {
        $wpdb->insert( $receipts_table, [ 'number' => 'GS-' . $user_id . '-' . $period, 'user_id' => $user_id, 'period' => $period, 'total' => $total, 'status' => $paid > 0 ? 'parcial' : 'pendiente', 'generated_at' => current_time( 'mysql' ) ] );
        $id = (int) $wpdb->insert_id;
        $receipt_ids[] = $id;
        if ( $paid > 0 ) {
            $wpdb->insert( $payments_table, [ 'receipt_id' => $id, 'amount' => $paid, 'paid_on' => current_time( 'Y-m-d' ), 'method' => 'prueba', 'created_at' => current_time( 'mysql' ) ] );
        }
    };
    $past = ( new DateTimeImmutable( $today ) )->modify( 'first day of -2 months' )->format( 'Y-m' );
    $next = ( new DateTimeImmutable( $today ) )->modify( 'first day of +1 month' )->format( 'Y-m' );
    $receipt( $a, $past, 30.0, 10.0 );
    $receipt( $b, $next, 25.0, 0.0 );
    $rows = MemberListData::rows( $today );
    $sum = function ( int $user_id ): float {
        $total = 0.0;
        foreach ( Receipts::for_user( $user_id ) as $r ) {
            $total += Receipts::outstanding( $r );
        }
        return round( $total, 2 );
    };
    $check( 'G-c. Recibo pasado de plazo: impagado 20 €', 20.0 === $rows[ $a ]['debt']['amount'] && true === $rows[ $a ]['debt']['unpaid'] );
    $check( 'G-c. Recibo en plazo: pendiente 25 €, no impagado', 25.0 === $rows[ $b ]['debt']['amount'] && false === $rows[ $b ]['debt']['unpaid'] );
    $check( 'G-c. El importe coincide con el bloque de recibos', $sum( $a ) === $rows[ $a ]['debt']['amount'] && $sum( $b ) === $rows[ $b ]['debt']['amount'] );
    $check( 'G-c. Búsqueda sin tildes ni mayúsculas (gestion, DNI)', false !== strpos( $rows[ $a ]['search'], 'gestion' ) && false !== strpos( $rows[ $a ]['search'], strtolower( $dni( 99000101 ) ) ) );
    $check( 'El listado no incluye a quien no es deportista', ! isset( $rows[ $customer ] ) );

    if ( $reservations ) {
        ReservationsSync::sync( $a );
        ReservationsSync::sync( $b );
        $check( 'Reservas: fichas de nadador de prueba creadas', 2 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$swimmers} WHERE user_id IN (%d, %d)", $a, $b ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    // G-g. Edición desde la ficha: solo se registran los campos cambiados.
    $log_table = MembersSchema::table( MembersSchema::LOG );
    $log_start = (int) $wpdb->get_var( 'SELECT COALESCE(MAX(id),0) FROM ' . $log_table ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    $input = MemberDataForm::current( $a );
    $input['first_name'] = 'Anabel';
    $input['phone'] = '611 222 333';
    $input['tshirt'] = 'M';
    $input['sex'] = CustomFields::SEX_FEMALE;
    $parsed = MemberDataForm::validate( $a, $input );
    $check( 'G-g. Datos válidos sin errores', [] === $parsed['errors'] );
    $changed = MemberLog::with_note( 'Editado desde la ficha', function () use ( $a, $parsed ) {
        return MemberDataForm::save( $a, $parsed['data'] );
    } );
    $check( 'G-g. Cuatro campos cambiados', 4 === $changed );
    $logged = $wpdb->get_results( $wpdb->prepare( "SELECT field, note FROM {$log_table} WHERE user_id = %d AND id > %d", $a, $log_start ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $fields = wp_list_pluck( $logged, 'field' );
    $check( 'G-g. Registro con los campos cambiados y la nota', [] === array_diff( [ 'first_name', CustomFields::USER_PROFILE_PHONE, CustomFields::MEMBER_TSHIRT_SIZE, CustomFields::MEMBER_SEX ], $fields ) && [ 'Editado desde la ficha' ] === array_values( array_unique( wp_list_pluck( $logged, 'note' ) ) ) );
    $check( 'G-g. Los campos sin tocar no salen en el registro', false === in_array( 'last_name', $fields, true ) && false === in_array( CustomFields::USER_PROFILE_DNI, $fields, true ) );
    $check( 'G-g. Guardar sin cambios no cambia nada', 0 === MemberDataForm::save( $a, MemberDataForm::validate( $a, MemberDataForm::current( $a ) )['data'] ) );

    // G-j. El sexo anota el recálculo del ranking del socio.
    $pending = new ReflectionProperty( \ClubTriatlonSulayr\Modules\Ranking\RankingService::class, 'pending_users' );
    $pending->setAccessible( true );
    $check( 'G-j. Cambiar el sexo anota el recálculo del ranking', isset( $pending->getValue()[ $a ] ) );

    // G-h. Errores: no guardan nada.
    $bad = MemberDataForm::current( $a );
    $bad['dni'] = '12345678A';
    $check( 'G-h. DNI con letra incorrecta', isset( MemberDataForm::validate( $a, $bad )['errors']['dni'] ) );
    $bad = MemberDataForm::current( $a );
    $bad['dni'] = $dni( 99000102 );
    $check( 'G-h. DNI de otra cuenta', isset( MemberDataForm::validate( $a, $bad )['errors']['dni'] ) );
    $bad = MemberDataForm::current( $a );
    $bad['email'] = 'gs_test_b@example.invalid';
    $check( 'G-h. Email de otra cuenta', isset( MemberDataForm::validate( $a, $bad )['errors']['email'] ) );
    $bad = MemberDataForm::current( $a );
    $bad['birth_date'] = ( new DateTimeImmutable( $today ) )->modify( '-12 years' )->format( 'Y-m-d' );
    $errors = MemberDataForm::validate( $a, $bad )['errors'];
    $check( 'G-h. Menor sin tutor', isset( $errors['guardian_name'], $errors['guardian_dni'], $errors['guardian_phone'], $errors['guardian_email'] ) );

    // G-k. «Tarjeta» sin tarjeta se guarda.
    $input = MemberDataForm::current( $a );
    $input['charge_method'] = ChargeMethod::TPV;
    MemberDataForm::save( $a, MemberDataForm::validate( $a, $input )['data'] );
    $check( 'G-k. Medio «Tarjeta» guardado sin tarjeta', ChargeMethod::TPV === ChargeMethod::stored( $a ) && null === PaymentCards::active( $a ) );

    // G-i. El gestor cambia el email.
    $mails = [];
    $input = MemberDataForm::current( $a );
    $input['email'] = 'gs_test_a_nuevo@example.invalid';
    MemberDataForm::save( $a, MemberDataForm::validate( $a, $input )['data'] );
    do_action( 'shutdown' );
    clean_user_cache( $a );
    $check( 'G-i. Email cambiado al momento', 'gs_test_a_nuevo@example.invalid' === get_userdata( $a )->user_email );
    $check( 'G-i. Entra con el email nuevo', ! is_wp_error( wp_authenticate( 'gs_test_a_nuevo@example.invalid', 'Prueba-gs_test_a' ) ) );
    $check( 'G-i. Aviso de WordPress a la dirección antigua', 1 === count( $mail_to( 'gs_test_a@example.invalid' ) ) );
    if ( $reservations ) {
        $swimmer = $wpdb->get_row( $wpdb->prepare( "SELECT first_name, email, phone FROM {$swimmers} WHERE user_id = %d", $a ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $check( 'G-i/G-n. Reservas con el email, el nombre y el teléfono nuevos', null !== $swimmer && 'gs_test_a_nuevo@example.invalid' === $swimmer->email && 'Anabel' === $swimmer->first_name && '611 222 333' === $swimmer->phone );

        // G-n. Un cambio de teléfono por otra vía (perfil de deportista, user-edit.php) también llega.
        update_user_meta( $a, CustomFields::USER_PROFILE_PHONE, '622 333 444' );
        do_action( 'shutdown' );
        $check( 'G-n. Teléfono cambiado fuera de la ficha llega a reservas', '622 333 444' === $wpdb->get_var( $wpdb->prepare( "SELECT phone FROM {$swimmers} WHERE user_id = %d", $a ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    } else {
        echo "--    Reservas no está activo: sin comprobar G-n.\n";
    }

    // G-l. El socio pide el cambio en Mi cuenta.
    $token_of = function ( array $mail ): string {
        return preg_match( '/sulayr_email_confirmar=([A-Za-z0-9]+)/', (string) $mail['message'], $m ) ? $m[1] : '';
    };
    $mails = [];
    $check( 'G-l. Petición enviada', AccountDetails::request( $b, 'gs_test_b_nuevo@example.invalid' ) );
    $first = $mail_to( 'gs_test_b_nuevo@example.invalid' );
    $check( 'G-l. Enlace a la dirección nueva y el email no cambia aún', 1 === count( $first ) && 'gs_test_b@example.invalid' === get_userdata( $b )->user_email );
    $old_token = $token_of( $first[0] );
    AccountDetails::request( $b, 'gs_test_b_nuevo@example.invalid' );
    $new_token = $token_of( $mail_to( 'gs_test_b_nuevo@example.invalid' )[1] ?? [ 'message' => '' ] );
    $check( 'G-l. El enlace de una petición sustituida no vale', 'caducado' === AccountDetails::confirm( $b, $old_token ) );
    $check( 'G-l. Enlace bueno: cambia', 'ok' === AccountDetails::confirm( $b, $new_token ) && 'gs_test_b_nuevo@example.invalid' === get_userdata( $b )->user_email );
    $check( 'G-l. La dirección antigua recibe el aviso', 1 === count( $mail_to( 'gs_test_b@example.invalid' ) ) );
    $check( 'G-l. Enlace ya usado no vale', 'caducado' === AccountDetails::confirm( $b, $new_token ) );
    AccountDetails::request( $b, 'gs_test_b_otro@example.invalid' );
    $token = $token_of( $mail_to( 'gs_test_b_otro@example.invalid' )[0] );
    $data = get_user_meta( $b, AccountDetails::META, true );
    $data['expires'] = time() - 1;
    update_user_meta( $b, AccountDetails::META, $data );
    $check( 'G-l. Enlace caducado no vale', 'caducado' === AccountDetails::confirm( $b, $token ) && 'gs_test_b_nuevo@example.invalid' === get_userdata( $b )->user_email );
    AccountDetails::request( $b, 'gs_test_cliente@example.invalid' );
    $token = $token_of( $mail_to( 'gs_test_cliente@example.invalid' )[0] );
    $check( 'G-l. Email cogido por otra cuenta entretanto: no cambia', 'en_uso' === AccountDetails::confirm( $b, $token ) && 'gs_test_b_nuevo@example.invalid' === get_userdata( $b )->user_email );
    do_action( 'shutdown' );
    if ( $reservations ) {
        $check( 'G-l. Reservas con el email confirmado', 'gs_test_b_nuevo@example.invalid' === $wpdb->get_var( $wpdb->prepare( "SELECT email FROM {$swimmers} WHERE user_id = %d", $b ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    // G-m. Nombre bloqueado para deportistas, no para clientes.
    if ( null === WC()->session ) {
        WC()->session = new WC_Session_Handler();
        WC()->session->init();
    }
    $account = new AccountDetails();
    $mails = [];
    $posted = (object) [ 'ID' => $b, 'first_name' => 'Otro', 'last_name' => 'Nombre', 'display_name' => get_userdata( $b )->display_name, 'user_email' => 'gs_test_b_mi_cuenta@example.invalid' ];
    $account->on_save( new WP_Error(), $posted );
    $check( 'G-m. Deportista: se reponen nombre y apellidos', 'Bruno' === $posted->first_name && 'Prueba Gestión' === $posted->last_name );
    $check( 'G-l. Deportista: WooCommerce no guarda el email nuevo, se envía el enlace', 'gs_test_b_nuevo@example.invalid' === $posted->user_email && 1 === count( $mail_to( 'gs_test_b_mi_cuenta@example.invalid' ) ) );
    $posted = (object) [ 'ID' => $customer, 'first_name' => 'Clarisa', 'last_name' => 'Nueva', 'display_name' => 'Clarisa', 'user_email' => 'gs_test_cliente_2@example.invalid' ];
    $account->on_save( new WP_Error(), $posted );
    $check( 'G-m. Cliente de la tienda: sin cambios en su flujo', 'Clarisa' === $posted->first_name && 'gs_test_cliente_2@example.invalid' === $posted->user_email );
    wc_clear_notices();

    // G-o. Fecha límite.
    $deadline = function ( string $effective, string $day ): string {
        return MemberChanges::deadline( $effective, $day )['state'];
    };
    $check( 'G-o. A más de 3 días: en plazo', MemberChanges::DEADLINE_OK === $deadline( '2027-01-01', '2026-12-27' ) );
    $check( 'G-o. A 3 días: próxima (ámbar)', MemberChanges::DEADLINE_SOON === $deadline( '2027-01-01', '2026-12-28' ) );
    $check( 'G-o. El último día: próxima', MemberChanges::DEADLINE_SOON === $deadline( '2027-01-01', '2026-12-31' ) );
    $check( 'G-o. Pasada: vencida (rojo), con la fecha del mes siguiente', MemberChanges::DEADLINE_LATE === $deadline( '2027-01-01', '2027-01-01' ) && '2027-02-01' === MemberChanges::deadline( '2027-01-01', '2027-01-01' )['next'] );

    $requested = MemberDates::add_days( $today, -3 );
    $wpdb->insert( MembersSchema::table( MembersSchema::REQUESTS ), [ 'type' => MemberChanges::TYPE_MEMBER_TYPE, 'user_id' => $b, 'status' => MemberChanges::STATUS_PENDING, 'data' => (string) wp_json_encode( [ 'member_type' => 'junta', 'origin' => MemberChanges::BY_MEMBER ] ), 'effective_date' => $requested, 'created_at' => current_time( 'mysql' ) ] );
    $request_ids[] = (int) $wpdb->insert_id;
    $rows = MemberListData::rows( $today );
    $check( 'G-o. Listado: solicitud vencida', MemberChanges::DEADLINE_LATE === ( $rows[ $b ]['pending']['deadline']['state'] ?? '' ) );
    $check( 'G-o. Ficha y bandeja: aviso en rojo', false !== strpos( MembersMenu::deadline_html( $requested ), 'sulayr-flag-danger' ) );
    $mails = [];
    $next_month = MemberDates::first_of_month_after( $today );
    $result = MemberChanges::approve( end( $request_ids ), $next_month );
    $sent = $mail_to( 'gs_test_b_nuevo@example.invalid' );
    $check( 'G-o. Aprobada vencida: programada para el mes siguiente', true === $result && $next_month === (string) MemberChanges::get( end( $request_ids ) )->effective_date );
    $check( 'G-o. El email al socio explica la fecha', 1 === count( $sent ) && false !== strpos( wp_strip_all_tags( (string) $sent[0]['message'] ), 'en lugar del ' . MemberDates::show( $requested ) ) );

    // Plantilla nueva en los ajustes.
    $check( 'G20. Plantilla email_confirm con sus marcadores', false !== strpos( (string) MemberSettings::get( 'email_confirm_body' ), '{enlace}' ) && false !== strpos( (string) MemberSettings::get( 'email_confirm_body' ), '{caduca}' ) );
} catch ( Throwable $e ) {
    $check( 'Excepción: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine(), false );
} finally {
    remove_filter( 'pre_wp_mail', $catch_mail, 10 );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    foreach ( $receipt_ids as $id ) {
        $wpdb->delete( MembersSchema::table( MembersSchema::RECEIPT_PAYMENTS ), [ 'receipt_id' => $id ], [ '%d' ] );
        $wpdb->delete( MembersSchema::table( MembersSchema::RECEIPTS ), [ 'id' => $id ], [ '%d' ] );
    }
    foreach ( $users as $id ) {
        foreach ( [ MembersSchema::REQUESTS, MembersSchema::TASKS, MembersSchema::LOG, MembersSchema::MEMBER_TYPES, MembersSchema::SERVICES, MembersSchema::STATUS_PERIODS ] as $table ) {
            $wpdb->delete( MembersSchema::table( $table ), [ 'user_id' => $id ], [ '%d' ] );
        }
        if ( $reservations ) {
            $wpdb->delete( $swimmers, [ 'user_id' => $id ], [ '%d' ] );
        }
        is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id );
    }
}

echo "\n" . ( 0 === $fails ? 'Todo correcto.' : "{$fails} comprobaciones fallidas." ) . "\n";

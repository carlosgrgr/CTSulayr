<?php
/**
 * Comprobación de la gestión de socios, fase 2 (SPEC-ALTAS §23.5). Solo en local.
 *
 *   wp eval-file wp-content/plugins/club-triatlon-sulayr/tests/wp/check-gestion-socios-fase2.php
 *
 * Crea socios, servicios, recibos y solicitudes de prueba, intercepta los
 * emails y comprueba H-a, H-b, H-c y H-f a H-j: firma de los recibos con
 * FeeCalculator, comparativa igual al recibo que se genera, consecuencias,
 * aprobar y rechazar desde la página de la solicitud, «Al momento» según
 * los pagos del mes, email al club con resumen y enlace, registro de los
 * emails y «Pendiente de cobro». Lo borra todo al terminar.
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Admin\AdminForms;
use ClubTriatlonSulayr\Modules\Members\Admin\MemberActions;
use ClubTriatlonSulayr\Modules\Members\Admin\MemberListData;
use ClubTriatlonSulayr\Modules\Members\Admin\RequestsPage;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Join\MemberMailer;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\ChangeComparison;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\MemberLog;
use ClubTriatlonSulayr\Modules\Members\MemberServices;
use ClubTriatlonSulayr\Modules\Members\MemberTypes;
use ClubTriatlonSulayr\Modules\Members\Receipts\Outstanding;
use ClubTriatlonSulayr\Modules\Members\Receipts\ReceiptCalculator;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;
use ClubTriatlonSulayr\Modules\Members\StatusPeriods;
use ClubTriatlonSulayr\Modules\Members\Subsidies;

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
$mail_fails = false;
$catch_mail = function ( $return, $atts ) use ( &$mails, &$mail_fails ) {
    $mails[] = $atts;
    return ! $mail_fails;
};
add_filter( 'pre_wp_mail', $catch_mail, 10, 2 );
$mail_to = function ( string $email ) use ( &$mails ): array {
    return array_values( array_filter( $mails, function ( $m ) use ( $email ) {
        return in_array( $email, (array) $m['to'], true );
    } ) );
};
// Con los textos nuevos de la fase 2 aunque los guardados sean los de antes (en PROD se pegan en el despliegue, H18).
$new_texts = function () {
    return null;
};
$new_text_fields = [ 'email_request_club_body', 'email_change_result_body' ];
foreach ( $new_text_fields as $field ) {
    add_filter( 'acf/load_value/name=' . $field, $new_texts, 99 );
}
$text = function ( array $mail ): string {
    return preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $mail['message'] ) );
};

global $wpdb;
$users = [];
$receipt_ids = [];
$subsidy_ids = [];
$today = current_time( 'Y-m-d' );
$period = substr( $today, 0, 7 );
$admin = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
wp_set_current_user( (int) ( $admin[0] ?? 1 ) );

$base = ServiceCatalog::base();
$coach = ServiceCatalog::get_by_slug( 'entrenamiento-generico' );
$swim = ServiceCatalog::get_by_slug( 'natacion' );
if ( null === $base || null === $coach || null === $swim ) {
    echo "Faltan los servicios cuota-base, entrenamiento-generico o natacion en el catálogo.\n";
    return;
}
$coach_option = (string) array_keys( $coach->options )[0];
$types = array_keys( \ClubTriatlonSulayr\Modules\Members\MemberSettings::member_types() );

try {
    $make = function ( string $login, string $first ) use ( &$users ) {
        $id = wp_insert_user( [ 'user_login' => $login, 'user_email' => $login . '@example.invalid', 'user_pass' => 'Prueba-' . $login, 'first_name' => $first, 'last_name' => 'Prueba Fase Dos', 'role' => 'athlete' ] );
        if ( is_wp_error( $id ) ) {
            throw new RuntimeException( $id->get_error_message() );
        }
        $users[] = (int) $id;
        update_user_meta( $id, CustomFields::USER_PROFILE_ATHLETE_STATUS, CustomFields::STATUS_ACTIVE );
        return (int) $id;
    };
    // Socio desde el día 1 de hace tres meses: sin prorrateo ni matrícula en los meses que se miran.
    $since = ( new DateTimeImmutable( $today ) )->modify( 'first day of -3 months' )->format( 'Y-m-d' );
    $member = function ( string $login, string $first, array $services ) use ( $make, $since, $types ) {
        $id = $make( $login, $first );
        StatusPeriods::open( $id, CustomFields::STATUS_ACTIVE, $since );
        MemberTypes::set( $id, (string) $types[0], $since );
        foreach ( $services as $service_id => $option ) {
            MemberServices::open( $id, (int) $service_id, (string) $option, $since, MemberServices::ORIGIN_MANAGER );
        }
        return $id;
    };
    $all = [ $base->id => '', $coach->id => $coach_option, $swim->id => '' ];
    $a = $member( 'gs2_test_a', 'Ana', $all );
    $b = $member( 'gs2_test_b', 'Bruno', $all );
    $c = $member( 'gs2_test_c', 'Carla', [ $base->id => '', $swim->id => '' ] );

    // H-a. La firma de los recibos no cambia: FeeCalculator detrás de ReceiptCalculator.
    $lines = ReceiptCalculator::lines( $a, $period );
    $expected = 0.0;
    foreach ( ReceiptCalculator::catalog_for( array_keys( $all ), ReceiptCalculator::type_for_month( $a, $period ), $period . '-01' ) as $entry ) {
        $expected += null !== $entry['price'] ? (float) $entry['price']['amount'] : 0.0;
    }
    $check( 'H-a. El recibo del mes suma los precios del catálogo', null !== $lines && abs( ReceiptCalculator::sum( $lines ) - $expected ) < 0.005 );
    $check( 'H-a. La cuota del resumen coincide con el recibo', abs( ChangeComparison::monthly( $a, $all, ReceiptCalculator::type_for_month( $a, $period ), $period )['total'] - ReceiptCalculator::sum( $lines ) ) < 0.005 );

    // H-b. La comparativa da el mismo total «Después» que el recibo de ese mes, con subvención y cambio de tipo.
    $next = MemberChanges::proposed_date();
    $next_period = substr( $next, 0, 7 );
    $subsidy = Subsidies::create( $a, Subsidies::MODE_PERCENT, 50.0, [ $base->id ], $next, '', 'Prueba fase 2' );
    if ( is_int( $subsidy ) ) {
        $subsidy_ids[] = $subsidy;
    }
    $request = MemberChanges::request( $a, MemberChanges::TYPE_SERVICES, [ 'services' => [ [ 'service_id' => $base->id, 'option_key' => '' ], [ 'service_id' => $swim->id, 'option_key' => '' ] ] ] );
    $check( 'H-f. El socio puede pedir el cambio', is_int( $request ) );
    $row = MemberChanges::get( (int) $request );
    $data = ChangeComparison::for_change( $row );
    $check( 'H-b. La comparativa aplica la subvención del mes efectivo (H6)', ! empty( $data['after_subsidies'] ) && empty( $data['now_subsidies'] ) );
    $check( 'H-c. Consecuencias: sale del listado del entrenador', false !== strpos( implode( ' | ', $data['consequences'] ), 'entrenador' ) );
    $summary = ChangeComparison::summary( $data );
    $check( 'H-b. Resumen de una línea con quita y diferencia', false !== strpos( $summary, 'quita' ) && false !== strpos( $summary, '€/mes' ) );

    // H-h. El email al club lleva el resumen y el botón a su página.
    $club = array_values( array_filter( $mails, function ( $m ) {
        return false !== strpos( (string) $m['subject'], 'Bruno' ) || false !== strpos( (string) $m['subject'], 'Ana' );
    } ) );
    $check( 'H-h. Email al club con el resumen y el enlace', 1 === count( $club ) && false !== strpos( $text( $club[0] ), $summary ) && false !== strpos( (string) $club[0]['message'], esc_url( RequestsPage::change_url( (int) $request ) ) ) );

    // H-f. Aprobar desde su página: email con {servicios} y {cuota}.
    $result = MemberChanges::approve( (int) $request, $next );
    $sent = $mail_to( 'gs2_test_a@example.invalid' );
    $last = end( $sent );
    $check( 'H-f. Aprobada desde su página', true === $result && MemberChanges::STATUS_APPROVED === MemberChanges::get( (int) $request )->status );
    $check( 'H-f. El email al socio lleva servicios y cuota', false !== $last && false !== strpos( $text( $last ), Receipts::money( $data['after_total'] ) ) && false !== strpos( $text( $last ), $swim->title ) );
    // La tarea diaria la aplica el día efectivo; aquí se aplica ya para generar el recibo de ese mes.
    MemberChanges::apply( MemberChanges::get( (int) $request ) );
    $after = ReceiptCalculator::lines( $a, $next_period );
    $check( 'H-b. «Después» = recibo generado ese mes (con subvención)', null !== $after && abs( ReceiptCalculator::sum( $after ) - $data['after_total'] ) < 0.005 );

    // H-b con cambio de tipo (otro precio por tipo).
    $other = current( array_diff( $types, [ ReceiptCalculator::type_for_month( $b, $next_period ) ] ) );
    if ( false !== $other ) {
        $type_data = ChangeComparison::build( $b, MemberChanges::TYPE_MEMBER_TYPE, [ 'member_type' => $other ], $next );
        $scheduled = MemberChanges::schedule( $b, MemberChanges::TYPE_MEMBER_TYPE, [ 'member_type' => $other ], $next );
        $check( 'H-b. Cambio de tipo programado y con otra cuota', is_int( $scheduled ) && abs( $type_data['diff'] ) > 0.005 );
        MemberChanges::apply( MemberChanges::get( (int) $scheduled ) );
        $type_lines = ReceiptCalculator::lines( $b, $next_period );
        $check( 'H-b. Cambio de tipo: «Después» = recibo de ese mes', null !== $type_lines && abs( ReceiptCalculator::sum( $type_lines ) - $type_data['after_total'] ) < 0.005 );
    }

    // H-f. Rechazar una baja desde su página: email con el motivo.
    $leave = MemberChanges::request( $c, MemberChanges::TYPE_LEAVE, [ 'reason' => 'Prueba' ] );
    $leave_data = ChangeComparison::for_change( MemberChanges::get( (int) $leave ) );
    $check( 'H-c. Baja: total después 0 y pierde natación', $leave_data['leave'] && 0.0 === (float) $leave_data['after_total'] && false !== strpos( implode( ' | ', $leave_data['consequences'] ), 'natación' ) );
    $result = MemberChanges::reject( (int) $leave, 'Motivo de prueba fase 2' );
    $sent = $mail_to( 'gs2_test_c@example.invalid' );
    $check( 'H-f. Rechazada con el motivo en el email', true === $result && false !== end( $sent ) && false !== strpos( $text( end( $sent ) ), 'Motivo de prueba fase 2' ) );

    // H-f. La ficha ya no tiene formulario para aprobar (H12): solo el aviso con el enlace.
    $pending = MemberChanges::request( $b, MemberChanges::TYPE_LEAVE, [ 'reason' => 'Prueba' ] );
    ob_start();
    ( new MemberActions() )->render( $b );
    $html = (string) ob_get_clean();
    $check( 'H-f. La ficha enlaza a la solicitud y no la aprueba', false !== strpos( $html, esc_url( RequestsPage::change_url( (int) $pending ) ) ) && false === strpos( $html, 'value="aprobar"' ) );
    MemberChanges::annul( (int) $pending, 'Prueba' );

    // H-c. Al momento: el recibo del mes se regenera.
    $now_data = ChangeComparison::build( $c, MemberChanges::TYPE_SERVICES, [ 'services' => [ [ 'service_id' => $base->id, 'option_key' => '' ] ] ], $today, true );
    $check( 'H-c. Al momento: dice cómo queda el recibo del mes', '' !== (string) ( $now_data['immediate_receipt'] ?? '' ) );

    // H-g. «Al momento» según los pagos del recibo del mes.
    $receipts_table = MembersSchema::table( MembersSchema::RECEIPTS );
    $payments_table = MembersSchema::table( MembersSchema::RECEIPT_PAYMENTS );
    $wpdb->insert( $receipts_table, [ 'number' => 'GS2-' . $c . '-' . $period, 'user_id' => $c, 'period' => $period, 'total' => 40.0, 'status' => 'pendiente', 'generated_at' => current_time( 'mysql' ) ] );
    $receipt_c = (int) $wpdb->insert_id;
    $receipt_ids[] = $receipt_c;
    ob_start();
    AdminForms::effective_fields( $c, $next, true, $next );
    $free = (string) ob_get_clean();
    $wpdb->insert( $payments_table, [ 'receipt_id' => $receipt_c, 'amount' => 10.0, 'paid_on' => $today, 'method' => 'prueba', 'created_at' => current_time( 'mysql' ) ] );
    $wpdb->update( $receipts_table, [ 'status' => 'parcial' ], [ 'id' => $receipt_c ] );
    ob_start();
    AdminForms::effective_fields( $c, $next, true, $next );
    $paid = (string) ob_get_clean();
    $radio = function ( string $html ): string {
        return preg_match( '/<input[^>]*value="ahora"[^>]*>/', $html, $m ) ? $m[0] : '';
    };
    $check( 'H-g. Sin pagos: «Al momento» se puede elegir', '' !== $radio( $free ) && false === strpos( $radio( $free ), 'disabled' ) );
    $check( 'H-g. Con pagos: «Al momento» desactivado', false !== strpos( $radio( $paid ), 'disabled' ) );
    $check( 'H-g. Sin casilla de confirmación', false === strpos( $free . $paid, 'type="checkbox"' ) );

    // H-i. Registro de los emails: enviado y no enviado.
    $log_table = MembersSchema::table( MembersSchema::LOG );
    $logged = $wpdb->get_results( $wpdb->prepare( "SELECT field, new_value FROM {$log_table} WHERE user_id = %d AND area = %s ORDER BY id", $a, MemberLog::AREA_MAIL ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $check( 'H-i. Los emails al socio quedan en su registro', count( $logged ) >= 1 && 0 === strpos( (string) $logged[0]->field, MemberLog::MAIL_FIELD_PREFIX ) && 'Enviado' === $logged[0]->new_value );
    $mail_fails = true;
    MemberMailer::send( 'change_result', [ 'gs2_test_b@example.invalid' ], [ 'nombre' => 'Bruno' ], true, $b );
    $mail_fails = false;
    $failed = $wpdb->get_var( $wpdb->prepare( "SELECT new_value FROM {$log_table} WHERE user_id = %d AND area = %s ORDER BY id DESC LIMIT 1", $b, MemberLog::AREA_MAIL ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $check( 'H-i. Un fallo de wp_mail() deja «No enviado»', 'No enviado' === $failed );

    // H-j. Pendiente de cobro: mismo importe que el listado y que la suma de sus recibos.
    $rows = Outstanding::rows( $today );
    $mine = array_values( array_filter( $rows, function ( $r ) use ( $c ) {
        return $r['user_id'] === $c;
    } ) );
    $list = MemberListData::rows( $today );
    $check( 'H-j. El socio con deuda sale una vez con 30 €', 1 === count( $mine ) && abs( $mine[0]['amount'] - 30.0 ) < 0.005 && 1 === $mine[0]['count'] );
    $check( 'H-j. Mismo importe que la columna Avisos del listado', 1 === count( $mine ) && abs( $mine[0]['amount'] - $list[ $c ]['debt']['amount'] ) < 0.005 );
    $everyone = true;
    foreach ( $list as $user_id => $item ) {
        if ( $item['debt']['amount'] > 0 && 0 === count( array_filter( $rows, function ( $r ) use ( $user_id ) {
            return $r['user_id'] === (int) $user_id;
        } ) ) ) {
            $everyone = false;
        }
    }
    $check( 'H-j. Están todos los socios con deuda del listado', $everyone );
} catch ( Throwable $e ) {
    $check( 'Excepción: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine(), false );
} finally {
    remove_filter( 'pre_wp_mail', $catch_mail, 10 );
    foreach ( $new_text_fields as $field ) {
        remove_filter( 'acf/load_value/name=' . $field, $new_texts, 99 );
    }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    foreach ( $receipt_ids as $id ) {
        $wpdb->delete( MembersSchema::table( MembersSchema::RECEIPT_PAYMENTS ), [ 'receipt_id' => $id ], [ '%d' ] );
        $wpdb->delete( MembersSchema::table( MembersSchema::RECEIPTS ), [ 'id' => $id ], [ '%d' ] );
    }
    foreach ( $users as $id ) {
        foreach ( [ MembersSchema::REQUESTS, MembersSchema::TASKS, MembersSchema::LOG, MembersSchema::MEMBER_TYPES, MembersSchema::SERVICES, MembersSchema::STATUS_PERIODS, MembersSchema::SUBSIDIES ] as $table ) {
            $wpdb->delete( MembersSchema::table( $table ), [ 'user_id' => $id ], [ '%d' ] );
        }
        is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id );
    }
}

echo "\n" . ( 0 === $fails ? 'Todo correcto.' : "{$fails} comprobaciones fallidas." ) . "\n";

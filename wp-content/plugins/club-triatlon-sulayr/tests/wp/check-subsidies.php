<?php
/**
 * Checks editing and deleting subsidies (SPEC-ALTAS §25). Local only.
 *
 *   wp eval-file wp-content/plugins/club-triatlon-sulayr/tests/wp/check-subsidies.php
 *
 * Creates a test member with receipts, checks the recalculation of the current
 * receipt and the cases where it must not change, and deletes everything.
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Admin\ReceiptsPage;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\MemberServices;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\MemberTypes;
use ClubTriatlonSulayr\Modules\Members\Receipts\ReceiptCalculator;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;
use ClubTriatlonSulayr\Modules\Members\StatusPeriods;
use ClubTriatlonSulayr\Modules\Members\Subsidies;
use ClubTriatlonSulayr\Modules\Payments\TpvTransactions;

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
$user_id = 0;
$receipt_ids = [];
$admin = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
wp_set_current_user( (int) ( $admin[0] ?? 1 ) );

$base = ServiceCatalog::base();
if ( null === $base ) {
    echo "Falta el servicio cuota-base en el catálogo.\n";
    return;
}

try {
    $month = new DateTimeImmutable( current_time( 'Y-m-01' ) );
    $first = $month->format( 'Y-m-d' );
    $previous = $month->modify( '-1 month' );
    $since = $month->modify( '-3 months' )->format( 'Y-m-d' );
    $types = array_keys( MemberSettings::member_types() );

    $user_id = wp_insert_user( [ 'user_login' => 'subsidy_test', 'user_email' => 'subsidy_test@example.invalid', 'user_pass' => wp_generate_password(), 'first_name' => 'Sara', 'last_name' => 'Prueba Subvención', 'role' => 'athlete' ] );
    if ( is_wp_error( $user_id ) ) {
        $error = $user_id->get_error_message();
        $user_id = 0;
        throw new RuntimeException( $error );
    }
    update_user_meta( $user_id, CustomFields::USER_PROFILE_ATHLETE_STATUS, CustomFields::STATUS_ACTIVE );
    StatusPeriods::open( $user_id, CustomFields::STATUS_ACTIVE, $since );
    MemberTypes::set( $user_id, (string) $types[0], $since );
    MemberServices::open( $user_id, $base->id, '', $since, MemberServices::ORIGIN_MANAGER );

    $receipt = function ( string $period, string $number ) use ( $wpdb, $user_id, &$receipt_ids ): int {
        $wpdb->insert( Receipts::table(), [ 'number' => $number, 'user_id' => $user_id, 'period' => $period, 'total' => 0, 'status' => Receipts::STATUS_PENDING, 'generated_at' => current_time( 'mysql' ) ] );
        $receipt_ids[] = (int) $wpdb->insert_id;
        Receipts::regenerate( (int) $wpdb->insert_id );
        return (int) end( $receipt_ids );
    };
    $subsidy_lines = function ( int $id ): array {
        return array_values( array_filter( Receipts::lines( $id ), function ( $line ) {
            return ReceiptCalculator::TYPE_SUBSIDY === $line->type;
        } ) );
    };
    $total = function ( int $id ): float {
        return (float) Receipts::get( $id )->total;
    };

    $subsidy = Subsidies::create( $user_id, Subsidies::MODE_AMOUNT, 2.0, [], $first, '', 'Concepto antiguo' );
    $now = $receipt( $month->format( 'Y-m' ), 'T-SUB-1' );
    $old = $receipt( $previous->format( 'Y-m' ), 'T-SUB-2' );
    $full = $total( $old );
    $check( 'Punto de partida: el recibo del mes lleva la subvención', abs( $total( $now ) - ( $full - 2.0 ) ) < 0.005 && 1 === count( $subsidy_lines( $now ) ) );

    // Only the reason.
    $check( 'Editar solo el motivo', true === Subsidies::update( $subsidy, Subsidies::MODE_AMOUNT, 2.0, [], $first, '', 'Concepto nuevo' ) );
    Receipts::refresh_after_subsidy( $user_id );
    $lines = $subsidy_lines( $now );
    $check( 'El recibo lleva el motivo nuevo, una sola línea y el mismo total', 1 === count( $lines ) && false !== strpos( $lines[0]->concept, 'Concepto nuevo' ) && abs( $total( $now ) - ( $full - 2.0 ) ) < 0.005 );

    // Every field.
    Subsidies::update( $subsidy, Subsidies::MODE_PERCENT, 50.0, [ $base->id ], $first, $month->format( 'Y-m-t' ), 'Mitad' );
    $refresh = Receipts::refresh_after_subsidy( $user_id );
    $row = Subsidies::get( $subsidy );
    $check( 'Editar tipo, importe, servicios, meses y motivo', Subsidies::MODE_PERCENT === $row->mode && [ $base->id ] === Subsidies::service_ids( $row ) && $month->format( 'Y-m-t' ) === $row->end_date );
    $check( 'El total pasa a la mitad', '' === $refresh['error'] && abs( $total( $now ) - round( $full / 2, 2 ) ) < 0.011 );

    // Invalid data changes nothing.
    $check( 'Rechaza un fin anterior al inicio, 101 % y un motivo vacío', is_wp_error( Subsidies::update( $subsidy, Subsidies::MODE_PERCENT, 50.0, [], $first, $previous->format( 'Y-m-t' ), 'x' ) ) && is_wp_error( Subsidies::update( $subsidy, Subsidies::MODE_PERCENT, 101.0, [], $first, '', 'x' ) ) && is_wp_error( Subsidies::update( $subsidy, Subsidies::MODE_PERCENT, 50.0, [], $first, '', ' ' ) ) && $row == Subsidies::get( $subsidy ) ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Compares row values.

    // Manual lines and partial payments survive.
    Receipts::add_manual_line( $now, 'Línea manual', 1.0 );
    Receipts::add_payment( $now, 1.0, current_time( 'Y-m-d' ), (string) array_key_first( Receipts::payment_methods() ) );
    Subsidies::update( $subsidy, Subsidies::MODE_AMOUNT, 3.0, [], $first, '', 'Tres euros' );
    Receipts::refresh_after_subsidy( $user_id );
    $check( 'Conserva la línea manual y el pago parcial', abs( $total( $now ) - ( $full - 2.0 ) ) < 0.005 && abs( Receipts::paid( $now ) - 1.0 ) < 0.005 && Receipts::STATUS_PARTIAL === Receipts::get( $now )->status );

    // A card charge in progress blocks the recalculation.
    $tx_table = MembersSchema::table( MembersSchema::TPV_TRANSACTIONS );
    $wpdb->insert( $tx_table, [ 'user_id' => $user_id, 'receipt_id' => $now, 'type' => TpvTransactions::TYPE_RECURRING, 'amount' => 1, 'status' => TpvTransactions::STATUS_SENT, 'created_at' => current_time( 'mysql' ) ] );
    $before = $total( $now );
    Subsidies::update( $subsidy, Subsidies::MODE_AMOUNT, 4.0, [], $first, '', 'Cuatro euros' );
    $refresh = Receipts::refresh_after_subsidy( $user_id );
    $check( 'Con un cobro con tarjeta en curso no toca el recibo y lo dice', '' !== $refresh['error'] && abs( $before - $total( $now ) ) < 0.005 );
    $wpdb->delete( $tx_table, [ 'user_id' => $user_id ] );
    Receipts::refresh_after_subsidy( $user_id );

    // Starting earlier flags the older receipt and does not change it.
    Subsidies::update( $subsidy, Subsidies::MODE_AMOUNT, 4.0, [], $previous->format( 'Y-m-d' ), '', 'Cuatro euros' );
    Receipts::refresh_after_subsidy( $user_id );
    Receipts::check_dirty();
    $check( 'El mes anterior queda desfasado, sin cambiarlo', 1 === (int) Receipts::get( $old )->outdated && abs( $total( $old ) - $full ) < 0.005 && 0 === (int) Receipts::get( $now )->outdated );

    // Member page.
    ob_start();
    ( new ReceiptsPage() )->render_member_block( $user_id );
    $html = (string) ob_get_clean();
    $check( 'La ficha tiene «Editar» con sus datos y «Eliminar»', false !== strpos( $html, 'value="subvencion_editar"' ) && false !== strpos( $html, 'value="subvencion_borrar"' ) && false !== strpos( $html, 'value="Cuatro euros"' ) );

    // Delete.
    $check( 'Eliminar', true === Subsidies::delete( $subsidy ) && null === Subsidies::get( $subsidy ) );
    Receipts::refresh_after_subsidy( $user_id );
    Receipts::check_dirty();
    $check( 'El recibo del mes queda sin subvención', 0 === count( $subsidy_lines( $now ) ) && abs( $total( $now ) - ( $full + 1.0 ) ) < 0.005 );
    $check( 'El mes anterior deja de estar desfasado', 0 === (int) Receipts::get( $old )->outdated );
    $log = MembersSchema::table( MembersSchema::LOG );
    $check( 'Queda en el registro del socio', 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$log} WHERE user_id = %d AND new_value = 'Eliminada' AND old_value LIKE %s", $user_id, '%Cuatro euros%' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    // Paid receipt.
    $subsidy = Subsidies::create( $user_id, Subsidies::MODE_AMOUNT, 2.0, [], $first, '', 'Antes de pagar' );
    Receipts::refresh_after_subsidy( $user_id );
    Receipts::add_payment( $now, Receipts::outstanding( Receipts::get( $now ) ), current_time( 'Y-m-d' ), (string) array_key_first( Receipts::payment_methods() ) );
    $before = $total( $now );
    Subsidies::delete( $subsidy );
    $refresh = Receipts::refresh_after_subsidy( $user_id );
    Receipts::check_dirty();
    $check( 'Un recibo pagado no cambia: aviso y desfase para corregirlo', '' !== $refresh['error'] && abs( $before - $total( $now ) ) < 0.005 && 1 === (int) Receipts::get( $now )->outdated );

    // Months.
    $check( 'covers_month(): dentro, antes, después y sin fin', Subsidies::covers_month( (object) [ 'start_date' => '2027-01-01', 'end_date' => '2027-02-28' ], '2027-02' ) && ! Subsidies::covers_month( (object) [ 'start_date' => '2027-01-01', 'end_date' => null ], '2026-12' ) && ! Subsidies::covers_month( (object) [ 'start_date' => '2027-01-01', 'end_date' => '2027-02-28' ], '2027-03' ) && Subsidies::covers_month( (object) [ 'start_date' => '2027-01-01', 'end_date' => null ], '2030-01' ) );
} catch ( Throwable $e ) {
    $check( 'Excepción: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine(), false );
} finally {
    Receipts::check_dirty();
    remove_filter( 'pre_wp_mail', $catch_mail );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ( $receipt_ids as $id ) {
        $wpdb->delete( Receipts::payments_table(), [ 'receipt_id' => $id ] );
        $wpdb->delete( Receipts::lines_table(), [ 'receipt_id' => $id ] );
        $wpdb->delete( Receipts::table(), [ 'id' => $id ] );
    }
    if ( $user_id > 0 ) {
        foreach ( [ MembersSchema::LOG, MembersSchema::MEMBER_TYPES, MembersSchema::SERVICES, MembersSchema::STATUS_PERIODS, MembersSchema::SUBSIDIES, MembersSchema::TPV_TRANSACTIONS ] as $table ) {
            $wpdb->delete( MembersSchema::table( $table ), [ 'user_id' => $user_id ], [ '%d' ] );
        }
        if ( is_multisite() ) {
            require_once ABSPATH . 'wp-admin/includes/ms.php';
            wpmu_delete_user( $user_id );
        } else {
            wp_delete_user( $user_id );
        }
    }
}

echo "\n" . ( 0 === $fails ? 'Todo correcto.' : "{$fails} comprobaciones fallidas." ) . "\n";

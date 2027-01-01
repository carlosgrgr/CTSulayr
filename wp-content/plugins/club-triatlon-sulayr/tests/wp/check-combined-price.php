<?php
/**
 * Check of the combined price and the reduced swimming rate (SPEC-ALTAS
 * section 26). Local only.
 *
 *   wp eval-file wp-content/plugins/club-triatlon-sulayr/tests/wp/check-combined-price.php
 *
 * Uses its own services and members, and the billing of January 2099. Emails
 * are intercepted. It deletes everything at the end.
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\ChangeComparison;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\MemberServices;
use ClubTriatlonSulayr\Modules\Members\MemberTypes;
use ClubTriatlonSulayr\Modules\Members\Receipts\ReceiptCalculator;
use ClubTriatlonSulayr\Modules\Members\ReservationsAccess;
use ClubTriatlonSulayr\Modules\Members\StatusPeriods;
use SulayrReservas\Billing\BillingSettings;
use SulayrReservas\Billing\SummaryFormatter;
use SulayrReservas\Billing\SummaryService;
use SulayrReservas\Config\SiteConfig;
use SulayrReservas\Context\BlogContext;
use SulayrReservas\Swimmers\SwimmerRepository;

if ( ! defined( 'ABSPATH' ) || '.local.com' !== substr( (string) wp_parse_url( home_url(), PHP_URL_HOST ), -10 ) ) {
    echo "Only for the local site.\n";
    return;
}

$fails = 0;
$check = function ( string $label, bool $ok ) use ( &$fails ) {
    echo ( $ok ? 'OK    ' : 'FAIL  ' ) . $label . "\n";
    $fails += $ok ? 0 : 1;
};
$mails = [];
$catch_mail = function ( $return, $atts ) use ( &$mails ) {
    $mails[] = $atts;
    return true;
};
add_filter( 'pre_wp_mail', $catch_mail, 10, 2 );

global $wpdb;
$context = new BlogContext( new SiteConfig() );
$users = [];
$posts = [];
$today = current_time( 'Y-m-d' );
$month = substr( $today, 0, 7 );
$since = ( new DateTimeImmutable( $today ) )->modify( 'first day of -3 months' )->format( 'Y-m-d' );
$next = MemberDates::first_of_month_after( $today );
$tariff = $context->onBookings( function () {
    return get_option( BillingSettings::OPTION_TARIFF );
} );
$card = function ( int $id ) use ( $context ) {
    return $context->onBookings( function () use ( $id ) {
        return ( new SwimmerRepository() )->find( $id );
    } );
};
$total = function ( int $id, string $period, int $service ): float {
    return ReceiptCalculator::sum( array_filter( (array) ReceiptCalculator::lines( $id, $period ), function ( $line ) use ( $service ) {
        return $service === $line['service_id'];
    } ) );
};

try {
    $service = function ( string $title, array $fields ) use ( &$posts ): int {
        $id = (int) wp_insert_post( [ 'post_type' => 'sulayr_service', 'post_status' => 'publish', 'post_title' => $title ] );
        $posts[] = $id;
        foreach ( $fields as $name => $value ) {
            update_field( \ClubTriatlonSulayr\Modules\Members\Catalog\ServiceFields::key( $name ), $value, $id );
        }
        ServiceCatalog::flush();
        return $id;
    };
    $price = function ( string $type, float $amount ): array {
        return [ 'member_type' => $type, 'amount' => $amount, 'valid_from' => '20000101' ];
    };
    $comp = $service( 'Test competition', [ CustomFields::SERVICE_PRICES => [ $price( 'general', 40 ) ], CustomFields::SERVICE_PRORATED => 0, CustomFields::SERVICE_MANAGER_ONLY => 1 ] );
    $swim = $service( 'Test swimming', [ CustomFields::SERVICE_PRICES => [ $price( 'general', 25 ), $price( 'junta', 29.5 ) ], CustomFields::SERVICE_PRORATED => 0, CustomFields::SERVICE_GRANTS_SWIMMING => 1 ] );

    $member = function ( string $login, string $type, array $services ) use ( &$users, $since ): int {
        $id = wp_insert_user( [ 'user_login' => $login, 'user_email' => $login . '@example.invalid', 'user_pass' => wp_generate_password(), 'first_name' => $login, 'last_name' => 'Test', 'role' => 'athlete' ] );
        if ( is_wp_error( $id ) ) {
            throw new RuntimeException( $id->get_error_message() );
        }
        $users[] = (int) $id;
        StatusPeriods::open( $id, CustomFields::STATUS_ACTIVE, $since );
        MemberTypes::set( $id, $type, $since );
        foreach ( $services as $service_id ) {
            MemberServices::open( $id, $service_id, '', $since, MemberServices::ORIGIN_MANAGER );
        }
        ReservationsAccess::apply( $id );
        return (int) $id;
    };
    $normal = $member( 'combo_normal', 'normal', [ $swim ] );
    $both = $member( 'combo_both', 'normal', [ $swim, $comp ] );
    $board = $member( 'combo_board', 'junta', [ $swim, $comp ] );

    $check( 'Without the combined price nothing changes', 25.0 === $total( $both, $month, $swim ) && 29.5 === $total( $board, $month, $swim ) && 2 === (int) $card( $both )->weekly_limit && 0 === (int) $card( $both )->reduced_rate );

    // The price starts this month, as it will be set in the service screen.
    update_field( \ClubTriatlonSulayr\Modules\Members\Catalog\ServiceFields::key( CustomFields::SERVICE_COMBO_PRICES ), [ [ CustomFields::SERVICE_COMBO_WITH => $comp, 'amount' => 15, 'valid_from' => str_replace( '-', '', $month ) . '01' ] ], $swim );
    do_action( 'acf/save_post', $swim );
    $previous = ( new DateTimeImmutable( $month . '-01' ) )->modify( '-1 month' )->format( 'Y-m' );
    $check( 'Receipt: 15 with both services, also for the board', 15.0 === $total( $both, $month, $swim ) && 15.0 === $total( $board, $month, $swim ) );
    $check( 'Receipt: 25 with swimming only', 25.0 === $total( $normal, $month, $swim ) );
    $check( 'Receipt: earlier months keep their price', 25.0 === $total( $both, $previous, $swim ) && 29.5 === $total( $board, $previous, $swim ) );
    $check( 'Saving the service moves current members to the reduced rate', 1 === (int) $card( $both )->weekly_limit && 1 === (int) $card( $both )->reduced_rate && 1 === (int) $card( $board )->weekly_limit );
    $check( 'A swimmer without competition keeps 2', 2 === (int) $card( $normal )->weekly_limit && 0 === (int) $card( $normal )->reduced_rate );
    $check( 'The daily refresh has nothing left to do', 0 === ReservationsAccess::refresh_reduced() );

    // A limit set by the manager of the bookings site stays.
    $context->onBookings( function () use ( $both ) {
        ( new SwimmerRepository() )->setWeeklyLimit( $both, 3, current_time( 'mysql' ) );
    } );
    update_user_meta( $both, 'first_name', 'Renamed' );
    \ClubTriatlonSulayr\Modules\Members\Join\ReservationsSync::sync( $both );
    $check( 'A sync without a rate change keeps the manual limit', 'Renamed' === $card( $both )->first_name && 3 === (int) $card( $both )->weekly_limit );

    // Billing of CN Nazarí, in a month that is not real.
    $generate = function ( ?int $reduced ) use ( $context, $tariff ) {
        return $context->onBookings( function () use ( $reduced, $tariff ) {
            update_option( BillingSettings::OPTION_TARIFF, array_merge( (array) $tariff, [ 'athlete_amount' => 2950, 'reduced_amount' => $reduced ] ), false );
            $service = new SummaryService();
            $done = $service->generate( new DateTimeImmutable( '2099-01-10 10:00:00', wp_timezone() ) );
            return [ $done, $service->summary( '2099-01' ), $service->users( '2099-01' ), $service ];
        } );
    };
    list( $done, $summary ) = $generate( null );
    $check( 'Billing: pending while the reduced amount is not set', $done && null === $summary->net_cents && $summary->reduced_athletes >= 2 );
    list( $done, $summary, $billed ) = $generate( 1500 );
    $expected = ( $summary->club_athletes - $summary->reduced_athletes ) * 2950 + $summary->reduced_athletes * 1500;
    $check( 'Billing: two groups with their own amount', $done && $expected === (int) $summary->athletes_payment_cents && $expected - $summary->cost_cents === (int) $summary->net_cents );
    $types = [];
    foreach ( $billed as $row ) {
        $types[ (int) $row->user_id ] = SummaryFormatter::userType( $row );
    }
    $check( 'Billing: the list says who has the reduced rate', 'Sulayr (tarifa reducida)' === $types[ $both ] && 'Sulayr' === $types[ $normal ] );
    echo '      ' . implode( "\n      ", SummaryFormatter::formula( $summary ) ) . "\n";

    // Manager assigns competition to a member who already swims.
    $services = [ [ 'service_id' => $swim, 'option_key' => '' ], [ 'service_id' => $comp, 'option_key' => '' ] ];
    $mails = [];
    $change = MemberChanges::schedule( $normal, MemberChanges::TYPE_SERVICES, [ 'services' => $services ], $next );
    $body = isset( $mails[0] ) ? wp_strip_all_tags( (string) $mails[0]['message'] ) : '';
    $check( 'Email: the new swimming price and limit', is_int( $change ) && false !== strpos( $body, 'Test swimming pasa a costar 15,00 €' ) && false !== strpos( $body, '1 sesión a la semana' ) && false === strpos( $body, '{otros' ) );
    $preview = ChangeComparison::preview_data( $normal );
    $check( 'Preview: the data has the combined price', 15.0 === (float) ( $preview['months'][ substr( $next, 0, 7 ) ]['combos']->{$swim}->{$comp} ?? 0 ) );

    // Joining and leaving competition.
    $row = MemberServices::open( $normal, $comp, '', $today, MemberServices::ORIGIN_MANAGER );
    ReservationsAccess::apply( $normal );
    $check( 'Joining competition syncs the limit to 1', 1 === (int) $card( $normal )->weekly_limit );
    $wpdb->delete( MembersSchema::table( MembersSchema::SERVICES ), [ 'user_id' => $normal, 'service_id' => $comp ] );
    $wpdb->delete( MembersSchema::table( MembersSchema::SERVICES ), [ 'user_id' => $both, 'service_id' => $comp ] );
    ReservationsAccess::apply( $normal );
    ReservationsAccess::apply( $both );
    $check( 'Leaving competition syncs the limit to 2', 2 === (int) $card( $normal )->weekly_limit && 2 === (int) $card( $both )->weekly_limit && 0 === (int) $card( $both )->reduced_rate );
} catch ( Throwable $e ) {
    $check( 'Exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), false );
} finally {
    remove_filter( 'pre_wp_mail', $catch_mail, 10 );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    $context->onBookings( function () use ( $tariff, $users ) {
        global $wpdb;
        update_option( BillingSettings::OPTION_TARIFF, $tariff, false );
        $wpdb->delete( $wpdb->prefix . 'sulayr_billing_summaries', [ 'billing_month' => '2099-01' ] );
        $wpdb->delete( $wpdb->prefix . 'sulayr_billing_users', [ 'billing_month' => '2099-01' ] );
        foreach ( $users as $id ) {
            $wpdb->delete( $wpdb->prefix . 'sulayr_swim_swimmers', [ 'user_id' => $id ] );
        }
    } );
    foreach ( $users as $id ) {
        foreach ( [ MembersSchema::REQUESTS, MembersSchema::TASKS, MembersSchema::LOG, MembersSchema::MEMBER_TYPES, MembersSchema::SERVICES, MembersSchema::STATUS_PERIODS ] as $table ) {
            $wpdb->delete( MembersSchema::table( $table ), [ 'user_id' => $id ], [ '%d' ] );
        }
        $wpdb->delete( $wpdb->prefix . 'sulayr_swim_sync_log', [ 'user_id' => $id ] );
        $wpdb->suppress_errors( true );
        wpmu_delete_user( $id );
        $wpdb->suppress_errors( false );
    }
    foreach ( $posts as $id ) {
        wp_delete_post( $id, true );
    }
    ServiceCatalog::flush();
}

echo "\n" . ( 0 === $fails ? 'All OK.' : "{$fails} checks failed." ) . "\n";

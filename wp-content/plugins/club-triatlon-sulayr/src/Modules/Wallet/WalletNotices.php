<?php

namespace ClubTriatlonSulayr\Modules\Wallet;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Join\MemberMailer;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;
use ClubTriatlonSulayr\Modules\Members\Receipts\WalletLedger;
use ClubTriatlonSulayr\Modules\Payments\WalletPayments;
use ClubTriatlonSulayr\Modules\PostTypes\WalletPostType;
use ClubTriatlonSulayr\Modules\WooCommerce\WooCommerceIntegration;
use ClubTriatlonSulayr\Services\HelperService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Email to the athlete for each new wallet movement, typed by hand or automatic.
 *
 * Only a movement published for the first time sends it: never an edit, a
 * deletion or one that comes back from the trash. The fields are saved after
 * the post, so the emails go out at the end of the request.
 */
class WalletNotices {

    /** Set on the movement when its email has been handled: it is never sent again. */
    public const META_NOTICE = 'sulayr_wallet_notice_at';

    /** @var array<int, true> Movements published in this request. */
    private static array $queue = [];

    public function __construct() {
        add_action( 'transition_post_status', [ $this, 'on_status_change' ], 10, 3 );
        add_action( 'shutdown', [ self::class, 'flush' ], 5 );
    }

    /**
     * @param string   $new  New status.
     * @param string   $old  Previous status.
     * @param \WP_Post $post Post.
     */
    public function on_status_change( $new, $old, $post ): void {
        if ( WalletPostType::POST_TYPE_NAME !== $post->post_type ) {
            return;
        }
        if ( 'trash' === $new ) {
            // An old movement that is restored later is not a new one.
            unset( self::$queue[ (int) $post->ID ] );
            if ( 'publish' === $old ) {
                add_post_meta( $post->ID, self::META_NOTICE, current_time( 'mysql' ), true );
            }
            return;
        }
        if ( 'publish' === $new && 'publish' !== $old ) {
            self::$queue[ (int) $post->ID ] = true;
        }
    }

    /**
     * Sends the pending emails.
     *
     * @return int Emails sent.
     */
    public static function flush(): int {
        $ids = array_keys( self::$queue );
        self::$queue = [];

        return count( array_filter( array_map( [ self::class, 'send' ], $ids ) ) );
    }

    private static function send( int $post_id ): bool {
        $post = get_post( $post_id );
        if ( null === $post || 'publish' !== $post->post_status ) {
            return false;
        }
        $user_id = (int) get_post_meta( $post_id, CustomFields::WALLET_ATHLETE, true );
        $amount = round( (float) get_post_meta( $post_id, CustomFields::WALLET_AMOUNT, true ), 2 );
        $user = get_userdata( $user_id );
        if ( false === $user || 0.0 === $amount ) {
            return false;
        }
        // Marked before sending: a repeated request never sends it twice.
        if ( false === add_post_meta( $post_id, self::META_NOTICE, current_time( 'mysql' ), true ) ) {
            return false;
        }

        // Same recipients as the monthly receipt.
        $to = array_filter( [ $user->user_email, (string) get_user_meta( $user_id, CustomFields::MEMBER_GUARDIAN . '_email', true ) ] );

        return MemberMailer::send( 'wallet_movement', $to, [
            'nombre' => (string) get_user_meta( $user_id, 'first_name', true ) ?: $user->display_name,
            'nombre_completo' => HelperService::get_user_full_name( $user_id ) ?: $user->display_name,
            'tipo' => $amount > 0 ? __( 'ingreso', SULAYR_TEXTDOMAIN ) : __( 'cargo', SULAYR_TEXTDOMAIN ),
            'concepto' => trim( (string) get_post_meta( $post_id, CustomFields::WALLET_CONCEPT, true ) ),
            'importe' => ( $amount > 0 ? '+' : '' ) . self::money( $amount ),
            'fecha' => MemberDates::show( MemberDates::acf_to_iso( (string) get_post_meta( $post_id, CustomFields::WALLET_DATE, true ) ) ),
            'saldo' => self::money( WalletLedger::balance( $user_id ) ),
            'estado_recibo_html' => self::receipt_status( $post_id, $amount ),
            'enlace_mi_monedero_html' => MemberMailer::button( WooCommerceIntegration::wallet_url(), __( 'Ver mi monedero', SULAYR_TEXTDOMAIN ) ),
        ], true, $user_id );
    }

    /**
     * When the movement pays a receipt: whether it is paid or how much is left (SPEC-COBROS §18).
     */
    private static function receipt_status( int $post_id, float $amount ): string {
        $receipt_id = (int) get_post_meta( $post_id, WalletLedger::META_RECEIPT, true );
        $receipt = $amount < 0 && $receipt_id > 0 ? Receipts::get( $receipt_id ) : null;

        return null !== $receipt ? '<p>' . esc_html( WalletPayments::status_text( $receipt ) ) . '</p>' : '';
    }

    /**
     * «−15,00 €», with the typographic minus sign.
     */
    private static function money( float $amount ): string {
        return ( $amount < 0 ? '−' : '' ) . Receipts::money( abs( $amount ) );
    }
}

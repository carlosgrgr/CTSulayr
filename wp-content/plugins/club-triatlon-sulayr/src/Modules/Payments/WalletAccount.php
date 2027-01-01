<?php

namespace ClubTriatlonSulayr\Modules\Payments;

use ClubTriatlonSulayr\Modules\Members\Lifecycle\FeesAccount;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;
use ClubTriatlonSulayr\Modules\Members\Receipts\ReceiptsAccount;
use ClubTriatlonSulayr\Modules\Members\Receipts\WalletLedger;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * «Pagar con tu monedero» in Mi cuenta → Mis recibos (SPEC-COBROS §18).
 *
 * The rules are in WalletPayments; public/js/scripts.js only updates the text
 * under the amount and asks for confirmation.
 */
class WalletAccount {

    private const ACTION = 'sulayr_wallet_pay';
    private const NOTICE_TRANSIENT = 'sulayr_wallet_notice_';

    public function __construct() {
        add_action( 'template_redirect', [ $this, 'handle' ], 6 );
        add_action( 'sulayr_receipts_account_top', [ $this, 'print_notice' ], 5 );
        // Before «Pagar con tarjeta».
        add_action( 'sulayr_receipt_account_actions', [ $this, 'render' ], 5 );
    }

    public function handle(): void {
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST[ self::ACTION ] ) || false === is_user_logged_in() ) {
            return;
        }

        $receipt_id = absint( $_POST['receipt_id'] ?? 0 );
        check_admin_referer( self::ACTION . '_' . $receipt_id );
        if ( false === FeesAccount::is_athlete() ) {
            return;
        }

        $user_id = get_current_user_id();
        $before = WalletLedger::balance( $user_id );
        $result = WalletPayments::pay( $user_id, $receipt_id, sanitize_text_field( wp_unslash( $_POST['amount'] ?? '' ) ), absint( $_POST['shown'] ?? 0 ) );
        $notice = is_wp_error( $result )
            ? [ 'error', $result->get_error_message() ]
            : [ 'success', sprintf( __( 'Has pagado %1$s con tu monedero. %2$s', SULAYR_TEXTDOMAIN ), Receipts::money( $before - WalletLedger::balance( $user_id ) ), WalletPayments::status_text( $result ) ) ];

        set_transient( self::NOTICE_TRANSIENT . $user_id, $notice, 5 * MINUTE_IN_SECONDS );
        wp_safe_redirect( ReceiptsAccount::url() );
        exit;
    }

    /**
     * @param int $user_id Member.
     */
    public function print_notice( $user_id ): void {
        $notice = get_transient( self::NOTICE_TRANSIENT . (int) $user_id );
        if ( false === is_array( $notice ) || 2 !== count( $notice ) ) {
            return;
        }

        delete_transient( self::NOTICE_TRANSIENT . (int) $user_id );
        $error = 'error' === $notice[0];
        printf( '<div class="sulayr-alert sulayr-alert-%1$s" role="%2$s">%3$s</div>', $error ? 'error' : 'success', $error ? 'alert' : 'status', esc_html( (string) $notice[1] ) );
    }

    /**
     * Form inside each receipt that can be paid with the wallet.
     *
     * @param object $receipt Receipt.
     */
    public function render( $receipt ): void {
        if ( false === is_object( $receipt ) || false === WalletPayments::is_open( $receipt ) ) {
            return;
        }
        $max = WalletPayments::max_amount( $receipt );
        $id = (int) $receipt->id;
        if ( $max <= 0 || TpvTransactions::in_flight( $id ) ) {
            return;
        }

        $outstanding = Receipts::outstanding( $receipt );
        $charge_on = WalletPayments::card_charge_date( $receipt );
        // {importe} is filled in here for the default amount, and by the script when it changes.
        $rest = '' !== $charge_on
            ? sprintf( __( 'Quedarán {importe}, que cargaremos en tu tarjeta el %s.', SULAYR_TEXTDOMAIN ), WalletPayments::day( $charge_on ) )
            : __( 'Quedarán {importe} pendientes de pago.', SULAYR_TEXTDOMAIN );
        $full = '' !== $charge_on
            ? __( 'El recibo quedará pagado y no cargaremos nada en tu tarjeta.', SULAYR_TEXTDOMAIN )
            : __( 'El recibo quedará pagado.', SULAYR_TEXTDOMAIN );
        $left = round( $outstanding - $max, 2 );

        printf(
            '<form method="post" class="sulayr-wallet-pay" data-outstanding="%1$d" data-max="%2$d" data-rest="%3$s" data-full="%4$s" data-invalid="%5$s" data-confirm="%6$s">',
            WalletPayments::cents( $outstanding ),
            WalletPayments::cents( $max ),
            esc_attr( $rest ),
            esc_attr( $full ),
            esc_attr( sprintf( __( 'Escribe un importe entre 0,01 € y %s.', SULAYR_TEXTDOMAIN ), Receipts::money( $max ) ) ),
            esc_attr( sprintf( __( 'Vas a pagar {importe} de tu recibo de %s con tu monedero. {resto} No podrás deshacerlo desde la web. ¿Pagar?', SULAYR_TEXTDOMAIN ), Receipts::month_label( (string) $receipt->period ) ) )
        );
        wp_nonce_field( self::ACTION . '_' . $id, '_wpnonce', false );
        printf(
            '<input type="hidden" name="%1$s" value="1"><input type="hidden" name="receipt_id" value="%2$d"><input type="hidden" name="shown" value="%3$d">',
            esc_attr( self::ACTION ),
            $id,
            WalletPayments::cents( $outstanding )
        );
        printf(
            '<p class="sulayr-wallet-pay-title"><strong>%1$s</strong> · %2$s</p>',
            esc_html__( 'Pagar con tu monedero', SULAYR_TEXTDOMAIN ),
            esc_html( sprintf( __( 'Saldo: %s', SULAYR_TEXTDOMAIN ), Receipts::money( WalletLedger::balance( (int) $receipt->user_id ) ) ) )
        );
        printf(
            '<div class="sulayr-wallet-pay-row"><label for="sulayr-wallet-%1$d">%2$s</label><input type="text" inputmode="decimal" autocomplete="off" id="sulayr-wallet-%1$d" name="amount" value="%3$s" required aria-describedby="sulayr-wallet-rest-%1$d"><button type="submit" class="button">%4$s</button></div>',
            $id,
            esc_html__( 'Importe (€)', SULAYR_TEXTDOMAIN ),
            esc_attr( number_format( $max, 2, ',', '' ) ),
            esc_html__( 'Pagar con el monedero', SULAYR_TEXTDOMAIN )
        );
        printf(
            '<p class="sulayr-fees-note" id="sulayr-wallet-rest-%1$d" aria-live="polite">%2$s</p><p class="sulayr-fees-note">%3$s</p></form>',
            $id,
            esc_html( $left > 0 ? str_replace( '{importe}', Receipts::money( $left ), $rest ) : $full ),
            esc_html__( 'Una vez hecho, el pago solo lo puede deshacer el club.', SULAYR_TEXTDOMAIN )
        );
    }
}

<?php

namespace ClubTriatlonSulayr\Modules\Payments;

use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;
use ClubTriatlonSulayr\Modules\Members\Receipts\ReceiptsAccount;
use ClubTriatlonSulayr\Modules\Members\Receipts\WalletLedger;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Members paying their own receipts with their wallet (SPEC-COBROS §18).
 *
 * The receipt of the current month opens when its charge is approved and closes
 * on the charge day; after the charge it opens again if something is left.
 * Receipts of earlier months are always open.
 */
class WalletPayments {

    /**
     * The member can pay this receipt with the wallet today (W1 to W3).
     */
    public static function is_open( object $receipt ): bool {
        $period = (string) $receipt->period;
        $today = MonthlyCharges::today();
        $current = substr( $today, 0, 7 );
        if ( $period !== $current ) {
            return $period < $current;
        }
        if ( false === MonthlyCharges::is_approved( $period ) ) {
            return false;
        }

        // From the charge day on, only once the whole batch has finished.
        return ! empty( MonthlyCharges::state( $period )['charged_on'] )
            || ( $today < MonthlyCharges::charge_date( $period ) && false === MonthlyCharges::has_started( $period ) );
    }

    /**
     * Most the member can pay now: what is left or the balance, whichever is less.
     */
    public static function max_amount( object $receipt ): float {
        if ( false === Receipts::is_editable( $receipt ) ) {
            return 0.0;
        }

        return max( 0.0, round( min( Receipts::outstanding( $receipt ), WalletLedger::balance( (int) $receipt->user_id ) ), 2 ) );
    }

    /**
     * Pays a receipt of the member, in full or in part.
     *
     * @param int    $user_id     Member (the signed-in user).
     * @param int    $receipt_id  Receipt.
     * @param string $amount      Amount as typed.
     * @param int    $shown_cents Outstanding amount the form showed, in cents: a repeated or stale form pays nothing.
     * @return object|\WP_Error The receipt after the payment.
     */
    public static function pay( int $user_id, int $receipt_id, string $amount, int $shown_cents ) {
        global $wpdb;

        $value = self::parse_amount( $amount );
        if ( null === $value || $value <= 0 ) {
            return new \WP_Error( 'sulayr_wallet_amount', __( 'Escribe un importe válido, por ejemplo 20,00.', SULAYR_TEXTDOMAIN ) );
        }

        // Same lock as the card charges: both read what is left before acting.
        $lock = TpvTransactions::lock_name( $receipt_id );
        if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock ) ) ) {
            return new \WP_Error( 'sulayr_wallet_busy', __( 'Hay otro pago de este recibo en curso. Espera unos minutos y vuelve a intentarlo.', SULAYR_TEXTDOMAIN ) );
        }

        try {
            $receipt = Receipts::get( $receipt_id );
            if ( null === $receipt || (int) $receipt->user_id !== $user_id ) {
                return new \WP_Error( 'sulayr_wallet_receipt', __( 'Recibo no encontrado.', SULAYR_TEXTDOMAIN ) );
            }
            if ( TpvTransactions::in_flight( $receipt_id ) ) {
                return new \WP_Error( 'sulayr_wallet_busy', __( 'Hay un pago con tarjeta de este recibo en curso. Espera unos minutos y vuelve a intentarlo.', SULAYR_TEXTDOMAIN ) );
            }
            if ( false === self::is_open( $receipt ) ) {
                return new \WP_Error( 'sulayr_wallet_closed', __( 'Ahora mismo no se puede pagar este recibo con el monedero.', SULAYR_TEXTDOMAIN ) );
            }
            $outstanding = Receipts::outstanding( $receipt );
            if ( false === Receipts::is_editable( $receipt ) || $outstanding <= 0 ) {
                return new \WP_Error( 'sulayr_wallet_paid', __( 'Este recibo no tiene nada pendiente.', SULAYR_TEXTDOMAIN ) );
            }
            if ( self::cents( $outstanding ) !== $shown_cents ) {
                return new \WP_Error( 'sulayr_wallet_changed', __( 'El importe pendiente de este recibo ha cambiado y no hemos hecho el pago. Revísalo y vuelve a intentarlo.', SULAYR_TEXTDOMAIN ) );
            }

            // Checks the amount against what is left and the balance.
            $paid = Receipts::add_payment( $receipt_id, $value, MonthlyCharges::today(), Receipts::METHOD_WALLET, __( 'Pagado por el socio desde Mis recibos', SULAYR_TEXTDOMAIN ) );

            return is_wp_error( $paid ) ? $paid : Receipts::get( $receipt_id );
        } finally {
            $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
        }
    }

    /**
     * Date of the automatic charge that will take what is left, or '' if none is planned.
     */
    public static function card_charge_date( object $receipt ): string {
        $period = (string) $receipt->period;
        $user_id = (int) $receipt->user_id;
        $today = MonthlyCharges::today();
        $date = MonthlyCharges::charge_date( $period );
        $planned = CardPayments::is_enabled()
            && substr( $today, 0, 7 ) === $period
            && $today < $date
            && MonthlyCharges::is_approved( $period )
            && false === MonthlyCharges::has_started( $period )
            && ChargeMethod::is_tpv( $user_id )
            && MonthlyCharges::has_usable_card( $user_id, $date );

        return $planned ? $date : '';
    }

    /**
     * State of the receipt after a wallet payment, for the screen notice and the email.
     */
    public static function status_text( object $receipt ): string {
        $outstanding = Receipts::outstanding( $receipt );
        $month = Receipts::month_label( (string) $receipt->period );
        if ( $outstanding <= 0 ) {
            return sprintf( __( 'Tu recibo de %s queda pagado.', SULAYR_TEXTDOMAIN ), $month );
        }

        $date = self::card_charge_date( $receipt );

        return '' !== $date
            ? sprintf( __( 'De tu recibo de %1$s quedan %2$s, que cargaremos en tu tarjeta el %3$s.', SULAYR_TEXTDOMAIN ), $month, Receipts::money( $outstanding ), self::day( $date ) )
            : sprintf( __( 'De tu recibo de %1$s quedan %2$s pendientes de pago.', SULAYR_TEXTDOMAIN ), $month, Receipts::money( $outstanding ) );
    }

    /**
     * {aviso_monedero} of the email sent when the charge is approved (W9): only
     * for members with balance and while there is still time to use it.
     */
    public static function notice_html( object $receipt, string $charge_on ): string {
        $balance = WalletLedger::balance( (int) $receipt->user_id );
        if ( $balance <= 0 || MonthlyCharges::today() >= $charge_on || self::max_amount( $receipt ) <= 0 ) {
            return '';
        }

        $last_day = ( new \DateTimeImmutable( $charge_on ) )->modify( '-1 day' )->format( 'Y-m-d' );

        return '<p>' . sprintf(
            /* translators: 1: balance, 2: link to Mis recibos, 3: last day. */
            esc_html__( 'Tienes %1$s en tu monedero. Si quieres usarlo para pagar todo o parte de este recibo, hazlo en %2$s hasta el %3$s, incluido. En tu tarjeta solo cargaremos lo que quede.', SULAYR_TEXTDOMAIN ),
            '<strong>' . esc_html( Receipts::money( $balance ) ) . '</strong>',
            '<a href="' . esc_url( ReceiptsAccount::url() ) . '">' . esc_html__( 'Mi cuenta → Mis recibos', SULAYR_TEXTDOMAIN ) . '</a>',
            esc_html( self::day( $last_day ) )
        ) . '</p>';
    }

    /**
     * Amount typed in Spanish format: «20», «20,5», «20.50» or «1.036,50». Null if it is not valid.
     */
    public static function parse_amount( string $text ): ?float {
        $text = (string) preg_replace( '/[\s\x{00A0}€]+/u', '', $text );
        if ( 1 === preg_match( '/^\d{1,6}([.,]\d{1,2})?$/', $text ) ) {
            return (float) str_replace( ',', '.', $text );
        }
        if ( 1 === preg_match( '/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $text ) ) {
            return (float) str_replace( [ '.', ',' ], [ '', '.' ], $text );
        }

        return null;
    }

    public static function cents( float $amount ): int {
        return (int) round( $amount * 100 );
    }

    /**
     * «5 de febrero».
     */
    public static function day( string $date ): string {
        return date_i18n( 'j \d\e F', strtotime( $date ) );
    }
}

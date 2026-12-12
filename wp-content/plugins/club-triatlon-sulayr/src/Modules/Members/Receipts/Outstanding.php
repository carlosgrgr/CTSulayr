<?php
namespace ClubTriatlonSulayr\Modules\Members\Receipts;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\StatusPeriods;
use ClubTriatlonSulayr\Modules\Payments\CardPayments;
use ClubTriatlonSulayr\Modules\Payments\CardRules;
use ClubTriatlonSulayr\Modules\Payments\ChargeMethod;
use ClubTriatlonSulayr\Modules\Payments\PaymentCards;
use ClubTriatlonSulayr\Modules\Payments\TpvTransactions;
use ClubTriatlonSulayr\Modules\PostTypes\WalletPostType;
use ClubTriatlonSulayr\Services\HelperService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * «Pendiente de cobro» (spec 23, H21 y H22): una fila por socio con algo
 * pendiente en cualquier recibo no anulado. Consultas en bloque, sin una por
 * socio; la deuda sale de ReceiptRules, como en el listado de socios.
 */
class Outstanding {

    /**
     * Filas, sin ordenar.
     *
     * @param   string $today Hoy, Y-m-d.
     * @return 	array<int, array>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function rows( string $today ): array {
        $penalty_day = (int) MemberSettings::get( 'penalty_day' );
        $by_user = [];
        foreach ( self::receipts() as $receipt ) {
            $left = ReceiptRules::outstanding( (string) $receipt['status'], (float) $receipt['total'], (float) $receipt['paid'] );
            if ( $left > 0 ) {
                $by_user[ (int) $receipt['user_id'] ][] = $receipt;
            }
        }
        if ( empty( $by_user ) ) {
            return [];
        }

        $cards = self::cards();
        $wallet = self::wallet_balances();
        $failed = CardPayments::is_enabled() ? self::failed_charges() : [];
        $users = get_users( [ 'include' => array_keys( $by_user ), 'fields' => 'all_with_meta', 'blog_id' => get_current_blog_id() ] );

        $rows = [];
        foreach ( $users as $user ) {
            $id = (int) $user->ID;
            $receipts = $by_user[ $id ];
            $debt = ReceiptRules::debt( $receipts, $today, $penalty_day );
            $months = array_map( function ( $r ) {
                return (string) $r['period'];
            }, $receipts );
            sort( $months );
            $card = $cards[ $id ] ?? null;

            $rows[] = [
                'user_id' => $id,
                'number' => trim( (string) get_user_meta( $id, CustomFields::MEMBER_NUMBER, true ) ),
                'name' => HelperService::get_user_full_name( $id ) ?: $user->display_name,
                'status' => (string) get_user_meta( $id, CustomFields::USER_PROFILE_ATHLETE_STATUS, true ) ?: CustomFields::STATUS_ACTIVE,
                'count' => count( $receipts ),
                'months' => $months,
                'amount' => $debt['amount'],
                'unpaid' => $debt['unpaid'],
                'method' => ChargeMethod::get( $id ),
                'card' => null === $card ? '' : PaymentCards::describe( $card ) . ( CardRules::is_expired( (string) $card->expiry, $today ) ? ' · ' . __( 'caducada', SULAYR_TEXTDOMAIN ) : '' ),
                'wallet' => round( (float) ( $wallet[ $id ] ?? 0 ), 2 ),
                'failed' => $failed[ $id ] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * Texto de un cobro fallido: «03/12/2026 · Denegada (0190)».
     *
     * @param   object|null $tx Operación.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function failed_text( ?object $tx ): string {
        if ( null === $tx ) {
            return '';
        }

        return date_i18n( 'd/m/Y', strtotime( (string) $tx->created_at ) ) . ' · ' . ( TpvTransactions::STATUS_DENIED === $tx->status
            ? sprintf( __( 'Denegada (%s)', SULAYR_TEXTDOMAIN ), (string) $tx->ds_response )
            : sprintf( __( 'Error (%s)', SULAYR_TEXTDOMAIN ), (string) $tx->ds_response ) );
    }

    /**
     * CSV de la vista, con `;` y BOM, sin guardar nada en disco (H22).
     *
     * @param   array $rows Filas ya filtradas y ordenadas.
     * @param   bool  $with_failed Con la columna del cobro fallido.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function stream_csv( array $rows, bool $with_failed ): void {
        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="pendiente-de-cobro-' . current_time( 'Y-m-d' ) . '.csv"' );

        $out = fopen( 'php://output', 'w' );
        fwrite( $out, "\xEF\xBB\xBF" );
        $head = [ __( 'Nº', SULAYR_TEXTDOMAIN ), __( 'Socio', SULAYR_TEXTDOMAIN ), __( 'Estado', SULAYR_TEXTDOMAIN ), __( 'Recibos', SULAYR_TEXTDOMAIN ), __( 'Meses', SULAYR_TEXTDOMAIN ), __( 'Pendiente', SULAYR_TEXTDOMAIN ), __( 'Impagado', SULAYR_TEXTDOMAIN ), __( 'Medio de cobro', SULAYR_TEXTDOMAIN ), __( 'Tarjeta', SULAYR_TEXTDOMAIN ), __( 'Monedero', SULAYR_TEXTDOMAIN ) ];
        if ( $with_failed ) {
            $head[] = __( 'Último cobro con tarjeta fallido', SULAYR_TEXTDOMAIN );
        }
        fputcsv( $out, $head, ';', '"', '\\' );
        foreach ( $rows as $row ) {
            $line = [
                $row['number'],
                $row['name'],
                StatusPeriods::label( $row['status'] ),
                (string) $row['count'],
                implode( ', ', array_map( [ Receipts::class, 'month_label' ], $row['months'] ) ),
                number_format( $row['amount'], 2, ',', '' ),
                $row['unpaid'] ? __( 'Sí', SULAYR_TEXTDOMAIN ) : __( 'No', SULAYR_TEXTDOMAIN ),
                ChargeMethod::label( $row['method'] ),
                $row['card'],
                number_format( $row['wallet'], 2, ',', '' ),
            ];
            if ( $with_failed ) {
                $line[] = self::failed_text( $row['failed'] );
            }
            fputcsv( $out, $line, ';', '"', '\\' );
        }
        fclose( $out );
        exit;
    }

    /**
     * Recibos no anulados con lo pagado.
     *
     * @return 	array<int, array{user_id: string, status: string, period: string, total: string, paid: string}>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function receipts(): array {
        global $wpdb;

        $receipts = MembersSchema::table( MembersSchema::RECEIPTS );
        $payments = MembersSchema::table( MembersSchema::RECEIPT_PAYMENTS );

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT r.user_id, r.status, r.period, r.total, COALESCE( SUM( p.amount ), 0 ) AS paid FROM {$receipts} r LEFT JOIN {$payments} p ON p.receipt_id = r.id WHERE r.status <> %s GROUP BY r.id ORDER BY r.period ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombres de tabla propios.
            ReceiptRules::STATUS_ANNULLED
        ), ARRAY_A );
    }

    /**
     * Tarjeta activa de cada socio.
     *
     * @return 	array<int, object>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function cards(): array {
        global $wpdb;

        $table = PaymentCards::table();
        $out = [];
        foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY id ASC", PaymentCards::STATUS_ACTIVE ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla propio.
            $out[ (int) $row->user_id ] = $row;
        }

        return $out;
    }

    /**
     * Saldo del monedero de cada socio, en una consulta (como WalletLedger::balance()).
     *
     * @return 	array<int, float>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function wallet_balances(): array {
        global $wpdb;

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT pm_athlete.meta_value AS user_id, SUM( CAST( pm_amount.meta_value AS DECIMAL(12,2) ) ) AS total
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm_athlete ON p.ID = pm_athlete.post_id AND pm_athlete.meta_key = %s
            INNER JOIN {$wpdb->postmeta} pm_amount ON p.ID = pm_amount.post_id AND pm_amount.meta_key = %s
            WHERE p.post_type = %s AND p.post_status IN ('publish','draft','pending')
            GROUP BY pm_athlete.meta_value",
            CustomFields::WALLET_ATHLETE,
            CustomFields::WALLET_AMOUNT,
            WalletPostType::POST_TYPE_NAME
        ) );

        $out = [];
        foreach ( $rows as $row ) {
            $out[ (int) $row->user_id ] = (float) $row->total;
        }

        return $out;
    }

    /**
     * Último cobro con la tarjeta guardada de cada socio, si falló (H21).
     *
     * @return 	array<int, object>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function failed_charges(): array {
        global $wpdb;

        $table = TpvTransactions::table();
        $last = [];
        foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, user_id, status, ds_response, created_at FROM {$table} WHERE type IN (%s, %s) ORDER BY id ASC", TpvTransactions::TYPE_RECURRING, TpvTransactions::TYPE_RETRY ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla propio.
            $last[ (int) $row->user_id ] = $row;
        }

        return array_filter( $last, function ( $row ) {
            return in_array( (string) $row->status, [ TpvTransactions::STATUS_DENIED, TpvTransactions::STATUS_ERROR ], true );
        } );
    }
}

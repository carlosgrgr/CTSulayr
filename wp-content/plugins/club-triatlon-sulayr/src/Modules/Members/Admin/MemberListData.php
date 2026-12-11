<?php
namespace ClubTriatlonSulayr\Modules\Members\Admin;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\MemberNotes;
use ClubTriatlonSulayr\Modules\Members\MemberServices;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\Receipts\ReceiptRules;
use ClubTriatlonSulayr\Modules\Payments\CardPayments;
use ClubTriatlonSulayr\Modules\Payments\CardRules;
use ClubTriatlonSulayr\Modules\Payments\ChargeMethod;
use ClubTriatlonSulayr\Modules\Payments\PaymentCards;
use ClubTriatlonSulayr\Services\HelperService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Datos del listado de socios, cargados en bloque (spec 22, G7 a G10).
 *
 * Solo lectura. Unas pocas consultas para todos los socios, no una por socio,
 * para que añadir columnas no vuelva lento el listado. Las reglas de deuda y
 * caducidad son las de `ReceiptRules` y `CardRules`, las mismas que usan
 * Recibos y el cobro con tarjeta.
 */
class MemberListData {

    /** Días de margen para avisar de que una tarjeta caduca (G9). */
    public const CARD_NOTICE_DAYS = 60;

    /**
     * Filas del listado: una por deportista, en cualquier estado.
     *
     * @param   string $today Hoy, Y-m-d.
     * @return 	array<int, array> Por ID de usuario.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function rows( string $today ): array {
        $users = get_users( [ 'role' => 'athlete', 'number' => -1, 'fields' => 'all_with_meta' ] );
        if ( empty( $users ) ) {
            return [];
        }

        $services = self::services( $today );
        $changes = self::changes();
        $receipts = self::receipts();
        $cards = self::cards();
        $tasks = self::tasks();
        $returns = self::freeze_returns();
        $notes = MemberNotes::pinned_all();

        $types = MemberSettings::member_types();
        $penalty_day = (int) MemberSettings::get( 'penalty_day' );
        $retention_years = max( 1, (int) MemberSettings::get( 'retention_former_years' ) );
        $retention_limit = ( new \DateTimeImmutable( $today ) )->modify( '-' . $retention_years . ' years' )->format( 'Y-m-d' );
        $cards_on = CardPayments::is_enabled();

        $rows = [];
        foreach ( $users as $user ) {
            $id = (int) $user->ID;
            $meta = function ( string $key ) use ( $id ): string {
                return (string) get_user_meta( $id, $key, true );
            };

            $status = $meta( CustomFields::USER_PROFILE_ATHLETE_STATUS ) ?: CustomFields::STATUS_ACTIVE;
            $type = $meta( CustomFields::MEMBER_TYPE );
            $number = trim( $meta( CustomFields::MEMBER_NUMBER ) );
            $name = HelperService::get_user_full_name( $id ) ?: $user->display_name;
            $leave = $meta( CustomFields::MEMBER_LEAVE_DATE );

            $labels = [];
            $keys = [];
            foreach ( $services[ $id ] ?? [] as $row ) {
                $labels[] = MemberServices::label( (int) $row->service_id, (string) $row->option_key );
                $keys[] = (string) (int) $row->service_id;
                if ( '' !== (string) $row->option_key ) {
                    $keys[] = (int) $row->service_id . ':' . $row->option_key;
                }
            }

            // Congelado con baja programada para su vuelta o antes: no vuelve.
            $next = $changes['scheduled'][ $id ] ?? null;
            $return = CustomFields::STATUS_FROZEN === $status ? ( $returns[ $id ] ?? '' ) : '';
            if ( '' !== $return && null !== $next && MemberChanges::TYPE_LEAVE === $next['type'] && $next['date'] <= $return ) {
                $return = '';
            }

            $method = ChargeMethod::get( $id );
            $rows[ $id ] = [
                'id' => $id,
                'number' => $number,
                'name' => $name,
                'email' => (string) $user->user_email,
                'type' => $type,
                'type_label' => $types[ $type ] ?? $type,
                'status' => $status,
                'services' => $labels,
                'service_keys' => array_values( array_unique( $keys ) ),
                'debt' => ReceiptRules::debt( $receipts[ $id ] ?? [], $today, $penalty_day ),
                'pending' => isset( $changes['pending'][ $id ] ) ? self::pending( $changes['pending'][ $id ], $today ) : null,
                'next' => $next,
                'returns' => $return,
                'method' => $method,
                'card' => $cards_on && ChargeMethod::TPV === $method ? self::card_state( $cards[ $id ] ?? null, $today ) : null,
                'tasks' => (int) ( $tasks[ $id ] ?? 0 ),
                // Nota destacada (spec 24, I7) y datos del CSV de la selección (I9).
                'note' => $notes[ $id ] ?? '',
                'phone' => $meta( CustomFields::USER_PROFILE_PHONE ),
                'dni' => $meta( CustomFields::USER_PROFILE_DNI ),
                'retention' => CustomFields::STATUS_LEFT === $status && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $leave ) && $leave < $retention_limit,
                'search' => self::normalize( implode( ' ', [
                    $name,
                    $user->user_email,
                    $number,
                    $meta( CustomFields::USER_PROFILE_DNI ),
                    $meta( CustomFields::USER_PROFILE_PHONE ),
                    preg_replace( '/\D+/', '', $meta( CustomFields::USER_PROFILE_PHONE ) ),
                ] ) ),
            ];
        }

        return $rows;
    }

    /**
     * Texto para buscar: minúsculas y sin tildes (G3). El JavaScript hace lo mismo con lo que se escribe.
     *
     * @param   string $text Texto.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function normalize( string $text ): string {
        return trim( preg_replace( '/\s+/', ' ', mb_strtolower( remove_accents( $text ), 'UTF-8' ) ) );
    }

    /**
     * Estado de la tarjeta para el aviso de G9, o null si no hay nada que avisar.
     *
     * @param   object|null $card  Tarjeta activa.
     * @param   string      $today Hoy, Y-m-d.
     * @return 	array{state: string, expiry: string}|null
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    public static function card_state( ?object $card, string $today ): ?array {
        if ( null === $card ) {
            return [ 'state' => 'none', 'expiry' => '' ];
        }

        $expiry = (string) $card->expiry;
        if ( CardRules::is_expired( $expiry, $today ) ) {
            return [ 'state' => 'expired', 'expiry' => CardRules::show( $expiry ) ];
        }
        if ( CardRules::expires_within( $expiry, $today, self::CARD_NOTICE_DAYS ) ) {
            return [ 'state' => 'soon', 'expiry' => CardRules::show( $expiry ) ];
        }

        return null;
    }

    /**
     * Solicitud pendiente con su fecha límite (G22).
     *
     * @param   object $row   Solicitud.
     * @param   string $today Hoy, Y-m-d.
     * @return 	array
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function pending( object $row, string $today ): array {
        return [
            'id' => (int) $row->id,
            'type' => (string) $row->type,
            'effective' => (string) $row->effective_date,
            'deadline' => MemberChanges::deadline( (string) $row->effective_date, $today ),
        ];
    }

    /**
     * Servicios vigentes hoy, por socio.
     *
     * @param   string $today Hoy, Y-m-d.
     * @return 	array<int, object[]>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function services( string $today ): array {
        global $wpdb;

        $table = MembersSchema::table( MembersSchema::SERVICES );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT user_id, service_id, option_key FROM {$table} WHERE start_date <= %s AND ( end_date IS NULL OR end_date >= %s ) ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla propio.
            $today,
            $today
        ) );

        return self::group( $rows );
    }

    /**
     * Solicitud pendiente y primer cambio programado de cada socio.
     *
     * @return 	array{pending: array<int, object>, scheduled: array<int, array{type: string, date: string}>}
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function changes(): array {
        global $wpdb;

        $table = MembersSchema::table( MembersSchema::REQUESTS );
        $types = [ MemberChanges::TYPE_SERVICES, MemberChanges::TYPE_MEMBER_TYPE, MemberChanges::TYPE_LEAVE, MemberChanges::TYPE_FREEZE ];
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, user_id, type, status, effective_date FROM {$table} WHERE type IN (%s, %s, %s, %s) AND ( status = %s OR ( status = %s AND applied_at IS NULL ) ) ORDER BY effective_date ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla propio.
            array_merge( $types, [ MemberChanges::STATUS_PENDING, MemberChanges::STATUS_APPROVED ] )
        ) );

        $pending = [];
        $scheduled = [];
        foreach ( $rows as $row ) {
            $user_id = (int) $row->user_id;
            if ( MemberChanges::STATUS_PENDING === $row->status ) {
                $pending[ $user_id ] = $pending[ $user_id ] ?? $row;
            } elseif ( false === isset( $scheduled[ $user_id ] ) ) {
                $scheduled[ $user_id ] = [ 'type' => (string) $row->type, 'date' => (string) $row->effective_date ];
            }
        }

        return [ 'pending' => $pending, 'scheduled' => $scheduled ];
    }

    /**
     * Recibos no anulados con lo pagado, por socio.
     *
     * @return 	array<int, array[]>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function receipts(): array {
        global $wpdb;

        $receipts = MembersSchema::table( MembersSchema::RECEIPTS );
        $payments = MembersSchema::table( MembersSchema::RECEIPT_PAYMENTS );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT r.user_id, r.status, r.period, r.total, COALESCE( SUM( p.amount ), 0 ) AS paid FROM {$receipts} r LEFT JOIN {$payments} p ON p.receipt_id = r.id WHERE r.status <> %s GROUP BY r.id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombres de tabla propios.
            ReceiptRules::STATUS_ANNULLED
        ), ARRAY_A );

        $by_user = [];
        foreach ( $rows as $row ) {
            $by_user[ (int) $row['user_id'] ][] = $row;
        }

        return $by_user;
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
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, expiry FROM {$table} WHERE status = %s ORDER BY id ASC", PaymentCards::STATUS_ACTIVE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla propio.

        $by_user = [];
        foreach ( $rows as $row ) {
            $by_user[ (int) $row->user_id ] = $row;
        }

        return $by_user;
    }

    /**
     * Pasos sin hacer, por socio.
     *
     * @return 	array<int, int>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function tasks(): array {
        global $wpdb;

        $table = MembersSchema::table( MembersSchema::TASKS );
        $rows = $wpdb->get_results( "SELECT user_id, COUNT(*) AS n FROM {$table} WHERE done_at IS NULL GROUP BY user_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Sin datos externos.

        $by_user = [];
        foreach ( $rows as $row ) {
            $by_user[ (int) $row->user_id ] = (int) $row->n;
        }

        return $by_user;
    }

    /**
     * Fecha de vuelta de las congelaciones en curso (el día siguiente al fin previsto).
     *
     * @return 	array<int, string> Y-m-d por socio.
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function freeze_returns(): array {
        global $wpdb;

        $table = MembersSchema::table( MembersSchema::STATUS_PERIODS );
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, planned_end_date FROM {$table} WHERE status = %s AND end_date IS NULL AND planned_end_date IS NOT NULL", CustomFields::STATUS_FROZEN ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla propio.

        $by_user = [];
        foreach ( $rows as $row ) {
            $by_user[ (int) $row->user_id ] = ( new \DateTimeImmutable( (string) $row->planned_end_date ) )->modify( '+1 day' )->format( 'Y-m-d' );
        }

        return $by_user;
    }

    /**
     * Agrupa filas por user_id.
     *
     * @param   object[] $rows Filas.
     * @return 	array<int, object[]>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function group( array $rows ): array {
        $by_user = [];
        foreach ( $rows as $row ) {
            $by_user[ (int) $row->user_id ][] = $row;
        }

        return $by_user;
    }
}

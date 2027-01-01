<?php
namespace ClubTriatlonSulayr\Modules\Members\Receipts;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Join\JoinRequests;
use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\MemberServices;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Modules\Members\MemberTypes;
use ClubTriatlonSulayr\Modules\Members\Subsidies;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Líneas automáticas del recibo de un socio y mes (spec 8.2).
 *
 * Reglas (D24, D48, D50 y decisiones del 11 de noviembre de 2026):
 * - Hay recibo si el socio está activo algún día del mes.
 * - Tipo de socio: el del día 1 para todo el mes (MemberTypes::for_month).
 * - Precio: el vigente el día 1 del mes para ese tipo, o el general (4.3).
 * - Un servicio vigente el día 1 se cobra entero, aunque se quite a mitad de
 *   mes. Uno que empieza después del día 1 se prorratea por los días que
 *   quedan (incluido el de inicio) si es prorrateable; si no, entero. Si el
 *   mismo servicio estaba antes en el mes con otra opción, ya está cobrado.
 * - Precio del tipo más bajo que el general: línea al precio general y
 *   «Bonificación <tipo>» con la diferencia.
 * - Congelación inmediata (D30): los servicios «se anula al congelar» del mes
 *   quedan anulados (no suman).
 * - Matrícula aprobada si la fecha de alta es de este mes.
 * - Subvenciones vigentes en el mes, como líneas negativas.
 *
 * Las líneas manuales, de penalización y de corrección no salen de aquí: las
 * conserva el recibo.
 */
class ReceiptCalculator {

    public const TYPE_BASE = 'cuota';
    public const TYPE_SERVICE = 'servicio';
    public const TYPE_PRORATED = 'prorrateo';
    public const TYPE_BONUS = 'bonificacion';
    public const TYPE_ENROLLMENT = 'matricula';
    public const TYPE_SUBSIDY = 'subvencion';
    public const TYPE_PENALTY = 'penalizacion';
    public const TYPE_MANUAL = 'manual';
    public const TYPE_CORRECTION = 'correccion';

    /** Tipos que calcula esta clase; el resto los añade un gestor o el sistema. */
    public const AUTO_TYPES = [ self::TYPE_BASE, self::TYPE_SERVICE, self::TYPE_PRORATED, self::TYPE_BONUS, self::TYPE_ENROLLMENT, self::TYPE_SUBSIDY ];

    /**
     * Líneas del recibo, o null si ese mes no le corresponde recibo.
     *
     * @param   int    $user_id Socio.
     * @param   string $period  AAAA-MM.
     * @return 	array<int, array{type: string, concept: string, amount: float, service_id: int, cancelled: int}>|null
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function lines( int $user_id, string $period ): ?array {
        $first = $period . '-01';
        $last = ( new \DateTimeImmutable( $first ) )->format( 'Y-m-t' );

        if ( false === self::active_in( $user_id, $first, $last ) ) {
            return null;
        }

        return self::lines_for( $period, self::services_in( $user_id, $first, $last ), self::type_for_month( $user_id, $period ), array_keys( self::cancelled_on_freeze( $user_id, $period ) ), self::enrollment_fees( $user_id, $first, $last ), self::subsidies_in( $user_id, $first, $last ) );
    }

    /**
     * Líneas de un mes a partir de datos ya cargados (spec 23, H2): las del
     * recibo y las de una situación hipotética salen del mismo cálculo.
     *
     * @param   string  $period    AAAA-MM.
     * @param   array   $rows      Filas de servicio (service_id, option_key, start_date, end_date).
     * @param   string  $type      Tipo de socio del mes.
     * @param   int[]   $cancelled Servicios anulados por congelación inmediata.
     * @param   float[] $fees      Matrículas.
     * @param   array   $subsidies Subvenciones, como las da subsidies_in().
     * @return 	array<int, array{type: string, concept: string, amount: float, service_id: int, cancelled: int}>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function lines_for( string $period, array $rows, string $type, array $cancelled = [], array $fees = [], array $subsidies = [] ): array {
        $ids = array_map( function ( $row ) {
            return (int) ( (array) $row )['service_id'];
        }, $rows );

        return FeeCalculator::lines( $period, $rows, self::catalog_for( $ids, $type, $period . '-01' ), $cancelled, $fees, $subsidies, self::concept( $type ) );
    }

    /**
     * Datos del catálogo que necesita FeeCalculator: base, prorrateo y precio
     * del tipo de socio en una fecha.
     *
     * @param   int[]  $service_ids Servicios.
     * @param   string $type        Tipo de socio ('' = general).
     * @param   string $date        Y-m-d (día 1 del mes).
     * @return 	array<int, array{is_base: bool, prorated: bool, price: array|null, combos: array<int, float>}>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function catalog_for( array $service_ids, string $type, string $date ): array {
        $type = '' !== $type ? $type : ServiceCatalog::GENERAL;
        $out = [];
        foreach ( array_unique( array_map( 'intval', $service_ids ) ) as $id ) {
            $service = ServiceCatalog::get( $id );
            if ( null === $service ) {
                continue;
            }
            $out[ $id ] = [
                'is_base' => $service->is_base,
                'prorated' => $service->prorated,
                'price' => ServiceCatalog::price_for( $service, $type, $date ),
                'combos' => ServiceCatalog::combo_amounts( $service, $date ),
            ];
        }

        return $out;
    }

    /**
     * Subvenciones de un socio vigentes algún día del intervalo, como arrays para FeeCalculator.
     *
     * @param   int    $user_id Socio.
     * @param   string $first   Y-m-d.
     * @param   string $last    Y-m-d.
     * @return 	array<int, array{mode: string, value: float, service_ids: int[], reason: string}>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function subsidies_in( int $user_id, string $first, string $last ): array {
        return array_map( function ( $row ) {
            return [
                'mode' => (string) $row->mode,
                'value' => (float) $row->value,
                'service_ids' => Subsidies::service_ids( $row ),
                'reason' => (string) $row->reason,
            ];
        }, Subsidies::in_range( $user_id, $first, $last ) );
    }

    /**
     * Tipo de socio de un mes (el del día 1), o general.
     *
     * @param   int    $user_id Socio.
     * @param   string $period  AAAA-MM.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function type_for_month( int $user_id, string $period ): string {
        $type = MemberTypes::for_month( $user_id, $period );

        return '' !== $type ? $type : ServiceCatalog::GENERAL;
    }

    /**
     * Textos de las líneas, desde Socios → Ajustes.
     *
     * @param   string $type Tipo de socio del mes.
     * @return 	callable
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function concept( string $type ): callable {
        $type_labels = MemberSettings::member_types();

        return function ( string $kind, array $context ) use ( $type, $type_labels ): string {
            $name = isset( $context['service_id'] ) ? MemberServices::label( (int) $context['service_id'], (string) $context['option_key'] ) : '';
            switch ( $kind ) {
                case FeeCalculator::TYPE_PRORATED:
                    return MemberSettings::fill( 'receipt_concept_prorated', [ 'servicio' => $name, 'dias' => $context['days'], 'dias_mes' => $context['days_in_month'] ] );
                case FeeCalculator::TYPE_BONUS:
                    return MemberSettings::fill( 'receipt_concept_bonus', [ 'tipo' => $type_labels[ $type ] ?? $type, 'servicio' => $name ] );
                case FeeCalculator::TYPE_ENROLLMENT:
                    return MemberSettings::fill( 'receipt_concept_enrollment' );
                case FeeCalculator::TYPE_SUBSIDY:
                    return MemberSettings::fill( 'receipt_concept_subsidy', [ 'motivo' => (string) $context['reason'] ] );
                default:
                    return MemberSettings::fill( 'receipt_concept_service', [ 'servicio' => $name ] );
            }
        };
    }

    /**
     * Firma de unas líneas automáticas para comparar (sin el texto, que es configurable).
     *
     * @param   array $lines Líneas (arrays u objetos).
     * @return 	string[]
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function signature( array $lines ): array {
        $out = [];
        foreach ( $lines as $line ) {
            $line = (array) $line;
            if ( false === in_array( (string) $line['type'], self::AUTO_TYPES, true ) ) {
                continue;
            }
            $out[] = sprintf( '%s|%d|%.2f|%d', $line['type'], (int) $line['service_id'], (float) $line['amount'], (int) $line['cancelled'] );
        }
        sort( $out );

        return $out;
    }

    /**
     * Suma de líneas no anuladas.
     *
     * @param   array $lines   Líneas.
     * @param   bool  $only_auto Solo las automáticas.
     * @return 	float
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function sum( array $lines, bool $only_auto = false ): float {
        $total = 0.0;
        foreach ( $lines as $line ) {
            $line = (array) $line;
            if ( ! empty( $line['cancelled'] ) || ( $only_auto && false === in_array( (string) $line['type'], self::AUTO_TYPES, true ) ) ) {
                continue;
            }
            $total += (float) $line['amount'];
        }

        return round( $total, 2 );
    }

    /**
     * Socios activos algún día entre dos fechas.
     *
     * @param   string $first Y-m-d.
     * @param   string $last  Y-m-d.
     * @return 	int[]
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function active_members( string $first, string $last ): array {
        global $wpdb;

        $table = MembersSchema::table( MembersSchema::STATUS_PERIODS );

        return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT user_id FROM {$table} WHERE status = %s AND ( start_date IS NULL OR start_date <= %s ) AND ( end_date IS NULL OR end_date >= %s )",
            CustomFields::STATUS_ACTIVE,
            $last,
            $first
        ) ) );
    }

    /**
     * Nombre de un tipo de línea.
     *
     * @param   string $type Tipo.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function type_label( string $type ): string {
        $labels = [
            self::TYPE_BASE => __( 'Cuota', SULAYR_TEXTDOMAIN ),
            self::TYPE_SERVICE => __( 'Servicio', SULAYR_TEXTDOMAIN ),
            self::TYPE_PRORATED => __( 'Prorrateo', SULAYR_TEXTDOMAIN ),
            self::TYPE_BONUS => __( 'Bonificación', SULAYR_TEXTDOMAIN ),
            self::TYPE_ENROLLMENT => __( 'Matrícula', SULAYR_TEXTDOMAIN ),
            self::TYPE_SUBSIDY => __( 'Subvención', SULAYR_TEXTDOMAIN ),
            self::TYPE_PENALTY => __( 'Penalización', SULAYR_TEXTDOMAIN ),
            self::TYPE_MANUAL => __( 'Manual', SULAYR_TEXTDOMAIN ),
            self::TYPE_CORRECTION => __( 'Corrección', SULAYR_TEXTDOMAIN ),
        ];

        return $labels[ $type ] ?? $type;
    }

    /**
     * True si el socio está activo algún día del intervalo.
     *
     * @param   int    $user_id Socio.
     * @param   string $first   Y-m-d.
     * @param   string $last    Y-m-d.
     * @return 	bool
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function active_in( int $user_id, string $first, string $last ): bool {
        global $wpdb;

        $table = MembersSchema::table( MembersSchema::STATUS_PERIODS );

        return 0 < (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND status = %s AND ( start_date IS NULL OR start_date <= %s ) AND ( end_date IS NULL OR end_date >= %s )",
            $user_id,
            CustomFields::STATUS_ACTIVE,
            $last,
            $first
        ) );
    }

    /**
     * Filas de servicio vigentes algún día del intervalo.
     *
     * @param   int    $user_id Socio.
     * @param   string $first   Y-m-d.
     * @param   string $last    Y-m-d.
     * @return 	object[]
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    public static function services_in( int $user_id, string $first, string $last ): array {
        global $wpdb;

        $table = MembersSchema::table( MembersSchema::SERVICES );

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE user_id = %d AND start_date <= %s AND ( end_date IS NULL OR end_date >= %s ) ORDER BY start_date ASC, id ASC",
            $user_id,
            $last,
            $first
        ) );
    }

    /**
     * Servicios anulados por una congelación inmediata de este mes (D30, C-e).
     *
     * @param   int    $user_id Socio.
     * @param   string $period  AAAA-MM.
     * @return 	array<int, true>
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    public static function cancelled_on_freeze( int $user_id, string $period ): array {
        global $wpdb;

        $table = MembersSchema::table( MembersSchema::REQUESTS );
        $rows = $wpdb->get_col( $wpdb->prepare(
            "SELECT data FROM {$table} WHERE user_id = %d AND type = %s AND status = %s",
            $user_id,
            MemberChanges::TYPE_FREEZE,
            MemberChanges::STATUS_APPROVED
        ) );

        foreach ( $rows as $data ) {
            $fields = json_decode( (string) $data, true );
            if ( is_array( $fields ) && $period === (string) ( $fields['cancel_month'] ?? '' ) ) {
                $out = [];
                foreach ( ServiceCatalog::all() as $service ) {
                    if ( $service->cancel_on_freeze ) {
                        $out[ $service->id ] = true;
                    }
                }
                return $out;
            }
        }

        return [];
    }

    /**
     * Matrículas aprobadas de altas con fecha en el intervalo (D5, 8.2).
     *
     * @param   int    $user_id Socio.
     * @param   string $first   Y-m-d.
     * @param   string $last    Y-m-d.
     * @return 	float[]
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    public static function enrollment_fees( int $user_id, string $first, string $last ): array {
        global $wpdb;

        $table = MembersSchema::table( MembersSchema::REQUESTS );
        $rows = $wpdb->get_col( $wpdb->prepare(
            "SELECT data FROM {$table} WHERE user_id = %d AND type = %s AND status = %s AND effective_date BETWEEN %s AND %s ORDER BY id ASC",
            $user_id,
            JoinRequests::TYPE_JOIN,
            JoinRequests::STATUS_APPROVED,
            $first,
            $last
        ) );

        $fees = [];
        foreach ( $rows as $data ) {
            $fields = json_decode( (string) $data, true );
            $fee = is_array( $fields ) ? round( (float) ( $fields['approval']['fee'] ?? 0 ), 2 ) : 0.0;
            if ( $fee > 0 ) {
                $fees[] = $fee;
            }
        }

        return $fees;
    }
}

<?php
namespace ClubTriatlonSulayr\Modules\Members\Receipts;

/**
 * Cálculo de las líneas automáticas de un mes sin consultas ni WordPress
 * (spec 23, H2).
 *
 * `ReceiptCalculator` carga del historial los servicios, el precio de cada
 * servicio para el tipo de socio del mes, las matrículas, las anulaciones por
 * congelación y las subvenciones, y llama a `lines()`. La comparativa de
 * cambios, el resumen de la ficha y la vista previa del gestor llaman a la
 * misma función con una situación hipotética, para que el importe no pueda
 * diferir del recibo. PHPUnit la carga sin WordPress.
 *
 * Reglas (spec 8.2, D24, D30, D35, D48):
 * - Un servicio vigente el día 1 se cobra entero, aunque se quite a mitad de
 *   mes. Uno que empieza después del día 1 se prorratea por los días que
 *   quedan (incluido el de inicio) si es prorrateable; si no, entero. Si el
 *   mismo servicio estaba antes en el mes con otra opción, ya está cobrado.
 * - Precio del tipo más bajo que el general: línea al precio general y
 *   bonificación con la diferencia.
 * - Combined price (spec 26): when the member is also charged another service
 *   that month, its amount replaces the price, in a single line with no bonus.
 * - Servicios anulados por congelación inmediata: la línea sale anulada y no
 *   cuenta para las subvenciones.
 * - Subvenciones en porcentaje o importe fijo sobre los servicios a los que
 *   se aplican (todos si no se indica), como líneas negativas.
 */
class FeeCalculator {

    public const TYPE_BASE = 'cuota';
    public const TYPE_SERVICE = 'servicio';
    public const TYPE_PRORATED = 'prorrateo';
    public const TYPE_BONUS = 'bonificacion';
    public const TYPE_ENROLLMENT = 'matricula';
    public const TYPE_SUBSIDY = 'subvencion';

    public const SUBSIDY_PERCENT = 'porcentaje';

    /** Tipo de socio «general» (el de `ServiceCatalog::GENERAL`). */
    public const GENERAL = 'general';

    /**
     * Líneas automáticas de un mes.
     *
     * @param   string   $period    Mes AAAA-MM.
     * @param   array    $rows      Filas de servicio vigentes algún día del mes: service_id, option_key, start_date (Y-m-d), end_date (Y-m-d o null), en orden de inicio.
     * @param   array    $catalog   Por service_id: is_base (bool), prorated (bool), combos (opcional: servicio => importe si también se cobra ese servicio) y price (null si no tiene precio ese mes, o amount, general y member_type, como `ServiceCatalog::price_for()`).
     * @param   int[]    $cancelled ID de servicios anulados ese mes por una congelación inmediata.
     * @param   float[]  $fees      Matrículas del mes.
     * @param   array    $subsidies Subvenciones vigentes en el mes: mode, value, service_ids (int[]) y reason.
     * @param   callable|null $concept Texto de cada línea: fn( string $type, array $context ): string. Sin él, el concepto queda vacío.
     * @return 	array<int, array{type: string, concept: string, amount: float, service_id: int, cancelled: int}>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function lines( string $period, array $rows, array $catalog, array $cancelled = [], array $fees = [], array $subsidies = [], ?callable $concept = null ): array {
        $first = $period . '-01';
        $month = new \DateTimeImmutable( $first );
        $last = $month->format( 'Y-m-t' );
        $days_in_month = (int) $month->format( 't' );
        $concept = $concept ?? function (): string {
            return '';
        };

        // Servicios del mes, agrupados por servicio.
        $by_service = [];
        foreach ( $rows as $row ) {
            $row = (array) $row;
            $start = (string) $row['start_date'];
            $end = null === $row['end_date'] || '' === (string) $row['end_date'] ? null : (string) $row['end_date'];
            if ( $start > $last || ( null !== $end && $end < $first ) ) {
                continue;
            }
            $by_service[ (int) $row['service_id'] ][] = [ 'option_key' => (string) $row['option_key'], 'start_date' => $start ];
        }

        $cancelled = array_flip( array_map( 'intval', $cancelled ) );
        $lines = [];
        $service_net = [];
        $charged = array_values( array_filter( array_keys( $by_service ), function ( int $id ) use ( $catalog, $cancelled ): bool {
            return ! empty( $catalog[ $id ]['price'] ) && ! isset( $cancelled[ $id ] );
        } ) );
        foreach ( $by_service as $service_id => $service_rows ) {
            $service = $catalog[ $service_id ] ?? null;
            if ( null === $service || empty( $service['price'] ) ) {
                continue;
            }
            $price = self::combined_price( $service['price'], $service['combos'] ?? [], $charged );

            $start = $last;
            $latest = $service_rows[0];
            foreach ( $service_rows as $row ) {
                $row_start = $row['start_date'] < $first ? $first : $row['start_date'];
                if ( $row_start < $start ) {
                    $start = $row_start;
                }
                if ( $row['start_date'] >= $latest['start_date'] ) {
                    $latest = $row;
                }
            }

            $context = [ 'service_id' => $service_id, 'option_key' => $latest['option_key'] ];
            $factor = 1.0;
            $line_type = ! empty( $service['is_base'] ) ? self::TYPE_BASE : self::TYPE_SERVICE;
            $text = $concept( self::TYPE_SERVICE, $context );
            if ( $start > $first && ! empty( $service['prorated'] ) ) {
                $days = (int) ( new \DateTimeImmutable( $start ) )->diff( new \DateTimeImmutable( $last ) )->days + 1;
                $factor = $days / $days_in_month;
                $line_type = self::TYPE_PRORATED;
                $text = $concept( self::TYPE_PRORATED, $context + [ 'days' => $days, 'days_in_month' => $days_in_month ] );
            }

            $is_cancelled = isset( $cancelled[ $service_id ] ) ? 1 : 0;
            $amount = round( (float) $price['amount'] * $factor, 2 );
            $general = isset( $price['general'] ) && null !== $price['general'] ? round( (float) $price['general'] * $factor, 2 ) : null;

            if ( self::GENERAL !== (string) $price['member_type'] && null !== $general && $amount < $general ) {
                $lines[] = self::line( $line_type, $text, $general, $service_id, $is_cancelled );
                $lines[] = self::line( self::TYPE_BONUS, $concept( self::TYPE_BONUS, $context + [ 'member_type' => (string) $price['member_type'] ] ), round( $amount - $general, 2 ), $service_id, $is_cancelled );
            } else {
                $lines[] = self::line( $line_type, $text, $amount, $service_id, $is_cancelled );
            }

            if ( 0 === $is_cancelled ) {
                $service_net[ $service_id ] = $amount;
            }
        }

        foreach ( $fees as $fee ) {
            $fee = round( (float) $fee, 2 );
            if ( $fee > 0 ) {
                $lines[] = self::line( self::TYPE_ENROLLMENT, $concept( self::TYPE_ENROLLMENT, [] ), $fee, 0, 0 );
            }
        }

        foreach ( $subsidies as $subsidy ) {
            $subsidy = (array) $subsidy;
            $ids = array_map( 'intval', (array) ( $subsidy['service_ids'] ?? [] ) );
            $net = 0.0;
            foreach ( $service_net as $service_id => $amount ) {
                if ( empty( $ids ) || in_array( $service_id, $ids, true ) ) {
                    $net += $amount;
                }
            }
            if ( $net <= 0 ) {
                continue;
            }
            $discount = self::SUBSIDY_PERCENT === (string) $subsidy['mode'] ? round( $net * (float) $subsidy['value'] / 100, 2 ) : min( (float) $subsidy['value'], round( $net, 2 ) );
            if ( $discount > 0 ) {
                $lines[] = self::line( self::TYPE_SUBSIDY, $concept( self::TYPE_SUBSIDY, [ 'reason' => (string) ( $subsidy['reason'] ?? '' ) ] ), -$discount, 0, 0 );
            }
        }

        return $lines;
    }

    /**
     * Price of a service for a member who also has other services. If several
     * combined prices apply, the lowest one wins.
     *
     * @param   array|null        $price       Price, as `ServiceCatalog::price_for()`.
     * @param   array<int, float> $combos      Other service ID => amount.
     * @param   int[]             $service_ids Services the member has.
     * @return 	array|null
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function combined_price( ?array $price, array $combos, array $service_ids ): ?array {
        $amounts = array_intersect_key( $combos, array_flip( array_map( 'intval', $service_ids ) ) );
        if ( null === $price || empty( $amounts ) ) {
            return $price;
        }
        $amount = (float) min( $amounts );

        return [ 'amount' => $amount, 'general' => $amount, 'member_type' => self::GENERAL ];
    }

    /**
     * Total mensual de una situación: servicios vigentes todo el mes, sin
     * matrícula ni prorrateo (spec 23, H5).
     *
     * @param   string $period    Mes AAAA-MM.
     * @param   array  $items     Servicios: service_id y option_key.
     * @param   array  $catalog   Como en lines().
     * @param   array  $subsidies Como en lines().
     * @return 	array{total: float, services: array<int, float>, bonus: array<int, float>, subsidies: array<int, array{reason: string, amount: float}>}
     *          Total, importe neto por servicio, bonificación por servicio (negativa) y subvenciones.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function monthly( string $period, array $items, array $catalog, array $subsidies = [] ): array {
        $rows = [];
        foreach ( $items as $item ) {
            $item = (array) $item;
            $rows[] = [ 'service_id' => (int) $item['service_id'], 'option_key' => (string) ( $item['option_key'] ?? '' ), 'start_date' => $period . '-01', 'end_date' => null ];
        }

        $out = [ 'total' => 0.0, 'services' => [], 'bonus' => [], 'subsidies' => [] ];
        $lines = self::lines( $period, $rows, $catalog, [], [], $subsidies, function ( string $type, array $context ): string {
            return self::TYPE_SUBSIDY === $type ? (string) $context['reason'] : '';
        } );
        foreach ( $lines as $line ) {
            if ( self::TYPE_SUBSIDY === $line['type'] ) {
                $out['subsidies'][] = [ 'reason' => $line['concept'], 'amount' => $line['amount'] ];
            } elseif ( $line['service_id'] > 0 ) {
                $id = $line['service_id'];
                $out['services'][ $id ] = round( ( $out['services'][ $id ] ?? 0.0 ) + $line['amount'], 2 );
                if ( self::TYPE_BONUS === $line['type'] ) {
                    $out['bonus'][ $id ] = $line['amount'];
                }
            }
            $out['total'] += $line['amount'];
        }
        $out['total'] = round( $out['total'], 2 );

        return $out;
    }

    /**
     * Línea.
     *
     * @return 	array{type: string, concept: string, amount: float, service_id: int, cancelled: int}
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function line( string $type, string $concept, float $amount, int $service_id, int $cancelled ): array {
        return [
            'type' => $type,
            'concept' => $concept,
            'amount' => round( $amount, 2 ),
            'service_id' => $service_id,
            'cancelled' => $cancelled,
        ];
    }
}

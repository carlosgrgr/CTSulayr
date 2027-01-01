<?php
use ClubTriatlonSulayr\Modules\Members\Receipts\FeeCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Cálculo de cuota compartido por recibos y comparativa (SPEC-ALTAS §23, H2).
 */
class FeeCalculatorTest extends TestCase {

    private const BASE = 1;
    private const SWIM = 2;
    private const TRAIN = 3;

    private function catalog( string $type = 'general' ): array {
        $price = function ( float $general, ?float $typed = null ) use ( $type ): array {
            if ( 'general' !== $type && null !== $typed ) {
                return [ 'amount' => $typed, 'general' => $general, 'member_type' => $type ];
            }
            return [ 'amount' => $general, 'general' => $general, 'member_type' => 'general' ];
        };

        return [
            self::BASE => [ 'is_base' => true, 'prorated' => false, 'price' => $price( 22.0, 0.0 ) ],
            self::SWIM => [ 'is_base' => false, 'prorated' => true, 'price' => $price( 25.0 ) ],
            self::TRAIN => [ 'is_base' => false, 'prorated' => false, 'price' => $price( 11.0 ) ],
        ];
    }

    private function row( int $id, string $start, ?string $end = null, string $option = '' ): array {
        return [ 'service_id' => $id, 'option_key' => $option, 'start_date' => $start, 'end_date' => $end ];
    }

    private function sum( array $lines ): float {
        $total = 0.0;
        foreach ( $lines as $line ) {
            if ( 0 === $line['cancelled'] ) {
                $total += $line['amount'];
            }
        }
        return round( $total, 2 );
    }

    public function test_mes_completo(): void {
        $lines = FeeCalculator::lines( '2027-01', [ $this->row( self::BASE, '2026-09-01' ), $this->row( self::SWIM, '2026-09-01' ) ], $this->catalog() );
        $this->assertSame( [ 'cuota', 'servicio' ], array_column( $lines, 'type' ) );
        $this->assertSame( 47.0, $this->sum( $lines ) );
    }

    public function test_servicio_quitado_a_mitad_de_mes_se_cobra_entero(): void {
        $lines = FeeCalculator::lines( '2027-01', [ $this->row( self::BASE, '2026-09-01' ), $this->row( self::TRAIN, '2026-09-01', '2027-01-10' ) ], $this->catalog() );
        $this->assertSame( 33.0, $this->sum( $lines ) );
    }

    public function test_prorrateo_y_no_prorrateable(): void {
        // Natación desde el 17 de enero: 15 de 31 días.
        $lines = FeeCalculator::lines( '2027-01', [ $this->row( self::BASE, '2026-09-01' ), $this->row( self::SWIM, '2027-01-17' ), $this->row( self::TRAIN, '2027-01-17' ) ], $this->catalog(), [], [], [], function ( string $type, array $c ): string {
            return FeeCalculator::TYPE_PRORATED === $type ? $c['days'] . '/' . $c['days_in_month'] : '';
        } );
        $this->assertSame( 'prorrateo', $lines[1]['type'] );
        $this->assertSame( '15/31', $lines[1]['concept'] );
        $this->assertSame( round( 25 * 15 / 31, 2 ), $lines[1]['amount'] );
        $this->assertSame( 'servicio', $lines[2]['type'] );
        $this->assertSame( 11.0, $lines[2]['amount'] );
    }

    public function test_cambio_de_opcion_en_el_mes_ya_cobrado(): void {
        $lines = FeeCalculator::lines( '2027-01', [ $this->row( self::SWIM, '2026-09-01', '2027-01-16', 'a' ), $this->row( self::SWIM, '2027-01-17', null, 'b' ) ], $this->catalog() );
        $this->assertCount( 1, $lines );
        $this->assertSame( 25.0, $lines[0]['amount'] );
    }

    public function test_fuera_del_mes_no_cuenta(): void {
        $lines = FeeCalculator::lines( '2027-01', [ $this->row( self::SWIM, '2026-09-01', '2026-12-31' ), $this->row( self::TRAIN, '2027-02-01' ) ], $this->catalog() );
        $this->assertSame( [], $lines );
    }

    public function test_bonificacion_del_tipo(): void {
        $lines = FeeCalculator::lines( '2027-01', [ $this->row( self::BASE, '2026-09-01' ) ], $this->catalog( 'junta' ) );
        $this->assertSame( [ 'cuota', 'bonificacion' ], array_column( $lines, 'type' ) );
        $this->assertSame( [ 22.0, -22.0 ], array_column( $lines, 'amount' ) );
    }

    public function test_anulado_por_congelacion_no_suma_ni_subvenciona(): void {
        $lines = FeeCalculator::lines( '2027-01', [ $this->row( self::BASE, '2026-09-01' ), $this->row( self::SWIM, '2026-09-01' ) ], $this->catalog(), [ self::BASE ], [], [ [ 'mode' => 'porcentaje', 'value' => 50, 'service_ids' => [], 'reason' => 'x' ] ] );
        $this->assertSame( 1, $lines[0]['cancelled'] );
        $this->assertSame( -12.5, $lines[2]['amount'] );
        $this->assertSame( 12.5, $this->sum( $lines ) );
    }

    public function test_matricula_y_subvenciones(): void {
        $rows = [ $this->row( self::BASE, '2026-09-01' ), $this->row( self::SWIM, '2026-09-01' ) ];
        $lines = FeeCalculator::lines( '2027-01', $rows, $this->catalog(), [], [ 30.0, 0.0 ], [
            [ 'mode' => 'porcentaje', 'value' => 10, 'service_ids' => [ self::SWIM ], 'reason' => 'a' ],
            [ 'mode' => 'importe', 'value' => 100, 'service_ids' => [], 'reason' => 'b' ],
        ] );
        $this->assertSame( [ 'cuota', 'servicio', 'matricula', 'subvencion', 'subvencion' ], array_column( $lines, 'type' ) );
        $this->assertSame( -2.5, $lines[3]['amount'] );
        // El importe fijo no pasa del neto de los servicios.
        $this->assertSame( -47.0, $lines[4]['amount'] );
    }

    public function test_sin_precio_no_hay_linea(): void {
        $catalog = $this->catalog();
        $catalog[ self::SWIM ]['price'] = null;
        $lines = FeeCalculator::lines( '2027-01', [ $this->row( self::SWIM, '2026-09-01' ) ], $catalog );
        $this->assertSame( [], $lines );
    }

    public function test_total_mensual_de_una_situacion(): void {
        $month = FeeCalculator::monthly( '2027-01', [ [ 'service_id' => self::BASE ], [ 'service_id' => self::SWIM, 'option_key' => '' ] ], $this->catalog( 'junta' ), [ [ 'mode' => 'importe', 'value' => 5, 'service_ids' => [ self::SWIM ], 'reason' => 'Ayuda' ] ] );
        $this->assertSame( 20.0, $month['total'] );
        $this->assertSame( [ self::BASE => 0.0, self::SWIM => 25.0 ], $month['services'] );
        $this->assertSame( [ self::BASE => -22.0 ], $month['bonus'] );
        $this->assertSame( [ [ 'reason' => 'Ayuda', 'amount' => -5.0 ] ], $month['subsidies'] );
    }

    /** Combined price: 15 for swimming when TRAIN is charged the same month (SPEC-ALTAS section 26). */
    private function combo_catalog( string $type = 'general' ): array {
        $catalog = $this->catalog( $type );
        $catalog[ self::SWIM ]['combos'] = [ self::TRAIN => 15.0 ];
        return $catalog;
    }

    public function test_combined_price_replaces_the_price_in_one_line(): void {
        $rows = [ $this->row( self::SWIM, '2026-09-01' ), $this->row( self::TRAIN, '2026-09-01' ) ];
        $lines = FeeCalculator::lines( '2027-01', $rows, $this->combo_catalog( 'junta' ) );
        $this->assertSame( [ 'servicio', 'servicio' ], array_column( $lines, 'type' ) );
        $this->assertSame( [ 15.0, 11.0 ], array_column( $lines, 'amount' ) );
    }

    public function test_combined_price_needs_the_other_service(): void {
        $lines = FeeCalculator::lines( '2027-01', [ $this->row( self::SWIM, '2026-09-01' ), $this->row( self::TRAIN, '2026-09-01', '2026-12-31' ) ], $this->combo_catalog() );
        $this->assertSame( [ 25.0 ], array_column( $lines, 'amount' ) );
    }

    public function test_combined_price_when_the_other_service_is_charged_part_of_the_month(): void {
        $left = FeeCalculator::lines( '2027-01', [ $this->row( self::SWIM, '2026-09-01' ), $this->row( self::TRAIN, '2026-09-01', '2027-01-09' ) ], $this->combo_catalog() );
        $joined = FeeCalculator::lines( '2027-01', [ $this->row( self::SWIM, '2026-09-01' ), $this->row( self::TRAIN, '2027-01-20' ) ], $this->combo_catalog() );
        $this->assertSame( 26.0, $this->sum( $left ) );
        $this->assertSame( 26.0, $this->sum( $joined ) );
    }

    public function test_combined_price_ignores_a_cancelled_service(): void {
        $lines = FeeCalculator::lines( '2027-01', [ $this->row( self::SWIM, '2026-09-01' ), $this->row( self::TRAIN, '2026-09-01' ) ], $this->combo_catalog(), [ self::TRAIN ] );
        $this->assertSame( 25.0, $this->sum( $lines ) );
    }
}

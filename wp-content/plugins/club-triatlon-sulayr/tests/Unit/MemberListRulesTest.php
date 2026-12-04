<?php
use ClubTriatlonSulayr\Modules\Members\Receipts\ReceiptRules;
use ClubTriatlonSulayr\Modules\Payments\CardRules;
use PHPUnit\Framework\TestCase;

/**
 * Reglas de deuda y caducidad del listado de socios (SPEC-ALTAS §22, G8 a G10).
 */
class MemberListRulesTest extends TestCase {

    public function test_pendiente_de_un_recibo(): void {
        $this->assertSame( 22.0, ReceiptRules::outstanding( 'pendiente', 22.0, 0.0 ) );
        $this->assertSame( 12.5, ReceiptRules::outstanding( 'parcial', 22.0, 9.5 ) );
        $this->assertSame( 0.0, ReceiptRules::outstanding( 'pagado', 22.0, 22.0 ) );
        $this->assertSame( 0.0, ReceiptRules::outstanding( 'anulado', 22.0, 0.0 ) );
        $this->assertSame( 0.0, ReceiptRules::outstanding( 'pendiente', 22.0, 30.0 ) );
    }

    public function test_dia_limite_y_estado_mostrado(): void {
        $this->assertSame( '2026-11-20', ReceiptRules::limit_date( '2026-11', 20 ) );
        $this->assertSame( '2026-02-28', ReceiptRules::limit_date( '2026-02', 31 ) );
        $this->assertSame( '2026-11-01', ReceiptRules::limit_date( '2026-11', 0 ) );
        $this->assertSame( 'pendiente', ReceiptRules::display_status( 'pendiente', '2026-11', '2026-11-19', 20 ) );
        $this->assertSame( 'impagado', ReceiptRules::display_status( 'pendiente', '2026-11', '2026-11-20', 20 ) );
        $this->assertSame( 'impagado', ReceiptRules::display_status( 'parcial', '2026-11', '2026-12-01', 20 ) );
        $this->assertSame( 'pagado', ReceiptRules::display_status( 'pagado', '2026-11', '2026-12-01', 20 ) );
    }

    public function test_deuda_de_un_socio(): void {
        $none = ReceiptRules::debt( [], '2026-12-04', 20 );
        $this->assertSame( [ 'amount' => 0.0, 'unpaid' => false ], $none );

        $in_time = ReceiptRules::debt( [
            [ 'status' => 'pendiente', 'period' => '2026-12', 'total' => 22.0, 'paid' => 0.0 ],
            [ 'status' => 'pagado', 'period' => '2026-11', 'total' => 22.0, 'paid' => 22.0 ],
        ], '2026-12-04', 20 );
        $this->assertSame( [ 'amount' => 22.0, 'unpaid' => false ], $in_time );

        $late = ReceiptRules::debt( [
            [ 'status' => 'pendiente', 'period' => '2026-12', 'total' => 22.0, 'paid' => 0.0 ],
            [ 'status' => 'parcial', 'period' => '2026-11', 'total' => 47.0, 'paid' => 22.0 ],
            [ 'status' => 'anulado', 'period' => '2026-10', 'total' => 47.0, 'paid' => 0.0 ],
        ], '2026-12-04', 20 );
        $this->assertSame( [ 'amount' => 47.0, 'unpaid' => true ], $late );
    }

    public function test_caducidad_de_tarjeta(): void {
        $this->assertFalse( CardRules::valid_expiry( '2713' ) );
        $this->assertSame( '2027-03-31', CardRules::last_valid_day( '2703' ) );
        $this->assertSame( '', CardRules::last_valid_day( 'xx' ) );
        $this->assertFalse( CardRules::is_expired( '2612', '2026-12-31' ) );
        $this->assertTrue( CardRules::is_expired( '2611', '2026-12-01' ) );
        $this->assertTrue( CardRules::expires_within( '2701', '2026-12-04', 60 ) );
        $this->assertFalse( CardRules::expires_within( '2703', '2026-12-04', 60 ) );
        $this->assertFalse( CardRules::expires_within( '2611', '2026-12-04', 60 ) );
        $this->assertSame( '03/27', CardRules::show( '2703' ) );
    }
}

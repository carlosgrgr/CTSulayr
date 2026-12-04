<?php
namespace ClubTriatlonSulayr\Modules\Members\Receipts;

/**
 * Reglas de cobro de un recibo sin consultas ni WordPress (spec 22, G10).
 *
 * `Receipts` las usa con un recibo y el listado de socios con datos ya
 * cargados en bloque, para que la deuda se calcule igual en todas partes.
 * PHPUnit las carga sin WordPress.
 */
class ReceiptRules {

    /** Estados del recibo (los mismos que `Receipts::STATUS_*`). */
    public const STATUS_PENDING = 'pendiente';
    public const STATUS_PARTIAL = 'parcial';
    public const STATUS_ANNULLED = 'anulado';
    public const STATUS_UNPAID = 'impagado';

    /**
     * Lo que falta por pagar de un recibo.
     *
     * @param   string $status Estado guardado.
     * @param   float  $total  Total del recibo.
     * @param   float  $paid   Suma de sus pagos.
     * @return 	float
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function outstanding( string $status, float $total, float $paid ): float {
        if ( self::STATUS_ANNULLED === $status ) {
            return 0.0;
        }

        return max( 0.0, round( $total - $paid, 2 ) );
    }

    /**
     * Día límite de pago de un mes (D42, D46): el día de penalización, sin pasar del último del mes.
     *
     * @param   string $period      Mes AAAA-MM.
     * @param   int    $penalty_day Día configurado.
     * @return 	string Fecha Y-m-d.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function limit_date( string $period, int $penalty_day ): string {
        $first = new \DateTimeImmutable( $period . '-01' );
        $day = min( max( 1, $penalty_day ), (int) $first->format( 't' ) );

        return $first->format( 'Y-m-' ) . sprintf( '%02d', $day );
    }

    /**
     * Estado que se muestra: pendiente o parcial pasado el día límite es «impagado» (D42).
     *
     * @param   string $status      Estado guardado.
     * @param   string $period      Mes AAAA-MM.
     * @param   string $today       Hoy, Y-m-d.
     * @param   int    $penalty_day Día configurado.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function display_status( string $status, string $period, string $today, int $penalty_day ): string {
        if ( in_array( $status, [ self::STATUS_PENDING, self::STATUS_PARTIAL ], true ) && $today >= self::limit_date( $period, $penalty_day ) ) {
            return self::STATUS_UNPAID;
        }

        return $status;
    }

    /**
     * Deuda de un socio a partir de sus recibos (spec 22, G8).
     *
     * @param   array  $receipts    Recibos: cada uno con status, period, total y paid.
     * @param   string $today       Hoy, Y-m-d.
     * @param   int    $penalty_day Día configurado.
     * @return 	array{amount: float, unpaid: bool} Importe pendiente y si algún recibo está impagado.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function debt( array $receipts, string $today, int $penalty_day ): array {
        $amount = 0.0;
        $unpaid = false;
        foreach ( $receipts as $receipt ) {
            $receipt = (array) $receipt;
            $status = (string) $receipt['status'];
            $left = self::outstanding( $status, (float) $receipt['total'], (float) $receipt['paid'] );
            if ( $left <= 0.0 ) {
                continue;
            }
            $amount += $left;
            if ( self::STATUS_UNPAID === self::display_status( $status, (string) $receipt['period'], $today, $penalty_day ) ) {
                $unpaid = true;
            }
        }

        return [ 'amount' => round( $amount, 2 ), 'unpaid' => $unpaid ];
    }
}

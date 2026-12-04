<?php
namespace ClubTriatlonSulayr\Modules\Payments;

/**
 * Caducidad de una tarjeta guardada sin consultas ni WordPress (spec 22, G9 y G10).
 *
 * La caducidad llega de Redsys como AAMM. `PaymentCards` y el listado de
 * socios usan estas reglas. PHPUnit las carga sin WordPress.
 */
class CardRules {

    /**
     * ¿Es una caducidad AAMM válida?
     *
     * @param   string $expiry Caducidad AAMM.
     * @return 	bool
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function valid_expiry( string $expiry ): bool {
        return 1 === preg_match( '/^\d{2}(0[1-9]|1[0-2])$/', $expiry );
    }

    /**
     * Último día en que vale la tarjeta (último día del mes de caducidad).
     *
     * @param   string $expiry Caducidad AAMM.
     * @return 	string Y-m-d, o vacío si la caducidad no vale.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function last_valid_day( string $expiry ): string {
        if ( false === self::valid_expiry( $expiry ) ) {
            return '';
        }

        return ( new \DateTimeImmutable( '20' . substr( $expiry, 0, 2 ) . '-' . substr( $expiry, 2, 2 ) . '-01' ) )->format( 'Y-m-t' );
    }

    /**
     * ¿Ha caducado ya? Vale hasta el último día de su mes.
     *
     * @param   string $expiry Caducidad AAMM.
     * @param   string $today  Hoy, Y-m-d.
     * @return 	bool
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function is_expired( string $expiry, string $today ): bool {
        if ( false === self::valid_expiry( $expiry ) ) {
            return false;
        }

        // AAMM → «20AA-MM», comparable como texto con el «AAAA-MM» de hoy.
        return '20' . substr( $expiry, 0, 2 ) . '-' . substr( $expiry, 2, 2 ) < substr( $today, 0, 7 );
    }

    /**
     * ¿Caduca en los próximos días, sin haber caducado aún?
     *
     * @param   string $expiry Caducidad AAMM.
     * @param   string $today  Hoy, Y-m-d.
     * @param   int    $days   Margen en días.
     * @return 	bool
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function expires_within( string $expiry, string $today, int $days ): bool {
        $last = self::last_valid_day( $expiry );
        if ( '' === $last || self::is_expired( $expiry, $today ) ) {
            return false;
        }

        return $last <= ( new \DateTimeImmutable( $today ) )->modify( '+' . $days . ' days' )->format( 'Y-m-d' );
    }

    /**
     * Caducidad para mostrar: MM/AA.
     *
     * @param   string $expiry Caducidad AAMM.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function show( string $expiry ): string {
        return self::valid_expiry( $expiry ) ? substr( $expiry, 2, 2 ) . '/' . substr( $expiry, 0, 2 ) : '';
    }
}

<?php
namespace ClubTriatlonSulayr\Modules\Payments;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Credenciales del módulo oficial de Redsys de la tienda (SPEC-COBROS §8, C3 y C29).
 *
 * El módulo «Pasarela Unificada de Redsys para WooCommerce» (redsyspur) guarda
 * comercio, terminal, clave y entorno en sus ajustes. Este filtro los sustituye
 * al leerlos por los de wp-config.php (los mismos que usan las cuotas, C2) y
 * los vacía al guardarlos, así la base de datos nunca lleva la clave y una
 * copia de PROD en local no cobra de verdad. Sin credenciales en wp-config.php
 * no toca nada. El módulo firma con SHA-512: la clave es la de
 * SULAYR_REDSYS_SHOP_SECRET_KEY si está (RedsysConfig::shop_secret_key()).
 *
 * SULAYR_REDSYS_SHOP_NOTIFY_URL (wp-config.php, solo en staging) cambia la URL
 * a la que Redsys avisa de los pedidos, como SULAYR_REDSYS_NOTIFY_URL en las
 * cuotas: staging pide contraseña y el aviso tiene que entrar por
 * redsys-notify/?tienda=1 (docs/club/pago-online). En PROD no se define.
 */
class ShopGatewayCredentials {

    /** Ajustes de las pasarelas del módulo (redirección, inSite y Bizum). */
    private const OPTIONS = [ 'woocommerce_redsys_settings', 'woocommerce_redsys_insite_settings', 'woocommerce_redsys_bizum_settings' ];

    /** Campos de credenciales en esos ajustes. */
    private const FIELDS = [ 'fuc', 'terminal', 'claveFirma', 'entorno' ];

    /**
     * __construct()
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function __construct() {
        foreach ( self::OPTIONS as $option ) {
            add_filter( 'option_' . $option, [ self::class, 'inject' ] );
            // Sin ajustes guardados todavía: el módulo usaría los suyos por defecto, vacíos.
            add_filter( 'default_option_' . $option, [ self::class, 'inject_default' ] );
            add_filter( 'pre_update_option_' . $option, [ self::class, 'strip' ] );
        }
        add_action( 'wc_payment_gateways_initialized', [ self::class, 'notify_url' ] );
    }

    /**
     * URL de notificación del módulo en staging (ver arriba).
     *
     * @param   object $gateways WC_Payment_Gateways.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function notify_url( $gateways ): void {
        if ( false === defined( 'SULAYR_REDSYS_SHOP_NOTIFY_URL' ) || '' === trim( (string) SULAYR_REDSYS_SHOP_NOTIFY_URL ) || false === is_object( $gateways ) ) {
            return;
        }

        $all = $gateways->payment_gateways();
        if ( isset( $all['redsys'] ) && property_exists( $all['redsys'], 'notify_url' ) ) {
            $all['redsys']->notify_url = trim( (string) SULAYR_REDSYS_SHOP_NOTIFY_URL );
        }
    }

    /**
     * Pone las credenciales de wp-config.php en los ajustes leídos.
     *
     * @param   mixed $settings Ajustes guardados.
     * @return 	mixed
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function inject( $settings ) {
        $config = CardPayments::config();
        if ( false === is_array( $settings ) || false === $config->is_configured() ) {
            return $settings;
        }

        $settings['fuc'] = $config->merchant_code();
        $settings['terminal'] = $config->terminal();
        $settings['claveFirma'] = $config->shop_secret_key();
        $settings['entorno'] = $config->is_live() ? 'PROD' : 'TEST';

        return $settings;
    }

    /**
     * Igual que inject() cuando el módulo aún no ha guardado sus ajustes.
     *
     * @param   mixed $default Valor por defecto.
     * @return 	mixed
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function inject_default( $default ) {
        if ( false === CardPayments::config()->is_configured() ) {
            return $default;
        }

        return self::inject( is_array( $default ) ? $default : [] );
    }

    /**
     * Vacía las credenciales antes de guardar los ajustes: solo viven en wp-config.php.
     *
     * @param   mixed $settings Ajustes a guardar.
     * @return 	mixed
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function strip( $settings ) {
        if ( false === is_array( $settings ) || false === CardPayments::config()->is_configured() ) {
            return $settings;
        }

        foreach ( self::FIELDS as $field ) {
            if ( isset( $settings[ $field ] ) ) {
                $settings[ $field ] = '';
            }
        }

        return $settings;
    }
}

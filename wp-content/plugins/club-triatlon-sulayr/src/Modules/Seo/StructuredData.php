<?php
namespace ClubTriatlonSulayr\Modules\Seo;

/**
 * Datos estructurados del club (auditoría SEO, hallazgos 11 y 12).
 *
 * - Organization de Yoast: descripción, correo y dirección, que en Yoast
 *   gratuito no se pueden poner desde sus ajustes. Correo y dirección salen
 *   de los ajustes de WooCommerce:
 *     · correo: Ajustes → Correos electrónicos → Dirección del remitente;
 *     · dirección: Ajustes → Generales → Dirección de la tienda. Solo
 *       localidad, provincia y país: la calle es un domicilio particular.
 *   Si un dato está vacío, no se publica.
 * - Producto de WooCommerce: marca (nombre del sitio) y política de
 *   devoluciones, enlazada a la página de Ajustes → Avanzado → Términos y
 *   condiciones.
 * - Migas: se quitan las de WooCommerce, porque Yoast ya publica las suyas
 *   y las dos juntas se contradicen.
 */
class StructuredData {

    public const DESCRIPTION = 'Club de triatlón de Granada fundado en 2020. Sesiones de entrenamientos en grupo de natación, ciclismo y carrera. Plan de entrenamientos genéricos y personalizados. Del primer sprint al primer Ironman.';

    /**
     * __construct()
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function __construct() {
        add_filter( 'wpseo_schema_organization', [ $this, 'filter_organization' ] );
        add_filter( 'woocommerce_structured_data_breadcrumblist', '__return_false' );
        add_filter( 'woocommerce_structured_data_product', [ $this, 'filter_product' ] );
    }

    /**
     * @param   array $data Pieza Organization de Yoast.
     * @return 	array
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function filter_organization( $data ): array {
        return self::complete_organization( (array) $data, self::store_email(), self::store_address() );
    }

    /**
     * @param   array $markup Product de WooCommerce.
     * @return 	array
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function filter_product( $markup ): array {
        return self::complete_product(
            (array) $markup,
            get_bloginfo( 'name' ),
            self::returns_url(),
            self::store_country()
        );
    }

    private static function store_email(): string {
        return sanitize_email( (string) get_option( 'woocommerce_email_from_address', '' ) );
    }

    private static function store_country(): string {
        return function_exists( 'WC' ) ? (string) WC()->countries->get_base_country() : '';
    }

    /**
     * @return array<string,string> PostalAddress sin @type; vacío sin WooCommerce.
     */
    private static function store_address(): array {
        if ( ! function_exists( 'WC' ) ) {
            return [];
        }

        $countries = WC()->countries;
        $country   = (string) $countries->get_base_country();
        $state     = (string) $countries->get_base_state();
        $states    = $country ? (array) $countries->get_states( $country ) : [];

        return [
            'addressLocality' => (string) $countries->get_base_city(),
            'addressRegion'   => html_entity_decode( (string) ( $states[ $state ] ?? $state ) ),
            'addressCountry'  => $country,
        ];
    }

    private static function returns_url(): string {
        $page_id = function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0;
        if ( $page_id <= 0 || 'publish' !== get_post_status( $page_id ) ) {
            return '';
        }

        return (string) get_permalink( $page_id );
    }

    /**
     * Añade lo que falte; lo que ya venga de Yoast se respeta. Los datos
     * vacíos no se publican, y la calle y el código postal tampoco.
     *
     * @param array<string,string> $address PostalAddress sin @type.
     */
    public static function complete_organization( array $data, string $email, array $address ): array {
        $extra = [ 'description' => self::DESCRIPTION ];

        if ( '' !== $email ) {
            $extra['email'] = $email;
        }

        // The club is based at a private home: never publish the street or the postcode.
        unset( $address['streetAddress'], $address['postalCode'] );
        $address = array_filter( $address, static fn( $value ) => '' !== (string) $value );
        if ( ! empty( $address['addressLocality'] ) ) {
            $extra['address'] = [ '@type' => 'PostalAddress' ] + $address;
        }

        $data += $extra;

        $types = (array) ( $data['@type'] ?? 'Organization' );
        if ( ! in_array( 'SportsOrganization', $types, true ) ) {
            $types[] = 'SportsOrganization';
        }
        $data['@type'] = $types;

        return $data;
    }

    /**
     * Marca: el club, que diseña las prendas. Devoluciones: no se admiten,
     * porque todo se fabrica bajo pedido (política de devoluciones, punto 3).
     */
    public static function complete_product( array $markup, string $brand, string $returns_url, string $country ): array {
        if ( empty( $markup['brand'] ) ) {
            $markup['brand'] = [
                '@type' => 'Brand',
                'name'  => $brand,
            ];
        }

        // Sin página de la política o sin país de la tienda no se publica.
        if ( '' === $returns_url || '' === $country || empty( $markup['offers'] ) || ! is_array( $markup['offers'] ) ) {
            return $markup;
        }

        $policy = [
            '@type'                => 'MerchantReturnPolicy',
            'applicableCountry'    => $country,
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted',
            'merchantReturnLink'   => $returns_url,
        ];

        foreach ( $markup['offers'] as $i => $offer ) {
            if ( is_array( $offer ) && empty( $offer['hasMerchantReturnPolicy'] ) ) {
                $markup['offers'][ $i ]['hasMerchantReturnPolicy'] = $policy;
            }
        }

        return $markup;
    }
}

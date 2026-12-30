<?php
use ClubTriatlonSulayr\Modules\Seo\StructuredData;
use PHPUnit\Framework\TestCase;

/**
 * Datos estructurados de la auditoría SEO (hallazgos 11 y 12).
 */
class StructuredDataTest extends TestCase {

    private const ADDRESS = [
        'streetAddress'   => 'Calle Francia, 1',
        'postalCode'      => '18198',
        'addressLocality' => 'Huétor Vega',
        'addressRegion'   => 'Granada',
        'addressCountry'  => 'ES',
    ];

    public function test_organization_gets_description_email_address_and_sports_type(): void {
        $org = StructuredData::complete_organization( [ '@type' => 'Organization' ], 'club@example.com', self::ADDRESS );

        $this->assertSame( [ 'Organization', 'SportsOrganization' ], $org['@type'] );
        $this->assertSame( StructuredData::DESCRIPTION, $org['description'] );
        $this->assertSame( 'club@example.com', $org['email'] );
        $this->assertSame(
            [ '@type' => 'PostalAddress', 'addressLocality' => 'Huétor Vega', 'addressRegion' => 'Granada', 'addressCountry' => 'ES' ],
            $org['address']
        );
    }

    public function test_organization_never_publishes_street_or_postcode(): void {
        $org = StructuredData::complete_organization( [], '', self::ADDRESS );
        $this->assertArrayNotHasKey( 'streetAddress', $org['address'] );
        $this->assertArrayNotHasKey( 'postalCode', $org['address'] );

        $org = StructuredData::complete_organization( [], '', [ 'streetAddress' => 'Calle Francia, 1', 'postalCode' => '18198' ] );
        $this->assertArrayNotHasKey( 'address', $org );
    }

    public function test_organization_skips_empty_settings(): void {
        $org = StructuredData::complete_organization(
            [ '@type' => 'Organization' ],
            '',
            [ 'streetAddress' => '', 'addressLocality' => '', 'addressRegion' => 'Granada', 'addressCountry' => 'ES' ]
        );

        $this->assertArrayNotHasKey( 'email', $org );
        $this->assertArrayNotHasKey( 'address', $org );
    }

    public function test_organization_drops_empty_address_parts(): void {
        $org = StructuredData::complete_organization( [], '', [ 'streetAddress' => '', 'addressLocality' => 'Granada', 'postalCode' => '' ] );

        $this->assertSame( [ '@type' => 'PostalAddress', 'addressLocality' => 'Granada' ], $org['address'] );
    }

    public function test_organization_keeps_yoast_values(): void {
        $org = StructuredData::complete_organization(
            [ '@type' => [ 'Organization', 'SportsOrganization' ], 'description' => 'De Yoast' ],
            'club@example.com',
            self::ADDRESS
        );

        $this->assertSame( 'De Yoast', $org['description'] );
        $this->assertSame( [ 'Organization', 'SportsOrganization' ], $org['@type'] );
    }

    public function test_product_gets_brand_and_no_returns_policy_on_each_offer(): void {
        $product = StructuredData::complete_product(
            [ '@type' => 'Product', 'offers' => [ [ '@type' => 'Offer' ], [ '@type' => 'Offer' ] ] ],
            'Club Triatlón Sulayr',
            'https://example.com/politica-de-devoluciones/',
            'ES'
        );

        $this->assertSame( [ '@type' => 'Brand', 'name' => 'Club Triatlón Sulayr' ], $product['brand'] );
        foreach ( $product['offers'] as $offer ) {
            $policy = $offer['hasMerchantReturnPolicy'];
            $this->assertSame( 'https://schema.org/MerchantReturnNotPermitted', $policy['returnPolicyCategory'] );
            $this->assertSame( 'ES', $policy['applicableCountry'] );
            $this->assertSame( 'https://example.com/politica-de-devoluciones/', $policy['merchantReturnLink'] );
        }
    }

    public function test_product_without_returns_page_gets_no_policy(): void {
        $product = StructuredData::complete_product( [ 'offers' => [ [ '@type' => 'Offer' ] ] ], 'Club', '', 'ES' );

        $this->assertArrayNotHasKey( 'hasMerchantReturnPolicy', $product['offers'][0] );
        $this->assertSame( 'Club', $product['brand']['name'] );
    }

    public function test_product_keeps_existing_brand(): void {
        $product = StructuredData::complete_product( [ '@type' => 'Product', 'brand' => 'Otra' ], 'Club', 'https://example.com/', 'ES' );

        $this->assertSame( 'Otra', $product['brand'] );
        $this->assertArrayNotHasKey( 'offers', $product );
    }
}

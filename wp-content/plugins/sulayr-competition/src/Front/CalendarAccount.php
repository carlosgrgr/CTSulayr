<?php
namespace SulayrCompetition\Front;

use SulayrCompetition\Alerts;
use SulayrCompetition\Plugin;
use SulayrCompetition\Roster;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Mi cuenta → Calendario (K25). Only for active and frozen athletes (K10).
 */
class CalendarAccount {

    public const ENDPOINT = 'calendario';
    public const ENDPOINT_VERSION_OPTION = 'sulayr_competition_endpoint_version';

    private const ENDPOINT_VERSION = 1;
    private const NOTICE_TRANSIENT = 'sulayr_calendar_notice_';
    /** Endpoint of the club ranking: the calendar goes right after it. */
    private const PREVIOUS_ITEM = 'ranking-interno';

    public function __construct() {
        add_filter( 'woocommerce_get_query_vars', [ $this, 'add_query_var' ] );
        add_action( 'init', [ $this, 'maybe_request_rewrite_flush' ], 20 );
        add_filter( 'woocommerce_account_menu_items', [ $this, 'add_menu_item' ], 16 );
        add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', [ $this, 'title' ] );
        add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', [ $this, 'render' ] );
        add_action( 'template_redirect', [ $this, 'handle' ], 6 );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ], 40 );
    }

    public static function url( array $args = [] ): string {
        $url = function_exists( 'wc_get_endpoint_url' ) ? wc_get_endpoint_url( self::ENDPOINT, '', wc_get_page_permalink( 'myaccount' ) ) : home_url( '/' );

        return empty( $args ) ? $url : add_query_arg( $args, $url );
    }

    public function add_query_var( array $vars ): array {
        $vars[ self::ENDPOINT ] = self::ENDPOINT;

        return $vars;
    }

    /**
     * WooCommerceIntegration of the club plugin flushes the rules when it finds this option.
     */
    public function maybe_request_rewrite_flush(): void {
        if ( self::ENDPOINT_VERSION === (int) get_option( self::ENDPOINT_VERSION_OPTION ) ) {
            return;
        }
        update_option( self::ENDPOINT_VERSION_OPTION, self::ENDPOINT_VERSION );
        update_option( 'sulayr_wc_flush_rewrite_rules', '1' );
    }

    public function add_menu_item( array $items ): array {
        if ( false === Roster::is_active( get_current_user_id() ) ) {
            return $items;
        }

        $entry = [ self::ENDPOINT => $this->title() ];
        $position = array_search( self::PREVIOUS_ITEM, array_keys( $items ), true );
        if ( false === $position ) {
            // Before «Salir».
            $position = array_search( 'customer-logout', array_keys( $items ), true );
            $position = false === $position ? count( $items ) : $position;
        } else {
            $position++;
        }

        return array_slice( $items, 0, $position, true ) + $entry + array_slice( $items, $position, null, true );
    }

    public function title(): string {
        return __( 'Calendario', 'sulayr-competition' );
    }

    public function enqueue(): void {
        if ( false === function_exists( 'is_account_page' ) || false === is_account_page() ) {
            return;
        }
        self::enqueue_style();
        wp_enqueue_script( 'sulayr-calendar', SULAYR_COMPETITION_URL . 'assets/js/calendar.js', [], Plugin::asset_version( 'assets/js/calendar.js' ), true );

        // WooCommerce escapes the text of the menu: the badge goes in CSS.
        $user_id = get_current_user_id();
        $count = Roster::is_active( $user_id ) ? Alerts::count( $user_id ) : 0;
        if ( $count > 0 ) {
            /* translators: %d: number of alerts. */
            $text = sprintf( _n( '%d aviso', '%d avisos', $count, 'sulayr-competition' ), $count );
            wp_add_inline_style( 'sulayr-calendar', sprintf( '.woocommerce-MyAccount-navigation-link--%1$s a::after { content: "%2$d"; content: "%2$d" / " (%3$s)"; }', self::ENDPOINT, $count, $text ) );
        }
    }

    public static function enqueue_style(): void {
        wp_enqueue_style( 'sulayr-calendar', SULAYR_COMPETITION_URL . 'assets/css/calendar.css', [], Plugin::asset_version( 'assets/css/calendar.css' ) );
    }

    /**
     * Forms of the tab. They go to the same page, not to admin-post.php.
     */
    public function handle(): void {
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST[ CalendarActions::FIELD ] ) || false === is_user_logged_in() ) {
            return;
        }
        check_admin_referer( CalendarActions::NONCE );

        $user_id = get_current_user_id();
        if ( false === Roster::is_active( $user_id ) ) {
            return;
        }

        $notice = CalendarActions::run( $user_id, wp_unslash( $_POST ) );
        set_transient( self::NOTICE_TRANSIENT . $user_id, $notice, 5 * MINUTE_IN_SECONDS );

        wp_safe_redirect( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? self::url() ) ) );
        exit;
    }

    public function render(): void {
        $user_id = get_current_user_id();
        if ( false === Roster::is_active( $user_id ) ) {
            return;
        }

        $notice = get_transient( self::NOTICE_TRANSIENT . $user_id );
        delete_transient( self::NOTICE_TRANSIENT . $user_id );

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Security.NonceVerification.Recommended -- The templates escape; read only filters.
        echo ( new CalendarView( $user_id, wp_unslash( $_GET ), is_array( $notice ) ? $notice : [] ) )->render();
    }
}

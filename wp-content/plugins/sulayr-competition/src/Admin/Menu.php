<?php
namespace SulayrCompetition\Admin;

use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Plugin;
use SulayrCompetition\Roles;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * «Competiciones» menu: URLs, notices and brand styles of its screens (K27).
 */
class Menu {

    public const PARENT = 'edit.php?post_type=' . CompetitionPostType::POST_TYPE;

    private const NOTICE_TRANSIENT = 'sulayr_calendar_admin_notice_';

    public function __construct() {
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
        add_action( 'admin_notices', [ $this, 'render_notice' ] );
        add_action( 'in_admin_footer', [ $this, 'brand_core_screens' ] );
    }

    /**
     * @param string $page Slug of a screen, or '' for the list of competitions.
     */
    public static function url( string $page = '', array $args = [] ): string {
        $args = array_filter( $args, function ( $value ) {
            return '' !== $value && 0 !== $value;
        } );
        if ( '' !== $page ) {
            $args = [ 'page' => $page ] + $args;
        }

        return add_query_arg( $args, admin_url( self::PARENT ) );
    }

    public static function edit_url( int $competition_id ): string {
        return admin_url( 'post.php?action=edit&post=' . $competition_id );
    }

    /**
     * Stops the request without the capability.
     */
    public static function require_cap( string $cap = Roles::MANAGE ): void {
        if ( false === current_user_can( $cap ) ) {
            wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', 'sulayr-competition' ), '', [ 'response' => 403 ] );
        }
    }

    /**
     * Notice for the next screen of the current user.
     *
     * @param string   $type  success, warning, error or info.
     * @param string[] $lines Texts.
     */
    public static function notice( string $type, array $lines ): void {
        set_transient( self::NOTICE_TRANSIENT . get_current_user_id(), [ 'type' => $type, 'lines' => $lines ], 5 * MINUTE_IN_SECONDS );
    }

    public static function redirect( string $url, string $type, string ...$lines ): void {
        self::notice( $type, $lines );
        wp_safe_redirect( $url );
        exit;
    }

    public function render_notice(): void {
        $key = self::NOTICE_TRANSIENT . get_current_user_id();
        $notice = get_transient( $key );
        if ( false === is_array( $notice ) ) {
            return;
        }
        delete_transient( $key );
        printf( '<div class="notice notice-%s is-dismissible">', esc_attr( $notice['type'] ) );
        foreach ( $notice['lines'] as $line ) {
            echo '<p>' . esc_html( $line ) . '</p>';
        }
        echo '</div>';
    }

    public function enqueue(): void {
        $screen = get_current_screen();
        if ( null === $screen || CompetitionPostType::POST_TYPE !== $screen->post_type ) {
            return;
        }
        wp_enqueue_style( 'sulayr-calendar-fonts', 'https://fonts.googleapis.com/css2?family=Archivo:ital,wdth,wght@0,62..125,400..900;1,62..125,400..900&family=Instrument+Sans:wght@400;600&family=JetBrains+Mono:wght@400;600&display=swap', [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts.
        wp_enqueue_style( 'sulayr-calendar-admin', SULAYR_COMPETITION_URL . 'assets/css/admin.css', [], Plugin::asset_version( 'assets/css/admin.css' ) );
    }

    /**
     * WordPress draws the list, the form and the categories: they get the brand class here.
     */
    public function brand_core_screens(): void {
        $screen = get_current_screen();
        if ( null !== $screen && CompetitionPostType::POST_TYPE === $screen->post_type && in_array( $screen->base, [ 'edit', 'post', 'edit-tags', 'term' ], true ) ) {
            echo "<script>document.querySelector( '#wpbody-content > .wrap' )?.classList.add( 'sulayr-brand' );</script>";
        }
    }

    /**
     * Opening of a screen with the Sulayr brand.
     */
    public static function open( string $title, string $eyebrow = '' ): void {
        printf( '<div class="wrap sulayr-brand"><p class="sulayr-eyebrow">%s</p><h1>%s</h1><hr class="wp-header-end">', esc_html( '' !== $eyebrow ? $eyebrow : __( 'Calendario de competiciones', 'sulayr-competition' ) ), esc_html( $title ) );
    }

    /**
     * Opening of a form to admin-post.php.
     */
    public static function form( string $action, array $hidden = [], string $attributes = '' ): void {
        printf( '<form method="post" action="%s" %s>', esc_url( admin_url( 'admin-post.php' ) ), $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literals.
        wp_nonce_field( $action );
        foreach ( [ 'action' => $action ] + $hidden as $name => $value ) {
            printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( (string) $value ) );
        }
    }
}

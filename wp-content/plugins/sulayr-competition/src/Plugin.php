<?php
namespace SulayrCompetition;

use ClubTriatlonSulayr\Modules\Members\Join\MemberMailer;
use ClubTriatlonSulayr\Modules\Members\MemberRoles;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Starts the plugin, only if the club plugin is running (K1).
 */
class Plugin {

    public static function init(): void {
        if ( false === self::club_is_ready() ) {
            add_action( 'admin_notices', [ self::class, 'render_missing_club_notice' ] );
            return;
        }

        new Schema();
        new Roles();
        new CompetitionPostType();
        new CategoryStyles();
        new Privacy();
        new DailyTask();
        new RankingLink();
        new ResultNotices();
        new IcsFeed();
        new Front\UpcomingShortcode();
        new Front\SeasonShortcode();
        new Front\CoachCalendar();

        if ( is_admin() ) {
            new Admin\Menu();
            new Admin\CompetitionAdmin();
            new Admin\CategoryFields();
            new Admin\CalendarPage();
            new Admin\ImportPage();
            new Admin\AssignPage();
            new Admin\MarksPage();
            new Admin\ObjectivesPage();
            new Admin\LogPage();
            new Admin\SettingsPage();
        }

        if ( class_exists( 'WooCommerce' ) ) {
            new Front\CalendarAccount();
        }
    }

    /**
     * True if the club plugin has loaded its modules and has the extension points of spec 9.3.
     *
     * The class is not autoloaded on purpose: it only exists if the club plugin really started
     * (it stops when ACF or WooCommerce are missing).
     */
    public static function club_is_ready(): bool {
        return class_exists( MemberRoles::class, false ) && method_exists( MemberMailer::class, 'send_html' );
    }

    public static function render_missing_club_notice(): void {
        if ( false === current_user_can( 'activate_plugins' ) ) {
            return;
        }
        echo '<div class="notice notice-error"><p>' . esc_html__( 'El calendario de competiciones (Sulayr Competition) necesita el plugin Club Triatlon Sulayr activo y actualizado. Mientras tanto no hace nada.', 'sulayr-competition' ) . '</p></div>';
    }

    /**
     * Tables, role and categories are created on the next request, when the club plugin is loaded.
     */
    public static function activate(): void {
        delete_option( CompetitionPostType::SEEDED_OPTION );
        delete_option( CategoryStyles::SEEDED_OPTION );
        delete_option( Front\CalendarAccount::ENDPOINT_VERSION_OPTION );
        delete_option( Front\CoachCalendar::RULES_VERSION_OPTION );
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook( DailyTask::HOOK );
        update_option( 'sulayr_wc_flush_rewrite_rules', '1' );
    }

    /**
     * Version of a static file: PROD caches CSS and JS for seven days.
     *
     * @param string $relative Path inside the plugin.
     */
    public static function asset_version( string $relative ): string {
        $file = SULAYR_COMPETITION_DIR . $relative;

        return is_readable( $file ) ? SULAYR_COMPETITION_VERSION . '.' . filemtime( $file ) : SULAYR_COMPETITION_VERSION;
    }
}

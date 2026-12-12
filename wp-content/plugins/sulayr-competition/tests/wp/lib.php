<?php
/**
 * Shared helpers of the WordPress checks. Local only: they create and delete their own data, and no email goes out.
 */

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Ranking\RankingRoster;
use SulayrCompetition\Clock;
use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\Competitions;
use SulayrCompetition\Schema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CalendarChecks {

    public int $fails = 0;
    public int $passed = 0;
    /** @var array<int, array{to: string[], subject: string, message: string}> */
    public array $mails = [];
    /** wp_mail() result of the intercepted emails. */
    public bool $mail_result = true;

    private bool $cleaned = false;
    private array $users = [];
    private array $posts = [];
    private array $cleanups = [];
    private int $log_start;
    private array $terms_before;
    private $settings_before;

    public function __construct() {
        global $wpdb;

        Clock::use_today( '' );
        $this->log_start = (int) $wpdb->get_var( 'SELECT COALESCE( MAX( id ), 0 ) FROM ' . Schema::table( Schema::LOG ) ); // phpcs:ignore
        $this->terms_before = array_keys( CompetitionPostType::categories() );
        $this->settings_before = get_option( 'sulayr_competition_settings' );
        add_filter( 'pre_wp_mail', function ( $result, $atts ) {
            $this->mails[] = [ 'to' => (array) $atts['to'], 'subject' => $atts['subject'], 'message' => $atts['message'] ];
            return $this->mail_result;
        }, PHP_INT_MAX, 2 );
    }

    public function run( callable $checks ): void {
        // Also cleans if a screen ends the process.
        register_shutdown_function( function () {
            if ( false === $this->cleaned ) {
                echo "FALLO El proceso ha terminado antes de tiempo.\n";
                $this->clean();
            }
        } );
        try {
            $checks( $this );
        } catch ( Throwable $e ) {
            $this->check( 'Excepción: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine(), false );
        } finally {
            $this->clean();
        }
        echo "\n" . ( 0 === $this->fails ? "Todo correcto ({$this->passed})." : "{$this->fails} comprobaciones fallidas de " . ( $this->fails + $this->passed ) . '.' ) . "\n";
        if ( $this->fails > 0 ) {
            exit( 1 );
        }
    }

    public function check( string $label, bool $ok, $detail = null ): void {
        echo ( $ok ? 'OK    ' : 'FALLO ' ) . $label . "\n";
        if ( $ok ) {
            $this->passed++;
            return;
        }
        $this->fails++;
        if ( null !== $detail ) {
            echo '      ' . wp_json_encode( $detail, JSON_UNESCAPED_UNICODE ) . "\n";
        }
    }

    public function on_clean( callable $cleanup ): void {
        $this->cleanups[] = $cleanup;
    }

    public function athlete( string $login, string $first, string $last, string $status = CustomFields::STATUS_ACTIVE, string $sex = 'm' ): int {
        $id = wp_insert_user( [ 'user_login' => 'cal_test_' . $login, 'user_email' => 'cal_test_' . $login . '@example.invalid', 'user_pass' => wp_generate_password(), 'first_name' => $first, 'last_name' => $last, 'role' => 'athlete' ] );
        if ( is_wp_error( $id ) ) {
            throw new RuntimeException( $id->get_error_message() );
        }
        $this->users[] = (int) $id;
        update_user_meta( $id, CustomFields::MEMBER_SEX, $sex );
        update_user_meta( $id, CustomFields::USER_PROFILE_BIRTH, ( Clock::season() - 30 ) . '0615' );
        $this->status( (int) $id, $status );

        return (int) $id;
    }

    public function status( int $user_id, string $status ): void {
        update_user_meta( $user_id, CustomFields::USER_PROFILE_ATHLETE_STATUS, $status );
        RankingRoster::flush();
    }

    public function competition( string $name, string $date, array $data = [] ): int {
        $id = Competitions::save( 0, $data + [ 'name' => $name, 'date' => $date ] );
        $this->posts[] = $id;

        return $id;
    }

    public function admin(): int {
        $admin = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID', 'orderby' => 'ID' ] );

        return (int) ( $admin[0] ?? 1 );
    }

    /**
     * Emails since the last call.
     */
    public function take_mails(): array {
        $mails = $this->mails;
        $this->mails = [];

        return $mails;
    }

    /**
     * Emails to a test athlete, without taking them.
     */
    public function mails_to( string $login ): array {
        return array_values( array_filter( $this->mails, function ( $mail ) use ( $login ) {
            return in_array( 'cal_test_' . $login . '@example.invalid', $mail['to'], true );
        } ) );
    }

    public function output( callable $render, array $get = [] ): string {
        $before = $_GET;
        $_GET = $get;
        ob_start();
        try {
            $render();
        } finally {
            $out = (string) ob_get_clean();
            $_GET = $before;
        }

        return $out;
    }

    /**
     * Runs code that ends in wp_die(), and returns its message ('' if it did not die).
     */
    public function died( callable $code ): string {
        $handler = function () {
            return function ( $message ) {
                throw new RuntimeException( 'wp_die: ' . ( is_wp_error( $message ) ? $message->get_error_message() : wp_strip_all_tags( (string) $message ) ) );
            };
        };
        add_filter( 'wp_die_handler', $handler, 99 );
        try {
            $code();
        } catch ( RuntimeException $e ) {
            return $e->getMessage();
        } finally {
            remove_filter( 'wp_die_handler', $handler, 99 );
        }

        return '';
    }

    /**
     * Runs a form handler that redirects and exits, and returns the URL ('' if it did not redirect).
     */
    public function redirected( callable $code ): string {
        $stop = function ( $url ) {
            throw new RuntimeException( 'redirect: ' . $url );
        };
        add_filter( 'wp_redirect', $stop, 99 );
        try {
            $code();
        } catch ( RuntimeException $e ) {
            if ( 0 === strpos( $e->getMessage(), 'redirect: ' ) ) {
                return substr( $e->getMessage(), 10 );
            }
            throw $e;
        } finally {
            remove_filter( 'wp_redirect', $stop, 99 );
        }

        return '';
    }

    /**
     * Sends a form to admin-post.php with its nonce, as the current user.
     *
     * @param string $nonce Action of the nonce, if it is not the same.
     */
    public function post_form( string $action, array $data, string $nonce = '' ): string {
        $_POST = wp_slash( $data );
        $_REQUEST = $_POST + [ '_wpnonce' => wp_create_nonce( '' !== $nonce ? $nonce : $action ) ];
        try {
            return $this->redirected( function () use ( $action ) {
                do_action( 'admin_post_' . $action );
            } );
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }
    }

    private function clean(): void {
        global $wpdb;

        $this->cleaned = true;
        Clock::use_today( '' );
        wp_set_current_user( $this->admin() );
        require_once ABSPATH . 'wp-admin/includes/user.php';
        require_once ABSPATH . 'wp-admin/includes/ms.php';
        foreach ( array_reverse( $this->cleanups ) as $cleanup ) {
            $cleanup();
        }
        $marks = Schema::table( Schema::MARKS );
        foreach ( $this->posts as $id ) {
            $wpdb->delete( $marks, [ 'competition_id' => $id ] );
            wp_delete_post( $id, true );
        }
        foreach ( $this->users as $id ) {
            $wpdb->delete( $marks, [ 'user_id' => $id ] );
            $wpdb->delete( $wpdb->prefix . 'sulayr_member_log', [ 'user_id' => $id ], [ '%d' ] );
            wpmu_delete_user( $id );
        }
        foreach ( array_diff( array_keys( CompetitionPostType::categories() ), $this->terms_before ) as $term_id ) {
            wp_delete_term( $term_id, CompetitionPostType::TAXONOMY );
        }
        if ( false === $this->settings_before ) {
            delete_option( 'sulayr_competition_settings' );
        } else {
            update_option( 'sulayr_competition_settings', $this->settings_before );
        }
        // The log only inserts; the entries of the checks are removed here by hand.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Schema::table( Schema::LOG ) . ' WHERE id > %d', $this->log_start ) ); // phpcs:ignore
        RankingRoster::flush();
    }

    public function track_post( int $id ): void {
        $this->posts[] = $id;
    }
}

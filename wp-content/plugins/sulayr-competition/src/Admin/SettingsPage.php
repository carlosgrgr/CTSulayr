<?php
namespace SulayrCompetition\Admin;

use SulayrCompetition\CompetitionPostType;
use SulayrCompetition\DailyTask;
use SulayrCompetition\Settings;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Competiciones → Ajustes (spec section 13). Only for administrators.
 */
class SettingsPage {

    public const SLUG = 'sulayr-calendar-ajustes';
    private const ACTION_SAVE = 'sulayr_calendar_save_settings';
    private const ACTION_RUN = 'sulayr_calendar_run_daily';
    private const CAP = 'manage_options';

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register' ], 20 );
        add_action( 'admin_post_' . self::ACTION_SAVE, [ $this, 'handle_save' ] );
        add_action( 'admin_post_' . self::ACTION_RUN, [ $this, 'handle_run' ] );
    }

    public function register(): void {
        add_submenu_page( Menu::PARENT, __( 'Ajustes del calendario', 'sulayr-competition' ), __( 'Ajustes', 'sulayr-competition' ), self::CAP, self::SLUG, [ $this, 'render' ] );
    }

    public function handle_save(): void {
        check_admin_referer( self::ACTION_SAVE );
        Menu::require_cap( self::CAP );

        $input = (array) wp_unslash( $_POST['settings'] ?? [] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean().
        Settings::save( self::clean( $input ) );
        CompetitionPostType::create_categories( Settings::initial_categories() );

        Menu::redirect( Menu::url( self::SLUG ), 'success', __( 'Ajustes guardados.', 'sulayr-competition' ) );
    }

    /**
     * «Ejecutar ahora»: PROD has no WP-CLI.
     */
    public function handle_run(): void {
        check_admin_referer( self::ACTION_RUN );
        Menu::require_cap( self::CAP );

        $result = DailyTask::run();
        if ( null === $result ) {
            Menu::redirect( Menu::url( self::SLUG ), 'warning', __( 'La tarea ya se está ejecutando. Espera un momento.', 'sulayr-competition' ) );
        }
        Menu::redirect( Menu::url( self::SLUG ), 'success', self::summary( $result ) );
    }

    private static function summary( array $result ): string {
        /* translators: 1: emails of entry deadlines, 2: emails of results. */
        return sprintf( __( 'Emails enviados: %1$d de cierre de inscripción y %2$d de resultados.', 'sulayr-competition' ), $result['deadline'], $result['result'] ?? 0 );
    }

    public static function clean( array $input ): array {
        $text = function ( string $key ) use ( $input ): string {
            return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '';
        };
        $service = absint( $text( 'section_service' ) );
        $values = [
            'notice_days' => '' === trim( $text( 'notice_days' ) ) ? '' : min( 60, absint( $text( 'notice_days' ) ) ),
            'section_service' => isset( Settings::services()[ $service ] ) ? $service : 0,
            'categories' => sanitize_textarea_field( $text( 'categories' ) ),
        ];
        foreach ( array_keys( Settings::emails() ) as $key ) {
            $values[ "email_{$key}_subject" ] = sanitize_text_field( $text( "email_{$key}_subject" ) );
            $values[ "email_{$key}_body" ] = trim( wp_kses_post( $text( "email_{$key}_body" ) ) );
        }

        return $values;
    }

    public function render(): void {
        Menu::require_cap( self::CAP );
        $service = (int) Settings::get( 'section_service' );

        Menu::open( __( 'Ajustes', 'sulayr-competition' ) );
        Menu::form( self::ACTION_SAVE );
        echo '<table class="form-table" role="presentation"><tbody>';
        printf( '<tr><th scope="row"><label for="sulayr-notice-days">%s</label></th><td><input type="number" min="0" max="60" id="sulayr-notice-days" name="settings[notice_days]" value="%d" class="small-text"></td></tr>', esc_html__( 'Días de preaviso de la inscripción', 'sulayr-competition' ), (int) Settings::get( 'notice_days' ) );
        printf( '<tr><th scope="row"><label for="sulayr-section">%s</label></th><td><select id="sulayr-section" name="settings[section_service]"><option value="0">%s</option>', esc_html__( 'Servicio de la sección de competición', 'sulayr-competition' ), esc_html__( '— Ninguno: todos los socios —', 'sulayr-competition' ) );
        foreach ( Settings::services() as $id => $title ) {
            printf( '<option value="%d"%s>%s</option>', (int) $id, selected( $service, $id, false ), esc_html( $title ) );
        }
        echo '</select><p class="description">' . esc_html__( 'Los socios que lo tienen salen por defecto en «Asignar deportistas» y en «Objetivos de temporada».', 'sulayr-competition' ) . '</p></td></tr>';
        printf( '<tr><th scope="row"><label for="sulayr-categories">%s</label></th><td><textarea id="sulayr-categories" name="settings[categories]" rows="6" class="regular-text">%s</textarea><p class="description">%s</p></td></tr></tbody></table>', esc_html__( 'Categorías iniciales', 'sulayr-competition' ), esc_textarea( (string) Settings::get( 'categories' ) ), esc_html__( 'Una por línea. Las que no existan se crean al guardar. Para cambiar o borrar una, usa Competiciones → Categorías.', 'sulayr-competition' ) );

        echo '<h2>' . esc_html__( 'Emails', 'sulayr-competition' ) . '</h2><p>' . esc_html__( 'Si dejas un texto vacío, vuelve el texto por defecto.', 'sulayr-competition' ) . '</p>';
        foreach ( Settings::emails() as $key => list( $title, $placeholders ) ) {
            printf( '<details><summary>%s</summary>', esc_html( $title ) );
            printf( '<p><label>%s<br><input type="text" class="large-text" name="settings[email_%s_subject]" value="%s"></label></p>', esc_html__( 'Asunto', 'sulayr-competition' ), esc_attr( $key ), esc_attr( (string) Settings::get( "email_{$key}_subject" ) ) );
            printf( '<p><label>%s<br><textarea class="large-text" rows="9" name="settings[email_%s_body]">%s</textarea></label></p>', esc_html__( 'Cuerpo (HTML)', 'sulayr-competition' ), esc_attr( $key ), esc_textarea( (string) Settings::get( "email_{$key}_body" ) ) );
            /* translators: %s: list of placeholders. */
            printf( '<p class="description">%s</p></details>', esc_html( sprintf( __( 'Variables: %s', 'sulayr-competition' ), '{' . implode( '} {', $placeholders ) . '}' ) ) );
        }
        printf( '<p class="submit"><button class="button button-primary sulayr-cta">%s</button></p></form>', esc_html__( 'Guardar ajustes', 'sulayr-competition' ) );
        $this->render_daily_task();
        echo '</div>';
    }

    private function render_daily_task(): void {
        $last = get_option( DailyTask::LAST_RUN_OPTION );
        $next = wp_next_scheduled( DailyTask::HOOK );

        echo '<div class="sulayr-brand-block"><h2>' . esc_html__( 'Tarea diaria', 'sulayr-competition' ) . '</h2>';
        echo '<p>' . esc_html__( 'Envía los emails de cierre de inscripción y los de resultados que hayan quedado pendientes. Puedes ejecutarla varias veces: no repite los que ya han salido.', 'sulayr-competition' ) . '</p>';
        if ( is_array( $last ) ) {
            /* translators: %s: date and time. */
            echo '<p>' . esc_html( sprintf( __( 'Última vez: %s.', 'sulayr-competition' ), date_i18n( 'd/m/Y H:i', strtotime( $last['at'] ) ) ) . ' ' . self::summary( $last['result'] ) ) . '</p>';
        }
        if ( false !== $next ) {
            /* translators: %s: date and time. */
            echo '<p>' . esc_html( sprintf( __( 'Próxima: %s.', 'sulayr-competition' ), wp_date( 'd/m/Y H:i', $next ) ) ) . '</p>';
        }
        Menu::form( self::ACTION_RUN );
        printf( '<button class="button">%s</button></form></div>', esc_html__( 'Ejecutar ahora', 'sulayr-competition' ) );
    }
}

<?php
namespace SulayrCompetition\Admin;

use SulayrCompetition\CompetitionPostType;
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
    private const CAP = 'manage_options';

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register' ], 20 );
        add_action( 'admin_post_' . self::ACTION_SAVE, [ $this, 'handle_save' ] );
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
        printf( '<p class="submit"><button class="button button-primary sulayr-cta">%s</button></p></form></div>', esc_html__( 'Guardar ajustes', 'sulayr-competition' ) );
    }
}

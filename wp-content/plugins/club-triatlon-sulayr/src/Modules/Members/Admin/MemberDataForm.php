<?php
namespace ClubTriatlonSulayr\Modules\Members\Admin;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Join\DuplicateFinder;
use ClubTriatlonSulayr\Modules\Members\Join\Identity;
use ClubTriatlonSulayr\Modules\Members\Join\JoinForm;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\MemberFields;
use ClubTriatlonSulayr\Modules\Members\MemberLog;
use ClubTriatlonSulayr\Modules\Members\MemberRoles;
use ClubTriatlonSulayr\Modules\Payments\ChargeMethod;
use ClubTriatlonSulayr\Modules\Payments\PaymentCards;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * «Editar datos» en la ficha del socio (spec 22, G13 a G17; D33).
 *
 * El gestor de socios no tiene `edit_users`: esta es su forma de corregir
 * nombre, email, DNI, nacimiento, sexo, teléfono, talla, tutor y medio de
 * cobro. `MemberLog` registra cada meta y el email; reservas se entera por
 * `ReservationsProfileSync` (G21).
 */
class MemberDataForm {

    public const ACTION = 'sulayr_member_data';
    private const STATE_TRANSIENT = 'sulayr_member_data_state_';

    /**
     * __construct()
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function __construct() {
        add_action( 'admin_post_' . self::ACTION, [ $this, 'handle' ] );
    }

    /**
     * Datos actuales del socio, en el formato del formulario.
     *
     * @param   int $user_id Socio.
     * @return 	array
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function current( int $user_id ): array {
        $user = get_userdata( $user_id );
        $meta = function ( string $key ) use ( $user_id ): string {
            return (string) get_user_meta( $user_id, $key, true );
        };

        return [
            'first_name' => $meta( 'first_name' ),
            'last_name' => $meta( 'last_name' ),
            'email' => false !== $user ? (string) $user->user_email : '',
            'dni' => $meta( CustomFields::USER_PROFILE_DNI ),
            'birth_date' => MemberDates::acf_to_iso( $meta( CustomFields::USER_PROFILE_BIRTH ) ),
            'sex' => $meta( CustomFields::MEMBER_SEX ),
            'phone' => $meta( CustomFields::USER_PROFILE_PHONE ),
            'tshirt' => $meta( CustomFields::MEMBER_TSHIRT_SIZE ),
            'guardian' => [
                'name' => $meta( CustomFields::MEMBER_GUARDIAN . '_name' ),
                'dni' => $meta( CustomFields::MEMBER_GUARDIAN . '_dni' ),
                'phone' => $meta( CustomFields::MEMBER_GUARDIAN . '_phone' ),
                'email' => $meta( CustomFields::MEMBER_GUARDIAN . '_email' ),
            ],
            'charge_method' => ChargeMethod::stored( $user_id ),
        ];
    }

    /**
     * Botón «Editar datos» y su formulario, plegado salvo si vuelve con errores.
     *
     * @param   int $user_id Socio.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function render( int $user_id ): void {
        if ( false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            return;
        }

        $state = $this->take_state( $user_id );
        $values = $state['data'] ?? self::current( $user_id );
        $errors = $state['errors'] ?? [];

        $field = function ( string $key, string $label, string $input, string $help = '' ) use ( $errors ): void {
            printf(
                '<tr><th scope="row"><label for="sulayr-data-%1$s">%2$s</label></th><td>%3$s%4$s%5$s</td></tr>',
                esc_attr( str_replace( '_', '-', $key ) ),
                esc_html( $label ),
                $input, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapado al construirlo.
                isset( $errors[ $key ] ) ? '<p class="sulayr-join-error">' . esc_html( $errors[ $key ] ) . '</p>' : '',
                '' !== $help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
            );
        };
        $text = function ( string $key, string $value, string $type = 'text', string $name = '' ): string {
            return sprintf(
                '<input type="%1$s" id="sulayr-data-%2$s" name="%3$s" value="%4$s" class="regular-text">',
                esc_attr( $type ),
                esc_attr( str_replace( '_', '-', $key ) ),
                esc_attr( '' !== $name ? $name : 'data[' . $key . ']' ),
                esc_attr( $value )
            );
        };
        $select = function ( string $key, string $value, array $options, string $empty = '' ) : string {
            $html = sprintf( '<select id="sulayr-data-%1$s" name="data[%2$s]">', esc_attr( str_replace( '_', '-', $key ) ), esc_attr( $key ) );
            if ( '' !== $empty ) {
                $html .= sprintf( '<option value="">%s</option>', esc_html( $empty ) );
            }
            foreach ( $options as $option => $label ) {
                $html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $option ), selected( $value, (string) $option, false ), esc_html( $label ) );
            }

            return $html . '</select>';
        };

        printf( '<details id="datos" class="sulayr-data-edit"%s><summary>%s</summary>', empty( $errors ) ? '' : ' open', esc_html__( 'Editar datos', SULAYR_TEXTDOMAIN ) );
        if ( ! empty( $errors ) ) {
            echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Revisa los datos marcados. No se ha guardado nada.', SULAYR_TEXTDOMAIN ) . '</p></div>';
        }
        printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
        wp_nonce_field( self::ACTION . '_' . $user_id );
        printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="user_id" value="%d">', esc_attr( self::ACTION ), $user_id );

        echo '<table class="form-table" role="presentation"><tbody>';
        $field( 'first_name', __( 'Nombre', SULAYR_TEXTDOMAIN ), $text( 'first_name', $values['first_name'] ) );
        $field( 'last_name', __( 'Apellidos', SULAYR_TEXTDOMAIN ), $text( 'last_name', $values['last_name'] ) );
        $field( 'email', __( 'Email', SULAYR_TEXTDOMAIN ), $text( 'email', $values['email'], 'email' ), __( 'Es el email de acceso en las dos webs (club y reservas). El cambio es inmediato y WordPress avisa a la dirección anterior.', SULAYR_TEXTDOMAIN ) );
        $field( 'dni', __( 'DNI/NIE', SULAYR_TEXTDOMAIN ), $text( 'dni', $values['dni'] ) );
        $field( 'birth_date', __( 'Fecha de nacimiento', SULAYR_TEXTDOMAIN ), $text( 'birth_date', $values['birth_date'], 'date' ) );
        $field( 'sex', __( 'Sexo', SULAYR_TEXTDOMAIN ), $select( 'sex', $values['sex'], MemberFields::sexes(), __( '— Elige —', SULAYR_TEXTDOMAIN ) ), __( 'Se usa en el ranking interno, que se recalcula al guardar.', SULAYR_TEXTDOMAIN ) );
        $field( 'phone', __( 'Teléfono', SULAYR_TEXTDOMAIN ), $text( 'phone', $values['phone'], 'tel' ) );
        $field( 'tshirt', __( 'Talla de camiseta', SULAYR_TEXTDOMAIN ), $select( 'tshirt', $values['tshirt'], array_combine( MemberFields::TSHIRT_SIZES, MemberFields::TSHIRT_SIZES ), __( '— Sin indicar —', SULAYR_TEXTDOMAIN ) ) );
        $field( 'charge_method', __( 'Medio de cobro', SULAYR_TEXTDOMAIN ), $select( 'charge_method', $values['charge_method'], ChargeMethod::choices(), sprintf( __( 'Según el ajuste del club (%s)', SULAYR_TEXTDOMAIN ), ChargeMethod::label( ChargeMethod::default_method() ) ) ) );
        echo '<tr><th colspan="2"><strong>' . esc_html__( 'Tutor (obligatorio si es menor)', SULAYR_TEXTDOMAIN ) . '</strong></th></tr>';
        $field( 'guardian_name', __( 'Nombre del tutor', SULAYR_TEXTDOMAIN ), $text( 'guardian_name', $values['guardian']['name'], 'text', 'data[guardian][name]' ) );
        $field( 'guardian_dni', __( 'DNI/NIE del tutor', SULAYR_TEXTDOMAIN ), $text( 'guardian_dni', $values['guardian']['dni'], 'text', 'data[guardian][dni]' ) );
        $field( 'guardian_phone', __( 'Teléfono del tutor', SULAYR_TEXTDOMAIN ), $text( 'guardian_phone', $values['guardian']['phone'], 'tel', 'data[guardian][phone]' ) );
        $field( 'guardian_email', __( 'Email del tutor', SULAYR_TEXTDOMAIN ), $text( 'guardian_email', $values['guardian']['email'], 'email', 'data[guardian][email]' ) );
        echo '</tbody></table>';
        printf( '<p><button type="submit" class="button button-primary">%s</button></p></form></details>', esc_html__( 'Guardar datos', SULAYR_TEXTDOMAIN ) );
    }

    /**
     * Guarda los datos (G14 a G17).
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function handle(): void {
        $user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
        check_admin_referer( self::ACTION . '_' . $user_id );
        if ( false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', SULAYR_TEXTDOMAIN ), 403 );
        }
        $user = get_userdata( $user_id );
        if ( false === $user || false === in_array( 'athlete', (array) $user->roles, true ) ) {
            $this->back( $user_id, 'error', __( 'Socio no encontrado.', SULAYR_TEXTDOMAIN ) );
        }

        $parsed = self::validate( $user_id, (array) wp_unslash( $_POST['data'] ?? [] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validate() limpia cada campo.
        if ( ! empty( $parsed['errors'] ) ) {
            set_transient( self::STATE_TRANSIENT . get_current_user_id(), [ 'user_id' => $user_id, 'data' => $parsed['data'], 'errors' => $parsed['errors'] ], 5 * MINUTE_IN_SECONDS );
            RequestsPage::set_notice( 'error', __( 'Revisa los datos marcados. No se ha guardado nada.', SULAYR_TEXTDOMAIN ) );
            wp_safe_redirect( MembersMenu::member_url( $user_id ) . '#datos' );
            exit;
        }

        $old_method = ChargeMethod::stored( $user_id );
        $changed = MemberLog::with_note( __( 'Editado desde la ficha', SULAYR_TEXTDOMAIN ), function () use ( $user_id, $parsed ): int {
            return self::save( $user_id, $parsed['data'] );
        } );

        if ( 0 === $changed ) {
            $this->back( $user_id, 'info', __( 'No has cambiado nada.', SULAYR_TEXTDOMAIN ) );
        }

        $text = __( 'Datos guardados.', SULAYR_TEXTDOMAIN );
        if ( ChargeMethod::TPV === $parsed['data']['charge_method'] && $old_method !== $parsed['data']['charge_method'] && null === PaymentCards::active( $user_id ) ) {
            $text .= ' ' . __( 'Este socio no tiene tarjeta guardada: no se le podrá cobrar con tarjeta hasta que la guarde desde Mis recibos.', SULAYR_TEXTDOMAIN );
            $this->back( $user_id, 'warning', $text );
        }
        $this->back( $user_id, 'success', $text );
    }

    /**
     * Lee y valida lo enviado con las reglas del alta (G14).
     *
     * @param   int   $user_id Socio.
     * @param   array $input   Campos sin barras.
     * @return 	array{data: array, errors: array<string, string>}
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function validate( int $user_id, array $input ): array {
        $text = function ( $value, int $max = 100 ): string {
            return substr( sanitize_text_field( Identity::clean( (string) $value ) ), 0, $max );
        };
        $current = self::current( $user_id );
        $guardian = (array) ( $input['guardian'] ?? [] );

        $data = [
            'first_name' => $text( $input['first_name'] ?? '' ),
            'last_name' => $text( $input['last_name'] ?? '' ),
            'email' => Identity::normalize_email( (string) ( $input['email'] ?? '' ) ),
            'dni' => Identity::normalize_dni( (string) ( $input['dni'] ?? '' ) ),
            'birth_date' => $text( $input['birth_date'] ?? '', 10 ),
            'sex' => $text( $input['sex'] ?? '', 1 ),
            'phone' => $text( $input['phone'] ?? '', 30 ),
            'tshirt' => $text( $input['tshirt'] ?? '', 5 ),
            'guardian' => [
                'name' => substr( $text( $guardian['name'] ?? '', 150 ), 0, 150 ),
                'dni' => Identity::normalize_dni( (string) ( $guardian['dni'] ?? '' ) ),
                'phone' => $text( $guardian['phone'] ?? '', 30 ),
                'email' => Identity::normalize_email( (string) ( $guardian['email'] ?? '' ) ),
            ],
            'charge_method' => sanitize_key( (string) ( $input['charge_method'] ?? '' ) ),
        ];

        $errors = [];
        if ( '' === $data['first_name'] ) {
            $errors['first_name'] = __( 'Escribe el nombre.', SULAYR_TEXTDOMAIN );
        }
        if ( '' === $data['last_name'] ) {
            $errors['last_name'] = __( 'Escribe los apellidos.', SULAYR_TEXTDOMAIN );
        }

        if ( '' === $data['email'] || false === is_email( $data['email'] ) ) {
            $errors['email'] = __( 'Escribe un email válido.', SULAYR_TEXTDOMAIN );
        } else {
            $owner = email_exists( $data['email'] );
            if ( false !== $owner && (int) $owner !== $user_id ) {
                $errors['email'] = sprintf( __( 'Ese email ya es de otra cuenta de la red: %s.', SULAYR_TEXTDOMAIN ), self::account_label( (int) $owner ) );
            }
        }

        if ( '' === $data['dni'] ) {
            if ( '' !== $current['dni'] ) {
                $errors['dni'] = __( 'El DNI no se puede quitar: corrígelo si está mal.', SULAYR_TEXTDOMAIN );
            }
        } elseif ( false === Identity::is_valid_dni( $data['dni'] ) ) {
            $errors['dni'] = __( 'El DNI o NIE no es válido: revisa los números y la letra.', SULAYR_TEXTDOMAIN );
        } else {
            $others = array_diff( array_keys( DuplicateFinder::find( '', $data['dni'] ) ), [ $user_id ] );
            if ( ! empty( $others ) ) {
                $errors['dni'] = sprintf( __( 'Ese DNI ya es de otra cuenta de la red: %s.', SULAYR_TEXTDOMAIN ), self::account_label( (int) reset( $others ) ) );
            }
        }

        $today = current_time( 'Y-m-d' );
        if ( '' === $data['birth_date'] ) {
            if ( '' !== $current['birth_date'] ) {
                $errors['birth_date'] = __( 'La fecha de nacimiento no se puede quitar: corrígela si está mal.', SULAYR_TEXTDOMAIN );
            }
        } elseif ( false === JoinForm::is_date( $data['birth_date'] ) || $data['birth_date'] >= $today || $data['birth_date'] < '1900-01-01' ) {
            $errors['birth_date'] = __( 'Escribe una fecha de nacimiento válida.', SULAYR_TEXTDOMAIN );
        }

        if ( false === array_key_exists( $data['sex'], MemberFields::sexes() ) ) {
            $data['sex'] = '';
            $errors['sex'] = __( 'Elige el sexo.', SULAYR_TEXTDOMAIN );
        }

        if ( '' !== $data['phone'] && false === JoinForm::is_valid_phone( $data['phone'] ) ) {
            $errors['phone'] = __( 'Escribe un teléfono válido.', SULAYR_TEXTDOMAIN );
        }

        if ( '' !== $data['tshirt'] && false === in_array( $data['tshirt'], MemberFields::TSHIRT_SIZES, true ) ) {
            $data['tshirt'] = '';
        }

        if ( '' !== $data['charge_method'] && false === isset( ChargeMethod::choices()[ $data['charge_method'] ] ) ) {
            $data['charge_method'] = '';
        }

        // Tutor: obligatorio si es menor hoy; si se escribe algo, tiene que valer.
        $minor = '' !== $data['birth_date'] && ! isset( $errors['birth_date'] ) && JoinForm::is_minor( $data['birth_date'], $today );
        $g = $data['guardian'];
        if ( $minor && '' === $g['name'] ) {
            $errors['guardian_name'] = __( 'Escribe el nombre del tutor.', SULAYR_TEXTDOMAIN );
        }
        if ( ( $minor || '' !== $g['dni'] ) && false === Identity::is_valid_dni( $g['dni'] ) ) {
            $errors['guardian_dni'] = __( 'El DNI o NIE del tutor no es válido.', SULAYR_TEXTDOMAIN );
        }
        if ( ( $minor || '' !== $g['phone'] ) && false === JoinForm::is_valid_phone( $g['phone'] ) ) {
            $errors['guardian_phone'] = __( 'Escribe el teléfono del tutor.', SULAYR_TEXTDOMAIN );
        }
        if ( ( $minor || '' !== $g['email'] ) && ( '' === $g['email'] || false === is_email( $g['email'] ) ) ) {
            $errors['guardian_email'] = __( 'Escribe el email del tutor.', SULAYR_TEXTDOMAIN );
        }

        return [ 'data' => $data, 'errors' => $errors ];
    }

    /**
     * Escribe solo lo que ha cambiado (G17).
     *
     * @param   int   $user_id Socio.
     * @param   array $data    Datos validados.
     * @return 	int Campos cambiados.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function save( int $user_id, array $data ): int {
        $changed = 0;
        $user = get_userdata( $user_id );

        if ( false !== $user && strtolower( (string) $user->user_email ) !== $data['email'] ) {
            $old = (string) $user->user_email;
            // wp_update_user() avisa a la dirección anterior (send_email_change_email) (G15).
            $result = wp_update_user( [ 'ID' => $user_id, 'user_email' => $data['email'] ] );
            if ( false === is_wp_error( $result ) ) {
                $changed++;
                if ( strtolower( (string) get_user_meta( $user_id, 'billing_email', true ) ) === strtolower( $old ) ) {
                    update_user_meta( $user_id, 'billing_email', $data['email'] );
                }
            }
        }

        $meta = [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            CustomFields::USER_PROFILE_DNI => $data['dni'],
            CustomFields::USER_PROFILE_BIRTH => '' !== $data['birth_date'] ? MemberDates::iso_to_acf( $data['birth_date'] ) : '',
            CustomFields::MEMBER_SEX => $data['sex'],
            CustomFields::USER_PROFILE_PHONE => $data['phone'],
            CustomFields::MEMBER_TSHIRT_SIZE => $data['tshirt'],
            CustomFields::MEMBER_GUARDIAN . '_name' => $data['guardian']['name'],
            CustomFields::MEMBER_GUARDIAN . '_dni' => $data['guardian']['dni'],
            CustomFields::MEMBER_GUARDIAN . '_phone' => $data['guardian']['phone'],
            CustomFields::MEMBER_GUARDIAN . '_email' => $data['guardian']['email'],
            ChargeMethod::META => $data['charge_method'],
        ];
        foreach ( $meta as $key => $value ) {
            $stored = (string) get_user_meta( $user_id, $key, true );
            if ( $stored === $value ) {
                continue;
            }
            if ( '' === $value ) {
                delete_user_meta( $user_id, $key );
            } else {
                update_user_meta( $user_id, $key, $value );
            }
            $changed++;
        }

        if ( $changed > 0 ) {
            clean_user_cache( $user_id );
        }

        return $changed;
    }

    /**
     * «#ID Nombre (email)» de otra cuenta, para los errores de duplicado.
     *
     * @param   int $user_id Cuenta.
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function account_label( int $user_id ): string {
        $user = get_userdata( $user_id );
        if ( false === $user ) {
            return '#' . $user_id;
        }

        $name = trim( $user->first_name . ' ' . $user->last_name ) ?: $user->display_name;

        return sprintf( '#%d %s (%s)', $user_id, $name, $user->user_email );
    }

    /**
     * Estado guardado tras un error, solo si es de este socio.
     *
     * @param   int $user_id Socio.
     * @return 	array
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function take_state( int $user_id ): array {
        $key = self::STATE_TRANSIENT . get_current_user_id();
        $state = get_transient( $key );
        if ( false === is_array( $state ) || (int) ( $state['user_id'] ?? 0 ) !== $user_id ) {
            return [];
        }
        delete_transient( $key );

        return $state;
    }

    /**
     * Vuelve a la ficha con un aviso.
     *
     * @param   int    $user_id Socio.
     * @param   string $type    Tipo de aviso.
     * @param   string $text    Texto.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function back( int $user_id, string $type, string $text ): void {
        RequestsPage::set_notice( $type, $text );
        wp_safe_redirect( MembersMenu::member_url( $user_id ) . '#datos' );
        exit;
    }
}

<?php
namespace ClubTriatlonSulayr\Modules\Members\Lifecycle;

use ClubTriatlonSulayr\Modules\Members\Join\Identity;
use ClubTriatlonSulayr\Modules\Members\Join\MemberMailer;
use ClubTriatlonSulayr\Modules\Members\MemberLog;
use ClubTriatlonSulayr\Services\HelperService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Mi cuenta → Detalles de la cuenta para deportistas (spec 22, G18 a G20).
 *
 * - El email no cambia al guardar: se envía un enlace de un solo uso, válido
 *   24 horas, a la dirección nueva. Al abrirlo cambia y WordPress avisa a la
 *   antigua. Modelo: `Swimmers\EmailChangeService` de reservas.
 * - Nombre y apellidos son de solo lectura (D33): los cambia el club.
 *
 * Los usuarios que no son deportistas (clientes de la tienda) siguen con el
 * comportamiento normal de WooCommerce.
 */
class AccountDetails {

    /** Petición pendiente: email, hash del token y caducidad (marca de tiempo). */
    public const META = 'sulayr_email_change';

    public const TTL = DAY_IN_SECONDS;

    private const PARAM_CONFIRM = 'sulayr_email_confirmar';
    private const PARAM_USER = 'u';
    private const PARAM_RESULT = 'sulayr_email';
    private const ACTION_CANCEL = 'sulayr_email_cancel';

    /**
     * __construct()
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function __construct() {
        add_action( 'woocommerce_save_account_details_errors', [ $this, 'on_save' ], 99, 2 );
        add_action( 'template_redirect', [ $this, 'handle_link' ], 5 );
        add_action( 'woocommerce_before_edit_account_form', [ $this, 'render_notices' ] );
        add_action( 'woocommerce_before_customer_login_form', [ $this, 'render_result' ] );
        add_action( 'woocommerce_edit_account_form_end', [ $this, 'render_name_lock' ] );
    }

    /**
     * ¿Se aplica a este usuario? Solo a deportistas.
     *
     * @param   int $user_id Usuario.
     * @return 	bool
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function applies( int $user_id ): bool {
        $user = get_userdata( $user_id );

        return false !== $user && in_array( 'athlete', (array) $user->roles, true );
    }

    /**
     * Al guardar Detalles de la cuenta: repone el nombre y aparta el email nuevo (G18, G19).
     *
     * @param   \WP_Error $errors Errores.
     * @param   object    $user   Datos que WooCommerce va a guardar (por referencia).
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function on_save( $errors, $user ): void {
        $user_id = (int) ( $user->ID ?? 0 );
        if ( 0 === $user_id || false === self::applies( $user_id ) ) {
            return;
        }

        $current = get_userdata( $user_id );
        $user->first_name = (string) $current->first_name;
        $user->last_name = (string) $current->last_name;

        if ( false === isset( $user->user_email ) ) {
            return;
        }
        $new = Identity::normalize_email( (string) $user->user_email );
        $user->user_email = (string) $current->user_email;
        if ( '' === $new || strtolower( (string) $current->user_email ) === $new ) {
            return;
        }

        // Si algo ha fallado ya, WooCommerce no guarda: no se envía nada.
        if ( ( $errors instanceof \WP_Error && $errors->has_errors() ) || wc_notice_count( 'error' ) > 0 ) {
            return;
        }

        if ( self::request( $user_id, $new ) ) {
            // Si solo se ha pedido el cambio de email, sobra el «cambiado correctamente» de WooCommerce.
            $other_changes = '' !== (string) ( $_POST['password_1'] ?? '' ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce ya ha comprobado el nonce.
                || (string) $user->display_name !== (string) $current->display_name;
            if ( false === $other_changes ) {
                self::skip_success_notice();
            }
            wc_add_notice( sprintf(
                /* translators: %s: email nuevo. */
                __( 'Te hemos enviado un enlace a %s. Tu email cambiará cuando lo abras (caduca en 24 horas). Hasta entonces sigues entrando con el de siempre.', SULAYR_TEXTDOMAIN ),
                $new
            ), 'notice' );
        } else {
            $errors->add( 'sulayr_email', __( 'No hemos podido enviar el enlace de confirmación. Inténtalo de nuevo o escribe al club.', SULAYR_TEXTDOMAIN ) );
        }
    }

    /**
     * Quita el siguiente aviso «La información de cuenta se ha cambiado correctamente» de WooCommerce.
     *
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function skip_success_notice(): void {
        $text = __( 'Account details changed successfully.', 'woocommerce' );
        $filter = function ( $message ) use ( $text, &$filter ) {
            if ( $message !== $text ) {
                return $message;
            }
            remove_filter( 'woocommerce_add_success', $filter );

            return '';
        };
        add_filter( 'woocommerce_add_success', $filter );
    }

    /**
     * Guarda la petición y envía el enlace. Una nueva sustituye a la anterior.
     *
     * @param   int    $user_id Socio.
     * @param   string $email   Email nuevo.
     * @return 	bool Si se ha enviado.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function request( int $user_id, string $email ): bool {
        $token = wp_generate_password( 32, false, false );
        $expires = time() + self::TTL;
        update_user_meta( $user_id, self::META, [
            'email' => $email,
            'hash' => self::hash( $token ),
            'expires' => $expires,
        ] );

        $url = add_query_arg( [ self::PARAM_CONFIRM => $token, self::PARAM_USER => $user_id ], self::account_url() );
        $user = get_userdata( $user_id );

        $sent = MemberMailer::send( 'confirm', [ $email ], [
            'nombre' => '' !== (string) $user->first_name ? (string) $user->first_name : (string) HelperService::get_user_full_name( $user_id ),
            'email_nuevo' => $email,
            'enlace_html' => MemberMailer::button( $url, __( 'Confirmar mi email', SULAYR_TEXTDOMAIN ) ),
            'caduca' => wp_date( 'd/m/Y H:i', $expires ),
        ], true, $user_id );
        if ( false === $sent ) {
            delete_user_meta( $user_id, self::META );
        }

        return $sent;
    }

    /**
     * Petición pendiente y sin caducar, o null.
     *
     * @param   int $user_id Socio.
     * @return 	array{email: string, hash: string, expires: int}|null
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function pending( int $user_id ): ?array {
        $data = get_user_meta( $user_id, self::META, true );
        if ( false === is_array( $data ) || empty( $data['email'] ) || (int) ( $data['expires'] ?? 0 ) < time() ) {
            return null;
        }

        return $data;
    }

    /**
     * Aplica un token. Funciona sin haber iniciado sesión (G18).
     *
     * @param   int    $user_id Socio.
     * @param   string $token   Token del enlace.
     * @return 	string ok, caducado o en_uso.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function confirm( int $user_id, string $token ): string {
        $data = get_user_meta( $user_id, self::META, true );
        if ( false === is_array( $data ) || empty( $data['hash'] ) || false === hash_equals( (string) $data['hash'], self::hash( $token ) ) ) {
            return 'caducado';
        }
        if ( (int) $data['expires'] < time() ) {
            delete_user_meta( $user_id, self::META );

            return 'caducado';
        }

        $email = (string) $data['email'];
        $owner = email_exists( $email );
        if ( false !== $owner && (int) $owner !== $user_id ) {
            delete_user_meta( $user_id, self::META );

            return 'en_uso';
        }

        $old = (string) get_userdata( $user_id )->user_email;
        delete_user_meta( $user_id, self::META );
        $result = MemberLog::with_note( __( 'Confirmado por el socio desde Mi cuenta', SULAYR_TEXTDOMAIN ), function () use ( $user_id, $email ) {
            // wp_update_user() avisa a la dirección anterior (send_email_change_email).
            return wp_update_user( [ 'ID' => $user_id, 'user_email' => $email ] );
        } );
        if ( is_wp_error( $result ) ) {
            return 'caducado';
        }
        if ( strtolower( (string) get_user_meta( $user_id, 'billing_email', true ) ) === strtolower( $old ) ) {
            update_user_meta( $user_id, 'billing_email', $email );
        }

        return 'ok';
    }

    /**
     * Enlaces de confirmar y cancelar.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function handle_link(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- El token del enlace hace de nonce.
        if ( isset( $_GET[ self::PARAM_CONFIRM ], $_GET[ self::PARAM_USER ] ) ) {
            $result = self::confirm( absint( $_GET[ self::PARAM_USER ] ), sanitize_text_field( wp_unslash( $_GET[ self::PARAM_CONFIRM ] ) ) );
            wp_safe_redirect( add_query_arg( self::PARAM_RESULT, $result, self::account_url() ) );
            exit;
        }
        // phpcs:enable

        if ( isset( $_GET[ self::ACTION_CANCEL ] ) && is_user_logged_in() ) {
            check_admin_referer( self::ACTION_CANCEL );
            delete_user_meta( get_current_user_id(), self::META );
            wp_safe_redirect( add_query_arg( self::PARAM_RESULT, 'cancelado', self::account_url() ) );
            exit;
        }
    }

    /**
     * Resultado del enlace y petición pendiente, encima del formulario.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function render_notices(): void {
        $this->render_result();

        $user_id = get_current_user_id();
        $pending = self::applies( $user_id ) ? self::pending( $user_id ) : null;
        if ( null === $pending ) {
            return;
        }

        printf(
            '<div class="woocommerce-info">%s <a href="%s">%s</a></div>',
            esc_html( sprintf(
                /* translators: 1: email nuevo, 2: fecha y hora de caducidad. */
                __( 'Pendiente de confirmar: %1$s (el enlace caduca el %2$s).', SULAYR_TEXTDOMAIN ),
                $pending['email'],
                wp_date( 'd/m/Y H:i', (int) $pending['expires'] )
            ) ),
            esc_url( wp_nonce_url( add_query_arg( self::ACTION_CANCEL, 1, self::account_url() ), self::ACTION_CANCEL ) ),
            esc_html__( 'Cancelar', SULAYR_TEXTDOMAIN )
        );
    }

    /**
     * Mensaje tras abrir el enlace (también en el formulario de acceso).
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function render_result(): void {
        $result = sanitize_key( wp_unslash( $_GET[ self::PARAM_RESULT ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo un mensaje.
        $messages = [
            'ok' => [ 'woocommerce-message', __( 'Email confirmado. Desde ahora entras con tu email nuevo, también en reservas.', SULAYR_TEXTDOMAIN ) ],
            'caducado' => [ 'woocommerce-error', __( 'El enlace no es válido o ha caducado. Vuelve a cambiar el email en Detalles de la cuenta para recibir otro.', SULAYR_TEXTDOMAIN ) ],
            'en_uso' => [ 'woocommerce-error', __( 'Ese email ya lo usa otra cuenta, así que no lo hemos cambiado. Escribe al club si crees que es un error.', SULAYR_TEXTDOMAIN ) ],
            'cancelado' => [ 'woocommerce-message', __( 'Cambio de email cancelado.', SULAYR_TEXTDOMAIN ) ],
        ];
        if ( isset( $messages[ $result ] ) ) {
            printf( '<div class="%s" role="alert">%s</div>', esc_attr( $messages[ $result ][0] ), esc_html( $messages[ $result ][1] ) );
        }
    }

    /**
     * Nombre y apellidos de solo lectura para deportistas (G19). El servidor los repone igualmente.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function render_name_lock(): void {
        if ( false === self::applies( get_current_user_id() ) ) {
            return;
        }

        $note = wp_json_encode( __( 'Para cambiar tu nombre, escribe al club.', SULAYR_TEXTDOMAIN ) );
        echo "<script>(function(){var n=" . $note . ";['account_first_name','account_last_name'].forEach(function(id){var f=document.getElementById(id);if(!f){return;}f.readOnly=true;f.setAttribute('aria-readonly','true');f.style.background='#F3F7FA';});var l=document.getElementById('account_last_name');if(l&&l.parentNode){var p=document.createElement('span');p.className='description sulayr-name-lock';p.textContent=n;p.style.display='block';l.parentNode.appendChild(p);}})();</script>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Texto codificado con wp_json_encode().
    }

    /**
     * URL de Detalles de la cuenta.
     *
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function account_url(): string {
        return wc_get_endpoint_url( 'edit-account', '', wc_get_page_permalink( 'myaccount' ) );
    }

    /**
     * Hash del token: en la base de datos no queda el token.
     *
     * @param   string $token Token.
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function hash( string $token ): string {
        return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
    }
}

<?php
namespace ClubTriatlonSulayr\Modules\Members\Admin;

use ClubTriatlonSulayr\Modules\Members\Lifecycle\MemberChanges;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\Receipts\Receipts;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Formularios de acción de las pantallas de Socios (spec 23, H3): apertura
 * con nonce, `action`, `do` y campos ocultos, botones con confirmación y los
 * campos de fecha efectiva (D25, D27 con H13).
 */
class AdminForms {

    /**
     * Abre un formulario por admin-post.php (sin cerrarlo).
     *
     * @param   string $action Acción de admin-post.
     * @param   string $nonce  Acción del nonce.
     * @param   array  $hidden Campos ocultos (incluido `do` si hace falta).
     * @param   string $class  Clase del formulario.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function open( string $action, string $nonce, array $hidden = [], string $class = '' ): void {
        printf( '<form method="post" action="%s" class="%s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $class ) );
        wp_nonce_field( $nonce );
        printf( '<input type="hidden" name="action" value="%s">', esc_attr( $action ) );
        foreach ( $hidden as $name => $value ) {
            printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( (string) $value ) );
        }
    }

    /**
     * Formulario de un solo botón.
     *
     * @param   string $action  Acción de admin-post.
     * @param   string $nonce   Acción del nonce.
     * @param   array  $hidden  Campos ocultos.
     * @param   string $label   Texto del botón.
     * @param   string $class   Clases del botón.
     * @param   string $confirm Pregunta de confirmación ('' = sin ella).
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function button( string $action, string $nonce, array $hidden, string $label, string $class = '', string $confirm = '' ): void {
        self::open( $action, $nonce, $hidden, 'sulayr-inline' );
        printf(
            '<button type="submit" class="button %s"%s>%s</button></form>',
            esc_attr( $class ),
            '' !== $confirm ? ' onclick="return confirm(\'' . esc_js( $confirm ) . '\');"' : '',
            esc_html( $label )
        );
    }

    /**
     * Campos de fecha efectiva: un mes (día 1) o al momento (D27).
     *
     * «Al momento» solo se puede elegir si el recibo del mes en curso no
     * tiene pagos; lo comprueba el sistema y lo dice, sin casilla de
     * confirmación (H13). El motivo sigue siendo obligatorio.
     *
     * @param   int    $user_id   Socio.
     * @param   string $min       Primer día permitido.
     * @param   bool   $immediate Ofrecer «al momento».
     * @param   string $default   Mes propuesto ('' = $min).
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function effective_fields( int $user_id, string $min, bool $immediate, string $default = '' ): void {
        $default = '' !== $default && $default >= $min ? $default : $min;
        echo '<fieldset class="sulayr-effective"><p>';
        printf(
            '<label><input type="radio" name="eff[mode]" value="fecha" checked> %1$s</label> <input type="month" name="eff[month]" min="%2$s" value="%3$s"> <span class="description">%4$s</span>',
            esc_html__( 'Desde el 1 de', SULAYR_TEXTDOMAIN ),
            esc_attr( substr( $min, 0, 7 ) ),
            esc_attr( substr( $default, 0, 7 ) ),
            esc_html( sprintf( __( '(propuesta con el plazo de aviso: %s)', SULAYR_TEXTDOMAIN ), MemberDates::show( MemberChanges::proposed_date() ) ) )
        );
        echo '</p>';
        if ( $immediate ) {
            $month = current_time( 'Y-m' );
            $paid = Receipts::has_payments( $user_id, $month );
            printf(
                '<p><label><input type="radio" name="eff[mode]" value="ahora"%1$s> %2$s</label> <span class="description">%3$s</span><br><label class="sulayr-indent">%4$s <input type="text" name="eff[reason]" class="regular-text"%1$s></label></p>',
                $paid ? ' disabled' : '',
                esc_html__( 'Al momento (hoy)', SULAYR_TEXTDOMAIN ),
                esc_html( $paid
                    ? sprintf( __( 'No disponible: el recibo de %s ya tiene pagos.', SULAYR_TEXTDOMAIN ), Receipts::month_label( $month ) )
                    : sprintf( __( 'El recibo de %s no tiene pagos: se puede aplicar hoy.', SULAYR_TEXTDOMAIN ), Receipts::month_label( $month ) ) ),
                esc_html__( 'Motivo', SULAYR_TEXTDOMAIN )
            );
        }
        echo '</fieldset>';
    }

    /**
     * Fecha elegida en los campos de fecha efectiva.
     *
     * @return 	array{date: string, reason: string}|\WP_Error date '' = al momento.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function read_effective() {
        $input = (array) wp_unslash( $_POST['eff'] ?? [] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce comprobado por quien llama; se limpia abajo.
        if ( 'ahora' === ( $input['mode'] ?? '' ) ) {
            $reason = sanitize_text_field( (string) ( $input['reason'] ?? '' ) );
            if ( '' === $reason ) {
                return new \WP_Error( 'sulayr_immediate', __( 'Para aplicarlo al momento, escribe el motivo.', SULAYR_TEXTDOMAIN ) );
            }
            return [ 'date' => '', 'reason' => $reason ];
        }

        $date = self::month_to_date( (string) ( $input['month'] ?? '' ) );
        if ( '' === $date ) {
            return new \WP_Error( 'sulayr_date', __( 'Elige el mes desde el que se aplica.', SULAYR_TEXTDOMAIN ) );
        }

        return [ 'date' => $date, 'reason' => '' ];
    }

    /**
     * AAAA-MM a Y-m-01, o '' si no es válido.
     *
     * @param   string $month Mes.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function month_to_date( string $month ): string {
        $month = sanitize_text_field( $month );

        return 1 === preg_match( '/^\d{4}-\d{2}$/', $month ) && MemberDates::is_first_of_month( $month . '-01' ) ? $month . '-01' : '';
    }
}

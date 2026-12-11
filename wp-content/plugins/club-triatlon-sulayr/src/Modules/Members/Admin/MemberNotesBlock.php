<?php
namespace ClubTriatlonSulayr\Modules\Members\Admin;

use ClubTriatlonSulayr\Modules\Members\MemberNotes;
use ClubTriatlonSulayr\Modules\Members\MemberRoles;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Bloque «Notas» de la ficha (spec 24, I7): añadir, editar, destacar y borrar.
 */
class MemberNotesBlock {

    private const ACTION = 'sulayr_member_note';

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
     * Notas del socio y formulario para añadir.
     *
     * @param   int $user_id Socio.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function render( int $user_id ): void {
        $hint = __( 'Solo datos de gestión (pagos, acuerdos, avisos). No escribas datos de salud, opiniones ni datos de terceros. El socio puede pedir verlas.', SULAYR_TEXTDOMAIN );
        echo '<h3 id="notas">' . esc_html__( 'Notas internas', SULAYR_TEXTDOMAIN ) . '</h3>';

        $notes = MemberNotes::for_user( $user_id );
        if ( empty( $notes ) ) {
            echo '<p class="description">' . esc_html__( 'Sin notas.', SULAYR_TEXTDOMAIN ) . '</p>';
        }
        foreach ( $notes as $note ) {
            $author = get_userdata( (int) $note->created_by );
            $editor = (int) $note->updated_by > 0 ? get_userdata( (int) $note->updated_by ) : false;
            $meta = sprintf( __( '%1$s · %2$s', SULAYR_TEXTDOMAIN ), date_i18n( 'd/m/Y H:i', strtotime( (string) $note->created_at ) ), false !== $author ? $author->display_name : '—' );
            if ( null !== $note->updated_at ) {
                $meta .= ' · ' . sprintf( __( 'editada el %1$s por %2$s', SULAYR_TEXTDOMAIN ), date_i18n( 'd/m/Y H:i', strtotime( (string) $note->updated_at ) ), false !== $editor ? $editor->display_name : '—' );
            }
            printf(
                '<div class="sulayr-note%1$s"><p class="sulayr-note-meta">%2$s%3$s</p><p class="sulayr-note-body">%4$s</p>',
                $note->pinned ? ' is-pinned' : '',
                $note->pinned ? '<span class="sulayr-flag sulayr-flag-warning">' . esc_html__( 'Destacada', SULAYR_TEXTDOMAIN ) . '</span> ' : '',
                esc_html( $meta ),
                nl2br( esc_html( (string) $note->body ) )
            );
            printf( '<details class="sulayr-note-edit"><summary>%s</summary>', esc_html__( 'Editar', SULAYR_TEXTDOMAIN ) );
            AdminForms::open( self::ACTION, self::ACTION . '_' . $user_id, [ 'user_id' => $user_id, 'note_id' => (int) $note->id, 'do' => 'editar' ] );
            $this->fields( (string) $note->body, (bool) $note->pinned, (int) $note->id, $hint );
            printf( '<p><button type="submit" class="button button-primary">%s</button></p></form>', esc_html__( 'Guardar nota', SULAYR_TEXTDOMAIN ) );
            AdminForms::button( self::ACTION, self::ACTION . '_' . $user_id, [ 'user_id' => $user_id, 'note_id' => (int) $note->id, 'do' => 'borrar' ], __( 'Borrar nota', SULAYR_TEXTDOMAIN ), 'button-link-delete', __( '¿Borrar esta nota? No se puede deshacer.', SULAYR_TEXTDOMAIN ) );
            echo '</details></div>';
        }

        printf( '<details class="sulayr-actions-box"><summary>%s</summary>', esc_html__( 'Añadir nota', SULAYR_TEXTDOMAIN ) );
        AdminForms::open( self::ACTION, self::ACTION . '_' . $user_id, [ 'user_id' => $user_id, 'do' => 'nueva' ] );
        $this->fields( '', false, 0, $hint );
        printf( '<p><button type="submit" class="button button-primary">%s</button></p></form></details>', esc_html__( 'Añadir nota', SULAYR_TEXTDOMAIN ) );
    }

    /**
     * Texto, casilla de destacada y aviso.
     *
     * @param   string $body   Texto.
     * @param   bool   $pinned Destacada.
     * @param   int    $id     Nota (0 = nueva).
     * @param   string $hint   Aviso.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function fields( string $body, bool $pinned, int $id, string $hint ): void {
        printf(
            '<p><label for="sulayr-note-%1$d" class="screen-reader-text">%2$s</label><textarea id="sulayr-note-%1$d" name="body" rows="3" class="large-text" maxlength="%3$d" required>%4$s</textarea><span class="description">%5$s</span></p><p><label><input type="checkbox" name="pinned" value="1"%6$s> %7$s</label></p>',
            $id,
            esc_html__( 'Nota', SULAYR_TEXTDOMAIN ),
            MemberNotes::MAX_LENGTH,
            esc_textarea( $body ),
            esc_html( $hint ),
            checked( $pinned, true, false ),
            esc_html__( 'Destacada: sale arriba de la ficha y como aviso en el listado (solo una por socio).', SULAYR_TEXTDOMAIN )
        );
    }

    /**
     * Añadir, editar o borrar.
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

        $note_id = isset( $_POST['note_id'] ) ? absint( $_POST['note_id'] ) : 0;
        if ( $note_id > 0 ) {
            $note = MemberNotes::get( $note_id );
            if ( null === $note || (int) $note->user_id !== $user_id ) {
                $this->back( $user_id, 'error', __( 'Nota no encontrada.', SULAYR_TEXTDOMAIN ) );
            }
        }
        $body = (string) wp_unslash( $_POST['body'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- MemberNotes limpia el texto.
        $pinned = ! empty( $_POST['pinned'] );

        switch ( sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ) ) {
            case 'nueva':
                $result = MemberNotes::add( $user_id, $body, $pinned );
                $done = __( 'Nota añadida.', SULAYR_TEXTDOMAIN );
                break;
            case 'editar':
                $result = MemberNotes::update( $note_id, $body, $pinned );
                $done = __( 'Nota guardada.', SULAYR_TEXTDOMAIN );
                break;
            case 'borrar':
                $result = MemberNotes::delete( $note_id );
                $done = __( 'Nota borrada.', SULAYR_TEXTDOMAIN );
                break;
            default:
                $result = new \WP_Error( 'sulayr_note', __( 'Acción desconocida.', SULAYR_TEXTDOMAIN ) );
                $done = '';
        }

        $this->back( $user_id, is_wp_error( $result ) ? 'error' : 'success', is_wp_error( $result ) ? $result->get_error_message() : $done );
    }

    /**
     * Vuelve a las notas de la ficha con el aviso.
     *
     * @param   int    $user_id Socio.
     * @param   string $type    success o error.
     * @param   string $text    Aviso.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function back( int $user_id, string $type, string $text ): void {
        RequestsPage::set_notice( $type, $text );
        wp_safe_redirect( MembersMenu::member_url( $user_id ) . '#notas' );
        exit;
    }
}

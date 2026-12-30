<?php
namespace ClubTriatlonSulayr\Modules\Members\Documents;

use ClubTriatlonSulayr\Modules\Documents\DocumentsAccountEndpoint;
use ClubTriatlonSulayr\Modules\Members\Admin\AdminForms;
use ClubTriatlonSulayr\Modules\Members\Admin\MembersMenu;
use ClubTriatlonSulayr\Modules\Members\Admin\RequestsPage;
use ClubTriatlonSulayr\Modules\Members\MemberRoles;
use ClubTriatlonSulayr\Services\UserService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * «Documentos del socio» in the member page (SPEC-DOCUMENTOS §14.4).
 */
class MemberDocumentsBlock {

    private const DELETE_ACTION = 'sulayr_member_document_delete';

    /**
     * __construct()
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function __construct() {
        // Before UserService sends athletes to Mi cuenta (admin_init, 10) and before admin-post.php dies with an empty page.
        add_action( 'admin_init', [ $this, 'explain_denied' ], 1 );
        add_action( 'admin_post_' . MemberDocuments::VIEW_ACTION, [ $this, 'handle_view' ] );
        add_action( 'admin_post_' . self::DELETE_ACTION, [ $this, 'handle_delete' ] );
    }

    /**
     * Tells whoever cannot use these links why, instead of the empty error
     * page of admin-post.php. The answer never says if the document exists.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function explain_denied(): void {
        global $pagenow;

        $action = is_string( $_REQUEST['action'] ?? null ) ? sanitize_key( $_REQUEST['action'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput -- Only decides if the notice is shown.
        if ( 'admin-post.php' !== $pagenow || false === in_array( $action, [ MemberDocuments::VIEW_ACTION, self::DELETE_ACTION ], true ) || current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            return;
        }

        nocache_headers();
        if ( is_user_logged_in() ) {
            wp_die(
                esc_html__( 'No tienes permiso para ver este documento. Solo pueden abrirlo el socio que lo subió, desde Mi cuenta → Documentos, y los gestores del club.', SULAYR_TEXTDOMAIN ),
                esc_html__( 'Documento privado', SULAYR_TEXTDOMAIN ),
                [ 'response' => 403, 'link_url' => esc_url( UserService::account_url() ), 'link_text' => esc_html__( 'Ir a Mi cuenta', SULAYR_TEXTDOMAIN ) ]
            );
        }

        // After logging in, a manager goes back to the document.
        $id = absint( $_GET['document_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only builds the return link.
        $back = MemberDocuments::VIEW_ACTION === $action && $id > 0 ? self::view_url( $id ) : admin_url();
        wp_die(
            esc_html__( 'Este documento es privado. Inicia sesión con tu cuenta del club para verlo.', SULAYR_TEXTDOMAIN ),
            esc_html__( 'Documento privado', SULAYR_TEXTDOMAIN ),
            [ 'response' => 403, 'link_url' => esc_url( wp_login_url( $back ) ), 'link_text' => esc_html__( 'Iniciar sesión', SULAYR_TEXTDOMAIN ) ]
        );
    }

    /**
     * URL that opens a document for a manager.
     *
     * @param   int $id Document.
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function view_url( int $id ): string {
        return add_query_arg( [ 'action' => MemberDocuments::VIEW_ACTION, 'document_id' => $id ], admin_url( 'admin-post.php' ) );
    }

    /**
     * Table of documents.
     *
     * @param   int $user_id Member.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function render( int $user_id ): void {
        echo '<p class="description">' . esc_html__( 'Los sube el socio desde Mi cuenta → Documentos. Solo los veis los gestores de socios y él. Pueden tener datos de salud: no los descargues ni los reenvíes si no hace falta.', SULAYR_TEXTDOMAIN ) . '</p>';

        $documents = MemberDocuments::for_user( $user_id );
        if ( empty( $documents ) ) {
            echo '<p>' . esc_html__( 'El socio no ha subido ningún documento.', SULAYR_TEXTDOMAIN ) . '</p>';
            return;
        }

        printf( '<table class="widefat striped"><thead><tr><th>%s</th><th>%s</th><th>%s</th></tr></thead><tbody>', esc_html__( 'Documento', SULAYR_TEXTDOMAIN ), esc_html__( 'Detalles', SULAYR_TEXTDOMAIN ), esc_html__( 'Acciones', SULAYR_TEXTDOMAIN ) );
        foreach ( $documents as $document ) {
            printf(
                '<tr><td><strong>%1$s</strong></td><td>%2$s</td><td><a class="button" href="%3$s" target="_blank" rel="noopener">%4$s<span class="screen-reader-text"> %5$s</span></a> ',
                esc_html( (string) $document->title ),
                esc_html( MemberDocuments::describe( $document ) ),
                esc_url( self::view_url( (int) $document->id ) ),
                esc_html__( 'Abrir', SULAYR_TEXTDOMAIN ),
                esc_html( sprintf( __( '%s (se abre en otra pestaña)', SULAYR_TEXTDOMAIN ), (string) $document->title ) )
            );
            AdminForms::button( self::DELETE_ACTION, self::DELETE_ACTION . '_' . (int) $document->id, [ 'document_id' => (int) $document->id ], __( 'Borrar', SULAYR_TEXTDOMAIN ), 'button-link-delete', __( '¿Borrar este documento del socio? No se puede deshacer.', SULAYR_TEXTDOMAIN ) );
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }

    /**
     * Sends the file.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function handle_view(): void {
        $document = $this->requested( absint( $_GET['document_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only; requested() checks the capability.
        $file = MemberDocuments::file( $document );
        if ( null === $file ) {
            wp_die( esc_html__( 'Falta el archivo de este documento.', SULAYR_TEXTDOMAIN ), 404 );
        }

        DocumentsAccountEndpoint::send_file( $file, MemberDocuments::filename( $document ) );
        exit;
    }

    /**
     * Deletes the document.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function handle_delete(): void {
        $id = absint( $_POST['document_id'] ?? 0 );
        check_admin_referer( self::DELETE_ACTION . '_' . $id );
        $document = $this->requested( $id );
        $deleted = MemberDocuments::delete( $id );

        RequestsPage::set_notice( $deleted ? 'success' : 'error', $deleted ? __( 'Documento borrado.', SULAYR_TEXTDOMAIN ) : __( 'No se ha podido borrar el documento.', SULAYR_TEXTDOMAIN ) );
        wp_safe_redirect( MembersMenu::member_url( (int) $document->user_id ) . '#s-documentos' );
        exit;
    }

    /**
     * The document, or the request ends here.
     *
     * @param   int $id Document.
     * @return 	object
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function requested( int $id ): object {
        if ( false === current_user_can( MemberRoles::MANAGE_MEMBERS ) ) {
            wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', SULAYR_TEXTDOMAIN ), 403 );
        }
        $document = MemberDocuments::get( $id );
        if ( null === $document ) {
            wp_die( esc_html__( 'Este documento ya no existe.', SULAYR_TEXTDOMAIN ), 404 );
        }

        return $document;
    }
}

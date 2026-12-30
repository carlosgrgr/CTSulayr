<?php
namespace ClubTriatlonSulayr\Modules\Members\Documents;

use ClubTriatlonSulayr\Modules\Documents\DocumentsAccountEndpoint;
use ClubTriatlonSulayr\Modules\Members\MemberConsents;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Services\DocumentService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * «Mis documentos» in Mi cuenta → Documentos (SPEC-DOCUMENTOS §14.3).
 *
 * /mi-cuenta/documentos/propio-{ID}/ opens a file. The forms post to the
 * section itself: athletes cannot use admin-post.php.
 */
class MemberDocumentsAccount {

    public const UPLOAD_ACTION = 'sulayr_member_document_upload';
    public const DELETE_ACTION = 'sulayr_member_document_delete';
    private const URL_PREFIX = 'propio-';

    private DocumentService $documents;

    /**
     * __construct()
     *
     * @param   DocumentService $documents Rules of the section.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function __construct( DocumentService $documents ) {
        $this->documents = $documents;

        // After DocumentsAccountEndpoint::guard_section() (3), which sends away whoever cannot enter.
        add_action( 'template_redirect', [ $this, 'handle' ], 4 );
        add_action( 'sulayr_documents_account_bottom', [ $this, 'render' ] );
    }

    /**
     * Download, upload and delete.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function handle(): void {
        global $wp;

        if ( false === is_account_page() || ! isset( $wp->query_vars[ DocumentService::ENDPOINT ] ) || false === $this->can_use( get_current_user_id() ) ) {
            return;
        }

        $user_id = get_current_user_id();
        $value = (string) $wp->query_vars[ DocumentService::ENDPOINT ];
        if ( 1 === preg_match( '/^' . self::URL_PREFIX . '(\d+)$/', $value, $match ) ) {
            $this->download( (int) $match[1], $user_id );
        }

        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
            return;
        }

        // Over post_max_size PHP drops the whole form, nonce included.
        if ( empty( $_POST ) && (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > 0 ) {
            $this->back( MemberDocuments::too_big(), '' );
        }

        if ( ! empty( $_POST[ self::UPLOAD_ACTION ] ) ) {
            check_admin_referer( self::UPLOAD_ACTION );
            $this->back( $this->upload( $user_id ), __( 'Documento subido. Solo lo veis tú y los gestores del club.', SULAYR_TEXTDOMAIN ) );
        }

        if ( ! empty( $_POST[ self::DELETE_ACTION ] ) ) {
            $id = absint( $_POST['document_id'] ?? 0 );
            check_admin_referer( self::DELETE_ACTION . '_' . $id );
            $document = MemberDocuments::get( $id );
            $deleted = null !== $document && (int) $document->user_id === $user_id && MemberDocuments::delete( $id );
            $this->back(
                $deleted ? $id : new \WP_Error( 'sulayr_member_document', __( 'No se ha podido borrar el documento.', SULAYR_TEXTDOMAIN ) ),
                __( 'Documento borrado.', SULAYR_TEXTDOMAIN )
            );
        }
    }

    /**
     * List and form.
     *
     * @param   int $user_id Member.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function render( $user_id ): void {
        $user_id = (int) $user_id;
        if ( false === $this->can_use( $user_id ) ) {
            return;
        }

        $documents = MemberDocuments::for_user( $user_id );
        $givers = MemberDocuments::consent_givers( $user_id );
        $guardian = MemberDocuments::guardian_name( $user_id );
        $is_full = count( $documents ) >= MemberDocuments::MAX_PER_MEMBER;
        $consent = wp_strip_all_tags( MemberConsents::text( MemberConsents::DOCUMENTS ), true );
        $privacy_url = get_privacy_policy_url();
        $privacy = str_replace( '{url_privacidad}', esc_url( '' !== $privacy_url ? $privacy_url : home_url( '/politica-de-privacidad/' ) ), (string) MemberSettings::get( 'documents_privacy_notice' ) );

        include SULAYR_TEMPLATE_DIR . '/parts/content-member-documents.php';
    }

    /**
     * URL that opens a document of the member.
     *
     * @param   int $id Document.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function url( int $id ): string {
        return wc_get_endpoint_url( DocumentService::ENDPOINT, self::URL_PREFIX . $id, wc_get_page_permalink( 'myaccount' ) );
    }

    /**
     * Only active athletes. Managers without the athlete role have nothing of their own here.
     *
     * @param   int $user_id User.
     * @return 	bool
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function can_use( int $user_id ): bool {
        $user = get_userdata( $user_id );

        return false !== $user && in_array( 'athlete', (array) $user->roles, true ) && $this->documents->is_active_athlete( $user_id );
    }

    /**
     * Validates the upload and stores it.
     *
     * @param   int $user_id Member.
     * @return 	int|\WP_Error
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function upload( int $user_id ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- Nonce checked in handle(); MemberDocuments cleans the title and reads the real type.
        $file = $_FILES['document'] ?? [];
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ( in_array( $error, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ) {
            return MemberDocuments::too_big();
        }
        if ( UPLOAD_ERR_OK !== $error || false === is_string( $file['tmp_name'] ?? null ) || false === is_uploaded_file( $file['tmp_name'] ) ) {
            return new \WP_Error( 'sulayr_member_document', __( 'No ha llegado el archivo. Elígelo y vuelve a intentarlo.', SULAYR_TEXTDOMAIN ) );
        }

        $title = is_string( $_POST['title'] ?? null ) ? wp_unslash( $_POST['title'] ) : '';
        $given_by = MemberConsents::BY_GUARDIAN === ( $_POST['given_by'] ?? '' ) ? MemberConsents::BY_GUARDIAN : MemberConsents::BY_MEMBER;

        return MemberDocuments::add( $user_id, $title, $file['tmp_name'], ! empty( $_POST['accepted'] ), $given_by );
        // phpcs:enable
    }

    /**
     * Sends the file of an own document. Same answer for a missing one and for somebody else's.
     *
     * @param   int $id      Document.
     * @param   int $user_id Member.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function download( int $id, int $user_id ): void {
        $document = MemberDocuments::get( $id );
        $file = null !== $document && (int) $document->user_id === $user_id ? MemberDocuments::file( $document ) : null;
        if ( null === $file ) {
            $this->back( new \WP_Error( 'sulayr_member_document', __( 'Este documento ya no está disponible.', SULAYR_TEXTDOMAIN ) ), '' );
        }

        DocumentsAccountEndpoint::send_file( $file, MemberDocuments::filename( $document ) );
        exit;
    }

    /**
     * Back to the section with a notice.
     *
     * @param   mixed  $result WP_Error, or anything else if it went well.
     * @param   string $done   Notice if it went well.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private function back( $result, string $done ): void {
        wc_add_notice( is_wp_error( $result ) ? $result->get_error_message() : $done, is_wp_error( $result ) ? 'error' : 'success' );
        wp_safe_redirect( $this->documents->section_url() );
        exit;
    }
}

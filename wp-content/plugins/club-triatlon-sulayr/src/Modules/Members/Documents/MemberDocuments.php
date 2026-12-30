<?php
namespace ClubTriatlonSulayr\Modules\Members\Documents;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Admin\MembersMenu;
use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;
use ClubTriatlonSulayr\Modules\Members\Join\MemberMailer;
use ClubTriatlonSulayr\Modules\Members\MemberConsents;
use ClubTriatlonSulayr\Modules\Members\MemberDates;
use ClubTriatlonSulayr\Modules\Members\MemberLog;
use ClubTriatlonSulayr\Modules\Members\MemberRoles;
use ClubTriatlonSulayr\Modules\Members\MemberSettings;
use ClubTriatlonSulayr\Services\HelperService;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Documents uploaded by a member (SPEC-DOCUMENTOS §14): rows, files and rules.
 *
 * Only the member and the member managers can see them. They may hold health
 * data, so they are neither posts nor attachments: the media library is open
 * to editors and shop managers. Titles never go to the log or to emails.
 */
class MemberDocuments {

    /** Folder inside uploads, without slashes. */
    public const DIRECTORY = 'sulayr-documentos-socios';

    /** admin-post.php action that opens a document for a manager. */
    public const VIEW_ACTION = 'sulayr_member_document_view';

    public const MAX_BYTES = 10 * MB_IN_BYTES;
    public const MAX_PER_MEMBER = 20;
    public const MAX_TITLE = 120;

    /** Under this age only the guardian can consent (art. 7 LOPDGDD). */
    private const CONSENT_AGE = 14;

    /** Real MIME type => extension of the stored file. */
    private const TYPES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    /**
     * __construct()
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function __construct() {
        // After UserService (10), which sends every athlete to Mi cuenta, managers included.
        add_filter( 'login_redirect', [ self::class, 'manager_login_redirect' ], 20, 3 );
        add_action( 'delete_user', [ self::class, 'delete_all' ] );
        add_action( 'wpmu_delete_user', [ self::class, 'delete_all' ] );
        add_action( 'sulayr_member_anonymize', [ self::class, 'delete_all' ] );
    }

    /**
     * A manager who logs in from the link of a document goes back to it.
     *
     * @param   string $redirect_to Destination so far.
     * @param   string $requested   Requested destination.
     * @param   mixed  $user        WP_User, or WP_Error if the login failed.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function manager_login_redirect( $redirect_to, $requested, $user ) {
        $is_document = 0 === strpos( (string) $requested, admin_url( 'admin-post.php?action=' . self::VIEW_ACTION . '&' ) );

        return $is_document && $user instanceof \WP_User && user_can( $user, MemberRoles::MANAGE_MEMBERS ) ? $requested : $redirect_to;
    }

    /**
     * Documents of a member, newest first.
     *
     * @param   int $user_id Member.
     * @return 	object[]
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function for_user( int $user_id ): array {
        global $wpdb;

        $table = self::table();

        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id DESC", $user_id ) ) ?: []; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table name.
    }

    /**
     * One document, or null.
     *
     * @param   int $id Document.
     * @return 	object|null
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function get( int $id ): ?object {
        global $wpdb;

        $table = self::table();

        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table name.
    }

    /**
     * Who can give the consent for this member.
     *
     * @param   int $user_id Member.
     * @return 	string[] BY_MEMBER and/or BY_GUARDIAN; empty if nobody can.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function consent_givers( int $user_id ): array {
        $givers = [];
        $birth = MemberDates::acf_to_iso( (string) get_user_meta( $user_id, CustomFields::USER_PROFILE_BIRTH, true ) );
        if ( '' === $birth || $birth <= wp_date( 'Y-m-d', strtotime( '-' . self::CONSENT_AGE . ' years' ) ) ) {
            $givers[] = MemberConsents::BY_MEMBER;
        }
        if ( '' !== self::guardian_name( $user_id ) ) {
            $givers[] = MemberConsents::BY_GUARDIAN;
        }

        return $givers;
    }

    /**
     * Name of the guardian, or ''.
     *
     * @param   int $user_id Member.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function guardian_name( int $user_id ): string {
        return trim( (string) get_user_meta( $user_id, CustomFields::MEMBER_GUARDIAN . '_name', true ) );
    }

    /**
     * Stores a document with its consent and tells the club.
     *
     * @param   int    $user_id  Member.
     * @param   string $title    Title.
     * @param   string $source   Path of the uploaded file. The caller checks that it is an upload.
     * @param   bool   $accepted Consent box ticked.
     * @param   string $given_by BY_MEMBER or BY_GUARDIAN.
     * @return 	int|\WP_Error Document ID.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function add( int $user_id, string $title, string $source, bool $accepted, string $given_by ) {
        global $wpdb;

        $title = mb_substr( trim( sanitize_text_field( $title ) ), 0, self::MAX_TITLE );
        if ( '' === $title ) {
            return new \WP_Error( 'sulayr_member_document', __( 'Escribe un título para el documento.', SULAYR_TEXTDOMAIN ) );
        }
        if ( false === $accepted ) {
            return new \WP_Error( 'sulayr_member_document', __( 'Marca la casilla de aceptación para subir el documento.', SULAYR_TEXTDOMAIN ) );
        }
        if ( false === in_array( $given_by, self::consent_givers( $user_id ), true ) ) {
            return new \WP_Error( 'sulayr_member_document', __( 'Por la edad del socio, tiene que aceptarlo su tutor. Si no está en tu ficha, escribe al club.', SULAYR_TEXTDOMAIN ) );
        }
        if ( count( self::for_user( $user_id ) ) >= self::MAX_PER_MEMBER ) {
            return new \WP_Error( 'sulayr_member_document', sprintf( __( 'Ya tienes %d documentos, el máximo. Borra alguno para subir otro.', SULAYR_TEXTDOMAIN ), self::MAX_PER_MEMBER ) );
        }

        $size = is_file( $source ) ? (int) filesize( $source ) : 0;
        if ( $size <= 0 ) {
            return new \WP_Error( 'sulayr_member_document', __( 'Elige un archivo que no esté vacío.', SULAYR_TEXTDOMAIN ) );
        }
        if ( $size > self::MAX_BYTES ) {
            return self::too_big();
        }
        $ext = self::TYPES[ self::real_type( $source ) ] ?? '';
        if ( '' === $ext ) {
            return new \WP_Error( 'sulayr_member_document', __( 'El archivo tiene que ser un PDF, JPG o PNG.', SULAYR_TEXTDOMAIN ) );
        }

        $failed = new \WP_Error( 'sulayr_member_document', __( 'No se ha podido guardar el documento. Inténtalo de nuevo y, si sigue igual, escribe al club.', SULAYR_TEXTDOMAIN ) );
        if ( false === self::ensure_protection() ) {
            error_log( '[sulayr-documentos] The folder of member documents cannot be protected.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return $failed;
        }
        $name = bin2hex( random_bytes( 20 ) ) . '.' . $ext;
        if ( false === copy( $source, self::base_path() . $name ) ) {
            return $failed;
        }
        chmod( self::base_path() . $name, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

        $inserted = $wpdb->insert( self::table(), [
            'user_id' => $user_id,
            'title' => $title,
            'file' => $name,
            'ext' => $ext,
            'size' => $size,
            'created_by' => get_current_user_id(),
            'created_at' => current_time( 'mysql' ),
        ], [ '%d', '%s', '%s', '%s', '%d', '%d', '%s' ] );
        if ( false === $inserted ) {
            wp_delete_file( self::base_path() . $name );
            return $failed;
        }

        $id = (int) $wpdb->insert_id;
        $consent_id = MemberConsents::record( MemberConsents::DOCUMENTS, true, $given_by, $user_id );
        if ( 0 === $consent_id ) {
            // Without proof of the consent the document cannot stay.
            wp_delete_file( self::base_path() . $name );
            $wpdb->delete( self::table(), [ 'id' => $id ], [ '%d' ] );
            return $failed;
        }
        $wpdb->update( self::table(), [ 'consent_id' => $consent_id ], [ 'id' => $id ], [ '%d' ], [ '%d' ] );
        MemberLog::record( $user_id, MemberLog::AREA_DOCUMENTS, __( 'Documento del socio', SULAYR_TEXTDOMAIN ), '', __( 'Subido', SULAYR_TEXTDOMAIN ), '#' . $id );

        MemberMailer::send( 'member_document', [ (string) MemberSettings::get( 'club_email' ) ], [
            'nombre' => (string) get_user_meta( $user_id, 'first_name', true ),
            'nombre_completo' => HelperService::get_user_full_name( $user_id ),
            'enlace_html' => MemberMailer::button( MembersMenu::member_url( $user_id ) . '#s-documentos', __( 'Ver sus documentos', SULAYR_TEXTDOMAIN ) ),
        ], true, $user_id );

        return $id;
    }

    /**
     * Error for a file over the limit.
     *
     * @return 	\WP_Error
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function too_big(): \WP_Error {
        return new \WP_Error( 'sulayr_member_document', sprintf( __( 'El archivo es demasiado grande. El máximo es %s.', SULAYR_TEXTDOMAIN ), size_format( self::max_upload_bytes() ) ) );
    }

    /**
     * Real limit: ours or the server's, whichever is lower.
     *
     * @return 	int
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function max_upload_bytes(): int {
        return (int) min( self::MAX_BYTES, wp_convert_hr_to_bytes( (string) ini_get( 'upload_max_filesize' ) ) ?: self::MAX_BYTES, wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) ) ?: self::MAX_BYTES );
    }

    /**
     * Deletes the file and its row. The row stays if the file cannot be deleted.
     *
     * @param   int    $id   Document.
     * @param   string $note Reason for the log.
     * @return 	bool
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function delete( int $id, string $note = '' ): bool {
        global $wpdb;

        $document = self::get( $id );
        if ( null === $document ) {
            return false;
        }

        $path = self::base_path() . basename( (string) $document->file );
        if ( is_file( $path ) ) {
            wp_delete_file( $path );
            clearstatcache( true, $path );
            if ( is_file( $path ) ) {
                error_log( sprintf( '[sulayr-documentos] The file of member document %d cannot be deleted.', $id ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                return false;
            }
        }
        $wpdb->delete( self::table(), [ 'id' => $id ], [ '%d' ] );
        MemberLog::record( (int) $document->user_id, MemberLog::AREA_DOCUMENTS, __( 'Documento del socio', SULAYR_TEXTDOMAIN ), '', __( 'Borrado', SULAYR_TEXTDOMAIN ), trim( '#' . $id . ' · ' . $note, ' ·' ) );

        return true;
    }

    /**
     * Deletes every document of a member (deleted or anonymised user).
     *
     * @param   int $user_id Member.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function delete_all( $user_id ): void {
        foreach ( self::for_user( (int) $user_id ) as $document ) {
            self::delete( (int) $document->id );
        }
    }

    /**
     * Deletes the documents of members who left more than the given months ago.
     * Without a known leaving date nothing is deleted.
     *
     * @param   int $months Months after leaving.
     * @return 	int Deleted documents.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function purge_former( int $months ): int {
        global $wpdb;

        $limit = ( new \DateTimeImmutable( current_time( 'Y-m-d' ) ) )->modify( '-' . max( 1, $months ) . ' months' )->format( 'Y-m-d' );
        $deleted = 0;
        foreach ( $wpdb->get_col( 'SELECT DISTINCT user_id FROM ' . self::table() ) as $user_id ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Own table name.
            $user_id = (int) $user_id;
            $left = (string) get_user_meta( $user_id, CustomFields::MEMBER_LEAVE_DATE, true );
            if ( CustomFields::STATUS_LEFT !== get_user_meta( $user_id, CustomFields::USER_PROFILE_ATHLETE_STATUS, true ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $left ) || $left > $limit ) {
                continue;
            }
            foreach ( self::for_user( $user_id ) as $document ) {
                $deleted += self::delete( (int) $document->id, __( 'Plazo tras la baja', SULAYR_TEXTDOMAIN ) ) ? 1 : 0;
            }
        }

        return $deleted;
    }

    /**
     * File ready to be sent, or null if it is missing.
     *
     * @param   object $document Row.
     * @return 	array{path: string, mime: string, size: int}|null
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function file( object $document ): ?array {
        $path = self::base_path() . basename( (string) $document->file );
        $mime = array_search( (string) $document->ext, self::TYPES, true );
        if ( false === $mime || false === is_file( $path ) || false === is_readable( $path ) ) {
            error_log( sprintf( '[sulayr-documentos] The file of member document %d is missing.', (int) $document->id ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return null;
        }

        return [ 'path' => $path, 'mime' => $mime, 'size' => (int) filesize( $path ) ];
    }

    /**
     * Name for the browser: ASCII title and real extension.
     *
     * @param   object $document Row.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function filename( object $document ): string {
        $name = trim( (string) preg_replace( '/[^A-Za-z0-9._-]/', '', sanitize_file_name( remove_accents( (string) $document->title ) ) ), '.-_' );

        return ( '' !== $name ? $name : 'documento' ) . '.' . $document->ext;
    }

    /**
     * «PDF · 1,2 MB · Subido el 30/12/2026».
     *
     * @param   object $document Row.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function describe( object $document ): string {
        $size = (int) $document->size;

        return implode( ' · ', [
            strtoupper( (string) $document->ext ),
            (string) size_format( $size, $size < KB_IN_BYTES ? 0 : 1 ),
            sprintf( __( 'Subido el %s', SULAYR_TEXTDOMAIN ), MemberDates::show( substr( (string) $document->created_at, 0, 10 ) ) ),
        ] );
    }

    /**
     * Private folder, with a trailing slash.
     *
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function base_path(): string {
        return trailingslashit( wp_get_upload_dir()['basedir'] ) . self::DIRECTORY . '/';
    }

    /**
     * Creates the folder and the .htaccess that closes it. No file is stored without it.
     *
     * @return 	bool
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function ensure_protection(): bool {
        $dir = self::base_path();
        if ( false === wp_mkdir_p( $dir ) ) {
            return false;
        }

        $files = [
            '.htaccess' => "# Private documents of the members. Only served by PHP.\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n",
            'index.html' => '',
        ];
        foreach ( $files as $name => $content ) {
            if ( false === file_exists( $dir . $name ) ) {
                file_put_contents( $dir . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            }
        }

        return is_file( $dir . '.htaccess' ) && filesize( $dir . '.htaccess' ) > 0;
    }

    /**
     * MIME type read from the content, never from the name.
     *
     * @param   string $path File.
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function real_type( string $path ): string {
        return function_exists( 'mime_content_type' ) ? (string) mime_content_type( $path ) : '';
    }

    /**
     * Table name.
     *
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function table(): string {
        return MembersSchema::table( MembersSchema::MEMBER_DOCUMENTS );
    }
}

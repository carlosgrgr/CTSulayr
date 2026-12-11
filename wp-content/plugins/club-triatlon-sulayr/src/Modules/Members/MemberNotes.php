<?php
namespace ClubTriatlonSulayr\Modules\Members;

use ClubTriatlonSulayr\Modules\Members\Database\MembersSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Notas internas del gestor sobre un socio (spec 24, I7; auditoría O4).
 *
 * Tabla propia y no el registro de cambios: una nota se puede corregir o
 * borrar (rectificación y supresión del RGPD). El registro solo guarda la
 * traza («Nota añadida / editada / borrada»), nunca el texto. Solo las ven
 * los gestores de socios; nunca salen en Mi cuenta.
 */
class MemberNotes {

    /** Largo máximo de una nota. */
    public const MAX_LENGTH = 2000;

    /**
     * Notas de un socio, la destacada primero y después las más recientes.
     *
     * @param   int $user_id Socio.
     * @return 	array<int, object>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function for_user( int $user_id ): array {
        global $wpdb;

        $table = self::table();

        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY pinned DESC, id DESC", $user_id ) ) ?: []; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla propio.
    }

    /**
     * Nota destacada de cada socio, en una consulta (listado).
     *
     * @return 	array<int, string> user_id => texto.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function pinned_all(): array {
        global $wpdb;

        $table = self::table();
        $out = [];
        foreach ( $wpdb->get_results( "SELECT user_id, body FROM {$table} WHERE pinned = 1" ) ?: [] as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- Nombre de tabla propio, sin datos de fuera.
            $out[ (int) $row->user_id ] = (string) $row->body;
        }

        return $out;
    }

    /**
     * Nota destacada de un socio.
     *
     * @param   int $user_id Socio.
     * @return 	object|null
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function pinned( int $user_id ): ?object {
        global $wpdb;

        $table = self::table();
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d AND pinned = 1 ORDER BY id DESC LIMIT 1", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla propio.

        return $row ?: null;
    }

    /**
     * Una nota.
     *
     * @param   int $id Nota.
     * @return 	object|null
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function get( int $id ): ?object {
        global $wpdb;

        $table = self::table();
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Nombre de tabla propio.

        return $row ?: null;
    }

    /**
     * Añade una nota.
     *
     * @param   int    $user_id Socio.
     * @param   string $body    Texto.
     * @param   bool   $pinned  Destacada.
     * @return 	int|\WP_Error
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function add( int $user_id, string $body, bool $pinned = false ) {
        global $wpdb;

        $body = self::clean( $body );
        if ( '' === $body ) {
            return new \WP_Error( 'sulayr_note_empty', __( 'Escribe la nota.', SULAYR_TEXTDOMAIN ) );
        }

        if ( $pinned ) {
            self::unpin_all( $user_id );
        }
        $wpdb->insert( self::table(), [
            'user_id' => $user_id,
            'body' => $body,
            'pinned' => $pinned ? 1 : 0,
            'created_by' => get_current_user_id(),
            'created_at' => current_time( 'mysql' ),
        ], [ '%d', '%s', '%d', '%d', '%s' ] );
        $id = (int) $wpdb->insert_id;
        MemberLog::record( $user_id, MemberLog::AREA_NOTES, __( 'Nota', SULAYR_TEXTDOMAIN ), '', $pinned ? __( 'Añadida y destacada', SULAYR_TEXTDOMAIN ) : __( 'Añadida', SULAYR_TEXTDOMAIN ), '#' . $id );

        return $id;
    }

    /**
     * Cambia el texto y si está destacada.
     *
     * @param   int    $id     Nota.
     * @param   string $body   Texto.
     * @param   bool   $pinned Destacada.
     * @return 	true|\WP_Error
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function update( int $id, string $body, bool $pinned ) {
        global $wpdb;

        $note = self::get( $id );
        if ( null === $note ) {
            return new \WP_Error( 'sulayr_note_missing', __( 'Nota no encontrada.', SULAYR_TEXTDOMAIN ) );
        }
        $body = self::clean( $body );
        if ( '' === $body ) {
            return new \WP_Error( 'sulayr_note_empty', __( 'Escribe la nota.', SULAYR_TEXTDOMAIN ) );
        }
        if ( $body === (string) $note->body && $pinned === (bool) $note->pinned ) {
            return true;
        }

        if ( $pinned && ! $note->pinned ) {
            self::unpin_all( (int) $note->user_id );
        }
        $wpdb->update( self::table(), [
            'body' => $body,
            'pinned' => $pinned ? 1 : 0,
            'updated_by' => get_current_user_id(),
            'updated_at' => current_time( 'mysql' ),
        ], [ 'id' => $id ], [ '%s', '%d', '%d', '%s' ], [ '%d' ] );

        $what = [];
        if ( $body !== (string) $note->body ) {
            $what[] = __( 'Editada', SULAYR_TEXTDOMAIN );
        }
        if ( $pinned !== (bool) $note->pinned ) {
            $what[] = $pinned ? __( 'destacada', SULAYR_TEXTDOMAIN ) : __( 'ya no destacada', SULAYR_TEXTDOMAIN );
        }
        MemberLog::record( (int) $note->user_id, MemberLog::AREA_NOTES, __( 'Nota', SULAYR_TEXTDOMAIN ), '', ucfirst( implode( ', ', $what ) ), '#' . $id );

        return true;
    }

    /**
     * Borra una nota.
     *
     * @param   int $id Nota.
     * @return 	true|\WP_Error
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function delete( int $id ) {
        global $wpdb;

        $note = self::get( $id );
        if ( null === $note ) {
            return new \WP_Error( 'sulayr_note_missing', __( 'Nota no encontrada.', SULAYR_TEXTDOMAIN ) );
        }
        $wpdb->delete( self::table(), [ 'id' => $id ], [ '%d' ] );
        MemberLog::record( (int) $note->user_id, MemberLog::AREA_NOTES, __( 'Nota', SULAYR_TEXTDOMAIN ), '', __( 'Borrada', SULAYR_TEXTDOMAIN ), '#' . $id );

        return true;
    }

    /**
     * Texto limpio y recortado.
     *
     * @param   string $body Texto.
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function clean( string $body ): string {
        return trim( mb_substr( sanitize_textarea_field( $body ), 0, self::MAX_LENGTH ) );
    }

    /**
     * Quita la marca de destacada a las notas de un socio.
     *
     * @param   int $user_id Socio.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function unpin_all( int $user_id ): void {
        global $wpdb;

        $wpdb->update( self::table(), [ 'pinned' => 0 ], [ 'user_id' => $user_id, 'pinned' => 1 ], [ '%d' ], [ '%d', '%d' ] );
    }

    /**
     * Tabla.
     *
     * @return 	string
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function table(): string {
        return MembersSchema::table( MembersSchema::NOTES );
    }
}

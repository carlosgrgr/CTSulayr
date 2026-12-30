<?php
namespace SulayrCompetition;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Change log of the calendar (K9). It only inserts: there is no method to edit or delete entries.
 */
class Log {

    public const COMPETITION = 'competition';
    public const MARK = 'mark';

    public const PER_PAGE = 50;

    /** Note added to every entry inside with_note(). */
    private static string $note = '';

    /**
     * @return mixed Whatever $callback returns.
     */
    public static function with_note( string $note, callable $callback ) {
        $previous = self::$note;
        self::$note = $note;
        try {
            return $callback();
        } finally {
            self::$note = $previous;
        }
    }

    /**
     * @param string $entity         COMPETITION, MARK or CoachLink::LOG_FIELD.
     * @param int    $entity_id      Row or post.
     * @param int    $competition_id Competition.
     * @param int    $user_id        Athlete (0 if it does not apply).
     * @param string $field          Field, or created / removed.
     * @param mixed  $old            Old value.
     * @param mixed  $new            New value.
     * @param string $note           Optional note.
     */
    public static function record( string $entity, int $entity_id, int $competition_id, int $user_id, string $field, $old, $new, string $note = '' ): void {
        global $wpdb;

        $wpdb->insert(
            Schema::table( Schema::LOG ),
            [
                'entity' => $entity,
                'entity_id' => $entity_id,
                'competition_id' => $competition_id,
                'user_id' => $user_id,
                'field' => substr( $field, 0, 64 ),
                'old_value' => self::to_text( $old ),
                'new_value' => self::to_text( $new ),
                'note' => mb_substr( implode( ' · ', array_filter( [ self::$note, $note ] ) ), 0, 255 ),
                'author_id' => get_current_user_id(),
                'created_at' => Clock::now(),
            ],
            [ '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s' ]
        );
    }

    /**
     * @param mixed $value
     */
    private static function to_text( $value ): string {
        return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
    }

    /**
     * @param array $filters competition_id, user_id, author_id and entity.
     * @param int   $page    From 1.
     * @return array{rows: object[], total: int} Newest first.
     */
    public static function query( array $filters, int $page = 1 ): array {
        global $wpdb;

        $table = Schema::table( Schema::LOG );
        $where = [ '1 = 1' ];
        $values = [];
        foreach ( [ 'competition_id', 'user_id', 'author_id' ] as $column ) {
            if ( ! empty( $filters[ $column ] ) ) {
                $where[] = "{$column} = %d";
                $values[] = (int) $filters[ $column ];
            }
        }
        if ( ! empty( $filters['entity'] ) ) {
            $where[] = 'entity = %s';
            $values[] = $filters['entity'];
        }
        $where = implode( ' AND ', $where );
        $values[] = self::PER_PAGE;
        $values[] = ( max( 1, $page ) - 1 ) * self::PER_PAGE;

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Own columns.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $values ) );
        $count = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
        $total = (int) $wpdb->get_var( count( $values ) > 2 ? $wpdb->prepare( $count, array_slice( $values, 0, -2 ) ) : $count );
        // phpcs:enable

        return [ 'rows' => $rows, 'total' => $total ];
    }

    /**
     * People in the log, for its filters.
     *
     * @param string $column user_id or author_id.
     * @return int[]
     */
    public static function people( string $column ): array {
        global $wpdb;

        $table = Schema::table( Schema::LOG );
        $column = 'author_id' === $column ? 'author_id' : 'user_id';

        return array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT {$column} FROM {$table} WHERE {$column} > 0" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }
}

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
     * @param string $entity         COMPETITION or MARK.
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
}

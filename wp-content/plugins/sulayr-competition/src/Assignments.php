<?php
namespace SulayrCompetition;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Changes that a manager makes in one save: each member gets a single email with all of theirs (K37 a).
 */
class Assignments {

    public const ADDED = 'added';
    public const CHANGED = 'changed';
    /** Only the note changes: no email. */
    public const NOTE = 'note';
    public const REMOVED = 'removed';
    /** The club removes it, and it belongs to the athlete again. */
    public const RETURNED = 'returned';

    /** @var array<int, array<int, array>> Member => changes. */
    private array $changes = [];

    private int $count = 0;

    /**
     * @return string Reason why it cannot be assigned, or ''.
     */
    public function assign( int $user_id, Competition $competition, string $type, string $priority, string $note ): string {
        $current = Marks::find( $competition->id, $user_id );
        $is_new = null === $current || Marks::ORIGIN_CLUB !== $current->origin;
        if ( $is_new && ( false === Roster::is_active( $user_id ) || false === $competition->is_published() || $competition->cancelled || false === Marks::is_open_season( $competition->season() ) ) ) {
            /* translators: 1: member, 2: competition. */
            return sprintf( __( 'No se puede asignar a %1$s «%2$s»: el socio está de baja, o la competición está cancelada o es de otra temporada.', 'sulayr-competition' ), Roster::name( $user_id ), $competition->name );
        }

        $this->note_change( $user_id, $competition, Marks::assign( $user_id, $competition, $type, $priority, $note ), $type, $priority, $note );

        return '';
    }

    public function unassign( object $mark, Competition $competition ): void {
        $this->note_change( (int) $mark->user_id, $competition, Marks::unassign( $mark ) );
    }

    /**
     * Sends the emails.
     *
     * @return int Marks that have changed.
     */
    public function finish(): int {
        foreach ( $this->changes as $user_id => $changes ) {
            $items = array_map( [ self::class, 'describe' ], $changes );
            Mailer::send( 'calendar_assigned', $user_id, [ 'cambios_html' => '<ul><li>' . implode( '</li><li>', $items ) . '</li></ul>' ] );
        }
        $this->changes = [];

        return $this->count;
    }

    private function note_change( int $user_id, Competition $competition, string $change, string $type = '', string $priority = '', string $note = '' ): void {
        if ( '' === $change ) {
            return;
        }
        $this->count++;
        if ( self::NOTE !== $change ) {
            $this->changes[ $user_id ][] = [ 'change' => $change, 'competition' => $competition, 'type' => Marks::clean_type( $type ), 'priority' => Marks::clean_priority( $priority ), 'note' => $note ];
        }
    }

    /**
     * A change in one line of HTML.
     */
    private static function describe( array $change ): string {
        $titles = [
            self::ADDED => __( 'añadida', 'sulayr-competition' ),
            self::CHANGED => __( 'cambiada', 'sulayr-competition' ),
            self::REMOVED => __( 'quitada', 'sulayr-competition' ),
            self::RETURNED => __( 'ya no es del club, pero sigue en tu calendario como tuya', 'sulayr-competition' ),
        ];
        $details = [ $titles[ $change['change'] ] ];
        if ( in_array( $change['change'], [ self::ADDED, self::CHANGED ], true ) ) {
            $details[] = Labels::club_types()[ $change['type'] ];
            /* translators: %s: A, B or C. */
            $details[] = '' !== $change['priority'] ? sprintf( __( 'prioridad %s', 'sulayr-competition' ), $change['priority'] ) : __( 'sin prioridad', 'sulayr-competition' );
            if ( '' !== $change['note'] ) {
                /* translators: %s: note of the manager. */
                $details[] = sprintf( __( 'nota: %s', 'sulayr-competition' ), $change['note'] );
            }
        }

        return sprintf( '<strong>%s</strong> (%s): %s', esc_html( $change['competition']->name ), esc_html( Labels::date( $change['competition']->date ) ), esc_html( implode( ', ', $details ) ) );
    }
}

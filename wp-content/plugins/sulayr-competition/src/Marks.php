<?php
namespace SulayrCompetition;

use SulayrCompetition\Calc\MarkState;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Marks athlete ↔ competition (K8, spec 3.2). One row per athlete and competition.
 *
 * The methods for the athlete check the owner and the rules of K15, K18 and K23, whatever the form sends.
 * They return '' if all went well, or the reason in Spanish.
 */
class Marks {

    public const ORIGIN_ATHLETE = 'athlete';
    public const ORIGIN_CLUB = 'club';

    public const TYPE_GOAL = 'objetivo';
    public const TYPE_AGREED = 'pactada';

    /** User meta: '0' turns off the emails of the entry deadlines (K35). */
    public const META_EMAILS = 'sulayr_calendar_deadline_emails';

    public const PRIORITIES = [ 'A', 'B', 'C' ];

    // --- Reads -------------------------------------------------------------

    public static function get( int $id ): ?object {
        global $wpdb;

        $table = Schema::table( Schema::MARKS );

        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    public static function find( int $competition_id, int $user_id ): ?object {
        global $wpdb;

        $table = Schema::table( Schema::MARKS );

        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE competition_id = %d AND user_id = %d", $competition_id, $user_id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    /**
     * @return object[]
     */
    public static function for_user( int $user_id ): array {
        global $wpdb;

        $table = Schema::table( Schema::MARKS );

        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    /**
     * @param int[] $competition_ids
     * @return object[]
     */
    public static function for_competitions( array $competition_ids ): array {
        global $wpdb;

        if ( empty( $competition_ids ) ) {
            return [];
        }
        $table = Schema::table( Schema::MARKS );
        $in = implode( ',', array_map( 'intval', $competition_ids ) );

        return $wpdb->get_results( "SELECT * FROM {$table} WHERE competition_id IN ({$in}) ORDER BY id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integers.
    }

    /**
     * Athletes with a mark, whatever their status.
     *
     * @return int[]
     */
    public static function user_ids( int $competition_id ): array {
        return array_map( 'intval', array_column( self::for_competitions( [ $competition_id ] ), 'user_id' ) );
    }

    public static function exist_for( int $competition_id ): bool {
        global $wpdb;

        $table = Schema::table( Schema::MARKS );

        return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE competition_id = %d LIMIT 1", $competition_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    /**
     * Who goes to each competition (K26): active and frozen members, all of them, without any detail of their mark.
     *
     * @param int[] $competition_ids
     * @return array<int, int[]> Competition => athletes.
     */
    public static function going( array $competition_ids ): array {
        $out = array_fill_keys( array_map( 'intval', $competition_ids ), [] );
        foreach ( self::for_competitions( $competition_ids ) as $mark ) {
            if ( Roster::is_active( (int) $mark->user_id ) ) {
                $out[ (int) $mark->competition_id ][] = (int) $mark->user_id;
            }
        }

        return $out;
    }

    /**
     * Seasons in which an athlete has marks.
     *
     * @return int[]
     */
    public static function seasons( int $user_id ): array {
        global $wpdb;

        $table = Schema::table( Schema::MARKS );

        return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT LEFT( pm.meta_value, 4 ) FROM {$table} m INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = m.competition_id AND pm.meta_key = %s WHERE m.user_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            Competitions::META_DATE,
            $user_id
        ) ) );
    }

    // --- Actions of the athlete ---------------------------------------------

    public static function add_own( int $user_id, int $competition_id, string $priority ): string {
        $competition = Competitions::get( $competition_id );
        if ( null === $competition || false === $competition->is_published() ) {
            return __( 'Esa competición no existe.', 'sulayr-competition' );
        }
        if ( $competition->cancelled ) {
            return __( 'Esa competición está cancelada.', 'sulayr-competition' );
        }
        if ( false === self::is_open_season( $competition->season() ) ) {
            return __( 'Solo puedes añadir competiciones de esta temporada o de la siguiente.', 'sulayr-competition' );
        }
        if ( null !== self::find( $competition_id, $user_id ) ) {
            return __( 'Ya tienes esa competición en tu calendario.', 'sulayr-competition' );
        }

        $id = self::insert( $competition, $user_id, [ 'origin' => self::ORIGIN_ATHLETE, 'priority' => self::clean_priority( $priority ) ] );

        return $id > 0 ? '' : __( 'No se ha podido guardar. Inténtalo de nuevo.', 'sulayr-competition' );
    }

    public static function remove_own( int $user_id, int $mark_id ): string {
        list( $mark, , $error ) = self::own_editable( $user_id, $mark_id );
        if ( '' !== $error ) {
            return $error;
        }
        if ( self::ORIGIN_CLUB === $mark->origin ) {
            return __( 'Esta competición la ha marcado el club: solo un gestor puede quitarla.', 'sulayr-competition' );
        }
        self::delete( $mark );

        return '';
    }

    public static function set_own_priority( int $user_id, int $mark_id, string $priority ): string {
        list( $mark, , $error ) = self::own_editable( $user_id, $mark_id );
        if ( '' !== $error ) {
            return $error;
        }
        if ( self::ORIGIN_CLUB === $mark->origin ) {
            return __( 'La prioridad de esta competición la pone el club.', 'sulayr-competition' );
        }
        self::update( $mark, [ 'priority' => self::clean_priority( $priority ) ] );

        return '';
    }

    public static function set_own_outcome( int $user_id, int $mark_id, string $outcome ): string {
        $mark = self::get( $mark_id );
        if ( null === $mark || (int) $mark->user_id !== $user_id ) {
            return __( 'Esa competición no está en tu calendario.', 'sulayr-competition' );
        }
        if ( '' === $outcome ) {
            return __( 'Elige «La hice» o «No la hice».', 'sulayr-competition' );
        }

        return self::set_outcome( $mark, $outcome );
    }

    /**
     * «Ya estoy inscrito» (K34), until the day of the competition.
     */
    public static function set_own_registered( int $user_id, int $mark_id, bool $registered ): string {
        list( $mark, $competition, $error ) = self::own_editable( $user_id, $mark_id );
        if ( '' !== $error ) {
            return $error;
        }
        if ( $competition->cancelled || $competition->date < Clock::today() ) {
            return __( 'La competición está cancelada o ya se ha celebrado.', 'sulayr-competition' );
        }
        self::update( $mark, [ 'registered' => $registered ? 1 : 0 ] );

        return '';
    }

    // --- Actions of the managers (the caller checks the capability) ------------

    /**
     * Makes a mark of the club, or changes it (K12, K14).
     *
     * @param string $type     TYPE_GOAL or TYPE_AGREED.
     * @param string $priority A, B, C or ''.
     * @return string Assignments::ADDED, CHANGED or NOTE, or '' if nothing changes.
     */
    public static function assign( int $user_id, Competition $competition, string $type, string $priority, string $note ): string {
        $data = [
            'origin' => self::ORIGIN_CLUB,
            'club_type' => self::clean_type( $type ),
            'priority' => self::clean_priority( $priority ),
            'note' => mb_substr( $note, 0, 255 ),
        ];
        $mark = self::find( $competition->id, $user_id );
        if ( null === $mark ) {
            return self::insert( $competition, $user_id, $data ) > 0 ? Assignments::ADDED : '';
        }
        if ( self::ORIGIN_ATHLETE === $mark->origin ) {
            self::update( $mark, $data + [ 'athlete_priority' => $mark->priority, 'athlete_had_mark' => 1 ] );
            return Assignments::ADDED;
        }

        $change = '';
        if ( $data['club_type'] !== $mark->club_type || $data['priority'] !== $mark->priority ) {
            $change = Assignments::CHANGED;
        } elseif ( $data['note'] !== $mark->note ) {
            $change = Assignments::NOTE;
        }
        self::update( $mark, $data );

        return $change;
    }

    /**
     * Removes the mark of the club. If the athlete had it before, it is theirs again (K14).
     *
     * @param object $mark Mark of the club.
     * @return string Assignments::REMOVED or RETURNED, or '' if it is not of the club.
     */
    public static function unassign( object $mark ): string {
        if ( self::ORIGIN_CLUB !== $mark->origin ) {
            return '';
        }
        if ( 1 === (int) $mark->athlete_had_mark ) {
            self::update( $mark, [ 'origin' => self::ORIGIN_ATHLETE, 'club_type' => '', 'priority' => $mark->athlete_priority, 'note' => '', 'athlete_priority' => '', 'athlete_had_mark' => 0 ] );
            return Assignments::RETURNED;
        }
        self::delete( $mark );

        return Assignments::REMOVED;
    }

    // --- Shared rules --------------------------------------------------------

    /**
     * Sets «La hice» or «No la hice» by hand (K18, K19, K21, K22). The current user is the author.
     *
     * @param object $mark    Mark.
     * @param string $outcome MarkState::OUTCOME_*, or '' to clear it.
     */
    public static function set_outcome( object $mark, string $outcome ): string {
        if ( false === in_array( $outcome, [ '', MarkState::OUTCOME_DONE, MarkState::OUTCOME_NOT_DONE ], true ) ) {
            return __( 'Valor no válido.', 'sulayr-competition' );
        }
        $row = CalendarData::rows( [ $mark ] )[0] ?? null;
        if ( null === $row ) {
            return __( 'Esa competición no existe.', 'sulayr-competition' );
        }
        if ( $row['competition']->cancelled ) {
            return __( 'La competición está cancelada.', 'sulayr-competition' );
        }
        if ( $row['has_result'] ) {
            return __( 'El resultado de esta competición ya sale del ranking.', 'sulayr-competition' );
        }
        if ( $row['competition']->date > Clock::today() ) {
            return __( 'Podrás marcarla desde el día de la competición.', 'sulayr-competition' );
        }
        if ( false === $row['can_confirm'] ) {
            return __( 'El plazo para confirmar esta competición terminó el 30 de enero.', 'sulayr-competition' );
        }
        if ( $outcome !== (string) $mark->outcome ) {
            self::update( $mark, [
                'outcome' => $outcome,
                'outcome_by' => '' !== $outcome ? get_current_user_id() : 0,
                'outcome_at' => '' !== $outcome ? Clock::now() : null,
            ] );
        }

        return '';
    }

    /**
     * Current season and the next one; the past ones are read only (spec 6.1).
     */
    public static function is_open_season( int $season ): bool {
        return in_array( $season, [ Clock::season(), Clock::season() + 1 ], true );
    }

    public static function clean_priority( string $priority ): string {
        $priority = strtoupper( $priority );

        return in_array( $priority, self::PRIORITIES, true ) ? $priority : '';
    }

    public static function clean_type( string $type ): string {
        return self::TYPE_AGREED === $type ? self::TYPE_AGREED : self::TYPE_GOAL;
    }

    // --- Effects of a change in the competition --------------------------------

    /**
     * Stores that a notice was sent.
     *
     * @param string $column deadline_notice_early_at, deadline_notice_day_at or result_notice_at.
     */
    public static function set_notice( int $mark_id, string $column ): void {
        global $wpdb;

        $wpdb->update( Schema::table( Schema::MARKS ), [ $column => Clock::now() ], [ 'id' => $mark_id ] );
    }

    /**
     * A new deadline starts the notices again (spec 3.2).
     */
    public static function reset_deadline_notices( int $competition_id ): void {
        global $wpdb;

        $wpdb->update( Schema::table( Schema::MARKS ), [ 'deadline_notice_early_at' => null, 'deadline_notice_day_at' => null ], [ 'competition_id' => $competition_id ] );
    }

    /**
     * A postponed competition goes back to pending (K43).
     */
    public static function reset_outcomes( int $competition_id ): void {
        foreach ( self::for_competitions( [ $competition_id ] ) as $mark ) {
            if ( '' !== $mark->outcome ) {
                self::update( $mark, [ 'outcome' => '', 'outcome_by' => 0, 'outcome_at' => null ], __( 'Cambio de fecha', 'sulayr-competition' ) );
            }
        }
    }

    public static function delete_for_user( int $user_id ): void {
        foreach ( self::for_user( $user_id ) as $mark ) {
            self::delete( $mark );
        }
    }

    // --- Writes ----------------------------------------------------------------

    private static function insert( Competition $competition, int $user_id, array $data ): int {
        global $wpdb;

        $ok = $wpdb->insert( Schema::table( Schema::MARKS ), $data + [
            // With the results already published there is no email (K37 c).
            'result_notice_at' => Ranking::is_published( $competition->ranking_id ) ? Clock::now() : null,
            'competition_id' => $competition->id,
            'user_id' => $user_id,
            'created_by' => get_current_user_id(),
            'created_at' => Clock::now(),
        ] );
        if ( false === $ok ) {
            return 0;
        }
        $id = (int) $wpdb->insert_id;
        Log::record( Log::MARK, $id, $competition->id, $user_id, 'created', '', self::summary( (object) ( $data + [ 'club_type' => '', 'priority' => '', 'note' => '' ] ) ) );

        return $id;
    }

    /**
     * Saves the fields that change and logs each one.
     */
    private static function update( object $mark, array $data, string $note = '' ): void {
        global $wpdb;

        $changes = [];
        foreach ( $data as $field => $value ) {
            if ( (string) $mark->$field !== (string) $value ) {
                $changes[ $field ] = $value;
                if ( false === in_array( $field, [ 'outcome_by', 'outcome_at', 'athlete_priority', 'athlete_had_mark' ], true ) ) {
                    Log::record( Log::MARK, (int) $mark->id, (int) $mark->competition_id, (int) $mark->user_id, $field, $mark->$field, $value, $note );
                }
            }
        }
        if ( empty( $changes ) ) {
            return;
        }
        $wpdb->update( Schema::table( Schema::MARKS ), $changes + [ 'updated_by' => get_current_user_id(), 'updated_at' => Clock::now() ], [ 'id' => (int) $mark->id ] );
    }

    private static function delete( object $mark ): void {
        global $wpdb;

        $wpdb->delete( Schema::table( Schema::MARKS ), [ 'id' => (int) $mark->id ], [ '%d' ] );
        Log::record( Log::MARK, (int) $mark->id, (int) $mark->competition_id, (int) $mark->user_id, 'removed', self::summary( $mark ), '' );
    }

    /**
     * Mark of the athlete in a season that is not read only.
     *
     * @return array{0: ?object, 1: ?Competition, 2: string} Mark, competition and error.
     */
    private static function own_editable( int $user_id, int $mark_id ): array {
        $mark = self::get( $mark_id );
        $competition = null !== $mark ? Competitions::get( (int) $mark->competition_id ) : null;
        if ( null === $mark || null === $competition || (int) $mark->user_id !== $user_id ) {
            return [ null, null, __( 'Esa competición no está en tu calendario.', 'sulayr-competition' ) ];
        }
        if ( $competition->season() < Clock::season() ) {
            return [ $mark, $competition, __( 'Las temporadas pasadas no se pueden cambiar.', 'sulayr-competition' ) ];
        }

        return [ $mark, $competition, '' ];
    }

    /**
     * Mark in one line, for the log.
     */
    private static function summary( object $mark ): string {
        return implode( ' · ', array_filter( [ $mark->origin, $mark->club_type, $mark->priority, $mark->note ] ) );
    }
}

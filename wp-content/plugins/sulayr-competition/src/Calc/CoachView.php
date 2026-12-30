<?php
namespace SulayrCompetition\Calc;

/**
 * Rules of the calendar for the coach (K58, K61, K62). Pure PHP: no WordPress.
 */
class CoachView {

    public const PAST = 'past';
    public const CURRENT = 'current';
    public const NEXT = 'next';

    private const ORIGIN_CLUB = 'club';

    /**
     * Which rule of K58 applies to a season. '' for one after the next: nobody knows who will be in the section.
     */
    public static function kind( int $season, int $current ): string {
        if ( $season < $current ) {
            return self::PAST;
        }
        if ( $season === $current ) {
            return self::CURRENT;
        }

        return $season === $current + 1 ? self::NEXT : '';
    }

    /**
     * Seasons that can be chosen, newest first.
     *
     * @param int[] $seasons
     * @return int[]
     */
    public static function seasons( array $seasons, int $current ): array {
        $seasons = array_filter( array_unique( array_merge( $seasons, [ $current ] ) ), function ( int $season ) use ( $current ) {
            return '' !== self::kind( $season, $current );
        } );
        rsort( $seasons );

        return $seasons;
    }

    /**
     * Season to show: the requested one, or the one of the next competition, or the current one.
     *
     * @param int[] $seasons Seasons that can be chosen.
     */
    public static function pick( string $requested, array $seasons, int $default, int $current ): int {
        foreach ( [ ctype_digit( $requested ) ? (int) $requested : 0, $default ] as $season ) {
            if ( in_array( $season, $seasons, true ) ) {
                return $season;
            }
        }

        return $current;
    }

    /**
     * The only fields of a mark that the coach can see (K61). Nothing else of the mark or the result may reach the page:
     * not the type of the mark, the note or the points (K62).
     *
     * @param object      $mark   Row of the marks table.
     * @param string      $state  State of MarkState.
     * @param object|null $result Published ranking result.
     * @return array{priority: string, club: bool, registered: bool, state: string, position: string}
     */
    public static function mark( object $mark, string $state, ?object $result ): array {
        $position = MarkState::DONE === $state && null !== $result ? (int) $result->position_sex : 0;

        return [
            'priority' => (string) $mark->priority,
            'club' => self::ORIGIN_CLUB === $mark->origin,
            'registered' => 1 === (int) $mark->registered,
            'state' => $state,
            'position' => $position > 0 ? $position . '.º' : '',
        ];
    }

    /**
     * Name that can be shown. Without first and last name, other screens use the login or the email: never here.
     */
    public static function name( string $first, string $last ): string {
        $name = trim( trim( $first ) . ' ' . trim( $last ) );

        return false === strpos( $name, '@' ) ? $name : '';
    }
}

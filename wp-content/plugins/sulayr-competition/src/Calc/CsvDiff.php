<?php
namespace SulayrCompetition\Calc;

/**
 * Compares the CSV rows with the saved competitions (spec 8.2). Pure PHP: no WordPress.
 */
class CsvDiff {

    public const NEW = 'new';
    public const CHANGED = 'changed';
    public const SAME = 'same';
    public const DOUBTFUL = 'doubtful';
    public const ERROR = 'error';

    /** Decision of the manager: the row is a new competition. Any other decision is a competition id. */
    public const DECISION_NEW = 'new';

    /** Fields that the CSV can change. */
    public const FIELDS = [ 'name', 'date', 'location', 'categories', 'modality', 'distance', 'deadline', 'url' ];

    /**
     * @param array<int, array>         $rows      Rows of CsvParser, by line number.
     * @param array<int, array>         $existing  Saved competitions by id, with FIELDS.
     * @param array<int, string>        $decisions Line => DECISION_NEW or the competition id, for doubtful rows.
     * @return array<int, array{status: string, row: array, competition_id: int, changes: array, candidates: array, errors: string[]}>
     */
    public static function compare( array $rows, array $existing, array $decisions = [] ): array {
        $rows_by_url = [];
        foreach ( $rows as $row ) {
            if ( '' !== $row['url'] ) {
                $url = Text::normalize_url( $row['url'] );
                $rows_by_url[ $url ] = ( $rows_by_url[ $url ] ?? 0 ) + 1;
            }
        }

        $out = [];
        $claimed = [];
        $candidates = [];

        // First the rows with a certain match, so that a doubtful row never offers a competition that is already taken.
        foreach ( $rows as $line => $row ) {
            $out[ $line ] = [ 'status' => self::NEW, 'row' => $row, 'competition_id' => 0, 'changes' => [], 'candidates' => [], 'errors' => $row['errors'] ];
            if ( ! empty( $row['errors'] ) ) {
                $out[ $line ]['status'] = self::ERROR;
                continue;
            }
            $matches = self::certain_matches( $row, $existing, $rows_by_url );
            if ( 1 === count( $matches ) ) {
                $out[ $line ]['competition_id'] = $matches[0];
                $claimed[ $matches[0] ][] = $line;
            } elseif ( count( $matches ) > 1 ) {
                $candidates[ $line ] = $matches;
            }
        }

        foreach ( $out as $line => $item ) {
            if ( self::ERROR === $item['status'] || $item['competition_id'] > 0 ) {
                continue;
            }
            $options = $candidates[ $line ] ?? self::doubtful_matches( $item['row'], $existing, $rows_by_url );
            $options = array_values( array_diff( $options, array_keys( $claimed ) ) );
            if ( empty( $options ) ) {
                continue;
            }

            foreach ( $options as $id ) {
                $out[ $line ]['candidates'][ $id ] = self::changes( $item['row'], $existing[ $id ] );
            }
            $decision = (string) ( $decisions[ $line ] ?? '' );
            if ( self::DECISION_NEW === $decision ) {
                continue;
            }
            if ( in_array( (int) $decision, $options, true ) ) {
                $out[ $line ]['competition_id'] = (int) $decision;
                continue;
            }
            $out[ $line ]['status'] = self::DOUBTFUL;
        }

        // Two rows for the same competition are an error in both, also when the manager chose it.
        $lines_by_competition = [];
        foreach ( $out as $line => $item ) {
            if ( self::ERROR !== $item['status'] && $item['competition_id'] > 0 ) {
                $lines_by_competition[ $item['competition_id'] ][] = $line;
            }
        }
        foreach ( $lines_by_competition as $id => $lines ) {
            foreach ( $lines as $line ) {
                if ( count( $lines ) > 1 ) {
                    $out[ $line ] = self::with_error( $out[ $line ], sprintf( 'Las filas %s son la misma competición: «%s».', implode( ' y ', $lines ), $existing[ $id ]['name'] ) );
                    continue;
                }
                $changes = self::changes( $out[ $line ]['row'], $existing[ $id ] );
                $out[ $line ]['changes'] = $changes;
                $out[ $line ]['status'] = empty( $changes ) ? self::SAME : self::CHANGED;
                $date = $out[ $line ]['row']['date'];
                if ( '' === $out[ $line ]['row']['deadline'] && '' !== $existing[ $id ]['deadline'] && $existing[ $id ]['deadline'] > $date ) {
                    $out[ $line ] = self::with_error( $out[ $line ], 'La fecha límite guardada es posterior a la nueva fecha. Escribe la nueva fecha límite en el CSV.' );
                }
            }
        }

        return self::mark_repeated( $out );
    }

    /**
     * Same link (and name, if the link is shared), or same name and date when a link is missing.
     *
     * @return int[]
     */
    private static function certain_matches( array $row, array $existing, array $rows_by_url ): array {
        if ( '' !== $row['url'] ) {
            $ids = self::ids_by_url( $row['url'], $existing );
            if ( self::is_shared( $row['url'], $ids, $rows_by_url ) ) {
                $ids = array_values( array_filter( $ids, function ( $id ) use ( $row, $existing ) {
                    return Text::normalize( $existing[ $id ]['name'] ) === Text::normalize( $row['name'] );
                } ) );
            }
            if ( count( $ids ) > 1 ) {
                $same_date = array_values( array_filter( $ids, function ( $id ) use ( $row, $existing ) {
                    return $existing[ $id ]['date'] === $row['date'];
                } ) );
                $ids = 1 === count( $same_date ) ? $same_date : $ids;
            }
            if ( ! empty( $ids ) ) {
                return $ids;
            }
        }

        $ids = [];
        foreach ( $existing as $id => $competition ) {
            if (
                ( '' === $row['url'] || '' === $competition['url'] )
                && $competition['date'] === $row['date']
                && Text::normalize( $competition['name'] ) === Text::normalize( $row['name'] )
            ) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * @return int[]
     */
    private static function doubtful_matches( array $row, array $existing, array $rows_by_url ): array {
        $shared = '' !== $row['url'] && self::is_shared( $row['url'], self::ids_by_url( $row['url'], $existing ), $rows_by_url );
        $ids = [];
        foreach ( $existing as $id => $competition ) {
            if ( Dates::season( $competition['date'] ) !== Dates::season( $row['date'] ) ) {
                continue;
            }
            $same_name = Text::normalize( $competition['name'] ) === Text::normalize( $row['name'] );
            $link_missing = '' === $row['url'] || '' === $competition['url'];
            $same_url = false === $link_missing && Text::normalize_url( $competition['url'] ) === Text::normalize_url( $row['url'] );
            if ( ( $same_name && $link_missing ) || ( $shared && $same_url && false === $same_name ) ) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * @return int[]
     */
    private static function ids_by_url( string $url, array $existing ): array {
        $ids = [];
        foreach ( $existing as $id => $competition ) {
            if ( '' !== $competition['url'] && Text::normalize_url( $competition['url'] ) === Text::normalize_url( $url ) ) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    private static function is_shared( string $url, array $ids, array $rows_by_url ): bool {
        return count( $ids ) > 1 || ( $rows_by_url[ Text::normalize_url( $url ) ] ?? 0 ) > 1;
    }

    /**
     * Fields that change, with the old and the new value. An empty cell never clears a saved value.
     *
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private static function changes( array $row, array $competition ): array {
        $changes = [];
        foreach ( self::FIELDS as $field ) {
            $new = $row[ $field ];
            $old = $competition[ $field ];
            if ( empty( $new ) ) {
                continue;
            }
            if ( 'categories' === $field ) {
                $same = self::sorted( $new ) === self::sorted( $old );
            } elseif ( 'url' === $field ) {
                $same = Text::normalize_url( $new ) === Text::normalize_url( $old );
            } else {
                $same = (string) $new === (string) $old;
            }
            if ( false === $same ) {
                $changes[ $field ] = [ $old, $new ];
            }
        }

        return $changes;
    }

    /**
     * The same new competition twice in the file is an error in both rows.
     */
    private static function mark_repeated( array $out ): array {
        $seen = [];
        foreach ( $out as $line => $item ) {
            if ( self::NEW === $item['status'] ) {
                $seen[ Text::normalize( $item['row']['name'] ) . '|' . $item['row']['date'] ][] = $line;
            }
        }
        foreach ( $seen as $lines ) {
            foreach ( $lines as $line ) {
                foreach ( $lines as $other ) {
                    $a = Text::normalize_url( $out[ $line ]['row']['url'] );
                    $b = Text::normalize_url( $out[ $other ]['row']['url'] );
                    if ( $line !== $other && ( $a === $b || '' === $a || '' === $b ) ) {
                        $out[ $line ] = self::with_error( $out[ $line ], sprintf( 'Esta competición está repetida en la fila %d.', $other ) );
                        break;
                    }
                }
            }
        }

        return $out;
    }

    private static function with_error( array $item, string $error ): array {
        $item['status'] = self::ERROR;
        $item['errors'][] = $error;

        return $item;
    }

    /**
     * @return string[]
     */
    private static function sorted( array $names ): array {
        $names = array_map( [ Text::class, 'normalize' ], $names );
        sort( $names );

        return $names;
    }
}

<?php
namespace SulayrCompetition;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Reads and writes the competitions of the calendar (spec 3.1).
 *
 * Every write goes through here, so that the log, the marks and the emails always follow (see CompetitionChanges).
 */
class Competitions {

    public const META_DATE = 'sulayr_competition_date';
    public const META_LOCATION = 'sulayr_competition_location';
    public const META_MODALITY = 'sulayr_competition_modality';
    public const META_DISTANCE = 'sulayr_competition_distance';
    public const META_DEADLINE = 'sulayr_competition_entry_deadline';
    public const META_URL = 'sulayr_competition_fatri_url';
    public const META_CANCELLED = 'sulayr_competition_cancelled';
    public const META_RANKING_ID = 'sulayr_competition_ranking_id';

    /** Property of Competition => meta key. */
    public const META = [
        'date' => self::META_DATE,
        'location' => self::META_LOCATION,
        'modality' => self::META_MODALITY,
        'distance' => self::META_DISTANCE,
        'deadline' => self::META_DEADLINE,
        'url' => self::META_URL,
        'cancelled' => self::META_CANCELLED,
        'ranking_id' => self::META_RANKING_ID,
    ];

    public static function get( int $id ): ?Competition {
        $post = $id > 0 ? get_post( $id ) : null;

        return $post instanceof \WP_Post && CompetitionPostType::POST_TYPE === $post->post_type ? self::from_post( $post ) : null;
    }

    /**
     * Published competitions of a season, by date.
     *
     * @return array<int, Competition> By id.
     */
    public static function for_season( int $season ): array {
        return self::query( [
            'meta_query' => [ 'date' => [ 'key' => self::META_DATE, 'value' => [ $season . '-01-01', $season . '-12-31' ], 'compare' => 'BETWEEN' ] ],
            'orderby' => [ 'date' => 'ASC', 'title' => 'ASC' ],
        ] );
    }

    /**
     * Season of the next competition: at the end of the year, when the current one is over, it is already the next one.
     */
    public static function next_season(): int {
        $next = self::query( [
            'meta_query' => [ 'date' => [ 'key' => self::META_DATE, 'value' => Clock::today(), 'compare' => '>=' ] ],
            'orderby' => [ 'date' => 'ASC' ],
            'posts_per_page' => 1,
        ] );

        return empty( $next ) ? Clock::season() : reset( $next )->season();
    }

    /**
     * @param int[] $ids
     * @return array<int, Competition> Published ones, by id and ordered by date.
     */
    public static function by_ids( array $ids ): array {
        $ids = array_filter( array_unique( array_map( 'intval', $ids ) ) );
        if ( empty( $ids ) ) {
            return [];
        }
        $out = self::query( [ 'post__in' => $ids ] );
        uasort( $out, [ self::class, 'compare' ] );

        return $out;
    }

    /**
     * Everything the CSV import compares with, drafts included.
     *
     * @return array<int, Competition>
     */
    public static function all_for_import(): array {
        return array_filter( self::query( [ 'post_status' => [ 'publish', 'draft', 'pending', 'private', 'future' ] ] ), function ( Competition $competition ) {
            return '' !== $competition->date;
        } );
    }

    /**
     * @return array<int, Competition>
     */
    public static function query( array $args ): array {
        $query = new \WP_Query( $args + [
            'post_type' => CompetitionPostType::POST_TYPE,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'suppress_filters' => true,
        ] );

        $out = [];
        foreach ( $query->posts as $post ) {
            $out[ (int) $post->ID ] = self::from_post( $post );
        }

        return $out;
    }

    public static function compare( Competition $a, Competition $b ): int {
        return strcmp( $a->date, $b->date ) ?: strcasecmp( $a->name, $b->name );
    }

    /**
     * Creates or updates a competition with clean data. Absent keys keep their value.
     *
     * @param int   $id   Competition, or 0 to create it (published).
     * @param array $data name, date, location, modality, distance, deadline, url, cancelled and categories (names).
     * @return int Id, or 0 on failure.
     */
    public static function save( int $id, array $data ): int {
        $before = self::get( $id );

        if ( null === $before ) {
            $id = wp_insert_post( [ 'post_type' => CompetitionPostType::POST_TYPE, 'post_status' => 'publish', 'post_title' => wp_slash( $data['name'] ) ] );
            if ( is_wp_error( $id ) || 0 === (int) $id ) {
                return 0;
            }
            $id = (int) $id;
        } elseif ( isset( $data['name'] ) && $data['name'] !== $before->name ) {
            wp_update_post( [ 'ID' => $id, 'post_title' => wp_slash( $data['name'] ) ] );
        }

        self::write_fields( $id, $data );
        CompetitionChanges::process( $before, self::get( $id ) );

        return $id;
    }

    /**
     * Writes meta and categories only. The caller has to run CompetitionChanges::process().
     */
    public static function write_fields( int $id, array $data ): void {
        foreach ( self::META as $field => $key ) {
            if ( false === array_key_exists( $field, $data ) || 'ranking_id' === $field ) {
                continue;
            }
            $value = 'cancelled' === $field ? ( $data[ $field ] ? '1' : '' ) : (string) $data[ $field ];
            if ( '' === $value ) {
                delete_post_meta( $id, $key );
            } else {
                update_post_meta( $id, $key, wp_slash( $value ) );
            }
        }

        if ( array_key_exists( 'categories', $data ) ) {
            wp_set_object_terms( $id, CompetitionPostType::create_categories( $data['categories'] ), CompetitionPostType::TAXONOMY );
        }
    }

    private static function from_post( \WP_Post $post ): Competition {
        $id = (int) $post->ID;
        $c = new Competition();
        $c->id = $id;
        // kses stores «&» as an entity for users without unfiltered_html.
        $c->name = html_entity_decode( $post->post_title, ENT_QUOTES );
        $c->post_status = $post->post_status;
        $c->date = (string) get_post_meta( $id, self::META_DATE, true );
        $c->location = (string) get_post_meta( $id, self::META_LOCATION, true );
        $c->modality = (string) get_post_meta( $id, self::META_MODALITY, true );
        $c->distance = (string) get_post_meta( $id, self::META_DISTANCE, true );
        $c->deadline = (string) get_post_meta( $id, self::META_DEADLINE, true );
        $c->url = (string) get_post_meta( $id, self::META_URL, true );
        $c->cancelled = '1' === (string) get_post_meta( $id, self::META_CANCELLED, true );
        $c->ranking_id = (int) get_post_meta( $id, self::META_RANKING_ID, true );
        $terms = get_the_terms( $id, CompetitionPostType::TAXONOMY );
        foreach ( is_array( $terms ) ? $terms : [] as $term ) {
            $c->categories[ $term->slug ] = html_entity_decode( $term->name, ENT_QUOTES );
        }

        return $c;
    }
}

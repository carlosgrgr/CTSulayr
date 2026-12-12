<?php
namespace SulayrCompetition;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * sulayr_competition post type and its categories (K4, K5).
 *
 * Every capability maps to sulayr_manage_calendar. A competition with marks is never deleted (K43).
 */
class CompetitionPostType {

    public const POST_TYPE = 'sulayr_competition';
    public const TAXONOMY = 'sulayr_competition_category';
    /** Set once the initial categories exist, so that a deleted one does not come back. */
    public const SEEDED_OPTION = 'sulayr_competition_categories_seeded';

    public function __construct() {
        add_action( 'init', [ $this, 'register' ], 10 );
        add_action( 'init', [ $this, 'maybe_seed_categories' ], 26 );
        add_filter( 'map_meta_cap', [ $this, 'protect_marked' ], 10, 4 );
        add_filter( 'pre_trash_post', [ $this, 'prevent_removal' ], 10, 2 );
        add_filter( 'pre_delete_post', [ $this, 'prevent_removal' ], 10, 2 );
    }

    public function register(): void {
        $caps = [];
        foreach ( [ 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'edit_private_posts', 'publish_posts', 'delete_posts', 'delete_others_posts', 'delete_published_posts', 'delete_private_posts', 'read_private_posts', 'create_posts' ] as $cap ) {
            $caps[ $cap ] = Roles::MANAGE;
        }

        register_post_type( self::POST_TYPE, [
            'labels' => [
                'name' => __( 'Competiciones', 'sulayr-competition' ),
                'singular_name' => __( 'Competición', 'sulayr-competition' ),
                'menu_name' => __( 'Competiciones', 'sulayr-competition' ),
                'all_items' => __( 'Competiciones', 'sulayr-competition' ),
                'add_new' => __( 'Añadir competición', 'sulayr-competition' ),
                'add_new_item' => __( 'Añadir competición', 'sulayr-competition' ),
                'edit_item' => __( 'Editar competición', 'sulayr-competition' ),
                'new_item' => __( 'Nueva competición', 'sulayr-competition' ),
                'search_items' => __( 'Buscar competiciones', 'sulayr-competition' ),
                'not_found' => __( 'No hay competiciones.', 'sulayr-competition' ),
                'not_found_in_trash' => __( 'No hay competiciones en la papelera.', 'sulayr-competition' ),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_rest' => false,
            'menu_icon' => 'dashicons-calendar-alt',
            'menu_position' => 5,
            'supports' => [ 'title' ],
            'has_archive' => false,
            'rewrite' => false,
            'query_var' => false,
            'can_export' => true,
            'capability_type' => [ 'sulayr_competition', 'sulayr_competitions' ],
            'map_meta_cap' => true,
            'capabilities' => $caps,
        ] );

        register_taxonomy( self::TAXONOMY, self::POST_TYPE, [
            'labels' => [
                'name' => __( 'Categorías', 'sulayr-competition' ),
                'singular_name' => __( 'Categoría', 'sulayr-competition' ),
                'add_new_item' => __( 'Añadir categoría', 'sulayr-competition' ),
                'edit_item' => __( 'Editar categoría', 'sulayr-competition' ),
                'search_items' => __( 'Buscar categorías', 'sulayr-competition' ),
                'not_found' => __( 'No hay categorías.', 'sulayr-competition' ),
                'back_to_items' => __( '← Volver a las categorías', 'sulayr-competition' ),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_rest' => false,
            'show_in_quick_edit' => false,
            'show_tagcloud' => false,
            'hierarchical' => false,
            'rewrite' => false,
            'query_var' => false,
            // The competition form has its own checkboxes.
            'meta_box_cb' => false,
            'capabilities' => [
                'manage_terms' => Roles::MANAGE,
                'edit_terms' => Roles::MANAGE,
                'delete_terms' => Roles::MANAGE,
                'assign_terms' => Roles::MANAGE,
            ],
        ] );

        foreach ( Competitions::META as $key ) {
            register_post_meta( self::POST_TYPE, $key, [ 'type' => Competitions::META_RANKING_ID === $key ? 'integer' : 'string', 'single' => true, 'show_in_rest' => false ] );
        }
    }

    public function maybe_seed_categories(): void {
        if ( '1' === (string) get_option( self::SEEDED_OPTION ) ) {
            return;
        }
        self::create_categories( Settings::initial_categories() );
        update_option( self::SEEDED_OPTION, '1' );
    }

    /**
     * Creates the categories that do not exist yet.
     *
     * @param string[] $names Names.
     * @return int[] Ids of all of them, in the same order.
     */
    public static function create_categories( array $names ): array {
        $ids = [];
        foreach ( $names as $name ) {
            // Compares like the CSV: without case or accents.
            $id = array_search( Calc\Text::normalize( $name ), array_map( [ Calc\Text::class, 'normalize' ], self::categories() ), true );
            if ( false === $id ) {
                $term = wp_insert_term( wp_slash( $name ), self::TAXONOMY );
                $id = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
            }
            if ( $id > 0 ) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * @return array<int, string> Term id => name.
     */
    public static function categories(): array {
        $terms = get_terms( [ 'taxonomy' => self::TAXONOMY, 'hide_empty' => false, 'orderby' => 'name' ] );
        $out = [];
        foreach ( is_array( $terms ) ? $terms : [] as $term ) {
            $out[ (int) $term->term_id ] = html_entity_decode( $term->name, ENT_QUOTES );
        }

        return $out;
    }

    /**
     * Nobody can delete a competition with marks: it is cancelled instead (K43).
     *
     * @param string[] $caps    Primitive capabilities.
     * @param string   $cap     Checked capability.
     * @param int      $user_id User.
     * @param array    $args    Post id first.
     */
    public function protect_marked( $caps, $cap, $user_id, $args ): array {
        if ( in_array( $cap, [ 'delete_post', 'delete_sulayr_competition' ], true ) && ! empty( $args[0] ) && self::is_protected( (int) $args[0] ) ) {
            return [ 'do_not_allow' ];
        }

        return (array) $caps;
    }

    /**
     * Same rule for code that does not check capabilities.
     *
     * @param mixed         $result Null to go on.
     * @param \WP_Post|null $post   Post.
     * @return mixed
     */
    public function prevent_removal( $result, $post ) {
        return $post instanceof \WP_Post && self::is_protected( (int) $post->ID ) ? false : $result;
    }

    private static function is_protected( int $post_id ): bool {
        return self::POST_TYPE === get_post_type( $post_id ) && Marks::exist_for( $post_id );
    }
}

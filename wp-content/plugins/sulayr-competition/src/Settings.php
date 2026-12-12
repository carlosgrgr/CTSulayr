<?php
namespace SulayrCompetition;

use ClubTriatlonSulayr\Modules\Members\Catalog\ServicePostType;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Settings of Competiciones → Ajustes (spec section 13). The missing ones use their default.
 */
class Settings {

    public const OPTION = 'sulayr_competition_settings';

    /** Slug of the service of the competition section, if it exists (K38). */
    private const SECTION_SLUG = 'competicion';

    /**
     * Emails with their editable text: key => [ title, placeholders ].
     */
    public static function emails(): array {
        return [
            'calendar_assigned' => [ __( 'El club asigna, cambia o quita competiciones', 'sulayr-competition' ), [ 'nombre', 'cambios_html', 'enlace_calendario' ] ],
            'calendar_deadline' => [ __( 'Cierre de inscripción', 'sulayr-competition' ), [ 'nombre', 'competiciones_html', 'enlace_calendario' ] ],
            'calendar_changed' => [ __( 'Cambio de fecha', 'sulayr-competition' ), [ 'nombre', 'competicion', 'fecha_antes', 'fecha_ahora', 'enlace_calendario' ] ],
            'calendar_cancelled' => [ __( 'Competición cancelada', 'sulayr-competition' ), [ 'nombre', 'competicion', 'fecha' ] ],
            'calendar_result' => [ __( 'Resultado publicado en el ranking', 'sulayr-competition' ), [ 'nombre', 'competicion', 'resultado', 'enlace_ranking' ] ],
        ];
    }

    /**
     * @return mixed
     */
    public static function get( string $key ) {
        $saved = (array) get_option( self::OPTION, [] );
        if ( array_key_exists( $key, $saved ) && '' !== $saved[ $key ] ) {
            return $saved[ $key ];
        }

        return self::default_value( $key );
    }

    /**
     * Saves clean values. An empty one goes back to the default.
     */
    public static function save( array $values ): void {
        update_option( self::OPTION, array_merge( (array) get_option( self::OPTION, [] ), $values ) );
    }

    /**
     * @return string[]
     */
    public static function initial_categories(): array {
        return array_values( array_filter( array_map( 'trim', explode( "\n", (string) self::get( 'categories' ) ) ) ) );
    }

    /**
     * @return array<int, string> Services of the club catalogue.
     */
    public static function services(): array {
        $out = [];
        foreach ( get_posts( [ 'post_type' => ServicePostType::POST_TYPE_NAME, 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
            $out[ (int) $post->ID ] = $post->post_title;
        }

        return $out;
    }

    /**
     * @return mixed
     */
    private static function default_value( string $key ) {
        if ( 'section_service' === $key ) {
            $post = get_page_by_path( self::SECTION_SLUG, OBJECT, ServicePostType::POST_TYPE_NAME );

            return $post instanceof \WP_Post && 'publish' === $post->post_status ? (int) $post->ID : 0;
        }

        $defaults = [
            'notice_days' => 5,
            'categories' => "CTO de Andalucía\nCircuito andaluz\nCircuito provincial\nCopa de España\nCampeonato de España",
            'email_calendar_assigned_subject' => 'El club ha actualizado tus objetivos de temporada',
            'email_calendar_assigned_body' => "<p>Hola {nombre}:</p>\n<p>El club ha hecho estos cambios en tu calendario de competiciones:</p>\n{cambios_html}\n<p>{enlace_calendario}</p>",
            'email_calendar_cancelled_subject' => 'Cancelada: {competicion}',
            'email_calendar_cancelled_body' => "<p>Hola {nombre}:</p>\n<p><strong>{competicion}</strong>, prevista para el {fecha}, se ha cancelado.</p>\n<p>Sigue en tu calendario, tachada, y ya no cuenta en tu temporada. Si ya estabas inscrito, consulta la devolución en la web de la federación.</p>",
            'email_calendar_deadline_subject' => 'Se acaba el plazo de inscripción',
            'email_calendar_deadline_body' => "<p>Hola {nombre}:</p>\n<p>Se acaba el plazo de inscripción de estas competiciones de tu calendario:</p>\n{competiciones_html}\n<p>Si ya estás inscrito, pulsa «Ya estoy inscrito» en tu calendario y no te avisaremos más. Ahí también puedes desactivar estos emails.</p>\n<p>{enlace_calendario}</p>",
            'email_calendar_result_subject' => 'Tu resultado en {competicion}',
            'email_calendar_result_body' => "<p>Hola {nombre}:</p>\n<p>Ya están publicados los resultados de <strong>{competicion}</strong>.</p>\n<p>Tu resultado: <strong>{resultado}</strong></p>\n<p>{enlace_ranking}</p>",
            'email_calendar_changed_subject' => 'Cambio de fecha: {competicion}',
            'email_calendar_changed_body' => "<p>Hola {nombre}:</p>\n<p><strong>{competicion}</strong>, que tienes en tu calendario, cambia de fecha.</p>\n<p>Antes: {fecha_antes}<br>Ahora: <strong>{fecha_ahora}</strong></p>\n<p>Si ya estabas inscrito, comprueba en la web de la federación si tienes que hacer algo.</p>\n<p>{enlace_calendario}</p>",
        ];

        return $defaults[ $key ] ?? '';
    }
}

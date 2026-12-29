<?php
namespace SulayrWebp;

use WP_CLI;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Creates or deletes the WebP versions of the media library.
 */
class Cli {

    /**
     * Creates the missing WebP files. It can be stopped and run again.
     *
     * ## OPTIONS
     *
     * [--id=<id>]
     * : Only this attachment.
     *
     * [--dry-run]
     * : Only count the files, without writing anything.
     */
    public function generate( array $args, array $options ): void {
        $dry_run = isset( $options['dry-run'] );
        $counts  = array_fill_keys( array_column( Result::cases(), 'value' ), 0 );
        $before  = 0;
        $after   = 0;
        wp_raise_memory_limit( 'image' );

        foreach ( self::attachments( $options ) as $id ) {
            foreach ( AttachmentImages::generate( $id, null, $dry_run ) as $path => $result ) {
                ++$counts[ $result->value ];
                if ( Result::Created === $result ) {
                    $before += (int) filesize( $path );
                    $after  += $dry_run ? 0 : (int) filesize( $path . '.webp' );
                }
                if ( Result::Failed === $result || Result::Unsupported === $result ) {
                    WP_CLI::log( ( Result::Failed === $result ? 'Error: ' : 'No compatible: ' ) . $path );
                }
            }
        }

        WP_CLI::log( ( $dry_run ? 'Por convertir: ' : 'Creados: ' ) . $counts['created'] );
        WP_CLI::log( 'Descartados porque el WebP no pesa menos: ' . $counts['larger'] );
        WP_CLI::log( 'Ya al día: ' . $counts['current'] );
        WP_CLI::log( 'Con WebP de Imagify, sin tocar: ' . $counts['foreign'] );
        WP_CLI::log( 'No compatibles: ' . $counts['unsupported'] );
        WP_CLI::log( 'Con error: ' . $counts['failed'] );
        WP_CLI::log( 'Peso de los originales: ' . size_format( $before, 1 ) . ( $dry_run ? '' : '. Peso de sus WebP: ' . size_format( $after, 1 ) ) );
        if ( $counts['failed'] > 0 ) {
            WP_CLI::warning( 'Algunas imágenes no se han podido convertir. Se siguen viendo en su formato original.' );
        }
        WP_CLI::success( $dry_run ? 'Simulación: no se ha escrito nada.' : 'Terminado.' );
    }

    /**
     * Deletes the WebP files this plugin made. Those of Imagify stay.
     *
     * ## OPTIONS
     *
     * [--id=<id>]
     * : Only this attachment.
     *
     * [--dry-run]
     * : Only count the files, without deleting anything.
     */
    public function delete( array $args, array $options ): void {
        $dry_run = isset( $options['dry-run'] );
        $count   = 0;
        foreach ( self::attachments( $options ) as $id ) {
            $count += count( AttachmentImages::delete( $id, $dry_run ) );
        }
        WP_CLI::success( ( $dry_run ? 'Simulación. Se borrarían: ' : 'WebP borrados: ' ) . $count );
    }

    /**
     * @return int[]
     */
    private static function attachments( array $options ): array {
        if ( isset( $options['id'] ) ) {
            return [ (int) $options['id'] ];
        }
        return array_map( 'intval', get_posts( [
            'post_type'        => 'attachment',
            'post_status'      => 'any',
            'post_mime_type'   => [ 'image/jpeg', 'image/png' ],
            'posts_per_page'   => -1,
            'fields'           => 'ids',
            'orderby'          => 'ID',
            'order'            => 'DESC',
            'suppress_filters' => true,
        ] ) );
    }
}

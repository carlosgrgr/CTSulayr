<?php
namespace SulayrWebp;

use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Plugin {

    public static function init(): void {
        // Runs on every kind of upload, after the sizes are on disk.
        add_filter( 'wp_generate_attachment_metadata', [ self::class, 'convert_upload' ], 100, 2 );
        add_action( 'delete_attachment', [ self::class, 'delete_with_attachment' ] );

        if ( defined( 'WP_CLI' ) && \WP_CLI ) {
            \WP_CLI::add_command( 'sulayr-webp', Cli::class );
        }
    }

    /**
     * @param mixed $metadata Returned unchanged.
     * @return mixed
     */
    public static function convert_upload( $metadata, $attachment_id ) {
        try {
            if ( is_array( $metadata ) ) {
                wp_raise_memory_limit( 'image' );
                AttachmentImages::generate( (int) $attachment_id, $metadata );
            }
        } catch ( Throwable $error ) {
            // Without its WebP the image still works; the upload must not fail.
            error_log( 'sulayr-webp: ' . $error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
        }
        return $metadata;
    }

    public static function delete_with_attachment( $attachment_id ): void {
        AttachmentImages::delete( (int) $attachment_id );
    }
}

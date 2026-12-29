<?php
namespace SulayrWebp;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * The WebP files of one attachment: "photo.jpg.webp" next to "photo.jpg", the name the rewrite
 * rules of Imagify look for.
 *
 * What this plugin made is recorded in the attachment, so it never touches the files of Imagify and
 * can undo its own work.
 */
class AttachmentImages {

    /**
     * File name => [ 'mtime' => of the original, 'hash' => MD5 of the WebP, or '' if it was discarded ].
     */
    public const META = '_sulayr_webp';

    private const MIME_TYPES = [ 'image/jpeg', 'image/png' ];

    // Private documents of the club, served by PHP.
    private const EXCLUDED_DIR = 'sulayr-documentos/';

    /**
     * Creates the missing WebP files, and remakes ours if the original has changed.
     *
     * @param array|null $metadata Attachment metadata, when it is not saved yet.
     * @return array<string, Result> Result of each file, by path.
     */
    public static function generate( int $attachment_id, ?array $metadata = null, bool $dry_run = false ): array {
        $dir     = self::directory( $attachment_id );
        $results = [];
        if ( null === $dir ) {
            return $results;
        }
        $previous = self::record( $attachment_id );
        $record   = $previous;

        foreach ( self::file_names( $attachment_id, $metadata ) as $name ) {
            $source = $dir . $name;
            if ( false === is_file( $source ) ) {
                continue;
            }
            clearstatcache( true, $source );
            $mtime = (int) filemtime( $source );
            $entry = $record[ $name ] ?? null;
            $ours  = null !== $entry && self::is_ours( $source . '.webp', $entry );

            if ( is_file( $source . '.webp' ) && false === $ours ) {
                unset( $record[ $name ] );
                $results[ $source ] = Result::Foreign;
                continue;
            }
            if ( null !== $entry && $mtime === $entry['mtime'] && ( $ours || '' === $entry['hash'] ) ) {
                $results[ $source ] = Result::Current;
                continue;
            }
            if ( $dry_run ) {
                $results[ $source ] = Result::Created;
                continue;
            }

            $result = Converter::convert( $source, $source . '.webp' );
            if ( Result::Created !== $result && $ours ) {
                // It shows the previous image.
                wp_delete_file( $source . '.webp' );
            }
            unset( $record[ $name ] );
            if ( Result::Created === $result || Result::Larger === $result ) {
                $record[ $name ] = [
                    'mtime' => $mtime,
                    'hash'  => Result::Created === $result ? (string) md5_file( $source . '.webp' ) : '',
                ];
            }
            $results[ $source ] = $result;
        }

        if ( false === $dry_run ) {
            foreach ( $record as $name => $entry ) {
                // The original is gone, for example after regenerating the thumbnails.
                if ( false === is_file( $dir . $name ) ) {
                    self::delete_if_ours( $dir . $name . '.webp', $entry );
                    unset( $record[ $name ] );
                }
            }
            if ( $record !== $previous ) {
                self::save( $attachment_id, $record );
            }
        }
        return $results;
    }

    /**
     * Deletes the WebP files this plugin made.
     *
     * @return string[] Paths of the files deleted, or that would be deleted.
     */
    public static function delete( int $attachment_id, bool $dry_run = false ): array {
        $dir     = self::directory( $attachment_id );
        $deleted = [];
        if ( null === $dir ) {
            return $deleted;
        }
        foreach ( self::record( $attachment_id ) as $name => $entry ) {
            $webp = $dir . $name . '.webp';
            if ( self::is_ours( $webp, $entry ) ) {
                $deleted[] = $webp;
                if ( false === $dry_run ) {
                    wp_delete_file( $webp );
                }
            }
        }
        if ( false === $dry_run ) {
            delete_post_meta( $attachment_id, self::META );
        }
        return $deleted;
    }

    private static function directory( int $attachment_id ): ?string {
        if ( false === in_array( get_post_mime_type( $attachment_id ), self::MIME_TYPES, true ) ) {
            return null;
        }
        $file = (string) get_attached_file( $attachment_id );
        $base = trailingslashit( wp_get_upload_dir()['basedir'] );
        if ( false === str_starts_with( $file, $base ) || str_starts_with( $file, $base . self::EXCLUDED_DIR ) ) {
            return null;
        }
        return trailingslashit( dirname( $file ) );
    }

    /**
     * The main file and its sizes. Not the untouched original of a large photo, which is not displayed.
     *
     * @return string[]
     */
    private static function file_names( int $attachment_id, ?array $metadata ): array {
        $metadata ??= wp_get_attachment_metadata( $attachment_id, true );
        $sizes      = is_array( $metadata ) ? (array) ( $metadata['sizes'] ?? [] ) : [];
        $names      = [ (string) get_attached_file( $attachment_id ), ...array_column( $sizes, 'file' ) ];
        return array_values( array_unique( array_map( 'wp_basename', $names ) ) );
    }

    private static function is_ours( string $webp, array $entry ): bool {
        return '' !== $entry['hash'] && is_file( $webp ) && md5_file( $webp ) === $entry['hash'];
    }

    private static function delete_if_ours( string $webp, array $entry ): void {
        if ( self::is_ours( $webp, $entry ) ) {
            wp_delete_file( $webp );
        }
    }

    private static function record( int $attachment_id ): array {
        $record = get_post_meta( $attachment_id, self::META, true );
        return is_array( $record ) ? $record : [];
    }

    private static function save( int $attachment_id, array $record ): void {
        if ( [] === $record ) {
            delete_post_meta( $attachment_id, self::META );
            return;
        }
        update_post_meta( $attachment_id, self::META, wp_slash( $record ) );
    }
}

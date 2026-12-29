<?php
/**
 * With WordPress: upload, files of Imagify, changed originals, undo and deletion. Local only.
 * It creates and deletes its own attachments, and never calls the API of Imagify.
 *
 *   wp eval-file wp-content/plugins/sulayr-webp/tests/wp/check-webp.php
 */

use SulayrWebp\AttachmentImages;
use SulayrWebp\Result;

if ( 'local' !== wp_get_environment_type() && false === str_contains( home_url(), '.local' ) ) {
    WP_CLI::error( 'Solo en local.' );
}
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
add_filter( 'imagify_auto_optimize_attachment', '__return_false', PHP_INT_MAX );

$failures = 0;
$ids      = [];
$check    = function ( string $label, bool $ok ) use ( &$failures ): void {
    $failures += $ok ? 0 : 1;
    WP_CLI::log( ( $ok ? 'OK    ' : 'FALLO ' ) . $label );
};
$photo    = function ( string $path, int $colour ): void {
    $image = imagecreatetruecolor( 1400, 1000 );
    for ( $i = 0; $i < 1400; $i++ ) {
        imageline( $image, $i, 0, 1400 - $i, 1000, ( $colour + $i * 517 ) & 0xFFFFFF );
    }
    imagejpeg( $image, $path, 92 );
};
$upload   = function () use ( $photo, &$ids ): int {
    $file = wp_tempnam( 'sulayr-webp-check.jpg' );
    $photo( $file, 0x204060 );
    $id = media_handle_sideload( [ 'name' => 'sulayr-webp-check.jpg', 'tmp_name' => $file ] );
    if ( is_wp_error( $id ) ) {
        throw new RuntimeException( $id->get_error_message() );
    }
    $ids[] = $id;
    return $id;
};
$paths    = function ( int $id ): array {
    $main = get_attached_file( $id );
    return [ $main, ...array_map( fn( $size ) => dirname( $main ) . '/' . $size['file'], array_values( wp_get_attachment_metadata( $id )['sizes'] ) ) ];
};
$all      = fn( array $results, Result $expected ): bool => [] !== $results && [] === array_filter( $results, fn( $result ) => $expected !== $result );

try {
    $id    = $upload();
    $files = $paths( $id );
    $main  = $files[0];
    $check( 'La subida crea miniaturas', count( $files ) > 3 );
    $check( 'Cada archivo tiene su WebP al subirlo', [] === array_filter( $files, fn( $file ) => false === is_file( $file . '.webp' ) ) );
    $check( 'Repetir no hace nada', $all( AttachmentImages::generate( $id ), Result::Current ) );

    $photo( $main, 0x902010 );
    touch( $main, time() + 60 );
    $old = md5_file( $main . '.webp' );
    $check( 'La simulación avisa del cambio y no escribe', Result::Created === AttachmentImages::generate( $id, null, true )[ $main ] && md5_file( $main . '.webp' ) === $old );
    $check( 'Si cambia el original, se rehace', Result::Created === AttachmentImages::generate( $id )[ $main ] && md5_file( $main . '.webp' ) !== $old );

    file_put_contents( $files[1] . '.webp', 'imagify' );
    $check( 'Un WebP ajeno no se toca', Result::Foreign === AttachmentImages::generate( $id )[ $files[1] ] && 'imagify' === file_get_contents( $files[1] . '.webp' ) );

    unlink( $files[2] );
    AttachmentImages::generate( $id );
    $check( 'Sin original, se borra su WebP', false === is_file( $files[2] . '.webp' ) );

    $count = count( AttachmentImages::delete( $id, true ) );
    $check( 'Simular el borrado no borra', $count > 0 && is_file( $main . '.webp' ) );
    $check( 'Deshacer borra solo los nuestros', count( AttachmentImages::delete( $id ) ) === $count && false === is_file( $main . '.webp' ) && is_file( $files[1] . '.webp' ) && is_file( $main ) );
    $check( 'Deshacer borra el registro', '' === get_post_meta( $id, AttachmentImages::META, true ) );
    unlink( $files[1] . '.webp' );

    $second = $upload();
    $files  = $paths( $second );
    wp_delete_attachment( $second, true );
    $check( 'Borrar la imagen borra sus WebP', [] === array_filter( $files, fn( $file ) => is_file( $file ) || is_file( $file . '.webp' ) ) );

    update_post_meta( $id, '_wp_attached_file', 'sulayr-documentos/privado.jpg' );
    $check( 'Los documentos privados quedan fuera', [] === AttachmentImages::generate( $id ) );
    update_post_meta( $id, '_wp_attached_file', _wp_relative_upload_path( $main ) );
} finally {
    foreach ( $ids as $id ) {
        wp_delete_attachment( $id, true );
    }
}
$left = glob( wp_get_upload_dir()['path'] . '/sulayr-webp-check*' );
$check( 'No quedan archivos de prueba', [] === $left );
$failures ? WP_CLI::error( "Fallos: {$failures}" ) : WP_CLI::success( 'Todo correcto.' );

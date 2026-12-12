<?php
/**
 * PSR-4 autoloader: SulayrCompetition\ => src/.
 */
spl_autoload_register( function ( $class ) {
    $prefix = 'SulayrCompetition\\';
    if ( 0 !== strpos( $class, $prefix ) ) {
        return;
    }
    $file = __DIR__ . '/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
    if ( is_readable( $file ) ) {
        require $file;
    }
} );

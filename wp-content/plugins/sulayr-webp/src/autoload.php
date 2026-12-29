<?php
/**
 * PSR-4 autoloader: SulayrWebp\ => src/.
 */
spl_autoload_register( function ( $class ) {
    $prefix = 'SulayrWebp\\';
    if ( 0 !== strpos( $class, $prefix ) ) {
        return;
    }
    $file = __DIR__ . '/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
    if ( is_readable( $file ) ) {
        require $file;
    }
} );

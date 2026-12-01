<?php
/**
 * SOLO STAGING. Entrada sin contraseña para los avisos de Redsys (SPEC-COBROS §5.1, paso 2).
 *
 * Staging está protegido con la contraseña de Hostinger, que también bloquea
 * /wp-json/sulayr/v1/redsys, así que Redsys no puede avisar a la web. Esta
 * carpeta se sube a public_html/staging/redsys-notify/ con su .htaccess, que
 * la deja fuera de la contraseña, y en el wp-config.php de staging:
 *
 *     define( 'SULAYR_REDSYS_NOTIFY_URL', 'https://staging.clubtriatlonsulayr.com/redsys-notify/' );
 *
 * Solo acepta POST y pasa la petición a la ruta REST del plugin, que comprueba
 * la firma como siempre. No se sube nunca a PROD: allí no hay contraseña y la
 * ruta REST se usa directamente.
 *
 * Con ?tienda=1 pasa el aviso al módulo de Redsys de la tienda
 * (/?wc-api=WC_redsys), que también comprueba la firma. Para eso, en el
 * wp-config.php de staging:
 *
 *     define( 'SULAYR_REDSYS_SHOP_NOTIFY_URL', 'https://staging.clubtriatlonsulayr.com/redsys-notify/?tienda=1' );
 */

if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
    http_response_code( 405 );
    header( 'Allow: POST' );
    exit;
}

if ( isset( $_GET['tienda'] ) ) {
    // Aviso de un pedido de la tienda: lo atiende el módulo de Redsys.
    $_GET = [ 'wc-api' => 'WC_redsys' ];
    $_REQUEST = array_merge( $_POST, $_GET );
    $_SERVER['QUERY_STRING'] = 'wc-api=WC_redsys';
    $_SERVER['REQUEST_URI'] = '/?wc-api=WC_redsys';
} else {
    $_SERVER['REQUEST_URI'] = '/wp-json/sulayr/v1/redsys';
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
unset( $_SERVER['PATH_INFO'] );

require dirname( __DIR__ ) . '/index.php';

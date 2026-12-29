<?php
/*
Plugin Name: Sulayr WebP
Plugin URI: https://clubtriatlonsulayr.com
Description: Crea en el propio servidor la versión WebP de las imágenes de la biblioteca de medios. No depende de ninguna cuota. Los WebP los sirven las reglas del .htaccess de Imagify.
Version: 1.0.0
Author: Carlos García Rodríguez
Author URI: https://clubtriatlonsulayr.com
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: sulayr-webp
Requires PHP: 8.5
*/

if ( false === defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/src/autoload.php';

\SulayrWebp\Plugin::init();

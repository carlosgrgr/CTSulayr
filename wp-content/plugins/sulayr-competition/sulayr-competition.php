<?php
/*
Plugin Name: Sulayr Competition
Plugin URI: https://clubtriatlonsulayr.com
Description: Calendario de competiciones y objetivos de temporada del Club Triatlón Sulayr. Necesita el plugin Club Triatlon Sulayr.
Version: 1.0.0
Author: Carlos García Rodríguez
Author URI: https://clubtriatlonsulayr.com
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: sulayr-competition
Requires PHP: 7.4
*/

if ( false === defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SULAYR_COMPETITION_VERSION', '1.0.0' );
define( 'SULAYR_COMPETITION_FILE', __FILE__ );
define( 'SULAYR_COMPETITION_DIR', plugin_dir_path( __FILE__ ) );
define( 'SULAYR_COMPETITION_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/src/autoload.php';

register_activation_hook( __FILE__, [ \SulayrCompetition\Plugin::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ \SulayrCompetition\Plugin::class, 'deactivate' ] );

// After the club plugin, which loads its classes in plugins_loaded with priority 10.
add_action( 'plugins_loaded', [ \SulayrCompetition\Plugin::class, 'init' ], 20 );

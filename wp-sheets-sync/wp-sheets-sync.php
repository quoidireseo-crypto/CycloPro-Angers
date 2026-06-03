<?php
/**
 * Plugin Name: WP Sheets Sync
 * Plugin URI:  https://cyclopro-angers.fr
 * Description: Importez et exportez vos articles, pages et types de publications personnalisés WordPress vers Google Sheets en quelques secondes.
 * Version:     1.0.0
 * Author:      CycloPro Angers
 * Author URI:  https://cyclopro-angers.fr
 * License:     GPL-2.0+
 * Text Domain: wp-sheets-sync
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WPSS_VERSION',     '1.0.0' );
define( 'WPSS_PLUGIN_FILE', __FILE__ );
define( 'WPSS_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'WPSS_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );

// Autoload classes
spl_autoload_register( function ( $class ) {
    $prefix = 'WPSS_';
    if ( strpos( $class, $prefix ) !== 0 ) {
        return;
    }
    $name = strtolower( str_replace( [ $prefix, '_' ], [ '', '-' ], $class ) );
    $file = WPSS_PLUGIN_DIR . 'includes/class-' . $name . '.php';
    if ( file_exists( $file ) ) {
        require_once $file;
    }
} );

register_activation_hook( __FILE__,   [ 'WPSS_Installer', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'WPSS_Installer', 'deactivate' ] );

add_action( 'plugins_loaded', function () {
    load_plugin_textdomain( 'wp-sheets-sync', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    WPSS_Plugin::instance();
} );

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class WPSS_Plugin {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->load_dependencies();
        if ( is_admin() ) {
            new WPSS_Admin_UI();
        }
        add_action( 'wp_ajax_wpss_export',         [ 'WPSS_Exporter', 'ajax_export' ] );
        add_action( 'wp_ajax_wpss_import',         [ 'WPSS_Importer', 'ajax_import' ] );
        add_action( 'wp_ajax_wpss_clear_sheet',    [ 'WPSS_Exporter', 'ajax_clear_sheet' ] );
        add_action( 'wp_ajax_wpss_save_columns',   [ 'WPSS_Column_Manager', 'ajax_save_columns' ] );
        add_action( 'wp_ajax_wpss_get_sheets',     [ $this, 'ajax_get_sheets' ] );
        add_action( 'wp_ajax_wpss_test_connection', [ 'WPSS_Google_Api', 'ajax_test_connection' ] );
    }

    private function load_dependencies() {
        require_once WPSS_PLUGIN_DIR . 'includes/class-installer.php';
        require_once WPSS_PLUGIN_DIR . 'includes/class-google-api.php';
        require_once WPSS_PLUGIN_DIR . 'includes/class-column-manager.php';
        require_once WPSS_PLUGIN_DIR . 'includes/class-exporter.php';
        require_once WPSS_PLUGIN_DIR . 'includes/class-importer.php';
        require_once WPSS_PLUGIN_DIR . 'includes/class-acf-integration.php';
        require_once WPSS_PLUGIN_DIR . 'admin/class-admin-ui.php';
    }

    public function ajax_get_sheets() {
        check_ajax_referer( 'wpss_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission refusée.', 'wp-sheets-sync' ) );
        }
        $sheets = get_option( 'wpss_sheets', [] );
        wp_send_json_success( $sheets );
    }
}

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class WPSS_Installer {

    public static function activate() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table   = $wpdb->prefix . 'wpss_sheets';

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name        VARCHAR(191) NOT NULL,
            spreadsheet_id VARCHAR(191) NOT NULL,
            post_type   VARCHAR(191) NOT NULL DEFAULT 'post',
            columns     LONGTEXT NOT NULL,
            date_from   DATE DEFAULT NULL,
            date_to     DATE DEFAULT NULL,
            created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        add_option( 'wpss_version', WPSS_VERSION );
        add_option( 'wpss_google_credentials', '' );
        add_option( 'wpss_auth_type', 'oauth' );
    }

    public static function deactivate() {
        // Nothing destructive on deactivation
    }

    public static function uninstall() {
        global $wpdb;
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wpss_sheets" );
        delete_option( 'wpss_version' );
        delete_option( 'wpss_google_credentials' );
        delete_option( 'wpss_auth_type' );
        delete_option( 'wpss_oauth_token' );
    }
}

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class WPSS_Admin_UI {

    public function __construct() {
        add_action( 'admin_menu',            [ $this, 'register_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'admin_post_wpss_save_sheet',   [ $this, 'handle_save_sheet' ] );
        add_action( 'admin_post_wpss_delete_sheet', [ $this, 'handle_delete_sheet' ] );
        add_action( 'admin_post_wpss_save_settings', [ $this, 'handle_save_settings' ] );
        add_action( 'admin_post_wpss_oauth_callback', [ $this, 'handle_oauth_callback' ] );
    }

    public function register_menu() {
        add_menu_page(
            __( 'WP Sheets Sync', 'wp-sheets-sync' ),
            __( 'Sheets Sync', 'wp-sheets-sync' ),
            'manage_options',
            'wp-sheets-sync',
            [ $this, 'page_dashboard' ],
            'dashicons-table-col-after',
            30
        );
        add_submenu_page(
            'wp-sheets-sync',
            __( 'Tableau de bord', 'wp-sheets-sync' ),
            __( 'Tableau de bord', 'wp-sheets-sync' ),
            'manage_options',
            'wp-sheets-sync',
            [ $this, 'page_dashboard' ]
        );
        add_submenu_page(
            'wp-sheets-sync',
            __( 'Nouvelle feuille', 'wp-sheets-sync' ),
            __( '+ Nouvelle feuille', 'wp-sheets-sync' ),
            'manage_options',
            'wp-sheets-sync-new',
            [ $this, 'page_sheet_editor' ]
        );
        add_submenu_page(
            'wp-sheets-sync',
            __( 'Paramètres', 'wp-sheets-sync' ),
            __( 'Paramètres', 'wp-sheets-sync' ),
            'manage_options',
            'wp-sheets-sync-settings',
            [ $this, 'page_settings' ]
        );
    }

    public function enqueue_assets( $hook ) {
        if ( strpos( $hook, 'wp-sheets-sync' ) === false ) return;
        wp_enqueue_style(
            'wpss-admin',
            WPSS_PLUGIN_URL . 'admin/css/admin.css',
            [],
            WPSS_VERSION
        );
        wp_enqueue_script( 'jquery-ui-sortable' );
        wp_enqueue_script(
            'wpss-admin',
            WPSS_PLUGIN_URL . 'admin/js/admin.js',
            [ 'jquery', 'jquery-ui-sortable' ],
            WPSS_VERSION,
            true
        );
        wp_localize_script( 'wpss-admin', 'wpssData', [
            'nonce'   => wp_create_nonce( 'wpss_nonce' ),
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'i18n'    => [
                'exporting'    => __( 'Export en cours…', 'wp-sheets-sync' ),
                'importing'    => __( 'Import en cours…', 'wp-sheets-sync' ),
                'confirmClear' => __( 'Effacer toutes les données de cette feuille ?', 'wp-sheets-sync' ),
                'confirmDelete'=> __( 'Supprimer cette configuration ?', 'wp-sheets-sync' ),
                'error'        => __( 'Une erreur est survenue.', 'wp-sheets-sync' ),
            ],
        ] );
    }

    // -------------------------------------------------------------------------
    // Pages
    // -------------------------------------------------------------------------

    public function page_dashboard() {
        global $wpdb;
        $sheets = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wpss_sheets ORDER BY created_at DESC", ARRAY_A );
        require WPSS_PLUGIN_DIR . 'admin/views/dashboard.php';
    }

    public function page_sheet_editor() {
        global $wpdb;
        $sheet_id  = intval( $_GET['sheet_id'] ?? 0 );
        $sheet     = $sheet_id ? $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wpss_sheets WHERE id = %d", $sheet_id ),
            ARRAY_A
        ) : null;
        $post_types = self::get_available_post_types();
        $columns    = $sheet ? WPSS_Column_Manager::get_columns( $sheet_id ) : [];
        require WPSS_PLUGIN_DIR . 'admin/views/sheet-editor.php';
    }

    public function page_settings() {
        require WPSS_PLUGIN_DIR . 'admin/views/settings.php';
    }

    // -------------------------------------------------------------------------
    // Form handlers
    // -------------------------------------------------------------------------

    public function handle_save_sheet() {
        check_admin_referer( 'wpss_save_sheet' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Permission refusée.' );

        global $wpdb;
        $table = $wpdb->prefix . 'wpss_sheets';

        $data = [
            'name'           => sanitize_text_field( $_POST['name'] ?? '' ),
            'spreadsheet_id' => sanitize_text_field( $_POST['spreadsheet_id'] ?? '' ),
            'post_type'      => sanitize_key( $_POST['post_type'] ?? 'post' ),
            'date_from'      => sanitize_text_field( $_POST['date_from'] ?? '' ) ?: null,
            'date_to'        => sanitize_text_field( $_POST['date_to'] ?? '' ) ?: null,
        ];

        $sheet_id = intval( $_POST['sheet_id'] ?? 0 );
        if ( $sheet_id ) {
            $wpdb->update( $table, $data, [ 'id' => $sheet_id ], null, [ '%d' ] );
        } else {
            $data['columns'] = wp_json_encode( WPSS_Column_Manager::default_columns( $data['post_type'] ) );
            $wpdb->insert( $table, $data );
            $sheet_id = $wpdb->insert_id;
        }

        wp_redirect( add_query_arg( [
            'page'     => 'wp-sheets-sync-new',
            'sheet_id' => $sheet_id,
            'saved'    => 1,
        ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_delete_sheet() {
        check_admin_referer( 'wpss_delete_sheet' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Permission refusée.' );

        global $wpdb;
        $wpdb->delete( $wpdb->prefix . 'wpss_sheets', [ 'id' => intval( $_POST['sheet_id'] ?? 0 ) ], [ '%d' ] );
        wp_redirect( add_query_arg( [ 'page' => 'wp-sheets-sync', 'deleted' => 1 ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_save_settings() {
        check_admin_referer( 'wpss_save_settings' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Permission refusée.' );

        $auth_type = sanitize_key( $_POST['auth_type'] ?? 'service_account' );
        update_option( 'wpss_auth_type', $auth_type );

        if ( 'service_account' === $auth_type ) {
            $creds = wp_unslash( $_POST['google_credentials'] ?? '' );
            if ( $creds ) update_option( 'wpss_google_credentials', $creds );
        } else {
            update_option( 'wpss_oauth_client_id',     sanitize_text_field( $_POST['oauth_client_id'] ?? '' ) );
            update_option( 'wpss_oauth_client_secret', sanitize_text_field( $_POST['oauth_client_secret'] ?? '' ) );
        }

        wp_redirect( add_query_arg( [ 'page' => 'wp-sheets-sync-settings', 'saved' => 1 ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_oauth_callback() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Permission refusée.' );

        $code          = sanitize_text_field( $_GET['code'] ?? '' );
        $client_id     = get_option( 'wpss_oauth_client_id', '' );
        $client_secret = get_option( 'wpss_oauth_client_secret', '' );
        $redirect_uri  = admin_url( 'admin-post.php?action=wpss_oauth_callback' );

        $response = wp_remote_post( 'https://oauth2.googleapis.com/token', [
            'timeout' => 30,
            'body'    => compact( 'code', 'client_id', 'client_secret', 'redirect_uri' ) + [ 'grant_type' => 'authorization_code' ],
        ] );

        if ( ! is_wp_error( $response ) ) {
            $body = json_decode( wp_remote_retrieve_body( $response ), true );
            if ( ! empty( $body['access_token'] ) ) {
                update_option( 'wpss_oauth_token', [
                    'access_token'  => $body['access_token'],
                    'refresh_token' => $body['refresh_token'] ?? '',
                    'expires_at'    => time() + ( $body['expires_in'] ?? 3600 ),
                ] );
            }
        }
        wp_redirect( add_query_arg( [ 'page' => 'wp-sheets-sync-settings', 'oauth' => 1 ], admin_url( 'admin.php' ) ) );
        exit;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    public static function get_available_post_types() {
        return get_post_types( [ 'public' => true ], 'objects' );
    }
}

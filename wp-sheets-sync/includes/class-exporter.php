<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class WPSS_Exporter {

    /**
     * Exporte les posts d'une feuille vers Google Sheets.
     */
    public static function export( $sheet_id ) {
        global $wpdb;
        $sheet = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wpss_sheets WHERE id = %d", $sheet_id ),
            ARRAY_A
        );
        if ( ! $sheet ) {
            return new WP_Error( 'not_found', __( 'Configuration de feuille introuvable.', 'wp-sheets-sync' ) );
        }

        $columns   = WPSS_Column_Manager::get_enabled_columns( $sheet_id );
        $post_type = $sheet['post_type'];

        // Construire la requête WP_Query
        $args = [
            'post_type'      => $post_type,
            'posts_per_page' => -1,
            'post_status'    => 'any',
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ];

        if ( ! empty( $sheet['date_from'] ) || ! empty( $sheet['date_to'] ) ) {
            $args['date_query'] = [];
            if ( ! empty( $sheet['date_from'] ) ) {
                $args['date_query']['after'] = $sheet['date_from'];
            }
            if ( ! empty( $sheet['date_to'] ) ) {
                $args['date_query']['before'] = $sheet['date_to'];
            }
            $args['date_query']['inclusive'] = true;
        }

        $posts = get_posts( $args );

        // En-têtes
        $header = array_column( $columns, 'label' );
        $rows   = [ $header ];

        foreach ( $posts as $post ) {
            $row = [];
            foreach ( $columns as $col ) {
                $row[] = (string) WPSS_Column_Manager::get_post_value( $post, $col['key'] );
            }
            $rows[] = $row;
        }

        // Détermine le nom de la sous-feuille
        $post_type_obj = get_post_type_object( $post_type );
        $sheet_title   = $post_type_obj ? $post_type_obj->labels->name : $post_type;
        $range         = "'{$sheet_title}'!A1";

        $spreadsheet_id = $sheet['spreadsheet_id'];

        // S'assure que la sous-feuille existe
        $spreadsheet = WPSS_Google_Api::get_spreadsheet( $spreadsheet_id );
        if ( is_wp_error( $spreadsheet ) ) return $spreadsheet;

        $existing_titles = array_column(
            array_column( $spreadsheet['sheets'] ?? [], 'properties' ),
            'title'
        );

        if ( ! in_array( $sheet_title, $existing_titles, true ) ) {
            $result = WPSS_Google_Api::add_sheet( $spreadsheet_id, $sheet_title );
            if ( is_wp_error( $result ) ) return $result;
        }

        // Vide la plage puis écrit les données
        WPSS_Google_Api::clear_values( $spreadsheet_id, "'{$sheet_title}'" );
        $result = WPSS_Google_Api::update_values( $spreadsheet_id, $range, $rows );
        if ( is_wp_error( $result ) ) return $result;

        // Met à jour la date de synchronisation
        $wpdb->update(
            $wpdb->prefix . 'wpss_sheets',
            [ 'updated_at' => current_time( 'mysql' ) ],
            [ 'id' => $sheet_id ]
        );

        return [
            'rows_exported' => count( $rows ) - 1,
            'sheet_title'   => $sheet_title,
        ];
    }

    // -------------------------------------------------------------------------
    // AJAX
    // -------------------------------------------------------------------------

    public static function ajax_export() {
        check_ajax_referer( 'wpss_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission refusée.', 'wp-sheets-sync' ) );
        }

        $sheet_id = intval( $_POST['sheet_id'] ?? 0 );
        if ( ! $sheet_id ) {
            wp_send_json_error( __( 'ID de feuille manquant.', 'wp-sheets-sync' ) );
        }

        $result = self::export( $sheet_id );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }

        wp_send_json_success( sprintf(
            __( '%d articles exportés vers « %s ».', 'wp-sheets-sync' ),
            $result['rows_exported'],
            $result['sheet_title']
        ) );
    }

    public static function ajax_clear_sheet() {
        check_ajax_referer( 'wpss_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission refusée.', 'wp-sheets-sync' ) );
        }

        $sheet_id = intval( $_POST['sheet_id'] ?? 0 );
        if ( ! $sheet_id ) {
            wp_send_json_error( __( 'ID de feuille manquant.', 'wp-sheets-sync' ) );
        }

        global $wpdb;
        $sheet = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wpss_sheets WHERE id = %d", $sheet_id ),
            ARRAY_A
        );
        if ( ! $sheet ) {
            wp_send_json_error( __( 'Feuille introuvable.', 'wp-sheets-sync' ) );
        }

        $post_type_obj = get_post_type_object( $sheet['post_type'] );
        $sheet_title   = $post_type_obj ? $post_type_obj->labels->name : $sheet['post_type'];

        $result = WPSS_Google_Api::clear_values( $sheet['spreadsheet_id'], "'{$sheet_title}'" );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }

        wp_send_json_success( __( 'Feuille effacée avec succès.', 'wp-sheets-sync' ) );
    }

    /**
     * Génère une URL de téléchargement CSV depuis Google Sheets.
     */
    public static function get_download_url( $spreadsheet_id, $sheet_title ) {
        $info = WPSS_Google_Api::get_spreadsheet( $spreadsheet_id );
        if ( is_wp_error( $info ) ) return $info;

        foreach ( $info['sheets'] ?? [] as $s ) {
            if ( ( $s['properties']['title'] ?? '' ) === $sheet_title ) {
                $gid = $s['properties']['sheetId'];
                return "https://docs.google.com/spreadsheets/d/{$spreadsheet_id}/export?format=csv&gid={$gid}";
            }
        }
        return new WP_Error( 'sheet_not_found', __( 'Sous-feuille introuvable.', 'wp-sheets-sync' ) );
    }
}

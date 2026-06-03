<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class WPSS_Column_Manager {

    /**
     * Colonnes natives WordPress disponibles.
     */
    public static function default_columns( $post_type = 'post' ) {
        $cols = [
            [ 'key' => 'ID',             'label' => 'ID',              'enabled' => true ],
            [ 'key' => 'post_title',     'label' => 'Titre',           'enabled' => true ],
            [ 'key' => 'post_status',    'label' => 'Statut',          'enabled' => true ],
            [ 'key' => 'post_date',      'label' => 'Date de publication', 'enabled' => true ],
            [ 'key' => 'post_modified',  'label' => 'Dernière modification', 'enabled' => true ],
            [ 'key' => 'post_author',    'label' => 'Auteur',          'enabled' => true ],
            [ 'key' => 'post_content',   'label' => 'Contenu',         'enabled' => false ],
            [ 'key' => 'post_excerpt',   'label' => 'Extrait',         'enabled' => false ],
            [ 'key' => 'post_name',      'label' => 'Slug',            'enabled' => true ],
            [ 'key' => 'post_parent',    'label' => 'Parent ID',       'enabled' => false ],
            [ 'key' => 'menu_order',     'label' => 'Ordre de menu',   'enabled' => false ],
            [ 'key' => 'comment_count',  'label' => 'Commentaires',    'enabled' => false ],
            [ 'key' => 'guid',           'label' => 'URL',             'enabled' => false ],
            [ 'key' => 'post_thumbnail', 'label' => 'Image à la une (URL)', 'enabled' => false ],
            [ 'key' => 'post_categories','label' => 'Catégories',      'enabled' => false ],
            [ 'key' => 'post_tags',      'label' => 'Étiquettes',      'enabled' => false ],
        ];

        // Ajoute les taxonomies du type de publication
        $taxonomies = get_object_taxonomies( $post_type, 'objects' );
        foreach ( $taxonomies as $tax ) {
            if ( in_array( $tax->name, [ 'category', 'post_tag' ], true ) ) continue;
            $cols[] = [
                'key'     => 'tax_' . $tax->name,
                'label'   => $tax->label,
                'enabled' => false,
            ];
        }

        // Ajoute les champs ACF si disponibles
        if ( class_exists( 'ACF' ) || function_exists( 'acf_get_field_groups' ) ) {
            $acf_cols = WPSS_Acf_Integration::get_columns( $post_type );
            $cols     = array_merge( $cols, $acf_cols );
        }

        return $cols;
    }

    /**
     * Récupère la config de colonnes enregistrée pour une feuille.
     */
    public static function get_columns( $sheet_id ) {
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare( "SELECT columns, post_type FROM {$wpdb->prefix}wpss_sheets WHERE id = %d", $sheet_id ),
            ARRAY_A
        );
        if ( ! $row ) return [];
        $saved = json_decode( $row['columns'], true );
        if ( ! $saved ) {
            return self::default_columns( $row['post_type'] );
        }
        return $saved;
    }

    /**
     * Retourne uniquement les colonnes actives, dans l'ordre enregistré.
     */
    public static function get_enabled_columns( $sheet_id ) {
        return array_values( array_filter( self::get_columns( $sheet_id ), fn( $c ) => ! empty( $c['enabled'] ) ) );
    }

    /**
     * Valeur d'une colonne pour un post donné.
     */
    public static function get_post_value( $post, $key ) {
        if ( str_starts_with( $key, 'tax_' ) ) {
            $tax   = substr( $key, 4 );
            $terms = get_the_terms( $post->ID, $tax );
            return $terms ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '';
        }

        if ( str_starts_with( $key, 'acf_' ) ) {
            return WPSS_Acf_Integration::get_value( substr( $key, 4 ), $post->ID );
        }

        switch ( $key ) {
            case 'post_author':
                return get_the_author_meta( 'display_name', $post->post_author );
            case 'post_thumbnail':
                return get_the_post_thumbnail_url( $post->ID, 'full' ) ?: '';
            case 'post_categories':
                $cats = get_the_category( $post->ID );
                return $cats ? implode( ', ', wp_list_pluck( $cats, 'name' ) ) : '';
            case 'post_tags':
                $tags = get_the_tags( $post->ID );
                return $tags ? implode( ', ', wp_list_pluck( $tags, 'name' ) ) : '';
            default:
                return $post->$key ?? get_post_meta( $post->ID, $key, true );
        }
    }

    // -------------------------------------------------------------------------
    // AJAX
    // -------------------------------------------------------------------------

    public static function ajax_save_columns() {
        check_ajax_referer( 'wpss_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission refusée.', 'wp-sheets-sync' ) );
        }

        $sheet_id = intval( $_POST['sheet_id'] ?? 0 );
        $columns  = json_decode( wp_unslash( $_POST['columns'] ?? '[]' ), true );

        if ( ! $sheet_id || ! is_array( $columns ) ) {
            wp_send_json_error( __( 'Données invalides.', 'wp-sheets-sync' ) );
        }

        // Sanitize
        $columns = array_map( function ( $col ) {
            return [
                'key'     => sanitize_key( $col['key'] ?? '' ),
                'label'   => sanitize_text_field( $col['label'] ?? '' ),
                'enabled' => ! empty( $col['enabled'] ),
            ];
        }, $columns );

        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'wpss_sheets',
            [ 'columns' => wp_json_encode( $columns ) ],
            [ 'id'      => $sheet_id ],
            [ '%s' ],
            [ '%d' ]
        );

        wp_send_json_success( __( 'Colonnes enregistrées.', 'wp-sheets-sync' ) );
    }
}

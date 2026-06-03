<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class WPSS_Importer {

    /**
     * Importe les lignes Google Sheets dans WordPress.
     * Stratégie : si une ligne a un ID WordPress valide, on met à jour ; sinon on crée.
     */
    public static function import( $sheet_id ) {
        global $wpdb;
        $sheet = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wpss_sheets WHERE id = %d", $sheet_id ),
            ARRAY_A
        );
        if ( ! $sheet ) {
            return new WP_Error( 'not_found', __( 'Configuration de feuille introuvable.', 'wp-sheets-sync' ) );
        }

        $post_type     = $sheet['post_type'];
        $post_type_obj = get_post_type_object( $post_type );
        $sheet_title   = $post_type_obj ? $post_type_obj->labels->name : $post_type;
        $range         = "'{$sheet_title}'!A1:ZZ";

        $data = WPSS_Google_Api::get_values( $sheet['spreadsheet_id'], $range );
        if ( is_wp_error( $data ) ) return $data;

        $all_rows = $data['values'] ?? [];
        if ( count( $all_rows ) < 2 ) {
            return [ 'created' => 0, 'updated' => 0, 'skipped' => 0 ];
        }

        $header_row = array_shift( $all_rows );
        $columns    = WPSS_Column_Manager::get_enabled_columns( $sheet_id );
        $key_by_label = [];
        foreach ( $columns as $col ) {
            $key_by_label[ $col['label'] ] = $col['key'];
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ( $all_rows as $row ) {
            // Mappe les cellules vers les clés WordPress
            $data_map = [];
            foreach ( $header_row as $i => $label ) {
                $key = $key_by_label[ $label ] ?? null;
                if ( $key ) {
                    $data_map[ $key ] = $row[ $i ] ?? '';
                }
            }

            if ( empty( $data_map ) ) {
                $skipped++;
                continue;
            }

            $post_id = intval( $data_map['ID'] ?? 0 );
            $result  = $post_id ? self::update_post( $post_id, $post_type, $data_map ) : self::create_post( $post_type, $data_map );

            if ( is_wp_error( $result ) ) {
                $skipped++;
                continue;
            }
            $post_id ? $updated++ : $created++;
        }

        return compact( 'created', 'updated', 'skipped' );
    }

    private static function create_post( $post_type, $data ) {
        $args = self::map_post_args( $post_type, $data );
        $id   = wp_insert_post( $args, true );
        if ( is_wp_error( $id ) ) return $id;
        self::save_meta_and_terms( $id, $data );
        return $id;
    }

    private static function update_post( $post_id, $post_type, $data ) {
        if ( get_post_type( $post_id ) !== $post_type ) {
            return new WP_Error( 'type_mismatch', 'Type de publication incorrect.' );
        }
        $args       = self::map_post_args( $post_type, $data );
        $args['ID'] = $post_id;
        $result     = wp_update_post( $args, true );
        if ( is_wp_error( $result ) ) return $result;
        self::save_meta_and_terms( $post_id, $data );
        return $result;
    }

    private static function map_post_args( $post_type, $data ) {
        $native_keys = [
            'post_title', 'post_content', 'post_excerpt', 'post_status',
            'post_name', 'post_date', 'post_parent', 'menu_order', 'post_author',
        ];
        $args = [ 'post_type' => $post_type ];
        foreach ( $native_keys as $k ) {
            if ( isset( $data[ $k ] ) && $data[ $k ] !== '' ) {
                $args[ $k ] = $data[ $k ];
            }
        }
        if ( empty( $args['post_status'] ) ) {
            $args['post_status'] = 'draft';
        }
        return $args;
    }

    private static function save_meta_and_terms( $post_id, $data ) {
        foreach ( $data as $key => $value ) {
            if ( str_starts_with( $key, 'acf_' ) ) {
                WPSS_Acf_Integration::update_value( substr( $key, 4 ), $post_id, $value );
                continue;
            }
            if ( str_starts_with( $key, 'tax_' ) ) {
                $tax   = substr( $key, 4 );
                $names = array_filter( array_map( 'trim', explode( ',', $value ) ) );
                $term_ids = [];
                foreach ( $names as $name ) {
                    $term = get_term_by( 'name', $name, $tax );
                    if ( ! $term ) {
                        $inserted = wp_insert_term( $name, $tax );
                        if ( ! is_wp_error( $inserted ) ) {
                            $term_ids[] = $inserted['term_id'];
                        }
                    } else {
                        $term_ids[] = $term->term_id;
                    }
                }
                wp_set_object_terms( $post_id, $term_ids, $tax );
                continue;
            }
            if ( $key === 'post_categories' ) {
                $names    = array_filter( array_map( 'trim', explode( ',', $value ) ) );
                $cat_ids  = [];
                foreach ( $names as $name ) {
                    $cat = get_category_by_slug( sanitize_title( $name ) );
                    if ( ! $cat ) {
                        $cat_ids[] = wp_create_category( $name );
                    } else {
                        $cat_ids[] = $cat->term_id;
                    }
                }
                wp_set_post_categories( $post_id, $cat_ids );
                continue;
            }
            if ( $key === 'post_tags' ) {
                wp_set_post_tags( $post_id, $value );
                continue;
            }
            if ( $key === 'post_thumbnail' && filter_var( $value, FILTER_VALIDATE_URL ) ) {
                self::set_thumbnail_from_url( $post_id, $value );
                continue;
            }
            // Champ méta générique
            if ( ! in_array( $key, [ 'ID', 'post_title', 'post_content', 'post_excerpt',
                'post_status', 'post_name', 'post_date', 'post_parent', 'menu_order',
                'post_author', 'post_modified', 'guid', 'comment_count' ], true ) ) {
                update_post_meta( $post_id, $key, $value );
            }
        }
    }

    private static function set_thumbnail_from_url( $post_id, $url ) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $tmp  = download_url( $url );
        if ( is_wp_error( $tmp ) ) return;

        $file_array = [
            'name'     => basename( parse_url( $url, PHP_URL_PATH ) ),
            'tmp_name' => $tmp,
        ];
        $attach_id = media_handle_sideload( $file_array, $post_id );
        if ( ! is_wp_error( $attach_id ) ) {
            set_post_thumbnail( $post_id, $attach_id );
        }
    }

    // -------------------------------------------------------------------------
    // AJAX
    // -------------------------------------------------------------------------

    public static function ajax_import() {
        check_ajax_referer( 'wpss_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission refusée.', 'wp-sheets-sync' ) );
        }

        $sheet_id = intval( $_POST['sheet_id'] ?? 0 );
        if ( ! $sheet_id ) {
            wp_send_json_error( __( 'ID de feuille manquant.', 'wp-sheets-sync' ) );
        }

        $result = self::import( $sheet_id );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }

        wp_send_json_success( sprintf(
            __( 'Import terminé : %d créé(s), %d mis à jour, %d ignoré(s).', 'wp-sheets-sync' ),
            $result['created'],
            $result['updated'],
            $result['skipped']
        ) );
    }
}

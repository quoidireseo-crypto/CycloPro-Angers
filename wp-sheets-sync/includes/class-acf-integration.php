<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Intégration ACF (Lite & Pro).
 * Toutes les méthodes vérifient d'abord si ACF est actif.
 */
class WPSS_Acf_Integration {

    public static function is_active() {
        return class_exists( 'ACF' ) || function_exists( 'acf_get_field_groups' );
    }

    /**
     * Retourne les colonnes ACF pour un type de publication.
     */
    public static function get_columns( $post_type ) {
        if ( ! self::is_active() ) return [];

        $groups = acf_get_field_groups( [ 'post_type' => $post_type ] );
        $cols   = [];

        foreach ( $groups as $group ) {
            $fields = acf_get_fields( $group['key'] );
            if ( ! $fields ) continue;
            foreach ( $fields as $field ) {
                $cols[] = [
                    'key'     => 'acf_' . $field['name'],
                    'label'   => '[ACF] ' . $field['label'],
                    'enabled' => false,
                    'acf_type'=> $field['type'],
                ];
            }
        }
        return $cols;
    }

    public static function get_value( $field_name, $post_id ) {
        if ( ! self::is_active() ) return '';
        $value = get_field( $field_name, $post_id );
        return is_array( $value ) ? implode( ', ', $value ) : (string) ( $value ?? '' );
    }

    public static function update_value( $field_name, $post_id, $value ) {
        if ( ! self::is_active() ) return;
        update_field( $field_name, $value, $post_id );
    }
}

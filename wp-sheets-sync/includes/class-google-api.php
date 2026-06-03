<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Wrapper autour de l'API Google Sheets v4 (HTTP pur, sans SDK externe).
 */
class WPSS_Google_Api {

    private static $token_cache = null;

    // -------------------------------------------------------------------------
    // Authentification
    // -------------------------------------------------------------------------

    public static function get_access_token() {
        if ( self::$token_cache ) {
            return self::$token_cache;
        }

        $auth_type = get_option( 'wpss_auth_type', 'service_account' );

        if ( 'service_account' === $auth_type ) {
            return self::token_from_service_account();
        }
        return self::token_from_oauth();
    }

    private static function token_from_service_account() {
        $credentials = get_option( 'wpss_google_credentials', '' );
        if ( empty( $credentials ) ) {
            return new WP_Error( 'no_credentials', __( 'Aucune clé de compte de service configurée.', 'wp-sheets-sync' ) );
        }
        $json = json_decode( $credentials, true );
        if ( ! $json || empty( $json['private_key'] ) ) {
            return new WP_Error( 'invalid_credentials', __( 'Clé de compte de service invalide.', 'wp-sheets-sync' ) );
        }

        $now   = time();
        $claim = [
            'iss'   => $json['client_email'],
            'scope' => 'https://www.googleapis.com/auth/spreadsheets',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'iat'   => $now,
            'exp'   => $now + 3600,
        ];

        $jwt = self::build_jwt( $claim, $json['private_key'] );
        if ( is_wp_error( $jwt ) ) {
            return $jwt;
        }

        $response = wp_remote_post( 'https://oauth2.googleapis.com/token', [
            'timeout' => 30,
            'body'    => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ],
        ] );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $body['access_token'] ) ) {
            return new WP_Error( 'token_error', $body['error_description'] ?? __( 'Impossible d\'obtenir un token.', 'wp-sheets-sync' ) );
        }

        self::$token_cache = $body['access_token'];
        return self::$token_cache;
    }

    private static function token_from_oauth() {
        $token_data = get_option( 'wpss_oauth_token', [] );
        if ( ! empty( $token_data['access_token'] ) && ( $token_data['expires_at'] ?? 0 ) > time() + 60 ) {
            self::$token_cache = $token_data['access_token'];
            return self::$token_cache;
        }
        if ( ! empty( $token_data['refresh_token'] ) ) {
            return self::refresh_oauth_token( $token_data['refresh_token'] );
        }
        return new WP_Error( 'no_oauth_token', __( 'Authentification OAuth requise.', 'wp-sheets-sync' ) );
    }

    public static function refresh_oauth_token( $refresh_token ) {
        $client_id     = get_option( 'wpss_oauth_client_id', '' );
        $client_secret = get_option( 'wpss_oauth_client_secret', '' );

        $response = wp_remote_post( 'https://oauth2.googleapis.com/token', [
            'timeout' => 30,
            'body'    => [
                'client_id'     => $client_id,
                'client_secret' => $client_secret,
                'refresh_token' => $refresh_token,
                'grant_type'    => 'refresh_token',
            ],
        ] );

        if ( is_wp_error( $response ) ) return $response;
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $body['access_token'] ) ) {
            return new WP_Error( 'refresh_error', $body['error_description'] ?? 'Refresh failed' );
        }

        $token_data = [
            'access_token'  => $body['access_token'],
            'refresh_token' => $refresh_token,
            'expires_at'    => time() + ( $body['expires_in'] ?? 3600 ),
        ];
        update_option( 'wpss_oauth_token', $token_data );
        self::$token_cache = $body['access_token'];
        return self::$token_cache;
    }

    // -------------------------------------------------------------------------
    // Opérations Sheets
    // -------------------------------------------------------------------------

    public static function get_spreadsheet( $spreadsheet_id ) {
        return self::request( 'GET', "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}" );
    }

    public static function get_values( $spreadsheet_id, $range ) {
        $range_enc = rawurlencode( $range );
        return self::request( 'GET', "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$range_enc}" );
    }

    public static function update_values( $spreadsheet_id, $range, $values ) {
        $range_enc = rawurlencode( $range );
        return self::request(
            'PUT',
            "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$range_enc}?valueInputOption=USER_ENTERED",
            [ 'range' => $range, 'majorDimension' => 'ROWS', 'values' => $values ]
        );
    }

    public static function append_values( $spreadsheet_id, $range, $values ) {
        $range_enc = rawurlencode( $range );
        return self::request(
            'POST',
            "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$range_enc}:append?valueInputOption=USER_ENTERED&insertDataOption=INSERT_ROWS",
            [ 'range' => $range, 'majorDimension' => 'ROWS', 'values' => $values ]
        );
    }

    public static function clear_values( $spreadsheet_id, $range ) {
        $range_enc = rawurlencode( $range );
        return self::request(
            'POST',
            "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$range_enc}:clear"
        );
    }

    public static function batch_update( $spreadsheet_id, $requests ) {
        return self::request(
            'POST',
            "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}:batchUpdate",
            [ 'requests' => $requests ]
        );
    }

    public static function add_sheet( $spreadsheet_id, $title ) {
        return self::batch_update( $spreadsheet_id, [
            [ 'addSheet' => [ 'properties' => [ 'title' => $title ] ] ],
        ] );
    }

    public static function create_spreadsheet( $title ) {
        return self::request(
            'POST',
            'https://sheets.googleapis.com/v4/spreadsheets',
            [ 'properties' => [ 'title' => $title ] ]
        );
    }

    // -------------------------------------------------------------------------
    // HTTP helper
    // -------------------------------------------------------------------------

    public static function request( $method, $url, $body = null ) {
        $token = self::get_access_token();
        if ( is_wp_error( $token ) ) return $token;

        $args = [
            'method'  => $method,
            'timeout' => 60,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
        ];
        if ( $body !== null ) {
            $args['body'] = wp_json_encode( $body );
        }

        $response = wp_remote_request( $url, $args );
        if ( is_wp_error( $response ) ) return $response;

        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code >= 400 ) {
            $msg = $data['error']['message'] ?? "HTTP {$code}";
            return new WP_Error( 'api_error', $msg, [ 'status' => $code ] );
        }
        return $data;
    }

    // -------------------------------------------------------------------------
    // JWT (RS256) pour Service Account
    // -------------------------------------------------------------------------

    private static function build_jwt( $claim, $private_key ) {
        $header  = self::base64url( wp_json_encode( [ 'alg' => 'RS256', 'typ' => 'JWT' ] ) );
        $payload = self::base64url( wp_json_encode( $claim ) );

        $data = $header . '.' . $payload;

        if ( ! function_exists( 'openssl_sign' ) ) {
            return new WP_Error( 'openssl_missing', __( 'L\'extension OpenSSL PHP est requise.', 'wp-sheets-sync' ) );
        }

        $ok = openssl_sign( $data, $signature, $private_key, OPENSSL_ALGO_SHA256 );
        if ( ! $ok ) {
            return new WP_Error( 'jwt_sign_error', __( 'Impossible de signer le JWT.', 'wp-sheets-sync' ) );
        }
        return $data . '.' . self::base64url( $signature );
    }

    private static function base64url( $input ) {
        return rtrim( strtr( base64_encode( $input ), '+/', '-_' ), '=' );
    }

    // -------------------------------------------------------------------------
    // AJAX test connexion
    // -------------------------------------------------------------------------

    public static function ajax_test_connection() {
        check_ajax_referer( 'wpss_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission refusée.', 'wp-sheets-sync' ) );
        }
        $token = self::get_access_token();
        if ( is_wp_error( $token ) ) {
            wp_send_json_error( $token->get_error_message() );
        }
        wp_send_json_success( __( 'Connexion Google réussie !', 'wp-sheets-sync' ) );
    }
}

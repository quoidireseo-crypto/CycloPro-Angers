<?php if ( ! defined( 'ABSPATH' ) ) exit;
$auth_type     = get_option( 'wpss_auth_type', 'service_account' );
$credentials   = get_option( 'wpss_google_credentials', '' );
$client_id     = get_option( 'wpss_oauth_client_id', '' );
$client_secret = get_option( 'wpss_oauth_client_secret', '' );
$oauth_token   = get_option( 'wpss_oauth_token', [] );
$redirect_uri  = admin_url( 'admin-post.php?action=wpss_oauth_callback' );
$oauth_url     = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( [
    'client_id'     => $client_id,
    'redirect_uri'  => $redirect_uri,
    'response_type' => 'code',
    'scope'         => 'https://www.googleapis.com/auth/spreadsheets',
    'access_type'   => 'offline',
    'prompt'        => 'consent',
] );
?>
<div class="wrap wpss-wrap">
    <h1 class="wpss-page-title">
        <span class="dashicons dashicons-admin-settings"></span>
        <?php _e( 'WP Sheets Sync — Paramètres', 'wp-sheets-sync' ); ?>
    </h1>

    <?php if ( isset( $_GET['saved'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php _e( 'Paramètres enregistrés.', 'wp-sheets-sync' ); ?></p></div>
    <?php endif; ?>
    <?php if ( isset( $_GET['oauth'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php _e( 'Connexion OAuth Google réussie !', 'wp-sheets-sync' ); ?></p></div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'wpss_save_settings' ); ?>
        <input type="hidden" name="action" value="wpss_save_settings">

        <div class="wpss-box">
            <h2><?php _e( 'Méthode d\'authentification Google', 'wp-sheets-sync' ); ?></h2>

            <table class="form-table">
                <tr>
                    <th><?php _e( 'Type d\'authentification', 'wp-sheets-sync' ); ?></th>
                    <td>
                        <label>
                            <input type="radio" name="auth_type" value="service_account"
                                <?php checked( $auth_type, 'service_account' ); ?>>
                            <?php _e( 'Compte de service (recommandé pour les serveurs)', 'wp-sheets-sync' ); ?>
                        </label>
                        <br><br>
                        <label>
                            <input type="radio" name="auth_type" value="oauth"
                                <?php checked( $auth_type, 'oauth' ); ?>>
                            <?php _e( 'OAuth 2.0 (accès au compte Google personnel)', 'wp-sheets-sync' ); ?>
                        </label>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Service Account -->
        <div class="wpss-box wpss-auth-panel" id="wpss-panel-service-account"
            style="<?php echo 'service_account' !== $auth_type ? 'display:none' : ''; ?>">
            <h2><?php _e( 'Clé de compte de service', 'wp-sheets-sync' ); ?></h2>

            <p class="description">
                <?php _e( 'Téléchargez la clé JSON depuis la Console Google Cloud → IAM et administration → Comptes de service.', 'wp-sheets-sync' ); ?>
                <?php _e( 'Partagez ensuite chaque tableur avec l\'adresse e-mail du compte de service.', 'wp-sheets-sync' ); ?>
            </p>

            <table class="form-table">
                <tr>
                    <th><label for="google_credentials"><?php _e( 'Clé JSON', 'wp-sheets-sync' ); ?></label></th>
                    <td>
                        <textarea id="google_credentials" name="google_credentials" rows="12" class="large-text code"
                            placeholder='{"type":"service_account","project_id":"...","private_key":"-----BEGIN RSA PRIVATE KEY-----\n...\n-----END RSA PRIVATE KEY-----\n","client_email":"...@....iam.gserviceaccount.com",...}'
                        ><?php echo esc_textarea( $credentials ); ?></textarea>
                        <p class="description"><?php _e( 'Collez ici le contenu complet du fichier JSON.', 'wp-sheets-sync' ); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- OAuth -->
        <div class="wpss-box wpss-auth-panel" id="wpss-panel-oauth"
            style="<?php echo 'oauth' !== $auth_type ? 'display:none' : ''; ?>">
            <h2><?php _e( 'OAuth 2.0', 'wp-sheets-sync' ); ?></h2>

            <p class="description">
                <?php _e( 'Créez des identifiants OAuth dans la Console Google Cloud → API et services → Identifiants.', 'wp-sheets-sync' ); ?>
                <?php printf(
                    __( 'Ajoutez cet URI de redirection autorisé : <code>%s</code>', 'wp-sheets-sync' ),
                    esc_html( $redirect_uri )
                ); ?>
            </p>

            <table class="form-table">
                <tr>
                    <th><label for="oauth_client_id"><?php _e( 'Client ID', 'wp-sheets-sync' ); ?></label></th>
                    <td>
                        <input type="text" id="oauth_client_id" name="oauth_client_id" class="regular-text"
                            value="<?php echo esc_attr( $client_id ); ?>">
                    </td>
                </tr>
                <tr>
                    <th><label for="oauth_client_secret"><?php _e( 'Client Secret', 'wp-sheets-sync' ); ?></label></th>
                    <td>
                        <input type="password" id="oauth_client_secret" name="oauth_client_secret" class="regular-text"
                            value="<?php echo esc_attr( $client_secret ); ?>">
                    </td>
                </tr>
                <tr>
                    <th><?php _e( 'Statut de connexion', 'wp-sheets-sync' ); ?></th>
                    <td>
                        <?php if ( ! empty( $oauth_token['access_token'] ) ) : ?>
                            <span class="wpss-status-connected">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <?php _e( 'Connecté à Google', 'wp-sheets-sync' ); ?>
                            </span>
                        <?php else : ?>
                            <span class="wpss-status-disconnected">
                                <span class="dashicons dashicons-warning"></span>
                                <?php _e( 'Non connecté', 'wp-sheets-sync' ); ?>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>

            <?php if ( $client_id ) : ?>
                <p>
                    <a href="<?php echo esc_url( $oauth_url ); ?>" class="button button-secondary">
                        <span class="dashicons dashicons-google"></span>
                        <?php _e( 'Autoriser l\'accès à Google', 'wp-sheets-sync' ); ?>
                    </a>
                </p>
            <?php endif; ?>
        </div>

        <p class="submit">
            <button type="submit" class="button button-primary button-large">
                <?php _e( 'Enregistrer les paramètres', 'wp-sheets-sync' ); ?>
            </button>
        </p>
    </form>

    <!-- Test de connexion -->
    <div class="wpss-box">
        <h2><?php _e( 'Test de connexion', 'wp-sheets-sync' ); ?></h2>
        <button type="button" id="wpss-test-connection" class="button button-secondary button-large">
            <span class="dashicons dashicons-cloud-upload"></span>
            <?php _e( 'Tester la connexion Google API', 'wp-sheets-sync' ); ?>
        </button>
        <div id="wpss-test-result" class="wpss-feedback" style="margin-top:12px;"></div>
    </div>

    <!-- Info version -->
    <div class="wpss-box wpss-info-box">
        <p>
            <strong><?php _e( 'WP Sheets Sync', 'wp-sheets-sync' ); ?></strong>
            v<?php echo esc_html( WPSS_VERSION ); ?>
            &nbsp;|&nbsp;
            <a href="https://developers.google.com/sheets/api/guides/concepts" target="_blank" rel="noopener noreferrer">
                <?php _e( 'Documentation Google Sheets API', 'wp-sheets-sync' ); ?>
            </a>
        </p>
    </div>
</div>

<script>
(function($){
    $('input[name="auth_type"]').on('change', function(){
        $('.wpss-auth-panel').hide();
        $('#wpss-panel-' + $(this).val().replace('_','-')).show();
    });
    $('#wpss-test-connection').on('click', function(){
        var $btn = $(this).prop('disabled', true).text('<?php esc_html_e( 'Test en cours…', 'wp-sheets-sync' ); ?>');
        $.post(wpssData.ajaxUrl, { action: 'wpss_test_connection', nonce: wpssData.nonce }, function(r){
            var $el = $('#wpss-test-result');
            $el.removeClass('wpss-success wpss-error').addClass(r.success ? 'wpss-success' : 'wpss-error')
               .html(r.data).show();
            $btn.prop('disabled', false).text('<?php esc_html_e( 'Tester la connexion Google API', 'wp-sheets-sync' ); ?>');
        });
    });
})(jQuery);
</script>

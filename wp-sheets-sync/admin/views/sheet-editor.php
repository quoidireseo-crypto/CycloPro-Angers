<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap wpss-wrap">
    <h1 class="wpss-page-title">
        <span class="dashicons dashicons-table-col-after"></span>
        <?php echo $sheet ? esc_html( $sheet['name'] ) : __( 'Nouvelle feuille Google', 'wp-sheets-sync' ); ?>
    </h1>

    <?php if ( isset( $_GET['saved'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php _e( 'Feuille enregistrée.', 'wp-sheets-sync' ); ?></p></div>
    <?php endif; ?>

    <div class="wpss-editor-layout">

        <!-- Formulaire principal -->
        <div class="wpss-editor-main">
            <div class="wpss-box">
                <h2><?php _e( 'Configuration de la feuille', 'wp-sheets-sync' ); ?></h2>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <?php wp_nonce_field( 'wpss_save_sheet' ); ?>
                    <input type="hidden" name="action"   value="wpss_save_sheet">
                    <input type="hidden" name="sheet_id" value="<?php echo esc_attr( $sheet['id'] ?? 0 ); ?>">

                    <table class="form-table">
                        <tr>
                            <th><label for="wpss_name"><?php _e( 'Nom de la feuille', 'wp-sheets-sync' ); ?></label></th>
                            <td>
                                <input type="text" id="wpss_name" name="name" class="regular-text"
                                    value="<?php echo esc_attr( $sheet['name'] ?? '' ); ?>" required>
                                <p class="description"><?php _e( 'Nom interne pour identifier cette configuration.', 'wp-sheets-sync' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="wpss_spreadsheet_id"><?php _e( 'ID Google Spreadsheet', 'wp-sheets-sync' ); ?></label></th>
                            <td>
                                <input type="text" id="wpss_spreadsheet_id" name="spreadsheet_id" class="regular-text"
                                    value="<?php echo esc_attr( $sheet['spreadsheet_id'] ?? '' ); ?>" required>
                                <p class="description">
                                    <?php _e( 'L\'ID se trouve dans l\'URL du tableur :', 'wp-sheets-sync' ); ?>
                                    <code>https://docs.google.com/spreadsheets/d/<strong>[ID]</strong>/edit</code>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="wpss_post_type"><?php _e( 'Type de publication', 'wp-sheets-sync' ); ?></label></th>
                            <td>
                                <select id="wpss_post_type" name="post_type" class="regular-text" <?php echo $sheet ? 'disabled' : ''; ?>>
                                    <?php foreach ( $post_types as $pt ) : ?>
                                        <option value="<?php echo esc_attr( $pt->name ); ?>"
                                            <?php selected( $sheet['post_type'] ?? 'post', $pt->name ); ?>>
                                            <?php echo esc_html( $pt->labels->name ); ?> (<?php echo esc_html( $pt->name ); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if ( $sheet ) : ?>
                                    <input type="hidden" name="post_type" value="<?php echo esc_attr( $sheet['post_type'] ); ?>">
                                    <p class="description"><?php _e( 'Le type de publication ne peut pas être modifié après la création.', 'wp-sheets-sync' ); ?></p>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th><?php _e( 'Filtre par date', 'wp-sheets-sync' ); ?></th>
                            <td>
                                <label><?php _e( 'Du :', 'wp-sheets-sync' ); ?>
                                    <input type="date" name="date_from" value="<?php echo esc_attr( $sheet['date_from'] ?? '' ); ?>">
                                </label>
                                &nbsp;&nbsp;
                                <label><?php _e( 'Au :', 'wp-sheets-sync' ); ?>
                                    <input type="date" name="date_to" value="<?php echo esc_attr( $sheet['date_to'] ?? '' ); ?>">
                                </label>
                                <p class="description"><?php _e( 'Laissez vide pour exporter/importer toutes les dates.', 'wp-sheets-sync' ); ?></p>
                            </td>
                        </tr>
                    </table>

                    <p class="submit">
                        <button type="submit" class="button button-primary button-large">
                            <?php _e( 'Enregistrer', 'wp-sheets-sync' ); ?>
                        </button>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-sheets-sync' ) ); ?>" class="button button-large">
                            <?php _e( 'Annuler', 'wp-sheets-sync' ); ?>
                        </a>
                    </p>
                </form>
            </div>

            <?php if ( $sheet ) : ?>
            <!-- Gestionnaire de colonnes -->
            <div class="wpss-box" id="wpss-column-manager">
                <h2><?php _e( 'Configuration des colonnes', 'wp-sheets-sync' ); ?></h2>
                <p class="description"><?php _e( 'Glissez-déposez pour réorganiser. Cochez pour activer une colonne.', 'wp-sheets-sync' ); ?></p>

                <div class="wpss-column-toolbar">
                    <button type="button" class="button" id="wpss-add-custom-col">
                        <span class="dashicons dashicons-plus"></span> <?php _e( 'Ajouter une colonne méta', 'wp-sheets-sync' ); ?>
                    </button>
                    <button type="button" class="button button-primary" id="wpss-save-columns" data-sheet-id="<?php echo esc_attr( $sheet['id'] ); ?>">
                        <?php _e( 'Sauvegarder l\'ordre des colonnes', 'wp-sheets-sync' ); ?>
                    </button>
                </div>

                <ul id="wpss-sortable-columns" class="wpss-column-list">
                    <?php foreach ( $columns as $i => $col ) : ?>
                    <li class="wpss-column-item" data-key="<?php echo esc_attr( $col['key'] ); ?>">
                        <span class="dashicons dashicons-move wpss-drag-handle"></span>
                        <input type="checkbox" class="wpss-col-enabled"
                            <?php checked( ! empty( $col['enabled'] ) ); ?>>
                        <input type="text" class="wpss-col-label regular-text"
                            value="<?php echo esc_attr( $col['label'] ); ?>">
                        <span class="wpss-col-key"><?php echo esc_html( $col['key'] ); ?></span>
                        <?php if ( strpos( $col['key'], 'custom_' ) === 0 ) : ?>
                            <button type="button" class="button-link wpss-remove-col" aria-label="<?php esc_attr_e( 'Supprimer', 'wp-sheets-sync' ); ?>">
                                <span class="dashicons dashicons-trash"></span>
                            </button>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>

                <div id="wpss-columns-feedback" class="wpss-feedback"></div>
            </div>

            <!-- Actions rapides -->
            <div class="wpss-box">
                <h2><?php _e( 'Actions rapides', 'wp-sheets-sync' ); ?></h2>
                <div class="wpss-quick-actions">
                    <button class="button button-primary button-large wpss-btn-export" data-id="<?php echo esc_attr( $sheet['id'] ); ?>">
                        <span class="dashicons dashicons-upload"></span>
                        <?php _e( 'Exporter vers Google Sheets', 'wp-sheets-sync' ); ?>
                    </button>
                    <button class="button button-large wpss-btn-import" data-id="<?php echo esc_attr( $sheet['id'] ); ?>">
                        <span class="dashicons dashicons-download"></span>
                        <?php _e( 'Importer depuis Google Sheets', 'wp-sheets-sync' ); ?>
                    </button>
                    <button class="button button-large wpss-btn-clear" data-id="<?php echo esc_attr( $sheet['id'] ); ?>">
                        <span class="dashicons dashicons-trash"></span>
                        <?php _e( 'Effacer la feuille', 'wp-sheets-sync' ); ?>
                    </button>
                    <a href="<?php echo esc_url( 'https://docs.google.com/spreadsheets/d/' . $sheet['spreadsheet_id'] ); ?>"
                        target="_blank" class="button button-large">
                        <span class="dashicons dashicons-external"></span>
                        <?php _e( 'Voir dans Google Sheets', 'wp-sheets-sync' ); ?>
                    </a>
                </div>
                <div class="wpss-card-status"></div>
            </div>

            <!-- Supprimer la configuration -->
            <div class="wpss-box wpss-box-danger">
                <h2><?php _e( 'Zone dangereuse', 'wp-sheets-sync' ); ?></h2>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                    onsubmit="return confirm('<?php esc_attr_e( 'Supprimer cette configuration ?', 'wp-sheets-sync' ); ?>')">
                    <?php wp_nonce_field( 'wpss_delete_sheet' ); ?>
                    <input type="hidden" name="action"   value="wpss_delete_sheet">
                    <input type="hidden" name="sheet_id" value="<?php echo esc_attr( $sheet['id'] ); ?>">
                    <button type="submit" class="button button-link-delete">
                        <span class="dashicons dashicons-trash"></span>
                        <?php _e( 'Supprimer cette configuration', 'wp-sheets-sync' ); ?>
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </div><!-- /.wpss-editor-main -->

        <!-- Panneau latéral -->
        <div class="wpss-editor-sidebar">
            <div class="wpss-box wpss-help-box">
                <h3><?php _e( 'Comment ça marche ?', 'wp-sheets-sync' ); ?></h3>
                <ol>
                    <li><?php _e( 'Créez ou ouvrez un tableur Google Sheets.', 'wp-sheets-sync' ); ?></li>
                    <li><?php _e( 'Copiez son ID depuis l\'URL.', 'wp-sheets-sync' ); ?></li>
                    <li><?php _e( 'Sélectionnez le type de publication WordPress.', 'wp-sheets-sync' ); ?></li>
                    <li><?php _e( 'Choisissez les colonnes à synchroniser.', 'wp-sheets-sync' ); ?></li>
                    <li><?php _e( 'Cliquez sur Exporter ou Importer.', 'wp-sheets-sync' ); ?></li>
                </ol>
            </div>
            <div class="wpss-box">
                <h3><?php _e( 'Conseils', 'wp-sheets-sync' ); ?></h3>
                <ul class="wpss-tips">
                    <li><?php _e( 'La première ligne sera toujours l\'en-tête.', 'wp-sheets-sync' ); ?></li>
                    <li><?php _e( 'Lors de l\'import, la colonne ID est utilisée pour mettre à jour les articles existants.', 'wp-sheets-sync' ); ?></li>
                    <li><?php _e( 'Les champs ACF sont préfixés avec [ACF] dans la liste.', 'wp-sheets-sync' ); ?></li>
                    <li><?php _e( 'Partagez le tableur avec l\'email du compte de service.', 'wp-sheets-sync' ); ?></li>
                </ul>
            </div>
        </div>

    </div><!-- /.wpss-editor-layout -->
</div>

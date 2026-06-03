<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap wpss-wrap">
    <h1 class="wpss-page-title">
        <span class="dashicons dashicons-table-col-after"></span>
        <?php _e( 'WP Sheets Sync — Tableau de bord', 'wp-sheets-sync' ); ?>
    </h1>

    <?php if ( isset( $_GET['deleted'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php _e( 'Configuration supprimée.', 'wp-sheets-sync' ); ?></p></div>
    <?php endif; ?>

    <div class="wpss-header-actions">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-sheets-sync-new' ) ); ?>" class="button button-primary button-hero">
            <span class="dashicons dashicons-plus"></span>
            <?php _e( 'Nouvelle feuille Google', 'wp-sheets-sync' ); ?>
        </a>
    </div>

    <?php if ( empty( $sheets ) ) : ?>
        <div class="wpss-empty-state">
            <span class="dashicons dashicons-cloud"></span>
            <h2><?php _e( 'Aucune feuille configurée', 'wp-sheets-sync' ); ?></h2>
            <p><?php _e( 'Créez votre première feuille de synchronisation pour démarrer.', 'wp-sheets-sync' ); ?></p>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-sheets-sync-new' ) ); ?>" class="button button-primary">
                <?php _e( 'Créer une feuille', 'wp-sheets-sync' ); ?>
            </a>
        </div>
    <?php else : ?>
        <div class="wpss-cards">
            <?php foreach ( $sheets as $s ) :
                $post_type_obj = get_post_type_object( $s['post_type'] );
                $pt_label      = $post_type_obj ? $post_type_obj->labels->name : $s['post_type'];
                $sheets_url    = 'https://docs.google.com/spreadsheets/d/' . esc_attr( $s['spreadsheet_id'] );
            ?>
            <div class="wpss-card" data-sheet-id="<?php echo esc_attr( $s['id'] ); ?>">
                <div class="wpss-card-header">
                    <h3 class="wpss-card-title"><?php echo esc_html( $s['name'] ); ?></h3>
                    <span class="wpss-badge"><?php echo esc_html( $pt_label ); ?></span>
                </div>
                <div class="wpss-card-meta">
                    <span class="dashicons dashicons-calendar-alt"></span>
                    <?php if ( $s['date_from'] || $s['date_to'] ) : ?>
                        <?php echo esc_html( $s['date_from'] ?: '∞' ); ?> → <?php echo esc_html( $s['date_to'] ?: '∞' ); ?>
                    <?php else : ?>
                        <?php _e( 'Toutes les dates', 'wp-sheets-sync' ); ?>
                    <?php endif; ?>
                </div>
                <div class="wpss-card-id">
                    <a href="<?php echo esc_url( $sheets_url ); ?>" target="_blank" rel="noopener noreferrer">
                        <?php echo esc_html( $s['spreadsheet_id'] ); ?>
                        <span class="dashicons dashicons-external"></span>
                    </a>
                </div>

                <div class="wpss-card-actions">
                    <button class="button button-primary wpss-btn-export" data-id="<?php echo esc_attr( $s['id'] ); ?>">
                        <span class="dashicons dashicons-upload"></span> <?php _e( 'Exporter', 'wp-sheets-sync' ); ?>
                    </button>
                    <button class="button wpss-btn-import" data-id="<?php echo esc_attr( $s['id'] ); ?>">
                        <span class="dashicons dashicons-download"></span> <?php _e( 'Importer', 'wp-sheets-sync' ); ?>
                    </button>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-sheets-sync-new&sheet_id=' . $s['id'] ) ); ?>" class="button">
                        <span class="dashicons dashicons-edit"></span> <?php _e( 'Modifier', 'wp-sheets-sync' ); ?>
                    </a>
                    <button class="button wpss-btn-clear" data-id="<?php echo esc_attr( $s['id'] ); ?>">
                        <span class="dashicons dashicons-trash"></span> <?php _e( 'Effacer', 'wp-sheets-sync' ); ?>
                    </button>
                </div>

                <div class="wpss-card-status"></div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

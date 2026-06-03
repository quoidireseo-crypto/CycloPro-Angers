<?php
/**
 * Plugin Name: Export Articles CSV
 * Plugin URI:  #
 * Description: Exporte les articles WordPress au format CSV (ID, Titre, URL, Date, Extrait).
 * Version:     1.0.0
 * Author:      CycloPro Angers
 * License:     GPL-2.0+
 * Text Domain: export-articles-csv
 */

// Sécurité : empêche l'accès direct au fichier en dehors de WordPress.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/* =========================================================
 * 1. AJOUT DU MENU DANS L'ADMINISTRATION
 * ========================================================= */

/**
 * Enregistre une nouvelle page dans le menu d'administration WordPress.
 * Elle apparaîtra dans le menu latéral sous le nom "Export Articles".
 */
function eac_ajouter_menu_admin() {
    add_menu_page(
        'Export Articles CSV',       // Titre de la page (balise <title>)
        'Export Articles',           // Libellé affiché dans le menu latéral
        'manage_options',            // Capacité requise (réservé aux administrateurs)
        'export-articles-csv',       // Slug unique de la page
        'eac_afficher_page_export',  // Fonction qui affiche le contenu de la page
        'dashicons-download',        // Icône (icône de téléchargement WordPress)
        25                           // Position dans le menu (25 = après "Commentaires")
    );
}
// Accroche la fonction au moment où WordPress construit les menus d'administration.
add_action( 'admin_menu', 'eac_ajouter_menu_admin' );


/* =========================================================
 * 2. TRAITEMENT DE L'EXPORT (avant tout affichage HTML)
 * ========================================================= */

/**
 * Intercepte la soumission du formulaire le plus tôt possible dans le cycle
 * WordPress (hook "admin_init"), afin de pouvoir envoyer des en-têtes HTTP
 * pour le téléchargement du fichier avant que la page HTML ne soit générée.
 */
function eac_traiter_export() {

    // On vérifie que le formulaire a bien été soumis via notre bouton.
    if ( ! isset( $_POST['eac_export_submit'] ) ) {
        return; // Rien à faire si le formulaire n'a pas été envoyé.
    }

    // Vérification du nonce pour se protéger contre les attaques CSRF.
    check_admin_referer( 'eac_export_action', 'eac_nonce' );

    // Vérification des droits : seuls les administrateurs peuvent exporter.
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Vous n\'avez pas les droits nécessaires pour effectuer cette action.' );
    }

    // --- Construction de la requête WordPress (WP_Query) ---

    // Arguments de base : on veut tous les articles publiés, sans limite de pagination.
    $args = array(
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => -1,       // -1 = récupérer tous les articles
        'orderby'        => 'date',
        'order'          => 'DESC',
    );

    // Si une catégorie spécifique a été choisie (valeur > 0), on filtre par catégorie.
    $categorie_id = isset( $_POST['eac_categorie'] ) ? intval( $_POST['eac_categorie'] ) : 0;
    if ( $categorie_id > 0 ) {
        $args['cat'] = $categorie_id;
    }

    // On exécute la requête pour récupérer les articles.
    $query = new WP_Query( $args );

    // --- Génération et envoi du fichier CSV ---

    // Nom du fichier avec la date du jour pour le rendre unique.
    $nom_fichier = 'export-articles-' . date( 'Y-m-d' ) . '.csv';

    // En-têtes HTTP qui indiquent au navigateur de télécharger un fichier CSV.
    header( 'Content-Type: text/csv; charset=UTF-8' );
    header( 'Content-Disposition: attachment; filename="' . $nom_fichier . '"' );
    header( 'Pragma: no-cache' );
    header( 'Expires: 0' );

    // Ouverture du flux de sortie PHP (on écrit directement dans la réponse HTTP).
    $flux = fopen( 'php://output', 'w' );

    // Marqueur BOM UTF-8 : indispensable pour qu'Excel reconnaisse l'encodage
    // et affiche correctement les accents et caractères spéciaux français.
    fputs( $flux, "\xEF\xBB\xBF" );

    // Ligne d'en-tête du fichier CSV (noms des colonnes).
    // Le séparateur point-virgule (;) est le standard français dans Excel.
    fputcsv( $flux, array( 'ID', 'Titre', 'URL', 'Date de publication', 'Extrait' ), ';' );

    // Boucle sur chaque article récupéré par la requête.
    if ( $query->have_posts() ) {
        while ( $query->have_posts() ) {
            $query->the_post();

            // Récupération de l'extrait : on utilise get_the_excerpt() qui gère
            // automatiquement l'extrait personnalisé ou le génère depuis le contenu.
            $extrait = get_the_excerpt();

            // On nettoie l'extrait pour retirer les éventuelles balises HTML résiduelles
            // et les espaces superflus en début/fin de chaîne.
            $extrait = trim( wp_strip_all_tags( $extrait ) );

            // Construction du tableau de données pour cette ligne du CSV.
            $ligne = array(
                get_the_ID(),                          // Colonne : ID de l'article
                get_the_title(),                       // Colonne : Titre
                get_permalink(),                       // Colonne : URL permanente
                get_the_date( 'd/m/Y' ),               // Colonne : Date au format français
                $extrait,                              // Colonne : Extrait
            );

            // Écriture de la ligne dans le fichier CSV avec le séparateur point-virgule.
            fputcsv( $flux, $ligne, ';' );
        }
        // Réinitialisation des données de la boucle WordPress (bonne pratique).
        wp_reset_postdata();
    }

    // Fermeture du flux de sortie.
    fclose( $flux );

    // On arrête l'exécution de WordPress ici pour éviter que du HTML
    // soit ajouté après le contenu du fichier CSV.
    exit;
}
// Accroche la fonction tôt dans le cycle d'administration, avant l'affichage HTML.
add_action( 'admin_init', 'eac_traiter_export' );


/* =========================================================
 * 3. AFFICHAGE DE LA PAGE ET DU FORMULAIRE
 * ========================================================= */

/**
 * Affiche le contenu de la page d'administration "Export Articles".
 * Cette fonction génère le formulaire HTML permettant de choisir
 * le type d'export avant de lancer le téléchargement.
 */
function eac_afficher_page_export() {

    // Récupération de toutes les catégories du site pour la liste déroulante.
    // On exclut les catégories vides (qui ne contiennent aucun article publié).
    $categories = get_categories( array(
        'orderby'    => 'name',
        'order'      => 'ASC',
        'hide_empty' => true, // On masque les catégories sans articles
    ) );

    ?>
    <div class="wrap">

        <h1>
            <span class="dashicons dashicons-download" style="font-size:30px; margin-right:8px; vertical-align:middle;"></span>
            Export Articles CSV
        </h1>

        <p>Utilisez ce formulaire pour exporter vos articles au format CSV, compatible avec Excel.</p>
        <p>Le fichier généré contiendra les colonnes suivantes : <strong>ID, Titre, URL, Date de publication, Extrait</strong>.</p>

        <hr>

        <?php
        // Si le message d'erreur "aucun article trouvé" doit être affiché,
        // on peut l'ajouter ici. Pour l'instant, on affiche le formulaire directement.
        ?>

        <form method="post" action="">

            <?php
            // Génère un champ caché contenant un nonce de sécurité.
            // Ce nonce sera vérifié dans eac_traiter_export() pour valider la requête.
            wp_nonce_field( 'eac_export_action', 'eac_nonce' );
            ?>

            <table class="form-table" role="presentation">
                <tbody>

                    <!-- Option 1 : Choix du périmètre de l'export -->
                    <tr>
                        <th scope="row">
                            <label>Périmètre de l'export</label>
                        </th>
                        <td>
                            <fieldset>

                                <!-- Choix : exporter tous les articles -->
                                <label>
                                    <input
                                        type="radio"
                                        name="eac_categorie"
                                        id="eac_tous"
                                        value="0"
                                        checked="checked"
                                        onchange="document.getElementById('eac_select_categorie').disabled = true;"
                                    >
                                    Exporter <strong>tous</strong> les articles
                                </label>

                                <br><br>

                                <!-- Choix : exporter par catégorie -->
                                <label>
                                    <input
                                        type="radio"
                                        name="eac_categorie"
                                        id="eac_par_categorie"
                                        value="-1"
                                        onchange="document.getElementById('eac_select_categorie').disabled = false;"
                                    >
                                    Exporter les articles d'une <strong>catégorie spécifique</strong>
                                </label>

                                <br><br>

                                <?php if ( ! empty( $categories ) ) : ?>
                                    <!-- Liste déroulante des catégories (désactivée par défaut) -->
                                    <select
                                        id="eac_select_categorie"
                                        name="eac_categorie"
                                        disabled="disabled"
                                        style="min-width: 250px;"
                                    >
                                        <?php foreach ( $categories as $categorie ) : ?>
                                            <option value="<?php echo esc_attr( $categorie->term_id ); ?>">
                                                <?php echo esc_html( $categorie->name ); ?>
                                                (<?php echo esc_html( $categorie->count ); ?> article<?php echo $categorie->count > 1 ? 's' : ''; ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else : ?>
                                    <em>Aucune catégorie disponible.</em>
                                <?php endif; ?>

                            </fieldset>
                        </td>
                    </tr>

                </tbody>
            </table>

            <p class="submit">
                <!-- Le bouton de soumission déclenche l'export et le téléchargement -->
                <button type="submit" name="eac_export_submit" class="button button-primary button-large">
                    <span class="dashicons dashicons-download" style="vertical-align: middle; margin-top: -2px;"></span>
                    &nbsp;Télécharger l'export
                </button>
            </p>

        </form>

        <hr>

        <p style="color:#666; font-size:12px;">
            <strong>Conseil :</strong> Pour ouvrir le fichier correctement dans Excel,
            utilisez <em>Données &gt; À partir d'un fichier texte/CSV</em> et choisissez
            le point-virgule comme délimiteur, ou double-cliquez directement sur le fichier
            (le BOM UTF-8 inclus garantit l'affichage des accents).
        </p>

    </div>

    <script>
    // Script JavaScript minimal pour synchroniser le bouton radio et la liste déroulante.
    // Quand on clique sur "Tous les articles", la liste déroulante est désactivée.
    // Quand on clique sur "Par catégorie", la liste déroulante est activée.
    (function() {
        var radioTous       = document.getElementById('eac_tous');
        var radioCategorie  = document.getElementById('eac_par_categorie');
        var selectCategorie = document.getElementById('eac_select_categorie');

        if ( ! radioTous || ! radioCategorie || ! selectCategorie ) {
            return; // Sécurité : on sort si un élément est absent du DOM.
        }

        radioTous.addEventListener('change', function() {
            selectCategorie.disabled = true;
            // On remet la valeur du select à sa première option pour éviter
            // qu'une valeur fantôme soit envoyée avec le formulaire.
            selectCategorie.selectedIndex = 0;
        });

        radioCategorie.addEventListener('change', function() {
            selectCategorie.disabled = false;
            // On passe le focus sur la liste déroulante pour faciliter la navigation.
            selectCategorie.focus();
        });
    })();
    </script>

    <?php
}
// Fin du plugin.

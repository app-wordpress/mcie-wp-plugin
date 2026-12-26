<?php
/**
 * MCIE Newsletter – Numéro 2 (décembre 2026) : nouveautés, mises à jour et correctifs récents.
 *
 * La lettre est ajoutée une seule fois à la bibliothèque (onglet « Newsletters »), en brouillon, sans cible :
 * relisez-la, modifiez-la si besoin, puis « Préparer l’envoi ». Rien n’est envoyé sans le clic « Envoyer aux abonnés ».
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mcienl_numero2() {
	$site  = mcienl_site();
	$mail  = defined( 'MCIE_FORM_EMAIL' ) ? MCIE_FORM_EMAIL : 'contact@inframcie.fr';
	$btn   = 'background:#2457ff;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;display:inline-block';
	$h2    = 'font-size:17px;margin:22px 0 8px';
	$sujet = '[' . $site . '] Décembre 2026 : nouvelles rubriques, Kanban en équipe, correctifs';
	$corps = '<p>Bonjour,</p>'
		. '<p>Voici le point sur les nouveautés, les mises à jour et les correctifs de ces derniers jours sur ' . esc_html( $site ) . '.</p>'
		. '<h2 style="' . $h2 . '">Nouveautés</h2><ul>'
		. '<li><b>Rubrique Culture</b> : 10 articles sur la culture informatique (histoire, grandes figures, idées qui ont façonné le métier). <a href="' . esc_url( home_url( '/category/culture/' ) ) . '">Lire la rubrique Culture</a>.</li>'
		. '<li><b>Rubrique Intelligence artificielle</b> : 15 articles pour comprendre, utiliser et encadrer l\'IA (apprentissage, modèles de langage, sécurité, réglementation). <a href="' . esc_url( home_url( '/category/intelligence-artificielle/' ) ) . '">Lire la rubrique IA</a>.</li>'
		. '<li><b>Kanban en équipe</b> : les responsables de projet peuvent ajouter des membres (comptes du site reliés à l\'annuaire) et créer une équipe. Chaque carte accepte maintenant une description visible sur le tableau, des pièces jointes et un bouton « Modifier ». Les catégories se créent à la volée, avec une liste prête à l\'emploi. <a href="' . esc_url( home_url( '/kanban/' ) ) . '">Ouvrir le Kanban</a>.</li>'
		. '<li><b>Statistiques du site</b> (administrateurs) : visites, provenance, géolocalisation et origine des commentaires, depuis la création du site.</li>'
		. '</ul>'
		. '<h2 style="' . $h2 . '">Mises à jour</h2><ul>'
		. '<li><b>Veille</b> : « Veille SISR » devient <b>Systèmes et réseaux</b> et « Veille SLAM » devient <b>Développement d\'application</b>.</li>'
		. '<li><b>Espace Administration</b> : nouvelles sections « Mise à jour des articles », « Statistiques » et « Kanban », et un bouton « Vider le cache » qui force aussi le rechargement des styles et scripts.</li>'
		. '<li><b>Kanban</b> : affichage harmonisé avec le thème du site (cartes, menus, fenêtres, champs).</li>'
		. '</ul>'
		. '<h2 style="' . $h2 . '">Correctifs</h2><ul>'
		. '<li>Texte désormais lisible en blanc sur les boutons principaux, y compris au survol et au clic.</li>'
		. '<li>Correction d\'une erreur d\'affichage sur les pages de catégories de l\'Actualité.</li>'
		. '<li>Fonds des menus et listes déroulantes rendus plus lisibles.</li>'
		. '</ul>'
		. '<p style="margin:22px 0"><a href="' . esc_url( home_url( '/' ) ) . '" style="' . $btn . '">Découvrir les nouveautés</a></p>'
		. '<h2 style="' . $h2 . '">Une question ?</h2>'
		. '<p>Répondez à cet e-mail ou écrivez à <a href="mailto:' . esc_attr( $mail ) . '">' . esc_html( $mail ) . '</a>.</p>';
	return array( 'sujet' => $sujet, 'corps' => $corps );
}

/** Ajout unique à la bibliothèque (brouillon) */
add_action( 'admin_init', function () {
	if ( get_option( 'mcienl_numero2_seed' ) || ! current_user_can( 'manage_options' ) || ! post_type_exists( MCIENL_CPT ) || ! function_exists( 'mcienl_lettre_ajouter' ) ) { return; }
	update_option( 'mcienl_numero2_seed', 1, false );
	$n = mcienl_numero2();
	mcienl_lettre_ajouter( 'Numéro 2 – Nouveautés, mises à jour et correctifs (décembre 2026)', $n['corps'], array(), 'numero2' );
	set_transient( 'mcienl_numero2_notice', 1, DAY_IN_SECONDS );
} );

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'mcienl_numero2_notice' ) || 'mcie-newsletter' !== sanitize_key( $_GET['page'] ?? '' ) ) { return; } // phpcs:ignore
	delete_transient( 'mcienl_numero2_notice' );
	echo '<div class="notice notice-success is-dismissible"><p><b>Numéro 2 – Nouveautés, mises à jour et correctifs</b> a été ajouté à l\'onglet <a href="' . esc_url( mcienl_lettres_url() ) . '">Newsletters</a> (brouillon). Relisez-le, puis « Préparer l\'envoi » : rien n\'est envoyé sans votre clic sur « Envoyer aux abonnés ».</p></div>';
} );

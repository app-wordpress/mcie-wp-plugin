<?php
/**
 * MCIE Newsletter 1.10.0 – Numéro 5 (décembre 2026) : du Bac+1 au Bac+5 (BTS SIO, Bachelor, Master 1 et Master 2).
 *
 * Images (bandeau et tableau des cinq niveaux) livrées dans assets/numero-5/ et chargées depuis le site.
 * Ajoutée une seule fois à la bibliothèque (onglet « Newsletters »), en brouillon, sans cible :
 * relisez-la, puis « Préparer l'envoi ». Rien n'est envoyé sans le clic « Envoyer aux abonnés ».
 * MCIE Prospection (1.5.0 et plus) en tire une campagne en brouillon vers tous les contacts : elle n'est
 * lancée que par le bouton « Lancer » de la campagne.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mcienl_numero5() {
	$site  = mcienl_site();
	$base  = dirname( __DIR__ ) . '/mcie-newsletter.php';
	$img   = function ( $f ) use ( $base ) { return plugins_url( 'assets/numero-5/' . $f, $base ); };
	$mail  = defined( 'MCIE_FORM_EMAIL' ) ? MCIE_FORM_EMAIL : 'contact@inframcie.fr';
	$btn   = 'background:#2457ff;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;display:inline-block';
	$btn2  = 'background:#ffffff;color:#2457ff;text-decoration:none;padding:11px 19px;border-radius:8px;font-weight:bold;display:inline-block;border:1px solid #2457ff';
	$h2    = 'font-size:17px;margin:24px 0 8px';
	$im    = 'display:block;width:100%;max-width:564px;height:auto;border:0;border-radius:10px';
	$u = function ( $k, $chemin ) { return function_exists( 'mcie_vitrine_url' ) ? mcie_vitrine_url( $k ) : home_url( $chemin ); };
	$u_offres  = $u( 'offres', '/offres/' );
	$u_contact = function_exists( 'mcie_contact_url' ) ? mcie_contact_url() : home_url( '/nous-contacter/' );
	$u_essai   = function_exists( 'mcie_essai_link' ) ? mcie_essai_link() : home_url( '/inscription/' );

	$sujet = 'Du Bac+1 au Bac+5 : BTS SIO, Bachelor et Master sur une seule plateforme';
	$corps = '<p style="margin:0 0 18px"><a href="' . esc_url( $u_offres ) . '"><img src="' . esc_url( $img( 'bandeau.jpg' ) ) . '" width="564" alt="INFRAMCIE · Newsletter numéro 5 · Du Bac+1 au Bac+5 : un parcours complet" style="' . $im . '"></a></p>'
		. '<p>Bonjour,</p>'
		. '<p>' . esc_html( $site ) . ' accompagne désormais les étudiants en informatique <b>du Bac+1 au Bac+5</b>. Après le BTS SIO et les Bachelors, les <b>Masters 1 et 2</b> arrivent avec cinq spécialités chacun : <b>cybersécurité, développement d\'applications, développement web, systèmes et réseaux, intelligence artificielle</b>.</p>'

		. '<h2 style="' . $h2 . '">Cinq niveaux, une seule plateforme</h2>'
		. '<p style="margin:0 0 6px"><a href="' . esc_url( $u_offres ) . '"><img src="' . esc_url( $img( 'parcours.jpg' ) ) . '" width="564" alt="Bac+1 et Bac+2 : BTS SIO 9,99 € par mois ; Bac+3 : Bachelor 15,99 € ; Bac+4 : Master 1 19,99 € ; Bac+5 : Master 2 22,99 €" style="' . $im . '"></a></p>'
		. '<ul>'
		. '<li><b>Bac+1 et Bac+2 · BTS SIO</b> (SISR et SLAM) : 9,99 € par mois, de 1 mois à 2 ans.</li>'
		. '<li><b>Bac+3 · Bachelor</b> (systèmes et réseaux, cybersécurité, développeur d\'application, développeur web, chef de projet IA) : 15,99 € par mois, contenu SIO inclus, jusqu\'à 3 ans.</li>'
		. '<li><b>Bac+4 · Master 1</b> : 19,99 € par mois, tout le contenu du site, jusqu\'à 4 ans.</li>'
		. '<li><b>Bac+5 · Master 2</b> : 22,99 € par mois, tout le contenu du site, jusqu\'à 5 ans.</li>'
		. '</ul>'
		. '<p>Plus l\'engagement est long, plus la remise est forte : −5 % sur 3 mois, −15 % sur 1 an, −30 % sur 2 ans… jusqu\'à <b>−60 % sur 5 ans</b>. Écoles et centres de formation : tarifs par étudiant et devis sur demande.</p>'

		. '<h2 style="' . $h2 . '">Ce que contient chaque portail</h2><ul>'
		. '<li><b>Cours et projets</b> : cinq projets par portail, découpés en sous-projets.</li>'
		. '<li><b>Devoirs en ligne</b> : la copie se remplit directement sur le site, seul ou en binôme, avec un modèle Word.</li>'
		. '<li><b>Tutos et glossaire</b> pour chaque spécialité.</li>'
		. '<li><b>Veille technologique</b> : 200 nouvelles veilles de niveau Master, chacune avec sa fiche PDF, un guide en interface graphique, un guide en ligne de commande et des schémas.</li>'
		. '<li><b>Certifications Cisco</b> : packs valables 2 ans (1 an payé + 1 an offert).</li>'
		. '<li><b>Messagerie @inframcie.fr</b>, assistance avec tickets, Kanban et applications du NAS, avec un seul compte.</li>'
		. '</ul>'

		. '<h2 style="' . $h2 . '">Essayez gratuitement</h2>'
		. '<p><b>15 jours d\'essai, sans carte bancaire.</b> À la fin de l\'essai, rien n\'est prélevé : vous choisissez une offre ou vous en restez là.</p>'
		. '<p style="margin:22px 0"><a href="' . esc_url( $u_essai ) . '" style="' . $btn . '">Essayer 15 jours gratuitement</a> &nbsp; <a href="' . esc_url( $u_offres ) . '" style="' . $btn2 . '">Voir les offres</a></p>'

		. '<h2 style="' . $h2 . '">Une question, un devis ?</h2>'
		. '<p>Écrivez-nous depuis la page <a href="' . esc_url( $u_contact ) . '">Nous contacter</a> (choisissez l\'offre concernée) ou à <a href="mailto:' . esc_attr( $mail ) . '">' . esc_html( $mail ) . '</a>.</p>';
	return array( 'sujet' => $sujet, 'corps' => $corps );
}

/** Ajout unique à la bibliothèque (brouillon) */
add_action( 'admin_init', function () {
	if ( get_option( 'mcienl_numero5_seed' ) || ! current_user_can( 'manage_options' ) || ! post_type_exists( MCIENL_CPT ) || ! function_exists( 'mcienl_lettre_ajouter' ) ) { return; }
	update_option( 'mcienl_numero5_seed', 1, false );
	$n  = mcienl_numero5();
	$id = mcienl_lettre_ajouter( 'Numéro 5 – ' . $n['sujet'], $n['corps'], array(), 'numero5' );
	if ( $id ) { update_option( 'mcienl_numero5_id', (int) $id, false ); }
	set_transient( 'mcienl_numero5_notice', 1, DAY_IN_SECONDS );
} );

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'mcienl_numero5_notice' ) || 'mcie-newsletter' !== sanitize_key( $_GET['page'] ?? '' ) ) { return; } // phpcs:ignore
	delete_transient( 'mcienl_numero5_notice' );
	echo '<div class="notice notice-success is-dismissible"><p><b>Numéro 5 – Du Bac+1 au Bac+5</b> (avec images) a été ajouté à l\'onglet <a href="' . esc_url( mcienl_lettres_url() ) . '">Newsletters</a> (brouillon). Relisez-le, puis « Préparer l\'envoi » : rien n\'est envoyé sans votre clic sur « Envoyer aux abonnés ».</p></div>';
} );

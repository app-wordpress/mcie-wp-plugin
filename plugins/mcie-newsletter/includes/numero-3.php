<?php
/**
 * MCIE Newsletter – Numéro 3 (6 décembre 2026) : nouveautés du site à cette date.
 *
 * Ajoutée une seule fois à la bibliothèque (onglet « Newsletters »), en brouillon, sans cible :
 * relisez-la, modifiez-la si besoin, puis « Préparer l’envoi ». Rien n’est envoyé sans le clic « Envoyer aux abonnés ».
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mcienl_numero3() {
	$site  = mcienl_site();
	$mail  = defined( 'MCIE_FORM_EMAIL' ) ? MCIE_FORM_EMAIL : 'contact@inframcie.fr';
	$btn   = 'background:#2457ff;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;display:inline-block';
	$h2    = 'font-size:17px;margin:22px 0 8px';
	$cy    = get_term_by( 'slug', 'veille-cyber', 'category' );
	$sl    = get_term_by( 'slug', 'veille-slam', 'category' );
	$u_cy  = ( $cy && ! is_wp_error( get_term_link( $cy ) ) ) ? get_term_link( $cy ) : home_url( '/category/veille-cyber/' );
	$u_sl  = ( $sl && ! is_wp_error( get_term_link( $sl ) ) ) ? get_term_link( $sl ) : home_url( '/category/veille-slam/' );
	$sujet = '[' . $site . '] 6 décembre 2026 : Cybersécurité, 50 articles de développement, schémas plein écran';
	$corps = '<p>Bonjour,</p>'
		. '<p>Voici les nouveautés de ' . esc_html( $site ) . ' à la date du 6 décembre 2026.</p>'
		. '<h2 style="' . $h2 . '">Nouveautés</h2><ul>'
		. '<li><b>Nouvelle veille Cybersécurité</b> : 50 articles (authentification multifacteur, chiffrement, TLS, pare-feu, SIEM, rançongiciels, sauvegarde, OWASP, RGPD, NIS 2, ISO 27001, gestion d\'incident…). <a href="' . esc_url( $u_cy ) . '">Lire la veille Cybersécurité</a>.</li>'
		. '<li><b>Développement d\'application</b> : la veille atteint 50 articles. <a href="' . esc_url( $u_sl ) . '">Lire la veille</a>.</li>'
		. '<li><b>Même modèle pour tous les articles de veille</b> : chaque article propose une fiche de veille en PDF, un guide par interface graphique, un guide en ligne de commande, des schémas en version claire et sombre et des sections détaillées (contexte, bonnes pratiques, erreurs fréquentes, glossaire, FAQ, questions d\'oral).</li>'
		. '<li><b>Schémas en plein écran</b> : un clic sur un schéma l\'ouvre en grand, avec un sélecteur <b>Clair / Sombre / Noir / Auto</b>. C\'est disponible dans les articles de veille et sur la page d\'accueil.</li>'
		. '</ul>'
		. '<h2 style="' . $h2 . '">Mises à jour</h2><ul>'
		. '<li><b>Accueil</b> : les schémas ne renvoient plus vers le portail, ils s\'agrandissent. Le lien vers le portail reste disponible dans la fenêtre (« Nouvel onglet »).</li>'
		. '<li><b>Portails</b> : le fil d\'Ariane est simplifié (Accueil / SISR ou Accueil / SLAM).</li>'
		. '<li><b>Portails ouverts à tous</b> : les portails de cours sont accessibles à tous les utilisateurs, quelle que soit la promotion.</li>'
		. '</ul>'
		. '<p style="margin:22px 0"><a href="' . esc_url( home_url( '/' ) ) . '" style="' . $btn . '">Découvrir les nouveautés</a></p>'
		. '<h2 style="' . $h2 . '">Une question ?</h2>'
		. '<p>Répondez à cet e-mail ou écrivez à <a href="mailto:' . esc_attr( $mail ) . '">' . esc_html( $mail ) . '</a>.</p>';
	return array( 'sujet' => $sujet, 'corps' => $corps );
}

/** Ajout unique à la bibliothèque (brouillon) */
add_action( 'admin_init', function () {
	if ( get_option( 'mcienl_numero3_seed' ) || ! current_user_can( 'manage_options' ) || ! post_type_exists( MCIENL_CPT ) || ! function_exists( 'mcienl_lettre_ajouter' ) ) { return; }
	update_option( 'mcienl_numero3_seed', 1, false );
	$n = mcienl_numero3();
	mcienl_lettre_ajouter( 'Numéro 3 – Nouveautés du 6 décembre 2026', $n['corps'], array(), 'numero3' );
	set_transient( 'mcienl_numero3_notice', 1, DAY_IN_SECONDS );
} );

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'mcienl_numero3_notice' ) || 'mcie-newsletter' !== sanitize_key( $_GET['page'] ?? '' ) ) { return; } // phpcs:ignore
	delete_transient( 'mcienl_numero3_notice' );
	echo '<div class="notice notice-success is-dismissible"><p><b>Numéro 3 – Nouveautés du 6 décembre 2026</b> a été ajouté à l\'onglet <a href="' . esc_url( mcienl_lettres_url() ) . '">Newsletters</a> (brouillon). Relisez-le, puis « Préparer l\'envoi » : rien n\'est envoyé sans votre clic sur « Envoyer aux abonnés ».</p></div>';
} );

<?php
/**
 * MCIE Assistance – accès sans compte.
 *
 * Les visiteurs non connectés (pas de compte sur le site ni dans l'annuaire LDAP) ouvrent la page
 * Assistance, créent un ticket (nom + e-mail) et le suivent par leur lien privé, sans passer par Contact.
 * - Page Assistance, envoi du formulaire, suivi par clé et pièces jointes avec clé : ouverts malgré
 *   l'intranet privé (filtre « mcie_acces_public » du thème INFRAMCIE et de MCIE Accès privé).
 * - Réglage « Demandes sans compte » activé une fois à la mise à jour (1.24.0) ; il reste modifiable.
 * - Limite anti-abus existante : 5 demandes par adresse IP et par heure, champ piège.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* Activation unique des demandes sans compte */
add_action( 'init', function () {
	if ( get_option( 'mciea_public_v1' ) ) { return; }
	$o = (array) get_option( 'mciea_reglages', array() );
	$o['invites'] = 1;
	update_option( 'mciea_reglages', $o );
	update_option( 'mciea_public_v1', time(), false );
}, 5 );

/** La requête vise-t-elle l'assistance publique ? */
function mciea_public_requete() {
	if ( is_user_logged_in() || ! mciea_opt( 'invites' ) ) { return false; }
	// phpcs:disable WordPress.Security.NonceVerification
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && in_array( sanitize_key( wp_unslash( $_POST['mciea_action'] ?? '' ) ), array( 'creer', 'repondre', 'etat', 'suivre' ), true ) ) { return true; }
	if ( ! empty( $_GET['mciea_pj'] ) && ! empty( $_GET['cle'] ) ) { return true; }
	// phpcs:enable
	$id = (int) mciea_opt( 'page_id' );
	if ( $id && is_page( $id ) ) { return true; }
	return is_page( 'assistance' );
}
add_filter( 'mcie_acces_public', function ( $ok ) { return $ok || mciea_public_requete(); }, 20 );

/* Lien « Assistance » dans le menu du site public (thème INFRAMCIE) */
add_filter( 'mcie_vitrine_menu_items', function ( $items ) {
	if ( ! mciea_opt( 'invites' ) ) { return $items; }
	$out = array();
	foreach ( $items as $k => $l ) {
		if ( 'contact' === $k ) { $out['assistance'] = 'Assistance'; }
		$out[ $k ] = $l;
	}
	if ( ! isset( $out['assistance'] ) ) { $out['assistance'] = 'Assistance'; }
	return $out;
} );
add_filter( 'mcie_vitrine_menu_url', function ( $u, $k ) { return 'assistance' === $k ? mciea_page_url() : $u; }, 10, 2 );
add_filter( 'mcie_vitrine_menu_current', function ( $cur, $k ) { return 'assistance' === $k ? mciea_public_requete() : $cur; }, 10, 2 );

<?php
/**
 * 1.28.0 — Nouvelles catégories de demandes et de problèmes (décembre 2026) :
 *  « Messagerie MCIE Mail » (serveur Postfix/Dovecot, MCIE Webmail, boîtes liées, connexion unique),
 *  « Certificats et délivrabilité » (certificat unique, SPF/DKIM/DMARC, indésirables),
 *  « Portfolio SMPortfolio » (administration du portfolio depuis l'intranet).
 * Ajoutées à la liste des catégories (Réglages) et au classement automatique des tickets.
 * Les solutions types correspondantes (N1, N2, N3, administrateurs web et WordPress) sont dans data/kb-modeles.txt
 * et deviennent des tickets résolus ou clos de la base de connaissances.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciea_cats_2026_12() {
	return array(
		'Messagerie MCIE Mail'          => array( 'mcie mail', 'webmail', 'dovecot', 'postfix', 'imap', 'smtp', 'mail2', 'boite mail', 'boite liee', 'utilisateur maitre', 'connexion unique', 'erreur 500', 'envoyes', 'authenticationfailed' ),
		'Certificats et délivrabilité'  => array( 'certificat', 'let\'s encrypt', 'letsencrypt', 'https', 'ssl', 'tls', 'indesirable', 'indesirables', 'spam', 'spf', 'dkim', 'dmarc', 'reverse', 'ptr', 'delivrabilite' ),
		'Portfolio SMPortfolio'         => array( 'portfolio', 'smportfolio', 'sm portfolio', 'cv', 'projet du portfolio' ),
	);
}

add_filter( 'mciea_categories_motscles', function ( $m ) {
	foreach ( mciea_cats_2026_12() as $cat => $mots ) { $m[ $cat ] = array_values( array_unique( array_merge( $m[ $cat ] ?? array(), $mots ) ) ); }
	return $m;
} );

/* Ajout des catégories à la liste des Réglages (une fois) */
add_action( 'init', function () {
	if ( '1' === get_option( 'mciea_cats_2026_12' ) || ! function_exists( 'mciea_opt' ) ) { return; }
	$o = (array) get_option( 'mciea_reglages', array() );
	{
		$l = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) mciea_opt( 'categories' ) ) ) );
		foreach ( array_keys( mciea_cats_2026_12() ) as $c ) { if ( ! in_array( $c, $l, true ) ) { $l[] = $c; } }
		$o['categories'] = implode( "\n", $l );
		update_option( 'mciea_reglages', $o );
	}
	update_option( 'mciea_cats_2026_12', '1', false );
	delete_transient( 'mciea_cat_mots_kb' );
}, 20 );

<?php
/**
 * 1.29.0 — Catégories « Certification Cisco » et « Offres et devis ».
 * Les demandes de devis Certification Cisco du formulaire de contact (thème INFRAMCIE 2.83.0) et les inscriptions
 * avec un pack Cisco (création du compte Cisco Networking Academy sous 48 heures) arrivent dans « Certification Cisco ».
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciea_cats_cisco() {
	return array(
		'Certification Cisco' => array( 'cisco', 'certification cisco', 'netacad', 'networking academy', 'ccst', 'pcep', 'jse', 'cpe', 'cle', 'linux essentials', 'lpic', 'ethical hacker', 'compte cisco', 'pack developpement', 'pack cybersecurite', 'pack ia', 'pack systemes' ),
		'Offres et devis'     => array( 'devis', 'offre', 'abonnement', 'tarif', 'prix', 'essai', 'carte bleue', 'facture', 'justificatif' ),
	);
}
add_filter( 'mciea_categories_motscles', function ( $m ) {
	foreach ( mciea_cats_cisco() as $cat => $mots ) { $m[ $cat ] = array_values( array_unique( array_merge( $m[ $cat ] ?? array(), $mots ) ) ); }
	return $m;
} );
add_action( 'init', function () {
	if ( '1' === get_option( 'mciea_cats_cisco' ) || ! function_exists( 'mciea_opt' ) ) { return; }
	$o = (array) get_option( 'mciea_reglages', array() );
	$l = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) mciea_opt( 'categories' ) ) ) );
	foreach ( array_keys( mciea_cats_cisco() ) as $c ) { if ( ! in_array( $c, $l, true ) ) { $l[] = $c; } }
	$o['categories'] = implode( "\n", $l );
	update_option( 'mciea_reglages', $o );
	update_option( 'mciea_cats_cisco', '1', false );
	delete_transient( 'mciea_cat_mots_kb' );
}, 21 );

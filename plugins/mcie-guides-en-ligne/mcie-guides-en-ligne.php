<?php
/**
 * Plugin Name: MCIE Guides en ligne
 * Description: Met en ligne, sans connexion, les guides à partager sur LinkedIn : /guide-inframcie/, /guide-github-mcie/, /guide-app-wordpress/ et /guide-github-complet/ (liens cliquables, texte sélectionnable, PDF à télécharger).
 * Version:     1.3.0
 * Author:      Serge Martins - Martins CIE
 * License:     GPL-2.0-or-later
 * Requires PHP: 7.2
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/extensions.php';

define( 'MCIE_GEL_VERSION', '1.3.0' );

/** Seules ces adresses sont publiques : adresse => fichier, type. Rien d'autre n'est servi. */
function mcie_gel_fichiers() {
	return array(
		'guide-inframcie'       => array( 'guide-inframcie.html', 'text/html; charset=utf-8' ),
		'guide-inframcie.pdf'   => array( 'guide-inframcie.pdf', 'application/pdf' ),
		'guide-inframcie.jpg'   => array( 'guide-inframcie.jpg', 'image/jpeg' ),
		'guide-github-mcie'     => array( 'guide-github-mcie.html', 'text/html; charset=utf-8' ),
		'guide-github-mcie.pdf' => array( 'guide-github-mcie.pdf', 'application/pdf' ),
		'guide-github-mcie.jpg' => array( 'guide-github-mcie.jpg', 'image/jpeg' ),
		'guide-github-complet'     => array( 'guide-github-complet.html', 'text/html; charset=utf-8' ),
		'guide-github-complet.pdf' => array( 'guide-github-complet.pdf', 'application/pdf' ),
		'guide-github-complet.jpg' => array( 'guide-github-complet.jpg', 'image/jpeg' ),
		'guide-app-wordpress'     => array( 'guide-app-wordpress.html', 'text/html; charset=utf-8' ),
		'guide-app-wordpress.pdf' => array( 'guide-app-wordpress.pdf', 'application/pdf' ),
		'guide-app-wordpress.jpg' => array( 'guide-app-wordpress.jpg', 'image/jpeg' ),
	);
}

/** Avant toute autre extension (accès privé, cache…) : la page est servie puis WordPress s'arrête. */
function mcie_gel_servir() {
	if ( is_admin() || empty( $_SERVER['REQUEST_URI'] ) ) { return; }
	$methode = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET';
	if ( 'GET' !== $methode && 'HEAD' !== $methode ) { return; }
	$chemin = rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
	$base   = rtrim( (string) parse_url( get_option( 'home' ), PHP_URL_PATH ), '/' );
	if ( '' !== $base && 0 === strpos( $chemin, $base . '/' ) ) { $chemin = substr( $chemin, strlen( $base ) ); }
	$cle   = trim( $chemin, '/' );
	mcie_gel_page_extension( $cle, $methode );
	$liste = mcie_gel_fichiers();
	if ( ! isset( $liste[ $cle ] ) ) { return; }
	$fichier = __DIR__ . '/guides/' . $liste[ $cle ][0];
	if ( ! is_readable( $fichier ) ) { return; }

	while ( ob_get_level() > 0 ) { ob_end_clean(); }
	$html  = 0 === strpos( $liste[ $cle ][1], 'text/html' );
	$corps = file_get_contents( $fichier ); // phpcs:ignore -- fichier fixe de l'extension
	if ( $html ) { $corps = str_replace( '{{SITE}}', esc_url( rtrim( get_option( 'home' ), '/' ) ), $corps ); }
	status_header( 200 );
	header( 'Content-Type: ' . $liste[ $cle ][1] );
	header( 'Content-Length: ' . strlen( $corps ) );
	header( 'Cache-Control: public, max-age=3600' );
	header( 'X-Content-Type-Options: nosniff' );
	if ( 'application/pdf' === $liste[ $cle ][1] ) { header( 'Content-Disposition: inline; filename="' . $liste[ $cle ][0] . '"' ); }
	if ( 'HEAD' !== $methode ) { echo $corps; } // phpcs:ignore
	exit;
}
add_action( 'plugins_loaded', 'mcie_gel_servir', -9999 );

/** Extensions : liens directs vers les deux guides. */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $liens ) {
	array_unshift( $liens,
		'<a href="' . esc_url( home_url( '/guide-inframcie/' ) ) . '" target="_blank" rel="noopener">Guide inframcie.fr</a>',
		'<a href="' . esc_url( home_url( '/guide-github-mcie/' ) ) . '" target="_blank" rel="noopener">Guide GitHub</a>',
		'<a href="' . esc_url( home_url( '/guide-app-wordpress/' ) ) . '" target="_blank" rel="noopener">Guide App-WordPress</a>',
		'<a href="' . esc_url( home_url( '/guide-github-complet/' ) ) . '" target="_blank" rel="noopener">Guide GitHub complet</a>'
	);
	return $liens;
} );

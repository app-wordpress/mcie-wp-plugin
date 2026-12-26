<?php
/**
 * Plugin Name:       MCIE LDAP
 * Plugin URI:        https://inframcie.fr
 * Description:       Connexion à WordPress avec les comptes Active Directory ou du serveur LDAP Synology (LDAP / LDAPS), création des comptes LDAP à l'inscription sur le site : création automatique des comptes, synchronisation du nom et de l'e-mail, groupes AD convertis en rôles WordPress. Conçu pour le domaine exemple.lan et le thème INFRAMCIE.
 * Version:           1.42.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Serge Martins – INFRAMCIE
 * Author URI:        https://inframcie.fr
 * License:           GPL-2.0-or-later
 * Text Domain:       mcie-ldap
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/* 1.38.2 : une autre copie de MCIE LDAP est déjà chargée (ancien dossier resté dans wp-content/plugins, par ex.
   « mcie-ldap-1 » ou « mcie-ldap-ancien ») : on ne charge rien, pour éviter « Cannot redeclare » et l'erreur critique. */
if ( defined( 'MCIEL_VERSION' ) || function_exists( 'mciel_opt' ) ) {
	$GLOBALS['mciel_copie_en_double'] = array( 'chargee' => defined( 'MCIEL_DIR' ) ? MCIEL_DIR : '?', 'version' => defined( 'MCIEL_VERSION' ) ? MCIEL_VERSION : '?', 'ignoree' => plugin_dir_path( __FILE__ ) );
	add_action( 'admin_notices', function () {
		if ( ! current_user_can( 'activate_plugins' ) ) { return; }
		$d = $GLOBALS['mciel_copie_en_double'];
		echo '<div class="notice notice-error"><p><strong>MCIE LDAP : deux copies de l\'extension sont actives.</strong> La copie <code>' . esc_html( $d['chargee'] ) . '</code> (version ' . esc_html( $d['version'] ) . ') est utilisée ; la copie <code>' . esc_html( $d['ignoree'] ) . '</code> (version 1.41.0) est ignorée pour protéger le site. Désactivez puis supprimez l\'ancienne copie dans Extensions.</p></div>';
	} );
	return;
}
define( 'MCIEL_VERSION', '1.42.0' );
define( 'MCIEL_FILE', __FILE__ );
define( 'MCIEL_DIR', plugin_dir_path( __FILE__ ) );

/* 1.38.2 — Chargement protégé : MCIE LDAP ne doit jamais faire tomber le site.
   Avant de charger chaque module, on vérifie qu'aucune de ses fonctions ou classes n'existe déjà (déclarée par une autre
   extension ou par le thème) : sinon PHP s'arrêterait (« Cannot redeclare ») et tout le site afficherait
   « Il y a eu une erreur critique ». Un module en conflit ou en erreur est ignoré, le reste fonctionne, et un message
   l'indique dans l'administration (Extensions). */
if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action( 'admin_notices', function () {
		echo '<div class="notice notice-error"><p><strong>MCIE LDAP</strong> nécessite PHP 7.4 ou plus récent (version actuelle : ' . esc_html( PHP_VERSION ) . '). L\'extension ne s\'est pas chargée ; le site continue de fonctionner.</p></div>';
	} );
	return;
}

$GLOBALS['mciel_modules_ignores'] = array();
$mciel_declarations = is_readable( MCIEL_DIR . 'includes/declarations.php' ) ? include MCIEL_DIR . 'includes/declarations.php' : array();
if ( ! is_array( $mciel_declarations ) ) { $mciel_declarations = array(); }
$mciel_modules = array();
foreach ( array(
	'ldap.php',
	'auth.php',
	'admin.php',
	'provision.php',
	'diagnostic.php',
	'reset.php',
	'sync.php',
	'policy.php',
	'profil.php',
	'compte-nas.php',
	'comptes-lot.php', /* 1.36.0 : tout sélectionner, actions groupées, comptes + boîtes mail */
	'boite-auto.php', /* 1.40.0 : boîte mail @inframcie.fr créée et liée pour chaque nouveau compte */
	'comptes.php',
	'admin-complet.php',
	'connexion-adresses.php', /* 1.37.0 : connexion par identifiant, mail ou mail2 */
	'devweb-comme-admin.php', /* 1.37.0 : développeurs web / administrateurs WordPress = droits de serge.martins */
	'promos.php',
	'comptes-gestion.php',
	'suppression-forcee.php',
	'expiration.php',
	'role-dev.php',
	'purge-groupes.php',
	'groupes.php',
	'dsm-sso.php',
	'oidc.php', /* 1.39.0 : serveur SSO OpenID Connect pour les applications Synology */
	'certification-cisco.php', /* 1.38.0 : groupes Certification Cisco par rubrique et offre */
	'entreprise.php', /* 1.41.0 : entreprise des comptes (attribut o), groupes entreprise / école */
	'comptes-envoi.php', /* 1.41.0 : comptes d'envoi contact, newsletter, noreply */
	'synology-apps.php', /* 1.42.0 : Synology Contacts (carnets CardDAV) et Chat (canaux) par groupe */
) as $mciel_module ) { $mciel_modules[] = $mciel_module; }

/* 1) Contrôle de TOUS les modules avant d'en charger un seul (les modules dépendent les uns des autres :
      on charge tout ou rien, jamais une moitié d'extension) */
foreach ( $mciel_modules as $mciel_module ) {
	if ( ! is_readable( MCIEL_DIR . 'includes/' . $mciel_module ) ) { $GLOBALS['mciel_modules_ignores'][ $mciel_module ] = 'fichier absent'; continue; }
	$mciel_conflits = array();
	foreach ( (array) ( $mciel_declarations[ $mciel_module ]['f'] ?? array() ) as $mciel_nom ) {
		if ( function_exists( $mciel_nom ) ) { $mciel_conflits[] = $mciel_nom . '()'; }
	}
	foreach ( (array) ( $mciel_declarations[ $mciel_module ]['c'] ?? array() ) as $mciel_nom ) {
		if ( class_exists( $mciel_nom, false ) || interface_exists( $mciel_nom, false ) ) { $mciel_conflits[] = 'classe ' . $mciel_nom; }
	}
	if ( $mciel_conflits ) {
		$GLOBALS['mciel_modules_ignores'][ $mciel_module ] = 'déjà déclaré ailleurs (autre extension, ancienne copie de MCIE LDAP ou thème) : ' . implode( ', ', array_slice( $mciel_conflits, 0, 5 ) );
	}
}

/* 2) Chargement, seulement si aucun conflit */
if ( empty( $GLOBALS['mciel_modules_ignores'] ) ) {
	foreach ( $mciel_modules as $mciel_module ) {
		try {
			require_once MCIEL_DIR . 'includes/' . $mciel_module;
		} catch ( Throwable $mciel_e ) {
			$GLOBALS['mciel_modules_ignores'][ $mciel_module ] = get_class( $mciel_e ) . ' : ' . $mciel_e->getMessage() . ' (ligne ' . $mciel_e->getLine() . ')';
		}
	}
} else {
	$GLOBALS['mciel_modules_ignores']['(tous)'] = 'MCIE LDAP est en pause tant que le conflit ci-dessus existe ; le site fonctionne sans lui';
}
unset( $mciel_declarations, $mciel_modules, $mciel_module, $mciel_conflits, $mciel_nom, $mciel_e );

if ( ! empty( $GLOBALS['mciel_modules_ignores'] ) ) {
	error_log( 'MCIE LDAP ' . MCIEL_VERSION . ' — modules ignorés : ' . wp_json_encode( $GLOBALS['mciel_modules_ignores'] ) ); // phpcs:ignore
	add_action( 'admin_notices', function () {
		if ( ! current_user_can( 'activate_plugins' ) ) { return; }
		echo '<div class="notice notice-warning"><p><strong>MCIE LDAP ' . esc_html( MCIEL_VERSION ) . '</strong> : certains modules n\'ont pas été chargés pour protéger le site :</p><ul style="list-style:disc;margin-left:2em">';
		foreach ( $GLOBALS['mciel_modules_ignores'] as $m => $r ) { echo '<li><code>' . esc_html( $m ) . '</code> — ' . esc_html( $r ) . '</li>'; }
		echo '</ul><p>Mettez à jour les autres extensions MCIE et le thème INFRAMCIE, puis rechargez cette page.</p></div>';
	} );
}

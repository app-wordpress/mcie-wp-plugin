<?php
/**
 * Plugin Name:       MCIE Mail Block – blocage des e-mails par IP, adresse et nom
 * Plugin URI:        https://inframcie.fr/
 * Description:       Bloque les messages envoyés depuis le site (formulaires de contact, commentaires, inscriptions, mot de passe oublié, WooCommerce…) et les e-mails envoyés par WordPress, selon l'adresse IP (exacte, plage, CIDR, joker), l'adresse e-mail (exacte, domaine, joker, expression régulière), le nom affiché et des mots-clés. Liste blanche, mode test, blocage silencieux ou spam, blocage automatique des IP insistantes, limitation du nombre d'envois, domaines jetables, journal détaillé, statistiques, testeur, import/export, notifications.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            INFRAMCIE
 * License:           GPL-2.0-or-later
 * Text Domain:       mcie-mailblock
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCIEMB_VERSION', '1.1.0' );
define( 'MCIEMB_DB', '1' );
define( 'MCIEMB_FILE', __FILE__ );
define( 'MCIEMB_DIR', plugin_dir_path( __FILE__ ) );
define( 'MCIEMB_URL', plugin_dir_url( __FILE__ ) );

require_once MCIEMB_DIR . 'includes/core.php';
require_once MCIEMB_DIR . 'includes/integrations.php';
if ( is_admin() ) {
	require_once MCIEMB_DIR . 'includes/admin.php';
	require_once MCIEMB_DIR . 'includes/views.php';
}

register_activation_hook( __FILE__, 'mciemb_install' );
register_deactivation_hook( __FILE__, function () { wp_clear_scheduled_hook( 'mciemb_quotidien' ); } );
add_action( 'plugins_loaded', function () { if ( MCIEMB_DB !== get_option( 'mciemb_db' ) ) { mciemb_install(); } } );

/** Tables : règles et journal */
function mciemb_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE {$wpdb->prefix}mciemb_regles (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		liste varchar(10) NOT NULL DEFAULT 'bloc',
		type varchar(20) NOT NULL,
		valeur varchar(500) NOT NULL,
		mode varchar(20) NOT NULL DEFAULT 'auto',
		canaux varchar(255) NOT NULL DEFAULT '*',
		action varchar(20) NOT NULL DEFAULT 'defaut',
		note varchar(255) NOT NULL DEFAULT '',
		actif tinyint(1) NOT NULL DEFAULT 1,
		expire datetime NULL DEFAULT NULL,
		hits bigint(20) unsigned NOT NULL DEFAULT 0,
		dernier datetime NULL DEFAULT NULL,
		origine varchar(20) NOT NULL DEFAULT 'manuel',
		cree datetime NOT NULL,
		auteur bigint(20) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		KEY liste_type (liste,type),
		KEY actif (actif)
	) $c;" );
	dbDelta( "CREATE TABLE {$wpdb->prefix}mciemb_journal (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		date datetime NOT NULL,
		canal varchar(40) NOT NULL,
		action varchar(20) NOT NULL,
		raison varchar(40) NOT NULL DEFAULT '',
		regle_id bigint(20) unsigned NOT NULL DEFAULT 0,
		ip varchar(64) NOT NULL DEFAULT '',
		email varchar(190) NOT NULL DEFAULT '',
		nom varchar(190) NOT NULL DEFAULT '',
		sujet varchar(255) NOT NULL DEFAULT '',
		extrait text NULL,
		ua varchar(255) NOT NULL DEFAULT '',
		url varchar(255) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY date (date),
		KEY ip (ip),
		KEY canal (canal)
	) $c;" );
	update_option( 'mciemb_db', MCIEMB_DB, false );
	if ( false === get_option( 'mciemb_reglages' ) ) { add_option( 'mciemb_reglages', mciemb_defauts(), '', 'yes' ); }
	if ( ! wp_next_scheduled( 'mciemb_quotidien' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mciemb_quotidien' ); }
}

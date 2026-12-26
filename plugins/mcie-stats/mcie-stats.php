<?php
/**
 * Plugin Name: MCIE Statistiques
 * Description: Statistiques du site plus complètes que Jetpack : visites en temps réel, pages, provenance, géolocalisation (pays, régions, villes), appareils, téléchargements, recherches, 404, provenance des commentaires et bilan depuis la naissance du site. Sans service externe, sans cookie, sans adresse IP enregistrée. S'intègre à l'espace Administration du thème INFRAMCIE.
 * Version: 1.1.2
 * Author: Serge Martins
 * Text Domain: mcie-stats
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MST_VER', '1.1.2' );
define( 'MST_DIR', plugin_dir_path( __FILE__ ) );
define( 'MST_URL', plugin_dir_url( __FILE__ ) );

function mst_table( $n ) { global $wpdb; return $wpdb->prefix . 'mst_' . $n; }

function mst_defaults() {
	return array( 'track' => 1, 'skip_roles' => array( 'administrator' ), 'dnt' => 1, 'proxy' => 1, 'retention' => 730, 'offset' => 0, 'del_uninstall' => 0,
		'goals' => "Aide|/aide/\nContact|/contact/\nPortfolio|/portfolio/\nAbonnement|/abonnement/", 'funnel' => "Accueil|/\nOffres|/offres/\nInscription|/inscription/", 'report' => 0, 'report_to' => '' );
}
function mst_opt( $k ) {
	static $o = null;
	if ( null === $o ) { $o = wp_parse_args( (array) get_option( 'mst_opts', array() ), mst_defaults() ); }
	return $o[ $k ] ?? null;
}
function mst_opt_reset() { /* l'option statique se recharge à la requête suivante */ }

function mst_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE " . mst_table( 'hits' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		t datetime NOT NULL,
		d date NOT NULL,
		kind varchar(10) NOT NULL DEFAULT 'view',
		path varchar(255) NOT NULL DEFAULT '',
		post_id bigint(20) unsigned NOT NULL DEFAULT 0,
		rtype varchar(10) NOT NULL DEFAULT '',
		rname varchar(100) NOT NULL DEFAULT '',
		rhost varchar(120) NOT NULL DEFAULT '',
		rurl varchar(255) NOT NULL DEFAULT '',
		country varchar(3) NOT NULL DEFAULT '',
		region varchar(80) NOT NULL DEFAULT '',
		city varchar(80) NOT NULL DEFAULT '',
		device varchar(10) NOT NULL DEFAULT '',
		browser varchar(30) NOT NULL DEFAULT '',
		os varchar(30) NOT NULL DEFAULT '',
		lang varchar(5) NOT NULL DEFAULT '',
		sw smallint(5) unsigned NOT NULL DEFAULT 0,
		bot tinyint(1) NOT NULL DEFAULT 0,
		vh char(16) NOT NULL DEFAULT '',
		uid bigint(20) unsigned NOT NULL DEFAULT 0,
		extra varchar(255) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY d_kind (d,kind,bot),
		KEY t (t),
		KEY country (country),
		KEY post_id (post_id),
		KEY vh_d (vh,d)
	) $c;" );
	dbDelta( "CREATE TABLE " . mst_table( 'daily' ) . " (
		d date NOT NULL,
		views int(10) unsigned NOT NULL DEFAULT 0,
		visitors int(10) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (d)
	) $c;" );
	update_option( 'mst_db', MST_VER, false );
	if ( ! get_option( 'mst_since' ) ) { update_option( 'mst_since', current_time( 'mysql' ), false ); }
	if ( ! wp_next_scheduled( 'mst_daily' ) ) { wp_schedule_event( time() + 600, 'daily', 'mst_daily' ); }
}
register_activation_hook( __FILE__, 'mst_install' );
register_deactivation_hook( __FILE__, function () { wp_clear_scheduled_hook( 'mst_daily' ); } );
add_action( 'plugins_loaded', function () { if ( get_option( 'mst_db' ) !== MST_VER ) { mst_install(); } } );

require_once MST_DIR . 'inc/geo.php';
require_once MST_DIR . 'inc/ua.php';
require_once MST_DIR . 'inc/track.php';
require_once MST_DIR . 'inc/data.php';
require_once MST_DIR . 'inc/view.php';
require_once MST_DIR . 'inc/admin.php';

/** Consolidation quotidienne : jours terminés → table « daily » ; purge des visites brutes anciennes */
add_action( 'mst_daily', 'mst_rollup' );
function mst_rollup() {
	global $wpdb;
	$h = mst_table( 'hits' ); $d = mst_table( 'daily' ); $today = current_time( 'Y-m-d' );
	$wpdb->query( $wpdb->prepare( "REPLACE INTO $d (d,views,visitors) SELECT d, SUM(kind='view' AND bot=0), COUNT(DISTINCT CASE WHEN bot=0 AND kind IN ('view','404','search') THEN vh END) FROM $h WHERE d < %s GROUP BY d", $today ) ); // phpcs:ignore
	$ret = (int) mst_opt( 'retention' );
	if ( mst_opt( 'report' ) && 1 === (int) current_time( 'N' ) ) { mst_send_report(); }
	if ( $ret > 0 ) { $wpdb->query( $wpdb->prepare( "DELETE FROM $h WHERE d < %s", gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " -$ret days" ) ) ) ); } // phpcs:ignore
}

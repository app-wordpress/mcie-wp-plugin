<?php
/**
 * MCIE Visio – installation : tables, page « Visio », tâche planifiée, mises à jour.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Nom complet d'une table */
function mcv_t( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'mcv_' . $name;
}

function mcv_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c   = $wpdb->get_charset_collate();
	$sql = array();
	/* Salles : réunion immédiate, planifiée, salle personnelle ou sous-commission */
	$sql[] = 'CREATE TABLE ' . mcv_t( 'rooms' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uid varchar(32) NOT NULL DEFAULT '',
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(12) NOT NULL DEFAULT 'instant',
  title varchar(190) NOT NULL DEFAULT '',
  description text NULL,
  owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
  start_at datetime NULL,
  end_at datetime NULL,
  recur varchar(10) NOT NULL DEFAULT 'none',
  recur_until date NULL,
  access varchar(10) NOT NULL DEFAULT 'all',
  allowed_groups text NULL,
  allow_guests tinyint(1) NOT NULL DEFAULT 0,
  lobby tinyint(1) NOT NULL DEFAULT 1,
  passcode varchar(32) NOT NULL DEFAULT '',
  mute_entry tinyint(1) NOT NULL DEFAULT 0,
  video_off_entry tinyint(1) NOT NULL DEFAULT 0,
  chat tinyint(1) NOT NULL DEFAULT 1,
  share varchar(8) NOT NULL DEFAULT 'all',
  allow_record tinyint(1) NOT NULL DEFAULT 1,
  max_p int(11) NOT NULL DEFAULT 0,
  status varchar(10) NOT NULL DEFAULT 'open',
  live longtext NULL,
  reminded_for datetime NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  last_active datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uid (uid),
  KEY owner_id (owner_id),
  KEY parent_id (parent_id),
  KEY start_at (start_at)
) $c;";
	/* Invités (comptes de l'annuaire ou adresses e-mail) */
	$sql[] = 'CREATE TABLE ' . mcv_t( 'invites' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  room_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  email varchar(190) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL DEFAULT '',
  role varchar(12) NOT NULL DEFAULT 'participant',
  rsvp varchar(8) NOT NULL DEFAULT 'pending',
  PRIMARY KEY  (id),
  KEY room_id (room_id),
  KEY user_id (user_id)
) $c;";
	/* Participants : présence en direct et rapport de présence */
	$sql[] = 'CREATE TABLE ' . mcv_t( 'parts' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  room_id bigint(20) unsigned NOT NULL,
  session varchar(32) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  login varchar(60) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  grp varchar(255) NOT NULL DEFAULT '',
  linked tinyint(1) NOT NULL DEFAULT 0,
  guest tinyint(1) NOT NULL DEFAULT 0,
  role varchar(10) NOT NULL DEFAULT 'participant',
  status varchar(10) NOT NULL DEFAULT 'waiting',
  st text NULL,
  token varchar(40) NOT NULL DEFAULT '',
  joined_at datetime NOT NULL,
  last_seen datetime NOT NULL,
  left_at datetime NULL,
  PRIMARY KEY  (id),
  KEY room_id (room_id),
  KEY session (session),
  KEY user_id (user_id),
  KEY status (status)
) $c;";
	/* Messages de signalisation et ordres de l'organisateur (courte durée de vie) */
	$sql[] = 'CREATE TABLE ' . mcv_t( 'signals' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  room_id bigint(20) unsigned NOT NULL,
  from_s varchar(32) NOT NULL DEFAULT '',
  to_s varchar(32) NOT NULL DEFAULT '',
  type varchar(16) NOT NULL DEFAULT '',
  payload longtext NULL,
  created_at int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY room_id (room_id,id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mcv_t( 'chat' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  room_id bigint(20) unsigned NOT NULL,
  session varchar(32) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL DEFAULT '',
  to_s varchar(32) NOT NULL DEFAULT '',
  body text NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY room_id (room_id,id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mcv_t( 'polls' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  room_id bigint(20) unsigned NOT NULL,
  question varchar(255) NOT NULL DEFAULT '',
  options longtext NULL,
  multi tinyint(1) NOT NULL DEFAULT 0,
  anon tinyint(1) NOT NULL DEFAULT 0,
  status varchar(8) NOT NULL DEFAULT 'open',
  created_by varchar(32) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY room_id (room_id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mcv_t( 'votes' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  poll_id bigint(20) unsigned NOT NULL,
  voter varchar(64) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL DEFAULT '',
  choice int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY poll_id (poll_id)
) $c;";
	foreach ( $sql as $q ) { dbDelta( $q ); }
	update_option( 'mcv_db_version', MCV_DB_VERSION );
}

/** Page « Visio » avec le shortcode (créée ou réparée) */
function mcv_ensure_page() {
	$id = (int) get_option( 'mcv_page_id' );
	$p  = $id ? get_post( $id ) : null;
	if ( ! $p || 'trash' === $p->post_status ) {
		$p = get_page_by_path( 'visio' );
	}
	if ( ! $p ) {
		$id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Visio',
			'post_name'    => 'visio',
			'post_excerpt' => 'Réunions en visioconférence : immédiates, planifiées, salle personnelle, partage d\'écran, chat et salle d\'attente.',
			'post_content' => '<!-- wp:shortcode -->[mcie_visio]<!-- /wp:shortcode -->',
		) );
	} else {
		$id = $p->ID;
		if ( 'publish' !== $p->post_status ) { wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ); }
		if ( false === strpos( (string) $p->post_content, '[mcie_visio' ) ) {
			wp_update_post( array( 'ID' => $id, 'post_content' => $p->post_content . "\n\n<!-- wp:shortcode -->[mcie_visio]<!-- /wp:shortcode -->" ) );
		}
	}
	if ( $id && ! is_wp_error( $id ) ) {
		if ( (int) get_option( 'mcv_page_id' ) !== (int) $id ) { delete_option( 'mcv_rewrite_version' ); }
		update_option( 'mcv_page_id', (int) $id );
	}
}

function mcv_schedule() {
	if ( ! wp_next_scheduled( 'mcv_cron' ) ) { wp_schedule_event( time() + 60, 'mcv_5min', 'mcv_cron' ); }
}

add_filter( 'cron_schedules', function ( $s ) {
	$s['mcv_5min'] = array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Toutes les 5 minutes (MCIE Visio)' );
	return $s;
} );

function mcv_activate() {
	mcv_install_tables();
	mcv_ensure_page();
	mcv_schedule();
	$up = wp_upload_dir();
	$d  = trailingslashit( $up['basedir'] ) . 'mcie-visio';
	if ( wp_mkdir_p( $d ) && ! file_exists( $d . '/index.html' ) ) {
		file_put_contents( $d . '/index.html', '' ); // phpcs:ignore
		file_put_contents( $d . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
	}
	delete_option( 'mcv_rewrite_version' );
}

function mcv_deactivate() {
	wp_clear_scheduled_hook( 'mcv_cron' );
	flush_rewrite_rules();
}

/* Mise à jour de l'extension sans réactivation (zip remplacé, fichiers copiés à la main) */
add_action( 'plugins_loaded', function () {
	if ( get_option( 'mcv_db_version' ) !== MCV_DB_VERSION ) { mcv_install_tables(); }
} );
add_action( 'init', 'mcv_schedule' );
add_action( 'admin_init', function () {
	$id = (int) get_option( 'mcv_page_id' );
	if ( ! $id || 'publish' !== get_post_status( $id ) ) { mcv_ensure_page(); }
} );

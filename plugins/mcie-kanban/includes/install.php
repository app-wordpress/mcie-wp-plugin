<?php
/**
 * MCIE Kanban – installation : tables, page « Kanban », mises à jour.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Nom complet d'une table */
function mck_t( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'mck_' . $name;
}

function mck_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	$sql = array();
	$sql[] = 'CREATE TABLE ' . mck_t( 'projects' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  identifier varchar(20) NOT NULL DEFAULT '',
  description longtext NULL,
  color varchar(20) NOT NULL DEFAULT 'blue',
  owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
  is_public tinyint(1) NOT NULL DEFAULT 0,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  start_date date NULL,
  end_date date NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY owner_id (owner_id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mck_t( 'members' ) . " (
  project_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  role varchar(20) NOT NULL DEFAULT 'member',
  PRIMARY KEY  (project_id,user_id),
  KEY user_id (user_id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mck_t( 'columns' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  project_id bigint(20) unsigned NOT NULL,
  title varchar(190) NOT NULL DEFAULT '',
  description text NULL,
  position int(11) NOT NULL DEFAULT 0,
  task_limit int(11) NOT NULL DEFAULT 0,
  is_done tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY project_id (project_id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mck_t( 'swimlanes' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  project_id bigint(20) unsigned NOT NULL,
  name varchar(190) NOT NULL DEFAULT '',
  description text NULL,
  position int(11) NOT NULL DEFAULT 0,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  KEY project_id (project_id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mck_t( 'categories' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  project_id bigint(20) unsigned NOT NULL,
  name varchar(190) NOT NULL DEFAULT '',
  color varchar(20) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY project_id (project_id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mck_t( 'tasks' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  project_id bigint(20) unsigned NOT NULL,
  column_id bigint(20) unsigned NOT NULL,
  swimlane_id bigint(20) unsigned NOT NULL,
  position int(11) NOT NULL DEFAULT 0,
  title varchar(255) NOT NULL DEFAULT '',
  description longtext NULL,
  color varchar(20) NOT NULL DEFAULT 'yellow',
  owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
  creator_id bigint(20) unsigned NOT NULL DEFAULT 0,
  category_id bigint(20) unsigned NOT NULL DEFAULT 0,
  priority tinyint(1) NOT NULL DEFAULT 0,
  score int(11) NOT NULL DEFAULT 0,
  tags varchar(255) NOT NULL DEFAULT '',
  reference varchar(50) NOT NULL DEFAULT '',
  date_due datetime NULL,
  date_started datetime NULL,
  time_estimated decimal(8,2) NOT NULL DEFAULT 0,
  time_spent decimal(8,2) NOT NULL DEFAULT 0,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  date_completed datetime NULL,
  date_moved datetime NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY project_id (project_id),
  KEY column_id (column_id),
  KEY owner_id (owner_id),
  KEY is_active (is_active)
) $c;";
	$sql[] = 'CREATE TABLE ' . mck_t( 'subtasks' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  task_id bigint(20) unsigned NOT NULL,
  title varchar(255) NOT NULL DEFAULT '',
  status tinyint(1) NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  position int(11) NOT NULL DEFAULT 0,
  time_estimated decimal(8,2) NOT NULL DEFAULT 0,
  time_spent decimal(8,2) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY task_id (task_id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mck_t( 'comments' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  task_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  comment longtext NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY task_id (task_id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mck_t( 'files' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  task_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(255) NOT NULL DEFAULT '',
  path varchar(255) NOT NULL DEFAULT '',
  mime varchar(100) NOT NULL DEFAULT '',
  size bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY task_id (task_id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mck_t( 'links' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  task_id bigint(20) unsigned NOT NULL,
  opposite_id bigint(20) unsigned NOT NULL,
  label varchar(40) NOT NULL DEFAULT 'relates',
  PRIMARY KEY  (id),
  KEY task_id (task_id),
  KEY opposite_id (opposite_id)
) $c;";
	$sql[] = 'CREATE TABLE ' . mck_t( 'activity' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  project_id bigint(20) unsigned NOT NULL,
  task_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  event varchar(40) NOT NULL DEFAULT '',
  data text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY project_id (project_id),
  KEY task_id (task_id)
) $c;";
	foreach ( $sql as $q ) { dbDelta( $q ); }
	if ( function_exists( 'mck_teams_install' ) ) { mck_teams_install(); }
	update_option( 'mck_db_version', MCK_DB_VERSION );
}

/** Page « Kanban » avec le shortcode (créée ou réparée) */
function mck_ensure_page() {
	$id = (int) get_option( 'mck_page_id' );
	$p  = $id ? get_post( $id ) : null;
	if ( ! $p || 'trash' === $p->post_status ) {
		$p = get_page_by_path( 'kanban' );
	}
	if ( ! $p ) {
		$id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Kanban',
			'post_name'    => 'kanban',
			'post_excerpt' => 'Projets et tâches en tableau Kanban : glisser-déposer, sous-tâches, commentaires et fichiers.',
			'post_content' => '<!-- wp:shortcode -->[mcie_kanban]<!-- /wp:shortcode -->',
		) );
	} else {
		$id = $p->ID;
		if ( 'publish' !== $p->post_status ) { wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ); }
		if ( false === strpos( (string) $p->post_content, '[mcie_kanban' ) ) {
			wp_update_post( array( 'ID' => $id, 'post_content' => $p->post_content . "\n\n<!-- wp:shortcode -->[mcie_kanban]<!-- /wp:shortcode -->" ) );
		}
	}
	if ( $id && ! is_wp_error( $id ) ) { update_option( 'mck_page_id', (int) $id ); }
}

function mck_activate() {
	mck_install_tables();
	mck_ensure_page();
	$up = wp_upload_dir();
	$d  = trailingslashit( $up['basedir'] ) . 'mcie-kanban';
	if ( wp_mkdir_p( $d ) && ! file_exists( $d . '/index.html' ) ) {
		file_put_contents( $d . '/index.html', '' ); // phpcs:ignore
		file_put_contents( $d . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
	}
	flush_rewrite_rules();
}

function mck_deactivate() {
	flush_rewrite_rules();
}

/* Mise à jour de l'extension sans réactivation (fichiers copiés à la main, mise à jour par zip) */
add_action( 'plugins_loaded', function () {
	if ( get_option( 'mck_db_version' ) !== MCK_DB_VERSION ) {
		mck_install_tables();
	}
} );
add_action( 'admin_init', function () {
	$id = (int) get_option( 'mck_page_id' );
	if ( ! $id || 'publish' !== get_post_status( $id ) ) { mck_ensure_page(); }
} );

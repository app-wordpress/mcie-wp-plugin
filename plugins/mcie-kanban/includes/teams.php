<?php
/**
 * MCIE Kanban – membres WordPress + LDAP, équipes (groupe + sous-groupe) et catégories prédéfinies.
 * La partie LDAP s'appuie sur l'extension MCIE LDAP (active, avec droit d'écriture) ; sans elle, rien n'est modifié côté annuaire.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Catégories prédéfinies                                              */
/* ------------------------------------------------------------------ */
function mck_default_categories() {
	return apply_filters( 'mck_default_categories', array(
		'Infrastructure'             => 'blue',
		'Réseau'                     => 'blue',
		'Serveurs et virtualisation' => 'purple',
		'Sécurité'                   => 'red',
		'Sauvegarde et continuité'   => 'orange',
		'Support utilisateurs'       => 'green',
		'Incident'                   => 'red',
		'Demande de changement'      => 'yellow',
		'Maintenance'                => 'orange',
		'Développement'              => 'purple',
		'Base de données'            => 'blue',
		'Documentation'              => 'grey',
		'Formation'                  => 'green',
		'Veille technologique'       => 'grey',
		'Projet pédagogique'         => 'yellow',
		'Administratif'              => 'grey',
		'Amélioration'               => 'green',
		'Bug'                        => 'red',
		'Test et recette'            => 'yellow',
		'Déploiement'                => 'purple',
	) );
}

/** Ajoute les catégories prédéfinies absentes d'un projet ; retourne le nombre ajouté */
function mck_seed_categories( $pid ) {
	global $wpdb;
	$have = array_map( 'mb_strtolower', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT name FROM ' . mck_t( 'categories' ) . ' WHERE project_id = %d', $pid ) ) ); // phpcs:ignore
	$n = 0;
	foreach ( mck_default_categories() as $name => $color ) {
		if ( in_array( mb_strtolower( $name ), $have, true ) ) { continue; }
		$wpdb->insert( mck_t( 'categories' ), array( 'project_id' => $pid, 'name' => $name, 'color' => $color ) ); // phpcs:ignore
		$n++;
	}
	return $n;
}

function mck_api_categories_defaults( $r ) {
	$p = mck_need_project( $r['id'], 'manage' );
	if ( is_wp_error( $p ) ) { return $p; }
	$n = mck_seed_categories( $p->id );
	if ( $n ) { mck_log( $p->id, 0, 'categories.create', array( 'name' => $n . ' catégories prédéfinies' ) ); }
	return array( 'added' => $n );
}

/* ------------------------------------------------------------------ */
/* LDAP                                                                */
/* ------------------------------------------------------------------ */
function mck_ldap_available() {
	return function_exists( 'mciel_is_linked' ) && function_exists( 'mciel_connect' ) && function_exists( 'mciel_create_group' ) && function_exists( 'mciel_set_membership' );
}
function mck_ldap_writable() {
	return mck_ldap_available() && function_exists( 'mciel_sync_ready' ) && mciel_sync_ready();
}

/** Comptes présents à la fois dans WordPress et dans l'annuaire LDAP */
function mck_api_ldap_users( $r ) {
	$s = mck_s( $r, 'search' );
	if ( mb_strlen( $s ) < 2 ) { return array(); }
	if ( ! mck_ldap_available() ) { return mck_err( 'L\'extension MCIE LDAP n\'est pas active : impossible de vérifier la présence dans l\'annuaire.', 409 ); }
	$users = get_users( array( 'search' => '*' . $s . '*', 'search_columns' => array( 'user_login', 'display_name', 'user_email' ), 'number' => 40, 'orderby' => 'display_name', 'fields' => array( 'ID' ) ) );
	$out = array();
	foreach ( $users as $u ) {
		if ( ! mciel_is_linked( $u->ID ) ) { continue; }
		$i = mck_user_info( $u->ID );
		if ( $i ) { $out[] = $i; }
		if ( count( $out ) >= 15 ) { break; }
	}
	return $out;
}

function mck_api_ldap_status() {
	return array( 'available' => mck_ldap_available(), 'writable' => mck_ldap_writable() );
}

/* ------------------------------------------------------------------ */
/* Équipes                                                             */
/* ------------------------------------------------------------------ */
function mck_teams_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . mck_t( 'teams' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  project_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL DEFAULT '',
  group_cn varchar(64) NOT NULL DEFAULT '',
  lead_cn varchar(64) NOT NULL DEFAULT '',
  ldap tinyint(1) NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY project_id (project_id)
) " . $wpdb->get_charset_collate() . ';' );
}

function mck_team_format( $t ) {
	return array( 'id' => (int) $t->id, 'name' => $t->name, 'group_cn' => $t->group_cn, 'lead_cn' => $t->lead_cn, 'ldap' => (int) $t->ldap, 'created_at' => $t->created_at );
}

function mck_api_teams( $r ) {
	global $wpdb;
	$p = mck_need_project( $r['id'] );
	if ( is_wp_error( $p ) ) { return $p; }
	return array_map( 'mck_team_format', (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'teams' ) . ' WHERE project_id = %d ORDER BY name ASC', $p->id ) ) ); // phpcs:ignore
}

/** Crée l'équipe : groupe « equipe-xxx » et sous-groupe « equipe-xxx-responsables » (LDAP + rôles WordPress), puis ajoute les membres au projet */
function mck_api_team_create( $r ) {
	global $wpdb;
	$p = mck_need_project( $r['id'], 'manage' );
	if ( is_wp_error( $p ) ) { return $p; }
	$name = mb_substr( mck_s( $r, 'name' ), 0, 190 );
	if ( mb_strlen( $name ) < 2 ) { return mck_err( 'Donnez un nom à l\'équipe (2 caractères au moins).' ); }
	$slug = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $name ) ) ), '-' );
	$slug = substr( preg_replace( '/^(equipe|equipes)-/', '', $slug ), 0, 40 ); /* « Équipe réseau » → equipe-reseau */
	$slug = trim( $slug, '-' );
	if ( '' === $slug ) { return mck_err( 'Nom d\'équipe invalide.' ); }
	$cn   = 'equipe-' . $slug;
	$lead = $cn . '-responsables';
	if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . mck_t( 'teams' ) . ' WHERE group_cn = %s', $cn ) ) ) { return mck_err( 'Une équipe porte déjà ce nom.', 409 ); } // phpcs:ignore

	$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $r->get_param( 'members' ) ) ) ) );
	$led = array_values( array_intersect( $ids, array_map( 'intval', (array) $r->get_param( 'leaders' ) ) ) );
	foreach ( $ids as $uid ) {
		if ( ! get_userdata( $uid ) ) { return mck_err( 'Utilisateur introuvable (#' . $uid . ').' ); }
		if ( mck_ldap_available() && ! mciel_is_linked( $uid ) ) { return mck_err( mck_user_info( $uid )['name'] . ' n\'est pas relié(e) à l\'annuaire LDAP.' ); }
	}

	$ldap = 0;
	$msgs = array();
	if ( mck_ldap_writable() ) {
		$conn = mciel_connect( true );
		if ( is_wp_error( $conn ) ) { return mck_err( 'Annuaire LDAP inaccessible : ' . $conn->get_error_message(), 502 ); }
		foreach ( array( $cn => 'Équipe « ' . $name . ' » (projet ' . $p->name . ')', $lead => 'Responsables de l\'équipe « ' . $name . ' »' ) as $g => $desc ) {
			if ( function_exists( 'mciel_group' ) && mciel_group( $conn, $g ) ) { continue; }
			$res = mciel_create_group( $conn, $g, $desc );
			if ( is_wp_error( $res ) ) { ldap_unbind( $conn ); return mck_err( 'Groupe LDAP « ' . $g . ' » : ' . $res->get_error_message(), 502 ); }
		}
		$groups = mciel_ldap_groups( $conn );
		if ( function_exists( 'mciel_sync_roles' ) ) { mciel_sync_roles( $groups ); } /* crée les rôles WordPress « Groupe : … » */
		foreach ( $ids as $uid ) {
			$lid = mciel_wp_ldap_ids( $uid );
			if ( ! $lid ) { $msgs[] = mck_user_info( $uid )['name'] . ' : compte LDAP non identifiable, ajouté au projet seulement.'; continue; }
			foreach ( array_filter( array( $cn, in_array( $uid, $led, true ) ? $lead : '' ) ) as $g ) {
				if ( empty( $groups[ $g ] ) ) { continue; }
				$ok = mciel_set_membership( $conn, $groups[ $g ], $lid[0], $lid[1], true );
				if ( is_wp_error( $ok ) ) { $msgs[] = $ok->get_error_message(); }
			}
		}
		$groups = mciel_ldap_groups( $conn );
		foreach ( $ids as $uid ) {
			$lid = mciel_wp_ldap_ids( $uid );
			if ( $lid && function_exists( 'mciel_user_groups' ) && function_exists( 'mciel_apply_group_roles' ) ) { mciel_apply_group_roles( $uid, mciel_user_groups( $groups, $lid[0], $lid[1] ) ); }
		}
		ldap_unbind( $conn );
		$ldap = 1;
	} else {
		$msgs[] = mck_ldap_available() ? 'L\'extension MCIE LDAP n\'a pas le droit d\'écrire dans l\'annuaire : l\'équipe est créée dans le Kanban seulement.' : 'L\'extension MCIE LDAP n\'est pas active : l\'équipe est créée dans le Kanban seulement.';
	}

	$wpdb->insert( mck_t( 'teams' ), array( 'project_id' => $p->id, 'name' => $name, 'group_cn' => $cn, 'lead_cn' => $lead, 'ldap' => $ldap, 'created_by' => get_current_user_id(), 'created_at' => mck_now() ) ); // phpcs:ignore
	$tid = (int) $wpdb->insert_id;
	foreach ( $ids as $uid ) {
		if ( (int) $p->owner_id === $uid ) { continue; }
		$wpdb->replace( mck_t( 'members' ), array( 'project_id' => $p->id, 'user_id' => $uid, 'role' => in_array( $uid, $led, true ) ? 'manager' : 'member' ) ); // phpcs:ignore
		mck_notify( $uid, 'Vous avez été ajouté à l\'équipe « ' . $name . ' »', 'Vous faites partie de l\'équipe « ' . $name . ' » du projet « ' . $p->name . ' ».' . "\n\n" . mck_page_url() . '#/projet/' . $p->id );
	}
	mck_log( $p->id, 0, 'team.create', array( 'name' => $name ) );
	return array( 'team' => mck_team_format( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'teams' ) . ' WHERE id = %d', $tid ) ) ), 'members' => mck_members( $p ), 'ldap' => $ldap, 'messages' => $msgs ); // phpcs:ignore
}

add_action( 'rest_api_init', function () {
	$ns   = 'mck/v1';
	$auth = function () { return is_user_logged_in(); };
	$reg  = function ( $route, $methods, $cb ) use ( $ns, $auth ) {
		register_rest_route( $ns, $route, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $auth ) );
	};
	$reg( '/ldap/users', 'GET', 'mck_api_ldap_users' );
	$reg( '/ldap/status', 'GET', 'mck_api_ldap_status' );
	$reg( '/projects/(?P<id>\d+)/teams', 'GET', 'mck_api_teams' );
	$reg( '/projects/(?P<id>\d+)/teams', 'POST', 'mck_api_team_create' );
	$reg( '/projects/(?P<id>\d+)/categories/defaults', 'POST', 'mck_api_categories_defaults' );
} );

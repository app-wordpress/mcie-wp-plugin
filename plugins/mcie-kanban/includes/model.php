<?php
/**
 * MCIE Kanban – données et droits.
 *
 * Rôles dans un projet :
 *   manager : tout (réglages, colonnes, membres, suppression)
 *   member  : créer, modifier, déplacer les tâches
 *   viewer  : lecture seule
 * Administrateurs WordPress (manage_options) : manager partout.
 * Projet « public » : tout utilisateur connecté le voit en lecture.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mck_colors() {
	return array(
		'yellow'      => array( 'Jaune', '#f5d547' ),
		'blue'        => array( 'Bleu', '#4f8ef7' ),
		'green'       => array( 'Vert', '#3fb97a' ),
		'purple'      => array( 'Violet', '#9b6cf0' ),
		'red'         => array( 'Rouge', '#ef5350' ),
		'orange'      => array( 'Orange', '#f59e3b' ),
		'grey'        => array( 'Gris', '#a0aab8' ),
		'brown'       => array( 'Marron', '#a1795a' ),
		'deep_orange' => array( 'Orange foncé', '#ff7043' ),
		'dark_grey'   => array( 'Gris foncé', '#64708a' ),
		'pink'        => array( 'Rose', '#ec6fa8' ),
		'teal'        => array( 'Sarcelle', '#26a69a' ),
		'cyan'        => array( 'Cyan', '#29b6d6' ),
		'lime'        => array( 'Citron vert', '#b5d334' ),
		'light_green' => array( 'Vert clair', '#8bc96b' ),
		'amber'       => array( 'Ambre', '#ffb300' ),
	);
}

function mck_color( $c, $def = 'yellow' ) {
	$c = sanitize_key( (string) $c );
	return isset( mck_colors()[ $c ] ) ? $c : $def;
}

function mck_now() {
	return current_time( 'mysql' );
}

/* ------------------------------------------------------------------ */
/* Droits                                                              */
/* ------------------------------------------------------------------ */
function mck_is_admin( $uid = 0 ) {
	$uid = $uid ? $uid : get_current_user_id();
	return $uid && (bool) apply_filters( 'mck_is_admin', user_can( $uid, 'manage_options' ), $uid );
}

/** Rôle de l'utilisateur dans le projet : manager | member | viewer | '' */
function mck_role( $project, $uid = 0 ) {
	global $wpdb;
	$uid = $uid ? (int) $uid : get_current_user_id();
	if ( ! $uid ) { return ''; }
	$p = is_object( $project ) ? $project : mck_project( (int) $project );
	if ( ! $p ) { return ''; }
	if ( mck_is_admin( $uid ) || (int) $p->owner_id === $uid ) { return 'manager'; }
	$r = $wpdb->get_var( $wpdb->prepare( 'SELECT role FROM ' . mck_t( 'members' ) . ' WHERE project_id = %d AND user_id = %d', $p->id, $uid ) ); // phpcs:ignore
	if ( $r ) { return $r; }
	return (int) $p->is_public ? 'viewer' : '';
}

function mck_can_view( $p ) { return '' !== mck_role( $p ); }
function mck_can_edit( $p ) { return in_array( mck_role( $p ), array( 'manager', 'member' ), true ); }
function mck_can_manage( $p ) { return 'manager' === mck_role( $p ); }

/** Peut créer un projet (filtre mck_can_create_project) */
function mck_can_create() {
	return (bool) apply_filters( 'mck_can_create_project', is_user_logged_in() );
}

/* ------------------------------------------------------------------ */
/* Lecture                                                             */
/* ------------------------------------------------------------------ */
function mck_project( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'projects' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
}

function mck_task_row( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'tasks' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
}

/** Projets visibles par l'utilisateur */
function mck_projects_for_user( $uid = 0, $with_inactive = false ) {
	global $wpdb;
	$uid = $uid ? $uid : get_current_user_id();
	$act = $with_inactive ? '' : ' AND p.is_active = 1';
	if ( mck_is_admin( $uid ) ) {
		return $wpdb->get_results( 'SELECT p.* FROM ' . mck_t( 'projects' ) . ' p WHERE 1=1' . $act . ' ORDER BY p.is_active DESC, p.name ASC' ); // phpcs:ignore
	}
	return $wpdb->get_results( $wpdb->prepare( // phpcs:ignore
		'SELECT DISTINCT p.* FROM ' . mck_t( 'projects' ) . ' p LEFT JOIN ' . mck_t( 'members' ) . ' m ON m.project_id = p.id AND m.user_id = %d
		 WHERE (p.owner_id = %d OR m.user_id IS NOT NULL OR p.is_public = 1)' . $act . ' ORDER BY p.is_active DESC, p.name ASC',
		$uid, $uid
	) );
}

function mck_user_info( $uid ) {
	static $cache = array();
	$uid = (int) $uid;
	if ( ! $uid ) { return null; }
	if ( ! isset( $cache[ $uid ] ) ) {
		$u = get_userdata( $uid );
		if ( ! $u ) { $cache[ $uid ] = null; } else {
			$n     = trim( $u->first_name . ' ' . $u->last_name );
			if ( '' === $n ) { $n = $u->display_name ? $u->display_name : $u->user_login; }
			$parts = preg_split( '/[\s.\-_]+/u', $n, -1, PREG_SPLIT_NO_EMPTY );
			$ini   = mb_strtoupper( mb_substr( $parts[0], 0, 1 ) . ( count( $parts ) > 1 ? mb_substr( end( $parts ), 0, 1 ) : mb_substr( $parts[0], 1, 1 ) ) );
			$cache[ $uid ] = array( 'id' => $uid, 'name' => $n, 'initials' => $ini );
		}
	}
	return $cache[ $uid ];
}

function mck_format_project( $p, $counts = true ) {
	global $wpdb;
	$out = array(
		'id'          => (int) $p->id,
		'name'        => $p->name,
		'identifier'  => $p->identifier,
		'description' => (string) $p->description,
		'color'       => $p->color,
		'owner'       => mck_user_info( $p->owner_id ),
		'is_public'   => (int) $p->is_public,
		'is_active'   => (int) $p->is_active,
		'start_date'  => $p->start_date,
		'end_date'    => $p->end_date,
		'role'        => mck_role( $p ),
		'updated_at'  => $p->updated_at,
	);
	if ( $counts ) {
		$out['nb_open']   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( 'tasks' ) . ' WHERE project_id = %d AND is_active = 1', $p->id ) ); // phpcs:ignore
		$out['nb_closed'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( 'tasks' ) . ' WHERE project_id = %d AND is_active = 0', $p->id ) ); // phpcs:ignore
		$out['nb_late']   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( 'tasks' ) . ' WHERE project_id = %d AND is_active = 1 AND date_due IS NOT NULL AND date_due < %s', $p->id, mck_now() ) ); // phpcs:ignore
		$out['nb_members'] = 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( 'members' ) . ' WHERE project_id = %d AND user_id <> %d', $p->id, $p->owner_id ) ); // phpcs:ignore
	}
	return $out;
}

/** Tâche au format API (avec compteurs pour la carte) */
function mck_format_task( $t, $counts = null ) {
	global $wpdb;
	if ( null === $counts ) {
		$counts = array(
			'sub_total' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( 'subtasks' ) . ' WHERE task_id = %d', $t->id ) ), // phpcs:ignore
			'sub_done'  => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( 'subtasks' ) . ' WHERE task_id = %d AND status = 2', $t->id ) ), // phpcs:ignore
			'comments'  => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( 'comments' ) . ' WHERE task_id = %d', $t->id ) ), // phpcs:ignore
			'files'     => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( 'files' ) . ' WHERE task_id = %d', $t->id ) ), // phpcs:ignore
			'links'     => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( 'links' ) . ' WHERE task_id = %d OR opposite_id = %d', $t->id, $t->id ) ), // phpcs:ignore
		);
	}
	$tags = array_values( array_filter( array_map( 'trim', explode( ',', (string) $t->tags ) ) ) );
	return array(
		'id'             => (int) $t->id,
		'project_id'     => (int) $t->project_id,
		'column_id'      => (int) $t->column_id,
		'swimlane_id'    => (int) $t->swimlane_id,
		'position'       => (int) $t->position,
		'title'          => $t->title,
		'description'    => (string) $t->description,
		'color'          => $t->color,
		'owner'          => mck_user_info( $t->owner_id ),
		'owner_id'       => (int) $t->owner_id,
		'creator'        => mck_user_info( $t->creator_id ),
		'category_id'    => (int) $t->category_id,
		'priority'       => (int) $t->priority,
		'score'          => (int) $t->score,
		'tags'           => $tags,
		'reference'      => $t->reference,
		'date_due'       => $t->date_due ? substr( $t->date_due, 0, 10 ) : '',
		'date_started'   => $t->date_started ? substr( $t->date_started, 0, 10 ) : '',
		'time_estimated' => (float) $t->time_estimated,
		'time_spent'     => (float) $t->time_spent,
		'is_active'      => (int) $t->is_active,
		'date_completed' => $t->date_completed,
		'created_at'     => $t->created_at,
		'updated_at'     => $t->updated_at,
		'date_moved'     => $t->date_moved,
		'nb_subtasks'    => (int) $counts['sub_total'],
		'nb_subtasks_done' => (int) $counts['sub_done'],
		'nb_comments'    => (int) $counts['comments'],
		'nb_files'       => (int) $counts['files'],
		'nb_links'       => (int) $counts['links'],
	);
}

/** Tâches d'un projet avec compteurs (requêtes groupées) */
function mck_project_tasks( $pid, $closed = false ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'tasks' ) . ' WHERE project_id = %d' . ( $closed ? '' : ' AND is_active = 1' ) . ' ORDER BY position ASC, id ASC', $pid ) ); // phpcs:ignore
	if ( ! $rows ) { return array(); }
	$ids = implode( ',', array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) );
	$agg = function ( $sql ) use ( $wpdb ) {
		$o = array();
		foreach ( (array) $wpdb->get_results( $sql ) as $r ) { $o[ (int) $r->k ] = (int) $r->n; } // phpcs:ignore
		return $o;
	};
	$st  = $agg( 'SELECT task_id k, COUNT(*) n FROM ' . mck_t( 'subtasks' ) . " WHERE task_id IN ($ids) GROUP BY task_id" );
	$sd  = $agg( 'SELECT task_id k, COUNT(*) n FROM ' . mck_t( 'subtasks' ) . " WHERE task_id IN ($ids) AND status = 2 GROUP BY task_id" );
	$cm  = $agg( 'SELECT task_id k, COUNT(*) n FROM ' . mck_t( 'comments' ) . " WHERE task_id IN ($ids) GROUP BY task_id" );
	$fl  = $agg( 'SELECT task_id k, COUNT(*) n FROM ' . mck_t( 'files' ) . " WHERE task_id IN ($ids) GROUP BY task_id" );
	$lk1 = $agg( 'SELECT task_id k, COUNT(*) n FROM ' . mck_t( 'links' ) . " WHERE task_id IN ($ids) GROUP BY task_id" );
	$lk2 = $agg( 'SELECT opposite_id k, COUNT(*) n FROM ' . mck_t( 'links' ) . " WHERE opposite_id IN ($ids) GROUP BY opposite_id" );
	$out = array();
	foreach ( $rows as $t ) {
		$i     = (int) $t->id;
		$out[] = mck_format_task( $t, array(
			'sub_total' => isset( $st[ $i ] ) ? $st[ $i ] : 0,
			'sub_done'  => isset( $sd[ $i ] ) ? $sd[ $i ] : 0,
			'comments'  => isset( $cm[ $i ] ) ? $cm[ $i ] : 0,
			'files'     => isset( $fl[ $i ] ) ? $fl[ $i ] : 0,
			'links'     => ( isset( $lk1[ $i ] ) ? $lk1[ $i ] : 0 ) + ( isset( $lk2[ $i ] ) ? $lk2[ $i ] : 0 ),
		) );
	}
	return $out;
}

/** Membres d'un projet (propriétaire inclus) */
function mck_members( $p ) {
	global $wpdb;
	$out = array();
	$own = mck_user_info( $p->owner_id );
	if ( $own ) { $out[ (int) $p->owner_id ] = $own + array( 'role' => 'manager', 'owner' => 1 ); }
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'members' ) . ' WHERE project_id = %d', $p->id ) ) as $m ) { // phpcs:ignore
		$u = mck_user_info( $m->user_id );
		if ( $u && ! isset( $out[ (int) $m->user_id ] ) ) { $out[ (int) $m->user_id ] = $u + array( 'role' => $m->role, 'owner' => 0 ); }
	}
	return array_values( $out );
}

/* ------------------------------------------------------------------ */
/* Journal d'activité                                                  */
/* ------------------------------------------------------------------ */
function mck_log( $pid, $tid, $event, $data = array() ) {
	global $wpdb;
	$wpdb->insert( mck_t( 'activity' ), array( // phpcs:ignore
		'project_id' => (int) $pid,
		'task_id'    => (int) $tid,
		'user_id'    => get_current_user_id(),
		'event'      => $event,
		'data'       => wp_json_encode( $data ),
		'created_at' => mck_now(),
	) );
	$wpdb->update( mck_t( 'projects' ), array( 'updated_at' => mck_now() ), array( 'id' => (int) $pid ) ); // phpcs:ignore
}

function mck_activity( $pid, $tid = 0, $limit = 60 ) {
	global $wpdb;
	$sql = $tid
		? $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'activity' ) . ' WHERE task_id = %d ORDER BY id DESC LIMIT %d', $tid, $limit ) // phpcs:ignore
		: $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'activity' ) . ' WHERE project_id = %d ORDER BY id DESC LIMIT %d', $pid, $limit ); // phpcs:ignore
	$out = array();
	foreach ( (array) $wpdb->get_results( $sql ) as $a ) { // phpcs:ignore
		$out[] = array(
			'id'         => (int) $a->id,
			'task_id'    => (int) $a->task_id,
			'user'       => mck_user_info( $a->user_id ),
			'event'      => $a->event,
			'data'       => json_decode( (string) $a->data, true ),
			'created_at' => $a->created_at,
		);
	}
	return $out;
}

/* ------------------------------------------------------------------ */
/* Notifications par e-mail                                            */
/* ------------------------------------------------------------------ */
function mck_notify( $uid, $subject, $body, $task = null ) {
	$uid = (int) $uid;
	if ( ! $uid || $uid === get_current_user_id() || ! apply_filters( 'mck_send_mail', true, $uid, $subject ) ) { return; }
	if ( get_user_meta( $uid, 'mck_no_mail', true ) ) { return; }
	$u = get_userdata( $uid );
	if ( ! $u || ! is_email( $u->user_email ) ) { return; }
	if ( $task ) { $body .= "\n\n" . mck_task_url( $task->id ) . "\n"; }
	wp_mail( $u->user_email, '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' . $subject, $body );
}

function mck_page_url() {
	$id = (int) get_option( 'mck_page_id' );
	return $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : home_url( '/kanban/' );
}

function mck_task_url( $tid ) {
	return mck_page_url() . '#/tache/' . (int) $tid;
}

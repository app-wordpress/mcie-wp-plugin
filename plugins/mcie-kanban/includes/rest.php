<?php
/**
 * MCIE Kanban – API REST (espace de noms mck/v1), utilisée par l'interface.
 * Authentification : cookie WordPress + jeton X-WP-Nonce (wp_rest).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Outils                                                              */
/* ------------------------------------------------------------------ */
function mck_err( $msg, $code = 400 ) {
	return new WP_Error( 'mck', $msg, array( 'status' => $code ) );
}

/** Projet visible, sinon erreur */
function mck_need_project( $pid, $level = 'view' ) {
	$p = mck_project( (int) $pid );
	if ( ! $p ) { return mck_err( 'Projet introuvable.', 404 ); }
	$ok = 'manage' === $level ? mck_can_manage( $p ) : ( 'edit' === $level ? mck_can_edit( $p ) : mck_can_view( $p ) );
	if ( ! $ok ) { return mck_err( 'manage' === $level ? 'Réservé aux responsables du projet.' : ( 'edit' === $level ? 'Accès en lecture seule à ce projet.' : 'Projet non accessible.' ), 403 ); }
	return $p;
}

/** Tâche + projet, avec contrôle d'accès */
function mck_need_task( $tid, $level = 'view' ) {
	$t = mck_task_row( (int) $tid );
	if ( ! $t ) { return mck_err( 'Tâche introuvable.', 404 ); }
	$p = mck_need_project( $t->project_id, $level );
	if ( is_wp_error( $p ) ) { return $p; }
	return array( $t, $p );
}

function mck_s( $r, $k, $def = '' ) {
	$v = $r->get_param( $k );
	return null === $v ? $def : sanitize_text_field( wp_unslash( (string) $v ) );
}

function mck_txt( $r, $k ) {
	$v = $r->get_param( $k );
	return null === $v ? null : sanitize_textarea_field( wp_unslash( (string) $v ) );
}

function mck_date( $v ) {
	$v = trim( (string) $v );
	if ( '' === $v ) { return null; }
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v . ' 00:00:00' : null;
}

function mck_tags( $v ) {
	if ( is_array( $v ) ) { $v = implode( ',', $v ); }
	$t = array_unique( array_filter( array_map( function ( $x ) { return mb_substr( trim( sanitize_text_field( $x ) ), 0, 40 ); }, explode( ',', (string) $v ) ) ) );
	return mb_substr( implode( ',', $t ), 0, 255 );
}

/** L'utilisateur peut-il recevoir des tâches dans ce projet ? */
function mck_assignable( $p, $uid ) {
	$uid = (int) $uid;
	return 0 === $uid || in_array( mck_role( $p, $uid ), array( 'manager', 'member' ), true );
}

/** Renumérote une cellule (colonne + couloir) en plaçant éventuellement une tâche à un rang donné */
function mck_reorder_cell( $pid, $cid, $sid, $tid = 0, $pos = -1 ) {
	global $wpdb;
	$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . mck_t( 'tasks' ) . ' WHERE project_id = %d AND column_id = %d AND swimlane_id = %d AND is_active = 1 AND id <> %d ORDER BY position ASC, id ASC', $pid, $cid, $sid, $tid ) ) ); // phpcs:ignore
	if ( $tid ) {
		$pos = ( $pos < 0 || $pos > count( $ids ) ) ? count( $ids ) : (int) $pos;
		array_splice( $ids, $pos, 0, array( (int) $tid ) );
	}
	foreach ( $ids as $i => $id ) {
		$wpdb->update( mck_t( 'tasks' ), array( 'position' => $i + 1 ), array( 'id' => $id ) ); // phpcs:ignore
	}
}

function mck_first_id( $table, $pid ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . mck_t( $table ) . ' WHERE project_id = %d ORDER BY position ASC, id ASC LIMIT 1', $pid ) ); // phpcs:ignore
}

function mck_belongs( $table, $id, $pid ) {
	global $wpdb;
	return (int) $id && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( $table ) . ' WHERE id = %d AND project_id = %d', $id, $pid ) ) > 0; // phpcs:ignore
}

function mck_link_labels() {
	return array(
		'relates'          => array( 'est lié à', 'relates' ),
		'blocks'           => array( 'bloque', 'is_blocked_by' ),
		'is_blocked_by'    => array( 'est bloqué par', 'blocks' ),
		'duplicates'       => array( 'duplique', 'is_duplicated_by' ),
		'is_duplicated_by' => array( 'est dupliqué par', 'duplicates' ),
		'is_parent_of'     => array( 'est parent de', 'is_child_of' ),
		'is_child_of'      => array( 'est enfant de', 'is_parent_of' ),
	);
}

/* ------------------------------------------------------------------ */
/* Routes                                                              */
/* ------------------------------------------------------------------ */
add_action( 'rest_api_init', function () {
	$ns   = 'mck/v1';
	$auth = function () { return is_user_logged_in(); };
	$id   = array( 'validate_callback' => function ( $v ) { return is_numeric( $v ); } );
	$reg  = function ( $route, $methods, $cb ) use ( $ns, $auth ) {
		register_rest_route( $ns, $route, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $auth ) );
	};

	$reg( '/me', 'GET', 'mck_api_me' );
	$reg( '/me', 'PUT,PATCH', function ( $r ) {
		if ( null !== $r->get_param( 'mail' ) ) {
			if ( $r->get_param( 'mail' ) ) { delete_user_meta( get_current_user_id(), 'mck_no_mail' ); } else { update_user_meta( get_current_user_id(), 'mck_no_mail', 1 ); }
		}
		return array( 'mail' => ! get_user_meta( get_current_user_id(), 'mck_no_mail', true ) );
	} );
	$reg( '/users', 'GET', 'mck_api_users' );
	$reg( '/projects', 'GET', 'mck_api_projects' );
	$reg( '/projects', 'POST', 'mck_api_project_create' );
	$reg( '/projects/(?P<id>\d+)', 'GET', 'mck_api_board' );
	$reg( '/projects/(?P<id>\d+)', 'PUT,PATCH', 'mck_api_project_update' );
	$reg( '/projects/(?P<id>\d+)', 'DELETE', 'mck_api_project_delete' );
	$reg( '/projects/(?P<id>\d+)/activity', 'GET', 'mck_api_project_activity' );
	$reg( '/projects/(?P<id>\d+)/export', 'GET', 'mck_api_export' );
	$reg( '/projects/(?P<id>\d+)/members', 'POST', 'mck_api_member_set' );
	$reg( '/projects/(?P<id>\d+)/members/(?P<uid>\d+)', 'DELETE', 'mck_api_member_delete' );
	foreach ( array( 'columns', 'swimlanes', 'categories' ) as $k ) {
		$reg( '/projects/(?P<id>\d+)/' . $k, 'POST', function ( $r ) use ( $k ) { return mck_api_struct_create( $r, $k ); } );
		$reg( '/projects/(?P<id>\d+)/' . $k . '/order', 'POST', function ( $r ) use ( $k ) { return mck_api_struct_order( $r, $k ); } );
		$reg( '/' . $k . '/(?P<id>\d+)', 'PUT,PATCH', function ( $r ) use ( $k ) { return mck_api_struct_update( $r, $k ); } );
		$reg( '/' . $k . '/(?P<id>\d+)', 'DELETE', function ( $r ) use ( $k ) { return mck_api_struct_delete( $r, $k ); } );
	}
	$reg( '/tasks', 'POST', 'mck_api_task_create' );
	$reg( '/tasks/(?P<id>\d+)', 'GET', 'mck_api_task_get' );
	$reg( '/tasks/(?P<id>\d+)', 'PUT,PATCH', 'mck_api_task_update' );
	$reg( '/tasks/(?P<id>\d+)', 'DELETE', 'mck_api_task_delete' );
	$reg( '/tasks/(?P<id>\d+)/move', 'POST', 'mck_api_task_move' );
	$reg( '/tasks/(?P<id>\d+)/close', 'POST', function ( $r ) { return mck_api_task_state( $r, 0 ); } );
	$reg( '/tasks/(?P<id>\d+)/open', 'POST', function ( $r ) { return mck_api_task_state( $r, 1 ); } );
	$reg( '/tasks/(?P<id>\d+)/duplicate', 'POST', 'mck_api_task_duplicate' );
	$reg( '/tasks/(?P<id>\d+)/transfer', 'POST', 'mck_api_task_transfer' );
	$reg( '/tasks/(?P<id>\d+)/subtasks', 'POST', 'mck_api_subtask_create' );
	$reg( '/subtasks/(?P<id>\d+)', 'PUT,PATCH', 'mck_api_subtask_update' );
	$reg( '/subtasks/(?P<id>\d+)', 'DELETE', 'mck_api_subtask_delete' );
	$reg( '/tasks/(?P<id>\d+)/comments', 'POST', 'mck_api_comment_create' );
	$reg( '/comments/(?P<id>\d+)', 'PUT,PATCH', 'mck_api_comment_update' );
	$reg( '/comments/(?P<id>\d+)', 'DELETE', 'mck_api_comment_delete' );
	$reg( '/tasks/(?P<id>\d+)/files', 'POST', 'mck_api_file_upload' );
	$reg( '/files/(?P<id>\d+)', 'GET', 'mck_api_file_get' );
	$reg( '/files/(?P<id>\d+)', 'DELETE', 'mck_api_file_delete' );
	$reg( '/tasks/(?P<id>\d+)/links', 'POST', 'mck_api_link_create' );
	$reg( '/links/(?P<id>\d+)', 'DELETE', 'mck_api_link_delete' );
} );

/* ------------------------------------------------------------------ */
/* Utilisateur, tableau de bord                                        */
/* ------------------------------------------------------------------ */
function mck_api_me() {
	global $wpdb;
	$uid      = get_current_user_id();
	$projects = mck_projects_for_user( $uid, true );
	$visible  = array();
	foreach ( $projects as $p ) { $visible[ (int) $p->id ] = $p; }
	$tasks = array();
	if ( $visible ) {
		$in   = implode( ',', array_map( 'intval', array_keys( $visible ) ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'tasks' ) . " WHERE owner_id = %d AND is_active = 1 AND project_id IN ($in) ORDER BY (date_due IS NULL), date_due ASC, priority DESC LIMIT 100", $uid ) ); // phpcs:ignore
		foreach ( $rows as $t ) { $tasks[] = mck_format_task( $t ); }
	}
	$subs = array();
	if ( $visible ) {
		$in   = implode( ',', array_map( 'intval', array_keys( $visible ) ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT s.*, t.title task_title, t.project_id FROM ' . mck_t( 'subtasks' ) . ' s JOIN ' . mck_t( 'tasks' ) . " t ON t.id = s.task_id WHERE s.user_id = %d AND s.status < 2 AND t.is_active = 1 AND t.project_id IN ($in) ORDER BY s.status DESC, s.id ASC LIMIT 100", $uid ) ); // phpcs:ignore
		foreach ( $rows as $s ) {
			$subs[] = array( 'id' => (int) $s->id, 'title' => $s->title, 'status' => (int) $s->status, 'task_id' => (int) $s->task_id, 'task_title' => $s->task_title, 'project_id' => (int) $s->project_id );
		}
	}
	$u = mck_user_info( $uid );
	return array(
		'user'       => $u,
		'is_admin'   => mck_is_admin(),
		'can_create' => mck_can_create(),
		'projects'   => array_map( 'mck_format_project', $projects ),
		'tasks'      => $tasks,
		'subtasks'   => $subs,
		'colors'     => mck_colors(),
		'mail'       => ! get_user_meta( $uid, 'mck_no_mail', true ),
	);
}

function mck_api_users( $r ) {
	$s = mck_s( $r, 'search' );
	if ( mb_strlen( $s ) < 2 ) { return array(); }
	$users = get_users( array( 'search' => '*' . $s . '*', 'search_columns' => array( 'user_login', 'display_name', 'user_email' ), 'number' => 15, 'orderby' => 'display_name', 'fields' => array( 'ID' ) ) );
	return array_values( array_filter( array_map( function ( $u ) { return mck_user_info( $u->ID ); }, $users ) ) );
}

/* ------------------------------------------------------------------ */
/* Projets                                                             */
/* ------------------------------------------------------------------ */
function mck_api_projects( $r ) {
	return array_map( 'mck_format_project', mck_projects_for_user( 0, (bool) $r->get_param( 'all' ) ) );
}

function mck_api_project_create( $r ) {
	global $wpdb;
	if ( ! mck_can_create() ) { return mck_err( 'Vous ne pouvez pas créer de projet.', 403 ); }
	$name = mb_substr( mck_s( $r, 'name' ), 0, 190 );
	if ( mb_strlen( $name ) < 2 ) { return mck_err( 'Donnez un nom au projet (2 caractères au moins).' ); }
	$now = mck_now();
	$wpdb->insert( mck_t( 'projects' ), array( // phpcs:ignore
		'name'        => $name,
		'identifier'  => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', mck_s( $r, 'identifier' ) ) ),
		'description' => (string) mck_txt( $r, 'description' ),
		'color'       => mck_color( mck_s( $r, 'color' ), 'blue' ),
		'owner_id'    => get_current_user_id(),
		'is_public'   => $r->get_param( 'is_public' ) ? 1 : 0,
		'is_active'   => 1,
		'start_date'  => mck_date( mck_s( $r, 'start_date' ) ),
		'end_date'    => mck_date( mck_s( $r, 'end_date' ) ),
		'created_at'  => $now,
		'updated_at'  => $now,
	) );
	$pid  = (int) $wpdb->insert_id;
	$from = (int) $r->get_param( 'copy_from' );
	$src  = $from ? mck_project( $from ) : null;
	if ( $src && mck_can_view( $src ) ) {
		foreach ( array( 'columns', 'swimlanes', 'categories' ) as $k ) {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( $k ) . ' WHERE project_id = %d', $from ), ARRAY_A ) as $row ) { // phpcs:ignore
				unset( $row['id'] );
				$row['project_id'] = $pid;
				$wpdb->insert( mck_t( $k ), $row ); // phpcs:ignore
			}
		}
	} else {
		mck_seed_categories( $pid );
		foreach ( array( array( 'Backlog', 0, 0 ), array( 'Prêt', 0, 0 ), array( 'En cours', 3, 0 ), array( 'Terminé', 0, 1 ) ) as $i => $c ) {
			$wpdb->insert( mck_t( 'columns' ), array( 'project_id' => $pid, 'title' => $c[0], 'position' => $i + 1, 'task_limit' => $c[1], 'is_done' => $c[2] ) ); // phpcs:ignore
		}
	}
	if ( ! mck_first_id( 'swimlanes', $pid ) ) {
		$wpdb->insert( mck_t( 'swimlanes' ), array( 'project_id' => $pid, 'name' => 'Couloir par défaut', 'position' => 1, 'is_active' => 1 ) ); // phpcs:ignore
	}
	mck_log( $pid, 0, 'project.create', array( 'name' => $name ) );
	return mck_format_project( mck_project( $pid ) );
}

/** Tableau complet d'un projet */
function mck_api_board( $r ) {
	global $wpdb;
	$p = mck_need_project( $r['id'] );
	if ( is_wp_error( $p ) ) { return $p; }
	$cols = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'columns' ) . ' WHERE project_id = %d ORDER BY position ASC, id ASC', $p->id ) ) as $c ) { // phpcs:ignore
		$cols[] = array( 'id' => (int) $c->id, 'title' => $c->title, 'description' => (string) $c->description, 'task_limit' => (int) $c->task_limit, 'is_done' => (int) $c->is_done, 'position' => (int) $c->position );
	}
	$lanes = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'swimlanes' ) . ' WHERE project_id = %d ORDER BY position ASC, id ASC', $p->id ) ) as $s ) { // phpcs:ignore
		$lanes[] = array( 'id' => (int) $s->id, 'name' => $s->name, 'description' => (string) $s->description, 'is_active' => (int) $s->is_active, 'position' => (int) $s->position );
	}
	$cats = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'categories' ) . ' WHERE project_id = %d ORDER BY name ASC', $p->id ) ) as $c ) { // phpcs:ignore
		$cats[] = array( 'id' => (int) $c->id, 'name' => $c->name, 'color' => $c->color );
	}
	return array(
		'project'    => mck_format_project( $p ),
		'columns'    => $cols,
		'swimlanes'  => $lanes,
		'categories' => $cats,
		'members'    => mck_members( $p ),
		'tasks'      => mck_project_tasks( $p->id, (bool) $r->get_param( 'closed' ) ),
	);
}

function mck_api_project_update( $r ) {
	global $wpdb;
	$p = mck_need_project( $r['id'], 'manage' );
	if ( is_wp_error( $p ) ) { return $p; }
	$d = array( 'updated_at' => mck_now() );
	if ( null !== $r->get_param( 'name' ) ) {
		$n = mb_substr( mck_s( $r, 'name' ), 0, 190 );
		if ( mb_strlen( $n ) < 2 ) { return mck_err( 'Nom trop court.' ); }
		$d['name'] = $n;
	}
	if ( null !== $r->get_param( 'identifier' ) ) { $d['identifier'] = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', mck_s( $r, 'identifier' ) ) ); }
	if ( null !== $r->get_param( 'description' ) ) { $d['description'] = mck_txt( $r, 'description' ); }
	if ( null !== $r->get_param( 'color' ) ) { $d['color'] = mck_color( mck_s( $r, 'color' ), 'blue' ); }
	if ( null !== $r->get_param( 'is_public' ) ) { $d['is_public'] = $r->get_param( 'is_public' ) ? 1 : 0; }
	if ( null !== $r->get_param( 'is_active' ) ) { $d['is_active'] = $r->get_param( 'is_active' ) ? 1 : 0; }
	if ( null !== $r->get_param( 'start_date' ) ) { $d['start_date'] = mck_date( mck_s( $r, 'start_date' ) ); }
	if ( null !== $r->get_param( 'end_date' ) ) { $d['end_date'] = mck_date( mck_s( $r, 'end_date' ) ); }
	if ( null !== $r->get_param( 'owner_id' ) && ( mck_is_admin() || (int) $p->owner_id === get_current_user_id() ) ) {
		$o = (int) $r->get_param( 'owner_id' );
		if ( $o && get_userdata( $o ) ) { $d['owner_id'] = $o; }
	}
	$wpdb->update( mck_t( 'projects' ), $d, array( 'id' => $p->id ) ); // phpcs:ignore
	mck_log( $p->id, 0, 'project.update', array( 'fields' => array_keys( $d ) ) );
	return mck_format_project( mck_project( $p->id ) );
}

function mck_api_project_delete( $r ) {
	global $wpdb;
	$p = mck_need_project( $r['id'], 'manage' );
	if ( is_wp_error( $p ) ) { return $p; }
	$tids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . mck_t( 'tasks' ) . ' WHERE project_id = %d', $p->id ) ) ); // phpcs:ignore
	foreach ( $tids as $tid ) { mck_delete_task_data( $tid ); }
	foreach ( array( 'tasks', 'columns', 'swimlanes', 'categories', 'members', 'activity', 'teams' ) as $k ) {
		$wpdb->delete( mck_t( $k ), array( 'project_id' => $p->id ) ); // phpcs:ignore
	}
	$wpdb->delete( mck_t( 'projects' ), array( 'id' => $p->id ) ); // phpcs:ignore
	return array( 'deleted' => true );
}

function mck_api_project_activity( $r ) {
	$p = mck_need_project( $r['id'] );
	if ( is_wp_error( $p ) ) { return $p; }
	return mck_activity( $p->id, 0, min( 200, max( 10, (int) $r->get_param( 'limit' ) ? (int) $r->get_param( 'limit' ) : 100 ) ) );
}

function mck_api_export( $r ) {
	global $wpdb;
	$p = mck_need_project( $r['id'] );
	if ( is_wp_error( $p ) ) { return $p; }
	$cols  = wp_list_pluck( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, title FROM ' . mck_t( 'columns' ) . ' WHERE project_id = %d', $p->id ) ), 'title', 'id' ); // phpcs:ignore
	$lanes = wp_list_pluck( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM ' . mck_t( 'swimlanes' ) . ' WHERE project_id = %d', $p->id ) ), 'name', 'id' ); // phpcs:ignore
	$cats  = wp_list_pluck( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM ' . mck_t( 'categories' ) . ' WHERE project_id = %d', $p->id ) ), 'name', 'id' ); // phpcs:ignore
	$rows  = array( array( 'N°', 'Titre', 'Colonne', 'Couloir', 'Catégorie', 'Assigné à', 'Créée par', 'Priorité', 'Complexité', 'Étiquettes', 'Échéance', 'Temps estimé (h)', 'Temps passé (h)', 'Statut', 'Créée le', 'Terminée le', 'Description' ) );
	foreach ( mck_project_tasks( $p->id, true ) as $t ) {
		$rows[] = array(
			$t['id'], $t['title'], isset( $cols[ $t['column_id'] ] ) ? $cols[ $t['column_id'] ] : '', isset( $lanes[ $t['swimlane_id'] ] ) ? $lanes[ $t['swimlane_id'] ] : '',
			isset( $cats[ $t['category_id'] ] ) ? $cats[ $t['category_id'] ] : '', $t['owner'] ? $t['owner']['name'] : '', $t['creator'] ? $t['creator']['name'] : '',
			$t['priority'], $t['score'], implode( ', ', $t['tags'] ), $t['date_due'], $t['time_estimated'], $t['time_spent'], $t['is_active'] ? 'Ouverte' : 'Fermée',
			$t['created_at'], (string) $t['date_completed'], $t['description'],
		);
	}
	$csv = "\xEF\xBB\xBF";
	foreach ( $rows as $row ) {
		$csv .= implode( ';', array_map( function ( $v ) {
			$v = (string) $v;
			if ( preg_match( '/^[=+\-@]/', $v ) ) { $v = "'" . $v; } /* injection de formules */
			return '"' . str_replace( '"', '""', $v ) . '"';
		}, $row ) ) . "\r\n";
	}
	return array( 'filename' => sanitize_file_name( 'kanban-' . $p->name . '-' . gmdate( 'Y-m-d' ) . '.csv' ), 'csv' => $csv );
}

/* Membres */
function mck_api_member_set( $r ) {
	global $wpdb;
	$p = mck_need_project( $r['id'], 'manage' );
	if ( is_wp_error( $p ) ) { return $p; }
	$uid  = (int) $r->get_param( 'user_id' );
	$role = mck_s( $r, 'role', 'member' );
	if ( ! in_array( $role, array( 'manager', 'member', 'viewer' ), true ) ) { $role = 'member'; }
	if ( ! $uid || ! get_userdata( $uid ) ) { return mck_err( 'Utilisateur introuvable.' ); }
	if ( (int) $p->owner_id === $uid ) { return mck_err( 'Le propriétaire est toujours responsable du projet.' ); }
	$wpdb->replace( mck_t( 'members' ), array( 'project_id' => $p->id, 'user_id' => $uid, 'role' => $role ) ); // phpcs:ignore
	mck_log( $p->id, 0, 'member.set', array( 'user' => mck_user_info( $uid )['name'], 'role' => $role ) );
	mck_notify( $uid, 'Vous avez été ajouté au projet « ' . $p->name . ' »', 'Vous participez désormais au projet « ' . $p->name . ' » sur le Kanban.' . "\n\n" . mck_page_url() . '#/projet/' . $p->id );
	return mck_members( $p );
}

function mck_api_member_delete( $r ) {
	global $wpdb;
	$p = mck_need_project( $r['id'], 'manage' );
	if ( is_wp_error( $p ) ) { return $p; }
	$wpdb->delete( mck_t( 'members' ), array( 'project_id' => $p->id, 'user_id' => (int) $r['uid'] ) ); // phpcs:ignore
	return mck_members( $p );
}

/* ------------------------------------------------------------------ */
/* Colonnes, couloirs, catégories                                      */
/* ------------------------------------------------------------------ */
function mck_struct_fields( $r, $k, $create ) {
	$d = array();
	if ( 'categories' === $k ) {
		if ( $create || null !== $r->get_param( 'name' ) ) { $d['name'] = mb_substr( mck_s( $r, 'name' ), 0, 190 ); }
		if ( null !== $r->get_param( 'color' ) ) { $d['color'] = '' === mck_s( $r, 'color' ) ? '' : mck_color( mck_s( $r, 'color' ) ); }
		return $d;
	}
	$label = 'columns' === $k ? 'title' : 'name';
	if ( $create || null !== $r->get_param( $label ) ) { $d[ $label ] = mb_substr( mck_s( $r, $label ), 0, 190 ); }
	if ( null !== $r->get_param( 'description' ) ) { $d['description'] = mck_txt( $r, 'description' ); }
	if ( 'columns' === $k ) {
		if ( null !== $r->get_param( 'task_limit' ) ) { $d['task_limit'] = max( 0, (int) $r->get_param( 'task_limit' ) ); }
		if ( null !== $r->get_param( 'is_done' ) ) { $d['is_done'] = $r->get_param( 'is_done' ) ? 1 : 0; }
	} elseif ( null !== $r->get_param( 'is_active' ) ) {
		$d['is_active'] = $r->get_param( 'is_active' ) ? 1 : 0;
	}
	return $d;
}

function mck_api_struct_create( $r, $k ) {
	global $wpdb;
	$p = mck_need_project( $r['id'], 'categories' === $k ? 'edit' : 'manage' );
	if ( is_wp_error( $p ) ) { return $p; }
	$d = mck_struct_fields( $r, $k, true );
	if ( 'categories' === $k && '' !== trim( (string) $d['name'] ) ) {
		$ex = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'categories' ) . ' WHERE project_id = %d AND name = %s', $p->id, $d['name'] ) ); // phpcs:ignore
		if ( $ex ) { return array( 'id' => (int) $ex->id, 'name' => $ex->name, 'color' => $ex->color, 'existing' => 1 ); }
		if ( empty( $d['color'] ) ) { $d['color'] = 'blue'; }
	}
	$label = 'columns' === $k ? 'title' : 'name';
	if ( '' === trim( (string) $d[ $label ] ) ) { return mck_err( 'Le nom est obligatoire.' ); }
	$d['project_id'] = $p->id;
	if ( 'categories' !== $k ) {
		$d['position'] = 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(position) FROM ' . mck_t( $k ) . ' WHERE project_id = %d', $p->id ) ); // phpcs:ignore
	}
	$wpdb->insert( mck_t( $k ), $d ); // phpcs:ignore
	mck_log( $p->id, 0, $k . '.create', array( 'name' => $d[ $label ] ) );
	if ( 'categories' === $k ) { return array( 'id' => (int) $wpdb->insert_id, 'name' => $d['name'], 'color' => $d['color'] ); }
	return array( 'id' => (int) $wpdb->insert_id );
}

function mck_api_struct_get_project( $k, $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mck_t( $k ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
	if ( ! $row ) { return mck_err( 'Élément introuvable.', 404 ); }
	$p = mck_need_project( $row->project_id, 'manage' );
	return is_wp_error( $p ) ? $p : array( $row, $p );
}

function mck_api_struct_update( $r, $k ) {
	global $wpdb;
	$x = mck_api_struct_get_project( $k, (int) $r['id'] );
	if ( is_wp_error( $x ) ) { return $x; }
	$d = mck_struct_fields( $r, $k, false );
	$label = 'columns' === $k ? 'title' : 'name';
	if ( isset( $d[ $label ] ) && '' === trim( $d[ $label ] ) ) { return mck_err( 'Le nom est obligatoire.' ); }
	if ( $d ) { $wpdb->update( mck_t( $k ), $d, array( 'id' => $x[0]->id ) ); } // phpcs:ignore
	mck_log( $x[1]->id, 0, $k . '.update', array( 'name' => isset( $d[ $label ] ) ? $d[ $label ] : $x[0]->$label ) );
	return array( 'ok' => true );
}

function mck_api_struct_delete( $r, $k ) {
	global $wpdb;
	$x = mck_api_struct_get_project( $k, (int) $r['id'] );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $row, $p ) = $x;
	if ( 'categories' === $k ) {
		$wpdb->update( mck_t( 'tasks' ), array( 'category_id' => 0 ), array( 'category_id' => $row->id ) ); // phpcs:ignore
	} else {
		$field = 'columns' === $k ? 'column_id' : 'swimlane_id';
		$n     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( 'tasks' ) . " WHERE $field = %d", $row->id ) ); // phpcs:ignore
		if ( $n ) { return mck_err( 'Impossible de supprimer : ' . $n . ' tâche(s) y sont encore rangées (ouvertes ou fermées). Déplacez-les d\'abord.' ); }
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mck_t( $k ) . ' WHERE project_id = %d', $p->id ) ); // phpcs:ignore
		if ( $total <= 1 ) { return mck_err( 'Un projet garde au moins ' . ( 'columns' === $k ? 'une colonne.' : 'un couloir.' ) ); }
	}
	$wpdb->delete( mck_t( $k ), array( 'id' => $row->id ) ); // phpcs:ignore
	mck_log( $p->id, 0, $k . '.delete', array( 'name' => 'columns' === $k ? $row->title : $row->name ) );
	return array( 'deleted' => true );
}

function mck_api_struct_order( $r, $k ) {
	global $wpdb;
	$p = mck_need_project( $r['id'], 'manage' );
	if ( is_wp_error( $p ) ) { return $p; }
	$i = 0;
	foreach ( (array) $r->get_param( 'ids' ) as $id ) {
		if ( mck_belongs( $k, (int) $id, $p->id ) ) {
			$wpdb->update( mck_t( $k ), array( 'position' => ++$i ), array( 'id' => (int) $id ) ); // phpcs:ignore
		}
	}
	return array( 'ok' => true );
}

/* ------------------------------------------------------------------ */
/* Tâches                                                              */
/* ------------------------------------------------------------------ */
/** Champs modifiables d'une tâche ($p : projet) */
function mck_task_fields( $r, $p, $create ) {
	$d = array();
	if ( $create || null !== $r->get_param( 'title' ) ) { $d['title'] = mb_substr( mck_s( $r, 'title' ), 0, 255 ); }
	if ( null !== $r->get_param( 'description' ) ) { $d['description'] = mck_txt( $r, 'description' ); }
	if ( null !== $r->get_param( 'color' ) ) { $d['color'] = mck_color( mck_s( $r, 'color' ) ); }
	if ( null !== $r->get_param( 'owner_id' ) ) {
		$o = (int) $r->get_param( 'owner_id' );
		$d['owner_id'] = mck_assignable( $p, $o ) ? $o : 0;
	}
	if ( null !== $r->get_param( 'category_id' ) ) {
		$c = (int) $r->get_param( 'category_id' );
		$d['category_id'] = mck_belongs( 'categories', $c, $p->id ) ? $c : 0;
	}
	if ( null !== $r->get_param( 'priority' ) ) { $d['priority'] = min( 3, max( 0, (int) $r->get_param( 'priority' ) ) ); }
	if ( null !== $r->get_param( 'score' ) ) { $d['score'] = min( 999, max( 0, (int) $r->get_param( 'score' ) ) ); }
	if ( null !== $r->get_param( 'tags' ) ) { $d['tags'] = mck_tags( $r->get_param( 'tags' ) ); }
	if ( null !== $r->get_param( 'reference' ) ) { $d['reference'] = mb_substr( mck_s( $r, 'reference' ), 0, 50 ); }
	if ( null !== $r->get_param( 'date_due' ) ) { $d['date_due'] = mck_date( mck_s( $r, 'date_due' ) ); }
	if ( null !== $r->get_param( 'date_started' ) ) { $d['date_started'] = mck_date( mck_s( $r, 'date_started' ) ); }
	if ( null !== $r->get_param( 'time_estimated' ) ) { $d['time_estimated'] = max( 0, round( (float) str_replace( ',', '.', (string) $r->get_param( 'time_estimated' ) ), 2 ) ); }
	if ( null !== $r->get_param( 'time_spent' ) ) { $d['time_spent'] = max( 0, round( (float) str_replace( ',', '.', (string) $r->get_param( 'time_spent' ) ), 2 ) ); }
	return $d;
}

function mck_api_task_create( $r ) {
	global $wpdb;
	$p = mck_need_project( (int) $r->get_param( 'project_id' ), 'edit' );
	if ( is_wp_error( $p ) ) { return $p; }
	$d = mck_task_fields( $r, $p, true );
	if ( '' === trim( $d['title'] ) ) { return mck_err( 'Le titre est obligatoire.' ); }
	$cid = (int) $r->get_param( 'column_id' );
	$sid = (int) $r->get_param( 'swimlane_id' );
	if ( ! mck_belongs( 'columns', $cid, $p->id ) ) { $cid = mck_first_id( 'columns', $p->id ); }
	if ( ! mck_belongs( 'swimlanes', $sid, $p->id ) ) { $sid = mck_first_id( 'swimlanes', $p->id ); }
	$now = mck_now();
	$d  += array(
		'project_id'  => $p->id,
		'column_id'   => $cid,
		'swimlane_id' => $sid,
		'creator_id'  => get_current_user_id(),
		'color'       => 'yellow',
		'is_active'   => 1,
		'position'    => 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(position) FROM ' . mck_t( 'tasks' ) . ' WHERE column_id = %d AND swimlane_id = %d', $cid, $sid ) ), // phpcs:ignore
		'created_at'  => $now,
		'updated_at'  => $now,
		'date_moved'  => $now,
	);
	$wpdb->insert( mck_t( 'tasks' ), $d ); // phpcs:ignore
	$tid = (int) $wpdb->insert_id;
	mck_log( $p->id, $tid, 'task.create', array( 'title' => $d['title'] ) );
	if ( ! empty( $d['owner_id'] ) ) {
		mck_notify( $d['owner_id'], 'Nouvelle tâche assignée : ' . $d['title'], 'Une tâche du projet « ' . $p->name . ' » vous est assignée : ' . $d['title'], (object) array( 'id' => $tid ) );
	}
	return mck_format_task( mck_task_row( $tid ) );
}

function mck_api_task_get( $r ) {
	global $wpdb;
	$x = mck_need_task( $r['id'] );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $t, $p ) = $x;
	$subs = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'subtasks' ) . ' WHERE task_id = %d ORDER BY position ASC, id ASC', $t->id ) ) as $s ) { // phpcs:ignore
		$subs[] = array( 'id' => (int) $s->id, 'title' => $s->title, 'status' => (int) $s->status, 'user' => mck_user_info( $s->user_id ), 'user_id' => (int) $s->user_id, 'time_estimated' => (float) $s->time_estimated, 'time_spent' => (float) $s->time_spent );
	}
	$coms = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'comments' ) . ' WHERE task_id = %d ORDER BY id ASC', $t->id ) ) as $c ) { // phpcs:ignore
		$coms[] = array( 'id' => (int) $c->id, 'user' => mck_user_info( $c->user_id ), 'comment' => $c->comment, 'created_at' => $c->created_at, 'updated_at' => $c->updated_at, 'mine' => (int) $c->user_id === get_current_user_id() );
	}
	$files = array();
	$nonce = wp_create_nonce( 'wp_rest' );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'files' ) . ' WHERE task_id = %d ORDER BY id ASC', $t->id ) ) as $f ) { // phpcs:ignore
		$files[] = array( 'id' => (int) $f->id, 'name' => $f->name, 'mime' => $f->mime, 'size' => (int) $f->size, 'user' => mck_user_info( $f->user_id ), 'created_at' => $f->created_at, 'is_image' => 0 === strpos( $f->mime, 'image/' ), 'url' => add_query_arg( '_wpnonce', $nonce, rest_url( 'mck/v1/files/' . $f->id ) ) );
	}
	$links = array();
	$lab   = mck_link_labels();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'links' ) . ' WHERE task_id = %d OR opposite_id = %d ORDER BY id ASC', $t->id, $t->id ) ) as $l ) { // phpcs:ignore
		$mine  = (int) $l->task_id === (int) $t->id;
		$other = mck_task_row( $mine ? $l->opposite_id : $l->task_id );
		if ( ! $other ) { continue; }
		$key     = $mine ? $l->label : ( isset( $lab[ $l->label ] ) ? $lab[ $l->label ][1] : 'relates' );
		$links[] = array( 'id' => (int) $l->id, 'label' => isset( $lab[ $key ] ) ? $lab[ $key ][0] : $key, 'task' => array( 'id' => (int) $other->id, 'title' => $other->title, 'is_active' => (int) $other->is_active, 'project_id' => (int) $other->project_id, 'visible' => mck_can_view( (int) $other->project_id ) ) );
	}
	return array(
		'task'     => mck_format_task( $t ),
		'subtasks' => $subs,
		'comments' => $coms,
		'files'    => $files,
		'links'    => $links,
		'activity' => mck_activity( $p->id, $t->id, 40 ),
		'role'     => mck_role( $p ),
	);
}

function mck_api_task_update( $r ) {
	global $wpdb;
	$x = mck_need_task( $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $t, $p ) = $x;
	$d = mck_task_fields( $r, $p, false );
	if ( isset( $d['title'] ) && '' === trim( $d['title'] ) ) { return mck_err( 'Le titre est obligatoire.' ); }
	$d['updated_at'] = mck_now();
	$wpdb->update( mck_t( 'tasks' ), $d, array( 'id' => $t->id ) ); // phpcs:ignore
	$changed = array();
	foreach ( $d as $k => $v ) { if ( 'updated_at' !== $k && (string) $t->$k !== (string) $v ) { $changed[] = $k; } }
	if ( $changed ) { mck_log( $p->id, $t->id, 'task.update', array( 'title' => isset( $d['title'] ) ? $d['title'] : $t->title, 'fields' => $changed ) ); }
	if ( isset( $d['owner_id'] ) && (int) $d['owner_id'] !== (int) $t->owner_id && $d['owner_id'] ) {
		mck_log( $p->id, $t->id, 'task.assign', array( 'title' => $t->title, 'user' => mck_user_info( $d['owner_id'] )['name'] ) );
		mck_notify( $d['owner_id'], 'Tâche assignée : ' . $t->title, 'La tâche « ' . $t->title . ' » du projet « ' . $p->name . ' » vous est assignée.', $t );
	}
	return mck_format_task( mck_task_row( $t->id ) );
}

/** Supprime sous-tâches, commentaires, fichiers et liens d'une tâche */
function mck_delete_task_data( $tid ) {
	global $wpdb;
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'files' ) . ' WHERE task_id = %d', $tid ) ) as $f ) { // phpcs:ignore
		$path = mck_file_path( $f->path );
		if ( $path && file_exists( $path ) ) { wp_delete_file( $path ); }
	}
	foreach ( array( 'subtasks', 'comments', 'files' ) as $k ) { $wpdb->delete( mck_t( $k ), array( 'task_id' => $tid ) ); } // phpcs:ignore
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . mck_t( 'links' ) . ' WHERE task_id = %d OR opposite_id = %d', $tid, $tid ) ); // phpcs:ignore
}

function mck_api_task_delete( $r ) {
	global $wpdb;
	$x = mck_need_task( $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $t, $p ) = $x;
	if ( ! mck_can_manage( $p ) && (int) $t->creator_id !== get_current_user_id() ) {
		return mck_err( 'Seuls le créateur de la tâche et les responsables du projet peuvent la supprimer.', 403 );
	}
	mck_delete_task_data( $t->id );
	$wpdb->delete( mck_t( 'tasks' ), array( 'id' => $t->id ) ); // phpcs:ignore
	$wpdb->delete( mck_t( 'activity' ), array( 'task_id' => $t->id ) ); // phpcs:ignore
	mck_log( $p->id, 0, 'task.delete', array( 'title' => $t->title, 'id' => (int) $t->id ) );
	mck_reorder_cell( $p->id, $t->column_id, $t->swimlane_id );
	return array( 'deleted' => true );
}

function mck_api_task_move( $r ) {
	global $wpdb;
	$x = mck_need_task( $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $t, $p ) = $x;
	$cid = (int) $r->get_param( 'column_id' );
	$sid = (int) $r->get_param( 'swimlane_id' );
	if ( ! mck_belongs( 'columns', $cid, $p->id ) ) { $cid = (int) $t->column_id; }
	if ( ! mck_belongs( 'swimlanes', $sid, $p->id ) ) { $sid = (int) $t->swimlane_id; }
	$pos = null === $r->get_param( 'position' ) ? -1 : (int) $r->get_param( 'position' );
	$d   = array( 'column_id' => $cid, 'swimlane_id' => $sid, 'updated_at' => mck_now() );
	if ( $cid !== (int) $t->column_id || $sid !== (int) $t->swimlane_id ) { $d['date_moved'] = mck_now(); }
	if ( $cid !== (int) $t->column_id && ! $t->date_started ) { $d['date_started'] = mck_now(); }
	$wpdb->update( mck_t( 'tasks' ), $d, array( 'id' => $t->id ) ); // phpcs:ignore
	mck_reorder_cell( $p->id, $cid, $sid, $t->id, $pos );
	if ( $cid !== (int) $t->column_id || $sid !== (int) $t->swimlane_id ) {
		mck_reorder_cell( $p->id, $t->column_id, $t->swimlane_id );
		$from = $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ' . mck_t( 'columns' ) . ' WHERE id = %d', $t->column_id ) ); // phpcs:ignore
		$to   = $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM ' . mck_t( 'columns' ) . ' WHERE id = %d', $cid ) ); // phpcs:ignore
		mck_log( $p->id, $t->id, 'task.move', array( 'title' => $t->title, 'from' => $from, 'to' => $to ) );
	}
	return mck_format_task( mck_task_row( $t->id ) );
}

function mck_api_task_state( $r, $open ) {
	global $wpdb;
	$x = mck_need_task( $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $t, $p ) = $x;
	$d = array( 'is_active' => $open, 'updated_at' => mck_now(), 'date_completed' => $open ? null : mck_now() );
	if ( $open ) { $d['position'] = 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(position) FROM ' . mck_t( 'tasks' ) . ' WHERE column_id = %d AND swimlane_id = %d AND is_active = 1', $t->column_id, $t->swimlane_id ) ); } // phpcs:ignore
	$wpdb->update( mck_t( 'tasks' ), $d, array( 'id' => $t->id ) ); // phpcs:ignore
	mck_reorder_cell( $p->id, $t->column_id, $t->swimlane_id );
	mck_log( $p->id, $t->id, $open ? 'task.open' : 'task.close', array( 'title' => $t->title ) );
	if ( ! $open && $t->creator_id && (int) $t->creator_id !== (int) $t->owner_id ) {
		mck_notify( $t->creator_id, 'Tâche terminée : ' . $t->title, 'La tâche « ' . $t->title . ' » que vous avez créée a été fermée.', $t );
	}
	return mck_format_task( mck_task_row( $t->id ) );
}

/** Copie une tâche (et ses sous-tâches) dans un projet */
function mck_copy_task( $t, $dest ) {
	global $wpdb;
	$same = (int) $dest->id === (int) $t->project_id;
	$cid  = $same ? (int) $t->column_id : mck_first_id( 'columns', $dest->id );
	$sid  = $same ? (int) $t->swimlane_id : mck_first_id( 'swimlanes', $dest->id );
	$row  = (array) $t;
	unset( $row['id'] );
	$now = mck_now();
	$row = array_merge( $row, array(
		'project_id'     => $dest->id,
		'column_id'      => $cid,
		'swimlane_id'    => $sid,
		'title'          => $same ? mb_substr( $t->title . ' (copie)', 0, 255 ) : $t->title,
		'category_id'    => $same ? (int) $t->category_id : 0,
		'owner_id'       => mck_assignable( $dest, $t->owner_id ) ? (int) $t->owner_id : 0,
		'creator_id'     => get_current_user_id(),
		'is_active'      => 1,
		'date_completed' => null,
		'created_at'     => $now,
		'updated_at'     => $now,
		'date_moved'     => $now,
		'position'       => 1 + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(position) FROM ' . mck_t( 'tasks' ) . ' WHERE column_id = %d AND swimlane_id = %d', $cid, $sid ) ), // phpcs:ignore
	) );
	$wpdb->insert( mck_t( 'tasks' ), $row ); // phpcs:ignore
	$nid = (int) $wpdb->insert_id;
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'subtasks' ) . ' WHERE task_id = %d', $t->id ), ARRAY_A ) as $s ) { // phpcs:ignore
		unset( $s['id'] );
		$s['task_id'] = $nid;
		$s['status']  = 0;
		$s['time_spent'] = 0;
		$wpdb->insert( mck_t( 'subtasks' ), $s ); // phpcs:ignore
	}
	return $nid;
}

function mck_api_task_duplicate( $r ) {
	$x = mck_need_task( $r['id'] );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $t, $p ) = $x;
	$dest = mck_need_project( $r->get_param( 'project_id' ) ? (int) $r->get_param( 'project_id' ) : $p->id, 'edit' );
	if ( is_wp_error( $dest ) ) { return $dest; }
	$nid = mck_copy_task( $t, $dest );
	mck_log( $dest->id, $nid, 'task.duplicate', array( 'title' => $t->title, 'from' => (int) $t->id ) );
	return mck_format_task( mck_task_row( $nid ) );
}

function mck_api_task_transfer( $r ) {
	global $wpdb;
	$x = mck_need_task( $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $t, $p ) = $x;
	$dest = mck_need_project( (int) $r->get_param( 'project_id' ), 'edit' );
	if ( is_wp_error( $dest ) ) { return $dest; }
	if ( (int) $dest->id === (int) $p->id ) { return mck_err( 'La tâche est déjà dans ce projet.' ); }
	$cid = mck_belongs( 'columns', (int) $r->get_param( 'column_id' ), $dest->id ) ? (int) $r->get_param( 'column_id' ) : mck_first_id( 'columns', $dest->id );
	$sid = mck_first_id( 'swimlanes', $dest->id );
	$wpdb->update( mck_t( 'tasks' ), array( // phpcs:ignore
		'project_id'  => $dest->id,
		'column_id'   => $cid,
		'swimlane_id' => $sid,
		'category_id' => 0,
		'owner_id'    => mck_assignable( $dest, $t->owner_id ) ? (int) $t->owner_id : 0,
		'updated_at'  => mck_now(),
		'date_moved'  => mck_now(),
	), array( 'id' => $t->id ) );
	$wpdb->update( mck_t( 'activity' ), array( 'project_id' => $dest->id ), array( 'task_id' => $t->id ) ); // phpcs:ignore
	mck_reorder_cell( $dest->id, $cid, $sid, $t->id, -1 );
	mck_reorder_cell( $p->id, $t->column_id, $t->swimlane_id );
	mck_log( $dest->id, $t->id, 'task.transfer', array( 'title' => $t->title, 'from' => $p->name ) );
	mck_log( $p->id, 0, 'task.transfer_out', array( 'title' => $t->title, 'to' => $dest->name ) );
	return mck_format_task( mck_task_row( $t->id ) );
}

/* ------------------------------------------------------------------ */
/* Sous-tâches                                                         */
/* ------------------------------------------------------------------ */
function mck_api_subtask_create( $r ) {
	global $wpdb;
	$x = mck_need_task( $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $t, $p ) = $x;
	$titles = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) mck_txt( $r, 'title' ) ) ) ); /* une par ligne */
	if ( ! $titles ) { return mck_err( 'Le titre est obligatoire.' ); }
	$uid = (int) $r->get_param( 'user_id' );
	$pos = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(position) FROM ' . mck_t( 'subtasks' ) . ' WHERE task_id = %d', $t->id ) ); // phpcs:ignore
	foreach ( $titles as $title ) {
		$wpdb->insert( mck_t( 'subtasks' ), array( // phpcs:ignore
			'task_id'        => $t->id,
			'title'          => mb_substr( $title, 0, 255 ),
			'user_id'        => mck_assignable( $p, $uid ) ? $uid : 0,
			'position'       => ++$pos,
			'time_estimated' => max( 0, (float) str_replace( ',', '.', (string) $r->get_param( 'time_estimated' ) ) ),
		) );
	}
	mck_log( $p->id, $t->id, 'subtask.create', array( 'title' => $t->title, 'sub' => implode( ', ', $titles ) ) );
	$wpdb->update( mck_t( 'tasks' ), array( 'updated_at' => mck_now() ), array( 'id' => $t->id ) ); // phpcs:ignore
	if ( $uid ) { mck_notify( $uid, 'Sous-tâche assignée : ' . reset( $titles ), 'Une sous-tâche de « ' . $t->title . ' » vous est assignée.', $t ); }
	return array( 'ok' => true );
}

function mck_subtask_ctx( $sid, $level ) {
	global $wpdb;
	$s = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'subtasks' ) . ' WHERE id = %d', $sid ) ); // phpcs:ignore
	if ( ! $s ) { return mck_err( 'Sous-tâche introuvable.', 404 ); }
	$x = mck_need_task( $s->task_id, $level );
	return is_wp_error( $x ) ? $x : array( $s, $x[0], $x[1] );
}

function mck_api_subtask_update( $r ) {
	global $wpdb;
	$x = mck_subtask_ctx( (int) $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $s, $t, $p ) = $x;
	$d = array();
	if ( null !== $r->get_param( 'title' ) ) { $d['title'] = mb_substr( mck_s( $r, 'title' ), 0, 255 ); if ( '' === $d['title'] ) { return mck_err( 'Le titre est obligatoire.' ); } }
	if ( null !== $r->get_param( 'status' ) ) { $d['status'] = min( 2, max( 0, (int) $r->get_param( 'status' ) ) ); }
	if ( null !== $r->get_param( 'user_id' ) ) { $u = (int) $r->get_param( 'user_id' ); $d['user_id'] = mck_assignable( $p, $u ) ? $u : 0; }
	if ( null !== $r->get_param( 'time_estimated' ) ) { $d['time_estimated'] = max( 0, (float) str_replace( ',', '.', (string) $r->get_param( 'time_estimated' ) ) ); }
	if ( null !== $r->get_param( 'time_spent' ) ) { $d['time_spent'] = max( 0, (float) str_replace( ',', '.', (string) $r->get_param( 'time_spent' ) ) ); }
	if ( null !== $r->get_param( 'position' ) ) {
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . mck_t( 'subtasks' ) . ' WHERE task_id = %d AND id <> %d ORDER BY position ASC, id ASC', $t->id, $s->id ) ) ); // phpcs:ignore
		array_splice( $ids, min( count( $ids ), max( 0, (int) $r->get_param( 'position' ) ) ), 0, array( (int) $s->id ) );
		foreach ( $ids as $i => $id ) { $wpdb->update( mck_t( 'subtasks' ), array( 'position' => $i + 1 ), array( 'id' => $id ) ); } // phpcs:ignore
	}
	if ( $d ) { $wpdb->update( mck_t( 'subtasks' ), $d, array( 'id' => $s->id ) ); } // phpcs:ignore
	if ( isset( $d['status'] ) && (int) $d['status'] !== (int) $s->status ) {
		mck_log( $p->id, $t->id, 'subtask.status', array( 'title' => $t->title, 'sub' => $s->title, 'status' => $d['status'] ) );
	}
	$wpdb->update( mck_t( 'tasks' ), array( 'updated_at' => mck_now() ), array( 'id' => $t->id ) ); // phpcs:ignore
	return array( 'ok' => true );
}

function mck_api_subtask_delete( $r ) {
	global $wpdb;
	$x = mck_subtask_ctx( (int) $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	$wpdb->delete( mck_t( 'subtasks' ), array( 'id' => $x[0]->id ) ); // phpcs:ignore
	return array( 'deleted' => true );
}

/* ------------------------------------------------------------------ */
/* Commentaires                                                        */
/* ------------------------------------------------------------------ */
function mck_api_comment_create( $r ) {
	global $wpdb;
	$x = mck_need_task( $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $t, $p ) = $x;
	$c = trim( (string) mck_txt( $r, 'comment' ) );
	if ( '' === $c ) { return mck_err( 'Le commentaire est vide.' ); }
	$now = mck_now();
	$wpdb->insert( mck_t( 'comments' ), array( 'task_id' => $t->id, 'user_id' => get_current_user_id(), 'comment' => $c, 'created_at' => $now, 'updated_at' => $now ) ); // phpcs:ignore
	$wpdb->update( mck_t( 'tasks' ), array( 'updated_at' => $now ), array( 'id' => $t->id ) ); // phpcs:ignore
	mck_log( $p->id, $t->id, 'comment.create', array( 'title' => $t->title, 'excerpt' => mb_substr( $c, 0, 140 ) ) );
	$me = wp_get_current_user()->display_name;
	foreach ( array_unique( array( (int) $t->owner_id, (int) $t->creator_id ) ) as $uid ) {
		mck_notify( $uid, 'Nouveau commentaire : ' . $t->title, $me . ' a commenté la tâche « ' . $t->title . " » :\n\n" . $c, $t );
	}
	return array( 'ok' => true );
}

function mck_comment_ctx( $cid ) {
	global $wpdb;
	$c = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'comments' ) . ' WHERE id = %d', $cid ) ); // phpcs:ignore
	if ( ! $c ) { return mck_err( 'Commentaire introuvable.', 404 ); }
	$x = mck_need_task( $c->task_id, 'view' );
	if ( is_wp_error( $x ) ) { return $x; }
	if ( (int) $c->user_id !== get_current_user_id() && ! mck_can_manage( $x[1] ) ) { return mck_err( 'Vous ne pouvez modifier que vos propres commentaires.', 403 ); }
	return array( $c, $x[0], $x[1] );
}

function mck_api_comment_update( $r ) {
	global $wpdb;
	$x = mck_comment_ctx( (int) $r['id'] );
	if ( is_wp_error( $x ) ) { return $x; }
	$c = trim( (string) mck_txt( $r, 'comment' ) );
	if ( '' === $c ) { return mck_err( 'Le commentaire est vide.' ); }
	$wpdb->update( mck_t( 'comments' ), array( 'comment' => $c, 'updated_at' => mck_now() ), array( 'id' => $x[0]->id ) ); // phpcs:ignore
	return array( 'ok' => true );
}

function mck_api_comment_delete( $r ) {
	global $wpdb;
	$x = mck_comment_ctx( (int) $r['id'] );
	if ( is_wp_error( $x ) ) { return $x; }
	$wpdb->delete( mck_t( 'comments' ), array( 'id' => $x[0]->id ) ); // phpcs:ignore
	return array( 'deleted' => true );
}

/* ------------------------------------------------------------------ */
/* Fichiers joints (dossier protégé, téléchargement contrôlé)          */
/* ------------------------------------------------------------------ */
function mck_file_dir() {
	$up = wp_upload_dir();
	return trailingslashit( $up['basedir'] ) . 'mcie-kanban';
}

function mck_file_path( $rel ) {
	$rel = ltrim( str_replace( array( '..', '\\' ), '', (string) $rel ), '/' );
	return '' === $rel ? '' : mck_file_dir() . '/' . $rel;
}

function mck_api_file_upload( $r ) {
	global $wpdb;
	$x = mck_need_task( $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $t, $p ) = $x;
	$files = $r->get_file_params();
	if ( empty( $files['file'] ) || ! empty( $files['file']['error'] ) || ! is_uploaded_file( $files['file']['tmp_name'] ) ) {
		return mck_err( 'Aucun fichier reçu (ou fichier trop volumineux pour le serveur).' );
	}
	$f   = $files['file'];
	$max = (int) apply_filters( 'mck_max_upload', 20 * MB_IN_BYTES );
	if ( (int) $f['size'] > $max ) { return mck_err( 'Fichier trop volumineux (' . size_format( $max ) . ' au maximum).' ); }
	$name  = sanitize_file_name( wp_basename( $f['name'] ) );
	$check = wp_check_filetype_and_ext( $f['tmp_name'], $name );
	if ( empty( $check['ext'] ) || in_array( strtolower( $check['ext'] ), array( 'php', 'phtml', 'phar', 'exe', 'js', 'html', 'htm', 'svg' ), true ) ) {
		return mck_err( 'Type de fichier non autorisé.' );
	}
	$dir = mck_file_dir() . '/' . (int) $p->id;
	if ( ! wp_mkdir_p( $dir ) ) { return mck_err( 'Le dossier des fichiers n\'est pas accessible en écriture.', 500 ); }
	if ( ! file_exists( mck_file_dir() . '/.htaccess' ) ) {
		file_put_contents( mck_file_dir() . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		file_put_contents( mck_file_dir() . '/index.html', '' ); // phpcs:ignore
	}
	$stored = wp_generate_password( 20, false ) . '.' . strtolower( $check['ext'] );
	if ( ! move_uploaded_file( $f['tmp_name'], $dir . '/' . $stored ) ) { return mck_err( 'Enregistrement du fichier impossible.', 500 ); }
	$wpdb->insert( mck_t( 'files' ), array( // phpcs:ignore
		'task_id'    => $t->id,
		'user_id'    => get_current_user_id(),
		'name'       => $name,
		'path'       => (int) $p->id . '/' . $stored,
		'mime'       => $check['type'] ? $check['type'] : 'application/octet-stream',
		'size'       => (int) $f['size'],
		'created_at' => mck_now(),
	) );
	mck_log( $p->id, $t->id, 'file.create', array( 'title' => $t->title, 'name' => $name ) );
	return array( 'ok' => true );
}

function mck_file_ctx( $fid, $level ) {
	global $wpdb;
	$f = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'files' ) . ' WHERE id = %d', $fid ) ); // phpcs:ignore
	if ( ! $f ) { return mck_err( 'Fichier introuvable.', 404 ); }
	$x = mck_need_task( $f->task_id, $level );
	return is_wp_error( $x ) ? $x : array( $f, $x[0], $x[1] );
}

function mck_api_file_get( $r ) {
	$x = mck_file_ctx( (int) $r['id'], 'view' );
	if ( is_wp_error( $x ) ) { return $x; }
	$f    = $x[0];
	$path = mck_file_path( $f->path );
	if ( ! $path || ! is_readable( $path ) ) { return mck_err( 'Fichier absent du serveur.', 404 ); }
	$inline = 0 === strpos( $f->mime, 'image/' ) || 'application/pdf' === $f->mime;
	nocache_headers();
	header( 'Content-Type: ' . $f->mime );
	header( 'Content-Length: ' . filesize( $path ) );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . "; filename*=UTF-8''" . rawurlencode( $f->name ) );
	readfile( $path ); // phpcs:ignore
	exit;
}

function mck_api_file_delete( $r ) {
	global $wpdb;
	$x = mck_file_ctx( (int) $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $f, $t, $p ) = $x;
	if ( (int) $f->user_id !== get_current_user_id() && ! mck_can_manage( $p ) ) { return mck_err( 'Seuls l\'auteur et les responsables peuvent supprimer ce fichier.', 403 ); }
	$path = mck_file_path( $f->path );
	if ( $path && file_exists( $path ) ) { wp_delete_file( $path ); }
	$wpdb->delete( mck_t( 'files' ), array( 'id' => $f->id ) ); // phpcs:ignore
	mck_log( $p->id, $t->id, 'file.delete', array( 'title' => $t->title, 'name' => $f->name ) );
	return array( 'deleted' => true );
}

/* ------------------------------------------------------------------ */
/* Liens entre tâches                                                  */
/* ------------------------------------------------------------------ */
function mck_api_link_create( $r ) {
	global $wpdb;
	$x = mck_need_task( $r['id'], 'edit' );
	if ( is_wp_error( $x ) ) { return $x; }
	list( $t, $p ) = $x;
	$oid   = (int) preg_replace( '/\D/', '', (string) $r->get_param( 'opposite_id' ) );
	$other = mck_task_row( $oid );
	if ( ! $other || ! mck_can_view( (int) $other->project_id ) ) { return mck_err( 'Tâche n° ' . $oid . ' introuvable ou non accessible.' ); }
	if ( (int) $other->id === (int) $t->id ) { return mck_err( 'Une tâche ne peut pas être liée à elle-même.' ); }
	$label = mck_s( $r, 'label', 'relates' );
	if ( ! isset( mck_link_labels()[ $label ] ) ) { $label = 'relates'; }
	$wpdb->insert( mck_t( 'links' ), array( 'task_id' => $t->id, 'opposite_id' => $other->id, 'label' => $label ) ); // phpcs:ignore
	mck_log( $p->id, $t->id, 'link.create', array( 'title' => $t->title, 'label' => mck_link_labels()[ $label ][0], 'other' => '#' . $other->id ) );
	return array( 'ok' => true );
}

function mck_api_link_delete( $r ) {
	global $wpdb;
	$l = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mck_t( 'links' ) . ' WHERE id = %d', (int) $r['id'] ) ); // phpcs:ignore
	if ( ! $l ) { return mck_err( 'Lien introuvable.', 404 ); }
	$x = mck_need_task( $l->task_id, 'edit' );
	if ( is_wp_error( $x ) ) { $x = mck_need_task( $l->opposite_id, 'edit' ); }
	if ( is_wp_error( $x ) ) { return $x; }
	$wpdb->delete( mck_t( 'links' ), array( 'id' => $l->id ) ); // phpcs:ignore
	return array( 'deleted' => true );
}

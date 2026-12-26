<?php
/**
 * MCIE Visio – API REST (espace de noms mcv/v1), utilisée par l'interface.
 * Comptes : cookie WordPress + jeton X-WP-Nonce (wp_rest).
 * Invités externes : jeton de participant (en-tête X-MCV-Token) remis à l'entrée dans la salle.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Outils                                                              */
/* ------------------------------------------------------------------ */
function mcv_err( $msg, $code = 400, $extra = array() ) {
	return new WP_Error( 'mcv', $msg, array_merge( array( 'status' => $code ), $extra ) );
}

function mcv_p( $r, $k, $def = '' ) {
	$v = $r->get_param( $k );
	return null === $v || is_array( $v ) ? $def : sanitize_text_field( wp_unslash( (string) $v ) );
}

function mcv_has( $r, $k ) { return null !== $r->get_param( $k ); }

function mcv_bool( $r, $k, $def = 0 ) {
	$v = $r->get_param( $k );
	if ( null === $v ) { return $def; }
	return in_array( $v, array( true, 1, '1', 'true', 'on', 'yes' ), true ) ? 1 : 0;
}

/** Limiteur simple (compteur en données temporaires) : false si la limite est dépassée */
function mcv_rate( $key, $max, $window ) {
	$k = 'mcv_rl_' . md5( $key );
	$n = (int) get_transient( $k );
	if ( $n >= $max ) { return false; }
	set_transient( $k, $n + 1, $window );
	return true;
}

function mcv_ip() { return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; } // phpcs:ignore

function mcv_need_room( $uid ) {
	$room = mcv_room_by_uid( (string) $uid );
	return $room ? $room : mcv_err( 'Réunion introuvable.', 404 );
}

/** Participant authentifié (compte connecté, ou invité avec son jeton) */
function mcv_need_part( $r, $room, $statuses = array( 'in', 'waiting' ) ) {
	$sess = preg_replace( '/[^a-z0-9]/i', '', mcv_p( $r, 'session' ) );
	$p    = '' === $sess ? null : mcv_part( $room->id, $sess );
	if ( ! $p ) { return mcv_err( 'Session de réunion introuvable : rejoignez à nouveau la réunion.', 404, array( 'code' => 'no_session' ) ); }
	if ( $p->guest ) {
		$tok = $r->get_header( 'X-MCV-Token' );
		$tok = $tok ? $tok : mcv_p( $r, 'token' );
		if ( '' === (string) $tok || ! hash_equals( (string) $p->token, (string) $tok ) ) { return mcv_err( 'Jeton invalide.', 403 ); }
	} elseif ( (int) $p->user_id !== get_current_user_id() ) {
		return mcv_err( 'Session expirée : rechargez la page.', 403 );
	}
	if ( ! in_array( $p->status, $statuses, true ) ) {
		return mcv_err( 'Vous ne participez plus à cette réunion.', 403, array( 'code' => $p->status ) );
	}
	return $p;
}

function mcv_need_host( $r, $room ) {
	$p = mcv_need_part( $r, $room, array( 'in' ) );
	if ( is_wp_error( $p ) ) { return $p; }
	return mcv_is_host_part( $p ) ? $p : mcv_err( 'Réservé aux organisateurs de la réunion.', 403 );
}

function mcv_need_user() {
	return is_user_logged_in() ? get_current_user_id() : mcv_err( 'Connexion requise.', 401 );
}

/** Serveurs STUN / TURN pour WebRTC (identifiants TURN temporaires si un secret partagé est défini) */
function mcv_ice_servers( $label = 'x' ) {
	$out  = array();
	$stun = array_filter( array_map( 'trim', preg_split( '/[\s,]+/', (string) mcv_opt( 'stun' ) ) ) );
	if ( $stun ) { $out[] = array( 'urls' => array_values( $stun ) ); }
	$turn = array_filter( array_map( 'trim', preg_split( '/[\s,]+/', (string) mcv_opt( 'turn_urls' ) ) ) );
	if ( $turn ) {
		$sec = (string) mcv_opt( 'turn_secret' );
		if ( '' !== $sec ) {
			$user = ( time() + 12 * HOUR_IN_SECONDS ) . ':' . preg_replace( '/[^a-z0-9._-]/i', '', $label );
			$out[] = array( 'urls' => array_values( $turn ), 'username' => $user, 'credential' => base64_encode( hash_hmac( 'sha1', $user, $sec, true ) ) );
		} elseif ( '' !== (string) mcv_opt( 'turn_user' ) ) {
			$out[] = array( 'urls' => array_values( $turn ), 'username' => (string) mcv_opt( 'turn_user' ), 'credential' => (string) mcv_opt( 'turn_pass' ) );
		}
	}
	return $out;
}

function mcv_engine() { return 'jitsi' === mcv_opt( 'moteur' ) && mcv_jitsi_ready() ? 'jitsi' : 'builtin'; }

function mcv_me_json() {
	$uid = get_current_user_id();
	$b   = mcv_user_brief( $uid );
	return array( 'id' => $uid, 'name' => $b['name'], 'ini' => $b['ini'], 'av' => $b['av'], 'linked' => (bool) $b['linked'], 'login' => $b['login'], 'groups' => mcv_user_groups( $uid ),
		'admin' => mcv_is_admin( $uid ), 'can_create' => mcv_can_create( $uid ), 'mail' => ! get_user_meta( $uid, 'mcv_no_mail', true ) );
}

function mcv_cfg_json() {
	return array(
		'engine' => mcv_engine(), 'max' => mcv_max_participants(), 'guests' => (bool) mcv_opt( 'guests' ), 'tz' => wp_timezone_string(), 'quality' => mcv_opt( 'qualite' ),
		'https' => is_ssl(), 'lobby_default' => (int) mcv_opt( 'lobby_defaut' ), 'duration' => (int) mcv_opt( 'duree_defaut' ), 'version' => MCV_VERSION,
		'turn' => (bool) array_filter( array_map( 'trim', preg_split( '/[\s,]+/', (string) mcv_opt( 'turn_urls' ) ) ) ),
	);
}

/* ------------------------------------------------------------------ */
/* Routes                                                              */
/* ------------------------------------------------------------------ */
add_action( 'rest_api_init', function () {
	$ns   = 'mcv/v1';
	$user = function () { return is_user_logged_in(); };
	$open = '__return_true'; /* contrôles faits dans les fonctions (compte ou jeton d'invité) */
	$reg  = function ( $route, $methods, $cb, $perm ) use ( $ns ) {
		register_rest_route( $ns, $route, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $perm ) );
	};
	$u = '(?P<uid>[a-z0-9-]{6,32})';

	$reg( '/config', 'GET', 'mcv_api_config', $user );
	$reg( '/me', 'POST', 'mcv_api_me_update', $user );
	$reg( '/dashboard', 'GET', 'mcv_api_dashboard', $user );
	$reg( '/history', 'GET', 'mcv_api_history', $user );
	$reg( '/users', 'GET', function ( $r ) { return array( 'users' => mcv_search_users( mcv_p( $r, 'q' ) ) ); }, $user );
	$reg( '/directory', 'GET', function () { return mcv_directory(); }, $user );
	$reg( '/groups', 'GET', function () { $o = array(); foreach ( mcv_known_groups() as $g ) { $o[ $g['cn'] ] = $g; } return array( 'groups' => (object) $o ); }, $user );
	$reg( '/groups/(?P<cn>[a-z0-9._-]{2,64})/members', 'GET', 'mcv_api_group_members', $user );

	$reg( '/rooms', 'POST', 'mcv_api_room_create', $user );
	$reg( "/rooms/$u", 'GET', 'mcv_api_room_get', $user );
	$reg( "/rooms/$u", 'PUT,PATCH', 'mcv_api_room_update', $user );
	$reg( "/rooms/$u", 'DELETE', 'mcv_api_room_delete', $user );
	$reg( "/rooms/$u/hide", 'POST', 'mcv_api_room_hide', $user );
	$reg( "/rooms/$u/rsvp", 'POST', 'mcv_api_rsvp', $user );
	$reg( "/rooms/$u/attendance", 'GET', 'mcv_api_attendance', $user );
	$reg( "/rooms/$u/info", 'GET', 'mcv_api_info', $open );

	$reg( "/rooms/$u/join", 'POST', 'mcv_api_join', $open );
	$reg( "/rooms/$u/poll", 'POST', 'mcv_api_poll', $open );
	$reg( "/rooms/$u/signal", 'POST', 'mcv_api_signal', $open );
	$reg( "/rooms/$u/state", 'POST', 'mcv_api_state', $open );
	$reg( "/rooms/$u/chat", 'POST', 'mcv_api_chat', $open );
	$reg( "/rooms/$u/leave", 'POST', 'mcv_api_leave', $open );
	$reg( "/rooms/$u/host", 'POST', 'mcv_api_host', $open );
	$reg( "/rooms/$u/polls", 'POST', 'mcv_api_poll_create', $open );
	$reg( "/rooms/$u/polls/(?P<pid>\d+)/vote", 'POST', 'mcv_api_poll_vote', $open );
	$reg( "/rooms/$u/polls/(?P<pid>\d+)/close", 'POST', 'mcv_api_poll_close', $open );
} );

/* ------------------------------------------------------------------ */
/* Compte, tableau de bord, annuaire                                   */
/* ------------------------------------------------------------------ */
function mcv_api_config() {
	return array( 'me' => mcv_me_json(), 'cfg' => mcv_cfg_json(), 'page' => mcv_page_url() );
}

function mcv_api_me_update( $r ) {
	if ( mcv_has( $r, 'mail' ) ) {
		if ( mcv_bool( $r, 'mail', 1 ) ) { delete_user_meta( get_current_user_id(), 'mcv_no_mail' ); } else { update_user_meta( get_current_user_id(), 'mcv_no_mail', 1 ); }
	}
	return array( 'me' => mcv_me_json() );
}

function mcv_api_dashboard( $r ) {
	$uid   = get_current_user_id();
	$scope = 'all' === mcv_p( $r, 'scope' ) && mcv_is_admin( $uid ) ? 'all' : '';
	$map   = function ( $rows ) use ( $uid ) { return array_map( function ( $x ) use ( $uid ) { return mcv_room_json( $x, $uid ); }, $rows ); };
	$out   = array(
		'live'     => $map( mcv_live_rooms( $uid ) ),
		'upcoming' => $map( mcv_rooms_for( $uid, 'all' === $scope ? 'all' : 'upcoming' ) ),
		'past'     => $map( mcv_rooms_for( $uid, 'past', 30 ) ),
		'personal' => mcv_room_json( mcv_personal_room( $uid ), $uid ),
	);
	if ( 'all' === $scope ) { $out['past'] = array(); }
	$hid = mcv_hidden_uids( $uid );
	if ( $hid ) { $out['past'] = array_values( array_filter( $out['past'], function ( $x ) use ( $hid ) { return ! in_array( $x['uid'], $hid, true ); } ) ); }
	return $out;
}

function mcv_api_group_members( $r ) {
	$out = array();
	foreach ( mcv_group_members( $r['cn'] ) as $id ) { $b = mcv_user_brief( $id ); $b['email'] = get_userdata( $id )->user_email; $out[] = $b; }
	return array( 'members' => $out );
}

/** Historique : réunions organisées (avec effectifs) et réunions suivies */
function mcv_api_history() {
	global $wpdb;
	$uid  = get_current_user_id();
	$P    = mcv_t( 'parts' );
	$R    = mcv_t( 'rooms' );
	$mine = $wpdb->get_results( $wpdb->prepare( "SELECT r.id, r.uid, r.title, r.kind, r.status, r.start_at, r.created_at, COUNT(p.id) AS c, COUNT(DISTINCT CASE WHEN p.user_id > 0 THEN p.user_id ELSE p.session END) AS people, MIN(p.joined_at) AS a, MAX(COALESCE(p.left_at, p.last_seen)) AS b FROM $R r JOIN $P p ON p.room_id = r.id WHERE r.owner_id = %d AND r.parent_id = 0 GROUP BY r.id, r.uid, r.title, r.kind, r.status, r.start_at, r.created_at ORDER BY MAX(p.joined_at) DESC LIMIT 60", $uid ) ); // phpcs:ignore
	$att  = $wpdb->get_results( $wpdb->prepare( "SELECT r.uid, r.title, r.kind, MIN(p.joined_at) AS a, MAX(COALESCE(p.left_at, p.last_seen)) AS b FROM $P p JOIN $R r ON r.id = p.room_id WHERE p.user_id = %d AND r.parent_id = 0 GROUP BY r.id, r.uid, r.title, r.kind ORDER BY MAX(p.joined_at) DESC LIMIT 40", $uid ) ); // phpcs:ignore
	$fmt  = function ( $x ) { return array( 'uid' => $x->uid, 'title' => $x->title, 'kind' => $x->kind, 'status' => $x->status ?? '', 'people' => (int) ( $x->people ?? 0 ), 'from' => mcv_iso( $x->a ), 'to' => mcv_iso( $x->b ), 'url' => mcv_room_url( $x->uid ) ); };
	$hid  = mcv_hidden_uids( $uid );
	$vis  = function ( $x ) use ( $hid ) { return ! in_array( $x->uid, $hid, true ); };
	return array( 'hosted' => array_map( $fmt, array_values( array_filter( (array) $mine, $vis ) ) ), 'attended' => array_map( $fmt, array_values( array_filter( (array) $att, $vis ) ) ) );
}

/* ------------------------------------------------------------------ */
/* Salles : création, lecture, modification, annulation                */
/* ------------------------------------------------------------------ */
function mcv_clean_groups( $v ) {
	$a = is_array( $v ) ? $v : explode( ',', (string) $v );
	$o = array();
	foreach ( $a as $g ) { $g = strtolower( preg_replace( '/[^a-z0-9._-]/i', '', (string) $g ) ); if ( strlen( $g ) >= 2 ) { $o[ $g ] = 1; } }
	return implode( ',', array_keys( $o ) );
}

function mcv_clean_invitees( $v ) {
	$out = array();
	foreach ( (array) $v as $i ) {
		if ( ! is_array( $i ) ) { continue; }
		$uid = (int) ( $i['user_id'] ?? 0 );
		if ( $uid && ! get_userdata( $uid ) ) { continue; }
		$out[] = array( 'user_id' => $uid, 'email' => $uid ? '' : sanitize_email( (string) ( $i['email'] ?? '' ) ), 'name' => sanitize_text_field( (string) ( $i['name'] ?? '' ) ), 'role' => (string) ( $i['role'] ?? 'participant' ) );
	}
	return $out;
}

/** Champs de la salle issus de la requête (seuls ceux fournis sont modifiés lors d'une mise à jour) */
function mcv_room_fields( $r, $create ) {
	$f = array();
	if ( $create || mcv_has( $r, 'title' ) ) { $f['title'] = mb_substr( mcv_p( $r, 'title' ), 0, 190 ); }
	if ( mcv_has( $r, 'description' ) ) { $f['description'] = mb_substr( sanitize_textarea_field( wp_unslash( (string) $r->get_param( 'description' ) ) ), 0, 3000 ); }
	if ( mcv_has( $r, 'access' ) ) { $a = mcv_p( $r, 'access' ); $f['access'] = in_array( $a, array( 'all', 'groups', 'invited' ), true ) ? $a : 'all'; }
	if ( mcv_has( $r, 'groups' ) ) { $f['allowed_groups'] = mcv_clean_groups( $r->get_param( 'groups' ) ); }
	if ( mcv_has( $r, 'guests' ) ) { $f['allow_guests'] = mcv_bool( $r, 'guests' ); }
	if ( mcv_has( $r, 'lobby' ) ) { $f['lobby'] = max( 0, min( 2, (int) $r->get_param( 'lobby' ) ) ); }
	if ( mcv_has( $r, 'passcode' ) ) { $f['passcode'] = substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) $r->get_param( 'passcode' ) ), 0, 32 ); }
	foreach ( array( 'mute_entry', 'video_off_entry', 'chat', 'allow_record' ) as $k ) { if ( mcv_has( $r, $k ) ) { $f[ $k ] = mcv_bool( $r, $k ); } }
	if ( mcv_has( $r, 'share' ) ) { $f['share'] = 'host' === mcv_p( $r, 'share' ) ? 'host' : 'all'; }
	if ( mcv_has( $r, 'max_p' ) ) { $f['max_p'] = max( 0, min( 500, (int) $r->get_param( 'max_p' ) ) ); }
	return $f;
}

/** Date, heure, durée et récurrence → champs start_at, end_at, recur, recur_until */
function mcv_schedule_fields( $r, $create ) {
	$f = array();
	if ( mcv_has( $r, 'recur' ) ) {
		$rc = mcv_p( $r, 'recur' );
		$f['recur'] = in_array( $rc, array( 'daily', 'weekly', 'monthly' ), true ) ? $rc : 'none';
		$un = mcv_p( $r, 'until' );
		$f['recur_until'] = ( 'none' !== $f['recur'] && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $un ) ) ? $un : null;
	}
	if ( mcv_has( $r, 'date' ) || mcv_has( $r, 'time' ) ) {
		$s = mcv_local_to_utc( mcv_p( $r, 'date' ), mcv_p( $r, 'time' ) );
		if ( ! $s ) { return mcv_err( 'Date ou heure invalide.' ); }
		$dur = mcv_has( $r, 'duration' ) ? (int) $r->get_param( 'duration' ) : (int) mcv_opt( 'duree_defaut' );
		$dur = max( 5, min( 1440, $dur ? $dur : 60 ) );
		$f['start_at'] = $s;
		$f['end_at']   = mcv_mysql( mcv_ts( $s ) + $dur * 60 );
	} elseif ( mcv_has( $r, 'duration' ) && ! $create ) {
		$f['_duration'] = max( 5, min( 1440, (int) $r->get_param( 'duration' ) ) );
	}
	return $f;
}

function mcv_api_room_create( $r ) {
	global $wpdb;
	$uid = get_current_user_id();
	if ( ! mcv_can_create( $uid ) ) { return mcv_err( 'La création de réunions est réservée aux organisateurs.', 403 ); }
	$mode = 'scheduled' === mcv_p( $r, 'mode' ) ? 'scheduled' : 'instant';
	if ( ! mcv_rate( 'create_' . $uid, 40, HOUR_IN_SECONDS ) ) { return mcv_err( 'Trop de réunions créées en peu de temps.', 429 ); }
	$f = mcv_room_fields( $r, true );
	if ( '' === ( $f['title'] ?? '' ) ) { $f['title'] = 'instant' === $mode ? 'Réunion de ' . mcv_user_name( $uid ) : ''; }
	if ( '' === $f['title'] ) { return mcv_err( 'Donnez un titre à la réunion.' ); }
	if ( 'scheduled' === $mode ) {
		$s = mcv_schedule_fields( $r, true );
		if ( is_wp_error( $s ) ) { return $s; }
		if ( empty( $s['start_at'] ) ) { return mcv_err( 'Indiquez la date et l\'heure de la réunion.' ); }
		$f = array_merge( $f, $s );
	}
	$now = mcv_now();
	$row = array_merge( array(
		'access' => 'all', 'lobby' => (int) mcv_opt( 'lobby_defaut' ), 'chat' => 1, 'share' => 'all', 'allow_record' => 1, 'allow_guests' => mcv_opt( 'guests' ) ? 1 : 0,
	), $f, array( 'uid' => mcv_new_uid(), 'kind' => $mode, 'owner_id' => $uid, 'created_at' => $now, 'updated_at' => $now, 'last_active' => $now ) );
	if ( ! mcv_opt( 'guests' ) ) { $row['allow_guests'] = 0; }
	if ( 'groups' === ( $row['access'] ?? '' ) && empty( $row['allowed_groups'] ) ) { $row['access'] = 'invited'; }
	if ( false === $wpdb->insert( mcv_t( 'rooms' ), $row ) ) { return mcv_err( 'Création impossible.', 500 ); } // phpcs:ignore
	$room = mcv_room( $wpdb->insert_id );
	if ( mcv_has( $r, 'invitees' ) ) { mcv_set_invites( $room->id, mcv_clean_invitees( $r->get_param( 'invitees' ) ) ); }
	$sent = 0;
	if ( 'scheduled' === $mode && mcv_bool( $r, 'notify', 1 ) ) { $sent = mcv_notify_invites( $room ); }
	return array( 'room' => mcv_room_json( $room, $uid, true ), 'mails' => $sent );
}

function mcv_api_room_get( $r ) {
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$uid = get_current_user_id();
	$why = mcv_can_access( $room, $uid );
	if ( true !== $why && ! mcv_room_role( $room, $uid ) ) { return mcv_err( mcv_deny_message( $why ), 403 ); }
	return array( 'room' => mcv_room_json( $room, $uid, true ) );
}

function mcv_can_edit_room( $room, $uid ) {
	return (int) $room->owner_id === (int) $uid || mcv_is_admin( $uid ) || 'host' === mcv_room_role( $room, $uid );
}

function mcv_api_room_update( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$uid = get_current_user_id();
	if ( ! mcv_can_edit_room( $room, $uid ) ) { return mcv_err( 'Seul l\'organisateur peut modifier la réunion.', 403 ); }
	$f = mcv_room_fields( $r, false );
	$s = mcv_schedule_fields( $r, false );
	if ( is_wp_error( $s ) ) { return $s; }
	if ( isset( $s['_duration'] ) ) {
		if ( $room->start_at ) { $s['end_at'] = mcv_mysql( mcv_ts( $room->start_at ) + $s['_duration'] * 60 ); }
		unset( $s['_duration'] );
	}
	$f = array_merge( $f, $s );
	if ( isset( $f['title'] ) && '' === $f['title'] ) { return mcv_err( 'Le titre ne peut pas être vide.' ); }
	if ( isset( $f['allow_guests'] ) && ! mcv_opt( 'guests' ) ) { $f['allow_guests'] = 0; }
	$changed = isset( $f['start_at'] ) && $f['start_at'] !== $room->start_at || isset( $f['title'] ) && $f['title'] !== $room->title || isset( $f['end_at'] ) && $f['end_at'] !== $room->end_at || isset( $f['recur'] ) && $f['recur'] !== $room->recur;
	if ( isset( $f['start_at'] ) && $f['start_at'] !== $room->start_at ) { $f['reminded_for'] = null; }
	$f['updated_at'] = mcv_now();
	if ( $f ) { $wpdb->update( mcv_t( 'rooms' ), $f, array( 'id' => (int) $room->id ) ); } // phpcs:ignore
	$before = array();
	foreach ( mcv_invites( $room->id ) as $i ) { $before[ (int) $i->id ] = 1; }
	if ( mcv_has( $r, 'invitees' ) ) { mcv_set_invites( $room->id, mcv_clean_invitees( $r->get_param( 'invitees' ) ) ); }
	$room = mcv_room( $room->id );
	/* le changement de règles s'applique aux personnes déjà présentes (verrouillage, partage) */
	if ( isset( $f['share'] ) ) { mcv_live_patch( $room, array( 'share' => $f['share'] ) ); }
	$new = array();
	foreach ( mcv_invites( $room->id ) as $i ) { if ( ! isset( $before[ (int) $i->id ] ) ) { $new[] = (int) $i->id; } }
	$sent = 0;
	if ( $room->start_at && mcv_bool( $r, 'notify', 1 ) ) {
		if ( $new ) { $sent += mcv_notify_invites( $room, $new ); }
		if ( $changed ) { $old = array_map( 'intval', wp_list_pluck( mcv_invites( $room->id ), 'id' ) ); $sent += mcv_notify_invites( $room, array_values( array_diff( $old, $new ) ), true ); }
	}
	return array( 'room' => mcv_room_json( $room, $uid, true ), 'mails' => $sent );
}

function mcv_delete_room_data( $room_id ) {
	global $wpdb;
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . mcv_t( 'polls' ) . ' WHERE room_id = %d', (int) $room_id ) ) as $pid ) { $wpdb->delete( mcv_t( 'votes' ), array( 'poll_id' => (int) $pid ) ); } // phpcs:ignore
	foreach ( array( 'polls', 'chat', 'signals', 'parts', 'invites' ) as $t ) { $wpdb->delete( mcv_t( $t ), array( 'room_id' => (int) $room_id ) ); } // phpcs:ignore
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . mcv_t( 'rooms' ) . ' WHERE parent_id = %d', (int) $room_id ) ) as $cid ) { mcv_delete_room_data( $cid ); $wpdb->delete( mcv_t( 'rooms' ), array( 'id' => (int) $cid ) ); } // phpcs:ignore
}

/** Annule (réunion planifiée à venir : invités prévenus) ou supprime (avec la présence et les messages) */
function mcv_api_room_delete( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$uid = get_current_user_id();
	if ( ! mcv_can_edit_room( $room, $uid ) ) { return mcv_err( 'Seul l\'organisateur peut annuler la réunion.', 403 ); }
	if ( 'personal' === $room->kind && 'delete' === mcv_p( $r, 'mode' ) ) { return mcv_err( 'La salle personnelle ne se supprime pas.' ); }
	if ( 'delete' === mcv_p( $r, 'mode' ) ) {
		mcv_delete_room_data( $room->id );
		$wpdb->delete( mcv_t( 'rooms' ), array( 'id' => (int) $room->id ) ); // phpcs:ignore
		return array( 'deleted' => true );
	}
	$occ = mcv_occurrence( $room );
	$wpdb->update( mcv_t( 'rooms' ), array( 'status' => 'cancelled', 'updated_at' => mcv_now() ), array( 'id' => (int) $room->id ) ); // phpcs:ignore
	$room = mcv_room( $room->id );
	if ( $occ && ! $occ[2] && mcv_bool( $r, 'notify', 1 ) ) { mcv_notify_cancel( $room ); }
	mcv_sig_add( $room->id, '', '', 'ctl', array( 'a' => 'end', 'msg' => 'La réunion a été annulée.' ) );
	return array( 'room' => mcv_room_json( $room, $uid ) );
}

/** « Retirer de ma liste » : masque une réunion passée pour ce compte seulement (rien n'est supprimé pour les autres) */
function mcv_api_room_hide( $r ) {
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$uid = get_current_user_id();
	$h   = array_values( array_unique( array_merge( (array) get_user_meta( $uid, 'mcv_hidden', true ), array( $room->uid ) ) ) );
	update_user_meta( $uid, 'mcv_hidden', array_slice( $h, -500 ) );
	return array( 'hidden' => true );
}
function mcv_hidden_uids( $uid ) { return array_filter( (array) get_user_meta( $uid, 'mcv_hidden', true ) ); }

function mcv_api_rsvp( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$inv = mcv_invite_for( $room->id, get_current_user_id() );
	if ( ! $inv ) { return mcv_err( 'Vous n\'êtes pas invité(e) à cette réunion.', 403 ); }
	$a = mcv_p( $r, 'answer' );
	if ( ! in_array( $a, array( 'yes', 'no', 'maybe' ), true ) ) { return mcv_err( 'Réponse invalide.' ); }
	$wpdb->update( mcv_t( 'invites' ), array( 'rsvp' => $a ), array( 'id' => (int) $inv->id ) ); // phpcs:ignore
	return array( 'rsvp' => $a );
}

/** Rapport de présence : une ligne par entrée dans la salle (organisateurs) */
function mcv_api_attendance( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$uid = get_current_user_id();
	if ( 'host' !== mcv_room_role( $room, $uid ) && 'cohost' !== mcv_room_role( $room, $uid ) ) { return mcv_err( 'Réservé aux organisateurs.', 403 ); }
	$ids = array( (int) $room->id );
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . mcv_t( 'rooms' ) . ' WHERE parent_id = %d', (int) $room->id ) ) as $c ) { $ids[] = (int) $c; } // phpcs:ignore
	$rows = $wpdb->get_results( 'SELECT p.*, r.title AS room_title, r.parent_id FROM ' . mcv_t( 'parts' ) . ' p JOIN ' . mcv_t( 'rooms' ) . ' r ON r.id = p.room_id WHERE p.room_id IN (' . implode( ',', $ids ) . ') ORDER BY p.joined_at ASC LIMIT 5000' ); // phpcs:ignore
	$out  = array();
	foreach ( (array) $rows as $p ) {
		$end = $p->left_at ? $p->left_at : $p->last_seen;
		$out[] = array(
			'name' => ( ! $p->guest && (int) $p->user_id ) ? mcv_user_name( (int) $p->user_id ) : $p->name, 'login' => $p->login, 'email' => $p->email, 'groups' => $p->grp, 'linked' => (int) $p->linked, 'guest' => (int) $p->guest, 'role' => $p->role,
			'room' => $p->parent_id ? $p->room_title : '', 'from' => mcv_iso( $p->joined_at ), 'to' => mcv_iso( $end ), 'live' => in_array( $p->status, array( 'in', 'waiting' ), true ) ? 1 : 0,
			'status' => $p->status, 'minutes' => (int) round( max( 0, mcv_ts( $end ) - mcv_ts( $p->joined_at ) ) / 60 ),
		);
	}
	return array( 'title' => $room->title, 'rows' => $out );
}

/* ------------------------------------------------------------------ */
/* Avant d'entrer : informations (accessible aux invités)              */
/* ------------------------------------------------------------------ */
function mcv_api_info( $r ) {
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$uid = get_current_user_id();
	$why = mcv_can_access( $room, $uid );
	$o   = array(
		'uid' => $room->uid, 'title' => $room->title, 'owner' => mcv_user_name( $room->owner_id ), 'kind' => $room->kind, 'status' => $room->status,
		'start' => $room->start_at ? mcv_iso( $room->start_at ) : '', 'end' => $room->end_at ? mcv_iso( $room->end_at ) : '', 'needs_code' => '' !== $room->passcode,
		'guests' => (bool) ( mcv_opt( 'guests' ) && $room->allow_guests ), 'ok' => true === $why, 'why' => true === $why ? '' : $why, 'message' => true === $why ? '' : mcv_deny_message( $why ),
		'in' => mcv_count_in( $room->id ), 'parent' => (int) $room->parent_id, 'lobby' => (int) $room->lobby, 'chat' => (int) $room->chat,
		'mute_entry' => (int) $room->mute_entry, 'video_off_entry' => (int) $room->video_off_entry, 'share' => $room->share, 'allow_record' => (int) $room->allow_record,
		'engine' => mcv_engine(),
	);
	$occ = mcv_occurrence( $room );
	if ( $occ ) { $o['next'] = array( 'start' => gmdate( 'c', $occ[0] ), 'end' => gmdate( 'c', $occ[1] ) ); }
	return $o;
}

/* ------------------------------------------------------------------ */
/* Entrer dans la salle                                                */
/* ------------------------------------------------------------------ */
/** Passage d'une salle à l'autre (sous-commissions) : la session d'origine admet sans nouvelle salle d'attente */
function mcv_from_admitted( $r, $room, $guest_token ) {
	$from = preg_replace( '/[^a-z0-9]/i', '', mcv_p( $r, 'from' ) );
	if ( '' === $from ) { return false; }
	global $wpdb;
	$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'parts' ) . ' WHERE session = %s LIMIT 1', $from ) ); // phpcs:ignore
	if ( ! $p || ! in_array( $p->status, array( 'in', 'left' ), true ) ) { return false; }
	if ( $p->guest ? ( '' === $guest_token || ! hash_equals( (string) $p->token, (string) $guest_token ) ) : ( (int) $p->user_id !== get_current_user_id() || ! $p->user_id ) ) { return false; }
	$src = mcv_room( $p->room_id );
	if ( ! $src ) { return false; }
	return (int) $src->parent_id === (int) $room->id || (int) $room->parent_id === (int) $src->id || ( $src->parent_id && (int) $src->parent_id === (int) $room->parent_id );
}

function mcv_api_join( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$uid   = get_current_user_id();
	$why   = mcv_can_access( $room, $uid );
	if ( true !== $why ) { return mcv_err( mcv_deny_message( $why ), 'login' === $why ? 401 : 403, array( 'why' => $why ) ); }
	$role  = $uid ? mcv_room_role( $room, $uid ) : '';
	$host  = in_array( $role, array( 'host', 'cohost' ), true );
	$tok   = (string) ( $r->get_header( 'X-MCV-Token' ) ? $r->get_header( 'X-MCV-Token' ) : mcv_p( $r, 'token' ) );
	$moved = mcv_from_admitted( $r, $room, $tok );
	$now   = mcv_now();

	/* reprise d'une session existante (rechargement de la page, reconnexion) */
	$sess = preg_replace( '/[^a-z0-9]/i', '', mcv_p( $r, 'session' ) );
	$part = '' === $sess ? null : mcv_part( $room->id, $sess );
	if ( $part ) {
		$ok = $part->guest ? ( '' !== $tok && hash_equals( (string) $part->token, $tok ) ) : ( (int) $part->user_id === $uid && $uid );
		if ( ! $ok || in_array( $part->status, array( 'removed', 'denied', 'ended' ), true ) ) { $part = null; }
	}

	/* personne retirée par un organisateur : pas de retour pendant 12 h */
	$ban = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . mcv_t( 'parts' ) . " WHERE room_id = %d AND status = 'removed' AND last_seen >= %s AND ( (user_id > 0 AND user_id = %d) OR (guest = 1 AND token = %s AND token <> '') )", (int) $room->id, mcv_mysql( time() - 12 * HOUR_IN_SECONDS ), $uid, $tok ) ); // phpcs:ignore
	if ( $ban && ! $host ) { return mcv_err( 'Vous avez été retiré(e) de cette réunion par un organisateur.', 403 ); }

	$live = mcv_live( $room );
	if ( ! $part ) {
		if ( $live['locked'] && ! $host && ! $moved ) { return mcv_err( 'La réunion est verrouillée par l\'organisateur.', 403, array( 'why' => 'locked' ) ); }
		if ( '' !== $room->passcode && ! $host && ! $moved ) {
			if ( ! mcv_rate( 'code_' . mcv_ip() . '_' . $room->uid, 8, 10 * MINUTE_IN_SECONDS ) ) { return mcv_err( 'Trop d\'essais : patientez quelques minutes.', 429 ); }
			if ( ! hash_equals( strtolower( $room->passcode ), strtolower( mcv_p( $r, 'passcode' ) ) ) ) { return mcv_err( 'Code d\'accès incorrect.', 403, array( 'why' => 'code' ) ); }
		}
		if ( ! $host && mcv_count_in( $room->id ) >= mcv_max_participants( $room ) ) { return mcv_err( 'Salle complète : ' . mcv_max_participants( $room ) . ' participants au maximum.', 409, array( 'why' => 'full' ) ); }
		$guest = $uid ? 0 : 1;
		if ( $guest ) {
			$name = trim( mb_substr( mcv_p( $r, 'name' ), 0, 60 ) );
			if ( mb_strlen( $name ) < 2 ) { return mcv_err( 'Indiquez votre nom (2 caractères minimum).' ); }
			if ( ! mcv_rate( 'guest_' . mcv_ip(), 30, HOUR_IN_SECONDS ) ) { return mcv_err( 'Trop d\'entrées depuis cette adresse.', 429 ); }
			$tok = $tok ? $tok : wp_generate_password( 32, false );
		} else {
			$name = mcv_user_name( $uid );
			$tok  = '';
		}
		/* salle d'attente : 0 aucune, 1 invités externes seulement, 2 tout le monde sauf les organisateurs */
		$wait = ! $host && ! $moved && ( ( 1 === (int) $room->lobby && $guest ) || 2 === (int) $room->lobby );
		$u    = $uid ? get_userdata( $uid ) : null;
		$ins  = array(
			'room_id' => (int) $room->id, 'session' => wp_generate_password( 24, false ), 'user_id' => $uid, 'login' => $u ? $u->user_login : '', 'name' => $name,
			'email' => $u ? $u->user_email : '', 'grp' => $uid ? implode( ',', mcv_user_groups( $uid ) ) : '', 'linked' => $uid && mcv_is_linked( $uid ) ? 1 : 0, 'guest' => $guest,
			'role' => $host ? $role : 'participant', 'status' => $wait ? 'waiting' : 'in', 'st' => wp_json_encode( array( 'a' => false, 'v' => false, 'sh' => false, 'h' => false, '_adm' => $wait ? 0 : 1 ) ),
			'token' => $tok, 'joined_at' => $now, 'last_seen' => $now,
		);
		$wpdb->insert( mcv_t( 'parts' ), $ins ); // phpcs:ignore
		$part = mcv_part( $room->id, $ins['session'] );
		$wpdb->update( mcv_t( 'rooms' ), array( 'last_active' => $now ), array( 'id' => (int) $room->id ) ); // phpcs:ignore
	} else {
		$status = $part->status;
		if ( 'left' === $status ) { $status = ( mcv_st( $part )['_adm'] ?? 0 ) ? 'in' : 'waiting'; }
		$wpdb->update( mcv_t( 'parts' ), array( 'status' => $status, 'left_at' => null, 'last_seen' => $now ), array( 'id' => (int) $part->id ) ); // phpcs:ignore
		$part = mcv_part( $room->id, $part->session );
	}
	$max = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . mcv_t( 'signals' ) . ' WHERE room_id = ' . (int) $room->id ); // phpcs:ignore
	$out = array(
		'session' => $part->session, 'token' => $part->token, 'status' => $part->status, 'role' => $part->role, 'pid' => (int) $part->id, 'since' => $max,
		'room' => $uid ? mcv_room_json( $room, $uid ) : mcv_info_guest( $room ), 'live' => $live,
		'ice' => mcv_ice_servers( $part->session ), 'engine' => mcv_engine(), 'max' => mcv_max_participants( $room ), 'quality' => mcv_opt( 'qualite' ),
		'me' => array( 'name' => $part->name, 'guest' => (int) $part->guest, 'uid' => (int) $part->user_id ),
	);
	if ( 'jitsi' === mcv_engine() && 'in' === $part->status ) { $out['jitsi'] = mcv_jitsi_join( $room, $part ); }
	return $out;
}

function mcv_info_guest( $room ) {
	return array( 'uid' => $room->uid, 'title' => $room->title, 'chat' => (int) $room->chat, 'share' => $room->share, 'mute_entry' => (int) $room->mute_entry, 'video_off_entry' => (int) $room->video_off_entry,
		'allow_record' => (int) $room->allow_record, 'role' => '', 'host' => false, 'parent' => (int) $room->parent_id, 'kind' => $room->kind );
}

/* ------------------------------------------------------------------ */
/* Interrogation régulière (présence, signalisation, messages, liste)  */
/* ------------------------------------------------------------------ */
function mcv_polls_hash( $room_id ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT p.id, p.status, COUNT(v.id) AS c FROM ' . mcv_t( 'polls' ) . ' p LEFT JOIN ' . mcv_t( 'votes' ) . ' v ON v.poll_id = p.id WHERE p.room_id = %d GROUP BY p.id, p.status', (int) $room_id ), ARRAY_A ); // phpcs:ignore
	return $rows ? md5( wp_json_encode( $rows ) ) : '';
}

function mcv_polls_state( $room, $part ) {
	global $wpdb;
	$host = mcv_is_host_part( $part );
	$me   = $part->user_id ? 'u' . $part->user_id : 's' . $part->session;
	$out  = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'polls' ) . ' WHERE room_id = %d ORDER BY id DESC LIMIT 20', (int) $room->id ) ) as $p ) { // phpcs:ignore
		$opts   = json_decode( (string) $p->options, true );
		$opts   = is_array( $opts ) ? $opts : array();
		$votes  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT voter, name, choice FROM ' . mcv_t( 'votes' ) . ' WHERE poll_id = %d', (int) $p->id ) ); // phpcs:ignore
		$count  = array_fill( 0, count( $opts ), 0 );
		$mine   = array();
		$who    = array_fill( 0, count( $opts ), array() );
		$people = array();
		foreach ( $votes as $v ) {
			if ( isset( $count[ (int) $v->choice ] ) ) { $count[ (int) $v->choice ]++; $who[ (int) $v->choice ][] = $v->name; }
			if ( $v->voter === $me ) { $mine[] = (int) $v->choice; }
			$people[ $v->voter ] = 1;
		}
		$show = 'closed' === $p->status || $host || true; /* résultats en direct pour tous */
		$o    = array( 'id' => (int) $p->id, 'q' => $p->question, 'multi' => (int) $p->multi, 'anon' => (int) $p->anon, 'status' => $p->status, 'mine' => $mine, 'total' => count( $people ), 'by' => $p->created_by === $part->session );
		$o['opts'] = array();
		foreach ( $opts as $i => $t ) { $o['opts'][] = array( 't' => $t, 'n' => $show ? $count[ $i ] : 0, 'who' => ( ! $p->anon && ( $host || 'closed' === $p->status ) ) ? $who[ $i ] : array() ); }
		$out[] = $o;
	}
	return $out;
}

function mcv_api_poll( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$part = mcv_need_part( $r, $room, array( 'in', 'waiting', 'left', 'removed', 'denied', 'ended' ) );
	if ( is_wp_error( $part ) ) { return $part; }
	if ( in_array( $part->status, array( 'removed', 'denied', 'ended' ), true ) ) { return array( 'st' => $part->status ); }
	$now = mcv_now();
	if ( 'left' === $part->status ) {
		/* retour après une coupure réseau : accepté si la personne avait été admise */
		if ( mcv_ts( $part->last_seen ) < time() - 10 * MINUTE_IN_SECONDS ) { return array( 'st' => 'left' ); }
		$adm = (int) ( mcv_st( $part )['_adm'] ?? 0 );
		$wpdb->update( mcv_t( 'parts' ), array( 'status' => $adm ? 'in' : 'waiting', 'left_at' => null ), array( 'id' => (int) $part->id ) ); // phpcs:ignore
		$part->status = $adm ? 'in' : 'waiting';
	}
	$wpdb->update( mcv_t( 'parts' ), array( 'last_seen' => $now ), array( 'id' => (int) $part->id ) ); // phpcs:ignore
	mcv_expire_parts( $room->id );
	$room = mcv_room( $room->id );
	$live = mcv_live( $room );
	if ( in_array( $room->status, array( 'ended', 'cancelled' ), true ) ) { return array( 'st' => 'ended' ); }
	$out = array( 'st' => $part->status, 'now' => time(), 'live' => $live, 'role' => $part->role );
	$ls  = max( 0, (int) $r->get_param( 'ls' ) );
	$max = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . mcv_t( 'signals' ) . ' WHERE room_id = ' . (int) $room->id ); // phpcs:ignore
	if ( 'waiting' === $part->status ) {
		$out['since'] = $max;
		if ( mcv_ts( $part->joined_at ) < time() - 2 * HOUR_IN_SECONDS ) { $out['st'] = 'denied'; }
		return $out;
	}
	$sig = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, from_s, to_s, type, payload FROM ' . mcv_t( 'signals' ) . " WHERE room_id = %d AND id > %d AND from_s <> %s AND ( to_s = '' OR to_s = %s ) ORDER BY id ASC LIMIT 300", (int) $room->id, $ls, $part->session, $part->session ) ) as $s ) { // phpcs:ignore
		$sig[] = array( 'id' => (int) $s->id, 'f' => $s->from_s, 'k' => $s->type, 'p' => json_decode( (string) $s->payload, true ) );
	}
	$out['sig'] = $sig;
	$out['ls']  = $sig ? end( $sig )['id'] : max( $ls, 0 );
	if ( $ls > $max ) { $out['ls'] = $max; }
	$lc = max( 0, (int) $r->get_param( 'lc' ) );
	$ch = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'chat' ) . " WHERE room_id = %d AND id > %d AND ( to_s = '' OR to_s = %s OR session = %s ) ORDER BY id ASC LIMIT 100", (int) $room->id, $lc, $part->session, $part->session ) ) as $c ) { // phpcs:ignore
		$ch[] = array( 'id' => (int) $c->id, 's' => $c->session, 'n' => $c->name, 'to' => $c->to_s, 'b' => $c->body, 'ts' => mcv_ts( $c->created_at ) );
	}
	if ( $ch ) { $out['chat'] = $ch; }
	$roster = mcv_roster( $room, $part );
	$rv     = md5( wp_json_encode( $roster ) );
	$out['rv'] = $rv;
	if ( $rv !== mcv_p( $r, 'rv' ) ) { $out['roster'] = $roster; }
	$pv = mcv_polls_hash( $room->id );
	$out['pv'] = $pv;
	if ( $pv !== mcv_p( $r, 'pv' ) ) { $out['polls'] = mcv_polls_state( $room, $part ); }
	return $out;
}

/* ------------------------------------------------------------------ */
/* Signalisation WebRTC, état du participant, chat, départ             */
/* ------------------------------------------------------------------ */
/** Un message de signalisation ; true, ou WP_Error */
function mcv_signal_one( $room, $part, $type, $to, $raw ) {
	if ( ! in_array( $type, array( 'offer', 'answer', 'ice', 'reneg', 'evt' ), true ) ) { return mcv_err( 'Message inconnu.' ); }
	$to = preg_replace( '/[^a-z0-9]/i', '', (string) $to );
	if ( '' !== $to ) {
		$dst = mcv_part( $room->id, $to );
		if ( ! $dst || 'in' !== $dst->status ) { return true; } /* parti entre-temps */
	} elseif ( 'evt' !== $type ) { return mcv_err( 'Destinataire manquant.' ); }
	if ( 'evt' === $type ) { /* réaction : texte court uniquement */
		$p = (array) $raw;
		$payload = wp_json_encode( array( 'k' => sanitize_key( $p['k'] ?? '' ), 'v' => mb_substr( sanitize_text_field( (string) ( $p['v'] ?? '' ) ), 0, 20 ) ) );
	} else {
		$payload = wp_json_encode( $raw );
		if ( strlen( (string) $payload ) > 70000 ) { return mcv_err( 'Message trop volumineux.', 413 ); }
	}
	mcv_sig_add( $room->id, $part->session, $to, $type, $payload );
	return true;
}

function mcv_api_signal( $r ) {
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$part = mcv_need_part( $r, $room, array( 'in' ) );
	if ( is_wp_error( $part ) ) { return $part; }
	$items = $r->get_param( 'batch' );
	if ( ! is_array( $items ) ) { $items = array( array( 'type' => mcv_p( $r, 'type' ), 'to' => mcv_p( $r, 'to' ), 'payload' => $r->get_param( 'payload' ) ) ); }
	foreach ( array_slice( $items, 0, 60 ) as $it ) {
		$res = mcv_signal_one( $room, $part, sanitize_key( $it['type'] ?? '' ), $it['to'] ?? '', $it['payload'] ?? null );
		if ( is_wp_error( $res ) ) { return $res; }
	}
	return array( 'ok' => true );
}

function mcv_api_state( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$part = mcv_need_part( $r, $room, array( 'in' ) );
	if ( is_wp_error( $part ) ) { return $part; }
	$st   = mcv_st( $part );
	$in   = (array) $r->get_param( 'st' );
	$live = mcv_live( $room );
	$host = mcv_is_host_part( $part );
	foreach ( array( 'a', 'v', 'sh', 'h' ) as $k ) { if ( isset( $in[ $k ] ) ) { $st[ $k ] = (bool) $in[ $k ]; } }
	/* règles de la réunion appliquées côté serveur */
	if ( ! $host && $st['a'] && ! empty( $live['nounmute'] ) ) { $st['a'] = false; }
	if ( ! $host && $st['sh'] && 'host' === $live['share'] ) { $st['sh'] = false; }
	$wpdb->update( mcv_t( 'parts' ), array( 'st' => wp_json_encode( $st ) ), array( 'id' => (int) $part->id ) ); // phpcs:ignore
	return array( 'st' => array_intersect_key( $st, array_flip( array( 'a', 'v', 'sh', 'h' ) ) ) );
}

function mcv_api_chat( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$part = mcv_need_part( $r, $room, array( 'in' ) );
	if ( is_wp_error( $part ) ) { return $part; }
	if ( ! $room->chat && ! mcv_is_host_part( $part ) ) { return mcv_err( 'Le chat est désactivé dans cette réunion.', 403 ); }
	$body = trim( mb_substr( sanitize_textarea_field( wp_unslash( (string) $r->get_param( 'body' ) ) ), 0, 2000 ) );
	if ( '' === $body ) { return mcv_err( 'Message vide.' ); }
	if ( ! mcv_rate( 'chat_' . $part->session, 40, MINUTE_IN_SECONDS ) ) { return mcv_err( 'Doucement : trop de messages.', 429 ); }
	$to = preg_replace( '/[^a-z0-9]/i', '', mcv_p( $r, 'to' ) );
	if ( '' !== $to ) { $d = mcv_part( $room->id, $to ); if ( ! $d || 'in' !== $d->status ) { return mcv_err( 'Ce participant n\'est plus là.', 404 ); } }
	$wpdb->insert( mcv_t( 'chat' ), array( 'room_id' => (int) $room->id, 'session' => $part->session, 'user_id' => (int) $part->user_id, 'name' => $part->name, 'to_s' => $to, 'body' => $body, 'created_at' => mcv_now() ) ); // phpcs:ignore
	return array( 'id' => (int) $wpdb->insert_id );
}

function mcv_api_leave( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$part = mcv_need_part( $r, $room, array( 'in', 'waiting', 'left' ) );
	if ( is_wp_error( $part ) ) { return array( 'ok' => true ); }
	if ( ! in_array( $part->status, array( 'removed', 'denied' ), true ) ) {
		$st = mcv_st( $part ); $st['h'] = false; $st['sh'] = false; $st['_adm'] = 0;
		$wpdb->update( mcv_t( 'parts' ), array( 'status' => 'left', 'left_at' => mcv_now(), 'st' => wp_json_encode( $st ) ), array( 'id' => (int) $part->id ) ); // phpcs:ignore
	}
	return array( 'ok' => true );
}

/* ------------------------------------------------------------------ */
/* Actions de l'organisateur                                           */
/* ------------------------------------------------------------------ */
function mcv_target_part( $room, $r ) {
	$t = preg_replace( '/[^a-z0-9]/i', '', mcv_p( $r, 'target' ) );
	return '' === $t ? null : mcv_part( $room->id, $t );
}

function mcv_api_host( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$me = mcv_need_part( $r, $room, array( 'in' ) );
	if ( is_wp_error( $me ) ) { return $me; }
	if ( ! mcv_is_host_part( $me ) ) { return mcv_err( 'Réservé aux organisateurs de la réunion.', 403 ); }
	$act  = mcv_p( $r, 'action' );
	$full = 'host' === $me->role; /* certaines actions sont réservées à l'organisateur principal */
	$tp   = mcv_target_part( $room, $r );
	$live = mcv_live( $room );
	$S    = $me->session;

	switch ( $act ) {
		case 'admit':
		case 'deny':
			if ( ! $tp || 'waiting' !== $tp->status ) { return mcv_err( 'Cette personne n\'est plus en salle d\'attente.', 404 ); }
			$st = mcv_st( $tp ); $st['_adm'] = 'admit' === $act ? 1 : 0;
			$wpdb->update( mcv_t( 'parts' ), array( 'status' => 'admit' === $act ? 'in' : 'denied', 'st' => wp_json_encode( $st ), 'last_seen' => mcv_now(), 'left_at' => 'deny' === $act ? mcv_now() : null ), array( 'id' => (int) $tp->id ) ); // phpcs:ignore
			break;
		case 'admit_all':
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'parts' ) . " WHERE room_id = %d AND status = 'waiting'", (int) $room->id ) ) as $w ) { // phpcs:ignore
				$st = mcv_st( $w ); $st['_adm'] = 1;
				$wpdb->update( mcv_t( 'parts' ), array( 'status' => 'in', 'st' => wp_json_encode( $st ), 'last_seen' => mcv_now() ), array( 'id' => (int) $w->id ) ); // phpcs:ignore
			}
			break;
		case 'remove':
			if ( ! $tp || 'host' === $tp->role || $tp->session === $S ) { return mcv_err( 'Cette personne ne peut pas être retirée.' ); }
			if ( 'cohost' === $tp->role && ! $full ) { return mcv_err( 'Seul l\'organisateur peut retirer un co-organisateur.', 403 ); }
			$wpdb->update( mcv_t( 'parts' ), array( 'status' => 'removed', 'left_at' => mcv_now(), 'last_seen' => mcv_now() ), array( 'id' => (int) $tp->id ) ); // phpcs:ignore
			break;
		case 'mute':
		case 'stop_video':
		case 'ask_unmute':
		case 'lower_hand':
			if ( ! $tp ) { return mcv_err( 'Participant introuvable.', 404 ); }
			mcv_ctl( $room->id, $S, $tp->session, $act, array( 'by' => $me->name ) );
			break;
		case 'mute_all':
			mcv_ctl( $room->id, $S, '', 'mute', array( 'by' => $me->name, 'all' => 1 ) );
			break;
		case 'lower_all':
			mcv_ctl( $room->id, $S, '', 'lower_hand', array( 'all' => 1 ) );
			break;
		case 'nounmute':
			$live = mcv_live_patch( $room, array( 'nounmute' => (bool) mcv_bool( $r, 'value' ) ) );
			break;
		case 'lock':
			$live = mcv_live_patch( $room, array( 'locked' => (bool) mcv_bool( $r, 'value' ) ) );
			break;
		case 'share_mode':
			$live = mcv_live_patch( $room, array( 'share' => 'host' === mcv_p( $r, 'value' ) ? 'host' : 'all' ) );
			if ( 'host' === $live['share'] ) { mcv_ctl( $room->id, $S, '', 'stop_share', array() ); }
			break;
		case 'spotlight':
			$live = mcv_live_patch( $room, array( 'spot' => ( $tp && 'in' === $tp->status ) ? $tp->session : '' ) );
			break;
		case 'cohost':
		case 'uncohost':
			if ( ! $full ) { return mcv_err( 'Réservé à l\'organisateur.', 403 ); }
			if ( ! $tp || 'host' === $tp->role ) { return mcv_err( 'Rôle non modifiable.' ); }
			$wpdb->update( mcv_t( 'parts' ), array( 'role' => 'cohost' === $act ? 'cohost' : 'participant' ), array( 'id' => (int) $tp->id ) ); // phpcs:ignore
			mcv_ctl( $room->id, $S, $tp->session, 'role', array( 'role' => 'cohost' === $act ? 'cohost' : 'participant' ) );
			break;
		case 'rec_start':
		case 'rec_stop':
			if ( ! $room->allow_record ) { return mcv_err( 'L\'enregistrement est désactivé pour cette réunion.', 403 ); }
			if ( 'rec_start' === $act ) { $live = mcv_live_patch( $room, array( 'rec' => array( 's' => $S, 'n' => $me->name, 't' => time() ) ) ); }
			elseif ( ! empty( $live['rec'] ) ) { $live = mcv_live_patch( $room, array( 'rec' => null ) ); }
			break;
		case 'end':
			if ( ! $full ) { return mcv_err( 'Seul l\'organisateur peut terminer la réunion pour tous.', 403 ); }
			mcv_ctl( $room->id, $S, '', 'end', array( 'msg' => 'L\'organisateur a mis fin à la réunion.' ) );
			mcv_bo_close( $room, $S );
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . mcv_t( 'parts' ) . " SET status = 'ended', left_at = %s WHERE room_id = %d AND status IN ('in','waiting') AND session <> %s", mcv_now(), (int) $room->id, $S ) ); // phpcs:ignore
			$wpdb->update( mcv_t( 'parts' ), array( 'status' => 'ended', 'left_at' => mcv_now() ), array( 'id' => (int) $me->id ) ); // phpcs:ignore
			if ( in_array( $room->kind, array( 'instant', 'breakout' ), true ) ) { $wpdb->update( mcv_t( 'rooms' ), array( 'status' => 'ended' ), array( 'id' => (int) $room->id ) ); } // phpcs:ignore
			mcv_live_patch( $room, array( 'locked' => false, 'rec' => null, 'spot' => '', 'bo' => null, 'nounmute' => false ) );
			break;
		case 'bo_open':
			if ( $room->parent_id ) { return mcv_err( 'Les sous-commissions s\'ouvrent depuis la salle principale.' ); }
			$res = mcv_bo_open( $room, $me, $r );
			if ( is_wp_error( $res ) ) { return $res; }
			$live = $res;
			break;
		case 'bo_close':
			mcv_bo_close( $room, $S );
			$live = mcv_live( mcv_room( $room->id ) );
			break;
		default:
			return mcv_err( 'Action inconnue.' );
	}
	return array( 'ok' => true, 'live' => $live );
}

/** Ouvre N salles de sous-commission et envoie chaque participant dans la sienne */
function mcv_bo_open( $room, $me, $r ) {
	global $wpdb;
	$n = max( 2, min( 12, (int) $r->get_param( 'count' ) ) );
	$min = max( 0, min( 240, (int) $r->get_param( 'minutes' ) ) );
	mcv_bo_close( $room, $me->session );
	$room = mcv_room( $room->id );
	$rooms = array();
	$now   = mcv_now();
	for ( $i = 1; $i <= $n; $i++ ) {
		$wpdb->insert( mcv_t( 'rooms' ), array( 'uid' => mcv_new_uid(), 'parent_id' => (int) $room->id, 'kind' => 'breakout', 'title' => $room->title . ' – Salle ' . $i, 'owner_id' => (int) $room->owner_id, // phpcs:ignore
			'access' => $room->access, 'allowed_groups' => $room->allowed_groups, 'allow_guests' => (int) $room->allow_guests, 'lobby' => 0, 'chat' => 1, 'share' => 'all', 'allow_record' => (int) $room->allow_record,
			'status' => 'open', 'created_at' => $now, 'updated_at' => $now, 'last_active' => $now ) );
		$rooms[] = array( 'uid' => mcv_room( $wpdb->insert_id )->uid, 'title' => 'Salle ' . $i );
	}
	$people = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT session, role FROM ' . mcv_t( 'parts' ) . " WHERE room_id = %d AND status = 'in'", (int) $room->id ) ) as $p ) { if ( 'host' !== $p->role && 'cohost' !== $p->role ) { $people[] = $p->session; } } // phpcs:ignore
	$map = (array) $r->get_param( 'map' );
	if ( 'manual' !== mcv_p( $r, 'mode' ) || ! $map ) { shuffle( $people ); $map = array(); foreach ( $people as $k => $s ) { $map[ $s ] = $k % $n; } }
	$ends = $min ? time() + $min * 60 : 0;
	foreach ( $people as $s ) {
		$i = isset( $map[ $s ] ) ? (int) $map[ $s ] : -1;
		if ( $i < 0 || $i >= $n ) { continue; }
		mcv_ctl( $room->id, $me->session, $s, 'bo', array( 'uid' => $rooms[ $i ]['uid'], 'title' => $rooms[ $i ]['title'], 'ends' => $ends ) );
	}
	return mcv_live_patch( $room, array( 'bo' => array( 'rooms' => $rooms, 'ends' => $ends, 'by' => $me->name ) ) );
}

/** Ferme les sous-commissions : tout le monde revient dans la salle principale */
function mcv_bo_close( $room, $from ) {
	global $wpdb;
	$kids = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'rooms' ) . " WHERE parent_id = %d AND kind = 'breakout' AND status = 'open'", (int) $room->id ) ); // phpcs:ignore
	foreach ( $kids as $k ) {
		mcv_ctl( $k->id, $from, '', 'bo_end', array( 'back' => $room->uid ) );
		$wpdb->update( mcv_t( 'rooms' ), array( 'status' => 'ended' ), array( 'id' => (int) $k->id ) ); // phpcs:ignore
	}
	$l = mcv_live( $room );
	if ( ! empty( $l['bo'] ) ) { mcv_live_patch( $room, array( 'bo' => null ) ); }
}

/* ------------------------------------------------------------------ */
/* Sondages                                                            */
/* ------------------------------------------------------------------ */
function mcv_api_poll_create( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$me = mcv_need_host( $r, $room );
	if ( is_wp_error( $me ) ) { return $me; }
	$q    = trim( mb_substr( mcv_p( $r, 'question' ), 0, 255 ) );
	$opts = array();
	foreach ( (array) $r->get_param( 'options' ) as $o ) { $o = trim( mb_substr( sanitize_text_field( (string) $o ), 0, 120 ) ); if ( '' !== $o ) { $opts[] = $o; } }
	$opts = array_slice( array_values( array_unique( $opts ) ), 0, 10 );
	if ( '' === $q || count( $opts ) < 2 ) { return mcv_err( 'Un sondage demande une question et au moins deux réponses.' ); }
	$wpdb->insert( mcv_t( 'polls' ), array( 'room_id' => (int) $room->id, 'question' => $q, 'options' => wp_json_encode( $opts, JSON_UNESCAPED_UNICODE ), 'multi' => mcv_bool( $r, 'multi' ), 'anon' => mcv_bool( $r, 'anon' ), 'status' => 'open', 'created_by' => $me->session, 'created_at' => mcv_now() ) ); // phpcs:ignore
	mcv_sig_add( $room->id, $me->session, '', 'ctl', array( 'a' => 'poll', 'q' => $q, 'id' => (int) $wpdb->insert_id ) );
	return array( 'id' => (int) $wpdb->insert_id );
}

function mcv_api_poll_vote( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$part = mcv_need_part( $r, $room, array( 'in' ) );
	if ( is_wp_error( $part ) ) { return $part; }
	$poll = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'polls' ) . ' WHERE id = %d AND room_id = %d', (int) $r['pid'], (int) $room->id ) ); // phpcs:ignore
	if ( ! $poll || 'open' !== $poll->status ) { return mcv_err( 'Ce sondage est clos.', 409 ); }
	$opts = json_decode( (string) $poll->options, true );
	$ch   = array_values( array_unique( array_map( 'intval', (array) $r->get_param( 'choices' ) ) ) );
	$ch   = array_values( array_filter( $ch, function ( $c ) use ( $opts ) { return $c >= 0 && $c < count( (array) $opts ); } ) );
	if ( ! $poll->multi ) { $ch = array_slice( $ch, 0, 1 ); }
	$me = $part->user_id ? 'u' . $part->user_id : 's' . $part->session;
	$wpdb->delete( mcv_t( 'votes' ), array( 'poll_id' => (int) $poll->id, 'voter' => $me ) ); // phpcs:ignore
	foreach ( $ch as $c ) { $wpdb->insert( mcv_t( 'votes' ), array( 'poll_id' => (int) $poll->id, 'voter' => $me, 'name' => $part->name, 'choice' => $c ) ); } // phpcs:ignore
	return array( 'ok' => true );
}

function mcv_api_poll_close( $r ) {
	global $wpdb;
	$room = mcv_need_room( $r['uid'] );
	if ( is_wp_error( $room ) ) { return $room; }
	$me = mcv_need_host( $r, $room );
	if ( is_wp_error( $me ) ) { return $me; }
	$wpdb->update( mcv_t( 'polls' ), array( 'status' => 'closed' ), array( 'id' => (int) $r['pid'], 'room_id' => (int) $room->id ) ); // phpcs:ignore
	return array( 'ok' => true );
}

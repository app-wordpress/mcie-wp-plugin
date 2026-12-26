<?php
/**
 * MCIE Visio – modèle : réglages, salles, droits d'accès (groupes LDAP), occurrences, participants, état en direct, calendrier .ics.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Réglages                                                            */
/* ------------------------------------------------------------------ */
function mcv_defaults() {
	return array(
		'moteur'           => 'builtin', /* builtin (WebRTC maillé) | jitsi */
		'stun'             => "stun:stun.l.google.com:19302",
		'turn_urls'        => '',
		'turn_secret'      => '',
		'turn_user'        => '',
		'turn_pass'        => '',
		'max_builtin'      => 8,
		'max_jitsi'        => 100,
		'guests'           => 0,   /* invités externes autorisés (lien) */
		'creation_reservee' => 0,
		'groupes'          => array(),
		'lobby_defaut'     => 1,
		'duree_defaut'     => 60,
		'mail_invites'     => 1,
		'rappel_min'       => 15,
		'jitsi_domain'     => '',
		'jitsi_app_id'     => '',
		'jitsi_aud'        => '',
		'jitsi_secret'     => '',
		'retention_jours'  => 180,
		'qualite'          => 'auto',  /* auto | basse | haute */
	);
}

function mcv_opt( $k = null ) {
	$o = wp_parse_args( (array) get_option( 'mcv_reglages', array() ), mcv_defaults() );
	if ( 'turn_secret' === $k && defined( 'MCIE_VISIO_TURN_SECRET' ) ) { return MCIE_VISIO_TURN_SECRET; }
	if ( 'jitsi_secret' === $k && defined( 'MCIE_VISIO_JITSI_SECRET' ) ) { return MCIE_VISIO_JITSI_SECRET; }
	return null === $k ? $o : ( $o[ $k ] ?? null );
}

function mcv_max_participants( $room = null ) {
	$g = 'jitsi' === mcv_opt( 'moteur' ) && mcv_jitsi_ready() ? (int) mcv_opt( 'max_jitsi' ) : (int) mcv_opt( 'max_builtin' );
	$g = max( 2, $g );
	$m = $room && (int) $room->max_p > 0 ? (int) $room->max_p : $g;
	return min( $m, $g );
}

/* ------------------------------------------------------------------ */
/* Dates                                                               */
/* ------------------------------------------------------------------ */
function mcv_now() { return gmdate( 'Y-m-d H:i:s' ); }
function mcv_ts( $mysql ) { return $mysql ? (int) strtotime( $mysql . ' UTC' ) : 0; }
function mcv_iso( $mysql ) { return $mysql ? gmdate( 'c', mcv_ts( $mysql ) ) : ''; }
function mcv_mysql( $ts ) { return gmdate( 'Y-m-d H:i:s', (int) $ts ); }

/** « 2026-12-24 » + « 14:30 » (heure du site) → date MySQL en UTC (ou null) */
function mcv_local_to_utc( $date, $time ) {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) || ! preg_match( '/^\d{2}:\d{2}$/', (string) $time ) ) { return null; }
	try {
		$d = new DateTimeImmutable( $date . ' ' . $time . ':00', wp_timezone() );
	} catch ( Exception $e ) { return null; }
	return gmdate( 'Y-m-d H:i:s', $d->getTimestamp() );
}

/**
 * Occurrence en cours ou prochaine d'une salle planifiée : array( début, fin, terminée ) en timestamps, ou null.
 * Les séries gardent l'heure locale à travers les changements d'heure.
 */
function mcv_occurrence( $room, $now = null ) {
	if ( empty( $room->start_at ) ) { return null; }
	$now = null === $now ? time() : (int) $now;
	$s   = mcv_ts( $room->start_at );
	$e   = $room->end_at ? mcv_ts( $room->end_at ) : $s + HOUR_IN_SECONDS;
	$dur = max( 60, $e - $s );
	if ( 'none' === $room->recur || ! in_array( $room->recur, array( 'daily', 'weekly', 'monthly' ), true ) ) {
		return array( $s, $e, $e < $now );
	}
	$until = $room->recur_until ? strtotime( $room->recur_until . ' 23:59:59 ' . wp_timezone_string() ) : 0;
	$tz    = wp_timezone();
	$base  = ( new DateTimeImmutable( '@' . $s ) )->setTimezone( $tz );
	$step  = 'daily' === $room->recur ? 'day' : ( 'weekly' === $room->recur ? 'week' : 'month' );
	$k     = 0;
	if ( 'month' !== $step && $now > $s ) {
		$per = 'day' === $step ? DAY_IN_SECONDS : WEEK_IN_SECONDS;
		$k   = max( 0, (int) floor( ( $now - $s ) / $per ) - 1 );
	}
	$last = null;
	for ( $i = 0; $i < 800; $i++, $k++ ) {
		$st = $k ? $base->modify( '+' . $k . ' ' . $step )->getTimestamp() : $s;
		if ( $until && $st > $until ) { break; }
		$last = array( $st, $st + $dur, false );
		if ( $st + $dur >= $now ) { return $last; }
	}
	return $last ? array( $last[0], $last[1], true ) : array( $s, $e, true );
}

/* ------------------------------------------------------------------ */
/* Utilisateurs et groupes LDAP                                        */
/* ------------------------------------------------------------------ */
function mcv_is_admin( $uid = 0 ) {
	$uid = $uid ? (int) $uid : get_current_user_id();
	if ( ! $uid ) { return false; }
	return (bool) apply_filters( 'mcv_is_admin', user_can( $uid, 'manage_options' ) || user_can( $uid, 'mcv_gerer_tout' ), $uid );
}

function mcv_can_create( $uid = 0 ) {
	$uid = $uid ? (int) $uid : get_current_user_id();
	if ( ! $uid ) { return false; }
	$can = true;
	if ( mcv_opt( 'creation_reservee' ) ) { $can = user_can( $uid, 'mcv_creer' ) || mcv_is_admin( $uid ); }
	return (bool) apply_filters( 'mcv_can_create', $can, $uid );
}

/** Groupes du Synology du compte (minuscules), tels que connus par MCIE LDAP */
function mcv_user_groups( $uid ) {
	return array_values( array_filter( array_map( 'strtolower', (array) get_user_meta( (int) $uid, 'mciel_cns', true ) ) ) );
}

function mcv_is_linked( $uid ) {
	return function_exists( 'mciel_is_linked' ) && mciel_is_linked( (int) $uid );
}

/** Groupes disponibles : annuaire LDAP du Synology (via MCIE LDAP), sinon groupes déjà connus des comptes */
function mcv_known_groups() {
	$c = get_transient( 'mcv_groups' );
	if ( is_array( $c ) ) { return $c; }
	$out = array();
	if ( function_exists( 'mciel_connect' ) && function_exists( 'mciel_grp_liste' ) && function_exists( 'mciel_sync_ready' ) && mciel_sync_ready() ) {
		$conn = mciel_connect( true );
		if ( ! is_wp_error( $conn ) ) {
			foreach ( mciel_grp_liste( $conn ) as $cn => $g ) {
				if ( function_exists( 'mciel_grp_systeme' ) && '' !== mciel_grp_systeme( $cn ) ) { continue; }
				$out[ $cn ] = array( 'cn' => $cn, 'desc' => (string) $g[4], 'n' => count( $g[3] ) );
			}
			ldap_unbind( $conn );
		}
	}
	if ( ! $out ) {
		global $wpdb;
		$cnt = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", 'mciel_cns' ) ) as $v ) { // phpcs:ignore
			foreach ( (array) maybe_unserialize( $v ) as $cn ) {
				$cn = strtolower( (string) $cn );
				if ( '' === $cn || in_array( $cn, array( 'administrators', 'users', 'http' ), true ) ) { continue; }
				$cnt[ $cn ] = ( $cnt[ $cn ] ?? 0 ) + 1;
			}
		}
		foreach ( $cnt as $cn => $n ) { $out[ $cn ] = array( 'cn' => $cn, 'desc' => '', 'n' => $n ); }
	}
	ksort( $out );
	$out = array_values( $out );
	set_transient( 'mcv_groups', $out, 10 * MINUTE_IN_SECONDS );
	return $out;
}

/** Comptes membres d'un groupe LDAP (ID) */
function mcv_group_members( $cn ) {
	$q = new WP_User_Query( array(
		'fields'     => 'ID',
		'number'     => 500,
		'meta_query' => array( array( 'key' => 'mciel_cns', 'value' => '"' . strtolower( $cn ) . '"', 'compare' => 'LIKE' ) ), // phpcs:ignore
	) );
	return array_map( 'intval', (array) $q->get_results() );
}

function mcv_user_name( $u ) {
	if ( ! $u instanceof WP_User ) { $u = get_userdata( (int) $u ); }
	if ( ! $u ) { return 'Compte supprimé'; }
	$n = trim( $u->first_name . ' ' . $u->last_name );
	if ( '' === $n && $u->display_name && 0 !== strcasecmp( $u->display_name, $u->user_login ) ) { $n = trim( $u->display_name ); }
	if ( '' === $n ) { /* jamais l'identifiant tel quel : serge.martins → Serge Martins */
		$n = trim( preg_replace( '/[._\-]+/', ' ', (string) strstr( $u->user_login . '@', '@', true ) ) );
		$n = function_exists( 'mb_convert_case' ) ? mb_convert_case( $n, MB_CASE_TITLE, 'UTF-8' ) : ucwords( $n );
	}
	return '' !== $n ? $n : $u->user_login;
}

function mcv_initials_of( $name ) {
	$p = preg_split( '/[\s.\-_]+/u', trim( (string) $name ), -1, PREG_SPLIT_NO_EMPTY );
	if ( ! $p ) { return '?'; }
	return mb_strtoupper( mb_substr( $p[0], 0, 1 ) . ( count( $p ) > 1 ? mb_substr( end( $p ), 0, 1 ) : mb_substr( $p[0], 1, 1 ) ) );
}

/** Photo de profil du thème (jamais Gravatar : pas d'appel à un service externe) */
function mcv_avatar_url( $uid ) {
	return $uid && function_exists( 'mcie_avatar_url' ) ? (string) mcie_avatar_url( (int) $uid ) : '';
}

function mcv_user_brief( $uid ) {
	$u = get_userdata( (int) $uid );
	if ( ! $u ) { return array( 'id' => 0, 'name' => 'Compte supprimé', 'ini' => '?', 'av' => '' ); }
	$n = mcv_user_name( $u );
	return array( 'id' => (int) $u->ID, 'name' => $n, 'ini' => mcv_initials_of( $n ), 'av' => mcv_avatar_url( $u->ID ), 'login' => $u->user_login, 'linked' => mcv_is_linked( $u->ID ) );
}

/** Recherche dans l'annuaire (comptes WordPress, dont ceux importés du Synology) */
function mcv_search_users( $q, $limit = 20 ) {
	$q = trim( (string) $q );
	if ( strlen( $q ) < 2 ) { return array(); }
	$ids = array();
	$a   = new WP_User_Query( array( 'search' => '*' . $q . '*', 'search_columns' => array( 'user_login', 'user_email', 'display_name', 'user_nicename' ), 'number' => $limit, 'fields' => 'ID' ) );
	foreach ( (array) $a->get_results() as $id ) { $ids[ (int) $id ] = 1; }
	$b = new WP_User_Query( array( 'number' => $limit, 'fields' => 'ID', 'meta_query' => array( 'relation' => 'OR', // phpcs:ignore
		array( 'key' => 'first_name', 'value' => $q, 'compare' => 'LIKE' ),
		array( 'key' => 'last_name', 'value' => $q, 'compare' => 'LIKE' ) ) ) );
	foreach ( (array) $b->get_results() as $id ) { $ids[ (int) $id ] = 1; }
	$out = array();
	foreach ( array_slice( array_keys( $ids ), 0, $limit ) as $id ) {
		$u = get_userdata( $id );
		if ( ! $u ) { continue; }
		$o = mcv_user_brief( $id );
		$o['email'] = $u->user_email;
		$o['groups'] = array_slice( mcv_user_groups( $id ), 0, 4 );
		$out[] = $o;
	}
	usort( $out, function ( $x, $y ) { return strcasecmp( $x['name'], $y['name'] ); } );
	return $out;
}

/* ------------------------------------------------------------------ */
/* Salles                                                              */
/* ------------------------------------------------------------------ */
function mcv_new_uid() {
	global $wpdb;
	$al = 'abcdefghjkmnpqrstuvwxyz23456789';
	for ( $t = 0; $t < 20; $t++ ) {
		$s = '';
		for ( $i = 0; $i < 10; $i++ ) { $s .= $al[ random_int( 0, strlen( $al ) - 1 ) ]; }
		$uid = substr( $s, 0, 3 ) . '-' . substr( $s, 3, 4 ) . '-' . substr( $s, 7, 3 );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . mcv_t( 'rooms' ) . ' WHERE uid = %s', $uid ) ) ) { return $uid; } // phpcs:ignore
	}
	return substr( wp_generate_uuid4(), 0, 13 );
}

function mcv_valid_uid( $uid ) { return (bool) preg_match( '/^[a-z0-9][a-z0-9-]{4,30}[a-z0-9]$/', (string) $uid ); }

function mcv_room_by_uid( $uid ) {
	global $wpdb;
	if ( ! mcv_valid_uid( $uid ) ) { return null; }
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'rooms' ) . ' WHERE uid = %s', $uid ) ) ?: null; // phpcs:ignore
}

function mcv_room( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'rooms' ) . ' WHERE id = %d', (int) $id ) ) ?: null; // phpcs:ignore
}

function mcv_page_url() {
	$id = (int) get_option( 'mcv_page_id' );
	$u  = $id ? get_permalink( $id ) : '';
	return $u ? $u : home_url( '/visio/' );
}

function mcv_room_url( $uid ) {
	if ( get_option( 'permalink_structure' ) ) { return home_url( '/visio/r/' . rawurlencode( $uid ) . '/' ); }
	return add_query_arg( 'mcv_room', $uid, home_url( '/' ) );
}

function mcv_room_groups( $room ) {
	return array_values( array_filter( array_map( 'trim', explode( ',', strtolower( (string) $room->allowed_groups ) ) ) ) );
}

function mcv_invites( $room_id ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'invites' ) . ' WHERE room_id = %d ORDER BY id ASC', (int) $room_id ) ); // phpcs:ignore
}

function mcv_invite_for( $room_id, $uid ) {
	global $wpdb;
	if ( ! $uid ) { return null; }
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'invites' ) . ' WHERE room_id = %d AND user_id = %d LIMIT 1', (int) $room_id, (int) $uid ) ) ?: null; // phpcs:ignore
}

/** Remplace la liste des invités : array( array( user_id, email, name, role ) ) */
function mcv_set_invites( $room_id, $list ) {
	global $wpdb;
	$old = array();
	foreach ( mcv_invites( $room_id ) as $i ) { $old[ $i->user_id ? 'u' . $i->user_id : 'e' . strtolower( $i->email ) ] = $i; }
	$seen = array();
	foreach ( $list as $it ) {
		$uid  = (int) ( $it['user_id'] ?? 0 );
		$mail = $uid ? '' : sanitize_email( (string) ( $it['email'] ?? '' ) );
		if ( ! $uid && '' === $mail ) { continue; }
		$key = $uid ? 'u' . $uid : 'e' . strtolower( $mail );
		if ( isset( $seen[ $key ] ) ) { continue; }
		$seen[ $key ] = 1;
		$role = in_array( ( $it['role'] ?? '' ), array( 'host', 'cohost' ), true ) ? $it['role'] : 'participant';
		$name = $uid ? '' : sanitize_text_field( (string) ( $it['name'] ?? '' ) );
		if ( isset( $old[ $key ] ) ) {
			$wpdb->update( mcv_t( 'invites' ), array( 'role' => $role, 'name' => $name ), array( 'id' => $old[ $key ]->id ) ); // phpcs:ignore
		} else {
			$wpdb->insert( mcv_t( 'invites' ), array( 'room_id' => (int) $room_id, 'user_id' => $uid, 'email' => $mail, 'name' => $name, 'role' => $role, 'rsvp' => 'pending' ) ); // phpcs:ignore
		}
	}
	$gone = array();
	foreach ( $old as $key => $i ) { if ( ! isset( $seen[ $key ] ) ) { $gone[] = (int) $i->id; } }
	if ( $gone ) { $wpdb->query( 'DELETE FROM ' . mcv_t( 'invites' ) . ' WHERE id IN (' . implode( ',', $gone ) . ')' ); } // phpcs:ignore
}

/** Rôle du compte dans la salle : host | cohost | participant | '' (aucun droit particulier) */
function mcv_room_role( $room, $uid ) {
	if ( ! $uid ) { return ''; }
	if ( (int) $room->owner_id === (int) $uid || mcv_is_admin( $uid ) ) { return 'host'; }
	$room_id = $room->parent_id ? (int) $room->parent_id : (int) $room->id;
	$inv     = mcv_invite_for( $room_id, $uid );
	if ( $inv ) { return $inv->role; }
	if ( $room->parent_id ) {
		$p = mcv_room( $room->parent_id );
		if ( $p && (int) $p->owner_id === (int) $uid ) { return 'host'; }
	}
	return '';
}

/** Accès à la salle : true, ou le motif du refus (login | groupe | invitation | annulee | terminee) */
function mcv_can_access( $room, $uid ) {
	if ( 'cancelled' === $room->status ) { return 'annulee'; }
	if ( 'ended' === $room->status ) { return 'terminee'; }
	if ( ! $uid ) { return mcv_opt( 'guests' ) && $room->allow_guests ? true : 'login'; }
	if ( mcv_room_role( $room, $uid ) ) { return true; }
	$src = $room->parent_id ? mcv_room( $room->parent_id ) : $room;
	if ( ! $src ) { return 'annulee'; }
	if ( 'all' === $src->access ) { return true; }
	if ( 'groups' === $src->access && array_intersect( mcv_room_groups( $src ), mcv_user_groups( $uid ) ) ) { return true; }
	return 'groups' === $src->access ? 'groupe' : 'invitation';
}

function mcv_deny_message( $why ) {
	$m = array(
		'login'      => 'Cette réunion demande une connexion à l\'intranet.',
		'groupe'     => 'Cette réunion est réservée à certains groupes de l\'annuaire dont votre compte ne fait pas partie.',
		'invitation' => 'Cette réunion est réservée aux personnes invitées.',
		'annulee'    => 'Cette réunion a été annulée.',
		'terminee'   => 'Cette réunion est terminée.',
	);
	return $m[ $why ] ?? 'Accès refusé.';
}

/* ------------------------------------------------------------------ */
/* Participants                                                        */
/* ------------------------------------------------------------------ */
define( 'MCV_STALE', 45 ); /* secondes sans signe de vie : le participant est considéré parti */

/** Marque comme partis les participants silencieux */
function mcv_expire_parts( $room_id = 0 ) {
	global $wpdb;
	$lim = mcv_mysql( time() - MCV_STALE );
	$sql = 'UPDATE ' . mcv_t( 'parts' ) . " SET status = 'left', left_at = last_seen WHERE status IN ('in','waiting') AND last_seen < %s";
	if ( $room_id ) { $wpdb->query( $wpdb->prepare( $sql . ' AND room_id = %d', $lim, (int) $room_id ) ); } // phpcs:ignore
	else { $wpdb->query( $wpdb->prepare( $sql, $lim ) ); } // phpcs:ignore
}

function mcv_part( $room_id, $session ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'parts' ) . ' WHERE room_id = %d AND session = %s', (int) $room_id, (string) $session ) ) ?: null; // phpcs:ignore
}

function mcv_count_in( $room_id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mcv_t( 'parts' ) . " WHERE room_id = %d AND status = 'in' AND last_seen >= %s", (int) $room_id, mcv_mysql( time() - MCV_STALE ) ) ); // phpcs:ignore
}

function mcv_is_host_part( $p ) { return $p && in_array( $p->role, array( 'host', 'cohost' ), true ); }

function mcv_st( $p ) {
	$s = $p && $p->st ? json_decode( $p->st, true ) : array();
	return wp_parse_args( is_array( $s ) ? $s : array(), array( 'a' => false, 'v' => false, 'sh' => false, 'h' => false ) );
}

/** Liste des participants vue par un participant ; les personnes en salle d'attente ne sont visibles que des organisateurs */
function mcv_roster( $room, $viewer ) {
	global $wpdb;
	$host = mcv_is_host_part( $viewer );
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'parts' ) . " WHERE room_id = %d AND status IN ('in','waiting') ORDER BY id ASC", (int) $room->id ) ); // phpcs:ignore
	$out  = array();
	foreach ( $rows as $p ) {
		if ( 'waiting' === $p->status && ! $host ) { continue; }
		$e = array(
			's'   => $p->session, 'pid' => (int) $p->id, 'uid' => (int) $p->user_id, 'n' => $p->name, 'ini' => mcv_initials_of( $p->name ),
			'av'  => mcv_avatar_url( $p->user_id ), 'g' => (int) $p->guest, 'l' => (int) $p->linked, 'r' => $p->role,
			'st'  => array_intersect_key( mcv_st( $p ), array_flip( array( 'a', 'v', 'sh', 'h' ) ) ), 'w' => 'waiting' === $p->status ? 1 : 0,
		);
		if ( $host ) { $e['grp'] = $p->grp; $e['login'] = $p->login; }
		$out[] = $e;
	}
	return $out;
}

/* ------------------------------------------------------------------ */
/* Signalisation, messages, état en direct                             */
/* ------------------------------------------------------------------ */
function mcv_sig_add( $room_id, $from, $to, $type, $payload ) {
	global $wpdb;
	$wpdb->insert( mcv_t( 'signals' ), array( 'room_id' => (int) $room_id, 'from_s' => (string) $from, 'to_s' => (string) $to, 'type' => $type, 'payload' => is_string( $payload ) ? $payload : wp_json_encode( $payload ), 'created_at' => time() ) ); // phpcs:ignore
	return (int) $wpdb->insert_id;
}

/** Ordre de l'organisateur ('ctl') : à un participant, ou à tous si $to est vide */
function mcv_ctl( $room_id, $from, $to, $action, $data = array() ) {
	return mcv_sig_add( $room_id, $from, $to, 'ctl', array_merge( array( 'a' => $action ), $data ) );
}

function mcv_live_defaults( $room ) {
	return array( 'locked' => false, 'rec' => null, 'share' => $room->share, 'nounmute' => false, 'spot' => '', 'bo' => null );
}

function mcv_live( $room ) {
	$l = $room->live ? json_decode( $room->live, true ) : array();
	return array_merge( mcv_live_defaults( $room ), is_array( $l ) ? $l : array() );
}

function mcv_live_patch( $room, $patch ) {
	global $wpdb;
	$live = array_merge( mcv_live( $room ), $patch );
	$wpdb->update( mcv_t( 'rooms' ), array( 'live' => wp_json_encode( $live ), 'last_active' => mcv_now() ), array( 'id' => (int) $room->id ) ); // phpcs:ignore
	$room->live = wp_json_encode( $live );
	return $live;
}

/* ------------------------------------------------------------------ */
/* Présentation d'une salle pour l'interface                           */
/* ------------------------------------------------------------------ */
function mcv_room_json( $room, $uid = 0, $detail = false ) {
	$role   = $uid ? mcv_room_role( $room, $uid ) : '';
	$host   = in_array( $role, array( 'host', 'cohost' ), true );
	$occ    = mcv_occurrence( $room );
	$owner  = mcv_user_brief( $room->owner_id );
	$inv    = $uid ? mcv_invite_for( $room->parent_id ? $room->parent_id : $room->id, $uid ) : null;
	$o      = array(
		'id'    => (int) $room->id, 'uid' => $room->uid, 'kind' => $room->kind, 'title' => $room->title, 'description' => (string) $room->description,
		'owner' => array( 'id' => $owner['id'], 'name' => $owner['name'], 'ini' => $owner['ini'], 'av' => $owner['av'] ),
		'start' => $room->start_at ? mcv_iso( $room->start_at ) : '', 'end' => $room->end_at ? mcv_iso( $room->end_at ) : '',
		'recur' => $room->recur, 'until' => (string) $room->recur_until,
		'next'  => $occ ? array( 'start' => gmdate( 'c', $occ[0] ), 'end' => gmdate( 'c', $occ[1] ), 'past' => (bool) $occ[2] ) : null,
		'access' => $room->access, 'groups' => mcv_room_groups( $room ), 'guests' => (int) $room->allow_guests,
		'lobby' => (int) $room->lobby, 'needs_code' => '' !== $room->passcode, 'mute_entry' => (int) $room->mute_entry, 'video_off_entry' => (int) $room->video_off_entry,
		'chat' => (int) $room->chat, 'share' => $room->share, 'allow_record' => (int) $room->allow_record, 'max_p' => (int) $room->max_p,
		'status' => $room->status, 'url' => mcv_room_url( $room->uid ), 'role' => $role, 'host' => $host, 'owner_me' => (int) $room->owner_id === (int) $uid,
		'in' => mcv_count_in( $room->id ), 'rsvp' => $inv ? $inv->rsvp : '', 'parent' => (int) $room->parent_id,
	);
	if ( $host ) {
		$o['passcode'] = $room->passcode;
		$o['can_edit'] = ( (int) $room->owner_id === (int) $uid ) || mcv_is_admin( $uid ) || 'host' === $role;
		$o['invitees'] = array();
		$cnt = array( 'yes' => 0, 'no' => 0, 'maybe' => 0, 'pending' => 0 );
		foreach ( mcv_invites( $room->id ) as $i ) {
			$b = $i->user_id ? mcv_user_brief( $i->user_id ) : array( 'id' => 0, 'name' => $i->name ? $i->name : $i->email, 'ini' => mcv_initials_of( $i->name ? $i->name : $i->email ), 'av' => '' );
			$o['invitees'][] = array( 'user_id' => (int) $i->user_id, 'email' => $i->email, 'name' => $b['name'], 'ini' => $b['ini'], 'av' => $b['av'], 'role' => $i->role, 'rsvp' => $i->rsvp );
			$cnt[ $i->rsvp ] = ( $cnt[ $i->rsvp ] ?? 0 ) + 1;
		}
		$o['rsvp_counts'] = $cnt;
	}
	return $o;
}

/* ------------------------------------------------------------------ */
/* Calendrier .ics                                                     */
/* ------------------------------------------------------------------ */
function mcv_ics_text( $s ) {
	return str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '\n' ), (string) $s );
}

function mcv_ics_fold( $line ) {
	$out = '';
	while ( strlen( $line ) > 74 ) {
		$cut = 74;
		while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) { $cut--; } /* ne coupe pas un caractère UTF-8 */
		$out .= substr( $line, 0, $cut ) . "\r\n ";
		$line = substr( $line, $cut );
	}
	return $out . $line;
}

/** Fichier .ics (iCalendar) d'une salle planifiée ; $method : PUBLISH | REQUEST | CANCEL */
function mcv_ics( $room, $method = 'PUBLISH' ) {
	$occ  = mcv_occurrence( $room );
	$s    = $room->start_at ? mcv_ts( $room->start_at ) : time();
	$e    = $room->end_at ? mcv_ts( $room->end_at ) : $s + HOUR_IN_SECONDS;
	$own  = get_userdata( $room->owner_id );
	$url  = mcv_room_url( $room->uid );
	$desc = trim( $room->description . "\n\nRejoindre la réunion : " . $url . ( $room->passcode ? "\nCode d'accès : " . $room->passcode : '' ) );
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$l    = array(
		'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//INFRAMCIE//MCIE Visio ' . MCV_VERSION . '//FR', 'CALSCALE:GREGORIAN', 'METHOD:' . $method,
		'BEGIN:VEVENT', 'UID:' . $room->uid . '@' . $host, 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
		'DTSTART:' . gmdate( 'Ymd\THis\Z', $s ), 'DTEND:' . gmdate( 'Ymd\THis\Z', $e ),
		'SUMMARY:' . mcv_ics_text( $room->title ), 'DESCRIPTION:' . mcv_ics_text( $desc ), 'LOCATION:' . mcv_ics_text( $url ), 'URL:' . $url,
		'STATUS:' . ( 'cancelled' === $room->status || 'CANCEL' === $method ? 'CANCELLED' : 'CONFIRMED' ), 'SEQUENCE:' . max( 0, (int) ( mcv_ts( $room->updated_at ) - mcv_ts( $room->created_at ) ) / 60 ),
	);
	if ( $own && $own->user_email ) { $l[] = 'ORGANIZER;CN=' . mcv_ics_text( mcv_user_name( $own ) ) . ':mailto:' . $own->user_email; }
	if ( in_array( $room->recur, array( 'daily', 'weekly', 'monthly' ), true ) ) {
		$r = 'RRULE:FREQ=' . strtoupper( $room->recur );
		if ( $room->recur_until ) { $r .= ';UNTIL=' . gmdate( 'Ymd\T235959\Z', strtotime( $room->recur_until . ' UTC' ) ); }
		$l[] = $r;
	}
	$l[] = 'BEGIN:VALARM'; $l[] = 'TRIGGER:-PT' . max( 1, (int) mcv_opt( 'rappel_min' ) ) . 'M'; $l[] = 'ACTION:DISPLAY'; $l[] = 'DESCRIPTION:Réunion dans ' . max( 1, (int) mcv_opt( 'rappel_min' ) ) . ' minutes'; $l[] = 'END:VALARM';
	$l[] = 'END:VEVENT'; $l[] = 'END:VCALENDAR';
	return implode( "\r\n", array_map( 'mcv_ics_fold', $l ) ) . "\r\n";
}

/* ------------------------------------------------------------------ */
/* Listes                                                              */
/* ------------------------------------------------------------------ */
/** Salles visibles par le compte : hôte, invité, ou accès par groupe / ouvert (réunions planifiées) */
function mcv_rooms_for( $uid, $scope = 'upcoming', $limit = 60 ) {
	global $wpdb;
	$T    = mcv_t( 'rooms' );
	$rows = array();
	$base = "SELECT r.* FROM $T r WHERE r.parent_id = 0 AND r.kind <> 'instant'";
	if ( mcv_is_admin( $uid ) && 'all' === $scope ) {
		$rows = $wpdb->get_results( "SELECT * FROM $T WHERE parent_id = 0 ORDER BY COALESCE(start_at, created_at) DESC LIMIT 300" ); // phpcs:ignore
	} else {
		$inv  = $wpdb->get_col( $wpdb->prepare( 'SELECT room_id FROM ' . mcv_t( 'invites' ) . ' WHERE user_id = %d', (int) $uid ) ); // phpcs:ignore
		$inv  = array_map( 'intval', (array) $inv );
		$cond = array( 'r.owner_id = ' . (int) $uid );
		if ( $inv ) { $cond[] = 'r.id IN (' . implode( ',', $inv ) . ')'; }
		$sql  = "SELECT r.* FROM $T r WHERE r.parent_id = 0 AND ( " . implode( ' OR ', $cond ) . ' ) ORDER BY COALESCE(r.start_at, r.created_at) DESC LIMIT 300';
		$rows = $wpdb->get_results( $sql ); // phpcs:ignore
		/* réunions planifiées ouvertes à tous ou à un de mes groupes */
		$mine = array_flip( array_map( 'intval', wp_list_pluck( (array) $rows, 'id' ) ) );
		$pub  = $wpdb->get_results( "$base AND r.kind = 'scheduled' AND r.access IN ('all','groups') AND r.status = 'open' AND (r.start_at IS NOT NULL) ORDER BY r.start_at DESC LIMIT 300" ); // phpcs:ignore
		$ug   = mcv_user_groups( $uid );
		foreach ( (array) $pub as $r ) {
			if ( isset( $mine[ (int) $r->id ] ) ) { continue; }
			if ( 'groups' === $r->access && ! array_intersect( mcv_room_groups( $r ), $ug ) ) { continue; }
			$rows[] = $r;
		}
	}
	$now = time();
	$out = array();
	foreach ( (array) $rows as $r ) {
		if ( 'personal' === $r->kind ) { continue; }
		$occ = mcv_occurrence( $r );
		$past = $occ ? ( $occ[2] || 'ended' === $r->status || 'cancelled' === $r->status ) : true;
		if ( 'upcoming' === $scope && $past ) { continue; }
		if ( 'past' === $scope && ! $past ) { continue; }
		$r->_sort = $occ ? $occ[0] : mcv_ts( $r->created_at );
		$out[]    = $r;
	}
	usort( $out, function ( $a, $b ) use ( $scope ) { return 'past' === $scope ? $b->_sort <=> $a->_sort : $a->_sort <=> $b->_sort; } );
	return array_slice( $out, 0, $limit );
}

/** Salle personnelle du compte (créée au premier besoin) */
function mcv_personal_room( $uid ) {
	global $wpdb;
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mcv_t( 'rooms' ) . " WHERE owner_id = %d AND kind = 'personal' LIMIT 1", (int) $uid ) ); // phpcs:ignore
	if ( $r ) { return $r; }
	$now = mcv_now();
	$wpdb->insert( mcv_t( 'rooms' ), array( // phpcs:ignore
		'uid' => mcv_new_uid(), 'kind' => 'personal', 'title' => 'Salle de ' . mcv_user_name( $uid ), 'owner_id' => (int) $uid,
		'access' => 'all', 'allow_guests' => 0, 'lobby' => (int) mcv_opt( 'lobby_defaut' ), 'created_at' => $now, 'updated_at' => $now,
	) );
	return mcv_room( $wpdb->insert_id );
}

/** Réunions en cours que le compte peut rejoindre (au moins une personne présente) */
function mcv_live_rooms( $uid ) {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT room_id FROM ' . mcv_t( 'parts' ) . " WHERE status = 'in' AND last_seen >= %s", mcv_mysql( time() - MCV_STALE ) ) ); // phpcs:ignore
	$out = array();
	foreach ( (array) $ids as $id ) {
		$r = mcv_room( $id );
		if ( ! $r || $r->parent_id || 'open' !== $r->status ) { continue; }
		if ( true !== mcv_can_access( $r, $uid ) ) { continue; }
		if ( 'instant' === $r->kind && (int) $r->owner_id !== (int) $uid && 'all' !== $r->access && ! mcv_room_role( $r, $uid ) ) { continue; }
		$out[] = $r;
	}
	return $out;
}

/** Prochaines réunions du compte (accueil du thème) */
function mcv_upcoming_for_user( $uid = 0, $n = 3 ) {
	$uid = $uid ? $uid : get_current_user_id();
	if ( ! $uid ) { return array(); }
	$out = array();
	foreach ( array_slice( mcv_rooms_for( $uid, 'upcoming', 20 ), 0, $n ) as $r ) {
		$occ   = mcv_occurrence( $r );
		$out[] = array( 'title' => $r->title, 'start' => $occ ? $occ[0] : 0, 'end' => $occ ? $occ[1] : 0, 'url' => mcv_room_url( $r->uid ), 'owner' => mcv_user_name( $r->owner_id ) );
	}
	return $out;
}


/** Carnet de contacts : tous les comptes (WordPress + annuaire LDAP importé) et leurs groupes.
 *  Groupes : « ldap:cn » (groupes du Synology) et « role:slug » (rôles WordPress). */
function mcv_directory() {
	$c = get_transient( 'mcv_directory' );
	if ( is_array( $c ) ) { return $c; }
	$users  = array();
	$groups = array();
	$names  = function_exists( 'wp_roles' ) ? wp_roles()->get_names() : array();
	$ldap   = array();
	foreach ( mcv_known_groups() as $g ) { $ldap[ $g['cn'] ] = $g; }
	foreach ( (array) get_users( array( 'number' => 3000, 'orderby' => 'display_name' ) ) as $u ) {
		$b = mcv_user_brief( $u->ID );
		$keys = array();
		foreach ( mcv_user_groups( $u->ID ) as $cn ) {
			if ( ! isset( $ldap[ $cn ] ) ) { continue; }
			$k = 'ldap:' . $cn; $keys[] = $k;
			$groups[ $k ] = $groups[ $k ] ?? array( 'k' => $k, 'cn' => $cn, 'name' => $cn, 'desc' => $ldap[ $cn ]['desc'], 'type' => 'ldap', 'n' => 0 );
			$groups[ $k ]['n']++;
		}
		foreach ( (array) $u->roles as $role ) {
			$k = 'role:' . $role; $keys[] = $k;
			$groups[ $k ] = $groups[ $k ] ?? array( 'k' => $k, 'cn' => '', 'name' => translate_user_role( $names[ $role ] ?? $role ), 'desc' => 'Rôle WordPress', 'type' => 'role', 'n' => 0 );
			$groups[ $k ]['n']++;
		}
		if ( ! $keys ) { $keys[] = 'none'; $groups['none'] = $groups['none'] ?? array( 'k' => 'none', 'cn' => '', 'name' => 'Sans groupe', 'desc' => '', 'type' => 'none', 'n' => 0 ); $groups['none']['n']++; }
		$users[] = array( 'id' => $b['id'], 'name' => $b['name'], 'ini' => $b['ini'], 'av' => $b['av'], 'login' => $b['login'], 'email' => $u->user_email, 'g' => $keys );
	}
	/* groupes LDAP sans compte WordPress pour l'instant : listés vides */
	foreach ( $ldap as $cn => $g ) {
		$k = 'ldap:' . $cn;
		if ( ! isset( $groups[ $k ] ) ) { $groups[ $k ] = array( 'k' => $k, 'cn' => $cn, 'name' => $cn, 'desc' => $g['desc'], 'type' => 'ldap', 'n' => 0, 'total' => (int) $g['n'] ); }
		else { $groups[ $k ]['total'] = (int) $g['n']; }
	}
	uasort( $groups, function ( $a, $b ) { $o = array( 'ldap' => 0, 'role' => 1, 'none' => 2 ); return ( $o[ $a['type'] ] <=> $o[ $b['type'] ] ) ?: strcasecmp( $a['name'], $b['name'] ); } );
	$out = array( 'groups' => array_values( $groups ), 'users' => $users );
	set_transient( 'mcv_directory', $out, 5 * MINUTE_IN_SECONDS );
	return $out;
}

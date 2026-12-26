<?php
/**
 * MCIE LDAP – synchronisation WordPress ↔ serveur LDAP du Synology.
 *
 * Synology → WordPress
 *   - chaque groupe LDAP (cn=…,cn=groups,…) devient un rôle WordPress « Groupe : nom » (ldap_nom) ;
 *   - les comptes LDAP sont importés / mis à jour dans WordPress (bouton, et chaque heure) ;
 *   - l'appartenance aux groupes donne les rôles « Groupe : … » correspondants (en plus du rôle principal).
 * WordPress → Synology (comptes reliés à l'annuaire)
 *   - modification du prénom, du nom, du nom affiché, de l'e-mail, du mot de passe ;
 *   - groupes cochés dans la fiche du compte, ou rôle « Groupe : … » choisi → appartenance LDAP ;
 *   - suppression du compte → suppression dans l'annuaire (et retrait des groupes) ;
 *   - compte ajouté dans WordPress (Comptes > Ajouter) → créé aussi dans l'annuaire.
 * Le compte d'administration LDAP (Bind DN) n'est jamais modifié ni supprimé.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** La synchronisation peut-elle écrire dans l'annuaire ? */
function mciel_sync_ready() {
	return function_exists( 'mciel_can_write_password' ) && mciel_can_write_password();
}

/** Garde contre les boucles (nos propres écritures déclenchent les crochets de WordPress) */
function mciel_syncing( $on = null ) {
	static $depth = 0;
	if ( true === $on ) { $depth++; } elseif ( false === $on ) { $depth = max( 0, $depth - 1 ); }
	return $depth > 0;
}

function mciel_sync_notice( $msg, $type = 'error' ) {
	$k = 'mciel_notice_' . get_current_user_id();
	$n = (array) get_transient( $k );
	$n[] = array( $type, $msg );
	set_transient( $k, $n, 5 * MINUTE_IN_SECONDS );
}
add_action( 'admin_notices', function () {
	$k = 'mciel_notice_' . get_current_user_id();
	$n = get_transient( $k );
	if ( ! $n ) { return; }
	delete_transient( $k );
	foreach ( (array) $n as $x ) {
		echo '<div class="notice notice-' . esc_attr( $x[0] ) . ' is-dismissible"><p><strong>Annuaire LDAP :</strong> ' . esc_html( $x[1] ) . '</p></div>';
	}
} );

/* ------------------------------------------------------------------ */
/* Groupes LDAP ↔ rôles WordPress                                      */
/* ------------------------------------------------------------------ */
function mciel_role_slug( $cn ) {
	return 'ldap_' . substr( preg_replace( '/[^a-z0-9_]/', '_', strtolower( $cn ) ), 0, 50 );
}

function mciel_group_excluded( $cn ) {
	$ex = array_filter( array_map( 'trim', explode( ',', strtolower( (string) mciel_opt( 'groupes_exclus' ) ) ) ) );
	return in_array( strtolower( $cn ), $ex, true );
}

/** Groupes POSIX de l'annuaire : cn => array( dn, gid, oc[], membres uid[], membres dn[] ) */
function mciel_ldap_groups( $conn ) {
	$out = array();
	$sr  = @ldap_search( $conn, mciel_dn( 'groups_dn' ), '(|(objectClass=posixGroup)(objectClass=groupOfNames))', array( 'cn', 'gidnumber', 'objectclass', 'memberuid', 'member' ) ); // phpcs:ignore
	if ( ! $sr ) { return $out; }
	$e = ldap_get_entries( $conn, $sr );
	for ( $i = 0; $i < (int) $e['count']; $i++ ) {
		$cn = strtolower( (string) ( $e[ $i ]['cn'][0] ?? '' ) );
		if ( '' === $cn ) { continue; }
		$get = function ( $a ) use ( $e, $i ) {
			$v = array();
			for ( $j = 0; $j < (int) ( $e[ $i ][ $a ]['count'] ?? 0 ); $j++ ) { $v[] = strtolower( (string) $e[ $i ][ $a ][ $j ] ); }
			return $v;
		};
		$out[ $cn ] = array( $e[ $i ]['dn'], (int) ( $e[ $i ]['gidnumber'][0] ?? 0 ), $get( 'objectclass' ), $get( 'memberuid' ), $get( 'member' ) );
	}
	ksort( $out );
	if ( function_exists( 'mciel_apps' ) && did_action( 'init' ) ) { /* groupes d'applications présents : sert à masquer les applications non autorisées */
		$ok = array_values( array_intersect( wp_list_pluck( mciel_apps(), 'cn' ), array_keys( $out ) ) );
		if ( $ok !== get_option( 'mciel_app_groups_ok' ) ) { update_option( 'mciel_app_groups_ok', $ok, false ); }
	}
	return $out;
}

/** Crée un rôle WordPress par groupe LDAP (et retire ceux des groupes disparus). Retourne slug => cn */
function mciel_sync_roles( $groups ) {
	$map  = array();
	$wpr  = (array) get_option( 'mciel_wp_roles', array() ); /* rôles créés dans WordPress : slug => groupe */
	$back = array_flip( $wpr );
	foreach ( $groups as $cn => $g ) {
		if ( mciel_group_excluded( $cn ) ) { continue; }
		if ( isset( $back[ $cn ] ) && get_role( $back[ $cn ] ) ) { $map[ $back[ $cn ] ] = $cn; continue; } /* le rôle WordPress d'origine représente ce groupe */
		$slug = mciel_role_slug( $cn );
		$map[ $slug ] = $cn;
		if ( ! get_role( $slug ) ) { add_role( $slug, 'Groupe : ' . $cn, array( 'read' => true ) ); }
	}
	foreach ( (array) get_option( 'mciel_ldap_roles', array() ) as $slug => $cn ) {
		if ( ! isset( $map[ $slug ] ) && 0 === strpos( $slug, 'ldap_' ) ) { remove_role( $slug ); }
	}
	update_option( 'mciel_ldap_roles', $map, false );
	return $map;
}

/** Groupes dont l'utilisateur est membre */
function mciel_user_groups( $groups, $uid, $dn ) {
	$uid = strtolower( $uid );
	$dn  = strtolower( $dn );
	$out = array();
	foreach ( $groups as $cn => $g ) {
		if ( in_array( $uid, $g[3], true ) || in_array( $dn, $g[4], true ) ) { $out[] = $cn; }
	}
	return $out;
}

/**
 * 1.35.0 : groupes d'un seul compte, lus directement dans l'annuaire (une recherche filtrée sur ses
 * appartenances au lieu de la liste complète des groupes et de leurs membres). Retourne les cn, ou null
 * si la recherche échoue (l'appelant revient alors à la méthode complète).
 */
function mciel_groupes_de( $conn, $uid, $dn ) {
	$f  = '(&(|(objectClass=posixGroup)(objectClass=groupOfNames))(|(memberUid=' . ldap_escape( strtolower( $uid ), '', LDAP_ESCAPE_FILTER ) . ')(member=' . ldap_escape( $dn, '', LDAP_ESCAPE_FILTER ) . ')))';
	$sr = @ldap_search( $conn, mciel_dn( 'groups_dn' ), $f, array( 'cn' ) ); // phpcs:ignore
	if ( ! $sr ) { return null; }
	$e   = ldap_get_entries( $conn, $sr );
	$out = array();
	for ( $i = 0; $i < (int) $e['count']; $i++ ) {
		$cn = strtolower( (string) ( $e[ $i ]['cn'][0] ?? '' ) );
		if ( '' !== $cn ) { $out[] = $cn; }
	}
	sort( $out );
	return $out;
}

/** Donne au compte WordPress les rôles « Groupe : … » de ses groupes (le rôle principal est conservé) */
function mciel_apply_group_roles( $user_id, $cns ) {
	update_user_meta( $user_id, 'mciel_cns', array_values( array_map( 'strtolower', (array) $cns ) ) ); /* groupes du compte (droits sur les applications) */
	$map = (array) get_option( 'mciel_ldap_roles', array() );
	if ( ! $map || ! mciel_opt( 'groupes_roles' ) ) { return; }
	$u = new WP_User( $user_id );
	if ( ! $u->exists() ) { return; }
	mciel_syncing( true );
	foreach ( $map as $slug => $cn ) {
		$in = in_array( $cn, $cns, true );
		if ( $in && ! in_array( $slug, (array) $u->roles, true ) && get_role( $slug ) ) { $u->add_role( $slug ); }
		if ( ! $in && in_array( $slug, (array) $u->roles, true ) ) { $u->remove_role( $slug ); }
	}
	if ( ! array_diff( (array) $u->roles, array_keys( $map ) ) ) { $u->add_role( (string) mciel_opt( 'role_defaut' ) ); } /* toujours un rôle principal */
	mciel_syncing( false );
}

/** Ajoute / retire un compte d'un groupe LDAP */
function mciel_set_membership( $conn, $g, $uid, $dn, $add ) {
	/* 1.34.2 : contrôle par le thème (ex. groupe scolarite : seuls les directeurs et responsables pédagogiques donnent ces droits) */
	$cn  = preg_match( '/^cn=([^,]+),/i', (string) $g[0], $mm ) ? strtolower( $mm[1] ) : '';
	$ref = (string) apply_filters( 'mciel_membership_refus', '', $cn, $uid, (bool) $add );
	if ( '' !== $ref ) { return new WP_Error( 'mciel_droits', $ref ); }
	$mod = array( 'memberUid' => $uid );
	if ( in_array( 'groupofnames', $g[2], true ) ) { $mod['member'] = $dn; }
	if ( in_array( 'groupofuniquenames', $g[2], true ) ) { $mod['uniqueMember'] = $dn; }
	if ( $add ) {
		if ( ! @ldap_mod_add( $conn, $g[0], $mod ) && 20 !== ldap_errno( $conn ) ) { return mciel_ldap_err( $conn, 'Ajout au groupe ' . $g[0] . ' :' ); } // phpcs:ignore
	} else {
		foreach ( $mod as $k => $v ) {
			if ( ! @ldap_mod_del( $conn, $g[0], array( $k => $v ) ) && ! in_array( ldap_errno( $conn ), array( 16, 21 ), true ) ) { return mciel_ldap_err( $conn, 'Retrait du groupe ' . $g[0] . ' :' ); } // phpcs:ignore -- 16 : pas membre
		}
	}
	return true;
}

/** Identifiant et DN d'un compte WordPress relié */
function mciel_wp_ldap_ids( $user_id ) {
	$dn = (string) get_user_meta( $user_id, 'mciel_dn', true );
	if ( '' === $dn || ! preg_match( '/^uid=([^,]+),/i', $dn, $m ) ) { return null; }
	$base = mciel_base();
	if ( strtolower( substr( $dn, -strlen( $base ) ) ) !== strtolower( $base ) ) { return null; }
	if ( strtolower( $dn ) === strtolower( mciel_dn( 'admin_dn' ) ) ) { return null; } /* compte d'administration : intouchable */
	return array( strtolower( ldap_unescape_dn( $m[1] ) ), $dn );
}

function ldap_unescape_dn( $s ) {
	return preg_replace_callback( '/\\\\([0-9A-Fa-f]{2}|.)/', function ( $m ) { return 2 === strlen( $m[1] ) && ctype_xdigit( $m[1] ) ? chr( hexdec( $m[1] ) ) : $m[1]; }, $s );
}

/* ------------------------------------------------------------------ */
/* Synology → WordPress : groupes en rôles, import des comptes         */
/* ------------------------------------------------------------------ */
function mciel_import_all() {
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( false, array( $conn->get_error_message() ) ); }
	$groups = mciel_ldap_groups( $conn );
	$map    = mciel_opt( 'groupes_roles' ) ? mciel_sync_roles( $groups ) : array();
	$lines  = array( count( $groups ) . ' groupe(s) dans l\'annuaire ; ' . count( $map ) . ' rôle(s) WordPress « Groupe : … » à jour' . ( $map ? ' : ' . implode( ', ', $map ) : '' ) . '.' );
	$stats  = array( 'crees' => 0, 'maj' => 0, 'relies' => 0, 'ignores' => 0 );
	$seen   = array();
	$sr     = @ldap_search( $conn, mciel_dn( 'users_dn' ), '(objectClass=posixAccount)', array( 'uid', 'givenname', 'sn', 'displayname', 'gecos', 'mail', 'entryuuid', 'uidnumber' ) ); // phpcs:ignore
	$e      = $sr ? ldap_get_entries( $conn, $sr ) : array( 'count' => 0 );
	ldap_unbind( $conn );
	mciel_syncing( true );
	for ( $i = 0; $i < (int) $e['count']; $i++ ) {
		$x   = $e[ $i ];
		$uid = strtolower( mciel_first( $x, 'uid' ) );
		if ( '' === $uid || in_array( $uid, mciel_reserved_uids(), true ) || (int) mciel_first( $x, 'uidnumber' ) < (int) mciel_opt( 'uid_min' ) || strtolower( $x['dn'] ) === strtolower( mciel_dn( 'admin_dn' ) ) ) { continue; }
		$guid = '' !== mciel_first( $x, 'entryuuid' ) ? strtolower( mciel_first( $x, 'entryuuid' ) ) : 'dn:' . strtolower( $x['dn'] );
		$mail = is_email( mciel_first( $x, 'mail' ) ) ? strtolower( mciel_first( $x, 'mail' ) ) : '';
		$data = array( 'first_name' => mciel_first( $x, 'givenname' ), 'last_name' => mciel_first( $x, 'sn' ), 'display_name' => mciel_entry_display( $x ), 'nickname' => $uid );
		$wp   = mciel_user_by_guid( $guid );
		if ( ! $wp ) {
			$byl = get_user_by( 'login', $uid );
			if ( $byl && ! mciel_is_linked( $byl->ID ) && ! mciel_opt( 'lier_existants' ) ) { $stats['ignores']++; $lines[] = 'Ignoré : « ' . $uid . ' » existe déjà comme compte local WordPress (non relié).'; continue; }
			$wp = $byl ? $byl : null;
			if ( $byl ) { $stats['relies']++; }
		}
		if ( $wp ) {
			$upd = array_merge( $data, array( 'ID' => $wp->ID ) );
			if ( $mail && strtolower( $wp->user_email ) !== $mail && ! email_exists( $mail ) ) { $upd['user_email'] = $mail; }
			wp_update_user( $upd );
			$id = $wp->ID;
			$stats['maj']++;
		} else {
			if ( '' === $mail || email_exists( $mail ) ) { $mail = $uid . '@' . ( mciel_opt( 'domaine' ) ? mciel_opt( 'domaine' ) : wp_parse_url( home_url(), PHP_URL_HOST ) ); }
			if ( email_exists( $mail ) ) { $stats['ignores']++; $lines[] = 'Ignoré : « ' . $uid . ' » (adresse e-mail déjà utilisée par un autre compte).'; continue; }
			$id = wp_insert_user( array_merge( $data, array( 'user_login' => $uid, 'user_pass' => wp_generate_password( 32, true, true ), 'user_email' => $mail, 'role' => (string) mciel_opt( 'role_defaut' ) ) ) );
			if ( is_wp_error( $id ) ) { $stats['ignores']++; $lines[] = 'Ignoré : « ' . $uid . ' » : ' . $id->get_error_message(); continue; }
			$stats['crees']++;
		}
		update_user_meta( $id, 'mciel_guid', $guid );
		update_user_meta( $id, 'mciel_dn', $x['dn'] );
		$seen[ $id ] = true;
		mciel_apply_group_roles( $id, mciel_user_groups( $groups, $uid, $x['dn'] ) );
	}
	mciel_syncing( false );
	/* Comptes reliés dont l'entrée a disparu de l'annuaire : signalés (jamais supprimés automatiquement) */
	$gone = array();
	foreach ( get_users( array( 'meta_key' => 'mciel_dn', 'fields' => array( 'ID', 'user_login' ) ) ) as $u ) { // phpcs:ignore
		if ( ! isset( $seen[ $u->ID ] ) && 0 === stripos( (string) get_user_meta( $u->ID, 'mciel_dn', true ), 'uid=' ) && false !== stripos( (string) get_user_meta( $u->ID, 'mciel_dn', true ), mciel_dn( 'users_dn' ) ) ) { $gone[] = $u->user_login; }
	}
	array_unshift( $lines, sprintf( 'Comptes : %d créé(s), %d mis à jour (dont %d relié(s)), %d ignoré(s).', $stats['crees'], $stats['maj'], $stats['relies'], $stats['ignores'] ) );
	if ( $gone ) { $lines[] = 'Absents de l\'annuaire (à vérifier, non supprimés) : ' . implode( ', ', array_slice( $gone, 0, 30 ) ) . ( count( $gone ) > 30 ? '…' : '' ) . '.'; }
	update_option( 'mciel_derniere_synchro', array( 'le' => time(), 'lignes' => $lines ), false );
	return array( true, $lines );
}

/* Chaque heure */
add_action( 'mciel_cron_sync', function () {
	if ( mciel_sync_ready() && mciel_opt( 'import_auto' ) ) { mciel_import_all(); if ( function_exists( 'mciel_read_policy' ) ) { mciel_read_policy(); } }
} );
add_action( 'init', function () {
	$on = mciel_opt( 'import_auto' ) && mciel_is_syno();
	$at = wp_next_scheduled( 'mciel_cron_sync' );
	if ( $on && ! $at ) { wp_schedule_event( time() + 300, 'hourly', 'mciel_cron_sync' ); }
	if ( ! $on && $at ) { wp_clear_scheduled_hook( 'mciel_cron_sync' ); }
} );

/* ------------------------------------------------------------------ */
/* WordPress → Synology                                                */
/* ------------------------------------------------------------------ */
function mciel_push_on() {
	return mciel_sync_ready() && mciel_opt( 'sync_wp' ) && ! mciel_syncing();
}

/* Fiche du compte : groupes de l'annuaire */
add_action( 'show_user_profile', 'mciel_groups_box', 20 );
add_action( 'edit_user_profile', 'mciel_groups_box', 20 );
function mciel_groups_box( $u ) {
	if ( ! mciel_sync_ready() || ! mciel_opt( 'sync_wp' ) || ! current_user_can( 'promote_users' ) ) { return; }
	$ids = mciel_wp_ldap_ids( $u->ID );
	if ( ! $ids ) { return; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { echo '<p class="description">Annuaire injoignable : ' . esc_html( $conn->get_error_message() ) . '</p>'; return; }
	$groups = mciel_ldap_groups( $conn );
	ldap_unbind( $conn );
	$mine = mciel_user_groups( $groups, $ids[0], $ids[1] );
	echo '<h3>Groupes de l\'annuaire (Synology)</h3><table class="form-table" role="presentation"><tr><th>Membre de</th><td><input type="hidden" name="mciel_groups_sent" value="1">';
	wp_nonce_field( 'mciel_groups_' . $u->ID, '_mciel_groups' );
	echo '<fieldset style="columns:3 220px">';
	foreach ( $groups as $cn => $g ) {
		$lock = strtolower( $cn ) === strtolower( (string) mciel_opt( 'groupe_principal' ) );
		echo '<label style="display:block;margin:0 0 6px"><input type="checkbox" name="mciel_groups[]" value="' . esc_attr( $cn ) . '"' . checked( in_array( $cn, $mine, true ), true, false ) . disabled( $lock, true, false ) . '> ' . esc_html( $cn ) . ( $lock ? ' <em>(groupe principal)</em>' : '' ) . '</label>';
	}
	echo '</fieldset><p class="description">Les cases cochées sont enregistrées sur le serveur LDAP du Synology (droits des applications et des dossiers partagés) et donnent les rôles « Groupe : … » sur le site.</p></td></tr></table>';
}

function mciel_save_groups( $user_id ) {
	if ( empty( $_POST['mciel_groups_sent'] ) || ! mciel_push_on() || ! current_user_can( 'promote_users' ) ) { return; } // phpcs:ignore
	if ( ! isset( $_POST['_mciel_groups'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_mciel_groups'] ) ), 'mciel_groups_' . $user_id ) ) { return; }
	$ids = mciel_wp_ldap_ids( $user_id );
	if ( ! $ids ) { return; }
	$want = array_map( 'strtolower', array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['mciel_groups'] ?? array() ) ) ); // phpcs:ignore
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { mciel_sync_notice( $conn->get_error_message() ); return; }
	$groups = mciel_ldap_groups( $conn );
	$have   = mciel_user_groups( $groups, $ids[0], $ids[1] );
	$prim   = strtolower( (string) mciel_opt( 'groupe_principal' ) );
	$errs   = 0;
	foreach ( $groups as $cn => $g ) {
		if ( $cn === $prim ) { continue; }
		$w = in_array( $cn, $want, true );
		$h = in_array( $cn, $have, true );
		if ( $w !== $h ) { $r = mciel_set_membership( $conn, $g, $ids[0], $ids[1], $w ); if ( is_wp_error( $r ) ) { $errs++; } }
	}
	$groups = mciel_ldap_groups( $conn );
	ldap_unbind( $conn );
	mciel_apply_group_roles( $user_id, mciel_user_groups( $groups, $ids[0], $ids[1] ) );
	mciel_sync_notice( $errs ? $errs . ' modification(s) de groupe refusée(s) par l\'annuaire (voir le journal PHP).' : 'Groupes enregistrés sur le Synology.', $errs ? 'error' : 'success' );
}
add_action( 'edit_user_profile_update', 'mciel_save_groups', 20 );
add_action( 'personal_options_update', 'mciel_save_groups', 20 );

/* Rôle « Groupe : … » choisi dans la liste des rôles → appartenance au groupe LDAP */
/**
 * Groupes protégés du Synology (ex. administrators = administrateurs de DSM) : un rôle WordPress relié
 * à l'un d'eux se donne et se retire depuis le Synology uniquement. Donner le rôle dans WordPress
 * n'ajoute jamais un compte à ces groupes (pas d'élévation de droits sur le NAS depuis le site).
 */
function mciel_group_protected( $cn ) {
	return in_array( strtolower( (string) $cn ), (array) apply_filters( 'mciel_groupes_proteges', array( 'administrators', 'admin', 'administrateurs' ) ), true );
}

function mciel_role_to_group( $user_id, $roles ) {
	if ( ! mciel_push_on() ) { return; }
	$map = (array) get_option( 'mciel_ldap_roles', array() );
	$add = array_values( array_filter( array_intersect_key( $map, array_flip( (array) $roles ) ), function ( $cn ) { return ! mciel_group_protected( $cn ); } ) );
	if ( ! $map ) { return; }
	$ids = mciel_wp_ldap_ids( $user_id );
	if ( ! $ids ) { return; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { mciel_sync_notice( $conn->get_error_message() ); return; }
	$groups = mciel_ldap_groups( $conn );
	foreach ( $add as $cn ) {
		if ( isset( $groups[ $cn ] ) ) { mciel_set_membership( $conn, $groups[ $cn ], $ids[0], $ids[1], true ); }
	}
	$groups = mciel_ldap_groups( $conn );
	ldap_unbind( $conn );
	mciel_apply_group_roles( $user_id, mciel_user_groups( $groups, $ids[0], $ids[1] ) ); /* set_role efface les autres rôles « Groupe » : on les remet */
}
add_action( 'set_user_role', function ( $user_id, $role ) { mciel_role_to_group( $user_id, array( $role ) ); }, 20, 2 );
add_action( 'add_user_role', function ( $user_id, $role ) { mciel_role_to_group( $user_id, array( $role ) ); }, 20, 2 );
add_action( 'remove_user_role', function ( $user_id, $role ) {
	if ( ! mciel_push_on() ) { return; }
	$map = (array) get_option( 'mciel_ldap_roles', array() );
	if ( ! isset( $map[ $role ] ) || ! empty( $_POST['mciel_groups_sent'] ) || mciel_group_protected( $map[ $role ] ) ) { return; } // phpcs:ignore -- la fiche gère elle-même
	$ids = mciel_wp_ldap_ids( $user_id );
	if ( ! $ids ) { return; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return; }
	$groups = mciel_ldap_groups( $conn );
	if ( isset( $groups[ $map[ $role ] ] ) && strtolower( $map[ $role ] ) !== strtolower( (string) mciel_opt( 'groupe_principal' ) ) ) { mciel_set_membership( $conn, $groups[ $map[ $role ] ], $ids[0], $ids[1], false ); }
	ldap_unbind( $conn );
}, 20, 2 );

/* Prénom, nom, nom affiché, e-mail modifiés dans WordPress → annuaire */
add_action( 'profile_update', function ( $user_id, $old ) {
	if ( ! mciel_push_on() ) { return; }
	$ids = mciel_wp_ldap_ids( $user_id );
	if ( ! $ids ) { return; }
	$u    = get_userdata( $user_id );
	$mods = array();
	$fn   = trim( (string) $u->first_name );
	$ln   = trim( (string) $u->last_name );
	if ( '' !== $fn ) { $mods['givenName'] = $fn; }
	if ( '' !== $ln ) { $mods['sn'] = $ln; }
	if ( '' !== trim( (string) $u->display_name ) ) { $mods['displayName'] = $u->display_name; $mods['gecos'] = mciel_ascii( $u->display_name ); }
	if ( is_email( $u->user_email ) && false === strpos( $u->user_email, '+ad@' ) ) { $mods['mail'] = strtolower( $u->user_email ); }
	if ( ! $mods ) { return; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { mciel_sync_notice( 'modifications non envoyées : ' . $conn->get_error_message() ); return; }
	if ( ! @ldap_mod_replace( $conn, $ids[1], $mods ) ) { mciel_sync_notice( 'modification refusée pour ' . $ids[0] . ' : ' . ldap_error( $conn ) ); } // phpcs:ignore
	ldap_unbind( $conn );
}, 20, 2 );

/* Mot de passe saisi dans la fiche du compte : règles de l'annuaire puis écriture sur le Synology */
add_filter( 'show_password_fields', function ( $show, $profile_user = null ) {
	return ( $profile_user && mciel_is_linked( $profile_user->ID ) && mciel_push_on() ) ? true : $show;
}, 20, 2 );

add_action( 'user_profile_update_errors', function ( $errors, $update, $user ) {
	if ( ! mciel_push_on() || empty( $user->user_pass ) ) { return; }
	/* Modification d'un compte relié */
	if ( $update && ! empty( $user->ID ) && mciel_is_linked( $user->ID ) ) {
		$wpu = get_userdata( $user->ID );
		$chk = mciel_check_password( (string) $user->user_pass, $wpu->user_login, array( 'prenom' => $wpu->first_name, 'nom' => $wpu->last_name ) );
		if ( is_wp_error( $chk ) ) { $errors->add( 'mciel_mdp', $chk->get_error_message() ); return; }
		$r = mciel_ldap_set_password( $wpu, (string) $user->user_pass );
		if ( is_wp_error( $r ) ) { $errors->add( 'mciel_mdp', $r->get_error_message() ); }
		return;
	}
	/* Nouveau compte (Comptes > Ajouter) : vérifier qu'il pourra être créé dans l'annuaire */
	if ( ! $update && mciel_opt( 'sync_creer' ) && ! empty( $_POST['mciel_creer_ldap'] ) ) { // phpcs:ignore
		$login = strtolower( (string) $user->user_login );
		if ( ! preg_match( '/^[a-z][a-z0-9._-]{2,31}$/', $login ) || preg_match( '/[._-]$/', $login ) || in_array( $login, mciel_reserved_uids(), true ) ) {
			$errors->add( 'mciel_uid', 'Pour créer aussi le compte sur le Synology, l\'identifiant doit faire 3 à 32 caractères en minuscules (lettres, chiffres, point, tiret), commencer par une lettre, et ne pas être un nom réservé. Ex. : prenom.nom' );
			return;
		}
		$chk = mciel_check_password( (string) $user->user_pass, $login, array( 'prenom' => $user->first_name ?? '', 'nom' => $user->last_name ?? '' ) );
		if ( is_wp_error( $chk ) ) { $errors->add( 'mciel_mdp', $chk->get_error_message() ); return; }
		$GLOBALS['mciel_new_pass'] = (string) $user->user_pass; /* utilisé juste après par user_register */
	}
}, 20, 3 );

/* Case « Créer aussi sur le Synology » dans Comptes > Ajouter */
add_action( 'user_new_form', function ( $ctx ) {
	if ( 'add-new-user' !== $ctx || ! mciel_sync_ready() || ! mciel_opt( 'sync_creer' ) ) { return; }
	echo '<table class="form-table" role="presentation"><tr><th scope="row">Annuaire LDAP</th><td><label><input type="checkbox" name="mciel_creer_ldap" value="1" checked> Créer aussi ce compte sur le serveur LDAP du Synology (même identifiant et même mot de passe)</label>'
		. '<p class="description">Identifiant en minuscules (ex. prenom.nom). Le rôle « Groupe : … » choisi ajoute le compte au groupe correspondant.</p></td></tr></table>';
} );

add_action( 'user_register', function ( $user_id ) {
	if ( empty( $GLOBALS['mciel_new_pass'] ) || ! mciel_push_on() ) { return; }
	$pass = (string) $GLOBALS['mciel_new_pass'];
	unset( $GLOBALS['mciel_new_pass'] );
	$u = get_userdata( $user_id );
	mciel_syncing( true );
	$res = mciel_provision_signup( array(
		'prenom' => $u->first_name, 'nom' => $u->last_name, 'email' => $u->user_email, 'login' => $u->user_login, 'profil' => '',
	), $pass, array( 'link_user' => (int) $user_id, 'no_check' => true ) );
	mciel_syncing( false );
	if ( is_wp_error( $res ) ) { mciel_sync_notice( 'compte WordPress créé, mais pas sur le Synology : ' . $res->get_error_message() ); return; }
	mciel_role_to_group( $user_id, (array) $u->roles );
	mciel_sync_notice( 'compte « ' . $res['uid'] . ' » créé aussi sur le Synology.', 'success' );
}, 20 );

/* Suppression du compte WordPress → suppression dans l'annuaire */
add_action( 'delete_user', function ( $user_id ) {
	if ( ! mciel_push_on() || ! mciel_opt( 'sync_suppr' ) ) { return; }
	$ids = mciel_wp_ldap_ids( $user_id );
	if ( ! $ids ) { return; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { mciel_sync_notice( 'compte non supprimé du Synology : ' . $conn->get_error_message() ); return; }
	foreach ( mciel_ldap_groups( $conn ) as $cn => $g ) {
		if ( in_array( $ids[0], $g[3], true ) || in_array( strtolower( $ids[1] ), $g[4], true ) ) { mciel_set_membership( $conn, $g, $ids[0], $ids[1], false ); }
	}
	if ( @ldap_delete( $conn, $ids[1] ) ) { // phpcs:ignore
		mciel_sync_notice( 'compte « ' . $ids[0] . ' » supprimé aussi du Synology.', 'success' );
	} else {
		mciel_sync_notice( 'suppression de « ' . $ids[0] . ' » refusée par l\'annuaire : ' . ldap_error( $conn ) );
	}
	ldap_unbind( $conn );
} );

/* Groupe créé par l'extension → rôle WordPress tout de suite */
add_action( 'mciel_group_created', function ( $cn ) {
	if ( ! mciel_opt( 'groupes_roles' ) || mciel_group_excluded( $cn ) || in_array( strtolower( $cn ), (array) get_option( 'mciel_wp_roles', array() ), true ) ) { return; }
	$slug = mciel_role_slug( $cn );
	if ( ! get_role( $slug ) ) { add_role( $slug, 'Groupe : ' . $cn, array( 'read' => true ) ); }
	$map          = (array) get_option( 'mciel_ldap_roles', array() );
	$map[ $slug ] = strtolower( $cn );
	update_option( 'mciel_ldap_roles', $map, false );
} );

/* ------------------------------------------------------------------ */
/* Rôle créé dans WordPress → groupe LDAP sur le Synology              */
/* ------------------------------------------------------------------ */
function mciel_role_group_cn( $slug ) {
	$cn = trim( preg_replace( '/[^a-z0-9._-]+/', '-', strtolower( remove_accents( (string) $slug ) ) ), '-._' );
	return substr( $cn, 0, 64 );
}

function mciel_role_ignored( $slug ) {
	$ign = array_filter( array_map( 'trim', explode( ',', strtolower( (string) mciel_opt( 'roles_ignores' ) ) ) ) );
	return 0 === strpos( $slug, 'ldap_' ) || in_array( strtolower( $slug ), $ign, true );
}

/** Crée (ou associe) le groupe LDAP d'un rôle WordPress. true ou WP_Error */
function mciel_group_for_role( $slug, $name = '' ) {
	if ( mciel_role_ignored( $slug ) ) { return true; }
	$wpr = (array) get_option( 'mciel_wp_roles', array() );
	if ( isset( $wpr[ $slug ] ) ) { return true; }
	$cn = mciel_role_group_cn( $slug );
	if ( ! mciel_valid_group_name( $cn ) ) { return new WP_Error( 'mciel_grp', 'Nom de groupe impossible pour le rôle « ' . $slug . ' ».' ); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return $conn; }
	$wpr[ $slug ] = $cn;
	update_option( 'mciel_wp_roles', $wpr, false ); /* avant la création : pas de rôle « Groupe : » en double */
	$g = mciel_group( $conn, $cn );
	if ( ! $g ) {
		$g = mciel_create_group( $conn, $cn, 'Rôle WordPress : ' . ( '' !== $name ? $name : $slug ) );
		if ( is_wp_error( $g ) ) { unset( $wpr[ $slug ] ); update_option( 'mciel_wp_roles', $wpr, false ); ldap_unbind( $conn ); return $g; }
	}
	ldap_unbind( $conn );
	$map          = (array) get_option( 'mciel_ldap_roles', array() );
	$map[ $slug ] = $cn;
	update_option( 'mciel_ldap_roles', $map, false );
	return true;
}

/* Détecte les rôles ajoutés (par cet écran ou par une autre extension, ex. User Role Editor) */
add_action( 'init', function () {
	global $wpdb;
	add_action( 'update_option_' . $wpdb->prefix . 'user_roles', function ( $old, $new ) {
		if ( ! mciel_opt( 'roles_groupes' ) || ! mciel_sync_ready() || mciel_syncing() ) { return; }
		$added   = array_diff( array_keys( (array) $new ), array_keys( (array) $old ) );
		$removed = array_diff( array_keys( (array) $old ), array_keys( (array) $new ) );
		foreach ( $added as $slug ) {
			$r = mciel_group_for_role( $slug, (string) ( $new[ $slug ]['name'] ?? '' ) );
			if ( is_wp_error( $r ) ) { mciel_sync_notice( 'groupe du rôle « ' . $slug . ' » non créé : ' . $r->get_error_message() ); }
			elseif ( ! mciel_role_ignored( $slug ) ) { mciel_sync_notice( 'groupe « ' . mciel_role_group_cn( $slug ) . ' » créé sur le Synology pour le rôle « ' . $slug . ' ».', 'success' ); }
		}
		if ( $removed ) { /* rôle supprimé : le lien est retiré, le groupe LDAP est conservé */
			$wpr = (array) get_option( 'mciel_wp_roles', array() );
			$map = (array) get_option( 'mciel_ldap_roles', array() );
			foreach ( $removed as $slug ) { unset( $wpr[ $slug ] ); if ( 0 !== strpos( $slug, 'ldap_' ) ) { unset( $map[ $slug ] ); } }
			update_option( 'mciel_wp_roles', $wpr, false );
			update_option( 'mciel_ldap_roles', $map, false );
		}
	}, 10, 2 );
} );

/** Crée un rôle depuis les réglages (le groupe LDAP suit via le crochet ci-dessus) */
function mciel_admin_create_role( $name, $copy ) {
	$name = trim( sanitize_text_field( $name ) );
	if ( '' === $name ) { return array( false, array( 'Donnez un nom au rôle.' ) ); }
	$slug = sanitize_key( str_replace( array( ' ', '-' ), '_', remove_accents( $name ) ) );
	if ( '' === $slug || get_role( $slug ) ) { return array( false, array( 'Un rôle « ' . $slug . ' » existe déjà.' ) ); }
	$src  = get_role( $copy );
	$caps = $src ? $src->capabilities : array( 'read' => true );
	unset( $caps['manage_options'], $caps['promote_users'], $caps['edit_users'], $caps['delete_users'], $caps['create_users'], $caps['install_plugins'], $caps['activate_plugins'], $caps['edit_plugins'], $caps['edit_themes'], $caps['switch_themes'], $caps['update_core'] );
	add_role( $slug, $name, $caps );
	$cn = mciel_role_group_cn( $slug );
	$ok = isset( ( (array) get_option( 'mciel_wp_roles', array() ) )[ $slug ] );
	return array( true, array( 'Rôle « ' . $name . ' » (' . $slug . ') créé avec les droits de « ' . ( $src ? $copy : 'lecture' ) . ' ».', $ok ? 'Groupe « ' . $cn . ' » créé ou associé sur le Synology.' : 'Le groupe LDAP n\'a pas été créé (synchronisation désactivée ou annuaire injoignable).' ) );
}

/** Rôles existants sans groupe → groupes */
function mciel_groups_for_existing_roles() {
	$lines = array();
	foreach ( wp_roles()->roles as $slug => $r ) {
		if ( mciel_role_ignored( $slug ) ) { continue; }
		$had = isset( ( (array) get_option( 'mciel_wp_roles', array() ) )[ $slug ] );
		$res = mciel_group_for_role( $slug, (string) ( $r['name'] ?? '' ) );
		$lines[] = 'Rôle « ' . $slug . ' » → groupe « ' . mciel_role_group_cn( $slug ) . ' » : ' . ( is_wp_error( $res ) ? 'ÉCHEC – ' . $res->get_error_message() : ( $had ? 'déjà associé.' : 'créé ou associé.' ) );
	}
	return array( true, $lines ? $lines : array( 'Aucun rôle à traiter (les rôles standard et « Groupe : … » sont ignorés).' ) );
}

/* ------------------------------------------------------------------ */
/* Rôles des applications (MCIE Assistance, MCIE Kanban) ↔ groupes     */
/* ------------------------------------------------------------------ */
/**
 * Relie un rôle WordPress à un groupe du Synology (créé s'il n'existe pas).
 * Ensuite : donner/retirer le rôle ajoute/retire le compte du groupe, et l'appartenance
 * au groupe donne/retire le rôle (connexion, import horaire).
 * À appeler AVANT add_role() pour éviter la création automatique d'un groupe au nom du rôle.
 * @return true|WP_Error
 */
function mciel_link_role_group( $slug, $cn, $label = '' ) {
	$slug = sanitize_key( $slug );
	$cn   = strtolower( trim( (string) $cn ) );
	if ( '' === $slug || ! preg_match( '/^[a-z0-9][a-z0-9._-]{1,63}$/', $cn ) ) { return new WP_Error( 'mciel_grp', 'Nom de groupe invalide : « ' . $cn . ' » (lettres minuscules, chiffres, point, tiret).' ); }
	$wpr = (array) get_option( 'mciel_wp_roles', array() );
	$map = (array) get_option( 'mciel_ldap_roles', array() );
	/* lien mémorisé tout de suite (même si l'annuaire est injoignable) */
	$wpr[ $slug ] = $cn;
	$map[ $slug ] = $cn;
	update_option( 'mciel_wp_roles', $wpr, false );
	update_option( 'mciel_ldap_roles', $map, false );
	if ( ! mciel_sync_ready() ) { return new WP_Error( 'mciel_off', 'Lien enregistré ; le groupe sera créé quand la synchronisation avec le Synology sera active.' ); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return $conn; }
	mciel_syncing( true );
	$g = mciel_group( $conn, $cn );
	if ( ! $g && ! mciel_valid_group_name( $cn ) ) { mciel_syncing( false ); ldap_unbind( $conn ); return new WP_Error( 'mciel_grp', 'Le groupe système « ' . $cn . ' » est introuvable sur le Synology (il n\'est jamais créé par le site).' ); }
	if ( ! $g ) { $g = mciel_create_group( $conn, $cn, '' !== $label ? $label : 'Rôle WordPress : ' . $slug ); }
	mciel_syncing( false );
	if ( is_wp_error( $g ) ) { ldap_unbind( $conn ); return $g; }
	/* comptes qui ont déjà le rôle → membres du groupe (jamais pour un groupe protégé) */
	$groups = mciel_ldap_groups( $conn );
	if ( isset( $groups[ $cn ] ) && ! mciel_group_protected( $cn ) ) {
		foreach ( get_users( array( 'role' => $slug, 'fields' => 'ID' ) ) as $uid ) {
			$ids = mciel_wp_ldap_ids( (int) $uid );
			if ( $ids && ! in_array( $ids[0], $groups[ $cn ][3], true ) ) { mciel_set_membership( $conn, $groups[ $cn ], $ids[0], $ids[1], true ); }
		}
	}
	ldap_unbind( $conn );
	return true;
}

/** Groupe relié à un rôle ('' si aucun) */
function mciel_role_group( $slug ) {
	$map = (array) get_option( 'mciel_ldap_roles', array() );
	return isset( $map[ $slug ] ) ? (string) $map[ $slug ] : '';
}

/** Nombre de membres d'un groupe du Synology (null si inconnu) */
function mciel_group_size( $cn ) {
	static $groups = null;
	if ( null === $groups ) {
		$groups = array();
		if ( mciel_sync_ready() ) {
			$c = mciel_connect( true );
			if ( ! is_wp_error( $c ) ) { $groups = mciel_ldap_groups( $c ); ldap_unbind( $c ); }
		}
	}
	return isset( $groups[ $cn ] ) ? count( $groups[ $cn ][3] ) : null;
}

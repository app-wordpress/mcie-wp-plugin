<?php
/**
 * Niveaux exclusifs (MCIE Assistance 1.22) :
 * un technicien de niveau 2 (Administrateur Comptes et applications) n'est NI administrateur WordPress,
 * NI niveau 3. Un compte n'a qu'un seul niveau de support.
 *
 *  - Le rôle « niveau 2 » n'a que ses droits : Assistance, base de connaissances N1-N2, Comptes et applications.
 *    Les droits en trop (extensions, thèmes, réglages…) laissés par d'anciennes versions sont retirés.
 *  - Donner le niveau 2 retire : Administrateur (WordPress), niveau 3, Administrateur WordPress (mcie_dev_web),
 *    niveau 1, et les groupes admins-wordpress / support-n3 / support-n1 du Synology.
 *  - Donner le niveau 3 ou l'administration WordPress retire le niveau 2 (et le niveau 1).
 *  - Nettoyage de tous les comptes existants une fois (et chaque nuit, après les niveaux automatiques).
 *
 * Un compte Administrateur (WordPress) n'est jamais rétrogradé automatiquement : on lui retire le niveau 2.
 * Comptes jamais rétrogradés : le compte connecté qui fait l'action, l'adresse d'administration du site,
 * les administrateurs du NAS (groupe protégé du Synology) et le compte d'administration de l'annuaire.
 * Pour eux, c'est le niveau 2 qui est retiré.
 *
 * @package mcie-assistance
 */

defined( 'ABSPATH' ) || exit;

/** Rôles et groupes incompatibles avec le niveau 2 */
function mciea_n2_interdits_roles() { return array( 'administrator', 'mciea_tech_n3', 'mcie_dev_web', 'mciea_tech_n1' ); }
function mciea_n2_interdits_groupes() { return array_merge( mciea_groupes_n3(), array( 'support-n1' ) ); }
/** Groupes du niveau 3 (1.25.0) : support-n3-systeme (système et réseau Synology), support-n3-wordpress (administrateurs WordPress) + anciens noms */
function mciea_groupes_n3() { return array( 'support-n3-systeme', 'support-n3-wordpress', 'support-n3', 'admins-wordpress', 'developpeur-web' ); }
function mciea_n3_roles() { return array( 'administrator', 'mciea_tech_n3', 'mcie_dev_web' ); }

/** Compte à ne jamais retirer de l'administration WordPress */
function mciea_n2_intouchable( $u ) {
	if ( ! $u ) { return true; }
	if ( (int) get_current_user_id() === (int) $u->ID && ! wp_doing_cron() ) { return true; }
	if ( strtolower( (string) get_option( 'admin_email' ) ) === strtolower( (string) $u->user_email ) ) { return true; }
	$cns = array_map( 'strtolower', (array) get_user_meta( $u->ID, 'mciel_cns', true ) );
	if ( array_intersect( array( 'administrators', 'administrateurs', 'admin' ), $cns ) ) { return true; }
	if ( function_exists( 'mciel_dn' ) ) {
		$dn = strtolower( (string) get_user_meta( $u->ID, 'mciel_dn', true ) );
		if ( '' !== $dn && strtolower( (string) mciel_dn( 'admin_dn' ) ) === $dn ) { return true; }
	}
	return false;
}

/** Droits d'administration WordPress / niveau 3 interdits au niveau 2 */
function mciea_n2_caps_interdites() {
	return array( 'manage_options', 'install_plugins', 'activate_plugins', 'update_plugins', 'delete_plugins', 'edit_plugins',
		'install_themes', 'switch_themes', 'update_themes', 'delete_themes', 'edit_themes', 'edit_theme_options', 'customize',
		'update_core', 'edit_files', 'unfiltered_html', 'unfiltered_upload', 'import', 'export', 'promote_users', 'edit_users',
		'delete_users', 'create_users', 'remove_users', 'manage_network', 'mcie_dev_web', 'mciea_kb_niveau_3', 'administrator' );
}

/** Droits du rôle niveau 2 : ceux prévus, sans aucun droit d'administration WordPress */
function mciea_n2_droits_exacts() {
	$r = get_role( 'mciea_tech_n2' );
	if ( ! $r ) { return array(); }
	$out = array();
	foreach ( mciea_n2_caps_interdites() as $cap ) { if ( isset( $r->capabilities[ $cap ] ) ) { $r->remove_cap( $cap ); $out[] = $cap; } }
	if ( function_exists( 'mciea_role_caps' ) ) { foreach ( mciea_role_caps( 'mciea_tech_n2' ) as $cap => $on ) { if ( $on && empty( $r->capabilities[ $cap ] ) ) { $r->add_cap( $cap ); } } }
	return $out;
}

/* Le droit n'est jamais accordé à un compte de niveau 2 sans le rôle correspondant (filtre de sécurité) */
add_filter( 'user_has_cap', function ( $all, $caps, $args, $user ) {
	if ( ! $user || ! in_array( 'mciea_tech_n2', (array) $user->roles, true ) || array_intersect( mciea_n3_roles(), (array) $user->roles ) ) { return $all; }
	foreach ( mciea_n2_caps_interdites() as $cap ) { unset( $all[ $cap ] ); }
	return $all;
}, 999, 4 );

/** Retire un compte des groupes LDAP donnés (Synology) */
function mciea_n2_retirer_groupes( $u, $cns_a_retirer ) {
	$cns = array_map( 'strtolower', (array) get_user_meta( $u->ID, 'mciel_cns', true ) );
	$cibles = array_values( array_intersect( $cns_a_retirer, $cns ) );
	if ( ! $cibles || ! function_exists( 'mciel_connect' ) || ! function_exists( 'mciel_set_membership' ) ) { return array(); }
	$dn = (string) get_user_meta( $u->ID, 'mciel_dn', true );
	if ( '' === $dn ) { return array(); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array(); }
	$groups = mciel_ldap_groups( $conn );
	$fait   = array();
	foreach ( $cibles as $cn ) {
		if ( isset( $groups[ $cn ] ) && ! is_wp_error( mciel_set_membership( $conn, $groups[ $cn ], $u->user_login, $dn, false ) ) ) { $fait[] = $cn; }
	}
	update_user_meta( $u->ID, 'mciel_cns', array_values( array_diff( $cns, $fait ) ) );
	ldap_unbind( $conn );
	return $fait;
}

/**
 * Applique la règle à un compte. $gagnant : 'n2' (le niveau 2 l'emporte) ou 'n3' (niveau 3 / administrateur l'emporte).
 * Retourne la liste des changements.
 */
function mciea_n2_appliquer( $user_id, $gagnant = 'n2' ) {
	static $encours = array();
	if ( isset( $encours[ $user_id ] ) ) { return array(); }
	$u = get_userdata( $user_id );
	if ( ! $u ) { return array(); }
	$cns   = array_map( 'strtolower', (array) get_user_meta( $user_id, 'mciel_cns', true ) );
	$a_n2  = in_array( 'mciea_tech_n2', (array) $u->roles, true ) || in_array( 'support-n2', $cns, true );
	$a_n3  = array_intersect( mciea_n3_roles(), (array) $u->roles ) || array_intersect( mciea_groupes_n3(), $cns );
	if ( ! $a_n2 ) { return array(); }
	$encours[ $user_id ] = 1;
	$chg = array();
	/* Un administrateur WordPress n'est jamais rétrogradé automatiquement : c'est le niveau 2 qui part */
	$admin = in_array( 'administrator', (array) $u->roles, true ) || ( function_exists( 'mciel_est_admin_complet' ) && mciel_est_admin_complet( $u ) );
	if ( $admin || ( $a_n3 && ( 'n3' === $gagnant || mciea_n2_intouchable( $u ) ) ) ) {
		/* Le niveau 3 / administrateur l'emporte : niveau 2 retiré */
		if ( in_array( 'mciea_tech_n2', (array) $u->roles, true ) ) { $u->remove_role( 'mciea_tech_n2' ); }
		$chg = array_merge( $chg, array( 'niveau 2 retiré' ), mciea_n2_retirer_groupes( $u, array( 'support-n2' ) ) );
	} else {
		/* Le niveau 2 l'emporte : ni administrateur WordPress, ni niveau 3, ni niveau 1 */
		foreach ( mciea_n2_interdits_roles() as $r ) {
			if ( in_array( $r, (array) $u->roles, true ) ) { $u->remove_role( $r ); $chg[] = 'rôle ' . $r . ' retiré'; }
		}
		foreach ( mciea_n2_retirer_groupes( $u, mciea_n2_interdits_groupes() ) as $cn ) { $chg[] = 'retiré du groupe ' . $cn; }
		$u = get_userdata( $user_id );
		if ( ! in_array( 'mciea_tech_n2', (array) $u->roles, true ) && get_role( 'mciea_tech_n2' ) ) { $u->add_role( 'mciea_tech_n2' ); }
	}
	unset( $encours[ $user_id ] );
	return $chg;
}

/* Au fil de l'eau : le dernier niveau donné l'emporte */
add_action( 'add_user_role', function ( $uid, $role ) {
	if ( 'mciea_tech_n2' === $role ) { mciea_n2_appliquer( $uid, 'n2' ); }
	elseif ( in_array( $role, mciea_n3_roles(), true ) ) { mciea_n2_appliquer( $uid, 'n3' ); }
}, 40, 2 );
add_action( 'set_user_role', function ( $uid, $role ) {
	if ( 'mciea_tech_n2' === $role ) { mciea_n2_appliquer( $uid, 'n2' ); }
	elseif ( in_array( $role, mciea_n3_roles(), true ) ) { mciea_n2_appliquer( $uid, 'n3' ); }
}, 40, 2 );
/* Connexion : après la mise à jour des rôles par l'annuaire */
add_action( 'wp_login', function ( $login, $u ) { mciea_n2_appliquer( $u->ID, 'n2' ); }, 40, 2 );

/** Tous les comptes */
function mciea_n2_nettoyer_tous() {
	$bilan = array( 'date' => time(), 'droits' => mciea_n2_droits_exacts(), 'comptes' => array() );
	$ids   = get_users( array( 'role__in' => array( 'mciea_tech_n2' ), 'fields' => 'ID', 'number' => -1 ) );
	foreach ( get_users( array( 'fields' => 'ID', 'number' => -1, 'meta_key' => 'mciel_cns', 'meta_compare' => 'LIKE', 'meta_value' => 'support-n2' ) ) as $id ) { $ids[] = $id; }
	foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
		$c = mciea_n2_appliquer( $id, 'n2' );
		if ( $c ) { $bilan['comptes'][ get_userdata( $id )->user_login ] = $c; }
	}
	update_option( 'mciea_n2_bilan', $bilan, false );
	return $bilan;
}
add_action( 'mciea_n2_nettoyer', 'mciea_n2_nettoyer_tous' );
add_action( 'mciea_niveaux_tous', 'mciea_n2_nettoyer_tous', 20 ); /* chaque nuit, après les niveaux automatiques */

/* Droits du rôle corrigés tout de suite, nettoyage des comptes une fois en arrière-plan */
add_action( 'init', function () {
	if ( get_option( 'mciea_n2_v' ) === '1' ) { return; }
	update_option( 'mciea_n2_v', '1', false );
	mciea_n2_droits_exacts();
	wp_schedule_single_event( time() + 40, 'mciea_n2_nettoyer' );
}, 45 );

/* Bilan dans l'administration */
add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$b = get_option( 'mciea_n2_bilan' );
	if ( ! $b || ! empty( $b['vu'] ) ) { return; }
	$b['vu'] = 1;
	update_option( 'mciea_n2_bilan', $b, false );
	$l = array();
	foreach ( (array) $b['comptes'] as $login => $c ) { $l[] = '<b>' . esc_html( $login ) . '</b> : ' . esc_html( implode( ', ', $c ) ); }
	echo '<div class="notice notice-info is-dismissible"><p><strong>Niveau 2 :</strong> un technicien niveau 2 n\'est ni administrateur WordPress ni niveau 3. '
		. ( $b['droits'] ? esc_html( count( $b['droits'] ) . ' droit(s) en trop retiré(s) du rôle niveau 2. ' ) : '' )
		. ( $l ? 'Comptes corrigés :<br>' . implode( '<br>', $l ) : 'Aucun compte à corriger.' ) . '</p></div>'; // phpcs:ignore
} );

<?php
/**
 * Niveaux de support attribués automatiquement selon le profil du compte :
 *  - niveau 1 = techniciens (rôle « Technicien assistance », groupe « support »)       → groupe support-n1
 *  - niveau 2 = administrateurs Comptes et applications (donné explicitement)        → groupe support-n2
 *    Un niveau 2 n'est ni administrateur WordPress ni niveau 3 (voir niveaux-exclusifs.php).
 *  - niveau 3 = administrateurs WordPress (administrateurs du site)                  → groupe admins-wordpress
 * Appliqué à tous les comptes : annuaire LDAP du Synology et comptes WordPress.
 * Purement additif : aucun rôle ni groupe n'est retiré.
 *
 * @package mcie-assistance
 */

defined( 'ABSPATH' ) || exit;

/** Règles : rôle de niveau => array( rôles WordPress sources, groupes LDAP sources ) */
function mciea_niveaux_regles() {
	$g = function ( $slug ) { return function_exists( 'mciea_role_group' ) ? mciea_role_group( $slug ) : ( mciea_app_roles()[ $slug ][1] ?? '' ); };
	return array(
		'mciea_tech_n1' => array( array(), array() ),
		'mciea_tech_n2' => array( array(), array() ), /* niveau 2 : donné explicitement (rôle ou groupe support-n2), jamais déduit d'un rôle d'administrateur */
		/* 1.25.0 : le niveau 3 « Système et réseau Synology » n'est plus déduit des rôles d'administrateur ;
		   les administrateurs WordPress (mcie_dev_web, groupe support-n3-wordpress) ont leurs propres droits d'assistance */
		'mciea_tech_n3' => array( array(), array( 'support-n3' ) ), /* anciens membres de support-n3 */
	);
}

/** Compte WordPress : ajoute les rôles de niveau qui découlent de ses rôles et groupes */
function mciea_niveaux_compte( $user_id ) {
	static $encours = array();
	if ( isset( $encours[ $user_id ] ) ) { return array(); }
	$u = get_userdata( $user_id );
	if ( ! $u ) { return array(); }
	$encours[ $user_id ] = 1;
	$cns   = array_map( 'strtolower', (array) get_user_meta( $user_id, 'mciel_cns', true ) );
	$ajout = array();
	foreach ( mciea_niveaux_regles() as $niv => $src ) {
		if ( in_array( $niv, (array) $u->roles, true ) || ! get_role( $niv ) ) { continue; }
		if ( 'mciea_tech_n2' !== $niv && ( in_array( 'mciea_tech_n2', (array) $u->roles, true ) || in_array( 'support-n2', $cns, true ) ) ) { continue; } /* un niveau 2 n'est ni niveau 3 ni niveau 1 */
		if ( array_intersect( $src[0], (array) $u->roles ) || array_intersect( array_map( 'strtolower', $src[1] ), $cns ) ) {
			$u->add_role( $niv ); /* MCIE LDAP : le compte est aussi ajouté au groupe correspondant du Synology */
			$ajout[] = $niv;
		}
	}
	unset( $encours[ $user_id ] );
	return $ajout;
}

/** Annuaire LDAP : comptes membres des groupes sources ajoutés aux groupes de niveau (même sans compte sur le site) */
function mciea_niveaux_ldap() {
	if ( ! function_exists( 'mciel_connect' ) || ! function_exists( 'mciel_ldap_groups' ) || ! function_exists( 'mciel_set_membership' ) ) { return array( 0, array( 'MCIE LDAP absent : annuaire non traité' ) ); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( 0, array( $conn->get_error_message() ) ); }
	$groups = mciel_ldap_groups( $conn );
	$n = 0; $errs = array();
	/* DN des comptes : nécessaires pour les groupes groupOfNames */
	$dns = array();
	$sr  = @ldap_search( $conn, mciel_dn( 'users_dn' ), '(objectClass=posixAccount)', array( 'uid' ) ); // phpcs:ignore
	if ( $sr ) { $e = ldap_get_entries( $conn, $sr ); for ( $i = 0; $i < (int) $e['count']; $i++ ) { $dns[ strtolower( (string) ( $e[ $i ]['uid'][0] ?? '' ) ) ] = (string) $e[ $i ]['dn']; } }
	$adm = strtolower( (string) mciel_dn( 'admin_dn' ) );
	foreach ( mciea_niveaux_regles() as $niv => $src ) {
		$cible = function_exists( 'mciea_role_group' ) ? strtolower( mciea_role_group( $niv ) ) : '';
		if ( '' === $cible ) { continue; }
		$membres = array();
		foreach ( $src[0] as $role ) { foreach ( get_users( array( 'role' => $role, 'fields' => array( 'user_login' ) ) ) as $wu ) { $membres[] = $wu->user_login; } } /* rôles du site (ex. administrateurs WordPress) */
		foreach ( $src[1] as $cn ) { if ( isset( $groups[ strtolower( $cn ) ] ) ) { $membres = array_merge( $membres, $groups[ strtolower( $cn ) ][3] ); } }
		$membres = array_unique( array_map( 'strtolower', $membres ) );
		if ( ! $membres ) { continue; }
		if ( ! isset( $groups[ $cible ] ) && function_exists( 'mciel_create_group' ) ) {
			$r = mciel_create_group( $conn, $cible, mciea_app_roles()[ $niv ][0] . ' (assistance)' );
			if ( is_wp_error( $r ) ) { $errs[] = $cible . ' : ' . $r->get_error_message(); continue; }
			$groups = mciel_ldap_groups( $conn );
		}
		if ( ! isset( $groups[ $cible ] ) ) { continue; }
		foreach ( $membres as $uid ) {
			if ( ! isset( $dns[ $uid ] ) || strtolower( $dns[ $uid ] ) === $adm ) { continue; }
			if ( in_array( $uid, $groups[ $cible ][3], true ) ) { continue; }
			if ( 'mciea_tech_n2' !== $niv && isset( $groups['support-n2'] ) && in_array( $uid, $groups['support-n2'][3], true ) ) { continue; } /* niveau 2 : pas de niveau 3 */
			$r = mciel_set_membership( $conn, $groups[ $cible ], $uid, $dns[ $uid ], true );
			if ( is_wp_error( $r ) ) { $errs[ $cible ] = $cible . ' : ' . $r->get_error_message(); } else { $groups[ $cible ][3][] = $uid; $n++; }
		}
	}
	/* Rôles du site mis à jour d'après les groupes */
	if ( function_exists( 'mciel_refresh_user' ) ) {
		foreach ( $dns as $uid => $dn ) { if ( get_user_by( 'login', $uid ) ) { mciel_refresh_user( $conn, $uid, $dn ); } }
	}
	ldap_unbind( $conn );
	return array( $n, array_values( $errs ) );
}

/** Tous les comptes : annuaire puis site */
function mciea_niveaux_appliquer_tous() {
	list( $nl, $errs ) = mciea_niveaux_ldap();
	$nw = 0;
	foreach ( get_users( array( 'fields' => 'ID', 'number' => -1 ) ) as $id ) { $nw += count( mciea_niveaux_compte( (int) $id ) ); }
	$b = array( 'date' => time(), 'ldap' => $nl, 'site' => $nw, 'erreurs' => array_slice( $errs, 0, 10 ) );
	update_option( 'mciea_niveaux_bilan', $b, false );
	return $b;
}

/* Au fil de l'eau : rôle donné, connexion, nouveau compte */
add_action( 'add_user_role', function ( $uid, $role ) { if ( in_array( $role, array( 'administrator', 'mcie_dev_web' ), true ) ) { mciea_niveaux_compte( $uid ); } }, 30, 2 );
add_action( 'set_user_role', function ( $uid, $role ) { if ( in_array( $role, array( 'administrator', 'mcie_dev_web' ), true ) ) { mciea_niveaux_compte( $uid ); } }, 30, 2 );
add_action( 'wp_login', function ( $login, $u ) { mciea_niveaux_compte( $u->ID ); }, 30, 2 );
add_action( 'user_register', function ( $uid ) { mciea_niveaux_compte( $uid ); }, 30 );

/* Une fois à l'installation, puis chaque nuit */
add_action( 'mciea_niveaux_tous', 'mciea_niveaux_appliquer_tous' );
add_action( 'init', function () {
	if ( get_option( 'mciea_niveaux_v' ) !== '1' ) {
		update_option( 'mciea_niveaux_v', '1', false );
		wp_schedule_single_event( time() + 25, 'mciea_niveaux_tous' );
	}
	if ( ! wp_next_scheduled( 'mciea_niveaux_tous' ) ) { wp_schedule_event( strtotime( 'tomorrow 03:03' ) ?: time() + DAY_IN_SECONDS, 'daily', 'mciea_niveaux_tous' ); }
}, 40 );

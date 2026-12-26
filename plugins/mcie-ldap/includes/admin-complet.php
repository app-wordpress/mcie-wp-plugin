<?php
/**
 * Administrateurs complets (MCIE LDAP 1.24.2) : comptes qui sont toujours administrateurs complets
 * du site WordPress ET de l'annuaire LDAP du Synology.
 *
 *  WordPress : rôle Administrateur + Administrateur WordPress (niveau 3) ; jamais de niveau 1 ou 2.
 *  LDAP      : groupes administrators (administrateurs DSM / LDAP), admins-wordpress, toutes les applications ;
 *              retiré de support-n1 / support-n2.
 *
 * Réparation faite une fois après la mise à jour, puis à chaque connexion de ces comptes.
 * Liste modifiable : option « mciel_admins_complets » ou filtre « mciel_admins_complets ».
 *
 * @package mcie-ldap
 */

defined( 'ABSPATH' ) || exit;

function mciel_admins_complets() {
	$l = (array) get_option( 'mciel_admins_complets', array( 'serge.martins' ) );
	return array_values( array_unique( array_filter( array_map( 'strtolower', (array) apply_filters( 'mciel_admins_complets', $l ) ) ) ) );
}
function mciel_est_admin_complet( $user ) {
	$u = $user instanceof WP_User ? $user : get_userdata( (int) $user );
	return $u && in_array( strtolower( $u->user_login ), mciel_admins_complets(), true );
}

/** Partie WordPress */
function mciel_admin_complet_wp( $u ) {
	$fait = array();
	if ( ! in_array( 'administrator', (array) $u->roles, true ) ) { $u->add_role( 'administrator' ); $fait[] = 'rôle Administrateur'; }
	foreach ( array( 'mciea_tech_n3', defined( 'MCIEL_DEVWEB_ROLE' ) ? MCIEL_DEVWEB_ROLE : 'mcie_dev_web' ) as $r ) {
		if ( get_role( $r ) && ! in_array( $r, (array) get_userdata( $u->ID )->roles, true ) ) { get_userdata( $u->ID )->add_role( $r ); $fait[] = 'rôle ' . $r; }
	}
	foreach ( array( 'mciea_tech_n2', 'mciea_tech_n1', 'subscriber' ) as $r ) {
		if ( in_array( $r, (array) get_userdata( $u->ID )->roles, true ) ) { get_userdata( $u->ID )->remove_role( $r ); $fait[] = 'rôle ' . $r . ' retiré'; }
	}
	delete_user_meta( $u->ID, 'mciel_apps_attente' );
	return $fait;
}

/** Partie annuaire LDAP (Synology) */
function mciel_admin_complet_ldap( $u ) {
	if ( ! function_exists( 'mciel_connect' ) ) { return array(); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( 'annuaire non joignable : ' . $conn->get_error_message() ); }
	$uid = strtolower( $u->user_login );
	$dn  = (string) get_user_meta( $u->ID, 'mciel_dn', true );
	if ( '' === $dn && function_exists( 'mciel_comptes_list' ) ) { $l = mciel_comptes_list( $conn, $uid ); $dn = $l[ $uid ]['dn'] ?? ''; }
	if ( '' === $dn ) { ldap_unbind( $conn ); return array( 'compte « ' . $uid . ' » absent de l\'annuaire LDAP' ); }
	$groups = mciel_ldap_groups( $conn );
	$fait   = array();
	foreach ( array( 'administrators', defined( 'MCIEL_DEVWEB_GROUP' ) ? MCIEL_DEVWEB_GROUP : 'support-n3-wordpress' ) as $cn ) {
		if ( ! isset( $groups[ $cn ] ) || in_array( $uid, (array) $groups[ $cn ][3], true ) ) { continue; }
		$r = mciel_set_membership( $conn, $groups[ $cn ], $uid, $dn, true );
		$fait[] = is_wp_error( $r ) ? $cn . ' : ' . $r->get_error_message() : 'ajouté au groupe ' . $cn;
	}
	foreach ( array( 'support-n1', 'support-n2' ) as $cn ) {
		if ( isset( $groups[ $cn ] ) && in_array( $uid, (array) $groups[ $cn ][3], true ) && ! is_wp_error( mciel_set_membership( $conn, $groups[ $cn ], $uid, $dn, false ) ) ) { $fait[] = 'retiré du groupe ' . $cn; }
	}
	if ( function_exists( 'mciel_apps' ) && function_exists( 'mciel_grant_app' ) ) {
		$groups = mciel_ldap_groups( $conn );
		$na = 0;
		foreach ( mciel_apps() as $a ) {
			if ( empty( $a['cn'] ) || ( isset( $groups[ $a['cn'] ] ) && in_array( $uid, (array) $groups[ $a['cn'] ][3], true ) ) ) { continue; }
			if ( ! is_wp_error( mciel_grant_app( $conn, $groups, $a, $uid, $dn, true ) ) ) { $na++; }
		}
		if ( $na ) { $fait[] = $na . ' application(s) accordée(s)'; }
	}
	if ( function_exists( 'mciel_refresh_user' ) ) { mciel_refresh_user( $conn, $uid, $dn ); }
	ldap_unbind( $conn );
	return $fait;
}

function mciel_admin_complet_appliquer( $ldap = true ) {
	$bilan = array();
	foreach ( mciel_admins_complets() as $login ) {
		$u = get_user_by( 'login', $login );
		if ( ! $u ) { $bilan[ $login ] = array( 'compte WordPress introuvable' ); continue; }
		$f = mciel_admin_complet_wp( $u );
		if ( $ldap ) { $f = array_merge( $f, mciel_admin_complet_ldap( $u ), mciel_admin_complet_wp( get_userdata( $u->ID ) ) ); }
		$bilan[ $u->user_login ] = $f;
	}
	return $bilan;
}

/* Une fois après la mise à jour : WordPress tout de suite, annuaire en arrière-plan */
add_action( 'init', function () {
	if ( '1' === get_option( 'mciel_admin_complet_v' ) ) { return; }
	update_option( 'mciel_admin_complet_v', '1', false );
	mciel_admin_complet_appliquer( false );
	wp_schedule_single_event( time() + 20, 'mciel_admin_complet_cron' );
}, 50 );
add_action( 'mciel_admin_complet_cron', function () {
	update_option( 'mciel_admin_complet_bilan', array( 'date' => time(), 'comptes' => mciel_admin_complet_appliquer( true ) ), false );
} );

/* À chaque connexion d'un administrateur complet (après la mise à jour des rôles par l'annuaire) */
add_action( 'wp_login', function ( $login, $u ) {
	if ( ! mciel_est_admin_complet( $u ) ) { return; }
	$f = array_merge( mciel_admin_complet_wp( $u ), mciel_admin_complet_ldap( $u ), mciel_admin_complet_wp( get_userdata( $u->ID ) ) );
	if ( $f ) { update_option( 'mciel_admin_complet_bilan', array( 'date' => time(), 'comptes' => array( $u->user_login => $f ) ), false ); }
}, 99, 2 );

/* Jamais retiré de l'administration par une règle automatique */
add_action( 'remove_user_role', function ( $uid, $role ) {
	if ( 'administrator' === $role && mciel_est_admin_complet( $uid ) && ! doing_action( 'delete_user' ) ) {
		$u = get_userdata( $uid );
		if ( $u ) { $u->add_role( 'administrator' ); }
	}
}, 99, 2 );

/* Bilan dans le tableau de bord */
add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$b = get_option( 'mciel_admin_complet_bilan' );
	if ( ! $b || ! empty( $b['vu'] ) ) { return; }
	$b['vu'] = 1;
	update_option( 'mciel_admin_complet_bilan', $b, false );
	$l = array();
	foreach ( (array) $b['comptes'] as $login => $f ) { $l[] = '<b>' . esc_html( $login ) . '</b> : ' . esc_html( $f ? implode( ', ', $f ) : 'déjà administrateur complet' ); }
	echo '<div class="notice notice-success is-dismissible"><p><strong>Administrateur complet (WordPress + LDAP)</strong><br>' . implode( '<br>', $l ) . '</p></div>'; // phpcs:ignore
} );

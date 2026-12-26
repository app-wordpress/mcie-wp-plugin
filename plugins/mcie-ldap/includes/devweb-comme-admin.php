<?php
/**
 * 1.37.0 — Groupes « développeur web » et « administrateur WordPress » : mêmes droits que serge.martins
 * (administrateur complet du site WordPress et de l'annuaire LDAP du Synology : rôle Administrateur,
 * niveau 3, groupes administrators et support-n3-wordpress, toutes les applications).
 *
 * Membres concernés : rôle « Administrateur WordPress » (mcie_dev_web) ou groupes LDAP developpeur-web,
 * admins-wordpress, support-n3-wordpress. Ils sont ajoutés à la liste des administrateurs complets
 * (filtre mciel_admins_complets) : réparation une fois après la mise à jour, puis à chaque connexion.
 * Désactivable : option mciel_devweb_admin_complet = '0'.
 */
defined( 'ABSPATH' ) || exit;

function mciel_devweb_membres() {
	static $l = null;
	if ( null !== $l ) { return $l; }
	$l = array();
	if ( '0' === (string) get_option( 'mciel_devweb_admin_complet', '1' ) ) { return $l; }
	$role = defined( 'MCIEL_DEVWEB_ROLE' ) ? MCIEL_DEVWEB_ROLE : 'mcie_dev_web';
	foreach ( get_users( array( 'role__in' => array( $role ), 'fields' => array( 'user_login' ), 'number' => 200 ) ) as $u ) { $l[] = strtolower( $u->user_login ); }
	foreach ( get_users( array( 'meta_key' => 'mciel_cns', 'meta_compare' => 'EXISTS', 'fields' => array( 'ID', 'user_login' ), 'number' => 2000 ) ) as $u ) {
		$cns = array_map( 'strtolower', (array) get_user_meta( $u->ID, 'mciel_cns', true ) );
		if ( array_intersect( array( 'developpeur-web', 'admins-wordpress', 'support-n3-wordpress' ), $cns ) ) { $l[] = strtolower( $u->user_login ); }
	}
	/* comptes désactivés ou en fin d'essai : jamais promus */
	$l = array_values( array_unique( array_filter( $l, function ( $login ) {
		$u = get_user_by( 'login', $login );
		return $u && ! get_user_meta( $u->ID, 'mciel_desactive', true ) && ! get_user_meta( $u->ID, 'mciel_expire_desactive', true ) && ! get_user_meta( $u->ID, 'mciel_essai_desactive', true );
	} ) ) );
	return $l;
}

add_filter( 'mciel_admins_complets', function ( $l ) {
	if ( doing_filter( 'mciel_devweb_membres' ) ) { return $l; }
	return array_values( array_unique( array_merge( (array) $l, mciel_devweb_membres() ) ) );
} );

/* Nouvelle application de la règle une fois après la mise à jour (WordPress tout de suite, annuaire en arrière-plan) */
add_action( 'init', function () {
	if ( '137' === get_option( 'mciel_devweb_admin_v' ) || ! function_exists( 'mciel_admin_complet_appliquer' ) ) { return; }
	update_option( 'mciel_devweb_admin_v', '137', false );
	mciel_admin_complet_appliquer( false );
	wp_schedule_single_event( time() + 30, 'mciel_admin_complet_cron' );
}, 55 );

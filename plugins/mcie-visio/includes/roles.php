<?php
/**
 * MCIE Visio – rôles de l'application, reliés aux groupes du Synology (via MCIE LDAP).
 *
 *   Administrateur Visio (mcv_admin)       : voit et gère toutes les réunions, présence et réglages
 *   Organisateur Visio   (mcv_organisateur): planifie des réunions (création réservée si l'option est cochée)
 *   Utilisateur Visio    (mcv_utilisateur) : rejoint les réunions et lance des réunions immédiates
 *
 * Donner le rôle à un compte l'ajoute au groupe du Synology, et ajouter un compte au groupe sur le Synology lui donne le rôle
 * (à sa connexion ou à l'import horaire de MCIE LDAP). Sans MCIE LDAP, les rôles existent quand même.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCV_ROLES_VERSION', '1' );

function mcv_app_roles() {
	return array(
		'mcv_admin'        => array( 'Administrateur Visio', 'visio-admins', 'Voit et gère toutes les réunions, les rapports de présence et peut terminer une réunion en cours.' ),
		'mcv_organisateur' => array( 'Organisateur Visio', 'visio-organisateurs', 'Planifie des réunions, invite des groupes et des personnes, obtient le rapport de présence.' ),
		'mcv_utilisateur'  => array( 'Utilisateur Visio', 'visio-utilisateurs', 'Rejoint les réunions auxquelles il a droit et lance des réunions immédiates.' ),
	);
}

function mcv_role_group( $slug ) {
	$g = (array) mcv_opt( 'groupes' );
	$d = mcv_app_roles();
	return ! empty( $g[ $slug ] ) ? $g[ $slug ] : ( $d[ $slug ][1] ?? '' );
}

function mcv_role_caps( $slug ) {
	if ( 'mcv_admin' === $slug ) { return array( 'read' => true, 'mcv_gerer_tout' => true, 'mcv_creer' => true ); }
	if ( 'mcv_organisateur' === $slug ) { return array( 'read' => true, 'mcv_creer' => true ); }
	return array( 'read' => true );
}

/** Crée les rôles et les relie aux groupes du Synology */
function mcv_roles_sync() {
	$out = array();
	foreach ( mcv_app_roles() as $slug => $r ) {
		$cn = mcv_role_group( $slug );
		if ( function_exists( 'mciel_link_role_group' ) ) {
			$res   = mciel_link_role_group( $slug, $cn, 'MCIE Visio : ' . $r[0] ); /* avant add_role */
			$out[] = $r[0] . ' ↔ groupe « ' . $cn . ' » : ' . ( is_wp_error( $res ) ? $res->get_error_message() : 'relié.' );
		}
		$role = get_role( $slug );
		if ( ! $role ) { add_role( $slug, $r[0], mcv_role_caps( $slug ) ); }
		else { foreach ( mcv_role_caps( $slug ) as $c => $on ) { $role->add_cap( $c ); } }
	}
	$admin = get_role( 'administrator' );
	if ( $admin ) { $admin->add_cap( 'mcv_gerer_tout' ); $admin->add_cap( 'mcv_creer' ); }
	if ( ! function_exists( 'mciel_link_role_group' ) ) { $out[] = 'Rôles créés. Extension MCIE LDAP absente : aucun groupe du Synology relié.'; }
	update_option( 'mcv_roles_version', MCV_ROLES_VERSION, false );
	return $out;
}

add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || wp_doing_cron() || MCV_ROLES_VERSION === get_option( 'mcv_roles_version' ) || ! current_user_can( 'manage_options' ) ) { return; }
	update_option( 'mcv_roles_version', MCV_ROLES_VERSION, false ); /* une seule tentative */
	set_transient( 'mcv_roles_msg', mcv_roles_sync(), 5 * MINUTE_IN_SECONDS );
} );

/* Lorsqu'un groupe du Synology est renommé (MCIE LDAP), les salles réservées à ce groupe suivent */
add_action( 'mciel_groupe_renomme', function ( $old, $new ) {
	global $wpdb;
	$old = strtolower( (string) $old );
	foreach ( (array) $wpdb->get_results( 'SELECT id, allowed_groups FROM ' . mcv_t( 'rooms' ) . " WHERE allowed_groups <> ''" ) as $r ) { // phpcs:ignore
		$g = array_filter( array_map( 'trim', explode( ',', strtolower( $r->allowed_groups ) ) ) );
		if ( ! in_array( $old, $g, true ) ) { continue; }
		$g = array_diff( $g, array( $old ) );
		if ( $new ) { $g[] = strtolower( (string) $new ); }
		$wpdb->update( mcv_t( 'rooms' ), array( 'allowed_groups' => implode( ',', array_unique( $g ) ) ), array( 'id' => (int) $r->id ) ); // phpcs:ignore
	}
	delete_transient( 'mcv_groups' );
}, 10, 2 );

/* Carnet de contacts : le cache suit les comptes */
foreach ( array( 'user_register', 'profile_update', 'deleted_user', 'set_user_role', 'updated_user_meta', 'added_user_meta' ) as $mcv_h ) {
	add_action( $mcv_h, function () { delete_transient( 'mcv_directory' ); } );
}

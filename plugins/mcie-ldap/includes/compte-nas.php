<?php
/**
 * Comptes gérés uniquement depuis le NAS Synology (annuaire LDAP).
 *
 * Pour ces comptes (par défaut : serge.martins), WordPress n'écrit plus rien : nom, e-mail, mot de passe,
 * rôle et suppression ne se modifient que dans DSM. Seule la synchronisation depuis l'annuaire (connexion,
 * import) met à jour la fiche WordPress.
 *
 * Liste : option « mciel_comptes_nas » ou filtre « mciel_comptes_nas ».
 */
defined( 'ABSPATH' ) || exit;

function mciel_comptes_nas() {
	$l = (array) get_option( 'mciel_comptes_nas', array( 'serge.martins' ) );
	return array_values( array_unique( array_filter( array_map( 'strtolower', (array) apply_filters( 'mciel_comptes_nas', $l ) ) ) ) );
}

function mciel_uid_compte_nas( $uid ) {
	return in_array( strtolower( (string) $uid ), mciel_comptes_nas(), true );
}

function mciel_est_compte_nas( $user_id ) {
	$u = get_userdata( (int) $user_id );
	return $u && mciel_uid_compte_nas( $u->user_login );
}

/** Une écriture venant de l'annuaire (connexion, synchronisation) reste autorisée */
function mciel_nas_ecriture_libre() {
	return ( function_exists( 'mciel_syncing' ) && mciel_syncing() ) || ( defined( 'WP_CLI' ) && WP_CLI );
}

/* Plus aucun droit de modifier, promouvoir, retirer ou supprimer ces comptes depuis WordPress */
add_filter( 'map_meta_cap', function ( $caps, $cap, $user_id, $args ) {
	if ( in_array( $cap, array( 'edit_user', 'delete_user', 'promote_user', 'remove_user' ), true ) && ! empty( $args[0] ) && ! mciel_nas_ecriture_libre() && mciel_est_compte_nas( $args[0] ) ) {
		return array( 'do_not_allow' );
	}
	return $caps;
}, 99, 4 );

/* Filet de sécurité : aucune écriture (formulaire du thème, API REST, autre extension) ne change la fiche */
add_filter( 'wp_pre_insert_user_data', function ( $data, $update, $user_id ) {
	if ( ! $update || ! $user_id || mciel_nas_ecriture_libre() || ! mciel_est_compte_nas( $user_id ) ) { return $data; }
	$old = get_userdata( (int) $user_id );
	foreach ( array( 'user_pass', 'user_email', 'display_name', 'user_nicename', 'user_url', 'user_login' ) as $k ) { $data[ $k ] = $old->$k; }
	return $data;
}, 99, 3 );

add_filter( 'insert_user_meta', function ( $meta, $user, $update ) {
	if ( ! $update || mciel_nas_ecriture_libre() || ! mciel_est_compte_nas( $user->ID ) ) { return $meta; }
	foreach ( array( 'first_name', 'last_name', 'nickname', 'description', 'locale' ) as $k ) { $meta[ $k ] = (string) get_user_meta( $user->ID, $k, true ); }
	return $meta;
}, 99, 3 );

/* Mot de passe : ni dans la fiche, ni par « mot de passe oublié » côté WordPress */
add_filter( 'show_password_fields', function ( $show, $profile_user = null ) {
	return ( $profile_user && mciel_est_compte_nas( $profile_user->ID ) ) ? false : $show;
}, 99, 2 );
add_filter( 'allow_password_reset', function ( $allow, $user_id ) {
	return mciel_est_compte_nas( $user_id ) ? new WP_Error( 'mciel_nas', 'Ce compte est géré uniquement depuis le NAS Synology : changez le mot de passe dans DSM.' ) : $allow;
}, 99, 2 );

/* Enregistrement refusé avec un message clair */
add_action( 'user_profile_update_errors', function ( $errors, $update, $user ) {
	if ( $update && ! empty( $user->ID ) && ! mciel_nas_ecriture_libre() && mciel_est_compte_nas( $user->ID ) ) {
		$errors->add( 'mciel_nas', 'Ce compte est géré uniquement depuis le NAS Synology (DSM) : aucune modification n\'est possible depuis WordPress.' );
	}
}, 1, 3 );

/* Fiche du compte : encadré et champs en lecture seule */
function mciel_nas_fiche( $u ) {
	if ( ! mciel_est_compte_nas( $u->ID ) ) { return; }
	echo '<div class="notice notice-warning inline"><p><b>Compte géré uniquement depuis le NAS Synology (LDAP).</b> Nom, e-mail, mot de passe, rôle et suppression se modifient dans DSM ; WordPress les met à jour à la connexion.</p></div>';
	echo '<script>document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll("#your-profile input:not([type=hidden]):not([type=submit]),#your-profile select,#your-profile textarea").forEach(function(e){e.disabled=true});var s=document.querySelector("#your-profile input[type=submit]");if(s){s.disabled=true}});</script>';
}
add_action( 'show_user_profile', 'mciel_nas_fiche', 1 );
add_action( 'edit_user_profile', 'mciel_nas_fiche', 1 );

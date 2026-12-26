<?php
/**
 * MCIE LDAP – page « Mon profil » du thème INFRAMCIE.
 * - mot de passe actuel vérifié dans l'annuaire, nouveau mot de passe écrit sur le Synology ;
 * - photo de profil envoyée dans l'attribut jpegPhoto (et retirée) ; photo de l'annuaire reprise
 *   à la connexion si le site n'en a pas ;
 * - identifiant et groupes affichés ;
 * - la suppression du compte passe par le crochet delete_user (includes/sync.php).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Identifiant LDAP d'un compte WordPress relié (uid) */
function mciel_profile_uid( $user ) {
	$ids = function_exists( 'mciel_wp_ldap_ids' ) ? mciel_wp_ldap_ids( $user->ID ) : null;
	return $ids ? $ids[0] : (string) $user->user_login;
}

add_filter( 'mcie_profile_check_password', function ( $res, $user, $pass ) {
	if ( null !== $res || ! $user instanceof WP_User || ! mciel_is_linked( $user->ID ) || ! mciel_opt( 'actif' ) ) { return $res; }
	$r = mciel_check( mciel_profile_uid( $user ), (string) $pass );
	if ( is_wp_error( $r ) && in_array( $r->get_error_code(), array( 'mciel_ext', 'mciel_uri', 'mciel_tls', 'mciel_bind_cfg', 'mciel_bind' ), true ) ) {
		error_log( 'MCIE LDAP (profil) : ' . $r->get_error_message() ); // phpcs:ignore
	}
	return ! is_wp_error( $r );
}, 10, 3 );

add_filter( 'mcie_profile_set_password', function ( $res, $user, $pass ) {
	if ( null !== $res || ! $user instanceof WP_User || ! mciel_is_linked( $user->ID ) ) { return $res; }
	if ( ! mciel_can_write_password() ) {
		return new WP_Error( 'mciel_ro', 'Le mot de passe de ce compte se change sur le serveur de comptes : utilisez « Mot de passe oublié » ou contactez le support.' );
	}
	$chk = mciel_check_password( (string) $pass, $user->user_login, array( 'prenom' => $user->first_name, 'nom' => $user->last_name ) );
	if ( is_wp_error( $chk ) ) { return $chk; }
	$r = mciel_ldap_set_password( $user, (string) $pass );
	if ( is_wp_error( $r ) ) { return $r; }
	wp_set_password( wp_generate_password( 32, true, true ), $user->ID ); /* l'annuaire fait foi */
	update_user_meta( $user->ID, 'mciel_mdp_change', time() );
	return true;
}, 10, 3 );

add_filter( 'mcie_profile_ldap_info', function ( $info, $user ) {
	if ( ! $user instanceof WP_User || ! mciel_is_linked( $user->ID ) ) { return $info; }
	$info['linked'] = true;
	$info['uid']    = mciel_profile_uid( $user );
	$cache = get_transient( 'mciel_prof_grp_' . $user->ID );
	if ( false === $cache ) {
		$cache = array();
		$ids   = function_exists( 'mciel_wp_ldap_ids' ) ? mciel_wp_ldap_ids( $user->ID ) : null;
		if ( $ids && mciel_is_syno() ) {
			$conn = mciel_connect( true );
			if ( ! is_wp_error( $conn ) ) {
				$cache = function_exists( 'mciel_groupes_de' ) ? mciel_groupes_de( $conn, $ids[0], $ids[1] ) : null; /* 1.35.0 : groupes du compte seulement */
				if ( null === $cache ) { $cache = array_values( mciel_user_groups( mciel_ldap_groups( $conn ), $ids[0], $ids[1] ) ); }
				ldap_unbind( $conn );
			}
		}
		set_transient( 'mciel_prof_grp_' . $user->ID, $cache, 5 * MINUTE_IN_SECONDS );
	}
	$info['groupes'] = $cache;
	return $info;
}, 10, 2 );

/* Photo du site → jpegPhoto de l'annuaire (ou suppression de l'attribut) */
add_action( 'mcie_profile_photo_updated', function ( $user_id, $file ) {
	if ( ! function_exists( 'mciel_push_on' ) || ! mciel_push_on() ) { return; }
	$ids = mciel_wp_ldap_ids( $user_id );
	if ( ! $ids ) { return; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { error_log( 'MCIE LDAP (photo) : ' . $conn->get_error_message() ); return; } // phpcs:ignore
	if ( $file && is_readable( $file ) ) {
		$ok = @ldap_mod_replace( $conn, $ids[1], array( 'jpegPhoto' => file_get_contents( $file ) ) ); // phpcs:ignore
	} else {
		$sr = @ldap_read( $conn, $ids[1], '(jpegPhoto=*)', array( 'dn' ) ); // phpcs:ignore
		$ok = ( $sr && ldap_count_entries( $conn, $sr ) ) ? @ldap_mod_del( $conn, $ids[1], array( 'jpegPhoto' => array() ) ) : true; // phpcs:ignore
	}
	if ( ! $ok ) { error_log( 'MCIE LDAP (photo) : ' . $ids[1] . ' : ' . ldap_error( $conn ) ); } // phpcs:ignore
	ldap_unbind( $conn );
}, 10, 2 );

/* Connexion : photo de l'annuaire reprise si le site n'en a pas */
add_action( 'wp_login', function ( $login, $user ) {
	if ( ! function_exists( 'mcie_avatar_save_bytes' ) || ! function_exists( 'mciel_wp_ldap_ids' ) || ! mciel_sync_ready() ) { return; }
	if ( ! mciel_is_linked( $user->ID ) || mcie_avatar_url( $user->ID ) ) { return; }
	/* 1.35.0 : pas de photo dans l'annuaire → nouvelle lecture au plus une fois par semaine */
	if ( (int) get_user_meta( $user->ID, 'mciel_photo_absente', true ) > time() - WEEK_IN_SECONDS ) { return; }
	$ids = mciel_wp_ldap_ids( $user->ID );
	if ( ! $ids ) { return; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return; }
	$sr = @ldap_read( $conn, $ids[1], '(jpegPhoto=*)', array( 'jpegphoto' ) ); // phpcs:ignore
	$ok = false;
	if ( $sr && ldap_count_entries( $conn, $sr ) ) {
		$en = ldap_first_entry( $conn, $sr );
		$v  = $en ? @ldap_get_values_len( $conn, $en, 'jpegphoto' ) : false; // phpcs:ignore
		if ( $v && ! empty( $v[0] ) && strlen( $v[0] ) < 2 * MB_IN_BYTES ) { mcie_avatar_save_bytes( $user->ID, $v[0], false ); $ok = true; }
	}
	ldap_unbind( $conn );
	if ( $ok ) { delete_user_meta( $user->ID, 'mciel_photo_absente' ); } else { update_user_meta( $user->ID, 'mciel_photo_absente', time() ); }
}, 20, 2 );

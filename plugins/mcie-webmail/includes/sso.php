<?php
/**
 * 1.3.0 — Connexion unique au lancement du webmail.
 *
 * 1) L'adresse de la boîte est lue dans l'attribut « mail2 » (réglable : sso_attr) de l'entrée LDAP de l'utilisateur
 *    sur le serveur NAS Synology (via l'extension MCIE LDAP). Si une boîte existe sur le serveur de messagerie pour
 *    cette adresse, elle est rattachée au compte WordPress ; sinon elle est créée (authentification LDAP) si le domaine
 *    est géré par le serveur.
 * 2) Connexion automatique : le mot de passe saisi à la connexion au site (le même que celui de l'annuaire) est gardé
 *    chiffré, côté serveur, pour la durée de la session WordPress, puis utilisé pour ouvrir la boîte IMAP/SMTP.
 *    À défaut (session ouverte avant la mise à jour, lien magique…), le compte maître Dovecot est utilisé s'il est réglé ;
 *    sinon le mot de passe est demandé une seule fois.
 * Effacé à la déconnexion et au changement de mot de passe.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mwm_sso_on() { return (int) mwm_opt( 'sso_auto' ) === 1; }
function mwm_sso_attr() { $a = trim( (string) mwm_opt( 'sso_attr' ) ); return '' !== $a ? strtolower( $a ) : 'mail2'; }

/** Adresse lue dans l'annuaire (attribut mail2) pour un compte WordPress, mise en cache 10 min */
function mwm_sso_ldap_email( $wp_id, $fresh = false ) {
	$k = 'mwm_sso_mail_' . (int) $wp_id;
	if ( ! $fresh ) { $c = get_transient( $k ); if ( false !== $c ) { return (string) $c; } }
	$mail = '';
	if ( function_exists( 'mciel_connect' ) && function_exists( 'mciel_wp_ldap_ids' ) && function_exists( 'ldap_read' ) ) {
		$ids = mciel_wp_ldap_ids( $wp_id );
		if ( $ids ) {
			$conn = mciel_connect( true );
			if ( ! is_wp_error( $conn ) ) {
				$attr = mwm_sso_attr();
				$sr   = @ldap_read( $conn, $ids[1], '(objectClass=*)', array( $attr ) ); // phpcs:ignore
				$e    = $sr ? ldap_get_entries( $conn, $sr ) : array();
				if ( ! empty( $e[0][ $attr ][0] ) ) { $mail = strtolower( trim( (string) $e[0][ $attr ][0] ) ); }
				@ldap_unbind( $conn ); // phpcs:ignore
			}
		}
	}
	if ( ! is_email( $mail ) ) { $mail = ''; }
	set_transient( $k, $mail, 10 * MINUTE_IN_SECONDS );
	return $mail;
}

/** Au lancement : la boîte « mail2 » est rattachée (ou créée) pour l'utilisateur */
function mwm_sso_box( $u ) {
	if ( ! mwm_sso_on() || ! $u || ! $u->ID || is_wp_error( mwm_db() ) ) { return null; }
	$email = mwm_sso_ldap_email( $u->ID );
	if ( '' === $email ) { return null; }
	foreach ( mwm_user_boxes_for_wp( $u->ID, false ) as $b ) { if ( strtolower( $b['email'] ) === $email ) { return $b; } }
	$ex = mwm_user_by_email( $email );
	if ( $ex ) {
		if ( empty( $ex['wp_user_id'] ) ) { /* boîte du serveur pas encore liée : rattachée au compte dont l'annuaire porte l'adresse */
			$r = mwm_user_update( (int) $ex['id'], array( 'wp_user_id' => $u->ID, 'auth' => $ex['auth'] ) );
			if ( ! is_wp_error( $r ) ) { mwm_log( 'connexion unique : boîte rattachée', $email . ' → ' . $u->user_login ); }
		}
		return mwm_user_by_email( $email );
	}
	list( $local, $dom ) = explode( '@', $email, 2 );
	$d = mwm_domain_by( $dom );
	if ( ! $d || empty( $d['active'] ) ) { return null; }
	$r = mwm_user_create( array( 'local' => $local, 'domain' => $dom, 'wp_user_id' => $u->ID, 'auth' => 'ldap', 'name' => $u->display_name ) );
	if ( is_wp_error( $r ) ) { return null; }
	mwm_log( 'connexion unique : boîte créée', $email );
	return mwm_user_by_email( $email );
}

/* Mot de passe de la session WordPress, chiffré, lié au jeton de session */
function mwm_sso_key( $uid, $token = '' ) {
	if ( '' === $token ) { $token = function_exists( 'wp_get_session_token' ) ? (string) wp_get_session_token() : ''; }
	return '' === $token ? '' : 'mwm_sso_' . (int) $uid . '_' . substr( hash( 'sha256', $token ), 0, 24 );
}
add_filter( 'authenticate', function ( $user, $username, $password ) {
	if ( $user instanceof WP_User && '' !== (string) $password && mwm_sso_on() ) { $GLOBALS['mwm_sso_pw'] = array( $user->ID, (string) $password ); }
	return $user;
}, 9999, 3 );
add_action( 'set_logged_in_cookie', function ( $cookie, $expire, $exp2, $uid, $scheme, $token ) {
	if ( empty( $GLOBALS['mwm_sso_pw'] ) || (int) $GLOBALS['mwm_sso_pw'][0] !== (int) $uid ) { return; }
	$k = mwm_sso_key( $uid, (string) $token );
	if ( '' !== $k ) { set_transient( $k, mwm_encrypt( $GLOBALS['mwm_sso_pw'][1] ), max( HOUR_IN_SECONDS, (int) $expire - time() ) ); }
	unset( $GLOBALS['mwm_sso_pw'] );
	delete_transient( 'mwm_sso_mail_' . (int) $uid ); /* adresse mail2 relue à chaque connexion */
}, 10, 6 );
function mwm_sso_password() {
	$k = mwm_sso_key( get_current_user_id() );
	if ( '' === $k ) { return ''; }
	$v = get_transient( $k );
	return $v ? mwm_decrypt( (string) $v ) : '';
}
add_action( 'clear_auth_cookie', function () { $k = mwm_sso_key( get_current_user_id() ); if ( '' !== $k ) { delete_transient( $k ); } } );
add_action( 'after_password_reset', function ( $u ) { delete_transient( 'mwm_sso_mail_' . (int) $u->ID ); } );
add_action( 'profile_update', function ( $uid, $old ) {
	$n = get_userdata( $uid );
	if ( $n && $old && $n->user_pass !== $old->user_pass ) { $k = mwm_sso_key( $uid ); if ( '' !== $k ) { delete_transient( $k ); } }
}, 10, 2 );

/** Identifiants automatiques pour une boîte LDAP de l'utilisateur courant (sinon chaîne vide) */
function mwm_sso_creds( $box ) {
	if ( ! mwm_sso_on() || ! empty( $box['ext'] ) || 'ldap' !== ( $box['auth'] ?? '' ) ) { return ''; }
	if ( (int) ( $box['wp_user_id'] ?? 0 ) && (int) $box['wp_user_id'] !== get_current_user_id() ) { return ''; }
	return mwm_sso_password();
}

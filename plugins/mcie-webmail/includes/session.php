<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mwm_err( $msg, $status = 400, $code = 'mwm' ) { return new WP_Error( $code, $msg, array( 'status' => $status ) ); }

/** Boîte de l'utilisateur courant (jamais celle d'un autre, même pour un administrateur) */
function mwm_my_box( $id ) {
	if ( ! is_user_logged_in() ) { return mwm_err( 'Connexion requise.', 401 ); }
	if ( function_exists( 'mwm_ext_is_id' ) && mwm_ext_is_id( $id ) ) { return mwm_ext_get( $id ); }
	$b = mwm_user_get( (int) $id );
	if ( ! $b || (int) $b['wp_user_id'] !== get_current_user_id() ) { return mwm_err( 'Boîte introuvable.', 404 ); }
	if ( ! (int) $b['active'] ) { return mwm_err( 'Cette boîte est désactivée. Contactez l\'administrateur.', 403 ); }
	return $b;
}
function mwm_master_on() { return '' !== (string) mwm_opt( 'master_pass' ) && '' !== (string) mwm_opt( 'master_user' ); }

/* Mots de passe de session (boîtes sans connexion unique) : stockés chiffrés côté serveur, clé = cookie aléatoire */
function mwm_sid( $create = false ) {
	$t = isset( $_COOKIE['mwm_sid'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) $_COOKIE['mwm_sid'] ) : '';
	if ( 64 !== strlen( $t ) ) {
		if ( ! $create ) { return ''; }
		$t = bin2hex( random_bytes( 32 ) );
		$h = max( 1, (int) mwm_opt( 'session_hours' ) );
		if ( ! headers_sent() ) { setcookie( 'mwm_sid', $t, array( 'expires' => time() + $h * HOUR_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Strict' ) ); }
		$_COOKIE['mwm_sid'] = $t;
	}
	return $t;
}
function mwm_session_store( $box_id, $pass ) {
	$sid = mwm_sid( true );
	$k   = 'mwm_s_' . substr( hash( 'sha256', $sid ), 0, 40 );
	$d   = (array) get_transient( $k );
	$d['u'] = get_current_user_id();
	$d['p'][ (int) $box_id ] = mwm_encrypt( $pass );
	set_transient( $k, $d, max( 1, (int) mwm_opt( 'session_hours' ) ) * HOUR_IN_SECONDS );
}
function mwm_session_get( $box_id ) {
	$sid = mwm_sid();
	if ( '' === $sid ) { return ''; }
	$d = get_transient( 'mwm_s_' . substr( hash( 'sha256', $sid ), 0, 40 ) );
	if ( ! is_array( $d ) || (int) ( $d['u'] ?? 0 ) !== get_current_user_id() ) { return ''; }
	return isset( $d['p'][ (int) $box_id ] ) ? mwm_decrypt( $d['p'][ (int) $box_id ] ) : '';
}
function mwm_session_forget( $box_id ) {
	$sid = mwm_sid();
	if ( '' === $sid ) { return; }
	$k = 'mwm_s_' . substr( hash( 'sha256', $sid ), 0, 40 );
	$d = get_transient( $k );
	if ( is_array( $d ) ) { unset( $d['p'][ (int) $box_id ] ); set_transient( $k, $d, max( 1, (int) mwm_opt( 'session_hours' ) ) * HOUR_IN_SECONDS ); }
}
/** Identifiants IMAP/SMTP pour une boîte : array(user, pass) ou WP_Error 'need_password' */
function mwm_creds( $box ) {
	if ( ! empty( $box['ext'] ) && ! empty( $box['oauth'] ) ) { $t = mwm_oauth_token( $box ); return is_wp_error( $t ) ? $t : array( $box['email'], $t ); }
	if ( ! empty( $box['ext'] ) ) { return array( $box['ext_user'], mwm_decrypt( $box['ext_pass'] ) ); }
	$p = mwm_session_get( $box['id'] );
	if ( '' !== $p ) { return array( $box['email'], $p ); } // mot de passe saisi par l'utilisateur : prioritaire
	$s = function_exists( 'mwm_sso_creds' ) ? mwm_sso_creds( $box ) : '';
	if ( '' !== $s ) { return array( $box['email'], $s ); } // 1.3.0 : connexion unique (mot de passe de la session, adresse mail2)
	if ( mwm_master_on() ) { return array( $box['email'] . mwm_opt( 'master_sep' ) . mwm_opt( 'master_user' ), mwm_opt( 'master_pass' ) ); }
	if ( '' === $p ) { return mwm_err( 'Mot de passe de la boîte requis.', 401, 'need_password' ); }
	return array( $box['email'], $p );
}
/** Connexion IMAP ouverte pour une boîte de l'utilisateur */
function mwm_imap_for( $box_id ) {
	$b = mwm_my_box( $box_id );
	if ( is_wp_error( $b ) ) { return $b; }
	$c = mwm_creds( $b );
	if ( is_wp_error( $c ) ) { return $c; }
	return mwm_imap_login( $c[0], $c[1], $b );
}
function mwm_imap_login( $user, $pass, $box = null ) {
	$o = mwm_opt();
	$im = new MWM_Imap();
	$ext = $box && ! empty( $box['ext'] );
	if ( $ext ) { $ok = $im->connect( $box['imap'][0], (int) $box['imap'][1], $box['imap'][2], true ); } else { $ok = $im->connect( $o['imap_host'], (int) $o['imap_port'], $o['imap_enc'], (bool) $o['imap_verify'] ); }
	if ( ! $ok ) { return mwm_err( $im->error, 502, 'imap' ); }
	if ( ! ( ! empty( $box['oauth'] ) ? $im->login_xoauth2( $user, $pass ) : $im->login( $user, $pass ) ) ) {
		if ( $ext ) { return mwm_err( 'Connexion refusée par ' . $box['imap'][0] . ' : le mot de passe a peut-être changé. Supprimez puis rajoutez cette adresse.', 502, 'imap' ); }
		if ( $box ) { mwm_session_forget( $box['id'] ); return mwm_err( 'Mot de passe refusé' . ( mwm_master_on() ? ' (connexion unique refusée : vérifiez le passdb maître de Dovecot ; saisissez le mot de passe de la boîte)' : '' ) . '.', 401, 'need_password' ); }
		return mwm_err( 'Connexion au serveur IMAP refusée.', 502, 'imap' );
	}
	return $im;
}

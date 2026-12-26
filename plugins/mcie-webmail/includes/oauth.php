<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/* Connexion OAuth 2.0 (XOAUTH2) pour les adresses personnelles Google et Microsoft : aucun mot de passe n'est saisi ni conservé, seul un jeton de renouvellement chiffré. */

function mwm_oauth_redirect() { return rest_url( 'mwm/v1/oauth/callback' ); }
/** Fournisseur OAuth d'une entrée de la liste : 'google' | 'microsoft' | '' */
function mwm_oauth_kind( $key ) { return array( 'gmail' => 'google', 'outlook' => 'microsoft', 'office365' => 'microsoft' )[ $key ] ?? ''; }
function mwm_oauth_cfg( $kind ) {
	$o = mwm_opt();
	if ( 'google' === $kind && $o['oauth_g_id'] && $o['oauth_g_secret'] ) {
		return array( 'id' => $o['oauth_g_id'], 'secret' => $o['oauth_g_secret'], 'auth' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token' => 'https://oauth2.googleapis.com/token',
			'scope' => 'https://mail.google.com/ openid email', 'extra' => array( 'access_type' => 'offline', 'prompt' => 'select_account consent' ), 'logout' => 'https://accounts.google.com/Logout' );
	}
	if ( 'microsoft' === $kind && $o['oauth_m_id'] && $o['oauth_m_secret'] ) {
		$t = preg_replace( '/[^A-Za-z0-9.\-]/', '', (string) ( $o['oauth_m_tenant'] ?: 'common' ) ) ?: 'common';
		return array( 'id' => $o['oauth_m_id'], 'secret' => $o['oauth_m_secret'], 'auth' => "https://login.microsoftonline.com/$t/oauth2/v2.0/authorize", 'token' => "https://login.microsoftonline.com/$t/oauth2/v2.0/token",
			'scope' => 'https://outlook.office.com/IMAP.AccessAsUser.All https://outlook.office.com/SMTP.Send offline_access openid email profile', 'extra' => array( 'prompt' => 'select_account' ), 'logout' => '' );
	}
	return null;
}
/** Le bouton « Se connecter avec… » est proposé seulement si l'administrateur a renseigné l'application OAuth */
function mwm_oauth_offer( $key ) { $k = mwm_oauth_kind( $key ); return ( $k && mwm_oauth_cfg( $k ) ) ? $k : ''; }

add_action( 'rest_api_init', function () {
	register_rest_route( 'mwm/v1', '/oauth/start', array( 'methods' => 'POST', 'callback' => 'mwm_r_oauth_start', 'permission_callback' => 'mwm_perm_user' ) );
	register_rest_route( 'mwm/v1', '/oauth/callback', array( 'methods' => 'GET', 'callback' => 'mwm_r_oauth_cb', 'permission_callback' => '__return_true' ) );
} );

function mwm_r_oauth_start( $r ) {
	if ( ! mwm_ext_enabled() ) { return mwm_err( 'Les adresses personnelles sont désactivées par l\'administrateur.', 403 ); }
	$key = (string) $r['provider'];
	$kind = mwm_oauth_kind( $key ); $c = $kind ? mwm_oauth_cfg( $kind ) : null;
	if ( ! $c ) { return mwm_err( 'La connexion OAuth n\'est pas configurée pour cet hébergeur (réglages du plugin).' ); }
	$ret = wp_validate_redirect( (string) $r['ret'], home_url( '/' ) );
	$want = strtolower( trim( (string) $r['email'] ) ); if ( ! is_email( $want ) ) { $want = ''; }
	$state = wp_generate_password( 32, false );
	set_transient( 'mwm_oa_' . $state, array( 'u' => get_current_user_id(), 'k' => $key, 'ret' => $ret, 'name' => sanitize_text_field( (string) $r['name'] ), 'want' => $want, 'pop' => $r['popup'] ? 1 : 0 ), 600 );
	$q = array_merge( array( 'client_id' => $c['id'], 'redirect_uri' => mwm_oauth_redirect(), 'response_type' => 'code', 'scope' => $c['scope'], 'state' => $state ), $c['extra'] );
	if ( '' !== $want ) { $q['login_hint'] = $want; } // la page de connexion de l'hébergeur s'ouvre directement sur l'adresse validée
	$fresh = ! empty( $r['fresh'] );
	if ( $fresh && 'microsoft' === $kind ) { $q['prompt'] = 'login'; } // Microsoft : nouvelle connexion obligatoire, la session déjà ouverte est ignorée
	return array( 'url' => $c['auth'] . '?' . http_build_query( $q, '', '&', PHP_QUERY_RFC3986 ), 'logout' => $fresh ? $c['logout'] : '' );
}
/** Retour vers le webmail : dans la fenêtre de connexion (pop-up), prévient la page d'origine puis se ferme ; sinon redirection */
function mwm_oauth_back( $ret, $ok, $msg = '', $pop = 0, $id = 0 ) {
	$url = add_query_arg( array( 'mwm_oauth' => $ok ? 'ok' : 'err', 'mwm_msg' => rawurlencode( $msg ) ), remove_query_arg( array( 'mwm_oauth', 'mwm_msg' ), $ret ) );
	if ( $pop ) {
		$data = array( 'mwm_oauth' => $ok ? 'ok' : 'err', 'msg' => $msg, 'id' => (int) $id );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Webmail</title></head><body style="font:15px system-ui,sans-serif;padding:24px">'
			. '<p>' . esc_html( $ok ? 'Adresse connectée, vous pouvez fermer cette fenêtre.' : $msg ) . '</p>'
			. '<script>(function(){var d=' . wp_json_encode( $data ) . ',o=' . wp_json_encode( home_url() ) . ';try{if(window.opener&&!window.opener.closed){window.opener.postMessage(d,new URL(o).origin);window.close();return;}}catch(e){}location.replace(' . wp_json_encode( $url ) . ');})();</script>'
			. '</body></html>';
		exit;
	}
	wp_safe_redirect( $url );
	exit;
}
function mwm_oauth_post( $url, $body ) {
	$x = wp_remote_post( $url, array( 'timeout' => 20, 'body' => $body, 'headers' => array( 'Accept' => 'application/json' ) ) );
	if ( is_wp_error( $x ) ) { return $x; }
	$j = json_decode( wp_remote_retrieve_body( $x ), true );
	if ( ! is_array( $j ) || empty( $j['access_token'] ) ) { return mwm_err( 'Jeton refusé : ' . ( is_array( $j ) ? ( $j['error_description'] ?? $j['error'] ?? 'réponse invalide' ) : 'réponse invalide' ) ); }
	return $j;
}
function mwm_r_oauth_cb( $r ) {
	$st = get_transient( 'mwm_oa_' . (string) $r['state'] );
	if ( ! is_array( $st ) ) { wp_die( 'Demande expirée ou invalide. Revenez au webmail et recommencez.', 'Webmail', 400 ); }
	delete_transient( 'mwm_oa_' . (string) $r['state'] );
	$ret = $st['ret']; $uid = (int) $st['u']; $key = $st['k']; $pop = (int) ( $st['pop'] ?? 0 );
	$back = function ( $ok, $msg = '', $id = 0 ) use ( $ret, $pop ) { mwm_oauth_back( $ret, $ok, $msg, $pop, $id ); };
	if ( $r['error'] ) { $back(false, 'Autorisation refusée : ' . sanitize_text_field( (string) ( $r['error_description'] ?: $r['error'] ) ) ); }
	$c = mwm_oauth_cfg( mwm_oauth_kind( $key ) );
	if ( ! $c || ! get_userdata( $uid ) ) { $back(false, 'Configuration OAuth introuvable.' ); }
	$j = mwm_oauth_post( $c['token'], array( 'grant_type' => 'authorization_code', 'code' => (string) $r['code'], 'redirect_uri' => mwm_oauth_redirect(), 'client_id' => $c['id'], 'client_secret' => $c['secret'] ) );
	if ( is_wp_error( $j ) ) { $back(false, $j->get_error_message() ); }
	if ( empty( $j['refresh_token'] ) ) { $back(false, 'Le fournisseur n\'a pas délivré de jeton de renouvellement : retirez l\'accès de l\'application dans votre compte puis recommencez.' ); }
	$email = '';
	if ( ! empty( $j['id_token'] ) ) {
		$pl = json_decode( base64_decode( strtr( explode( '.', $j['id_token'] )[1] ?? '', '-_', '+/' ) ), true );
		$email = strtolower( (string) ( $pl['email'] ?? $pl['preferred_username'] ?? '' ) );
	}
	if ( ! is_email( $email ) ) { $back(false, 'Adresse du compte introuvable dans la réponse du fournisseur.' ); }
	if ( ! empty( $st['want'] ) && $st['want'] !== $email ) { $back( false, 'Vous vous êtes connecté avec ' . $email . ' au lieu de ' . $st['want'] . ' : recommencez en choisissant le bon compte.' ); }
	$prov = mwm_ext_providers();
	$list = mwm_ext_all( $uid );
	$idx = null; foreach ( $list as $i => $x ) { if ( $x['email'] === $email ) { $idx = $i; } }
	if ( null === $idx && count( $list ) >= MWM_EXT_MAX ) { $back(false, 'Maximum ' . MWM_EXT_MAX . ' adresses personnelles.' ); }
	if ( null === $idx && mwm_user_by_email( $email ) ) { $back(false, 'Cette adresse est déjà une boîte de l\'intranet.' ); }
	$ids = array_map( function ( $x ) { return (int) $x['id']; }, $list );
	$id  = null !== $idx ? (int) $list[ $idx ]['id'] : max( MWM_EXT_BASE, $ids ? max( $ids ) + 1 : MWM_EXT_BASE );
	$name = $st['name'] ?: ( null !== $idx ? $list[ $idx ]['name'] : get_userdata( $uid )->display_name );
	$row = array( 'id' => $id, 'email' => $email, 'name' => $name, 'label' => $prov[ $key ][0] . ' (OAuth)', 'provider' => $key, 'user' => $email, 'pass' => '', 'imap' => mwm_ext_srv( array(), $prov[ $key ][1] ), 'smtp' => mwm_ext_srv( array(), $prov[ $key ][2] ),
		'oauth' => array( 'k' => mwm_oauth_kind( $key ), 'rt' => mwm_encrypt( $j['refresh_token'] ) ) );
	set_transient( mwm_oauth_ck( $uid, $id ), array( $j['access_token'], time() + (int) ( $j['expires_in'] ?? 3000 ) - 120 ), 3000 );
	$t = mwm_ext_test( mwm_ext_box( $row, $uid ) );
	if ( true !== $t ) { $back(false, $t ); }
	if ( null !== $idx ) { $list[ $idx ] = $row; } else { $list[] = $row; }
	mwm_ext_save( $list, $uid );
	$back( true, $email, $id );
}
function mwm_oauth_ck( $uid, $id ) { return 'mwm_at_' . md5( $uid . '|' . $id ); }
/** Jeton d'accès valide pour une boîte OAuth (renouvelé si nécessaire) : chaîne ou WP_Error */
function mwm_oauth_token( $box ) {
	$uid = (int) $box['wp_user_id']; $id = (int) $box['id'];
	$c = get_transient( mwm_oauth_ck( $uid, $id ) );
	if ( is_array( $c ) && $c[1] > time() ) { return $c[0]; }
	$cfg = mwm_oauth_cfg( $box['oauth']['k'] );
	if ( ! $cfg ) { return mwm_err( 'La connexion OAuth n\'est plus configurée : contactez l\'administrateur.', 502, 'ext' ); }
	$j = mwm_oauth_post( $cfg['token'], array( 'grant_type' => 'refresh_token', 'refresh_token' => mwm_decrypt( $box['oauth']['rt'] ), 'client_id' => $cfg['id'], 'client_secret' => $cfg['secret'] ) );
	if ( is_wp_error( $j ) ) { return mwm_err( 'Autorisation expirée ou retirée chez l\'hébergeur : retirez puis rajoutez cette adresse. (' . $j->get_error_message() . ')', 502, 'ext' ); }
	if ( ! empty( $j['refresh_token'] ) ) {
		$list = mwm_ext_all( $uid );
		foreach ( $list as $i => $x ) { if ( (int) $x['id'] === $id && ! empty( $x['oauth'] ) ) { $list[ $i ]['oauth']['rt'] = mwm_encrypt( $j['refresh_token'] ); } }
		mwm_ext_save( $list, $uid );
	}
	set_transient( mwm_oauth_ck( $uid, $id ), array( $j['access_token'], time() + (int) ( $j['expires_in'] ?? 3000 ) - 120 ), 3000 );
	return $j['access_token'];
}
/** Test de connexion d'une boîte OAuth (réception puis envoi) : true ou message d'erreur */
function mwm_oauth_test( $box ) {
	$t = mwm_oauth_token( $box );
	if ( is_wp_error( $t ) ) { return $t->get_error_message(); }
	$im = new MWM_Imap();
	if ( ! $im->connect( $box['imap'][0], (int) $box['imap'][1], $box['imap'][2], true ) ) { return 'Serveur IMAP : ' . $im->error; }
	if ( ! $im->login_xoauth2( $box['email'], $t ) ) { $s = $im->server_msg; $im->logout(); return 'Connexion OAuth refusée par ' . $box['imap'][0] . ( '' !== $s ? ' (' . $s . ')' : '' ) . '. Vérifiez que l\'accès IMAP est autorisé pour ce compte.'; }
	$im->logout();
	try {
		$m = mwm_phpmailer();
		mwm_smtp_setup( $m, $box['email'], $t, $box );
		if ( ! $m->smtpConnect() ) { return 'Serveur SMTP : connexion OAuth refusée.'; }
		$m->smtpClose();
	} catch ( Exception $e ) { return 'Serveur SMTP : ' . $e->getMessage(); }
	return true;
}

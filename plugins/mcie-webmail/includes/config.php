<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mwm_defaults() {
	return array(
		'db_host' => 'localhost', 'db_port' => 3306, 'db_name' => 'mailserver', 'db_user' => 'mailadmin', 'db_pass' => '', 'db_prefix' => 'mail_',
		'imap_host' => 'localhost', 'imap_port' => 993, 'imap_enc' => 'ssl', 'imap_verify' => 1,
		'smtp_host' => 'localhost', 'smtp_port' => 587, 'smtp_enc' => 'tls', 'smtp_auth' => 1, 'smtp_verify' => 1,
		'master_user' => 'webmail', 'master_pass' => '', 'master_sep' => '*',
		'default_domain' => '', 'default_quota' => 1024, 'ldap_sync' => 1, 'ldap_mail_attr' => 'mail2',
		'per_page' => 30, 'max_attach' => 25, 'session_hours' => 8,
		'vmail_home' => '/var/vmail', 'vmail_uid' => 5000, 'hostname' => '',
		'page_id' => 0, 'ext_on' => 1, 'auto_box' => 0, 'sso_auto' => 1, 'sso_attr' => 'mail2',
		'oauth_g_id' => '', 'oauth_g_secret' => '', 'oauth_m_id' => '', 'oauth_m_secret' => '', 'oauth_m_tenant' => 'common',
	);
}
function mwm_opt( $key = null ) {
	$o = wp_parse_args( (array) get_option( 'mwm_reglages', array() ), mwm_defaults() );
	foreach ( array( 'db_pass', 'master_pass', 'oauth_g_secret', 'oauth_m_secret' ) as $k ) { $o[ $k ] = mwm_decrypt( (string) $o[ $k ] ); }
	return null === $key ? $o : ( $o[ $key ] ?? null );
}
function mwm_save_opts( $in ) {
	$cur = (array) get_option( 'mwm_reglages', array() );
	$def = mwm_defaults();
	$new = $cur;
	foreach ( $def as $k => $v ) {
		if ( ! array_key_exists( $k, $in ) ) { continue; }
		$val = $in[ $k ];
		if ( in_array( $k, array( 'db_pass', 'master_pass', 'oauth_g_secret', 'oauth_m_secret' ), true ) ) {
			if ( '' === (string) $val ) { continue; } /* champ vide : on garde l'ancien mot de passe */
			$new[ $k ] = mwm_encrypt( (string) $val );
			continue;
		}
		if ( is_int( $v ) ) { $new[ $k ] = (int) $val; } else { $new[ $k ] = sanitize_text_field( (string) $val ); }
	}
	foreach ( array( 'imap_verify', 'smtp_verify', 'smtp_auth', 'ldap_sync', 'ext_on', 'auto_box', 'sso_auto' ) as $k ) { if ( array_key_exists( $k, $in ) ) { $new[ $k ] = empty( $in[ $k ] ) ? 0 : 1; } }
	$new['db_prefix'] = preg_replace( '/[^A-Za-z0-9_]/', '', (string) ( $new['db_prefix'] ?? 'mail_' ) );
	$new['default_domain'] = strtolower( trim( (string) ( $new['default_domain'] ?? '' ) ) );
	update_option( 'mwm_reglages', $new, false );
}

/* Chiffrement des mots de passe stockés (clé dérivée des clés du site) */
function mwm_key() { return hash( 'sha256', ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '' ) . 'mwm', true ); }
function mwm_encrypt( $plain ) {
	if ( '' === $plain ) { return ''; }
	$iv = random_bytes( 16 );
	$c  = openssl_encrypt( $plain, 'aes-256-cbc', mwm_key(), OPENSSL_RAW_DATA, $iv );
	return false === $c ? '' : 'enc:' . base64_encode( $iv . $c );
}
function mwm_decrypt( $val ) {
	if ( 0 !== strpos( $val, 'enc:' ) ) { return $val; }
	$raw = base64_decode( substr( $val, 4 ), true );
	if ( false === $raw || strlen( $raw ) < 17 ) { return ''; }
	$p = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', mwm_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
	return false === $p ? '' : $p;
}

/* Journal d'administration (200 dernières actions) */
function mwm_log( $action, $detail = '' ) {
	$l = (array) get_option( 'mwm_journal', array() );
	$u = wp_get_current_user();
	array_unshift( $l, array( 't' => time(), 'u' => $u && $u->ID ? $u->user_login : 'système', 'a' => $action, 'd' => $detail ) );
	update_option( 'mwm_journal', array_slice( $l, 0, 200 ), false );
}

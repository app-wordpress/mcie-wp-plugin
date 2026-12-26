<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mwm_phpmailer() {
	if ( ! class_exists( 'PHPMailer\PHPMailer\PHPMailer' ) ) {
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
	}
	return new PHPMailer\PHPMailer\PHPMailer( true );
}
function mwm_smtp_setup( $m, $user, $pass, $box = null ) {
	$o = mwm_opt();
	if ( $box && ! empty( $box['ext'] ) ) {
		$m->isSMTP(); $m->Host = $box['smtp'][0]; $m->Port = (int) $box['smtp'][1];
		$m->SMTPSecure = 'ssl' === $box['smtp'][2] ? 'ssl' : ( 'tls' === $box['smtp'][2] ? 'tls' : '' ); $m->SMTPAutoTLS = in_array( $box['smtp'][2], array( 'ssl', 'tls' ), true );
		$m->SMTPAuth = true; $m->Username = $user; $m->Password = $pass; $m->Timeout = 25; $m->CharSet = 'UTF-8';
		if ( ! empty( $box['oauth'] ) ) { require_once MWM_DIR . 'includes/oauth-tp.php'; $m->AuthType = 'XOAUTH2'; $m->setOAuth( new MWM_OAuth_TP( $user, $pass ) ); }
		return;
	}
	$m->isSMTP();
	$m->Host = $o['smtp_host']; $m->Port = (int) $o['smtp_port'];
	$m->SMTPSecure = 'ssl' === $o['smtp_enc'] ? 'ssl' : ( 'tls' === $o['smtp_enc'] ? 'tls' : '' );
	$m->SMTPAutoTLS = in_array( $o['smtp_enc'], array( 'tls', 'ssl' ), true );
	$m->SMTPAuth = (bool) $o['smtp_auth'];
	if ( $m->SMTPAuth ) { $m->Username = $user; $m->Password = $pass; }
	if ( ! $o['smtp_verify'] ) { $m->SMTPOptions = array( 'ssl' => array( 'verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true ) ); }
	$m->Timeout = 25; $m->CharSet = 'UTF-8';
}
function mwm_addr_list( $v ) {
	$out = array();
	foreach ( (array) $v as $x ) { foreach ( mwm_parse_addresses( (string) $x ) as $a ) { if ( is_email( $a['email'] ) ) { $out[] = $a; } } }
	return $out;
}

/**
 * Construit (sans envoyer) un message : $p = from_name, to[], cc[], bcc[], subject, html, in_reply_to, references,
 * $files = fichiers téléversés ($_FILES['files']), $fwd = pièces transmises array(name,type,data)
 */
function mwm_build_mail( $box, $p, $files, $fwd, $creds ) {
	$m = mwm_phpmailer();
	mwm_smtp_setup( $m, $creds[0], $creds[1], $box );
	$name = sanitize_text_field( (string) ( $p['from_name'] ?? $box['name'] ) );
	$m->setFrom( $box['email'], $name, false );
	$n = 0;
	foreach ( array( 'to' => 'addAddress', 'cc' => 'addCC', 'bcc' => 'addBCC' ) as $f => $fn ) {
		foreach ( mwm_addr_list( $p[ $f ] ?? array() ) as $a ) { $m->$fn( $a['email'], $a['name'] ); $n++; }
	}
	$m->Subject = sanitize_text_field( (string) ( $p['subject'] ?? '' ) );
	$html = mwm_sanitize_html( (string) ( $p['html'] ?? '' ), array(), true );
	$m->isHTML( true );
	$m->Body    = '<div>' . $html . '</div>';
	$m->AltBody = mwm_html_to_text( $html );
	if ( ! empty( $p['in_reply_to'] ) ) {
		$m->addCustomHeader( 'In-Reply-To', preg_replace( '/[\r\n]+/', ' ', (string) $p['in_reply_to'] ) );
		$m->addCustomHeader( 'References', preg_replace( '/[\r\n]+/', ' ', trim( (string) ( $p['references'] ?? '' ) . ' ' . $p['in_reply_to'] ) ) );
	}
	$m->addCustomHeader( 'X-Mailer', 'MCIE Webmail ' . MWM_VERSION );
	$total = 0; $max = max( 1, (int) mwm_opt( 'max_attach' ) ) * 1048576;
	if ( ! empty( $files['name'] ) ) {
		foreach ( (array) $files['name'] as $i => $fn ) {
			if ( empty( $files['tmp_name'][ $i ] ) || UPLOAD_ERR_OK !== (int) $files['error'][ $i ] || ! is_uploaded_file( $files['tmp_name'][ $i ] ) ) { continue; }
			$total += (int) $files['size'][ $i ];
			if ( $total > $max ) { throw new Exception( 'Pièces jointes trop volumineuses (maximum ' . size_format( $max ) . ').' ); }
			$m->addAttachment( $files['tmp_name'][ $i ], sanitize_file_name( wp_unslash( $fn ) ) );
		}
	}
	foreach ( $fwd as $a ) {
		$total += strlen( $a['data'] );
		if ( $total > $max ) { throw new Exception( 'Pièces jointes trop volumineuses (maximum ' . size_format( $max ) . ').' ); }
		$m->addStringAttachment( $a['data'], $a['name'], 'base64', $a['type'] );
	}
	return array( $m, $n );
}

/** Enregistre les destinataires récents dans le carnet automatique de l'utilisateur */
function mwm_remember_recipients( $p ) {
	$uid = get_current_user_id();
	$r = array_filter( (array) get_user_meta( $uid, 'mwm_recents', true ), function ( $x ) { return is_array( $x ) && isset( $x['email'], $x['t'] ); } );
	foreach ( array_merge( mwm_addr_list( $p['to'] ?? array() ), mwm_addr_list( $p['cc'] ?? array() ) ) as $a ) {
		$r[ strtolower( $a['email'] ) ] = array( 'name' => $a['name'], 'email' => $a['email'], 't' => time() );
	}
	uasort( $r, function ( $x, $y ) { return $y['t'] <=> $x['t']; } );
	update_user_meta( $uid, 'mwm_recents', array_slice( $r, 0, 200, true ) );
}

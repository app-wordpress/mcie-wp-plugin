<?php
/**
 * 1.4.5 — Délivrabilité : les e-mails du site (inscriptions, mots de passe, tickets MCIE Assistance, newsletter…)
 * partent par le serveur MCIE Mail Server en SMTP authentifié, signés DKIM par Rspamd, au lieu de la fonction mail()
 * de PHP du NAS (non signée, adresse d'envoi du NAS : classée en indésirables).
 *
 * Activation : dans wp-config.php
 *   define( 'MWM_SITE_SMTP_USER', 'contact@inframcie.fr' );
 *   define( 'MWM_SITE_SMTP_PASS', 'mot de passe de la boîte contact@' );
 * Serveur, port et chiffrement : ceux de la section « Serveur SMTP » de MCIE Webmail.
 * Adresse d'expédition : MWM_SITE_SMTP_USER (le nom affiché reste celui du site) ; l'adresse de réponse d'origine est conservée.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mwm_site_smtp_on() {
	return defined( 'MWM_SITE_SMTP_USER' ) && defined( 'MWM_SITE_SMTP_PASS' ) && is_email( MWM_SITE_SMTP_USER ) && '' !== (string) MWM_SITE_SMTP_PASS && '' !== (string) mwm_opt( 'smtp_host' );
}

add_action( 'phpmailer_init', function ( $m ) {
	if ( ! mwm_site_smtp_on() || 'smtp' === $m->Mailer && $m->Username ) { return; } /* déjà configuré (envoi du webmail) */
	$o = mwm_opt();
	$m->isSMTP();
	$m->Host       = $o['smtp_host'];
	$m->Port       = (int) $o['smtp_port'];
	$m->SMTPSecure = 'ssl' === $o['smtp_enc'] ? 'ssl' : ( 'tls' === $o['smtp_enc'] ? 'tls' : '' );
	$m->SMTPAutoTLS = in_array( $o['smtp_enc'], array( 'tls', 'ssl' ), true );
	$m->SMTPAuth   = true;
	$m->Username   = MWM_SITE_SMTP_USER;
	$m->Password   = MWM_SITE_SMTP_PASS;
	$m->Timeout    = 20;
	if ( empty( $o['smtp_verify'] ) ) { $m->SMTPOptions = array( 'ssl' => array( 'verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true ) ); }
	/* expéditeur = boîte du domaine (SPF/DKIM alignés) ; ancienne adresse gardée en « Répondre à » */
	$from = strtolower( (string) $m->From );
	if ( $from !== strtolower( MWM_SITE_SMTP_USER ) ) {
		if ( $from && is_email( $from ) && 0 !== strpos( $from, 'wordpress@' ) && ! $m->getReplyToAddresses() ) { $m->addReplyTo( $from, $m->FromName ); }
		$m->From = MWM_SITE_SMTP_USER;
	}
	$m->Sender = MWM_SITE_SMTP_USER;
	if ( '' === (string) $m->FromName || 'WordPress' === $m->FromName ) { $m->FromName = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ); }
}, 999 );

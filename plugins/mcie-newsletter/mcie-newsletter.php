<?php
/**
 * Plugin Name: MCIE Newsletter
 * Description: Newsletter complète : formulaire d'inscription (shortcode), double confirmation par e-mail (RGPD), thèmes au choix, désinscription en un clic, envoi par lots, annonce automatique des nouveaux articles et serveur SMTP intégré.
 * Version: 1.10.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: INFRAMCIE
 * License: GPL-2.0-or-later
 * Text Domain: mcie-newsletter
 */

defined( 'ABSPATH' ) || exit;

define( 'MCIENL_VERSION', '1.10.0' );
require_once __DIR__ . '/includes/numero-1.php';
require_once __DIR__ . '/includes/culture.php';
require_once __DIR__ . '/includes/numero-2.php';
require_once __DIR__ . '/includes/numero-3.php';
require_once __DIR__ . '/includes/numero-4.php';
require_once __DIR__ . '/includes/numero-5.php'; /* 1.10.0 : du Bac+1 au Bac+5 */
require_once __DIR__ . '/includes/lettres.php';
require_once __DIR__ . '/includes/hebdo.php';
define( 'MCIENL_DB', 1 );
define( 'MCIENL_FILE', __FILE__ );

/* ------------------------------------------------------------------ */
/* Réglages                                                            */
/* ------------------------------------------------------------------ */
function mcienl_defaults() {
	return array(
		'nom_exp'       => '',
		'email_exp'     => '',
		'reply'         => '',
		'sujets'        => "articles|Nouveaux articles|Chaque nouvel article publié sur le site\nactualites|Actualités|Les nouveautés et annonces importantes\nculture|Culture|Histoire de l’informatique, personnalités et grandes idées",
		'auto_articles' => 'non',
		'pied'          => 'non',
		'auto_comptes'  => 'non',
		'politique'     => '',
		'lot'           => 40,
		'jour_max'      => 0,
		'smtp_actif'    => 'non',
		'smtp_hote'     => '',
		'smtp_port'     => 587,
		'smtp_secu'     => 'tls',
		'smtp_user'     => '',
		'smtp_pass'     => '',
		'sans_reponse'  => 'oui', /* 1.8.0 : les abonnés ne peuvent pas répondre */
	);
}
function mcienl_opt( $k ) {
	$o = wp_parse_args( (array) get_option( 'mcienl_opts', array() ), mcienl_defaults() );
	return $o[ $k ] ?? null;
}
function mcienl_site() { return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ); }
function mcienl_table() { global $wpdb; return $wpdb->prefix . 'mcienl_abonnes'; }

/** Thèmes proposés : un par ligne « identifiant|Libellé|Description » */
function mcienl_sujets() {
	$out = array();
	foreach ( preg_split( '/\r?\n/', (string) mcienl_opt( 'sujets' ) ) as $l ) {
		$p = array_map( 'trim', explode( '|', $l ) );
		$k = sanitize_key( $p[0] ?? '' );
		if ( '' === $k || '' === ( $p[1] ?? '' ) ) { continue; }
		$out[ $k ] = array( $p[1], $p[2] ?? '' );
	}
	return $out ?: array( 'general' => array( 'Newsletter', '' ) );
}

function mcienl_lien( $action, $jeton ) { return add_query_arg( array( 'mcienl' => $action, 'jeton' => $jeton ), home_url( '/' ) ); }

/** Adresse IP du visiteur (derrière un proxy inverse local : X-Forwarded-For) */
function mcienl_ip() {
	$remote = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore
	$proxy  = filter_var( $remote, FILTER_VALIDATE_IP ) && ! filter_var( $remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	if ( $proxy ) {
		foreach ( array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ) as $h ) {
			if ( empty( $_SERVER[ $h ] ) ) { continue; }
			foreach ( array_map( 'trim', explode( ',', (string) $_SERVER[ $h ] ) ) as $ip ) { // phpcs:ignore
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) { return $ip; }
			}
		}
	}
	return $remote;
}

/* ------------------------------------------------------------------ */
/* Base de données                                                     */
/* ------------------------------------------------------------------ */
function mcienl_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . mcienl_table() . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		email varchar(190) NOT NULL,
		sujets varchar(255) NOT NULL DEFAULT '',
		statut varchar(12) NOT NULL DEFAULT 'attente',
		jeton varchar(64) NOT NULL,
		cree datetime NOT NULL,
		confirme datetime NULL,
		source varchar(12) NOT NULL DEFAULT 'formulaire',
		PRIMARY KEY  (id),
		UNIQUE KEY email (email),
		KEY statut (statut)
	) " . $wpdb->get_charset_collate() . ';' );
	update_option( 'mcienl_db', MCIENL_DB, false );
}
register_activation_hook( __FILE__, 'mcienl_install' );
add_action( 'plugins_loaded', function () { if ( (int) get_option( 'mcienl_db' ) !== MCIENL_DB ) { mcienl_install(); } } );

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'mcienl_menage' ) ) { wp_schedule_event( time() + 600, 'daily', 'mcienl_menage' ); }
} );
add_action( 'mcienl_menage', function () {
	global $wpdb; /* demandes non confirmées effacées après 7 jours */
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . mcienl_table() . " WHERE statut = 'attente' AND cree < %s", wp_date( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore
} );
register_deactivation_hook( __FILE__, function () { wp_clear_scheduled_hook( 'mcienl_menage' ); wp_clear_scheduled_hook( 'mcienl_lot' ); } );

/* Liste des personnes désinscrites (empreintes) : jamais réinscrites automatiquement */
function mcienl_cle( $e ) { return hash( 'sha256', strtolower( trim( (string) $e ) ) ); }
function mcienl_refus_ajouter( $e ) { $l = (array) get_option( 'mcienl_refus', array() ); $l[ mcienl_cle( $e ) ] = time(); update_option( 'mcienl_refus', $l, false ); }
function mcienl_refus_retirer( $e ) { $l = (array) get_option( 'mcienl_refus', array() ); unset( $l[ mcienl_cle( $e ) ] ); update_option( 'mcienl_refus', $l, false ); }
function mcienl_refuse( $e ) { return isset( ( (array) get_option( 'mcienl_refus', array() ) )[ mcienl_cle( $e ) ] ); }

/** Ajoute une adresse déjà confirmée (tous les thèmes). Retourne l'id, 0 si déjà présente ou désinscrite. */
function mcienl_ajouter( $email, $source ) {
	global $wpdb;
	$email = strtolower( sanitize_email( $email ) );
	if ( ! is_email( $email ) || mcienl_refuse( $email ) ) { return 0; }
	$t  = mcienl_table();
	$ex = $wpdb->get_row( $wpdb->prepare( "SELECT id, statut FROM $t WHERE email = %s", $email ) ); // phpcs:ignore
	if ( $ex ) {
		if ( 'actif' === $ex->statut ) { return 0; }
		$wpdb->update( $t, array( 'statut' => 'actif', 'confirme' => current_time( 'mysql' ), 'source' => $source ), array( 'id' => $ex->id ) ); // phpcs:ignore
		return (int) $ex->id;
	}
	$ok = $wpdb->insert( $t, array( 'email' => $email, 'sujets' => implode( ',', array_keys( mcienl_sujets() ) ), 'statut' => 'actif', 'jeton' => wp_generate_password( 40, false ), 'cree' => current_time( 'mysql' ), 'confirme' => current_time( 'mysql' ), 'source' => $source ) ); // phpcs:ignore
	return $ok ? (int) $wpdb->insert_id : 0;
}

/* ------------------------------------------------------------------ */
/* Envoi des e-mails (SMTP intégré, expéditeur, en-têtes)              */
/* ------------------------------------------------------------------ */
add_action( 'phpmailer_init', function ( $pm ) {
	$GLOBALS['mcienl_pm'] = true; /* le message est bien arrivé jusqu'à PHPMailer */
	if ( 'oui' !== mcienl_opt( 'smtp_actif' ) || '' === trim( (string) mcienl_opt( 'smtp_hote' ) ) ) { return; }
	$pm->isSMTP();
	$pm->Host = trim( (string) mcienl_opt( 'smtp_hote' ) );
	$pm->Port = (int) mcienl_opt( 'smtp_port' ) ?: 587;
	$secu     = (string) mcienl_opt( 'smtp_secu' );
	$pm->SMTPSecure  = in_array( $secu, array( 'tls', 'ssl' ), true ) ? $secu : '';
	$pm->SMTPAutoTLS = 'tls' === $secu;
	if ( '' !== (string) mcienl_opt( 'smtp_user' ) ) {
		$pm->SMTPAuth = true;
		$pm->Username = (string) mcienl_opt( 'smtp_user' );
		$pm->Password = (string) mcienl_opt( 'smtp_pass' );
	}
}, 9998 );
/* Diagnostic : configuration réellement utilisée par PHPMailer (toutes extensions confondues) et réponses du serveur SMTP */
add_action( 'phpmailer_init', function ( $pm ) {
	if ( empty( $GLOBALS['mcienl_en_envoi'] ) ) { return; }
	$GLOBALS['mcienl_smtp_log'] = array();
	$GLOBALS['mcienl_pm_info']  = ( 'smtp' === $pm->Mailer ? 'SMTP ' . $pm->Host . ':' . $pm->Port . ( $pm->SMTPSecure ? ' (' . $pm->SMTPSecure . ')' : '' ) . ( $pm->SMTPAuth ? ', identifiant ' . $pm->Username : ', sans authentification' ) : 'PHP mail() du serveur' ) . ' · expéditeur ' . $pm->From . ( $pm->Sender ? ' · retour ' . $pm->Sender : '' );
	if ( 'smtp' === $pm->Mailer ) {
		$pm->SMTPDebug   = 2;
		$pm->Debugoutput = function ( $str ) { $GLOBALS['mcienl_smtp_log'][] = trim( (string) $str ); };
	}
}, 10000 );
/**
 * Adresse d'expédition réellement utilisée. Sans SMTP, un expéditeur d'un AUTRE domaine (ex. une adresse icloud.com ou gmail.com
 * envoyée depuis le serveur du site) est rejeté ou classé en spam (SPF/DMARC) sans erreur visible : on garde alors l'adresse du site
 * et l'adresse choisie devient l'adresse de réponse.
 */
function mcienl_expediteur_reel() {
	$e = (string) mcienl_opt( 'email_exp' );
	if ( ! is_email( $e ) ) { return ''; }
	$smtp = 'oui' === mcienl_opt( 'smtp_actif' ) && '' !== trim( (string) mcienl_opt( 'smtp_hote' ) );
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$dom  = strtolower( substr( strrchr( $e, '@' ), 1 ) );
	$meme = $dom === $host || '.' . $dom === substr( $host, -strlen( $dom ) - 1 ) || '.' . $host === substr( $dom, -strlen( $host ) - 1 );
	return ( $smtp || $meme ) ? $e : '';
}
add_filter( 'wp_mail_from', function ( $e ) { if ( empty( $GLOBALS['mcienl_en_envoi'] ) ) { return $e; } $r = mcienl_expediteur_reel(); return '' !== $r ? $r : $e; }, 99 );
add_filter( 'wp_mail_from_name', function ( $n ) { return ( ! empty( $GLOBALS['mcienl_en_envoi'] ) && '' !== trim( (string) mcienl_opt( 'nom_exp' ) ) ) ? mcienl_opt( 'nom_exp' ) : $n; }, 99 );
add_action( 'wp_mail_failed', function ( $e ) { $GLOBALS['mcienl_erreur'] = is_wp_error( $e ) ? $e->get_error_message() : ''; } );

function mcienl_gabarit( $titre, $corps, $jeton = '' ) {
	$pied = $jeton
		? sprintf( 'Vous recevez cet e-mail car vous êtes inscrit à la newsletter de %1$s. <a href="%2$s" style="color:#5a667d">Se désinscrire</a> · <a href="%3$s" style="color:#5a667d">Changer mes thèmes</a>', esc_html( mcienl_site() ), esc_url( mcienl_lien( 'desinscrire', $jeton ) ), esc_url( mcienl_lien( 'preferences', $jeton ) ) )
		: esc_html( mcienl_site() );
	return '<!doctype html><html lang="fr"><body style="margin:0;background:#f5f7fb;font-family:Arial,Helvetica,sans-serif;color:#0e1726">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f7fb;padding:24px 12px"><tr><td align="center">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;background:#ffffff;border:1px solid #dde3ee;border-radius:14px">'
		. '<tr><td style="padding:22px 28px;border-bottom:3px solid #2457ff"><b style="font-size:18px">' . esc_html( mcienl_site() ) . '</b><br><span style="font-size:12px;color:#5a667d;letter-spacing:.08em;text-transform:uppercase">Newsletter</span></td></tr>'
		. '<tr><td style="padding:26px 28px;font-size:15px;line-height:1.6"><h1 style="font-size:21px;margin:0 0 14px">' . esc_html( $titre ) . '</h1>' . $corps . '</td></tr>'
		. '<tr><td style="padding:16px 28px;border-top:1px solid #dde3ee;font-size:12px;color:#5a667d;line-height:1.5">' . $pied . ( 'oui' === mcienl_opt( 'sans_reponse' ) ? '<br>Ce message est envoyé par une adresse qui ne reçoit pas les réponses : merci de ne pas y répondre. Pour nous écrire, utilisez la page Contact du site.' : '' ) . '</td></tr>'
		. '</table></td></tr></table></body></html>';
}

/* 1.8.0 – Expéditeur newsletter@inframcie.fr ; mot de passe SMTP : celui déjà enregistré (identique à contact@inframcie.fr) */
const MCIENL_EXPEDITEUR   = 'newsletter@inframcie.fr';
const MCIENL_SANS_REPONSE = 'ne-pas-repondre@inframcie.fr';
add_action( 'init', function () {
	if ( get_option( 'mcienl_exp_v18' ) ) { return; }
	$o = (array) get_option( 'mcienl_opts', array() );
	$o['email_exp']    = MCIENL_EXPEDITEUR;
	$o['reply']        = '';
	$o['sans_reponse'] = 'oui';
	update_option( 'mcienl_opts', $o );
	update_option( 'mcienl_exp_v18', time(), false );
} );
/* Pendant un envoi de newsletter : authentification SMTP avec la boîte de l'expéditeur (même mot de passe), retour et réponse */
add_action( 'phpmailer_init', function ( $pm ) {
	if ( empty( $GLOBALS['mcienl_en_envoi'] ) ) { return; }
	$e = (string) mcienl_opt( 'email_exp' );
	if ( ! is_email( $e ) ) { return; }
	if ( 'smtp' === $pm->Mailer && $pm->SMTPAuth && false !== strpos( (string) $pm->Username, '@' ) ) { $pm->Username = $e; }
	$pm->Sender = $e;
	if ( 'oui' === mcienl_opt( 'sans_reponse' ) ) { $pm->clearReplyTos(); $pm->addReplyTo( MCIENL_SANS_REPONSE, 'Ne pas répondre' ); }
}, 9999 );

function mcienl_envoyer( $email, $sujet, $titre, $corps, $jeton = '' ) {
	$h  = array( 'Content-Type: text/html; charset=UTF-8' );
	$rt = mcienl_opt( 'reply' ) ?: ( ( is_email( mcienl_opt( 'email_exp' ) ) && '' === mcienl_expediteur_reel() ) ? mcienl_opt( 'email_exp' ) : get_option( 'admin_email' ) );
	if ( 'oui' === mcienl_opt( 'sans_reponse' ) ) { $h[] = 'Reply-To: Ne pas répondre <' . MCIENL_SANS_REPONSE . '>'; $h[] = 'X-Auto-Response-Suppress: All'; $h[] = 'Auto-Submitted: auto-generated'; }
	elseif ( is_email( $rt ) ) { $h[] = 'Reply-To: ' . mcienl_site() . ' <' . $rt . '>'; }
	if ( $jeton ) {
		$h[] = 'List-Unsubscribe: <' . mcienl_lien( 'desinscrire', $jeton ) . '>';
		$h[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
	}
	$GLOBALS['mcienl_erreur']   = '';
	$GLOBALS['mcienl_en_envoi'] = true;
	$GLOBALS['mcienl_pm'] = false;
	$ok = wp_mail( $email, $sujet, mcienl_gabarit( $titre, $corps, $jeton ), $h );
	$GLOBALS['mcienl_en_envoi'] = false;
	if ( $ok && empty( $GLOBALS['mcienl_pm'] ) ) {
		/* wp_mail() répond « envoyé » mais rien n'est parti : un filtre a court-circuité l'envoi (ex. MCIE Mailblock en mode silencieux) */
		$ok = false;
		$GLOBALS['mcienl_erreur'] = 'Aucun e-mail transmis : un filtre a bloqué l\'envoi en silence' . ( function_exists( 'mciemb_verifier' ) ? ' (l\'extension MCIE Mailblock est active : consultez ses règles et son journal, et autorisez l\'expéditeur et les destinataires de la newsletter)' : ' (extension de sécurité ou d\'envoi d\'e-mails du site)' ) . '.';
	}
	if ( $ok ) { update_option( 'mcienl_jour', array( wp_date( 'Y-m-d' ), mcienl_envoyes_aujourdhui() + 1 ), false ); }
	$GLOBALS['mcienl_cpt'][ $ok ? 'ok' : 'ko' ] = (int) ( $GLOBALS['mcienl_cpt'][ $ok ? 'ok' : 'ko' ] ?? 0 ) + 1;
	$jr = (array) get_option( 'mcienl_journal', array() );
	array_unshift( $jr, array( 'date' => time(), 'email' => $email, 'sujet' => $sujet, 'ok' => $ok ? 1 : 0, 'err' => $ok ? '' : (string) ( $GLOBALS['mcienl_erreur'] ?: 'wp_mail() a échoué' ),
		'via' => (string) ( $GLOBALS['mcienl_pm_info'] ?? 'PHP mail() du serveur' ),
		'de'  => '' !== mcienl_expediteur_reel() ? mcienl_expediteur_reel() : 'adresse par défaut du site' ) );
	if ( ! $ok ) {
		$rep = array_values( array_filter( (array) ( $GLOBALS['mcienl_smtp_log'] ?? array() ), function ( $l ) { return (bool) preg_match( '/(SERVER -> CLIENT|SMTP ERROR)[^0-9]*[45]\d\d/i', $l ) || preg_match( '/^[45]\d\d[ -]/', $l ); } ) );
		if ( $rep ) { $jr[0]['err'] .= ' — réponse du serveur : ' . implode( ' | ', array_slice( array_map( function ( $l ) { return mb_substr( preg_replace( '/^(SERVER -> CLIENT:|SMTP ERROR:)\s*/i', '', $l ), 0, 200 ); }, $rep ), -3 ) ); }
	}
	update_option( 'mcienl_journal', array_slice( $jr, 0, 30 ), false );
	if ( ! $ok ) {
		$err = (string) ( $GLOBALS['mcienl_erreur'] ?: 'wp_mail() a échoué (serveur d\'envoi non configuré : voir Newsletter > Réglages)' );
		$GLOBALS['mcienl_erreur'] = $err;
		$j = (array) get_option( 'mcienl_erreurs', array() );
		array_unshift( $j, array( 'date' => time(), 'email' => $email, 'erreur' => $err ) );
		update_option( 'mcienl_erreurs', array_slice( $j, 0, 30 ), false );
	}
	return $ok;
}

/* ------------------------------------------------------------------ */
/* Inscription : REST                                                  */
/* ------------------------------------------------------------------ */
add_action( 'rest_api_init', function () {
	register_rest_route( 'mcienl/v1', '/inscription', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'mcienl_inscrire' ) );
} );

function mcienl_inscrire( $r ) {
	global $wpdb;
	if ( '' !== (string) $r->get_param( 'site_web' ) ) { return array( 'ok' => true, 'message' => 'Merci !' ); } /* piège à robots */
	$email = sanitize_email( (string) $r->get_param( 'email' ) );
	if ( ! is_email( $email ) ) { return new WP_Error( 'email', 'Adresse e-mail invalide.', array( 'status' => 400 ) ); }
	if ( ! $r->get_param( 'accord' ) ) { return new WP_Error( 'accord', 'Cochez la case d\'accord pour vous inscrire.', array( 'status' => 400 ) ); }
	$tous = array_keys( mcienl_sujets() );
	$suj  = array_values( array_intersect( $tous, array_map( 'sanitize_key', (array) $r->get_param( 'sujets' ) ) ) );
	if ( ! $suj && 1 === count( $tous ) ) { $suj = $tous; }
	if ( ! $suj ) { return new WP_Error( 'sujets', 'Choisissez au moins un thème.', array( 'status' => 400 ) ); }
	$k = 'mcienl_rl_' . md5( wp_salt() . mcienl_ip() ); /* 5 demandes par heure et par IP */
	$n = (int) get_transient( $k );
	if ( $n >= 5 ) { return new WP_Error( 'trop', 'Trop de demandes, réessayez dans une heure.', array( 'status' => 429 ) ); }
	set_transient( $k, $n + 1, HOUR_IN_SECONDS );

	$t   = mcienl_table();
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE email = %s", $email ) ); // phpcs:ignore
	if ( $row && 'actif' === $row->statut ) {
		mcienl_refus_retirer( $email );
		$wpdb->update( $t, array( 'sujets' => implode( ',', $suj ) ), array( 'id' => $row->id ) ); // phpcs:ignore
		return array( 'ok' => true, 'message' => 'Vous êtes déjà inscrit : vos thèmes ont été mis à jour.' );
	}
	$jeton = $row ? $row->jeton : wp_generate_password( 40, false );
	if ( $row ) { $wpdb->update( $t, array( 'sujets' => implode( ',', $suj ), 'statut' => 'attente', 'cree' => current_time( 'mysql' ) ), array( 'id' => $row->id ) ); } // phpcs:ignore
	else { $wpdb->insert( $t, array( 'email' => $email, 'sujets' => implode( ',', $suj ), 'statut' => 'attente', 'jeton' => $jeton, 'cree' => current_time( 'mysql' ) ) ); } // phpcs:ignore
	$liste = '';
	foreach ( $suj as $s ) { $liste .= '<li>' . esc_html( mcienl_sujets()[ $s ][0] ) . '</li>'; }
	$ok = mcienl_envoyer(
		$email,
		'[' . mcienl_site() . '] Confirmez votre inscription à la newsletter',
		'Confirmez votre inscription',
		'<p>Bonjour,</p><p>Vous avez demandé à recevoir la newsletter de ' . esc_html( mcienl_site() ) . ' sur les thèmes suivants :</p><ul>' . $liste . '</ul>'
		. '<p style="margin:24px 0"><a href="' . esc_url( mcienl_lien( 'confirmer', $jeton ) ) . '" style="background:#2457ff;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;display:inline-block">Confirmer mon inscription</a></p>'
		. '<p style="color:#5a667d;font-size:13px">Si vous n\'êtes pas à l\'origine de cette demande, ignorez cet e-mail : sans confirmation, votre adresse est effacée sous 7 jours.</p>'
	);
	if ( ! $ok ) { return new WP_Error( 'envoi', 'L\'e-mail de confirmation n\'a pas pu être envoyé. Réessayez plus tard ou contactez l\'administrateur du site.', array( 'status' => 500 ) ); }
	return array( 'ok' => true, 'message' => 'Presque fini ! Un e-mail de confirmation vient de vous être envoyé : cliquez sur le lien qu\'il contient pour valider votre inscription.' );
}

/* ------------------------------------------------------------------ */
/* Liens des e-mails : confirmer, se désinscrire, changer ses thèmes   */
/* ------------------------------------------------------------------ */
add_action( 'template_redirect', function () {
	if ( empty( $_GET['mcienl'] ) || empty( $_GET['jeton'] ) ) { return; } // phpcs:ignore
	global $wpdb;
	$act = sanitize_key( wp_unslash( $_GET['mcienl'] ) ); // phpcs:ignore
	$jet = preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_GET['jeton'] ) ); // phpcs:ignore
	$t   = mcienl_table();
	$row = $jet ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE jeton = %s", $jet ) ) : null; // phpcs:ignore
	$post = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ); // phpcs:ignore
	$titre = 'Newsletter';
	$html  = '';
	if ( ! $row ) {
		$html = '<p>Ce lien n\'est plus valable (inscription expirée ou déjà supprimée).</p>';
	} elseif ( 'confirmer' === $act ) {
		if ( 'actif' !== $row->statut ) { $wpdb->update( $t, array( 'statut' => 'actif', 'confirme' => current_time( 'mysql' ) ), array( 'id' => $row->id ) ); } // phpcs:ignore
		mcienl_refus_retirer( $row->email );
		$titre = 'Inscription confirmée';
		$html  = '<p>Merci ! Vous recevrez désormais la newsletter sur les thèmes choisis. Chaque e-mail contient un lien pour vous désinscrire en un clic.</p>';
	} elseif ( 'desinscrire' === $act && ! $post ) {
		/* Simple ouverture du lien : on demande confirmation (les messageries ouvrent les liens pour les analyser) */
		$titre = 'Se désinscrire';
		$html  = '<p>Confirmez la désinscription de <b>' . esc_html( $row->email ) . '</b> : vous ne recevrez plus la newsletter.</p>'
			. '<form method="post"><input type="hidden" name="confirmer" value="1"><p><button type="submit">Confirmer la désinscription</button> <a href="' . esc_url( mcienl_lien( 'preferences', $row->jeton ) ) . '">Changer plutôt mes thèmes</a></p></form>';
	} elseif ( 'desinscrire' === $act ) {
		$wpdb->delete( $t, array( 'id' => $row->id ) ); // phpcs:ignore
		mcienl_refus_ajouter( $row->email );
		if ( empty( $_POST['confirmer'] ) ) { status_header( 200 ); exit; } /* désinscription en un clic depuis la messagerie (List-Unsubscribe-Post) */ // phpcs:ignore
		$titre = 'Désinscription effectuée';
		$html  = '<p>Votre adresse a été supprimée de la liste de diffusion. Vous ne recevrez plus la newsletter.</p>';
	} elseif ( 'preferences' === $act ) {
		if ( $post && check_admin_referer( 'mcienl_pref_' . $row->id ) ) {
			$suj = array_values( array_intersect( array_keys( mcienl_sujets() ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['sujets'] ?? array() ) ) ) ); // phpcs:ignore
			if ( $suj ) { $wpdb->update( $t, array( 'sujets' => implode( ',', $suj ) ), array( 'id' => $row->id ) ); $row->sujets = implode( ',', $suj ); $html .= '<p><b>Vos thèmes ont été enregistrés.</b></p>'; } // phpcs:ignore
		}
		$titre = 'Mes thèmes';
		$cur   = explode( ',', $row->sujets );
		$html .= '<form method="post">' . wp_nonce_field( 'mcienl_pref_' . $row->id, '_wpnonce', true, false );
		foreach ( mcienl_sujets() as $k => $s ) {
			$html .= '<p><label><input type="checkbox" name="sujets[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, $cur, true ), true, false ) . '> <b>' . esc_html( $s[0] ) . '</b>' . ( $s[1] ? ' · ' . esc_html( $s[1] ) : '' ) . '</label></p>';
		}
		$html .= '<p><button type="submit">Enregistrer</button> <a href="' . esc_url( mcienl_lien( 'desinscrire', $row->jeton ) ) . '">Me désinscrire</a></p></form>';
	}
	nocache_headers();
	wp_die( '<h1>' . esc_html( $titre ) . '</h1>' . $html . '<p><a href="' . esc_url( home_url( '/' ) ) . '">← Retour au site</a></p>', esc_html( $titre ), array( 'response' => 200, 'back_link' => false ) );
}, 1 );

/* ------------------------------------------------------------------ */
/* Formulaire : shortcode [mcie_newsletter] et bloc de pied de page    */
/* ------------------------------------------------------------------ */
function mcienl_formulaire( $titre = '' ) {
	static $n = 0; $n++;
	$GLOBALS['mcienl_form_present'] = true;
	$pol = (string) mcienl_opt( 'politique' ) ?: get_privacy_policy_url();
	$suj = mcienl_sujets();
	ob_start(); ?>
	<div class="mcienl-box">
		<?php if ( $titre ) : ?><p class="mcienl-t"><?php echo esc_html( $titre ); ?></p><?php endif; ?>
		<form class="mcienl-form" novalidate>
			<?php if ( count( $suj ) > 1 ) : ?>
			<fieldset><legend>Ce que vous recevrez</legend>
				<?php foreach ( $suj as $k => $s ) : ?>
				<label class="mcienl-opt"><input type="checkbox" name="sujets[]" value="<?php echo esc_attr( $k ); ?>" checked> <span><b><?php echo esc_html( $s[0] ); ?></b><?php echo $s[1] ? ' · ' . esc_html( $s[1] ) : ''; ?></span></label>
				<?php endforeach; ?>
			</fieldset>
			<?php endif; ?>
			<label class="mcienl-email" for="mcienl-e<?php echo (int) $n; ?>">Votre adresse e-mail</label>
			<input id="mcienl-e<?php echo (int) $n; ?>" type="email" name="email" required autocomplete="email" placeholder="prenom.nom@exemple.fr" value="<?php echo esc_attr( is_user_logged_in() ? wp_get_current_user()->user_email : '' ); ?>">
			<div class="mcienl-hp" aria-hidden="true"><label>Site web <input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></div>
			<label class="mcienl-accord"><input type="checkbox" name="accord" value="1" required> <span>J'accepte de recevoir la newsletter. Je peux me désinscrire à tout moment grâce au lien présent dans chaque e-mail.<?php if ( $pol ) : ?> <a href="<?php echo esc_url( $pol ); ?>" target="_blank" rel="noopener">Politique de confidentialité</a><?php endif; ?></span></label>
			<p class="mcienl-msg" role="status" aria-live="polite"></p>
			<button type="submit" class="mcienl-btn">Je m'abonne</button>
			<p class="mcienl-small">Vous recevrez un e-mail pour confirmer votre adresse (double validation).</p>
		</form>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'mcie_newsletter', function ( $a ) { $a = shortcode_atts( array( 'titre' => '' ), $a ); return mcienl_formulaire( $a['titre'] ); } );

add_action( 'wp_footer', function () {
	if ( 'oui' === mcienl_opt( 'pied' ) && empty( $GLOBALS['mcienl_form_present'] ) && ! is_admin() ) {
		echo '<div class="mcienl-pied">' . mcienl_formulaire( 'Abonnez-vous à la newsletter' ) . '</div>'; // phpcs:ignore
	}
	if ( empty( $GLOBALS['mcienl_form_present'] ) ) { return; }
	?>
<style>
.mcienl-box{max-width:560px;margin:1.5em auto;padding:20px 22px;border:1px solid var(--line,#dde3ee);border-radius:14px;background:var(--surface,#fff);color:var(--fg,#0e1726);font-size:15px;line-height:1.5;box-sizing:border-box}
.mcienl-pied{padding:10px 16px}
.mcienl-t{font-weight:700;font-size:1.15em;margin:0 0 10px}
.mcienl-box fieldset{border:0;padding:0;margin:0 0 12px}.mcienl-box legend{font-weight:600;margin-bottom:6px;padding:0}
.mcienl-opt,.mcienl-accord{display:flex;gap:8px;align-items:flex-start;margin:6px 0;font-size:.93em}
.mcienl-email{display:block;font-weight:600;margin:10px 0 4px}
.mcienl-box input[type=email]{width:100%;padding:10px 12px;border:1px solid var(--line,#b8c2d4);border-radius:8px;font-size:1em;box-sizing:border-box;background:var(--surface-2,#fff);color:var(--fg,#0e1726)}
.mcienl-hp{position:absolute!important;left:-9999px;height:0;overflow:hidden}
.mcienl-btn{margin-top:10px;background:#2457ff;color:#fff;border:0;border-radius:8px;padding:11px 20px;font-weight:700;font-size:1em;cursor:pointer}.mcienl-btn:disabled{opacity:.6}
.mcienl-msg{min-height:1.2em;margin:8px 0 0;font-weight:600}.mcienl-msg.ok{color:var(--ok,#0a7a3c)}.mcienl-msg.err{color:var(--err,#c0262d)}
.mcienl-small{font-size:.8em;color:var(--muted,#5a667d);margin:8px 0 0}
</style>
<script>(function(){var U=<?php echo wp_json_encode( esc_url_raw( rest_url( 'mcienl/v1/inscription' ) ) ); ?>;
document.querySelectorAll('.mcienl-form').forEach(function(f){var msg=f.querySelector('.mcienl-msg'),b=f.querySelector('.mcienl-btn');
f.addEventListener('submit',function(e){e.preventDefault();msg.className='mcienl-msg';
if(!f.email.value||!f.email.checkValidity()){msg.textContent='Saisissez une adresse e-mail valide.';msg.classList.add('err');f.email.focus();return;}
if(!f.accord.checked){msg.textContent='Cochez la case d\'accord pour vous inscrire.';msg.classList.add('err');return;}
b.disabled=true;msg.textContent='Envoi…';
fetch(U,{method:'POST',body:new FormData(f),credentials:'omit'}).then(function(r){return r.json().then(function(j){return {ok:r.ok,j:j};});}).then(function(x){b.disabled=false;msg.textContent=x.j.message||'';msg.classList.add(x.ok?'ok':'err');if(x.ok){f.querySelectorAll('fieldset,input,label,.mcienl-small').forEach(function(n){n.hidden=true;});b.hidden=true;}}).catch(function(){b.disabled=false;msg.textContent='Envoi impossible pour le moment, réessayez plus tard.';msg.classList.add('err');});});});})();</script>
	<?php
}, 20 );

/* ------------------------------------------------------------------ */
/* Envoi par lots                                                      */
/* ------------------------------------------------------------------ */
/**
 * 1.8.0 – Lettres de nouveautés ou de veille technologique : envoyées à TOUS les comptes du site,
 * abonnés ou non (sans les abonner), plus les abonnés sans compte. Les adresses désinscrites restent exclues.
 * Reconnues par le thème visé (veille, nouveautes…) ou par l'objet (« veille », « nouveauté(s) »).
 */
function mcienl_tous_comptes( $sujet, $cibles ) {
	$k = array_intersect( array_map( 'sanitize_key', (array) $cibles ), array( 'veille', 'veilles', 'veille_techno', 'veille_technologique', 'nouveautes', 'nouveaute', 'actualites' ) );
	$r = (bool) $k || (bool) preg_match( '/veille|nouveaut/iu', remove_accents( (string) $sujet ) );
	return (bool) apply_filters( 'mcienl_tous_comptes', $r, $sujet, $cibles );
}
function mcienl_programmer( $sujet, $corps, $cibles ) {
	global $wpdb;
	if ( mcienl_tous_comptes( $sujet, $cibles ) ) {
		$n    = mcienl_programmer_comptes( $sujet, $corps );
		$mail = array();
		foreach ( get_users( array( 'fields' => array( 'user_email' ), 'number' => -1 ) ) as $u ) { $mail[ strtolower( trim( (string) $u->user_email ) ) ] = 1; }
		$ids = array();
		foreach ( $wpdb->get_results( 'SELECT id, email FROM ' . mcienl_table() . " WHERE statut = 'actif'" ) as $r ) { // phpcs:ignore
			if ( ! isset( $mail[ strtolower( (string) $r->email ) ] ) ) { $ids[] = (int) $r->id; } /* abonnés sans compte */
		}
		return $n + mcienl_programmer_ids( $sujet, $corps, $ids );
	}
	$ids = array();
	foreach ( $wpdb->get_results( 'SELECT id, sujets FROM ' . mcienl_table() . " WHERE statut = 'actif'" ) as $r ) { // phpcs:ignore
		if ( ! $cibles || array_intersect( $cibles, explode( ',', $r->sujets ) ) ) { $ids[] = (int) $r->id; }
	}
	return mcienl_programmer_ids( $sujet, $corps, $ids );
}
function mcienl_programmer_ids( $sujet, $corps, $ids ) {
	$ids = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
	if ( ! $ids ) { return 0; }
	$file   = (array) get_option( 'mcienl_file', array() );
	$file[] = array( 'sujet' => $sujet, 'corps' => $corps, 'ids' => $ids, 'total' => count( $ids ), 'date' => time() );
	update_option( 'mcienl_file', $file, false );
	if ( ! wp_next_scheduled( 'mcienl_lot' ) ) { wp_schedule_single_event( time() + 5, 'mcienl_lot' ); }
	return count( $ids );
}
/**
 * 1.7.2 – Envoi exceptionnel à TOUS les comptes du site (utilisateurs, techniciens, administrateurs…),
 * abonnés ou non, sans les inscrire. Les adresses désinscrites de la newsletter restent exclues.
 * Retourne le nombre de destinataires.
 */
function mcienl_comptes_destinataires() {
	$ids = array();
	$vus = array();
	foreach ( get_users( array( 'fields' => array( 'ID', 'user_email' ), 'number' => -1 ) ) as $u ) {
		$e = strtolower( trim( (string) $u->user_email ) );
		if ( ! is_email( $e ) || isset( $vus[ $e ] ) || mcienl_refuse( $e ) ) { continue; }
		$vus[ $e ] = 1;
		$ids[]     = (int) $u->ID;
	}
	return $ids;
}
function mcienl_programmer_comptes( $sujet, $corps ) {
	$ids = mcienl_comptes_destinataires();
	if ( ! $ids ) { return 0; }
	$file   = (array) get_option( 'mcienl_file', array() );
	$file[] = array( 'sujet' => $sujet, 'corps' => $corps, 'ids' => $ids, 'total' => count( $ids ), 'date' => time(), 'comptes' => 1 );
	update_option( 'mcienl_file', $file, false );
	if ( ! wp_next_scheduled( 'mcienl_lot' ) ) { wp_schedule_single_event( time() + 5, 'mcienl_lot' ); }
	return count( $ids );
}
/** Envoie tout de suite les premiers lots (jusqu'à $sec secondes) sans attendre WP-Cron ; le reste part par lots ensuite */
function mcienl_envoyer_maintenant( $sec = 20 ) {
	$fin = microtime( true ) + $sec;
	$GLOBALS['mcienl_cpt'] = array( 'ok' => 0, 'ko' => 0 );
	@set_time_limit( $sec + 30 ); // phpcs:ignore
	while ( get_option( 'mcienl_file' ) && (int) get_option( 'mcienl_pause', 0 ) <= time() && microtime( true ) < $fin ) { delete_transient( 'mcienl_verrou' ); mcienl_lot(); }
	$reste = 0;
	foreach ( (array) get_option( 'mcienl_file', array() ) as $j ) { $reste += count( (array) ( $j['ids'] ?? array() ) ); }
	return array( 'ok' => (int) $GLOBALS['mcienl_cpt']['ok'], 'ko' => (int) $GLOBALS['mcienl_cpt']['ko'], 'reste' => $reste );
}
add_action( 'mcienl_lot', 'mcienl_lot' );
/** Nombre d'e-mails remis au serveur d'envoi aujourd'hui */
function mcienl_envoyes_aujourdhui() {
	$c = (array) get_option( 'mcienl_jour', array() );
	return ( ( $c[0] ?? '' ) === wp_date( 'Y-m-d' ) ) ? (int) ( $c[1] ?? 0 ) : 0;
}
function mcienl_lot() {
	global $wpdb;
	if ( get_transient( 'mcienl_verrou' ) ) { return; }
	set_transient( 'mcienl_verrou', 1, 50 );
	update_option( 'mcienl_dernier', time(), false );
	$file = (array) get_option( 'mcienl_file', array() );
	if ( ! $file ) { delete_transient( 'mcienl_verrou' ); return; }
	$t   = mcienl_table();
	$job = &$file[0];
	if ( (int) get_option( 'mcienl_pause', 0 ) > time() ) { delete_transient( 'mcienl_verrou' ); return; } /* serveur en limite : reprise plus tard */
	$lot = array_splice( $job['ids'], 0, max( 1, (int) mcienl_opt( 'lot' ) ) );
	$max = (int) mcienl_opt( 'jour_max' );
	/* 1.9.1 : durée limitée par passage (20 s depuis une page vue, 40 s par WP-Cron) : le serveur n'est plus monopolisé */
	$fin = microtime( true ) + (int) apply_filters( 'mcienl_lot_secondes', wp_doing_cron() ? 40 : 20 );
	foreach ( $lot as $k => $id ) {
		if ( microtime( true ) > $fin ) { $job['ids'] = array_merge( array_slice( $lot, $k ), $job['ids'] ); break; }
		if ( $max > 0 && mcienl_envoyes_aujourdhui() >= $max ) { /* plafond quotidien choisi : le reste repart demain */
			$job['ids'] = array_merge( array_slice( $lot, $k ), $job['ids'] );
			update_option( 'mcienl_pause', strtotime( 'tomorrow', current_time( 'timestamp' ) ) - (int) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS + 300, false ); // phpcs:ignore
			update_option( 'mcienl_pause_motif', 'plafond quotidien de ' . $max . ' e-mails atteint', false );
			break;
		}
		if ( ! empty( $job['comptes'] ) ) {
			/* Envoi exceptionnel : $id est un compte WordPress ; lien de désinscription seulement pour les abonnés */
			$u = get_userdata( $id );
			$r = ( $u && is_email( $u->user_email ) && ! mcienl_refuse( $u->user_email ) )
				? (object) array( 'email' => $u->user_email, 'jeton' => (string) $wpdb->get_var( $wpdb->prepare( "SELECT jeton FROM $t WHERE email = %s AND statut = 'actif'", strtolower( $u->user_email ) ) ) ) // phpcs:ignore
				: null;
		} else {
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT email, jeton FROM $t WHERE id = %d AND statut = 'actif'", $id ) ); // phpcs:ignore
		}
		if ( $r ) {
			$ok = mcienl_envoyer( $r->email, $job['sujet'], preg_replace( '/^\[[^\]]*\]\s*/', '', $job['sujet'] ), $job['corps'], $r->jeton );
			if ( ! $ok && preg_match( '/daily limit|max rcpt|quota|too many|rate limit|sending prohibited|limit exceeded|\b45[0-2]\b|\b550 5\.2\.0|\b550 5\.4\.5/i', (string) $GLOBALS['mcienl_erreur'] ) ) {
				/* limite du serveur d'envoi : on garde ce destinataire et les suivants, et on réessaie plus tard (3 h) */
				$job['ids'] = array_merge( array_slice( $lot, $k ), $job['ids'] );
				update_option( 'mcienl_pause', time() + 3 * HOUR_IN_SECONDS, false );
				update_option( 'mcienl_pause_motif', 'limite du serveur d\'envoi atteinte : ' . mb_substr( (string) $GLOBALS['mcienl_erreur'], -220 ), false );
				break;
			}
			$job['echecs'] = (int) ( $job['echecs'] ?? 0 ) + ( $ok ? 0 : 1 );
		}
	}
	if ( ! $job['ids'] ) {
		$hist = (array) get_option( 'mcienl_hist', array() );
		array_unshift( $hist, array( 'sujet' => $job['sujet'] . ( ! empty( $job['comptes'] ) ? ' (tous les comptes du site)' : '' ), 'total' => $job['total'], 'echecs' => (int) ( $job['echecs'] ?? 0 ), 'date' => time() ) );
		update_option( 'mcienl_hist', array_slice( $hist, 0, 50 ), false );
		array_shift( $file );
	}
	unset( $job );
	update_option( 'mcienl_file', $file, false );
	if ( $file && ! wp_next_scheduled( 'mcienl_lot' ) ) { wp_schedule_single_event( max( time() + 60, (int) get_option( 'mcienl_pause', 0 ) ), 'mcienl_lot' ); }
	delete_transient( 'mcienl_verrou' );
}
/* Rattrapage si WP-Cron ne tourne pas : le lot suivant part à la fin d'une page vue (2 min d'écart) */
add_action( 'shutdown', function () {
	if ( wp_doing_cron() || wp_doing_ajax() || ! get_option( 'mcienl_file' ) ) { return; }
	if ( time() - (int) get_option( 'mcienl_dernier', 0 ) < 120 || (int) get_option( 'mcienl_pause', 0 ) > time() ) { return; }
	if ( function_exists( 'fastcgi_finish_request' ) ) { fastcgi_finish_request(); }
	mcienl_lot();
} );

/* Annonce automatique d'un nouvel article */
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'publish' !== $new || 'publish' === $old || 'post' !== $post->post_type ) { return; }
	return; /* 1.6.7 : plus aucun e-mail automatique à la publication d'un article */
	if ( 'oui' !== mcienl_opt( 'auto_articles' ) || wp_doing_cron() || ! current_user_can( 'publish_posts' ) ) { return; }
	if ( get_post_meta( $post->ID, '_mcienl_annonce', true ) ) { return; }
	update_post_meta( $post->ID, '_mcienl_annonce', time() );
	$img   = get_the_post_thumbnail_url( $post, 'large' );
	$ext   = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( $post->post_content ), 45 );
	$corps = ( $img ? '<p><img src="' . esc_url( $img ) . '" alt="" style="max-width:100%;border-radius:10px"></p>' : '' )
		. '<p>' . esc_html( $ext ) . '</p>'
		. '<p style="margin:22px 0"><a href="' . esc_url( get_permalink( $post ) ) . '" style="background:#2457ff;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;display:inline-block">Lire l\'article</a></p>';
	$suj = mcienl_sujets();
	/* Les articles de la catégorie « Culture » vont aux abonnés du thème « Culture » (1.4.0) */
	if ( isset( $suj['culture'] ) && has_category( 'culture', $post ) ) { $cibles = array( 'culture' ); }
	else { $cibles = isset( $suj['articles'] ) ? array( 'articles' ) : array(); }
	mcienl_programmer( '[' . mcienl_site() . '] ' . wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ), $corps, $cibles );
}, 10, 3 );

/* ------------------------------------------------------------------ */
/* Abonnement des comptes (utilisateurs WordPress, annuaire LDAP)      */
/* ------------------------------------------------------------------ */
function mcienl_bienvenue_sujet() { return '[' . mcienl_site() . '] Vous recevrez désormais notre newsletter'; }
function mcienl_bienvenue_corps() {
	$l = '';
	foreach ( mcienl_sujets() as $s ) { $l .= '<li><b>' . esc_html( $s[0] ) . '</b>' . ( $s[1] ? ' : ' . esc_html( $s[1] ) : '' ) . '</li>'; }
	return '<p>Bonjour,</p><p>En tant qu\'utilisateur de ' . esc_html( mcienl_site() ) . ', vous recevrez désormais notre newsletter :</p><ul>' . $l . '</ul>'
		. '<p>Vous pouvez choisir vos thèmes ou vous désinscrire à tout moment, en un clic, grâce aux liens en bas de cet e-mail et de chaque lettre. Votre adresse n\'est jamais transmise à des tiers.</p>';
}

/** Adresses e-mail de l'annuaire LDAP (si l'extension MCIE LDAP est installée) */
function mcienl_emails_ldap() {
	if ( ! function_exists( 'mciel_connect' ) || ! function_exists( 'mciel_dn' ) || ! function_exists( 'ldap_search' ) ) { return array(); }
	$conn = mciel_connect();
	if ( is_wp_error( $conn ) ) { return $conn; }
	$sr = @ldap_search( $conn, mciel_dn( 'users_dn' ), '(&(objectClass=posixAccount)(mail=*))', array( 'mail', 'shadowexpire', 'sambaacctflags' ) ); // phpcs:ignore
	if ( ! $sr ) { return new WP_Error( 'ldap', ldap_error( $conn ) ); }
	$e = ldap_get_entries( $conn, $sr ); $out = array();
	for ( $i = 0; $i < (int) $e['count']; $i++ ) {
		if ( function_exists( 'mciel_entry_disabled' ) && mciel_entry_disabled( $e[ $i ] ) ) { continue; }
		for ( $j = 0; $j < (int) ( $e[ $i ]['mail']['count'] ?? 0 ); $j++ ) { $out[] = (string) $e[ $i ]['mail'][ $j ]; }
	}
	return $out;
}

/** Inscrit des comptes. $role : '' = tous les rôles. $ldap : inclure l'annuaire LDAP. $prevenir : e-mail d'information. */
function mcienl_importer_comptes( $role = '', $ldap = false, $prevenir = true, $user_ids = null ) {
	$res = array( 'nouveaux' => 0, 'deja' => 0, 'refus' => 0, 'ldap_err' => '' );
	$ids = array();
	$traiter = function ( $email, $src ) use ( &$res, &$ids ) {
		if ( ! is_email( $email ) ) { return; }
		if ( mcienl_refuse( $email ) ) { $res['refus']++; return; }
		$id = mcienl_ajouter( $email, $src );
		if ( $id ) { $res['nouveaux']++; $ids[] = $id; } else { $res['deja']++; }
	};
	$args = array( 'fields' => array( 'user_email' ), 'number' => -1 );
	if ( $role ) { $args['role'] = $role; }
	if ( is_array( $user_ids ) ) { $args['include'] = $user_ids ?: array( 0 ); }
	foreach ( get_users( $args ) as $u ) { $traiter( $u->user_email, 'compte' ); }
	if ( $ldap ) {
		$l = mcienl_emails_ldap();
		if ( is_wp_error( $l ) ) { $res['ldap_err'] = $l->get_error_message(); }
		else { foreach ( array_unique( array_map( 'strtolower', $l ) ) as $m ) { $traiter( $m, 'ldap' ); } }
	}
	if ( $prevenir && $ids ) { mcienl_programmer_ids( mcienl_bienvenue_sujet(), mcienl_bienvenue_corps(), $ids ); }
	return $res;
}
function mcienl_texte_comptes( $r ) {
	return sprintf( '%d compte(s) inscrit(s) ; %d déjà abonné(s) ; %d désinscrit(s) volontairement, non réinscrit(s).', $r['nouveaux'], $r['deja'], $r['refus'] ) . ( $r['ldap_err'] ? ' Annuaire LDAP non lu : ' . $r['ldap_err'] : '' );
}

/** Désabonne des comptes (site, et annuaire LDAP si demandé). $refus : mémoriser le refus pour ne pas les réabonner automatiquement. */
function mcienl_desabonner_comptes( $role = '', $ldap = false, $refus = true, $user_ids = null ) {
	global $wpdb;
	$t   = mcienl_table();
	$res = array( 'retires' => 0, 'absents' => 0, 'ldap_err' => '' );
	$mails = array();
	$args  = array( 'fields' => array( 'user_email' ), 'number' => -1 );
	if ( $role ) { $args['role'] = $role; }
	if ( is_array( $user_ids ) ) { $args['include'] = $user_ids ?: array( 0 ); }
	foreach ( get_users( $args ) as $u ) { $mails[] = strtolower( trim( (string) $u->user_email ) ); }
	if ( $ldap ) {
		$l = mcienl_emails_ldap();
		if ( is_wp_error( $l ) ) { $res['ldap_err'] = $l->get_error_message(); }
		else { foreach ( $l as $m ) { $mails[] = strtolower( trim( (string) $m ) ); } }
	}
	foreach ( array_unique( array_filter( $mails, 'is_email' ) ) as $m ) {
		$n = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE LOWER(email) = %s", $m ) ); // phpcs:ignore
		if ( $n ) { $res['retires']++; } else { $res['absents']++; }
		if ( $refus ) { mcienl_refus_ajouter( $m ); }
	}
	return $res;
}
function mcienl_texte_desabo( $r ) {
	return sprintf( '%d compte(s) désabonné(s) ; %d n\'étai(en)t pas abonné(s).', $r['retires'], $r['absents'] ) . ( $r['ldap_err'] ? ' Annuaire LDAP non lu : ' . $r['ldap_err'] : '' );
}

/* Nouveau compte WordPress : inscription automatique (si activée) */
add_action( 'user_register', function ( $uid ) {
	if ( 'oui' !== mcienl_opt( 'auto_comptes' ) ) { return; }
	$u = get_userdata( $uid );
	if ( $u && ( $id = mcienl_ajouter( $u->user_email, 'compte' ) ) ) { mcienl_programmer_ids( mcienl_bienvenue_sujet(), mcienl_bienvenue_corps(), array( $id ) ); }
}, 20 );

/* Liste des utilisateurs : action groupée « Abonner à la newsletter » */
add_filter( 'bulk_actions-users', function ( $a ) { if ( current_user_can( 'manage_options' ) ) { $a['mcienl_abonner'] = 'Abonner à la newsletter'; $a['mcienl_desabonner'] = 'Désabonner de la newsletter'; } return $a; } );
add_filter( 'handle_bulk_actions-users', function ( $url, $action, $ids ) {
	if ( 'mcienl_desabonner' === $action && current_user_can( 'manage_options' ) ) {
		$r = mcienl_desabonner_comptes( '', false, true, array_map( 'intval', (array) $ids ) );
		return add_query_arg( array( 'mcienl_off' => $r['retires'], 'mcienl_off_d' => $r['absents'] ), $url );
	}
	if ( 'mcienl_abonner' !== $action || ! current_user_can( 'manage_options' ) ) { return $url; }
	$r = mcienl_importer_comptes( '', false, true, array_map( 'intval', (array) $ids ) );
	return add_query_arg( array( 'mcienl_n' => $r['nouveaux'], 'mcienl_d' => $r['deja'] + $r['refus'] ), $url );
}, 10, 3 );
add_action( 'admin_notices', function () {
	if ( isset( $_GET['mcienl_off'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore
		echo '<div class="notice notice-success is-dismissible"><p>Newsletter : <b>' . (int) $_GET['mcienl_off'] . '</b> utilisateur(s) désabonné(s), ' . (int) ( $_GET['mcienl_off_d'] ?? 0 ) . ' n\'étai(en)t pas abonné(s).</p></div>'; // phpcs:ignore
	}
	if ( ! isset( $_GET['mcienl_n'] ) || ! current_user_can( 'manage_options' ) ) { return; } // phpcs:ignore
	echo '<div class="notice notice-success is-dismissible"><p>Newsletter : <b>' . (int) $_GET['mcienl_n'] . '</b> utilisateur(s) abonné(s), ' . (int) ( $_GET['mcienl_d'] ?? 0 ) . ' ignoré(s) (déjà abonnés ou désinscrits).</p></div>'; // phpcs:ignore
} );

/* Bouton « Abonner tout le monde » (profil utilisateur, utilisable de n'importe où) */
add_action( 'admin_post_mcienl_tous', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé' ); }
	check_admin_referer( 'mcienl_tous' );
	$r   = mcienl_importer_comptes( '', true, true );
	$dst = wp_get_referer() ?: admin_url( 'users.php' );
	wp_safe_redirect( add_query_arg( array( 'mcienl_n' => $r['nouveaux'], 'mcienl_d' => $r['deja'] + $r['refus'] ), remove_query_arg( array( 'mcienl_n', 'mcienl_d', 'updated' ), $dst ) ) );
	exit;
} );

/* Bouton « Désabonner tout le monde » (profil utilisateur) */
add_action( 'admin_post_mcienl_tous_off', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé' ); }
	check_admin_referer( 'mcienl_tous_off' );
	$r   = mcienl_desabonner_comptes( '', true, true );
	$dst = wp_get_referer() ?: admin_url( 'users.php' );
	wp_safe_redirect( add_query_arg( array( 'mcienl_off' => $r['retires'], 'mcienl_off_d' => $r['absents'] ), remove_query_arg( array( 'mcienl_n', 'mcienl_d', 'mcienl_off', 'mcienl_off_d', 'updated' ), $dst ) ) );
	exit;
} );

/* Profil utilisateur WordPress : abonnement de la personne + bouton pour abonner tout le monde */
function mcienl_profil_section( $user ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT statut FROM ' . mcienl_table() . ' WHERE email = %s', strtolower( $user->user_email ) ) ); // phpcs:ignore
	wp_nonce_field( 'mcienl_profil_' . $user->ID, 'mcienl_profil_n' );
	echo '<h2>Newsletter</h2><table class="form-table" role="presentation"><tr><th>Abonnement</th><td><input type="hidden" name="mcienl_profil" value="1"><label><input type="checkbox" name="mcienl_abonne" value="1"' . checked( $row && 'actif' === $row->statut, true, false ) . '> Recevoir la newsletter de ' . esc_html( mcienl_site() ) . '</label><p class="description">Adresse : ' . esc_html( $user->user_email ) . '. Désabonnement possible à tout moment depuis chaque e-mail.</p></td></tr>';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<tr><th>Tous les utilisateurs</th><td><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mcienl_tous' ), 'mcienl_tous' ) ) . '" onclick="return confirm(\'Abonner TOUS les comptes (site et LDAP) à la newsletter ?\')">Abonner tout le monde à la newsletter</a><p class="description">Les personnes désinscrites volontairement ne sont pas réinscrites. Un e-mail d\'information avec lien de désinscription est envoyé aux nouveaux abonnés.</p></td></tr>';
		echo '<tr><th>Désabonner tout le monde</th><td><a class="button" style="color:var(--err,#b32d2e);border-color:var(--err,#b32d2e)" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mcienl_tous_off' ), 'mcienl_tous_off' ) ) . '" onclick="return confirm(\'Désabonner TOUS les comptes (site et LDAP) de la newsletter ?\')">Désabonner tous les utilisateurs de la newsletter</a><p class="description">Les adresses sont retirées de la liste et ne seront pas réabonnées automatiquement.</p></td></tr>';
	}
	echo '</table>';
}
add_action( 'show_user_profile', 'mcienl_profil_section', 30 );
add_action( 'edit_user_profile', 'mcienl_profil_section', 30 );
function mcienl_profil_enregistrer( $uid ) {
	if ( empty( $_POST['mcienl_profil'] ) || ! current_user_can( 'edit_user', $uid ) ) { return; } // phpcs:ignore
	if ( ! isset( $_POST['mcienl_profil_n'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mcienl_profil_n'] ) ), 'mcienl_profil_' . $uid ) ) { return; }
	$u = get_userdata( $uid );
	if ( ! $u || ! is_email( $u->user_email ) ) { return; }
	global $wpdb;
	if ( ! empty( $_POST['mcienl_abonne'] ) ) { mcienl_refus_retirer( $u->user_email ); mcienl_ajouter( $u->user_email, 'compte' ); }
	else {
		$wpdb->delete( mcienl_table(), array( 'email' => strtolower( $u->user_email ) ) ); // phpcs:ignore
		mcienl_refus_ajouter( $u->user_email );
	}
}
add_action( 'personal_options_update', 'mcienl_profil_enregistrer' );
add_action( 'edit_user_profile_update', 'mcienl_profil_enregistrer' );

/* ------------------------------------------------------------------ */
/* Administration                                                      */
/* ------------------------------------------------------------------ */
add_action( 'admin_menu', function () { add_menu_page( 'Newsletter', 'Newsletter', 'manage_options', 'mcie-newsletter', 'mcienl_admin', 'dashicons-email-alt', 26 ); } );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $l ) { array_unshift( $l, '<a href="' . esc_url( admin_url( 'admin.php?page=mcie-newsletter&onglet=reglages' ) ) . '">Réglages</a>' ); return $l; } );

add_action( 'admin_post_mcienl', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé' ); }
	check_admin_referer( 'mcienl_admin' );
	global $wpdb;
	$t   = mcienl_table();
	$do  = sanitize_key( $_POST['do'] ?? '' ); // phpcs:ignore
	$msg = '';
	$ong = 'envoyer';
	if ( 'envoyer' === $do || 'test' === $do ) {
		$sujet  = sanitize_text_field( wp_unslash( $_POST['sujet'] ?? '' ) ); // phpcs:ignore
		$corps  = wp_kses_post( wp_unslash( $_POST['corps'] ?? '' ) ); // phpcs:ignore
		$cibles = array_values( array_intersect( array_keys( mcienl_sujets() ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['cibles'] ?? array() ) ) ) ); // phpcs:ignore
		set_transient( 'mcienl_brouillon', compact( 'sujet', 'corps', 'cibles' ), DAY_IN_SECONDS );
		if ( '' === $sujet || '' === trim( wp_strip_all_tags( $corps ) ) ) { $msg = 'vide'; }
		elseif ( 'test' === $do ) {
			$dest = array_values( array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) wp_unslash( $_POST['test_a'] ?? '' ) ) ), 'is_email' ) ); // phpcs:ignore
			if ( ! $dest ) { $dest = array( wp_get_current_user()->user_email ); }
			update_option( 'mcienl_test_a', implode( ', ', $dest ), false );
			$ok = array(); $ko = array();
			foreach ( array_slice( $dest, 0, 5 ) as $d ) {
				$j = (string) $wpdb->get_var( $wpdb->prepare( "SELECT jeton FROM $t WHERE email = %s", $d ) ); // phpcs:ignore
				if ( mcienl_envoyer( $d, '[TEST] ' . $sujet, $sujet, wpautop( $corps ), $j ) ) { $ok[] = $d; } else { $ko[] = $d . ' (' . $GLOBALS['mcienl_erreur'] . ')'; }
			}
			set_transient( 'mcienl_test_res', array( 'ok' => $ok, 'ko' => $ko ), HOUR_IN_SECONDS );
			$msg = $ko ? 'test-ko' : 'test';
		} else {
			$n   = mcienl_programmer( $sujet, wpautop( $corps ), $cibles );
			$msg = 'envoi-' . $n;
			delete_transient( 'mcienl_brouillon' );
			if ( $n ) { set_transient( 'mcienl_envoi_res', mcienl_envoyer_maintenant( 20 ), HOUR_IN_SECONDS ); }
		}
	} elseif ( 'suppr' === $do ) {
		$ong = 'abonnes';
		$em  = $wpdb->get_var( $wpdb->prepare( "SELECT email FROM $t WHERE id = %d", absint( $_POST['id'] ?? 0 ) ) ); // phpcs:ignore
		$wpdb->delete( $t, array( 'id' => absint( $_POST['id'] ?? 0 ) ) ); $msg = 'suppr'; // phpcs:ignore
		if ( $em ) { mcienl_refus_ajouter( $em ); }
	} elseif ( 'ajout' === $do ) {
		$ong = 'abonnes';
		$e = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ); // phpcs:ignore
		if ( is_email( $e ) ) { mcienl_refus_retirer( $e ); mcienl_ajouter( $e, 'manuel' ); $msg = 'ajout'; }
	} elseif ( 'import' === $do ) {
		$ong = 'abonnes';
		if ( empty( $_POST['accord'] ) ) { $msg = 'import-accord'; }
		else {
			$n = 0; $d = 0;
			foreach ( preg_split( '/[\s,;]+/', (string) wp_unslash( $_POST['liste'] ?? '' ) ) as $e ) { // phpcs:ignore
				if ( ! is_email( $e ) ) { continue; }
				if ( mcienl_ajouter( $e, 'import' ) ) { $n++; } else { $d++; }
			}
			set_transient( 'mcienl_import_res', array( $n, $d ), HOUR_IN_SECONDS );
			$msg = 'import';
		}
	} elseif ( 'comptes' === $do ) {
		$ong = 'abonnes';
		$role = sanitize_key( wp_unslash( $_POST['role'] ?? '' ) ); // phpcs:ignore
		set_transient( 'mcienl_comptes_res', mcienl_importer_comptes( $role, ! empty( $_POST['ldap'] ), ! empty( $_POST['prevenir'] ) ), HOUR_IN_SECONDS ); // phpcs:ignore
		$msg = 'comptes';
	} elseif ( 'comptes_off' === $do ) {
		$ong  = 'abonnes';
		$role = sanitize_key( wp_unslash( $_POST['role'] ?? '' ) ); // phpcs:ignore
		set_transient( 'mcienl_desabo_res', mcienl_desabonner_comptes( $role, ! empty( $_POST['ldap'] ), ! empty( $_POST['refus'] ) ), HOUR_IN_SECONDS ); // phpcs:ignore
		$msg = 'comptes_off';
	} elseif ( 'lot' === $do ) {
		delete_option( 'mcienl_pause' ); delete_transient( 'mcienl_verrou' ); mcienl_lot(); $msg = 'lot';
	} elseif ( 'annuler' === $do ) {
		update_option( 'mcienl_file', array(), false ); delete_option( 'mcienl_pause' ); wp_clear_scheduled_hook( 'mcienl_lot' ); $msg = 'annule';
	} elseif ( 'vider_err' === $do ) {
		delete_option( 'mcienl_erreurs' ); delete_option( 'mcienl_journal' ); $msg = 'ok';
	} elseif ( 'reglages' === $do ) {
		$ong = 'reglages';
		$d   = mcienl_defaults();
		$o   = (array) get_option( 'mcienl_opts', array() );
		$o   = wp_parse_args( $o, $d );
		$o['nom_exp']       = sanitize_text_field( wp_unslash( $_POST['nom_exp'] ?? '' ) ); // phpcs:ignore
		$o['email_exp']     = sanitize_email( wp_unslash( $_POST['email_exp'] ?? '' ) ); // phpcs:ignore
		$o['reply']         = sanitize_email( wp_unslash( $_POST['reply'] ?? '' ) ); // phpcs:ignore
		$o['sujets']        = implode( "\n", array_map( 'sanitize_text_field', preg_split( '/\r?\n/', (string) wp_unslash( $_POST['sujets'] ?? $d['sujets'] ) ) ) ); // phpcs:ignore
		$o['auto_articles'] = 'non';
		$o['pied']          = empty( $_POST['pied'] ) ? 'non' : 'oui'; // phpcs:ignore
		$o['auto_comptes']  = empty( $_POST['auto_comptes'] ) ? 'non' : 'oui'; // phpcs:ignore
		$o['politique']     = esc_url_raw( wp_unslash( $_POST['politique'] ?? '' ) ); // phpcs:ignore
		$o['lot']           = min( 500, max( 1, absint( $_POST['lot'] ?? 40 ) ) ); // phpcs:ignore
		$o['jour_max']      = min( 100000, absint( $_POST['jour_max'] ?? 0 ) ); // phpcs:ignore
		$o['smtp_actif']    = empty( $_POST['smtp_actif'] ) ? 'non' : 'oui'; // phpcs:ignore
		$o['smtp_hote']     = sanitize_text_field( wp_unslash( $_POST['smtp_hote'] ?? '' ) ); // phpcs:ignore
		$o['smtp_port']     = absint( $_POST['smtp_port'] ?? 587 ) ?: 587; // phpcs:ignore
		$o['smtp_secu']     = in_array( $_POST['smtp_secu'] ?? '', array( 'tls', 'ssl', 'aucun' ), true ) ? $_POST['smtp_secu'] : 'tls'; // phpcs:ignore
		$o['smtp_user']     = sanitize_text_field( wp_unslash( $_POST['smtp_user'] ?? '' ) ); // phpcs:ignore
		if ( '' !== (string) wp_unslash( $_POST['smtp_pass'] ?? '' ) ) { $o['smtp_pass'] = (string) wp_unslash( $_POST['smtp_pass'] ); } // phpcs:ignore
		update_option( 'mcienl_opts', $o, false );
		$msg = 'reglages';
	} elseif ( 'test_smtp' === $do ) {
		$ong = 'reglages';
		$a   = sanitize_email( wp_unslash( $_POST['smtp_test_a'] ?? '' ) ); // phpcs:ignore
		if ( is_email( $a ) ) {
			update_option( 'mcienl_test_a', $a, false );
			$ok = mcienl_envoyer( $a, '[' . mcienl_site() . '] Test d\'envoi de la newsletter', 'Test réussi', '<p>Si vous lisez ce message, l\'envoi des e-mails fonctionne.</p>' );
			set_transient( 'mcienl_smtp_res', array( 'ok' => $ok, 'a' => $a, 'err' => $GLOBALS['mcienl_erreur'] ), HOUR_IN_SECONDS );
			$msg = 'smtp';
		}
	}
	set_transient( 'mcienl_flash_' . get_current_user_id(), $msg, 300 ); /* le message s'affiche même si l'adresse de retour perd ses paramètres (cache, redirection) */
	wp_safe_redirect( mcienl_url( $ong, array( 'msg' => $msg ) ) );
	exit;
} );

add_action( 'admin_post_mcienl_csv', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé' ); }
	check_admin_referer( 'mcienl_csv' );
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT email, sujets, statut, cree, confirme, source FROM ' . mcienl_table() . ' ORDER BY cree DESC', ARRAY_A ); // phpcs:ignore
	nocache_headers();
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename=newsletter-' . gmdate( 'Y-m-d' ) . '.csv' );
	$o = fopen( 'php://output', 'w' );
	fwrite( $o, "\xEF\xBB\xBF" ); // phpcs:ignore
	fputcsv( $o, array( 'E-mail', 'Thèmes', 'Statut', 'Demande', 'Confirmation', 'Origine' ), ';' );
	foreach ( $rows as $r ) { fputcsv( $o, $r, ';' ); }
	exit;
} );

/**
 * Adresse d'une page de l'interface. Dans l'espace Administration du thème (mcienl_front_render), la base est l'adresse de cet espace ;
 * dans les formulaires, elle revient dans le champ caché « retour » (adresse du même site uniquement).
 */
function mcienl_url( $onglet = 'envoyer', $args = array() ) {
	$b = (string) ( $GLOBALS['mcienl_base'] ?? '' );
	if ( '' === $b && ! empty( $_POST['retour'] ) ) { $b = (string) wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['retour'] ) ), '' ); } // phpcs:ignore
	$args = array_merge( array( 'onglet' => $onglet ), (array) $args );
	if ( '' !== $b ) { return add_query_arg( $args, $b ); }
	return add_query_arg( array_merge( array( 'page' => 'mcie-newsletter' ), $args ), admin_url( 'admin.php' ) );
}
function mcienl_retour_champ() {
	$b = (string) ( $GLOBALS['mcienl_base'] ?? '' );
	return '' === $b ? '' : '<input type="hidden" name="retour" value="' . esc_url( $b ) . '">';
}
/** Interface complète (lettres, envoi, abonnés, réglages) dans une page du site : $base = adresse de la page */
function mcienl_front_render( $base ) {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
	$GLOBALS['mcienl_base'] = $base;
	mcienl_admin();
}

function mcienl_champ_post( $do, $extra = '' ) {
	wp_nonce_field( 'mcienl_admin' );
	echo mcienl_retour_champ(); // phpcs:ignore
	echo '<input type="hidden" name="action" value="mcienl"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">' . $extra; // phpcs:ignore
}

function mcienl_admin() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	global $wpdb;
	$t     = mcienl_table();
	$ong   = sanitize_key( $_GET['onglet'] ?? 'envoyer' ); // phpcs:ignore
	$ong   = in_array( $ong, array( 'envoyer', 'lettres', 'abonnes', 'reglages' ), true ) ? $ong : 'envoyer';
	$msg   = sanitize_key( $_GET['msg'] ?? '' ); // phpcs:ignore
	$fl    = get_transient( 'mcienl_flash_' . get_current_user_id() );
	if ( false !== $fl ) { delete_transient( 'mcienl_flash_' . get_current_user_id() ); if ( '' === $msg ) { $msg = sanitize_key( (string) $fl ); } }
	$actif = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE statut = 'actif'" ); // phpcs:ignore
	$att   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE statut = 'attente'" ); // phpcs:ignore
	$url   = admin_url( 'admin-post.php' );
	$page  = function ( $o ) { return esc_url( mcienl_url( $o ) ); };
	$tr    = (array) get_transient( 'mcienl_test_res' );
	$sr    = (array) get_transient( 'mcienl_smtp_res' );
	$ir    = (array) get_transient( 'mcienl_import_res' );
	$cr    = (array) get_transient( 'mcienl_comptes_res' );
	$dr    = (array) get_transient( 'mcienl_desabo_res' );
	echo '<div class="wrap mcienl-ui">' . ( empty( $GLOBALS['mcienl_base'] ) ? '<h1>Newsletter</h1>' : '' );
	echo '<h2 class="nav-tab-wrapper">';
	foreach ( array( 'envoyer' => 'Écrire et envoyer', 'lettres' => 'Newsletters', 'abonnes' => 'Abonnés (' . $actif . ')', 'reglages' => 'Réglages' ) as $k => $l ) { echo '<a class="nav-tab' . ( $k === $ong ? ' nav-tab-active' : '' ) . '" href="' . $page( $k ) . '">' . esc_html( $l ) . '</a>'; } // phpcs:ignore
	echo '</h2>';
	$notices = array(
		'vide' => array( 'error', 'Indiquez un objet et un message.' ), 'lot' => array( 'success', 'Lot envoyé.' ), 'annule' => array( 'success', 'Envoi annulé.' ),
		'suppr' => array( 'success', 'Abonné supprimé.' ), 'ajout' => array( 'success', 'Abonné ajouté.' ), 'ok' => array( 'success', 'Fait.' ), 'reglages' => array( 'success', 'Réglages enregistrés.' ),
		'comptes' => array( 'success', $cr ? mcienl_texte_comptes( $cr ) : 'Fait.' ),
		'comptes_off' => array( 'success', $dr ? mcienl_texte_desabo( $dr ) : 'Fait.' ),
		'import-accord' => array( 'error', 'Cochez la case certifiant l\'accord des personnes.' ),
		'test' => array( 'success', 'E-mail de test envoyé à : ' . implode( ', ', (array) ( $tr['ok'] ?? array() ) ) . '. Regardez aussi dans les courriers indésirables.' ),
		'test-ko' => array( 'error', 'Échec de l\'envoi du test : ' . implode( ' ; ', (array) ( $tr['ko'] ?? array() ) ) ),
		'import' => array( 'success', ( $ir[0] ?? 0 ) . ' adresse(s) ajoutée(s), ' . ( $ir[1] ?? 0 ) . ' ignorée(s) (déjà présentes ou désinscrites).' ),
		'smtp' => ! empty( $sr['ok'] ) ? array( 'success', 'E-mail de test envoyé à ' . ( $sr['a'] ?? '' ) . '. Vérifiez la boîte de réception et les courriers indésirables.' ) : array( 'error', 'Échec de l\'envoi : ' . ( $sr['err'] ?? '' ) ),
	);
	if ( 0 === strpos( $msg, 'envoi-' ) ) {
		$er = (array) get_transient( 'mcienl_envoi_res' );
		$n  = (int) substr( $msg, 6 );
		if ( ! $n ) { echo '<div class="notice notice-error"><p><b>Aucun destinataire :</b> aucun abonné confirmé ne correspond aux thèmes cochés. Ajoutez des abonnés (onglet Abonnés), y compris votre propre adresse.</p></div>'; }
		else { echo '<div class="notice notice-' . ( ! empty( $er['ko'] ) ? 'warning' : 'success' ) . '"><p>Envoi lancé pour <b>' . $n . '</b> abonné(s) : <b>' . (int) ( $er['ok'] ?? 0 ) . '</b> e-mail(s) remis au serveur d\'envoi' . ( ! empty( $er['ko'] ) ? ', <b>' . (int) $er['ko'] . '</b> échec(s) (détail ci-dessous)' : '' ) . ( ! empty( $er['reste'] ) ? ', ' . (int) $er['reste'] . ' restant(s) partiront par lots' : '' ) . '. « Remis au serveur » ne garantit pas l\'arrivée en boîte de réception : vérifiez aussi les courriers indésirables.</p></div>'; }
	}
	elseif ( isset( $notices[ $msg ] ) ) { echo '<div class="notice notice-' . esc_attr( $notices[ $msg ][0] ) . '"><p>' . esc_html( $notices[ $msg ][1] ) . '</p></div>'; }

	if ( 'lettres' === $ong ) {
		mcienl_lettres_page();
	} elseif ( 'envoyer' === $ong ) {
		$par = array_fill_keys( array_keys( mcienl_sujets() ), 0 );
		foreach ( $wpdb->get_col( "SELECT sujets FROM $t WHERE statut = 'actif'" ) as $s ) { foreach ( explode( ',', $s ) as $x ) { if ( isset( $par[ $x ] ) ) { $par[ $x ]++; } } } // phpcs:ignore
		$br   = (array) get_transient( 'mcienl_brouillon' );
		$file = (array) get_option( 'mcienl_file', array() );
		$hist = (array) get_option( 'mcienl_hist', array() );
		$errs = (array) get_option( 'mcienl_erreurs', array() );
		echo '<p><b>' . (int) $actif . '</b> abonné(s) confirmé(s) · ' . (int) $att . ' en attente de confirmation</p>';
		$jr = (array) get_option( 'mcienl_journal', array() );
		echo '<div class="notice notice-info inline"><p><b>Journal d\'envoi</b> (10 derniers e-mails ; « remis » = accepté par le serveur d\'envoi, pas forcément arrivé)</p>';
		if ( ! $jr ) { echo '<p>Aucun envoi enregistré pour l\'instant : si vous cliquez sur « Envoyer un test » et que rien n\'apparaît ici, l\'action n\'est pas arrivée jusqu\'au serveur.</p>'; }
		else {
			echo '<table class="widefat striped"><thead><tr><th>Date</th><th>À</th><th>Objet</th><th>Résultat</th><th>Via</th><th>De</th></tr></thead><tbody>';
			foreach ( array_slice( $jr, 0, 10 ) as $j ) { echo '<tr><td>' . esc_html( wp_date( 'd/m H:i:s', $j['date'] ) ) . '</td><td>' . esc_html( $j['email'] ) . '</td><td>' . esc_html( $j['sujet'] ) . '</td><td>' . ( $j['ok'] ? 'remis' : '<b>ÉCHEC</b> : ' . esc_html( $j['err'] ) ) . '</td><td>' . esc_html( $j['via'] ) . '</td><td>' . esc_html( $j['de'] ) . '</td></tr>'; }
			echo '</tbody></table>';
		}
		echo '</div>';
		$moi = strtolower( wp_get_current_user()->user_email );
		if ( is_email( $moi ) && 'actif' !== (string) $wpdb->get_var( $wpdb->prepare( "SELECT statut FROM $t WHERE email = %s", $moi ) ) ) { // phpcs:ignore
			echo '<div class="notice notice-warning inline"><p>Votre adresse <b>' . esc_html( $moi ) . '</b> n\'est pas dans la liste des abonnés : vous ne recevrez pas vos propres envois (utilisez « Envoyer un test » ou abonnez-vous). <form method="post" action="' . esc_url( $url ) . '" style="display:inline">'; // phpcs:ignore
			mcienl_champ_post( 'ajout', '<input type="hidden" name="email" value="' . esc_attr( $moi ) . '">' );
			echo '<button class="button">M\'abonner</button></form></p></div>';
		}
		$exp = (string) mcienl_opt( 'email_exp' );
		if ( is_email( $exp ) && '' === mcienl_expediteur_reel() ) {
			echo '<div class="notice notice-warning inline"><p><b>Expéditeur :</b> l\'adresse <b>' . esc_html( $exp ) . '</b> n\'appartient pas au domaine du site et le SMTP n\'est pas activé. Les messages n\'auraient pas été délivrés (rejet SPF/DMARC) : le site utilise donc son adresse par défaut et met <b>' . esc_html( $exp ) . '</b> en adresse de réponse. Pour envoyer réellement depuis cette adresse, activez le SMTP dans <a href="' . $page( 'reglages' ) . '">Réglages</a>.</p></div>'; // phpcs:ignore
		}
		if ( $file && (int) get_option( 'mcienl_pause', 0 ) > time() ) {
			echo '<div class="notice notice-warning inline"><p><b>Envoi en pause</b> : ' . esc_html( (string) get_option( 'mcienl_pause_motif', '' ) ) . '. Reprise automatique vers ' . esc_html( wp_date( 'd/m H:i', (int) get_option( 'mcienl_pause' ) ) ) . ' ; aucun destinataire n\'est perdu. La limite quotidienne est celle de votre fournisseur de messagerie : vous pouvez aussi renseigner un autre serveur SMTP dans les <a href="' . $page( 'reglages' ) . '">Réglages</a>.</p></div>';
		}
		if ( $file ) {
			echo '<div class="notice notice-info inline"><p>Envoi en cours : « ' . esc_html( $file[0]['sujet'] ) . ' » — ' . (int) ( $file[0]['total'] - count( $file[0]['ids'] ) ) . ' / ' . (int) $file[0]['total'] . ' envoyés' . ( ! empty( $file[0]['echecs'] ) ? ' (' . (int) $file[0]['echecs'] . ' échec(s))' : '' ) . '.</p><form method="post" action="' . esc_url( $url ) . '">'; // phpcs:ignore
			mcienl_champ_post( 'lot' );
			echo '<button class="button">Envoyer le lot suivant maintenant</button> <button class="button-link-delete" name="do" value="annuler" onclick="return confirm(\'Annuler les envois en attente ?\')">Annuler l\'envoi</button></form></div>';
		}
		if ( $errs ) {
			echo '<div class="notice notice-warning inline"><p><b>Erreurs d\'envoi récentes</b> : ces e-mails ne sont pas partis. Vérifiez <a href="' . $page( 'reglages' ) . '">les réglages SMTP</a>.</p><ul style="margin-left:18px;list-style:disc">'; // phpcs:ignore
			foreach ( array_slice( $errs, 0, 5 ) as $e ) { echo '<li>' . esc_html( wp_date( 'd/m H:i', $e['date'] ) . ' — ' . $e['email'] . ' : ' . $e['erreur'] ) . '</li>'; }
			echo '</ul><form method="post" action="' . esc_url( $url ) . '">'; // phpcs:ignore
			mcienl_champ_post( 'vider_err' );
			echo '<button class="button-link">Effacer la liste</button></form></div>';
		}
		echo '<h2>Écrire une lettre</h2><form method="post" action="' . esc_url( $url ) . '">'; // phpcs:ignore
		mcienl_champ_post( 'envoyer' );
		echo '<p><label><b>Objet</b><br><input type="text" name="sujet" class="large-text" value="' . esc_attr( $br['sujet'] ?? '' ) . '"></label></p>'; // phpcs:ignore
		wp_editor( $br['corps'] ?? '', 'mcienl_corps', array( 'textarea_name' => 'corps', 'textarea_rows' => 14, 'media_buttons' => current_user_can( 'upload_files' ) ) );
		echo '<p><b>Destinataires</b> (abonnés à au moins un des thèmes cochés ; aucun coché = tous) :<br>';
		foreach ( mcienl_sujets() as $k => $s ) { echo '<label style="margin-right:14px"><input type="checkbox" name="cibles[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, (array) ( $br['cibles'] ?? array() ), true ), true, false ) . '> ' . esc_html( $s[0] ) . ' (' . (int) $par[ $k ] . ')</label>'; } // phpcs:ignore
		echo '</p><p><label><b>Adresse(s) de test</b> (séparées par des virgules, 5 au plus)<br><input type="text" name="test_a" class="regular-text" value="' . esc_attr( (string) get_option( 'mcienl_test_a', wp_get_current_user()->user_email ) ) . '"></label></p>'; // phpcs:ignore
		echo '<p><button class="button" name="do" value="test">Envoyer un test</button> <button class="button button-primary" name="do" value="envoyer" onclick="return confirm(\'Envoyer cette lettre aux abonnés ?\')">Envoyer aux abonnés</button></p></form>';
		if ( $hist ) {
			echo '<h2>Derniers envois</h2><ul>';
			foreach ( array_slice( $hist, 0, 10 ) as $h ) { echo '<li>' . esc_html( wp_date( 'd/m/Y H:i', $h['date'] ) . ' — ' . $h['sujet'] . ' (' . $h['total'] . ' destinataires' . ( ! empty( $h['echecs'] ) ? ', ' . (int) $h['echecs'] . ' échec(s)' : '' ) . ')' ) . '</li>'; }
			echo '</ul>';
		}
	} elseif ( 'abonnes' === $ong ) {
		$rows = $wpdb->get_results( "SELECT * FROM $t ORDER BY cree DESC LIMIT 1000" ); // phpcs:ignore
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mcienl_csv' ), 'mcienl_csv' ) ) . '">Exporter en CSV</a></p>'; // phpcs:ignore
		echo '<div style="background:var(--surface,#fff);color:var(--fg,inherit);border:1px solid var(--line,#c3c4c7);border-left:4px solid #2457ff;padding:12px 16px;margin:12px 0"><h2 style="margin-top:0">Abonner tous les utilisateurs</h2><form method="post" action="' . esc_url( $url ) . '" onsubmit="return confirm(\'Abonner ces comptes à la newsletter ?\')">'; // phpcs:ignore
		mcienl_champ_post( 'comptes' );
		echo '<p><label>Quels comptes : <select name="role"><option value="">Tous les utilisateurs</option>';
		foreach ( wp_roles()->get_names() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '">' . esc_html( translate_user_role( $l ) ) . ' uniquement</option>'; } // phpcs:ignore
		echo '</select></label></p>';
		if ( function_exists( 'mciel_connect' ) ) { echo '<p><label><input type="checkbox" name="ldap" value="1" checked> Inclure aussi les comptes de l\'annuaire LDAP</label></p>'; }
		echo '<p><label><input type="checkbox" name="prevenir" value="1" checked> Prévenir chaque nouvel abonné par e-mail (avec le lien de désinscription)</label></p><p><button class="button button-primary">Inscrire maintenant tous les comptes</button></p><p class="description">Les personnes désinscrites volontairement ne sont jamais réinscrites. Vous pouvez aussi cocher des utilisateurs dans Utilisateurs > action groupée « Abonner à la newsletter ».</p></form></div>';
		echo '<div style="background:var(--surface,#fff);color:var(--fg,inherit);border:1px solid var(--line,#c3c4c7);border-left:4px solid #b32d2e;padding:12px 16px;margin:12px 0"><h2 style="margin-top:0">Désabonner tous les utilisateurs</h2><form method="post" action="' . esc_url( $url ) . '" onsubmit="return confirm(\'Désabonner ces comptes de la newsletter ? Leurs adresses seront retirées de la liste.\')">'; // phpcs:ignore
		mcienl_champ_post( 'comptes_off' );
		echo '<p><label>Quels comptes : <select name="role"><option value="">Tous les utilisateurs</option>';
		foreach ( wp_roles()->get_names() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '">' . esc_html( translate_user_role( $l ) ) . ' uniquement</option>'; } // phpcs:ignore
		echo '</select></label></p>';
		if ( function_exists( 'mciel_connect' ) ) { echo '<p><label><input type="checkbox" name="ldap" value="1" checked> Inclure aussi les comptes de l\'annuaire LDAP</label></p>'; }
		echo '<p><label><input type="checkbox" name="refus" value="1" checked> Ne pas les réabonner automatiquement (inscription groupée, nouveaux comptes)</label></p><p><button class="button" style="color:var(--err,#b32d2e);border-color:var(--err,#b32d2e)">Désabonner maintenant tous les comptes</button></p><p class="description">Seules les adresses des comptes sont retirées ; les abonnés inscrits par le formulaire du site ou ajoutés à la main avec une autre adresse restent abonnés.</p></form></div>';
		echo '<form method="post" action="' . esc_url( $url ) . '" style="margin:8px 0 14px">'; // phpcs:ignore
		mcienl_champ_post( 'ajout' );
		echo '<input type="email" name="email" placeholder="Ajouter une adresse (avec son accord)" class="regular-text"> <button class="button">Ajouter</button></form>';
		echo '<form method="post" action="' . esc_url( $url ) . '" style="margin:0 0 14px">'; // phpcs:ignore
		mcienl_champ_post( 'import' );
		echo '<p><textarea name="liste" rows="3" class="large-text" placeholder="Importer plusieurs adresses : une par ligne ou séparées par des virgules"></textarea><br><label><input type="checkbox" name="accord" value="1"> Je certifie que ces personnes ont donné leur accord pour recevoir la newsletter</label></p><button class="button">Importer</button></form>';
		echo '<table class="widefat striped"><thead><tr><th>E-mail</th><th>Thèmes</th><th>Statut</th><th>Origine</th><th>Inscription</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) { echo '<tr><td colspan="6">Aucun abonné pour le moment.</td></tr>'; }
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( $r->email ) . '</td><td>' . esc_html( implode( ', ', array_map( function ( $s ) { return mcienl_sujets()[ $s ][0] ?? $s; }, array_filter( explode( ',', $r->sujets ) ) ) ) ) . '</td><td>' . ( 'actif' === $r->statut ? '✅ confirmé' : '⏳ en attente' ) . '</td><td>' . esc_html( $r->source ) . '</td><td>' . esc_html( mysql2date( 'd/m/Y', $r->cree ) ) . '</td><td><form method="post" action="' . esc_url( $url ) . '" onsubmit="return confirm(\'Supprimer cet abonné ?\')">'; // phpcs:ignore
			mcienl_champ_post( 'suppr', '<input type="hidden" name="id" value="' . (int) $r->id . '">' );
			echo '<button class="button-link-delete">Supprimer</button></form></td></tr>';
		}
		echo '</tbody></table>';
	} else {
		$o = wp_parse_args( (array) get_option( 'mcienl_opts', array() ), mcienl_defaults() );
		echo '<form method="post" action="' . esc_url( $url ) . '">'; // phpcs:ignore
		mcienl_champ_post( 'reglages' );
		echo '<h2>Affichage</h2><p>Placez le formulaire où vous voulez avec le shortcode <code>[mcie_newsletter]</code> (ou <code>[mcie_newsletter titre="Restez informé"]</code>).</p>';
		echo '<p><label><input type="checkbox" name="auto_comptes" value="1"' . checked( 'oui', $o['auto_comptes'], false ) . '> Abonner automatiquement chaque nouveau compte créé sur le site (avec e-mail d\'information)</label></p>'; // phpcs:ignore
		echo '<p><label><input type="checkbox" name="pied" value="1"' . checked( 'oui', $o['pied'], false ) . '> Afficher aussi automatiquement le formulaire en bas de toutes les pages</label></p>'; // phpcs:ignore
		echo '<p><label>Page de politique de confidentialité (URL)<br><input type="url" name="politique" class="regular-text" value="' . esc_attr( $o['politique'] ) . '" placeholder="' . esc_attr( (string) get_privacy_policy_url() ) . '"></label></p>'; // phpcs:ignore
		echo '<p><label><b>Thèmes proposés</b> — une ligne par thème : <code>identifiant|Libellé|Description</code><br><textarea name="sujets" rows="5" class="large-text code">' . esc_textarea( $o['sujets'] ) . '</textarea></label><br><span class="description">Un seul thème : le choix n\'est plus affiché. Le thème « articles » reçoit l\'annonce automatique des nouveaux articles.</span></p>'; // phpcs:ignore
		echo '<p class="description">Aucun e-mail n\'est envoyé automatiquement à la publication d\'un article : les lettres partent uniquement quand vous les envoyez.</p>';
		echo '<h2>Expéditeur</h2><table class="form-table"><tr><th>Nom affiché</th><td><input type="text" name="nom_exp" class="regular-text" value="' . esc_attr( $o['nom_exp'] ) . '" placeholder="' . esc_attr( mcienl_site() ) . '"></td></tr>'; // phpcs:ignore
		echo '<tr><th>Adresse d\'expédition</th><td><input type="email" name="email_exp" class="regular-text" value="' . esc_attr( $o['email_exp'] ) . '" placeholder="newsletter@votre-domaine.fr"><p class="description">Doit appartenir à votre domaine (et correspondre au compte SMTP si votre serveur l\'exige).</p></td></tr>'; // phpcs:ignore
		echo '<tr><th>Adresse de réponse</th><td><input type="email" name="reply" class="regular-text" value="' . esc_attr( $o['reply'] ) . '" placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '"></td></tr>'; // phpcs:ignore
		echo '<tr><th>Limite par jour</th><td><input type="number" name="jour_max" min="0" max="100000" value="' . (int) $o['jour_max'] . '" class="small-text"> <span class="description">0 = aucune. À régler sous la limite quotidienne de votre messagerie (ex. 100 à 500) : le reste part le lendemain.</span></td></tr>';
		echo '<tr><th>E-mails par minute</th><td><input type="number" name="lot" min="1" max="500" value="' . (int) $o['lot'] . '" class="small-text"></td></tr></table>'; // phpcs:ignore
		echo '<h2>Serveur d\'envoi SMTP</h2><p class="description">Indispensable si les e-mails ne partent pas (ou arrivent en spam) : sans SMTP authentifié, Outlook, Gmail et consorts rejettent souvent les messages envoyés directement par le serveur web. Ces réglages s\'appliquent à tous les e-mails du site.</p>';
		echo '<p><label><input type="checkbox" name="smtp_actif" value="1"' . checked( 'oui', $o['smtp_actif'], false ) . '> Utiliser ce serveur SMTP</label></p>'; // phpcs:ignore
		echo '<table class="form-table"><tr><th>Serveur</th><td><input type="text" name="smtp_hote" class="regular-text" value="' . esc_attr( $o['smtp_hote'] ) . '" placeholder="smtp.exemple.fr"></td></tr>'; // phpcs:ignore
		echo '<tr><th>Port et chiffrement</th><td><input type="number" name="smtp_port" class="small-text" value="' . (int) $o['smtp_port'] . '"> <select name="smtp_secu">'; // phpcs:ignore
		foreach ( array( 'tls' => 'STARTTLS (port 587)', 'ssl' => 'SSL/TLS (port 465)', 'aucun' => 'Aucun (port 25)' ) as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $o['smtp_secu'], $k, false ) . '>' . esc_html( $l ) . '</option>'; } // phpcs:ignore
		echo '</select></td></tr><tr><th>Identifiant</th><td><input type="text" name="smtp_user" class="regular-text" autocomplete="off" value="' . esc_attr( $o['smtp_user'] ) . '"></td></tr>'; // phpcs:ignore
		echo '<tr><th>Mot de passe</th><td><input type="password" name="smtp_pass" class="regular-text" autocomplete="new-password" placeholder="' . ( '' !== (string) $o['smtp_pass'] ? '•••••••• (enregistré, laisser vide pour le garder)' : '' ) . '"></td></tr></table>'; // phpcs:ignore
		echo '<p><button class="button button-primary">Enregistrer</button></p></form>';
		echo '<h2>Tester l\'envoi</h2><form method="post" action="' . esc_url( $url ) . '">'; // phpcs:ignore
		mcienl_champ_post( 'test_smtp' );
		echo '<input type="email" name="smtp_test_a" class="regular-text" required value="' . esc_attr( (string) get_option( 'mcienl_test_a', wp_get_current_user()->user_email ) ) . '"> <button class="button">Envoyer un e-mail de test</button><p class="description">Enregistrez d\'abord vos réglages. Le message d\'erreur exact s\'affiche en cas d\'échec.</p></form>';
	}
	echo '</div>';
}

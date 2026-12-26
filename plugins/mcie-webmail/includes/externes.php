<?php
/**
 * Adresses mail personnelles (Gmail, Orange, OVH…) ajoutées par chaque utilisateur à son compte WordPress / LDAP.
 * Stockage : métadonnée utilisateur « mwm_ext » (mot de passe chiffré). Identifiant de boîte : 1 000 000 000 + n.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const MWM_EXT_BASE = 1000000000;
const MWM_EXT_MAX  = 5;

/** Principaux hébergeurs : imap/smtp = array( hôte, port, chiffrement ) ; note = conseil affiché à l'utilisateur */
function mwm_ext_providers() {
	$app = 'Validation en deux étapes obligatoire : créez un « mot de passe d\'application » chez l\'hébergeur (bouton ci-dessous) et utilisez-le à la place du mot de passe habituel.';
	$imp = 'Activez l\'accès IMAP/POP dans les paramètres de la messagerie si la connexion est refusée.';
	$P = array(
		// Fournisseurs mondiaux — avec mot de passe d'application
		'gmail'      => array( 'Gmail / Google Workspace', array( 'imap.gmail.com', 993, 'ssl' ), array( 'smtp.gmail.com', 465, 'ssl' ), $app, 'https://myaccount.google.com/apppasswords' ),
		'outlook'    => array( 'Outlook / Hotmail / Live (Microsoft, personnel)', array( 'outlook.office365.com', 993, 'ssl' ), array( 'smtp-mail.outlook.com', 587, 'tls' ), 'Microsoft impose OAuth sur de nombreuses adresses personnelles : l\'ajout peut échouer. Si votre compte a la validation en deux étapes, créez un mot de passe d\'application.', 'https://account.live.com/proofs/AppPassword' ),
		'office365'  => array( 'Microsoft 365 (professionnel)', array( 'outlook.office365.com', 993, 'ssl' ), array( 'smtp.office365.com', 587, 'tls' ), 'L\'administrateur du tenant doit autoriser IMAP et « SMTP AUTH ». Mot de passe d\'application si l\'authentification multifacteur est active.', 'https://mysignins.microsoft.com/security-info' ),
		'icloud'     => array( 'iCloud (Apple)', array( 'imap.mail.me.com', 993, 'ssl' ), array( 'smtp.mail.me.com', 587, 'tls' ), 'Créez un « mot de passe pour app » ; identifiant : la partie avant @ de l\'adresse iCloud (ou l\'adresse complète).', 'https://account.apple.com/account/manage' ),
		'yahoo'      => array( 'Yahoo Mail', array( 'imap.mail.yahoo.com', 993, 'ssl' ), array( 'smtp.mail.yahoo.com', 465, 'ssl' ), $app, 'https://login.yahoo.com/account/security' ),
		'aol'        => array( 'AOL', array( 'imap.aol.com', 993, 'ssl' ), array( 'smtp.aol.com', 465, 'ssl' ), $app, 'https://login.aol.com/account/security' ),
		'fastmail'   => array( 'Fastmail', array( 'imap.fastmail.com', 993, 'ssl' ), array( 'smtp.fastmail.com', 465, 'ssl' ), 'Créez un « mot de passe d\'application » avec l\'accès IMAP et SMTP.', 'https://app.fastmail.com/settings/security/devicekeys' ),
		'zoho'       => array( 'Zoho Mail (Europe)', array( 'imap.zoho.eu', 993, 'ssl' ), array( 'smtp.zoho.eu', 465, 'ssl' ), 'Activez l\'accès IMAP puis créez un mot de passe d\'application (double authentification).', 'https://accounts.zoho.eu/home#security/app_password' ),
		'zoho-com'   => array( 'Zoho Mail (international .com)', array( 'imap.zoho.com', 993, 'ssl' ), array( 'smtp.zoho.com', 465, 'ssl' ), 'Activez l\'accès IMAP puis créez un mot de passe d\'application.', 'https://accounts.zoho.com/home#security/app_password' ),
		'yandex'     => array( 'Yandex Mail', array( 'imap.yandex.com', 993, 'ssl' ), array( 'smtp.yandex.com', 465, 'ssl' ), 'Activez les clients de messagerie dans les paramètres et créez un mot de passe d\'application.', 'https://id.yandex.com/security/app-passwords' ),
		'mailru'     => array( 'Mail.ru', array( 'imap.mail.ru', 993, 'ssl' ), array( 'smtp.mail.ru', 465, 'ssl' ), 'Créez un mot de passe pour application externe.', 'https://id.mail.ru/security' ),
		'mailcom'    => array( 'Mail.com', array( 'imap.mail.com', 993, 'ssl' ), array( 'smtp.mail.com', 587, 'tls' ), $imp ),
		'gmx'        => array( 'GMX (FR / DE / COM)', array( 'imap.gmx.net', 993, 'ssl' ), array( 'mail.gmx.net', 587, 'tls' ), 'Activez « Accès POP3 et IMAP » dans les paramètres GMX.' ),
		'webde'      => array( 'WEB.DE', array( 'imap.web.de', 993, 'ssl' ), array( 'smtp.web.de', 587, 'tls' ), 'Activez « POP3/IMAP » dans les paramètres WEB.DE.' ),
		'tonline'    => array( 'T-Online (Allemagne)', array( 'secureimap.t-online.de', 993, 'ssl' ), array( 'securesmtp.t-online.de', 465, 'ssl' ), 'Utilisez le mot de passe e-mail spécifique créé dans le centre client Telekom.' ),
		'posteo'     => array( 'Posteo', array( 'posteo.de', 993, 'ssl' ), array( 'posteo.de', 465, 'ssl' ), '' ),
		'mailbox'    => array( 'mailbox.org', array( 'imap.mailbox.org', 993, 'ssl' ), array( 'smtp.mailbox.org', 465, 'ssl' ), 'Avec la double authentification, créez un mot de passe d\'application dans les paramètres de sécurité.' ),
		'mailfence'  => array( 'Mailfence', array( 'imap.mailfence.com', 993, 'ssl' ), array( 'smtp.mailfence.com', 465, 'ssl' ), 'Activez l\'accès IMAP/SMTP dans les paramètres.' ),
		'runbox'     => array( 'Runbox', array( 'mail.runbox.com', 993, 'ssl' ), array( 'mail.runbox.com', 465, 'ssl' ), '' ),
		'comcast'    => array( 'Comcast / Xfinity', array( 'imap.comcast.net', 993, 'ssl' ), array( 'smtp.comcast.net', 587, 'tls' ), '' ),
		'att'        => array( 'AT&T (att.net)', array( 'imap.mail.att.net', 993, 'ssl' ), array( 'smtp.mail.att.net', 465, 'ssl' ), 'Créez une « clé de messagerie sécurisée » dans le compte AT&T.' ),
		'verizon'    => array( 'Verizon', array( 'incoming.verizon.net', 993, 'ssl' ), array( 'outgoing.verizon.net', 465, 'ssl' ), '' ),
		// France et francophonie
		'orange'     => array( 'Orange / Wanadoo', array( 'imap.orange.fr', 993, 'ssl' ), array( 'smtp.orange.fr', 465, 'ssl' ), 'Identifiant : adresse complète. Si la connexion est refusée, créez un mot de passe d\'application dans l\'espace client Orange.', 'https://espace-client.orange.fr/' ),
		'free'       => array( 'Free', array( 'imap.free.fr', 993, 'ssl' ), array( 'smtp.free.fr', 465, 'ssl' ), 'Activez IMAP dans la gestion de votre compte Free.' ),
		'sfr'        => array( 'SFR / Neuf', array( 'imap.sfr.fr', 993, 'ssl' ), array( 'smtp.sfr.fr', 465, 'ssl' ), 'Autorisez les applications tierces dans l\'espace client SFR si la connexion est refusée.', 'https://www.sfr.fr/mon-espace-client' ),
		'bouygues'   => array( 'Bouygues Telecom (bbox.fr)', array( 'imap.bbox.fr', 993, 'ssl' ), array( 'smtp.bbox.fr', 465, 'ssl' ), '' ),
		'laposte'    => array( 'La Poste (laposte.net)', array( 'imap.laposte.net', 993, 'ssl' ), array( 'smtp.laposte.net', 465, 'ssl' ), '' ),
		'mailo'      => array( 'Mailo', array( 'mail.mailo.com', 993, 'ssl' ), array( 'mail.mailo.com', 465, 'ssl' ), '' ),
		'bluewin'    => array( 'Bluewin / Swisscom (Suisse)', array( 'imap.bluewin.ch', 993, 'ssl' ), array( 'smtpauths.bluewin.ch', 465, 'ssl' ), '' ),
		// Hébergeurs web et de domaines
		'ovh'        => array( 'OVHcloud (MX Plan / Email Pro)', array( 'ssl0.ovh.net', 993, 'ssl' ), array( 'ssl0.ovh.net', 465, 'ssl' ), 'Identifiant : adresse complète.' ),
		'ovh-ex'     => array( 'OVHcloud Exchange', array( 'ex5.mail.ovh.net', 993, 'ssl' ), array( 'ex5.mail.ovh.net', 587, 'tls' ), 'Le serveur (ex2, ex3, ex4, ex5…) dépend de votre offre : vérifiez-le dans votre espace OVH, sinon choisissez « Autre ».' ),
		'gandi'      => array( 'Gandi', array( 'mail.gandi.net', 993, 'ssl' ), array( 'mail.gandi.net', 465, 'ssl' ), '' ),
		'ionos'      => array( 'IONOS (1&1)', array( 'imap.ionos.fr', 993, 'ssl' ), array( 'smtp.ionos.fr', 587, 'tls' ), 'Hors France : imap.ionos.com / smtp.ionos.com.' ),
		'amen'       => array( 'Amen.fr', array( 'mail-fr.securemail.pro', 993, 'ssl' ), array( 'smtp-fr.securemail.pro', 465, 'ssl' ), 'Identifiant : adresse e-mail complète.' ),
		'infomaniak' => array( 'Infomaniak', array( 'mail.infomaniak.com', 993, 'ssl' ), array( 'mail.infomaniak.com', 465, 'ssl' ), 'Avec la double authentification, créez un mot de passe d\'application dans le Manager.', 'https://manager.infomaniak.com/' ),
		'hostinger'  => array( 'Hostinger', array( 'imap.hostinger.com', 993, 'ssl' ), array( 'smtp.hostinger.com', 465, 'ssl' ), '' ),
		'godaddy'    => array( 'GoDaddy', array( 'imap.secureserver.net', 993, 'ssl' ), array( 'smtpout.secureserver.net', 465, 'ssl' ), '' ),
		'namecheap'  => array( 'Namecheap Private Email', array( 'mail.privateemail.com', 993, 'ssl' ), array( 'mail.privateemail.com', 465, 'ssl' ), '' ),
		'strato'     => array( 'STRATO', array( 'imap.strato.de', 993, 'ssl' ), array( 'smtp.strato.de', 465, 'ssl' ), '' ),
		'hetzner'    => array( 'Hetzner', array( 'mail.your-server.de', 993, 'ssl' ), array( 'mail.your-server.de', 465, 'ssl' ), '' ),
		'rackspace'  => array( 'Rackspace Email', array( 'secure.emailsrvr.com', 993, 'ssl' ), array( 'secure.emailsrvr.com', 465, 'ssl' ), '' ),
		'titan'      => array( 'Titan Email', array( 'imap.titan.email', 993, 'ssl' ), array( 'smtp.titan.email', 465, 'ssl' ), '' ),
		// Autres pays
		'libero'     => array( 'Libero (Italie)', array( 'imapmail.libero.it', 993, 'ssl' ), array( 'smtp.libero.it', 465, 'ssl' ), '' ),
		'seznam'     => array( 'Seznam (Tchéquie)', array( 'imap.seznam.cz', 993, 'ssl' ), array( 'smtp.seznam.cz', 465, 'ssl' ), '' ),
		'wp'         => array( 'WP.pl (Pologne)', array( 'imap.wp.pl', 993, 'ssl' ), array( 'smtp.wp.pl', 465, 'ssl' ), '' ),
		'o2'         => array( 'O2.pl (Pologne)', array( 'poczta.o2.pl', 993, 'ssl' ), array( 'poczta.o2.pl', 465, 'ssl' ), '' ),
		'interia'    => array( 'Interia (Pologne)', array( 'poczta.interia.pl', 993, 'ssl' ), array( 'poczta.interia.pl', 465, 'ssl' ), '' ),
		'kpn'        => array( 'KPN (Pays-Bas)', array( 'imap.kpnmail.nl', 993, 'ssl' ), array( 'smtp.kpnmail.nl', 465, 'ssl' ), '' ),
		'netease'    => array( 'NetEase 163 (Chine)', array( 'imap.163.com', 993, 'ssl' ), array( 'smtp.163.com', 465, 'ssl' ), 'Utilisez le « code d\'autorisation » client généré dans les paramètres de la messagerie.' ),
		'qq'         => array( 'QQ Mail (Chine)', array( 'imap.qq.com', 993, 'ssl' ), array( 'smtp.qq.com', 465, 'ssl' ), 'Utilisez le « code d\'autorisation » généré dans les paramètres de la messagerie.' ),
	);
	uasort( $P, function ( $a, $b ) { return strcasecmp( $a[0], $b[0] ); } );
	$P['autre'] = array( 'Autre fournisseur (saisie manuelle)', array( '', 993, 'ssl' ), array( '', 465, 'ssl' ), 'Saisissez les serveurs fournis par votre hébergeur (souvent mail.votredomaine.fr, ports 993 et 465). Proton Mail et Tuta n\'offrent pas d\'IMAP direct utilisable ici.' );
	return $P;
}

/* 1.5.0 : plus de boîtes externes — chaque compte a une seule adresse @inframcie.fr, créée en même temps que le compte */
function mwm_ext_enabled() { return false; }
function mwm_ext_is_id( $id ) { return (int) $id >= MWM_EXT_BASE; }

function mwm_ext_all( $uid = 0 ) {
	$d = get_user_meta( $uid ?: get_current_user_id(), 'mwm_ext', true );
	return is_array( $d ) ? $d : array();
}
function mwm_ext_save( $list, $uid = 0 ) { update_user_meta( $uid ?: get_current_user_id(), 'mwm_ext', array_values( $list ) ); }

/** Boîte externe de l'utilisateur courant sous la forme d'une « boîte » standard (ext = 1) */
function mwm_ext_box( $row, $uid = 0 ) {
	return array(
		'id' => (int) $row['id'], 'email' => $row['email'], 'name' => $row['name'], 'auth' => 'ext', 'quota_mb' => 0, 'active' => 1,
		'wp_user_id' => $uid ?: get_current_user_id(), 'ext' => 1, 'ext_user' => $row['user'], 'ext_pass' => $row['pass'],
		'imap' => $row['imap'], 'smtp' => $row['smtp'], 'label' => $row['label'], 'provider' => $row['provider'] ?? '', 'oauth' => $row['oauth'] ?? null,
	);
}
function mwm_ext_get( $id ) {
	if ( ! mwm_ext_enabled() ) { return mwm_err( 'Les adresses personnelles sont désactivées.', 403 ); }
	foreach ( mwm_ext_all() as $r ) { if ( (int) $r['id'] === (int) $id ) { return mwm_ext_box( $r ); } }
	return mwm_err( 'Boîte introuvable.', 404 );
}
function mwm_ext_boxes() {
	if ( ! mwm_ext_enabled() ) { return array(); }
	return array_map( 'mwm_ext_box', mwm_ext_all() );
}

/** Le serveur doit être public : pas d'adresse privée, locale ou réservée (évite d'explorer le réseau interne) */
function mwm_ext_host_ok( $host ) {
	$host = strtolower( trim( $host ) );
	if ( ! preg_match( '/^(?=.{3,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $host ) ) { return false; }
	$ips = array();
	$r = @dns_get_record( $host, DNS_A + DNS_AAAA );
	if ( is_array( $r ) ) { foreach ( $r as $x ) { if ( ! empty( $x['ip'] ) ) { $ips[] = $x['ip']; } if ( ! empty( $x['ipv6'] ) ) { $ips[] = $x['ipv6']; } } }
	if ( ! $ips ) { $ip = gethostbyname( $host ); if ( $ip !== $host ) { $ips[] = $ip; } }
	if ( ! $ips ) { return false; }
	foreach ( $ips as $ip ) { if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) { return false; } }
	return true;
}

function mwm_ext_srv( $in, $def ) {
	$host = strtolower( trim( (string) ( $in['host'] ?? $def[0] ) ) );
	$port = (int) ( $in['port'] ?? $def[1] );
	$enc  = in_array( $in['enc'] ?? $def[2], array( 'ssl', 'tls', 'none' ), true ) ? ( $in['enc'] ?? $def[2] ) : 'ssl';
	return array( $host, $port, $enc );
}

/** Teste IMAP (connexion + identification) ; retourne true ou un message d'erreur */
function mwm_ext_test( $box ) {
	if ( ! empty( $box['oauth'] ) ) { return mwm_oauth_test( $box ); }
	$im = new MWM_Imap();
	if ( ! $im->connect( $box['imap'][0], (int) $box['imap'][1], $box['imap'][2], true ) ) { return 'Serveur IMAP : ' . $im->error; }
	$pass = mwm_decrypt( $box['ext_pass'] );
	$ok = $im->login( $box['ext_user'], $pass );
	if ( ! $ok && false !== strpos( $box['ext_user'], '@' ) ) { // certains hébergeurs (iCloud, Free…) attendent l'identifiant sans le domaine
		$im->logout(); $im = new MWM_Imap();
		if ( $im->connect( $box['imap'][0], (int) $box['imap'][1], $box['imap'][2], true ) ) { $ok = $im->login( strstr( $box['ext_user'], '@', true ), $pass ); if ( $ok ) { $GLOBALS['mwm_ext_user_fix'] = strstr( $box['ext_user'], '@', true ); } }
	}
	if ( ! $ok ) {
		$srv = trim( (string) $im->server_msg ); $im->logout();
		$p = mwm_ext_providers(); $k = $box['provider'] ?? ''; $hint = isset( $p[ $k ] ) ? $p[ $k ][3] : '';
		return 'Identifiant ou mot de passe refusé par ' . $box['imap'][0] . ( '' !== $srv ? ' (réponse du serveur : « ' . $srv . ' »)' : '' ) . '. ' . ( isset( $p[ $k ][4] ) && '' !== $p[ $k ][4] ? 'Cet hébergeur exige un mot de passe d\'application : utilisez le bouton « Ouvrir la page de l\'hébergeur », créez-en un, puis collez-le ici (le mot de passe habituel est refusé). ' : '' ) . $hint;
	}
	$im->logout();
	try {
		$m = mwm_phpmailer();
		mwm_smtp_setup( $m, ! empty( $GLOBALS['mwm_ext_user_fix'] ) ? $GLOBALS['mwm_ext_user_fix'] : $box['ext_user'], $pass, $box );
		if ( ! $m->smtpConnect() ) { return 'Serveur SMTP : connexion ou identification refusée.'; }
		$m->smtpClose();
	} catch ( Exception $e ) { return 'Serveur SMTP : ' . $e->getMessage(); }
	return true;
}

add_action( 'rest_api_init', function () {
	$ns = 'mwm/v1';
	register_rest_route( $ns, '/ext', array(
		array( 'methods' => 'GET', 'callback' => 'mwm_r_ext_list', 'permission_callback' => 'mwm_perm_user' ),
		array( 'methods' => 'POST', 'callback' => 'mwm_r_ext_add', 'permission_callback' => 'mwm_perm_user' ),
	) );
	register_rest_route( $ns, '/ext/delete', array( 'methods' => 'POST', 'callback' => 'mwm_r_ext_delete', 'permission_callback' => 'mwm_perm_user' ) );
} );

function mwm_r_ext_list() {
	$prov = array();
	foreach ( mwm_ext_providers() as $k => $p ) { $prov[] = array( 'key' => $k, 'label' => $p[0], 'imap' => $p[1], 'smtp' => $p[2], 'note' => $p[3], 'app' => $p[4] ?? '', 'oauth' => mwm_oauth_offer( $k ) ); }
	$mine = array();
	foreach ( mwm_ext_all() as $r ) { $mine[] = array( 'id' => (int) $r['id'], 'email' => $r['email'], 'label' => $r['label'], 'imap' => $r['imap'][0] ); }
	return array( 'enabled' => mwm_ext_enabled(), 'max' => MWM_EXT_MAX, 'providers' => $prov, 'mine' => $mine, 'domains' => mwm_ext_domains() );
}
function mwm_r_ext_add( $r ) {
	if ( ! mwm_ext_enabled() ) { return mwm_err( 'Les adresses personnelles sont désactivées par l\'administrateur.', 403 ); }
	return mwm_ext_add_for( get_current_user_id(), $r );
}
/** Ajoute une boîte externe au compte WordPress $uid (utilisateur lui-même ou administrateur) ; $r = tableau ou WP_REST_Request */
function mwm_ext_add_for( $uid, $r ) {
	$list = mwm_ext_all( $uid );
	if ( count( $list ) >= MWM_EXT_MAX ) { return mwm_err( 'Maximum ' . MWM_EXT_MAX . ' adresses personnelles.' ); }
	$prov = mwm_ext_providers();
	$pk   = (string) ( $r['provider'] ?? '' );
	if ( ! isset( $prov[ $pk ] ) ) { return mwm_err( 'Choisissez un hébergeur dans la liste.' ); }
	$email = strtolower( trim( (string) ( $r['email'] ?? '' ) ) );
	if ( ! is_email( $email ) ) { return mwm_err( 'Adresse mail invalide.' ); }
	$pass = (string) ( $r['password'] ?? '' );
	$pass = ! empty( $prov[ $pk ][4] ) ? preg_replace( '/[\s\x{00A0}]+/u', '', $pass ) : trim( $pass ); // les mots de passe d'application s'affichent souvent par blocs séparés par des espaces
	if ( '' === $pass || strlen( $pass ) > 256 ) { return mwm_err( 'Saisissez le mot de passe (ou mot de passe d\'application) de cette adresse.' ); }
	foreach ( $list as $x ) { if ( $x['email'] === $email ) { return mwm_err( 'Cette adresse est déjà ajoutée.' ); } }
	if ( mwm_user_by_email( $email ) ) { return mwm_err( 'Cette adresse est déjà une boîte de l\'intranet.' ); }
	$imap = mwm_ext_srv( 'autre' === $pk ? (array) ( $r['imap'] ?? array() ) : array(), $prov[ $pk ][1] );
	$smtp = mwm_ext_srv( 'autre' === $pk ? (array) ( $r['smtp'] ?? array() ) : array(), $prov[ $pk ][2] );
	foreach ( array( $imap, $smtp ) as $s ) {
		if ( ! mwm_ext_host_ok( $s[0] ) ) { return mwm_err( 'Serveur « ' . esc_html( $s[0] ) . ' » refusé : indiquez un nom de serveur public (pas d\'adresse locale ou privée).' ); }
		if ( ! in_array( $s[1], array( 25, 143, 465, 587, 993, 2525 ), true ) ) { return mwm_err( 'Port non autorisé : 25, 143, 465, 587, 993 ou 2525.' ); }
	}
	$user = trim( (string) ( $r['username'] ?? '' ) ); if ( '' === $user ) { $user = $email; }
	$ids = array_map( function ( $x ) { return (int) $x['id']; }, $list );
	$id  = max( MWM_EXT_BASE, $ids ? max( $ids ) + 1 : MWM_EXT_BASE );
	$name = sanitize_text_field( (string) ( $r['name'] ?? '' ) ); if ( '' === $name ) { $name = ( get_userdata( $uid ) ? get_userdata( $uid )->display_name : '' ); }
	$row = array( 'id' => $id, 'email' => $email, 'name' => $name, 'label' => $prov[ $pk ][0], 'provider' => $pk, 'user' => $user, 'pass' => mwm_encrypt( $pass ), 'imap' => $imap, 'smtp' => $smtp );
	unset( $GLOBALS['mwm_ext_user_fix'] );
	$t = mwm_ext_test( mwm_ext_box( $row, $uid ) );
	if ( ! empty( $GLOBALS['mwm_ext_user_fix'] ) ) { $row['user'] = $GLOBALS['mwm_ext_user_fix']; }
	if ( true !== $t ) { return mwm_err( $t, 502, 'ext' ); }
	$list[] = $row;
	mwm_ext_save( $list, $uid );
	return array( 'ok' => 1, 'id' => $id, 'email' => $email );
}
function mwm_r_ext_delete( $r ) {
	$id = (int) $r['id'];
	$list = array_filter( mwm_ext_all(), function ( $x ) use ( $id ) { return (int) $x['id'] !== $id; } );
	mwm_ext_save( $list );
	delete_user_meta( get_current_user_id(), 'mwm_ext_' . $id );
	return array( 'ok' => 1 );
}

/** Hébergeur probable d'après le domaine de l'adresse (gmail.com -> gmail…), '' si inconnu */
function mwm_ext_guess_provider( $email ) {
	$d = strtolower( substr( (string) strrchr( (string) $email, '@' ), 1 ) );
	if ( '' === $d ) { return ''; }
	return mwm_ext_domains()[ $d ] ?? '';
}
/** Domaine d'adresse -> hébergeur de la liste (aussi envoyé au navigateur pour la détection à la saisie) */
function mwm_ext_domains() {
	return array(
		'gmail.com' => 'gmail', 'googlemail.com' => 'gmail', 'outlook.com' => 'outlook', 'outlook.fr' => 'outlook', 'hotmail.com' => 'outlook', 'hotmail.fr' => 'outlook', 'live.com' => 'outlook', 'live.fr' => 'outlook', 'msn.com' => 'outlook',
		'icloud.com' => 'icloud', 'me.com' => 'icloud', 'mac.com' => 'icloud', 'yahoo.com' => 'yahoo', 'yahoo.fr' => 'yahoo', 'ymail.com' => 'yahoo', 'rocketmail.com' => 'yahoo', 'aol.com' => 'aol',
		'orange.fr' => 'orange', 'wanadoo.fr' => 'orange', 'free.fr' => 'free', 'sfr.fr' => 'sfr', 'neuf.fr' => 'sfr', 'bbox.fr' => 'bouygues', 'laposte.net' => 'laposte',
		'gmx.fr' => 'gmx', 'gmx.com' => 'gmx', 'gmx.net' => 'gmx', 'gmx.de' => 'gmx', 'zoho.eu' => 'zoho', 'zoho.com' => 'zoho', 'mailo.com' => 'mailo', 'fastmail.com' => 'fastmail', 'fastmail.fm' => 'fastmail',
		'ik.me' => 'infomaniak', 'web.de' => 'webde', 'mail.com' => 'mailcom', 'yandex.com' => 'yandex', 'yandex.ru' => 'yandex', 'mail.ru' => 'mailru', 'posteo.de' => 'posteo', 'posteo.net' => 'posteo', 'mailbox.org' => 'mailbox', 't-online.de' => 'tonline', 'bluewin.ch' => 'bluewin', 'libero.it' => 'libero', 'seznam.cz' => 'seznam', 'wp.pl' => 'wp', 'o2.pl' => 'o2', 'interia.pl' => 'interia', '163.com' => 'netease', 'qq.com' => 'qq', 'comcast.net' => 'comcast', 'att.net' => 'att', 'verizon.net' => 'verizon', 'runbox.com' => 'runbox', 'mailfence.com' => 'mailfence', 'infomaniak.ch' => 'infomaniak',
	);
}
/** Adresse de l'utilisateur pour la configuration automatique : celle de son compte WordPress (synchronisée avec l'attribut « mail » de l'annuaire) */
function mwm_ext_suggest() {
	if ( ! mwm_ext_enabled() ) { return null; }
	$u = wp_get_current_user();
	$email = mwm_account_email( $u );
	if ( ! is_email( $email ) ) { return null; }
	foreach ( mwm_ext_all() as $x ) { if ( $x['email'] === $email ) { return null; } }
	foreach ( mwm_user_boxes_for_wp( $u->ID, false ) as $b ) { if ( strtolower( $b['email'] ) === $email ) { return null; } }
	return array( 'email' => $email, 'provider' => mwm_ext_guess_provider( $email ), 'name' => $u->display_name );
}
/** Configuration automatique : si l'adresse du compte est sur un domaine géré par ce serveur et que le compte est lié à l'annuaire, la boîte est créée (mot de passe LDAP) */
function mwm_auto_box( $u ) {
	return false; // le webmail n'est plus lié à l'annuaire LDAP : aucune boîte créée automatiquement
	if ( ! (int) mwm_opt( 'auto_box' ) || ! $u || ! $u->ID ) { return false; }
	if ( mwm_user_boxes_for_wp( $u->ID, false ) ) { return false; }
	if ( function_exists( 'mciel_is_linked' ) && ! mciel_is_linked( $u->ID ) ) { return false; }
	$email = mwm_account_email( $u );
	if ( ! is_email( $email ) ) { return false; }
	list( $local, $dom ) = explode( '@', $email, 2 );
	$d = mwm_domain_by( $dom );
	if ( ! $d || empty( $d['active'] ) || mwm_user_by_email( $email ) ) { return false; }
	$r = mwm_user_create( array( 'local' => $local, 'domain' => $dom, 'wp_user_id' => $u->ID, 'auth' => 'ldap', 'name' => $u->display_name ) );
	if ( is_wp_error( $r ) ) { return false; }
	mwm_log( 'boîte automatique', $email );
	return true;
}

/** E-mail du compte : celui du profil WordPress (aucun lien avec l'annuaire) */
function mwm_account_email( $u ) { return strtolower( (string) $u->user_email ); }

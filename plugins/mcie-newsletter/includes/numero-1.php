<?php
/**
 * MCIE Newsletter – Numéro 1 (décembre 2026) : les nouveautés de l'écosystème INFRAMCIE.
 *
 * Bouton « Abonner tous les comptes (site + LDAP) et préparer le numéro 1 » en haut de la page Newsletter :
 *  1. abonne tous les utilisateurs WordPress et tous les comptes actifs de l'annuaire LDAP (MCIE LDAP) ;
 *     les personnes désinscrites volontairement ne sont jamais réinscrites ;
 *  2. place le numéro dans l'éditeur de « Écrire et envoyer », pour relecture et e-mail de test ;
 *  3. l'envoi à tous les abonnés se fait ensuite avec le bouton « Envoyer » habituel (envoi par lots).
 * Aucun e-mail ne part sans ce dernier clic ; pas d'e-mail de bienvenue séparé : chaque lettre porte
 * déjà son lien de désinscription en un clic.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Objet et corps HTML du numéro 1 */
function mcienl_numero1() {
	$site  = mcienl_site();
	$mail  = defined( 'MCIE_FORM_EMAIL' ) ? MCIE_FORM_EMAIL : 'contact@inframcie.fr';
	$btn   = 'background:#2457ff;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;display:inline-block';
	$sujet = '[' . $site . '] Nouveautés de décembre 2026 : un compte, l\'assistance, le Kanban';
	$corps = '<p>Bonjour,</p>'
		. '<p>Vous recevez ce numéro en tant qu\'utilisateur de ' . esc_html( $site ) . '. Voici l\'essentiel des mises à jour de ces derniers jours, sans jargon : ce qui change pour vous.</p>'
		. '<h2 style="font-size:17px;margin:22px 0 8px">À la une : un seul compte pour tout</h2>'
		. '<p>Votre identifiant fonctionne sur le site et sur les applications Synology (Drive, Calendar, Chat, File Station…). Vous pouvez aussi changer votre mot de passe depuis « Mon profil », et il vaut partout.</p>'
		. '<p style="margin:22px 0"><a href="' . esc_url( home_url( '/' ) ) . '" style="' . $btn . '">Ouvrir mes applications</a></p>'
		. '<h2 style="font-size:17px;margin:22px 0 8px">En bref</h2>'
		. '<ul>'
		. '<li><b>Assistance</b> : créez un ticket, joignez une capture d\'écran et suivez la réponse. Une base de 147 solutions répond à de nombreux cas sans attendre. <a href="' . esc_url( home_url( '/assistance/' ) ) . '">Ouvrir l\'assistance</a>.</li>'
		. '<li><b>Kanban</b> : suivez vos projets en tableau, avec échéances, sous-tâches et commentaires. <a href="' . esc_url( home_url( '/kanban/' ) ) . '">Ouvrir le Kanban</a>.</li>'
		. '<li><b>Veille technologique</b> : 33 articles et 72 PDF (fiches de veille et guides), de Zabbix à Proxmox. <a href="' . esc_url( home_url( '/category/veille-technologique/' ) ) . '">Lire la veille</a>.</li>'
		. '<li><b>Messages indésirables</b> : un nouveau filtre bloque les e-mails et formulaires abusifs envoyés depuis le site.</li>'
		. '</ul>'
		. '<h2 style="font-size:17px;margin:22px 0 8px">Une question ?</h2>'
		. '<p>Répondez à cet e-mail ou écrivez à <a href="mailto:' . esc_attr( $mail ) . '">' . esc_html( $mail ) . '</a>.</p>';
	return array( 'sujet' => $sujet, 'corps' => $corps );
}

/** Carte en haut de la page Newsletter */
add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) || 'mcie-newsletter' !== sanitize_key( $_GET['page'] ?? '' ) ) { return; } // phpcs:ignore
	echo '<div class="notice notice-info"><p><b>Numéro 1 – Nouveautés de décembre 2026</b> : abonne d\'abord tous les comptes du site et de l\'annuaire LDAP, puis prépare la lettre pour relecture. Rien n\'est envoyé tant que vous ne cliquez pas sur « Envoyer ».</p>'
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Abonner TOUS les comptes (site et LDAP) puis préparer le numéro 1 ?\')" style="margin:0 0 10px">'
		. '<input type="hidden" name="action" value="mcienl_numero1">' . wp_nonce_field( 'mcienl_numero1', '_wpnonce', true, false )
		. '<button class="button button-primary">Abonner tous les comptes (site + LDAP) et préparer le numéro 1</button></form></div>'; // phpcs:ignore
} );

add_action( 'admin_post_mcienl_numero1', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé' ); }
	check_admin_referer( 'mcienl_numero1' );
	/* 1. tous les utilisateurs WordPress + tous les comptes actifs de l'annuaire LDAP, sans e-mail de bienvenue */
	set_transient( 'mcienl_comptes_res', mcienl_importer_comptes( '', true, false ), HOUR_IN_SECONDS );
	/* 2. numéro dans l'éditeur (tous les thèmes : aucune case cochée = tous les abonnés) */
	$n = mcienl_numero1();
	set_transient( 'mcienl_brouillon', array( 'sujet' => $n['sujet'], 'corps' => $n['corps'], 'cibles' => array() ), DAY_IN_SECONDS );
	wp_safe_redirect( mcienl_url( 'envoyer', array( 'msg' => 'comptes' ) ) );
	exit;
} );

/* ------------------------------------------------------------------ */
/* Modèle : « Vérifiez vos courriers indésirables (spam) »             */
/* ------------------------------------------------------------------ */
define( 'MCIENL_EXPEDITEUR_SPAM', 'contact@inframcie.fr' );

function mcienl_modele_spam() {
	$site  = mcienl_site();
	$mail  = defined( 'MCIE_FORM_EMAIL' ) ? MCIE_FORM_EMAIL : 'contact@inframcie.fr';
	$btn   = 'background:#2457ff;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;display:inline-block';
	$sujet = '[' . $site . '] Important : vérifiez vos courriers indésirables (spam)';
	$corps = '<p>Bonjour,</p>'
		. '<p>Les e-mails de ' . esc_html( $site ) . ' (confirmation d\'inscription, mot de passe oublié, réponses de l\'assistance, newsletter) peuvent arriver dans votre dossier <b>Courrier indésirable / Spam</b>. Deux minutes suffisent pour que vous ne les manquiez plus.</p>'
		. '<h2 style="font-size:17px;margin:22px 0 8px">À faire maintenant</h2>'
		. '<ol>'
		. '<li><b>Ouvrez votre dossier Spam ou Courrier indésirable</b> (et l\'onglet « Promotions » sous Gmail) et cherchez un message de ' . esc_html( MCIENL_EXPEDITEUR_SPAM ) . ' ou de ' . esc_html( $site ) . '.</li>'
		. '<li><b>Marquez-le « Pas un spam » / « Pas indésirable »</b> : votre messagerie apprend alors à le laisser dans la boîte de réception.</li>'
		. '<li><b>Ajoutez ' . esc_html( MCIENL_EXPEDITEUR_SPAM ) . ' à vos contacts</b> (Gmail et Outlook : « Ajouter aux contacts » ; Apple Mail / iCloud : « Ajouter aux VIP »). Pour l\'assistance et les mots de passe, ajoutez aussi ' . esc_html( $mail ) . '.</li>'
		. '</ol>'
		. '<h2 style="font-size:17px;margin:22px 0 8px">Rien dans le spam non plus ?</h2>'
		. '<p>Vérifiez que l\'adresse e-mail de votre compte est correcte dans « Mon profil », puis écrivez-nous à <a href="mailto:' . esc_attr( $mail ) . '">' . esc_html( $mail ) . '</a> en précisant votre messagerie (Gmail, Outlook, iCloud, autre).</p>'
		. '<p style="margin:22px 0"><a href="' . esc_url( home_url( '/' ) ) . '" style="' . $btn . '">Aller sur ' . esc_html( $site ) . '</a></p>'
		. '<p>Merci,<br>Serge Martins</p>';
	return array( 'sujet' => $sujet, 'corps' => $corps );
}

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) || 'mcie-newsletter' !== sanitize_key( $_GET['page'] ?? '' ) ) { return; } // phpcs:ignore
	$actuel = (string) mcienl_opt( 'email_exp' );
	echo '<div class="notice notice-info"><p><b>Modèle : « Vérifiez vos courriers indésirables »</b>, à envoyer depuis <b>' . esc_html( MCIENL_EXPEDITEUR_SPAM ) . '</b> (expéditeur actuel : ' . esc_html( $actuel ?: 'adresse du site' ) . '). Le bouton règle l\'expéditeur et prépare la lettre ; il n\'abonne personne et n\'envoie rien.</p>'
		. '<p class="description">Pour que ces messages ne finissent pas eux-mêmes en spam, le serveur d\'envoi (Réglages > SMTP) doit être celui d\'iCloud (smtp.mail.me.com, port 587, TLS, mot de passe d\'application Apple). Un envoi « au nom d\'icloud.com » depuis un autre serveur échoue aux contrôles SPF/DKIM.</p>'
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0 0 10px">'
		. '<input type="hidden" name="action" value="mcienl_modele_spam">' . wp_nonce_field( 'mcienl_modele_spam', '_wpnonce', true, false )
		. '<button class="button button-primary">Régler l\'expéditeur et préparer le modèle anti-spam</button></form></div>'; // phpcs:ignore
} );

add_action( 'admin_post_mcienl_modele_spam', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé' ); }
	check_admin_referer( 'mcienl_modele_spam' );
	$o = wp_parse_args( (array) get_option( 'mcienl_opts', array() ), mcienl_defaults() );
	$o['nom_exp']   = 'Serge Martins';
	$o['email_exp'] = MCIENL_EXPEDITEUR_SPAM;
	$o['reply']     = MCIENL_EXPEDITEUR_SPAM;
	update_option( 'mcienl_opts', $o, false );
	$n = mcienl_modele_spam();
	set_transient( 'mcienl_brouillon', array( 'sujet' => $n['sujet'], 'corps' => $n['corps'], 'cibles' => array() ), DAY_IN_SECONDS );
	wp_safe_redirect( mcienl_url( 'envoyer', array( 'msg' => 'ok' ) ) );
	exit;
} );

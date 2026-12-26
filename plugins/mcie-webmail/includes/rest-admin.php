<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mwm_perm_admin() { return current_user_can( 'manage_options' ); }

add_action( 'rest_api_init', function () {
	register_rest_route( 'mwm/v1', '/admin/(?P<res>[a-z]+)', array(
		array( 'methods' => 'GET', 'callback' => 'mwm_a_get', 'permission_callback' => 'mwm_perm_admin' ),
		array( 'methods' => 'POST', 'callback' => 'mwm_a_post', 'permission_callback' => 'mwm_perm_admin' ),
	) );
} );

function mwm_a_get( $r ) {
	switch ( $r['res'] ) {
		case 'overview': return mwm_a_overview();
		case 'settings': $o = mwm_opt(); $o['db_pass'] = '' !== $o['db_pass'] ? '__set__' : ''; $o['master_pass'] = '' !== $o['master_pass'] ? '__set__' : ''; $o['oauth_g_secret'] = '' !== $o['oauth_g_secret'] ? '__set__' : ''; $o['oauth_m_secret'] = '' !== $o['oauth_m_secret'] ? '__set__' : ''; $o['oauth_redirect'] = mwm_oauth_redirect(); return $o;
		case 'domains': $d = mwm_domains(); return is_wp_error( $d ) ? $d : array( 'rows' => $d );
		case 'users':
			$per = 25; $page = max( 1, (int) $r['page'] );
			$u = mwm_users( trim( (string) $r['q'] ), (int) $r['domain'], $per, ( $page - 1 ) * $per );
			return is_wp_error( $u ) ? $u : array_merge( $u, array( 'page' => $page, 'per' => $per ) );
		case 'aliases': $a = mwm_aliases( trim( (string) $r['q'] ) ); return is_wp_error( $a ) ? $a : array( 'rows' => $a );
		case 'wpusers': return array( 'rows' => mwm_wp_candidates( trim( (string) $r['q'] ) ) );
		case 'log': return array( 'rows' => array_map( function ( $x ) { $x['t'] = wp_date( 'd/m/Y H:i', $x['t'] ); return $x; }, (array) get_option( 'mwm_journal', array() ) ) );
		case 'guide': return mwm_guide();
		case 'ext': return mwm_a_ext_list( (int) $r['user'] );
	}
	return mwm_err( 'Ressource inconnue.', 404 );
}

function mwm_a_overview() {
	$o  = mwm_opt();
	$db = mwm_db();
	$out = array(
		'db' => ! is_wp_error( $db ), 'db_error' => is_wp_error( $db ) ? $db->get_error_message() : '', 'schema' => false,
		'ldap_plugin' => function_exists( 'mciel_connect' ), 'ldap_ext' => function_exists( 'ldap_connect' ), 'ldap_sync' => (int) $o['ldap_sync'],
		'master' => mwm_master_on(), 'openssl' => function_exists( 'openssl_encrypt' ), 'domains' => 0, 'users' => 0, 'active' => 0, 'aliases' => 0, 'orphans' => 0, 'unlinked' => 0,
		'webmail_url' => mwm_webmail_url(), 'host' => $o['imap_host'],
	);
	if ( ! is_wp_error( $db ) && mwm_schema_ok() ) {
		$out['schema'] = true;
		$c = function ( $sql ) { $x = mwm_q( $sql ); return is_wp_error( $x ) ? 0 : (int) array_values( $x[0] )[0]; };
		$out['domains'] = $c( 'SELECT COUNT(*) FROM ' . mwm_t( 'domains' ) );
		$out['users']   = $c( 'SELECT COUNT(*) FROM ' . mwm_t( 'users' ) );
		$out['active']  = $c( 'SELECT COUNT(*) FROM ' . mwm_t( 'users' ) . ' WHERE active = 1' );
		$out['aliases'] = $c( 'SELECT COUNT(*) FROM ' . mwm_t( 'aliases' ) );
		$out['unlinked'] = $c( 'SELECT COUNT(*) FROM ' . mwm_t( 'users' ) . ' WHERE wp_user_id IS NULL' );
		$orph = 0;
		$x = mwm_q( 'SELECT wp_user_id FROM ' . mwm_t( 'users' ) . ' WHERE wp_user_id IS NOT NULL' );
		if ( ! is_wp_error( $x ) ) { foreach ( $x as $row ) { if ( ! get_userdata( (int) $row['wp_user_id'] ) ) { $orph++; } } }
		$out['orphans'] = $orph;
	}
	return $out;
}

function mwm_a_post( $r ) {
	$op = (string) $r['op'];
	switch ( $r['res'] ) {
		case 'settings':
			mwm_save_opts( (array) $r->get_json_params() );
			mwm_log( 'réglages', 'Réglages du serveur enregistrés' );
			return array( 'ok' => 1 );
		case 'schema': $x = mwm_install_schema(); return is_wp_error( $x ) ? $x : array( 'ok' => 1 );
		case 'test': return mwm_a_test( (string) $r['what'], $r );
		case 'domains':
			if ( 'add' === $op ) { $x = mwm_domain_add( (string) $r['name'] ); return is_wp_error( $x ) ? $x : array( 'id' => $x ); }
			if ( 'toggle' === $op ) { $x = mwm_domain_set_active( (int) $r['id'], ! empty( $r['on'] ) ); return is_wp_error( $x ) ? $x : array( 'ok' => 1 ); }
			if ( 'delete' === $op ) { $x = mwm_domain_delete( (int) $r['id'] ); return is_wp_error( $x ) ? $x : array( 'ok' => 1 ); }
			break;
		case 'users':
			$a = (array) $r->get_json_params();
			if ( 'create' === $op ) { $x = mwm_user_create( $a ); return is_wp_error( $x ) ? $x : $x; }
			if ( 'update' === $op ) { $x = mwm_user_update( (int) $a['id'], $a ); return is_wp_error( $x ) ? $x : $x; }
			if ( 'toggle' === $op ) { $x = mwm_user_set_active( (int) $a['id'], ! empty( $a['on'] ) ); return is_wp_error( $x ) ? $x : array( 'ok' => 1 ); }
			if ( 'delete' === $op ) { $x = mwm_user_delete( (int) $a['id'] ); return is_wp_error( $x ) ? $x : $x; }
			if ( 'bulk' === $op ) { $d = mwm_domain_by( (string) $a['domain'] ); if ( ! $d ) { return mwm_err( 'Domaine inconnu.' ); } return mwm_bulk_create( $d['name'], ! empty( $a['tous'] ) ); }
			if ( 'usage' === $op ) { return mwm_a_usage( (int) $a['id'] ); }
			if ( 'sendtest' === $op ) { return mwm_a_sendtest( (int) $a['id'], (string) $a['to'] ); }
			break;
		case 'ext':
			$a = (array) $r->get_json_params(); $uid = (int) ( $a['user'] ?? 0 );
			if ( ! get_userdata( $uid ) ) { return mwm_err( 'Choisissez un compte WordPress.' ); }
			if ( 'add' === $op ) { $x = mwm_ext_add_for( $uid, $a ); if ( ! is_wp_error( $x ) ) { mwm_log( 'boîte externe', ( $a['email'] ?? '' ) . ' pour ' . get_userdata( $uid )->user_login ); } return $x; }
			if ( 'delete' === $op ) { mwm_ext_save( array_filter( mwm_ext_all( $uid ), function ( $x ) use ( $a ) { return (int) $x['id'] !== (int) ( $a['id'] ?? 0 ); } ), $uid ); return array( 'ok' => 1 ); }
			break;
		case 'aliases':
			$a = (array) $r->get_json_params();
			if ( 'save' === $op ) { $x = mwm_alias_save( (int) ( $a['id'] ?? 0 ), (string) $a['source'], (string) $a['destination'], ! isset( $a['active'] ) || $a['active'] ); return is_wp_error( $x ) ? $x : array( 'ok' => 1 ); }
			if ( 'toggle' === $op ) { $x = mwm_alias_set_active( (int) $a['id'], ! empty( $a['on'] ) ); return is_wp_error( $x ) ? $x : array( 'ok' => 1 ); }
			if ( 'delete' === $op ) { $x = mwm_alias_delete( (int) $a['id'] ); return is_wp_error( $x ) ? $x : array( 'ok' => 1 ); }
			break;
	}
	return mwm_err( 'Opération inconnue.', 404 );
}

function mwm_a_first_box() {
	/* 1.3.2 : boîte de test = contact@ du domaine (ex. contact@inframcie.fr) si elle existe, sinon la première boîte active */
	$x = mwm_q( 'SELECT * FROM ' . mwm_t( 'users' ) . " WHERE active = 1 ORDER BY (email LIKE 'contact@%') DESC, id LIMIT 1" );
	return ( is_wp_error( $x ) || ! $x ) ? null : $x[0];
}
/**
 * 1.3.1 — Diagnostic d'un refus IMAP de la connexion unique : réponse exacte de Dovecot et cause probable.
 * Codes RFC 5530 : AUTHENTICATIONFAILED (mot de passe maître / passdb), UNAVAILABLE ou SERVERBUG (passdb trouvé
 * mais userdb ou dossier de la boîte en erreur), AUTHORIZATIONFAILED, CONTACTADMIN…
 */
function mwm_a_imap_diag( $srv, $login ) {
	$u   = strtoupper( $srv );
	$out = '' !== $srv ? ' — réponse du serveur : « ' . $srv . ' ».' : '.';
	if ( false !== strpos( $u, 'UNAVAILABLE' ) || false !== strpos( $u, 'SERVERBUG' ) || false !== strpos( $u, 'INTERNAL' ) ) {
		$out .= ' Le mot de passe maître est accepté, mais Dovecot ne trouve pas la boîte (userdb) ou ne peut pas ouvrir son dossier : testez « doveadm user ' . strtok( $login, '*' ) . ' » sur le serveur et lisez « journalctl -u dovecot -n 50 ».';
	} elseif ( false !== strpos( $u, 'AUTHORIZATIONFAILED' ) ) {
		$out .= ' Le compte maître est reconnu mais n\'a pas le droit d\'ouvrir cette boîte : vérifiez « pass = yes » (Dovecot 2.3) ou « result_success = continue » (Dovecot 2.4) dans le passdb maître.';
	} elseif ( false !== strpos( (string) mwm_opt( 'master_user' ), '@' ) ) {
		$out .= ' L\'« utilisateur maître » réglé ici (' . mwm_opt( 'master_user' ) . ') ressemble à une adresse de boîte : ce doit être le nom écrit au début de la ligne de /etc/dovecot/master-users (par défaut « webmail »), avec son mot de passe maître — pas une boîte ni son mot de passe. Corrigez le réglage, ou ajoutez ce nom dans master-users. Test sur le serveur : doveadm auth login \'' . $login . '\' \'MOT_DE_PASSE_MAITRE\'.';
	} else {
		$out .= ' Si le test SMTP ci-dessous réussit avec le même compte maître, le mot de passe est bon et le refus vient de la partie IMAP de Dovecot (userdb, dossier de la boîte, ou serveur IMAP différent du serveur SMTP). Sinon : vérifiez /etc/dovecot/master-users, le séparateur « ' . mwm_opt( 'master_sep' ) . ' » et le mot de passe maître. Test sur le serveur : doveadm auth login \'' . $login . '\' \'MOT_DE_PASSE_MAITRE\'.';
	}
	return $out;
}
/**
 * 1.3.3 — Identifiants des tests IMAP et SMTP.
 *  - « Utilisateur maître » = une adresse (ex. contact@inframcie.fr) : le test se connecte directement à cette boîte
 *    avec le mot de passe saisi (pas de syntaxe boîte*maître) ;
 *  - sinon : connexion unique « contact@domaine*maître » sur la boîte contact@ du domaine (contact@inframcie.fr).
 * Retour : array( identifiant, boîte testée, 'compte'|'maitre' ) ou null.
 */
function mwm_a_test_creds() {
	$o  = mwm_opt();
	$mu = trim( (string) $o['master_user'] );
	if ( false !== strpos( $mu, '@' ) ) { return array( $mu, $mu, 'compte' ); }
	$b   = mwm_a_first_box();
	$dom = $b && strpos( $b['email'], '@' ) ? substr( strrchr( $b['email'], '@' ), 1 ) : (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$box = 'contact@' . $dom;
	return array( $box . $o['master_sep'] . $mu, $box, 'maitre' );
}
/**
 * 1.3.4 — Contrôle de l'attribut LDAP des boîtes (mail2 par défaut), exactement comme Dovecot le cherche :
 * (&(objectClass=posixAccount)(mail2=adresse)) sous le conteneur des utilisateurs. Valeur absente ou fausse :
 * réécrite automatiquement sur l'entrée du compte lié (écriture LDAP activée). Retour : array( ok, message ).
 */
function mwm_a_ldap_check( $c ) {
	$attr = strtolower( (string) mwm_opt( 'ldap_mail_attr' ) ?: 'mail2' );
	$base = function_exists( 'mciel_dn' ) ? (string) mciel_dn( 'users_dn' ) : '';
	$bx   = mwm_q( 'SELECT * FROM ' . mwm_t( 'users' ) . " WHERE active = 1 AND auth = 'ldap' ORDER BY email" );
	if ( is_wp_error( $bx ) ) { return array( false, 'Base de messagerie : ' . $bx->get_error_message() ); }
	if ( ! $bx ) { return array( true, 'Aucune boîte « LDAP » active à contrôler.' ); }
	$ok = true; $l = array();
	foreach ( $bx as $b ) {
		$em  = strtolower( $b['email'] );
		$wid = (int) $b['wp_user_id'];
		$dn  = $wid ? (string) get_user_meta( $wid, 'mciel_dn', true ) : '';
		if ( '' === $dn ) { $ok = false; $l[] = $em . ' : boîte liée à aucun compte de l\'annuaire (onglet Boîtes › lier à un compte) — Dovecot ne peut pas vérifier son mot de passe.'; continue; }
		$r = @ldap_read( $c, $dn, '(objectClass=*)', array( $attr, 'objectclass', 'uid', 'mciemailetat' ) ); // phpcs:ignore
		$e = $r ? ldap_get_entries( $c, $r ) : array();
		if ( empty( $e[0] ) ) { $ok = false; $l[] = $em . ' : entrée ' . $dn . ' introuvable dans l\'annuaire.'; continue; }
		$vals = array();
		for ( $i = 0; $i < (int) ( $e[0][ $attr ]['count'] ?? 0 ); $i++ ) { $vals[] = strtolower( (string) $e[0][ $attr ][ $i ] ); }
		$oc  = array_map( 'strtolower', array_slice( (array) ( $e[0]['objectclass'] ?? array() ), 1 ) );
		$txt = $em . ' (' . ( $e[0]['uid'][0] ?? $dn ) . ') : ' . $attr . ' = ' . ( $vals ? implode( ', ', $vals ) : 'VIDE' );
		if ( ! in_array( 'posixaccount', $oc, true ) ) { $ok = false; $l[] = $txt . ' — l\'entrée n\'est pas « posixAccount » : le filtre de Dovecot ne la trouvera pas.'; continue; }
		$etat = strtolower( (string) ( $e[0]['mciemailetat'][0] ?? '' ) );
		if ( 'mail2' === $attr ) { $txt .= ', état = ' . ( $etat ?: 'VIDE' ) . ( in_array( 'mciemailcompte', $oc, true ) ? '' : ', classe mcieMailCompte ABSENTE' ); }
		if ( ! in_array( $em, $vals, true ) || ( 'mail2' === $attr && ( 'actif' !== $etat || ! in_array( 'mciemailcompte', $oc, true ) ) && 'suspendu' !== $etat ) ) {
			$w = mwm_ldap_set_mail( $wid, $b['email'] );
			if ( true === $w ) { $txt .= ' → CORRIGÉ : ' . $attr . ' = ' . $em . ( 'mail2' === $attr ? ', état actif' : '' ) . '.'; }
			else {
				$ok  = false;
				$msg = is_wp_error( $w ) ? $w->get_error_message() : 'écriture LDAP désactivée dans les réglages';
				$txt .= ' → à corriger (' . $msg . ')' . ( false !== stripos( $msg, 'undefined' ) ? ' : l\'attribut « ' . $attr . ' » n\'existe pas encore dans le schéma du LDAP Server Synology — installez le schéma MCIE (attributs mail2 / mcieMailEtat), puis relancez ce test.' : '.' );
			}
		}
		if ( $base ) {
			$sr = @ldap_search( $c, $base, '(&(objectClass=posixAccount)' . ( 'mail2' === $attr ? '(objectClass=mcieMailCompte)(mcieMailEtat=actif)' : '' ) . '(' . $attr . '=' . ldap_escape( $em, '', LDAP_ESCAPE_FILTER ) . '))', array( 'dn' ), 0, 5 ); // phpcs:ignore
			$n  = $sr ? (int) ldap_count_entries( $c, $sr ) : 0;
			$txt .= ' Recherche comme Dovecot : ' . ( 1 === $n ? 'trouvée.' : ( 0 === $n ? 'AUCUN résultat.' : $n . ' résultats (adresse en double).' ) );
			if ( 1 !== $n ) { $ok = false; }
		}
		$l[] = $txt;
	}
	return array( $ok, ( $ok ? 'Toutes les boîtes LDAP sont trouvées par Dovecot. ' : 'Problèmes trouvés. ' ) . implode( ' | ', $l ) );
}
/**
 * 1.3.5 — Test « Connexion unique (annuaire LDAP du NAS Synology) » sur le compte de l'administrateur connecté :
 * attribut mail2 lu dans l'annuaire, boîte correspondante sur le serveur, mot de passe de session disponible,
 * puis ouverture réelle de la boîte en IMAP avec ce mot de passe (comme au lancement du webmail).
 */
function mwm_a_sso_test() {
	$u    = wp_get_current_user();
	$attr = function_exists( 'mwm_sso_attr' ) ? mwm_sso_attr() : 'mail2';
	$l    = array();
	if ( ! function_exists( 'mwm_sso_on' ) || ! mwm_sso_on() ) { return array( 'ok' => 0, 'msg' => 'Connexion unique désactivée : cochez la case puis « Enregistrer et tester ».' ); }
	if ( ! function_exists( 'mciel_connect' ) || ! function_exists( 'mciel_wp_ldap_ids' ) ) { return array( 'ok' => 0, 'msg' => 'Extension MCIE LDAP absente ou trop ancienne : l\'annuaire ne peut pas être lu.' ); }
	$ids = mciel_wp_ldap_ids( $u->ID );
	if ( ! $ids ) { return array( 'ok' => 0, 'msg' => 'Votre compte ' . $u->user_login . ' n\'est pas un compte de l\'annuaire LDAP : la connexion unique ne s\'applique qu\'aux comptes du NAS Synology.' ); }
	$mail = mwm_sso_ldap_email( $u->ID, true );
	if ( '' === $mail ) {
		$box = mwm_q( 'SELECT * FROM ' . mwm_t( 'users' ) . ' WHERE wp_user_id = ? AND active = 1 ORDER BY id LIMIT 1', 'i', array( (int) $u->ID ) );
		$sug = ( ! is_wp_error( $box ) && $box ) ? $box[0]['email'] : '';
		$fix = '';
		if ( $sug && function_exists( 'mwm_ldap_set_mail' ) ) {
			$w = mwm_ldap_set_mail( $u->ID, $sug );
			if ( true === $w ) { $fix = ' CORRIGÉ : ' . $attr . ' = ' . $sug . ' écrit dans l\'annuaire.'; $mail = mwm_sso_ldap_email( $u->ID, true ); }
			else { $fix = ' Écriture de ' . $attr . ' = ' . $sug . ' impossible : ' . ( is_wp_error( $w ) ? $w->get_error_message() : 'écriture LDAP désactivée (réglage « Écrire l\'adresse dans l\'annuaire »)' ) . '.'; }
		}
		$l[] = 'Attribut « ' . $attr . ' » VIDE ou absent sur ' . $ids[1] . '.' . $fix;
		if ( '' === $mail ) { return array( 'ok' => 0, 'msg' => implode( ' ', $l ) . ( $sug ? '' : ' Créez d\'abord une boîte liée à votre compte (onglet Boîtes), puis relancez ce test.' ) ); }
	} else {
		$l[] = 'Annuaire : ' . $attr . ' = ' . $mail . ' (' . $ids[1] . ').';
	}
	$b = function_exists( 'mwm_sso_box' ) ? mwm_sso_box( $u ) : null;
	if ( ! $b ) { return array( 'ok' => 0, 'msg' => implode( ' ', $l ) . ' Aucune boîte ' . $mail . ' sur le serveur de messagerie, et le domaine n\'est pas géré ici : créez la boîte (onglet Boîtes).' ); }
	$l[] = 'Boîte ' . $b['email'] . ' trouvée (authentification ' . ( 'ldap' === $b['auth'] ? 'LDAP' : 'mot de passe propre' ) . ').';
	if ( 'ldap' !== $b['auth'] ) { return array( 'ok' => 0, 'msg' => implode( ' ', $l ) . ' La connexion unique ne marche que pour les boîtes « LDAP » : modifiez la boîte et choisissez « Mot de passe du compte LDAP (Synology) ».' ); }
	$pw = function_exists( 'mwm_sso_password' ) ? mwm_sso_password() : '';
	if ( '' === $pw ) { return array( 'ok' => 0, 'msg' => implode( ' ', $l ) . ' Mot de passe de session ABSENT : il est mémorisé seulement quand on se connecte au site avec identifiant et mot de passe. Déconnectez-vous, reconnectez-vous, puis relancez ce test.' ); }
	$im = new MWM_Imap();
	$o  = mwm_opt();
	if ( ! $im->connect( $o['imap_host'], (int) $o['imap_port'], $o['imap_enc'], (bool) $o['imap_verify'] ) ) { return array( 'ok' => 0, 'msg' => implode( ' ', $l ) . ' Serveur IMAP injoignable : ' . $im->error ); }
	$ok  = $im->login( $b['email'], $pw );
	$srv = (string) $im->server_msg;
	$im->logout();
	$l[] = $ok ? 'Ouverture de la boîte avec le mot de passe de session : OK — le webmail s\'ouvrira sans saisie.' : 'Ouverture REFUSÉE par Dovecot' . ( '' !== $srv ? ' (« ' . $srv . ' »)' : '' ) . ' : le passdb LDAP de Dovecot ne trouve pas la boîte. Vérifiez sur le serveur que /etc/dovecot/dovecot-ldap.conf.ext (ou le passdb ldap de Dovecot 2.4) cherche bien (&(objectClass=posixAccount)(' . $attr . '=%u)) dans le bon conteneur, puis « doveadm auth test ' . $b['email'] . ' ».';
	return array( 'ok' => $ok ? 1 : 0, 'msg' => implode( ' ', $l ) );
}
function mwm_a_test( $what, $r ) {
	$o = mwm_opt();
	switch ( $what ) {
		case 'db':
			$db = mwm_db();
			if ( is_wp_error( $db ) ) { return array( 'ok' => 0, 'msg' => $db->get_error_message() ); }
			return array( 'ok' => 1, 'msg' => 'Connexion réussie à « ' . $o['db_name'] . ' » (MySQL ' . $db->server_info . '). Tables : ' . ( mwm_schema_ok() ? 'présentes.' : 'absentes — cliquez sur « Créer les tables ».' ) );
		case 'imap':
			$im = new MWM_Imap();
			if ( ! $im->connect( $o['imap_host'], (int) $o['imap_port'], $o['imap_enc'], (bool) $o['imap_verify'] ) ) { return array( 'ok' => 0, 'msg' => $im->error ); }
			$caps = implode( ' ', array_intersect( $im->caps, array( 'SORT', 'MOVE', 'QUOTA', 'UIDPLUS', 'IDLE', 'SPECIAL-USE' ) ) );
			$msg = 'Serveur IMAP joignable. Capacités utiles : ' . ( $caps ?: 'aucune détectée' ) . '.';
			if ( mwm_master_on() ) {
				list( $lg, $bx, $mode ) = mwm_a_test_creds();
				$ok = $im->login( $lg, $o['master_pass'] );
				if ( 'compte' === $mode ) {
					$msg .= $ok ? ' Connexion à la boîte ' . $bx . ' : OK.' . ( 'webmail' !== $o['master_user'] ? ' (Compte ordinaire : il ouvre seulement ' . $bx . '. Pour ouvrir automatiquement les autres boîtes, il faut un utilisateur maître de /etc/dovecot/master-users.)' : '' ) : ' Connexion REFUSÉE sur ' . $bx . ( '' !== (string) $im->server_msg ? ' — réponse du serveur : « ' . $im->server_msg . ' »' : '' ) . ' : vérifiez le mot de passe de la boîte ' . $bx . ' (champ « Mot de passe » de la connexion unique) et que la boîte existe sur le serveur (doveadm user ' . $bx . ').';
				} else {
					$msg .= $ok ? ' Connexion unique (utilisateur maître) : OK sur ' . $bx . '.' : ' Connexion unique REFUSÉE sur ' . $bx . mwm_a_imap_diag( (string) $im->server_msg, $lg );
				}
				$im->logout();
				return array( 'ok' => $ok ? 1 : 0, 'msg' => $msg );
			}
			$im->logout();
			return array( 'ok' => 1, 'msg' => $msg );
		case 'smtp':
			try {
				$m = mwm_phpmailer();
				$cr = mwm_master_on() ? mwm_a_test_creds() : null;
				$b  = $cr ? array( 'email' => $cr[1] ) : null;
				mwm_smtp_setup( $m, $cr ? $cr[0] : '', $cr ? $o['master_pass'] : '' );
				if ( ! $b ) { $m->SMTPAuth = false; }
				$ok = $m->smtpConnect();
				$m->smtpClose();
				$auth = $b && $m->SMTPAuth;
				return array( 'ok' => $ok ? 1 : 0, 'msg' => $ok ? 'Serveur SMTP joignable' . ( $auth ? ' et authentification acceptée sur ' . $b['email'] . '.' : ( $b ? ' — authentification NON testée : cochez « Authentification requise » pour vérifier la connexion unique.' : ' (sans authentification : choisissez la connexion unique pour la tester).' ) ) : 'Connexion SMTP refusée.' );
			} catch ( Exception $e ) { return array( 'ok' => 0, 'msg' => 'SMTP : ' . $e->getMessage() ); }
		case 'sso':
			return mwm_a_sso_test();
		case 'ldap':
			if ( ! function_exists( 'mciel_connect' ) ) { return array( 'ok' => 0, 'msg' => 'Extension MCIE LDAP absente ou inactive.' ); }
			if ( ! function_exists( 'ldap_connect' ) ) { return array( 'ok' => 0, 'msg' => 'Extension PHP ldap absente.' ); }
			$c = mciel_connect( true );
			if ( is_wp_error( $c ) ) { return array( 'ok' => 0, 'msg' => $c->get_error_message() ); }
			$res = mwm_a_ldap_check( $c );
			ldap_close( $c );
			return array( 'ok' => $res[0] ? 1 : 0, 'msg' => 'Connexion à l\'annuaire LDAP en administrateur réussie. ' . $res[1] );
	}
	return array( 'ok' => 0, 'msg' => 'Test inconnu.' );
}
function mwm_a_usage( $id ) {
	if ( ! mwm_master_on() ) { return mwm_err( 'L\'utilisation d\'une boîte se lit avec la connexion unique (utilisateur maître Dovecot) : configurez-la dans les réglages.' ); }
	$b = mwm_user_get( $id );
	if ( ! $b ) { return mwm_err( 'Boîte introuvable.', 404 ); }
	$o = mwm_opt();
	$im = mwm_imap_login( $b['email'] . $o['master_sep'] . $o['master_user'], $o['master_pass'] );
	if ( is_wp_error( $im ) ) { return $im; }
	$q = $im->quota(); $s = $im->status( 'INBOX' );
	$im->logout();
	return array( 'quota' => $q, 'inbox' => $s );
}
function mwm_a_sendtest( $id, $to ) {
	if ( ! mwm_master_on() ) { return mwm_err( 'Le test d\'envoi demande la connexion unique (utilisateur maître).' ); }
	if ( ! is_email( $to ) ) { return mwm_err( 'Adresse de destination invalide.' ); }
	$b = mwm_user_get( $id );
	if ( ! $b ) { return mwm_err( 'Boîte introuvable.', 404 ); }
	$o = mwm_opt();
	try {
		list( $m ) = mwm_build_mail( $b, array( 'from_name' => $b['name'], 'to' => array( $to ), 'subject' => 'Test d\'envoi — MCIE Webmail', 'html' => '<p>Message de test envoyé depuis l\'administration de la messagerie (' . esc_html( wp_date( 'd/m/Y H:i' ) ) . ').</p>' ), array(), array(), array( $b['email'] . $o['master_sep'] . $o['master_user'], $o['master_pass'] ) );
		$m->send();
	} catch ( Exception $e ) { return mwm_err( 'Échec : ' . $e->getMessage(), 502 ); }
	mwm_log( 'test d\'envoi', $b['email'] . ' → ' . $to );
	return array( 'ok' => 1 );
}

function mwm_a_ext_list( $uid ) {
	$prov = array();
	foreach ( mwm_ext_providers() as $k => $p ) { $prov[] = array( 'key' => $k, 'label' => $p[0], 'imap' => $p[1], 'smtp' => $p[2], 'note' => $p[3], 'app' => $p[4] ?? '', 'oauth' => mwm_oauth_offer( $k ) ); }
	$mine = array();
	if ( $uid && get_userdata( $uid ) ) { foreach ( mwm_ext_all( $uid ) as $r ) { $mine[] = array( 'id' => (int) $r['id'], 'email' => $r['email'], 'label' => $r['label'] ); } }
	return array( 'max' => MWM_EXT_MAX, 'providers' => $prov, 'mine' => $mine );
}

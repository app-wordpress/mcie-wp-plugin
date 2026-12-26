<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mwm_perm_user() { return is_user_logged_in(); }
function mwm_rest_ret( $r ) { return $r; }

add_action( 'rest_api_init', function () {
	$ns = 'mwm/v1';
	$g  = function ( $route, $cb, $methods = 'GET' ) use ( $ns ) { register_rest_route( $ns, $route, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => 'mwm_perm_user' ) ); };
	$g( '/me', 'mwm_r_me' );
	$g( '/login', 'mwm_r_login', 'POST' );
	$g( '/folders', 'mwm_r_folders' );
	$g( '/folder', 'mwm_r_folder', 'POST' );
	$g( '/messages', 'mwm_r_messages' );
	$g( '/message', 'mwm_r_message' );
	$g( '/flags', 'mwm_r_flags', 'POST' );
	$g( '/attachment', 'mwm_r_attachment' );
	$g( '/send', 'mwm_r_send', 'POST' );
	$g( '/draft', 'mwm_r_draft', 'POST' );
	$g( '/contacts', 'mwm_r_contacts' );
	$g( '/contacts', 'mwm_r_contacts_edit', 'POST' );
	$g( '/prefs', 'mwm_r_prefs', 'POST' );
	$g( '/password', 'mwm_r_password', 'POST' );
} );

function mwm_prefs( $uid = 0 ) {
	$p = (array) get_user_meta( $uid ?: get_current_user_id(), 'mwm_prefs', true );
	return wp_parse_args( $p, array( 'signature' => '', 'per_page' => (int) mwm_opt( 'per_page' ), 'from_name' => '', 'images' => 0, 'mark_read' => 1 ) );
}

function mwm_r_me() {
	$u = wp_get_current_user();
	mwm_auto_box( $u );
	$sso   = function_exists( 'mwm_sso_box' ) ? mwm_sso_box( $u ) : null; /* 1.3.0 : boîte de l'attribut mail2 de l'annuaire */
	$boxes = array();
	foreach ( mwm_user_boxes_for_wp( $u->ID ) as $b ) {
		$auto = function_exists( 'mwm_sso_creds' ) && '' !== mwm_sso_creds( $b );
		$row  = array( 'id' => (int) $b['id'], 'email' => $b['email'], 'name' => $b['name'], 'auth' => $b['auth'], 'quota_mb' => (int) $b['quota_mb'], 'sso' => $auto ? 1 : 0, 'need_password' => ( ! $auto && ! mwm_master_on() && '' === mwm_session_get( $b['id'] ) ) ? 1 : 0 );
		if ( $sso && (int) $sso['id'] === (int) $b['id'] ) { array_unshift( $boxes, $row ); } else { $boxes[] = $row; } /* la boîte mail2 s'ouvre en premier */
	}
	if ( mwm_ext_enabled() ) foreach ( mwm_ext_boxes() as $b ) { $boxes[] = array( 'id' => (int) $b['id'], 'email' => $b['email'], 'name' => $b['name'], 'auth' => 'ext', 'ext' => 1, 'label' => $b['label'], 'quota_mb' => 0, 'need_password' => 0 ); }
	$db = mwm_db();
	return array( 'user' => array( 'id' => $u->ID, 'name' => $u->display_name ), 'boxes' => $boxes, 'prefs' => mwm_prefs(), 'configured' => ! is_wp_error( $db ) || (bool) $boxes, 'ext_on' => mwm_ext_enabled(), 'domain' => (string) ( mwm_opt( 'default_domain' ) ?: 'inframcie.fr' ), 'suggest' => mwm_ext_suggest(), 'max_attach' => (int) mwm_opt( 'max_attach' ), 'is_admin' => current_user_can( 'manage_options' ), 'admin_url' => function_exists( 'mcie_adm_url' ) ? mcie_adm_url( 'messagerie' ) : admin_url( 'admin.php?page=mcie-webmail' ) );
}
/**
 * 1.3.6 — Mot de passe refusé : réponse exacte de Dovecot et cause probable, affichées dans la fenêtre de saisie.
 * Boîte « LDAP » : l'attribut mail2 du compte lié est relu et réécrit s'il est vide ou faux, puis la connexion est retentée.
 */
function mwm_login_diag( $b, $pw ) {
	$o  = mwm_opt();
	$im = new MWM_Imap();
	$srv = '';
	if ( $im->connect( $o['imap_host'], (int) $o['imap_port'], $o['imap_enc'], (bool) $o['imap_verify'] ) ) { $im->login( $b['email'], $pw ); $srv = (string) $im->server_msg; $im->logout(); }
	$msg = 'Mot de passe refusé par le serveur de messagerie' . ( '' !== $srv ? ' (« ' . $srv . ' »)' : '' ) . '.';
	if ( 'ldap' !== ( $b['auth'] ?? '' ) ) {
		return $msg . ' Cette boîte utilise un mot de passe PROPRE à la boîte, pas celui du compte Synology : saisissez ce mot de passe, ou demandez à un administrateur de passer la boîte en « Mot de passe du compte LDAP (Synology) ».';
	}
	$wid  = (int) ( $b['wp_user_id'] ?? 0 );
	$attr = function_exists( 'mwm_sso_attr' ) ? mwm_sso_attr() : 'mail2';
	if ( ! $wid || '' === (string) get_user_meta( $wid, 'mciel_dn', true ) ) {
		return $msg . ' La boîte n\'est reliée à aucun compte de l\'annuaire : Dovecot ne peut pas vérifier un mot de passe Synology pour elle.';
	}
	$cur = function_exists( 'mwm_sso_ldap_email' ) ? mwm_sso_ldap_email( $wid, true ) : '';
	if ( strtolower( $cur ) !== strtolower( $b['email'] ) ) {
		$w = function_exists( 'mwm_ldap_set_mail' ) ? mwm_ldap_set_mail( $wid, $b['email'] ) : null;
		if ( true === $w ) {
			delete_transient( 'mwm_sso_mail_' . $wid );
			$re = mwm_imap_login( $b['email'], $pw );
			if ( ! is_wp_error( $re ) ) { $re->logout(); return ''; } /* réparé : connexion acceptée */
			return $msg . ' L\'attribut ' . $attr . ' valait « ' . ( $cur ?: 'vide' ) . ' » : il vient d\'être corrigé en ' . $b['email'] . ', mais Dovecot refuse toujours. Vérifiez le mot de passe Synology, puis la configuration LDAP de Dovecot (filtre ' . $attr . '=%u, conteneur des utilisateurs) avec « doveadm auth test ' . $b['email'] . ' ».';
		}
		return $msg . ' Dans l\'annuaire, ' . $attr . ' vaut « ' . ( $cur ?: 'vide' ) . ' » au lieu de ' . $b['email'] . ' : Dovecot ne trouve donc pas votre compte. ' . ( is_wp_error( $w ) ? 'Correction impossible : ' . $w->get_error_message() : 'Un administrateur doit lancer « Tester : Annuaire LDAP » dans l\'administration de la messagerie.' );
	}
	return $msg . ' L\'annuaire est correct (' . $attr . ' = ' . $b['email'] . ') : le mot de passe Synology saisi est refusé par Dovecot. Vérifiez-le sur le NAS (DSM), puis, côté serveur, « doveadm auth test ' . $b['email'] . ' » et le compte de service de dovecot-ldap.conf.ext.';
}
function mwm_r_login( $r ) {
	$b = mwm_my_box( (int) $r['box'] );
	if ( is_wp_error( $b ) ) { return $b; }
	$pw = (string) $r['password'];
	$im = mwm_imap_login( $b['email'], $pw );
	if ( is_wp_error( $im ) ) {
		$d = mwm_login_diag( $b, $pw );
		if ( '' !== $d ) { return mwm_err( $d, 401, 'need_password' ); }
		mwm_session_store( $b['id'], $pw );
		return array( 'ok' => 1 );
	}
	$im->logout();
	mwm_session_store( $b['id'], $pw );
	return array( 'ok' => 1 );
}

function mwm_role_folder( $folders, $role ) {
	foreach ( $folders as $f ) { if ( $f['role'] === $role ) { return $f['name']; } }
	return '';
}
function mwm_r_folders( $r ) {
	$im = mwm_imap_for( (int) $r['box'] );
	if ( is_wp_error( $im ) ) { return $im; }
	$fo = $im->folders();
	foreach ( $fo as &$f ) { $s = $im->status( $f['raw'] ); $f['total'] = $s['total']; $f['unseen'] = $s['unseen']; unset( $f['raw'] ); }
	$q = $im->quota();
	$im->logout();
	$order = array( 'inbox' => 0, 'drafts' => 1, 'sent' => 2, 'archive' => 3, 'junk' => 4, 'trash' => 5, '' => 9 );
	usort( $fo, function ( $a, $b ) use ( $order ) { return array( $order[ $a['role'] ], strtolower( $a['name'] ) ) <=> array( $order[ $b['role'] ], strtolower( $b['name'] ) ); } );
	return array( 'folders' => $fo, 'quota' => $q );
}
function mwm_r_folder( $r ) {
	$im = mwm_imap_for( (int) $r['box'] );
	if ( is_wp_error( $im ) ) { return $im; }
	$op = (string) $r['op']; $n = trim( (string) $r['name'] ); $new = trim( (string) $r['new'] );
	$bad = '/[\x00-\x1f"\\\\]/';
	if ( preg_match( $bad, $n . $new ) ) { $im->logout(); return mwm_err( 'Nom de dossier invalide.' ); }
	if ( in_array( strtoupper( $n ), array( 'INBOX' ), true ) && 'create' !== $op ) { $im->logout(); return mwm_err( 'La boîte de réception ne peut pas être modifiée.' ); }
	$ok = false;
	if ( 'create' === $op && '' !== $n ) { $ok = $im->create( $n ); }
	elseif ( 'rename' === $op && '' !== $n && '' !== $new ) { $ok = $im->rename( $n, $new ); }
	elseif ( 'delete' === $op && '' !== $n ) { $ok = $im->delete_folder( $n ); }
	$im->logout();
	return $ok ? array( 'ok' => 1 ) : mwm_err( 'Le serveur a refusé l\'opération sur le dossier.' );
}

function mwm_r_messages( $r ) {
	$im = mwm_imap_for( (int) $r['box'] );
	if ( is_wp_error( $im ) ) { return $im; }
	$folder = (string) ( $r['folder'] ?: 'INBOX' );
	if ( ! $im->select( $folder, true ) ) { $im->logout(); return mwm_err( 'Dossier introuvable.', 404 ); }
	$crit = array(); $q = trim( (string) $r['q'] );
	$flt  = (string) $r['filter'];
	if ( 'unseen' === $flt ) { $crit[] = 'UNSEEN '; } elseif ( 'flagged' === $flt ) { $crit[] = 'FLAGGED '; }
	if ( '' !== $q ) { array_push( $crit, 'OR SUBJECT ', array( 'lit' => $q ), ' OR FROM ', array( 'lit' => $q ), ' BODY ', array( 'lit' => $q ) ); }
	if ( ! $crit ) { $crit[] = 'ALL'; }
	$uids = $im->uids( $crit );
	$per  = max( 10, min( 100, (int) ( $r['per'] ?: mwm_prefs()['per_page'] ) ) );
	$page = max( 1, (int) $r['page'] );
	$slice = array_slice( $uids, ( $page - 1 ) * $per, $per );
	$rows = array();
	foreach ( $im->headers( $slice ) as $h ) {
		$hh = mwm_parse_headers( $h['hdr'] );
		$from = mwm_parse_addresses( mwm_h1( $hh, 'from' ) );
		$to   = mwm_parse_addresses( mwm_h1( $hh, 'to' ) );
		list( $ct ) = mwm_parse_ctype( mwm_h1( $hh, 'content-type' ) );
		$rows[] = array(
			'uid' => $h['uid'], 'from' => $from ? ( $from[0]['name'] ?: $from[0]['email'] ) : '', 'from_email' => $from ? $from[0]['email'] : '',
			'to' => $to ? ( $to[0]['name'] ?: $to[0]['email'] ) : '', 'subject' => mwm_hdr_decode( mwm_h1( $hh, 'subject' ) ), 'date' => (int) strtotime( mwm_h1( $hh, 'date' ) ),
			'unread' => ! in_array( '\\seen', $h['flags'], true ), 'flagged' => in_array( '\\flagged', $h['flags'], true ), 'answered' => in_array( '\\answered', $h['flags'], true ),
			'att' => 'multipart/mixed' === $ct || 'multipart/signed' === $ct || 'multipart/report' === $ct, 'size' => $h['size'],
		);
	}
	$im->logout();
	return array( 'rows' => $rows, 'total' => count( $uids ), 'page' => $page, 'per' => $per );
}

function mwm_r_message( $r ) {
	$im = mwm_imap_for( (int) $r['box'] );
	if ( is_wp_error( $im ) ) { return $im; }
	$folder = (string) ( $r['folder'] ?: 'INBOX' ); $uid = (int) $r['uid'];
	if ( ! $im->select( $folder, false ) ) { $im->logout(); return mwm_err( 'Dossier introuvable.', 404 ); }
	$f = $im->fetch_raw( $uid );
	if ( ! $f || '' === $f['raw'] ) { $im->logout(); return mwm_err( 'Message introuvable.', 404 ); }
	$prefs = mwm_prefs();
	if ( ! in_array( '\\seen', $f['flags'], true ) && ! empty( $prefs['mark_read'] ) ) { $im->store( array( $uid ), '\\Seen', true ); $f['flags'][] = '\\seen'; }
	$im->logout();
	$m = mwm_parse_message( $f['raw'] );
	$blocked = 0;
	$show = ! empty( $r['images'] ) || ! empty( $prefs['images'] );
	$html = '' !== trim( $m['html'] ) ? mwm_sanitize_html( $m['html'], $m['cids'], $show, $blocked ) : mwm_text_to_html( $m['text'] );
	$text = '' !== trim( $m['text'] ) ? $m['text'] : mwm_html_to_text( $m['html'] );
	$att = array();
	foreach ( $m['attachments'] as $a ) { if ( ! $a['inline'] ) { $att[] = array( 'id' => $a['id'], 'name' => $a['name'], 'type' => $a['type'], 'size' => $a['size'] ); } }
	return array(
		'uid' => $uid, 'subject' => $m['subject'], 'from' => $m['from'], 'to' => $m['to'], 'cc' => $m['cc'], 'reply_to' => $m['reply_to'], 'date' => $m['date'],
		'html' => $html, 'text' => mb_substr( $text, 0, 20000 ), 'blocked' => $blocked, 'attachments' => $att, 'flags' => $f['flags'],
		'message_id' => $m['message_id'], 'references' => $m['references'], 'unsub' => $m['list_unsub'],
	);
}

function mwm_r_flags( $r ) {
	$im = mwm_imap_for( (int) $r['box'] );
	if ( is_wp_error( $im ) ) { return $im; }
	$folder = (string) ( $r['folder'] ?: 'INBOX' );
	$uids   = array_values( array_filter( array_map( 'intval', (array) $r['uids'] ) ) );
	$op     = (string) $r['op'];
	if ( ! $im->select( $folder, false ) ) { $im->logout(); return mwm_err( 'Dossier introuvable.', 404 ); }
	$ok = true; $fo = $im->folders();
	switch ( $op ) {
		case 'seen': $ok = $im->store( $uids, '\\Seen', true ); break;
		case 'unseen': $ok = $im->store( $uids, '\\Seen', false ); break;
		case 'flag': $ok = $im->store( $uids, '\\Flagged', true ); break;
		case 'unflag': $ok = $im->store( $uids, '\\Flagged', false ); break;
		case 'move': case 'copy':
			$t = (string) $r['target'];
			if ( '' === $t || $t === $folder ) { $ok = false; break; }
			$ok = 'move' === $op ? $im->move( $uids, $t ) : $im->copy( $uids, $t ); break;
		case 'spam': case 'archive':
			$t = mwm_role_folder( $fo, 'spam' === $op ? 'junk' : 'archive' );
			if ( '' === $t ) { $t = 'spam' === $op ? 'Junk' : 'Archive'; $im->create( $t ); }
			$ok = $im->move( $uids, $t ); break;
		case 'delete':
			$trash = mwm_role_folder( $fo, 'trash' );
			if ( '' === $trash ) { $trash = 'Trash'; $im->create( $trash ); }
			if ( $folder === $trash ) { $im->store( $uids, '\\Deleted', true ); $ok = $im->expunge( $uids ); }
			else { $ok = $im->move( $uids, $trash ); }
			break;
		case 'empty':
			$all = $im->uids( array( 'ALL' ) );
			if ( $all ) { $im->store( $all, '\\Deleted', true ); $im->expunge( $all ); }
			break;
		default: $ok = false;
	}
	$im->logout();
	return $ok ? array( 'ok' => 1 ) : mwm_err( 'Opération refusée par le serveur.' );
}

function mwm_r_attachment( $r ) {
	$im = mwm_imap_for( (int) $r['box'] );
	if ( is_wp_error( $im ) ) { return $im; }
	if ( ! $im->select( (string) ( $r['folder'] ?: 'INBOX' ), true ) ) { $im->logout(); return mwm_err( 'Dossier introuvable.', 404 ); }
	$f = $im->fetch_raw( (int) $r['uid'] );
	$im->logout();
	if ( ! $f ) { return mwm_err( 'Message introuvable.', 404 ); }
	$m = mwm_parse_message( $f['raw'] );
	foreach ( $m['attachments'] as $a ) {
		if ( $a['id'] !== (string) $r['part'] ) { continue; }
		$inline = ! empty( $r['inline'] ) && ( 0 === strpos( $a['type'], 'image/' ) && 'image/svg+xml' !== $a['type'] || 'application/pdf' === $a['type'] );
		while ( ob_get_level() ) { ob_end_clean(); }
		nocache_headers();
		header( 'Content-Type: ' . ( $inline ? $a['type'] : 'application/octet-stream' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: sandbox; default-src 'none'" );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . str_replace( array( '"', "\r", "\n", '\\' ), '_', remove_accents( $a['name'] ) ) . '"; filename*=UTF-8\'\'' . rawurlencode( $a['name'] ) );
		header( 'Content-Length: ' . strlen( $a['data'] ) );
		echo $a['data']; // phpcs:ignore
		exit;
	}
	return mwm_err( 'Pièce jointe introuvable.', 404 );
}

/** Corps commun d'envoi et de brouillon */
function mwm_payload( $r ) {
	$raw = $r->get_param( 'payload' );
	/* 1.4.8 : l'API REST de WordPress a déjà retiré les barres obliques ajoutées par PHP/WordPress. Un second
	   wp_unslash() supprimait les « \" » du JSON : dès qu'un texte contenait un guillemet (message cité dans une
	   réponse, nom « "Nom, Prénom" » en copie avec « Répondre à tous »…), le JSON devenait illisible, la boîte
	   valait 0 et le serveur répondait « Boîte introuvable ». On lit d'abord le JSON tel quel. */
	$p = is_string( $raw ) ? json_decode( $raw, true ) : (array) $raw;
	if ( is_string( $raw ) && ! is_array( $p ) ) { $p = json_decode( wp_unslash( $raw ), true ); } /* ancien comportement, au cas où */
	return is_array( $p ) ? $p : array();
}
function mwm_forwarded_parts( $im, $p ) {
	$out = array();
	foreach ( (array) ( $p['fwd'] ?? array() ) as $x ) {
		if ( ! $im->select( (string) $x['folder'], true ) ) { continue; }
		$f = $im->fetch_raw( (int) $x['uid'] );
		if ( ! $f ) { continue; }
		$m = mwm_parse_message( $f['raw'] );
		foreach ( $m['attachments'] as $a ) { if ( in_array( $a['id'], array_map( 'strval', (array) $x['parts'] ), true ) ) { $out[] = $a; } }
	}
	return $out;
}
function mwm_r_send( $r ) {
	$p = mwm_payload( $r );
	if ( empty( $p['box'] ) ) { return mwm_err( 'Le message n\'a pas pu être lu par le serveur (contenu illisible). Réessayez ; si le problème persiste, copiez le texte dans un nouveau message.', 400 ); }
	$b = mwm_my_box( (int) ( $p['box'] ?? 0 ) );
	if ( is_wp_error( $b ) ) { return $b; }
	$c = mwm_creds( $b );
	if ( is_wp_error( $c ) ) { return $c; }
	$im = mwm_imap_login( $c[0], $c[1], $b );
	if ( is_wp_error( $im ) ) { return $im; }
	$prefs = mwm_prefs();
	if ( '' !== $prefs['from_name'] && empty( $p['from_name'] ) ) { $p['from_name'] = $prefs['from_name']; }
	if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 120 ); } // phpcs:ignore
	/* 1. Envoi SMTP : seule étape qui peut faire échouer la requête */
	try {
		$files = $r->get_file_params();
		list( $m, $n ) = mwm_build_mail( $b, $p, $files['files'] ?? array(), mwm_forwarded_parts( $im, $p ), $c );
		if ( $n < 1 ) { $im->logout(); return mwm_err( 'Indiquez au moins un destinataire valide.' ); }
		if ( $n > 100 ) { $im->logout(); return mwm_err( 'Trop de destinataires (100 maximum).' ); }
		$m->send();
	} catch ( Throwable $e ) {
		try { $im->logout(); } catch ( Throwable $x ) {} // phpcs:ignore
		return mwm_err( 'Envoi impossible : ' . $e->getMessage(), 502, 'smtp' );
	}
	/* 2. 1.4.5 : le message est parti. Copie dans « Envoyés », brouillon, drapeau « Répondu » et destinataires récents
	   ne peuvent plus provoquer d'erreur 500 (avant : le destinataire recevait le message, l'expéditeur restait bloqué) */
	$note = '';
	try {
		$fo = $im->folders(); $sent = mwm_role_folder( $fo, 'sent' );
		if ( '' === $sent ) { $sent = 'Sent'; $im->create( $sent ); }
		if ( ! $im->append( $sent, $m->getSentMIMEMessage(), '\\Seen' ) ) { $note = 'Message envoyé, mais la copie dans « Envoyés » a échoué.'; }
		if ( ! empty( $p['draft_uid'] ) && ! empty( $p['draft_folder'] ) && $im->select( (string) $p['draft_folder'], false ) ) { $im->store( array( (int) $p['draft_uid'] ), '\\Deleted', true ); $im->expunge( array( (int) $p['draft_uid'] ) ); }
		if ( ! empty( $p['reply_uid'] ) && ! empty( $p['reply_folder'] ) && $im->select( (string) $p['reply_folder'], false ) ) { $im->store( array( (int) $p['reply_uid'] ), empty( $p['forward'] ) ? '\\Answered' : '$Forwarded', true ); }
	} catch ( Throwable $e ) {
		$note = 'Message envoyé, mais la copie dans « Envoyés » a échoué (' . $e->getMessage() . ').';
		mwm_log( 'envoi : après-envoi en erreur', $e->getMessage() );
	}
	try { $im->logout(); } catch ( Throwable $e ) {} // phpcs:ignore
	try { mwm_remember_recipients( $p ); } catch ( Throwable $e ) { delete_user_meta( get_current_user_id(), 'mwm_recents' ); }
	return array( 'ok' => 1, 'note' => $note );
}
function mwm_r_draft( $r ) {
	$p = mwm_payload( $r );
	$b = mwm_my_box( (int) ( $p['box'] ?? 0 ) );
	if ( is_wp_error( $b ) ) { return $b; }
	$c = mwm_creds( $b );
	if ( is_wp_error( $c ) ) { return $c; }
	$im = mwm_imap_login( $c[0], $c[1], $b );
	if ( is_wp_error( $im ) ) { return $im; }
	try {
		$files = $r->get_file_params();
		list( $m ) = mwm_build_mail( $b, $p, $files['files'] ?? array(), mwm_forwarded_parts( $im, $p ), $c );
		if ( ! $m->preSend() ) { throw new Exception( $m->ErrorInfo ); }
		$raw = $m->getSentMIMEMessage();
		$fo = $im->folders(); $dr = mwm_role_folder( $fo, 'drafts' );
		if ( '' === $dr ) { $dr = 'Drafts'; $im->create( $dr ); }
		$im->append( $dr, $raw, '\\Draft \\Seen' );
		if ( ! empty( $p['draft_uid'] ) && ! empty( $p['draft_folder'] ) && $im->select( (string) $p['draft_folder'], false ) ) { $im->store( array( (int) $p['draft_uid'] ), '\\Deleted', true ); $im->expunge( array( (int) $p['draft_uid'] ) ); }
		$newuid = 0;
		if ( $im->select( $dr, true ) ) { $u = $im->uids( array( 'ALL' ) ); $newuid = $u ? max( $u ) : 0; }
	} catch ( Exception $e ) {
		$im->logout();
		return mwm_err( 'Enregistrement du brouillon impossible : ' . $e->getMessage(), 502 );
	}
	$im->logout();
	return array( 'ok' => 1, 'folder' => $dr, 'uid' => $newuid );
}

function mwm_r_contacts( $r ) {
	$q = strtolower( trim( (string) $r['q'] ) );
	$uid = get_current_user_id();
	$saved = (array) get_user_meta( $uid, 'mwm_contacts', true );
	$out = array();
	$add = function ( $name, $email, $src ) use ( &$out, $q ) {
		if ( ! is_email( $email ) ) { return; }
		if ( '' !== $q && false === strpos( strtolower( $name . ' ' . $email ), $q ) ) { return; }
		$out[ strtolower( $email ) ] = array( 'name' => $name, 'email' => $email, 'src' => $src );
	};
	foreach ( $saved as $c ) { $add( $c['name'] ?? '', $c['email'] ?? '', 'contact' ); }
	foreach ( (array) get_user_meta( $uid, 'mwm_recents', true ) as $c ) { $add( $c['name'] ?? '', $c['email'] ?? '', 'récent' ); }
	if ( '' !== $q && strlen( $q ) >= 2 ) {
		foreach ( get_users( array( 'search' => '*' . $q . '*', 'search_columns' => array( 'user_login', 'display_name', 'user_email' ), 'number' => 8, 'fields' => array( 'ID', 'display_name', 'user_email' ) ) ) as $u ) {
			$mb = (string) get_user_meta( $u->ID, 'mwm_email', true );
			$add( $u->display_name, '' !== $mb ? $mb : $u->user_email, 'annuaire' );
		}
	}
	return array( 'contacts' => array_slice( array_values( $out ), 0, '' === $q ? 500 : 12 ) );
}
function mwm_r_contacts_edit( $r ) {
	$uid = get_current_user_id();
	$saved = (array) get_user_meta( $uid, 'mwm_contacts', true );
	$email = strtolower( sanitize_email( (string) $r['email'] ) );
	if ( 'delete' === $r['op'] ) { unset( $saved[ $email ] ); }
	else {
		if ( ! is_email( $email ) ) { return mwm_err( 'Adresse invalide.' ); }
		$saved[ $email ] = array( 'name' => sanitize_text_field( (string) $r['name'] ), 'email' => $email );
	}
	update_user_meta( $uid, 'mwm_contacts', array_slice( $saved, 0, 1000, true ) );
	return array( 'ok' => 1 );
}
function mwm_r_prefs( $r ) {
	$p = mwm_prefs();
	$p['signature'] = wp_kses( (string) $r['signature'], array( 'b' => array(), 'strong' => array(), 'i' => array(), 'em' => array(), 'u' => array(), 'br' => array(), 'a' => array( 'href' => array() ), 'div' => array(), 'p' => array() ) );
	$p['per_page']  = max( 10, min( 100, (int) $r['per_page'] ) );
	$p['from_name'] = sanitize_text_field( (string) $r['from_name'] );
	$p['images']    = empty( $r['images'] ) ? 0 : 1;
	$p['mark_read'] = empty( $r['mark_read'] ) ? 0 : 1;
	update_user_meta( get_current_user_id(), 'mwm_prefs', $p );
	return array( 'ok' => 1, 'prefs' => $p );
}
function mwm_r_password( $r ) {
	$b = mwm_my_box( (int) $r['box'] );
	if ( is_wp_error( $b ) ) { return $b; }
	if ( ! empty( $b['ext'] ) ) { return mwm_err( 'Le mot de passe d\'une adresse personnelle se change chez son hébergeur ; ici, supprimez puis rajoutez l\'adresse.' ); }
	if ( 'local' !== $b['auth'] ) { return mwm_err( 'Cette boîte utilise le mot de passe de votre compte LDAP : changez-le depuis votre profil.' ); }
	$im = mwm_imap_login( $b['email'], (string) $r['current'], $b );
	if ( is_wp_error( $im ) ) { return mwm_err( 'Mot de passe actuel incorrect.', 403 ); }
	$im->logout();
	$new = (string) $r['new'];
	if ( strlen( $new ) < 10 ) { return mwm_err( 'Nouveau mot de passe : 10 caractères minimum.' ); }
	$x = mwm_q( 'UPDATE ' . mwm_t( 'users' ) . ' SET password = ?, updated = NOW() WHERE id = ?', 'si', array( mwm_hash_password( $new ), (int) $b['id'] ) );
	if ( is_wp_error( $x ) ) { return $x; }
	mwm_session_store( $b['id'], $new );
	return array( 'ok' => 1 );
}

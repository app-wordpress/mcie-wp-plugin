<?php
/**
 * 1.42.0 — Synology Contacts et Synology Chat : groupes et contacts.
 *
 * Synology ne publie pas d'API pour créer des carnets de groupe (Contacts) ni des canaux (Chat). Fonctionnement :
 *  1. L'extension tient à jour les groupes de l'annuaire LDAP : niveaux (SIO 1, SIO 2, Bachelor, Master 1, Master 2),
 *     promotions (SISR, SLAM, options Bachelor et Master), écoles (etab-…), entreprises (entreprise-…),
 *     support (niveaux 1, 2, 3) et administrateurs.
 *  2. Une seule fois dans DSM, l'administrateur crée pour chaque groupe un carnet d'adresses de groupe (Contacts)
 *     partagé avec ce groupe, et un canal privé (Chat) ; il colle ici l'adresse CardDAV du carnet et l'URL du
 *     webhook entrant du canal.
 *  3. Ensuite, toutes les heures (et sur demande) : chaque carnet est rempli avec les fiches des membres du groupe
 *     (CardDAV, norme standard : fiches ajoutées, mises à jour, retirées) ; chaque nouveau membre est annoncé dans
 *     le canal Chat du groupe (webhook entrant officiel).
 * Seules les fiches créées par l'extension (identifiant « mcie-… ») sont modifiées ou retirées dans un carnet.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Réglages                                                            */
/* ------------------------------------------------------------------ */
function mciel_syno_opts() {
	$o = wp_parse_args( (array) get_option( 'mciel_syno', array() ), array(
		'dsm_url'   => 'https://inframcie.fr:5001',
		'dav_user'  => '',
		'dav_pass'  => '',
		'carnets'   => array(), /* cn => URL CardDAV du carnet */
		'webhooks'  => array(), /* cn => URL du webhook entrant Chat */
		'bienvenue' => 1,
	) );
	$o['carnets']  = (array) $o['carnets'];
	$o['webhooks'] = (array) $o['webhooks'];
	return $o;
}

/** Groupes « niveau » : réunion des promotions d'un niveau (canal Chat et carnet par niveau) */
function mciel_syno_niveaux() {
	return (array) apply_filters( 'mciel_syno_niveaux', array(
		'niveau-sio1'     => array( 'SIO 1', array( 'bts-sio-sisr1', 'bts-sio-slam1' ) ),
		'niveau-sio2'     => array( 'SIO 2', array( 'bts-sio-sisr2', 'bts-sio-slam2' ) ),
		'niveau-bachelor' => array( 'Bachelor', array( 'bachelor-ssr', 'bachelor-cyber', 'bachelor-dev', 'bachelor-web', 'bachelor-ia' ) ),
		'niveau-master1'  => array( 'Master 1', array( 'master1-cyber', 'master1-dev', 'master1-web', 'master1-ssr', 'master1-ia' ) ),
		'niveau-master2'  => array( 'Master 2', array( 'master2-cyber', 'master2-dev', 'master2-web', 'master2-ssr', 'master2-ia' ) ),
	) );
}

/**
 * Catalogue des groupes proposés pour Contacts et Chat : cn => array( libellé, famille ).
 * Familles : niveau, promotion, ecole, entreprise, support, admin.
 */
function mciel_syno_catalogue( $groups ) {
	$c = array();
	foreach ( mciel_syno_niveaux() as $cn => $n ) { $c[ $cn ] = array( 'Tous les ' . $n[0], 'niveau' ); }
	$lib = array( 'bts-sio-sisr1' => 'SIO 1 SISR', 'bts-sio-sisr2' => 'SIO 2 SISR', 'bts-sio-slam1' => 'SIO 1 SLAM', 'bts-sio-slam2' => 'SIO 2 SLAM' );
	foreach ( function_exists( 'mciel_promo_groupes' ) ? mciel_promo_groupes() : array() as $cn ) {
		$c[ $cn ] = array( $lib[ $cn ] ?? ucwords( str_replace( array( 'bachelor-', 'master1-', 'master2-', '-' ), array( 'Bachelor ', 'Master 1 ', 'Master 2 ', ' ' ), $cn ) ), 'promotion' );
	}
	foreach ( array( 'support-n1' => 'Support niveau 1', 'support-n2' => 'Support niveau 2', 'support-n3-systeme' => 'Support niveau 3 · système et réseau', 'support-n3-wordpress' => 'Support niveau 3 · WordPress', 'admins-wordpress' => 'Administrateurs WordPress', 'developpeur-web' => 'Développeurs web' ) as $cn => $l ) {
		if ( isset( $groups[ $cn ] ) ) { $c[ $cn ] = array( $l, 0 === strpos( $cn, 'support' ) ? 'support' : 'admin' ); }
	}
	foreach ( array_keys( $groups ) as $cn ) {
		if ( 0 === strpos( $cn, 'etab-' ) ) { $c[ $cn ] = array( 'École · ' . ucwords( str_replace( '-', ' ', substr( $cn, 5 ) ) ), 'ecole' ); }
		elseif ( 0 === strpos( $cn, 'entreprise-' ) ) { $c[ $cn ] = array( 'Entreprise · ' . ucwords( str_replace( '-', ' ', substr( $cn, 11 ) ) ), 'entreprise' ); }
	}
	return $c;
}

/* ------------------------------------------------------------------ */
/* 1. Groupes « niveau » dans l'annuaire                               */
/* ------------------------------------------------------------------ */
/** Crée les groupes niveau-… et y place les membres des promotions correspondantes. Retourne le nombre de changements. */
function mciel_syno_niveaux_sync( $conn, &$groups ) {
	$n = 0;
	foreach ( mciel_syno_niveaux() as $cn => $def ) {
		if ( ! isset( $groups[ $cn ] ) ) {
			mciel_syncing( true );
			$r = mciel_create_group( $conn, $cn, 'Niveau ' . $def[0] . ' : toutes les promotions (Contacts et Chat, géré par ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ')' );
			mciel_syncing( false );
			if ( is_wp_error( $r ) ) { continue; }
			$groups = mciel_ldap_groups( $conn );
			if ( ! isset( $groups[ $cn ] ) ) { continue; }
		}
		$voulus = array();
		foreach ( $def[1] as $p ) { if ( isset( $groups[ $p ] ) ) { $voulus = array_merge( $voulus, $groups[ $p ][3] ); } }
		$voulus = array_values( array_unique( $voulus ) );
		$actuels = $groups[ $cn ][3];
		foreach ( array_diff( $voulus, $actuels ) as $uid ) {
			$dn = 'uid=' . ldap_escape( $uid, '', LDAP_ESCAPE_DN ) . ',' . mciel_dn( 'users_dn' );
			mciel_syncing( true );
			$r = mciel_set_membership( $conn, $groups[ $cn ], $uid, $dn, true );
			mciel_syncing( false );
			if ( true === $r ) { $groups[ $cn ][3][] = $uid; $n++; }
		}
		foreach ( array_diff( $actuels, $voulus ) as $uid ) {
			$dn = 'uid=' . ldap_escape( $uid, '', LDAP_ESCAPE_DN ) . ',' . mciel_dn( 'users_dn' );
			mciel_syncing( true );
			$r = mciel_set_membership( $conn, $groups[ $cn ], $uid, $dn, false );
			mciel_syncing( false );
			if ( true === $r ) { $groups[ $cn ][3] = array_values( array_diff( $groups[ $cn ][3], array( $uid ) ) ); $n++; }
		}
	}
	return $n;
}

/* ------------------------------------------------------------------ */
/* 2. Fiches des membres (vCard)                                       */
/* ------------------------------------------------------------------ */
/** Lit les attributs utiles des comptes (uid => tableau), par lots */
function mciel_syno_personnes( $conn, $uids ) {
	$out = array();
	foreach ( array_chunk( array_values( array_unique( $uids ) ), 40 ) as $lot ) {
		$f  = '(|' . implode( '', array_map( function ( $u ) { return '(uid=' . ldap_escape( $u, '', LDAP_ESCAPE_FILTER ) . ')'; }, $lot ) ) . ')';
		$sr = @ldap_search( $conn, mciel_dn( 'users_dn' ), $f, array( 'uid', 'cn', 'givenname', 'sn', 'displayname', 'mail', 'mail2', 'o', 'telephonenumber', 'mobile' ) ); // phpcs:ignore
		if ( ! $sr ) { continue; }
		$e = ldap_get_entries( $conn, $sr );
		for ( $i = 0; $i < (int) $e['count']; $i++ ) {
			$g = function ( $a ) use ( $e, $i ) { return (string) ( $e[ $i ][ $a ][0] ?? '' ); };
			$uid = strtolower( $g( 'uid' ) );
			if ( '' === $uid ) { continue; }
			$wp  = get_user_by( 'login', $uid );
			$out[ $uid ] = array(
				'uid'    => $uid,
				'prenom' => $g( 'givenname' ),
				'nom'    => $g( 'sn' ),
				'aff'    => $g( 'displayname' ) ?: $g( 'cn' ) ?: $uid,
				'mail'   => $g( 'mail2' ),
				'mail1'  => $g( 'mail' ),
				'org'    => $g( 'o' ),
				'tel'    => $g( 'telephonenumber' ) ?: $g( 'mobile' ),
				'promo'  => ( $wp && function_exists( 'mcie_promo_label' ) ) ? (string) mcie_promo_label( $wp->ID ) : '',
				'ecole'  => $wp ? (string) get_user_meta( $wp->ID, 'mcie_ecole', true ) : '',
			);
		}
	}
	return $out;
}

/** Comptes jamais publiés dans les carnets (comptes de service, compte d'administration du NAS) */
function mciel_syno_exclus() {
	return array_map( 'strtolower', (array) apply_filters( 'mciel_syno_exclus', array( 'admin', 'newsletter', 'noreply', 'guest' ) ) );
}

function mciel_syno_vcard_esc( $v ) { return str_replace( array( '\\', ';', ',', "\r", "\n" ), array( '\\\\', '\\;', '\\,', '', '\\n' ), (string) $v ); }

/** Fiche vCard 3.0 d'une personne */
function mciel_syno_vcard( $p, $libelle_groupe = '' ) {
	$e = 'mciel_syno_vcard_esc';
	$l = array( 'BEGIN:VCARD', 'VERSION:3.0', 'UID:mcie-' . $p['uid'], 'FN:' . $e( $p['aff'] ), 'N:' . $e( $p['nom'] ) . ';' . $e( $p['prenom'] ) . ';;;' );
	if ( '' !== $p['mail'] ) { $l[] = 'EMAIL;TYPE=INTERNET,WORK,PREF:' . $e( $p['mail'] ); }
	/* L'adresse d'inscription (personnelle) n'est jamais publiée dans les carnets : seule l'adresse @inframcie.fr l'est. */
	if ( '' !== $p['tel'] ) { $l[] = 'TEL;TYPE=WORK:' . $e( $p['tel'] ); }
	$org = '' !== $p['org'] ? $p['org'] : ( '' !== $p['ecole'] ? preg_replace( '/\s*\([^()]*\)\s*$/', '', $p['ecole'] ) : '' );
	if ( '' !== $org ) { $l[] = 'ORG:' . $e( $org ); }
	if ( '' !== $p['promo'] ) { $l[] = 'TITLE:' . $e( $p['promo'] ); }
	if ( '' !== $libelle_groupe ) { $l[] = 'CATEGORIES:' . $e( $libelle_groupe ); }
	$l[] = 'NOTE:' . $e( 'Fiche gérée par ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ' (MCIE LDAP) — modifiez le compte, pas cette fiche.' );
	$l[] = 'REV:' . gmdate( 'Ymd\THis\Z' );
	$l[] = 'END:VCARD';
	return implode( "\r\n", $l ) . "\r\n";
}

/* ------------------------------------------------------------------ */
/* 3. CardDAV : remplissage d'un carnet                                */
/* ------------------------------------------------------------------ */
function mciel_syno_dav( $method, $url, $body = null, $headers = array() ) {
	$o = mciel_syno_opts();
	$h = array_merge( array( 'Authorization' => 'Basic ' . base64_encode( $o['dav_user'] . ':' . mciel_decrypt( (string) $o['dav_pass'] ) ) ), $headers );
	return wp_remote_request( $url, array( 'method' => $method, 'headers' => $h, 'body' => $body, 'timeout' => 20, 'redirection' => 0 ) );
}

/** Fiches « mcie-… » présentes dans un carnet : nom de fichier => etag */
function mciel_syno_dav_liste( $carnet ) {
	$xml = '<?xml version="1.0" encoding="utf-8"?><d:propfind xmlns:d="DAV:"><d:prop><d:getetag/></d:prop></d:propfind>';
	$r   = mciel_syno_dav( 'PROPFIND', $carnet, $xml, array( 'Depth' => '1', 'Content-Type' => 'application/xml; charset=utf-8' ) );
	if ( is_wp_error( $r ) ) { return $r; }
	$code = (int) wp_remote_retrieve_response_code( $r );
	if ( 207 !== $code ) { return new WP_Error( 'mciel_dav', 'le carnet répond ' . $code . ( 401 === $code ? ' (identifiant ou mot de passe CardDAV refusé)' : ( 404 === $code ? ' (adresse du carnet introuvable)' : '' ) ) ); }
	$out = array();
	if ( preg_match_all( '#<[a-z0-9]*:?response\b.*?</[a-z0-9]*:?response>#is', (string) wp_remote_retrieve_body( $r ), $m ) ) {
		foreach ( $m[0] as $bloc ) {
			if ( ! preg_match( '#<[a-z0-9]*:?href>([^<]+)</#i', $bloc, $h ) ) { continue; }
			$f = rawurldecode( basename( trim( $h[1] ) ) );
			if ( 0 !== strpos( $f, 'mcie-' ) ) { continue; }
			$et = preg_match( '#<[a-z0-9]*:?getetag>([^<]*)</#i', $bloc, $x ) ? trim( html_entity_decode( $x[1] ) ) : '';
			$out[ $f ] = $et;
		}
	}
	return $out;
}

/** Synchronise un carnet avec les membres d'un groupe. Retourne array( ajoutées/mises à jour, retirées ) ou WP_Error */
function mciel_syno_carnet_sync( $carnet, $personnes, $libelle ) {
	$carnet = trailingslashit( $carnet );
	$deja   = mciel_syno_dav_liste( $carnet );
	if ( is_wp_error( $deja ) ) { return $deja; }
	$empreintes = (array) get_option( 'mciel_syno_empreintes', array() );
	$maj = 0; $ret = 0; $voulues = array();
	foreach ( $personnes as $p ) {
		$f = 'mcie-' . sanitize_file_name( $p['uid'] ) . '.vcf';
		$voulues[ $f ] = true;
		$v = mciel_syno_vcard( $p, $libelle );
		$k = md5( $carnet . $f );
		$h = md5( preg_replace( '/^REV:.*$/m', '', $v ) );
		if ( isset( $deja[ $f ] ) && ( $empreintes[ $k ] ?? '' ) === $h ) { continue; } /* fiche inchangée */
		$r = mciel_syno_dav( 'PUT', $carnet . rawurlencode( $f ), $v, array( 'Content-Type' => 'text/vcard; charset=utf-8' ) );
		if ( ! is_wp_error( $r ) && in_array( (int) wp_remote_retrieve_response_code( $r ), array( 200, 201, 204 ), true ) ) { $empreintes[ $k ] = $h; $maj++; }
	}
	foreach ( array_keys( $deja ) as $f ) {
		if ( isset( $voulues[ $f ] ) ) { continue; }
		$r = mciel_syno_dav( 'DELETE', $carnet . rawurlencode( $f ) );
		if ( ! is_wp_error( $r ) && in_array( (int) wp_remote_retrieve_response_code( $r ), array( 200, 204, 404 ), true ) ) { unset( $empreintes[ md5( $carnet . $f ) ] ); $ret++; }
	}
	update_option( 'mciel_syno_empreintes', $empreintes, false );
	return array( $maj, $ret );
}

/* ------------------------------------------------------------------ */
/* 4. Chat : annonces dans les canaux (webhooks entrants)              */
/* ------------------------------------------------------------------ */
function mciel_syno_chat_poster( $webhook, $texte ) {
	$r = wp_remote_post( $webhook, array( 'timeout' => 15, 'body' => array( 'payload' => wp_json_encode( array( 'text' => $texte ) ) ) ) );
	if ( is_wp_error( $r ) ) { return $r; }
	$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	if ( ! is_array( $j ) || empty( $j['success'] ) ) { return new WP_Error( 'mciel_chat', 'Chat a refusé le message (' . wp_remote_retrieve_response_code( $r ) . ' ' . substr( (string) wp_remote_retrieve_body( $r ), 0, 120 ) . ')' ); }
	return true;
}

/* ------------------------------------------------------------------ */
/* Synchronisation complète                                            */
/* ------------------------------------------------------------------ */
/** Retourne un bilan (lignes de texte) */
function mciel_syno_sync( $seul = '' ) {
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( 'Annuaire : ' . $conn->get_error_message() ); }
	$groups = mciel_ldap_groups( $conn );
	$bilan  = array();
	$n = mciel_syno_niveaux_sync( $conn, $groups );
	$bilan[] = 'Groupes de niveau : ' . ( $n ? $n . ' changement(s)' : 'à jour' ) . '.';
	$o    = mciel_syno_opts();
	$cat  = mciel_syno_catalogue( $groups );
	$snap = (array) get_option( 'mciel_syno_membres', array() );
	$excl = mciel_syno_exclus();
	$cible = array_unique( array_merge( array_keys( array_filter( $o['carnets'] ) ), array_keys( array_filter( $o['webhooks'] ) ) ) );
	if ( '' !== $seul ) { $cible = array_intersect( $cible, array( $seul ) ); }
	foreach ( $cible as $cn ) {
		if ( ! isset( $groups[ $cn ] ) ) { $bilan[] = $cn . ' : groupe absent de l\'annuaire.'; continue; }
		$lib  = $cat[ $cn ][0] ?? $cn;
		$uids = array_values( array_diff( $groups[ $cn ][3], $excl ) );
		if ( ! empty( $o['carnets'][ $cn ] ) ) {
			$r = mciel_syno_carnet_sync( $o['carnets'][ $cn ], mciel_syno_personnes( $conn, $uids ), $lib );
			$bilan[] = $lib . ' · Contacts : ' . ( is_wp_error( $r ) ? 'ERREUR — ' . $r->get_error_message() : count( $uids ) . ' membre(s), ' . $r[0] . ' fiche(s) ajoutée(s) ou mise(s) à jour, ' . $r[1] . ' retirée(s).' );
		}
		if ( ! empty( $o['webhooks'][ $cn ] ) ) {
			$avant = $snap[ $cn ] ?? null;
			if ( null !== $avant && $o['bienvenue'] ) {
				$nouveaux = array_diff( $uids, (array) $avant );
				if ( $nouveaux ) {
					$p = mciel_syno_personnes( $conn, $nouveaux );
					$noms = array_map( function ( $x ) { return $x['aff']; }, $p );
					$t = ( 1 === count( $noms ) ? 'Bienvenue à ' . reset( $noms ) : 'Bienvenue à ' . implode( ', ', array_slice( $noms, 0, 20 ) ) . ( count( $noms ) > 20 ? ' et ' . ( count( $noms ) - 20 ) . ' autres' : '' ) ) . ' dans le canal « ' . $lib . ' » !';
					$r = mciel_syno_chat_poster( $o['webhooks'][ $cn ], $t );
					$bilan[] = $lib . ' · Chat : ' . ( is_wp_error( $r ) ? 'ERREUR — ' . $r->get_error_message() : count( $noms ) . ' nouveau(x) membre(s) annoncé(s).' );
				}
			}
			$snap[ $cn ] = $uids;
		}
	}
	update_option( 'mciel_syno_membres', $snap, false );
	ldap_unbind( $conn );
	update_option( 'mciel_syno_dernier', array( time(), $bilan ), false );
	return $bilan;
}

/* Toutes les heures */
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'mciel_syno_cron' ) ) { wp_schedule_event( time() + 300, 'hourly', 'mciel_syno_cron' ); }
} );
add_action( 'mciel_syno_cron', function () { if ( function_exists( 'mciel_sync_ready' ) && ! mciel_sync_ready() ) { return; } mciel_syno_sync(); } );
/* Nouveau compte ou changement de promotion : synchronisation dans la minute */
foreach ( array( 'mciel_account_created', 'mcie_promo_changed' ) as $mciel_h ) {
	add_action( $mciel_h, function () { if ( ! wp_next_scheduled( 'mciel_syno_cron_unique' ) ) { wp_schedule_single_event( time() + 60, 'mciel_syno_cron_unique' ); } }, 50 );
}
unset( $mciel_h );
add_action( 'mciel_syno_cron_unique', function () { mciel_syno_sync(); } );

/* ------------------------------------------------------------------ */
/* Page Réglages › Synology Contacts et Chat                           */
/* ------------------------------------------------------------------ */
add_action( 'admin_menu', function () {
	add_options_page( 'Synology Contacts et Chat', 'Synology Contacts et Chat', 'manage_options', 'mciel-syno', 'mciel_syno_page' );
} );

/* Enregistrement et actions */
add_action( 'admin_post_mciel_syno', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé.' ); }
	check_admin_referer( 'mciel_syno' );
	$o  = mciel_syno_opts();
	$do = sanitize_key( wp_unslash( $_POST['faire'] ?? 'enregistrer' ) );
	$o['dsm_url']   = esc_url_raw( untrailingslashit( wp_unslash( $_POST['dsm_url'] ?? $o['dsm_url'] ) ) );
	$o['dav_user']  = sanitize_user( wp_unslash( $_POST['dav_user'] ?? '' ) );
	$o['bienvenue'] = empty( $_POST['bienvenue'] ) ? 0 : 1;
	$pw = (string) wp_unslash( $_POST['dav_pass'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( '' !== $pw ) { $o['dav_pass'] = mciel_encrypt( $pw ); }
	foreach ( array( 'carnets', 'webhooks' ) as $k ) {
		$o[ $k ] = array();
		foreach ( (array) wp_unslash( $_POST[ $k ] ?? array() ) as $cn => $url ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$url = esc_url_raw( trim( (string) $url ) );
			if ( '' !== $url && 0 === strpos( $url, 'https://' ) ) { $o[ $k ][ sanitize_key( $cn ) ] = $url; }
		}
	}
	update_option( 'mciel_syno', $o, false );
	$msg = array( 'Réglages enregistrés.' );
	if ( 'synchroniser' === $do ) { $msg = array_merge( $msg, mciel_syno_sync() ); }
	if ( 0 === strpos( $do, 'tester-' ) ) {
		$cn = substr( $do, 7 );
		if ( ! empty( $o['carnets'][ $cn ] ) ) { $r = mciel_syno_dav_liste( trailingslashit( $o['carnets'][ $cn ] ) ); $msg[] = 'Carnet ' . $cn . ' : ' . ( is_wp_error( $r ) ? 'ERREUR — ' . $r->get_error_message() : 'joignable (' . count( $r ) . ' fiche(s) gérée(s) par le site).' ); }
		if ( ! empty( $o['webhooks'][ $cn ] ) ) { $r = mciel_syno_chat_poster( $o['webhooks'][ $cn ], 'Test de connexion depuis ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ' (MCIE LDAP).' ); $msg[] = 'Canal ' . $cn . ' : ' . ( is_wp_error( $r ) ? 'ERREUR — ' . $r->get_error_message() : 'message de test publié.' ); }
	}
	set_transient( 'mciel_syno_msg_' . get_current_user_id(), $msg, 300 );
	wp_safe_redirect( admin_url( 'options-general.php?page=mciel-syno' ) );
	exit;
} );

/* Téléchargement du carnet d'un groupe (.vcf), pour un import manuel dans Contacts */
add_action( 'admin_post_mciel_syno_vcf', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé.' ); }
	check_admin_referer( 'mciel_syno_vcf' );
	$cn   = sanitize_key( wp_unslash( $_GET['cn'] ?? '' ) );
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { wp_die( esc_html( $conn->get_error_message() ) ); }
	$groups = mciel_ldap_groups( $conn );
	if ( ! isset( $groups[ $cn ] ) ) { wp_die( 'Groupe introuvable.' ); }
	$lib = mciel_syno_catalogue( $groups )[ $cn ][0] ?? $cn;
	$out = '';
	foreach ( mciel_syno_personnes( $conn, array_diff( $groups[ $cn ][3], mciel_syno_exclus() ) ) as $p ) { $out .= mciel_syno_vcard( $p, $lib ); }
	ldap_unbind( $conn );
	nocache_headers();
	header( 'Content-Type: text/vcard; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $cn . '.vcf"' );
	echo $out; // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
} );

function mciel_syno_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$o    = mciel_syno_opts();
	$conn = mciel_connect( true );
	$groups = is_wp_error( $conn ) ? array() : mciel_ldap_groups( $conn );
	if ( ! is_wp_error( $conn ) ) { ldap_unbind( $conn ); }
	$cat  = mciel_syno_catalogue( $groups );
	$fam  = array( 'niveau' => 'Niveaux', 'promotion' => 'Promotions', 'support' => 'Support', 'admin' => 'Administration', 'ecole' => 'Écoles', 'entreprise' => 'Entreprises' );
	$msg  = get_transient( 'mciel_syno_msg_' . get_current_user_id() );
	delete_transient( 'mciel_syno_msg_' . get_current_user_id() );
	$der  = get_option( 'mciel_syno_dernier' );
	$dsm  = untrailingslashit( $o['dsm_url'] );
	?>
	<div class="wrap">
		<h1>Synology Contacts et Chat</h1>
		<?php if ( is_wp_error( $conn ) ) : ?><div class="notice notice-error"><p>Annuaire injoignable : <?php echo esc_html( $conn->get_error_message() ); ?></p></div><?php endif; ?>
		<?php if ( $msg ) : ?><div class="notice notice-info"><p><?php echo implode( '<br>', array_map( 'esc_html', (array) $msg ) ); // phpcs:ignore ?></p></div><?php endif; ?>
		<div class="card" style="max-width:none">
			<h2>Mise en place (une seule fois par groupe, dans DSM)</h2>
			<ol>
				<li><strong>Contacts</strong> (<a href="<?php echo esc_url( $dsm . '/?launchApp=SYNO.SDS.Contacts.Application' ); ?>" target="_blank" rel="noopener">ouvrir</a>) : « + » à côté de <em>Carnet d'adresses de groupe</em> › <em>Ajouter un carnet d'adresses</em>, nommez-le comme le libellé ci-dessous, puis partagez-le avec le groupe LDAP du même nom (lecture seule). Dans les paramètres du carnet, copiez son <em>adresse CardDAV</em> et collez-la dans la colonne « Carnet ».</li>
				<li><strong>Chat</strong> (<a href="<?php echo esc_url( $dsm . '/?launchApp=SYNO.SDS.Chat.Application' ); ?>" target="_blank" rel="noopener">ouvrir</a>) : <em>Créer</em> › canal privé portant le libellé, membres = groupe LDAP du même nom. Puis <em>Profil › Intégration › Webhooks entrants › Créer</em> pour ce canal et collez l'URL dans la colonne « Webhook Chat ».</li>
				<li>Compte CardDAV : un compte du NAS qui gère les carnets de groupe (administrateur de Contacts). Son mot de passe est chiffré.</li>
				<li>Ensuite tout est automatique : toutes les heures et une minute après chaque création de compte, les carnets reçoivent les fiches des membres (ajout, mise à jour, retrait) et chaque nouveau membre est annoncé dans le canal de son groupe.</li>
			</ol>
			<p class="description">Le carnet « Contacts de l'équipe » de Synology contient déjà tous les comptes du NAS ; les carnets ci-dessous ne contiennent que les membres de chaque groupe. Comptes jamais publiés : <?php echo esc_html( implode( ', ', mciel_syno_exclus() ) ); ?>.</p>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mciel_syno' ); ?><input type="hidden" name="action" value="mciel_syno">
			<table class="form-table">
				<tr><th>Adresse de DSM</th><td><input type="url" class="regular-text" name="dsm_url" value="<?php echo esc_attr( $o['dsm_url'] ); ?>"></td></tr>
				<tr><th>Compte CardDAV</th><td><input type="text" name="dav_user" value="<?php echo esc_attr( $o['dav_user'] ); ?>" autocomplete="off"> <input type="password" name="dav_pass" value="" placeholder="<?php echo $o['dav_pass'] ? 'enregistré (laisser vide)' : 'mot de passe'; ?>" autocomplete="new-password"></td></tr>
				<tr><th>Annonces Chat</th><td><label><input type="checkbox" name="bienvenue" value="1" <?php checked( $o['bienvenue'] ); ?>> Annoncer chaque nouveau membre dans le canal de son groupe</label></td></tr>
			</table>
			<?php foreach ( $fam as $f => $titre ) :
				$l = array_filter( $cat, function ( $x ) use ( $f ) { return $x[1] === $f; } );
				if ( ! $l ) { continue; } ?>
			<h2><?php echo esc_html( $titre ); ?> (<?php echo count( $l ); ?>)</h2>
			<table class="widefat striped">
				<thead><tr><th>Groupe LDAP</th><th>Libellé (carnet et canal)</th><th>Membres</th><th>Carnet (adresse CardDAV)</th><th>Webhook Chat</th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $l as $cn => $x ) : $nb = isset( $groups[ $cn ] ) ? count( array_diff( $groups[ $cn ][3], mciel_syno_exclus() ) ) : 0; ?>
					<tr>
						<td><code><?php echo esc_html( $cn ); ?></code><?php if ( ! isset( $groups[ $cn ] ) ) : ?><br><small>créé à la prochaine synchronisation</small><?php endif; ?></td>
						<td><?php echo esc_html( $x[0] ); ?></td>
						<td><?php echo (int) $nb; ?></td>
						<td><input type="url" style="width:100%" name="carnets[<?php echo esc_attr( $cn ); ?>]" value="<?php echo esc_attr( $o['carnets'][ $cn ] ?? '' ); ?>" placeholder="<?php echo esc_attr( $dsm ); ?>/carddav/…"></td>
						<td><input type="url" style="width:100%" name="webhooks[<?php echo esc_attr( $cn ); ?>]" value="<?php echo esc_attr( $o['webhooks'][ $cn ] ?? '' ); ?>" placeholder="https://…/webapi/entry.cgi?api=SYNO.Chat.External&amp;method=incoming…"></td>
						<td style="white-space:nowrap"><?php if ( ! empty( $o['carnets'][ $cn ] ) || ! empty( $o['webhooks'][ $cn ] ) ) : ?><button class="button" name="faire" value="tester-<?php echo esc_attr( $cn ); ?>">Tester</button> <?php endif; ?><?php if ( isset( $groups[ $cn ] ) ) : ?><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mciel_syno_vcf&cn=' . rawurlencode( $cn ) ), 'mciel_syno_vcf' ) ); ?>">.vcf</a><?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endforeach; ?>
			<p class="submit"><button class="button button-primary" name="faire" value="enregistrer">Enregistrer</button> <button class="button" name="faire" value="synchroniser">Enregistrer et synchroniser maintenant</button></p>
		</form>
		<?php if ( is_array( $der ) ) : ?>
		<h2>Dernière synchronisation : <?php echo esc_html( wp_date( 'd/m/Y H:i', (int) $der[0] ) ); ?></h2>
		<ul><?php foreach ( (array) $der[1] as $li ) : ?><li><?php echo esc_html( $li ); ?></li><?php endforeach; ?></ul>
		<?php endif; ?>
	</div>
	<?php
}

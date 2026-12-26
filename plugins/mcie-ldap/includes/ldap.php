<?php
/**
 * MCIE LDAP – réglages et dialogue avec l'annuaire Active Directory.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciel_defaults() {
	return array(
		'actif'          => 0,
		'type'           => 'auto',    /* auto | ad | synology (Synology LDAP Server / OpenLDAP) */
		'hote'           => 'dc01.exemple.lan',
		'port'           => 636,
		'chiffrement'    => 'ldaps',   /* ldaps | starttls | aucun */
		'verif_cert'     => 1,
		'base_dn'        => 'DC=exemple,DC=lan',
		'bind_dn'        => 'svc-wordpress@exemple.lan',
		'bind_pass'      => '',
		'netbios'        => 'MARTINSCIE',
		'domaine'        => 'exemple.lan',
		'filtre'         => '(&(objectCategory=person)(objectClass=user)(sAMAccountName=%s))',
		'groupe_requis'  => '',
		'roles'          => "CN=GG_Support,OU=Groupes,DC=exemple,DC=lan | mciea_tech_n1\nCN=GG_Formateurs,OU=Groupes,DC=exemple,DC=lan | editor",
		'role_defaut'    => 'subscriber',
		'creer'          => 1,
		'lier_existants' => 0,
		'lien_mdp'       => '',
		'timeout'        => 5,
		/* Synology LDAP Server : création des comptes à l'inscription sur le site */
		'auto_creer'     => 0,
		'users_dn'       => 'cn=users,dc=exemple,dc=lan',
		'groups_dn'      => 'cn=groups,dc=exemple,dc=lan',
		'admin_dn'       => 'uid=root,cn=users,dc=exemple,dc=lan',
		'admin_pass'     => '',
		'groupe_principal' => 'users',
		'groupes_sup'    => '',
		'uid_min'        => 1000001,
		'shell'          => '/bin/sh',
		'home_base'      => '/home',
		'samba'          => 1,
		'mdp_min'        => 10,
		'domaines_email' => '',
		/* Profil choisi à l'inscription → groupe(s) LDAP (créés s'ils n'existent pas) */
		'profils_groupes' => "sisr1 | etudiants-sio1, etudiants-sisr\nsisr2 | etudiants-sio2, etudiants-sisr\nslam1 | etudiants-sio1, etudiants-slam\nslam2 | etudiants-sio2, etudiants-slam\nformateur | formateurs\nscolarite | scolarite\npartenaire | partenaires\npersonnel | personnel\nautre | inscrits\nsio1 | etudiants-sio1\nsio2 | etudiants-sio2\nbssr | etudiants-bachelor, etudiants-bachelor-ssr\nbcyber | etudiants-bachelor, etudiants-bachelor-cyber\nbdev | etudiants-bachelor, etudiants-bachelor-dev\nbweb | etudiants-bachelor, etudiants-bachelor-web\nbia | etudiants-bachelor, etudiants-bachelor-ia",
		'creer_groupes'  => 1,
		'gid_min'        => 1000001,
		/* Synchronisation WordPress ↔ annuaire (Synology) */
		'sync_wp'        => 1,   /* modifications, groupes et rôles poussés vers l'annuaire */
		'sync_suppr'     => 1,   /* suppression dans WordPress → suppression dans l'annuaire */
		'sync_creer'     => 1,   /* compte ajouté dans WordPress → créé dans l'annuaire */
		'groupes_roles'  => 1,   /* un rôle WordPress « Groupe : … » par groupe LDAP */
		'groupes_exclus' => 'administrators, users',
		'import_auto'    => 1,   /* import des comptes et des groupes chaque heure */
		/* Politique des mots de passe (identique au LDAP Server du Synology) */
		'mdp_maj'        => 1,
		'mdp_chiffre'    => 1,
		'mdp_special'    => 0,
		'mdp_nom'        => 1,
		'politique_tous' => 1,   /* aussi pour les comptes locaux WordPress */
		/* Rôle créé dans WordPress → groupe LDAP */
		'roles_groupes'  => 1,
		'roles_ignores'  => 'administrator, editor, author, contributor, subscriber',
	);
}

function mciel_is_syno() {
	$t = (string) mciel_opt( 'type' );
	if ( 'synology' === $t ) { return true; }
	if ( 'ad' === $t ) { return false; }
	return 'synology' === mciel_detect_type();
}

/**
 * Détection automatique du type d'annuaire (réglage « auto », et réglages hérités de la 1.0.0) :
 * lecture anonyme du rootDSE ; l'Active Directory annonce forestFunctionality et la capacité
 * 1.2.840.113556.1.4.800. Sinon (OpenLDAP / Synology) : « synology ». Résultat gardé 12 h.
 */
function mciel_detect_type( $force = false ) {
	static $cache = null;
	$o   = mciel_opt();
	$key = 'mciel_type_' . md5( $o['hote'] . ':' . $o['port'] . ':' . $o['chiffrement'] );
	if ( ! $force && null !== $cache ) { return $cache; }
	if ( ! $force ) {
		$t = get_transient( $key );
		if ( $t ) { return $cache = $t; }
	}
	$type = '';
	$why  = '';
	if ( mciel_available() ) {
		$conn = mciel_raw_connect();
		if ( ! is_wp_error( $conn ) ) {
			$sr = @ldap_read( $conn, '', '(objectClass=*)', array( 'forestfunctionality', 'supportedcapabilities', 'namingcontexts', 'vendorname', 'objectclass' ) ); // phpcs:ignore
			if ( $sr ) {
				$e    = ldap_get_entries( $conn, $sr );
				$caps = isset( $e[0]['supportedcapabilities'] ) ? array_map( 'strval', (array) $e[0]['supportedcapabilities'] ) : array();
				$type = ( isset( $e[0]['forestfunctionality'] ) || in_array( '1.2.840.113556.1.4.800', $caps, true ) ) ? 'ad' : 'synology';
				$why  = 'rootDSE';
			}
			@ldap_unbind( $conn ); // phpcs:ignore
		}
	}
	if ( '' === $type ) { /* serveur muet : indices tirés des réglages */
		$b    = strtolower( (string) $o['bind_dn'] . ' ' . $o['filtre'] );
		$type = ( false !== strpos( $b, 'uid=' ) || false !== strpos( $b, 'posixaccount' ) ) ? 'synology' : ( ( false !== strpos( $b, 'samaccountname' ) && ( false !== strpos( $b, '@' ) || false !== strpos( $b, '\\' ) ) ) ? 'ad' : 'synology' );
		$why  = 'réglages';
	}
	set_transient( $key, $type, 'rootDSE' === $why ? 12 * HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
	update_option( 'mciel_type_detecte', array( 'type' => $type, 'par' => $why, 'le' => time() ), false );
	return $cache = $type;
}

/** DN de base effectif (sans espaces superflus) */
function mciel_base() {
	return trim( preg_replace( '/\s*,\s*/', ',', (string) mciel_opt( 'base_dn' ) ) );
}

/**
 * DN d'un conteneur ou d'un compte, recalé sur le DN de base réel : un réglage resté sur
 * « …,dc=exemple,dc=lan » alors que la base est « dc=inframcie,dc=fr » est corrigé.
 */
function mciel_dn( $key ) {
	$v    = trim( preg_replace( '/\s*,\s*/', ',', (string) mciel_opt( $key ) ) );
	$base = mciel_base();
	if ( '' === $v || '' === $base ) { return $v; }
	if ( strtolower( substr( $v, -strlen( $base ) ) ) === strtolower( $base ) ) { return $v; }
	if ( preg_match( '/^(.*?),?(dc=.*)$/i', $v, $m ) && '' !== $m[1] ) { return rtrim( $m[1], ',' ) . ',' . $base; }
	return $v;
}

function mciel_opt( $key = null ) {
	/* 1.35.0 : réglages fusionnés une seule fois par requête (recalculés si l'option change) */
	static $raw = null, $o = null;
	$r = get_option( 'mciel_reglages', array() );
	if ( null === $o || $r !== $raw ) { $raw = $r; $o = wp_parse_args( (array) $r, mciel_defaults() ); }
	return null === $key ? $o : ( isset( $o[ $key ] ) ? $o[ $key ] : null );
}

/* ------------------------------------------------------------------ */
/* Mot de passe du compte de service                                   */
/* Priorité : constante MCIE_LDAP_BIND_PASS dans wp-config.php,        */
/* sinon valeur chiffrée en base avec les clés de WordPress.           */
/* ------------------------------------------------------------------ */
function mciel_crypt_key() {
	return hash( 'sha256', wp_salt( 'auth' ) . 'mcie-ldap', true );
}

function mciel_encrypt( $plain ) {
	if ( '' === $plain ) { return ''; }
	if ( ! function_exists( 'openssl_encrypt' ) ) { return 'b64:' . base64_encode( $plain ); }
	$iv = random_bytes( 16 );
	$c  = openssl_encrypt( $plain, 'aes-256-cbc', mciel_crypt_key(), OPENSSL_RAW_DATA, $iv );
	return 'enc:' . base64_encode( $iv . $c );
}

function mciel_decrypt( $stored ) {
	$stored = (string) $stored;
	if ( 0 === strpos( $stored, 'b64:' ) ) { return (string) base64_decode( substr( $stored, 4 ) ); }
	if ( 0 !== strpos( $stored, 'enc:' ) || ! function_exists( 'openssl_decrypt' ) ) { return ''; }
	$raw = base64_decode( substr( $stored, 4 ) );
	$out = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', mciel_crypt_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
	return false === $out ? '' : $out;
}

function mciel_bind_pass() {
	if ( mciel_is_syno() && '' === trim( (string) mciel_opt( 'bind_dn' ) ) ) { return mciel_admin_pass(); }
	if ( defined( 'MCIE_LDAP_BIND_PASS' ) ) { return (string) MCIE_LDAP_BIND_PASS; }
	return mciel_decrypt( mciel_opt( 'bind_pass' ) );
}

/** Compte utilisé pour les recherches (Synology : le compte d'administration si aucun compte de lecture n'est indiqué) */
function mciel_bind_dn() {
	$dn = trim( (string) mciel_opt( 'bind_dn' ) );
	if ( ! mciel_is_syno() ) { return $dn; }
	if ( '' === $dn ) { return mciel_dn( 'admin_dn' ); }
	if ( false === strpos( $dn, '=' ) ) { /* « svc-wordpress », « svc@domaine » ou « DOMAINE\svc » : DN LDAP du Synology */
		$u = preg_replace( '/@.*$/', '', substr( $dn, (int) strrpos( '\\' . $dn, '\\' ) ) );
		return 'uid=' . ldap_escape( $u, '', LDAP_ESCAPE_DN ) . ',' . mciel_dn( 'users_dn' );
	}
	return $dn;
}

/** Mot de passe du compte d'administration LDAP (création des comptes) */
function mciel_admin_pass() {
	if ( defined( 'MCIE_LDAP_ADMIN_PASS' ) ) { return (string) MCIE_LDAP_ADMIN_PASS; }
	return mciel_decrypt( mciel_opt( 'admin_pass' ) );
}

/* ------------------------------------------------------------------ */
/* Connexion                                                           */
/* ------------------------------------------------------------------ */
function mciel_available() {
	return function_exists( 'ldap_connect' );
}

/** Ouvre la connexion (chiffrement compris) sans lier de compte. Ressource ou WP_Error. */
function mciel_raw_connect() {
	if ( ! mciel_available() ) {
		return new WP_Error( 'mciel_ext', 'L\'extension PHP LDAP n\'est pas installée sur le serveur (paquet php-ldap).' );
	}
	$o = mciel_opt();
	$mode = $o['chiffrement'];
	if ( 'aucun' !== $mode && ! $o['verif_cert'] && defined( 'LDAP_OPT_X_TLS_REQUIRE_CERT' ) ) {
		ldap_set_option( null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_NEVER ); // phpcs:ignore -- lab : certificat auto-signé
	}
	$uri  = ( 'ldaps' === $mode ? 'ldaps://' : 'ldap://' ) . $o['hote'] . ':' . (int) $o['port'];
	$conn = @ldap_connect( $uri ); // phpcs:ignore
	if ( ! $conn ) { return new WP_Error( 'mciel_uri', 'Adresse du serveur LDAP invalide : ' . $uri ); }
	ldap_set_option( $conn, LDAP_OPT_PROTOCOL_VERSION, 3 );
	ldap_set_option( $conn, LDAP_OPT_REFERRALS, 0 );
	ldap_set_option( $conn, LDAP_OPT_NETWORK_TIMEOUT, max( 1, (int) $o['timeout'] ) );
	if ( defined( 'LDAP_OPT_TIMELIMIT' ) ) { ldap_set_option( $conn, LDAP_OPT_TIMELIMIT, max( 1, (int) $o['timeout'] ) ); }
	if ( 'starttls' === $mode && ! @ldap_start_tls( $conn ) ) { // phpcs:ignore
		return new WP_Error( 'mciel_tls', 'StartTLS a échoué : ' . ldap_error( $conn ) . '. Vérifiez le certificat du contrôleur de domaine.' );
	}
	return $conn;
}

/** Ouvre la connexion et lie le compte de service (ou le compte d'administration si $admin). Retourne la ressource ou WP_Error. */
function mciel_connect( $admin = false ) {
	$conn = mciel_raw_connect();
	if ( is_wp_error( $conn ) ) { return $conn; }
	$o    = mciel_opt();
	$bdn  = $admin ? mciel_dn( 'admin_dn' ) : mciel_bind_dn();
	$pass = $admin ? mciel_admin_pass() : mciel_bind_pass();
	if ( '' === trim( $bdn ) || '' === $pass ) {
		return new WP_Error( 'mciel_bind_cfg', $admin ? 'Compte d\'administration LDAP non configuré (DN ou mot de passe vide).' : 'Compte de service non configuré (identifiant ou mot de passe vide).' );
	}
	if ( ! @ldap_bind( $conn, $bdn, $pass ) ) { // phpcs:ignore
		$err = ldap_error( $conn );
		return new WP_Error( 'mciel_bind', ( $admin ? 'Connexion du compte d\'administration refusée : ' : 'Connexion du compte de service refusée : ' ) . $err . ( 'Can\'t contact LDAP server' === $err ? ' (serveur injoignable, port ou certificat ?)' : '' ) );
	}
	return $conn;
}

/** « EXEMPLE\jdupont », « jdupont@exemple.lan » → « jdupont » */
function mciel_normalize_login( $login ) {
	$login = trim( (string) $login );
	if ( false !== strpos( $login, '\\' ) ) {
		$login = substr( $login, strrpos( $login, '\\' ) + 1 );
	}
	$dom = strtolower( (string) mciel_opt( 'domaine' ) );
	if ( $dom && false !== ( $p = strrpos( $login, '@' ) ) && strtolower( substr( $login, $p + 1 ) ) === $dom ) {
		$login = substr( $login, 0, $p );
	}
	return $login;
}

function mciel_first( $entry, $attr ) {
	$attr = strtolower( $attr );
	return isset( $entry[ $attr ][0] ) ? (string) $entry[ $attr ][0] : '';
}

/** Identifiant d'une entrée (AD : sAMAccountName, Synology : uid) */
function mciel_entry_login( $entry ) {
	return strtolower( mciel_first( $entry, mciel_is_syno() ? 'uid' : 'samaccountname' ) );
}

/** Identifiant stable d'une entrée (AD : objectGUID, Synology : entryUUID, sinon le DN) */
function mciel_entry_guid( $entry ) {
	if ( mciel_is_syno() ) {
		$u = mciel_first( $entry, 'entryuuid' );
		return '' !== $u ? strtolower( $u ) : 'dn:' . strtolower( $entry['dn'] );
	}
	return mciel_guid( mciel_first( $entry, 'objectguid' ) );
}

/** Nom affiché d'une entrée */
function mciel_entry_display( $entry ) {
	foreach ( array( 'displayname', 'gecos' ) as $a ) { if ( '' !== mciel_first( $entry, $a ) ) { return mciel_first( $entry, $a ); } }
	$n = trim( mciel_first( $entry, 'givenname' ) . ' ' . mciel_first( $entry, 'sn' ) );
	return '' !== $n ? $n : mciel_entry_login( $entry );
}

/** Recherche un utilisateur par son identifiant. Retourne l'entrée LDAP ou null. */
function mciel_find_user( $conn, $login ) {
	$o      = mciel_opt();
	$tpl    = $o['filtre'];
	if ( mciel_is_syno() && ( false !== stripos( $tpl, 'sAMAccountName' ) || '(&(objectClass=posixAccount)(uid=%s))' === $tpl ) ) {
		$tpl = '(&(|(objectClass=posixAccount)(objectClass=inetOrgPerson)(objectClass=person))(uid=%s))'; /* filtre AD resté par défaut, ou filtre Synology d'origine : plus tolérant */
	}
	$filter = str_replace( '%s', ldap_escape( $login, '', LDAP_ESCAPE_FILTER ), $tpl );
	$attrs  = mciel_is_syno()
		? array( 'dn', 'uid', 'cn', 'givenname', 'sn', 'displayname', 'gecos', 'mail', 'entryuuid', 'uidnumber' )
		: array( 'dn', 'samaccountname', 'userprincipalname', 'givenname', 'sn', 'displayname', 'mail', 'useraccountcontrol', 'objectguid' );
	$sr     = @ldap_search( $conn, mciel_base(), $filter, $attrs, 0, 2 ); // phpcs:ignore
	if ( ! $sr ) { return null; }
	$e = ldap_get_entries( $conn, $sr );
	if ( empty( $e['count'] ) || 1 !== (int) $e['count'] ) { return null; } /* introuvable ou ambigu */
	return $e[0];
}

/** Membre (direct ou imbriqué) d'un groupe ? Synology / OpenLDAP : memberUid, member ou uniqueMember du groupe */
function mciel_in_group( $conn, $user_dn, $group_dn, $uid = '' ) {
	if ( mciel_is_syno() ) {
		if ( '' === $uid && preg_match( '/^uid=([^,]+),/i', $user_dn, $m ) ) { $uid = $m[1]; }
		$f  = '(|(memberUid=' . ldap_escape( $uid, '', LDAP_ESCAPE_FILTER ) . ')(member=' . ldap_escape( $user_dn, '', LDAP_ESCAPE_FILTER ) . ')(uniqueMember=' . ldap_escape( $user_dn, '', LDAP_ESCAPE_FILTER ) . '))';
		$sr = @ldap_read( $conn, $group_dn, $f, array( 'dn' ) ); // phpcs:ignore
		return $sr && ldap_count_entries( $conn, $sr ) > 0;
	}
	$o      = mciel_opt();
	$filter = '(&(distinguishedName=' . ldap_escape( $user_dn, '', LDAP_ESCAPE_FILTER ) . ')(memberOf:1.2.840.113556.1.4.1941:=' . ldap_escape( $group_dn, '', LDAP_ESCAPE_FILTER ) . '))';
	$sr     = @ldap_search( $conn, mciel_base(), $filter, array( 'dn' ), 0, 1 ); // phpcs:ignore
	if ( ! $sr ) { return false; }
	return ldap_count_entries( $conn, $sr ) > 0;
}

/** Tableau « DN du groupe » => « rôle » depuis les réglages */
function mciel_role_map() {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) mciel_opt( 'roles' ) ) as $line ) {
		if ( false === strpos( $line, '|' ) ) { continue; }
		list( $dn, $role ) = array_map( 'trim', explode( '|', $line, 2 ) );
		if ( '' !== $dn && '' !== $role ) { $out[] = array( $dn, $role ); }
	}
	return $out;
}

/** Rôle WordPress à donner : premier groupe trouvé dans la liste, sinon le rôle par défaut */
function mciel_role_for( $conn, $user_dn, $uid = '' ) {
	foreach ( mciel_role_map() as $m ) {
		if ( get_role( $m[1] ) && mciel_in_group( $conn, $user_dn, $m[0], $uid ) ) { return $m[1]; }
	}
	return (string) mciel_opt( 'role_defaut' );
}

/**
 * Code d'erreur étendu d'Active Directory après un échec de connexion
 * (« data 775 » = compte verrouillé, etc.).
 */
function mciel_ad_code( $conn ) {
	$msg = '';
	if ( defined( 'LDAP_OPT_DIAGNOSTIC_MESSAGE' ) ) { @ldap_get_option( $conn, LDAP_OPT_DIAGNOSTIC_MESSAGE, $msg ); } // phpcs:ignore
	return preg_match( '/data ([0-9a-f]{3})/i', (string) $msg, $m ) ? strtolower( $m[1] ) : '';
}

/**
 * Vérifie un identifiant et un mot de passe dans l'annuaire.
 * Retourne array( entry, role ) ou WP_Error.
 */
function mciel_check( $login, $password ) {
	if ( '' === $login || '' === (string) $password ) {
		return new WP_Error( 'mciel_vide', 'Identifiant ou mot de passe vide.' ); /* jamais de liaison anonyme */
	}
	/* 1.35.0 : annuaire injoignable il y a moins d'une minute → réponse immédiate au lieu d'attendre le délai réseau */
	if ( get_transient( 'mciel_hs' ) ) {
		return new WP_Error( 'mciel_bind', 'Annuaire injoignable (nouvel essai dans moins d\'une minute).' );
	}
	$conn = mciel_connect();
	if ( is_wp_error( $conn ) ) {
		if ( in_array( $conn->get_error_code(), array( 'mciel_uri', 'mciel_tls' ), true ) || ( 'mciel_bind' === $conn->get_error_code() && false !== stripos( $conn->get_error_message(), 'contact' ) ) ) {
			set_transient( 'mciel_hs', 1, (int) apply_filters( 'mciel_pause_injoignable', MINUTE_IN_SECONDS ) );
		}
		return $conn;
	}
	$entry = mciel_find_user( $conn, $login );
	if ( ! $entry ) {
		ldap_unbind( $conn );
		return new WP_Error( 'mciel_inconnu', 'Utilisateur introuvable dans l\'annuaire.' );
	}
	$dn = $entry['dn']; /* compte désactivé : l'AD refuse la liaison (code 533), sans révéler l'état du compte avant le mot de passe */
	/* Vérification du mot de passe : liaison avec le compte de l'utilisateur */
	if ( ! @ldap_bind( $conn, $dn, $password ) ) { // phpcs:ignore
		$code = mciel_is_syno() ? '' : mciel_ad_code( $conn );
		ldap_unbind( $conn );
		$lien = (string) mciel_opt( 'lien_mdp' );
		$chg  = $lien ? ' Changez-le ici : <a href="' . esc_url( $lien ) . '">changer mon mot de passe</a>.' : ' Changez-le depuis un poste du domaine (Ctrl+Alt+Suppr) ou contactez le support.';
		switch ( $code ) {
			case '532': return new WP_Error( 'mciel_expire', 'Votre mot de passe a expiré.' . $chg );
			case '773': return new WP_Error( 'mciel_changer', 'Vous devez changer votre mot de passe avant la première connexion.' . $chg );
			case '775': return new WP_Error( 'mciel_verrou', 'Votre compte est verrouillé après trop d\'essais. Patientez ou contactez le support.' );
			case '533': return new WP_Error( 'mciel_desactive', 'Ce compte est désactivé. Contactez le support.' );
			case '701': return new WP_Error( 'mciel_compte_expire', 'Ce compte a expiré. Contactez le support.' );
			case '530':
			case '531': return new WP_Error( 'mciel_restreint', 'Connexion non autorisée à cette heure ou depuis ce poste.' );
		}
		return new WP_Error( 'mciel_mdp', 'Mot de passe incorrect.' );
	}
	if ( ! mciel_is_syno() && (int) mciel_first( $entry, 'useraccountcontrol' ) & 2 ) { /* sécurité supplémentaire */
		ldap_unbind( $conn );
		return new WP_Error( 'mciel_desactive', 'Ce compte est désactivé. Contactez le support.' );
	}
	/* Relier de nouveau le compte de service pour les recherches de groupes */
	if ( ! @ldap_bind( $conn, mciel_bind_dn(), mciel_bind_pass() ) ) { // phpcs:ignore
		ldap_unbind( $conn );
		return new WP_Error( 'mciel_bind', 'Compte de service refusé.' );
	}
	$req = trim( (string) mciel_opt( 'groupe_requis' ) );
	$uid = mciel_entry_login( $entry );
	if ( '' !== $req && ! mciel_in_group( $conn, $dn, $req, $uid ) ) {
		ldap_unbind( $conn );
		return new WP_Error( 'mciel_groupe', 'Votre compte n\'est pas autorisé à se connecter à ce site.' );
	}
	$role = mciel_role_for( $conn, $dn, $uid );
	ldap_unbind( $conn );
	return array( $entry, $role );
}

/** objectGUID binaire → texte */
function mciel_guid( $bin ) {
	if ( 16 !== strlen( (string) $bin ) ) { return ''; }
	$h = bin2hex( $bin );
	return implode( '-', array(
		implode( '', array_reverse( str_split( substr( $h, 0, 8 ), 2 ) ) ),
		implode( '', array_reverse( str_split( substr( $h, 8, 4 ), 2 ) ) ),
		implode( '', array_reverse( str_split( substr( $h, 12, 4 ), 2 ) ) ),
		substr( $h, 16, 4 ),
		substr( $h, 20 ),
	) );
}

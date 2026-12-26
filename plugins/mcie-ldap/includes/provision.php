<?php
/**
 * MCIE LDAP – création automatique des comptes sur le serveur LDAP du Synology
 * (Synology LDAP Server / OpenLDAP) au moment de l'inscription sur le site.
 *
 * Le formulaire d'inscription du thème INFRAMCIE (2.23.26 et plus) demande alors un mot de passe
 * et appelle le filtre « mcie_signup_provision » ; le compte est créé tout de suite :
 *   uid=prenom.nom,cn=users,dc=…  (inetOrgPerson + posixAccount + shadowAccount
 *   + sambaSamAccount si le domaine Samba du Synology est trouvé, pour SMB)
 * puis ajouté au groupe principal (users) et aux groupes supplémentaires.
 * Le mot de passe n'est jamais enregistré dans WordPress : seul l'annuaire en garde
 * l'empreinte ({SSHA}, et NT pour Samba).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** La création automatique est-elle prête ? */
function mciel_auto_ready() {
	return mciel_available() && mciel_is_syno() && mciel_opt( 'auto_creer' ) && '' !== mciel_dn( 'admin_dn' ) && '' !== mciel_admin_pass();
}

/* Intégration au thème INFRAMCIE : champ mot de passe et création du compte */
/** Essai gratuit : le compte est toujours créé tout de suite dans l'annuaire (même si la création automatique est désactivée) */
function mciel_essai_ready() {
	return mciel_available() && mciel_is_syno() && '' !== mciel_dn( 'admin_dn' ) && '' !== mciel_admin_pass();
}
function mciel_req_essai() { return ! empty( $_REQUEST['essai'] ); } // phpcs:ignore WordPress.Security.NonceVerification
add_filter( 'mcie_signup_password', function ( $on ) { return $on || mciel_auto_ready() || ( mciel_req_essai() && mciel_essai_ready() ); } );
/* Règles affichées : filtre mcie_signup_password_rules dans includes/policy.php */
add_filter( 'mcie_signup_provision', function ( $res, $f, $pass ) {
	if ( null !== $res ) { return $res; }
	if ( ! mciel_auto_ready() && ! ( ! empty( $f['essai'] ) && mciel_essai_ready() ) ) { return $res; }
	return mciel_provision_signup( $f, $pass );
}, 10, 3 );

function mciel_reserved_uids() {
	return array( 'root', 'admin', 'administrator', 'administrateur', 'guest', 'invite', 'users', 'administrators', 'nobody', 'daemon', 'bin', 'sys', 'www', 'www-data', 'http', 'mail', 'ftp', 'sshd', 'postfix', 'ldap', 'ldapadmin', 'support', 'test', 'system', 'smmsp', 'nas', 'dsm', 'synology' );
}

/** Contrôles du mot de passe ; WP_Error ou true */
function mciel_check_password( $pass, $uid, $f ) {
	return mciel_policy_check( (string) $pass, array( $uid, $f['prenom'] ?? '', $f['nom'] ?? '' ) ); /* politique : includes/policy.php */
}

/** Empreinte {SSHA} (OpenLDAP) */
function mciel_ssha( $pass ) {
	$salt = random_bytes( 8 );
	return '{SSHA}' . base64_encode( sha1( $pass . $salt, true ) . $salt );
}

/** Texte ASCII (gecos) */
function mciel_ascii( $s ) {
	$t = function_exists( 'remove_accents' ) ? remove_accents( (string) $s ) : (string) $s;
	return trim( preg_replace( '/[^\x20-\x7E]/', '', $t ) );
}

function mciel_ldap_err( $conn, $prefix ) {
	$e = $conn ? ldap_error( $conn ) : '';
	error_log( 'MCIE LDAP (création de compte) : ' . $prefix . ' ' . $e ); // phpcs:ignore
	return new WP_Error( 'mciel_ldap', $prefix . ( $e ? ' (' . $e . ')' : '' ) );
}

/** Lecture d'un groupe POSIX par son nom : array( dn, gidNumber, objectClasses ) ou null */
function mciel_group( $conn, $cn ) {
	$sr = @ldap_search( $conn, mciel_dn( 'groups_dn' ), '(&(objectClass=posixGroup)(cn=' . ldap_escape( $cn, '', LDAP_ESCAPE_FILTER ) . '))', array( 'dn', 'gidnumber', 'objectclass' ), 0, 2 ); // phpcs:ignore
	if ( ! $sr ) { return null; }
	$e = ldap_get_entries( $conn, $sr );
	if ( 1 !== (int) $e['count'] ) { return null; }
	$oc = array();
	for ( $i = 0; $i < (int) ( $e[0]['objectclass']['count'] ?? 0 ); $i++ ) { $oc[] = strtolower( $e[0]['objectclass'][ $i ] ); }
	return array( $e[0]['dn'], (int) ( $e[0]['gidnumber'][0] ?? 0 ), $oc );
}

/** Correspondance profil → noms de groupes (réglage « Profils → groupes ») */
function mciel_profile_map() {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) mciel_opt( 'profils_groupes' ) ) as $l ) {
		if ( false === strpos( $l, '|' ) ) { continue; }
		list( $p, $g ) = array_map( 'trim', explode( '|', $l, 2 ) );
		$gs = array_values( array_filter( array_map( 'trim', explode( ',', strtolower( $g ) ) ) ) );
		if ( '' !== $p && $gs ) { $out[ sanitize_key( $p ) ] = $gs; }
	}
	return $out;
}

function mciel_profile_groups( $profil ) {
	$m = mciel_profile_map();
	$p = sanitize_key( (string) $profil );
	if ( isset( $m[ $p ] ) ) { return $m[ $p ]; }
	/* Profils du formulaire (thème 2.30.4) absents d'un ancien réglage : équivalents */
	$alias = array( 'sisr1' => 'sio1', 'slam1' => 'sio1', 'sisr2' => 'sio2', 'slam2' => 'sio2', 'scolarite' => 'personnel' );
	return isset( $alias[ $p ], $m[ $alias[ $p ] ] ) ? $m[ $alias[ $p ] ] : array();
}

function mciel_valid_group_name( $cn ) {
	return (bool) preg_match( '/^[a-z0-9][a-z0-9._-]{1,63}$/', $cn ) && ! in_array( $cn, array( 'administrators', 'admin', 'root', 'wheel', 'sudo', 'http', 'system' ), true );
}

/** gidNumber libre suivant */
function mciel_next_gidnumber( $conn ) {
	$max = (int) mciel_opt( 'gid_min' ) - 1;
	$sr  = @ldap_search( $conn, mciel_base(), '(&(objectClass=posixGroup)(gidNumber=*))', array( 'gidnumber' ) ); // phpcs:ignore
	if ( $sr ) {
		$e = ldap_get_entries( $conn, $sr );
		for ( $i = 0; $i < (int) $e['count']; $i++ ) { $max = max( $max, (int) ( $e[ $i ]['gidnumber'][0] ?? 0 ) ); }
	}
	return $max + 1;
}

/** Crée un groupe POSIX (+ mappage Samba si le domaine existe). array( dn, gid, oc ) ou WP_Error */
function mciel_create_group( $conn, $cn, $desc = '' ) {
	if ( ! mciel_valid_group_name( $cn ) ) { return new WP_Error( 'mciel_grp', 'Nom de groupe invalide ou réservé : ' . $cn ); }
	$gid   = mciel_next_gidnumber( $conn );
	$dn    = 'cn=' . ldap_escape( $cn, '', LDAP_ESCAPE_DN ) . ',' . mciel_dn( 'groups_dn' );
	$entry = array(
		'objectClass' => array( 'top', 'posixGroup' ),
		'cn'          => $cn,
		'gidNumber'   => (string) $gid,
		'description' => '' !== $desc ? $desc : 'Créé automatiquement par ' . wp_parse_url( home_url(), PHP_URL_HOST ),
	);
	$sid = mciel_samba_sid( $conn );
	if ( $sid ) {
		$entry['objectClass'][]  = 'sambaGroupMapping';
		$entry['sambaSID']       = $sid . '-' . ( $gid * 2 + 1001 );
		$entry['sambaGroupType'] = '2';
		$entry['displayName']    = $cn;
	}
	if ( ! @ldap_add( $conn, $dn, $entry ) ) { // phpcs:ignore
		return mciel_ldap_err( $conn, 'Création du groupe ' . $dn . ' refusée :' );
	}
	error_log( 'MCIE LDAP : groupe créé ' . $dn . ' (gidNumber ' . $gid . ')' ); // phpcs:ignore
	do_action( 'mciel_group_created', $cn, $dn );
	return array( $dn, $gid, array_map( 'strtolower', $entry['objectClass'] ) );
}

/** Crée tous les groupes de la table « Profils → groupes » absents de l'annuaire (bouton des réglages) */
function mciel_ensure_profile_groups() {
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( false, array( $conn->get_error_message() ) ); }
	$lines = array();
	$ok    = true;
	$names = array();
	foreach ( mciel_profile_map() as $p => $gs ) { foreach ( $gs as $g ) { $names[ $g ][] = $p; } }
	foreach ( $names as $g => $ps ) {
		if ( mciel_group( $conn, $g ) ) { $lines[] = 'Groupe « ' . $g . ' » : existe déjà (profils : ' . implode( ', ', $ps ) . ').'; continue; }
		$r = mciel_create_group( $conn, $g, 'Inscription – profil ' . implode( ', ', $ps ) );
		if ( is_wp_error( $r ) ) { $ok = false; $lines[] = 'Groupe « ' . $g . ' » : ÉCHEC – ' . $r->get_error_message(); }
		else { $lines[] = 'Groupe « ' . $g . ' » : CRÉÉ (' . $r[0] . ', gidNumber ' . $r[1] . ').'; }
	}
	ldap_unbind( $conn );
	if ( ! $names ) { $lines[] = 'Aucune correspondance profil → groupe n\'est définie.'; }
	return array( $ok, $lines );
}

/** uidNumber libre suivant */
function mciel_next_uidnumber( $conn ) {
	$max = (int) mciel_opt( 'uid_min' ) - 1;
	$sr  = @ldap_search( $conn, mciel_base(), '(&(objectClass=posixAccount)(uidNumber=*))', array( 'uidnumber' ) ); // phpcs:ignore
	if ( $sr ) {
		$e = ldap_get_entries( $conn, $sr );
		for ( $i = 0; $i < (int) $e['count']; $i++ ) { $max = max( $max, (int) ( $e[ $i ]['uidnumber'][0] ?? 0 ) ); }
	}
	return $max + 1;
}

/** SID du domaine Samba du Synology (pour les accès SMB), ou '' */
function mciel_samba_sid( $conn ) {
	if ( ! mciel_opt( 'samba' ) ) { return ''; }
	$sr = @ldap_search( $conn, mciel_base(), '(objectClass=sambaDomain)', array( 'sambasid' ), 0, 1 ); // phpcs:ignore
	if ( ! $sr ) { return ''; }
	$e = ldap_get_entries( $conn, $sr );
	return ! empty( $e['count'] ) ? (string) ( $e[0]['sambasid'][0] ?? '' ) : '';
}

/** Empreinte NT (Samba) */
function mciel_nt_hash( $pass ) {
	if ( ! in_array( 'md4', hash_algos(), true ) ) { return ''; }
	return strtoupper( hash( 'md4', mb_convert_encoding( $pass, 'UTF-16LE', 'UTF-8' ) ) );
}

/** L'identifiant ou l'e-mail existe-t-il déjà dans l'annuaire ? 'uid' | 'mail' | '' */
function mciel_ldap_taken( $conn, $uid, $mail ) {
	$f  = '(|(uid=' . ldap_escape( $uid, '', LDAP_ESCAPE_FILTER ) . ')(cn=' . ldap_escape( $uid, '', LDAP_ESCAPE_FILTER ) . ')' . ( $mail ? '(mail=' . ldap_escape( $mail, '', LDAP_ESCAPE_FILTER ) . ')' : '' ) . ')';
	$sr = @ldap_search( $conn, mciel_base(), $f, array( 'uid', 'mail' ), 0, 5 ); // phpcs:ignore
	if ( ! $sr ) { return ''; }
	$e = ldap_get_entries( $conn, $sr );
	for ( $i = 0; $i < (int) $e['count']; $i++ ) {
		if ( strtolower( (string) ( $e[ $i ]['uid'][0] ?? '' ) ) === $uid ) { return 'uid'; }
	}
	return (int) $e['count'] ? 'mail' : '';
}

/**
 * Crée le compte LDAP (et le compte WordPress relié) à partir d'une demande d'inscription.
 * $f : prenom, nom, email, telephone, login, profil, classe, structure. Retourne array( uid, dn ) ou WP_Error.
 */
function mciel_provision_signup( $f, $pass, $opts = array() ) {
	$GLOBALS['mciel_signup_pass'] = (string) $pass; /* empreinte pour la connexion vers la page de paiement (auth.php) */
	$hashes = isset( $opts['hashes'] ) ? (array) $opts['hashes'] : null; /* confirmation différée : empreintes déjà calculées */
	$link   = isset( $opts['link_user'] ) ? (int) $opts['link_user'] : 0; /* compte WordPress existant à relier */
	$uid  = strtolower( trim( (string) ( $f['login'] ?? '' ) ) );
	$mail = strtolower( trim( (string) ( $f['email'] ?? '' ) ) );
	if ( ! preg_match( '/^[a-z][a-z0-9._-]{2,31}$/', $uid ) || preg_match( '/[._-]$/', $uid ) ) {
		return new WP_Error( 'mciel_uid', empty( $f['login_auto'] ) ? 'Identifiant invalide : 3 à 32 caractères, en minuscules, commençant par une lettre (lettres, chiffres, point, tiret, tiret bas).' : 'Votre prénom et votre nom ne permettent pas de créer un identifiant (prenom.nom) : vérifiez-les ou contactez le support.' );
	}
	if ( empty( $f['login_auto'] ) && in_array( $uid, mciel_reserved_uids(), true ) ) { return new WP_Error( 'mciel_uid', 'Cet identifiant est réservé : choisissez-en un autre.' ); }
	$doms = array_filter( array_map( 'trim', explode( ',', strtolower( (string) mciel_opt( 'domaines_email' ) ) ) ) );
	if ( empty( $opts['admin'] ) && $doms && ! in_array( substr( strrchr( $mail, '@' ), 1 ), $doms, true ) ) { /* création par un administrateur : toutes adresses */
		return new WP_Error( 'mciel_mail', 'L\'inscription automatique est réservée aux adresses ' . implode( ', ', array_map( function ( $d ) { return '@' . $d; }, $doms ) ) . '.' );
	}
	if ( ! $hashes && empty( $opts['no_check'] ) ) {
		$chk = mciel_check_password( (string) $pass, $uid, $f );
		if ( is_wp_error( $chk ) ) { return $chk; }
	}
	$auto  = ! empty( $f['login_auto'] ); /* identifiant généré (prenom.nom) : suffixe 2, 3… s'il est pris */
	$taken_wp = function ( $u ) use ( $link ) { $id = username_exists( $u ); return $id && (int) $id !== $link; };
	if ( ! $auto && $taken_wp( $uid ) ) { return new WP_Error( 'mciel_uid', 'Cet identifiant est déjà utilisé : choisissez-en un autre.' ); }
	$owner = email_exists( $mail );
	if ( $owner && (int) $owner !== $link ) {
		if ( mciel_is_linked( (int) $owner ) ) {
			return new WP_Error( 'mciel_mail', 'Un compte de l\'annuaire existe déjà avec cette adresse e-mail : connectez-vous, ou utilisez « Mot de passe oublié ».' );
		}
		/* Compte local existant (ex. : administrateur) : confirmation par e-mail avant de le relier */
		return mciel_pending_link( $f, (string) $pass, get_user_by( 'id', (int) $owner ) );
	}

	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) {
		error_log( 'MCIE LDAP (création de compte) : ' . $conn->get_error_message() ); // phpcs:ignore
		return new WP_Error( 'mciel_indispo', 'Le serveur de comptes est momentanément indisponible. Réessayez plus tard ou contactez le support.' );
	}
	if ( $auto ) {
		$base = $uid;
		for ( $i = 2; $taken_wp( $uid ) || in_array( $uid, mciel_reserved_uids(), true ) || 'uid' === mciel_ldap_taken( $conn, $uid, '' ); $i++ ) {
			if ( $i > 99 ) { ldap_unbind( $conn ); return new WP_Error( 'mciel_uid', 'Impossible de trouver un identifiant libre : contactez le support.' ); }
			$uid = substr( $base, 0, 30 ) . $i;
		}
	}
	$taken = mciel_ldap_taken( $conn, $uid, $mail );
	if ( 'uid' === $taken ) { ldap_unbind( $conn ); return new WP_Error( 'mciel_uid', 'Cet identifiant est déjà utilisé : choisissez-en un autre.' ); }
	if ( 'mail' === $taken ) { ldap_unbind( $conn ); return new WP_Error( 'mciel_mail', 'Un compte existe déjà avec cette adresse e-mail. Contactez le support.' ); }

	$grp = mciel_group( $conn, (string) mciel_opt( 'groupe_principal' ) );
	if ( ! $grp || ! $grp[1] ) {
		ldap_unbind( $conn );
		error_log( 'MCIE LDAP : groupe principal « ' . mciel_opt( 'groupe_principal' ) . ' » introuvable dans ' . mciel_dn( 'groups_dn' ) ); // phpcs:ignore
		return new WP_Error( 'mciel_cfg', 'La création de compte est mal configurée (groupe principal introuvable). Le support a été prévenu.' );
	}
	$num    = mciel_next_uidnumber( $conn );
	$prenom = trim( (string) $f['prenom'] );
	$nom    = trim( (string) $f['nom'] );
	$full   = trim( $prenom . ' ' . $nom );
	$dn     = 'uid=' . ldap_escape( $uid, '', LDAP_ESCAPE_DN ) . ',' . mciel_dn( 'users_dn' );
	$entry  = array(
		'objectClass'      => array( 'top', 'person', 'organizationalPerson', 'inetOrgPerson', 'posixAccount', 'shadowAccount' ),
		'uid'              => $uid,
		'cn'               => $uid,
		'sn'               => '' !== $nom ? $nom : $uid,
		'givenName'        => '' !== $prenom ? $prenom : $uid,
		'displayName'      => $full,
		'gecos'            => mciel_ascii( $full ),
		'mail'             => $mail,
		'uidNumber'        => (string) $num,
		'gidNumber'        => (string) $grp[1],
		'homeDirectory'    => rtrim( (string) mciel_opt( 'home_base' ), '/' ) . '/' . $uid,
		'loginShell'       => (string) mciel_opt( 'shell' ),
		'userPassword'     => $hashes ? (string) $hashes['ssha'] : mciel_ssha( (string) $pass ),
		'shadowLastChange' => (string) floor( time() / 86400 ),
		'description'      => ! empty( $opts['admin'] ) ? mb_substr( 'Créé par ' . wp_get_current_user()->user_login . ' sur ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ' le ' . wp_date( 'd/m/Y' ), 0, 250 ) : mb_substr( 'Inscription ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ' le ' . wp_date( 'd/m/Y' ) . ( ! empty( $f['profil'] ) ? ' – ' . $f['profil'] : '' ) . ( ! empty( $f['classe'] ) ? ' – ' . $f['classe'] : '' ), 0, 200 ),
	);
	if ( ! empty( $f['telephone'] ) ) { $entry['telephoneNumber'] = (string) $f['telephone']; }
	/* 1.41.0 : o = entreprise, ou = établissement (avant : o = établissement) */
	$mciel_ent = function_exists( 'mciel_entreprise_norm' ) ? mciel_entreprise_norm( $f['entreprise'] ?? '' ) : '';
	if ( '' !== $mciel_ent ) { $entry['o'] = mb_substr( $mciel_ent, 0, 120 ); }
	if ( ! empty( $f['structure'] ) ) { $entry['ou'] = mb_substr( (string) $f['structure'], 0, 120 ); }
	$sid = mciel_samba_sid( $conn );
	$nt  = $sid ? ( $hashes ? (string) ( $hashes['nt'] ?? '' ) : mciel_nt_hash( (string) $pass ) ) : '';
	if ( $sid && $nt ) {
		$entry['objectClass'][]    = 'sambaSamAccount';
		$entry['sambaSID']         = $sid . '-' . ( $num * 2 + 1000 );
		$entry['sambaNTPassword']  = $nt;
		$entry['sambaAcctFlags']   = '[U          ]';
		$entry['sambaPwdLastSet']  = (string) time();
	}
	if ( ! @ldap_add( $conn, $dn, $entry ) ) { // phpcs:ignore
		$err = mciel_ldap_err( $conn, 'Ajout de ' . $dn . ' refusé :' );
		ldap_unbind( $conn );
		return new WP_Error( 'mciel_ldap', 'Le compte n\'a pas pu être créé dans l\'annuaire. Le support a été prévenu.' );
	}
	/* Groupes : principal + supplémentaires */
	$groups = array( $grp );
	foreach ( array_filter( array_map( 'trim', explode( ',', (string) mciel_opt( 'groupes_sup' ) ) ) ) as $g ) {
		$x = mciel_group( $conn, $g );
		if ( $x ) { $groups[] = $x; } else { error_log( 'MCIE LDAP : groupe supplémentaire « ' . $g . ' » introuvable.' ); } // phpcs:ignore
	}
	/* Groupe(s) du profil choisi dans le formulaire ; créés s'ils n'existent pas encore */
	$pgroups = array();
	/* 1.34.2 : filtre « mciel_signup_groups » (thème : droits à vérifier, groupe de promotion Bac+1 à Bac+5) */
	foreach ( array_unique( array_filter( (array) apply_filters( 'mciel_signup_groups', mciel_profile_groups( $f['profil'] ?? '' ), $f ) ) ) as $g ) {
		$x = mciel_group( $conn, $g );
		if ( ! $x && mciel_opt( 'creer_groupes' ) ) {
			$x = mciel_create_group( $conn, $g, 'Inscription – profil ' . sanitize_key( (string) ( $f['profil'] ?? '' ) ) );
			if ( is_wp_error( $x ) ) { $x = null; }
		}
		if ( $x ) { $groups[] = $x; $pgroups[] = $g; } else { error_log( 'MCIE LDAP : groupe du profil « ' . $g . ' » introuvable et non créé.' ); } // phpcs:ignore
	}
	foreach ( $groups as $g ) {
		$mod = array( 'memberUid' => $uid );
		if ( in_array( 'groupofnames', $g[2], true ) ) { $mod['member'] = $dn; }
		if ( in_array( 'groupofuniquenames', $g[2], true ) ) { $mod['uniqueMember'] = $dn; }
		if ( ! @ldap_mod_add( $conn, $g[0], $mod ) && 20 !== ldap_errno( $conn ) ) { // phpcs:ignore -- 20 : déjà membre
			mciel_ldap_err( $conn, 'Ajout de ' . $uid . ' au groupe ' . $g[0] . ' :' );
		}
	}
	/* Identifiant stable pour relier le compte WordPress */
	$guid = 'dn:' . strtolower( $dn );
	$sr   = @ldap_read( $conn, $dn, '(objectClass=*)', array( 'entryuuid' ) ); // phpcs:ignore
	if ( $sr ) { $e = ldap_get_entries( $conn, $sr ); if ( ! empty( $e[0]['entryuuid'][0] ) ) { $guid = strtolower( $e[0]['entryuuid'][0] ); } }
	ldap_unbind( $conn );

	$cns = array();
	foreach ( $groups as $g ) { if ( preg_match( '/^cn=([^,]+),/i', $g[0], $m ) ) { $cns[] = strtolower( $m[1] ); } }
	/* Compte WordPress existant (confirmé par e-mail, ou créé dans l'administration) : relié à l'annuaire */
	if ( $link ) {
		$lu = get_user_by( 'id', $link );
		update_user_meta( $link, 'mciel_guid', $guid );
		update_user_meta( $link, 'mciel_dn', $dn );
		update_user_meta( $link, 'mciel_cree_le', time() );
		if ( $lu && '' === trim( $lu->first_name . $lu->last_name ) ) {
			if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( true ); }
			wp_update_user( array( 'ID' => $link, 'first_name' => $prenom, 'last_name' => $nom, 'display_name' => '' !== $full ? $full : $lu->display_name ) );
			if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( false ); }
		}
		if ( function_exists( 'mciel_apply_group_roles' ) ) { mciel_apply_group_roles( $link, $cns ); }
		do_action( 'mciel_account_created', $uid, $dn, $f );
		return array( 'uid' => $uid, 'dn' => $dn, 'samba' => (bool) ( $sid && $nt ), 'groupes' => $pgroups, 'relie' => $link );
	}
	/* Compte WordPress relié (le mot de passe reste celui de l'annuaire) */
	if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( true ); }
	$wp = wp_insert_user( array(
		'user_login'   => $uid,
		'user_pass'    => wp_generate_password( 32, true, true ),
		'user_email'   => $mail,
		'first_name'   => $prenom,
		'last_name'    => $nom,
		'display_name' => '' !== $full ? $full : $uid,
		'nickname'     => $uid,
		'role'         => (string) mciel_opt( 'role_defaut' ),
	) );
	if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( false ); }
	if ( ! is_wp_error( $wp ) ) {
		update_user_meta( $wp, 'mciel_guid', $guid );
		update_user_meta( $wp, 'mciel_dn', $dn );
		update_user_meta( $wp, 'mciel_cree_le', time() );
		if ( function_exists( 'mciel_apply_group_roles' ) ) { mciel_apply_group_roles( $wp, $cns ); }
	} else {
		error_log( 'MCIE LDAP : compte WordPress non créé pour ' . $uid . ' : ' . $wp->get_error_message() ); // phpcs:ignore
	}
	do_action( 'mciel_account_created', $uid, $dn, $f );
	return array( 'uid' => $uid, 'dn' => $dn, 'samba' => (bool) ( $sid && $nt ), 'groupes' => $pgroups );
}

/** Test d'écriture (réglages) : liaison admin, groupe, prochain uidNumber, domaine Samba — sans rien créer */
function mciel_run_write_test() {
	$lines = array();
	$conn  = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( false, array( $conn->get_error_message() ) ); }
	$lines[] = 'Liaison du compte d\'administration : OK.';
	$ok      = true;
	$sr      = @ldap_read( $conn, mciel_dn( 'users_dn' ), '(objectClass=*)', array( 'dn' ) ); // phpcs:ignore
	$lines[] = 'Conteneur des utilisateurs ' . mciel_dn( 'users_dn' ) . ' : ' . ( $sr ? 'trouvé.' : 'INTROUVABLE.' );
	$ok      = $ok && (bool) $sr;
	$g       = mciel_group( $conn, (string) mciel_opt( 'groupe_principal' ) );
	$lines[] = 'Groupe principal « ' . mciel_opt( 'groupe_principal' ) . ' » : ' . ( $g ? $g[0] . ' (gidNumber ' . $g[1] . ')' : 'INTROUVABLE dans ' . mciel_dn( 'groups_dn' ) );
	$ok      = $ok && (bool) $g;
	foreach ( array_filter( array_map( 'trim', explode( ',', (string) mciel_opt( 'groupes_sup' ) ) ) ) as $x ) {
		$lines[] = 'Groupe supplémentaire « ' . $x . ' » : ' . ( mciel_group( $conn, $x ) ? 'trouvé.' : 'INTROUVABLE.' );
	}
	foreach ( mciel_profile_map() as $p => $gs ) {
		foreach ( $gs as $x ) {
			$lines[] = 'Profil « ' . $p . ' » → groupe « ' . $x . ' » : ' . ( mciel_group( $conn, $x ) ? 'existe.' : ( mciel_opt( 'creer_groupes' ) ? 'absent (sera créé à la première inscription, ou bouton « Créer les groupes manquants »).' : 'ABSENT (création automatique désactivée).' ) );
		}
	}
	$lines[] = 'Prochain uidNumber : ' . mciel_next_uidnumber( $conn ) . ' · prochain gidNumber : ' . mciel_next_gidnumber( $conn );
	$sid     = mciel_samba_sid( $conn );
	$lines[] = $sid ? 'Domaine Samba trouvé (' . $sid . ') : les comptes pourront accéder aux dossiers partagés (SMB)' . ( mciel_nt_hash( 'x' ) ? '.' : ', MAIS l\'algorithme MD4 est absent de PHP : pas d\'empreinte NT.' ) : 'Aucun domaine Samba (ou option désactivée) : accès SMB non préparés.';
	ldap_unbind( $conn );
	return array( $ok, $lines );
}

/* ------------------------------------------------------------------ */
/* Adresse déjà utilisée par un compte local : confirmation par e-mail */
/* ------------------------------------------------------------------ */
/**
 * Le compte n'est créé qu'après un clic sur le lien envoyé à cette adresse : seul son propriétaire
 * peut relier son compte existant (ex. : administrateur) à l'annuaire. Seules les empreintes du mot
 * de passe sont gardées 24 h (jamais le mot de passe en clair).
 */
function mciel_pending_link( $f, $pass, $user ) {
	if ( ! $user ) { return new WP_Error( 'mciel_mail', 'Un compte existe déjà avec cette adresse e-mail. Contactez le support.' ); }
	$chk = mciel_check_password( $pass, (string) $f['login'], $f );
	if ( is_wp_error( $chk ) ) { return $chk; }
	$token = wp_generate_password( 40, false, false );
	$keep  = array_intersect_key( (array) $f, array_flip( array( 'prenom', 'nom', 'email', 'telephone', 'structure', 'entreprise', 'profil', 'classe', 'login', 'login_auto' ) ) );
	set_transient( 'mciel_pend_' . $token, array(
		'f'    => $keep,
		'ssha' => mciel_ssha( $pass ),
		'nt'   => mciel_nt_hash( $pass ),
		'user' => (int) $user->ID,
		'mail' => strtolower( $user->user_email ),
	), DAY_IN_SECONDS );
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$link = add_query_arg( 'mciel_confirmer', $token, home_url( '/' ) );
	wp_mail( $user->user_email, "[$site] Confirmez la création de votre compte",
		"Bonjour " . ( $f['prenom'] ?? '' ) . ",\n\nUne inscription a été faite avec cette adresse e-mail, qui est déjà celle de votre compte « {$user->user_login} » sur $site.\n\n"
		. "Pour créer votre compte d'accès aux applications et le relier à votre compte existant, cliquez sur ce lien (valable 24 h) :\n$link\n\n"
		. "Votre compte existant garde ses droits ; vous pourrez vous connecter avec votre nouvel identifiant et le mot de passe choisi à l'inscription.\n"
		. "Si vous n'êtes pas à l'origine de cette inscription, ignorez ce message : rien ne sera créé.\n\n-- \n$site\n" );
	return array( 'pending' => true, 'uid' => '', 'dn' => '', 'groupes' => array() );
}

/* Clic sur le lien de confirmation */
add_action( 'template_redirect', function () {
	if ( empty( $_GET['mciel_confirmer'] ) ) { return; } // phpcs:ignore
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['mciel_confirmer'] ) ); // phpcs:ignore
	$back  = function_exists( 'mcie_signup_link' ) ? mcie_signup_link() : home_url( '/' );
	$data  = $token ? get_transient( 'mciel_pend_' . $token ) : false;
	nocache_headers();
	if ( ! is_array( $data ) ) { wp_safe_redirect( add_query_arg( 'erreur', 'confirmation', $back ) ); exit; }
	$u = get_user_by( 'id', (int) $data['user'] );
	if ( ! $u || strtolower( $u->user_email ) !== $data['mail'] || mciel_is_linked( $u->ID ) ) {
		delete_transient( 'mciel_pend_' . $token );
		wp_safe_redirect( add_query_arg( 'erreur', 'confirmation', $back ) ); exit;
	}
	$res = mciel_provision_signup( $data['f'], '', array( 'hashes' => array( 'ssha' => $data['ssha'], 'nt' => $data['nt'] ), 'link_user' => (int) $u->ID ) );
	if ( is_wp_error( $res ) ) {
		$ip = function_exists( 'mcie_client_ip' ) ? mcie_client_ip() : '';
		set_transient( 'mcie_signup_errmsg_' . md5( $ip ), $res->get_error_message(), 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'erreur', 'compte', $back ) ); exit;
	}
	delete_transient( 'mciel_pend_' . $token );
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	wp_mail( $u->user_email, "[$site] Votre compte est créé",
		"Bonjour,\n\nVotre compte d'accès aux applications est créé et relié à votre compte « {$u->user_login} ».\n\nIdentifiant : {$res['uid']}\nMot de passe : celui choisi à l'inscription.\n\nSe connecter : " . wp_login_url( home_url( '/' ) ) . "\n\n-- \n$site\n" );
	wp_safe_redirect( add_query_arg( array( 'envoye' => '1', 'compte' => rawurlencode( $res['uid'] ) ), $back ) ); exit;
} );

<?php
/**
 * (MCIE LDAP 1.37.0, nom propre depuis 1.38.2) — Connexion au site avec l'identifiant, l'adresse d'inscription (attribut LDAP « mail ») ou l'adresse de la
 * boîte (attribut LDAP « mail2 »).
 *
 * Avant toute vérification du mot de passe (action « wp_authenticate » de wp_signon, paramètres par référence),
 * une adresse e-mail saisie est remplacée par l'identifiant du compte :
 *   1) entrée de l'annuaire LDAP (NAS Synology) dont « mail » ou « mail2 » vaut cette adresse ;
 *   2) compte WordPress dont l'adresse est celle-ci ;
 *   3) boîte du serveur de messagerie (base MCIE Webmail) liée à un compte.
 * La suite de la connexion est donc exactement celle d'une connexion par identifiant (vérification sur le NAS).
 * MCIE Webmail et le thème peuvent contenir le même code sous le nom mcie_connexion_resoudre : un seul des deux agit.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
/* 1.38.2 : MCIE LDAP ne déclare plus « mcie_connexion_resoudre » (nom partagé avec MCIE Webmail et l'ancien thème).
   Une ancienne version de MCIE Webmail (1.4.6 et avant) déclarait cette fonction sans condition : si MCIE LDAP l'avait
   déjà déclarée, PHP s'arrêtait (« Cannot redeclare ») et tout le site affichait « Il y a eu une erreur critique ».
   La fonction de MCIE LDAP porte maintenant un nom à elle : aucun conflit possible, quelle que soit la version installée. */
if ( ! function_exists( 'mciel_connexion_resoudre' ) ) {
function mciel_connexion_resoudre( $saisie ) {
	$s = trim( (string) $saisie );
	if ( '' === $s || ! is_email( $s ) ) { return $saisie; }
	$e = strtolower( $s );

	/* 1.4.2 : l'annuaire passe en premier — un ancien compte local du site (doublon fusionné, ex. « ancien-compte ») qui porte
	   encore la même adresse ne doit pas être choisi à la place du compte du NAS */
	$u = get_user_by( 'email', $e );

	/* 1. Annuaire LDAP : mail (adresse d'inscription) ou mail2 (boîte) */
	if ( function_exists( 'mciel_connect' ) && function_exists( 'mciel_dn' ) && function_exists( 'ldap_search' ) ) {
		$c = mciel_connect( false ); /* compte de lecture ; à défaut, compte d'administration */
		if ( is_wp_error( $c ) || ! $c ) { $c = mciel_connect( true ); }
		if ( ! is_wp_error( $c ) && $c ) {
			$attrs = array( 'mail', 'mail2' );
			if ( function_exists( 'mwm_opt' ) ) { $a = strtolower( trim( (string) mwm_opt( 'ldap_mail_attr' ) ) ); if ( $a && ! in_array( $a, $attrs, true ) && preg_match( '/^[a-z][a-z0-9-]*$/', $a ) ) { $attrs[] = $a; } }
			$q = ldap_escape( $e, '', LDAP_ESCAPE_FILTER );
			$f = '(&(objectClass=posixAccount)(|' . implode( '', array_map( function ( $x ) use ( $q ) { return '(' . $x . '=' . $q . ')'; }, $attrs ) ) . '))';
			$sr = @ldap_search( $c, (string) mciel_dn( 'users_dn' ), $f, array( 'uid', 'uidnumber' ), 0, 20 ); // phpcs:ignore
			$en = $sr ? ldap_get_entries( $c, $sr ) : array();
			@ldap_unbind( $c ); // phpcs:ignore
			/* 1.4.3 : plusieurs entrées portent la même adresse (ex. le compte « admin » du NAS) : on écarte les comptes
			   réservés et le compte d'administration, puis on garde celui qui a un compte relié sur le site */
			$admin = function_exists( 'mciel_dn' ) ? strtolower( (string) mciel_dn( 'admin_dn' ) ) : '';
			$res   = function_exists( 'mciel_reserved_uids' ) ? array_map( 'strtolower', (array) mciel_reserved_uids() ) : array();
			$res   = array_merge( $res, array( 'admin', 'root', 'guest' ) );
			$min   = function_exists( 'mciel_opt' ) ? (int) mciel_opt( 'uid_min' ) : 0;
			$cands = array();
			for ( $i = 0; $i < (int) ( $en['count'] ?? 0 ); $i++ ) {
				$uid = strtolower( (string) ( $en[ $i ]['uid'][0] ?? '' ) );
				if ( '' === $uid || in_array( $uid, $res, true ) || strtolower( (string) $en[ $i ]['dn'] ) === $admin ) { continue; }
				if ( $min && isset( $en[ $i ]['uidnumber'][0] ) && (int) $en[ $i ]['uidnumber'][0] < $min ) { continue; }
				$cands[] = $uid;
			}
			$relies = array_values( array_filter( $cands, function ( $x ) { $w = get_user_by( 'login', $x ); return $w && ( ! function_exists( 'mciel_is_linked' ) || mciel_is_linked( $w->ID ) ); } ) );
			if ( 1 === count( $relies ) ) { return $relies[0]; }
			if ( 1 === count( $cands ) ) { return $cands[0]; }
			if ( count( $cands ) > 1 ) { error_log( 'Connexion par adresse : ' . $e . ' est portée par plusieurs comptes de l\'annuaire (' . implode( ', ', $cands ) . ').' ); } // phpcs:ignore
		}
	}

	/* 2. Compte du site qui porte cette adresse — un compte local non relié à l'annuaire n'est retenu que s'il est seul
	   (ancien doublon fusionné : on préfère un compte relié dont l'identifiant correspond à l'adresse) */
	if ( $u ) {
		$lie = ! function_exists( 'mciel_is_linked' ) || mciel_is_linked( $u->ID );
		if ( ! $lie ) {
			$base = sanitize_user( strtok( $e, '@' ), true );
			$alt  = $base ? get_user_by( 'login', $base ) : null;
			if ( $alt && $alt->ID !== $u->ID && function_exists( 'mciel_is_linked' ) && mciel_is_linked( $alt->ID ) ) { return $alt->user_login; }
		}
		return $u->user_login;
	}

	/* 3. Boîte de messagerie liée à un compte */
	if ( function_exists( 'mwm_user_by_email' ) && function_exists( 'mwm_db' ) && ! is_wp_error( mwm_db() ) ) {
		$b = mwm_user_by_email( $e );
		if ( $b && ! empty( $b['wp_user_id'] ) ) { $w = get_userdata( (int) $b['wp_user_id'] ); if ( $w ) { return $w->user_login; } }
	}
	return $saisie;
}
}

/* wp_signon : do_action_ref_array( 'wp_authenticate', array( &$login, &$password ) ) */
add_action( 'wp_authenticate', function ( &$login, &$password ) {
	if ( is_string( $login ) && false !== strpos( $login, '@' ) ) {
		/* Si MCIE Webmail (ou le thème) fournit déjà cette résolution, c'est elle qui s'en charge : pas de double travail */
		if ( function_exists( 'mcie_connexion_resoudre' ) ) { return; }
		try { $login = mciel_connexion_resoudre( $login ); } catch ( Throwable $t ) { error_log( 'Connexion par adresse : ' . $t->getMessage() ); } // phpcs:ignore
	}
}, 1, 2 );

/* Libellé du champ de connexion (écran wp-login.php uniquement) */
add_action( 'login_init', function () { add_filter( 'gettext', function ( $t, $txt, $dom ) {
	if ( 'default' === $dom && 'Username or Email Address' === $txt ) { return 'Identifiant ou adresse e-mail (inscription ou messagerie)'; }
	return $t;
}, 10, 3 ); } );

<?php
/**
 * Administration des comptes et des droits sur les applications Synology (page /comptes/ du site).
 *
 * Principe : un groupe de l'annuaire par application (app-drive, app-calendar, app-chat…).
 * Dans DSM, chaque application n'est autorisée qu'à son groupe (Panneau de configuration >
 * Privilèges des applications). Le site gère ensuite l'accès de chaque utilisateur
 * en l'ajoutant ou en le retirant du groupe de l'application.
 *
 * Aussi : codes promo de l'inscription, demandes d'applications en attente, activation /
 * désactivation des comptes, lien de réinitialisation du mot de passe.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Droits, adresse, réglages                                           */
/* ------------------------------------------------------------------ */
function mciel_comptes_can() {
	return is_user_logged_in() && (bool) apply_filters( 'mciel_comptes_can', current_user_can( 'promote_users' ) || current_user_can( 'manage_options' ) );
}

/** Newsletter : état d'une adresse (actif, attente, non) ou null si aucune extension newsletter n'est active */
function mciel_nl_statut( $email ) {
	global $wpdb;
	$email = strtolower( trim( (string) $email ) );
	if ( function_exists( 'mcienl_table' ) ) { $t = mcienl_table(); }
	elseif ( function_exists( 'mcie_nl_table' ) ) { $t = mcie_nl_table(); }
	else { return null; }
	if ( '' === $email ) { return 'non'; }
	$s = $wpdb->get_var( $wpdb->prepare( "SELECT statut FROM $t WHERE email = %s", $email ) ); // phpcs:ignore
	return $s ?: 'non';
}
/** Abonne (true) ou désabonne (false) une adresse. Retourne false si impossible. */
function mciel_nl_definir( $email, $on ) {
	global $wpdb;
	$email = strtolower( sanitize_email( $email ) );
	if ( ! is_email( $email ) ) { return false; }
	if ( function_exists( 'mcienl_ajouter' ) ) { $ajout = 'mcienl_ajouter'; $ret = 'mcienl_refus_retirer'; $add = 'mcienl_refus_ajouter'; $t = mcienl_table(); }
	elseif ( function_exists( 'mcie_nl_ajouter_compte' ) ) { $ajout = 'mcie_nl_ajouter_compte'; $ret = 'mcie_nl_refus_retirer'; $add = 'mcie_nl_refus_ajouter'; $t = mcie_nl_table(); }
	else { return false; }
	if ( $on ) { $ret( $email ); $ajout( $email, 'ldap' ); }
	else { $wpdb->delete( $t, array( 'email' => $email ) ); $add( $email ); } // phpcs:ignore
	return true;
}

function mciel_comptes_url( $args = array() ) {
	$url = get_option( 'permalink_structure' ) ? home_url( '/comptes/' ) : add_query_arg( 'mciel_comptes', 1, home_url( '/' ) );
	return $args ? add_query_arg( $args, $url ) : $url;
}

function mciel_cset( $key = null ) {
	$o = wp_parse_args( (array) get_option( 'mciel_comptes', array() ), array(
		'apps_auto'   => 1,   /* accorder sans validation les applications demandées à l'inscription */
		'apps_tous'   => 1,   /* toutes les applications pour tous les comptes (annuaire + site) */
		'groupes_tout' => 'etudiants-slam', /* groupes LDAP dont les membres reçoivent toutes les applications (SIO SLAM 1 et 2), même si « apps_tous » est décoché */
		'masquer'     => 1,   /* masquer sur le site les applications non autorisées */
		'creer'       => 1,   /* créer le groupe d'une application s'il manque */
		'groupes'     => array(), /* nom d'application => groupe */
		'promos'      => "SIO2026 | * | | 2027-06-30 | 60\n", /* ancienne liste (reprise une fois dans les nouveaux codes) */
		'exp_rappel'  => 7,   /* rappel par e-mail N jours avant l'expiration d'un compte */
		'exp_mail'    => 1,
	) );
	return null === $key ? $o : ( $o[ $key ] ?? null );
}

/* ------------------------------------------------------------------ */
/* Applications ↔ groupes                                              */
/* ------------------------------------------------------------------ */
function mciel_app_default_group( $name ) {
	$n = strtolower( remove_accents( (string) $name ) );
	$n = preg_replace( '/^synology\s+/', '', $n );
	$n = preg_replace( '/[^a-z0-9]/', '', $n );
	return 'app-' . substr( '' !== $n ? $n : 'appli', 0, 40 );
}

/** Groupes LDAP dont les membres reçoivent toutes les applications */
function mciel_groupes_tout() {
	return array_values( array_filter( array_map( 'trim', preg_split( '/[,\s;]+/', strtolower( (string) mciel_cset( 'groupes_tout' ) ) ) ) ) );
}
/** Le compte appartient-il à l'un de ces groupes ? $mine = noms des groupes du compte */
function mciel_dans_groupes_tout( $mine ) {
	return (bool) array_intersect( mciel_groupes_tout(), array_map( 'strtolower', (array) $mine ) );
}

/** Applications Synology du site : array( name, cn, icon, url ) */
function mciel_apps() {
	if ( ! function_exists( 'mcie_apps_list' ) ) { return array(); }
	$GLOBALS['mciel_no_app_filter'] = true;
	$list = mcie_apps_list();
	unset( $GLOBALS['mciel_no_app_filter'] );
	$map = (array) mciel_cset( 'groupes' );
	$out = array();
	foreach ( $list as $a ) {
		if ( empty( $a['external'] ) ) { continue; } /* applications internes du site (Assistance, Kanban) : gérées par leurs rôles */
		$cn    = isset( $map[ $a['name'] ] ) && '' !== $map[ $a['name'] ] ? $map[ $a['name'] ] : mciel_app_default_group( $a['name'] );
		$out[] = array( 'name' => $a['name'], 'cn' => strtolower( $cn ), 'icon' => $a['icon'], 'url' => $a['url'] );
	}
	return $out;
}

function mciel_app_by_name( $name ) {
	foreach ( mciel_apps() as $a ) { if ( 0 === strcasecmp( $a['name'], (string) $name ) ) { return $a; } }
	return null;
}

/* Codes promo : includes/promos.php */

/* ------------------------------------------------------------------ */
/* Lecture de l'annuaire                                               */
/* ------------------------------------------------------------------ */
function mciel_entry_disabled( $e ) {
	$exp   = isset( $e['shadowexpire'][0] ) ? (int) $e['shadowexpire'][0] : -1;
	$flags = (string) ( $e['sambaacctflags'][0] ?? '' );
	return ( $exp >= 0 && $exp <= floor( time() / 86400 ) ) || false !== strpos( $flags, 'D' );
}

/** Comptes de l'annuaire (300 au plus) : uid => array( uid, nom, mail, dn, off, desc ) */
function mciel_comptes_list( $conn, $q = '' ) {
	$f = '(objectClass=posixAccount)';
	if ( '' !== $q ) {
		$x = ldap_escape( $q, '', LDAP_ESCAPE_FILTER );
		$f = '(&' . $f . '(|(uid=*' . $x . '*)(cn=*' . $x . '*)(displayName=*' . $x . '*)(mail=*' . $x . '*)(sn=*' . $x . '*)))';
	}
	$sr  = @ldap_search( $conn, mciel_dn( 'users_dn' ), $f, array( 'uid', 'displayname', 'cn', 'mail', 'shadowexpire', 'sambaacctflags', 'description' ), 0, 300 ); // phpcs:ignore
	$out = array();
	if ( ! $sr ) { return $out; }
	$e = ldap_get_entries( $conn, $sr );
	for ( $i = 0; $i < (int) $e['count']; $i++ ) {
		$uid = strtolower( (string) ( $e[ $i ]['uid'][0] ?? '' ) );
		if ( '' === $uid ) { continue; }
		$out[ $uid ] = array(
			'uid'  => $uid,
			'nom'  => (string) ( $e[ $i ]['displayname'][0] ?? ( $e[ $i ]['cn'][0] ?? $uid ) ),
			'mail' => (string) ( $e[ $i ]['mail'][0] ?? '' ),
			'dn'   => (string) $e[ $i ]['dn'],
			'off'  => mciel_entry_disabled( $e[ $i ] ),
			'expire' => isset( $e[ $i ]['shadowexpire'][0] ) && (int) $e[ $i ]['shadowexpire'][0] > floor( time() / 86400 ) ? (int) $e[ $i ]['shadowexpire'][0] * 86400 : 0,
			'desc' => (string) ( $e[ $i ]['description'][0] ?? '' ),
			'samba'=> isset( $e[ $i ]['sambaacctflags'][0] ) ? (string) $e[ $i ]['sambaacctflags'][0] : null,
		);
	}
	uasort( $out, function ( $a, $b ) { return strcasecmp( $a['nom'], $b['nom'] ); } );
	return $out;
}

/** Compte intouchable depuis le site : compte d'administration LDAP, membre d'un groupe protégé, ou soi-même */
function mciel_compte_protege( $uid, $dn, $groups ) {
	if ( function_exists( 'mciel_uid_compte_nas' ) && mciel_uid_compte_nas( $uid ) ) { return 'compte géré uniquement depuis le NAS Synology (DSM)'; }
	if ( strtolower( $dn ) === strtolower( mciel_dn( 'admin_dn' ) ) ) { return 'compte d\'administration de l\'annuaire'; }
	foreach ( mciel_user_groups( $groups, $uid, $dn ) as $cn ) { if ( mciel_group_protected( $cn ) ) { return 'membre du groupe protégé « ' . $cn . ' »'; } }
	if ( strtolower( wp_get_current_user()->user_login ) === strtolower( $uid ) ) { return 'votre propre compte'; }
	return '';
}

function mciel_wp_user_for( $uid ) {
	$u = get_user_by( 'login', $uid );
	return ( $u && '' !== (string) get_user_meta( $u->ID, 'mciel_dn', true ) ) ? $u : null;
}

/** Après un changement de groupes : rôles WordPress et cache des groupes du compte */
function mciel_refresh_user( $conn, $uid, $dn ) {
	$wp = mciel_wp_user_for( $uid );
	if ( ! $wp ) { return; }
	mciel_apply_group_roles( $wp->ID, mciel_user_groups( mciel_ldap_groups( $conn ), $uid, $dn ) );
}

/** Ajoute un compte au groupe d'une application (créé au besoin) */
function mciel_grant_app( $conn, &$groups, $app, $uid, $dn, $on = true ) {
	$cn = $app['cn'];
	if ( mciel_group_protected( $cn ) ) { return new WP_Error( 'mciel_prot', 'Groupe protégé : ' . $cn ); }
	if ( ! isset( $groups[ $cn ] ) ) {
		if ( ! $on ) { return true; }
		if ( ! mciel_cset( 'creer' ) ) { return new WP_Error( 'mciel_grp', 'Le groupe « ' . $cn . ' » n\'existe pas.' ); }
		$r = mciel_create_group( $conn, $cn, 'Accès à l\'application ' . $app['name'] . ' (géré par ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ')' );
		if ( is_wp_error( $r ) ) { return $r; }
		$groups[ $cn ] = array( $r[0], $r[1], $r[2], array(), array() );
	}
	$r = mciel_set_membership( $conn, $groups[ $cn ], $uid, $dn, $on );
	if ( true === $r ) {
		if ( $on ) { $groups[ $cn ][3][] = $uid; } else { $groups[ $cn ][3] = array_diff( $groups[ $cn ][3], array( $uid ) ); $groups[ $cn ][4] = array_diff( $groups[ $cn ][4], array( strtolower( $dn ) ) ); }
	}
	return $r;
}

/* ------------------------------------------------------------------ */
/* Inscription : applications demandées, code promo                     */
/* ------------------------------------------------------------------ */
add_action( 'mciel_account_created', function ( $uid, $dn, $f ) {
	$asked = array_values( array_filter( (array) ( $f['apps'] ?? array() ) ) );
	$promo = ! empty( $f['code_promo'] ) ? mciel_promo_get( $f['code_promo'], 'inscription', (string) ( $f['email'] ?? '' ) ) : null;
	$perm  = $promo && $promo['permanent']; /* code « accès permanent » : ni essai, ni abonnement */
	$apps  = mciel_apps();
	$give  = array();
	$essai = ! empty( $f['essai'] );
	if ( mciel_cset( 'apps_auto' ) || $essai ) { $give = $asked; } /* essai gratuit : applications choisies ouvertes tout de suite */
	if ( mciel_cset( 'apps_tous' ) || mciel_dans_groupes_tout( mciel_profile_groups( $f['profil'] ?? '' ) ) ) { $give = wp_list_pluck( $apps, 'name' ); } /* toutes les applications pour tous, ou pour les groupes SLAM */
	if ( $promo ) {
		$give = in_array( '*', $promo['apps'], true ) ? array_merge( $give, wp_list_pluck( $apps, 'name' ) ) : array_merge( $give, $promo['apps'] );
	}
	$give = array_values( array_unique( array_filter( $give, 'mciel_app_by_name' ) ) );
	$wait = array_values( array_diff( array_filter( $asked, 'mciel_app_by_name' ), $give ) );
	$conn = ( $give || $essai || ( $promo && $promo['groupes'] ) ) ? mciel_connect( true ) : null;
	$jours = mciel_essai_jours() + ( $promo ? (int) $promo['essai_plus'] : 0 ); /* jours d'essai offerts par le code */
	if ( $conn && ! is_wp_error( $conn ) && $essai && ! $perm ) {
		/* Fin de l'essai inscrite dans l'annuaire (expiration du compte : NAS et applications) */
		@ldap_mod_replace( $conn, $dn, array( 'shadowExpire' => (string) ( floor( time() / 86400 ) + $jours ) ) ); // phpcs:ignore
	}
	if ( $conn && ! is_wp_error( $conn ) ) {
		$groups = mciel_ldap_groups( $conn );
		foreach ( $give as $n ) {
			$r = mciel_grant_app( $conn, $groups, mciel_app_by_name( $n ), $uid, $dn, true );
			if ( is_wp_error( $r ) ) { $wait[] = $n; error_log( 'MCIE LDAP (applications) : ' . $r->get_error_message() ); } // phpcs:ignore
		}
		if ( $promo ) {
			foreach ( $promo['groupes'] as $cn ) {
				if ( isset( $groups[ $cn ] ) && ! mciel_group_protected( $cn ) && mciel_valid_group_name( $cn ) ) { mciel_set_membership( $conn, $groups[ $cn ], $uid, $dn, true ); }
			}
		}
		mciel_refresh_user( $conn, $uid, $dn );
		ldap_unbind( $conn );
	} elseif ( $give ) {
		$wait = array_values( array_unique( array_merge( $wait, $give ) ) );
	}
	if ( $promo ) { mciel_promo_compter( $promo['code'] ); }
	$wp = get_user_by( 'login', $uid );
	if ( $wp ) {
		if ( $wait ) { update_user_meta( $wp->ID, 'mciel_apps_attente', array_values( array_unique( $wait ) ) ); }
		if ( $essai && ! $perm ) { update_user_meta( $wp->ID, 'mciel_essai_fin', time() + $jours * DAY_IN_SECONDS ); } /* un code « accès permanent » donne un compte permanent */
		if ( $promo ) {
			$p2               = $promo;
			$p2['essai_plus'] = 0; /* déjà compté ci-dessus */
			$p2['apps']       = array(); $p2['groupes'] = array(); /* déjà donnés ci-dessus */
			mciel_promo_attribuer( $wp->ID, $p2, false ); /* réduction, accès permanent, expiration du compte */
		}
	}
}, 10, 3 );

/**
 * Accorde à chaque compte les applications qu'il a demandées et qui attendent une validation.
 * Retourne array( comptes traités, applications ouvertes, erreurs[] ).
 */
function mciel_accorder_toutes_demandes() {
	$users = get_users( array( 'meta_key' => 'mciel_apps_attente', 'meta_compare' => 'EXISTS', 'number' => -1 ) ); // phpcs:ignore
	if ( ! $users ) { return array( 0, 0, array() ); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( 0, 0, array( $conn->get_error_message() ) ); }
	$groups = mciel_ldap_groups( $conn );
	$n = 0; $na = 0; $errs = array();
	foreach ( $users as $wu ) {
		$uid  = strtolower( $wu->user_login );
		$dn   = (string) get_user_meta( $wu->ID, 'mciel_dn', true );
		if ( '' === $dn ) { $l = mciel_comptes_list( $conn, $uid ); $dn = $l[ $uid ]['dn'] ?? ''; }
		if ( '' === $dn ) { $errs[] = $uid . ' : compte absent de l\'annuaire'; continue; }
		$reste = array();
		foreach ( array_filter( (array) get_user_meta( $wu->ID, 'mciel_apps_attente', true ) ) as $name ) {
			$a = mciel_app_by_name( $name );
			if ( ! $a ) { continue; }
			$r = mciel_grant_app( $conn, $groups, $a, $uid, $dn, true );
			if ( is_wp_error( $r ) ) { $reste[] = $name; $errs[] = $uid . ' / ' . $name . ' : ' . $r->get_error_message(); } else { $na++; }
		}
		if ( $reste ) { update_user_meta( $wu->ID, 'mciel_apps_attente', $reste ); } else { delete_user_meta( $wu->ID, 'mciel_apps_attente' ); }
		mciel_refresh_user( $conn, $uid, $dn );
		$n++;
	}
	ldap_unbind( $conn );
	return array( $n, $na, $errs );
}

/**
 * Applications retirées volontairement à un compte (après un ticket) : l'accord automatique
 * (création, connexion, nuit) ne les redonne pas. Option : identifiant => noms d'applications.
 */
function mciel_apps_exclues( $uid ) {
	$o = (array) get_option( 'mciel_apps_exclues', array() );
	return array_values( (array) ( $o[ strtolower( (string) $uid ) ] ?? array() ) );
}
function mciel_apps_exclues_maj( $uid, $ajouter = array(), $retirer = array() ) {
	$o   = (array) get_option( 'mciel_apps_exclues', array() );
	$uid = strtolower( (string) $uid );
	$cur = array_values( array_diff( array_unique( array_merge( (array) ( $o[ $uid ] ?? array() ), (array) $ajouter ) ), (array) $retirer ) );
	if ( $cur ) { $o[ $uid ] = $cur; } else { unset( $o[ $uid ] ); }
	update_option( 'mciel_apps_exclues', $o, false );
}

/** Toutes les applications pour un seul compte (à sa connexion), sauf celles retirées volontairement. Retourne le nombre d'accès ajoutés. */
function mciel_accorder_tout_a_compte( $uid, $dn ) {
	$uid = strtolower( (string) $uid );
	if ( '' === $uid || '' === (string) $dn || strtolower( (string) $dn ) === strtolower( (string) mciel_dn( 'admin_dn' ) ) ) { return 0; }
	$apps = mciel_apps();
	if ( ! $apps ) { return 0; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return 0; }
	$groups = mciel_ldap_groups( $conn );
	$mine   = mciel_user_groups( $groups, $uid, $dn );
	if ( ! mciel_cset( 'apps_tous' ) && ! mciel_dans_groupes_tout( $mine ) ) { ldap_unbind( $conn ); return 0; }
	$ex     = mciel_apps_exclues( $uid );
	$n      = 0;
	foreach ( $apps as $a ) {
		if ( in_array( $a['cn'], $mine, true ) || in_array( $a['name'], $ex, true ) ) { continue; }
		$r = mciel_grant_app( $conn, $groups, $a, $uid, $dn, true );
		if ( ! is_wp_error( $r ) ) { $n++; }
	}
	if ( $n ) { mciel_refresh_user( $conn, $uid, $dn ); }
	ldap_unbind( $conn );
	return $n;
}
/* À chaque connexion : le compte reçoit toutes les applications (une vérification au plus toutes les 10 minutes) */
add_action( 'wp_login', function ( $login, $user ) {
	if ( ! $user instanceof WP_User || ( ! mciel_cset( 'apps_tous' ) && ! mciel_groupes_tout() ) ) { return; }
	$dn = (string) get_user_meta( $user->ID, 'mciel_dn', true );
	if ( '' === $dn || get_transient( 'mciel_apps_login_' . $user->ID ) ) { return; }
	set_transient( 'mciel_apps_login_' . $user->ID, 1, 10 * MINUTE_IN_SECONDS );
	mciel_accorder_tout_a_compte( $user->user_login, $dn );
}, 30, 2 );

/**
 * Toutes les applications pour tous les comptes de l'annuaire (et donc du site).
 * Retourne array( comptes, ajouts, erreurs[] ).
 */
function mciel_accorder_tout_a_tous() {
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( 0, 0, array( $conn->get_error_message() ) ); }
	$groups = mciel_ldap_groups( $conn );
	$sr     = @ldap_search( $conn, mciel_dn( 'users_dn' ), '(objectClass=posixAccount)', array( 'uid' ) ); // phpcs:ignore
	if ( ! $sr ) { $e = ldap_error( $conn ); ldap_unbind( $conn ); return array( 0, 0, array( 'lecture de l\'annuaire : ' . $e ) ); }
	$ent  = ldap_get_entries( $conn, $sr );
	$adm  = strtolower( (string) mciel_dn( 'admin_dn' ) );
	$apps = mciel_apps();
	$nc = 0; $na = 0; $errs = array();
	for ( $i = 0; $i < (int) $ent['count']; $i++ ) {
		$uid = strtolower( (string) ( $ent[ $i ]['uid'][0] ?? '' ) );
		$dn  = (string) $ent[ $i ]['dn'];
		if ( '' === $uid || strtolower( $dn ) === $adm ) { continue; }
		$mine = mciel_user_groups( $groups, $uid, $dn );
		if ( ! mciel_cset( 'apps_tous' ) && ! mciel_dans_groupes_tout( $mine ) ) { continue; }
		$ex = mciel_apps_exclues( $uid );
		foreach ( $apps as $a ) {
			if ( in_array( $a['cn'], $mine, true ) || in_array( $a['name'], $ex, true ) ) { continue; }
			$r = mciel_grant_app( $conn, $groups, $a, $uid, $dn, true );
			if ( is_wp_error( $r ) ) { $errs[ $a['name'] ] = $a['name'] . ' : ' . $r->get_error_message(); } else { $na++; }
		}
		$wp = get_user_by( 'login', $uid );
		if ( $wp ) {
			delete_user_meta( $wp->ID, 'mciel_apps_attente' );
			if ( '' === (string) get_user_meta( $wp->ID, 'mciel_dn', true ) ) { update_user_meta( $wp->ID, 'mciel_dn', $dn ); }
			mciel_apply_group_roles( $wp->ID, mciel_user_groups( $groups, $uid, $dn ) );
		}
		$nc++;
	}
	ldap_unbind( $conn );
	$bilan = array( 'date' => time(), 'comptes' => $nc, 'apps' => $na, 'erreurs' => array_values( $errs ) );
	update_option( 'mciel_tout_a_tous_bilan', $bilan, false );
	return array( $nc, $na, array_values( $errs ) );
}
add_action( 'mciel_tout_a_tous', function () { if ( mciel_cset( 'apps_tous' ) || mciel_groupes_tout() ) { mciel_accorder_tout_a_tous(); } } );
add_action( 'init', function () {
	/* Première fois : tout le monde reçoit tout ; ensuite chaque nuit (comptes créés directement dans DSM) */
	if ( ! get_option( 'mciel_tout_a_tous_v' ) ) {
		update_option( 'mciel_tout_a_tous_v', MCIEL_VERSION, false );
		$o = (array) get_option( 'mciel_comptes', array() );
		$o['apps_tous'] = 1;
		update_option( 'mciel_comptes', $o, false );
		wp_schedule_single_event( time() + 15, 'mciel_tout_a_tous' );
	}
	if ( ! wp_next_scheduled( 'mciel_tout_a_tous' ) ) { wp_schedule_event( strtotime( 'tomorrow 02:41' ) ?: time() + DAY_IN_SECONDS, 'daily', 'mciel_tout_a_tous' ); }
}, 31 );

/* Mise à jour 1.21 : accord automatique activé et demandes en attente accordées une fois */
add_action( 'mciel_accorder_demandes', function () {
	$r = mciel_accorder_toutes_demandes();
	update_option( 'mciel_accord_auto_bilan', array( 'date' => time(), 'comptes' => $r[0], 'apps' => $r[1], 'erreurs' => array_slice( $r[2], 0, 20 ) ), false );
} );
add_action( 'init', function () {
	if ( get_option( 'mciel_apps_auto_v' ) ) { return; }
	update_option( 'mciel_apps_auto_v', MCIEL_VERSION, false );
	$o = (array) get_option( 'mciel_comptes', array() );
	$o['apps_auto'] = 1;
	update_option( 'mciel_comptes', $o, false );
	wp_schedule_single_event( time() + 20, 'mciel_accorder_demandes' );
}, 30 );

/* ------------------------------------------------------------------ */
/* Site : applications visibles selon les droits                       */
/* ------------------------------------------------------------------ */
add_filter( 'mcie_apps_list', function ( $list ) {
	if ( ! empty( $GLOBALS['mciel_no_app_filter'] ) || ! is_user_logged_in() || ! mciel_cset( 'masquer' ) || mciel_comptes_can() ) { return $list; }
	$cns = get_user_meta( get_current_user_id(), 'mciel_cns', true );
	if ( ! is_array( $cns ) ) { return $list; } /* groupes inconnus (compte local, jamais synchronisé) : rien n'est masqué */
	$exist = (array) get_option( 'mciel_app_groups_ok', array() ); /* groupes d'applications présents dans l'annuaire */
	$map   = (array) mciel_cset( 'groupes' );
	return array_values( array_filter( $list, function ( $a ) use ( $cns, $exist, $map ) {
		if ( empty( $a['external'] ) ) { return true; }
		$cn = strtolower( isset( $map[ $a['name'] ] ) && '' !== $map[ $a['name'] ] ? $map[ $a['name'] ] : mciel_app_default_group( $a['name'] ) );
		return ! in_array( $cn, $exist, true ) || in_array( $cn, $cns, true );
	} ) );
}, 99 );

/* ------------------------------------------------------------------ */
/* Essai gratuit                                                       */
/* ------------------------------------------------------------------ */
function mciel_essai_jours() { return (int) apply_filters( 'mciel_essai_jours', defined( 'MCIE_ESSAI_JOURS' ) ? MCIE_ESSAI_JOURS : 15 ); }

function mciel_essai_fini( $user_id ) {
	$fin = (int) get_user_meta( $user_id, 'mciel_essai_fin', true );
	return $fin && time() > $fin && ! user_can( $user_id, 'promote_users' );
}

/*
 * Fin de l'essai ou de l'abonnement : la connexion reste possible, mais le thème n'ouvre plus que
 * la page « Mon abonnement » (choix d'une offre, paiement). L'annuaire reçoit la date de fin
 * (shadowExpire) : le NAS et les applications suivent la même échéance.
 */
/**
 * État d'un compte dans l'annuaire du Synology.
 * $ts > 0 : compte actif jusqu'à cette date (shadowExpire), indicateur Samba « D » retiré.
 * $ts = 0 : compte DÉSACTIVÉ (shadowExpire = 1, indicateur Samba « D ») : plus d'accès au NAS,
 *           aux applications ni aux partages SMB.
 * Jamais sur un compte d'administration du NAS (groupe protégé) ni sur le compte d'administration de l'annuaire.
 */
function mciel_ldap_etat( $user_id, $ts ) {
	$ids = mciel_wp_ldap_ids( $user_id );
	if ( ! $ids ) { return new WP_Error( 'mciel_ids', 'Compte non relié à l\'annuaire.' ); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return $conn; }
	$groups = mciel_ldap_groups( $conn );
	foreach ( mciel_user_groups( $groups, $ids[0], $ids[1] ) as $cn ) {
		if ( mciel_group_protected( $cn ) ) { ldap_unbind( $conn ); return new WP_Error( 'mciel_prot', 'Compte protégé (' . $cn . ').' ); }
	}
	$off = $ts <= 0;
	$ok  = @ldap_mod_replace( $conn, $ids[1], array( 'shadowExpire' => $off ? '1' : (string) ( (int) floor( $ts / 86400 ) + 1 ) ) ); // phpcs:ignore
	$err = $ok ? '' : ldap_error( $conn );
	$sr  = @ldap_read( $conn, $ids[1], '(objectClass=*)', array( 'sambaacctflags' ) ); // phpcs:ignore
	$e   = $sr ? ldap_get_entries( $conn, $sr ) : array();
	if ( isset( $e[0]['sambaacctflags'][0] ) ) {
		$fl = trim( (string) $e[0]['sambaacctflags'][0], '[] ' );
		$fl = $off ? ( false === strpos( $fl, 'D' ) ? $fl . 'D' : $fl ) : str_replace( 'D', '', $fl );
		@ldap_mod_replace( $conn, $ids[1], array( 'sambaAcctFlags' => '[' . str_pad( $fl, 11 ) . ']' ) ); // phpcs:ignore
	}
	ldap_unbind( $conn );
	return $ok ? true : new WP_Error( 'mciel_ldap', $err );
}

/* Compatibilité */
function mciel_set_expire( $user_id, $ts ) { return mciel_ldap_etat( $user_id, max( 1, (int) $ts ) ); }

/* Paiement / abonnement actif : compte (ré)activé dans l'annuaire jusqu'à la fin de la période */
add_action( 'mcie_abo_active', function ( $user_id, $fin ) {
	mciel_ldap_etat( $user_id, (int) $fin );
	if ( get_user_meta( $user_id, 'mciel_essai_desactive', true ) ) {
		delete_user_meta( $user_id, 'mciel_essai_desactive' );
	}
}, 10, 2 );
add_action( 'mcie_abo_annule', function ( $user_id ) { mciel_ldap_etat( $user_id, 0 ); } );

/* ------------------------------------------------------------------ */
/* Fin de l'essai gratuit : compte désactivé sur le Synology            */
/* ------------------------------------------------------------------ */
/** Accès encore ouvert par un abonnement (thème INFRAMCIE) ? */
function mciel_essai_couvert( $user_id ) {
	if ( function_exists( 'mciel_compte_permanent' ) && mciel_compte_permanent( $user_id ) ) { return true; } /* 1.39.3 : n'expire jamais */
	if ( function_exists( 'mcie_acces_fin' ) && mcie_acces_fin( $user_id ) > time() ) { return true; }
	/* Carte enregistrée (Stripe) sans arrêt de l'essai : le premier prélèvement arrive dans l'heure qui suit
	   la fin de l'essai ; on attend jusqu'à 48 h avant de désactiver (échec de paiement). */
	$st  = (array) get_user_meta( $user_id, 'mcie_stripe', true );
	$fin = (int) get_user_meta( $user_id, 'mciel_essai_fin', true );
	if ( ! empty( $st['sub'] ) && empty( $st['cancel'] ) && in_array( $st['status'] ?? '', array( 'trialing', 'active', 'past_due' ), true ) && time() < $fin + 2 * DAY_IN_SECONDS ) { return true; }
	return false;
}

/** Désactive les comptes dont l'essai est terminé, sans abonnement. Retourne le nombre de comptes désactivés. */
function mciel_essais_fin_run() {
	$n     = 0;
	$users = get_users( array( 'meta_key' => 'mciel_essai_fin', 'meta_value' => time(), 'meta_compare' => '<', 'meta_type' => 'NUMERIC', 'number' => 200 ) );
	foreach ( $users as $u ) {
		if ( get_user_meta( $u->ID, 'mciel_essai_desactive', true ) || mciel_essai_couvert( $u->ID ) ) { continue; }
		if ( user_can( $u->ID, 'promote_users' ) || user_can( $u->ID, 'edit_posts' ) ) { continue; } /* équipe : jamais désactivée automatiquement */
		$r = mciel_ldap_etat( $u->ID, 0 );
		if ( is_wp_error( $r ) && 'mciel_prot' === $r->get_error_code() ) { continue; }
		update_user_meta( $u->ID, 'mciel_essai_desactive', time() );
		if ( class_exists( 'WP_Session_Tokens' ) ) { WP_Session_Tokens::get_instance( $u->ID )->destroy_all(); } /* sessions ouvertes fermées */
		$n++;
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( function_exists( 'mcie_abo_envoyer_lien' ) ) { /* thème : lien personnel vers la page de paiement */
			mcie_abo_envoyer_lien( $u->ID, sprintf( 'Votre essai gratuit est terminé : votre compte %s est désactivé sur le site, le NAS et les applications. Vos données sont conservées.', $u->user_login ) );
		} else
		wp_mail( $u->user_email, "[$site] Fin de votre essai gratuit",
			sprintf( "Bonjour %s,\n\nVotre essai gratuit est terminé : votre compte %s est désactivé sur le site, le NAS et les applications.\nVos données sont conservées.\n\nPour le réactiver tout de suite, connectez-vous et choisissez une offre (à partir de 6,99 € par mois) : %s\n\n-- \n%s\n",
				$u->display_name, $u->user_login, function_exists( 'mcie_abo_url' ) ? mcie_abo_url() : home_url( '/' ), $site ) );
		if ( is_wp_error( $r ) ) { error_log( 'MCIE LDAP (fin d\'essai) ' . $u->user_login . ' : ' . $r->get_error_message() ); } // phpcs:ignore
	}
	return $n;
}

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'mciel_essais_fin' ) ) { wp_schedule_event( time() + 300, 'hourly', 'mciel_essais_fin' ); }
} );
add_action( 'mciel_essais_fin', 'mciel_essais_fin_run' );

/* Contrôle aussi à la connexion (si la tâche planifiée n'est pas encore passée) */
add_action( 'wp_login', function ( $login, $user ) {
	$fin = (int) get_user_meta( $user->ID, 'mciel_essai_fin', true );
	if ( $fin && $fin < time() && ! get_user_meta( $user->ID, 'mciel_essai_desactive', true ) ) { mciel_essais_fin_run(); }
}, 20, 2 );

/*
 * Compte désactivé en fin d'essai : la connexion au site ne donne accès qu'à « Mon abonnement »
 * (choix d'une offre, paiement). Le paiement réactive le compte partout (hook mcie_abo_active).
 * Sans le thème INFRAMCIE (pas de page d'abonnement), la connexion est refusée.
 */
add_filter( 'authenticate', function ( $user ) {
	if ( $user instanceof WP_User && get_user_meta( $user->ID, 'mciel_essai_desactive', true ) && ! function_exists( 'mcie_abo_url' ) ) {
		return new WP_Error( 'mciel_essai', __( '<strong>Essai terminé.</strong> Votre compte est désactivé. Contactez l\'administrateur.', 'mcie-ldap' ) );
	}
	return $user;
}, 101 );

/* Compte désactivé depuis la page des comptes : plus de connexion au site */
add_filter( 'authenticate', function ( $user ) {
	if ( $user instanceof WP_User && get_user_meta( $user->ID, 'mciel_desactive', true ) ) {
		return new WP_Error( 'mciel_off', __( '<strong>Compte désactivé.</strong> Contactez l\'administrateur du site.', 'mcie-ldap' ) );
	}
	return $user;
}, 100 );

/* ------------------------------------------------------------------ */
/* Page /comptes/                                                      */
/* ------------------------------------------------------------------ */
add_action( 'init', function () {
	add_rewrite_rule( '^comptes/?$', 'index.php?mciel_comptes=1', 'top' );
	if ( '1' !== get_option( 'mciel_rw_comptes' ) ) { flush_rewrite_rules( false ); update_option( 'mciel_rw_comptes', '1' ); }
} );
add_filter( 'query_vars', function ( $v ) { $v[] = 'mciel_comptes'; return $v; } );

add_filter( 'template_include', function ( $tpl ) {
	if ( ! get_query_var( 'mciel_comptes' ) ) { return $tpl; }
	if ( ! is_user_logged_in() ) { auth_redirect(); }
	if ( ! mciel_comptes_can() ) { status_header( 403 ); }
	return MCIEL_DIR . 'templates/comptes.php';
}, 50 );

add_filter( 'document_title_parts', function ( $t ) {
	if ( get_query_var( 'mciel_comptes' ) ) { $t['title'] = 'Comptes et applications'; }
	return $t;
} );

/** Message flash et retour */
function mciel_comptes_back( $args, $msg = '', $type = 'ok' ) {
	if ( '' !== $msg ) { set_transient( 'mciel_cflash_' . get_current_user_id(), array( $type, $msg ), 120 ); }
	wp_safe_redirect( mciel_comptes_url( $args ) );
	exit;
}

add_action( 'template_redirect', function () {
	if ( ! get_query_var( 'mciel_comptes' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! mciel_comptes_can() ) { return; }
	check_admin_referer( 'mciel_comptes' );
	$do  = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	$uid = strtolower( sanitize_user( wp_unslash( $_POST['uid'] ?? '' ), true ) );
	$tab = sanitize_key( wp_unslash( $_POST['onglet'] ?? '' ) );
	$back = array_filter( array( 'onglet' => $tab, 'compte' => $uid ) );

	if ( 'reglages' === $do ) {
		$o            = mciel_cset();
		$o['apps_auto'] = empty( $_POST['apps_auto'] ) ? 0 : 1;
		$o['apps_tous'] = empty( $_POST['apps_tous'] ) ? 0 : 1;
		$o['groupes_tout'] = implode( ', ', array_filter( array_map( function ( $x ) { $x = strtolower( trim( $x ) ); return mciel_valid_group_name( $x ) && ! mciel_group_protected( $x ) ? $x : ''; }, preg_split( '/[,\s;]+/', (string) sanitize_text_field( wp_unslash( $_POST['groupes_tout'] ?? '' ) ) ) ) ) );
		$o['masquer']   = empty( $_POST['masquer'] ) ? 0 : 1;
		$o['creer']     = empty( $_POST['creer'] ) ? 0 : 1;
		$g            = array();
		foreach ( (array) wp_unslash( $_POST['grp'] ?? array() ) as $n => $cn ) {
			$cn = strtolower( trim( sanitize_text_field( $cn ) ) );
			if ( '' !== $cn && ( ! mciel_valid_group_name( $cn ) || mciel_group_protected( $cn ) ) ) { mciel_comptes_back( array( 'onglet' => 'applications' ), 'Nom de groupe refusé : « ' . $cn . ' » (minuscules, chiffres, point, tiret ; groupes système interdits).', 'err' ); }
			$g[ sanitize_text_field( $n ) ] = $cn;
		}
		$o['groupes'] = $g;
		update_option( 'mciel_comptes', $o, false );
		mciel_comptes_back( array( 'onglet' => 'applications' ), 'Réglages des applications enregistrés.' );
	}
	if ( 'tout_a_tous' === $do ) {
		$r = mciel_accorder_tout_a_tous();
		mciel_comptes_back( array( 'onglet' => 'applications' ), sprintf( 'Toutes les applications ouvertes : %d compte(s), %d accès ajouté(s).', $r[0], $r[1] ) . ( $r[2] ? ' Erreurs : ' . implode( ' ; ', $r[2] ) : '' ), $r[2] ? 'warn' : 'ok' );
	}
	if ( 'newsletter_tous' === $do ) {
		$prev = ! empty( $_POST['prevenir'] ); // phpcs:ignore
		if ( function_exists( 'mcienl_importer_comptes' ) ) { $r = mcienl_importer_comptes( '', true, $prev ); $m = mcienl_texte_comptes( $r ); $ty = $r['ldap_err'] ? 'warn' : 'ok'; }
		elseif ( function_exists( 'mcie_nl_importer_tous' ) ) { $r = mcie_nl_importer_tous( $prev ); $m = mcie_nl_import_texte( $r ); $ty = $r['ldap_err'] ? 'warn' : 'ok'; }
		else { $m = 'Aucune extension newsletter active : installez MCIE Newsletter.'; $ty = 'err'; }
		mciel_comptes_back( array( 'onglet' => $tab ?: 'applications' ), $m, $ty );
	}
	if ( 'promo_groupes' === $do ) {
		if ( function_exists( 'mcie_promo_sync_all' ) ) { mcie_promo_sync_all(); }
		$r = mciel_promo_groupes_sync();
		mciel_comptes_back( array( 'onglet' => 'applications' ), sprintf( 'Groupes de promotion : %d affectation(s) ajoutée(s) (bts-sio-sisr1, bts-sio-sisr2, bts-sio-slam1, bts-sio-slam2).', $r[0] ) . ( $r[1] ? ' Erreurs : ' . implode( ' ; ', $r[1] ) : '' ), $r[1] ? 'warn' : 'ok' );
	}
	if ( 'ecole_tous' === $do ) {
		$r = mciel_ecole_tous();
		if ( $r[3] ) { mciel_comptes_back( array( 'onglet' => 'comptes' ), $r[3], 'err' ); }
		mciel_comptes_back( array( 'onglet' => 'comptes' ), sprintf( 'École ESUP Paris : %d compte(s) mis à jour, %d en attente de première connexion, %d exclu(s).', $r[0], $r[1], $r[2] ), 'ok' );
	}
	if ( 'accorder_tout' === $do ) {
		$r = mciel_accorder_toutes_demandes();
		mciel_comptes_back( array( 'onglet' => 'demandes' ), sprintf( '%d compte(s) traité(s), %d application(s) ouverte(s).', $r[0], $r[1] ) . ( $r[2] ? ' Erreurs : ' . implode( ' ; ', array_slice( $r[2], 0, 5 ) ) : '' ), $r[2] ? 'warn' : 'ok' );
	}
	if ( 0 === strpos( $do, 'promo_' ) ) { mciel_promos_post( $do ); }
	if ( 'serveurs' === $do ) { mciel_serveurs_post(); }
	if ( 'sso' === $do ) { mciel_sso_post(); }
	if ( 'oidc' === $do ) { mciel_oidc_post(); }
	/* Suppression forcée : Synology + autres serveurs LDAP + site, même si le compte a disparu de l'annuaire */
	if ( 'forcer_uid' === $do || ( 'supprimer' === $do && ! empty( $_POST['forcer'] ) ) ) {
		$fu = 'forcer_uid' === $do ? strtolower( sanitize_user( wp_unslash( $_POST['uid_force'] ?? '' ), true ) ) : $uid;
		$fb = 'forcer_uid' === $do ? array( 'onglet' => 'comptes' ) : $back;
		if ( '' === $fu || strtolower( trim( sanitize_text_field( wp_unslash( $_POST['confirmer'] ?? '' ) ) ) ) !== $fu ) { mciel_comptes_back( $fb, 'Pour confirmer, recopiez exactement l\'identifiant à supprimer.', 'err' ); }
		list( $ok, $rapport ) = mciel_suppression_forcee( $fu, mciel_force_opts_post() );
		set_transient( 'mciel_force_rapport_' . get_current_user_id(), $rapport, 300 );
		$refus = 1 === count( $rapport ) && 0 === strpos( $rapport[0], 'Refusé' );
		mciel_comptes_back( $refus ? $fb : array( 'onglet' => 'comptes' ), $refus ? $rapport[0] : ( $ok ? 'Suppression forcée de « ' . $fu . ' » terminée.' : 'Suppression forcée de « ' . $fu . ' » terminée avec des erreurs : voir le rapport.' ), $refus ? 'err' : ( $ok ? 'ok' : 'warn' ) );
	}
	if ( 'exp_reglages' === $do ) {
		$o              = mciel_cset();
		$o['exp_rappel'] = max( 0, min( 60, (int) ( $_POST['exp_rappel'] ?? 7 ) ) );
		$o['exp_mail']   = empty( $_POST['exp_mail'] ) ? 0 : 1;
		update_option( 'mciel_comptes', $o, false );
		mciel_comptes_back( array( 'onglet' => 'expirations' ), 'Réglages des expirations enregistrés.' );
	}

	/* Création d'un compte par un administrateur : identité, applications, groupes, niveau, droits — en une fois */
	if ( 'creer_compte' === $do ) { mciel_creer_compte_post(); }

	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { mciel_comptes_back( $back, $conn->get_error_message(), 'err' ); }
	$groups = mciel_ldap_groups( $conn );

	if ( 'creer_groupes' === $do ) {
		$lines = array();
		foreach ( mciel_apps() as $a ) {
			if ( isset( $groups[ $a['cn'] ] ) ) { continue; }
			$r       = mciel_create_group( $conn, $a['cn'], 'Accès à l\'application ' . $a['name'] . ' (géré par ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ')' );
			$lines[] = is_wp_error( $r ) ? $a['cn'] . ' : ' . $r->get_error_message() : $a['cn'] . ' créé';
		}
		ldap_unbind( $conn );
		mciel_comptes_back( array( 'onglet' => 'applications' ), $lines ? implode( ' · ', $lines ) : 'Tous les groupes d\'applications existent déjà.', $lines && false !== strpos( implode( '', $lines ), ':' ) ? 'warn' : 'ok' );
	}

	if ( 'exp_lot' === $do ) { mciel_exp_lot_post( $conn, $groups ); }

	/* Actions sur un compte */
	$list = mciel_comptes_list( $conn, $uid );
	if ( '' === $uid || ! isset( $list[ $uid ] ) ) { ldap_unbind( $conn ); mciel_comptes_back( array(), 'Compte introuvable dans l\'annuaire.', 'err' ); }
	$c    = $list[ $uid ];
	$prot = mciel_compte_protege( $uid, $c['dn'], $groups );

	/* Identité : prénom, nom, identifiant, e-mail, mot de passe (+ lien « mot de passe oublié ») */
	if ( 'identite' === $do ) {
		$fn   = sanitize_text_field( wp_unslash( $_POST['prenom'] ?? '' ) );
		$ln   = sanitize_text_field( wp_unslash( $_POST['nom'] ?? '' ) );
		$nuid = strtolower( sanitize_user( wp_unslash( $_POST['nouvel_uid'] ?? '' ), true ) );
		$mail = sanitize_email( wp_unslash( $_POST['mail'] ?? '' ) );
		$pass = (string) wp_unslash( $_POST['pass'] ?? '' ); // phpcs:ignore
		$msgs = array(); $errs = array();
		if ( '' !== $pass && $pass !== (string) wp_unslash( $_POST['pass2'] ?? '' ) ) { $errs[] = 'les deux mots de passe ne sont pas identiques (mot de passe non modifié)'; $pass = ''; } // phpcs:ignore
		$wp   = mciel_wp_user_for( $uid );
		if ( strtolower( $c['dn'] ) === strtolower( mciel_dn( 'admin_dn' ) ) ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Le compte d\'administration de l\'annuaire ne se modifie pas ici.', 'err' ); }
		$mods = array();
		if ( '' !== $fn ) { $mods['givenName'] = $fn; }
		if ( '' !== $ln ) { $mods['sn'] = $ln; }
		if ( '' !== trim( $fn . ' ' . $ln ) ) { $mods['displayName'] = trim( $fn . ' ' . $ln ); $mods['gecos'] = mciel_ascii( trim( $fn . ' ' . $ln ) ); }
		if ( '' !== $mail ) {
			$autre = email_exists( $mail );
			if ( ! is_email( $mail ) ) { $errs[] = 'adresse e-mail invalide'; }
			elseif ( $autre && ( ! $wp || (int) $autre !== (int) $wp->ID ) ) { $errs[] = 'cette adresse est déjà utilisée par un autre compte du site'; }
			else {
				$x  = ldap_escape( $mail, '', LDAP_ESCAPE_FILTER );
				$sr = @ldap_search( $conn, mciel_dn( 'users_dn' ), '(&(objectClass=posixAccount)(mail=' . $x . '))', array( 'uid' ), 0, 5 ); // phpcs:ignore
				$e  = $sr ? ldap_get_entries( $conn, $sr ) : array( 'count' => 0 );
				$dup = false;
				for ( $i = 0; $i < (int) $e['count']; $i++ ) { if ( strtolower( (string) ( $e[ $i ]['uid'][0] ?? '' ) ) !== $uid ) { $dup = true; } }
				if ( $dup ) { $errs[] = 'cette adresse est déjà utilisée par un autre compte de l\'annuaire'; }
				else { $mods['mail'] = strtolower( $mail ); }
			}
		}
		if ( $mods ) {
			if ( @ldap_mod_replace( $conn, $c['dn'], $mods ) ) { // phpcs:ignore
				$msgs[] = 'identité enregistrée';
				if ( $wp ) {
					$upd = array( 'ID' => $wp->ID );
					if ( '' !== $fn ) { $upd['first_name'] = $fn; }
					if ( '' !== $ln ) { $upd['last_name'] = $ln; }
					if ( isset( $mods['displayName'] ) ) { $upd['display_name'] = $mods['displayName']; }
					if ( isset( $mods['mail'] ) ) { $upd['user_email'] = $mods['mail']; }
					mciel_syncing( true ); wp_update_user( $upd ); mciel_syncing( false );
					if ( isset( $mods['mail'] ) ) { update_user_meta( $wp->ID, 'mciel_mail_lock', time() ); }
				}
			} else { $errs[] = 'l\'annuaire a refusé la modification : ' . ldap_error( $conn ); }
		}
		/* école (thème martins-cie) : les comptes ESUP expirent 2 ans après l'inscription */
		if ( $wp && isset( $_POST['ecole'] ) ) { // phpcs:ignore
			$eco = function_exists( 'mcie_ecole_posted' ) ? mcie_ecole_posted( $_POST ) : sanitize_text_field( wp_unslash( $_POST['ecole'] ) ); // phpcs:ignore
			if ( function_exists( 'mcie_ecole_set' ) ) { $em = mcie_ecole_set( $wp->ID, $eco ); if ( '' !== $em ) { $msgs[] = $em; } }
			if ( function_exists( 'mcie_ecole_mienne_posted' ) ) { $em = mcie_ecole_mienne_posted( $wp->ID, wp_unslash( $_POST ) ); if ( '' !== $em ) { $msgs[] = $em; } } // phpcs:ignore
			elseif ( $eco !== (string) get_user_meta( $wp->ID, 'mcie_ecole', true ) ) { update_user_meta( $wp->ID, 'mcie_ecole', $eco ); $msgs[] = 'école enregistrée'; }
		}
		if ( $wp && isset( $_POST['entreprise'] ) && function_exists( 'mciel_entreprise_set' ) ) { // phpcs:ignore -- 1.41.0
			$en = mciel_entreprise_set( $wp->ID, wp_unslash( $_POST['entreprise'] ) ); // phpcs:ignore
			if ( '' !== $en ) { $msgs[] = $en; }
		}
		if ( $wp && isset( $_POST['promo'] ) && function_exists( 'mcie_promo_set' ) ) { // phpcs:ignore
			$pm = mcie_promo_set( $wp->ID, wp_unslash( $_POST['promo'] ) ); // phpcs:ignore
			if ( '' !== $pm ) { $msgs[] = $pm; }
		}
		/* mot de passe : règles de l'annuaire, écriture, puis lien « mot de passe oublié » */
		if ( '' !== $pass ) {
			if ( ! $wp ) { $errs[] = 'mot de passe : ce compte ne s\'est jamais connecté au site (connexion nécessaire une première fois)'; }
			else {
				$chk = mciel_check_password( $pass, $uid, array( 'prenom' => $fn ?: $wp->first_name, 'nom' => $ln ?: $wp->last_name ) );
				if ( is_wp_error( $chk ) ) { $errs[] = wp_strip_all_tags( $chk->get_error_message() ); }
				else {
					$r = mciel_ldap_set_password( $wp, $pass ); /* ouvre et ferme sa propre connexion */
					if ( is_wp_error( $r ) ) { $errs[] = wp_strip_all_tags( $r->get_error_message() ); }
					else {
						wp_set_password( wp_generate_password( 32, true, true ), $wp->ID );
						update_user_meta( $wp->ID, 'mciel_mdp_change', time() );
						$msgs[] = 'mot de passe modifié';
						$m = function_exists( 'retrieve_password' ) ? retrieve_password( $wp->user_login ) : false;
						$msgs[] = true === $m ? 'lien « mot de passe oublié » envoyé à ' . get_userdata( $wp->ID )->user_email : 'lien « mot de passe oublié » non envoyé';
					}
				}
			}
		}
		/* identifiant : renommage de l'entrée, des groupes et du compte du site */
		if ( '' !== $nuid && $nuid !== $uid ) {
			if ( $prot ) { $errs[] = 'identifiant non modifiable : ' . $prot; }
			elseif ( ! preg_match( '/^[a-z0-9][a-z0-9._-]{1,31}$/', $nuid ) ) { $errs[] = 'identifiant invalide (2 à 32 caractères : lettres minuscules, chiffres, point, tiret)'; }
			elseif ( isset( mciel_comptes_list( $conn, $nuid )[ $nuid ] ) || username_exists( $nuid ) ) { $errs[] = 'cet identifiant existe déjà'; }
			else {
				$rdn = 'uid=' . ldap_escape( $nuid, '', LDAP_ESCAPE_DN );
				$par = substr( $c['dn'], strpos( $c['dn'], ',' ) + 1 );
				if ( @ldap_rename( $conn, $c['dn'], $rdn, $par, true ) ) { // phpcs:ignore
					$ndn = $rdn . ',' . $par;
					foreach ( mciel_ldap_groups( $conn ) as $gcn => $g ) {
						if ( ! in_array( $uid, $g[3], true ) && ! in_array( strtolower( $c['dn'] ), $g[4], true ) ) { continue; }
						mciel_set_membership( $conn, $g, $nuid, $ndn, true );
						mciel_set_membership( $conn, $g, $uid, $c['dn'], false );
					}
					if ( $wp ) {
						global $wpdb;
						$wpdb->update( $wpdb->users, array( 'user_login' => $nuid ), array( 'ID' => $wp->ID ) ); // phpcs:ignore
						update_user_meta( $wp->ID, 'mciel_dn', $ndn ); update_user_meta( $wp->ID, 'nickname', $nuid );
						clean_user_cache( $wp->ID );
					}
					$msgs[] = 'identifiant changé en « ' . $nuid . ' » (le dossier personnel du NAS garde son ancien nom)';
					$uid = $nuid; $back['compte'] = $nuid;
				} else { $errs[] = 'identifiant refusé par l\'annuaire : ' . ldap_error( $conn ); }
			}
		}
		ldap_unbind( $conn );
		$txt = $msgs ? ucfirst( implode( ', ', $msgs ) ) . '.' : 'Aucun changement.';
		mciel_comptes_back( $back, $errs ? $txt . ' Attention : ' . implode( ' ; ', $errs ) . '.' : $txt, $errs ? 'err' : 'ok' );
	}
	if ( 'newsletter_compte' === $do ) {
		ldap_unbind( $conn );
		$on = 'on' === sanitize_key( wp_unslash( $_POST['nl'] ?? '' ) );
		if ( '' === (string) $c['mail'] ) { mciel_comptes_back( $back, $c['nom'] . ' n\'a pas d\'adresse e-mail.', 'err' ); }
		if ( ! mciel_nl_definir( $c['mail'], $on ) ) { mciel_comptes_back( $back, 'Aucune extension newsletter active : installez MCIE Newsletter.', 'err' ); }
		mciel_comptes_back( $back, $c['nom'] . ( $on ? ' est abonné(e) à la newsletter.' : ' est désabonné(e) de la newsletter.' ) );
	}
	if ( 'expiration' === $do || 'supprimer' === $do ) { mciel_gestion_post( $do, $conn, $groups, $c, $prot, $back ); }

	if ( 'apps' === $do || 'accorder' === $do || 'refuser' === $do ) {
		$want = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['apps'] ?? array() ) );
		$errs = array();
		$mine = mciel_user_groups( $groups, $uid, $c['dn'] );
		$wp   = mciel_wp_user_for( $uid );
		$wait = $wp ? (array) get_user_meta( $wp->ID, 'mciel_apps_attente', true ) : array();
		if ( 'accorder' === $do ) { $want = array_merge( array_filter( wp_list_pluck( mciel_apps(), 'name' ), function ( $n ) use ( $groups, $mine ) { $a = mciel_app_by_name( $n ); return in_array( $a['cn'], $mine, true ); } ), $wait ); }
		foreach ( mciel_apps() as $a ) {
			if ( 'refuser' === $do ) { break; }
			$on  = in_array( $a['name'], $want, true );
			$has = in_array( $a['cn'], $mine, true );
			if ( $on === $has ) { continue; }
			$r = mciel_grant_app( $conn, $groups, $a, $uid, $c['dn'], $on );
			if ( is_wp_error( $r ) ) { $errs[] = $a['name'] . ' : ' . $r->get_error_message(); }
			elseif ( $on ) { mciel_apps_exclues_maj( $uid, array(), array( $a['name'] ) ); } /* redonnée : plus exclue */
			else { mciel_apps_exclues_maj( $uid, array( $a['name'] ) ); } /* retirée à la demande de la personne : l'accord automatique ne la redonne pas */
		}
		if ( $wp ) { delete_user_meta( $wp->ID, 'mciel_apps_attente' ); }
		mciel_refresh_user( $conn, $uid, $c['dn'] );
		ldap_unbind( $conn );
		$msg = 'refuser' === $do ? 'Demande d\'applications refusée pour ' . $c['nom'] . '.' : 'Accès aux applications mis à jour pour ' . $c['nom'] . '.';
		if ( 'refuser' === $do && $wp && ! empty( $_POST['prevenir'] ) ) {
			wp_mail( $wp->user_email, '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] Votre demande d\'applications', "Bonjour,\n\nVotre demande d'accès aux applications (" . implode( ', ', $wait ) . ") n'a pas été acceptée. Pour en savoir plus, ouvrez une demande d'assistance sur le site.\n\n" . home_url( '/' ) );
		}
		if ( 'accorder' === $do && $wp && ! empty( $_POST['prevenir'] ) ) {
			wp_mail( $wp->user_email, '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] Vos applications sont prêtes', "Bonjour,\n\nL'accès aux applications suivantes vient de vous être ouvert : " . implode( ', ', $wait ) . ".\nConnectez-vous avec votre identifiant habituel : " . home_url( '/applications/' ) . "\n" );
		}
		mciel_comptes_back( $back, $errs ? $msg . ' Erreurs : ' . implode( ' ; ', $errs ) : $msg, $errs ? 'warn' : 'ok' );
	}

	/* Administrateur du site (rôle WordPress) et/ou du NAS (groupe protégé du Synology) */
	if ( 'admin' === $do ) {
		$moi = strtolower( wp_get_current_user()->user_login ) === strtolower( $uid );
		if ( $moi || strtolower( $c['dn'] ) === strtolower( mciel_dn( 'admin_dn' ) ) ) { ldap_unbind( $conn ); mciel_comptes_back( $back, $moi ? 'Vous ne pouvez pas modifier vos propres droits d\'administrateur.' : 'Le compte d\'administration de l\'annuaire ne se modifie pas depuis le site.', 'err' ); }
		if ( ! current_user_can( 'promote_users' ) || ! current_user_can( 'manage_options' ) ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Seul un administrateur du site peut nommer un administrateur.', 'err' ); }
		$site = ! empty( $_POST['site_admin'] );
		$nas  = ! empty( $_POST['nas_admin'] );
		$msgs = array();
		$errs = array();
		/* Site : crée le compte WordPress s'il ne s'est jamais connecté */
		$wp = mciel_wp_user_for( $uid );
		if ( $site && $wp && in_array( 'mciea_tech_n2', (array) $wp->roles, true ) && ! in_array( 'administrator', (array) $wp->roles, true ) ) {
			ldap_unbind( $conn );
			mciel_comptes_back( $back, $c['nom'] . ' est technicien niveau 2 : un niveau 2 n\'est ni administrateur WordPress ni niveau 3. Pour en faire un administrateur WordPress, passez-le d\'abord en niveau 3.', 'err' );
		}
		if ( $site && ! $wp ) {
			$mail = is_email( $c['mail'] ) && ! email_exists( $c['mail'] ) ? $c['mail'] : $uid . '@' . ( mciel_opt( 'domaine' ) ?: 'invalid.local' );
			if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( true ); }
			$id = username_exists( $uid ) ? (int) username_exists( $uid ) : wp_insert_user( array( 'user_login' => $uid, 'user_pass' => wp_generate_password( 32, true, true ), 'user_email' => $mail, 'display_name' => $c['nom'], 'role' => 'administrator' ) );
			if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( false ); }
			if ( is_wp_error( $id ) ) { $errs[] = 'compte du site non créé : ' . $id->get_error_message(); }
			else { update_user_meta( $id, 'mciel_dn', $c['dn'] ); $wp = get_user_by( 'id', $id ); }
		}
		if ( $wp ) {
			$est = in_array( 'administrator', (array) $wp->roles, true );
			if ( $site && ! $est ) { $wp->set_role( 'administrator' ); $msgs[] = 'administrateur du site'; }
			if ( ! $site && $est ) {
				$wp->set_role( get_role( (string) mciel_opt( 'role_defaut' ) ) ? (string) mciel_opt( 'role_defaut' ) : 'subscriber' );
				$msgs[] = 'n\'est plus administrateur du site';
			}
		}
		/* NAS : groupe des administrateurs du Synology (protégé) */
		$gadm = '';
		foreach ( array( 'administrators', 'administrateurs', 'admin' ) as $cn ) { if ( isset( $groups[ $cn ] ) ) { $gadm = $cn; break; } }
		$mine = mciel_user_groups( $groups, $uid, $c['dn'] );
		$dans = $gadm && in_array( $gadm, $mine, true );
		if ( $nas !== $dans ) {
			if ( ! $gadm ) { $errs[] = 'groupe des administrateurs du NAS introuvable dans l\'annuaire'; }
			elseif ( $nas && strtolower( trim( sanitize_text_field( wp_unslash( $_POST['confirmer'] ?? '' ) ) ) ) !== $uid ) { $errs[] = 'pour donner les droits d\'administration du NAS, recopiez l\'identifiant « ' . $uid . ' » dans la case de confirmation'; }
			else {
				$r = mciel_set_membership( $conn, $groups[ $gadm ], $uid, $c['dn'], $nas );
				if ( is_wp_error( $r ) ) { $errs[] = 'NAS : ' . $r->get_error_message(); }
				else { $msgs[] = $nas ? 'administrateur du NAS (groupe ' . $gadm . ')' : 'retiré du groupe ' . $gadm . ' du NAS'; }
			}
		}
		mciel_refresh_user( $conn, $uid, $c['dn'] );
		if ( $wp && $site && ! in_array( 'administrator', (array) get_userdata( $wp->ID )->roles, true ) ) { get_userdata( $wp->ID )->add_role( 'administrator' ); } /* les rôles de groupes ne retirent pas l'administrateur */
		ldap_unbind( $conn );
		$txt = $msgs ? $c['nom'] . ' : ' . implode( ', ', $msgs ) . '.' : 'Aucun changement pour ' . $c['nom'] . '.';
		mciel_comptes_back( $back, $errs ? $txt . ' Attention : ' . implode( ' ; ', $errs ) . '.' : $txt, $errs ? 'warn' : 'ok' );
	}

	if ( 'groupes' === $do ) {
		if ( $prot ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Groupes non modifiables depuis le site : ' . $prot . '. Faites-le dans DSM.', 'err' ); }
		$want  = array_map( 'strtolower', array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['groupes'] ?? array() ) ) );
		$errs  = array();
		$crees = array();
		$nv    = (string) wp_unslash( $_POST['nouveaux_groupes'] ?? '' ); // phpcs:ignore
		if ( '' !== trim( $nv ) ) {
			list( $add, $crees, $e2 ) = mciel_nouveaux_groupes( $conn, $groups, sanitize_textarea_field( $nv ), sanitize_text_field( wp_unslash( $_POST['groupe_desc'] ?? '' ) ) ); // phpcs:ignore
			$want = array_merge( $want, $add ); $errs = array_merge( $errs, $e2 );
		}
		$mine = mciel_user_groups( $groups, $uid, $c['dn'] );
		$keep = array( strtolower( (string) mciel_opt( 'groupe_principal' ) ) );
		foreach ( $groups as $cn => $g ) {
			if ( mciel_group_protected( $cn ) || in_array( $cn, $keep, true ) ) { continue; }
			$on  = in_array( $cn, $want, true );
			$has = in_array( $cn, $mine, true );
			if ( $on === $has ) { continue; }
			$r = mciel_set_membership( $conn, $g, $uid, $c['dn'], $on );
			if ( is_wp_error( $r ) ) { $errs[] = $r->get_error_message(); }
		}
		mciel_refresh_user( $conn, $uid, $c['dn'] );
		ldap_unbind( $conn );
		$txt = ( $crees ? count( $crees ) . ' groupe(s) créé(s) : ' . implode( ', ', $crees ) . '. ' : '' ) . 'Groupes mis à jour pour ' . $c['nom'] . '.';
		mciel_comptes_back( $back, $errs ? $txt . ' Attention : ' . implode( ' ; ', $errs ) . '.' : $txt, $errs ? 'warn' : 'ok' );
	}

	if ( 'permanent' === $do ) { $do = 'activer'; }
	if ( 'desactiver' === $do || 'activer' === $do ) {
		if ( $prot ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Impossible depuis le site : ' . $prot . '.', 'err' ); }
		$off = 'desactiver' === $do;
		$ok  = $off ? @ldap_mod_replace( $conn, $c['dn'], array( 'shadowExpire' => '1' ) ) : ( @ldap_mod_del( $conn, $c['dn'], array( 'shadowExpire' => array() ) ) || in_array( ldap_errno( $conn ), array( 16, 21 ), true ) ); // phpcs:ignore
		if ( $ok && null !== $c['samba'] ) {
			$fl = trim( (string) $c['samba'], '[] ' );
			$fl = $off ? ( false === strpos( $fl, 'D' ) ? $fl . 'D' : $fl ) : str_replace( 'D', '', $fl );
			@ldap_mod_replace( $conn, $c['dn'], array( 'sambaAcctFlags' => '[' . str_pad( $fl, 11 ) . ']' ) ); // phpcs:ignore
		}
		$err = $ok ? '' : ldap_error( $conn );
		ldap_unbind( $conn );
		if ( ! $ok ) { mciel_comptes_back( $back, 'L\'annuaire a refusé la modification : ' . $err, 'err' ); }
		$wp = mciel_wp_user_for( $uid );
		if ( $wp ) {
			if ( $off ) {
				update_user_meta( $wp->ID, 'mciel_desactive', time() );
				if ( class_exists( 'WP_Session_Tokens' ) ) { WP_Session_Tokens::get_instance( $wp->ID )->destroy_all(); }
			} else {
				delete_user_meta( $wp->ID, 'mciel_desactive' );
				delete_user_meta( $wp->ID, 'mciel_essai_fin' ); /* réactivé = compte permanent (fin d'essai levée) */
				delete_user_meta( $wp->ID, 'mciel_essai_desactive' );
			}
		}
		mciel_comptes_back( $back, $off ? $c['nom'] . ' est désactivé : plus de connexion au site, au NAS ni aux applications.' : $c['nom'] . ' est réactivé.' );
	}

	if ( 'reset' === $do ) {
		ldap_unbind( $conn );
		$wp = mciel_wp_user_for( $uid );
		if ( $prot && 'votre propre compte' !== $prot ) { mciel_comptes_back( $back, 'Impossible depuis le site : ' . $prot . '.', 'err' ); }
		if ( ! $wp || ! function_exists( 'retrieve_password' ) ) { mciel_comptes_back( $back, 'Ce compte n\'est pas encore relié au site (aucune connexion) : envoi impossible.', 'err' ); }
		$r = retrieve_password( $wp->user_login );
		mciel_comptes_back( $back, is_wp_error( $r ) ? $r->get_error_message() : 'Lien de réinitialisation envoyé à ' . $wp->user_email . '.', is_wp_error( $r ) ? 'err' : 'ok' );
	}
	ldap_unbind( $conn );
	mciel_comptes_back( $back );
} );

/* Lien dans le menu « Mon compte » du thème */
add_filter( 'mcie_account_links', function ( $links ) {
	if ( mciel_comptes_can() ) {
		$links[] = array( 'id' => 'comptes', 'url' => mciel_comptes_url(), 'icon' => 'users', 'label' => 'Comptes et applications', 'small' => 'Droits sur le Synology' );
	}
	return $links;
} );

/* ------------------------------------------------------------------ */
/* Création d'un compte depuis « Comptes et applications »            */
/* ------------------------------------------------------------------ */
/**
 * Crée dans l'annuaire les groupes saisis dans « Nouveau groupe » (noms séparés par des virgules).
 * Les noms sont normalisés (minuscules, sans accents ni espaces). Un groupe qui existe déjà est simplement coché.
 * Retourne array( noms à ajouter au compte, créés, erreurs ) ; $groups est rechargé.
 */
function mciel_nouveaux_groupes( $conn, &$groups, $raw, $desc = '' ) {
	$cns = array(); $crees = array(); $errs = array();
	foreach ( preg_split( '/[,;\n]+/', (string) $raw ) as $n ) {
		$n = strtolower( remove_accents( trim( $n ) ) );
		$n = trim( preg_replace( '/[^a-z0-9._-]+/', '-', $n ), '-._' );
		if ( '' === $n ) { continue; }
		if ( mciel_group_protected( $n ) ) { $errs[] = '« ' . $n . ' » est un groupe protégé (DSM uniquement)'; continue; }
		if ( isset( $groups[ $n ] ) ) { $cns[] = $n; continue; }
		$r = mciel_create_group( $conn, $n, '' !== $desc ? $desc : 'Créé depuis Comptes et applications (' . wp_get_current_user()->user_login . ')' );
		if ( is_wp_error( $r ) ) { $errs[] = $n . ' : ' . $r->get_error_message(); continue; }
		$crees[] = $n; $cns[] = $n;
	}
	if ( $crees ) { $groups = mciel_ldap_groups( $conn ); }
	return array( array_values( array_unique( $cns ) ), $crees, $errs );
}

function mciel_creer_compte_post() {
	$in     = wp_unslash( $_POST ); // phpcs:ignore
	$back   = array( 'onglet' => 'comptes', 'creer' => 1 );
	$prenom = sanitize_text_field( $in['prenom'] ?? '' );
	$nom    = sanitize_text_field( $in['nom'] ?? '' );
	$uid    = strtolower( sanitize_user( $in['login'] ?? '', true ) );
	$mail   = sanitize_email( $in['email'] ?? '' );
	if ( '' === $prenom || '' === $nom ) { mciel_comptes_back( $back, 'Indiquez le prénom et le nom.', 'err' ); }
	if ( ! is_email( $mail ) ) { mciel_comptes_back( $back, 'Indiquez une adresse e-mail valide.', 'err' ); }
	$pass_choisi = (string) ( $in['pass'] ?? '' );
	$pass        = '' !== $pass_choisi ? $pass_choisi : wp_generate_password( 20, true, false ) . 'aA1';
	$f = array( 'prenom' => $prenom, 'nom' => $nom, 'email' => $mail, 'login' => $uid, 'login_auto' => '' === $uid ? 1 : 0, 'apps' => array_map( 'sanitize_text_field', (array) ( $in['apps'] ?? array() ) ) );
	/* 1.41.0 : école et entreprise */
	$f['structure']  = function_exists( 'mcie_ecole_posted' ) ? mcie_ecole_posted( $in, 'structure' ) : sanitize_text_field( $in['structure'] ?? '' );
	$f['entreprise'] = function_exists( 'mciel_entreprise_norm' ) ? mciel_entreprise_norm( $in['entreprise'] ?? '' ) : '';
	if ( '' === $uid ) { $f['login'] = strtolower( preg_replace( '/[^a-z0-9]+/', '', remove_accents( strtolower( $prenom ) ) ) . '.' . preg_replace( '/[^a-z0-9]+/', '', remove_accents( strtolower( $nom ) ) ) ); }
	$r = mciel_provision_signup( $f, $pass, array( 'admin' => 1, 'no_check' => '' === $pass_choisi ) );
	if ( is_wp_error( $r ) ) { mciel_comptes_back( $back, 'Compte non créé : ' . $r->get_error_message(), 'err' ); }
	$uid  = $r['uid'];
	$dn   = $r['dn'];
	$msgs = array( 'compte ' . $uid . ' créé' );
	$errs = array();
	$conn = mciel_connect( true );
	if ( ! is_wp_error( $conn ) ) {
		$groups = mciel_ldap_groups( $conn );
		$mine   = mciel_user_groups( $groups, $uid, $dn );
		/* Applications cochées (si l'option « toutes pour tous » ne les a pas déjà données) */
		$na = 0;
		foreach ( mciel_apps() as $a ) {
			if ( ! in_array( $a['name'], $f['apps'], true ) || in_array( $a['cn'], $mine, true ) ) { continue; }
			$x = mciel_grant_app( $conn, $groups, $a, $uid, $dn, true );
			if ( is_wp_error( $x ) ) { $errs[] = $a['name'] . ' : ' . $x->get_error_message(); } else { $na++; }
		}
		/* Nouveaux groupes à créer, puis groupes de l'annuaire cochés */
		$ng   = 0;
		$want = array_map( 'strtolower', array_map( 'sanitize_text_field', (array) ( $in['groupes'] ?? array() ) ) );
		if ( '' !== trim( (string) ( $in['nouveaux_groupes'] ?? '' ) ) ) {
			list( $add, $crees, $e2 ) = mciel_nouveaux_groupes( $conn, $groups, sanitize_textarea_field( $in['nouveaux_groupes'] ), sanitize_text_field( $in['groupe_desc'] ?? '' ) );
			$want = array_merge( $want, $add ); $errs = array_merge( $errs, $e2 );
			if ( $crees ) { $msgs[] = count( $crees ) . ' groupe(s) créé(s) : ' . implode( ', ', $crees ); }
		}
		foreach ( array_unique( $want ) as $cn ) {
			if ( ! isset( $groups[ $cn ] ) || mciel_group_protected( $cn ) ) { continue; }
			$x = mciel_set_membership( $conn, $groups[ $cn ], $uid, $dn, true );
			if ( is_wp_error( $x ) ) { $errs[] = $cn . ' : ' . $x->get_error_message(); } else { $ng++; }
		}
		/* 1.34.0 : rôle choisi dans la liste unique (niveaux, administrateur du site, administrateur Synology) */
		$choix = sanitize_key( $in['niveau'] ?? '' );
		if ( 'nas_admin' === $choix ) { $in['nas_admin'] = 1; }
		$n3ok  = current_user_can( 'manage_options' ) || current_user_can( 'mcie_dev_web' ) || current_user_can( 'mciea_kb_niveau_3' );
		$gniv  = array( 'mciea_tech_n1' => 'support-n1', 'mciea_tech_n2' => 'support-n2', 'n3_systeme' => 'support-n3-systeme', 'n3_wordpress' => defined( 'MCIEL_DEVWEB_GROUP' ) ? MCIEL_DEVWEB_GROUP : 'support-n3-wordpress' );
		if ( isset( $gniv[ $choix ] ) && ( 0 !== strpos( $choix, 'n3_' ) || $n3ok ) ) {
			$gcn = $gniv[ $choix ];
			if ( ! isset( $groups[ $gcn ] ) && function_exists( 'mciel_create_group' ) ) {
				$cg = mciel_create_group( $conn, $gcn, array( 'support-n1' => 'Niveau 1 – Techniciens', 'support-n2' => 'Niveau 2 – Administrateurs Utilisateurs et applications', 'support-n3-systeme' => 'Niveau 3 – Système et réseau Synology' )[ $gcn ] ?? 'Niveau 3 – Administrateurs WordPress' );
				if ( is_wp_error( $cg ) ) { $errs[] = $gcn . ' : ' . $cg->get_error_message(); } else { $groups = mciel_ldap_groups( $conn ); $msgs[] = 'groupe ' . $gcn . ' créé'; }
			}
			if ( isset( $groups[ $gcn ] ) ) { $x = mciel_set_membership( $conn, $groups[ $gcn ], $uid, $dn, true ); if ( is_wp_error( $x ) ) { $errs[] = $gcn . ' : ' . $x->get_error_message(); } }
		}
		/* Administrateur du NAS (groupe protégé) : seulement par un administrateur du site */
		if ( ! empty( $in['nas_admin'] ) && current_user_can( 'manage_options' ) ) {
			foreach ( array( 'administrators', 'administrateurs', 'admin' ) as $cn ) {
				if ( isset( $groups[ $cn ] ) ) { $x = mciel_set_membership( $conn, $groups[ $cn ], $uid, $dn, true ); if ( is_wp_error( $x ) ) { $errs[] = 'NAS : ' . $x->get_error_message(); } else { $msgs[] = 'administrateur du NAS'; } break; }
			}
		}
		/* Date d'expiration éventuelle */
		$exp = sanitize_text_field( $in['expire'] ?? '' );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $exp ) ) {
			@ldap_mod_replace( $conn, $dn, array( 'shadowExpire' => (string) floor( strtotime( $exp . ' 23:59:59' ) / 86400 ) ) ); // phpcs:ignore
			$msgs[] = 'expire le ' . wp_date( 'd/m/Y', strtotime( $exp ) );
		}
		if ( $na ) { $msgs[] = $na . ' application(s)'; }
		if ( $ng ) { $msgs[] = $ng . ' groupe(s)'; }
		mciel_refresh_user( $conn, $uid, $dn );
		ldap_unbind( $conn );
	} else { $errs[] = $conn->get_error_message(); }
	/* Niveau de support et administrateur du site */
	$wp = get_user_by( 'login', $uid );
	if ( $wp ) {
		$niv = sanitize_key( $in['niveau'] ?? '' );
		/* 1.34.0 : n3_systeme → rôle mciea_tech_n3 (support-n3-systeme) ; n3_wordpress → rôle Administrateur WordPress (support-n3-wordpress) */
		$rmap = array( 'mciea_tech_n1' => 'mciea_tech_n1', 'mciea_tech_n2' => 'mciea_tech_n2', 'mciea_tech_n3' => 'mciea_tech_n3', 'n3_systeme' => 'mciea_tech_n3', 'n3_wordpress' => defined( 'MCIEL_DEVWEB_ROLE' ) ? MCIEL_DEVWEB_ROLE : 'mcie_dev_web' );
		$role = $rmap[ $niv ] ?? '';
		if ( '' !== $role && get_role( $role ) ) {
			$n3 = in_array( $niv, array( 'mciea_tech_n3', 'n3_systeme', 'n3_wordpress' ), true );
			if ( ! $n3 || current_user_can( 'manage_options' ) || current_user_can( 'mcie_dev_web' ) || current_user_can( 'mciea_kb_niveau_3' ) ) {
				$wp->add_role( $role );
				$msgs[] = 'n3_systeme' === $niv ? 'Niveau 3 – Système et réseau Synology' : ( 'n3_wordpress' === $niv ? 'Niveau 3 – Administrateur WordPress' : ( wp_roles()->role_names[ $role ] ?? $role ) );
			} else { $errs[] = 'niveau 3 réservé aux niveaux 3 et administrateurs du site'; }
		}
		if ( 'site_admin' === $niv ) { $in['site_admin'] = 1; }
		if ( ! empty( $in['site_admin'] ) && current_user_can( 'manage_options' ) ) {
			if ( 'mciea_tech_n2' === $niv ) { $errs[] = 'un technicien niveau 2 n\'est pas administrateur WordPress : case « Administrateur du site » ignorée'; }
			else { $wp->add_role( 'administrator' ); $msgs[] = 'administrateur du site'; }
		}
		/* Lien pour choisir le mot de passe */
		if ( ! empty( $in['envoyer_lien'] ) && function_exists( 'retrieve_password' ) ) {
			$x = retrieve_password( $wp->user_login );
			$msgs[] = is_wp_error( $x ) ? 'lien non envoyé (' . wp_strip_all_tags( $x->get_error_message() ) . ')' : 'lien de mot de passe envoyé à ' . $mail;
		}
	}
	if ( function_exists( 'mciel_lot_boite_apres_creation' ) ) { $bm = mciel_lot_boite_apres_creation( $uid, $in ); if ( '' !== $bm ) { if ( 0 === strpos( $bm, 'boîte mail non' ) ) { $errs[] = $bm; } else { $msgs[] = $bm; } } }
	mciel_comptes_back( array( 'compte' => $uid ), ucfirst( implode( ', ', $msgs ) ) . '.' . ( $errs ? ' Attention : ' . implode( ' ; ', $errs ) . '.' : '' ), $errs ? 'warn' : 'ok' );
}

/* ------------------------------------------------------------------ */
/* Promotions ↔ groupes du Synology : bts-sio-sisr1, bts-sio-sisr2, bts-sio-slam1, bts-sio-slam2 */
/* ------------------------------------------------------------------ */
function mciel_promo_groupes() {
	return array( 'sisr1' => 'bts-sio-sisr1', 'sisr2' => 'bts-sio-sisr2', 'slam1' => 'bts-sio-slam1', 'slam2' => 'bts-sio-slam2',
		/* 1.39.0 : options Bachelor */
		'bssr' => 'bachelor-ssr', 'bcyber' => 'bachelor-cyber', 'bdev' => 'bachelor-dev', 'bweb' => 'bachelor-web', 'bia' => 'bachelor-ia',
		/* 1.42.0 : options Master 1 et Master 2 */
		'm1cyber' => 'master1-cyber', 'm1dev' => 'master1-dev', 'm1web' => 'master1-web', 'm1ssr' => 'master1-ssr', 'm1ia' => 'master1-ia',
		'm2cyber' => 'master2-cyber', 'm2dev' => 'master2-dev', 'm2web' => 'master2-web', 'm2ssr' => 'master2-ssr', 'm2ia' => 'master2-ia' );
}
/** Place les comptes dans le groupe de leur promotion (retire des autres groupes de promotion). $only = ID d'un seul compte. Retourne array( comptes traités, erreurs[] ) */
function mciel_promo_groupes_sync( $only = 0 ) {
	if ( ! function_exists( 'mcie_promo_key' ) ) { return array( 0, array( 'thème martins-cie à jour requis (champ Promotion)' ) ); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( 0, array( $conn->get_error_message() ) ); }
	$groups = mciel_ldap_groups( $conn );
	$libel  = array( 'sisr1' => 'BTS SIO SISR 1', 'sisr2' => 'BTS SIO SISR 2', 'slam1' => 'BTS SIO SLAM 1', 'slam2' => 'BTS SIO SLAM 2', 'bssr' => 'Bachelor Systèmes, sécurité et réseaux', 'bcyber' => 'Bachelor Cybersécurité', 'bdev' => 'Bachelor Développeur d\'application', 'bweb' => 'Bachelor Développeur web', 'bia' => 'Bachelor Chef de projet IA',
		'm1cyber' => 'Master 1 Cybersécurité', 'm1dev' => 'Master 1 Développement d\'applications', 'm1web' => 'Master 1 Développement web', 'm1ssr' => 'Master 1 Sécurité des systèmes et réseaux', 'm1ia' => 'Master 1 Intelligence artificielle',
		'm2cyber' => 'Master 2 Cybersécurité', 'm2dev' => 'Master 2 Développement d\'applications', 'm2web' => 'Master 2 Développement web', 'm2ssr' => 'Master 2 Sécurité des systèmes et réseaux', 'm2ia' => 'Master 2 Intelligence artificielle' );
	$errs = array(); $n = 0;
	foreach ( mciel_promo_groupes() as $k => $cn ) {
		if ( isset( $groups[ $cn ] ) ) { continue; }
		mciel_syncing( true );
		$r = mciel_create_group( $conn, $cn, 'Promotion ' . $libel[ $k ] . ' (géré par ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ')' );
		mciel_syncing( false );
		if ( is_wp_error( $r ) ) { $errs[] = $cn . ' : ' . $r->get_error_message(); } else { $groups = mciel_ldap_groups( $conn ); }
	}
	$ids = $only ? array( (int) $only ) : get_users( array( 'fields' => 'ID', 'number' => -1 ) );
	foreach ( $ids as $id ) {
		$li = mciel_wp_ldap_ids( (int) $id );
		if ( ! $li ) { continue; }
		$key = mcie_promo_key( (int) $id );
		$mine = array();
		foreach ( mciel_promo_groupes() as $k => $cn ) {
			if ( ! isset( $groups[ $cn ] ) ) { continue; }
			$in = in_array( strtolower( $li[0] ), $groups[ $cn ][3], true );
			if ( $k === $key && ! $in ) { $r = mciel_set_membership( $conn, $groups[ $cn ], $li[0], $li[1], true ); if ( is_wp_error( $r ) ) { $errs[] = $li[0] . ' : ' . $r->get_error_message(); } else { $n++; } }
			elseif ( $k !== $key && $in ) { mciel_set_membership( $conn, $groups[ $cn ], $li[0], $li[1], false ); }
		}
	}
	ldap_unbind( $conn );
	return array( $n, array_slice( $errs, 0, 5 ) );
}
add_action( 'mcie_promo_changed', function ( $user_id ) { if ( function_exists( 'mciel_sync_ready' ) && mciel_sync_ready() ) { mciel_promo_groupes_sync( (int) $user_id ); } } );

/* ------------------------------------------------------------------ */
/* École ESUP Paris pour tous les comptes de la liste                  */
/* ------------------------------------------------------------------ */
function mciel_ecole_esup_nom() {
	foreach ( function_exists( 'mcie_etablissements_sio' ) ? mcie_etablissements_sio() : array() as $e ) { if ( 0 === stripos( $e, 'ESUP PARIS' ) ) { return $e; } }
	return '';
}
/** Comptes exclus de l'affectation (demande de l'administrateur) */
function mciel_ecole_exclus( $uid, $nom = '' ) {
	$k = function ( $s ) { return preg_replace( '/[^a-z0-9.]/', '', strtolower( remove_accents( (string) $s ) ) ); };
	return (bool) array_intersect( array( $k( $uid ), $k( $nom ) ), (array) apply_filters( 'mciel_ecole_exclus_liste', array( 'serge.martins', 'sergemartins' ) ) );
}
/** Affecte l'école à tous les comptes de l'annuaire : array( affectés, en attente de première connexion, exclus ) */
function mciel_ecole_tous() {
	$nom = mciel_ecole_esup_nom();
	if ( '' === $nom || ! function_exists( 'mcie_ecole_set' ) ) { return array( 0, 0, 0, 'École ESUP Paris introuvable (thème martins-cie à jour requis).' ); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( 0, 0, 0, $conn->get_error_message() ); }
	$list = mciel_comptes_list( $conn );
	ldap_unbind( $conn );
	$att = (array) get_option( 'mciel_ecole_attente', array() );
	$a = 0; $p = 0; $x = 0;
	foreach ( $list as $uid => $c ) {
		if ( mciel_ecole_exclus( $uid, $c['nom'] ) ) { $x++; continue; }
		$wp = mciel_wp_user_for( $uid );
		if ( $wp ) { if ( mciel_ecole_exclus( $wp->user_login, $wp->display_name ) ) { $x++; continue; } if ( trim( (string) get_user_meta( $wp->ID, 'mcie_ecole', true ) ) !== $nom ) { mcie_ecole_set( $wp->ID, $nom ); $a++; } }
		else { $att[ $uid ] = $nom; $p++; }
	}
	update_option( 'mciel_ecole_attente', $att, false );
	return array( $a, $p, $x, '' );
}
/* 1.39.0 : affectations ESUP en attente abandonnées (règle ESUP supprimée) */
add_action( 'init', function () { if ( get_option( 'mciel_ecole_attente' ) ) { delete_option( 'mciel_ecole_attente' ); } } );
/* Compte jamais connecté : l'école prévue est posée à sa première connexion */
add_action( 'wp_login', function ( $login, $user ) {
	$att = (array) get_option( 'mciel_ecole_attente', array() );
	$k   = strtolower( (string) $login );
	if ( isset( $att[ $k ] ) && $user instanceof WP_User && function_exists( 'mcie_ecole_set' ) && '' === trim( (string) get_user_meta( $user->ID, 'mcie_ecole', true ) ) ) { mcie_ecole_set( $user->ID, $att[ $k ] ); }
	if ( isset( $att[ $k ] ) ) { unset( $att[ $k ] ); update_option( 'mciel_ecole_attente', $att, false ); }
}, 25, 2 );

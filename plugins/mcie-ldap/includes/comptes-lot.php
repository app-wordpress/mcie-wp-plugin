<?php
/**
 * 1.36.0 — Comptes et applications : actions groupées et création simultanée compte LDAP + compte du site + boîte mail.
 *  - Liste des comptes : case « Tout sélectionner », compteur, actions pour les comptes cochés
 *    (créer les boîtes mail, envoyer le lien de mot de passe, ouvrir toutes les applications).
 *  - « Créer plusieurs comptes » : une ligne par personne (Prénom;Nom;E-mail[;groupes]) → annuaire LDAP du Synology,
 *    compte du site, applications, groupes et boîte mail sur le serveur de messagerie, en une fois.
 *  - Formulaire « Nouveau compte » : case « Créer aussi la boîte mail ».
 * La boîte mail est créée par l'extension MCIE Webmail (serveur Postfix + Dovecot, base « mailserver ») ;
 * l'adresse est recopiée dans l'attribut « mail » de l'entrée LDAP.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Le serveur de messagerie est-il pilotable (MCIE Webmail actif et base joignable) ? */
function mciel_lot_mail_dispo() {
	if ( ! function_exists( 'mwm_user_create' ) || ! function_exists( 'mwm_domains' ) ) { return false; }
	$d = mwm_domains();
	return ! is_wp_error( $d ) && ! empty( $d );
}

/** Domaines de messagerie actifs (le domaine par défaut de MCIE Webmail en premier) */
function mciel_lot_domaines() {
	if ( ! mciel_lot_mail_dispo() ) { return array(); }
	$out = array();
	foreach ( (array) mwm_domains() as $d ) { if ( ! empty( $d['active'] ) ) { $out[] = (string) $d['name']; } }
	$def = function_exists( 'mwm_opt' ) ? (string) mwm_opt( 'default_domain' ) : '';
	if ( '' === $def && in_array( 'inframcie.fr', $out, true ) ) { $def = 'inframcie.fr'; }
	if ( '' !== $def && in_array( $def, $out, true ) ) { $out = array_values( array_unique( array_merge( array( $def ), $out ) ) ); }
	return $out;
}

/** Compte WordPress relié à l'entrée LDAP (créé s'il n'existe pas encore : compte jamais connecté au site) */
function mciel_lot_wp_user( $c ) {
	$wp = mciel_wp_user_for( $c['uid'] );
	if ( $wp ) { return $wp; }
	$byl = get_user_by( 'login', $c['uid'] );
	if ( $byl ) { update_user_meta( $byl->ID, 'mciel_dn', $c['dn'] ); return $byl; }
	$mail = is_email( $c['mail'] ) && ! email_exists( $c['mail'] ) ? strtolower( $c['mail'] ) : $c['uid'] . '@' . ( mciel_opt( 'domaine' ) ? mciel_opt( 'domaine' ) : wp_parse_url( home_url(), PHP_URL_HOST ) );
	if ( email_exists( $mail ) ) { return new WP_Error( 'mciel_lot', 'adresse ' . $mail . ' déjà utilisée par un autre compte du site' ); }
	if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( true ); }
	$id = wp_insert_user( array( 'user_login' => $c['uid'], 'user_pass' => wp_generate_password( 32, true, true ), 'user_email' => $mail, 'display_name' => $c['nom'], 'nickname' => $c['uid'], 'role' => (string) mciel_opt( 'role_defaut' ) ) );
	if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( false ); }
	if ( is_wp_error( $id ) ) { return $id; }
	update_user_meta( $id, 'mciel_dn', $c['dn'] );
	update_user_meta( $id, 'mciel_guid', 'dn:' . strtolower( $c['dn'] ) );
	return get_user_by( 'id', $id );
}

/**
 * Crée — ou, 1.37.0, relie et active — la boîte mail d'un compte du site sur le serveur de messagerie MCIE Mail.
 * $mode = 'ldap' (mot de passe de l'annuaire : le même que le compte Synology et WordPress liés) ou 'propre'.
 *  - Le compte a déjà une ou des boîtes : les boîtes désactivées sont réactivées et passent au mot de passe LDAP.
 *  - Une boîte existe déjà à l'adresse prévue (mail2 de l'annuaire, sinon identifiant@domaine) et n'est liée à aucun
 *    autre compte : elle est liée au compte, activée et passe au mot de passe LDAP (aucun mot de passe à retenir).
 *  - Sinon : création.
 * Retourne array( 'email', 'pass', 'etat' ) | 'existe' | WP_Error
 */
function mciel_lot_boite( $wp, $domaine, $mode = 'ldap' ) {
	if ( ! mciel_lot_mail_dispo() ) { return new WP_Error( 'mciel_lot', 'serveur de messagerie non configuré (extension MCIE Webmail)' ); }
	$lie  = function_exists( 'mciel_is_linked' ) ? mciel_is_linked( $wp->ID ) : '' !== (string) get_user_meta( $wp->ID, 'mciel_dn', true );
	$auth = ( 'propre' === $mode || ! $lie ) ? 'local' : 'ldap';

	/* 1. Boîtes déjà liées au compte */
	$deja = mwm_user_boxes_for_wp( $wp->ID, false );
	if ( $deja ) {
		$faits = array();
		foreach ( $deja as $bx ) {
			if ( 'ldap' === $auth && 'ldap' !== $bx['auth'] ) { $u = mwm_user_update( (int) $bx['id'], array( 'auth' => 'ldap' ) ); if ( ! is_wp_error( $u ) ) { $faits[] = 'mot de passe LDAP'; } }
			if ( empty( $bx['active'] ) ) { mwm_user_set_active( (int) $bx['id'], true ); $faits[] = 'activée'; }
		}
		if ( ! $faits ) { return 'existe'; }
		return array( 'email' => $deja[0]['email'], 'pass' => '', 'etat' => 'boîte existante ' . implode( ', ', array_unique( $faits ) ) );
	}

	/* 2. Adresse prévue : mail2 de l'annuaire, sinon identifiant@domaine */
	$local = trim( strtolower( preg_replace( '/[^a-z0-9._+-]/i', '', remove_accents( $wp->user_login ) ) ), '.-_+' );
	$cible = $local . '@' . $domaine;
	if ( $lie && function_exists( 'mwm_sso_ldap_email' ) ) { $m2 = (string) mwm_sso_ldap_email( $wp->ID, true ); if ( is_email( $m2 ) ) { $cible = strtolower( $m2 ); } }
	$ex = function_exists( 'mwm_user_by_email' ) ? mwm_user_by_email( $cible ) : null;
	if ( $ex ) {
		$autre = (int) $ex['wp_user_id'];
		if ( $autre && $autre !== (int) $wp->ID ) {
			$o = get_userdata( $autre );
			return new WP_Error( 'mciel_lot', 'la boîte ' . $cible . ' existe déjà et appartient au compte « ' . ( $o ? $o->user_login : '#' . $autre ) . ' »' );
		}
		$u = mwm_user_update( (int) $ex['id'], array( 'wp_user_id' => $wp->ID, 'auth' => $auth ) );
		if ( is_wp_error( $u ) ) { return $u; }
		if ( empty( $ex['active'] ) ) { mwm_user_set_active( (int) $ex['id'], true ); }
		return array( 'email' => $ex['email'], 'pass' => '', 'etat' => 'boîte existante liée au compte et activée' . ( 'ldap' === $auth ? ' (mot de passe du compte Synology / WordPress)' : '' ) );
	}

	/* 3. Création */
	$a    = array( 'local' => strtok( $cible, '@' ), 'domain' => substr( strrchr( $cible, '@' ), 1 ), 'wp_user_id' => $wp->ID, 'auth' => $auth, 'name' => $wp->display_name );
	$pass = '';
	if ( 'local' === $auth ) { $pass = wp_generate_password( 14, false ); $a['password'] = $pass; }
	$r = mwm_user_create( $a );
	if ( is_wp_error( $r ) ) { return $r; }
	return array( 'email' => $r['email'], 'pass' => $pass, 'etat' => 'boîte créée' );
}

/** Rapport détaillé affiché une fois (mots de passe générés compris) */
function mciel_lot_rapport( $titre, $lignes ) {
	set_transient( 'mciel_lot_rapport_' . get_current_user_id(), array( $titre, array_slice( $lignes, 0, 400 ) ), 600 );
}

/* ------------------------------------------------------------------ */
/* Traitements (avant le gestionnaire principal de Comptes et applications) */
/* ------------------------------------------------------------------ */
add_action( 'template_redirect', function () {
	if ( ! get_query_var( 'mciel_comptes' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! function_exists( 'mciel_comptes_can' ) || ! mciel_comptes_can() ) { return; }
	$do = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ); // phpcs:ignore
	if ( ! in_array( $do, array( 'lot_comptes', 'creer_lot' ), true ) ) { return; }
	check_admin_referer( 'mciel_comptes' );
	@set_time_limit( 300 ); // phpcs:ignore
	$in  = wp_unslash( $_POST ); // phpcs:ignore
	$dom = strtolower( sanitize_text_field( $in['domaine'] ?? '' ) );
	$doms = mciel_lot_domaines();
	if ( '' === $dom && $doms ) { $dom = $doms[0]; }
	$mode = 'propre' === ( $in['mode_mdp'] ?? '' ) ? 'propre' : 'ldap';

	/* ---------- Actions sur les comptes cochés ---------- */
	if ( 'lot_comptes' === $do ) {
		$uids = array_values( array_unique( array_filter( array_map( function ( $u ) { return strtolower( sanitize_user( $u, true ) ); }, (array) ( $in['uids'] ?? array() ) ) ) ) );
		$quoi = sanitize_key( $in['lot_quoi'] ?? '' );
		if ( ! $uids ) { mciel_comptes_back( array( 'onglet' => 'comptes' ), 'Cochez au moins un compte (ou « Tout sélectionner »).', 'err' ); }
		$conn = mciel_connect( true );
		if ( is_wp_error( $conn ) ) { mciel_comptes_back( array( 'onglet' => 'comptes' ), $conn->get_error_message(), 'err' ); }
		$tous   = mciel_comptes_list( $conn );
		$groups = mciel_ldap_groups( $conn );
		$ok = 0; $err = 0; $lignes = array();
		foreach ( $uids as $uid ) {
			if ( ! isset( $tous[ $uid ] ) ) { $err++; $lignes[] = $uid . ' : introuvable dans l\'annuaire'; continue; }
			$c = $tous[ $uid ];
			if ( 'boites' === $quoi ) {
				if ( '' === $dom ) { $err++; $lignes[] = $uid . ' : aucun domaine de messagerie'; continue; }
				$wp = mciel_lot_wp_user( $c );
				if ( is_wp_error( $wp ) ) { $err++; $lignes[] = $uid . ' : ' . $wp->get_error_message(); continue; }
				$r = mciel_lot_boite( $wp, $dom, $mode );
				if ( 'existe' === $r ) { $lignes[] = $uid . ' : boîte déjà existante et active'; continue; }
				if ( is_wp_error( $r ) ) { $err++; $lignes[] = $uid . ' : ' . $r->get_error_message(); continue; }
				$ok++; $lignes[] = $uid . ' : ' . $r['email'] . ' — ' . ( $r['etat'] ?? 'boîte créée' ) . ( $r['pass'] ? ' ; mot de passe : ' . $r['pass'] : ' (mot de passe de l\'annuaire LDAP)' );
			} elseif ( 'apps' === $quoi ) {
				$n = 0;
				foreach ( mciel_apps() as $a ) {
					$x = mciel_grant_app( $conn, $groups, $a, $uid, $c['dn'], true );
					if ( is_wp_error( $x ) ) { $lignes[] = $uid . ' : ' . $a['name'] . ' : ' . $x->get_error_message(); } else { $n++; }
				}
				mciel_refresh_user( $conn, $uid, $c['dn'] );
				$ok++; $lignes[] = $uid . ' : ' . $n . ' application(s)';
			} elseif ( 'lien' === $quoi ) {
				$wp = mciel_lot_wp_user( $c );
				if ( is_wp_error( $wp ) ) { $err++; $lignes[] = $uid . ' : ' . $wp->get_error_message(); continue; }
				$x = retrieve_password( $wp->user_login );
				if ( is_wp_error( $x ) ) { $err++; $lignes[] = $uid . ' : ' . wp_strip_all_tags( $x->get_error_message() ); } else { $ok++; $lignes[] = $uid . ' : lien envoyé à ' . $wp->user_email; }
			} else {
				ldap_unbind( $conn );
				mciel_comptes_back( array( 'onglet' => 'comptes' ), 'Choisissez une action.', 'err' );
			}
		}
		ldap_unbind( $conn );
		$lib = array( 'boites' => 'Boîtes mail', 'apps' => 'Applications', 'lien' => 'Liens de mot de passe' )[ $quoi ];
		mciel_lot_rapport( $lib . ' — ' . count( $uids ) . ' compte(s) coché(s)', $lignes );
		mciel_comptes_back( array( 'onglet' => 'comptes' ), sprintf( '%s : %d réussi(s), %d erreur(s) sur %d compte(s). Le rapport détaillé est affiché sous la liste.', $lib, $ok, $err, count( $uids ) ), $err ? 'warn' : 'ok' );
	}

	/* ---------- Création de plusieurs comptes : annuaire LDAP + site + applications + groupes + boîte mail ---------- */
	$lignes_in = preg_split( '/\r\n|\r|\n/', (string) ( $in['personnes'] ?? '' ) );
	$apps      = array_map( 'sanitize_text_field', (array) ( $in['apps'] ?? array() ) );
	$grp_tous  = array_filter( array_map( function ( $g ) { return strtolower( trim( sanitize_text_field( $g ) ) ); }, explode( ',', (string) ( $in['groupes_lot'] ?? '' ) ) ) );
	$boite     = ! empty( $in['boite_mail'] ) && '' !== $dom;
	$lien      = ! empty( $in['envoyer_lien'] );
	$exp       = sanitize_text_field( $in['expire'] ?? '' );
	$ok = 0; $err = 0; $out = array();
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { mciel_comptes_back( array( 'onglet' => 'comptes', 'lot' => 1 ), $conn->get_error_message(), 'err' ); }
	$groups = mciel_ldap_groups( $conn );
	foreach ( $lignes_in as $n => $l ) {
		$l = trim( $l );
		if ( '' === $l || 0 === strpos( $l, '#' ) ) { continue; }
		$p = array_map( 'trim', preg_split( '/[;\t]/', $l ) );
		if ( count( $p ) < 3 ) { $err++; $out[] = 'Ligne ' . ( $n + 1 ) . ' : format attendu Prénom;Nom;E-mail[;groupes]'; continue; }
		list( $prenom, $nom, $mail ) = array( sanitize_text_field( $p[0] ), sanitize_text_field( $p[1] ), sanitize_email( $p[2] ) );
		if ( '' === $prenom || '' === $nom || ! is_email( $mail ) ) { $err++; $out[] = 'Ligne ' . ( $n + 1 ) . ' : prénom, nom ou e-mail invalide'; continue; }
		$f = array( 'prenom' => $prenom, 'nom' => $nom, 'email' => $mail, 'login' => '', 'login_auto' => 1, 'apps' => $apps );
		/* 1.41.0 : école (colonne 5) et entreprise (colonne 6), sinon valeurs « pour tous » */
		$f['structure']  = sanitize_text_field( '' !== trim( (string) ( $p[4] ?? '' ) ) ? $p[4] : ( function_exists( 'mcie_ecole_posted' ) ? mcie_ecole_posted( $in, 'ecole_lot' ) : (string) ( $in['ecole_lot'] ?? '' ) ) );
		$f['entreprise'] = function_exists( 'mciel_entreprise_norm' ) ? mciel_entreprise_norm( '' !== trim( (string) ( $p[5] ?? '' ) ) ? $p[5] : (string) ( $in['entreprise_lot'] ?? '' ) ) : '';
		$f['login'] = strtolower( preg_replace( '/[^a-z0-9]+/', '', remove_accents( strtolower( $prenom ) ) ) . '.' . preg_replace( '/[^a-z0-9]+/', '', remove_accents( strtolower( $nom ) ) ) );
		$r = mciel_provision_signup( $f, wp_generate_password( 20, true, false ) . 'aA1', array( 'admin' => 1, 'no_check' => 1 ) );
		if ( is_wp_error( $r ) ) { $err++; $out[] = $prenom . ' ' . $nom . ' : ' . $r->get_error_message(); continue; }
		$uid = $r['uid']; $dn = $r['dn']; $det = array( 'annuaire LDAP + site' );
		$mine = mciel_user_groups( $groups, $uid, $dn );
		foreach ( mciel_apps() as $a ) {
			if ( ! in_array( $a['name'], $apps, true ) || in_array( $a['cn'], $mine, true ) ) { continue; }
			$x = mciel_grant_app( $conn, $groups, $a, $uid, $dn, true );
			if ( is_wp_error( $x ) ) { $det[] = $a['name'] . ' : ' . $x->get_error_message(); }
		}
		$g_ligne = isset( $p[3] ) ? array_filter( array_map( 'strtolower', array_map( 'trim', explode( ',', sanitize_text_field( $p[3] ) ) ) ) ) : array();
		foreach ( array_unique( array_merge( $grp_tous, $g_ligne ) ) as $cn ) {
			if ( ! isset( $groups[ $cn ] ) && function_exists( 'mciel_create_group' ) && preg_match( '/^[a-z0-9][a-z0-9._-]{1,62}$/', $cn ) ) {
				$cg = mciel_create_group( $conn, $cn, 'Groupe créé depuis Comptes et applications' );
				if ( ! is_wp_error( $cg ) ) { $groups = mciel_ldap_groups( $conn ); }
			}
			if ( ! isset( $groups[ $cn ] ) || mciel_group_protected( $cn ) ) { $det[] = 'groupe ' . $cn . ' ignoré'; continue; }
			$x = mciel_set_membership( $conn, $groups[ $cn ], $uid, $dn, true );
			$det[] = is_wp_error( $x ) ? $cn . ' : ' . $x->get_error_message() : 'groupe ' . $cn;
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $exp ) ) { @ldap_mod_replace( $conn, $dn, array( 'shadowExpire' => (string) floor( strtotime( $exp . ' 23:59:59' ) / 86400 ) ) ); $det[] = 'expire le ' . wp_date( 'd/m/Y', strtotime( $exp ) ); } // phpcs:ignore
		mciel_refresh_user( $conn, $uid, $dn );
		$wp = get_user_by( 'login', $uid );
		if ( $boite && $wp ) {
			$b = mciel_lot_boite( $wp, $dom, $mode );
			if ( is_wp_error( $b ) ) { $det[] = 'boîte mail : ' . $b->get_error_message(); }
			elseif ( is_array( $b ) ) { $det[] = ( $b['etat'] ?? 'boîte' ) . ' ' . $b['email'] . ( $b['pass'] ? ' (mot de passe : ' . $b['pass'] . ')' : ' (mot de passe LDAP)' ); }
		}
		if ( $lien && $wp ) { $x = retrieve_password( $wp->user_login ); $det[] = is_wp_error( $x ) ? 'lien non envoyé' : 'lien envoyé'; }
		$ok++; $out[] = $uid . ' : ' . implode( ', ', $det );
	}
	ldap_unbind( $conn );
	mciel_lot_rapport( 'Création de plusieurs comptes', $out );
	mciel_comptes_back( array( 'onglet' => 'comptes' ), sprintf( '%d compte(s) créé(s) dans l\'annuaire LDAP et sur le site%s, %d erreur(s). Rapport détaillé sous la liste.', $ok, $boite ? ' avec leur boîte mail' : '', $err ), $err ? 'warn' : 'ok' );
}, 5 );

/** Formulaire « Nouveau compte » : création de la boîte mail juste après le compte (appelé par mciel_creer_compte_post) */
function mciel_lot_boite_apres_creation( $uid, $in ) {
	if ( empty( $in['boite_mail'] ) ) { return ''; }
	$wp = get_user_by( 'login', $uid );
	if ( ! $wp ) { return 'boîte mail non créée (compte du site introuvable)'; }
	$doms = mciel_lot_domaines();
	$dom  = strtolower( sanitize_text_field( $in['domaine'] ?? '' ) );
	if ( '' === $dom && $doms ) { $dom = $doms[0]; }
	if ( '' === $dom ) { return 'boîte mail non créée (aucun domaine actif dans MCIE Webmail)'; }
	$b = mciel_lot_boite( $wp, $dom, 'propre' === ( $in['mode_mdp'] ?? '' ) ? 'propre' : 'ldap' );
	if ( is_wp_error( $b ) ) { return 'boîte mail non créée : ' . $b->get_error_message(); }
	if ( 'existe' === $b ) { return 'boîte mail déjà existante et active'; }
	if ( $b['pass'] ) { mciel_lot_rapport( 'Boîte mail de ' . $uid, array( $b['email'] . ' ; mot de passe : ' . $b['pass'] ) ); }
	return 'boîte mail ' . $b['email'] . ' : ' . ( $b['etat'] ?? 'créée' ) . ' sur le serveur de messagerie';
}

/** Champs « Messagerie » réutilisés dans les formulaires */
function mciel_lot_champs_mail( $coche = true ) {
	$doms = mciel_lot_domaines();
	if ( ! $doms ) {
		echo '<p class="muted mciel-small">Boîte mail : activez et configurez l\'extension MCIE Webmail (serveur Postfix + Dovecot, au moins un domaine actif) pour créer les boîtes en même temps que les comptes.</p>';
		return;
	}
	echo '<label class="mciel-chip"><input type="checkbox" name="boite_mail" value="1"' . checked( $coche, true, false ) . '> Créer la boîte mail sur le serveur de messagerie (ou lier et activer la boîte existante)</label> ';
	echo '<label>Domaine <select name="domaine">';
	foreach ( $doms as $d ) { echo '<option value="' . esc_attr( $d ) . '">@' . esc_html( $d ) . '</option>'; }
	echo '</select></label> <label>Mot de passe de la boîte <select name="mode_mdp"><option value="ldap">celui de l\'annuaire LDAP (le même partout)</option><option value="propre">mot de passe propre généré (affiché une fois)</option></select></label>';
	echo '<p class="muted mciel-small">Adresse prenom.nom@domaine ; elle est aussi écrite dans l\'attribut « mail2 » de l\'entrée LDAP.' . ( function_exists( 'mciel_boite_auto_on' ) && mciel_boite_auto_on() ? ' Même sans cocher la case, tout nouveau compte reçoit automatiquement sa boîte @' . esc_html( mciel_boite_auto_domaine() ) . ' (mot de passe du compte).' : '' ) . '</p>';
}

/** Rapport de la dernière action groupée */
function mciel_lot_afficher_rapport() {
	$k = 'mciel_lot_rapport_' . get_current_user_id();
	$r = get_transient( $k );
	if ( ! $r ) { return; }
	delete_transient( $k );
	echo '<details class="panel mciel-log" open><summary><b>' . esc_html( $r[0] ) . '</b> — rapport (affiché une seule fois : notez les mots de passe générés)</summary><ul>';
	foreach ( (array) $r[1] as $l ) { echo '<li><code>' . esc_html( $l ) . '</code></li>'; }
	echo '</ul></details>';
}

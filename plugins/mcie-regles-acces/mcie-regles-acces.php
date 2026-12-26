<?php
/**
 * Plugin Name: MCIE Règles d'accès
 * Description: Applique les durées des comptes dans l'annuaire (MCIE LDAP) : serge.martins sans expiration ; tous les autres comptes (scolarité, ESUP Paris / Puteaux, comptes nommés compris) en essai de 15 jours. Aperçu avant application, puis application automatique aux nouveaux comptes.
 * Version: 1.1.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Serge Martins – INFRAMCIE
 * License: GPL-2.0-or-later
 */
defined( 'ABSPATH' ) || exit;

define( 'MCIERA_VERSION', '1.1.0' );

/** Comptes toujours sans expiration (ne peuvent pas être retirés depuis la page de réglages) */
function mciera_illimites_fixes() { return array( 'serge.martins' ); }

/* ======================================================================
 * Règles
 * ==================================================================== */

function mciera_reglages() {
	$r = wp_parse_args( (array) get_option( 'mciera', array() ), array(
		'illimites'  => 'serge.martins',
		'jours'      => 15,     // tous les autres comptes : essai
		'auto'       => 1,      // nouveaux comptes : règle appliquée automatiquement
		'esup_24m'   => 0,      // conserver la règle « ESUP 24 mois » de MCIE LDAP (désactivée)
	) );
	/* 1.1.0 : plus aucune règle « 2 ans » (comptes nommés ou scolarité), même si elle reste enregistrée en base */
	unset( $r['deux_ans'], $r['scolarite'] );
	$r['esup_24m'] = 0;
	return $r;
}

/** Liste complète des comptes sans expiration (fixes + ajoutés dans les réglages) */
function mciera_illimites() { return array_values( array_unique( array_merge( mciera_illimites_fixes(), mciera_liste( mciera_reglages()['illimites'] ) ) ) ); }

function mciera_liste( $s ) { return array_filter( array_map( 'strtolower', array_map( 'trim', preg_split( '/[\s,;]+/', (string) $s ) ) ) ); }

/** Groupes LDAP du compte (cache 12 h) */
function mciera_groupes( $uid ) {
	$k = 'mciera_gr_' . (int) $uid;
	$c = get_transient( $k );
	if ( is_array( $c ) ) { return $c; }
	$g = array();
	if ( function_exists( 'mciel_wp_ldap_ids' ) && function_exists( 'mciel_connect' ) && function_exists( 'mciel_ldap_groups' ) && function_exists( 'mciel_user_groups' ) ) {
		$ids = mciel_wp_ldap_ids( $uid );
		if ( $ids ) {
			$conn = mciel_connect( true );
			if ( ! is_wp_error( $conn ) ) { $g = array_values( (array) mciel_user_groups( mciel_ldap_groups( $conn ), $ids[0], $ids[1] ) ); ldap_unbind( $conn ); }
		}
	}
	set_transient( $k, $g, 12 * HOUR_IN_SECONDS );
	return $g;
}

function mciera_est_esup( $uid ) {
	$t = strtolower( remove_accents( (string) get_user_meta( $uid, 'mcie_etablissement', true ) . ' ' . implode( ' ', mciera_groupes( $uid ) ) ) );
	return (bool) preg_match( '/(^|[^a-z0-9])esup([^a-z0-9]|$)/', $t ); /* « ESUP » mais pas « ENSUP » */
}

function mciera_est_scolarite( $uid ) {
	if ( function_exists( 'mcie_abo_est_scolarite' ) ) { return mcie_abo_est_scolarite( $uid ); }
	foreach ( mciera_groupes( $uid ) as $g ) { if ( false !== strpos( strtolower( remove_accents( $g ) ), 'scolarit' ) ) { return true; } }
	return false;
}

/**
 * Règle d'un compte : array( type, libellé, date de fin attendue (0 = jamais, null = ne pas toucher) )
 * Ne modifie rien (sauf la première date de début, mémorisée).
 */
function mciera_regle( $uid, $memoriser = false ) {
	$r = mciera_reglages();
	$u = get_userdata( $uid );
	if ( ! $u ) { return array( '', '', null ); }
	$l = strtolower( $u->user_login );
	if ( in_array( $l, mciera_illimites(), true ) ) { return array( 'illimite', 'Sans expiration', 0 ); }
	if ( function_exists( 'mcie_abo_get' ) ) {
		$a = mcie_abo_get( $uid );
		if ( $a && 'actif' === $a['statut'] && (int) $a['fin'] > time() ) { return array( 'abonne', 'Abonnement payé (inchangé)', null ); }
	}
	$d = (int) get_user_meta( $uid, 'mciera_15j_debut', true );
	$fin = $d ? $d + (int) $r['jours'] * DAY_IN_SECONDS : time() + (int) $r['jours'] * DAY_IN_SECONDS;
	$prec = get_user_meta( $uid, 'mcie_gratuit_2ans_debut', true ) ? ' (ancien compte 2 ans)' : ( mciera_est_esup( $uid ) ? ' (ESUP)' : '' );
	return array( 'essai', 'Essai ' . (int) $r['jours'] . ' jours' . $prec, $fin );
}

/** Applique la règle à un compte. Retourne '' ou un message d'erreur. */
function mciera_appliquer( $uid ) {
	if ( ! function_exists( 'mciel_exp_appliquer' ) ) { return 'MCIE LDAP inactif.'; }
	list( $type, , $fin ) = mciera_regle( $uid, true );
	if ( null === $fin || '' === $type ) { update_user_meta( $uid, 'mciera_fait', time() ); return ''; }
	if ( 'essai' === $type ) {
		if ( ! get_user_meta( $uid, 'mciera_15j_debut', true ) ) { update_user_meta( $uid, 'mciera_15j_debut', time() ); }
		$fin = (int) get_user_meta( $uid, 'mciera_15j_debut', true ) + (int) mciera_reglages()['jours'] * DAY_IN_SECONDS;
		update_user_meta( $uid, 'mciel_essai_fin', $fin ); /* même date côté site (thème INFRAMCIE) */
		delete_user_meta( $uid, 'mcie_gratuit_2ans_debut' ); /* fin de l'ancienne règle 2 ans */
	}
	$ts = $fin ? ( function_exists( 'mciel_exp_ts' ) ? mciel_exp_ts( wp_date( 'Y-m-d', $fin ) ) : $fin ) : 0;
	$res = mciel_exp_appliquer( $uid, $ts );
	if ( 'illimite' === $type ) { delete_user_meta( $uid, 'mciel_essai_fin' ); delete_user_meta( $uid, 'mciel_expire_le' ); }
	update_user_meta( $uid, 'mciera_fait', time() );
	return is_wp_error( $res ) ? $res->get_error_message() : '';
}

/* ======================================================================
 * Nouveaux comptes : après la règle de validité de MCIE LDAP (priorité 40)
 * ==================================================================== */

add_action( 'mciel_account_created', function ( $login ) {
	if ( ! mciera_reglages()['auto'] ) { return; }
	$u = get_user_by( 'login', $login );
	if ( $u ) { delete_transient( 'mciera_gr_' . $u->ID ); mciera_appliquer( $u->ID ); }
}, 50, 1 );

/* Comptes reliés plus tard à l'annuaire (première connexion) */
add_action( 'wp_login', function ( $login, $user ) {
	if ( mciera_reglages()['auto'] && get_option( 'mciera_lance' ) && ! get_user_meta( $user->ID, 'mciera_fait', true ) && function_exists( 'mciel_wp_ldap_ids' ) && mciel_wp_ldap_ids( $user->ID ) ) { mciera_appliquer( $user->ID ); }
}, 30, 2 );

/* La règle « ESUP 24 mois » de MCIE LDAP est neutralisée : ESUP passe à 15 jours */
foreach ( array( 'option_mciel_validite', 'default_option_mciel_validite' ) as $mciera_h ) {
	add_filter( $mciera_h, function ( $v ) {
		if ( mciera_reglages()['esup_24m'] ) { return $v; }
		$v = null === $v || false === $v ? "ESUP Paris / ESUP Puteaux | sio1, sio2, sisr, slam | 24\n" : (string) $v;
		return implode( "\n", array_map( function ( $l ) { return preg_match( '/^\s*[^#].*\besup\b/i', $l ) ? '# (désactivé par MCIE Règles d\'accès) ' . $l : $l; }, preg_split( '/\r\n|\r|\n/', $v ) ) );
	}, 99 );
}

/* Le thème INFRAMCIE lit les mêmes listes */
add_filter( 'mcie_abo_illimites', function ( $l ) { return array_values( array_unique( array_merge( (array) $l, mciera_illimites() ) ) ); }, 99 );
/* Plus de comptes « 2 ans » côté thème non plus */
add_filter( 'mcie_abo_deux_ans', '__return_empty_array', 99 );

/* ======================================================================
 * Page Utilisateurs › Règles d'accès : aperçu, application
 * ==================================================================== */

add_action( 'admin_menu', function () {
	add_users_page( 'Règles d\'accès', 'Règles d\'accès', 'promote_users', 'mciera', 'mciera_page' );
} );

function mciera_comptes() {
	return get_users( array( 'meta_key' => 'mciel_dn', 'meta_compare' => 'EXISTS', 'number' => 2000, 'orderby' => 'login' ) );
}

function mciera_page() {
	$r = mciera_reglages();
	echo '<div class="wrap"><h1>Règles d\'accès des comptes</h1>';
	if ( isset( $_GET['ok'] ) ) { echo '<div class="notice notice-success"><p>' . esc_html( sprintf( '%d compte(s) mis à jour, %d ignoré(s).', (int) $_GET['ok'], (int) ( $_GET['ko'] ?? 0 ) ) ) . '</p></div>'; }
	$err = get_transient( 'mciera_err' );
	if ( $err ) { delete_transient( 'mciera_err' ); echo '<div class="notice notice-warning"><p>' . implode( '<br>', array_map( 'esc_html', (array) $err ) ) . '</p></div>'; }
	if ( ! function_exists( 'mciel_exp_appliquer' ) ) { echo '<div class="notice notice-error"><p>MCIE LDAP doit être actif.</p></div>'; }

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mciera_reglages">' . wp_nonce_field( 'mciera', '_wpnonce', true, false ) . '<table class="form-table">';
	echo '<tr><th>Sans expiration</th><td><strong>' . esc_html( implode( ', ', mciera_illimites_fixes() ) ) . '</strong> (toujours)<br><input class="regular-text" name="illimites" value="' . esc_attr( $r['illimites'] ) . '"><p class="description">Autres identifiants éventuels, séparés par des virgules.</p></td></tr>';
	echo '<tr><th>Tous les autres comptes (essai)</th><td><input type="number" min="1" max="365" name="jours" value="' . (int) $r['jours'] . '"> jours, comptés à partir de l\'application de la règle</td></tr>';
	echo '<tr><th>Nouveaux comptes</th><td><label><input type="checkbox" name="auto" value="1"' . checked( $r['auto'], 1, false ) . '> Appliquer la règle automatiquement à la création du compte</label></td></tr>';
	echo '</table><p><button class="button button-primary">Enregistrer les règles</button></p></form>';

	$voir_off = ! empty( $_GET['expires'] );
	echo '<h2>Aperçu</h2><p>Rien n\'est modifié tant que vous ne cliquez pas sur « Appliquer ». Les administrateurs du site et les membres des groupes protégés sont ignorés par MCIE LDAP. ' . ( $voir_off ? '<a href="' . esc_url( admin_url( 'users.php?page=mciera' ) ) . '">Masquer les comptes déjà expirés</a>' : '<a href="' . esc_url( admin_url( 'users.php?page=mciera&expires=1' ) ) . '">Afficher aussi les comptes déjà expirés</a> (ils seraient réactivés)' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Appliquer ces dates d\\\'expiration dans l\\\'annuaire pour les comptes cochés ?\')"><input type="hidden" name="action" value="mciera_appliquer">' . wp_nonce_field( 'mciera', '_wpnonce', true, false );
	echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" onclick="document.querySelectorAll(\'.mciera-cb\').forEach(c=>c.checked=this.checked)"></td><th>Compte</th><th>Établissement</th><th>Règle</th><th>Expiration actuelle</th><th>Expiration après application</th></tr></thead><tbody>';
	foreach ( mciera_comptes() as $u ) {
		$off = (bool) get_user_meta( $u->ID, 'mciel_expire_desactive', true );
		if ( $off && ! $voir_off ) { continue; }
		list( $type, $lib, $fin ) = mciera_regle( $u->ID );
		$act = (int) get_user_meta( $u->ID, 'mciel_expire_le', true );
		$adm = user_can( $u->ID, 'promote_users' );
		$cible = null === $fin ? '<span class="description">inchangée</span>' : ( $fin ? esc_html( wp_date( 'd/m/Y', $fin ) ) : '<strong>jamais</strong>' );
		$diff = null !== $fin && ( $fin ? abs( $fin - $act ) > DAY_IN_SECONDS : $act );
		echo '<tr><th class="check-column">' . ( $adm || null === $fin ? '' : '<input type="checkbox" class="mciera-cb" name="ids[]" value="' . (int) $u->ID . '"' . checked( $diff, true, false ) . '>' ) . '</th><td><strong>' . esc_html( $u->user_login ) . '</strong><br><span class="description">' . esc_html( $u->display_name ) . '</span></td><td>' . esc_html( (string) get_user_meta( $u->ID, 'mcie_etablissement', true ) ) . '</td><td>' . esc_html( $lib ) . ( $adm ? ' <span class="description">(administrateur : non modifiable ici)</span>' : '' ) . '</td><td>' . ( $off ? 'Expiré / désactivé' : ( $act ? esc_html( wp_date( 'd/m/Y', $act ) ) : 'jamais' ) ) . '</td><td>' . $cible . ( $diff ? ' <span style="color:#b26200">●</span>' : '' ) . '</td></tr>';
	}
	echo '</tbody></table><p><button class="button button-primary">Appliquer aux comptes cochés</button> <span class="description">● = la date change.</span></p></form></div>';
}

add_action( 'admin_post_mciera_reglages', function () {
	check_admin_referer( 'mciera' );
	if ( ! current_user_can( 'promote_users' ) ) { wp_die( '', 403 ); }
	$p = wp_unslash( $_POST );
	update_option( 'mciera', array(
		'illimites' => sanitize_text_field( $p['illimites'] ?? '' ),
		'jours'     => max( 1, min( 365, (int) ( $p['jours'] ?? 15 ) ) ),
		'auto'      => empty( $p['auto'] ) ? 0 : 1,
		'esup_24m'  => 0,
	), false );
	wp_safe_redirect( admin_url( 'users.php?page=mciera' ) );
	exit;
} );

add_action( 'admin_post_mciera_appliquer', function () {
	check_admin_referer( 'mciera' );
	if ( ! current_user_can( 'promote_users' ) ) { wp_die( '', 403 ); }
	@set_time_limit( 300 ); // phpcs:ignore
	$ok = 0; $ko = 0; $err = array();
	foreach ( array_map( 'intval', (array) ( $_POST['ids'] ?? array() ) ) as $uid ) {
		$e = mciera_appliquer( $uid );
		if ( '' === $e ) { $ok++; } else { $ko++; $err[] = get_userdata( $uid )->user_login . ' : ' . $e; }
	}
	update_option( 'mciera_lance', time(), false );
	if ( $err ) { set_transient( 'mciera_err', array_slice( $err, 0, 30 ), 300 ); }
	wp_safe_redirect( admin_url( 'users.php?page=mciera&ok=' . $ok . '&ko=' . $ko ) );
	exit;
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $l ) { array_unshift( $l, '<a href="' . esc_url( admin_url( 'users.php?page=mciera' ) ) . '">Règles et aperçu</a>' ); return $l; } );

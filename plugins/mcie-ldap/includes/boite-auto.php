<?php
/**
 * 1.40.0 — Boîte mail créée automatiquement pour chaque nouveau compte.
 *
 * Dès qu'un compte est créé (inscription sur le site, « Nouveau compte » ou « Créer plusieurs comptes »
 * dans Comptes et applications, première connexion d'un compte de l'annuaire, wp-admin › Utilisateurs),
 * sa boîte mail est créée sur MCIE Mail Server, au domaine inframcie.fr, et liée au compte :
 *  - adresse prenom.nom@inframcie.fr (identifiant du compte), écrite dans l'attribut mail2 de l'annuaire ;
 *  - mot de passe : celui du compte (annuaire LDAP du Synology = site = applications = messagerie) ;
 *  - une boîte qui existe déjà à cette adresse et n'appartient à personne est liée et activée.
 * La création se fait à la fin de la requête (le compte est alors complètement relié à l'annuaire).
 * Si le serveur de messagerie ne répond pas, une nouvelle tentative a lieu dans l'heure (7 jours au plus).
 *
 * Réglages : option mciel_boite_auto (1 = activé, par défaut ; 0 = désactivé),
 * filtre mciel_boite_auto_domaine (domaine, par défaut inframcie.fr).
 * La boîte est créée par l'extension MCIE Webmail (base « mailserver » de MCIE Mail Server).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Création automatique activée ? */
function mciel_boite_auto_on() {
	return '0' !== (string) get_option( 'mciel_boite_auto', '1' ) && (bool) apply_filters( 'mciel_boite_auto', true );
}

/** Domaine des boîtes créées automatiquement */
function mciel_boite_auto_domaine() {
	return strtolower( (string) apply_filters( 'mciel_boite_auto_domaine', 'inframcie.fr' ) );
}

/** Comptes à traiter à la fin de la requête */
function mciel_boite_auto_file( $user_id = 0 ) {
	static $file = array();
	if ( $user_id ) { $file[ (int) $user_id ] = true; }
	return array_keys( $file );
}

/**
 * Crée (ou relie et active) la boîte mail du compte. Retourne l'adresse, '' si rien à faire, ou WP_Error.
 * L'état est gardé dans les métas mciel_boite_auto (adresse) et mciel_boite_auto_err (dernière erreur).
 */
function mciel_boite_auto_creer( $user_id ) {
	$wp = get_userdata( (int) $user_id );
	if ( ! $wp || ! mciel_boite_auto_on() || ! function_exists( 'mciel_lot_boite' ) ) { return ''; }
	if ( '' !== (string) get_user_meta( $wp->ID, 'mciel_boite_auto', true ) ) { return ''; } /* déjà fait */
	$lie = function_exists( 'mciel_is_linked' ) ? mciel_is_linked( $wp->ID ) : '' !== (string) get_user_meta( $wp->ID, 'mciel_dn', true );
	if ( ! $lie ) {
		/* Compte local du site, sans entrée dans l'annuaire : pas de mot de passe commun possible */
		update_user_meta( $wp->ID, 'mciel_boite_auto_err', 'compte non relié à l\'annuaire LDAP : boîte non créée' );
		return new WP_Error( 'mciel_boite', 'compte non relié à l\'annuaire LDAP' );
	}
	if ( ! function_exists( 'mciel_lot_mail_dispo' ) || ! mciel_lot_mail_dispo() ) {
		update_user_meta( $wp->ID, 'mciel_boite_auto_err', 'serveur de messagerie injoignable ou MCIE Webmail inactif (nouvel essai dans l\'heure)' );
		return new WP_Error( 'mciel_boite', 'serveur de messagerie indisponible' );
	}
	$dom = mciel_boite_auto_domaine();
	if ( function_exists( 'mciel_lot_domaines' ) && ! in_array( $dom, mciel_lot_domaines(), true ) ) {
		update_user_meta( $wp->ID, 'mciel_boite_auto_err', 'domaine ' . $dom . ' absent ou inactif dans MCIE Mail Server' );
		return new WP_Error( 'mciel_boite', 'domaine ' . $dom . ' inactif' );
	}
	$r = mciel_lot_boite( $wp, $dom, 'ldap' );
	if ( is_wp_error( $r ) ) {
		update_user_meta( $wp->ID, 'mciel_boite_auto_err', $r->get_error_message() );
		error_log( 'MCIE LDAP (boîte automatique) ' . $wp->user_login . ' : ' . $r->get_error_message() ); // phpcs:ignore
		return $r;
	}
	$email = 'existe' === $r ? '' : (string) $r['email'];
	if ( '' === $email && function_exists( 'mwm_user_boxes_for_wp' ) ) { $b = mwm_user_boxes_for_wp( $wp->ID, false ); $email = $b ? (string) $b[0]['email'] : 'existante'; }
	update_user_meta( $wp->ID, 'mciel_boite_auto', $email ? $email : 'existante' );
	delete_user_meta( $wp->ID, 'mciel_boite_auto_err' );
	if ( is_array( $r ) && 'boîte créée' === ( $r['etat'] ?? '' ) && is_email( $email ) ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$web  = function_exists( 'mwm_webmail_url' ) ? mwm_webmail_url() : home_url( '/' );
		wp_mail( $wp->user_email, "[$site] Votre adresse e-mail $email est prête",
			sprintf( "Bonjour %s,\n\nVotre boîte mail %s a été créée sur le serveur de messagerie %s.\nMot de passe : le même que celui de votre compte %s (site, NAS et applications).\n\nMessagerie : %s\n\n-- \n%s\n",
				$wp->display_name, $email, $dom, $wp->user_login, $web, $site ) );
	}
	return $email;
}

/* Tout nouveau compte du site, quelle que soit sa provenance */
add_action( 'user_register', function ( $user_id ) {
	if ( mciel_boite_auto_on() ) { mciel_boite_auto_file( $user_id ); }
}, 99 );
/* Compte créé dans l'annuaire par l'inscription ou Comptes et applications (compte du site relié) */
add_action( 'mciel_account_created', function ( $uid ) {
	if ( ! mciel_boite_auto_on() ) { return; }
	$u = get_user_by( 'login', (string) $uid );
	if ( $u ) { mciel_boite_auto_file( $u->ID ); }
}, 99 );

/* Fin de la requête : le compte est relié à l'annuaire (mciel_dn) ; la redirection éventuelle est déjà partie */
add_action( 'shutdown', function () {
	$ids = mciel_boite_auto_file();
	if ( ! $ids ) { return; }
	foreach ( $ids as $id ) { mciel_boite_auto_creer( $id ); }
}, 5 );

/* Rattrapage horaire : comptes créés depuis 7 jours sans boîte (serveur de messagerie injoignable au moment de la création) */
function mciel_boite_auto_rattrapage() {
	if ( ! mciel_boite_auto_on() || ! function_exists( 'mciel_lot_mail_dispo' ) || ! mciel_lot_mail_dispo() ) { return; }
	$users = get_users( array(
		'number'     => 50,
		'fields'     => 'ID',
		'date_query' => array( array( 'after' => gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ), 'column' => 'user_registered', 'inclusive' => true ) ),
		'meta_query' => array( array( 'key' => 'mciel_boite_auto', 'compare' => 'NOT EXISTS' ) ),
	) );
	foreach ( $users as $id ) { mciel_boite_auto_creer( (int) $id ); }
}
add_action( 'mciel_essais_fin', 'mciel_boite_auto_rattrapage', 30 ); /* même tâche horaire que les fins d'essai */

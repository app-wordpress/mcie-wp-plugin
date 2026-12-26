<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Attributs LDAP qui portent l'adresse de la boîte : réglage « Attribut LDAP de l'adresse » + attribut de la connexion unique (mail2 par défaut) */
function mwm_ldap_mail_attrs() {
	$a = array( strtolower( trim( (string) mwm_opt( 'ldap_mail_attr' ) ) ) ?: 'mail2' );
	if ( function_exists( 'mwm_sso_attr' ) ) { $a[] = mwm_sso_attr(); }
	/* 1.3.8 : jamais les attributs d'identité du compte (adresse d'inscription, identifiant, mot de passe…) */
	$a = array_diff( array_unique( array_filter( $a ) ), array( 'mail', 'uid', 'cn', 'sn', 'userpassword', 'givenname', 'displayname', 'objectclass', 'uidnumber', 'gidnumber', 'homedirectory', 'loginshell' ) );
	return $a ? array_values( $a ) : array( 'mail2' );
}
/** 1.3.8 : comptes que l'extension ne modifie jamais dans l'annuaire (gérés uniquement sur le NAS Synology) */
function mwm_ldap_protege( $wp_id ) {
	$u = get_userdata( (int) $wp_id );
	if ( ! $u ) { return true; }
	$liste = array_map( 'strtolower', (array) apply_filters( 'mwm_ldap_comptes_proteges', array( 'serge.martins' ) ) );
	if ( in_array( strtolower( $u->user_login ), $liste, true ) ) { return true; }
	$dn = strtolower( (string) get_user_meta( $u->ID, 'mciel_dn', true ) );
	return function_exists( 'mciel_dn' ) && '' !== $dn && strtolower( (string) mciel_dn( 'admin_dn' ) ) === $dn;
}
/**
 * 1.3.7 — Écrit l'adresse de la boîte dans l'annuaire LDAP (mail2) du compte lié, puis la relit pour vérifier.
 * Appelée à chaque création, modification, liaison ou réactivation de boîte (le réglage « Écrire l'adresse dans
 * l'annuaire » n'est plus nécessaire pour ces opérations : $force). true | null (compte hors annuaire) | WP_Error
 */
function mwm_ldap_set_mail( $wp_id, $email, $force = true ) {
	if ( ( ! $force && ! mwm_opt( 'ldap_sync' ) ) || ! function_exists( 'mciel_connect' ) || ! function_exists( 'ldap_mod_replace' ) ) { return null; }
	$dn = (string) get_user_meta( $wp_id, 'mciel_dn', true );
	if ( '' === $dn ) { return null; }
	/* 1.4.0 : compte protégé — seul mail2 peut être écrit, et seulement par un administrateur du site (bouton de test, enregistrement d'une boîte) */
	if ( mwm_ldap_protege( $wp_id ) && ! current_user_can( 'manage_options' ) ) { return new WP_Error( 'mwm_ldap', 'compte protégé : l\'annuaire n\'est pas modifié pour ce compte (à régler sur le NAS Synology, attribut ' . implode( '/', mwm_ldap_mail_attrs() ) . ').' ); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return $conn; }
	$email = strtolower( trim( (string) $email ) );
	/* 1.4.9 : la classe mcieMailCompte doit être ajoutée AVANT (ou en même temps que) mail2 / mcieMailEtat, sinon le
	   LDAP Server Synology refuse l'écriture (« Object class violation ») sur les comptes qui ne l'ont pas encore
	   (ex. newsletter, noreply). Ajout atomique : objectClass + mail2 + mcieMailEtat en une seule modification. */
	if ( in_array( 'mail2', mwm_ldap_mail_attrs(), true ) ) {
		$r0  = @ldap_read( $conn, $dn, '(objectClass=*)', array( 'objectclass', 'mail2', 'mciemailetat' ) ); // phpcs:ignore
		$e0  = $r0 ? ldap_get_entries( $conn, $r0 ) : array();
		$oc0 = array_map( 'strtolower', array_slice( (array) ( $e0[0]['objectclass'] ?? array() ), 1 ) );
		if ( ! in_array( 'mciemailcompte', $oc0, true ) ) {
			$add = array( 'objectClass' => array( 'mcieMailCompte' ) );
			if ( empty( $e0[0]['mail2'] ) ) { $add['mail2'] = array( $email ); }
			if ( empty( $e0[0]['mciemailetat'] ) ) { $add['mcieMailEtat'] = array( 'actif' ); }
			if ( ! @ldap_mod_add( $conn, $dn, $add ) ) { // phpcs:ignore
				$e = ldap_error( $conn ); ldap_close( $conn );
				return new WP_Error( 'mwm_ldap', 'ajout de la classe mcieMailCompte refusé sur ' . $dn . ' (' . $e . ').' . ( false !== stripos( $e, 'undefined' ) || false !== stripos( $e, 'objectclass' ) && false !== stripos( $e, 'invalid' ) ? ' Le schéma MCIE (mcieMailCompte / mail2 / mcieMailEtat) n\'est pas installé sur le LDAP Server Synology.' : ' Le compte d\'administration LDAP doit pouvoir modifier cet utilisateur.' ) );
			}
		}
	}
	foreach ( mwm_ldap_mail_attrs() as $attr ) {
		if ( ! @ldap_mod_replace( $conn, $dn, array( $attr => array( $email ) ) ) ) { // phpcs:ignore
			$e = ldap_error( $conn ); ldap_close( $conn );
			$schema = false !== stripos( $e, 'undefined' );
			return new WP_Error( 'mwm_ldap', 'écriture de « ' . $attr . ' » refusée (' . $e . ').' . ( $schema ? ' L\'attribut n\'existe pas dans le schéma du LDAP Server Synology : installez le schéma MCIE (mail2 / mcieMailEtat).' : ( false !== stripos( $e, 'object class' ) ? ' La classe mcieMailCompte manque sur ce compte et n\'a pas pu être ajoutée.' : ' Le compte d\'administration LDAP doit pouvoir modifier les utilisateurs.' ) ) );
		}
		$r = @ldap_read( $conn, $dn, '(objectClass=*)', array( $attr ) ); // phpcs:ignore
		$v = $r ? ldap_get_entries( $conn, $r ) : array();
		if ( strtolower( (string) ( $v[0][ $attr ][0] ?? '' ) ) !== $email ) { ldap_close( $conn ); return new WP_Error( 'mwm_ldap', '« ' . $attr . ' » écrit mais relu différent sur ' . $dn . '.' ); }
	}
	/* 1.4.6 : schéma MCIE — Dovecot ne trouve la boîte que si le compte a la classe mcieMailCompte et mcieMailEtat=actif
	   (MCIE Mail Server 2.5.3 : plus de « Première connexion », la boîte est active avec le mot de passe du compte) */
	if ( in_array( 'mail2', mwm_ldap_mail_attrs(), true ) ) {
		$r  = @ldap_read( $conn, $dn, '(objectClass=*)', array( 'objectclass', 'mciemailetat' ) ); // phpcs:ignore
		$en = $r ? ldap_get_entries( $conn, $r ) : array();
		$oc = array_map( 'strtolower', array_slice( (array) ( $en[0]['objectclass'] ?? array() ), 1 ) );
		if ( ! in_array( 'mciemailcompte', $oc, true ) ) { @ldap_mod_add( $conn, $dn, array( 'objectClass' => array( 'mcieMailCompte' ) ) ); } // phpcs:ignore
		$et = strtolower( (string) ( $en[0]['mciemailetat'][0] ?? '' ) );
		if ( 'actif' !== $et && 'suspendu' !== $et ) { @ldap_mod_replace( $conn, $dn, array( 'mcieMailEtat' => array( 'actif' ) ) ); } // phpcs:ignore
	}
	ldap_close( $conn );
	delete_transient( 'mwm_sso_mail_' . (int) $wp_id );
	mwm_log( 'annuaire mis à jour', implode( '/', mwm_ldap_mail_attrs() ) . ' = ' . $email . ' (' . $dn . ')' );
	return true;
}
/** Retire l'attribut mail s'il vaut encore l'adresse supprimée */
function mwm_ldap_clear_mail( $wp_id, $email ) {
	if ( ! function_exists( 'mciel_connect' ) || ! function_exists( 'ldap_mod_del' ) || mwm_ldap_protege( $wp_id ) ) { return null; }
	$dn = (string) get_user_meta( $wp_id, 'mciel_dn', true );
	if ( '' === $dn ) { return null; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return $conn; }
	$ok = true;
	foreach ( mwm_ldap_mail_attrs() as $attr ) { $ok = @ldap_mod_del( $conn, $dn, array( $attr => array( $email ) ) ) && $ok; } // phpcs:ignore
	ldap_close( $conn );
	delete_transient( 'mwm_sso_mail_' . (int) $wp_id );
	return (bool) $ok;
}
function mwm_ldap_available() { return function_exists( 'mciel_connect' ) && function_exists( 'ldap_connect' ); }

/** Comptes WordPress proposables pour une liaison */
function mwm_wp_candidates( $q = '' ) {
	$args = array( 'number' => 30, 'orderby' => 'display_name', 'fields' => array( 'ID', 'user_login', 'display_name', 'user_email' ) );
	if ( '' !== $q ) { $args['search'] = '*' . $q . '*'; $args['search_columns'] = array( 'user_login', 'display_name', 'user_email' ); }
	$out = array();
	foreach ( get_users( $args ) as $u ) {
		$out[] = array( 'id' => (int) $u->ID, 'login' => $u->user_login, 'name' => $u->display_name, 'email' => $u->user_email, 'ldap' => function_exists( 'mciel_is_linked' ) ? ( mciel_is_linked( $u->ID ) ? 1 : 0 ) : 0, 'box' => (string) get_user_meta( $u->ID, 'mwm_email', true ) );
	}
	return $out;
}

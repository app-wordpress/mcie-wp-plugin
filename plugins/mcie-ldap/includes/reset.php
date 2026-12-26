<?php
/**
 * MCIE LDAP – « Mot de passe oublié » pour les comptes du serveur LDAP du Synology.
 *
 * Le parcours standard de WordPress (lien envoyé par e-mail, nouveau mot de passe) est conservé ;
 * au moment de valider, le nouveau mot de passe est écrit dans l'annuaire avec le compte
 * d'administration ({SSHA}, empreinte NT si le compte a l'accès SMB, shadowLastChange).
 * Si l'annuaire refuse, rien n'est changé et l'erreur s'affiche. Le mot de passe WordPress local
 * reste aléatoire : seul l'annuaire fait foi.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** L'extension peut-elle écrire les mots de passe dans l'annuaire ? */
function mciel_can_write_password() {
	return mciel_available() && mciel_is_syno() && '' !== mciel_dn( 'admin_dn' ) && '' !== mciel_admin_pass();
}

/** Écrit le mot de passe d'un compte relié. true ou WP_Error. */
function mciel_ldap_set_password( $user, $pass ) {
	$dn   = (string) get_user_meta( $user->ID, 'mciel_dn', true );
	$base = mciel_base();
	if ( '' === $dn || strtolower( substr( $dn, -strlen( $base ) ) ) !== strtolower( $base ) ) {
		return new WP_Error( 'mciel_dn', 'Compte de l\'annuaire introuvable : contactez le support.' );
	}
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) {
		error_log( 'MCIE LDAP (mot de passe) : ' . $conn->get_error_message() ); // phpcs:ignore
		return new WP_Error( 'mciel_indispo', 'Le serveur de comptes est momentanément indisponible : réessayez plus tard.' );
	}
	$oc = array();
	$sr = @ldap_read( $conn, $dn, '(objectClass=*)', array( 'objectclass' ) ); // phpcs:ignore
	if ( ! $sr || ! ldap_count_entries( $conn, $sr ) ) {
		ldap_unbind( $conn );
		return new WP_Error( 'mciel_dn', 'Compte de l\'annuaire introuvable : contactez le support.' );
	}
	$e = ldap_get_entries( $conn, $sr );
	for ( $i = 0; $i < (int) ( $e[0]['objectclass']['count'] ?? 0 ); $i++ ) { $oc[] = strtolower( $e[0]['objectclass'][ $i ] ); }
	$mods = array( 'userPassword' => mciel_ssha( (string) $pass ) );
	if ( in_array( 'shadowaccount', $oc, true ) ) { $mods['shadowLastChange'] = (string) floor( time() / 86400 ); }
	if ( in_array( 'sambasamaccount', $oc, true ) ) {
		$nt = mciel_nt_hash( (string) $pass );
		if ( $nt ) { $mods['sambaNTPassword'] = $nt; $mods['sambaPwdLastSet'] = (string) time(); }
	}
	$ok = @ldap_mod_replace( $conn, $dn, $mods ); // phpcs:ignore
	if ( ! $ok ) { error_log( 'MCIE LDAP (mot de passe) : ' . $dn . ' : ' . ldap_error( $conn ) ); } // phpcs:ignore
	ldap_unbind( $conn );
	return $ok ? true : new WP_Error( 'mciel_ecriture', 'Le nouveau mot de passe n\'a pas pu être enregistré dans l\'annuaire. Contactez le support.' );
}

/* Validation du formulaire « Nouveau mot de passe » (avant que WordPress ne l'applique) */
add_action( 'validate_password_reset', function ( $errors, $user ) {
	if ( empty( $_POST['pass1'] ) || ! $user instanceof WP_User || $errors->has_errors() ) { return; } // phpcs:ignore
	if ( ! mciel_is_linked( $user->ID ) || ! mciel_can_write_password() ) { return; }
	$pass = (string) wp_unslash( $_POST['pass1'] ); // phpcs:ignore
	if ( isset( $_POST['pass2'] ) && $pass !== (string) wp_unslash( $_POST['pass2'] ) ) { return; } // phpcs:ignore -- WordPress signale l'écart
	$chk = mciel_check_password( $pass, $user->user_login, array( 'prenom' => $user->first_name, 'nom' => $user->last_name ) );
	if ( is_wp_error( $chk ) ) { $errors->add( 'mciel_mdp', $chk->get_error_message() ); return; }
	$res = mciel_ldap_set_password( $user, $pass );
	if ( is_wp_error( $res ) ) { $errors->add( $res->get_error_code(), $res->get_error_message() ); return; }
	$GLOBALS['mciel_ldap_reset'] = (int) $user->ID;
}, 10, 2 );

/* Après la réinitialisation : le mot de passe WordPress local redevient aléatoire (l'annuaire fait foi) */
add_action( 'after_password_reset', function ( $user ) {
	if ( ! empty( $GLOBALS['mciel_ldap_reset'] ) && (int) $GLOBALS['mciel_ldap_reset'] === (int) $user->ID ) {
		wp_set_password( wp_generate_password( 32, true, true ), $user->ID );
		update_user_meta( $user->ID, 'mciel_mdp_change', time() );
	}
} );

/* Texte d'aide sur les écrans « Mot de passe oublié » et « Nouveau mot de passe » */
add_filter( 'login_message', function ( $msg ) {
	$a = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore
	if ( ! mciel_can_write_password() ) { return $msg; }
	if ( 'lostpassword' === $a ) {
		return $msg . '<p class="message">Indiquez votre identifiant (ex. <code>prenom.nom</code>) ou votre adresse e-mail : vous recevrez un lien pour choisir un nouveau mot de passe. Il servira pour le site et pour les applications Synology.</p>';
	}
	if ( 'rp' === $a || 'resetpass' === $a ) {
		return $msg . '<p class="message">' . esc_html( apply_filters( 'mcie_signup_password_rules', '' ) ) . ' Le nouveau mot de passe vaut aussi pour les applications Synology.</p>';
	}
	return $msg;
}, 20 );

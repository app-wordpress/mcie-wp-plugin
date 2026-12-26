<?php
/**
 * MCIE LDAP – politique des mots de passe, identique à celle du LDAP Server du Synology.
 *
 * Règles (Réglages > Annuaire LDAP > Politique des mots de passe), reprises de DSM :
 *   longueur minimale, majuscules ET minuscules, chiffres, caractères spéciaux,
 *   exclure le nom d'utilisateur (identifiant, prénom, nom).
 * « Lire la politique du Synology » récupère ce que l'annuaire publie (pwdPolicy : pwdMinLength…,
 * attributs de cn=synoconf) ; la longueur minimale lue est appliquée automatiquement.
 * La politique s'applique partout : inscription, mot de passe oublié, fiche du compte,
 * Comptes > Ajouter — pour les comptes de l'annuaire, et aussi pour les comptes locaux (option).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Politique effective */
function mciel_policy() {
	$read = (array) get_option( 'mciel_politique_lue', array() );
	$min  = max( 6, (int) mciel_opt( 'mdp_min' ), (int) ( $read['min'] ?? 0 ) );
	return array(
		'min'     => $min,
		'case'    => (bool) mciel_opt( 'mdp_maj' ),
		'digit'   => (bool) mciel_opt( 'mdp_chiffre' ),
		'special' => (bool) mciel_opt( 'mdp_special' ),
		'name'    => (bool) mciel_opt( 'mdp_nom' ),
	);
}

/** Règles en clair (une par élément) */
function mciel_policy_rules() {
	$p = mciel_policy();
	$r = array( 'min' => sprintf( 'Au moins %d caractères', $p['min'] ) );
	if ( $p['case'] ) { $r['case'] = 'Des majuscules et des minuscules'; }
	if ( $p['digit'] ) { $r['digit'] = 'Au moins un chiffre'; }
	if ( $p['special'] ) { $r['special'] = 'Au moins un caractère spécial (ex. ! ? # @ % & * - _)'; }
	if ( $p['name'] ) { $r['name'] = 'Ne contient ni votre identifiant, ni votre prénom, ni votre nom'; }
	return $r;
}

/* Le thème INFRAMCIE affiche ces règles (inscription, mot de passe oublié) avec une vérification en direct */
add_filter( 'mcie_password_policy', function () { return array( 'policy' => mciel_policy(), 'rules' => mciel_policy_rules() ); } );
add_filter( 'mcie_signup_password_rules', function () { return implode( ' · ', mciel_policy_rules() ) . '.'; }, 20 );

/** Vérifie un mot de passe ; true ou WP_Error listant toutes les règles non respectées */
function mciel_policy_check( $pass, $words = array() ) {
	$p   = mciel_policy();
	$bad = array();
	if ( mb_strlen( $pass ) < $p['min'] ) { $bad[] = sprintf( 'au moins %d caractères', $p['min'] ); }
	if ( $p['case'] && ( ! preg_match( '/\p{Ll}/u', $pass ) || ! preg_match( '/\p{Lu}/u', $pass ) ) ) { $bad[] = 'des majuscules et des minuscules'; }
	if ( $p['digit'] && ! preg_match( '/\d/', $pass ) ) { $bad[] = 'au moins un chiffre'; }
	if ( $p['special'] && ! preg_match( '/[^\p{L}\p{N}]/u', $pass ) ) { $bad[] = 'au moins un caractère spécial'; }
	if ( $p['name'] ) {
		$low = mb_strtolower( $pass );
		foreach ( (array) $words as $w ) {
			foreach ( preg_split( '/[\s.\-_]+/u', mb_strtolower( trim( (string) $w ) ), -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
				if ( mb_strlen( $part ) >= 3 && false !== mb_strpos( $low, $part ) ) { $bad[] = 'ni votre identifiant, ni votre prénom, ni votre nom'; break 2; }
			}
		}
	}
	if ( $bad ) { return new WP_Error( 'mciel_mdp', 'Le mot de passe ne respecte pas la politique : il faut ' . implode( ', ', $bad ) . '.' ); }
	if ( preg_match( '/^(azerty|qwerty|password|motdepasse|123456|martins|inframcie)/i', $pass ) ) { return new WP_Error( 'mciel_mdp', 'Ce mot de passe est trop courant : choisissez-en un autre.' ); }
	return true;
}

/* ------------------------------------------------------------------ */
/* Lecture de la politique publiée par le Synology                     */
/* ------------------------------------------------------------------ */
function mciel_read_policy() {
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array( false, array( $conn->get_error_message() ) ); }
	$lines = array();
	$found = array();
	/* 1. Politique OpenLDAP (ppolicy) : ou=pwpolicies,… */
	$sr = @ldap_search( $conn, mciel_base(), '(objectClass=pwdPolicy)', array( 'pwdminlength', 'pwdmaxage', 'pwdinhistory', 'pwdmaxfailure', 'pwdlockoutduration', 'pwdcheckquality', 'pwdexpirewarning' ) ); // phpcs:ignore
	if ( $sr ) {
		$e = ldap_get_entries( $conn, $sr );
		for ( $i = 0; $i < (int) $e['count']; $i++ ) {
			$lines[] = 'Politique trouvée : ' . $e[ $i ]['dn'];
			foreach ( array( 'pwdminlength' => 'Longueur minimale', 'pwdmaxage' => 'Durée de validité (s)', 'pwdinhistory' => 'Historique', 'pwdmaxfailure' => 'Échecs avant verrouillage', 'pwdlockoutduration' => 'Durée du verrouillage (s)', 'pwdexpirewarning' => 'Avertissement d\'expiration (s)' ) as $a => $l ) {
				if ( isset( $e[ $i ][ $a ][0] ) ) { $lines[] = '  ' . $l . ' : ' . $e[ $i ][ $a ][0]; $found[ $a ] = (int) $e[ $i ][ $a ][0]; }
			}
		}
	}
	/* 2. Réglages propres au Synology (cn=synoconf) : attributs liés aux mots de passe */
	$sr = @ldap_search( $conn, 'cn=synoconf,' . mciel_base(), '(objectClass=*)', array( '*' ) ); // phpcs:ignore
	if ( $sr ) {
		$e = ldap_get_entries( $conn, $sr );
		for ( $i = 0; $i < (int) $e['count']; $i++ ) {
			for ( $j = 0; $j < (int) ( $e[ $i ]['count'] ?? 0 ); $j++ ) {
				$a = $e[ $i ][ $j ];
				if ( ! preg_match( '/pass|pwd|strength|complex|length/i', $a ) ) { continue; }
				$v = array();
				for ( $k = 0; $k < (int) ( $e[ $i ][ $a ]['count'] ?? 0 ); $k++ ) { $v[] = $e[ $i ][ $a ][ $k ]; }
				$lines[] = 'Synology (' . $e[ $i ]['dn'] . ') ' . $a . ' = ' . implode( ', ', $v );
				if ( preg_match( '/min.*len|len.*min/i', $a ) && is_numeric( $v[0] ?? '' ) ) { $found['pwdminlength'] = max( (int) ( $found['pwdminlength'] ?? 0 ), (int) $v[0] ); }
			}
		}
	}
	ldap_unbind( $conn );
	$save = array( 'le' => time() );
	if ( ! empty( $found['pwdminlength'] ) ) { $save['min'] = (int) $found['pwdminlength']; }
	update_option( 'mciel_politique_lue', $save, false );
	if ( ! $lines ) {
		$lines[] = 'Le Synology ne publie pas sa politique dans l\'annuaire : reportez-la à la main ci-dessous (cases identiques à DSM > LDAP Server > Politique de mot de passe).';
	} elseif ( ! empty( $save['min'] ) ) {
		$lines[] = 'Longueur minimale appliquée sur le site : ' . mciel_policy()['min'] . ' caractères.';
	}
	return array( true, $lines );
}

/* ------------------------------------------------------------------ */
/* Application aux comptes locaux WordPress (option)                   */
/* ------------------------------------------------------------------ */
add_action( 'user_profile_update_errors', function ( $errors, $update, $user ) {
	if ( ! mciel_opt( 'politique_tous' ) || empty( $user->user_pass ) || $errors->has_errors() ) { return; }
	if ( $update && ! empty( $user->ID ) && mciel_is_linked( $user->ID ) ) { return; } /* comptes de l'annuaire : déjà contrôlés */
	if ( ! $update && ! empty( $_POST['mciel_creer_ldap'] ) ) { return; } // phpcs:ignore -- contrôlé par la création LDAP
	$c = mciel_policy_check( (string) $user->user_pass, array( $user->user_login ?? '', $user->first_name ?? '', $user->last_name ?? '' ) );
	if ( is_wp_error( $c ) ) { $errors->add( 'mciel_mdp', $c->get_error_message() ); }
}, 15, 3 );

add_action( 'validate_password_reset', function ( $errors, $user ) {
	if ( ! mciel_opt( 'politique_tous' ) || empty( $_POST['pass1'] ) || ! $user instanceof WP_User || $errors->has_errors() || mciel_is_linked( $user->ID ) ) { return; } // phpcs:ignore
	$c = mciel_policy_check( (string) wp_unslash( $_POST['pass1'] ), array( $user->user_login, $user->first_name, $user->last_name ) ); // phpcs:ignore
	if ( is_wp_error( $c ) ) { $errors->add( 'mciel_mdp', $c->get_error_message() ); }
}, 5, 2 );

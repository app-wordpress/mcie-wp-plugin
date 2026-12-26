<?php
/**
 * MCIE LDAP – connexion WordPress par Active Directory.
 *
 * Règles :
 * - un compte local qui réussit avec son mot de passe WordPress reste accepté (ex. : admin de secours) ;
 * - un compte AD est créé (ou mis à jour) à la connexion, lié par son objectGUID ;
 * - un compte WordPress existant du même nom n'est relié à l'AD que si l'option l'autorise ;
 * - le rôle suit les groupes AD à chaque connexion ; un administrateur n'est jamais rétrogradé.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciel_is_linked( $user_id ) {
	return '' !== (string) get_user_meta( $user_id, 'mciel_guid', true ) || '' !== (string) get_user_meta( $user_id, 'mciel_dn', true );
}

/** Utilisateur WordPress déjà relié à ce GUID */
function mciel_user_by_guid( $guid ) {
	if ( '' === $guid ) { return null; }
	$u = get_users( array( 'meta_key' => 'mciel_guid', 'meta_value' => $guid, 'number' => 1 ) ); // phpcs:ignore
	return $u ? $u[0] : null;
}

add_filter( 'authenticate', 'mciel_authenticate', 30, 3 );
function mciel_authenticate( $user, $username, $password ) {
	if ( ! mciel_opt( 'actif' ) || $user instanceof WP_User ) { return $user; }
	if ( '' === (string) $username || '' === (string) $password ) { return $user; }

	/* Adresse e-mail : compte WordPress local (ex. : l'administrateur) = connexion locale uniquement ;
	   compte relié à l'annuaire = l'adresse sert d'identifiant (on retrouve l'identifiant du compte) */
	if ( is_email( $username ) ) {
		$bymail = get_user_by( 'email', $username );
		if ( $bymail ) {
			if ( ! mciel_is_linked( $bymail->ID ) ) { return $user; }
			$username = $bymail->user_login;
		}
	}

	$login = mciel_normalize_login( $username );
	if ( '' === $login || false !== strpos( $login, '@' ) ) { return $user; } /* adresse e-mail : compte local */

	/* Un compte local non relié portant le même identifiant : on ne le détourne pas */
	$local = get_user_by( 'login', $login );
	if ( $local && ! mciel_is_linked( $local->ID ) && ! mciel_opt( 'lier_existants' ) ) { return $user; }

	/* 1.35.0 : trop d'échecs récents (identifiant + adresse IP, ou adresse IP seule) → refus sans interroger l'annuaire */
	$attente = mciel_essais_bloque( $login );
	if ( $attente ) {
		return new WP_Error( 'mciel_trop', sprintf( '<strong>Erreur</strong> : trop d\'essais de connexion. Réessayez dans %d minute(s).', max( 1, (int) ceil( $attente / 60 ) ) ) );
	}

	$res = mciel_check( $login, $password );
	if ( is_wp_error( $res ) && in_array( $res->get_error_code(), array( 'mciel_inconnu', 'mciel_mdp', 'mciel_invalide' ), true ) ) {
		mciel_essais_echec( $login );
	} elseif ( ! is_wp_error( $res ) ) {
		mciel_essais_reussite( $login );
	}
	if ( is_wp_error( $res ) ) {
		$code = $res->get_error_code();
		/* Fin d'essai ou d'abonnement : l'annuaire refuse le compte désactivé ; connexion limitée à la page de paiement */
		$payer = mciel_connexion_paiement( $login, $password, $code );
		if ( $payer ) { return $payer; }
		if ( in_array( $code, array( 'mciel_expire', 'mciel_changer', 'mciel_verrou', 'mciel_desactive', 'mciel_compte_expire', 'mciel_restreint', 'mciel_groupe' ), true ) ) {
			return $res;
		}
		if ( in_array( $code, array( 'mciel_ext', 'mciel_uri', 'mciel_tls', 'mciel_bind_cfg', 'mciel_bind' ), true ) ) {
			error_log( 'MCIE LDAP : ' . $res->get_error_message() ); // phpcs:ignore
			return new WP_Error( 'mciel_indispo', '<strong>Erreur</strong> : l\'annuaire est momentanément indisponible. Réessayez plus tard.' );
		}
		/* Identifiant inconnu ou mot de passe faux : même message dans les deux cas */
		return new WP_Error( 'mciel_invalide', '<strong>Erreur</strong> : identifiant ou mot de passe incorrect.' );
	}
	list( $entry, $role ) = $res;

	$guid = mciel_entry_guid( $entry );
	$sam  = mciel_entry_login( $entry );
	$wp   = mciel_user_by_guid( $guid );
	if ( ! $wp ) { $wp = get_user_by( 'login', $sam ); }

	$mail = mciel_first( $entry, 'mail' );
	if ( ! is_email( $mail ) ) { $mail = ''; }
	/* Prénom / nom : annuaire, sinon déduits du nom affiché ou de l'identifiant (serge.martins → Serge Martins) */
	$fn = mciel_first( $entry, 'givenname' );
	$ln = mciel_first( $entry, 'sn' );
	$dn_name = mciel_entry_display( $entry );
	if ( '' === $fn || '' === $ln ) {
		$full = ( '' !== $dn_name && strtolower( $dn_name ) !== strtolower( $sam ) ) ? $dn_name : str_replace( array( '.', '_', '-' ), ' ', $sam );
		$parts = preg_split( '/\s+/u', trim( $full ), 2, PREG_SPLIT_NO_EMPTY );
		if ( $parts ) {
			$guess_f = mb_convert_case( $parts[0], MB_CASE_TITLE, 'UTF-8' );
			$guess_l = isset( $parts[1] ) ? mb_convert_case( $parts[1], MB_CASE_TITLE, 'UTF-8' ) : '';
			if ( '' === $fn && '' === $ln ) { $fn = $guess_f; $ln = $guess_l; }
			elseif ( '' === $fn ) { $fn = $guess_f; }
			elseif ( '' === $ln ) { $ln = $guess_l; }
		}
	}
	$data = array( 'nickname' => $sam );
	/* jamais d'écrasement par une valeur vide : on garde ce que le site connaît */
	if ( '' !== $fn ) { $data['first_name'] = $fn; }
	if ( '' !== $ln ) { $data['last_name'] = $ln; }
	if ( '' !== trim( $dn_name ) ) { $data['display_name'] = ( strtolower( $dn_name ) === strtolower( $sam ) && '' !== trim( $fn . ' ' . $ln ) ) ? trim( $fn . ' ' . $ln ) : $dn_name; }

	if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( true ); }
	if ( ! $wp ) {
		if ( ! mciel_opt( 'creer' ) ) {
			if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( false ); }
			return new WP_Error( 'mciel_pas_de_compte', 'Votre compte de l\'annuaire n\'a pas encore d\'accès à ce site. Faites une demande d\'inscription.' );
		}
		if ( '' === $mail ) { $mail = $sam . '@' . mciel_opt( 'domaine' ); }
		if ( email_exists( $mail ) ) { $mail = $sam . '+ad@' . mciel_opt( 'domaine' ); }
		$id = wp_insert_user( array_merge( $data, array(
			'user_login' => $sam,
			'user_pass'  => wp_generate_password( 32, true, true ),
			'user_email' => $mail,
			'role'       => $role,
		) ) );
		if ( is_wp_error( $id ) ) { if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( false ); } return new WP_Error( 'mciel_creation', 'Le compte n\'a pas pu être créé : ' . $id->get_error_message() ); }
		$wp = get_user_by( 'id', $id );
	} else {
		$upd = array_merge( $data, array( 'ID' => $wp->ID ) );
		/* Adresse : choisie par un administrateur ou par la personne (verrou) → le site la garde, et la renvoie à l'annuaire */
		$lock  = (string) get_user_meta( $wp->ID, 'mciel_mail_lock', true );
		$wpmail = (string) $wp->user_email;
		$wp_ok  = is_email( $wpmail ) && ! preg_match( '/\+ad@|@(invalid|example)\.|\.(invalid|local)$/i', $wpmail );
		if ( $lock && $wp_ok ) {
			if ( '' !== $mail && strtolower( $mail ) !== strtolower( $wpmail ) && function_exists( 'mciel_sync_ready' ) && mciel_sync_ready() && mciel_opt( 'sync_wp' ) ) {
				$pc = mciel_connect( true );
				if ( ! is_wp_error( $pc ) ) { @ldap_mod_replace( $pc, $entry['dn'], array( 'mail' => strtolower( $wpmail ) ) ); ldap_unbind( $pc ); } // phpcs:ignore
			}
		} elseif ( '' !== $mail && strtolower( $mail ) !== strtolower( $wpmail ) && ! email_exists( $mail ) ) { $upd['user_email'] = $mail; }
		wp_update_user( $upd );
		if ( ! in_array( 'administrator', (array) $wp->roles, true ) && ! in_array( $role, (array) $wp->roles, true ) ) {
			$wp->set_role( $role );
		}
	}
	if ( function_exists( 'mciel_syncing' ) ) { mciel_syncing( false ); }
	update_user_meta( $wp->ID, 'mciel_guid', $guid );
	update_user_meta( $wp->ID, 'mciel_dn', $entry['dn'] );
	update_user_meta( $wp->ID, 'mciel_derniere', time() );
	/* Rôles « Groupe : … » selon les groupes LDAP (Synology) */
	if ( mciel_is_syno() && mciel_opt( 'groupes_roles' ) && function_exists( 'mciel_sync_ready' ) && mciel_sync_ready() ) {
		$c = mciel_connect( true );
		if ( ! is_wp_error( $c ) ) {
			/* 1.35.0 : rôles déjà créés → seuls les groupes du compte sont lus (liste complète au plus une fois par heure) */
			$cns = ( get_option( 'mciel_ldap_roles' ) && get_transient( 'mciel_grp_complet' ) && function_exists( 'mciel_groupes_de' ) ) ? mciel_groupes_de( $c, $sam, $entry['dn'] ) : null;
			if ( null === $cns ) {
				$groups = mciel_ldap_groups( $c );
				if ( ! get_option( 'mciel_ldap_roles' ) ) { mciel_sync_roles( $groups ); }
				$cns = mciel_user_groups( $groups, $sam, $entry['dn'] );
				if ( $groups ) { set_transient( 'mciel_grp_complet', 1, HOUR_IN_SECONDS ); }
			}
			ldap_unbind( $c );
			mciel_apply_group_roles( $wp->ID, $cns );
		}
	}
	return get_user_by( 'id', $wp->ID );
}

/* ------------------------------------------------------------------ */
/* 1.35.0 : limitation des essais de connexion (force brute)            */
/* 5 échecs par identifiant et adresse IP, 50 par adresse IP (une salle  */
/* de classe partage souvent la même adresse), sur 15 minutes.          */
/* Les comptes locaux WordPress ne passent pas par ici.                 */
/* ------------------------------------------------------------------ */
function mciel_essais_cles( $login ) {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore
	return array(
		'mciel_ec_' . md5( strtolower( $login ) . '|' . $ip ) => (int) apply_filters( 'mciel_essais_max_compte', 5 ),
		'mciel_ecip_' . md5( $ip )                             => (int) apply_filters( 'mciel_essais_max_ip', 50 ),
	);
}

/** Secondes d'attente restantes si un seuil est atteint, sinon 0 */
function mciel_essais_bloque( $login ) {
	foreach ( mciel_essais_cles( $login ) as $k => $max ) {
		$v = get_transient( $k );
		if ( is_array( $v ) && (int) $v['n'] >= $max && (int) $v['fin'] > time() ) { return (int) $v['fin'] - time(); }
	}
	return 0;
}

function mciel_essais_echec( $login ) {
	$duree = (int) apply_filters( 'mciel_essais_duree', 15 * MINUTE_IN_SECONDS );
	foreach ( mciel_essais_cles( $login ) as $k => $max ) {
		$v = get_transient( $k );
		if ( ! is_array( $v ) || (int) $v['fin'] <= time() ) { $v = array( 'n' => 0, 'fin' => time() + $duree ); }
		$v['n']++;
		set_transient( $k, $v, max( 60, (int) $v['fin'] - time() ) );
		if ( (int) $v['n'] === $max ) {
			error_log( 'MCIE LDAP : connexion bloquée ' . (int) ceil( ( $v['fin'] - time() ) / 60 ) . ' min après ' . $max . ' échecs (' . ( 0 === strpos( $k, 'mciel_ecip_' ) ? 'adresse IP' : 'identifiant « ' . $login . ' »' ) . ', ' . ( $_SERVER['REMOTE_ADDR'] ?? '?' ) . ').' ); // phpcs:ignore
		}
	}
}

function mciel_essais_reussite( $login ) {
	$k = array_keys( mciel_essais_cles( $login ) );
	if ( false !== get_transient( $k[0] ) ) { delete_transient( $k[0] ); }
}

/* Les comptes AD changent leur mot de passe dans l'annuaire, pas dans WordPress */
add_filter( 'show_password_fields', function ( $show, $profile_user = null ) {
	return $profile_user && mciel_is_linked( $profile_user->ID ) ? false : $show;
}, 10, 2 );

add_filter( 'allow_password_reset', function ( $allow, $user_id ) {
	if ( mciel_opt( 'actif' ) && mciel_is_linked( $user_id ) && ! mciel_can_write_password() ) {
		return new WP_Error( 'mciel_reset', 'Ce compte est un compte de l\'annuaire : changez votre mot de passe depuis un poste du domaine ou le portail de changement de mot de passe.' );
	}
	return $allow;
}, 10, 2 );

add_action( 'show_user_profile', 'mciel_profile_note' );
add_action( 'edit_user_profile', 'mciel_profile_note' );
function mciel_profile_note( $u ) {
	if ( ! mciel_is_linked( $u->ID ) ) { return; }
	$last = (int) get_user_meta( $u->ID, 'mciel_derniere', true );
	echo '<h2>' . ( mciel_is_syno() ? 'Annuaire LDAP' : 'Active Directory' ) . '</h2><table class="form-table" role="presentation"><tr><th>Compte de l\'annuaire</th><td><code>' . esc_html( get_user_meta( $u->ID, 'mciel_dn', true ) ) . '</code>'
		. '<p class="description">Nom, e-mail et rôle sont mis à jour à chaque connexion' . ( $last ? ' (dernière : ' . esc_html( wp_date( 'd/m/Y H:i', $last ) ) . ')' : '' ) . '. ' . ( mciel_can_write_password() ? 'Mot de passe oublié : la réinitialisation depuis l\'écran de connexion change le mot de passe dans l\'annuaire.' : 'Le mot de passe se change dans l\'annuaire.' ) . '</p></td></tr></table>';
}

/* Message sur l'écran de connexion */
add_filter( 'login_message', function ( $msg ) {
	if ( ! mciel_opt( 'actif' ) || isset( $_GET['action'] ) ) { return $msg; } // phpcs:ignore
	$lien = (string) mciel_opt( 'lien_mdp' );
	return $msg . '<p class="message mciel-msg">' . ( mciel_is_syno() ? 'Connectez-vous avec votre identifiant (ex. : <code>prenom.nom</code>) : le même que pour les applications Synology.' : 'Connectez-vous avec votre compte du domaine <strong>' . esc_html( mciel_opt( 'domaine' ) ) . '</strong> (ex. : <code>jdupont</code>).' )
		. ( $lien ? '<br><a href="' . esc_url( $lien ) . '">Changer mon mot de passe</a>' : '' ) . '</p>';
} );

/* ------------------------------------------------------------------ */
/* Connexion vers la page de paiement (fin d'essai ou d'abonnement)     */
/* ------------------------------------------------------------------ */
/**
 * Un compte désactivé à la fin de son essai ou de son abonnement est refusé par l'annuaire du Synology
 * (shadowExpire, indicateur D). Pour qu'il puisse payer, le mot de passe est vérifié avec l'empreinte
 * enregistrée à sa dernière connexion réussie ou à l'inscription, puis la session s'ouvre : le thème
 * la limite à « Mon abonnement » (paiement) et « Mon profil ». Jamais pour un compte désactivé ou
 * expiré par un administrateur.
 */
function mciel_connexion_paiement( $login, $password, $code ) {
	if ( ! in_array( $code, array( 'mciel_mdp', 'mciel_desactive', 'mciel_compte_expire', 'mciel_expire' ), true ) ) { return null; }
	if ( ! function_exists( 'mcie_abo_acces_ok' ) ) { return null; }
	$wp = get_user_by( 'login', $login );
	if ( ! $wp || user_can( $wp->ID, 'promote_users' ) ) { return null; }
	if ( mcie_abo_acces_ok( $wp->ID ) ) { return null; } /* accès en cours : vrai mot de passe faux */
	if ( get_user_meta( $wp->ID, 'mciel_desactive', true ) || get_user_meta( $wp->ID, 'mciel_expire_desactive', true ) ) { return null; } /* décision d'un administrateur */
	$h = (string) get_user_meta( $wp->ID, 'mciel_mdp_secours', true );
	if ( '' !== $h ) { return wp_check_password( $password, $h, $wp->ID ) ? $wp : null; }
	$k = 'mciel_paie_essais_' . $wp->ID; /* 5 essais par quart d'heure : pas d'attaque par force brute */
	$n = (int) get_transient( $k );
	if ( $n >= 5 ) { return null; }
	set_transient( $k, $n + 1, 15 * MINUTE_IN_SECONDS );
	if ( ! mciel_bind_reactive_test( $login, $password ) ) { return null; } /* compte désactivé avant l'enregistrement de l'empreinte */
	delete_transient( $k );
	return $wp;
}

/**
 * Vérifie le mot de passe d'un compte désactivé : l'expiration est retirée quelques instants
 * (compte de service), une liaison est tentée avec le mot de passe, puis l'état d'origine est remis.
 */
function mciel_bind_reactive_test( $login, $password ) {
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return false; }
	$e = mciel_find_user( $conn, $login );
	if ( ! $e ) { ldap_unbind( $conn ); return false; }
	$dn  = $e['dn'];
	$sr  = @ldap_read( $conn, $dn, '(objectClass=*)', array( 'shadowexpire', 'sambaacctflags' ) ); // phpcs:ignore
	$en  = $sr ? ldap_get_entries( $conn, $sr ) : array();
	$exp = $en[0]['shadowexpire'][0] ?? null;
	$fl  = $en[0]['sambaacctflags'][0] ?? null;
	mciel_syncing( true );
	if ( null !== $exp ) { @ldap_mod_del( $conn, $dn, array( 'shadowExpire' => array() ) ); } // phpcs:ignore
	if ( null !== $fl && false !== strpos( $fl, 'D' ) ) { @ldap_mod_replace( $conn, $dn, array( 'sambaAcctFlags' => '[' . str_pad( str_replace( 'D', '', trim( $fl, '[] ' ) ), 11 ) . ']' ) ); } // phpcs:ignore
	$test = mciel_connect();
	$ok   = ! is_wp_error( $test ) && @ldap_bind( $test, $dn, $password ); // phpcs:ignore
	if ( ! is_wp_error( $test ) ) { @ldap_unbind( $test ); } // phpcs:ignore
	/* remise en l'état */
	if ( null !== $exp ) { @ldap_mod_replace( $conn, $dn, array( 'shadowExpire' => $exp ) ); } // phpcs:ignore
	if ( null !== $fl ) { @ldap_mod_replace( $conn, $dn, array( 'sambaAcctFlags' => $fl ) ); } // phpcs:ignore
	mciel_syncing( false );
	ldap_unbind( $conn );
	return $ok;
}

/** Empreinte du mot de passe (pour la connexion vers la page de paiement) */
function mciel_mdp_secours_maj( $user_id, $password ) {
	$h = (string) get_user_meta( $user_id, 'mciel_mdp_secours', true );
	if ( '' !== $h && wp_check_password( $password, $h, $user_id ) ) { return; }
	update_user_meta( $user_id, 'mciel_mdp_secours', wp_hash_password( $password ) );
}
add_filter( 'authenticate', function ( $user, $username, $password ) {
	if ( $user instanceof WP_User && '' !== (string) $password && function_exists( 'mciel_is_linked' ) && mciel_is_linked( $user->ID ) ) { mciel_mdp_secours_maj( $user->ID, $password ); }
	return $user;
}, 99, 3 );
/* Inscription : empreinte enregistrée dès la création du compte */
add_action( 'mciel_account_created', function ( $uid ) {
	$wp = get_user_by( 'login', $uid );
	if ( $wp && ! empty( $GLOBALS['mciel_signup_pass'] ) ) { mciel_mdp_secours_maj( $wp->ID, (string) $GLOBALS['mciel_signup_pass'] ); }
}, 5 );

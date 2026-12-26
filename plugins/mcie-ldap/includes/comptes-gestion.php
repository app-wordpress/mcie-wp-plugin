<?php
/**
 * Page Comptes et applications : suppression d'un compte et gestion des expirations.
 *
 *  - Supprimer le compte (fiche « Gérer ») : annuaire du Synology (et ses groupes) et/ou compte du site,
 *    contenus du site réattribués ou supprimés, e-mail facultatif, journal des suppressions.
 *  - Expiration (fiche « Gérer » et onglet « Expirations ») : date précise, +1 / +3 / +6 mois, +1 / +2 ans,
 *    sans expiration, expiration immédiate ; aussi pour les comptes jamais connectés au site ;
 *    actions groupées ; rappel par e-mail N jours avant la date.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciel_exp_raccourcis() {
	return array( '+1m' => '+1 mois', '+3m' => '+3 mois', '+6m' => '+6 mois', '+12m' => '+1 an', '+24m' => '+2 ans' );
}

/** Nouvelle date d'expiration (timestamp) d'après l'action choisie. 0 = sans expiration, -1 = maintenant */
function mciel_exp_calcul( $quoi, $actuelle, $date = '' ) {
	if ( 'aucune' === $quoi ) { return 0; }
	if ( 'maintenant' === $quoi ) { return -1; }
	if ( 'date' === $quoi ) { $t = mciel_exp_ts( $date ); return $t ? $t : null; }
	if ( preg_match( '/^=(\d+)m$/', (string) $quoi, $m ) ) { /* à partir d'aujourd'hui, quelle que soit la date actuelle */
		return mciel_exp_ts( wp_date( 'Y-m-d', strtotime( '+' . (int) $m[1] . ' month' ) ) );
	}
	if ( preg_match( '/^\+(\d+)m$/', (string) $quoi, $m ) ) {
		$base = max( time(), (int) $actuelle ); /* prolonge à partir de la date prévue si elle est dans le futur */
		return mciel_exp_ts( wp_date( 'Y-m-d', strtotime( '+' . (int) $m[1] . ' month', $base ) ) );
	}
	return null;
}

/**
 * Applique une expiration à un compte de l'annuaire ($c : ligne de mciel_comptes_list).
 * $ts : timestamp, 0 = sans expiration, -1 = expire maintenant. Retourne true ou WP_Error.
 */
function mciel_compte_expiration( $conn, $c, $ts ) {
	if ( 0 !== $ts && function_exists( 'mciel_compte_permanent' ) && mciel_compte_permanent( 0, $c['mail'] ?? '', $c['uid'] ?? '' ) ) { return new WP_Error( 'mciel_exp', 'Ce compte a un accès permanent : il n\'expire jamais.' ); } /* 1.39.3 */
	$wp = mciel_wp_user_for( $c['uid'] );
	if ( $wp ) {
		if ( -1 === $ts ) { update_user_meta( $wp->ID, 'mciel_expire_le', time() - 1 ); return mciel_exp_desactiver( $wp->ID ); }
		return mciel_exp_appliquer( $wp->ID, $ts );
	}
	/* compte jamais connecté au site : écriture directe dans l'annuaire */
	if ( 0 === $ts ) {
		@ldap_mod_del( $conn, $c['dn'], array( 'shadowExpire' => array() ) ); // phpcs:ignore
		$off = false;
	} else {
		$jour = -1 === $ts || $ts <= time() ? 1 : (int) floor( $ts / 86400 ) + 1;
		if ( ! @ldap_mod_replace( $conn, $c['dn'], array( 'shadowExpire' => (string) $jour ) ) ) { return new WP_Error( 'mciel_exp', 'L\'annuaire a refusé la modification : ' . ldap_error( $conn ) ); } // phpcs:ignore
		$off = 1 === $jour;
	}
	if ( null !== $c['samba'] ) {
		$fl = trim( (string) $c['samba'], '[] ' );
		$fl = $off ? ( false === strpos( $fl, 'D' ) ? $fl . 'D' : $fl ) : str_replace( 'D', '', $fl );
		@ldap_mod_replace( $conn, $c['dn'], array( 'sambaAcctFlags' => '[' . str_pad( $fl, 11 ) . ']' ) ); // phpcs:ignore
	}
	delete_transient( 'mciel_ldap_exp' );
	return true;
}

/** Texte de l'état d'expiration */
function mciel_exp_texte( $ts ) {
	if ( ! $ts ) { return 'Sans expiration'; }
	$j = (int) ceil( ( $ts - time() ) / DAY_IN_SECONDS );
	return 'Expire le ' . wp_date( 'd/m/Y', $ts ) . ( $j > 0 ? ' (dans ' . $j . ' jour' . ( $j > 1 ? 's' : '' ) . ')' : '' );
}

/** E-mail au titulaire après un changement d'expiration
 *  1.39.2 : adresse de l'annuaire, sinon adresse du compte WordPress ; message avec la nouvelle date. */
function mciel_exp_prevenir( $c, $ts ) {
	$mail = (string) ( $c['mail'] ?? '' );
	if ( ! $mail && function_exists( 'mciel_wp_user_for' ) && ( $wp = mciel_wp_user_for( $c['uid'] ) ) ) { $mail = (string) $wp->user_email; }
	if ( ! $mail || ! is_email( $mail ) ) { return false; }
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	if ( 0 === $ts ) {
		$sujet = 'Votre compte n\'a plus de date d\'expiration';
		$txt   = 'Votre compte n\'a plus de date d\'expiration : il reste actif sans limite de durée.';
	} elseif ( -1 === $ts || $ts <= time() ) {
		$sujet = 'Votre compte a été désactivé';
		$txt   = 'Votre compte a été désactivé (expiré) sur le site, le NAS et les applications. Vos données sont conservées ; contactez l\'administrateur pour le prolonger.';
	} else {
		$sujet = 'Nouvelle date d\'expiration de votre compte : ' . wp_date( 'd/m/Y', $ts );
		$txt   = 'La date d\'expiration de votre compte a été modifiée.' . "\n\n" . 'Nouvelle date : ' . wp_date( 'l j F Y', $ts ) . ' (inclus).' . "\n" . 'Jusqu\'à cette date, vous gardez l\'accès au site, au NAS et aux applications.';
	}
	return wp_mail( $mail, "[$site] $sujet", "Bonjour {$c['nom']},\n\n$txt\n\nIdentifiant : {$c['uid']}\n" . home_url( '/' ) . "\n\n-- \n$site\n" );
}

/* ------------------------------------------------------------------ */
/* Actions (appelées par le traitement de la page Comptes)             */
/* ------------------------------------------------------------------ */
function mciel_gestion_post( $do, $conn, $groups, $c, $prot, $back ) {
	if ( 'expiration' === $do ) {
		if ( $prot ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Expiration impossible depuis le site : ' . $prot . '. Faites-le dans DSM.', 'err' ); }
		$ts = mciel_exp_calcul( sanitize_text_field( wp_unslash( $_POST['exp_quoi'] ?? '' ) ), (int) $c['expire'], sanitize_text_field( wp_unslash( $_POST['exp_date'] ?? '' ) ) ); // phpcs:ignore
		if ( null === $ts ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Choisissez une date valable.', 'err' ); }
		$r = mciel_compte_expiration( $conn, $c, $ts );
		ldap_unbind( $conn );
		if ( is_wp_error( $r ) ) { mciel_comptes_back( $back, $r->get_error_message(), 'err' ); }
		if ( ! empty( $_POST['prevenir'] ) ) { mciel_exp_prevenir( $c, $ts ); } // phpcs:ignore
		mciel_comptes_back( $back, $c['nom'] . ' : ' . ( 0 === $ts ? 'compte sans expiration.' : ( -1 === $ts ? 'compte expiré et désactivé maintenant.' : strtolower( mciel_exp_texte( $ts ) ) . '.' ) ) );
	}
	if ( 'supprimer' === $do ) {
		$moi = wp_get_current_user();
		if ( $prot ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Suppression impossible depuis le site : ' . $prot . '. Faites-le dans DSM.', 'err' ); }
		if ( strtolower( $moi->user_login ) === $c['uid'] ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Vous ne pouvez pas supprimer votre propre compte.', 'err' ); }
		if ( strtolower( trim( sanitize_text_field( wp_unslash( $_POST['confirmer'] ?? '' ) ) ) ) !== $c['uid'] ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Pour confirmer, recopiez exactement l\'identifiant « ' . $c['uid'] . ' ».', 'err' ); } // phpcs:ignore
		$ou_ldap = ! empty( $_POST['suppr_ldap'] ); // phpcs:ignore
		$ou_site = ! empty( $_POST['suppr_site'] ); // phpcs:ignore
		if ( ! $ou_ldap && ! $ou_site ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Cochez au moins « annuaire du Synology » ou « site ».', 'err' ); }
		$wp  = mciel_wp_user_for( $c['uid'] );
		if ( $wp && user_can( $wp->ID, 'promote_users' ) ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Ce compte est administrateur du site : retirez-lui ce rôle avant de le supprimer.', 'err' ); }
		$fait = array();
		$errs = array();
		if ( ! empty( $_POST['prevenir'] ) && $c['mail'] ) { // phpcs:ignore -- e-mail envoyé avant la suppression
			$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			wp_mail( $c['mail'], "[$site] Suppression de votre compte", "Bonjour {$c['nom']},\n\nVotre compte « {$c['uid']} » a été supprimé" . ( $ou_ldap ? ' (site, NAS et applications)' : ' du site' ) . ".\nPour toute question, répondez à ce message ou contactez l'administrateur.\n" );
		}
		if ( $ou_ldap ) {
			foreach ( $groups as $cn => $g ) {
				if ( in_array( $c['uid'], $g[3], true ) || in_array( strtolower( $c['dn'] ), $g[4], true ) ) { mciel_set_membership( $conn, $g, $c['uid'], $c['dn'], false ); }
			}
			if ( @ldap_delete( $conn, $c['dn'] ) ) { $fait[] = 'annuaire du Synology'; } else { $errs[] = 'annuaire : ' . ldap_error( $conn ); } // phpcs:ignore
		}
		ldap_unbind( $conn );
		if ( $ou_site && $wp ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			$reassign = 'moi' === sanitize_key( wp_unslash( $_POST['contenus'] ?? 'moi' ) ) ? $moi->ID : null; // phpcs:ignore
			mciel_syncing( true ); /* l'annuaire est déjà traité ci-dessus */
			$ok = wp_delete_user( $wp->ID, $reassign );
			mciel_syncing( false );
			if ( $ok ) { $fait[] = 'site'; } else { $errs[] = 'site : suppression refusée'; }
		} elseif ( $ou_site ) {
			$fait[] = 'site (aucun compte : jamais connecté)';
		}
		delete_transient( 'mciel_ldap_exp' );
		$log = (array) get_option( 'mciel_suppr_log', array() );
		array_unshift( $log, array( time(), $c['uid'], $c['nom'], implode( ', ', $fait ), $moi->display_name ) );
		update_option( 'mciel_suppr_log', array_slice( $log, 0, 50 ), false );
		mciel_comptes_back( $errs && ! $fait ? $back : array(), ( $fait ? 'Compte ' . $c['uid'] . ' supprimé : ' . implode( ', ', $fait ) . '.' : '' ) . ( $errs ? ' Erreurs : ' . implode( ' ; ', $errs ) : '' ), $errs ? ( $fait ? 'warn' : 'err' ) : 'ok' );
	}
}

/** Actions groupées de l'onglet Expirations */
function mciel_exp_lot_post( $conn, $groups ) {
	$uids = array_map( function ( $u ) { return strtolower( sanitize_user( $u, true ) ); }, (array) wp_unslash( $_POST['uids'] ?? array() ) ); // phpcs:ignore
	$quoi = sanitize_text_field( wp_unslash( $_POST['exp_quoi'] ?? '' ) ); // phpcs:ignore
	$back = array( 'onglet' => 'expirations', 'vue' => sanitize_key( wp_unslash( $_POST['vue'] ?? '' ) ) ); // phpcs:ignore
	if ( ! $uids ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Cochez au moins un compte.', 'err' ); }
	$list = mciel_comptes_list( $conn, '' );
	$n    = 0;
	$errs = array();
	foreach ( $uids as $uid ) {
		if ( ! isset( $list[ $uid ] ) ) { continue; }
		$c = $list[ $uid ];
		if ( mciel_compte_protege( $uid, $c['dn'], $groups ) ) { $errs[] = $uid . ' (protégé)'; continue; }
		$ts = mciel_exp_calcul( $quoi, (int) $c['expire'], sanitize_text_field( wp_unslash( $_POST['exp_date'] ?? '' ) ) ); // phpcs:ignore
		if ( null === $ts ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Choisissez une action et, pour « date précise », une date.', 'err' ); }
		$r = mciel_compte_expiration( $conn, $c, $ts );
		if ( is_wp_error( $r ) ) { $errs[] = $uid . ' (' . $r->get_error_message() . ')'; continue; }
		if ( ! empty( $_POST['prevenir'] ) ) { mciel_exp_prevenir( $c, $ts ); } // phpcs:ignore
		$n++;
	}
	ldap_unbind( $conn );
	mciel_comptes_back( $back, $n . ' compte(s) mis à jour.' . ( $errs ? ' Non modifiés : ' . implode( ', ', $errs ) : '' ), $errs ? 'warn' : 'ok' );
}

/* ------------------------------------------------------------------ */
/* Rappel avant expiration (tâche horaire existante)                    */
/* ------------------------------------------------------------------ */
add_action( 'mciel_essais_fin', function () {
	$o = mciel_cset();
	if ( empty( $o['exp_mail'] ) || empty( $o['exp_rappel'] ) ) { return; }
	$lim   = time() + (int) $o['exp_rappel'] * DAY_IN_SECONDS;
	$users = get_users( array( 'meta_key' => 'mciel_expire_le', 'meta_value' => array( time(), $lim ), 'meta_compare' => 'BETWEEN', 'meta_type' => 'NUMERIC', 'number' => 200 ) );
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	foreach ( $users as $u ) {
		$ts = (int) get_user_meta( $u->ID, 'mciel_expire_le', true );
		if ( (int) get_user_meta( $u->ID, 'mciel_exp_rappel_fait', true ) === $ts ) { continue; }
		update_user_meta( $u->ID, 'mciel_exp_rappel_fait', $ts );
		wp_mail( $u->user_email, "[$site] Votre compte expire bientôt",
			sprintf( "Bonjour %s,\n\nVotre compte %s expire le %s. Après cette date, il sera désactivé sur le site, le NAS et les applications (vos données sont conservées).\nPour le prolonger, contactez l'administrateur ou choisissez un abonnement : %s\n", $u->display_name, $u->user_login, wp_date( 'j F Y', $ts ), function_exists( 'mcie_abo_url' ) ? mcie_abo_url() : home_url( '/' ) ) );
	}
}, 20 );

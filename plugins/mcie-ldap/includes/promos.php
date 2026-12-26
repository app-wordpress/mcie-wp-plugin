<?php
/**
 * Codes promo (page Comptes et applications › Codes promo et validité).
 *
 * Chaque code combine librement :
 *  - une RÉDUCTION sur l'abonnement : pourcentage, montant en euros retiré par période, ou prix mensuel fixe ;
 *    sur toutes les offres ou certaines (1 mois, 3 mois…), cumulable ou non avec la remise de durée,
 *    pour la 1re période, N périodes ou toute la durée de l'abonnement ;
 *  - un ACCÈS PERMANENT (ancien fonctionnement : ni essai, ni carte, ni abonnement) ;
 *  - des JOURS D'ESSAI en plus, des APPLICATIONS Synology et des GROUPES de l'annuaire ;
 *  - une EXPIRATION du compte (N mois après l'inscription) ;
 *  - des CONDITIONS : actif, dates de début et de fin, nombre d'utilisations, inscription et/ou
 *    page Mon abonnement, adresses e-mail autorisées (ex. @esup.fr).
 *
 * Données : option mciel_promos2 (code => réglages), compteurs dans mciel_promos_used.
 * Compte : meta mciel_code_promo (code utilisé), mcie_promo (code de réduction en cours),
 *          mcie_promo_periodes (périodes payées avec la remise).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciel_promo_types() {
	return array(
		'aucune'   => 'Pas de réduction',
		'pourcent' => 'Pourcentage de réduction (%)',
		'montant'  => 'Montant retiré à chaque période (€)',
		'prix'     => 'Prix mensuel fixe (€ par mois)',
	);
}
function mciel_promo_durees() {
	return array(
		'once'      => '1re période payée seulement',
		'repeating' => 'Les N premières périodes',
		'forever'   => 'Toute la durée de l\'abonnement (renouvellements compris)',
	);
}
function mciel_promo_cibles() {
	return array(
		'tous'        => 'À l\'inscription et sur la page Mon abonnement',
		'inscription' => 'Nouveaux clients seulement (inscription, ou Mon abonnement tant qu\'aucun abonnement n\'a été payé)',
		'abonnement'  => 'Sur la page Mon abonnement seulement (comptes existants)',
	);
}

/** Valeurs par défaut d'un code */
function mciel_promo_defaut() {
	return array(
		'code' => '', 'actif' => 1, 'note' => '',
		'type' => 'pourcent', 'valeur' => 10, 'plans' => array(), 'cumul' => 1, 'duree' => 'once', 'periodes' => 1,
		'permanent' => 0, 'essai_plus' => 0, 'validite_mois' => 0,
		'apps' => array(), 'groupes' => array(),
		'debut' => '', 'expire' => '', 'max' => 0, 'cible' => 'tous', 'domaines' => '',
		'cree' => 0, 'modifie' => 0,
	);
}

/** Nettoie un code saisi */
function mciel_promo_code_propre( $c ) { return strtoupper( substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ), 0, 40 ) ); }

/** Tous les codes (avec reprise unique des anciens codes saisis en texte) */
function mciel_promos() {
	$all = get_option( 'mciel_promos2', null );
	if ( null === $all ) { $all = mciel_promos_reprise(); update_option( 'mciel_promos2', $all, false ); }
	$out = array();
	foreach ( (array) $all as $code => $p ) { $out[ $code ] = array_merge( mciel_promo_defaut(), (array) $p, array( 'code' => $code ) ); }
	ksort( $out );
	return $out;
}

/** Anciens codes « CODE | applications | groupes | date limite | max » : accès permanent, sans réduction */
function mciel_promos_reprise() {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) mciel_cset( 'promos' ) ) as $l ) {
		$l = trim( $l );
		if ( '' === $l || '#' === $l[0] ) { continue; }
		$p    = array_map( 'trim', explode( '|', $l ) ) + array( '', '', '', '', '' );
		$code = mciel_promo_code_propre( $p[0] );
		if ( '' === $code ) { continue; }
		$split        = function ( $s ) { return array_values( array_filter( array_map( 'trim', explode( ',', $s ) ) ) ); };
		$out[ $code ] = array_merge( mciel_promo_defaut(), array(
			'type' => 'aucune', 'valeur' => 0, 'permanent' => 1, 'cible' => 'inscription',
			'apps' => $split( $p[1] ), 'groupes' => array_map( 'strtolower', $split( $p[2] ) ),
			'expire' => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $p[3] ) ? $p[3] : '', 'max' => max( 0, (int) $p[4] ),
			'note' => 'Code repris de l\'ancienne liste', 'cree' => time(),
		) );
	}
	return $out;
}

function mciel_promo_save( $p ) {
	$all  = (array) get_option( 'mciel_promos2', array() );
	$code = $p['code'];
	unset( $p['code'] );
	$all[ $code ] = $p;
	update_option( 'mciel_promos2', $all, false );
}
function mciel_promo_delete( $code ) {
	$all = (array) get_option( 'mciel_promos2', array() );
	unset( $all[ $code ] );
	update_option( 'mciel_promos2', $all, false );
}

function mciel_promo_used( $code = null ) {
	$u = (array) get_option( 'mciel_promos_used', array() );
	return null === $code ? $u : (int) ( $u[ $code ] ?? 0 );
}
function mciel_promo_compter( $code ) {
	$u          = mciel_promo_used();
	$u[ $code ] = (int) ( $u[ $code ] ?? 0 ) + 1;
	update_option( 'mciel_promos_used', $u, false );
}

/** Raison pour laquelle un code ne peut pas être utilisé ('' = valable) */
/** Le compte a-t-il déjà payé un abonnement ? (les codes « nouveaux clients » ne s'appliquent plus) */
function mciel_promo_deja_client( $user_id ) {
	if ( ! $user_id ) { return false; }
	$st = (array) get_user_meta( $user_id, 'mcie_stripe', true );
	if ( ! empty( $st['sub'] ) && in_array( $st['status'] ?? '', array( 'active', 'past_due', 'canceled' ), true ) ) { return true; }
	$a = function_exists( 'mcie_abo_get' ) ? mcie_abo_get( $user_id ) : null;
	if ( ! $a ) { return false; }
	if ( in_array( $a['statut'] ?? '', array( 'actif', 'expire' ), true ) ) { return true; }
	foreach ( (array) ( $a['histo'] ?? array() ) as $h ) { if ( false !== stripos( (string) ( is_array( $h ) ? implode( ' ', $h ) : $h ), 'activ' ) ) { return true; } }
	return false;
}

function mciel_promo_refus( $p, $ctx = '', $email = '', $user_id = 0 ) {
	if ( ! $p ) { return 'Code inconnu.'; }
	$today = wp_date( 'Y-m-d' );
	if ( ! $p['actif'] ) { return 'Ce code n\'est plus actif.'; }
	if ( $p['debut'] && $today < $p['debut'] ) { return 'Ce code sera valable à partir du ' . wp_date( 'd/m/Y', strtotime( $p['debut'] ) ) . '.'; }
	if ( $p['expire'] && $today > $p['expire'] ) { return 'Ce code a expiré le ' . wp_date( 'd/m/Y', strtotime( $p['expire'] ) ) . '.'; }
	if ( $p['max'] && mciel_promo_used( $p['code'] ) >= $p['max'] ) { return 'Ce code a déjà été utilisé le nombre de fois prévu.'; }
	if ( 'inscription' === $ctx && 'abonnement' === $p['cible'] ) { return 'Ce code se saisit sur la page Mon abonnement, après l\'inscription.'; }
	/* « nouveaux clients » : accepté sur Mon abonnement tant que le compte n'a jamais payé d'abonnement (essai, compte récent) */
	if ( 'abonnement' === $ctx && 'inscription' === $p['cible'] && mciel_promo_deja_client( $user_id ) ) { return 'Ce code est réservé aux nouveaux clients : votre compte a déjà payé un abonnement.'; }
	$dom = array_filter( array_map( 'trim', explode( ',', strtolower( (string) $p['domaines'] ) ) ) );
	if ( $dom && '' !== $email ) {
		$ok = false;
		foreach ( $dom as $d ) { $d = '@' . ltrim( $d, '@' ); if ( substr( strtolower( $email ), -strlen( $d ) ) === $d ) { $ok = true; } }
		if ( ! $ok ) { return 'Ce code est réservé aux adresses e-mail ' . implode( ', ', array_map( function ( $d ) { return '@' . ltrim( $d, '@' ); }, $dom ) ) . '.'; }
	}
	return '';
}

/** Code valable : tableau du code, sinon null. $ctx : inscription | abonnement | '' */
function mciel_promo_get( $code, $ctx = '', $email = '' ) {
	$code = mciel_promo_code_propre( $code );
	$all  = mciel_promos();
	if ( '' === $code || ! isset( $all[ $code ] ) ) { return null; }
	return '' === mciel_promo_refus( $all[ $code ], $ctx, $email ) ? $all[ $code ] : null;
}

add_filter( 'mcie_signup_promo_valide', function ( $ok, $code, $f = array() ) {
	return (bool) mciel_promo_get( $code, 'inscription', (string) ( $f['email'] ?? '' ) );
}, 10, 3 );

/** Résumé lisible de l'avantage d'un code */
function mciel_promo_resume( $p ) {
	$plans = function_exists( 'mcie_plans' ) ? mcie_plans( 0 ) : array();
	$t     = array();
	$v     = rtrim( rtrim( number_format( (float) $p['valeur'], 2, ',', ' ' ), '0' ), ',' );
	if ( 'pourcent' === $p['type'] ) { $t[] = '-' . $v . ' %'; }
	elseif ( 'montant' === $p['type'] ) { $t[] = '-' . $v . ' € par période'; }
	elseif ( 'prix' === $p['type'] ) { $t[] = $v . ' € par mois'; }
	if ( 'aucune' !== $p['type'] ) {
		$t[] = $p['plans'] ? 'offres ' . implode( ', ', array_map( function ( $k ) use ( $plans ) { return $plans[ $k ]['label'] ?? $k; }, $p['plans'] ) ) : 'toutes les offres';
		$t[] = 'once' === $p['duree'] ? '1re période' : ( 'repeating' === $p['duree'] ? $p['periodes'] . ' périodes' : 'toute la durée' );
		if ( ! $p['cumul'] ) { $t[] = 'non cumulable'; }
	}
	if ( $p['permanent'] ) { $t[] = 'accès permanent (sans essai ni abonnement)'; }
	if ( $p['essai_plus'] ) { $t[] = '+' . (int) $p['essai_plus'] . ' j d\'essai'; }
	if ( $p['validite_mois'] ) { $t[] = 'compte valable ' . (int) $p['validite_mois'] . ' mois'; }
	if ( $p['apps'] ) { $t[] = in_array( '*', $p['apps'], true ) ? 'toutes les applications' : count( $p['apps'] ) . ' application(s)'; }
	if ( $p['groupes'] ) { $t[] = 'groupes ' . implode( ', ', $p['groupes'] ); }
	return implode( ' · ', $t ) ?: 'aucun avantage';
}

/** Prix d'une offre avec un code : array( total, texte ) ou null si le code ne s'applique pas à cette offre */
function mciel_promo_prix( $p, $plan ) {
	if ( 'aucune' === $p['type'] || ( $p['plans'] && ! in_array( $plan['cle'], $p['plans'], true ) ) ) { return null; }
	$base = $p['cumul'] ? $plan['total'] : $plan['plein'];
	$v    = max( 0, (float) $p['valeur'] );
	if ( 'pourcent' === $p['type'] ) { $n = $base * ( 100 - min( 100, $v ) ) / 100; }
	elseif ( 'montant' === $p['type'] ) { $n = $base - $v; }
	else { $n = $v * $plan['mois']; }
	$n = round( max( 0, $n ), 2 );
	if ( ! $p['cumul'] ) { $n = min( $n, $plan['total'] ); } /* non cumulable : la meilleure des deux remises */
	return $n < $plan['total'] ? $n : null;
}

/* ------------------------------------------------------------------ */
/* Code de réduction d'un compte                                       */
/* ------------------------------------------------------------------ */
/** Code de réduction en cours pour un compte (tableau) ou null */
function mciel_promo_user( $user_id ) {
	$code = (string) get_user_meta( $user_id, 'mcie_promo', true );
	if ( '' === $code ) { return null; }
	$all = mciel_promos();
	if ( ! isset( $all[ $code ] ) || ! $all[ $code ]['actif'] || 'aucune' === $all[ $code ]['type'] ) { return null; } /* code supprimé ou désactivé */
	$p    = $all[ $code ];
	$fait = (int) get_user_meta( $user_id, 'mcie_promo_periodes', true );
	$lim  = 'once' === $p['duree'] ? 1 : ( 'repeating' === $p['duree'] ? max( 1, (int) $p['periodes'] ) : 0 );
	if ( $lim && $fait >= $lim && ! mciel_promo_stripe_en_cours( $user_id ) ) { return null; } /* remise épuisée */
	return $p;
}
/** Abonnement Stripe en cours (le coupon Stripe gère lui-même la fin de la remise) */
function mciel_promo_stripe_en_cours( $user_id ) {
	$st = (array) get_user_meta( $user_id, 'mcie_stripe', true );
	return ! empty( $st['sub'] ) && in_array( $st['status'] ?? '', array( 'trialing', 'active', 'past_due' ), true );
}

/** Compte inscrit avec un code « accès permanent » */
function mciel_promo_user_permanent( $user_id ) {
	if ( ! $user_id ) { return false; }
	$code = (string) get_user_meta( $user_id, 'mciel_code_promo', true );
	if ( '' === $code ) { return false; }
	if ( get_user_meta( $user_id, 'mciel_promo_permanent', true ) ) { return true; }
	$all = mciel_promos();
	return isset( $all[ $code ] ) ? (bool) $all[ $code ]['permanent'] : true; /* anciens comptes : codes d'accès */
}

/* Prix des offres pour le compte (thème INFRAMCIE, mcie_plans) */
add_filter( 'mcie_plans_prix', function ( $plans, $user_id ) {
	$p = mciel_promo_user( $user_id );
	return $p ? mciel_promo_plans( $plans, $p ) : $plans;
}, 10, 2 );

/* Aperçu des prix avec un code saisi par un visiteur (page Offres) */
add_filter( 'mcie_plans_prix_code', function ( $plans, $code ) {
	$p = mciel_promo_get( $code );
	return $p ? mciel_promo_plans( $plans, $p ) : $plans;
}, 10, 2 );

/* Vérification d'un code saisi par un visiteur : résumé de l'avantage ou WP_Error */
add_filter( 'mcie_promo_apercu', function ( $r, $code ) {
	$code = mciel_promo_code_propre( $code );
	$all  = mciel_promos();
	$why  = mciel_promo_refus( $all[ $code ] ?? null, '' );
	return $why ? new WP_Error( 'promo', $why ) : mciel_promo_resume( $all[ $code ] );
}, 10, 2 );

/** Applique un code aux prix des offres */
function mciel_promo_plans( $plans, $p ) {
	foreach ( $plans as $k => $pl ) {
		$n = mciel_promo_prix( $p, $pl );
		if ( null === $n ) { continue; }
		$plans[ $k ]['avant']          = $pl['total'];
		$plans[ $k ]['total']          = $n;
		$plans[ $k ]['mensuel']        = round( $n / max( 1, $pl['mois'] ), 2 );
		$plans[ $k ]['eco']            = round( $pl['plein'] - $n, 2 );
		$plans[ $k ]['promo']          = $p['code'];
		$plans[ $k ]['promo_txt']      = 'Code ' . $p['code'] . ' : ' . mciel_promo_resume( $p );
		$plans[ $k ]['promo_duree']    = $p['duree'];
		$plans[ $k ]['promo_periodes'] = max( 1, (int) $p['periodes'] );
	}
	return $plans;
}

/* Texte affiché sur Mon abonnement */
add_filter( 'mcie_promo_info', function ( $txt, $user_id ) {
	$p = mciel_promo_user( $user_id );
	return $p ? 'Code ' . $p['code'] . ' appliqué : ' . mciel_promo_resume( $p ) . '. Les prix ci-dessous en tiennent compte.' : $txt;
}, 10, 2 );

/* Code saisi sur Mon abonnement */
add_filter( 'mcie_promo_appliquer', function ( $r, $user_id, $code ) {
	$code = mciel_promo_code_propre( $code );
	$all  = mciel_promos();
	$u    = get_userdata( $user_id );
	$why  = mciel_promo_refus( $all[ $code ] ?? null, 'abonnement', $u ? $u->user_email : '', (int) $user_id );
	if ( $why ) { return new WP_Error( 'promo', $why ); }
	$p = $all[ $code ];
	if ( (string) get_user_meta( $user_id, 'mcie_promo', true ) === $code || ( $p['permanent'] && (string) get_user_meta( $user_id, 'mciel_code_promo', true ) === $code && get_user_meta( $user_id, 'mciel_promo_permanent', true ) ) ) { return 'Ce code est déjà appliqué à votre compte.'; }
	mciel_promo_attribuer( $user_id, $p );
	return 'Code ' . $code . ' appliqué : ' . mciel_promo_resume( $p ) . '.';
}, 10, 3 );

/** Donne à un compte les avantages d'un code (réduction, applications, groupes, essai, expiration) */
function mciel_promo_attribuer( $user_id, $p, $compter = true ) {
	update_user_meta( $user_id, 'mciel_code_promo', $p['code'] );
	if ( $p['permanent'] ) {
		update_user_meta( $user_id, 'mciel_promo_permanent', 1 );
		/* compte existant (essai en cours ou terminé) : accès permanent, sans date de fin ni carte */
		if ( get_user_meta( $user_id, 'mciel_essai_fin', true ) ) {
			delete_user_meta( $user_id, 'mciel_essai_fin' );
			delete_user_meta( $user_id, 'mciel_essai_desactive' );
			delete_user_meta( $user_id, 'mcie_carte_requise' );
			delete_user_meta( $user_id, 'mciel_desactive' );
			if ( function_exists( 'mciel_exp_appliquer' ) && ! $p['validite_mois'] ) { mciel_exp_appliquer( $user_id, 0 ); }
		}
	}
	if ( 'aucune' !== $p['type'] ) {
		update_user_meta( $user_id, 'mcie_promo', $p['code'] );
		update_user_meta( $user_id, 'mcie_promo_periodes', 0 );
	}
	if ( $p['essai_plus'] && ( $fin = (int) get_user_meta( $user_id, 'mciel_essai_fin', true ) ) && $fin > time() ) {
		$fin += (int) $p['essai_plus'] * DAY_IN_SECONDS;
		update_user_meta( $user_id, 'mciel_essai_fin', $fin );
		if ( function_exists( 'mciel_set_expire' ) ) { mciel_set_expire( $user_id, $fin ); }
	}
	if ( $p['validite_mois'] && function_exists( 'mciel_exp_appliquer' ) ) {
		mciel_exp_appliquer( $user_id, strtotime( '+' . (int) $p['validite_mois'] . ' month' ) );
	}
	$u = get_userdata( $user_id );
	if ( $u && ( $p['apps'] || $p['groupes'] ) ) {
		$ids  = function_exists( 'mciel_wp_ldap_ids' ) ? mciel_wp_ldap_ids( $user_id ) : null;
		$conn = $ids ? mciel_connect( true ) : null;
		if ( $conn && ! is_wp_error( $conn ) ) {
			$groups = mciel_ldap_groups( $conn );
			$apps   = in_array( '*', $p['apps'], true ) ? mciel_apps() : array_filter( array_map( 'mciel_app_by_name', $p['apps'] ) );
			foreach ( $apps as $a ) { mciel_grant_app( $conn, $groups, $a, $ids[0], $ids[1], true ); }
			foreach ( $p['groupes'] as $cn ) {
				if ( isset( $groups[ $cn ] ) && ! mciel_group_protected( $cn ) && mciel_valid_group_name( $cn ) ) { mciel_set_membership( $conn, $groups[ $cn ], $ids[0], $ids[1], true ); }
			}
			mciel_refresh_user( $conn, $ids[0], $ids[1] );
			ldap_unbind( $conn );
		}
	}
	if ( $compter ) { mciel_promo_compter( $p['code'] ); }
}

/* Période payée avec la remise (virement, PayPal, carte) : comptée pour « 1re période » / « N périodes » */
add_action( 'mcie_abo_active', function ( $user_id ) {
	if ( get_user_meta( $user_id, 'mcie_promo', true ) ) {
		update_user_meta( $user_id, 'mcie_promo_periodes', (int) get_user_meta( $user_id, 'mcie_promo_periodes', true ) + 1 );
	}
}, 5 );

/* ------------------------------------------------------------------ */
/* Enregistrement depuis la page Comptes et applications               */
/* ------------------------------------------------------------------ */
function mciel_promo_from_post( $in ) {
	$d   = mciel_promo_defaut();
	$ymd = function ( $s ) { $s = sanitize_text_field( (string) $s ); return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s ) ? $s : ''; };
	$p   = array(
		'code'          => mciel_promo_code_propre( $in['code'] ?? '' ),
		'actif'         => empty( $in['actif'] ) ? 0 : 1,
		'note'          => sanitize_text_field( $in['note'] ?? '' ),
		'type'          => array_key_exists( $in['type'] ?? '', mciel_promo_types() ) ? $in['type'] : 'aucune',
		'valeur'        => round( max( 0, (float) str_replace( ',', '.', (string) ( $in['valeur'] ?? 0 ) ) ), 2 ),
		'plans'         => array_values( array_intersect( array_map( 'sanitize_key', (array) ( $in['plans'] ?? array() ) ), array_keys( function_exists( 'mcie_plans' ) ? mcie_plans( 0 ) : array() ) ) ),
		'cumul'         => empty( $in['cumul'] ) ? 0 : 1,
		'duree'         => array_key_exists( $in['duree'] ?? '', mciel_promo_durees() ) ? $in['duree'] : 'once',
		'periodes'      => max( 1, min( 36, (int) ( $in['periodes'] ?? 1 ) ) ),
		'permanent'     => empty( $in['permanent'] ) ? 0 : 1,
		'essai_plus'    => max( 0, min( 365, (int) ( $in['essai_plus'] ?? 0 ) ) ),
		'validite_mois' => max( 0, min( 120, (int) ( $in['validite_mois'] ?? 0 ) ) ),
		'apps'          => ! empty( $in['apps_toutes'] ) ? array( '*' ) : array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $in['apps'] ?? array() ) ), 'mciel_app_by_name' ) ),
		'groupes'       => array_values( array_filter( array_map( function ( $g ) { $g = strtolower( trim( $g ) ); return mciel_valid_group_name( $g ) && ! mciel_group_protected( $g ) ? $g : ''; }, explode( ',', (string) ( $in['groupes'] ?? '' ) ) ) ) ),
		'debut'         => $ymd( $in['debut'] ?? '' ),
		'expire'        => $ymd( $in['expire'] ?? '' ),
		'max'           => max( 0, (int) ( $in['max'] ?? 0 ) ),
		'cible'         => array_key_exists( $in['cible'] ?? '', mciel_promo_cibles() ) ? $in['cible'] : 'tous',
		'domaines'      => implode( ', ', array_filter( array_map( function ( $d ) { return preg_replace( '/[^a-z0-9.@-]/', '', strtolower( trim( $d ) ) ); }, explode( ',', (string) ( $in['domaines'] ?? '' ) ) ) ) ),
	);
	if ( 'pourcent' === $p['type'] ) { $p['valeur'] = min( 100, $p['valeur'] ); }
	if ( 'aucune' === $p['type'] ) { $p['valeur'] = 0; }
	if ( $p['permanent'] ) { $p['cible'] = 'inscription'; }
	return $p;
}

/** Code aléatoire lisible (sans 0/O ni 1/I) */
function mciel_promo_generer( $prefixe = '' ) {
	$c = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	$s = '';
	for ( $i = 0; $i < 6; $i++ ) { $s .= $c[ random_int( 0, strlen( $c ) - 1 ) ]; }
	return mciel_promo_code_propre( ( $prefixe ? $prefixe . '-' : '' ) . $s );
}

/** Traitement des formulaires de l'onglet (appelé par la page Comptes) */
function mciel_promos_post( $do ) {
	$code = mciel_promo_code_propre( wp_unslash( $_POST['code'] ?? '' ) ); // phpcs:ignore
	$all  = mciel_promos();
	if ( 'promo_save' === $do ) {
		$p    = mciel_promo_from_post( wp_unslash( $_POST ) ); // phpcs:ignore
		$orig = mciel_promo_code_propre( wp_unslash( $_POST['orig'] ?? '' ) ); // phpcs:ignore
		if ( '' === $p['code'] ) { $p['code'] = mciel_promo_generer(); }
		if ( strlen( $p['code'] ) < 3 ) { mciel_comptes_back( array( 'onglet' => 'promos', 'pcode' => $orig ? $orig : 'nouveau' ), 'Le code doit faire au moins 3 caractères (lettres, chiffres, tiret).', 'err' ); }
		if ( $p['code'] !== $orig && isset( $all[ $p['code'] ] ) ) { mciel_comptes_back( array( 'onglet' => 'promos', 'pcode' => $orig ? $orig : 'nouveau' ), 'Le code ' . $p['code'] . ' existe déjà.', 'err' ); }
		if ( 'aucune' !== $p['type'] && $p['valeur'] <= 0 ) { mciel_comptes_back( array( 'onglet' => 'promos', 'pcode' => $orig ? $orig : 'nouveau' ), 'Indiquez la valeur de la réduction.', 'err' ); }
		if ( $p['debut'] && $p['expire'] && $p['expire'] < $p['debut'] ) { mciel_comptes_back( array( 'onglet' => 'promos', 'pcode' => $orig ? $orig : 'nouveau' ), 'La date de fin est avant la date de début.', 'err' ); }
		$p['cree']    = $orig && isset( $all[ $orig ] ) ? (int) $all[ $orig ]['cree'] : time();
		$p['modifie'] = time();
		if ( $orig && $orig !== $p['code'] && isset( $all[ $orig ] ) ) { /* code renommé : compteur et comptes suivent */
			mciel_promo_delete( $orig );
			$u = mciel_promo_used();
			if ( isset( $u[ $orig ] ) ) { $u[ $p['code'] ] = $u[ $orig ]; unset( $u[ $orig ] ); update_option( 'mciel_promos_used', $u, false ); }
			foreach ( array( 'mcie_promo', 'mciel_code_promo' ) as $mk ) {
				foreach ( get_users( array( 'meta_key' => $mk, 'meta_value' => $orig, 'fields' => 'ID' ) ) as $uid ) { update_user_meta( $uid, $mk, $p['code'] ); } // phpcs:ignore
			}
		}
		mciel_promo_save( $p );
		mciel_comptes_back( array( 'onglet' => 'promos' ), 'Code ' . $p['code'] . ' enregistré : ' . mciel_promo_resume( $p ) . '.' );
	}
	if ( ! isset( $all[ $code ] ) ) { mciel_comptes_back( array( 'onglet' => 'promos' ), 'Code introuvable.', 'err' ); }
	if ( 'promo_toggle' === $do ) {
		$p          = $all[ $code ];
		$p['actif'] = $p['actif'] ? 0 : 1;
		mciel_promo_save( $p );
		mciel_comptes_back( array( 'onglet' => 'promos' ), 'Code ' . $code . ( $p['actif'] ? ' réactivé.' : ' désactivé : il n\'est plus accepté, et les comptes qui l\'utilisent repassent au prix normal à la prochaine période.' ) );
	}
	if ( 'promo_dupliquer' === $do ) {
		$p          = $all[ $code ];
		$p['code']  = mciel_promo_generer( preg_replace( '/-[A-Z0-9]{6}$/', '', $code ) );
		$p['cree']  = time();
		$p['actif'] = 0;
		mciel_promo_save( $p );
		mciel_comptes_back( array( 'onglet' => 'promos', 'pcode' => $p['code'] ), 'Copie créée (désactivée) : ' . $p['code'] . '. Vérifiez-la puis activez-la.' );
	}
	if ( 'promo_raz' === $do ) {
		$u = mciel_promo_used();
		unset( $u[ $code ] );
		update_option( 'mciel_promos_used', $u, false );
		mciel_comptes_back( array( 'onglet' => 'promos' ), 'Compteur du code ' . $code . ' remis à zéro.' );
	}
	if ( 'promo_suppr' === $do ) {
		mciel_promo_delete( $code );
		mciel_comptes_back( array( 'onglet' => 'promos' ), 'Code ' . $code . ' supprimé. Les comptes qui l\'utilisaient repassent au prix normal.' );
	}
}

/** Comptes qui utilisent un code */
function mciel_promo_comptes( $code ) {
	return get_users( array( 'meta_key' => 'mciel_code_promo', 'meta_value' => $code, 'number' => 200, 'fields' => array( 'ID', 'display_name', 'user_login' ) ) ); // phpcs:ignore
}

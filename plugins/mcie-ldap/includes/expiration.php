<?php
/**
 * wp-admin › Utilisateurs : option « Expiration du compte ».
 *
 * - Fiche d'un utilisateur (Modifier) : date d'expiration, raccourcis +1 mois / +3 mois / +1 an, « sans expiration ».
 * - Liste des utilisateurs : colonne « Expiration » et actions groupées (+1 mois, +1 an, sans expiration).
 * - La date est écrite dans l'annuaire du Synology (shadowExpire) : NAS, applications et partages suivent.
 * - À la date prévue, le compte est désactivé (annuaire + site) par la vérification horaire ;
 *   une nouvelle date dans le futur le réactive.
 * Réservé aux administrateurs (capacité promote_users). Jamais sur un compte d'administration du NAS.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Fin de journée (fuseau du site) d'une date AAAA-MM-JJ, ou 0 */
function mciel_exp_ts( $ymd ) {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $ymd ) ) { return 0; }
	try {
		$d = new DateTime( $ymd . ' 23:59:59', wp_timezone() );
		return $d->getTimestamp();
	} catch ( Exception $e ) { return 0; }
}

/** Retire l'expiration dans l'annuaire (shadowExpire supprimé, indicateur Samba « D » retiré) */
function mciel_ldap_sans_expiration( $user_id ) {
	$ids = mciel_wp_ldap_ids( $user_id );
	if ( ! $ids ) { return; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return; }
	@ldap_mod_del( $conn, $ids[1], array( 'shadowExpire' => array() ) ); // phpcs:ignore -- absent : ignoré
	$sr = @ldap_read( $conn, $ids[1], '(objectClass=*)', array( 'sambaacctflags' ) ); // phpcs:ignore
	$e  = $sr ? ldap_get_entries( $conn, $sr ) : array();
	if ( isset( $e[0]['sambaacctflags'][0] ) && false !== strpos( $e[0]['sambaacctflags'][0], 'D' ) ) {
		@ldap_mod_replace( $conn, $ids[1], array( 'sambaAcctFlags' => '[' . str_pad( str_replace( 'D', '', trim( $e[0]['sambaacctflags'][0], '[] ' ) ), 11 ) . ']' ) ); // phpcs:ignore
	}
	ldap_unbind( $conn );
}

/** Date d'expiration lue dans l'annuaire (timestamp), 0 si aucune */
function mciel_ldap_expire_lue( $user_id ) {
	$ids = mciel_wp_ldap_ids( $user_id );
	if ( ! $ids ) { return 0; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return 0; }
	$sr = @ldap_read( $conn, $ids[1], '(objectClass=*)', array( 'shadowexpire' ) ); // phpcs:ignore
	$e  = $sr ? ldap_get_entries( $conn, $sr ) : array();
	ldap_unbind( $conn );
	$d = isset( $e[0]['shadowexpire'][0] ) ? (int) $e[0]['shadowexpire'][0] : 0;
	return $d > 1 ? $d * 86400 : ( 1 === $d ? 1 : 0 );
}

/**
 * 1.39.3 : compte qui n'expire jamais (accès illimité). Par défaut : l'adresse contact@inframcie.fr
 * (filtre mciel_comptes_permanents) et les comptes illimités du thème INFRAMCIE (mcie_abo_type).
 * $user_id : compte WordPress (0 si aucun) ; $mail / $uid : compte de l'annuaire jamais connecté au site.
 */
function mciel_compte_permanent( $user_id, $mail = '', $uid = '' ) {
	$mails = array_map( 'strtolower', (array) apply_filters( 'mciel_comptes_permanents', function_exists( 'mcie_abo_illimites_mails' ) ? mcie_abo_illimites_mails() : array( 'contact@inframcie.fr' ) ) );
	$logins = function_exists( 'mcie_abo_illimites' ) ? mcie_abo_illimites() : array();
	if ( $user_id ) {
		if ( function_exists( 'mcie_abo_type' ) && 'illimite' === mcie_abo_type( $user_id ) ) { return true; }
		$u = get_userdata( (int) $user_id );
		if ( $u && ( in_array( strtolower( (string) $u->user_email ), $mails, true ) || in_array( strtolower( $u->user_login ), $logins, true ) ) ) { return true; }
	}
	if ( '' !== $mail && in_array( strtolower( trim( (string) $mail ) ), $mails, true ) ) { return true; }
	return '' !== $uid && in_array( strtolower( (string) $uid ), $logins, true );
}

/** 1.39.3 : retire toute expiration d'un compte permanent (site + annuaire), une fois par changement constaté */
function mciel_permanent_nettoyer( $user_id ) {
	$user_id = (int) $user_id;
	if ( ! $user_id || ! mciel_compte_permanent( $user_id ) ) { return; }
	$metas = array( 'mciel_expire_le', 'mciel_expire_desactive', 'mciel_essai_fin', 'mciel_essai_desactive' );
	$sale  = 'ok' !== get_user_meta( $user_id, 'mciel_permanent_ok', true );
	foreach ( $metas as $m ) { if ( '' !== (string) get_user_meta( $user_id, $m, true ) ) { $sale = true; delete_user_meta( $user_id, $m ); } }
	if ( ! $sale ) { return; }
	if ( function_exists( 'mciel_wp_ldap_ids' ) && mciel_wp_ldap_ids( $user_id ) ) { mciel_ldap_sans_expiration( $user_id ); }
	update_user_meta( $user_id, 'mciel_permanent_ok', 'ok' );
}

/** 1.39.3 : comptes permanents connus du site (par adresse e-mail) */
function mciel_permanents_run() {
	$mails = (array) apply_filters( 'mciel_comptes_permanents', function_exists( 'mcie_abo_illimites_mails' ) ? mcie_abo_illimites_mails() : array( 'contact@inframcie.fr' ) );
	foreach ( $mails as $m ) {
		$u = get_user_by( 'email', $m );
		if ( $u ) { mciel_permanent_nettoyer( $u->ID ); }
	}
}
add_action( 'mciel_essais_fin', 'mciel_permanents_run', 5 ); /* avant les contrôles de fin d'essai et d'expiration */
add_action( 'wp_login', function ( $login, $user ) { mciel_permanent_nettoyer( $user->ID ); }, 5, 2 );
add_action( 'admin_init', function () {
	if ( get_transient( 'mciel_permanents_vu' ) ) { return; }
	set_transient( 'mciel_permanents_vu', 1, 6 * HOUR_IN_SECONDS );
	mciel_permanents_run();
} );

/** Compte qu'on ne peut pas faire expirer depuis le site */
function mciel_exp_interdit( $user_id ) {
	if ( user_can( $user_id, 'promote_users' ) ) { return __( 'compte administrateur du site', 'mcie-ldap' ); }
	if ( mciel_compte_permanent( $user_id ) ) { return __( 'compte à accès permanent, il n\'expire jamais', 'mcie-ldap' ); } /* 1.39.3 */
	$ids = mciel_wp_ldap_ids( $user_id );
	if ( ! $ids ) { return ''; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return ''; }
	$why = '';
	foreach ( mciel_user_groups( mciel_ldap_groups( $conn ), $ids[0], $ids[1] ) as $cn ) {
		if ( mciel_group_protected( $cn ) ) { $why = sprintf( __( 'membre du groupe protégé « %s »', 'mcie-ldap' ), $cn ); }
	}
	ldap_unbind( $conn );
	return $why;
}

/**
 * Applique une expiration. $ts : timestamp de fin, 0 = sans expiration.
 * Retourne true ou WP_Error.
 */
function mciel_exp_appliquer( $user_id, $ts ) {
	$why = ( ! $ts && mciel_compte_permanent( $user_id ) ) ? '' : mciel_exp_interdit( $user_id ); /* 1.39.3 : « sans expiration » reste possible */
	if ( $why ) { return new WP_Error( 'mciel_exp', sprintf( __( 'Expiration impossible : %s.', 'mcie-ldap' ), $why ) ); }
	if ( ! $ts ) {
		delete_user_meta( $user_id, 'mciel_expire_le' );
		delete_user_meta( $user_id, 'mciel_expire_desactive' );
		mciel_ldap_sans_expiration( $user_id );
		return true;
	}
	update_user_meta( $user_id, 'mciel_expire_le', (int) $ts );
	if ( $ts > time() ) {
		delete_user_meta( $user_id, 'mciel_expire_desactive' );
		delete_user_meta( $user_id, 'mciel_essai_desactive' );
		delete_user_meta( $user_id, 'mciel_desactive' );
		$r = mciel_ldap_etat( $user_id, (int) $ts );
		return is_wp_error( $r ) && 'mciel_ids' !== $r->get_error_code() ? $r : true;
	}
	return mciel_exp_desactiver( $user_id );
}

function mciel_exp_desactiver( $user_id ) {
	if ( mciel_compte_permanent( $user_id ) ) { return new WP_Error( 'mciel_prot', __( 'Compte à accès permanent : il n\'expire jamais.', 'mcie-ldap' ) ); } /* 1.39.3 */
	$r = mciel_ldap_etat( $user_id, 0 );
	if ( is_wp_error( $r ) && 'mciel_prot' === $r->get_error_code() ) { return $r; }
	update_user_meta( $user_id, 'mciel_expire_desactive', time() );
	if ( class_exists( 'WP_Session_Tokens' ) ) { WP_Session_Tokens::get_instance( $user_id )->destroy_all(); }
	return true;
}

/* ------------------------------------------------------------------ */
/* Fiche utilisateur                                                   */
/* ------------------------------------------------------------------ */
function mciel_exp_section( $user ) {
	if ( ! current_user_can( 'promote_users' ) ) { return; }
	$ts    = (int) get_user_meta( $user->ID, 'mciel_expire_le', true );
	$essai = (int) get_user_meta( $user->ID, 'mciel_essai_fin', true );
	$ldap  = mciel_wp_ldap_ids( $user->ID ) ? mciel_ldap_expire_lue( $user->ID ) : 0;
	$off   = get_user_meta( $user->ID, 'mciel_expire_desactive', true ) || get_user_meta( $user->ID, 'mciel_essai_desactive', true );
	$why   = mciel_exp_interdit( $user->ID );
	$val   = $ts ? wp_date( 'Y-m-d', $ts ) : '';
	wp_nonce_field( 'mciel_exp_' . $user->ID, '_mciel_exp' );
	?>
	<h2 id="expiration"><?php esc_html_e( 'Expiration du compte', 'mcie-ldap' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th><label for="mciel-exp"><?php esc_html_e( 'Le compte expire le', 'mcie-ldap' ); ?></label></th>
			<td>
				<?php if ( $why ) : ?>
					<p><em><?php echo esc_html( sprintf( __( 'Pas d\'expiration possible : %s.', 'mcie-ldap' ), $why ) ); ?></em></p>
				<?php else : ?>
				<input type="date" id="mciel-exp" name="mciel_expire_le" value="<?php echo esc_attr( $val ); ?>" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
				<span class="mciel-exp-raccourcis">
					<?php foreach ( array( '+1 month' => '+1 mois', '+3 months' => '+3 mois', '+6 months' => '+6 mois', '+1 year' => '+1 an', '+2 years' => '+2 ans (BTS SIO)' ) as $k => $l ) : ?>
					<button type="button" class="button" data-plus="<?php echo esc_attr( wp_date( 'Y-m-d', strtotime( $k, max( time(), $ts ) ) ) ); ?>"><?php echo esc_html( $l ); ?></button>
					<?php endforeach; ?>
					<button type="button" class="button-link" data-plus=""><?php esc_html_e( 'Sans expiration', 'mcie-ldap' ); ?></button>
				</span>
				<p class="description">
					<?php esc_html_e( 'À cette date (fin de journée), le compte est désactivé sur le site et sur le Synology (DSM, applications, partages). Une nouvelle date dans le futur le réactive. Vide = sans expiration.', 'mcie-ldap' ); ?>
				</p>
				<?php endif; ?>
				<ul class="mciel-exp-etat">
					<li><?php esc_html_e( 'État :', 'mcie-ldap' ); ?> <b><?php echo esc_html( $off ? __( 'désactivé (expiré)', 'mcie-ldap' ) : ( $ts && $ts < time() ? __( 'expiré', 'mcie-ldap' ) : __( 'actif', 'mcie-ldap' ) ) ); ?></b></li>
					<?php if ( $essai ) : ?><li><?php echo esc_html( sprintf( __( 'Essai gratuit : fin le %s', 'mcie-ldap' ), wp_date( 'd/m/Y H:i', $essai ) ) ); ?></li><?php endif; ?>
					<?php if ( function_exists( 'mcie_abo_get' ) && ( $a = mcie_abo_get( $user->ID ) ) && 'actif' === $a['statut'] ) : ?><li><?php echo esc_html( sprintf( __( 'Abonnement actif jusqu\'au %s', 'mcie-ldap' ), wp_date( 'd/m/Y', $a['fin'] ) ) ); ?></li><?php endif; ?>
					<?php if ( mciel_wp_ldap_ids( $user->ID ) ) : ?><li><?php echo esc_html( sprintf( __( 'Annuaire du Synology : %s', 'mcie-ldap' ), 1 === $ldap ? __( 'compte désactivé', 'mcie-ldap' ) : ( $ldap ? sprintf( __( 'expire le %s', 'mcie-ldap' ), gmdate( 'd/m/Y', $ldap - 86400 ) ) : __( 'sans expiration', 'mcie-ldap' ) ) ) ); ?></li>
					<?php else : ?><li><?php esc_html_e( 'Compte local (non relié à l\'annuaire) : l\'expiration ne s\'applique qu\'au site.', 'mcie-ldap' ); ?></li><?php endif; ?>
				</ul>
			</td>
		</tr>
	</table>
	<style>.mciel-exp-raccourcis{display:inline-flex;flex-wrap:wrap;gap:6px;margin-left:8px;vertical-align:middle}.mciel-exp-etat{margin:8px 0 0;color:#50575e}</style>
	<script>document.querySelectorAll('.mciel-exp-raccourcis [data-plus]').forEach(function(b){b.addEventListener('click',function(){document.getElementById('mciel-exp').value=b.getAttribute('data-plus');});});</script>
	<?php
}
add_action( 'edit_user_profile', 'mciel_exp_section', 20 );
add_action( 'show_user_profile', 'mciel_exp_section', 20 );

add_action( 'user_profile_update_errors', function ( $errors, $update, $user ) {
	if ( ! $update || empty( $user->ID ) || ! isset( $_POST['_mciel_exp'] ) || ! current_user_can( 'promote_users' ) ) { return; }
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_mciel_exp'] ) ), 'mciel_exp_' . $user->ID ) || ! isset( $_POST['mciel_expire_le'] ) ) { return; }
	$raw = sanitize_text_field( wp_unslash( $_POST['mciel_expire_le'] ) );
	$ts  = '' === $raw ? 0 : mciel_exp_ts( $raw );
	if ( '' !== $raw && ! $ts ) { $errors->add( 'mciel_exp', __( '<strong>Expiration</strong> : date invalide.', 'mcie-ldap' ) ); return; }
	$old = (int) get_user_meta( $user->ID, 'mciel_expire_le', true );
	if ( $ts === $old ) { return; }
	$r = mciel_exp_appliquer( $user->ID, $ts );
	if ( is_wp_error( $r ) ) { $errors->add( 'mciel_exp', '<strong>' . esc_html__( 'Expiration', 'mcie-ldap' ) . '</strong> : ' . esc_html( $r->get_error_message() ) ); }
}, 10, 3 );

/* ------------------------------------------------------------------ */
/* Liste des utilisateurs : colonne et actions groupées                */
/* ------------------------------------------------------------------ */
add_filter( 'manage_users_columns', function ( $c ) {
	if ( current_user_can( 'promote_users' ) ) { $c['mciel_exp'] = __( 'Expiration', 'mcie-ldap' ); }
	return $c;
} );
/**
 * Expirations lues dans l'annuaire du Synology (shadowExpire), pour tous les comptes en une recherche :
 * uid => jours depuis 1970 (1 = compte désactivé). Cache 5 minutes.
 */
function mciel_ldap_expirations( $refresh = false ) {
	$c = $refresh ? false : get_transient( 'mciel_ldap_exp' );
	if ( is_array( $c ) ) { return $c; }
	$out  = array();
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return $out; }
	$sr = @ldap_search( $conn, mciel_dn( 'users_dn' ), '(&(objectClass=posixAccount)(shadowExpire=*))', array( 'uid', 'shadowexpire' ), 0, 5000 ); // phpcs:ignore
	if ( $sr ) {
		$e = ldap_get_entries( $conn, $sr );
		for ( $i = 0; $i < (int) $e['count']; $i++ ) {
			$uid = strtolower( (string) ( $e[ $i ]['uid'][0] ?? '' ) );
			$d   = (int) ( $e[ $i ]['shadowexpire'][0] ?? -1 );
			if ( '' !== $uid && $d > 0 ) { $out[ $uid ] = $d; }
		}
	}
	ldap_unbind( $conn );
	set_transient( 'mciel_ldap_exp', $out, 5 * MINUTE_IN_SECONDS );
	return $out;
}

/** Expiration Synology d'un utilisateur WordPress : null (non relié), 0 (aucune), 1 (désactivé) ou timestamp de fin */
function mciel_exp_synology( $user_id, $map = null ) {
	$ids = mciel_wp_ldap_ids( $user_id );
	if ( ! $ids ) { return null; }
	$map = null === $map ? mciel_ldap_expirations() : $map;
	$d   = (int) ( $map[ $ids[0] ] ?? 0 );
	if ( ! $d ) { return 0; }
	return 1 === $d ? 1 : $d * 86400 - 1; /* dernier instant du jour précédent la date d'expiration */
}

/* Tout changement fait par le site rafraîchit le cache */
foreach ( array( 'mcie_abo_active', 'mcie_abo_annule' ) as $mciel_h ) { add_action( $mciel_h, function () { delete_transient( 'mciel_ldap_exp' ); }, 99 ); }
add_action( 'updated_user_meta', function ( $mid, $uid, $key ) { if ( in_array( $key, array( 'mciel_expire_le', 'mciel_expire_desactive', 'mciel_essai_desactive' ), true ) ) { delete_transient( 'mciel_ldap_exp' ); } }, 10, 3 );
add_action( 'load-users.php', function () { if ( isset( $_GET['mciel_exp_ok'] ) || isset( $_GET['mciel_exp_maj'] ) ) { delete_transient( 'mciel_ldap_exp' ); } } ); // phpcs:ignore

add_filter( 'manage_users_custom_column', function ( $out, $col, $uid ) {
	if ( 'mciel_exp' !== $col ) { return $out; }
	/* 1. Annuaire du Synology (source de vérité pour le NAS) */
	$syno = mciel_exp_synology( $uid );
	$url  = get_edit_user_link( $uid ) . '#expiration';
	$tag  = ' <span class="mciel-src" title="' . esc_attr__( 'Lu dans le LDAP Server du Synology', 'mcie-ldap' ) . '">Synology</span>';
	if ( 1 === $syno || ( $syno && $syno < time() ) ) {
		return '<a href="' . esc_url( $url ) . '" style="color:#b32d2e;font-weight:600">' . esc_html( 1 === $syno ? __( 'Désactivé', 'mcie-ldap' ) : sprintf( __( 'Expiré le %s', 'mcie-ldap' ), wp_date( 'd/m/Y', $syno ) ) ) . '</a>' . $tag;
	}
	if ( $syno ) {
		$wp  = (int) get_user_meta( $uid, 'mciel_expire_le', true );
		$dif = $wp && wp_date( 'Y-m-d', $wp ) !== wp_date( 'Y-m-d', $syno ) ? '<br><small style="color:#996800">' . esc_html( sprintf( __( 'site : %s', 'mcie-ldap' ), wp_date( 'd/m/Y', $wp ) ) ) . '</small>' : '';
		return '<a href="' . esc_url( $url ) . '"' . ( $syno - time() < 7 * DAY_IN_SECONDS ? ' style="color:#996800;font-weight:600"' : '' ) . '>' . esc_html( wp_date( 'd/m/Y', $syno ) ) . '</a>' . $tag . $dif;
	}
	/* 2. Sinon : dates connues du site (comptes locaux, essais) */
	$ts    = (int) get_user_meta( $uid, 'mciel_expire_le', true );
	$essai = (int) get_user_meta( $uid, 'mciel_essai_fin', true );
	$off   = get_user_meta( $uid, 'mciel_expire_desactive', true ) || get_user_meta( $uid, 'mciel_essai_desactive', true ) || get_user_meta( $uid, 'mciel_desactive', true );
	$url   = get_edit_user_link( $uid ) . '#expiration';
	if ( $off ) { return '<a href="' . esc_url( $url ) . '" style="color:#b32d2e;font-weight:600">' . esc_html__( 'Désactivé', 'mcie-ldap' ) . '</a>'; }
	if ( $ts ) { return '<a href="' . esc_url( $url ) . '"' . ( $ts - time() < 7 * DAY_IN_SECONDS ? ' style="color:#996800;font-weight:600"' : '' ) . '>' . esc_html( wp_date( 'd/m/Y', $ts ) ) . '</a>'; }
	if ( $essai ) { return '<a href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( 'Essai → %s', 'mcie-ldap' ), wp_date( 'd/m/Y', $essai ) ) ) . '</a>'; }
	return '<a href="' . esc_url( $url ) . '" style="color:#8c8f94">—</a>';
}, 10, 3 );

add_action( 'admin_head-users.php', function () {
	echo '<style>.column-mciel_exp{width:130px}.mciel-src{display:inline-block;margin-left:4px;padding:0 6px;border-radius:9px;background:#e7f0ff;color:#1d4ed8;font-size:10px;line-height:17px;font-weight:600;vertical-align:middle}</style>';
} );
add_action( 'manage_users_extra_tablenav', function ( $which ) {
	if ( 'top' !== $which || ! current_user_can( 'promote_users' ) ) { return; }
	echo '<div class="alignleft actions"><a class="button" href="' . esc_url( add_query_arg( 'mciel_exp_maj', 1, admin_url( 'users.php' ) ) ) . '" title="' . esc_attr__( 'Relire les dates d\'expiration dans le LDAP Server du Synology', 'mcie-ldap' ) . '">' . esc_html__( 'Actualiser les expirations (Synology)', 'mcie-ldap' ) . '</a></div>';
} );

add_filter( 'bulk_actions-users', function ( $a ) {
	if ( current_user_can( 'promote_users' ) ) {
		$a['mciel_exp_1m'] = __( 'Expiration : +1 mois', 'mcie-ldap' );
		$a['mciel_exp_1a'] = __( 'Expiration : +1 an', 'mcie-ldap' );
		$a['mciel_exp_0']  = __( 'Expiration : aucune', 'mcie-ldap' );
	}
	return $a;
} );
add_filter( 'handle_bulk_actions-users', function ( $to, $action, $ids ) {
	if ( 0 !== strpos( $action, 'mciel_exp_' ) || ! current_user_can( 'promote_users' ) ) { return $to; }
	$ok = 0; $ko = 0;
	foreach ( array_map( 'intval', (array) $ids ) as $uid ) {
		$cur = (int) get_user_meta( $uid, 'mciel_expire_le', true );
		$ts  = 'mciel_exp_0' === $action ? 0 : strtotime( 'mciel_exp_1m' === $action ? '+1 month' : '+1 year', max( time(), $cur ) );
		$r   = mciel_exp_appliquer( $uid, $ts );
		is_wp_error( $r ) ? $ko++ : $ok++;
	}
	return add_query_arg( array( 'mciel_exp_ok' => $ok, 'mciel_exp_ko' => $ko ), $to );
}, 10, 3 );
add_action( 'admin_notices', function () {
	if ( ! isset( $_GET['mciel_exp_ok'] ) ) { return; } // phpcs:ignore
	$ok = (int) $_GET['mciel_exp_ok']; $ko = (int) ( $_GET['mciel_exp_ko'] ?? 0 ); // phpcs:ignore
	printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $ko ? 'warning' : 'success', esc_html( sprintf( __( 'Expiration mise à jour pour %1$d compte(s).%2$s', 'mcie-ldap' ), $ok, $ko ? ' ' . sprintf( __( '%d compte(s) ignoré(s) : administrateurs ou comptes protégés.', 'mcie-ldap' ), $ko ) : '' ) ) );
} );

/* ------------------------------------------------------------------ */
/* À la date prévue : désactivation (vérification horaire)             */
/* ------------------------------------------------------------------ */
function mciel_exp_run() {
	$users = get_users( array( 'meta_key' => 'mciel_expire_le', 'meta_value' => time(), 'meta_compare' => '<', 'meta_type' => 'NUMERIC', 'number' => 200 ) );
	foreach ( $users as $u ) {
		if ( get_user_meta( $u->ID, 'mciel_expire_desactive', true ) || user_can( $u->ID, 'promote_users' ) || mciel_compte_permanent( $u->ID ) ) { continue; }
		$r = mciel_exp_desactiver( $u->ID );
		if ( is_wp_error( $r ) ) { continue; }
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		wp_mail( $u->user_email, "[$site] " . __( 'Votre compte a expiré', 'mcie-ldap' ),
			sprintf( "Bonjour %s,\n\nVotre compte %s est arrivé à sa date d'expiration : il est désactivé sur le site, le NAS et les applications. Vos données sont conservées.\nPour le prolonger, contactez l'administrateur du site.\n\n-- \n%s\n", $u->display_name, $u->user_login, $site ) );
	}
}
add_action( 'mciel_essais_fin', 'mciel_exp_run' ); /* même tâche horaire que la fin des essais */
add_action( 'wp_login', function ( $login, $user ) {
	$ts = (int) get_user_meta( $user->ID, 'mciel_expire_le', true );
	if ( $ts && $ts < time() && ! get_user_meta( $user->ID, 'mciel_expire_desactive', true ) ) { mciel_exp_run(); }
}, 21, 2 );

/* Compte expiré : connexion refusée (l'administrateur le prolonge depuis Utilisateurs) */
add_filter( 'authenticate', function ( $user ) {
	if ( $user instanceof WP_User ) {
		$ts = (int) get_user_meta( $user->ID, 'mciel_expire_le', true );
		$abo = get_user_meta( $user->ID, 'mciel_essai_fin', true ) || ( function_exists( 'mcie_abo_get' ) && mcie_abo_get( $user->ID ) );
		$syn = ( ! $abo && mciel_wp_ldap_ids( $user->ID ) ) ? mciel_ldap_expire_lue( $user->ID ) : 0; /* date fixée dans DSM */
		$syn_exp = 1 === $syn || ( $syn > 1 && $syn <= time() );
		if ( ( get_user_meta( $user->ID, 'mciel_expire_desactive', true ) || ( $ts && $ts < time() ) || $syn_exp ) && ! user_can( $user->ID, 'promote_users' ) ) {
			return new WP_Error( 'mciel_expire_le', __( '<strong>Compte expiré.</strong> Contactez l\'administrateur du site pour le prolonger.', 'mcie-ldap' ) );
		}
	}
	return $user;
}, 102 );

/* ------------------------------------------------------------------ */
/* Durées de validité automatiques à l'inscription                     */
/* (ex. : étudiants BTS SIO 1 / SIO 2 de l'école ESUP : 2 ans)          */
/* ------------------------------------------------------------------ */
/** Règles : établissement (contient) | profils ou classes (sio1, sio2…) | durée en mois */
function mciel_validite_texte() {
	$t = get_option( 'mciel_validite', null );
	/* 1.39.0 : règle ESUP 24 mois supprimée (ESUP = essai de 15 jours comme tout le monde) : plus de règle par défaut, les lignes ESUP enregistrées sont ignorées */
	$t = null === $t ? '' : (string) $t;
	return implode( "\n", array_map( function ( $l ) { return preg_match( '/^\s*[^#].*\besup\b/i', $l ) ? '# (règle ESUP supprimée, 1.39.0) ' . $l : $l; }, preg_split( '/\r\n|\r|\n/', $t ) ) );
}
function mciel_validite_regles() {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', mciel_validite_texte() ) as $l ) {
		$l = trim( $l );
		if ( '' === $l || '#' === $l[0] ) { continue; }
		$p = array_map( 'trim', explode( '|', $l ) ) + array( '', '', '' );
		$m = (int) $p[2];
		if ( '' === $p[0] || $m < 1 || $m > 120 ) { continue; }
		$out[] = array( 'etab' => $p[0], 'profils' => array_filter( array_map( 'trim', explode( ',', strtolower( $p[1] ) ) ) ), 'mois' => $m, 'ligne' => $l );
	}
	return $out;
}

/** Règle applicable à une inscription (établissement, profil, classe), sinon null */
function mciel_validite_pour( $f ) {
	$etab = strtolower( remove_accents( (string) ( $f['structure'] ?? '' ) ) );
	$cls  = strtolower( remove_accents( (string) ( $f['profil'] ?? '' ) . ' ' . preg_replace( '/\s+/', '', (string) ( $f['classe'] ?? '' ) ) ) );
	foreach ( mciel_validite_regles() as $r ) {
		$hit = false;
		foreach ( array_filter( array_map( 'trim', explode( '/', strtolower( remove_accents( $r['etab'] ) ) ) ) ) as $e ) { /* plusieurs noms possibles : « ESUP Paris / ESUP Puteaux » */
			$e = preg_replace( '/\s+/', '\\s+', preg_quote( $e, '/' ) );
			if ( preg_match( '/(^|[^a-z0-9])' . $e . '([^a-z0-9]|$)/', $etab ) ) { $hit = true; } /* mots entiers : « ESUP » ≠ « ENSUP » */
		}
		if ( ! $hit ) { continue; }
		if ( $r['profils'] ) {
			$ok = false;
			foreach ( $r['profils'] as $pr ) { if ( false !== strpos( $cls, str_replace( ' ', '', $pr ) ) ) { $ok = true; } }
			if ( ! $ok ) { continue; }
		}
		return $r;
	}
	return null;
}

add_action( 'mciel_account_created', function ( $uid, $dn, $f ) {
	$u = get_user_by( 'login', $uid );
	if ( ! $u ) { return; }
	if ( ! empty( $f['structure'] ) ) { update_user_meta( $u->ID, 'mcie_etablissement', sanitize_text_field( $f['structure'] ) ); }
	if ( ! empty( $f['profil'] ) ) { update_user_meta( $u->ID, 'mcie_profil', sanitize_key( $f['profil'] ) ); }
	if ( ! empty( $f['classe'] ) ) { update_user_meta( $u->ID, 'mcie_classe', sanitize_text_field( $f['classe'] ) ); }
	$r = mciel_validite_pour( $f );
	if ( ! $r ) { return; }
	/* Compte de l'établissement : pas d'essai ni de paiement, validité fixe */
	delete_user_meta( $u->ID, 'mciel_essai_fin' );
	delete_user_meta( $u->ID, 'mcie_carte_requise' );
	$a = get_user_meta( $u->ID, 'mcie_abo', true );
	if ( is_array( $a ) && in_array( $a['statut'] ?? '', array( 'attente', '' ), true ) ) { delete_user_meta( $u->ID, 'mcie_abo' ); }
	$fin = strtotime( '+' . $r['mois'] . ' months' );
	update_user_meta( $u->ID, 'mciel_validite_regle', $r['ligne'] );
	mciel_exp_appliquer( $u->ID, mciel_exp_ts( wp_date( 'Y-m-d', $fin ) ) );
}, 40, 3 );

/* Raccourci +2 ans dans la fiche et action groupée */
add_filter( 'bulk_actions-users', function ( $a ) {
	if ( current_user_can( 'promote_users' ) ) { $a['mciel_exp_2a'] = __( 'Expiration : +2 ans (BTS SIO)', 'mcie-ldap' ); }
	return $a;
}, 11 );
add_filter( 'handle_bulk_actions-users', function ( $to, $action, $ids ) {
	if ( 'mciel_exp_2a' !== $action || ! current_user_can( 'promote_users' ) ) { return $to; }
	$ok = 0; $ko = 0;
	foreach ( array_map( 'intval', (array) $ids ) as $uid ) {
		$r = mciel_exp_appliquer( $uid, mciel_exp_ts( wp_date( 'Y-m-d', strtotime( '+2 years' ) ) ) );
		is_wp_error( $r ) ? $ko++ : $ok++;
	}
	return add_query_arg( array( 'mciel_exp_ok' => $ok, 'mciel_exp_ko' => $ko ), $to );
}, 11, 3 );

/* Réglage des règles (page Comptes et applications, onglet Codes promo) */
add_action( 'template_redirect', function () {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['mciel_validite_save'] ) || ! function_exists( 'mciel_comptes_can' ) || ! mciel_comptes_can() ) { return; }
	check_admin_referer( 'mciel_validite' );
	update_option( 'mciel_validite', sanitize_textarea_field( wp_unslash( $_POST['validite'] ?? '' ) ), false );
	set_transient( 'mciel_cflash_' . get_current_user_id(), array( 'ok', sprintf( __( '%d règle(s) de validité enregistrée(s).', 'mcie-ldap' ), count( mciel_validite_regles() ) ) ), 120 );
	wp_safe_redirect( wp_get_referer() ?: home_url( '/' ) );
	exit;
}, 4 );

function mciel_validite_panel() {
	?>
	<form method="post" class="panel"><?php wp_nonce_field( 'mciel_validite' ); ?><input type="hidden" name="mciel_validite_save" value="1">
		<h2>Durées de validité par établissement</h2>
		<p>Une ligne par règle : <code>établissement | profils ou classes | durée en mois</code>. À l'inscription, un compte qui correspond reçoit cette durée de validité (pas d'essai ni de paiement) ; la date est écrite dans le LDAP Server du Synology et le compte est désactivé à la fin.</p>
		<ul class="muted mciel-help">
			<li><b>établissement</b> : nom(s) recherché(s) dans le champ « Établissement », séparés par <code>/</code> (ex. <code>ESUP Paris / ESUP Puteaux</code> : « ESUP PARIS … (Puteaux - 92) » oui, « ESUP Rennes » et « ENSUP » non) ;</li>
			<li><b>profils ou classes</b> : <code>sio1, sio2, sisr, slam</code> (profil choisi à l'inscription ou classe : SISR 1, SISR 2, SLAM 1, SLAM 2) ; vide = tous ;</li>
			<li><b>durée</b> : en mois (24 = 2 ans). Pour les comptes existants : Utilisateurs › action groupée « Expiration : +2 ans (BTS SIO) ».</li>
		</ul>
		<label class="screen-reader-text" for="mciel-validite">Règles</label>
		<textarea id="mciel-validite" name="validite" rows="4" class="mciel-mono" spellcheck="false"><?php echo esc_textarea( mciel_validite_texte() ); ?></textarea>
		<p><button class="btn primary">Enregistrer</button></p>
	</form>
	<?php
}

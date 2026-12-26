<?php
/**
 * 1.41.0 — Entreprise des comptes, groupes « entreprise » et « école » de l'annuaire.
 *
 * Entreprise d'un compte : méta WordPress « mcie_entreprise » (champ Entreprise de l'inscription, de la fiche du compte
 * et du profil). « Pas d'entreprise » = vide. À chaque changement, l'annuaire est mis à jour :
 *  - attribut o (organisation) = nom de l'entreprise ;
 *  - groupes : « entreprises » (tous les comptes rattachés à une entreprise) et « entreprise-<nom> » (ex. entreprise-martins-cie).
 * École d'un compte (méta « mcie_ecole » du thème) : groupe « ecoles » (tous les comptes rattachés à une école) et
 * groupe de l'établissement « etab-<nom> » (même nom que celui de l'inscription, thème INFRAMCIE).
 * Les groupes absents sont créés. Les écritures sont regroupées en fin de requête (une seule connexion à l'annuaire).
 * Les boîtes mail du compte reçoivent la même entreprise (MCIE Webmail 1.5.0, action mcie_entreprise_changee).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Libellé du choix « aucune entreprise » */
function mciel_entreprise_aucune() { return 'Pas d\'entreprise'; }

/** Valeur saisie → nom d'entreprise ('' = aucune) */
function mciel_entreprise_norm( $v ) {
	$v = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $v ) ) );
	if ( '' === $v ) { return ''; }
	$k = strtolower( remove_accents( $v ) );
	if ( in_array( $k, array( 'pas d\'entreprise', 'pas d entreprise', 'aucune', 'aucune entreprise', 'sans entreprise', 'non', '-', '—' ), true ) ) { return ''; }
	return mb_substr( $v, 0, 120 );
}

/** Entreprise d'un compte WordPress ('' si aucune) */
function mciel_entreprise_get( $user_id ) { return (string) get_user_meta( (int) $user_id, 'mcie_entreprise', true ); }

/** Enregistre l'entreprise d'un compte (l'annuaire et la messagerie suivent en fin de requête). Retourne le texte du résultat. */
function mciel_entreprise_set( $user_id, $nom ) {
	$nom = mciel_entreprise_norm( $nom );
	if ( $nom === mciel_entreprise_get( $user_id ) ) { return ''; }
	if ( '' === $nom ) { delete_user_meta( (int) $user_id, 'mcie_entreprise' ); } else { update_user_meta( (int) $user_id, 'mcie_entreprise', $nom ); }
	if ( '' !== $nom && function_exists( 'mcie_entreprise_memoriser' ) ) { mcie_entreprise_memoriser( $nom ); }
	return '' === $nom ? 'entreprise retirée' : 'entreprise « ' . $nom . ' »';
}

/** Nom du groupe LDAP d'une entreprise : entreprise-<nom>, 50 caractères au plus ('' si aucune) */
function mciel_groupe_entreprise( $nom ) {
	$nom = mciel_entreprise_norm( $nom );
	if ( '' === $nom ) { return ''; }
	$g = trim( substr( sanitize_title( $nom ), 0, 39 ), '-' );
	return '' === $g ? '' : 'entreprise-' . $g;
}

/** Nom du groupe LDAP d'un établissement (fonction du thème, sinon même règle) */
function mciel_groupe_ecole( $ecole ) {
	if ( function_exists( 'mcie_groupe_etablissement' ) ) { return (string) mcie_groupe_etablissement( $ecole ); }
	$s = trim( preg_replace( '/\s*\([^()]*\)\s*$/', '', (string) $ecole ) );
	if ( '' === $s || 0 === stripos( remove_accents( $s ), 'autre' ) ) { return ''; }
	$g = trim( substr( sanitize_title( $s ), 0, 35 ), '-' );
	return '' === $g ? '' : 'etab-' . $g;
}

/** Groupes « parapluie » */
function mciel_groupe_entreprises() { return (string) apply_filters( 'mciel_groupe_entreprises', 'entreprises' ); }
function mciel_groupe_ecoles() { return (string) apply_filters( 'mciel_groupe_ecoles', 'ecoles' ); }

/* ---------- Inscription : groupes et attributs posés dès la création du compte ---------- */
add_filter( 'mciel_signup_groups', function ( $groups, $f ) {
	$ent = mciel_entreprise_norm( $f['entreprise'] ?? '' );
	if ( '' !== $ent ) { $groups[] = mciel_groupe_entreprises(); $g = mciel_groupe_entreprise( $ent ); if ( $g ) { $groups[] = $g; } }
	if ( '' !== trim( (string) ( $f['structure'] ?? '' ) ) && '' !== mciel_groupe_ecole( $f['structure'] ) ) { $groups[] = mciel_groupe_ecoles(); }
	return $groups;
}, 30, 2 );

/* Compte créé : entreprise enregistrée côté site ; l'annuaire est déjà à jour (attribut o + groupes de l'inscription) */
add_action( 'mciel_account_created', function ( $uid, $dn = '', $f = array() ) {
	$u = get_user_by( 'login', (string) $uid );
	if ( ! $u || ! is_array( $f ) ) { return; }
	$ent = mciel_entreprise_norm( $f['entreprise'] ?? '' );
	if ( '' !== $ent ) { update_user_meta( $u->ID, 'mcie_entreprise', $ent ); }
	update_user_meta( $u->ID, 'mciel_entreprise_ldap', $ent );
	$eco = trim( (string) ( $f['structure'] ?? '' ) );
	if ( '' !== $eco ) {
		update_user_meta( $u->ID, 'mciel_ecole_ldap', $eco );
		if ( '' === (string) get_user_meta( $u->ID, 'mcie_ecole', true ) ) { update_user_meta( $u->ID, 'mcie_ecole', $eco ); }
	}
	if ( '' !== $ent ) { do_action( 'mcie_entreprise_changee', $u->ID, $ent ); }
}, 20, 3 );

/* ---------- Suivi des changements (méta) → annuaire en fin de requête ---------- */
function mciel_ent_file( $user_id = 0 ) {
	static $f = array();
	if ( $user_id ) { $f[ (int) $user_id ] = true; }
	return array_keys( $f );
}
foreach ( array( 'added_user_meta', 'updated_user_meta', 'deleted_user_meta' ) as $mciel_h ) {
	add_action( $mciel_h, function ( $mid, $user_id, $key ) {
		if ( in_array( $key, array( 'mcie_entreprise', 'mcie_ecole' ), true ) ) { mciel_ent_file( (int) $user_id ); }
	}, 10, 3 );
}
unset( $mciel_h );
add_action( 'shutdown', function () {
	$ids = mciel_ent_file();
	if ( ! $ids ) { return; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { error_log( 'MCIE LDAP (entreprise / école) : ' . $conn->get_error_message() ); return; } // phpcs:ignore
	$groups = mciel_ldap_groups( $conn );
	foreach ( $ids as $id ) { mciel_ent_appliquer( $conn, $groups, $id ); }
	ldap_unbind( $conn );
}, 6 );

/** Ajoute (ou retire) un compte d'un groupe, créé au besoin. true ou WP_Error */
function mciel_ent_membre( $conn, &$groups, $cn, $uid, $dn, $add, $desc = '' ) {
	$cn = strtolower( $cn );
	if ( '' === $cn || mciel_group_protected( $cn ) ) { return true; }
	if ( ! isset( $groups[ $cn ] ) ) {
		if ( ! $add ) { return true; }
		$r = mciel_create_group( $conn, $cn, $desc );
		if ( is_wp_error( $r ) ) { return $r; }
		$groups[ $cn ] = array( $r[0], $r[1], $r[2], array(), array() );
	}
	$deja = in_array( strtolower( $uid ), $groups[ $cn ][3], true ) || in_array( strtolower( $dn ), $groups[ $cn ][4], true );
	if ( $deja === (bool) $add ) { return true; }
	$r = mciel_set_membership( $conn, $groups[ $cn ], $uid, $dn, $add );
	if ( true === $r ) {
		if ( $add ) { $groups[ $cn ][3][] = strtolower( $uid ); }
		else { $groups[ $cn ][3] = array_values( array_diff( $groups[ $cn ][3], array( strtolower( $uid ) ) ) ); $groups[ $cn ][4] = array_values( array_diff( $groups[ $cn ][4], array( strtolower( $dn ) ) ) ); }
	}
	return $r;
}

/**
 * Met l'annuaire en accord avec l'entreprise et l'école d'un compte. Retourne la liste des changements (textes).
 * Mémorise la dernière valeur appliquée (métas mciel_entreprise_ldap / mciel_ecole_ldap) pour retirer l'ancien groupe.
 */
function mciel_ent_appliquer( $conn, &$groups, $user_id, $force = false ) {
	$ids = mciel_wp_ldap_ids( (int) $user_id );
	if ( ! $ids ) { return array(); }
	list( $uid, $dn ) = $ids;
	$out  = array();
	$host = wp_parse_url( home_url(), PHP_URL_HOST );

	/* Entreprise */
	$ent  = mciel_entreprise_get( $user_id );
	$prev = (string) get_user_meta( $user_id, 'mciel_entreprise_ldap', true );
	if ( $force || $ent !== $prev ) {
		$sr  = @ldap_read( $conn, $dn, '(objectClass=*)', array( 'o' ) ); // phpcs:ignore
		$e   = $sr ? ldap_get_entries( $conn, $sr ) : array();
		$cur = (string) ( $e[0]['o'][0] ?? '' );
		if ( '' !== $ent && $cur !== $ent ) {
			if ( @ldap_mod_replace( $conn, $dn, array( 'o' => $ent ) ) ) { $out[] = 'o = ' . $ent; } // phpcs:ignore
			else { $out[] = 'attribut o refusé : ' . ldap_error( $conn ); }
		} elseif ( '' === $ent && '' !== $cur && '' !== $prev && $cur === $prev ) {
			@ldap_mod_del( $conn, $dn, array( 'o' => array() ) ); // phpcs:ignore -- seulement si o portait l'ancienne entreprise
			$out[] = 'o retiré';
		}
		$gp = mciel_groupe_entreprise( $prev );
		$gn = mciel_groupe_entreprise( $ent );
		if ( $gp && $gp !== $gn ) { $r = mciel_ent_membre( $conn, $groups, $gp, $uid, $dn, false ); if ( true === $r ) { $out[] = 'retiré de ' . $gp; } }
		if ( $gn ) { $r = mciel_ent_membre( $conn, $groups, $gn, $uid, $dn, true, 'Entreprise ' . $ent . ' (géré par ' . $host . ')' ); $out[] = true === $r ? 'groupe ' . $gn : 'groupe ' . $gn . ' : ' . $r->get_error_message(); }
		$r = mciel_ent_membre( $conn, $groups, mciel_groupe_entreprises(), $uid, $dn, '' !== $ent, 'Comptes rattachés à une entreprise (géré par ' . $host . ')' );
		if ( is_wp_error( $r ) ) { $out[] = mciel_groupe_entreprises() . ' : ' . $r->get_error_message(); }
		update_user_meta( $user_id, 'mciel_entreprise_ldap', $ent );
		do_action( 'mcie_entreprise_changee', (int) $user_id, $ent );
	}

	/* École */
	$eco  = function_exists( 'mcie_ecole_get' ) ? (string) mcie_ecole_get( $user_id ) : (string) get_user_meta( $user_id, 'mcie_ecole', true );
	$eprv = (string) get_user_meta( $user_id, 'mciel_ecole_ldap', true );
	if ( $force || $eco !== $eprv ) {
		$gp = mciel_groupe_ecole( $eprv );
		$gn = mciel_groupe_ecole( $eco );
		if ( $gp && $gp !== $gn ) { $r = mciel_ent_membre( $conn, $groups, $gp, $uid, $dn, false ); if ( true === $r ) { $out[] = 'retiré de ' . $gp; } }
		if ( $gn ) { $r = mciel_ent_membre( $conn, $groups, $gn, $uid, $dn, true, 'Établissement ' . $eco . ' (géré par ' . $host . ')' ); $out[] = true === $r ? 'groupe ' . $gn : 'groupe ' . $gn . ' : ' . $r->get_error_message(); }
		$r = mciel_ent_membre( $conn, $groups, mciel_groupe_ecoles(), $uid, $dn, '' !== $gn, 'Comptes rattachés à une école ou un centre de formation (géré par ' . $host . ')' );
		if ( is_wp_error( $r ) ) { $out[] = mciel_groupe_ecoles() . ' : ' . $r->get_error_message(); }
		update_user_meta( $user_id, 'mciel_ecole_ldap', $eco );
	}
	if ( $out && function_exists( 'mciel_refresh_user' ) ) { mciel_refresh_user( $conn, $uid, $dn ); }
	return $out;
}

/** Tous les comptes reliés : groupes entreprise / école remis en ordre (bouton de Comptes et applications) */
function mciel_ent_tous() {
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return $conn; }
	$groups = mciel_ldap_groups( $conn );
	$n = 0; $lignes = array();
	foreach ( get_users( array( 'fields' => 'ID', 'number' => -1, 'meta_key' => 'mciel_dn', 'meta_compare' => 'EXISTS' ) ) as $id ) { // phpcs:ignore
		$r = mciel_ent_appliquer( $conn, $groups, (int) $id, true );
		if ( $r ) { $n++; $u = get_userdata( (int) $id ); $lignes[] = ( $u ? $u->user_login : '#' . $id ) . ' : ' . implode( ', ', $r ); }
	}
	ldap_unbind( $conn );
	return array( 'n' => $n, 'lignes' => $lignes );
}

/* ---------- Profil WordPress (wp-admin) : champ Entreprise ---------- */
function mciel_entreprise_profil( $u ) {
	if ( ! current_user_can( 'edit_user', $u->ID ) ) { return; }
	echo '<h2>Entreprise</h2><table class="form-table" role="presentation"><tr><th><label for="mcie_entreprise">Entreprise</label></th><td>';
	if ( function_exists( 'mcie_entreprise_champ' ) ) { mcie_entreprise_champ( 'mcie_entreprise', mciel_entreprise_get( $u->ID ), 'mcie_entreprise' ); }
	else { echo '<input type="text" class="regular-text" id="mcie_entreprise" name="mcie_entreprise" value="' . esc_attr( mciel_entreprise_get( $u->ID ) ) . '" placeholder="' . esc_attr( mciel_entreprise_aucune() ) . '">'; }
	echo '<p class="description">Attribut « o » de l\'annuaire LDAP et groupes « entreprises » / « entreprise-&lt;nom&gt; ». Laisser vide ou « ' . esc_html( mciel_entreprise_aucune() ) . ' » si le compte n\'a pas d\'entreprise.</p></td></tr></table>';
}
add_action( 'show_user_profile', 'mciel_entreprise_profil', 20 );
add_action( 'edit_user_profile', 'mciel_entreprise_profil', 20 );
function mciel_entreprise_profil_save( $user_id ) {
	if ( ! isset( $_POST['mcie_entreprise'] ) || ! current_user_can( 'edit_user', $user_id ) ) { return; } // phpcs:ignore
	check_admin_referer( 'update-user_' . $user_id );
	mciel_entreprise_set( $user_id, wp_unslash( $_POST['mcie_entreprise'] ) ); // phpcs:ignore
}
add_action( 'personal_options_update', 'mciel_entreprise_profil_save' );
add_action( 'edit_user_profile_update', 'mciel_entreprise_profil_save' );

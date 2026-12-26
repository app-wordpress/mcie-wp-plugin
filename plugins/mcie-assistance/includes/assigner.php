<?php
/**
 * MCIE Assistance – assignation des tickets aux techniciens, aux administrateurs
 * et aux administrateurs WordPress (anciennement « développeurs web »).
 *
 *  - Personnes assignables : techniciens (N1, N2, N3, assistance), administrateurs systèmes et réseaux,
 *    administrateurs (site et assistance), administrateurs WordPress.
 *  - Une personne assignée qui n'est pas technicien peut ouvrir, répondre et changer le statut
 *    des seuls tickets qui lui sont assignés (droit accordé ticket par ticket).
 *  - Boutons « Assigner » : Administration de l'assistance (sur le site), File des tickets (action groupée),
 *    fiche du ticket, Espace technicien et liste des tickets dans wp-admin.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Type d'une personne assignable : tech | admin | wp ('' si non assignable) */
function mciea_assignable_type( $uid ) {
	$uid = (int) $uid;
	if ( ! $uid || ! get_userdata( $uid ) ) { return ''; }
	if ( user_can( $uid, 'manage_options' ) || user_can( $uid, 'promote_users' ) || user_can( $uid, MCIEA_CAP_GERER ) ) { return 'admin'; }
	if ( user_can( $uid, 'mcie_dev_web' ) ) { return 'wp'; }
	if ( ! empty( get_userdata( $uid )->allcaps[ MCIEA_CAP ] ) ) { return 'tech'; }
	return '';
}
function mciea_assignable( $uid ) { return '' !== mciea_assignable_type( $uid ); }

function mciea_assignable_groupes() {
	return array( 'tech' => 'Techniciens', 'admin' => 'Administrateurs', 'wp' => 'Administrateurs WordPress (développeurs web)' );
}

/** Personnes assignables, triées par nom (objets avec ID, display_name, user_email, mciea_type) */
function mciea_assignables() {
	static $cache = null;
	if ( null !== $cache ) { return $cache; }
	$f     = array( 'ID', 'display_name', 'user_email' );
	$roles = array_merge( array( 'administrator', 'mcie_dev_web' ), function_exists( 'mciea_app_roles' ) ? array_diff( array_keys( mciea_app_roles() ), array( 'mciea_demandeur' ) ) : array() );
	$us    = array_merge(
		get_users( array( 'capability' => MCIEA_CAP, 'fields' => $f ) ),
		get_users( array( 'role__in' => $roles, 'fields' => $f ) )
	);
	$out = array();
	foreach ( $us as $u ) {
		if ( isset( $out[ $u->ID ] ) ) { continue; }
		$type = mciea_assignable_type( $u->ID );
		if ( '' === $type ) { continue; }
		$u->mciea_type   = $type;
		$out[ $u->ID ]   = $u;
	}
	uasort( $out, function ( $a, $b ) { return strcasecmp( $a->display_name, $b->display_name ); } );
	return $cache = array_values( $out );
}

/** Liste déroulante groupée (Techniciens / Administrateurs / Administrateurs WordPress) */
function mciea_assigner_select( $name, $sel = 0, $vide = '— Non assigné —', $attrs = '' ) {
	$par = array();
	foreach ( mciea_assignables() as $u ) { $par[ $u->mciea_type ][] = $u; }
	$h = '<select name="' . esc_attr( $name ) . '" ' . $attrs . '>';
	if ( null !== $vide ) { $h .= '<option value="0">' . esc_html( $vide ) . '</option>'; }
	foreach ( mciea_assignable_groupes() as $k => $l ) {
		if ( empty( $par[ $k ] ) ) { continue; }
		$h .= '<optgroup label="' . esc_attr( $l ) . '">';
		foreach ( $par[ $k ] as $u ) { $h .= '<option value="' . (int) $u->ID . '"' . selected( (int) $sel, (int) $u->ID, false ) . '>' . esc_html( $u->display_name ) . '</option>'; }
		$h .= '</optgroup>';
	}
	return $h . '</select>';
}

/** Assigne un ticket (0 = désassigner). Retourne true si changé. */
function mciea_assigner( $id, $uid, $par = 0 ) {
	$uid = (int) $uid;
	$t   = mciea_ticket( $id );
	if ( ! $t || $uid === (int) $t['tech'] ) { return false; }
	if ( $uid && ! mciea_assignable( $uid ) ) { return false; }
	update_post_meta( $id, '_mciea_tech', $uid );
	$u = $uid ? get_userdata( $uid ) : null;
	mciea_add_message( $id, $u ? 'Assigné à ' . $u->display_name . ( 'tech' !== mciea_assignable_type( $uid ) ? ' (' . ( 'wp' === mciea_assignable_type( $uid ) ? 'administrateur WordPress' : 'administrateur' ) . ')' : '' ) : 'Ticket désassigné', 'systeme', false, $par ? $par : get_current_user_id() );
	if ( $uid && 'nouveau' === $t['statut'] ) { mciea_set_statut( $id, 'en_cours', $par ? $par : get_current_user_id() ); }
	if ( $uid ) { do_action( 'mciea_assigne', $id, $uid, $par ? $par : get_current_user_id() ); }
	return true;
}

/*
 * Droit ticket par ticket : un administrateur WordPress (ou toute personne assignable) assigné à un ticket
 * le traite comme un technicien (lecture, réponse, statut), pour ce ticket uniquement.
 */
add_filter( 'user_has_cap', function ( $all, $caps, $args, $user ) {
	if ( ! in_array( MCIEA_CAP, (array) $caps, true ) || ! empty( $all[ MCIEA_CAP ] ) || empty( $user->ID ) ) { return $all; }
	$id = 0;
	foreach ( array( $_POST['ticket'] ?? null, $_GET['ticket'] ?? null, $_POST['id'] ?? null, $_GET['id'] ?? null ) as $v ) { // phpcs:ignore
		if ( null !== $v && ctype_digit( (string) $v ) ) { $id = (int) $v; break; }
	}
	if ( ! $id || MCIEA_CPT !== get_post_type( $id ) || (int) get_post_meta( $id, '_mciea_tech', true ) !== (int) $user->ID ) { return $all; }
	if ( ! empty( $all['manage_options'] ) || ! empty( $all['promote_users'] ) || ! empty( $all['mcie_dev_web'] ) || ! empty( $all[ MCIEA_CAP_GERER ] ) ) { $all[ MCIEA_CAP ] = true; }
	return $all;
}, 10, 4 );

/* ------------------------------------------------------------------ */
/* Bouton « Assigner » (Administration de l'assistance, sur le site)   */
/* ------------------------------------------------------------------ */
function mciea_assigner_form( $t, $retour = 'admin' ) {
	if ( ! mciea_is_tech() || in_array( $t['statut'], array( 'resolu', 'clos' ), true ) ) { return ''; }
	ob_start();
	echo '<form class="mciea-assign" method="post" action="' . esc_url( mciea_page_url() ) . '">';
	mciea_nonce( 'assigner' );
	echo '<input type="hidden" name="ticket" value="' . (int) $t['id'] . '"><input type="hidden" name="retour" value="' . esc_attr( $retour ) . '">';
	echo mciea_assigner_select( 'tech', (int) $t['tech'], '— Choisir —', 'aria-label="Assigner à"' ); // phpcs:ignore
	echo '<button class="btn mciea-af-assign" type="submit">Assigner</button></form>';
	return ob_get_clean() . mciea_groupe_form( $t, $retour );
}

/** Liste déroulante des groupes (support-n1, n2, n3, administrateurs…) */
function mciea_groupe_select( $name, $sel = '', $vide = '— Choisir un groupe —', $attrs = '' ) {
	if ( ! function_exists( 'mciea_groupes' ) ) { return ''; }
	$h = '<select name="' . esc_attr( $name ) . '" ' . $attrs . '>';
	if ( null !== $vide ) { $h .= '<option value="">' . esc_html( $vide ) . '</option>'; }
	foreach ( mciea_groupes() as $cn => $l ) { $h .= '<option value="' . esc_attr( $cn ) . '"' . selected( (string) $sel, (string) $cn, false ) . '>' . esc_html( $l ) . '</option>'; }
	return $h . '</select>';
}

/** Bouton « Assigner un groupe » (formulaire autonome) */
function mciea_groupe_form( $t, $retour = 'admin' ) {
	if ( ! mciea_is_tech() || ! function_exists( 'mciea_groupes' ) || in_array( $t['statut'], array( 'resolu', 'clos' ), true ) ) { return ''; }
	ob_start();
	echo '<form class="mciea-assign mciea-assign-grp" method="post" action="' . esc_url( mciea_page_url() ) . '">';
	mciea_nonce( 'groupe' );
	echo '<input type="hidden" name="ticket" value="' . (int) $t['id'] . '"><input type="hidden" name="retour" value="' . esc_attr( $retour ) . '">';
	echo mciea_groupe_select( 'groupe', (string) mciea_get( $t['id'], 'groupe' ), '— Groupe —', 'aria-label="Assigner au groupe"' ); // phpcs:ignore
	echo '<button class="btn mciea-af-assign" type="submit">Assigner un groupe</button></form>';
	return ob_get_clean();
}

function mciea_do_groupe() {
	if ( ! mciea_is_tech() ) { mciea_redirect( array( 'mciea_err' => 'acces' ) ); }
	$id  = mciea_post( 'ticket', 'int' );
	$cn  = sanitize_text_field( wp_unslash( $_POST['groupe'] ?? '' ) ); // phpcs:ignore
	$ok  = $id && mciea_ticket( $id ) && function_exists( 'mciea_groupes' ) && isset( mciea_groupes()[ $cn ] );
	if ( $ok ) { mciea_affecter_groupe( $id, $cn, get_current_user_id(), true ); }
	set_transient( 'mciea_assign_msg_' . get_current_user_id(), $ok ? 'Ticket affecté au groupe ' . mciea_groupe_label( $cn ) . '.' : 'Choisissez un groupe.', 120 );
	$r = mciea_post( 'retour', 'key' );
	mciea_redirect( 'file' === $r ? array( 'vue' => 'file' ) : ( 'ticket' === $r ? array( 'ticket' => $id, 'mciea_ok' => 'enregistre' ) : array( 'vue' => 'admin' ) ) );
}

function mciea_do_assigner() {
	if ( ! mciea_is_tech() ) { mciea_redirect( array( 'mciea_err' => 'acces' ) ); }
	$id  = mciea_post( 'ticket', 'int' );
	$uid = mciea_post( 'tech', 'int' );
	$ok  = $uid ? mciea_assigner( $id, $uid ) : false;
	$u   = $uid ? get_userdata( $uid ) : null;
	set_transient( 'mciea_assign_msg_' . get_current_user_id(), $ok && $u ? 'Ticket assigné à ' . $u->display_name . '.' : 'Choisissez une personne pour assigner le ticket.', 120 );
	$r = mciea_post( 'retour', 'key' );
	mciea_redirect( 'file' === $r ? array( 'vue' => 'file' ) : ( 'ticket' === $r ? array( 'ticket' => $id, 'mciea_ok' => 'enregistre' ) : array( 'vue' => 'admin' ) ) );
}

function mciea_assigner_message() {
	$m = get_transient( 'mciea_assign_msg_' . get_current_user_id() );
	if ( ! $m ) { return; }
	delete_transient( 'mciea_assign_msg_' . get_current_user_id() );
	echo '<div class="mciea-box mciea-ok" role="status">' . esc_html( $m ) . '</div>';
}

/* ------------------------------------------------------------------ */
/* « Mes demandes » : tickets assignés à un administrateur WordPress   */
/* ------------------------------------------------------------------ */
function mciea_view_assignes_moi() {
	if ( mciea_is_tech() || ! mciea_assignable( get_current_user_id() ) ) { return; }
	$q = new WP_Query( array( 'post_type' => MCIEA_CPT, 'post_status' => 'private', 'posts_per_page' => 50, 'orderby' => 'date', 'order' => 'DESC',
		'meta_query' => array( array( 'key' => '_mciea_tech', 'value' => get_current_user_id() ) ) ) ); // phpcs:ignore
	echo '<div class="mciea-head"><h2>Tickets qui me sont assignés</h2></div>';
	if ( ! $q->have_posts() ) { echo '<p class="mciea-muted">Aucun ticket ne vous est assigné.</p>'; return; }
	mciea_table( $q, false );
}

/* ------------------------------------------------------------------ */
/* wp-admin › Assistance › Tous les tickets : action groupée « Assigner à… » */
/* ------------------------------------------------------------------ */
add_filter( 'bulk_actions-edit-' . MCIEA_CPT, function ( $a ) {
	if ( ! mciea_is_tech() ) { return $a; }
	foreach ( mciea_assignables() as $u ) { $a[ 'mciea_assigner_' . $u->ID ] = 'Assigner à ' . $u->display_name; }
	return $a;
} );
add_filter( 'bulk_actions-edit-' . MCIEA_CPT, function ( $a ) {
	if ( ! mciea_is_tech() || ! function_exists( 'mciea_groupes' ) ) { return $a; }
	foreach ( mciea_groupes() as $cn => $l ) { $a[ 'mciea_groupe_' . $cn ] = 'Assigner au groupe ' . $l; }
	return $a;
}, 11 );
add_filter( 'handle_bulk_actions-edit-' . MCIEA_CPT, function ( $redirect, $action, $ids ) {
	if ( 0 !== strpos( $action, 'mciea_groupe_' ) || ! mciea_is_tech() ) { return $redirect; }
	$cn = substr( $action, 13 );
	if ( ! isset( mciea_groupes()[ $cn ] ) ) { return $redirect; }
	foreach ( (array) $ids as $id ) { mciea_affecter_groupe( (int) $id, $cn, get_current_user_id(), true ); }
	return add_query_arg( 'mciea_groupes_ok', count( (array) $ids ), $redirect );
}, 11, 3 );
add_action( 'admin_notices', function () {
	if ( ! isset( $_GET['mciea_groupes_ok'] ) ) { return; } // phpcs:ignore
	printf( '<div class="notice notice-success is-dismissible"><p>%d ticket(s) affecté(s) au groupe.</p></div>', (int) $_GET['mciea_groupes_ok'] ); // phpcs:ignore
} );
add_filter( 'handle_bulk_actions-edit-' . MCIEA_CPT, function ( $redirect, $action, $ids ) {
	if ( 0 !== strpos( $action, 'mciea_assigner_' ) || ! mciea_is_tech() ) { return $redirect; }
	$uid = (int) substr( $action, 15 );
	$n   = 0;
	foreach ( (array) $ids as $id ) { if ( mciea_assigner( (int) $id, $uid ) ) { $n++; } }
	return add_query_arg( 'mciea_assignes', $n, $redirect );
}, 10, 3 );
add_action( 'admin_notices', function () {
	if ( ! isset( $_GET['mciea_assignes'] ) ) { return; } // phpcs:ignore
	printf( '<div class="notice notice-success is-dismissible"><p>%d ticket(s) assigné(s).</p></div>', (int) $_GET['mciea_assignes'] ); // phpcs:ignore
} );
/* Lien « Assigner » sur chaque ligne (ouvre le ticket sur le site, au formulaire d'assignation) */
add_filter( 'post_row_actions', function ( $actions, $post ) {
	if ( MCIEA_CPT === $post->post_type && mciea_is_tech() ) {
		$actions['mciea_assigner'] = '<a href="' . esc_url( mciea_page_url( array( 'ticket' => $post->ID ) ) . '#mciea-assigner' ) . '">Assigner</a>';
		$actions['mciea_groupe']   = '<a href="' . esc_url( mciea_page_url( array( 'ticket' => $post->ID ) ) . '#mciea-groupe' ) . '">Assigner un groupe</a>';
	}
	return $actions;
}, 20, 2 );

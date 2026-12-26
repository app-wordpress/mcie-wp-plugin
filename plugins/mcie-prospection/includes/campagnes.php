<?php
/**
 * MCIE Prospection – campagnes : création, newsletter réutilisée, lancement, pause, statistiques.
 *
 * États : brouillon → programmee (lancée, date future) → en_cours → terminee ; pause possible.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciepr_etats() {
	return array( 'brouillon' => 'Brouillon', 'programmee' => 'Programmée', 'en_cours' => 'En cours d\'envoi', 'pause' => 'En pause', 'terminee' => 'Terminée' );
}

function mciepr_campagne( $id ) {
	global $wpdb;
	$c = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mciepr_t( 'campagnes' ) . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore
	if ( $c ) { $c->seg = mciepr_segment( json_decode( (string) $c->segment, true ) ); }
	return $c;
}

/** Crée ou modifie une campagne (seulement en brouillon ou en pause). Retourne l'ID. */
function mciepr_campagne_enregistrer( $d, $id = 0 ) {
	global $wpdb;
	$t   = mciepr_t( 'campagnes' );
	$row = array(
		'titre'     => mb_substr( sanitize_text_field( (string) ( $d['titre'] ?? '' ) ), 0, 190 ),
		'sujet'     => mb_substr( sanitize_text_field( (string) ( $d['sujet'] ?? '' ) ), 0, 190 ),
		'preheader' => mb_substr( sanitize_text_field( (string) ( $d['preheader'] ?? '' ) ), 0, 190 ),
		'corps'     => wp_kses_post( (string) ( $d['corps'] ?? '' ) ),
		'segment'   => wp_json_encode( mciepr_segment( $d['segment'] ?? array() ) ),
		'maj'       => mciepr_now(),
	);
	if ( '' === $row['titre'] ) { $row['titre'] = '' !== $row['sujet'] ? $row['sujet'] : 'Campagne du ' . wp_date( 'd/m/Y' ); }
	$c = $id ? mciepr_campagne( $id ) : null;
	if ( $c ) {
		if ( ! in_array( $c->statut, array( 'brouillon', 'pause' ), true ) ) { return (int) $c->id; }
		$wpdb->update( $t, $row, array( 'id' => $c->id ) ); // phpcs:ignore
		return (int) $c->id;
	}
	$row['statut'] = 'brouillon';
	$row['cree']   = $row['maj'];
	$wpdb->insert( $t, $row ); // phpcs:ignore
	return (int) $wpdb->insert_id;
}

function mciepr_campagne_dupliquer( $id ) {
	$c = mciepr_campagne( $id );
	if ( ! $c ) { return 0; }
	return mciepr_campagne_enregistrer( array( 'titre' => 'Copie de ' . $c->titre, 'sujet' => $c->sujet, 'preheader' => $c->preheader, 'corps' => $c->corps, 'segment' => $c->seg ) );
}

function mciepr_campagne_supprimer( $id ) {
	global $wpdb;
	$wpdb->delete( mciepr_t( 'envois' ), array( 'campagne_id' => (int) $id ) ); // phpcs:ignore
	$wpdb->delete( mciepr_t( 'campagnes' ), array( 'id' => (int) $id ) ); // phpcs:ignore
}

/* ------------------------------------------------------------------ */
/* Newsletters (MCIE Newsletter) envoyées à la liste de prospection    */
/* ------------------------------------------------------------------ */
/** Newsletters de la bibliothèque MCIE Newsletter : array( id => titre ) */
function mciepr_newsletters() {
	if ( ! post_type_exists( 'mcienl_lettre' ) ) { return array(); }
	$out = array();
	foreach ( get_posts( array( 'post_type' => 'mcienl_lettre', 'post_status' => array( 'draft', 'publish', 'private' ), 'numberposts' => 200, 'orderby' => 'modified', 'order' => 'DESC' ) ) as $p ) {
		$out[ $p->ID ] = $p->post_title;
	}
	return $out;
}

/** Crée une campagne (brouillon) à partir d'une newsletter de la bibliothèque. Retourne l'ID. */
function mciepr_campagne_depuis_newsletter( $lettre_id, $segment = array() ) {
	$p = get_post( (int) $lettre_id );
	if ( ! $p || 'mcienl_lettre' !== $p->post_type ) { return 0; }
	$sujet = wp_strip_all_tags( $p->post_title );
	$sujet = trim( preg_replace( '/^Numéro\s+\d+\s*[–-]\s*/u', '', $sujet ) ); /* « Numéro 4 – … » : numéro retiré de l'objet */
	return mciepr_campagne_enregistrer( array(
		'titre'   => 'Newsletter · ' . $p->post_title,
		'sujet'   => $sujet,
		'corps'   => '<p>Bonjour {prenom|Madame, Monsieur},</p>' . $p->post_content,
		'segment' => $segment,
	) );
}

/* ------------------------------------------------------------------ */
/* Lancement                                                           */
/* ------------------------------------------------------------------ */
/**
 * Lance une campagne : prépare un envoi par contact actif du segment (hors liste d'opposition).
 *
 * @param int    $id    Campagne.
 * @param string $quand Date « Y-m-d H:i » (heure du site) ou vide pour tout de suite.
 * @return int|WP_Error Nombre de destinataires.
 */
function mciepr_campagne_lancer( $id, $quand = '' ) {
	global $wpdb;
	$c = mciepr_campagne( $id );
	if ( ! $c || 'brouillon' !== $c->statut ) { return new WP_Error( 'etat', 'Seule une campagne en brouillon peut être lancée.' ); }
	if ( '' === trim( $c->sujet ) || '' === trim( wp_strip_all_tags( $c->corps ) ) ) { return new WP_Error( 'vide', 'Indiquez un objet et un contenu.' ); }

	list( $w, $args ) = mciepr_segment_sql( $c->seg );
	$ct  = mciepr_t( 'contacts' );
	$sql = "INSERT IGNORE INTO " . mciepr_t( 'envois' ) . " (campagne_id, contact_id, statut, jeton)
		SELECT %d, id, 'attente', SUBSTRING(SHA2(CONCAT(UUID(), id, RAND()), 256), 1, 32) FROM $ct WHERE $w";
	$wpdb->query( $wpdb->prepare( $sql, array_merge( array( (int) $c->id ), $args ) ) ); // phpcs:ignore

	/* Liste d'opposition : jamais envoyé, même si le contact est encore « actif » */
	$opp = mciepr_opposition();
	if ( $opp ) {
		$lignes = $wpdb->get_results( $wpdb->prepare( 'SELECT e.id, c.email FROM ' . mciepr_t( 'envois' ) . " e JOIN $ct c ON c.id = e.contact_id WHERE e.campagne_id = %d", $c->id ) ); // phpcs:ignore
		foreach ( $lignes as $l ) {
			if ( isset( $opp[ mciepr_cle( $l->email ) ] ) ) { $wpdb->delete( mciepr_t( 'envois' ), array( 'id' => $l->id ) ); } // phpcs:ignore
		}
	}
	$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mciepr_t( 'envois' ) . ' WHERE campagne_id = %d', $c->id ) ); // phpcs:ignore
	if ( ! $n ) { return new WP_Error( 'aucun', 'Aucun contact actif ne correspond au segment.' ); }

	$ts   = $quand ? strtotime( get_gmt_from_date( $quand . ':00' ) . ' UTC' ) : 0;
	$prog = $ts && $ts > time() + 60;
	$wpdb->update( mciepr_t( 'campagnes' ), array( // phpcs:ignore
		'statut'    => $prog ? 'programmee' : 'en_cours',
		'programme' => $prog ? wp_date( 'Y-m-d H:i:s', $ts ) : null,
		'lance'     => mciepr_now(),
		'maj'       => mciepr_now(),
	), array( 'id' => $c->id ) );
	if ( ! $prog && function_exists( 'mciepr_lot' ) ) { mciepr_lot(); } /* premier lot tout de suite */
	return $n;
}

function mciepr_campagne_etat( $id, $etat ) {
	global $wpdb;
	$wpdb->update( mciepr_t( 'campagnes' ), array( 'statut' => $etat, 'maj' => mciepr_now() ), array( 'id' => (int) $id ) ); // phpcs:ignore
}

/** Statistiques d'une campagne */
function mciepr_stats( $id ) {
	global $wpdb;
	$r = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) total,
		SUM(statut = 'envoye') envoyes, SUM(statut = 'attente') attente, SUM(statut = 'erreur') erreurs,
		SUM(ouvert IS NOT NULL) ouverts, SUM(clics > 0) cliqueurs, SUM(clics) clics, SUM(desinscrit) desinscrits
		FROM " . mciepr_t( 'envois' ) . ' WHERE campagne_id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore
	$r = array_map( 'intval', (array) $r );
	$e = max( 1, $r['envoyes'] );
	$r['taux_ouverture'] = round( 100 * $r['ouverts'] / $e, 1 );
	$r['taux_clic']      = round( 100 * $r['cliqueurs'] / $e, 1 );
	return $r;
}

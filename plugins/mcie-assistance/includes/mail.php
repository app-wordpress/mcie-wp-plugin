<?php
/**
 * MCIE Assistance – notifications par e-mail (texte brut).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciea_site() {
	return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
}

/** Lien de suivi pour le demandeur (avec la clé s'il n'a pas de compte) */
function mciea_lien_demandeur( $t ) {
	$args = array( 'ticket' => $t['id'] );
	if ( ! $t['auteur'] ) { $args['cle'] = (string) mciea_get( $t['id'], 'cle' ); }
	return mciea_page_url( $args );
}

function mciea_lien_tech( $t ) {
	return mciea_page_url( array( 'ticket' => $t['id'] ) );
}

function mciea_resume( $t ) {
	return 'Numéro : ' . $t['num'] . "\n"
		. 'Objet : ' . $t['objet'] . "\n"
		. 'Type : ' . mciea_type_court( $t['type'] ) . ' · ' . $t['cat'] . "\n"
		. 'Priorité : ' . mciea_label( mciea_priorites(), $t['prio'] ) . "\n"
		. 'Statut : ' . mciea_label( mciea_statuts(), $t['statut'] ) . "\n";
}

function mciea_send( $to, $sujet, $corps, $reply_to = '' ) {
	if ( ! is_email( $to ) ) { return false; }
	$h = array( 'Content-Type: text/plain; charset=UTF-8' );
	if ( $reply_to && is_email( $reply_to ) ) { $h[] = 'Reply-To: ' . $reply_to; }
	return wp_mail( $to, '[' . mciea_site() . '] ' . $sujet, $corps . "\n-- \n" . mciea_site() . " · Assistance\n" . mciea_page_url() . "\n", $h );
}

/** Destinataires côté support : technicien assigné, sinon l'adresse du support */
function mciea_dest_support( $t ) {
	if ( $t['tech'] ) {
		$u = get_userdata( $t['tech'] );
		if ( $u && is_email( $u->user_email ) ) { return $u->user_email; }
	}
	return (string) mciea_opt( 'email' );
}

/* Nouveau ticket */
add_action( 'mciea_ticket_cree', function ( $id ) {
	$t = mciea_ticket( $id );
	if ( ! $t ) { return; }
	mciea_send( (string) mciea_opt( 'email' ), 'Nouveau ticket ' . $t['num'] . ' : ' . $t['objet'],
		"Un nouveau ticket a été ouvert.\n\n" . mciea_resume( $t )
		. 'Demandeur : ' . $t['nom'] . ' <' . $t['email'] . '>' . ( $t['poste'] ? ' · poste ' . $t['poste'] : '' ) . "\n\n"
		. "Description :\n" . wp_strip_all_tags( $t['texte'] ) . "\n\nTraiter le ticket : " . mciea_lien_tech( $t ) . "\n",
		$t['email'] );
	mciea_send( $t['email'], 'Votre demande ' . $t['num'] . ' est enregistrée',
		'Bonjour ' . $t['nom'] . ",\n\nVotre demande a bien été enregistrée. Un technicien va la prendre en charge.\n\n"
		. mciea_resume( $t ) . "\nSuivre votre demande et répondre au technicien :\n" . mciea_lien_demandeur( $t ) . "\n"
		. ( $t['auteur'] ? '' : "\nCe lien est personnel : ne le transférez pas.\n" ) );
} );

/* Nouveau message */
add_action( 'mciea_message_ajoute', function ( $id, $role, $texte, $interne ) {
	if ( $interne ) { return; }
	$t = mciea_ticket( $id );
	if ( ! $t ) { return; }
	if ( 'technicien' === $role ) {
		mciea_send( $t['email'], 'Réponse à votre demande ' . $t['num'],
			'Bonjour ' . $t['nom'] . ",\n\nUn technicien a répondu à votre demande « " . $t['objet'] . " ».\n\n"
			. wp_strip_all_tags( $texte ) . "\n\nRépondre ou suivre la demande :\n" . mciea_lien_demandeur( $t ) . "\n" );
	} else {
		mciea_send( mciea_dest_support( $t ), 'Nouveau message du demandeur – ' . $t['num'],
			$t['nom'] . " a ajouté un message au ticket « " . $t['objet'] . " ».\n\n"
			. wp_strip_all_tags( $texte ) . "\n\nTraiter le ticket : " . mciea_lien_tech( $t ) . "\n", $t['email'] );
	}
}, 10, 4 );

/* Changement de statut : le demandeur est prévenu quand sa demande est résolue ou mise en attente */
add_action( 'mciea_statut_change', function ( $id, $statut, $old, $user_id ) {
	$t = mciea_ticket( $id );
	if ( ! $t ) { return; }
	if ( ! empty( $GLOBALS['mciea_par_demandeur'] ) ) { return; } /* action du demandeur lui-même */
	$textes = array(
		'resolu'   => "Votre demande est indiquée comme résolue.\nSi le problème persiste, rouvrez-la depuis le lien ci-dessous.",
		'attente'  => "Le technicien attend une information de votre part pour avancer.\nRépondez depuis le lien ci-dessous.",
		'en_cours' => 'Votre demande est prise en charge par un technicien.',
		'clos'     => 'Votre demande est close.',
	);
	if ( ! isset( $textes[ $statut ] ) ) { return; }
	mciea_send( $t['email'], 'Demande ' . $t['num'] . ' : ' . mciea_label( mciea_statuts(), $statut ),
		'Bonjour ' . $t['nom'] . ",\n\n" . $textes[ $statut ] . "\n\n" . mciea_resume( $t ) . "\n" . mciea_lien_demandeur( $t ) . "\n" );
}, 10, 4 );

/*
 * 1.27.0 : relance automatique. Un ticket « En attente du demandeur » sans activité depuis 5 jours
 * (filtre mciea_relance_jours, 0 = jamais) : une seule relance par e-mail au demandeur, avec une note
 * dans le fil. La relance est de nouveau possible après une réponse ou un changement de statut.
 */
add_action( 'mciea_auto_clore', 'mciea_relancer_attente', 20 );
function mciea_relancer_attente() {
	$j = (int) apply_filters( 'mciea_relance_jours', 5 );
	if ( $j < 1 ) { return; }
	$ids = get_posts( array(
		'post_type'      => MCIEA_CPT,
		'post_status'    => 'private',
		'posts_per_page' => 50,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_query'     => array( // phpcs:ignore
			array( 'key' => '_mciea_statut', 'value' => 'attente' ),
			array( 'key' => '_mciea_maj', 'value' => time() - $j * DAY_IN_SECONDS, 'compare' => '<', 'type' => 'NUMERIC' ),
			array( 'key' => '_mciea_relance', 'compare' => 'NOT EXISTS' ),
			array( 'key' => '_mciea_devoir', 'compare' => 'NOT EXISTS' ),
		),
	) );
	foreach ( $ids as $id ) {
		$t = mciea_ticket( $id );
		if ( ! $t ) { continue; }
		update_post_meta( $id, '_mciea_relance', time() );
		mciea_send( $t['email'], 'Relance : votre demande ' . $t['num'] . ' attend votre réponse',
			'Bonjour ' . $t['nom'] . ",\n\nLe technicien attend toujours une information de votre part pour avancer sur votre demande « " . $t['objet'] . " ».\n"
			. "Sans réponse, la demande pourra être résolue sans suite.\n\n" . mciea_resume( $t ) . "\nRépondre :\n" . mciea_lien_demandeur( $t ) . "\n" );
		mciea_add_message( $id, 'Relance automatique envoyée au demandeur (sans réponse depuis ' . $j . ' jours).', 'systeme' );
	}
}
add_action( 'mciea_statut_change', function ( $id ) { delete_post_meta( $id, '_mciea_relance' ); }, 5 );
add_action( 'mciea_message_ajoute', function ( $id, $role ) {
	if ( 'systeme' !== $role ) { delete_post_meta( $id, '_mciea_relance' ); }
}, 5, 2 );

/* Assignation : le technicien est prévenu */
add_action( 'mciea_assigne', function ( $id, $tech_id, $par ) {
	$t = mciea_ticket( $id );
	$u = get_userdata( $tech_id );
	if ( ! $t || ! $u || (int) $tech_id === (int) $par ) { return; }
	mciea_send( $u->user_email, 'Ticket ' . $t['num'] . ' assigné',
		'Bonjour ' . $u->display_name . ",\n\nLe ticket suivant vous a été assigné.\n\n" . mciea_resume( $t )
		. 'Demandeur : ' . $t['nom'] . "\n\nTraiter le ticket : " . mciea_lien_tech( $t ) . "\n" );
}, 10, 3 );

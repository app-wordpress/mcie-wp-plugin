<?php
/**
 * MCIE Assistance – formulaires de contact → tickets (1.23.0).
 *
 * Tout message envoyé par un formulaire de contact ouvre un ticket « Nouveau »
 * dans l'assistance. Les e-mails habituels partent ensuite (hook mciea_ticket_cree) :
 * notification au support et accusé de réception avec le lien de suivi au demandeur.
 *
 * Sources prises en charge :
 *   - formulaire Contact du thème INFRAMCIE (appel direct à mciea_creer_ticket()) ;
 *   - Contact Form 7, s'il est installé (wpcf7_mail_sent) ;
 *   - tout autre formulaire : do_action( 'mciea_formulaire_contact', array( 'nom' => …, 'email' => …, 'sujet' => …, 'message' => … ) ).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Crée un ticket à partir d'un formulaire.
 *
 * @param array $a nom, email, sujet, message, source (libellé), type (incident|demande), cat, prio, poste.
 * @return int|WP_Error ID du ticket.
 */
function mciea_creer_ticket( $a ) {
	$a = wp_parse_args( (array) $a, array(
		'nom' => '', 'email' => '', 'sujet' => '', 'message' => '',
		'source' => 'Formulaire de contact', 'type' => '', 'cat' => '', 'prio' => 'normale', 'poste' => '',
	) );
	$nom   = mb_substr( trim( sanitize_text_field( (string) $a['nom'] ) ), 0, 80 );
	$email = sanitize_email( (string) $a['email'] );
	$sujet = trim( sanitize_text_field( (string) $a['sujet'] ) );
	$msg   = mb_substr( trim( sanitize_textarea_field( (string) $a['message'] ) ), 0, 8000 );
	if ( '' === $nom || ! is_email( $email ) || '' === $msg ) {
		return new WP_Error( 'mciea_champs', 'Nom, e-mail ou message manquant.' );
	}

	/* Demandeur connecté avec la même adresse : le ticket est rattaché à son compte */
	$user   = wp_get_current_user();
	$auteur = ( $user->exists() && 0 === strcasecmp( (string) $user->user_email, $email ) ) ? (int) $user->ID : 0;

	$type = isset( mciea_types()[ $a['type'] ] ) ? $a['type'] : mciea_formulaire_type( $sujet );
	$cats = mciea_categories();
	$cat  = in_array( $a['cat'], $cats, true ) ? $a['cat'] : mciea_formulaire_categorie( $sujet, $cats );
	$prio = isset( mciea_priorites()[ $a['prio'] ] ) && 'urgente' !== $a['prio'] ? $a['prio'] : 'normale';

	$objet = mb_substr( ( $sujet ? $sujet : 'Nouveau message' ) . ' – ' . $nom, 0, 150 );
	$texte = $msg . "\n\n— " . sanitize_text_field( (string) $a['source'] ) . ( $sujet ? ' · sujet : ' . $sujet : '' );

	$cle = wp_generate_password( 24, false, false );
	$id  = wp_insert_post( array(
		'post_type'    => MCIEA_CPT,
		'post_status'  => 'private',
		'post_title'   => $objet,
		'post_content' => $texte,
		'post_author'  => $auteur,
		'meta_input'   => array(
			'_mciea_num'    => mciea_next_num(),
			'_mciea_type'   => $type,
			'_mciea_cat'    => $cat,
			'_mciea_prio'   => $prio,
			'_mciea_statut' => 'nouveau',
			'_mciea_nom'    => $nom,
			'_mciea_email'  => $email,
			'_mciea_poste'  => mb_substr( sanitize_text_field( (string) $a['poste'] ), 0, 60 ),
			'_mciea_cle'    => $cle,
			'_mciea_maj'    => time(),
			'_mciea_source' => 'formulaire',
		),
	), true );
	if ( is_wp_error( $id ) ) { return $id; }
	if ( ! $id ) { return new WP_Error( 'mciea_technique', 'Ticket non créé.' ); }
	do_action( 'mciea_ticket_cree', $id );
	return (int) $id;
}

/** Type du ticket d'après le sujet : incident pour l'assistance technique et la connexion, sinon demande */
function mciea_formulaire_type( $sujet ) {
	$type = preg_match( '/assistance technique|connexion|mot de passe|panne|erreur|incident/iu', (string) $sujet ) ? 'incident' : 'demande';
	return apply_filters( 'mciea_formulaire_type', $type, $sujet );
}

/** Catégorie d'après le sujet (catégorie identique, sinon correspondance par mots-clés, sinon « Autre ») */
function mciea_formulaire_categorie( $sujet, $cats ) {
	$sujet = (string) $sujet;
	if ( in_array( $sujet, $cats, true ) ) { return $sujet; }
	$regles = apply_filters( 'mciea_formulaire_regles', array(
		'/compte|connexion|mot de passe|inscription/iu' => '/compte|mot de passe/iu',
		'/application|synology|drive|calendar|chat|logiciel/iu' => '/logiciel|application/iu',
		'/messagerie|e-?mail|webmail/iu'                => '/messagerie/iu',
		'/r[ée]seau|internet|vpn|wi-?fi/iu'             => '/r[ée]seau|internet/iu',
		'/mat[ée]riel|poste|imprimante/iu'              => '/mat[ée]riel/iu',
	) );
	foreach ( $regles as $si => $cible ) {
		if ( ! preg_match( $si, $sujet ) ) { continue; }
		foreach ( $cats as $c ) {
			if ( preg_match( $cible, $c ) ) { return $c; }
		}
	}
	foreach ( $cats as $c ) {
		if ( 0 === strcasecmp( $c, 'Autre' ) ) { return $c; }
	}
	return end( $cats );
}

/* Tout autre formulaire du site peut ouvrir un ticket par ce hook */
add_action( 'mciea_formulaire_contact', function ( $a ) {
	mciea_creer_ticket( $a );
} );

/* Contact Form 7 : chaque envoi réussi ouvre aussi un ticket */
add_action( 'wpcf7_mail_sent', function ( $form ) {
	if ( ! class_exists( 'WPCF7_Submission' ) ) { return; }
	$s = WPCF7_Submission::get_instance();
	if ( ! $s ) { return; }
	$d    = (array) $s->get_posted_data();
	$pick = function ( $keys ) use ( $d ) {
		foreach ( $keys as $k ) {
			if ( isset( $d[ $k ] ) && '' !== $d[ $k ] ) { return is_array( $d[ $k ] ) ? implode( ', ', $d[ $k ] ) : (string) $d[ $k ]; }
		}
		return '';
	};
	$titre = is_object( $form ) && method_exists( $form, 'title' ) ? $form->title() : 'Contact Form 7';
	mciea_creer_ticket( array(
		'nom'     => $pick( array( 'your-name', 'nom', 'name', 'votre-nom' ) ),
		'email'   => $pick( array( 'your-email', 'email', 'e-mail', 'votre-email' ) ),
		'sujet'   => $pick( array( 'your-subject', 'sujet', 'subject', 'objet' ) ),
		'message' => $pick( array( 'your-message', 'message', 'votre-message' ) ),
		'source'  => 'Formulaire « ' . $titre . ' »',
	) );
} );

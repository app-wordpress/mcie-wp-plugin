<?php
/**
 * MCIE Newsletter – onglet « Newsletters » (1.5.0) : bibliothèque de lettres.
 *
 * Liste les newsletters enregistrées, avec les boutons Créer, Modifier, Dupliquer, Supprimer et « Préparer l’envoi ».
 * Au premier passage d’un administrateur, trois lettres sont ajoutées : « Culture : l’histoire de l’informatique »,
 * « Numéro 1 – Nouveautés de décembre 2026 » et « Vérifiez vos courriers indésirables ». Elles sont ensuite à vous :
 * modifiables, supprimables, et jamais recréées. Rien n’est envoyé sans le clic « Envoyer aux abonnés » de l’onglet
 * « Écrire et envoyer ».
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const MCIENL_CPT = 'mcienl_lettre';

add_action( 'init', function () {
	register_post_type( MCIENL_CPT, array(
		'label' => 'Newsletters', 'public' => false, 'show_ui' => false, 'show_in_rest' => false,
		'supports' => array( 'title', 'editor' ), 'rewrite' => false, 'query_var' => false, 'can_export' => true,
	) );
} );

function mcienl_lettres_url( $args = array() ) {
	return mcienl_url( 'lettres', $args );
}

/** Lettre enregistrée (WP_Post) ou null */
function mcienl_lettre( $id ) {
	$p = $id ? get_post( (int) $id ) : null;
	return ( $p && MCIENL_CPT === $p->post_type ) ? $p : null;
}

function mcienl_lettre_ajouter( $sujet, $corps, $cibles = array(), $modele = '' ) {
	$id = wp_insert_post( wp_slash( array( 'post_type' => MCIENL_CPT, 'post_status' => 'draft', 'post_title' => $sujet, 'post_content' => $corps ) ), true );
	if ( is_wp_error( $id ) || ! $id ) { return 0; }
	update_post_meta( $id, '_mcienl_cibles', array_values( (array) $cibles ) );
	if ( $modele ) { update_post_meta( $id, '_mcienl_modele', $modele ); }
	return (int) $id;
}

/** Trois lettres de départ, ajoutées une seule fois */
add_action( 'admin_init', function () {
	if ( get_option( 'mcienl_lettres_seed' ) || ! current_user_can( 'manage_options' ) || ! post_type_exists( MCIENL_CPT ) ) { return; }
	update_option( 'mcienl_lettres_seed', 1, false );
	$cult = isset( mcienl_sujets()['culture'] ) ? array( 'culture' ) : array();
	$l    = array();
	if ( function_exists( 'mcienl_culture_lettre' ) ) { $l['culture'] = array( mcienl_culture_lettre(), $cult ); }
	if ( function_exists( 'mcienl_numero1' ) )        { $l['numero1'] = array( mcienl_numero1(), array() ); }
	if ( function_exists( 'mcienl_modele_spam' ) )    { $l['spam']    = array( mcienl_modele_spam(), array() ); }
	foreach ( $l as $k => $v ) { mcienl_lettre_ajouter( $v[0]['sujet'], $v[0]['corps'], $v[1], $k ); }
} );

/** Actions : enregistrer, supprimer, dupliquer, préparer l’envoi */
add_action( 'admin_post_mcienl_lettre', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé' ); }
	check_admin_referer( 'mcienl_lettre' );
	$do = sanitize_key( $_POST['do'] ?? '' ); // phpcs:ignore
	$id = (int) ( $_POST['id'] ?? 0 ); // phpcs:ignore
	$p  = mcienl_lettre( $id );
	$cl = function () {
		return array_values( array_intersect( array_keys( mcienl_sujets() ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['cibles'] ?? array() ) ) ) ); // phpcs:ignore
	};
	if ( 'enregistrer' === $do ) {
		$sujet = sanitize_text_field( wp_unslash( $_POST['sujet'] ?? '' ) ); // phpcs:ignore
		$corps = wp_kses_post( wp_unslash( $_POST['corps'] ?? '' ) ); // phpcs:ignore
		if ( '' === $sujet || '' === trim( wp_strip_all_tags( $corps ) ) ) {
			wp_safe_redirect( mcienl_lettres_url( array( 'edit' => $id, 'lm' => 'vide' ) ) ); exit;
		}
		if ( $p ) {
			wp_update_post( wp_slash( array( 'ID' => $p->ID, 'post_title' => $sujet, 'post_content' => $corps ) ) );
			update_post_meta( $p->ID, '_mcienl_cibles', $cl() );
		} else {
			mcienl_lettre_ajouter( $sujet, $corps, $cl() );
		}
		wp_safe_redirect( mcienl_lettres_url( array( 'lm' => 'enregistre' ) ) ); exit;
	}
	if ( $p && 'supprimer' === $do ) { wp_delete_post( $p->ID, true ); wp_safe_redirect( mcienl_lettres_url( array( 'lm' => 'supprime' ) ) ); exit; }
	if ( $p && 'dupliquer' === $do ) {
		mcienl_lettre_ajouter( 'Copie de ' . $p->post_title, $p->post_content, (array) get_post_meta( $p->ID, '_mcienl_cibles', true ) );
		wp_safe_redirect( mcienl_lettres_url( array( 'lm' => 'duplique' ) ) ); exit;
	}
	/* 1.7.2 : envoi exceptionnel à tous les comptes du site, sans les abonner */
	if ( $p && 'tous_comptes' === $do ) {
		$n = function_exists( 'mcienl_programmer_comptes' ) ? mcienl_programmer_comptes( $p->post_title, $p->post_content ) : 0;
		$r = $n ? mcienl_envoyer_maintenant( 15 ) : array( 'ok' => 0, 'ko' => 0, 'reste' => 0 );
		set_transient( 'mcienl_comptes_res', array( $n, $r ), 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( mcienl_lettres_url( array( 'lm' => $n ? 'comptes' : 'comptes_vide' ) ) ); exit;
	}
	if ( $p && 'preparer' === $do ) {
		$cibles = array_values( array_intersect( array_keys( mcienl_sujets() ), (array) get_post_meta( $p->ID, '_mcienl_cibles', true ) ) );
		set_transient( 'mcienl_brouillon', array( 'sujet' => $p->post_title, 'corps' => $p->post_content, 'cibles' => $cibles ), DAY_IN_SECONDS );
		wp_safe_redirect( mcienl_url( 'envoyer', array( 'msg' => 'ok' ) ) ); exit;
	}
	wp_safe_redirect( mcienl_lettres_url() ); exit;
} );

function mcienl_lettre_form_action( $do, $id, $etiquette, $classe = 'button', $confirm = '' ) {
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"'
		. ( $confirm ? ' onsubmit="return confirm(\'' . esc_js( $confirm ) . '\')"' : '' ) . '>'
		. '<input type="hidden" name="action" value="mcienl_lettre"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="id" value="' . (int) $id . '">'
		. wp_nonce_field( 'mcienl_lettre', '_wpnonce', true, false ) . mcienl_retour_champ()
		. '<button class="' . esc_attr( $classe ) . '">' . esc_html( $etiquette ) . '</button></form> ';
}

/** Contenu de l’onglet « Newsletters » */
function mcienl_lettres_page() {
	$lm  = sanitize_key( $_GET['lm'] ?? '' ); // phpcs:ignore
	$msg = array( 'enregistre' => array( 'success', 'Newsletter enregistrée.' ), 'supprime' => array( 'success', 'Newsletter supprimée.' ), 'duplique' => array( 'success', 'Newsletter dupliquée.' ), 'vide' => array( 'error', 'Indiquez un objet et un message.' ) );
	if ( isset( $msg[ $lm ] ) ) { echo '<div class="notice notice-' . esc_attr( $msg[ $lm ][0] ) . '"><p>' . esc_html( $msg[ $lm ][1] ) . '</p></div>'; }
	if ( 'comptes' === $lm && ( $cr = get_transient( 'mcienl_comptes_res' ) ) ) {
		echo '<div class="notice notice-success"><p>' . esc_html( sprintf( 'Envoi exceptionnel à tous les comptes du site : %1$d destinataire(s). %2$d e-mail(s) déjà remis, %3$d en échec, %4$d partiront par lots dans les prochaines minutes. Aucun compte n\'a été abonné à la newsletter.', (int) $cr[0], (int) $cr[1]['ok'], (int) $cr[1]['ko'], (int) $cr[1]['reste'] ) ) . '</p></div>';
	}
	if ( 'comptes_vide' === $lm ) { echo '<div class="notice notice-error"><p>Aucun compte avec une adresse e-mail valide.</p></div>'; }
	$suj = mcienl_sujets();

	/* Création / modification */
	if ( isset( $_GET['edit'] ) ) { // phpcs:ignore
		$id = (int) $_GET['edit']; // phpcs:ignore
		$p  = mcienl_lettre( $id );
		$id = $p ? $p->ID : 0;
		$c  = $p ? (array) get_post_meta( $p->ID, '_mcienl_cibles', true ) : array();
		echo '<h2>' . ( $p ? 'Modifier la newsletter' : 'Créer une newsletter' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="mcienl_lettre"><input type="hidden" name="do" value="enregistrer"><input type="hidden" name="id" value="' . (int) $id . '">'
			. wp_nonce_field( 'mcienl_lettre', '_wpnonce', true, false ) . mcienl_retour_champ()
			. '<p><label><b>Objet</b><br><input type="text" name="sujet" class="large-text" value="' . esc_attr( $p ? $p->post_title : '' ) . '"></label></p>'; // phpcs:ignore
		wp_editor( $p ? $p->post_content : '', 'mcienl_lettre_corps', array( 'textarea_name' => 'corps', 'textarea_rows' => 16, 'media_buttons' => current_user_can( 'upload_files' ) ) );
		echo '<p><b>Destinataires par défaut</b> (aucun coché = tous les abonnés) :<br>';
		foreach ( $suj as $k => $s ) { echo '<label style="margin-right:14px"><input type="checkbox" name="cibles[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, $c, true ), true, false ) . '> ' . esc_html( $s[0] ) . '</label>'; } // phpcs:ignore
		echo '</p><p><button class="button button-primary">Enregistrer la newsletter</button> <a class="button" href="' . esc_url( mcienl_lettres_url() ) . '">Annuler</a></p></form>';
		return;
	}

	/* Liste */
	$q = get_posts( array( 'post_type' => MCIENL_CPT, 'post_status' => array( 'draft', 'publish', 'private' ), 'numberposts' => 200, 'orderby' => 'modified', 'order' => 'DESC' ) );
	echo '<p><a class="button button-primary" href="' . esc_url( mcienl_lettres_url( array( 'edit' => 0 ) ) ) . '">Créer une newsletter</a></p>';
	if ( ! $q ) { echo '<p>Aucune newsletter enregistrée. Cliquez sur « Créer une newsletter ».</p>'; return; }
	$nbc = function_exists( 'mcienl_comptes_destinataires' ) ? count( mcienl_comptes_destinataires() ) : 0;
	echo '<table class="widefat striped"><thead><tr><th>Objet</th><th>Destinataires</th><th>Modifiée</th><th>Actions</th></tr></thead><tbody>';
	foreach ( $q as $p ) {
		$c   = array_intersect( array_keys( $suj ), (array) get_post_meta( $p->ID, '_mcienl_cibles', true ) );
		$dst = $c ? implode( ', ', array_map( function ( $k ) use ( $suj ) { return $suj[ $k ][0]; }, $c ) ) : 'Tous les abonnés';
		echo '<tr><td><b>' . esc_html( $p->post_title ) . '</b></td><td>' . esc_html( $dst ) . '</td><td>' . esc_html( get_the_modified_date( 'd/m/Y H:i', $p ) ) . '</td><td>' // phpcs:ignore
			. '<a class="button" href="' . esc_url( mcienl_lettres_url( array( 'edit' => $p->ID ) ) ) . '">Modifier</a> '
			. mcienl_lettre_form_action( 'preparer', $p->ID, 'Préparer l’envoi', 'button button-primary' )
			. mcienl_lettre_form_action( 'tous_comptes', $p->ID, 'Envoyer à tous les comptes', 'button', sprintf( 'Envoi EXCEPTIONNEL de « %s » à tous les comptes du site (%d adresses : utilisateurs, techniciens, administrateurs…), abonnés ou non. Personne ne sera abonné à la newsletter ; les personnes désinscrites restent exclues. Envoyer maintenant ?', $p->post_title, $nbc ) )
			. mcienl_lettre_form_action( 'dupliquer', $p->ID, 'Dupliquer' )
			. mcienl_lettre_form_action( 'supprimer', $p->ID, 'Supprimer', 'button-link-delete', 'Supprimer définitivement cette newsletter ?' )
			. '</td></tr>'; // phpcs:ignore
	}
	echo '</tbody></table><p class="description">« Préparer l’envoi » place la newsletter dans l’onglet « Écrire et envoyer » pour relecture et e-mail de test. Rien n’est envoyé sans le clic « Envoyer aux abonnés ».</p>';
}

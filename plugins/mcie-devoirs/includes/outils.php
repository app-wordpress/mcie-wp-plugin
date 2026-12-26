<?php
/**
 * MCIE Devoirs – outils : devoir de test (avec copie déposée), import des modèles des projets des portails.
 */
defined( 'ABSPATH' ) || exit;

/**
 * Crée un devoir de test attribué à $uid et y dépose une copie de $uid.
 * Retourne array( devoir_id, rendu_id ).
 */
function mcied_creer_test( $uid ) {
	$uid = (int) $uid;
	$d = wp_insert_post( array(
		'post_type' => 'mcied_devoir', 'post_status' => 'publish', 'post_author' => $uid,
		'post_title' => 'Devoir de test – plateforme MCIE Devoirs',
		'post_content' => '<p>Ce devoir sert à vérifier la plateforme : attribution, dépôt d\'une copie, correction par l\'IA, validation et affichage de la note.</p><ol><li>Expliquez en quelques lignes le rôle d\'un serveur DHCP.</li><li>Donnez la commande PowerShell qui affiche la configuration IP d\'un poste.</li><li>Citez deux bonnes pratiques de sécurité pour un compte administrateur.</li></ol>',
	) );
	if ( ! $d || is_wp_error( $d ) ) { return array( 0, 0 ); }
	$bareme = array(
		array( 'id' => 'c1', 'libelle' => 'Rôle du DHCP', 'points' => 8, 'description' => 'Attribution automatique d\'adresse, masque, passerelle, DNS ; bail ; DORA' ),
		array( 'id' => 'c2', 'libelle' => 'Commande PowerShell', 'points' => 6, 'description' => 'Get-NetIPConfiguration (ou Get-NetIPAddress) ; ipconfig /all accepté pour moitié' ),
		array( 'id' => 'c3', 'libelle' => 'Sécurité du compte administrateur', 'points' => 6, 'description' => 'Compte nominatif séparé, mot de passe long, MFA, moindre privilège, LAPS' ),
	);
	$meta = array(
		'bareme' => $bareme, 'portails' => array_keys( mcied_portails() ), 'matiere' => 'Test', 'duree' => '15 minutes', 'modalite' => 'individuel',
		'attendus' => "1. Le DHCP distribue automatiquement la configuration IP (adresse, masque, passerelle, DNS) pour une durée (bail), échange DORA.\n2. Get-NetIPConfiguration.\n3. Compte d'administration distinct du compte courant, mot de passe long et unique, MFA, moindre privilège.",
		'consignes' => 'Répondez directement dans la zone de texte.', 'texte_requis' => 1, 'fichier_requis' => 0,
		'statut' => 'publie', 'ouverture' => 0, 'echeance' => time() + 7 * DAY_IN_SECONDS, 'cibles_users' => array( $uid ), 'tous' => 0,
		'ia_auto' => -1, 'note_visible' => 'immediat', 'note_sur' => 20, 'coef' => 1, 'tentatives' => 3,
	);
	foreach ( $meta as $k => $v ) { mcied_set_meta( $d, $k, $v ); }
	$u = get_userdata( $uid );
	$texte = "1. Le serveur DHCP attribue automatiquement aux postes une adresse IP, le masque, la passerelle et les serveurs DNS, pour une durée appelée bail. L'échange se fait en quatre messages : Discover, Offer, Request, Ack.\n\n2. Get-NetIPConfiguration (ou ipconfig /all).\n\n3. Utiliser un compte d'administration séparé du compte de tous les jours, avec un mot de passe long et unique et une double authentification ; ne donner que les droits nécessaires.";
	$r = wp_insert_post( wp_slash( array( 'post_type' => 'mcied_rendu', 'post_status' => 'private', 'post_parent' => $d, 'post_author' => $uid, 'post_title' => 'Devoir de test – ' . ( $u ? $u->user_login : $uid ), 'post_content' => $texte ) ) );
	if ( $r && ! is_wp_error( $r ) ) {
		update_post_meta( $r, '_mcied_fichiers', array() );
		update_post_meta( $r, '_mcied_remis_le', time() );
		update_post_meta( $r, '_mcied_tentative', 1 );
		update_post_meta( $r, '_mcied_empreinte', mcied_empreinte( $texte ) );
		mcied_set_meta( $r, 'statut_rendu', 'remis' );
		if ( mcied_reglages( 'ia_actif' ) && '' !== mcied_cle_ia() . ( 'compatible' === mcied_reglages( 'ia_fournisseur' ) ? 'x' : '' ) ) { mcied_programmer_correction( $r ); }
	}
	mcied_log( 'Devoir de test créé et copie déposée', $d, $u ? $u->user_login : '' );
	return array( (int) $d, (int) $r );
}

/** Importe les modèles des projets complémentaires des portails (128 modèles) */
function mcied_importer_modeles_projets() {
	$j = json_decode( (string) @file_get_contents( MCIED_DIR . 'data/modeles-projets.json' ), true ); // phpcs:ignore
	$deja = array_flip( array_map( 'strtolower', wp_list_pluck( get_posts( array( 'post_type' => 'mcied_modele', 'post_status' => 'any', 'numberposts' => -1 ) ), 'post_title' ) ) );
	$n = 0;
	foreach ( (array) ( $j['modeles'] ?? array() ) as $m ) {
		if ( isset( $deja[ strtolower( $m['titre'] ) ] ) ) { continue; }
		$id = wp_insert_post( wp_slash( array( 'post_type' => 'mcied_modele', 'post_status' => 'publish', 'post_title' => $m['titre'], 'post_content' => $m['enonce'], 'post_author' => get_current_user_id() ) ) );
		if ( ! $id || is_wp_error( $id ) ) { continue; }
		foreach ( array_keys( mcied_champs() ) as $k ) { if ( array_key_exists( $k, $m ) ) { mcied_set_meta( $id, $k, $m[ $k ] ); } }
		$n++;
	}
	update_option( 'mcied_modeles_projets', time(), false );
	if ( $n ) { mcied_log( 'Modèles des projets importés', 0, $n . ' modèle(s)' ); }
	return $n;
}

/* Actions (tableau de bord du plugin et espace Administration du thème) */
add_action( 'admin_post_mcied_outil', function () {
	check_admin_referer( 'mcied_outil' );
	if ( ! mcied_est_enseignant() ) { wp_die( 'Accès refusé.', 403 ); }
	$retour = wp_get_referer() ?: admin_url( 'admin.php?page=mcied' );
	$quoi = sanitize_key( $_GET['quoi'] ?? '' );
	if ( 'test' === $quoi ) {
		list( $d, $r ) = mcied_creer_test( get_current_user_id() );
		set_transient( 'mcied_msg_' . get_current_user_id(), array( $d ? 'ok' : 'err', $d ? 'Devoir de test créé, attribué à votre compte, et copie déposée. <a href="' . esc_url( mcied_url_eleve( $d ) ) . '">Voir dans Mes devoirs</a> · <a href="' . esc_url( admin_url( 'admin.php?page=mcied&vue=rendu&id=' . $r ) ) . '">Ouvrir la copie</a>' : 'Création impossible.' ), 300 );
	} elseif ( 'modeles_projets' === $quoi ) {
		$n = mcied_importer_modeles_projets();
		set_transient( 'mcied_msg_' . get_current_user_id(), array( 'ok', $n . ' modèle(s) importé(s) (projets complémentaires des 4 portails).' ), 300 );
	}
	wp_safe_redirect( $retour );
	exit;
} );

function mcied_outil_url( $quoi ) { return wp_nonce_url( admin_url( 'admin-post.php?action=mcied_outil&quoi=' . $quoi ), 'mcied_outil' ); }

/* À la première activation : devoir de test pour l'administrateur qui active, et modèles des projets */
add_action( 'admin_init', function () {
	if ( get_option( 'mcied_test_fait' ) || ! current_user_can( 'manage_options' ) ) { return; }
	update_option( 'mcied_test_fait', time(), false );
	mcied_creer_test( get_current_user_id() );
	if ( ! get_option( 'mcied_modeles_projets' ) ) { mcied_importer_modeles_projets(); }
} );

/* Liens pour le thème INFRAMCIE (menu du compte) */
add_filter( 'mcie_account_links', function ( $l ) {
	if ( ! is_user_logged_in() ) { return $l; }
	$l[] = array( 'id' => 'devoirs', 'url' => mcied_url_eleve(), 'icon' => 'upload', 'label' => 'Déposer un devoir', 'small' => 'Mes devoirs à rendre' );
	$l[] = array( 'id' => 'notes', 'url' => mcied_url_eleve( 0, array( 'onglet' => 'notes' ) ), 'icon' => 'chart', 'label' => 'Mes notes', 'small' => 'Notes et moyenne' );
	return $l;
} );

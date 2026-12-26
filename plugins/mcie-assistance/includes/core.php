<?php
/**
 * MCIE Assistance – cœur : réglages, type de contenu « ticket », rôle technicien, outils.
 *
 * Un ticket = un article privé du type mcie_ticket.
 *   post_title   : objet de la demande
 *   post_content : description initiale
 *   post_author  : demandeur connecté (0 pour une demande sans compte)
 * Métadonnées :
 *   _mciea_num        numéro lisible (AST-2026-0001)
 *   _mciea_type       incident | demande
 *   _mciea_cat        catégorie (Matériel, Réseau…)
 *   _mciea_prio       basse | normale | haute | urgente
 *   _mciea_statut     nouveau | en_cours | attente | resolu | clos
 *   _mciea_tech       ID de l'utilisateur technicien assigné
 *   _mciea_nom, _mciea_email, _mciea_poste   demandeur
 *   _mciea_cle        clé de suivi (lien privé envoyé par e-mail)
 *   _mciea_msg        un message du fil (plusieurs entrées, dans l'ordre)
 *   _mciea_maj        dernière activité (horodatage)
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Réglages                                                            */
/* ------------------------------------------------------------------ */
function mciea_defaults() {
	$mail = get_option( 'admin_email' );
	if ( function_exists( 'mcie_form_email' ) ) {
		$m = mcie_form_email();
		if ( is_email( $m ) ) { $mail = $m; }
	}
	return array(
		'email'      => $mail,
		'prefixe'    => 'AST',
		'categories' => "Matériel (poste, imprimante)\nLogiciel et applications\nRéseau et Internet\nCompte et mot de passe\nMessagerie\nTéléphonie\nAutre",
		'invites'    => 1,
		'page_id'    => 0,
		'menu'       => 1,
		'kb_actif'   => 1,   /* base de connaissances */
		'kb_auto'    => 1,   /* tickets résolus et clos publiés automatiquement */
		'kb_public'  => 0,   /* inutilisé : base réservée aux techniciens */
		'demandeurs_seuls' => 0, /* tickets réservés au rôle Demandeur assistance */
		'reponses'   => "Prise en charge | Bonjour, nous avons bien pris en charge votre demande et revenons vers vous rapidement.\nInformations manquantes | Bonjour, pouvez-vous nous préciser : le message d'erreur exact, l'heure du problème et le poste concerné ?\nProblème résolu | Bonjour, le problème est corrigé. Merci de vérifier de votre côté et de nous prévenir si cela persiste.\nRedémarrage | Bonjour, pouvez-vous redémarrer le poste puis tester à nouveau ? Dites-nous si le problème subsiste.",
	);
}

function mciea_opt( $key = null ) {
	/* 1.27.0 : réglages fusionnés une seule fois par requête (recalculés si l'option change) */
	static $raw = null, $o = null;
	$r = get_option( 'mciea_reglages', array() );
	if ( null === $o || $r !== $raw ) { $raw = $r; $o = wp_parse_args( (array) $r, mciea_defaults() ); }
	return null === $key ? $o : ( isset( $o[ $key ] ) ? $o[ $key ] : null );
}

function mciea_statuts() {
	return array(
		'nouveau'  => 'Nouveau',
		'en_cours' => 'En cours',
		'attente'  => 'En attente du demandeur',
		'resolu'   => 'Résolu',
		'clos'     => 'Clos',
	);
}

function mciea_priorites() {
	return array( 'basse' => 'Basse', 'normale' => 'Normale', 'haute' => 'Haute', 'urgente' => 'Urgente' );
}

function mciea_types() {
	return array( 'incident' => 'Incident (quelque chose ne fonctionne pas)', 'demande' => 'Demande (accès, installation, information)' );
}

function mciea_type_court( $t ) {
	return 'incident' === $t ? 'Incident' : 'Demande';
}

/** 1.25.0 : catégories proposées aux visiteurs non connectés (intéressés par les offres et le site) */
function mciea_categories_visiteur() {
	return (array) apply_filters( 'mciea_categories_visiteur', array(
		'Offres et tarifs',
		'Essai gratuit 15 jours',
		'Inscription et création de compte',
		'Abonnement et paiement',
		'École ou établissement partenaire',
		'Contenu des formations BTS SIO (SISR / SLAM)',
		'Portails, cours et devoirs',
		'Connexion et mot de passe',
		'Partenariat et entreprises',
		'Autre',
	) );
}

function mciea_categories() {
	if ( ! is_user_logged_in() && ! is_admin() && ! wp_doing_cron() ) { return mciea_categories_visiteur(); } /* visiteurs : catégories orientées offres et site */
	$c = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) mciea_opt( 'categories' ) ) ) );
	$c = array_values( array_filter( $c, function ( $x ) { return ! in_array( mb_strtolower( $x ), array( 'autre', 'autres' ), true ); } ) );
	$c[] = 'Autre'; /* 1.24.0 : choix « Autre » toujours présent, en dernier, dans tous les formulaires */
	return $c;
}

function mciea_label( $list, $key ) {
	return isset( $list[ $key ] ) ? $list[ $key ] : $key;
}

/* ------------------------------------------------------------------ */
/* Type de contenu                                                     */
/* ------------------------------------------------------------------ */
add_action( 'init', 'mciea_register' );
function mciea_register() {
	register_post_type( MCIEA_CPT, array(
		'labels'          => array(
			'name'               => 'Assistance',
			'singular_name'      => 'Ticket',
			'menu_name'          => 'Assistance',
			'all_items'          => 'Tous les tickets',
			'add_new'            => 'Nouveau ticket',
			'add_new_item'       => 'Nouveau ticket',
			'edit_item'          => 'Traiter le ticket',
			'search_items'       => 'Rechercher un ticket',
			'not_found'          => 'Aucun ticket',
			'not_found_in_trash' => 'Aucun ticket dans la corbeille',
		),
		'public'              => false,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'show_in_rest'        => false,
		'menu_position'       => 26,
		'menu_icon'           => 'dashicons-sos',
		'supports'            => array( 'title', 'editor' ),
		'capability_type'     => array( 'mcie_ticket', 'mcie_tickets' ),
		'map_meta_cap'        => true,
		'rewrite'             => false,
		'query_var'           => false,
	) );
}

/** Toutes les capacités du type ticket + la capacité « traiter » */
function mciea_caps() {
	$caps = array( MCIEA_CAP, 'read' );
	foreach ( array( 'edit', 'read_private', 'delete', 'delete_private', 'delete_published', 'delete_others', 'edit_private', 'edit_published', 'edit_others', 'publish', 'create' ) as $c ) {
		$caps[] = $c . '_mcie_tickets';
	}
	return $caps;
}

/* ------------------------------------------------------------------ */
/* Activation : rôle, capacités, page « Assistance »                   */
/* ------------------------------------------------------------------ */
function mciea_activate() {
	mciea_register();
	foreach ( array( 'administrator' ) as $r ) { /* techniciens : rôles de niveau (MCIE Assistance 1.19) */
		$role = get_role( $r );
		if ( ! $role ) { continue; }
		foreach ( mciea_caps() as $c ) { $role->add_cap( $c ); }
	}
	$o = (array) get_option( 'mciea_reglages', array() );
	$p = ! empty( $o['page_id'] ) ? get_post( (int) $o['page_id'] ) : null;
	if ( ! $p || 'trash' === $p->post_status ) {
		$p = get_page_by_path( 'assistance' );
	}
	if ( ! $p ) {
		$id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Assistance',
			'post_name'    => 'assistance',
			'post_content' => '<!-- wp:shortcode -->[mcie_assistance]<!-- /wp:shortcode -->',
		) );
	} else {
		$id = $p->ID;
		if ( false === strpos( (string) $p->post_content, '[mcie_assistance' ) ) {
			wp_update_post( array( 'ID' => $id, 'post_content' => $p->post_content . "\n\n<!-- wp:shortcode -->[mcie_assistance]<!-- /wp:shortcode -->" ) );
		}
	}
	$o['page_id'] = (int) $id;
	update_option( 'mciea_reglages', $o );
	if ( false === get_option( 'mciea_compteur' ) ) { add_option( 'mciea_compteur', array(), '', 'no' ); }
	flush_rewrite_rules();
}

function mciea_deactivate() {
	flush_rewrite_rules();
}

/* ------------------------------------------------------------------ */
/* Outils                                                              */
/* ------------------------------------------------------------------ */
function mciea_page_url( $args = array() ) {
	$id  = (int) mciea_opt( 'page_id' );
	$url = $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : home_url( '/assistance/' );
	return $args ? add_query_arg( $args, $url ) : $url;
}

/** Numéro suivant : PREFIXE-ANNÉE-0001 (remis à 1 chaque année) */
function mciea_next_num() {
	$y = (int) wp_date( 'Y' );
	$c = (array) get_option( 'mciea_compteur', array() );
	$n = isset( $c[ $y ] ) ? (int) $c[ $y ] + 1 : 1;
	$c[ $y ] = $n;
	update_option( 'mciea_compteur', $c, false );
	$pre = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) mciea_opt( 'prefixe' ) ) );
	return ( $pre ? $pre : 'AST' ) . '-' . $y . '-' . str_pad( (string) $n, 4, '0', STR_PAD_LEFT );
}

function mciea_is_tech( $user_id = 0 ) {
	return $user_id ? user_can( $user_id, MCIEA_CAP ) : current_user_can( MCIEA_CAP );
}

/** Techniciens (utilisateurs qui ont la capacité de traiter les tickets) */
function mciea_techniciens() {
	if ( function_exists( 'mciea_assignables' ) ) { return mciea_assignables(); } /* techniciens, administrateurs, administrateurs WordPress */
	return get_users( array( 'capability' => MCIEA_CAP, 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name', 'user_email' ) ) );
}

function mciea_get( $id, $key ) {
	return get_post_meta( $id, '_mciea_' . $key, true );
}

/** Données utiles d'un ticket */
function mciea_ticket( $post ) {
	$post = get_post( $post );
	if ( ! $post || MCIEA_CPT !== $post->post_type ) { return null; }
	$id = $post->ID;
	return array(
		'id'      => $id,
		'num'     => (string) mciea_get( $id, 'num' ),
		'objet'   => $post->post_title,
		'texte'   => $post->post_content,
		'type'    => (string) mciea_get( $id, 'type' ),
		'cat'     => (string) mciea_get( $id, 'cat' ),
		'prio'    => (string) mciea_get( $id, 'prio' ),
		'statut'  => (string) mciea_get( $id, 'statut' ),
		'tech'    => (int) mciea_get( $id, 'tech' ),
		'nom'     => (string) mciea_get( $id, 'nom' ),
		'email'   => (string) mciea_get( $id, 'email' ),
		'poste'   => (string) mciea_get( $id, 'poste' ),
		'auteur'  => (int) $post->post_author,
		'date'    => $post->post_date,
		'maj'     => (int) mciea_get( $id, 'maj' ),
		'niveau'  => (string) mciea_get( $id, 'niveau' ),
		'tech_nom'=> (string) mciea_get( $id, 'tech_nom' ),
	);
}

/** Fil des messages (dans l'ordre d'ajout) */
function mciea_messages( $id, $avec_internes = false ) {
	$out = array();
	foreach ( (array) get_post_meta( $id, '_mciea_msg', false ) as $m ) {
		if ( ! is_array( $m ) ) { continue; }
		if ( ! empty( $m['interne'] ) && ! $avec_internes ) { continue; }
		$out[] = $m;
	}
	return $out;
}

/**
 * Ajoute un message au fil.
 * $role : demandeur | technicien | systeme
 */
function mciea_add_message( $id, $texte, $role, $interne = false, $user_id = 0, $nom = '' ) {
	if ( $user_id && '' === $nom ) {
		$u   = get_userdata( $user_id );
		$nom = $u ? $u->display_name : '';
	}
	add_post_meta( $id, '_mciea_msg', array(
		'date'    => time(),
		'role'    => $role,
		'user'    => (int) $user_id,
		'nom'     => sanitize_text_field( $nom ),
		'texte'   => $texte,
		'interne' => $interne ? 1 : 0,
	) );
	update_post_meta( $id, '_mciea_maj', time() );
}

/** Change le statut et trace le changement dans le fil */
function mciea_set_statut( $id, $statut, $user_id = 0 ) {
	$statuts = mciea_statuts();
	if ( ! isset( $statuts[ $statut ] ) ) { return false; }
	$old = (string) mciea_get( $id, 'statut' );
	if ( $old === $statut ) { return false; }
	update_post_meta( $id, '_mciea_statut', $statut );
	if ( in_array( $statut, array( 'resolu', 'clos' ), true ) && ! mciea_get( $id, 'resolu_le' ) ) {
		update_post_meta( $id, '_mciea_resolu_le', time() );
	}
	if ( ! in_array( $statut, array( 'resolu', 'clos' ), true ) ) {
		delete_post_meta( $id, '_mciea_resolu_le' );
	}
	$u = $user_id ? get_userdata( $user_id ) : null;
	mciea_add_message( $id, 'Statut : ' . mciea_label( $statuts, $old ) . ' → ' . $statuts[ $statut ] . ( $u ? ' (par ' . $u->display_name . ')' : '' ), 'systeme' );
	do_action( 'mciea_statut_change', $id, $statut, $old, $user_id );
	return true;
}

/**
 * Le visiteur peut-il voir ce ticket ?
 * Technicien : oui. Demandeur connecté : ses tickets. Sans compte : clé de suivi valide.
 */
function mciea_can_view( $id, $cle = '' ) {
	$pre = apply_filters( 'mciea_can_view_pre', null, $id, $cle ); /* ex. : dépôts de devoirs réservés aux formateurs et au niveau 3 */
	if ( null !== $pre ) { return (bool) $pre; }
	if ( mciea_is_tech() ) { return true; }
	$post = get_post( $id );
	if ( ! $post || MCIEA_CPT !== $post->post_type ) { return false; }
	$uid = get_current_user_id();
	if ( $uid && (int) $post->post_author === $uid ) { return true; }
	$k = (string) mciea_get( $id, 'cle' );
	return '' !== $cle && '' !== $k && hash_equals( $k, (string) $cle );
}

/** Statistiques par statut (pour le tableau de bord) */
function mciea_compter( $args = array() ) {
	/* 1.27.0 : compteurs gardés 10 minutes par personne et par filtre ; toute modification d'un ticket les renouvelle */
	$k = 'mciea_cpt_' . md5( wp_json_encode( array( $args, get_current_user_id(), (int) get_option( 'mciea_cpt_gen', 0 ) ) ) );
	$c = get_transient( $k );
	if ( is_array( $c ) ) { return $c; }
	$c = mciea_compter_direct( $args );
	set_transient( $k, $c, 10 * MINUTE_IN_SECONDS );
	return $c;
}

/** Compteurs renouvelés (une seule écriture par requête) */
function mciea_compter_vider() {
	static $fait = false;
	if ( $fait ) { return; }
	$fait = true;
	update_option( 'mciea_cpt_gen', (int) get_option( 'mciea_cpt_gen', 0 ) + 1, false );
}
add_action( 'save_post_' . MCIEA_CPT, 'mciea_compter_vider' );
add_action( 'mciea_statut_change', 'mciea_compter_vider' );
foreach ( array( 'trashed_post', 'untrashed_post', 'deleted_post' ) as $mciea_h ) {
	add_action( $mciea_h, function ( $id ) { if ( MCIEA_CPT === get_post_type( $id ) ) { mciea_compter_vider(); } } );
}
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $mciea_h ) {
	add_action( $mciea_h, function ( $mid, $id, $key ) { if ( 0 === strpos( (string) $key, '_mciea_' ) && MCIEA_CPT === get_post_type( $id ) ) { mciea_compter_vider(); } }, 10, 3 );
}
unset( $mciea_h );

function mciea_compter_direct( $args = array() ) {
	$out = array();
	foreach ( array_keys( mciea_statuts() ) as $s ) {
		$q = new WP_Query( array_merge( array(
			'post_type'      => MCIEA_CPT,
			'post_status'    => 'private',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_mciea_statut', // phpcs:ignore
			'meta_value'     => $s, // phpcs:ignore
		), $args ) );
		$out[ $s ] = (int) $q->found_posts;
	}
	return $out;
}

/** Durée lisible : « il y a 3 h » */
function mciea_depuis( $ts ) {
	return $ts ? sprintf( 'il y a %s', human_time_diff( $ts, time() ) ) : '';
}

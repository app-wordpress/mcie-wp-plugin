<?php
/**
 * MCIE Prospection – cœur : réglages, tables, liste d'opposition, tâches planifiées.
 *
 * Tables :
 *   {prefix}mciepr_contacts   un contact (personne, établissement ou organisme), 2 000 au plus
 *   {prefix}mciepr_campagnes  une campagne (objet, contenu, segment visé, état)
 *   {prefix}mciepr_envois     un envoi = une campagne × un contact (état, ouverture, clics, jeton de suivi)
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Réglages                                                            */
/* ------------------------------------------------------------------ */
function mciepr_defaults() {
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	return array(
		'nom_exp'      => $site,
		'email_exp'    => '',
		'reply'        => function_exists( 'mcie_form_email' ) ? mcie_form_email() : get_option( 'admin_email' ),
		'identite'     => $site . ' – Dourdan, Île-de-France',
		'motif'        => 'Vous recevez ce message car votre adresse professionnelle est publiquement associée à votre activité ou à votre établissement.',
		'lot'          => 10,    /* e-mails par passage (toutes les 5 minutes) */
		'heure_max'    => 200,   /* e-mails par heure */
		'jour_max'     => 1000,  /* e-mails par jour (mode manuel) */
		'jour_auto'    => 'oui', /* quota du jour calculé : limite de l'hébergeur − marge − abonnés newsletter */
		'limite_heb'   => 500,   /* Amen Email Personal : 500 envois / jour / boîte (Professional : 1 000) */
		'marge'        => 10,    /* e-mails gardés en réserve (Contact, Assistance…) */
		'suivi'        => 'oui', /* ouvertures et clics */
		'max_contacts' => 100000, /* 1.4.0 : nombre maximal de contacts (au moins 2 000) */
		'conservation' => 36,    /* mois sans interaction avant suppression (0 = jamais) */
	);
}

function mciepr_opt( $k = null ) {
	$o = wp_parse_args( (array) get_option( 'mciepr_opts', array() ), mciepr_defaults() );
	return null === $k ? $o : ( $o[ $k ] ?? null );
}

/**
 * Destinataires d'une lettre de nouveautés / veille (MCIE Newsletter 1.8.0) : TOUS les comptes du site
 * (adresses distinctes), plus les abonnés actifs qui n'ont pas de compte.
 */
function mciepr_abonnes_newsletter() {
	global $wpdb;
	$comptes = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT LOWER(user_email)) FROM {$wpdb->users} WHERE user_email <> ''" ); // phpcs:ignore
	if ( ! function_exists( 'mcienl_table' ) ) { return $comptes; }
	$t = mcienl_table();
	$sans = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT LOWER(n.email)) FROM $t n LEFT JOIN {$wpdb->users} u ON LOWER(u.user_email) = LOWER(n.email) WHERE n.statut = 'actif' AND u.ID IS NULL" ); // phpcs:ignore
	return $comptes + $sans;
}
/** Plafond quotidien appliqué : calculé (limite − marge − abonnés) ou manuel ; jamais plus de 2 000 par jour */
function mciepr_jour_max() {
	if ( 'oui' === mciepr_opt( 'jour_auto' ) ) {
		$n = (int) mciepr_opt( 'limite_heb' ) - (int) mciepr_opt( 'marge' ) - mciepr_abonnes_newsletter();
		return max( 0, min( MCIEPR_MAX, $n ) );
	}
	$j = (int) mciepr_opt( 'jour_max' );
	return $j > 0 ? min( MCIEPR_MAX, $j ) : MCIEPR_MAX;
}

function mciepr_max() { return max( 1, (int) apply_filters( 'mciepr_max_contacts', max( MCIEPR_MAX, (int) mciepr_opt( 'max_contacts' ) ) ) ); } /* 1.4.0 : limite réglable (100 000 par défaut) */

/* ------------------------------------------------------------------ */
/* Accès : niveau 3, administrateur WordPress, développeur web         */
/* Capacité « mciepr_acces » accordée à la volée :                     */
/*   - rôles administrator, mciea_tech_n3 (niveau 3), mcie_dev_web ;   */
/*   - capacités manage_options ou mcie_dev_web ;                      */
/*   - groupes Synology admins-wordpress (ancien developpeur-web) et   */
/*     support-n3 (synchronisés par MCIE LDAP).                        */
/* Tous les autres comptes (niveaux 1 et 2 compris) n'y ont pas accès. */
/* ------------------------------------------------------------------ */
function mciepr_roles_autorises() { return (array) apply_filters( 'mciepr_roles_autorises', array( 'administrator', 'mciea_tech_n3', 'mcie_dev_web' ) ); }
function mciepr_groupes_autorises() { return (array) apply_filters( 'mciepr_groupes_autorises', array( 'support-n3-systeme', 'support-n3-wordpress', 'admins-wordpress', 'developpeur-web', 'support-n3' ) ); }

add_filter( 'user_has_cap', function ( $allcaps, $caps, $args, $user ) {
	if ( ! in_array( 'mciepr_acces', (array) $caps, true ) || ! $user || empty( $user->ID ) ) { return $allcaps; }
	$ok = ! empty( $allcaps['manage_options'] ) || ! empty( $allcaps['mcie_dev_web'] )
		|| (bool) array_intersect( mciepr_roles_autorises(), (array) $user->roles )
		|| (bool) array_intersect( mciepr_groupes_autorises(), array_map( 'strtolower', (array) get_user_meta( $user->ID, 'mciel_cns', true ) ) )
		|| ( is_multisite() && is_super_admin( $user->ID ) ) /* super utilisateur */
		|| ( function_exists( 'mciea_niveau_compte' ) && 3 === (int) mciea_niveau_compte( $user->ID ) ); /* administrateur ou technicien niveau 3 (MCIE Assistance) */
	if ( $ok ) { $allcaps['mciepr_acces'] = true; }
	return $allcaps;
}, 10, 4 );

function mciepr_autorise() { return is_user_logged_in() && current_user_can( 'mciepr_acces' ); }

function mciepr_types() {
	return array( 'personne' => 'Personne', 'etablissement' => 'Établissement', 'organisme' => 'Organisme', 'autre' => 'Autres' );
}
function mciepr_statuts() {
	return array( 'actif' => 'Actif', 'desinscrit' => 'Désinscrit', 'rebond' => 'Adresse invalide (rebond)', 'pause' => 'En pause' );
}
function mciepr_bases() {
	return array( 'interet' => 'Intérêt légitime (prospection B2B)', 'consentement' => 'Consentement' );
}
function mciepr_label( $list, $k ) { return $list[ $k ] ?? $k; }

function mciepr_t( $nom ) { global $wpdb; return $wpdb->prefix . 'mciepr_' . $nom; }
function mciepr_now() { return current_time( 'mysql' ); }

/* ------------------------------------------------------------------ */
/* Tables                                                              */
/* ------------------------------------------------------------------ */
function mciepr_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$cs = $wpdb->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . mciepr_t( 'contacts' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		email varchar(190) NOT NULL,
		prenom varchar(80) NOT NULL DEFAULT '',
		nom varchar(80) NOT NULL DEFAULT '',
		organisation varchar(160) NOT NULL DEFAULT '',
		type varchar(16) NOT NULL DEFAULT 'personne',
		fonction varchar(120) NOT NULL DEFAULT '',
		telephone varchar(40) NOT NULL DEFAULT '',
		ville varchar(100) NOT NULL DEFAULT '',
		code_postal varchar(12) NOT NULL DEFAULT '',
		secteur varchar(100) NOT NULL DEFAULT '',
		etiquettes varchar(255) NOT NULL DEFAULT '',
		source varchar(120) NOT NULL DEFAULT '',
		base varchar(16) NOT NULL DEFAULT 'interet',
		statut varchar(12) NOT NULL DEFAULT 'actif',
		notes text NULL,
		jeton varchar(40) NOT NULL,
		cree datetime NOT NULL,
		maj datetime NOT NULL,
		activite datetime NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY email (email),
		KEY statut (statut),
		KEY type (type),
		KEY jeton (jeton)
	) $cs;" );
	dbDelta( 'CREATE TABLE ' . mciepr_t( 'campagnes' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		titre varchar(190) NOT NULL DEFAULT '',
		sujet varchar(190) NOT NULL DEFAULT '',
		preheader varchar(190) NOT NULL DEFAULT '',
		corps longtext NULL,
		segment text NULL,
		statut varchar(12) NOT NULL DEFAULT 'brouillon',
		programme datetime NULL,
		cree datetime NOT NULL,
		maj datetime NOT NULL,
		lance datetime NULL,
		termine datetime NULL,
		PRIMARY KEY  (id),
		KEY statut (statut)
	) $cs;" );
	dbDelta( 'CREATE TABLE ' . mciepr_t( 'envois' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		campagne_id bigint(20) unsigned NOT NULL,
		contact_id bigint(20) unsigned NOT NULL,
		statut varchar(10) NOT NULL DEFAULT 'attente',
		erreur varchar(255) NOT NULL DEFAULT '',
		jeton varchar(40) NOT NULL,
		envoye datetime NULL,
		ouvert datetime NULL,
		clics int(10) unsigned NOT NULL DEFAULT 0,
		desinscrit tinyint(1) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY campagne_contact (campagne_id,contact_id),
		KEY statut (statut),
		KEY envoye (envoye),
		KEY jeton (jeton)
	) $cs;" );
	update_option( 'mciepr_db', MCIEPR_DB, false );
}
add_action( 'plugins_loaded', function () { if ( (int) get_option( 'mciepr_db' ) !== MCIEPR_DB ) { mciepr_install(); } } );

/* ------------------------------------------------------------------ */
/* Liste d'opposition : empreintes des adresses désinscrites           */
/* Une adresse désinscrite n'est jamais réimportée ni recontactée,     */
/* même si le contact a été supprimé.                                  */
/* ------------------------------------------------------------------ */
function mciepr_cle( $e ) { return hash( 'sha256', strtolower( trim( (string) $e ) ) ); }
function mciepr_opposition() { return (array) get_option( 'mciepr_opposition', array() ); }
function mciepr_opposee( $e ) { return isset( mciepr_opposition()[ mciepr_cle( $e ) ] ); }
function mciepr_opposer( $e ) {
	$l = mciepr_opposition();
	$l[ mciepr_cle( $e ) ] = time();
	update_option( 'mciepr_opposition', $l, false );
}
function mciepr_lever_opposition( $e ) {
	$l = mciepr_opposition();
	unset( $l[ mciepr_cle( $e ) ] );
	update_option( 'mciepr_opposition', $l, false );
}

/* ------------------------------------------------------------------ */
/* Tâches planifiées : lot toutes les 5 minutes, ménage quotidien      */
/* ------------------------------------------------------------------ */
add_filter( 'cron_schedules', function ( $s ) {
	$s['mciepr_5min'] = array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Toutes les 5 minutes (MCIE Prospection)' );
	return $s;
} );
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'mciepr_lot' ) ) { wp_schedule_event( time() + 60, 'mciepr_5min', 'mciepr_lot' ); }
	if ( ! wp_next_scheduled( 'mciepr_menage' ) ) { wp_schedule_event( time() + 900, 'daily', 'mciepr_menage' ); }
} );

/** RGPD : contacts sans interaction depuis N mois supprimés (les désinscrits restent dans la liste d'opposition) */
add_action( 'mciepr_menage', function () {
	global $wpdb;
	$mois = (int) mciepr_opt( 'conservation' );
	if ( $mois <= 0 ) { return; }
	$limite = wp_date( 'Y-m-d H:i:s', strtotime( '-' . $mois . ' months' ) );
	$c   = mciepr_t( 'contacts' );
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $c WHERE COALESCE(activite, cree) < %s", $limite ) ); // phpcs:ignore
	if ( $ids ) { mciepr_supprimer_contacts( array_map( 'intval', $ids ) ); }
} );

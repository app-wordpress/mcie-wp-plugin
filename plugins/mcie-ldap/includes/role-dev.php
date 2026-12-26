<?php
/**
 * Groupe « admins-wordpress » du LDAP Server du Synology, synchronisé avec le rôle WordPress
 * « Administrateur WordPress » (dans les deux sens : membre du groupe ↔ rôle sur le site).
 * Anciennement « developpeur-web » / « Développeur web » : renommé automatiquement (1.16.0)
 * dans l'annuaire (modrdn, membres conservés) et sur le site (rôle, comptes, tickets).
 * L'identifiant interne du rôle reste mcie_dev_web pour ne casser aucun droit.
 *
 * Droits du rôle : ceux d'un Éditeur (pages, articles, médias, rubrique Actualité)
 * + apparence du site (menus, widgets, Personnaliser) + installer, activer et mettre à jour
 * extensions et thèmes + cache (MCIE Cache) + purge des groupes inutiles.
 * Pas d'édition du code dans l'administration, pas de suppression d'extension, pas de gestion des comptes.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCIEL_DEVWEB_ROLE', 'mcie_dev_web' );
define( 'MCIEL_DEVWEB_GROUP', 'support-n3-wordpress' ); /* 1.34.0 : niveau 3 « Administrateur WordPress » */
define( 'MCIEL_DEVWEB_OLD_GROUP', 'admins-wordpress' ); /* ancien nom (lui-même ex-developpeur-web) : renommé, membres conservés */
define( 'MCIEL_DEVWEB_LABEL', 'Administrateur WordPress' );
define( 'MCIEL_DEVWEB_V', '4' );

function mciel_devweb_caps() {
	$ed   = get_role( 'editor' );
	$caps = $ed ? $ed->capabilities : array( 'read' => true, 'edit_posts' => true, 'upload_files' => true );
	return array_merge( $caps, array(
		'edit_theme_options' => true, /* Apparence › Menus, Widgets, Personnaliser */
		'install_plugins'    => true, /* installer une extension (Extensions › Ajouter, téléversement d'un .zip) */
		'activate_plugins'   => true,
		'update_plugins'     => true,
		'install_themes'     => true, /* installer un thème (Apparence › Thèmes › Ajouter) */
		'update_themes'      => true,
		'mcie_dev_web'       => true,
	) );
}

/** Crée (ou remet à jour) le rôle et relie le groupe du Synology. Retourne un message. */
/**
 * Renomme le groupe developpeur-web en admins-wordpress sur le Synology (membres conservés).
 * Si les deux existent : membres fusionnés dans admins-wordpress, ancien groupe supprimé.
 */
function mciel_devweb_renommer_ldap() {
	if ( ! function_exists( 'mciel_sync_ready' ) || ! mciel_sync_ready() ) { return 'Annuaire non synchronisé : le groupe sera créé sous le nom ' . MCIEL_DEVWEB_GROUP . '.'; }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return $conn->get_error_message(); }
	mciel_syncing( true );
	$old = mciel_group( $conn, MCIEL_DEVWEB_OLD_GROUP );
	$new = mciel_group( $conn, MCIEL_DEVWEB_GROUP );
	$msg = '';
	if ( $old && ! $new ) {
		$ok = @ldap_rename( $conn, $old[0], 'cn=' . ldap_escape( MCIEL_DEVWEB_GROUP, '', LDAP_ESCAPE_DN ), null, true ); // phpcs:ignore
		if ( $ok ) {
			$dn  = 'cn=' . ldap_escape( MCIEL_DEVWEB_GROUP, '', LDAP_ESCAPE_DN ) . ',' . mciel_dn( 'groups_dn' );
			$mod = array( 'description' => 'Niveau 3 – Administrateurs WordPress (rôle « ' . MCIEL_DEVWEB_LABEL . ' »)' );
			if ( in_array( 'sambagroupmapping', $old[2], true ) ) { $mod['displayName'] = MCIEL_DEVWEB_GROUP; }
			@ldap_mod_replace( $conn, $dn, $mod ); // phpcs:ignore
			$msg = 'Groupe « ' . MCIEL_DEVWEB_OLD_GROUP . ' » renommé « ' . MCIEL_DEVWEB_GROUP . ' » sur le Synology (membres conservés).';
		} else {
			$msg = 'Renommage du groupe refusé par l\'annuaire (' . ldap_error( $conn ) . ') : création de « ' . MCIEL_DEVWEB_GROUP . ' » et copie des membres.';
			$new = mciel_create_group( $conn, MCIEL_DEVWEB_GROUP, 'Niveau 3 – Administrateurs WordPress (rôle « ' . MCIEL_DEVWEB_LABEL . ' »)' );
			if ( is_wp_error( $new ) ) { $new = null; }
		}
	}
	if ( $old && $new ) { /* fusion des membres puis suppression de l'ancien groupe */
		$sr = @ldap_read( $conn, $old[0], '(objectClass=*)', array( 'memberuid' ) ); // phpcs:ignore
		$e  = $sr ? ldap_get_entries( $conn, $sr ) : array();
		$m  = array();
		for ( $i = 0; $i < (int) ( $e[0]['memberuid']['count'] ?? 0 ); $i++ ) { $m[] = $e[0]['memberuid'][ $i ]; }
		foreach ( $m as $uid ) { @ldap_mod_add( $conn, $new[0], array( 'memberUid' => $uid ) ); } // phpcs:ignore
		if ( @ldap_delete( $conn, $old[0] ) ) { $msg .= ( $msg ? ' ' : '' ) . count( $m ) . ' membre(s) repris dans « ' . MCIEL_DEVWEB_GROUP . ' », ancien groupe supprimé.'; } // phpcs:ignore
	}
	mciel_syncing( false );
	ldap_unbind( $conn );
	delete_transient( 'mciel_ldap_exp' );
	return $msg;
}

/** Remplace l'ancien nom du groupe sur le site : comptes (groupes mémorisés), réglages, tickets */
function mciel_devweb_renommer_site() {
	global $wpdb;
	foreach ( get_users( array( 'meta_key' => 'mciel_cns', 'fields' => 'ID' ) ) as $uid ) { // phpcs:ignore
		$cns = (array) get_user_meta( $uid, 'mciel_cns', true );
		if ( in_array( MCIEL_DEVWEB_OLD_GROUP, $cns, true ) ) {
			$cns = array_values( array_unique( str_replace( MCIEL_DEVWEB_OLD_GROUP, MCIEL_DEVWEB_GROUP, $cns ) ) );
			update_user_meta( $uid, 'mciel_cns', $cns );
		}
	}
	foreach ( array( 'mciel_wp_roles', 'mciel_ldap_roles' ) as $o ) {
		$v = (array) get_option( $o, array() );
		foreach ( $v as $k => $cn ) { if ( MCIEL_DEVWEB_OLD_GROUP === $cn ) { $v[ $k ] = MCIEL_DEVWEB_GROUP; } }
		update_option( $o, $v, false );
	}
	$wpdb->update( $wpdb->postmeta, array( 'meta_value' => MCIEL_DEVWEB_GROUP ), array( 'meta_key' => '_mciea_groupe', 'meta_value' => MCIEL_DEVWEB_OLD_GROUP ) ); // phpcs:ignore
	wp_cache_flush();
}

function mciel_devweb_install() {
	$msg = mciel_devweb_renommer_ldap();
	mciel_devweb_renommer_site();
	if ( function_exists( 'mciel_link_role_group' ) ) {
		$r   = mciel_link_role_group( MCIEL_DEVWEB_ROLE, MCIEL_DEVWEB_GROUP, 'Niveau 3 – Administrateurs WordPress (rôle « ' . MCIEL_DEVWEB_LABEL . ' »)' ); /* avant add_role : pas de groupe au nom du rôle */
		$msg = trim( $msg . ' ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'Groupe « ' . MCIEL_DEVWEB_GROUP . ' » relié au rôle « ' . MCIEL_DEVWEB_LABEL . ' ».' ) );
	}
	remove_role( MCIEL_DEVWEB_ROLE );
	add_role( MCIEL_DEVWEB_ROLE, MCIEL_DEVWEB_LABEL, mciel_devweb_caps() );
	update_option( 'mciel_devweb_v', MCIEL_DEVWEB_V, false );
	return $msg;
}

/* Installation à la première visite de l'administration (une seule fois, jamais pendant AJAX / cron) */
add_action( 'admin_init', function () {
	if ( MCIEL_DEVWEB_V === get_option( 'mciel_devweb_v' ) || wp_doing_ajax() || wp_doing_cron() || ! current_user_can( 'promote_users' ) ) { return; }
	if ( get_transient( 'mciel_devweb_lock' ) ) { return; }
	set_transient( 'mciel_devweb_lock', 1, MINUTE_IN_SECONDS );
	$msg = mciel_devweb_install();
	if ( $msg ) { set_transient( 'mciel_devweb_msg', $msg, 120 ); }
} );
add_action( 'admin_notices', function () {
	$m = get_transient( 'mciel_devweb_msg' );
	if ( ! $m || ! current_user_can( 'promote_users' ) ) { return; }
	delete_transient( 'mciel_devweb_msg' );
	echo '<div class="notice notice-info is-dismissible"><p><b>MCIE LDAP :</b> ' . esc_html( $m ) . '</p></div>';
} );

/*
 * Rôle toujours à jour, sans attendre la visite d'un administrateur : recréé s'il manque,
 * droits ajoutés s'il en manque (ex. : installation d'extensions et de thèmes ajoutée en 1.15).
 */
add_action( 'init', function () {
	$role = get_role( MCIEL_DEVWEB_ROLE );
	if ( ! $role ) { add_role( MCIEL_DEVWEB_ROLE, MCIEL_DEVWEB_LABEL, mciel_devweb_caps() ); return; }
	/* nom affiché du rôle (wp-admin › Utilisateurs) : « Administrateur WordPress » */
	$roles = wp_roles();
	if ( isset( $roles->roles[ MCIEL_DEVWEB_ROLE ] ) && MCIEL_DEVWEB_LABEL !== $roles->roles[ MCIEL_DEVWEB_ROLE ]['name'] ) {
		$roles->roles[ MCIEL_DEVWEB_ROLE ]['name'] = MCIEL_DEVWEB_LABEL;
		$roles->role_names[ MCIEL_DEVWEB_ROLE ]    = MCIEL_DEVWEB_LABEL;
		update_option( $roles->role_key, $roles->roles );
	}
	if ( MCIEL_DEVWEB_V === get_option( 'mciel_devweb_caps_v' ) ) { return; }
	foreach ( mciel_devweb_caps() as $cap => $on ) { if ( $on && empty( $role->capabilities[ $cap ] ) ) { $role->add_cap( $cap ); } }
	update_option( 'mciel_devweb_caps_v', MCIEL_DEVWEB_V, false );
}, 5 );

/* Membre du groupe « admins-wordpress » (ou de l'ancien « developpeur-web ») du Synology sans le rôle (synchronisation pas encore passée) : rôle ajouté */
add_action( 'init', function () {
	if ( ! is_user_logged_in() ) { return; }
	$u   = wp_get_current_user();
	$cns = (array) get_user_meta( $u->ID, 'mciel_cns', true );
	if ( array_intersect( array( MCIEL_DEVWEB_GROUP, MCIEL_DEVWEB_OLD_GROUP, 'developpeur-web' ), $cns ) && ! in_array( MCIEL_DEVWEB_ROLE, (array) $u->roles, true ) && get_role( MCIEL_DEVWEB_ROLE ) ) {
		$u->add_role( MCIEL_DEVWEB_ROLE );
	}
}, 6 );

/* Vider le cache (MCIE Cache) */
add_filter( 'mciec_can_purge', function ( $ok ) { return $ok || current_user_can( 'mcie_dev_web' ); } );

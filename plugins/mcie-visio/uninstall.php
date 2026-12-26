<?php
/**
 * MCIE Visio – désinstallation : supprime les tables, réglages, rôles et la page « Visio ».
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }

global $wpdb;
foreach ( array( 'votes', 'polls', 'chat', 'signals', 'parts', 'invites', 'rooms' ) as $t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'mcv_' . $t ); // phpcs:ignore
}
$page = (int) get_option( 'mcv_page_id' );
if ( $page ) { wp_delete_post( $page, true ); }
foreach ( array( 'mcv_reglages', 'mcv_db_version', 'mcv_page_id', 'mcv_rewrite_version', 'mcv_roles_version' ) as $o ) { delete_option( $o ); }
delete_transient( 'mcv_groups' );
delete_transient( 'mcv_roles_msg' );
wp_clear_scheduled_hook( 'mcv_cron' );
foreach ( array( 'mcv_admin', 'mcv_organisateur', 'mcv_utilisateur' ) as $r ) { remove_role( $r ); }
$admin = get_role( 'administrator' );
if ( $admin ) { $admin->remove_cap( 'mcv_gerer_tout' ); $admin->remove_cap( 'mcv_creer' ); }
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = 'mcv_no_mail'" ); // phpcs:ignore

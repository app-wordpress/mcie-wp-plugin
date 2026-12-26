<?php
/**
 * MCIE Prospection – désinstallation : tables, réglages et liste d'opposition supprimés.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
global $wpdb;
foreach ( array( 'envois', 'campagnes', 'contacts' ) as $t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'mciepr_' . $t ); // phpcs:ignore
}
foreach ( array( 'mciepr_opts', 'mciepr_db', 'mciepr_opposition' ) as $o ) { delete_option( $o ); }
delete_metadata( 'user', 0, 'mciepr_test_a', '', true );
wp_clear_scheduled_hook( 'mciepr_lot' );
wp_clear_scheduled_hook( 'mciepr_menage' );

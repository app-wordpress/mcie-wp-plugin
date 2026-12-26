<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
$o = (array) get_option( 'mst_opts', array() );
if ( ! empty( $o['del_uninstall'] ) ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mst_hits, {$wpdb->prefix}mst_daily" ); // phpcs:ignore
	delete_option( 'mst_opts' ); delete_option( 'mst_db' ); delete_option( 'mst_since' ); delete_option( 'mst_geo_info' );
}

<?php
/** Désinstallation : données supprimées seulement si l'option a été cochée */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
$o = (array) get_option( 'mciemb_reglages', array() );
if ( empty( $o['desinstaller'] ) ) { return; }
global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mciemb_regles" ); // phpcs:ignore
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}mciemb_journal" ); // phpcs:ignore
foreach ( array( 'mciemb_reglages', 'mciemb_db' ) as $k ) { delete_option( $k ); }
wp_clear_scheduled_hook( 'mciemb_quotidien' );

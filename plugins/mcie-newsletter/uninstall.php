<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'mcienl_abonnes' ); // phpcs:ignore
foreach ( array( 'mcienl_opts', 'mcienl_db', 'mcienl_file', 'mcienl_hist', 'mcienl_erreurs', 'mcienl_refus', 'mcienl_dernier', 'mcienl_test_a', 'mcienl_culture_theme', 'mcienl_lettres_seed' ) as $o ) { delete_option( $o ); }
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_mcienl_annonce'" ); // phpcs:ignore
$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'mcienl_lettre'" ); // phpcs:ignore

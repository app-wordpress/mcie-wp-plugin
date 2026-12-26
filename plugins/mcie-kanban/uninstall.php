<?php
/**
 * MCIE Kanban – désinstallation : tables, options, fichiers joints. La page « Kanban » est conservée.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
global $wpdb;
foreach ( array( 'projects', 'members', 'columns', 'swimlanes', 'categories', 'tasks', 'subtasks', 'comments', 'files', 'links', 'activity' ) as $t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'mck_' . $t ); // phpcs:ignore
}
delete_option( 'mck_db_version' );
delete_option( 'mck_page_id' );
delete_metadata( 'user', 0, 'mck_no_mail', '', true );
$up  = wp_upload_dir();
$dir = trailingslashit( $up['basedir'] ) . 'mcie-kanban';
if ( is_dir( $dir ) ) {
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) { $f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() ); } // phpcs:ignore
	rmdir( $dir ); // phpcs:ignore
}

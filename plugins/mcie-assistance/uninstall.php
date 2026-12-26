<?php
/**
 * Désinstallation de MCIE Assistance : supprime les réglages, le compteur et le rôle.
 * Les tickets sont conservés (historique du support) : supprimez-les depuis
 * Assistance > Tous les tickets avant de désinstaller si vous voulez les effacer.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
delete_option( 'mciea_reglages' );
delete_option( 'mciea_compteur' );
$caps = array( 'mcie_traiter_tickets' );
foreach ( array( 'edit', 'read_private', 'delete', 'delete_private', 'delete_published', 'delete_others', 'edit_private', 'edit_published', 'edit_others', 'publish', 'create' ) as $c ) {
	$caps[] = $c . '_mcie_tickets';
}
$admin = get_role( 'administrator' );
if ( $admin ) { foreach ( $caps as $c ) { $admin->remove_cap( $c ); } }
foreach ( array( 'mcie_technicien', 'mciea_tech_n1', 'mciea_tech_n2', 'mciea_tech_n3', 'mciea_admin', 'mciea_admin_sr', 'mciea_demandeur' ) as $r ) { remove_role( $r ); }

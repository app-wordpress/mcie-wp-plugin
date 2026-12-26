<?php
/** Menu de l'administration WordPress, enregistrement des réglages, import, export. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'admin_menu', function () {
	add_menu_page( 'Statistiques', 'Statistiques', 'manage_options', 'mcie-stats', function () { echo '<div class="wrap"><h1>Statistiques du site</h1>'; mst_render(); echo '</div>'; }, 'dashicons-chart-area', 3 );
} );

function mst_back( $msg ) {
	$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : admin_url( 'admin.php?page=mcie-stats&t=settings' ); // phpcs:ignore WordPress.Security.NonceVerification
	$h = wp_parse_url( $back, PHP_URL_HOST ); $me = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( $h && $h !== $me ) { $back = admin_url( 'admin.php?page=mcie-stats&t=settings' ); }
	wp_safe_redirect( add_query_arg( 'mst_msg', $msg, remove_query_arg( 'mst_msg', $back ) ) );
	exit;
}
function mst_guard( $action ) {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé' ); }
	check_admin_referer( $action );
}

add_action( 'admin_post_mst_save', function () {
	mst_guard( 'mst_save' );
	$roles = array_keys( wp_roles()->get_names() );
	update_option( 'mst_opts', array(
		'track' => ! empty( $_POST['track'] ) ? 1 : 0,
		'skip_roles' => array_values( array_intersect( $roles, array_map( 'sanitize_key', (array) wp_unslash( $_POST['skip'] ?? array() ) ) ) ),
		'dnt' => ! empty( $_POST['dnt'] ) ? 1 : 0, 'proxy' => ! empty( $_POST['proxy'] ) ? 1 : 0,
		'retention' => max( 0, (int) ( $_POST['retention'] ?? 0 ) ), 'offset' => max( 0, (int) ( $_POST['offset'] ?? 0 ) ),
		'del_uninstall' => ! empty( $_POST['del'] ) ? 1 : 0,
		'goals' => sanitize_textarea_field( wp_unslash( $_POST['goals'] ?? '' ) ), 'funnel' => sanitize_textarea_field( wp_unslash( $_POST['funnel'] ?? '' ) ),
		'report' => ! empty( $_POST['report'] ) ? 1 : 0, 'report_to' => sanitize_email( wp_unslash( $_POST['report_to'] ?? '' ) ),
	), false );
	mst_back( 'saved' );
} );

add_action( 'admin_post_mst_geo_dl', function () {
	mst_guard( 'mst_geo_dl' );
	$r = mst_geo_download( isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'country' );
	if ( true === $r ) { mst_back( 'geo_ok' ); }
	set_transient( 'mst_err', 'Géolocalisation : ' . $r, 120 );
	mst_back( 'err' );
} );

add_action( 'admin_post_mst_geo_del', function () {
	mst_guard( 'mst_geo_del' );
	foreach ( (array) glob( mst_geo_dir() . '*.mmdb' ) as $f ) { @unlink( $f ); } // phpcs:ignore
	delete_option( 'mst_geo_info' );
	mst_back( 'geo_del' );
} );

add_action( 'admin_post_mst_import', function () {
	mst_guard( 'mst_import' );
	global $wpdb; $n = 0;
	foreach ( preg_split( '/\r\n|\r|\n/', (string) wp_unslash( $_POST['csv'] ?? '' ) ) as $l ) {
		if ( ! preg_match( '/^\s*(\d{4}-\d{2}-\d{2})\s*[;,\t]\s*(\d+)\s*(?:[;,\t]\s*(\d+))?\s*$/', $l, $m ) ) { continue; }
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . mst_table( 'hits' ) . ' WHERE d=%s LIMIT 1', $m[1] ) ) ) { continue; } // phpcs:ignore
		$wpdb->replace( mst_table( 'daily' ), array( 'd' => $m[1], 'views' => (int) $m[2], 'visitors' => (int) ( $m[3] ?? 0 ) ) ); $n++;
	}
	if ( ! $n ) { set_transient( 'mst_err', 'Aucune ligne valide (format AAAA-MM-JJ;vues;visiteurs).', 120 ); mst_back( 'err' ); }
	mst_back( 'imp_ok' );
} );

add_action( 'admin_post_mst_reset', function () {
	mst_guard( 'mst_reset' );
	global $wpdb;
	$wpdb->query( 'TRUNCATE TABLE ' . mst_table( 'hits' ) ); $wpdb->query( 'TRUNCATE TABLE ' . mst_table( 'daily' ) ); // phpcs:ignore
	update_option( 'mst_since', current_time( 'mysql' ), false );
	mst_back( 'reset' );
} );

add_action( 'admin_post_mst_csv', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé' ); }
	check_admin_referer( 'mst_csv' );
	global $wpdb;
	$what = isset( $_GET['what'] ) ? sanitize_key( wp_unslash( $_GET['what'] ) ) : 'pages';
	list( $a, $b ) = mst_range( sanitize_key( wp_unslash( $_GET['p'] ?? '30' ) ), sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) ), sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) ) );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="statistiques-' . $what . '-' . $a . '_' . $b . '.csv"' );
	$o = fopen( 'php://output', 'w' ); // phpcs:ignore
	fwrite( $o, "\xEF\xBB\xBF" ); // phpcs:ignore
	$put = function ( $row ) use ( $o ) { fputcsv( $o, $row, ';' ); };
	$grp = function ( $col, $kind, $where = '', $head = 'Valeur' ) use ( $put, $a, $b ) { $put( array( $head, 'Vues', 'Visiteurs' ) ); foreach ( mst_group( $col, $a, $b, 5000, $kind, $where ) as $r ) { $put( array( $r['k'], $r['v'], $r['u'] ) ); } };
	switch ( $what ) {
		case 'sources': $grp( 'rname', 'view', "AND rname<>''", 'Source' ); break;
		case 'pays': $put( array( 'Code', 'Pays', 'Vues', 'Visiteurs' ) ); foreach ( mst_group( 'country', $a, $b, 5000 ) as $r ) { $put( array( $r['k'], mst_country_name( $r['k'] ), $r['v'], $r['u'] ) ); } break;
		case 'evenements': $put( array( 'Type', 'Valeur', 'Nombre' ) ); foreach ( array( 'download' => 'Téléchargement', 'outbound' => 'Lien sortant', 'search' => 'Recherche', '404' => 'Page introuvable' ) as $k => $n ) { foreach ( mst_group( '404' === $k ? 'path' : 'extra', $a, $b, 5000, $k ) as $r ) { $put( array( $n, $r['k'], $r['v'] ) ); } } break;
		case 'jours': $put( array( 'Jour', 'Pages vues', 'Visiteurs' ) ); list( $l, $v, $u ) = mst_series( $a, $b ); foreach ( $l as $i => $x ) { $put( array( $x, $v[ $i ], $u[ $i ] ) ); } break;
		case 'visites':
			$put( array( 'Date', 'Type', 'Page', 'Provenance', 'Pays', 'Région', 'Ville', 'Appareil', 'Navigateur', 'Système', 'Langue', 'Détail' ) );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mst_table( 'hits' ) . ' WHERE bot=0 AND d BETWEEN %s AND %s ORDER BY id', $a, $b ), ARRAY_A ) as $r ) { $put( array( $r['t'], $r['kind'], $r['path'], $r['rname'] ? $r['rname'] : $r['rtype'], $r['country'], $r['region'], $r['city'], $r['device'], $r['browser'], $r['os'], $r['lang'], $r['extra'] ) ); } // phpcs:ignore
			break;
		default: $put( array( 'Page', 'Titre', 'Vues', 'Visiteurs' ) ); foreach ( mst_top_pages( $a, $b, 5000 ) as $r ) { $put( array( $r['path'], $r['title'], $r['v'], $r['u'] ) ); }
	}
	fclose( $o ); // phpcs:ignore
	exit;
} );

add_action( 'admin_post_mst_report_test', function () {
	mst_guard( 'mst_report_test' );
	if ( mst_send_report() ) { mst_back( 'mail_ok' ); }
	set_transient( 'mst_err', 'L\'e-mail n\'a pas pu être envoyé (vérifiez la messagerie du site).', 120 );
	mst_back( 'err' );
} );

<?php
/**
 * MCIE Kanban – page Kanban (shortcode [mcie_kanban]) et intégration au thème INFRAMCIE.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_shortcode( 'mcie_kanban', 'mck_shortcode' );

function mck_is_page() {
	$id = (int) get_option( 'mck_page_id' );
	if ( $id && is_page( $id ) ) { return true; }
	return is_singular() && has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), 'mcie_kanban' );
}

add_action( 'wp_enqueue_scripts', function () {
	wp_register_style( 'mcie-kanban', MCK_URL . 'assets/kanban.css', array(), MCK_VERSION );
	wp_register_script( 'mcie-kanban', MCK_URL . 'assets/kanban.js', array(), MCK_VERSION, true );
	if ( mck_is_page() ) {
		wp_enqueue_style( 'mcie-kanban' );
	}
} );

add_filter( 'body_class', function ( $c ) {
	if ( mck_is_page() ) { $c[] = 'mck-page'; }
	return $c;
} );

function mck_shortcode() {
	wp_enqueue_style( 'mcie-kanban' );
	if ( ! is_user_logged_in() ) {
		return '<div class="mck-login"><p><b>Le Kanban est réservé aux utilisateurs connectés.</b></p><p><a class="btn primary" href="' . esc_url( wp_login_url( mck_page_url() ) ) . '">Se connecter</a></p></div>';
	}
	wp_enqueue_script( 'mcie-kanban' );
	wp_localize_script( 'mcie-kanban', 'MCK', array(
		'root'    => esc_url_raw( rest_url( 'mck/v1/' ) ),
		'nonce'   => wp_create_nonce( 'wp_rest' ),
		'page'    => mck_page_url(),
		'version' => MCK_VERSION,
		'maxUpload' => (int) min( wp_max_upload_size(), (int) apply_filters( 'mck_max_upload', 20 * MB_IN_BYTES ) ),
	) );
	return '<div id="mck-app" class="mck" aria-live="polite"><div class="mck-loading">Chargement du Kanban…</div></div>'
		. '<noscript><p>Le Kanban nécessite JavaScript.</p></noscript>';
}

/* Thème INFRAMCIE : « Kanban » dans le sous-menu Applications et sur la page Applications */
add_filter( 'mcie_apps_list', function ( $apps ) {
	if ( ! is_user_logged_in() && ! apply_filters( 'mck_show_in_menu_logged_out', true ) ) { return $apps; }
	$apps[] = array(
		'name'     => 'Kanban',
		'url'      => mck_page_url(),
		'icon'     => 'apps',
		'desc'     => 'Projets et tâches en tableau Kanban : glisser-déposer, sous-tâches, commentaires et fichiers.',
		'pill'     => 'Projets',
		'external' => false,
	);
	return $apps;
} );

/* Lien « Réglages » dans la liste des extensions */
add_filter( 'plugin_action_links_' . plugin_basename( MCK_FILE ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( mck_page_url() ) . '">Ouvrir le Kanban</a>' );
	return $links;
} );

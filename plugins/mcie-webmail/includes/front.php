<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Page « Webmail » (créée à l'activation, contient le shortcode) */
function mwm_ensure_page() {
	$id = (int) mwm_opt( 'page_id' );
	if ( $id && 'publish' === get_post_status( $id ) ) { return $id; }
	$found = get_page_by_path( 'webmail' );
	if ( $found ) { $id = (int) $found->ID; }
	else {
		$id = (int) wp_insert_post( array( 'post_title' => 'Webmail', 'post_name' => 'webmail', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => '[mcie_webmail]' ) );
	}
	if ( $id ) { $o = (array) get_option( 'mwm_reglages', array() ); $o['page_id'] = $id; update_option( 'mwm_reglages', $o, false ); }
	return $id;
}
function mwm_webmail_url() {
	$id = (int) mwm_opt( 'page_id' );
	return $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : home_url( '/webmail/' );
}

function mwm_enqueue( $which ) {
	if ( 'admin' === $which ) { wp_enqueue_style( 'mwm-webmail', MWM_URL . 'assets/webmail.css', array(), MWM_VERSION ); }
	wp_enqueue_style( 'mwm-' . $which, MWM_URL . 'assets/' . $which . '.css', array(), MWM_VERSION );
	wp_enqueue_script( 'mwm-' . $which, MWM_URL . 'assets/' . $which . '.js', array(), MWM_VERSION, true );
	wp_localize_script( 'mwm-' . $which, 'MWM', array( 'root' => esc_url_raw( rest_url( 'mwm/v1' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ), 'webmail' => mwm_webmail_url(), 'lost' => esc_url_raw( wp_lostpassword_url() ), 'v' => MWM_VERSION ) );
}

add_shortcode( 'mcie_webmail', function () {
	if ( ! is_user_logged_in() ) {
		return '<div class="mwm-msg">Connectez-vous pour accéder à votre messagerie. <a class="btn primary" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Connexion</a></div>';
	}
	mwm_enqueue( 'webmail' );
	return '<div id="mwm-app" class="mwm" aria-live="polite"><p class="mwm-loading">Chargement de la messagerie…</p></div>';
} );

/** Administration (affichée dans le thème, section « Messagerie », et dans le menu WordPress) */
function mwm_admin_render() {
	if ( ! current_user_can( 'manage_options' ) ) { echo '<p>Accès réservé aux administrateurs.</p>'; return; }
	mwm_enqueue( 'admin' );
	echo '<p class="mwm" style="margin:0 0 12px"><a class="mwm-btn pri" href="' . esc_url( mwm_webmail_url() ) . '">✉ Ouvrir le webmail</a></p>';
	echo '<div id="mwm-admin" class="mwm mwm-admin"><p class="mwm-loading">Chargement…</p></div>';
}
/* Menus « Messagerie » (wp-admin, espace Administration du thème, profil) : voir includes/admin-menus.php */
add_action( 'admin_enqueue_scripts', function () { /* styles de l'écran WordPress : rien de plus, le script est mis en file par mwm_admin_render */ } );

/* Thème INFRAMCIE : « MCIE Webmail » dans le sous-menu Applications (après MCIE Visio) et sur la page Applications */
add_filter( 'mcie_apps_list', function ( $apps ) {
	if ( ! is_user_logged_in() ) { return $apps; }
	$apps[] = array(
		'name'     => 'Webmail',
		'url'      => mwm_webmail_url(),
		'icon'     => 'mail',
		'desc'     => 'Votre messagerie @inframcie.fr : lire, écrire et classer vos courriers. Aucune boîte externe à configurer : votre adresse est créée en même temps que votre compte.',
		'pill'     => 'Messagerie',
		'external' => false,
		'auto_menu' => true,
	);
	return $apps;
} );

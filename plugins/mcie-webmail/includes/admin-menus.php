<?php
/**
 * Menus « Messagerie » :
 *  - espace Administration du thème INFRAMCIE : rubrique « Messagerie » (/administration/messagerie/),
 *    cible du lien « Administration messagerie » du menu du profil ;
 *  - administration WordPress : menu « Messagerie » (Administration, Ouvrir le webmail) ;
 *  - barre d'outils WordPress (menu du profil) et page Profil des administrateurs.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** URL de l'administration de la messagerie : espace du thème s'il existe, sinon wp-admin */
function mwm_admin_url() {
	return function_exists( 'mcie_adm_url' ) ? mcie_adm_url( 'messagerie' ) : admin_url( 'admin.php?page=mcie-webmail' );
}

/** Le thème déclare-t-il déjà lui-même la rubrique « messagerie » ? (alors on le laisse faire) */
function mwm_theme_has_section() {
	if ( ! function_exists( 'mcie_adm_sections' ) ) { return false; }
	$s = (array) mcie_adm_sections();
	return isset( $s['messagerie'] );
}

/** Rubriques du thème + « Messagerie » (après Kanban) */
function mwm_theme_sections() {
	$out = array();
	foreach ( (array) mcie_adm_sections() as $k => $v ) {
		$out[ $k ] = $v;
		if ( 'kanban' === $k ) { $out['messagerie'] = array( 'Messagerie', 'mail', 'manage_options' ); }
	}
	if ( ! isset( $out['messagerie'] ) ) { $out['messagerie'] = array( 'Messagerie', 'mail', 'manage_options' ); }
	return $out;
}

function mwm_is_theme_adm_messagerie() {
	return function_exists( 'mcie_is_adm' ) && function_exists( 'mcie_adm_sections' ) && mcie_is_adm()
		&& 'messagerie' === sanitize_key( (string) get_query_var( 'mcie_admin' ) ) && ! mwm_theme_has_section();
}

/* ------------------------------------------------------------------ */
/* Espace Administration du thème : rubrique « Messagerie »            */
/* ------------------------------------------------------------------ */
add_filter( 'template_include', function ( $tpl ) {
	return mwm_is_theme_adm_messagerie() ? MWM_DIR . 'includes/tpl-admin-messagerie.php' : $tpl;
}, 30 ); /* après le thème (priorité 20) */

/* Lien « Messagerie » dans la colonne de navigation des autres rubriques de l'espace Administration */
add_action( 'wp_footer', function () {
	if ( ! function_exists( 'mcie_is_adm' ) || ! mcie_is_adm() || ! current_user_can( 'manage_options' ) ) { return; }
	if ( mwm_theme_has_section() || mwm_is_theme_adm_messagerie() ) { return; }
	$icon = function_exists( 'mcie_icon' ) ? mcie_icon( 'mail' ) : '';
	?>
	<script>
	( function () {
		var nav = document.querySelector( '.adm-nav' );
		if ( ! nav || nav.querySelector( '[data-mwm]' ) ) { return; }
		var a = document.createElement( 'a' );
		a.href = <?php echo wp_json_encode( mwm_admin_url() ); ?>;
		a.setAttribute( 'data-mwm', '1' );
		a.innerHTML = <?php echo wp_json_encode( $icon ); ?> + '<span>Messagerie</span>';
		var after = nav.querySelector( 'a[href*="/kanban"], a[href*="mcie_admin=kanban"]' );
		var cache = nav.querySelector( '.adm-nav-cache' );
		if ( after && after.nextSibling ) { nav.insertBefore( a, after.nextSibling ); }
		else if ( cache ) { nav.insertBefore( a, cache ); }
		else { nav.appendChild( a ); }
	} )();
	</script>
	<?php
}, 50 );

/* ------------------------------------------------------------------ */
/* Administration WordPress : menu « Messagerie »                      */
/* ------------------------------------------------------------------ */
add_action( 'admin_menu', function () {
	$page = function () {
		echo '<div class="wrap"><h1>Messagerie</h1>';
		if ( current_user_can( 'manage_options' ) ) {
			mwm_admin_render();
		} else {
			echo '<p><a class="button button-primary" href="' . esc_url( mwm_webmail_url() ) . '">✉ Ouvrir le webmail</a></p>';
		}
		echo '</div>';
	};
	/* Menu visible par tout compte connecté ; l'administration reste réservée aux administrateurs */
	add_menu_page( 'Messagerie', 'Messagerie', 'read', 'mcie-webmail', $page, 'dashicons-email-alt', 58 );
	add_submenu_page( 'mcie-webmail', 'Administration messagerie', 'Administration', 'manage_options', 'mcie-webmail', $page );
	add_submenu_page( 'mcie-webmail', 'Ouvrir le webmail', 'Ouvrir le webmail', 'read', 'mcie-webmail-ouvrir', '__return_null' );
} );

/* « Ouvrir le webmail » : redirection vers la page du webmail (avant tout affichage) */
add_action( 'admin_init', function () {
	if ( isset( $_GET['page'] ) && 'mcie-webmail-ouvrir' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
		wp_safe_redirect( mwm_webmail_url() );
		exit;
	}
} );

/* Lien « Réglages » sur la ligne de l'extension (liste des extensions, fiche « Mes plugins » du thème) */
add_filter( 'plugin_action_links_' . plugin_basename( MWM_DIR . 'mcie-webmail.php' ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=mcie-webmail' ) ) . '">Administration</a>' );
	return $links;
} );

/* ------------------------------------------------------------------ */
/* Barre d'outils WordPress : menu du profil (en haut à droite)        */
/* ------------------------------------------------------------------ */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! is_user_logged_in() ) { return; }
	$bar->add_node( array( 'parent' => 'my-account', 'id' => 'mwm-webmail', 'title' => 'Ma messagerie', 'href' => mwm_webmail_url() ) );
	if ( current_user_can( 'manage_options' ) ) {
		$bar->add_node( array( 'parent' => 'my-account', 'id' => 'mwm-admin', 'title' => 'Administration messagerie', 'href' => mwm_admin_url() ) );
	}
}, 100 );

/* ------------------------------------------------------------------ */
/* Page Profil (wp-admin) : section « Messagerie »                     */
/* ------------------------------------------------------------------ */
function mwm_profile_section( $user ) {
	if ( get_current_user_id() !== (int) $user->ID && ! current_user_can( 'manage_options' ) ) { return; }
	echo '<h2>Messagerie</h2><table class="form-table" role="presentation"><tr><th>Webmail</th><td>';
	if ( get_current_user_id() === (int) $user->ID ) {
		echo '<a class="button" href="' . esc_url( mwm_webmail_url() ) . '">✉ Ma messagerie</a> ';
	}
	if ( current_user_can( 'manage_options' ) ) {
		echo '<a class="button button-primary" href="' . esc_url( mwm_admin_url() ) . '">Administration messagerie</a>';
	}
	echo '</td></tr></table>';
}
add_action( 'show_user_profile', 'mwm_profile_section' );
add_action( 'edit_user_profile', 'mwm_profile_section' );

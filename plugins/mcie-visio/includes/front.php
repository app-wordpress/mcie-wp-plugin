<?php
/**
 * MCIE Visio – page Visio (shortcode [mcie_visio]), liens de réunion /visio/r/xxx-xxxx-xxx/, page d'entrée des invités externes,
 * fichier .ics et intégration au thème INFRAMCIE.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_shortcode( 'mcie_visio', 'mcv_shortcode' );

function mcv_is_page() {
	$id = (int) get_option( 'mcv_page_id' );
	if ( $id && is_page( $id ) ) { return true; }
	return is_singular() && has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), 'mcie_visio' );
}

/* Liens de réunion : /visio/r/abc-defg-hij/ */
add_action( 'init', function () {
	$id = (int) get_option( 'mcv_page_id' );
	if ( $id ) { add_rewrite_rule( '^visio/r/([a-z0-9-]{6,32})/?$', 'index.php?page_id=' . $id . '&mcv_room=$matches[1]', 'top' ); }
	if ( get_option( 'mcv_rewrite_version' ) !== MCV_VERSION . '-' . $id ) {
		flush_rewrite_rules( false );
		update_option( 'mcv_rewrite_version', MCV_VERSION . '-' . $id );
	}
} );
add_filter( 'query_vars', function ( $v ) { $v[] = 'mcv_room'; $v[] = 'mcv_ics'; return $v; } );

function mcv_register_assets() {
	$v = MCV_VERSION;
	wp_register_style( 'mcie-visio', MCV_URL . 'assets/visio.css', array(), $v );
	wp_register_script( 'mcie-visio-kit', MCV_URL . 'assets/kit.js', array(), $v, true );
	wp_register_script( 'mcie-visio-call', MCV_URL . 'assets/call.js', array( 'mcie-visio-kit' ), $v, true );
	wp_register_script( 'mcie-visio-app', MCV_URL . 'assets/app.js', array( 'mcie-visio-kit', 'mcie-visio-call' ), $v, true );
}
add_action( 'wp_enqueue_scripts', function () {
	mcv_register_assets();
	if ( mcv_is_page() ) { wp_enqueue_style( 'mcie-visio' ); }
} );

add_filter( 'body_class', function ( $c ) {
	if ( mcv_is_page() ) { $c[] = 'mcv-page'; }
	return $c;
} );

/* Le contenu de réunion n'est jamais envoyé à un service de traduction (thème INFRAMCIE) */
add_filter( 'mcie_langues_page_ok', function ( $ok ) { return mcv_is_page() ? false : $ok; } );

function mcv_js_config( $guest = false, $room = '' ) {
	return array(
		'root'    => esc_url_raw( rest_url( 'mcv/v1/' ) ),
		'nonce'   => $guest ? '' : wp_create_nonce( 'wp_rest' ),
		'page'    => mcv_page_url(),
		'version' => MCV_VERSION,
		'guest'   => (bool) $guest,
		'room'    => $room,
		'base'    => MCV_URL,
		'roomBase' => mcv_room_url( 'XXXXXXXX' ),
	);
}

function mcv_enqueue_app( $guest = false, $room = '' ) {
	mcv_register_assets();
	wp_enqueue_style( 'mcie-visio' );
	wp_enqueue_script( 'mcie-visio-app' );
	wp_localize_script( 'mcie-visio-kit', 'MCV', mcv_js_config( $guest, $room ) );
}

function mcv_shortcode() {
	mcv_register_assets();
	wp_enqueue_style( 'mcie-visio' );
	if ( ! is_user_logged_in() ) {
		return '<div class="mcv-login"><p><b>La visioconférence est réservée aux utilisateurs connectés.</b></p><p><a class="btn primary" href="' . esc_url( wp_login_url( mcv_page_url() ) ) . '">Se connecter</a></p></div>';
	}
	mcv_enqueue_app( false, sanitize_text_field( (string) get_query_var( 'mcv_room' ) ) );
	return '<div id="mcv-app" class="mcv" aria-live="polite"><div class="mcv-loading">Chargement de la visioconférence…</div></div><noscript><p>La visioconférence nécessite JavaScript.</p></noscript>';
}

/* ------------------------------------------------------------------ */
/* Invités externes : page autonome, avant la redirection « site privé » du thème */
/* ------------------------------------------------------------------ */
add_action( 'template_redirect', function () {
	/* fichier .ics d'une réunion (compte connecté ayant accès) */
	$ics = (string) get_query_var( 'mcv_ics' );
	if ( '' !== $ics && is_user_logged_in() ) {
		$room = mcv_room_by_uid( $ics );
		if ( $room && true === mcv_can_access( $room, get_current_user_id() ) ) {
			nocache_headers();
			header( 'Content-Type: text/calendar; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="reunion-' . sanitize_file_name( $room->uid ) . '.ics"' );
			echo mcv_ics( $room ); // phpcs:ignore
			exit;
		}
	}
	$uid = (string) get_query_var( 'mcv_room' );
	if ( '' === $uid || is_user_logged_in() ) { return; }
	$room = mcv_room_by_uid( $uid );
	if ( ! $room || true !== mcv_can_access( $room, 0 ) ) { return; } /* sinon : connexion demandée par le thème, retour sur la réunion ensuite */
	nocache_headers();
	mcv_enqueue_app( true, $room->uid );
	mcv_render_guest_page( $room );
	exit;
}, -20 );

function mcv_render_guest_page( $room ) {
	status_header( 200 );
	?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html( $room->title . ' – ' . get_bloginfo( 'name' ) ); ?></title>
<?php wp_head(); ?>
</head>
<body <?php body_class( 'mcv-page mcv-guest' ); ?>>
<main class="mcv-guest-wrap">
	<div id="mcv-app" class="mcv" aria-live="polite"><div class="mcv-loading">Chargement de la réunion…</div></div>
	<noscript><p>La visioconférence nécessite JavaScript.</p></noscript>
</main>
<?php wp_footer(); ?>
</body>
</html>
	<?php
}

/* ------------------------------------------------------------------ */
/* Thème INFRAMCIE : « Visio » dans le sous-menu Applications et sur la page Applications */
/* ------------------------------------------------------------------ */
add_filter( 'mcie_apps_list', function ( $apps ) {
	if ( ! is_user_logged_in() && ! apply_filters( 'mcv_show_in_menu_logged_out', true ) ) { return $apps; }
	$apps[] = array(
		'name'     => 'Visio',
		'url'      => mcv_page_url(),
		'icon'     => 'video',
		'desc'     => 'Réunions en visioconférence : immédiates ou planifiées, groupes LDAP, partage d\'écran, chat, sondages et salle d\'attente.',
		'pill'     => 'Réunions',
		'external' => false,
	);
	return $apps;
} );

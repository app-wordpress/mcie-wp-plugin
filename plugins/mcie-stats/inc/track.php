<?php
/** Collecte : script léger (insensible au cache de pages) + point d'entrée REST. Aucune adresse IP n'est enregistrée. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mst_user_excluded( $uid ) {
	if ( ! $uid ) { return false; }
	$u = get_userdata( $uid );
	if ( ! $u ) { return false; }
	return (bool) array_intersect( (array) mst_opt( 'skip_roles' ), (array) $u->roles );
}

add_action( 'wp_enqueue_scripts', function () {
	if ( ! mst_opt( 'track' ) || is_feed() || is_preview() || is_customize_preview() ) { return; }
	if ( function_exists( 'mcie_is_adm' ) && mcie_is_adm() ) { return; }
	$kind = is_404() ? '404' : ( is_search() ? 'search' : 'view' );
	$cfg  = array(
		'u'    => esc_url_raw( rest_url( 'mcie-stats/v1/hit' ) ),
		'k'    => $kind,
		'p'    => is_singular() ? (int) get_queried_object_id() : 0,
		'q'    => is_search() ? mb_substr( (string) get_search_query( false ), 0, 100 ) : '',
		'skip' => mst_user_excluded( get_current_user_id() ) ? 1 : 0,
		'dnt'  => mst_opt( 'dnt' ) ? 1 : 0,
	);
	wp_register_script( 'mst-track', MST_URL . 'assets/track.js', array(), MST_VER, true );
	wp_add_inline_script( 'mst-track', 'window.MST=' . wp_json_encode( $cfg ) . ';', 'before' );
	wp_enqueue_script( 'mst-track' );
} );

add_action( 'rest_api_init', function () {
	register_rest_route( 'mcie-stats/v1', '/hit', array(
		'methods'             => 'POST',
		'callback'            => 'mst_rest_hit',
		'permission_callback' => '__return_true',
	) );
} );

function mst_clean_path( $p ) {
	$u = wp_parse_url( (string) $p );
	$path = isset( $u['path'] ) ? (string) $u['path'] : '/';
	$path = '/' . ltrim( preg_replace( '#[^\w\-./%~:@!$&\'()*+,;=]#u', '', $path ), '/' );
	$q = '';
	if ( ! empty( $u['query'] ) ) {
		parse_str( (string) $u['query'], $a );
		$ok = array_intersect_key( $a, array_flip( array( 'p', 'page_id', 'cat', 'm', 'paged' ) ) );
		if ( $ok && count( $ok ) === count( $a ) ) { $q = '?' . http_build_query( $ok ); }
	}
	return mb_substr( $path . $q, 0, 255 );
}

function mst_rest_hit( WP_REST_Request $req ) {
	$no = new WP_REST_Response( null, 204 );
	if ( ! mst_opt( 'track' ) ) { return $no; }
	$o = json_decode( (string) $req->get_body(), true );
	if ( ! is_array( $o ) ) { return $no; }
	if ( mst_opt( 'dnt' ) && isset( $_SERVER['HTTP_DNT'] ) && '1' === $_SERVER['HTTP_DNT'] ) { return $no; }
	$uid = (int) wp_validate_logged_in_cookie( false );
	if ( $uid && mst_user_excluded( $uid ) ) { return $no; }

	$kind = isset( $o['k'] ) ? (string) $o['k'] : 'view';
	if ( ! in_array( $kind, array( 'view', '404', 'search', 'download', 'outbound' ), true ) ) { return $no; }
	$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? mb_substr( (string) $_SERVER['HTTP_USER_AGENT'], 0, 400 ) : '';
	$ip  = mst_ip();
	$vh  = substr( hash_hmac( 'sha256', $ip . '|' . $ua, wp_salt( 'auth' ) . current_time( 'Y-m-d' ) ), 0, 16 );
	$rk  = 'mst_rl_' . substr( $vh, 0, 12 );
	$n   = (int) get_transient( $rk );
	if ( $n > 90 ) { return $no; }
	set_transient( $rk, $n + 1, 60 );

	$bot = mst_is_bot( $ua ) ? 1 : 0;
	list( $dev, $br, $os ) = mst_parse_ua( $ua );
	$hdr = ( $ip && ! empty( $_SERVER['REMOTE_ADDR'] ) && mst_ip_private( (string) $_SERVER['REMOTE_ADDR'] ) && mst_opt( 'proxy' ) ) ? ( $_SERVER['HTTP_CF_IPCOUNTRY'] ?? $_SERVER['HTTP_CLOUDFRONT_VIEWER_COUNTRY'] ?? $_SERVER['HTTP_X_COUNTRY_CODE'] ?? '' ) : '';
	list( $cc, $reg, $city ) = mst_geo( $ip, (string) $hdr );
	$utm = isset( $o['us'] ) ? sanitize_text_field( (string) $o['us'] ) : '';
	list( $rt, $rn ) = ( 'view' === $kind || '404' === $kind || 'search' === $kind ) ? mst_classify_ref( isset( $o['r'] ) ? (string) $o['r'] : '', $utm ) : array( '', '' );
	$rh = ( 'site' === $rt || 'recherche' === $rt || 'social' === $rt ) ? mb_substr( strtolower( preg_replace( '/^www\./', '', (string) wp_parse_url( (string) $o['r'], PHP_URL_HOST ) ) ), 0, 120 ) : '';
	$ru = ( 'site' === $rt ) ? mb_substr( esc_url_raw( (string) $o['r'] ), 0, 255 ) : '';

	$extra = '';
	if ( 'search' === $kind ) { $extra = mb_substr( sanitize_text_field( (string) ( $o['q'] ?? '' ) ), 0, 100 ); }
	elseif ( 'download' === $kind || 'outbound' === $kind ) { $extra = mb_substr( esc_url_raw( (string) ( $o['x'] ?? '' ) ), 0, 250 ); if ( '' === $extra ) { return $no; } }
	$lang = strtolower( preg_replace( '/[^a-zA-Z\-]/', '', substr( (string) ( $o['l'] ?? '' ), 0, 5 ) ) );
	$w = (int) ( $o['w'] ?? 0 );

	global $wpdb;
	$wpdb->insert( mst_table( 'hits' ), array(
		't' => current_time( 'mysql' ), 'd' => current_time( 'Y-m-d' ), 'kind' => $kind,
		'path' => mst_clean_path( (string) ( $o['pth'] ?? '/' ) ), 'post_id' => max( 0, (int) ( $o['p'] ?? 0 ) ),
		'rtype' => $rt, 'rname' => $rn, 'rhost' => $rh, 'rurl' => $ru,
		'country' => $cc, 'region' => $reg, 'city' => $city,
		'device' => $dev, 'browser' => $br, 'os' => $os, 'lang' => $lang, 'sw' => $w > 0 ? min( 9999, $w ) : 0,
		'bot' => $bot, 'vh' => $vh, 'uid' => $uid, 'extra' => $extra,
	) );
	return $no;
}


/** Événements côté serveur : inscriptions et connexions */
function mst_server_event( $kind, $uid ) {
	if ( ! mst_opt( 'track' ) ) { return; }
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? mb_substr( (string) $_SERVER['HTTP_USER_AGENT'], 0, 400 ) : '';
	if ( 'login' === $kind && mst_user_excluded( $uid ) ) { return; }
	$ip = mst_ip();
	$hdr = ( $ip && ! empty( $_SERVER['REMOTE_ADDR'] ) && mst_ip_private( (string) $_SERVER['REMOTE_ADDR'] ) && mst_opt( 'proxy' ) ) ? ( $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '' ) : '';
	list( $cc, $reg, $city ) = mst_geo( $ip, (string) $hdr );
	list( $dev, $br, $os ) = mst_parse_ua( $ua );
	global $wpdb;
	$wpdb->insert( mst_table( 'hits' ), array(
		't' => current_time( 'mysql' ), 'd' => current_time( 'Y-m-d' ), 'kind' => $kind, 'country' => $cc, 'region' => $reg, 'city' => $city,
		'device' => $dev, 'browser' => $br, 'os' => $os, 'bot' => 0, 'uid' => (int) $uid,
		'vh' => substr( hash_hmac( 'sha256', $ip . '|' . $ua, wp_salt( 'auth' ) . current_time( 'Y-m-d' ) ), 0, 16 ),
	) );
}
add_action( 'user_register', function ( $uid ) { mst_server_event( 'signup', (int) $uid ); } );
add_action( 'wp_login', function ( $login, $user ) { if ( $user instanceof WP_User ) { mst_server_event( 'login', (int) $user->ID ); } }, 10, 2 );

add_action( 'admin_init', function () {
	if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
		wp_add_privacy_policy_content( 'MCIE Statistiques', wp_kses_post( wpautop( 'Ce site mesure son audience avec l\'extension MCIE Statistiques, hébergée sur le site lui-même : aucun cookie n\'est déposé, aucun service tiers n\'est contacté et l\'adresse IP n\'est pas enregistrée. Une empreinte anonyme, renouvelée chaque jour et non réutilisable d\'un jour à l\'autre, permet de compter les visiteurs. Sont conservés : la page consultée, la provenance, le pays (et la ville si la base le permet), le type d\'appareil, le navigateur et la langue. Le détail est supprimé au bout de 24 mois ; les totaux journaliers sont conservés. Le signal « Ne pas me suivre » du navigateur est respecté.' ) ) );
	}
} );

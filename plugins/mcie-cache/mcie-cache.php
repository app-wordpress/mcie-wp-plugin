<?php
/**
 * Plugin Name:       MCIE Cache
 * Description:       Gestion du cache de l'intranet INFRAMCIE : vider le cache en un clic (barre d'administration), cache navigateur des fichiers statiques et compression (.htaccess), pages privées jamais mises en cache, nettoyage des données temporaires, OPcache, rechargement forcé des CSS/JS après une mise à jour.
 * Version:           1.2.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            INFRAMCIE
 * License:           GPL-2.0-or-later
 * Text Domain:       mcie-cache
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCIEC_VERSION', '1.2.2' );

/* ------------------------------------------------------------------ */
/* Réglages                                                            */
/* ------------------------------------------------------------------ */
function mciec_opt( $k = null ) {
	$o = wp_parse_args( (array) get_option( 'mciec', array() ), array(
		'prive'      => 1, /* pages HTML : jamais mises en cache par le navigateur ni un proxy (intranet privé) */
		'assets'     => 1, /* CSS / JS : numéro de génération ajouté, changé à chaque purge */
		'auto'       => 1, /* purge automatique après mise à jour d'un thème, d'une extension, du Personnalisateur */
		'nettoyage'  => 1, /* nettoyage quotidien des données temporaires expirées */
		'htaccess'   => 0, /* bloc « MCIE Cache » écrit dans .htaccess (Apache) */
	) );
	return null === $k ? $o : ( $o[ $k ] ?? null );
}
function mciec_gen() { return (int) get_option( 'mciec_gen', 1 ); }
function mciec_can() { return current_user_can( 'manage_options' ) || current_user_can( 'mcie_dev_web' ); } /* réglages : administrateurs et administrateurs WordPress */
/** Vider le cache : administrateurs et techniciens (MCIE Assistance : N1, N2, N3, administrateurs assistance / systèmes et réseaux) */
function mciec_can_purge() {
	return is_user_logged_in() && ( mciec_can() || ( function_exists( 'mciea_is_tech' ) && mciea_is_tech() ) || (bool) apply_filters( 'mciec_can_purge', false ) );
}
function mciec_page_url( $args = array() ) { return add_query_arg( array_merge( array( 'page' => 'mcie-cache' ), $args ), admin_url( 'tools.php' ) ); }

/* ------------------------------------------------------------------ */
/* Purge                                                               */
/* ------------------------------------------------------------------ */
/**
 * Vide les caches. $mode : 'tout' (aussi toutes les données temporaires) ou 'leger'.
 * Retourne la liste des actions faites.
 */
function mciec_purge( $mode = 'tout' ) {
	global $wpdb;
	$fait = array();
	/* 1. Données temporaires (transients) */
	if ( 'tout' === $mode ) {
		$n = (int) $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%'" ); // phpcs:ignore
		$fait[] = sprintf( _n( '%d donnée temporaire supprimée', '%d données temporaires supprimées', $n, 'mcie-cache' ), $n );
	} else {
		delete_expired_transients( true );
		$fait[] = __( 'données temporaires expirées supprimées', 'mcie-cache' );
	}
	/* 2. Cache objet */
	wp_cache_flush();
	$fait[] = wp_using_ext_object_cache() ? __( 'cache objet (Redis / Memcached) vidé', 'mcie-cache' ) : __( 'cache objet de la requête vidé', 'mcie-cache' );
	/* 3. OPcache (code PHP compilé) */
	if ( function_exists( 'opcache_reset' ) && function_exists( 'opcache_get_status' ) && @opcache_get_status( false ) ) { // phpcs:ignore
		@opcache_reset(); // phpcs:ignore
		$fait[] = __( 'OPcache réinitialisé', 'mcie-cache' );
	}
	/* 4. CSS / JS : nouvelle génération, les navigateurs rechargent les fichiers */
	update_option( 'mciec_gen', mciec_gen() + 1, true );
	$fait[] = sprintf( __( 'CSS et JavaScript rechargés par les navigateurs (génération %d)', 'mcie-cache' ), mciec_gen() );
	/* 5. Caches des extensions MCIE et autres */
	foreach ( array( 'mciel_ldap_exp', 'mciea_users_grp' ) as $t ) { delete_transient( $t ); }
	do_action( 'mciec_purge', $mode );
	update_option( 'mciec_derniere', array( time(), get_current_user_id(), $mode, $fait ), false );
	return $fait;
}

/* ------------------------------------------------------------------ */
/* En-têtes : pages privées jamais en cache                            */
/* ------------------------------------------------------------------ */
add_action( 'send_headers', function () {
	if ( ! mciec_opt( 'prive' ) || headers_sent() ) { return; }
	if ( is_user_logged_in() || ! empty( $_COOKIE ) && preg_grep( '/^wordpress_logged_in_/', array_keys( $_COOKIE ) ) ) {
		/* intranet : chaque page dépend du compte connecté → rien dans le cache du navigateur, d'un proxy (ni « Précédent » après déconnexion) */
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'Vary: Cookie', false );
	}
}, 99 );
add_action( 'login_init', function () { if ( mciec_opt( 'prive' ) ) { nocache_headers(); } } );

/* ------------------------------------------------------------------ */
/* CSS / JS : numéro de génération                                     */
/* ------------------------------------------------------------------ */
function mciec_src( $src ) {
	if ( ! mciec_opt( 'assets' ) || ! $src || false === strpos( $src, wp_parse_url( home_url(), PHP_URL_HOST ) ) && 0 !== strpos( $src, '/' ) ) { return $src; }
	return add_query_arg( 'g', mciec_gen(), $src );
}
add_filter( 'style_loader_src', 'mciec_src', 20 );
add_filter( 'script_loader_src', 'mciec_src', 20 );

/* ------------------------------------------------------------------ */
/* Purge automatique et nettoyage quotidien                            */
/* ------------------------------------------------------------------ */
foreach ( array( 'upgrader_process_complete', 'switch_theme', 'activated_plugin', 'deactivated_plugin', 'customize_save_after' ) as $mciec_h ) {
	add_action( $mciec_h, function () {
		if ( mciec_opt( 'auto' ) && ! get_transient( 'mciec_auto_lock' ) ) {
			set_transient( 'mciec_auto_lock', 1, 30 );
			mciec_purge( 'leger' );
		}
	}, 99 );
}
add_action( 'init', function () {
	if ( mciec_opt( 'nettoyage' ) && ! wp_next_scheduled( 'mciec_nettoyage' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mciec_nettoyage' ); }
} );
add_action( 'mciec_nettoyage', function () { if ( mciec_opt( 'nettoyage' ) ) { delete_expired_transients( true ); } } );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'mciec_nettoyage' );
	if ( ! function_exists( 'insert_with_markers' ) ) { require_once ABSPATH . 'wp-admin/includes/misc.php'; }
	$f = get_home_path_safe();
	if ( $f && is_writable( $f ) ) { insert_with_markers( $f, 'MCIE Cache', array() ); }
} );

/* ------------------------------------------------------------------ */
/* .htaccess (Apache) : cache navigateur et compression                */
/* ------------------------------------------------------------------ */
function get_home_path_safe() {
	if ( ! function_exists( 'get_home_path' ) ) { require_once ABSPATH . 'wp-admin/includes/file.php'; }
	return trailingslashit( get_home_path() ) . '.htaccess';
}
function mciec_htaccess_lines() {
	return array(
		'# Fichiers statiques : cache navigateur (les CSS/JS sont versionnés : ?ver= / ?g=)',
		'<IfModule mod_expires.c>',
		'ExpiresActive On',
		'ExpiresByType text/css "access plus 1 year"',
		'ExpiresByType application/javascript "access plus 1 year"',
		'ExpiresByType text/javascript "access plus 1 year"',
		'ExpiresByType image/svg+xml "access plus 6 months"',
		'ExpiresByType image/png "access plus 6 months"',
		'ExpiresByType image/jpeg "access plus 6 months"',
		'ExpiresByType image/webp "access plus 6 months"',
		'ExpiresByType image/gif "access plus 6 months"',
		'ExpiresByType image/x-icon "access plus 6 months"',
		'ExpiresByType font/woff2 "access plus 1 year"',
		'ExpiresByType font/woff "access plus 1 year"',
		'ExpiresByType application/pdf "access plus 1 month"',
		'ExpiresByType text/html "access plus 0 seconds"',
		'</IfModule>',
		'<IfModule mod_headers.c>',
		'<FilesMatch "\.(css|js|woff2?|svg|png|jpe?g|webp|gif|ico)$">',
		'Header set Cache-Control "public, max-age=31536000, immutable"',
		'</FilesMatch>',
		'</IfModule>',
		'# Compression',
		'<IfModule mod_deflate.c>',
		'AddOutputFilterByType DEFLATE text/html text/plain text/css text/xml application/javascript text/javascript application/json application/xml image/svg+xml',
		'</IfModule>',
	);
}
function mciec_nginx_snippet() {
	return "# Web Station (nginx) : à ajouter dans la configuration du site\nlocation ~* \\.(css|js|woff2?|svg|png|jpe?g|webp|gif|ico)$ {\n    expires 1y;\n    add_header Cache-Control \"public, max-age=31536000, immutable\";\n    access_log off;\n}\ngzip on;\ngzip_types text/plain text/css application/javascript application/json image/svg+xml;";
}
function mciec_htaccess_apply( $on ) {
	if ( ! function_exists( 'insert_with_markers' ) ) { require_once ABSPATH . 'wp-admin/includes/misc.php'; }
	$f = get_home_path_safe();
	if ( ! file_exists( $f ) && ! is_writable( dirname( $f ) ) || file_exists( $f ) && ! is_writable( $f ) ) {
		return new WP_Error( 'mciec_ht', __( 'Le fichier .htaccess n\'est pas modifiable par le serveur web (droits du dossier du site sur le Synology).', 'mcie-cache' ) );
	}
	return insert_with_markers( $f, 'MCIE Cache', $on ? mciec_htaccess_lines() : array() ) ? true : new WP_Error( 'mciec_ht', __( 'Écriture du .htaccess impossible.', 'mcie-cache' ) );
}
function mciec_htaccess_present() {
	$f = get_home_path_safe();
	return file_exists( $f ) && false !== strpos( (string) @file_get_contents( $f ), '# BEGIN MCIE Cache' ) && false !== strpos( (string) @file_get_contents( $f ), 'mod_expires' ); // phpcs:ignore
}

/* ------------------------------------------------------------------ */
/* Actions (bouton de la barre d'administration, page Outils › Cache)  */
/* ------------------------------------------------------------------ */
add_action( 'admin_post_mciec', function () {
	$do = sanitize_key( wp_unslash( $_REQUEST['faire'] ?? '' ) );
	$ok = in_array( $do, array( 'vider', 'leger' ), true ) ? mciec_can_purge() : mciec_can();
	if ( ! $ok ) { wp_die( esc_html__( 'Action réservée aux techniciens et aux administrateurs.', 'mcie-cache' ), 403 ); }
	check_admin_referer( 'mciec' );
	$back = wp_get_referer() ?: mciec_page_url();
	$msg  = '';
	$type = 'success';
	switch ( $do ) {
		case 'vider':
			$msg = __( 'Cache vidé : ', 'mcie-cache' ) . implode( ' · ', mciec_purge( 'tout' ) ) . '.';
			break;
		case 'leger':
			$msg = __( 'Cache rafraîchi : ', 'mcie-cache' ) . implode( ' · ', mciec_purge( 'leger' ) ) . '.';
			break;
		case 'permaliens':
			flush_rewrite_rules( true );
			$msg = __( 'Permaliens régénérés (adresses /profil/, /aide/, /abonnement/, /comptes/…).', 'mcie-cache' );
			break;
		case 'reglages':
			$o = mciec_opt();
			foreach ( array( 'prive', 'assets', 'auto', 'nettoyage', 'htaccess' ) as $k ) { $o[ $k ] = empty( $_POST[ $k ] ) ? 0 : 1; }
			$r = true;
			if ( (int) $o['htaccess'] !== (int) mciec_opt( 'htaccess' ) || ( $o['htaccess'] && ! mciec_htaccess_present() ) ) { $r = mciec_htaccess_apply( (bool) $o['htaccess'] ); }
			if ( is_wp_error( $r ) ) { $o['htaccess'] = 0; $msg = $r->get_error_message(); $type = 'error'; }
			update_option( 'mciec', $o, true );
			if ( ! $o['nettoyage'] ) { wp_clear_scheduled_hook( 'mciec_nettoyage' ); }
			$msg = $msg ? $msg : __( 'Réglages du cache enregistrés.', 'mcie-cache' );
			break;
	}
	set_transient( 'mciec_msg_' . get_current_user_id(), array( $type, $msg ), 60 );
	$back = (string) apply_filters( 'mciec_retour', $back, $msg, $type ); /* thème : depuis « Mon profil », retour à la page précédente */
	wp_safe_redirect( $back );
	exit;
} );

function mciec_action_url( $do ) {
	return wp_nonce_url( add_query_arg( array( 'action' => 'mciec', 'faire' => $do ), admin_url( 'admin-post.php' ) ), 'mciec' );
}

/* Barre d'administration (site et wp-admin) */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! mciec_can() ) { return; }
	$bar->add_node( array( 'id' => 'mciec', 'title' => '<span class="ab-icon dashicons dashicons-performance" style="top:2px"></span>' . esc_html__( 'Cache', 'mcie-cache' ), 'href' => mciec_page_url() ) );
	$bar->add_node( array( 'parent' => 'mciec', 'id' => 'mciec-vider', 'title' => esc_html__( 'Vider tout le cache', 'mcie-cache' ), 'href' => mciec_action_url( 'vider' ) ) );
	$bar->add_node( array( 'parent' => 'mciec', 'id' => 'mciec-css', 'title' => esc_html__( 'Recharger CSS et JavaScript', 'mcie-cache' ), 'href' => mciec_action_url( 'leger' ) ) );
	$bar->add_node( array( 'parent' => 'mciec', 'id' => 'mciec-reg', 'title' => esc_html__( 'Réglages et état du cache', 'mcie-cache' ), 'href' => mciec_page_url() ) );
}, 90 );

/* Message après une action (wp-admin et site) */
function mciec_flash() {
	$m = get_transient( 'mciec_msg_' . get_current_user_id() );
	if ( ! $m ) { return null; }
	delete_transient( 'mciec_msg_' . get_current_user_id() );
	return $m;
}
add_action( 'admin_notices', function () {
	if ( ! mciec_can_purge() ) { return; }
	$m = mciec_flash();
	if ( $m ) { printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $m[0] ), esc_html( $m[1] ) ); }
} );
add_action( 'wp_footer', function () {
	if ( ! mciec_can_purge() ) { return; }
	$m = mciec_flash();
	if ( $m ) { echo '<div role="status" style="position:fixed;right:16px;bottom:16px;z-index:99999;max-width:420px;padding:12px 16px;border-radius:12px;background:' . ( 'error' === $m[0] ? '#b32d2e' : '#1e7e34' ) . ';color:#fff;font:500 14px/1.4 system-ui;box-shadow:0 8px 24px rgba(0,0,0,.2)">' . esc_html( $m[1] ) . '</div>'; }
} );

/* Lien dans le menu « Mon compte » du thème INFRAMCIE */
add_filter( 'mcie_account_links', function ( $l ) {
	if ( mciec_can_purge() ) {
		$l[] = array( 'id' => 'cache_vider', 'url' => mciec_action_url( 'vider' ), 'icon' => 'server', 'label' => __( 'Vider le cache du site web', 'mcie-cache' ), 'small' => __( 'Données temporaires, OPcache, CSS et JS', 'mcie-cache' ), 'class' => 'mciec-vider' );
	}
	if ( mciec_can() ) { $l[] = array( 'id' => 'cache_reglages', 'url' => mciec_page_url(), 'icon' => 'server', 'label' => __( 'Réglages du cache', 'mcie-cache' ), 'small' => __( 'État, options', 'mcie-cache' ) ); }
	return $l;
}, 30 );

/* Barre d'administration : techniciens (non administrateurs) */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( mciec_can() || ! mciec_can_purge() ) { return; }
	$bar->add_node( array( 'id' => 'mciec', 'title' => '<span class="ab-icon dashicons dashicons-performance" style="top:2px"></span>' . esc_html__( 'Vider le cache', 'mcie-cache' ), 'href' => mciec_action_url( 'vider' ) ) );
}, 90 );

/* ------------------------------------------------------------------ */
/* Page Outils › Cache                                                 */
/* ------------------------------------------------------------------ */
add_action( 'admin_menu', function () {
	add_management_page( __( 'Cache', 'mcie-cache' ), __( 'Cache', 'mcie-cache' ), current_user_can( 'manage_options' ) ? 'manage_options' : 'mcie_dev_web', 'mcie-cache', 'mciec_page' );
} );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $l ) {
	array_unshift( $l, '<a href="' . esc_url( mciec_page_url() ) . '">' . esc_html__( 'Réglages', 'mcie-cache' ) . '</a>' );
	return $l;
} );

function mciec_stats() {
	global $wpdb;
	$now = time();
	$s   = array();
	$s['transients'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_transient\\_timeout\\_%'" ); // phpcs:ignore
	$s['expires']    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', $now ) ); // phpcs:ignore
	$s['autoload']   = (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')" ); // phpcs:ignore
	$s['gros']       = $wpdb->get_results( "SELECT option_name, LENGTH(option_value) AS t FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on') ORDER BY t DESC LIMIT 8" ); // phpcs:ignore
	$s['objet']      = wp_using_ext_object_cache();
	$s['opcache']    = function_exists( 'opcache_get_status' ) ? @opcache_get_status( false ) : false; // phpcs:ignore
	$s['serveur']    = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '?';
	$s['apache']     = false !== stripos( $s['serveur'], 'apache' ) || function_exists( 'apache_get_modules' );
	return $s;
}

function mciec_page() {
	if ( ! mciec_can() ) { return; }
	$s  = mciec_stats();
	$o  = mciec_opt();
	$d  = get_option( 'mciec_derniere' );
	$oc = $s['opcache'];
	$kb = function ( $b ) { return size_format( (int) $b, 1 ); };
	?>
	<div class="wrap mciec">
		<h1><?php esc_html_e( 'Cache du site', 'mcie-cache' ); ?></h1>
		<p><?php esc_html_e( 'L\'intranet est privé : chaque page dépend du compte connecté, elle n\'est donc jamais mise en cache. Ce qui accélère le site : le cache navigateur des fichiers statiques (CSS, JS, images, polices), la compression, OPcache et une base de données sans données temporaires périmées.', 'mcie-cache' ); ?></p>

		<div class="mciec-actions">
			<a class="button button-primary button-hero" href="<?php echo esc_url( mciec_action_url( 'vider' ) ); ?>"><?php esc_html_e( 'Vider tout le cache', 'mcie-cache' ); ?></a>
			<a class="button button-hero" href="<?php echo esc_url( mciec_action_url( 'leger' ) ); ?>"><?php esc_html_e( 'Recharger CSS et JavaScript', 'mcie-cache' ); ?></a>
			<a class="button button-hero" href="<?php echo esc_url( mciec_action_url( 'permaliens' ) ); ?>"><?php esc_html_e( 'Régénérer les permaliens', 'mcie-cache' ); ?></a>
		</div>
		<?php if ( is_array( $d ) ) : $u = get_userdata( (int) $d[1] ); ?>
			<p class="description"><?php echo esc_html( sprintf( __( 'Dernière purge : %1$s par %2$s — %3$s.', 'mcie-cache' ), wp_date( 'd/m/Y H:i', $d[0] ), $u ? $u->display_name : __( 'mise à jour automatique', 'mcie-cache' ), implode( ' · ', (array) $d[3] ) ) ); ?></p>
		<?php endif; ?>

		<div class="mciec-cards">
			<div class="mciec-card"><b><?php echo esc_html( number_format_i18n( $s['transients'] ) ); ?></b><span><?php esc_html_e( 'données temporaires', 'mcie-cache' ); ?></span><small><?php echo esc_html( sprintf( __( 'dont %d expirées', 'mcie-cache' ), $s['expires'] ) ); ?></small></div>
			<div class="mciec-card<?php echo $s['autoload'] > 800000 ? ' is-warn' : ''; ?>"><b><?php echo esc_html( $kb( $s['autoload'] ) ); ?></b><span><?php esc_html_e( 'options chargées à chaque page', 'mcie-cache' ); ?></span><small><?php echo esc_html( $s['autoload'] > 800000 ? __( 'élevé : voir le tableau ci-dessous', 'mcie-cache' ) : __( 'correct', 'mcie-cache' ) ); ?></small></div>
			<div class="mciec-card<?php echo $oc ? '' : ' is-warn'; ?>"><b><?php echo $oc ? esc_html( round( (float) ( $oc['opcache_statistics']['opcache_hit_rate'] ?? 0 ), 1 ) . ' %' ) : esc_html__( 'désactivé', 'mcie-cache' ); ?></b><span>OPcache</span><small><?php echo $oc ? esc_html( sprintf( __( '%1$s utilisés sur %2$s', 'mcie-cache' ), $kb( $oc['memory_usage']['used_memory'] ?? 0 ), $kb( ( $oc['memory_usage']['used_memory'] ?? 0 ) + ( $oc['memory_usage']['free_memory'] ?? 0 ) ) ) ) : esc_html__( 'Web Station › Paramètres PHP › Extensions : cocher opcache', 'mcie-cache' ); ?></small></div>
			<div class="mciec-card"><b><?php echo $s['objet'] ? esc_html__( 'persistant', 'mcie-cache' ) : esc_html__( 'non persistant', 'mcie-cache' ); ?></b><span><?php esc_html_e( 'cache objet', 'mcie-cache' ); ?></span><small><?php echo $s['objet'] ? esc_html__( 'Redis ou Memcached actif', 'mcie-cache' ) : esc_html__( 'facultatif : paquet Redis du Synology + extension Redis Object Cache', 'mcie-cache' ); ?></small></div>
			<div class="mciec-card<?php echo mciec_htaccess_present() ? '' : ' is-warn'; ?>"><b><?php echo mciec_htaccess_present() ? esc_html__( 'actif', 'mcie-cache' ) : esc_html__( 'inactif', 'mcie-cache' ); ?></b><span><?php esc_html_e( 'cache navigateur et compression', 'mcie-cache' ); ?></span><small><?php echo esc_html( $s['serveur'] ); ?></small></div>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mciec' ); ?><input type="hidden" name="action" value="mciec"><input type="hidden" name="faire" value="reglages">
			<h2><?php esc_html_e( 'Réglages', 'mcie-cache' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Pages privées', 'mcie-cache' ); ?></th><td><label><input type="checkbox" name="prive" value="1"<?php checked( $o['prive'] ); ?>> <?php esc_html_e( 'Ne jamais garder en cache les pages d\'un compte connecté (navigateur, proxy du Synology, bouton « Précédent » après déconnexion)', 'mcie-cache' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'CSS et JavaScript', 'mcie-cache' ); ?></th><td><label><input type="checkbox" name="assets" value="1"<?php checked( $o['assets'] ); ?>> <?php esc_html_e( 'Ajouter un numéro de génération aux fichiers : à chaque purge, tous les navigateurs rechargent la dernière version (fin des « ancien style » après une mise à jour)', 'mcie-cache' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'Purge automatique', 'mcie-cache' ); ?></th><td><label><input type="checkbox" name="auto" value="1"<?php checked( $o['auto'] ); ?>> <?php esc_html_e( 'Après la mise à jour d\'un thème ou d\'une extension, l\'activation d\'une extension ou un enregistrement dans le Personnalisateur', 'mcie-cache' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'Nettoyage', 'mcie-cache' ); ?></th><td><label><input type="checkbox" name="nettoyage" value="1"<?php checked( $o['nettoyage'] ); ?>> <?php esc_html_e( 'Supprimer chaque jour les données temporaires expirées', 'mcie-cache' ); ?></label></td></tr>
				<tr><th><?php esc_html_e( 'Cache navigateur (.htaccess)', 'mcie-cache' ); ?></th><td>
					<label><input type="checkbox" name="htaccess" value="1"<?php checked( $o['htaccess'] ); ?>> <?php esc_html_e( 'Écrire les règles de cache (1 an pour CSS/JS/polices, 6 mois pour les images) et de compression dans .htaccess — serveur Apache', 'mcie-cache' ); ?></label>
					<?php if ( ! $s['apache'] ) : ?>
					<p class="description"><?php esc_html_e( 'Le serveur semble être nginx : .htaccess n\'est pas lu. Dans Web Station, choisissez le serveur Apache 2.4 pour ce site, ou ajoutez ces lignes à la configuration nginx :', 'mcie-cache' ); ?></p>
					<pre class="mciec-pre"><?php echo esc_html( mciec_nginx_snippet() ); ?></pre>
					<?php endif; ?>
				</td></tr>
			</table>
			<?php submit_button( __( 'Enregistrer', 'mcie-cache' ) ); ?>
		</form>

		<h2><?php esc_html_e( 'Options les plus lourdes chargées à chaque page', 'mcie-cache' ); ?></h2>
		<table class="widefat striped mciec-table"><thead><tr><th><?php esc_html_e( 'Option', 'mcie-cache' ); ?></th><th><?php esc_html_e( 'Taille', 'mcie-cache' ); ?></th></tr></thead><tbody>
		<?php foreach ( (array) $s['gros'] as $g ) : ?><tr><td><code><?php echo esc_html( $g->option_name ); ?></code></td><td><?php echo esc_html( $kb( $g->t ) ); ?></td></tr><?php endforeach; ?>
		</tbody></table>
	</div>
	<style>
	.mciec-actions{display:flex;flex-wrap:wrap;gap:10px;margin:18px 0 8px}
	.mciec-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin:20px 0}
	.mciec-card{background:#fff;border:1px solid #dcdcde;border-left:4px solid #2271b1;border-radius:8px;padding:14px 16px;display:flex;flex-direction:column;gap:2px}
	.mciec-card.is-warn{border-left-color:#dba617}
	.mciec-card b{font-size:22px;line-height:1.2}.mciec-card span{font-weight:600}.mciec-card small{color:#646970}
	.mciec-pre{background:#1d2327;color:#f0f0f1;padding:12px;border-radius:6px;max-width:720px;overflow:auto;font-size:12px}
	.mciec-table{max-width:720px}
	</style>
	<?php
}

/* Page « Mon profil » du thème : section « Cache du site web » (techniciens et administrateurs) */
add_action( 'mcie_profile_sections', function () {
	if ( ! mciec_can_purge() ) { return; }
	$d = get_option( 'mciec_derniere' );
	?>
	<section class="panel profile-sec" id="cache" aria-labelledby="h-cache">
		<h2 id="h-cache"><?php esc_html_e( 'Cache du site web', 'mcie-cache' ); ?></h2>
		<p><?php esc_html_e( 'Une page affiche un ancien contenu ou un ancien style après une mise à jour ? Videz le cache : données temporaires, OPcache et rechargement des CSS et JavaScript chez tous les utilisateurs.', 'mcie-cache' ); ?></p>
		<?php if ( is_array( $d ) ) : ?><p class="field-help"><?php echo esc_html( sprintf( __( 'Dernière purge : %s', 'mcie-cache' ), wp_date( 'd/m/Y à H:i', $d[0] ) ) ); ?></p><?php endif; ?>
		<div class="btns">
			<a class="btn primary" href="<?php echo esc_url( mciec_action_url( 'vider' ) ); ?>"><?php esc_html_e( 'Vider le cache du site web', 'mcie-cache' ); ?></a>
			<?php if ( mciec_can() ) : ?><a class="btn" href="<?php echo esc_url( mciec_page_url() ); ?>"><?php esc_html_e( 'Réglages du cache', 'mcie-cache' ); ?></a><?php endif; ?>
		</div>
	</section>
	<?php
} );

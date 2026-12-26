<?php
/**
 * Plugin Name:  MCIE SMPortfolio – Administration depuis l'intranet
 * Plugin URI:   https://inframcie.fr/administration/portfolio/
 * Description:  Connexion unique depuis l'intranet inframcie.fr : les profils niveau 3, administrateurs web et administrateurs WordPress de l'intranet administrent complètement SM Portfolio (thèmes, extensions, Personnaliser, pages, médias, utilisateurs, réglages, mises à jour) sans mot de passe séparé. Liens signés (HMAC-SHA256), valables 2 minutes, à usage unique. Fonctionne en extension normale ou en extension « must-use ».
 * Version:      1.2.0
 * Author:       Martins Cie
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * License:      GPL-2.0-or-later
 * Text Domain:  mcie-smportfolio-admin
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
/* Chargée deux fois (extension + must-use) : seule la première copie est utilisée (fonctions déclarées sous condition) */
if ( ! defined( 'MCIE_SMPA_VERSION' ) ) :
define( 'MCIE_SMPA_VERSION', '1.2.0' );
define( 'MCIE_SMPA_ROLE_META', 'mcie_smpa_intranet' );

/* ------------------------------------------------------------------ */
/* Clé partagée avec l'intranet                                        */
/* ------------------------------------------------------------------ */
/**
 * Ordre : constante MCIE_SMPA_SECRET (wp-config.php), fichier wp-content/mcie-smpa-secret.php
 * (écrit automatiquement par l'intranet), puis réglage enregistré dans Réglages › Connexion intranet.
 */
function mcie_smpa_secret() {
	if ( defined( 'MCIE_SMPA_SECRET' ) && strlen( (string) MCIE_SMPA_SECRET ) >= 32 ) { return (string) MCIE_SMPA_SECRET; }
	$f = WP_CONTENT_DIR . '/mcie-smpa-secret.php';
	if ( is_readable( $f ) ) { $s = include $f; if ( is_string( $s ) && strlen( $s ) >= 32 ) { return $s; } }
	$o = (string) get_option( 'mcie_smpa_secret', '' );
	return strlen( $o ) >= 32 ? $o : '';
}
function mcie_smpa_secret_source() {
	if ( defined( 'MCIE_SMPA_SECRET' ) && strlen( (string) MCIE_SMPA_SECRET ) >= 32 ) { return 'wp-config.php'; }
	if ( is_readable( WP_CONTENT_DIR . '/mcie-smpa-secret.php' ) ) { return 'fichier wp-content/mcie-smpa-secret.php'; }
	return strlen( (string) get_option( 'mcie_smpa_secret', '' ) ) >= 32 ? 'réglage de l\'extension' : '';
}
function mcie_smpa_empreinte( $s ) { return $s ? substr( hash( 'sha256', 'mcie-smpa|' . $s ), 0, 12 ) : ''; }
function mcie_smpa_b64d( $s ) { return base64_decode( strtr( $s, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $s ) % 4 ) % 4 ), true ); }

/** Adresse de l'intranet (retour) */
function mcie_smpa_intranet() {
	$u = (string) get_option( 'mcie_smpa_intranet', '' );
	if ( ! $u ) { $p = wp_parse_url( home_url() ); $u = ( $p['scheme'] ?? 'https' ) . '://' . ( $p['host'] ?? 'inframcie.fr' ) . '/'; }
	return trailingslashit( $u );
}

/* ------------------------------------------------------------------ */
/* Point d'entrée : ?mcie_sso=jeton  et  ?mcie_sso_ping=1              */
/* ------------------------------------------------------------------ */
add_action( 'init', function () {
	if ( isset( $_GET['mcie_sso_ping'] ) ) { // phpcs:ignore
		nocache_headers();
		wp_send_json( array( 'ok' => 1, 'extension' => MCIE_SMPA_VERSION, 'wordpress' => get_bloginfo( 'version' ), 'cle' => mcie_smpa_empreinte( mcie_smpa_secret() ) ) );
	}
	if ( empty( $_GET['mcie_sso'] ) ) { return; } // phpcs:ignore
	nocache_headers();
	$r = mcie_smpa_connexion( (string) wp_unslash( $_GET['mcie_sso'] ) ); // phpcs:ignore
	if ( is_wp_error( $r ) ) {
		wp_die( '<h1>Connexion depuis l\'intranet impossible</h1><p>' . esc_html( $r->get_error_message() ) . '</p><p><a href="' . esc_url( mcie_smpa_intranet() . 'administration/portfolio/' ) . '">Revenir à l\'intranet et réessayer</a></p>', 'SMPortfolio', array( 'response' => 403 ) );
	}
	wp_safe_redirect( $r );
	exit;
}, 0 );

/** 1.1.0 — Vérifie un jeton signé (signature, durée, usage unique). Retourne le contenu (array) ou WP_Error. */
function mcie_smpa_verifier( $jeton, $champs = array( 'login' ) ) {
	$secret = mcie_smpa_secret();
	if ( '' === $secret ) { return new WP_Error( 'cle', 'La clé partagée n\'est pas configurée sur le portfolio.' ); }
	$parts = explode( '.', (string) $jeton );
	if ( 2 !== count( $parts ) ) { return new WP_Error( 'format', 'Lien invalide.' ); }
	$sig = hash_hmac( 'sha256', $parts[0], $secret, true );
	$rec = mcie_smpa_b64d( $parts[1] );
	if ( false === $rec || ! hash_equals( $sig, $rec ) ) { return new WP_Error( 'signature', 'Signature invalide : la clé de l\'intranet et celle du portfolio sont différentes.' ); }
	$p = json_decode( (string) mcie_smpa_b64d( $parts[0] ), true );
	if ( ! is_array( $p ) || empty( $p['jti'] ) || empty( $p['exp'] ) ) { return new WP_Error( 'contenu', 'Lien incomplet.' ); }
	foreach ( $champs as $c ) { if ( empty( $p[ $c ] ) ) { return new WP_Error( 'contenu', 'Lien incomplet.' ); } }
	if ( time() > (int) $p['exp'] || (int) ( $p['iat'] ?? 0 ) > time() + 60 ) { return new WP_Error( 'expire', 'Ce lien a expiré (2 minutes). Recommencez depuis l\'intranet.' ); }
	$jti = 'mcie_smpa_jti_' . md5( (string) $p['jti'] );
	if ( get_transient( $jti ) ) { return new WP_Error( 'deja', 'Ce lien a déjà été utilisé.' ); }
	set_transient( $jti, 1, 10 * MINUTE_IN_SECONDS );
	return $p;
}

/** Vérifie le jeton, ouvre la session et renvoie l'adresse de destination (ou WP_Error) */
function mcie_smpa_connexion( $jeton ) {
	$p = mcie_smpa_verifier( $jeton );
	if ( is_wp_error( $p ) ) { return $p; }

	$uid = mcie_smpa_compte( $p );
	if ( is_wp_error( $uid ) ) { return $uid; }
	/* 1.1.0 : compte bloqué depuis l'intranet (Administration › Portfolio › Connexion intranet) */
	if ( get_user_meta( $uid, 'mcie_smpa_bloque', true ) ) { return new WP_Error( 'bloque', 'Ce compte est bloqué pour l\'administration du portfolio. Un administrateur de l\'intranet peut le débloquer (Administration › Portfolio).' ); }
	$u = new WP_User( $uid );
	/* Administration complète : rôle Administrateur (jamais de rétrogradation d'un compte existant) */
	if ( ! in_array( 'administrator', (array) $u->roles, true ) ) { $u->add_role( 'administrator' ); }
	update_user_meta( $uid, 'mcie_smpa_derniere', time() );
	update_user_meta( $uid, 'mcie_smpa_profil', sanitize_text_field( (string) ( $p['profil'] ?? '' ) ) );
	if ( ! empty( $p['from'] ) && wp_http_validate_url( (string) $p['from'] ) ) { update_option( 'mcie_smpa_intranet', esc_url_raw( (string) $p['from'] ), false ); }

	wp_clear_auth_cookie();
	wp_set_current_user( $uid );
	wp_set_auth_cookie( $uid, false, is_ssl() );
	do_action( 'wp_login', $u->user_login, $u );

	$to = ltrim( (string) ( $p['to'] ?? '' ), '/' );
	if ( '' === $to || preg_match( '#(^|/)\.\.|[\s<>"\\\\]|^[a-z]+:#i', $to ) ) { $to = 'index.php'; }
	$to = preg_replace( '#^wp-admin/#', '', $to );
	return admin_url( $to );
}

/** Trouve ou crée le compte du portfolio correspondant au compte de l'intranet */
function mcie_smpa_compte( $p ) {
	$login = sanitize_user( (string) $p['login'], true );
	$email = sanitize_email( (string) ( $p['email'] ?? '' ) );
	if ( '' === $login ) { return new WP_Error( 'login', 'Identifiant invalide.' ); }
	/* 1. compte déjà relié à ce compte de l'intranet */
	$q = get_users( array( 'meta_key' => MCIE_SMPA_ROLE_META, 'meta_value' => strtolower( $login ), 'number' => 1, 'fields' => 'ID' ) );
	if ( $q ) { return (int) $q[0]; }
	/* 2. même identifiant et même e-mail, ou même e-mail : compte existant du portfolio (relié) */
	$u = get_user_by( 'login', $login );
	if ( $u && $email && 0 === strcasecmp( $u->user_email, $email ) ) { update_user_meta( $u->ID, MCIE_SMPA_ROLE_META, strtolower( $login ) ); return (int) $u->ID; }
	if ( $email && ( $e = get_user_by( 'email', $email ) ) ) { update_user_meta( $e->ID, MCIE_SMPA_ROLE_META, strtolower( $login ) ); return (int) $e->ID; }
	/* 3. nouveau compte (identifiant libre, sinon suffixe « -intranet ») */
	$nl = $u ? $login . '-intranet' : $login;
	for ( $i = 2; username_exists( $nl ); $i++ ) { $nl = $login . '-intranet' . $i; }
	$uid = wp_insert_user( array(
		'user_login'   => $nl,
		'user_email'   => $email && ! email_exists( $email ) ? $email : '',
		'user_pass'    => wp_generate_password( 32, true, true ),
		'display_name' => sanitize_text_field( (string) ( $p['nom'] ?? $login ) ),
		'first_name'   => sanitize_text_field( (string) ( $p['prenom'] ?? '' ) ),
		'last_name'    => sanitize_text_field( (string) ( $p['nomfamille'] ?? '' ) ),
		'role'         => 'administrator',
	) );
	if ( is_wp_error( $uid ) ) { return $uid; }
	update_user_meta( $uid, MCIE_SMPA_ROLE_META, strtolower( $login ) );
	update_user_meta( $uid, 'mcie_smpa_cree', time() );
	return (int) $uid;
}

/* ------------------------------------------------------------------ */
/* 1.1.0 — Gestion de la connexion depuis l'intranet (sans wp-admin)    */
/* ------------------------------------------------------------------ */
/**
 * POST mcie_smpa_api=<jeton signé> : le jeton contient l'opération (« op ») et, au besoin, le compte (« uid »).
 * Opérations : etat, comptes, detacher, bloquer, debloquer, deconnecter. Réponse JSON.
 */
function mcie_smpa_compte_info( $u ) {
	$d = (int) get_user_meta( $u->ID, 'mcie_smpa_derniere', true );
	return array(
		'id'       => (int) $u->ID,
		'login'    => $u->user_login,
		'email'    => $u->user_email,
		'nom'      => $u->display_name,
		'intranet' => (string) get_user_meta( $u->ID, MCIE_SMPA_ROLE_META, true ),
		'profil'   => (string) get_user_meta( $u->ID, 'mcie_smpa_profil', true ),
		'derniere' => $d,
		'cree'     => (bool) get_user_meta( $u->ID, 'mcie_smpa_cree', true ),
		'bloque'   => (bool) get_user_meta( $u->ID, 'mcie_smpa_bloque', true ),
		'admin'    => in_array( 'administrator', (array) $u->roles, true ),
	);
}
function mcie_smpa_api( $p ) {
	$op  = sanitize_key( (string) ( $p['op'] ?? '' ) );
	$uid = (int) ( $p['uid'] ?? 0 );
	if ( 'etat' === $op ) {
		$s = mcie_smpa_secret();
		return array( 'ok' => 1, 'extension' => MCIE_SMPA_VERSION, 'wordpress' => get_bloginfo( 'version' ), 'cle' => mcie_smpa_empreinte( $s ), 'source' => mcie_smpa_secret_source(), 'intranet' => mcie_smpa_intranet(), 'comptes' => count( get_users( array( 'meta_key' => MCIE_SMPA_ROLE_META, 'fields' => 'ID' ) ) ) );
	}
	if ( 'comptes' === $op ) {
		return array( 'ok' => 1, 'comptes' => array_map( 'mcie_smpa_compte_info', get_users( array( 'meta_key' => MCIE_SMPA_ROLE_META, 'orderby' => 'login' ) ) ) );
	}
	$u = $uid ? get_userdata( $uid ) : null;
	if ( ! $u || ! get_user_meta( $uid, MCIE_SMPA_ROLE_META, true ) ) { return new WP_Error( 'compte', 'Compte introuvable ou non relié à l\'intranet.' ); }
	if ( 'bloquer' === $op ) { update_user_meta( $uid, 'mcie_smpa_bloque', time() ); WP_Session_Tokens::get_instance( $uid )->destroy_all(); return array( 'ok' => 1, 'message' => 'Compte ' . $u->user_login . ' bloqué et déconnecté du portfolio.' ); }
	if ( 'debloquer' === $op ) { delete_user_meta( $uid, 'mcie_smpa_bloque' ); return array( 'ok' => 1, 'message' => 'Compte ' . $u->user_login . ' débloqué.' ); }
	if ( 'deconnecter' === $op ) { WP_Session_Tokens::get_instance( $uid )->destroy_all(); return array( 'ok' => 1, 'message' => 'Sessions du compte ' . $u->user_login . ' fermées sur le portfolio.' ); }
	if ( 'detacher' === $op ) {
		WP_Session_Tokens::get_instance( $uid )->destroy_all();
		if ( get_user_meta( $uid, 'mcie_smpa_cree', true ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			$admins = get_users( array( 'role' => 'administrator', 'exclude' => array( $uid ), 'number' => 1, 'fields' => 'ID', 'meta_key' => MCIE_SMPA_ROLE_META, 'meta_compare' => 'NOT EXISTS' ) );
			if ( ! $admins ) { $admins = get_users( array( 'role' => 'administrator', 'exclude' => array( $uid ), 'number' => 1, 'fields' => 'ID' ) ); }
			wp_delete_user( $uid, $admins ? (int) $admins[0] : null );
			return array( 'ok' => 1, 'message' => 'Compte ' . $u->user_login . ' supprimé du portfolio (créé par la connexion ; contenus attribués à un administrateur).' );
		}
		delete_user_meta( $uid, MCIE_SMPA_ROLE_META ); delete_user_meta( $uid, 'mcie_smpa_bloque' );
		return array( 'ok' => 1, 'message' => 'Compte ' . $u->user_login . ' détaché de l\'intranet (compte du portfolio conservé).' );
	}
	return new WP_Error( 'op', 'Opération inconnue.' );
}
add_action( 'init', function () {
	if ( empty( $_POST['mcie_smpa_api'] ) ) { return; } // phpcs:ignore
	nocache_headers();
	ob_start(); /* aucun avertissement PHP ne doit se mêler à la réponse JSON */
	$p = mcie_smpa_verifier( (string) wp_unslash( $_POST['mcie_smpa_api'] ), array( 'op' ) ); // phpcs:ignore
	/* 1.2.0 : paramètres envoyés à part (fichiers en base64…), liés au jeton par leur empreinte SHA-256 */
	if ( ! is_wp_error( $p ) ) {
		$brut = isset( $_POST['mcie_smpa_args'] ) ? (string) wp_unslash( $_POST['mcie_smpa_args'] ) : ''; // phpcs:ignore
		if ( '' !== $brut || ! empty( $p['h'] ) ) {
			if ( ! hash_equals( (string) ( $p['h'] ?? '' ), hash( 'sha256', $brut ) ) ) { $p = new WP_Error( 'args', 'Paramètres modifiés en route : opération refusée.' ); }
			else { $a = json_decode( $brut, true ); $p['a'] = is_array( $a ) ? $a : array(); }
		}
	}
	$r = is_wp_error( $p ) ? $p : ( function_exists( 'mcie_smpa_gestion' ) && in_array( (string) $p['op'], mcie_smpa_gestion_ops(), true ) ? mcie_smpa_gestion( $p ) : mcie_smpa_api( $p ) );
	while ( ob_get_level() > 0 ) { ob_end_clean(); }
	if ( is_wp_error( $r ) ) { wp_send_json( array( 'ok' => 0, 'erreur' => $r->get_error_message() ), 200 ); }
	wp_send_json( $r );
}, 0 );

/* ------------------------------------------------------------------ */
/* 1.2.0 — Administration complète du portfolio depuis l'intranet       */
/* ------------------------------------------------------------------ */
function mcie_smpa_gestion_ops() {
	return array( 'tableau', 'extensions', 'ext_action', 'ext_installer', 'themes', 'theme_action', 'theme_installer', 'contenus', 'contenu', 'contenu_maj', 'contenu_action',
		'medias', 'media_envoyer', 'media_action', 'utilisateurs', 'utilisateur_action', 'utilisateur_creer', 'reglages', 'reglages_maj', 'maj', 'maj_lancer' );
}
/** Réglages modifiables depuis l'intranet : clé => array( libellé, type, aide ) */
function mcie_smpa_reglages_def() {
	return array(
		'blogname'               => array( 'Titre du site', 'texte', '' ),
		'blogdescription'        => array( 'Slogan', 'texte', '' ),
		'admin_email'            => array( 'Adresse e-mail d\'administration', 'email', '' ),
		'blog_public'            => array( 'Visible par les moteurs de recherche', 'case', '' ),
		'posts_per_page'         => array( 'Articles par page', 'nombre', '' ),
		'mod:smp_email'          => array( 'E-mail de contact (thème)', 'texte', 'Personnaliser › SM Portfolio' ),
		'mod:smp_linkedin'       => array( 'Lien LinkedIn', 'url', '' ),
		'mod:smp_cv'             => array( 'Lien du CV (PDF)', 'url', 'Laisser vide : CV fourni par le thème' ),
		'mod:smp_yt_frc'         => array( 'Chaîne YouTube FRCSERVICES', 'url', '' ),
		'mod:smp_yt_mor'         => array( 'Chaîne YouTube MORSANGELES', 'url', '' ),
		'mod:smpp_playlist_service'    => array( 'Playlist « Service informatique V1 »', 'texte', 'Identifiant PL… ou lien de la playlist' ),
		'mod:smpp_playlist_powershell' => array( 'Playlist « Projet PowerShell »', 'texte', '' ),
		'mod:smpp_playlist_janis'      => array( 'Playlist « Janis Joplin »', 'texte', '' ),
		'mod:smpp_playlist_niro'       => array( 'Playlist « Niro »', 'texte', '' ),
		'css'                    => array( 'CSS personnalisé', 'zone', 'Appliqué au thème actif' ),
	);
}
function mcie_smpa_charger_admin() {
	foreach ( array( 'plugin', 'theme', 'file', 'misc', 'update', 'user', 'post', 'media', 'image', 'class-wp-upgrader' ) as $f ) {
		$x = ABSPATH . 'wp-admin/includes/' . $f . '.php';
		if ( file_exists( $x ) ) { require_once $x; }
	}
	if ( ! defined( 'FS_METHOD' ) ) { define( 'FS_METHOD', 'direct' ); }
	WP_Filesystem();
}
/** Agit sous le compte du portfolio relié à l'intranet (sinon le premier administrateur) */
function mcie_smpa_agir_en( $par ) {
	$q = $par ? get_users( array( 'meta_key' => MCIE_SMPA_ROLE_META, 'meta_value' => strtolower( (string) $par ), 'number' => 1, 'fields' => 'ID' ) ) : array();
	if ( ! $q ) { $q = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID', 'orderby' => 'ID' ) ); }
	if ( $q ) { wp_set_current_user( (int) $q[0] ); }
}
function mcie_smpa_zip_temp( $b64, $nom ) {
	$d = base64_decode( (string) $b64, true );
	if ( false === $d || strlen( $d ) < 22 || 'PK' !== substr( $d, 0, 2 ) ) { return new WP_Error( 'zip', 'Fichier .zip invalide.' ); }
	$f = wp_tempnam( sanitize_file_name( (string) $nom ) ?: 'paquet.zip' );
	file_put_contents( $f, $d ); // phpcs:ignore
	return $f;
}
function mcie_smpa_msg_skin( $skin, $ok_txt ) {
	$e = method_exists( $skin, 'get_errors' ) ? $skin->get_errors() : null;
	if ( $e instanceof WP_Error && $e->has_errors() ) { return new WP_Error( 'upgrader', implode( ' ', $e->get_error_messages() ) ); }
	return array( 'ok' => 1, 'message' => $ok_txt );
}
function mcie_smpa_gestion( $p ) {
	mcie_smpa_charger_admin();
	mcie_smpa_agir_en( (string) ( $p['par'] ?? '' ) );
	$a  = (array) ( $p['a'] ?? array() );
	$op = (string) $p['op'];
	switch ( $op ) {
		case 'tableau':
			wp_update_plugins(); wp_update_themes();
			$up = get_site_transient( 'update_plugins' ); $ut = get_site_transient( 'update_themes' ); $uc = get_core_updates();
			$th = wp_get_theme();
			return array( 'ok' => 1, 'site' => get_bloginfo( 'name' ), 'url' => home_url( '/' ), 'wordpress' => get_bloginfo( 'version' ), 'php' => PHP_VERSION, 'theme' => $th->get( 'Name' ) . ' ' . $th->get( 'Version' ),
				'extensions' => count( get_plugins() ), 'actives' => count( (array) get_option( 'active_plugins', array() ) ), 'pages' => (int) wp_count_posts( 'page' )->publish, 'articles' => (int) wp_count_posts( 'post' )->publish,
				'medias' => (int) array_sum( (array) wp_count_attachments() ), 'utilisateurs' => (int) count_users()['total_users'],
				'maj_ext' => count( (array) ( $up->response ?? array() ) ), 'maj_themes' => count( (array) ( $ut->response ?? array() ) ), 'maj_wp' => ( $uc && isset( $uc[0]->response ) && 'upgrade' === $uc[0]->response ) ? $uc[0]->current : '' );
		case 'extensions':
			wp_update_plugins(); $up = get_site_transient( 'update_plugins' ); $out = array();
			foreach ( get_plugins() as $f => $d ) {
				$out[] = array( 'f' => $f, 'nom' => $d['Name'], 'version' => $d['Version'], 'desc' => wp_strip_all_tags( $d['Description'] ), 'auteur' => wp_strip_all_tags( $d['Author'] ), 'active' => is_plugin_active( $f ), 'maj' => isset( $up->response[ $f ] ) ? $up->response[ $f ]->new_version : '' );
			}
			$mu = array(); foreach ( get_mu_plugins() as $f => $d ) { $mu[] = array( 'nom' => $d['Name'], 'version' => $d['Version'] ); }
			return array( 'ok' => 1, 'extensions' => $out, 'mu' => $mu );
		case 'ext_action':
			$f = (string) ( $a['f'] ?? '' ); $plugins = get_plugins();
			if ( ! isset( $plugins[ $f ] ) ) { return new WP_Error( 'ext', 'Extension introuvable.' ); }
			$n = $plugins[ $f ]['Name'];
			if ( 'activer' === $a['act'] ) { $r = activate_plugin( $f ); return is_wp_error( $r ) ? $r : array( 'ok' => 1, 'message' => $n . ' activée.' ); }
			if ( 'desactiver' === $a['act'] ) { if ( 0 === strpos( $f, 'mcie-smportfolio-admin/' ) ) { return new WP_Error( 'ext', 'La connexion à l\'intranet ne peut pas être désactivée d\'ici.' ); } deactivate_plugins( $f ); return array( 'ok' => 1, 'message' => $n . ' désactivée.' ); }
			if ( 'supprimer' === $a['act'] ) { if ( is_plugin_active( $f ) ) { return new WP_Error( 'ext', 'Désactivez l\'extension avant de la supprimer.' ); } $r = delete_plugins( array( $f ) ); return is_wp_error( $r ) || ! $r ? new WP_Error( 'ext', 'Suppression impossible.' ) : array( 'ok' => 1, 'message' => $n . ' supprimée.' ); }
			if ( 'maj' === $a['act'] ) { wp_update_plugins(); $sk = new Automatic_Upgrader_Skin(); $u = new Plugin_Upgrader( $sk ); $r = $u->upgrade( $f ); if ( is_wp_error( $r ) ) { return $r; } if ( ! is_plugin_active( $f ) && ! empty( $a['etait_active'] ) ) { activate_plugin( $f ); } return mcie_smpa_msg_skin( $sk, $n . ' mise à jour.' ); }
			return new WP_Error( 'ext', 'Action inconnue.' );
		case 'ext_installer':
		case 'theme_installer':
			$z = mcie_smpa_zip_temp( $a['zip'] ?? '', $a['nom'] ?? '' );
			if ( is_wp_error( $z ) ) { return $z; }
			$sk = new Automatic_Upgrader_Skin();
			$u  = 'ext_installer' === $op ? new Plugin_Upgrader( $sk ) : new Theme_Upgrader( $sk );
			$r  = $u->install( $z, array( 'overwrite_package' => true ) );
			@unlink( $z ); // phpcs:ignore
			if ( is_wp_error( $r ) ) { return $r; }
			$m = mcie_smpa_msg_skin( $sk, ( 'ext_installer' === $op ? 'Extension' : 'Thème' ) . ' installé(e) ou remplacé(e) : ' . sanitize_file_name( (string) ( $a['nom'] ?? '' ) ) . '.' );
			if ( ! is_wp_error( $m ) && 'ext_installer' === $op && ! empty( $a['activer'] ) && method_exists( $u, 'plugin_info' ) && $u->plugin_info() ) { activate_plugin( $u->plugin_info() ); $m['message'] .= ' Activée.'; }
			return $m;
		case 'themes':
			wp_update_themes(); $ut = get_site_transient( 'update_themes' ); $out = array();
			foreach ( wp_get_themes() as $slug => $t ) {
				$out[] = array( 'slug' => $slug, 'nom' => $t->get( 'Name' ), 'version' => $t->get( 'Version' ), 'parent' => $t->parent() ? $t->parent()->get_stylesheet() : '', 'actif' => get_stylesheet() === $slug, 'parent_actif' => get_template() === $slug && get_stylesheet() !== $slug, 'maj' => isset( $ut->response[ $slug ] ) ? $ut->response[ $slug ]['new_version'] : '', 'img' => $t->get_screenshot() ?: '' );
			}
			return array( 'ok' => 1, 'themes' => $out );
		case 'theme_action':
			$slug = (string) ( $a['slug'] ?? '' ); $t = wp_get_theme( $slug );
			if ( ! $t->exists() ) { return new WP_Error( 'theme', 'Thème introuvable.' ); }
			if ( 'activer' === $a['act'] ) { switch_theme( $slug ); return array( 'ok' => 1, 'message' => 'Thème ' . $t->get( 'Name' ) . ' activé.' ); }
			if ( 'supprimer' === $a['act'] ) { if ( get_stylesheet() === $slug || get_template() === $slug ) { return new WP_Error( 'theme', 'Le thème actif (ou son parent) ne peut pas être supprimé.' ); } $r = delete_theme( $slug ); return is_wp_error( $r ) || ! $r ? new WP_Error( 'theme', 'Suppression impossible.' ) : array( 'ok' => 1, 'message' => 'Thème supprimé.' ); }
			if ( 'maj' === $a['act'] ) { wp_update_themes(); $sk = new Automatic_Upgrader_Skin(); $u = new Theme_Upgrader( $sk ); $r = $u->upgrade( $slug ); return is_wp_error( $r ) ? $r : mcie_smpa_msg_skin( $sk, 'Thème ' . $t->get( 'Name' ) . ' mis à jour.' ); }
			return new WP_Error( 'theme', 'Action inconnue.' );
		case 'contenus':
			$st = 'corbeille' === ( $a['statut'] ?? '' ) ? 'trash' : array( 'publish', 'draft', 'private', 'pending', 'future' );
			$q = get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => $st, 'numberposts' => 100, 'orderby' => 'modified', 'order' => 'DESC', 's' => (string) ( $a['q'] ?? '' ) ) );
			return array( 'ok' => 1, 'contenus' => array_map( function ( $x ) { return array( 'id' => $x->ID, 'type' => $x->post_type, 'titre' => get_the_title( $x ) ?: '(sans titre)', 'statut' => $x->post_status, 'modifie' => get_post_modified_time( 'U', true, $x ), 'lien' => get_permalink( $x ), 'auteur' => get_the_author_meta( 'display_name', $x->post_author ) ); }, $q ) );
		case 'contenu':
			$x = get_post( (int) ( $a['id'] ?? 0 ) );
			if ( ! $x || ! in_array( $x->post_type, array( 'page', 'post' ), true ) ) { return new WP_Error( 'contenu', 'Contenu introuvable.' ); }
			return array( 'ok' => 1, 'contenu' => array( 'id' => $x->ID, 'type' => $x->post_type, 'titre' => $x->post_title, 'texte' => $x->post_content, 'extrait' => $x->post_excerpt, 'statut' => $x->post_status, 'slug' => $x->post_name, 'lien' => get_permalink( $x ) ) );
		case 'contenu_maj':
			$id = (int) ( $a['id'] ?? 0 );
			$d = array( 'post_title' => sanitize_text_field( (string) ( $a['titre'] ?? '' ) ), 'post_content' => wp_kses_post( (string) ( $a['texte'] ?? '' ) ), 'post_excerpt' => sanitize_textarea_field( (string) ( $a['extrait'] ?? '' ) ), 'post_status' => in_array( $a['statut'] ?? '', array( 'publish', 'draft', 'private' ), true ) ? $a['statut'] : 'draft' );
			if ( ! empty( $a['slug'] ) ) { $d['post_name'] = sanitize_title( (string) $a['slug'] ); }
			if ( $id ) { $d['ID'] = $id; $r = wp_update_post( wp_slash( $d ), true ); }
			else { $d['post_type'] = 'page' === ( $a['type'] ?? '' ) ? 'page' : 'post'; $r = wp_insert_post( wp_slash( $d ), true ); }
			return is_wp_error( $r ) ? $r : array( 'ok' => 1, 'id' => (int) $r, 'message' => $id ? 'Contenu enregistré.' : 'Contenu créé.' );
		case 'contenu_action':
			$id = (int) ( $a['id'] ?? 0 ); $x = get_post( $id );
			if ( ! $x || ! in_array( $x->post_type, array( 'page', 'post' ), true ) ) { return new WP_Error( 'contenu', 'Contenu introuvable.' ); }
			$t = get_the_title( $x );
			switch ( $a['act'] ?? '' ) {
				case 'publier': wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ); return array( 'ok' => 1, 'message' => '« ' . $t . ' » publié.' );
				case 'brouillon': wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) ); return array( 'ok' => 1, 'message' => '« ' . $t . ' » repassé en brouillon.' );
				case 'corbeille': wp_trash_post( $id ); return array( 'ok' => 1, 'message' => '« ' . $t . ' » mis à la corbeille.' );
				case 'restaurer': wp_untrash_post( $id ); return array( 'ok' => 1, 'message' => '« ' . $t . ' » restauré.' );
				case 'supprimer': wp_delete_post( $id, true ); return array( 'ok' => 1, 'message' => '« ' . $t . ' » supprimé définitivement.' );
			}
			return new WP_Error( 'contenu', 'Action inconnue.' );
		case 'medias':
			$q = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 80, 'orderby' => 'date', 'order' => 'DESC' ) );
			return array( 'ok' => 1, 'medias' => array_map( function ( $x ) { $f = get_attached_file( $x->ID ); $v = wp_get_attachment_image_src( $x->ID, 'thumbnail' ); return array( 'id' => $x->ID, 'titre' => $x->post_title, 'type' => $x->post_mime_type, 'url' => wp_get_attachment_url( $x->ID ), 'vignette' => $v ? $v[0] : '', 'taille' => $f && file_exists( $f ) ? filesize( $f ) : 0, 'date' => get_post_time( 'U', true, $x ) ); }, $q ) );
		case 'media_envoyer':
			$d = base64_decode( (string) ( $a['b64'] ?? '' ), true );
			if ( false === $d || '' === $d ) { return new WP_Error( 'media', 'Fichier vide ou illisible.' ); }
			$up = wp_upload_bits( sanitize_file_name( (string) ( $a['nom'] ?? 'fichier' ) ), null, $d );
			if ( ! empty( $up['error'] ) ) { return new WP_Error( 'media', $up['error'] ); }
			$t = wp_check_filetype( $up['file'] );
			$id = wp_insert_attachment( array( 'post_mime_type' => $t['type'], 'post_title' => sanitize_text_field( preg_replace( '/\.[^.]+$/', '', (string) $a['nom'] ) ), 'post_status' => 'inherit' ), $up['file'] );
			if ( is_wp_error( $id ) ) { return $id; }
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $up['file'] ) );
			return array( 'ok' => 1, 'message' => 'Fichier ajouté à la médiathèque du portfolio.', 'url' => $up['url'] );
		case 'media_action':
			$id = (int) ( $a['id'] ?? 0 );
			if ( 'attachment' !== get_post_type( $id ) ) { return new WP_Error( 'media', 'Média introuvable.' ); }
			if ( 'supprimer' === ( $a['act'] ?? '' ) ) { wp_delete_attachment( $id, true ); return array( 'ok' => 1, 'message' => 'Média supprimé.' ); }
			if ( 'renommer' === ( $a['act'] ?? '' ) ) { wp_update_post( array( 'ID' => $id, 'post_title' => sanitize_text_field( (string) ( $a['titre'] ?? '' ) ) ) ); return array( 'ok' => 1, 'message' => 'Média renommé.' ); }
			return new WP_Error( 'media', 'Action inconnue.' );
		case 'utilisateurs':
			$roles = wp_roles()->get_names();
			return array( 'ok' => 1, 'roles' => $roles, 'utilisateurs' => array_map( function ( $u ) { return array( 'id' => $u->ID, 'login' => $u->user_login, 'email' => $u->user_email, 'nom' => $u->display_name, 'roles' => array_values( (array) $u->roles ), 'intranet' => (string) get_user_meta( $u->ID, MCIE_SMPA_ROLE_META, true ), 'inscrit' => strtotime( $u->user_registered ) ); }, get_users( array( 'orderby' => 'login' ) ) ) );
		case 'utilisateur_action':
			$id = (int) ( $a['id'] ?? 0 ); $u = get_userdata( $id );
			if ( ! $u ) { return new WP_Error( 'utilisateur', 'Compte introuvable.' ); }
			if ( $id === get_current_user_id() ) { return new WP_Error( 'utilisateur', 'Vous ne pouvez pas modifier votre propre compte d\'ici.' ); }
			if ( 'role' === ( $a['act'] ?? '' ) ) {
				$r = (string) ( $a['role'] ?? '' );
				if ( ! wp_roles()->is_role( $r ) ) { return new WP_Error( 'utilisateur', 'Rôle inconnu.' ); }
				if ( in_array( 'administrator', (array) $u->roles, true ) && 'administrator' !== $r && count( get_users( array( 'role' => 'administrator', 'fields' => 'ID' ) ) ) < 2 ) { return new WP_Error( 'utilisateur', 'Il doit rester au moins un administrateur.' ); }
				$u->set_role( $r ); return array( 'ok' => 1, 'message' => 'Rôle de ' . $u->user_login . ' modifié.' );
			}
			if ( 'supprimer' === ( $a['act'] ?? '' ) ) {
				if ( in_array( 'administrator', (array) $u->roles, true ) && count( get_users( array( 'role' => 'administrator', 'fields' => 'ID' ) ) ) < 2 ) { return new WP_Error( 'utilisateur', 'Il doit rester au moins un administrateur.' ); }
				wp_delete_user( $id, get_current_user_id() ); return array( 'ok' => 1, 'message' => 'Compte ' . $u->user_login . ' supprimé (contenus attribués à votre compte).' );
			}
			if ( 'reinit' === ( $a['act'] ?? '' ) ) { $r = retrieve_password( $u->user_login ); return is_wp_error( $r ) ? $r : array( 'ok' => 1, 'message' => 'Lien de réinitialisation envoyé à ' . $u->user_email . '.' ); }
			return new WP_Error( 'utilisateur', 'Action inconnue.' );
		case 'utilisateur_creer':
			$login = sanitize_user( (string) ( $a['login'] ?? '' ), true ); $email = sanitize_email( (string) ( $a['email'] ?? '' ) );
			$r = (string) ( $a['role'] ?? 'subscriber' );
			if ( ! $login || ! is_email( $email ) || ! wp_roles()->is_role( $r ) ) { return new WP_Error( 'utilisateur', 'Identifiant, adresse ou rôle invalide.' ); }
			$id = wp_insert_user( array( 'user_login' => $login, 'user_email' => $email, 'role' => $r, 'display_name' => sanitize_text_field( (string) ( $a['nom'] ?? $login ) ), 'user_pass' => wp_generate_password( 24 ) ) );
			if ( is_wp_error( $id ) ) { return $id; }
			retrieve_password( $login );
			return array( 'ok' => 1, 'message' => 'Compte ' . $login . ' créé ; un lien pour choisir son mot de passe a été envoyé à ' . $email . '.' );
		case 'reglages':
			$v = array();
			foreach ( mcie_smpa_reglages_def() as $k => $d ) {
				if ( 'css' === $k ) { $v[ $k ] = wp_get_custom_css(); }
				elseif ( 0 === strpos( $k, 'mod:' ) ) { $v[ $k ] = (string) get_theme_mod( substr( $k, 4 ), '' ); }
				else { $v[ $k ] = (string) get_option( $k ); }
			}
			return array( 'ok' => 1, 'def' => mcie_smpa_reglages_def(), 'valeurs' => $v );
		case 'reglages_maj':
			$v = (array) ( $a['valeurs'] ?? array() ); $n = 0;
			foreach ( mcie_smpa_reglages_def() as $k => $d ) {
				if ( ! array_key_exists( $k, $v ) && 'case' !== $d[1] ) { continue; }
				$x = $v[ $k ] ?? '';
				if ( 'case' === $d[1] ) { $x = $x ? '1' : '0'; }
				elseif ( 'email' === $d[1] ) { $x = sanitize_email( (string) $x ); if ( ! is_email( $x ) ) { continue; } }
				elseif ( 'url' === $d[1] ) { $x = esc_url_raw( (string) $x ); }
				elseif ( 'nombre' === $d[1] ) { $x = max( 1, (int) $x ); }
				elseif ( 'zone' === $d[1] ) { $x = wp_strip_all_tags( (string) $x ); }
				else { $x = sanitize_text_field( (string) $x ); }
				if ( 'css' === $k ) { wp_update_custom_css_post( $x ); }
				elseif ( 0 === strpos( $k, 'mod:' ) ) { set_theme_mod( substr( $k, 4 ), $x ); }
				else { update_option( $k, $x ); }
				$n++;
			}
			foreach ( array( 'service', 'powershell', 'janis', 'niro' ) as $pl ) { delete_transient( 'smpp_yt1_' . md5( (string) get_theme_mod( 'smpp_playlist_' . $pl, '' ) ) ); }
			return array( 'ok' => 1, 'message' => $n . ' réglage(s) enregistré(s).' );
		case 'maj':
			wp_update_plugins(); wp_update_themes(); wp_version_check();
			$up = get_site_transient( 'update_plugins' ); $ut = get_site_transient( 'update_themes' ); $uc = get_core_updates(); $pl = get_plugins();
			$e = array(); foreach ( (array) ( $up->response ?? array() ) as $f => $o ) { $e[] = array( 'f' => $f, 'nom' => $pl[ $f ]['Name'] ?? $f, 'de' => $pl[ $f ]['Version'] ?? '', 'vers' => $o->new_version ); }
			$t = array(); foreach ( (array) ( $ut->response ?? array() ) as $s => $o ) { $t[] = array( 'slug' => $s, 'nom' => wp_get_theme( $s )->get( 'Name' ), 'de' => wp_get_theme( $s )->get( 'Version' ), 'vers' => $o['new_version'] ); }
			return array( 'ok' => 1, 'wordpress' => get_bloginfo( 'version' ), 'wp_dispo' => ( $uc && isset( $uc[0]->response ) && 'upgrade' === $uc[0]->response ) ? $uc[0]->current : '', 'extensions' => $e, 'themes' => $t );
		case 'maj_lancer':
			wp_update_plugins(); wp_update_themes(); $msg = array();
			if ( in_array( 'extensions', (array) ( $a['quoi'] ?? array() ), true ) ) {
				$up = get_site_transient( 'update_plugins' ); $fs = array_keys( (array) ( $up->response ?? array() ) );
				if ( $fs ) { $actives = array_filter( $fs, 'is_plugin_active' ); $sk = new Automatic_Upgrader_Skin(); ( new Plugin_Upgrader( $sk ) )->bulk_upgrade( $fs ); foreach ( $actives as $f ) { if ( ! is_plugin_active( $f ) ) { activate_plugin( $f ); } } $msg[] = count( $fs ) . ' extension(s) mise(s) à jour'; }
			}
			if ( in_array( 'themes', (array) ( $a['quoi'] ?? array() ), true ) ) {
				$ut = get_site_transient( 'update_themes' ); $ts = array_keys( (array) ( $ut->response ?? array() ) );
				if ( $ts ) { ( new Theme_Upgrader( new Automatic_Upgrader_Skin() ) )->bulk_upgrade( $ts ); $msg[] = count( $ts ) . ' thème(s) mis à jour'; }
			}
			if ( in_array( 'wordpress', (array) ( $a['quoi'] ?? array() ), true ) ) {
				wp_version_check(); $uc = get_core_updates();
				if ( $uc && isset( $uc[0]->response ) && 'upgrade' === $uc[0]->response ) { $r = ( new Core_Upgrader( new Automatic_Upgrader_Skin() ) )->upgrade( $uc[0] ); $msg[] = is_wp_error( $r ) ? 'WordPress : ' . $r->get_error_message() : 'WordPress mis à jour en ' . $uc[0]->current; }
			}
			return array( 'ok' => 1, 'message' => $msg ? implode( ' ; ', $msg ) . '.' : 'Rien à mettre à jour.' );
	}
	return new WP_Error( 'op', 'Opération inconnue.' );
}

/* ------------------------------------------------------------------ */
/* Barre d'administration : retour à l'intranet                         */
/* ------------------------------------------------------------------ */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! is_user_logged_in() || ! get_user_meta( get_current_user_id(), MCIE_SMPA_ROLE_META, true ) ) { return; }
	$bar->add_node( array( 'id' => 'mcie-smpa-retour', 'title' => '← Intranet inframcie.fr', 'href' => mcie_smpa_intranet() . 'administration/portfolio/', 'meta' => array( 'title' => 'Revenir à l\'administration du portfolio dans l\'intranet' ) ) );
}, 5 );

/* ------------------------------------------------------------------ */
/* Réglages › Connexion intranet                                       */
/* ------------------------------------------------------------------ */
add_action( 'admin_menu', function () {
	add_options_page( 'Connexion intranet', 'Connexion intranet', 'manage_options', 'mcie-smpa', 'mcie_smpa_page' );
} );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $l ) {
	array_unshift( $l, '<a href="' . esc_url( admin_url( 'options-general.php?page=mcie-smpa' ) ) . '">Réglages</a>' ); return $l;
} );

add_action( 'admin_post_mcie_smpa', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Droits insuffisants.' ); }
	check_admin_referer( 'mcie_smpa' );
	$op  = sanitize_key( $_POST['op'] ?? '' ); // phpcs:ignore
	$msg = '';
	if ( 'cle' === $op ) {
		$k = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_POST['cle'] ?? '' ) ); // phpcs:ignore
		if ( strlen( $k ) < 32 ) { $msg = 'err:La clé doit contenir au moins 32 caractères (copiez-la depuis l\'intranet : Administration › SMPortfolio).'; }
		else { update_option( 'mcie_smpa_secret', $k, false ); $msg = 'ok:Clé enregistrée.'; }
	} elseif ( 'retirer' === $op ) {
		$uid = (int) ( $_POST['uid'] ?? 0 ); // phpcs:ignore
		if ( $uid && $uid !== get_current_user_id() && get_user_meta( $uid, MCIE_SMPA_ROLE_META, true ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			if ( get_user_meta( $uid, 'mcie_smpa_cree', true ) ) { wp_delete_user( $uid, get_current_user_id() ); $msg = 'ok:Compte supprimé (contenus attribués à votre compte).'; }
			else { delete_user_meta( $uid, MCIE_SMPA_ROLE_META ); WP_Session_Tokens::get_instance( $uid )->destroy_all(); $msg = 'ok:Compte détaché de l\'intranet (compte existant conservé).'; }
		}
	}
	wp_safe_redirect( add_query_arg( 'mcie_msg', rawurlencode( $msg ), admin_url( 'options-general.php?page=mcie-smpa' ) ) );
	exit;
} );

function mcie_smpa_page() {
	$s   = mcie_smpa_secret();
	$src = mcie_smpa_secret_source();
	$msg = isset( $_GET['mcie_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['mcie_msg'] ) ) : ''; // phpcs:ignore
	echo '<div class="wrap"><h1>Connexion depuis l\'intranet inframcie.fr</h1>';
	if ( $msg ) { $ok = 0 === strpos( $msg, 'ok:' ); echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . '"><p>' . esc_html( substr( $msg, 3 ) ) . '</p></div>'; }
	echo '<p>Les profils <b>niveau 3</b>, <b>administrateurs web</b> et <b>administrateurs WordPress</b> de l\'intranet ouvrent ce tableau de bord depuis <i>Mon compte › Administrer SMPortfolio</i>, sans mot de passe séparé. Ils reçoivent le rôle Administrateur du portfolio.</p>';
	echo '<table class="form-table"><tr><th>État</th><td>' . ( $s ? '<span style="color:#008a20">● Clé configurée</span> (' . esc_html( $src ) . ') — empreinte <code>' . esc_html( mcie_smpa_empreinte( $s ) ) . '</code>' : '<span style="color:#b32d2e">● Clé manquante</span>' ) . '</td></tr>';
	echo '<tr><th>Intranet</th><td><a href="' . esc_url( mcie_smpa_intranet() . 'administration/portfolio/' ) . '">' . esc_html( mcie_smpa_intranet() ) . 'administration/portfolio/</a></td></tr></table>';
	echo '<h2>Clé partagée</h2><p>L\'intranet l\'installe automatiquement (bouton « Installer la connexion »). Sinon, copiez la clé affichée dans l\'intranet (Administration › SMPortfolio) et collez-la ici.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mcie_smpa"><input type="hidden" name="op" value="cle">';
	wp_nonce_field( 'mcie_smpa' );
	echo '<input type="password" name="cle" class="regular-text" autocomplete="off" placeholder="Clé de 64 caractères"> ';
	submit_button( 'Enregistrer la clé', 'secondary', 'submit', false );
	echo '</form>';
	$us = get_users( array( 'meta_key' => MCIE_SMPA_ROLE_META, 'orderby' => 'login' ) );
	echo '<h2>Comptes de l\'intranet</h2>';
	if ( ! $us ) { echo '<p>Aucune connexion pour l\'instant.</p>'; }
	else {
		echo '<table class="widefat striped"><thead><tr><th>Compte du portfolio</th><th>Compte de l\'intranet</th><th>Profil</th><th>Dernière connexion</th><th></th></tr></thead><tbody>';
		foreach ( $us as $u ) {
			$d = (int) get_user_meta( $u->ID, 'mcie_smpa_derniere', true );
			echo '<tr><td>' . esc_html( $u->user_login ) . '<br><small>' . esc_html( $u->user_email ) . '</small></td><td>' . esc_html( get_user_meta( $u->ID, MCIE_SMPA_ROLE_META, true ) ) . '</td><td>' . esc_html( get_user_meta( $u->ID, 'mcie_smpa_profil', true ) ) . '</td><td>' . ( $d ? esc_html( wp_date( 'd/m/Y H:i', $d ) ) : '—' ) . '</td><td>';
			if ( $u->ID !== get_current_user_id() ) {
				$cree = (bool) get_user_meta( $u->ID, 'mcie_smpa_cree', true );
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'' . esc_js( $cree ? 'Supprimer ce compte du portfolio ?' : 'Détacher ce compte de l\'intranet ?' ) . '\')"><input type="hidden" name="action" value="mcie_smpa"><input type="hidden" name="op" value="retirer"><input type="hidden" name="uid" value="' . (int) $u->ID . '">';
				wp_nonce_field( 'mcie_smpa' );
				echo '<button class="button-link-delete button-link">' . ( $cree ? 'Supprimer' : 'Détacher' ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}

endif;

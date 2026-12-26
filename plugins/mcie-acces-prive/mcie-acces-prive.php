<?php
/**
 * Plugin Name: MCIE Accès privé
 * Description: Site privé (connexion obligatoire) avec essai gratuit de 15 jours sans carte bleue (compte désactivé au bout de 15 jours, connexion redirigée vers les offres) via le formulaire d'inscription de wp-login.php. Retire le lien « Aller sur … » et « Pas encore de compte ? Inscription » de la page de connexion.
 * Version: 1.2.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCIE_TRIAL_DAYS', 15 );

/* Inscription ouverte = essai gratuit. */
add_filter( 'pre_option_users_can_register', '__return_true' );
add_filter( 'register', function () {
	return '<a href="' . esc_url( mcie_ap_inscription_url() ) . '">Essai gratuit de ' . MCIE_TRIAL_DAYS . ' jours</a>';
} );
add_filter( 'login_message', function ( $message ) {
	if ( isset( $_GET['action'] ) && 'register' === $_GET['action'] ) {
		$message .= '<p class="message">Essai gratuit de ' . MCIE_TRIAL_DAYS . ' jours : accès gratuit pendant ' . MCIE_TRIAL_DAYS . ' jours après votre inscription.</p>';
	}
	if ( isset( $_GET['trial'] ) && 'expired' === $_GET['trial'] ) {
		$message .= '<div id="login_error">Votre essai gratuit de ' . MCIE_TRIAL_DAYS . ' jours est terminé. Contactez INFRAMCIE pour continuer.</div>';
	}
	return $message;
} );

/* Date de fin d'essai : uniquement pour les comptes créés via le formulaire d'inscription (pas LDAP, pas admin). */
add_action( 'register_new_user', function ( $user_id ) {
	update_user_meta( $user_id, 'mcie_trial_end', time() + MCIE_TRIAL_DAYS * DAY_IN_SECONDS );
} );

function mcie_trial_expired( $user_id ) {
	$end = (int) get_user_meta( $user_id, 'mcie_trial_end', true );
	return $end && time() > $end;
}

/** 1.2.0 : page des offres (thème INFRAMCIE), sinon page d'accueil */
function mcie_ap_offres_url() {
	$u = function_exists( 'mcie_vitrine_url' ) ? mcie_vitrine_url( 'offres' ) : home_url( '/offres/' );
	return (string) apply_filters( 'mcie_acces_prive_offres_url', add_query_arg( 'essai_fini', '1', $u ) );
}

/* Essai terminé : compte désactivé ; une tentative de connexion redirige vers les offres (1.2.0). */
add_filter( 'authenticate', function ( $user ) {
	if ( $user instanceof WP_User && mcie_trial_expired( $user->ID ) ) {
		if ( ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! headers_sent() ) {
			wp_safe_redirect( mcie_ap_offres_url() );
			exit;
		}
		return new WP_Error( 'trial_expired', 'Votre essai gratuit de ' . MCIE_TRIAL_DAYS . ' jours est terminé : choisissez une offre ou demandez un devis.' );
	}
	return $user;
}, 100 );

add_action( 'init', function () {
	if ( is_user_logged_in() && ! current_user_can( 'manage_options' ) && mcie_trial_expired( get_current_user_id() ) ) {
		wp_logout();
		wp_safe_redirect( mcie_ap_offres_url() );
		exit;
	}
} );

/* Colonne « Fin d'essai » dans Utilisateurs. Pour prolonger ou lever l'essai : supprimer la valeur mcie_trial_end du profil. */
add_filter( 'manage_users_columns', function ( $c ) { $c['mcie_trial'] = 'Fin d\'essai'; return $c; } );
add_filter( 'manage_users_custom_column', function ( $v, $col, $id ) {
	if ( 'mcie_trial' !== $col ) { return $v; }
	$end = (int) get_user_meta( $id, 'mcie_trial_end', true );
	return $end ? esc_html( wp_date( 'd/m/Y', $end ) ) : '—';
}, 10, 3 );

/* Formulaire d'inscription du thème INFRAMCIE (/inscription/), sinon celui de WordPress */
function mcie_ap_inscription_url() {
	return function_exists( 'mcie_signup_link' ) ? mcie_signup_link() : site_url( 'wp-login.php?action=register', 'login' );
}

/* Page ouverte sans connexion : inscription, mot de passe oublié, liens de confirmation, pages publiques du thème */
function mcie_ap_page_ouverte() {
	if ( is_page( array( 'connexion', 'login', 'se-connecter', 'inscription' ) ) ) { return true; }
	if ( '1' === (string) get_query_var( 'mcie_inscription' ) || '1' === (string) get_query_var( 'mcie_mdp' ) ) { return true; } /* pages virtuelles du thème */
	if ( function_exists( 'mcie_acces_public' ) ) { return mcie_acces_public(); } /* règles complètes du thème (comprend le filtre) */
	return (bool) apply_filters( 'mcie_acces_public', false ); /* pages publiques : site vitrine, Assistance sans compte… */
}

/* Connexion obligatoire (pages de connexion et d'inscription accessibles). */
add_action( 'template_redirect', function () {
	if ( ! is_user_logged_in() && ! mcie_ap_page_ouverte() ) {
		wp_safe_redirect( wp_login_url( home_url( $_SERVER['REQUEST_URI'] ?? '/' ) ) );
		exit;
	}
} );

/* 1.1.3 : « Créer un compte » / « Essai gratuit » mènent au formulaire d'inscription, jamais à la page de connexion */
add_filter( 'register_url', function ( $url ) { return function_exists( 'mcie_signup_link' ) ? mcie_signup_link() : $url; } );
add_action( 'login_form_register', function () {
	if ( function_exists( 'mcie_signup_link' ) && ! is_user_logged_in() ) {
		wp_safe_redirect( add_query_arg( 'essai', '1', mcie_signup_link() ) );
		exit;
	}
} );

/* wp-login.php : retire « Aller sur … » et le lien « Pas encore de compte ? » en double (le bouton d'inscription du thème reste). */
add_action( 'login_init', function () {
	ob_start( function ( $html ) {
		$html = preg_replace( '#<p id="backtoblog">.*?</p>#is', '', $html );
		return preg_replace( '#<(p|div|span|li)\b[^>]*>(?:(?!</\1>).)*?Pas encore de compte(?:(?!</\1>).)*?</\1>#is', '', $html );
	} );
}, 1 );

<?php
/**
 * MCIE Newsletter 1.9.0 – lettre hebdomadaire automatique « Les articles de la semaine ».
 *
 * Chaque lundi à 8 h : les articles publiés dans la semaine sont envoyés aux abonnés confirmés.
 * Semaine sans nouvel article : les articles déjà publiés sont renvoyés à tour de rôle
 * (les moins récemment renvoyés d'abord), une fois par semaine seulement, jamais chaque jour.
 * Envoi par la file habituelle (lots, SMTP, expéditeur newsletter@, sans réponse, désinscription).
 * Activable / désactivable : Réglages › Lecture › « Lettre hebdomadaire ».
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mcienl_hebdo_actif() { return '0' !== (string) get_option( 'mcienl_hebdo', '1' ); }

/** Prochain lundi 8 h (heure du site) */
function mcienl_hebdo_prochain() {
	$tz = wp_timezone();
	$d  = new DateTime( 'now', $tz );
	$d->modify( 'monday this week 08:00' );
	if ( $d->getTimestamp() <= time() ) { $d->modify( '+1 week' ); }
	return $d->getTimestamp();
}

add_action( 'init', function () {
	if ( mcienl_hebdo_actif() ) {
		if ( ! wp_next_scheduled( 'mcienl_hebdo' ) ) { wp_schedule_event( mcienl_hebdo_prochain(), 'weekly', 'mcienl_hebdo' ); }
	} elseif ( wp_next_scheduled( 'mcienl_hebdo' ) ) { wp_clear_scheduled_hook( 'mcienl_hebdo' ); }
} );

/** Articles de la lettre : nouveaux de la semaine, sinon renvoi d'articles existants. array( posts, nouveaux ? ) */
function mcienl_hebdo_articles( $max = 6 ) {
	$neufs = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => $max, 'date_query' => array( array( 'after' => '7 days ago' ) ), 'orderby' => 'date', 'order' => 'DESC', 'suppress_filters' => false ) );
	if ( $neufs ) { return array( $neufs, true ); }
	/* aucun nouvel article : renvoi à tour de rôle (jamais renvoyés d'abord, puis les plus anciens renvois) */
	$tous = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 300, 'fields' => 'ids', 'suppress_filters' => false ) );
	if ( ! $tous ) { return array( array(), false ); }
	usort( $tous, function ( $a, $b ) { return (int) get_post_meta( $a, '_mcienl_renvoye', true ) - (int) get_post_meta( $b, '_mcienl_renvoye', true ); } );
	return array( array_map( 'get_post', array_slice( $tous, 0, min( 4, $max ) ) ), false );
}

/** Corps HTML de la lettre */
function mcienl_hebdo_corps( $posts, $neufs ) {
	$h  = '<h2 style="margin:0 0 6px">' . ( $neufs ? 'Les articles de la semaine' : 'À relire cette semaine' ) . '</h2>';
	$h .= '<p style="margin:0 0 18px;color:#5a667d">' . ( $neufs ? 'Les nouveautés publiées sur INFRAMCIE ces sept derniers jours.' : 'Pas de nouvel article cette semaine : une sélection d\'articles déjà publiés, à (re)découvrir.' ) . '</p>';
	foreach ( $posts as $p ) {
		$img = get_the_post_thumbnail_url( $p, 'medium_large' );
		$cat = get_the_category( $p->ID );
		$h  .= '<div style="border:1px solid #dde3ee;border-radius:12px;padding:14px 16px;margin:0 0 14px">';
		if ( $img ) { $h .= '<a href="' . esc_url( get_permalink( $p ) ) . '"><img src="' . esc_url( $img ) . '" alt="" style="width:100%;max-width:560px;height:auto;border-radius:8px;margin:0 0 10px"></a>'; }
		if ( $cat ) { $h .= '<div style="font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#2457ff;font-weight:700">' . esc_html( $cat[0]->name ) . '</div>'; }
		$h .= '<h3 style="margin:4px 0 6px;font-size:18px"><a href="' . esc_url( get_permalink( $p ) ) . '" style="color:#0e1726;text-decoration:none">' . esc_html( get_the_title( $p ) ) . '</a></h3>';
		$h .= '<p style="margin:0 0 8px;color:#333">' . esc_html( wp_trim_words( wp_strip_all_tags( has_excerpt( $p ) ? $p->post_excerpt : strip_shortcodes( $p->post_content ) ), 38 ) ) . '</p>';
		$h .= '<a href="' . esc_url( get_permalink( $p ) ) . '" style="color:#2457ff;font-weight:600">Lire l\'article →</a></div>';
	}
	return $h;
}

/** Programme la lettre de la semaine. Retourne le nombre de destinataires (0 = rien envoyé). */
function mcienl_hebdo_envoyer() {
	if ( ! function_exists( 'mcienl_programmer' ) ) { return 0; }
	$cle = wp_date( 'o-W' ); /* une seule lettre par semaine ISO */
	if ( get_option( 'mcienl_hebdo_derniere' ) === $cle ) { return 0; }
	list( $posts, $neufs ) = mcienl_hebdo_articles();
	if ( ! $posts ) { return 0; }
	$sujet = ( $neufs ? 'Les articles de la semaine' : 'À relire cette semaine' ) . ' – INFRAMCIE (' . wp_date( 'd/m' ) . ')';
	$n     = mcienl_programmer( $sujet, mcienl_hebdo_corps( $posts, $neufs ), array() ); /* abonnés confirmés seulement */
	update_option( 'mcienl_hebdo_derniere', $cle, false );
	foreach ( $posts as $p ) { update_post_meta( $p->ID, '_mcienl_renvoye', time() ); }
	update_option( 'mcienl_hebdo_bilan', array( 'date' => time(), 'sujet' => $sujet, 'articles' => count( $posts ), 'nouveaux' => $neufs, 'destinataires' => (int) $n ), false );
	return (int) $n;
}
add_action( 'mcienl_hebdo', function () { if ( mcienl_hebdo_actif() ) { mcienl_hebdo_envoyer(); } } );

/* Réglage : Réglages › Lecture */
add_action( 'admin_init', function () {
	register_setting( 'reading', 'mcienl_hebdo', array( 'type' => 'string', 'sanitize_callback' => function ( $v ) { return $v ? '1' : '0'; }, 'default' => '1' ) );
	add_settings_field( 'mcienl_hebdo', 'Lettre hebdomadaire', function () {
		$b = get_option( 'mcienl_hebdo_bilan' );
		echo '<label><input type="checkbox" name="mcienl_hebdo" value="1"' . checked( mcienl_hebdo_actif(), true, false ) . '> Envoyer chaque lundi à 8 h « Les articles de la semaine » aux abonnés de la newsletter (sans nouvel article : renvoi d\'articles déjà publiés, une fois par semaine).</label>';
		if ( $b ) { echo '<p class="description">Dernière lettre : ' . esc_html( wp_date( 'd/m/Y H:i', (int) $b['date'] ) . ' — « ' . $b['sujet'] . ' », ' . (int) $b['articles'] . ' article(s), ' . (int) $b['destinataires'] . ' destinataire(s).' ) . '</p>'; }
		$t = wp_next_scheduled( 'mcienl_hebdo' );
		if ( $t ) { echo '<p class="description">Prochain envoi : ' . esc_html( wp_date( 'l d/m/Y H:i', $t ) ) . '.</p>'; }
	}, 'reading' );
} );

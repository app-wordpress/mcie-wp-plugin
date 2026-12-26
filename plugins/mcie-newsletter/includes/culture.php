<?php
/**
 * MCIE Newsletter – rubrique « Culture » (1.4.0) : lettre « L’histoire de l’informatique ».
 *
 *  1. Un thème d’abonnement « Culture » est ajouté aux réglages existants (une seule fois, sans toucher à vos autres thèmes).
 *  2. Bouton en haut de la page Newsletter : prépare la lettre « Culture – L’histoire de l’informatique » dans « Écrire et
 *     envoyer », destinée par défaut aux abonnés du thème Culture. Rien n’est envoyé sans le clic habituel sur « Envoyer ».
 *  3. Les articles de la catégorie « Culture » (thème INFRAMCIE 2.61.0) sont annoncés aux abonnés du thème « Culture »
 *     (voir mcie-newsletter.php, annonce automatique).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const MCIENL_CULTURE_SLUG    = 'culture-histoire-de-l-informatique';
const MCIENL_CULTURE_CATEGIE = 'culture';

function mcienl_culture_ligne() { return 'culture|Culture|Histoire de l’informatique, personnalités et grandes idées'; }

/** Ajoute le thème « Culture » aux réglages déjà enregistrés (une seule fois) */
add_action( 'plugins_loaded', function () {
	if ( get_option( 'mcienl_culture_theme' ) ) { return; }
	$o = get_option( 'mcienl_opts', null );
	if ( is_array( $o ) && isset( $o['sujets'] ) && '' !== trim( (string) $o['sujets'] ) ) {
		$cles = array();
		foreach ( preg_split( '/\r?\n/', (string) $o['sujets'] ) as $l ) { $p = explode( '|', $l ); $cles[] = sanitize_key( $p[0] ); }
		if ( ! in_array( 'culture', $cles, true ) ) {
			$o['sujets'] = rtrim( (string) $o['sujets'] ) . "\n" . mcienl_culture_ligne();
			update_option( 'mcienl_opts', $o, false );
		}
	}
	update_option( 'mcienl_culture_theme', 1, false );
}, 20 );

/** Article « Culture – L’histoire de l’informatique » (publié par le thème INFRAMCIE) ou null */
function mcienl_culture_article() {
	$p = get_page_by_path( MCIENL_CULTURE_SLUG, OBJECT, 'post' );
	return ( $p && 'publish' === $p->post_status ) ? $p : null;
}

/** Adresse de la rubrique Culture, à défaut de l’article */
function mcienl_culture_rubrique_url() {
	$t = get_term_by( 'slug', MCIENL_CULTURE_CATEGIE, 'category' );
	if ( $t && ! is_wp_error( $t ) ) { $u = get_term_link( $t ); if ( ! is_wp_error( $u ) ) { return $u; } }
	return home_url( '/' );
}

/** Objet et corps HTML de la lettre */
function mcienl_culture_lettre() {
	$site  = mcienl_site();
	$mail  = defined( 'MCIE_FORM_EMAIL' ) ? MCIE_FORM_EMAIL : 'contact@inframcie.fr';
	$btn   = 'background:#2457ff;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;display:inline-block';
	$h2    = 'font-size:17px;margin:22px 0 8px';
	$art   = mcienl_culture_article();
	$url   = $art ? get_permalink( $art ) : mcienl_culture_rubrique_url();
	$img   = $art ? get_the_post_thumbnail_url( $art, 'large' ) : '';
	$sujet = '[' . $site . '] Culture : l’histoire de l’informatique, de la Pascaline à l’IA';

	$dates = array(
		array( '1642', 'Pascaline de Blaise Pascal, l’une des premières machines à calculer' ),
		array( '1843', 'Notes d’Ada Lovelace sur la machine analytique de Babbage' ),
		array( '1936', 'Machine de Turing : la base théorique de tout ordinateur' ),
		array( '1947', 'Invention du transistor' ),
		array( '1969', 'ARPANET, ancêtre d’Internet, et naissance d’Unix' ),
		array( '1971', 'Premier microprocesseur, l’Intel 4004, et premier courriel' ),
		array( '1981', 'IBM PC' ),
		array( '1989 – 1991', 'Naissance du Web, puis de Linux' ),
		array( '1993', 'DHCP, LDAP et Debian : trois briques de vos futurs serveurs' ),
		array( '2017', 'Architecture « Transformers », à la base des IA génératives' ),
		array( '2022', 'ChatGPT' ),
	);
	$lignes = '';
	foreach ( $dates as $d ) {
		$lignes .= '<tr><td style="padding:6px 12px 6px 0;white-space:nowrap;font-weight:bold;color:#2457ff;vertical-align:top">' . esc_html( $d[0] ) . '</td><td style="padding:6px 0;border-bottom:1px solid #e5e9f2">' . esc_html( $d[1] ) . '</td></tr>';
	}

	$corps = '<p>Bonjour,</p>'
		. '<p>Voici le premier article de la nouvelle rubrique <b>Culture</b> de ' . esc_html( $site ) . ' : l’histoire de l’informatique, racontée de bout en bout, des premières machines à calculer à l’intelligence artificielle.</p>'
		. ( $img ? '<p><img src="' . esc_url( $img ) . '" alt="Frise chronologique de l’histoire de l’informatique" style="max-width:100%;border-radius:10px"></p>' : '' )
		. '<h2 style="' . $h2 . '">À la une : quatre siècles en dix-neuf chapitres</h2>'
		. '<p>L’article suit les machines, les personnes, les réseaux, le Web, Linux, la sécurité et l’IA, avec une chronologie, des idées reçues à corriger et un quiz de révision. Il fait aussi le lien avec ce que vous manipulez en BTS SIO : réseaux, systèmes, annuaires, virtualisation et sécurité.</p>'
		. '<p style="margin:22px 0"><a href="' . esc_url( $url ) . '" style="' . $btn . '">Lire l’article</a></p>'
		. '<h2 style="' . $h2 . '">Onze dates à retenir</h2>'
		. '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:15px">' . $lignes . '</table>'
		. '<h2 style="' . $h2 . '">Une idée reçue à corriger</h2>'
		. '<p>« Le premier bug était une mite. » En septembre 1947, l’équipe de Grace Hopper colle bien une mite retrouvée dans un relais du Harvard Mark II dans son journal de bord, mais le mot « bug » désignait déjà un défaut technique depuis longtemps, notamment sous la plume de Thomas Edison dans les années 1870. D’autres idées reçues, comme celle du « premier ordinateur », sont expliquées dans l’article.</p>'
		. '<h2 style="' . $h2 . '">Une question ?</h2>'
		. '<p>Répondez à cet e-mail ou écrivez à <a href="mailto:' . esc_attr( $mail ) . '">' . esc_html( $mail ) . '</a>. Tous les articles de la rubrique sont ici : <a href="' . esc_url( mcienl_culture_rubrique_url() ) . '">Culture</a>.</p>'
		. '<p>Bonne lecture,<br>Serge Martins</p>';
	return array( 'sujet' => $sujet, 'corps' => $corps );
}

/** Carte en haut de la page Newsletter */
add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) || 'mcie-newsletter' !== sanitize_key( $_GET['page'] ?? '' ) ) { return; } // phpcs:ignore
	$art = mcienl_culture_article();
	$etat = $art
		? 'L’article est publié : <a href="' . esc_url( get_permalink( $art ) ) . '" target="_blank" rel="noopener">voir l’article</a>.'
		: 'L’article « Culture – L’histoire de l’informatique » n’est pas encore publié (thème INFRAMCIE 2.61.0 : il se publie au premier passage d’un administrateur dans le tableau de bord). La lettre renverra vers la rubrique Culture en attendant.';
	$deja = ( $art && get_post_meta( $art->ID, '_mcienl_annonce', true ) )
		? '<p class="description">L’annonce automatique de cet article est déjà partie le ' . esc_html( wp_date( 'd/m/Y H:i', (int) get_post_meta( $art->ID, '_mcienl_annonce', true ) ) ) . ' : la lettre ci-dessous la complète, vérifiez les destinataires pour éviter un doublon.</p>'
		: '';
	echo '<div class="notice notice-info"><p><b>Culture – L’histoire de l’informatique</b> : prépare la lettre pour relecture, destinée aux abonnés du thème « Culture ». Rien n’est envoyé tant que vous ne cliquez pas sur « Envoyer aux abonnés ». ' . $etat . '</p>' . $deja // phpcs:ignore
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0 0 10px">'
		. '<input type="hidden" name="action" value="mcienl_culture">' . wp_nonce_field( 'mcienl_culture', '_wpnonce', true, false )
		. '<button class="button button-primary">Préparer la lettre « Culture : l’histoire de l’informatique »</button></form></div>'; // phpcs:ignore
} );

add_action( 'admin_post_mcienl_culture', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé' ); }
	check_admin_referer( 'mcienl_culture' );
	$n = mcienl_culture_lettre();
	set_transient( 'mcienl_brouillon', array(
		'sujet'  => $n['sujet'],
		'corps'  => $n['corps'],
		'cibles' => isset( mcienl_sujets()['culture'] ) ? array( 'culture' ) : array(),
	), DAY_IN_SECONDS );
	wp_safe_redirect( mcienl_url( 'envoyer', array( 'msg' => 'ok' ) ) );
	exit;
} );

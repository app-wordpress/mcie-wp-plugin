<?php
/**
 * Plugin Name: MCIE Essai – consultation seule
 * Description: Comptes en essai gratuit de 15 jours (sans carte bleue) : consultation du site uniquement, boutons Télécharger grisés, aucun téléchargement (guides, fiches, PDF des articles, fichiers des portails, pièces jointes). Essai terminé ou compte désactivé : aucun accès. Ajoute aussi, sur la page de connexion, un lien vers l'assistance sans compte.
 * Version: 1.1.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Serge Martins – INFRAMCIE
 * License: GPL-2.0-or-later
 */
defined( 'ABSPATH' ) || exit;

define( 'MCIEEL_VERSION', '1.1.0' );
define( 'MCIEEL_MARQUEUR', 'MCIE Essai consultation seule' );

/** Extensions de fichiers considérées comme des « téléchargements » (les images restent affichées) */
function mcieel_extensions() {
	return (array) apply_filters( 'mcieel_extensions', array( 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'zip', 'rar', '7z', 'gz', 'tgz', 'tar', 'csv', 'txt', 'ps1', 'sh', 'bat', 'iso', 'ova', 'vmdk', 'pkt', 'xml', 'json', 'sql', 'mp4', 'mp3' ) );
}

/* ======================================================================
 * Statut du compte
 * ==================================================================== */

/**
 * 'plein'  : accès complet (administrateurs, comptes illimités, abonnement payé en cours) ;
 * 'essai'  : essai en cours → consultation seule ;
 * 'bloque' : essai terminé, abonnement expiré ou compte désactivé → aucun accès ;
 * ''       : visiteur non connecté.
 */
function mcieel_statut( $uid = 0 ) {
	$uid = $uid ? (int) $uid : get_current_user_id();
	if ( ! $uid ) { return ''; }
	if ( user_can( $uid, 'manage_options' ) ) { return 'plein'; }
	$u     = get_userdata( $uid );
	$login = $u ? strtolower( $u->user_login ) : '';
	$illimites = function_exists( 'mcie_abo_illimites' ) ? mcie_abo_illimites() : array( 'serge.martins' );
	if ( function_exists( 'mciera_illimites' ) ) { $illimites = array_merge( $illimites, mciera_illimites() ); }
	if ( '' !== $login && in_array( $login, array_map( 'strtolower', $illimites ), true ) ) { return 'plein'; }

	if ( get_user_meta( $uid, 'mciel_expire_desactive', true ) ) { return 'bloque'; }
	$exp = (int) get_user_meta( $uid, 'mciel_expire_le', true );
	if ( $exp && $exp < time() ) { return 'bloque'; }

	$a = function_exists( 'mcie_abo_get' ) ? mcie_abo_get( $uid ) : null;
	if ( $a && 'actif' === $a['statut'] && (int) $a['fin'] > time() ) { return 'plein'; }

	$essai = (int) get_user_meta( $uid, 'mciel_essai_fin', true );
	if ( $essai && $essai < time() ) { return 'bloque'; }
	return (string) apply_filters( 'mcieel_statut', 'essai', $uid );
}
function mcieel_est_essai( $uid = 0 ) { return 'essai' === mcieel_statut( $uid ); }

/** Lecture dans le site (lecteur PDF intégré, aperçu dans la page) : seule façon autorisée de voir un PDF pendant l'essai */
function mcieel_lecture_integree() {
	$dest = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) ) : '';
	return in_array( $dest, array( 'iframe', 'embed', 'object', 'frame' ), true );
}

function mcieel_refus( $titre, $texte ) {
	nocache_headers();
	status_header( 403 );
	$abo = function_exists( 'mcie_abo_url' ) ? mcie_abo_url() : home_url( '/' );
	wp_die(
		'<h1>' . esc_html( $titre ) . '</h1><p>' . esc_html( $texte ) . '</p><p><a class="button" href="' . esc_url( $abo ) . '">' . esc_html__( 'Voir les offres d\'abonnement', 'mcie-essai-lecture' ) . '</a> &nbsp; <a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Retour à l\'intranet', 'mcie-essai-lecture' ) . '</a></p>',
		esc_html( $titre ),
		array( 'response' => 403 )
	);
}
function mcieel_refus_essai() {
	mcieel_refus( __( 'Téléchargement réservé aux abonnés', 'mcie-essai-lecture' ), __( 'Pendant l\'essai gratuit de 15 jours, vous pouvez consulter tout le site, mais les documents ne peuvent pas être téléchargés. Abonnez-vous pour télécharger les guides, les fiches et les fichiers des portails.', 'mcie-essai-lecture' ) );
}

/* ======================================================================
 * Essai terminé / compte désactivé : aucun accès (connexion refusée)
 * ==================================================================== */

add_filter( 'authenticate', function ( $user ) {
	if ( $user instanceof WP_User && 'bloque' === mcieel_statut( $user->ID ) && mcieel_bloquer_connexion() ) {
		return new WP_Error( 'mcieel_bloque', __( '<strong>Accès fermé :</strong> votre essai gratuit est terminé ou votre compte est désactivé. Contactez l\'administrateur ou abonnez-vous pour retrouver l\'accès.', 'mcie-essai-lecture' ) );
	}
	return $user;
}, 200 );
/** Essai terminé / compte désactivé : connexion refusée (aucun accès, même à « Mon abonnement »). Filtre mcieel_bloquer_connexion → false pour rouvrir la seule page Abonnement. */
function mcieel_bloquer_connexion() { return (bool) apply_filters( 'mcieel_bloquer_connexion', true ); }

/* Session déjà ouverte au moment où l'essai se termine : déconnexion */
add_action( 'init', function () {
	if ( is_user_logged_in() && mcieel_bloquer_connexion() && 'bloque' === mcieel_statut() && ! wp_doing_ajax() && ! wp_doing_cron() ) {
		wp_logout();
		wp_safe_redirect( add_query_arg( 'mcieel', 'ferme', wp_login_url() ) );
		exit;
	}
}, 2 );
add_filter( 'login_message', function ( $m ) {
	if ( isset( $_GET['mcieel'] ) && 'ferme' === $_GET['mcieel'] ) { // phpcs:ignore
		$m .= '<div id="login_error" class="notice notice-error"><p>' . esc_html__( 'Accès fermé : votre essai gratuit est terminé ou votre compte est désactivé.', 'mcie-essai-lecture' ) . '</p></div>';
	}
	return $m;
} );

/* ======================================================================
 * Fichiers de la médiathèque (PDF des articles, guides, pièces jointes)
 * Le fichier .htaccess du dossier uploads fait passer les documents par index.php?mcieel_f=…
 * ==================================================================== */

add_action( 'init', function () {
	if ( ! isset( $_GET['mcieel_f'] ) ) { return; } // phpcs:ignore WordPress.Security.NonceVerification
	$rel = ltrim( str_replace( '\\', '/', (string) wp_unslash( $_GET['mcieel_f'] ) ), '/' ); // phpcs:ignore
	$up  = wp_get_upload_dir();
	$base = realpath( $up['basedir'] );
	if ( '' === $rel || false !== strpos( $rel, '..' ) || ! $base ) { status_header( 404 ); exit; }
	$path = realpath( $base . '/' . $rel );
	if ( ! $path || 0 !== strpos( $path, $base . DIRECTORY_SEPARATOR ) || ! is_file( $path ) ) { status_header( 404 ); exit; }

	if ( 'mcieel-test.txt' === $rel ) { header( 'X-MCIEEL: actif' ); header( 'Content-Type: text/plain' ); echo 'ok'; exit; }

	if ( ! is_user_logged_in() ) { wp_safe_redirect( wp_login_url( $up['baseurl'] . '/' . $rel ) ); exit; }
	$st  = mcieel_statut();
	$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
	if ( 'bloque' === $st ) { mcieel_refus( __( 'Accès fermé', 'mcie-essai-lecture' ), __( 'Votre essai gratuit est terminé ou votre compte est désactivé.', 'mcie-essai-lecture' ) ); }
	if ( 'essai' === $st && ! ( 'pdf' === $ext && mcieel_lecture_integree() ) ) { mcieel_refus_essai(); }

	$ft   = wp_check_filetype( $path );
	$mime = $ft['type'] ? $ft['type'] : 'application/octet-stream';
	nocache_headers();
	header( 'Content-Type: ' . $mime );
	header( 'Content-Length: ' . filesize( $path ) );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: private, no-store' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	$inline = in_array( $ext, array( 'pdf', 'txt', 'mp4', 'mp3' ), true );
	header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . basename( $path ) . '"' );
	if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 0 ); } // phpcs:ignore
	while ( ob_get_level() ) { ob_end_clean(); }
	readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}, 1 );

/* ======================================================================
 * Fichiers des portails (/slam-fichiers/…, /bachelor-fichiers/…, /master-fichiers/…, servis par le thème) : même règle
 * Passe avant le thème (priorité 2). 1.1.0 : portails Bachelor et Master.
 * ==================================================================== */

add_action( 'template_redirect', function () {
	$dir = ''; $f = '';
	foreach ( array( 'mcie_slam' => 'mcie_slam_f', 'mcie_bach' => 'mcie_bach_f', 'mcie_master' => 'mcie_master_f' ) as $pre => $fv ) {
		$d = (string) get_query_var( $pre . '_dir' );
		if ( '' !== $d ) { $dir = $d; $f = (string) get_query_var( $fv ); break; }
	}
	if ( '' === $dir || ! is_user_logged_in() ) { return; }
	$st = mcieel_statut();
	if ( 'bloque' === $st ) { mcieel_refus( __( 'Accès fermé', 'mcie-essai-lecture' ), __( 'Votre essai gratuit est terminé ou votre compte est désactivé.', 'mcie-essai-lecture' ) ); }
	if ( 'essai' !== $st ) { return; }
	$ext = strtolower( pathinfo( $f, PATHINFO_EXTENSION ) );
	if ( in_array( $ext, array( 'html', 'htm', 'css', 'js', 'png', 'svg', 'jpg', 'jpeg', 'gif', 'webp', 'txt', 'json' ), true ) ) { return; } /* pages et textes du portail : consultation */
	if ( 'pdf' === $ext && mcieel_lecture_integree() ) { return; } /* énoncé lu dans le lecteur du site */
	mcieel_refus_essai();
}, 1 );

/* ======================================================================
 * Pages du site pendant l'essai : boutons « Télécharger » retirés,
 * barre d'outils du lecteur PDF masquée, bandeau d'information.
 * ==================================================================== */

add_filter( 'body_class', function ( $c ) { if ( mcieel_est_essai() ) { $c[] = 'mcie-essai-lecture'; } return $c; } );

add_action( 'wp_head', function () {
	if ( ! mcieel_est_essai() ) { return; }
	echo '<style id="mcieel-css">.mcie-essai-lecture a[download],.mcie-essai-lecture .wp-block-file__button,.mcie-essai-lecture .mcieel-masque,.mcieel-grise{opacity:.45!important;filter:grayscale(1)!important;cursor:not-allowed!important;pointer-events:auto!important}.mcieel-bandeau{position:relative;z-index:50;margin:0;padding:.55em 1em;background:#fff7e6;color:#5c3b00;border-bottom:1px solid #f0d49b;font-size:.92em;text-align:center}.mcieel-bandeau a{color:#8a4b00;font-weight:600}</style>' . "\n";
}, 99 );

add_action( 'wp_body_open', function () {
	if ( ! mcieel_est_essai() ) { return; }
	$fin = (int) get_user_meta( get_current_user_id(), 'mciel_essai_fin', true );
	$abo = function_exists( 'mcie_abo_url' ) ? mcie_abo_url() : home_url( '/' );
	echo '<p class="mcieel-bandeau" role="note">' . esc_html__( 'Essai gratuit (sans carte bleue) : tout le site se consulte, mais le téléchargement des PDF et des documents est bloqué ; les boutons « Télécharger » sont grisés et seront débloqués dès que votre offre sera validée.', 'mcie-essai-lecture' ) . ( $fin ? ' ' . esc_html( sprintf( __( 'Fin de l\'essai le %s.', 'mcie-essai-lecture' ), wp_date( 'd/m/Y', $fin ) ) ) : '' ) . ' <a href="' . esc_url( $abo ) . '">' . esc_html__( 'S\'abonner', 'mcie-essai-lecture' ) . '</a></p>';
} );

add_action( 'wp_footer', function () {
	if ( ! mcieel_est_essai() ) { return; }
	$ext = implode( '|', array_map( 'preg_quote', mcieel_extensions() ) );
	?>
<script id="mcieel-js">
(function () {
	var RE = new RegExp('\\.(<?php echo esc_js( $ext ); ?>)(\\?|#|$)', 'i'), PDF = /\.pdf(\?|#|$)/i;
	var MSG = <?php echo wp_json_encode( __( 'Téléchargement réservé aux abonnés : pendant l\'essai gratuit, les documents se consultent dans le site.', 'mcie-essai-lecture' ) ); ?>;
	function sansBarre(u) { if (!PDF.test(u) || /toolbar=0/.test(u)) return u; return u + (u.indexOf('#') === -1 ? '#toolbar=0&navpanes=0' : '&toolbar=0&navpanes=0'); }
	function traiter(doc) {
		try {
			doc.querySelectorAll('a[download], .wp-block-file__button, a.mcieel-grise').forEach(function (a) { a.classList.add('mcieel-grise'); a.removeAttribute('download'); a.setAttribute('aria-disabled', 'true'); a.setAttribute('title', MSG); });
			doc.querySelectorAll('iframe[src], embed[src]').forEach(function (f) { var s = f.getAttribute('src'); var n = sansBarre(s); if (n !== s) f.setAttribute('src', n); });
			doc.querySelectorAll('object[data]').forEach(function (o) { var s = o.getAttribute('data'); var n = sansBarre(s); if (n !== s) { o.setAttribute('data', n); } });
			if (doc !== document && !doc.getElementById('mcieel-css-f')) { var st = doc.createElement('style'); st.id = 'mcieel-css-f'; st.textContent = 'a[download],.mcieel-grise{opacity:.45!important;filter:grayscale(1)!important;cursor:not-allowed!important}'; (doc.head || doc.documentElement).appendChild(st); }
		} catch (e) {}
	}
	function bloquerClic(doc) {
		try {
			doc.addEventListener('click', function (e) {
				var a = e.target.closest && e.target.closest('a[href]');
				if (!a) return;
				if (a.classList.contains('mcieel-grise')) { e.preventDefault(); e.stopPropagation(); alert(MSG); return; } /* 1.1.0 : bouton Télécharger grisé */
				if (a.hasAttribute('data-pdf-popup') || a.closest('.wp-block-file') ) return; /* lecteur du site */
				if (RE.test(a.href) && !PDF.test(a.href)) { e.preventDefault(); e.stopPropagation(); alert(MSG); }
			}, true);
			doc.addEventListener('contextmenu', function (e) { var a = e.target.closest && e.target.closest('a[href]'); if (a && RE.test(a.href)) e.preventDefault(); }, true);
		} catch (e) {}
	}
	function cadres() { document.querySelectorAll('iframe').forEach(function (f) { if (f.dataset.mcieel) return; f.dataset.mcieel = '1'; f.addEventListener('load', function () { try { traiter(f.contentDocument); bloquerClic(f.contentDocument); new MutationObserver(function () { traiter(f.contentDocument); }).observe(f.contentDocument.documentElement, { childList: true, subtree: true }); } catch (e) {} }); try { if (f.contentDocument && f.contentDocument.readyState === 'complete') { traiter(f.contentDocument); bloquerClic(f.contentDocument); } } catch (e) {} }); }
	traiter(document); bloquerClic(document); cadres();
	new MutationObserver(function () { traiter(document); cadres(); }).observe(document.documentElement, { childList: true, subtree: true });
})();
</script>
	<?php
}, 99 );

/* ======================================================================
 * Page de connexion : lien vers l'assistance sans compte
 * ==================================================================== */

add_action( 'login_footer', function () {
	$url = function_exists( 'mciea_page_url' ) ? mciea_page_url( array( 'vue' => 'nouveau' ) ) : home_url( '/assistance/' );
	echo '<p style="text-align:center;margin:12px auto 24px;max-width:320px;font-size:13px"><a href="' . esc_url( $url ) . '">' . esc_html__( 'Besoin d\'aide sans compte ? Ouvrir une demande d\'assistance', 'mcie-essai-lecture' ) . '</a></p>';
} );

/* ======================================================================
 * .htaccess du dossier uploads (Apache / LiteSpeed)
 * ==================================================================== */

function mcieel_htaccess_regles() {
	$index = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ) . '/index.php';
	$ext   = implode( '|', array_map( 'preg_quote', mcieel_extensions() ) );
	return array(
		'<IfModule mod_rewrite.c>',
		'RewriteEngine On',
		'RewriteCond %{REQUEST_FILENAME} -f',
		'RewriteRule ^(.+\.(?:' . $ext . '))$ ' . $index . '?mcieel_f=$1 [L,QSA,NC]',
		'</IfModule>',
	);
}
function mcieel_htaccess_ecrire( $actif = true ) {
	if ( ! function_exists( 'insert_with_markers' ) ) { require_once ABSPATH . 'wp-admin/includes/misc.php'; }
	$up = wp_get_upload_dir();
	$f  = trailingslashit( $up['basedir'] ) . '.htaccess';
	if ( $actif ) {
		/* nos règles avant celles déjà présentes */
		$avant = file_exists( $f ) ? (string) file_get_contents( $f ) : ''; // phpcs:ignore
		$avant = preg_replace( '/# BEGIN ' . preg_quote( MCIEEL_MARQUEUR, '/' ) . '.*?# END ' . preg_quote( MCIEEL_MARQUEUR, '/' ) . "\s*/s", '', $avant );
		$bloc  = '# BEGIN ' . MCIEEL_MARQUEUR . "\n" . implode( "\n", mcieel_htaccess_regles() ) . "\n# END " . MCIEEL_MARQUEUR . "\n";
		@file_put_contents( $f, $bloc . $avant ); // phpcs:ignore
		@file_put_contents( trailingslashit( $up['basedir'] ) . 'mcieel-test.txt', 'test' ); // phpcs:ignore
	} else {
		insert_with_markers( $f, MCIEEL_MARQUEUR, array() );
		@unlink( trailingslashit( $up['basedir'] ) . 'mcieel-test.txt' ); // phpcs:ignore
	}
	delete_transient( 'mcieel_test' );
}
register_activation_hook( __FILE__, function () { mcieel_htaccess_ecrire( true ); } );
register_deactivation_hook( __FILE__, function () { mcieel_htaccess_ecrire( false ); } );

/** Le contrôle des fichiers est-il effectif ? (test d'un fichier de la médiathèque, mis en cache 1 h) */
function mcieel_test() {
	$t = get_transient( 'mcieel_test' );
	if ( false !== $t ) { return $t; }
	$up = wp_get_upload_dir();
	$r  = wp_remote_head( $up['baseurl'] . '/mcieel-test.txt', array( 'timeout' => 8, 'redirection' => 0, 'sslverify' => false ) );
	$t  = ( ! is_wp_error( $r ) && 'actif' === wp_remote_retrieve_header( $r, 'x-mcieel' ) ) ? 'ok' : 'ko';
	set_transient( 'mcieel_test', $t, HOUR_IN_SECONDS );
	return $t;
}

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$s = get_current_screen();
	if ( ! $s || 'plugins' !== $s->id ) { return; }
	if ( 'ok' === mcieel_test() ) {
		echo '<div class="notice notice-success"><p><b>MCIE Essai – consultation seule :</b> les documents de la médiathèque passent bien par le contrôle (essai = consultation seule).</p></div>';
	} else {
		echo '<div class="notice notice-warning"><p><b>MCIE Essai – consultation seule :</b> le contrôle des documents de la médiathèque ne répond pas. Le serveur n\'applique peut-être pas le fichier .htaccess du dossier uploads (nginx, ou AllowOverride désactivé dans Web Station). Désactivez puis réactivez l\'extension ; si l\'alerte reste, il faut ajouter la règle dans la configuration du serveur.</p></div>';
	}
} );

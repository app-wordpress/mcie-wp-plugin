<?php
/**
 * Plugin Name:       MCIE Secours – redirection
 * Description:       À installer sur inframcie.fr. Quand le site ne peut plus s'afficher (erreur PHP fatale, base de données indisponible, maintenance prolongée), les visiteurs sont redirigés vers le site de secours inframcie.assistance.fr. Fournit aussi la configuration du proxy inverse du Synology (erreurs 502, 503, 504) et la marche à suivre pour la bascule DNS quand le NAS entier est arrêté.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            INFRAMCIE
 * License:           GPLv2 or later
 * Text Domain:       mcie-secours-redirection
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
define( 'MCIESR_VERSION', '1.0.1' );
define( 'MCIESR_MARQUE', 'MCIE-SECOURS-REDIRECTION' );

function mciesr_url() {
	$u = (string) get_option( 'mciesr_url', 'https://inframcie.assistance.fr/' );
	return esc_url_raw( $u ) ? trailingslashit( esc_url_raw( $u ) ) : 'https://inframcie.assistance.fr/';
}

/** Fichiers « drop-in » de WordPress (wp-content) : ils fonctionnent même quand le thème ou les extensions ne se chargent plus. */
function mciesr_dropins() {
	$u = mciesr_url();
	$redir = function ( $raison, $code ) use ( $u ) {
		$cible = $u . '?depuis=inframcie&raison=' . $raison;
		return "<?php\n/* " . MCIESR_MARQUE . " : fichier écrit par l'extension MCIE Secours – redirection. Ne pas modifier : il est réécrit à chaque enregistrement des réglages. */\n"
			. "\$mciesr_cible = " . var_export( $cible, true ) . ";\n"
			. "\$mciesr_uri = isset( \$_SERVER['REQUEST_URI'] ) ? (string) \$_SERVER['REQUEST_URI'] : '';\n"
			. "\$mciesr_admin = ( false !== strpos( \$mciesr_uri, '/wp-admin' ) || false !== strpos( \$mciesr_uri, 'wp-login' ) || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) );\n"
			. "if ( ! headers_sent() ) { header( 'Content-Type: text/html; charset=utf-8' ); header( 'Cache-Control: no-store' ); header( 'Retry-After: 300' ); }\n"
			. "if ( \$mciesr_admin ) {\n\tif ( ! headers_sent() ) { http_response_code( " . (int) $code . " ); }\n\techo '<!DOCTYPE html><meta charset=\"utf-8\"><title>INFRAMCIE – incident</title><body style=\"font:16px system-ui;max-width:640px;margin:60px auto;padding:0 20px\"><h1>Incident technique</h1><p>Le site rencontre une erreur (" . $raison . "). Les visiteurs sont redirigés vers le site de secours.</p><p>Administrateurs : consultez l\\'e-mail « mode de récupération » de WordPress et le journal d\\'erreurs PHP de Web Station.</p><p><a href=\"' . htmlspecialchars( \$mciesr_cible ) . '\">Voir le site de secours</a></p></body>';\n\texit;\n}\n"
			. "if ( ! headers_sent() ) { header( 'Location: ' . \$mciesr_cible, true, 302 ); }\n"
			. "echo '<!DOCTYPE html><meta charset=\"utf-8\"><meta http-equiv=\"refresh\" content=\"0;url=' . htmlspecialchars( \$mciesr_cible ) . '\"><title>INFRAMCIE</title><p style=\"font:16px system-ui;margin:40px\">inframcie.fr est momentanément inaccessible. <a href=\"' . htmlspecialchars( \$mciesr_cible ) . '\">Accéder au site d\\'assistance</a>.</p>';\n"
			. "exit;\n";
	};
	$cible_m = $u . '?depuis=inframcie&raison=maintenance';
	$maint = "<?php\n/* " . MCIESR_MARQUE . " : page de maintenance. Mise à jour courte : la page se recharge toute seule ; au-delà d'une minute, le visiteur est envoyé vers le site de secours. */\n"
		. "if ( ! headers_sent() ) { http_response_code( 503 ); header( 'Content-Type: text/html; charset=utf-8' ); header( 'Retry-After: 120' ); header( 'Cache-Control: no-store' ); }\n"
		. "\$mciesr_cible = " . var_export( $cible_m, true ) . ";\n"
		. "?><!DOCTYPE html><html lang=\"fr\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>INFRAMCIE – maintenance</title>"
		. "<style>body{font:16px/1.5 system-ui,sans-serif;background:#f5f7fb;color:#0e1726;display:grid;place-items:center;min-height:100vh;margin:0}main{max-width:560px;padding:32px;background:#fff;border:1px solid #dde3ee;border-radius:16px}a{color:#2457ff}@media (prefers-color-scheme:dark){body{background:#0a111b;color:#e8eefb}main{background:#111b2a;border-color:#22324b}a{color:#7aa2ff}}</style></head>"
		. "<body><main><h1>Maintenance en cours</h1><p>inframcie.fr est mis à jour. Cette page se recharge toute seule dans quelques secondes.</p><p>Si la maintenance se prolonge, vous serez dirigé vers le <a href=\"<?php echo htmlspecialchars( \$mciesr_cible ); ?>\">site d'assistance</a>.</p></main>"
		. "<script>var n=0;try{n=+sessionStorage.getItem('mciesr_m')||0;sessionStorage.setItem('mciesr_m',n+1);}catch(e){}if(n>=6){location.href=<?php echo json_encode( \$mciesr_cible ); ?>;}else{setTimeout(function(){location.reload();},10000);}</script></body></html>\n";
	return array(
		'php-error.php'   => $redir( 'erreur', 500 ),
		'db-error.php'    => $redir( 'base', 503 ),
		'maintenance.php' => $maint,
	);
}

/** Écrit les drop-ins (sans écraser un fichier qui ne vient pas de l'extension, sauvegardé en .avant-secours). */
function mciesr_ecrire() {
	$res = array();
	foreach ( mciesr_dropins() as $nom => $code ) {
		$f = WP_CONTENT_DIR . '/' . $nom;
		if ( file_exists( $f ) && false === strpos( (string) file_get_contents( $f ), MCIESR_MARQUE ) ) { // phpcs:ignore
			if ( ! file_exists( $f . '.avant-secours' ) ) { @copy( $f, $f . '.avant-secours' ); } // phpcs:ignore
		}
		$res[ $nom ] = false !== @file_put_contents( $f, $code ); // phpcs:ignore
	}
	update_option( 'mciesr_etat', $res, false );
	return $res;
}
function mciesr_retirer() {
	foreach ( array_keys( mciesr_dropins() ) as $nom ) {
		$f = WP_CONTENT_DIR . '/' . $nom;
		if ( file_exists( $f ) && false !== strpos( (string) file_get_contents( $f ), MCIESR_MARQUE ) ) { // phpcs:ignore
			@unlink( $f ); // phpcs:ignore
			if ( file_exists( $f . '.avant-secours' ) ) { @rename( $f . '.avant-secours', $f ); } // phpcs:ignore
		}
	}
}
register_activation_hook( __FILE__, 'mciesr_ecrire' );
register_deactivation_hook( __FILE__, 'mciesr_retirer' );

/* Après une mise à jour de l'extension : drop-ins réécrits */
add_action( 'admin_init', function () {
	if ( get_option( 'mciesr_version' ) !== MCIESR_VERSION ) {
		/* 1.0.1 : nouvelle adresse du site de secours */
		if ( false !== strpos( (string) get_option( 'mciesr_url', '' ), 'infamcieassistance' ) ) { update_option( 'mciesr_url', 'https://inframcie.assistance.fr/' ); }
		mciesr_ecrire(); update_option( 'mciesr_version', MCIESR_VERSION, false ); }
} );

/** Configuration à coller dans le proxy inverse / nginx du Synology. */
function mciesr_nginx() {
	$u = mciesr_url();
	return "# inframcie.fr : si WordPress (PHP-FPM) ne répond plus, envoi vers le site de secours\n"
		. "proxy_intercept_errors on;\nfastcgi_intercept_errors on;\n"
		. "error_page 502 503 504 = @mcie_secours;\n"
		. "location @mcie_secours {\n    return 302 {$u}?depuis=inframcie&raison=serveur;\n}\n";
}

add_action( 'admin_menu', function () {
	add_options_page( 'Site de secours', 'Site de secours', 'manage_options', 'mcie-secours', 'mciesr_page' );
} );

function mciesr_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	if ( isset( $_POST['mciesr_ok'] ) && check_admin_referer( 'mciesr' ) ) {
		$u = esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) );
		if ( $u && 0 === strpos( $u, 'https://' ) ) { update_option( 'mciesr_url', trailingslashit( $u ) ); }
		mciesr_ecrire();
		echo '<div class="notice notice-success"><p>Réglages enregistrés, fichiers de redirection réécrits.</p></div>';
	}
	$test = '';
	if ( isset( $_POST['mciesr_test'] ) && check_admin_referer( 'mciesr' ) ) {
		$r = wp_remote_get( mciesr_url(), array( 'timeout' => 8 ) );
		$test = is_wp_error( $r ) ? 'Le site de secours ne répond pas : ' . $r->get_error_message() : 'Le site de secours répond (code ' . wp_remote_retrieve_response_code( $r ) . ').';
	}
	$etat = (array) get_option( 'mciesr_etat', array() );
	echo '<div class="wrap"><h1>Site de secours</h1>';
	if ( $test ) { echo '<div class="notice notice-info"><p>' . esc_html( $test ) . '</p></div>'; }
	echo '<form method="post">';
	wp_nonce_field( 'mciesr' );
	echo '<table class="form-table"><tr><th>Adresse du site de secours</th><td><input type="url" name="url" class="regular-text" value="' . esc_attr( mciesr_url() ) . '"> <button class="button button-primary" name="mciesr_ok" value="1">Enregistrer</button> <button class="button" name="mciesr_test" value="1">Tester le site de secours</button></td></tr></table></form>';

	echo '<h2>1. Erreurs de WordPress (automatique)</h2><p>Ces fichiers de <code>wp-content</code> redirigent les visiteurs même quand le thème ou les extensions ne se chargent plus. Les pages d\'administration et de connexion ne sont pas redirigées.</p><ul>';
	$lib = array( 'php-error.php' => 'erreur PHP fatale', 'db-error.php' => 'base de données indisponible', 'maintenance.php' => 'maintenance : rechargement automatique, puis site de secours après environ une minute' );
	foreach ( $lib as $nom => $l ) {
		$f  = WP_CONTENT_DIR . '/' . $nom;
		$ok = file_exists( $f ) && false !== strpos( (string) file_get_contents( $f ), MCIESR_MARQUE ); // phpcs:ignore
		echo '<li>' . ( $ok ? '✅' : '❌' ) . ' <code>' . esc_html( $nom ) . '</code> : ' . esc_html( $l ) . ( $ok ? '' : ' · <b>non installé</b> (le groupe http doit pouvoir écrire dans wp-content)' ) . '</li>';
	}
	echo '</ul>';

	echo '<h2>2. Serveur web qui ne répond plus (Synology, à faire une fois)</h2><p>Quand PHP est arrêté ou saturé, WordPress ne peut rien afficher : c\'est le serveur web du NAS qui doit rediriger. Dans DSM, ajoutez ces lignes à la configuration nginx du site inframcie.fr (fichier personnalisé de Web Station, ou <code>/usr/local/etc/nginx/conf.d/&lt;id du site&gt;/user.conf</code>), puis rechargez nginx :</p>';
	echo '<textarea readonly rows="8" cols="90" style="font-family:monospace" onclick="this.select()">' . esc_textarea( mciesr_nginx() ) . '</textarea>';

	echo '<h2>3. NAS ou connexion internet arrêtés (bascule DNS)</h2><p>Si le NAS, la box ou la connexion sont coupés, plus rien ne répond chez vous : aucune redirection n\'est possible depuis le NAS. Il faut donc :</p><ol>';
	echo '<li>Héberger <b>inframcie.assistance.fr</b> ailleurs que sur le NAS (hébergement mutualisé chez un hébergeur), avec le thème « INFRAMCIE Assistance » et l\'extension « MCIE Assistance de secours ».</li>';
	echo '<li>Confier le DNS d\'inframcie.fr à un service qui sait basculer automatiquement (« failover ») : il vérifie le site toutes les minutes et, s\'il ne répond plus, renvoie inframcie.fr vers le site de secours, puis revient quand le NAS répond. À défaut, une surveillance externe vous alerte et vous basculez l\'enregistrement DNS à la main (durée de vie TTL de 300 s conseillée).</li>';
	echo '<li>Garder la messagerie d\'inframcie.fr hors du NAS, ou au moins l\'adresse de secours contact@exemple.fr, pour recevoir les demandes pendant une panne.</li></ol>';
	echo '<p>URL de test (à ouvrir pour voir ce que voit un visiteur) : <a href="' . esc_url( mciesr_url() . '?depuis=inframcie&raison=erreur' ) . '" target="_blank" rel="noopener">' . esc_html( mciesr_url() . '?depuis=inframcie&raison=erreur' ) . '</a></p></div>';
}

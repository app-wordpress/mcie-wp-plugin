<?php
/**
 * Connexion automatique aux applications Synology (DSM) avec le compte WordPress lié au LDAP.
 *
 * Principe (le mot de passe n'est jamais enregistré, ni sur le site ni dans la base) :
 *  1. sur le formulaire de connexion du site, au moment de l'envoi, le mot de passe saisi est gardé
 *     quelques secondes dans la mémoire de l'onglet (sessionStorage) ;
 *  2. sur la première page affichée après la connexion, le navigateur ouvre la session DSM
 *     (API SYNO.API.Auth du NAS, identifiant LDAP du compte) puis efface aussitôt le mot de passe ;
 *  3. la session DSM vaut pour toutes les applications (Contact, Calendar, Chat, Drive, Audio, File Station) :
 *     le cookie de session du NAS est commun à tous ses ports ;
 *  4. à la déconnexion du site, la session DSM est fermée aussi.
 * La connexion DSM est faite par le navigateur de l'utilisateur (même adresse IP que lui) : aucun réglage
 * de sécurité de DSM n'est à assouplir. Comptes avec double authentification DSM : non pris en charge.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciel_sso( $k = null ) {
	$def = array( 'actif' => 1, 'url' => '', 'format' => '{uid}', 'deconnexion' => 1, 'admins' => 0 );
	$o   = wp_parse_args( (array) get_option( 'mciel_dsm_sso', array() ), $def );
	return null === $k ? $o : ( $o[ $k ] ?? null );
}

/** Adresse du NAS pour l'API (réglage, sinon la première application Synology de la liste) */
function mciel_sso_base() {
	$u = trim( (string) mciel_sso( 'url' ) );
	if ( '' === $u && function_exists( 'mcie_apps_list' ) ) {
		foreach ( mcie_apps_list() as $a ) {
			if ( ! empty( $a['external'] ) && preg_match( '#^https://#i', (string) $a['url'] ) ) { $u = $a['url']; break; }
		}
	}
	$p = wp_parse_url( $u );
	if ( empty( $p['host'] ) ) { return ''; }
	return 'https://' . $p['host'] . ( ! empty( $p['port'] ) ? ':' . (int) $p['port'] : '' );
}

/** Nom du compte DSM du compte WordPress (ou '' si le compte n'est pas lié au LDAP) */
function mciel_sso_compte( $user_id ) {
	$ids = function_exists( 'mciel_wp_ldap_ids' ) ? mciel_wp_ldap_ids( $user_id ) : null;
	if ( ! $ids ) { return ''; }
	return str_replace( '{uid}', $ids[0], (string) mciel_sso( 'format' ) ?: '{uid}' );
}

/**
 * Comptes exclus de la connexion automatique : les administrateurs de DSM et du site.
 * Raison : la connexion automatique remplace la session DSM « webui » ouverte dans un autre onglet ;
 * DSM perd alors son jeton de sécurité (SynoToken) et chaque modification (groupes, LDAP Server,
 * Panneau de configuration) affiche « Veuillez vous reconnecter ». Les administrateurs se connectent
 * donc eux-mêmes à DSM, et la déconnexion du site ne ferme plus leur session DSM.
 */
function mciel_sso_exclu( $user_id ) {
	$u = get_userdata( (int) $user_id );
	if ( ! $u ) { return true; }
	if ( mciel_sso( 'admins' ) ) { return false; }
	if ( user_can( $u, 'manage_options' ) || user_can( $u, 'promote_users' ) ) { return true; }
	if ( function_exists( 'mciel_est_admin_complet' ) && mciel_est_admin_complet( $u ) ) { return true; }
	$cns = array_map( 'strtolower', (array) get_user_meta( $u->ID, 'mciel_cns', true ) );
	return (bool) array_intersect( array( 'administrators', 'administrateurs', 'admin', 'admins-wordpress', 'support-n2', 'support-n3', 'support-n3-systeme', 'support-n3-wordpress' ), $cns );
}

/* Déconnexion du site : la page suivante ferme aussi la session DSM (sauf administrateurs) */
add_action( 'wp_logout', function ( $uid = 0 ) {
	if ( $uid && mciel_sso_exclu( $uid ) ) { return; }
	if ( mciel_sso( 'actif' ) && mciel_sso( 'deconnexion' ) ) {
		setcookie( 'mciel_dsm_out', '1', array( 'expires' => time() + 120, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'samesite' => 'Lax' ) );
	}
} );

function mciel_sso_script() {
	if ( ! mciel_sso( 'actif' ) ) { return; }
	$base = mciel_sso_base();
	if ( '' === $base ) { return; }
	$compte = is_user_logged_in() && ! mciel_sso_exclu( get_current_user_id() ) ? mciel_sso_compte( get_current_user_id() ) : '';
	$cfg    = array( 'api' => $base . '/webapi/entry.cgi', 'compte' => $compte, 'connecte' => is_user_logged_in() ? 1 : 0 );
	?>
<script id="mciel-dsm-sso">
(function () {
	var C = <?php echo wp_json_encode( $cfg ); ?>, K = 'mciel_dsm', S;
	try { S = window.sessionStorage; } catch (e) { return; }
	function envoyer(params) {
		try { return fetch(C.api, { method: 'POST', mode: 'no-cors', credentials: 'include', keepalive: true, body: new URLSearchParams(params) }); } catch (e) { return null; }
	}
	/* Déconnexion du site → fermeture de la session DSM */
	if (document.cookie.indexOf('mciel_dsm_out=1') !== -1) {
		document.cookie = 'mciel_dsm_out=; Max-Age=0; path=/';
		envoyer({ api: 'SYNO.API.Auth', version: '6', method: 'logout', session: 'webui' });
	}
	var v = null; try { v = JSON.parse(S.getItem(K) || 'null'); } catch (e) {}
	S.removeItem(K); /* le mot de passe ne reste jamais en mémoire plus longtemps */
	if (C.connecte && v && v.p && C.compte && (Date.now() - (v.t || 0)) < 120000) {
		envoyer({ api: 'SYNO.API.Auth', version: '6', method: 'login', account: C.compte, passwd: v.p, session: 'webui', format: 'cookie' });
	}
	if (!C.connecte) {
		/* Formulaires de connexion du site (wp-login.php, page de connexion du thème) */
		document.addEventListener('submit', function (e) {
			var f = e.target, p = f && f.querySelector && f.querySelector('input[name="pwd"], input[type="password"][name="password"]');
			if (!p || !p.value || !f.querySelector('input[name="log"], input[name="username"], input[name="user_login"]')) { return; }
			try { S.setItem(K, JSON.stringify({ p: p.value, t: Date.now() })); } catch (err) {}
		}, true);
	}
})();
</script>
	<?php
}
add_action( 'login_footer', 'mciel_sso_script', 50 );
add_action( 'wp_footer', 'mciel_sso_script', 50 );
add_action( 'admin_footer', 'mciel_sso_script', 50 );

/* Réglages (onglet « Serveurs LDAP » de la page Comptes et applications) */
function mciel_sso_post() {
	$o = array(
		'actif'       => empty( $_POST['sso_actif'] ) ? 0 : 1,
		'deconnexion' => empty( $_POST['sso_deco'] ) ? 0 : 1,
		'admins'      => empty( $_POST['sso_admins'] ) ? 0 : 1,
		'url'         => esc_url_raw( trim( wp_unslash( $_POST['sso_url'] ?? '' ) ) ), // phpcs:ignore
		'format'      => sanitize_text_field( wp_unslash( $_POST['sso_format'] ?? '{uid}' ) ) ?: '{uid}', // phpcs:ignore
	);
	if ( false === strpos( $o['format'], '{uid}' ) ) { $o['format'] = '{uid}'; }
	update_option( 'mciel_dsm_sso', $o, false );
	mciel_comptes_back( array( 'onglet' => 'serveurs' ), 'Connexion automatique aux applications Synology : réglages enregistrés.' );
}

function mciel_sso_panel( $form ) {
	$o = mciel_sso();
	$u = wp_get_current_user();
	?>
	<form method="post" class="panel mciel-sso"><?php $form( 'sso', '', 'serveurs' ); ?>
		<h2>Connexion automatique aux applications Synology</h2>
		<p class="muted">Quand un membre se connecte au site avec son compte lié au LDAP, il est aussi connecté à DSM : Contact, Calendar, Chat, Drive, Audio Station et File Station s'ouvrent sans redemander le mot de passe. La déconnexion du site ferme aussi la session DSM. Le mot de passe n'est jamais enregistré : le navigateur du membre ouvre lui-même la session DSM juste après sa connexion au site.</p>
		<p><label><input type="checkbox" name="sso_actif" value="1"<?php checked( $o['actif'] ); ?>> Activer la connexion automatique</label></p>
		<p><label><input type="checkbox" name="sso_deco" value="1"<?php checked( $o['deconnexion'] ); ?>> Se déconnecter aussi de DSM quand on se déconnecte du site</label></p>
		<p><label><input type="checkbox" name="sso_admins" value="1"<?php checked( ! empty( $o['admins'] ) ); ?>> Appliquer aussi aux administrateurs (DSM, site, niveaux 2 et 3)</label><br><small class="muted">Décoché (conseillé) : les administrateurs se connectent eux-mêmes à DSM. Sinon, la connexion au site remplace leur session DSM et DSM demande « reconnectez-vous » à chaque modification (groupes, LDAP Server, Panneau de configuration).</small></p>
		<p><label>Adresse du NAS (une application Synology) <input type="url" name="sso_url" value="<?php echo esc_attr( $o['url'] ); ?>" placeholder="<?php echo esc_attr( mciel_sso_base() ?: 'https://inframcie.fr:7444' ); ?>" style="min-width:22em"></label><br><small class="muted">Vide = la première application Synology de la liste (<?php echo esc_html( mciel_sso_base() ?: 'aucune' ); ?>). Une seule adresse suffit : la session vaut pour toutes les applications du NAS.</small></p>
		<p><label>Nom du compte DSM <input name="sso_format" value="<?php echo esc_attr( $o['format'] ); ?>" style="width:14em"></label><br><small class="muted"><code>{uid}</code> = identifiant LDAP (ex. <?php echo esc_html( mciel_sso_compte( $u->ID ) ?: 'smartins' ); ?>). Si DSM attend le nom avec le domaine LDAP, écrivez par ex. <code>{uid}@inframcie.fr</code> — c'est le nom tapé sur la page de connexion de DSM.</small></p>
		<p class="muted">Ne fonctionne pas pour les comptes DSM avec double authentification (code à 6 chiffres) ni pour les comptes du site non liés au LDAP. Les membres déjà connectés au site profitent de la connexion automatique à leur prochaine connexion.</p>
		<p><button class="btn primary">Enregistrer</button></p>
	</form>
	<?php
}

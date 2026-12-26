<?php
/**
 * 1.39.0 — Fournisseur d'identité OpenID Connect (SSO) pour les applications Synology.
 *
 * Le site inframcie.fr devient un serveur OpenID Connect : DSM (Panneau de configuration › Domaine/LDAP ›
 * Client SSO › OpenID Connect) lui demande « qui est cet utilisateur ? ». Si la personne est connectée
 * à inframcie.fr, le site répond aussitôt avec son identifiant LDAP et DSM ouvre la session :
 * Drive, Calendar, Contacts, Chat, Audio Station, File Station… sans ressaisir de mot de passe.
 *
 *  - Aucun mot de passe n'est transmis ni enregistré : DSM ne reçoit qu'un jeton signé (RS256).
 *  - Pas connecté au site : la page de connexion d'inframcie.fr s'affiche, puis retour automatique dans DSM.
 *  - Comptes : uniquement les comptes du site liés au LDAP (identifiant LDAP = compte DSM).
 *  - Adresses : découverte https://inframcie.fr/.well-known/openid-configuration
 *    (repli : https://inframcie.fr/?mciel_oidc=configuration), autorisation /oidc/authorize,
 *    jeton /oidc/token, profil /oidc/userinfo, clés /oidc/jwks.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciel_oidc( $k = null ) {
	$def = array( 'actif' => 0, 'client_id' => 'synology-dsm', 'secret' => '', 'redirects' => '', 'claim' => 'preferred_username' );
	$o   = wp_parse_args( (array) get_option( 'mciel_oidc', array() ), $def );
	if ( '' === $o['secret'] ) { $o['secret'] = wp_generate_password( 48, false, false ); update_option( 'mciel_oidc', $o, false ); }
	return null === $k ? $o : ( $o[ $k ] ?? null );
}
function mciel_oidc_issuer() { return untrailingslashit( home_url() ); }
function mciel_oidc_url( $ep ) { return mciel_oidc_issuer() . '/oidc/' . $ep; }
function mciel_oidc_b64( $s ) { return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); }

/** Paire de clés RSA du site (créée une fois, clé privée hors chargement automatique) */
function mciel_oidc_cles() {
	$k = get_option( 'mciel_oidc_cles' );
	if ( is_array( $k ) && ! empty( $k['priv'] ) ) { return $k; }
	if ( ! function_exists( 'openssl_pkey_new' ) ) { return null; }
	$r = openssl_pkey_new( array( 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ) );
	if ( ! $r ) { return null; }
	openssl_pkey_export( $r, $priv );
	$d = openssl_pkey_get_details( $r );
	$k = array( 'priv' => $priv, 'n' => mciel_oidc_b64( $d['rsa']['n'] ), 'e' => mciel_oidc_b64( $d['rsa']['e'] ), 'kid' => substr( hash( 'sha256', $d['rsa']['n'] ), 0, 16 ) );
	update_option( 'mciel_oidc_cles', $k, false );
	return $k;
}
function mciel_oidc_jwt( $claims ) {
	$k = mciel_oidc_cles();
	if ( ! $k ) { return ''; }
	$h = mciel_oidc_b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT', 'kid' => $k['kid'] ) ) );
	$p = mciel_oidc_b64( wp_json_encode( $claims ) );
	openssl_sign( $h . '.' . $p, $sig, $k['priv'], OPENSSL_ALGO_SHA256 );
	return $h . '.' . $p . '.' . mciel_oidc_b64( $sig );
}

/** Identité transmise à DSM pour un compte du site */
function mciel_oidc_claims( $uid ) {
	$u = get_userdata( (int) $uid );
	if ( ! $u ) { return null; }
	$ldap = function_exists( 'mciel_wp_ldap_ids' ) ? mciel_wp_ldap_ids( $u->ID ) : null;
	$login = $ldap ? $ldap[0] : '';
	if ( '' === $login ) { return null; }
	return array( 'sub' => $login, 'preferred_username' => $login, 'uid' => $login, 'username' => $login, 'name' => $u->display_name, 'email' => $u->user_email, 'email_verified' => true );
}

/** Adresse de retour autorisée ? (liste des réglages ; vide = toute adresse https du même domaine) */
function mciel_oidc_redirect_ok( $r ) {
	$p = wp_parse_url( (string) $r );
	if ( empty( $p['scheme'] ) || 'https' !== strtolower( $p['scheme'] ) || empty( $p['host'] ) ) { return false; }
	$liste = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) mciel_oidc( 'redirects' ) ) ) );
	if ( ! $liste ) {
		$site = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return strtolower( $p['host'] ) === strtolower( $site ) || substr( strtolower( $p['host'] ), - strlen( '.' . $site ) ) === strtolower( '.' . $site );
	}
	foreach ( $liste as $ok ) { if ( 0 === strpos( $r, $ok ) ) { return true; } }
	return false;
}

function mciel_oidc_json( $data, $code = 200 ) {
	nocache_headers();
	status_header( $code );
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Access-Control-Allow-Origin: *' );
	echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	exit;
}
function mciel_oidc_erreur( $err, $desc, $code = 400 ) { mciel_oidc_json( array( 'error' => $err, 'error_description' => $desc ), $code ); }

/* Routage : les adresses sont lues directement (pas besoin de régénérer les permaliens) */
add_action( 'parse_request', function () {
	$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore
	$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$rel  = '/' . ltrim( substr( $path, strlen( rtrim( $base, '/' ) ) ), '/' );
	$q    = sanitize_key( $_GET['mciel_oidc'] ?? '' ); // phpcs:ignore
	$ep   = '';
	if ( '/.well-known/openid-configuration' === rtrim( $rel, '/' ) || 'configuration' === $q ) { $ep = 'configuration'; }
	elseif ( preg_match( '#^/oidc/(authorize|token|userinfo|jwks)/?$#', $rel, $m ) ) { $ep = $m[1]; }
	elseif ( in_array( $q, array( 'authorize', 'token', 'userinfo', 'jwks' ), true ) ) { $ep = $q; }
	if ( '' === $ep ) { return; }
	if ( ! mciel_oidc( 'actif' ) ) { mciel_oidc_erreur( 'temporarily_unavailable', 'Connexion SSO désactivée sur inframcie.fr.', 404 ); }
	call_user_func( 'mciel_oidc_ep_' . $ep );
}, 0 );

function mciel_oidc_ep_configuration() {
	$i = mciel_oidc_issuer();
	mciel_oidc_json( array(
		'issuer'                                => $i,
		'authorization_endpoint'                => mciel_oidc_url( 'authorize' ),
		'token_endpoint'                        => mciel_oidc_url( 'token' ),
		'userinfo_endpoint'                     => mciel_oidc_url( 'userinfo' ),
		'jwks_uri'                              => mciel_oidc_url( 'jwks' ),
		'response_types_supported'              => array( 'code' ),
		'grant_types_supported'                 => array( 'authorization_code' ),
		'subject_types_supported'               => array( 'public' ),
		'id_token_signing_alg_values_supported' => array( 'RS256' ),
		'scopes_supported'                      => array( 'openid', 'profile', 'email' ),
		'token_endpoint_auth_methods_supported' => array( 'client_secret_basic', 'client_secret_post' ),
		'claims_supported'                      => array( 'sub', 'preferred_username', 'uid', 'username', 'name', 'email', 'email_verified' ),
		'code_challenge_methods_supported'      => array( 'S256', 'plain' ),
	) );
}

function mciel_oidc_ep_jwks() {
	$k = mciel_oidc_cles();
	if ( ! $k ) { mciel_oidc_erreur( 'server_error', 'OpenSSL indisponible sur le serveur.', 500 ); }
	mciel_oidc_json( array( 'keys' => array( array( 'kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => $k['kid'], 'n' => $k['n'], 'e' => $k['e'] ) ) ) );
}

function mciel_oidc_ep_authorize() {
	$g = wp_unslash( $_GET ); // phpcs:ignore
	$client = (string) ( $g['client_id'] ?? '' ); $redir = (string) ( $g['redirect_uri'] ?? '' ); $state = (string) ( $g['state'] ?? '' );
	if ( $client !== mciel_oidc( 'client_id' ) ) { wp_die( esc_html__( 'Application inconnue (client_id) : vérifiez le Client SSO de DSM.', 'mcie-ldap' ), 'SSO', array( 'response' => 400 ) ); }
	if ( ! mciel_oidc_redirect_ok( $redir ) ) { wp_die( esc_html__( 'Adresse de retour non autorisée (redirect_uri) : ajoutez-la dans les réglages SSO de MCIE LDAP.', 'mcie-ldap' ), 'SSO', array( 'response' => 400 ) ); }
	$retour = function ( $args ) use ( $redir, $state ) {
		if ( '' !== $state ) { $args['state'] = $state; }
		wp_redirect( add_query_arg( array_map( 'rawurlencode', $args ), $redir ) ); exit; // phpcs:ignore
	};
	if ( 'code' !== ( $g['response_type'] ?? '' ) ) { $retour( array( 'error' => 'unsupported_response_type' ) ); }
	if ( ! is_user_logged_in() ) {
		if ( 'none' === ( $g['prompt'] ?? '' ) ) { $retour( array( 'error' => 'login_required' ) ); }
		$ici = ( is_ssl() ? 'https://' : 'http://' ) . ( $_SERVER['HTTP_HOST'] ?? '' ) . ( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore
		wp_safe_redirect( wp_login_url( $ici ) ); exit;
	}
	$claims = mciel_oidc_claims( get_current_user_id() );
	if ( ! $claims ) {
		wp_die( esc_html__( 'Votre compte inframcie.fr n\'est pas relié à l\'annuaire LDAP : il ne peut pas ouvrir les applications Synology. Demandez l\'accès dans Mon compte › Applications.', 'mcie-ldap' ), 'SSO', array( 'response' => 403, 'back_link' => true ) );
	}
	$code = wp_generate_password( 40, false, false );
	set_transient( 'mciel_oidc_c_' . hash( 'sha256', $code ), array(
		'uid' => get_current_user_id(), 'client' => $client, 'redir' => $redir, 'nonce' => (string) ( $g['nonce'] ?? '' ),
		'cc' => (string) ( $g['code_challenge'] ?? '' ), 'ccm' => (string) ( $g['code_challenge_method'] ?? 'plain' ),
	), 120 );
	$retour( array( 'code' => $code ) );
}

function mciel_oidc_client_ok() {
	$id = ''; $sec = '';
	if ( ! empty( $_SERVER['PHP_AUTH_USER'] ) ) { $id = rawurldecode( (string) $_SERVER['PHP_AUTH_USER'] ); $sec = rawurldecode( (string) ( $_SERVER['PHP_AUTH_PW'] ?? '' ) ); } // phpcs:ignore
	else {
		$h = (string) ( $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '' ); // phpcs:ignore
		if ( 0 === stripos( $h, 'Basic ' ) ) { $d = explode( ':', (string) base64_decode( substr( $h, 6 ) ), 2 ); $id = rawurldecode( $d[0] ); $sec = rawurldecode( $d[1] ?? '' ); }
	}
	if ( '' === $id ) { $id = (string) wp_unslash( $_POST['client_id'] ?? '' ); $sec = (string) wp_unslash( $_POST['client_secret'] ?? '' ); } // phpcs:ignore
	return $id === mciel_oidc( 'client_id' ) && hash_equals( (string) mciel_oidc( 'secret' ), $sec ) ? $id : false;
}

function mciel_oidc_ep_token() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { mciel_oidc_erreur( 'invalid_request', 'POST attendu.', 405 ); } // phpcs:ignore
	$client = mciel_oidc_client_ok();
	if ( ! $client ) { mciel_oidc_erreur( 'invalid_client', 'Identifiant ou secret client incorrect.', 401 ); }
	if ( 'authorization_code' !== ( $_POST['grant_type'] ?? '' ) ) { mciel_oidc_erreur( 'unsupported_grant_type', 'authorization_code attendu.' ); } // phpcs:ignore
	$code = (string) wp_unslash( $_POST['code'] ?? '' ); // phpcs:ignore
	$key  = 'mciel_oidc_c_' . hash( 'sha256', $code );
	$c    = get_transient( $key );
	delete_transient( $key ); /* usage unique */
	if ( ! is_array( $c ) || $c['client'] !== $client || $c['redir'] !== (string) wp_unslash( $_POST['redirect_uri'] ?? '' ) ) { mciel_oidc_erreur( 'invalid_grant', 'Code invalide ou expiré.' ); } // phpcs:ignore
	if ( '' !== $c['cc'] ) {
		$v = (string) wp_unslash( $_POST['code_verifier'] ?? '' ); // phpcs:ignore
		$calc = 'S256' === $c['ccm'] ? mciel_oidc_b64( hash( 'sha256', $v, true ) ) : $v;
		if ( ! hash_equals( $c['cc'], $calc ) ) { mciel_oidc_erreur( 'invalid_grant', 'Vérification PKCE refusée.' ); }
	}
	$claims = mciel_oidc_claims( $c['uid'] );
	if ( ! $claims ) { mciel_oidc_erreur( 'invalid_grant', 'Compte non relié au LDAP.' ); }
	$now = time();
	$id_token = mciel_oidc_jwt( array_merge( $claims, array( 'iss' => mciel_oidc_issuer(), 'aud' => $client, 'iat' => $now, 'exp' => $now + 600, 'auth_time' => $now ), '' !== $c['nonce'] ? array( 'nonce' => $c['nonce'] ) : array() ) );
	if ( '' === $id_token ) { mciel_oidc_erreur( 'server_error', 'Signature impossible (OpenSSL).', 500 ); }
	$at = wp_generate_password( 48, false, false );
	set_transient( 'mciel_oidc_t_' . hash( 'sha256', $at ), (int) $c['uid'], HOUR_IN_SECONDS );
	mciel_oidc_json( array( 'access_token' => $at, 'token_type' => 'Bearer', 'expires_in' => HOUR_IN_SECONDS, 'id_token' => $id_token, 'scope' => 'openid profile email' ) );
}

function mciel_oidc_ep_userinfo() {
	$h = (string) ( $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '' ); // phpcs:ignore
	$t = 0 === stripos( $h, 'Bearer ' ) ? trim( substr( $h, 7 ) ) : (string) wp_unslash( $_REQUEST['access_token'] ?? '' ); // phpcs:ignore
	$uid = $t ? get_transient( 'mciel_oidc_t_' . hash( 'sha256', $t ) ) : false;
	if ( ! $uid ) { header( 'WWW-Authenticate: Bearer error="invalid_token"' ); mciel_oidc_erreur( 'invalid_token', 'Jeton absent ou expiré.', 401 ); }
	$claims = mciel_oidc_claims( $uid );
	if ( ! $claims ) { mciel_oidc_erreur( 'invalid_token', 'Compte non relié au LDAP.', 401 ); }
	mciel_oidc_json( $claims );
}

/* ------------------------------------------------------------------ */
/* Réglages (onglet « Serveurs LDAP » de la page Comptes et applications) */
/* ------------------------------------------------------------------ */
function mciel_oidc_post() {
	$o = mciel_oidc();
	if ( ! empty( $_POST['oidc_nouveau_secret'] ) ) { $o['secret'] = wp_generate_password( 48, false, false ); } // phpcs:ignore
	$o['actif']     = empty( $_POST['oidc_actif'] ) ? 0 : 1; // phpcs:ignore
	$o['client_id'] = sanitize_key( wp_unslash( $_POST['oidc_client'] ?? 'synology-dsm' ) ) ?: 'synology-dsm'; // phpcs:ignore
	$o['redirects'] = sanitize_textarea_field( wp_unslash( $_POST['oidc_redirects'] ?? '' ) ); // phpcs:ignore
	update_option( 'mciel_oidc', $o, false );
	if ( $o['actif'] ) { mciel_oidc_cles(); }
	mciel_comptes_back( array( 'onglet' => 'serveurs' ), 'Connexion SSO (OpenID Connect) : réglages enregistrés.' );
}

function mciel_oidc_panel( $form ) {
	$o = mciel_oidc();
	$u = wp_get_current_user();
	$cl = mciel_oidc_claims( $u->ID );
	$disc = mciel_oidc_issuer() . '/.well-known/openid-configuration';
	?>
	<form method="post" class="panel mciel-sso" id="sso-oidc"><?php $form( 'oidc', '', 'serveurs' ); ?>
		<h2>Connexion unique (SSO) aux applications Synology — OpenID Connect</h2>
		<p class="muted">inframcie.fr devient le fournisseur d'identité de DSM : quand une application Synology s'ouvre, DSM demande au site qui est connecté et ouvre la session avec l'identifiant LDAP, <b>sans mot de passe</b>. Fonctionne aussi après l'expiration de la session DSM et pour les administrateurs. Aucun mot de passe n'est transmis ni enregistré.</p>
		<p><label><input type="checkbox" name="oidc_actif" value="1"<?php checked( $o['actif'] ); ?>> Activer le serveur SSO d'inframcie.fr</label></p>
		<?php if ( ! function_exists( 'openssl_pkey_new' ) ) : ?><p class="notice-err"><b>OpenSSL n'est pas disponible dans PHP :</b> activez l'extension openssl (Web Station › Paramètres PHP) avant d'activer le SSO.</p><?php endif; ?>
		<h3>À recopier dans DSM</h3>
		<p class="muted">Panneau de configuration › Domaine/LDAP › <b>Client SSO</b> › cochez « Activer le service OpenID Connect » (ou « Paramètres de connexion › SSO ») puis :</p>
		<table class="widefat striped" style="max-width:820px">
			<tr><th style="width:14em">Profil / type</th><td>OIDC (OpenID Connect), « Autre fournisseur »</td></tr>
			<tr><th>Nom affiché</th><td><code>inframcie.fr</code></td></tr>
			<tr><th>URL Well-known</th><td><input readonly value="<?php echo esc_attr( $disc ); ?>" onclick="this.select()" style="width:100%"><br><small class="muted">Si DSM refuse cette adresse : <code><?php echo esc_html( add_query_arg( 'mciel_oidc', 'configuration', home_url( '/' ) ) ); ?></code></small></td></tr>
			<tr><th>ID d'application (client)</th><td><input name="oidc_client" value="<?php echo esc_attr( $o['client_id'] ); ?>" style="width:16em"></td></tr>
			<tr><th>Secret d'application</th><td><input readonly value="<?php echo esc_attr( $o['secret'] ); ?>" onclick="this.select()" style="width:100%;font-family:monospace"><br><label><input type="checkbox" name="oidc_nouveau_secret" value="1"> Créer un nouveau secret (à recopier ensuite dans DSM)</label></td></tr>
			<tr><th>URL de redirection</th><td>Celle que DSM affiche (en général l'adresse de DSM, par ex. <code>https://inframcie.fr:5001</code>). Laissez la liste ci-dessous vide pour accepter toute adresse https d'inframcie.fr, ou listez-les (une par ligne) :<br><textarea name="oidc_redirects" rows="3" style="width:100%" placeholder="https://inframcie.fr:5001&#10;https://inframcie.fr:7444"><?php echo esc_textarea( $o['redirects'] ); ?></textarea></td></tr>
			<tr><th>Portée (scope)</th><td><code>openid profile email</code></td></tr>
			<tr><th>Revendication du nom d'utilisateur</th><td><code>preferred_username</code> (identifiant LDAP)</td></tr>
		</table>
		<p class="muted">Puis, dans DSM : <b>Panneau de configuration › Domaine/LDAP › Client SSO › Paramètres de connexion</b> : choisissez la connexion SSO <b>par défaut</b> (selon la version de DSM : « Utiliser la connexion SSO par défaut » ou « Rediriger vers le fournisseur SSO »). Les comptes LDAP n'auront plus rien à saisir.</p>
		<p class="muted">Votre compte : <?php echo $cl ? 'DSM recevra l\'identifiant <code>' . esc_html( $cl['preferred_username'] ) . '</code>.' : '<b>non relié au LDAP</b> : le SSO ne fonctionnera pas pour ce compte.'; // phpcs:ignore ?></p>
		<p><button class="btn primary">Enregistrer</button> <?php if ( $o['actif'] ) : ?><a class="btn" href="<?php echo esc_url( $disc ); ?>" target="_blank" rel="noopener">Tester l'adresse de découverte ↗</a><?php endif; ?></p>
	</form>
	<?php
}

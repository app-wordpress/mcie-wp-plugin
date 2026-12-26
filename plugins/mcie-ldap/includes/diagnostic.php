<?php
/**
 * MCIE LDAP – bouton « Tester la connexion au serveur LDAP » : diagnostic pas à pas
 * (extension PHP, DNS, port, chiffrement, compte de service, DN de base, utilisateurs, groupes,
 * et facultativement une vraie connexion avec un identifiant et un mot de passe).
 * Rien n'est modifié, ni dans l'annuaire ni dans WordPress ; le mot de passe saisi n'est pas conservé.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'wp_ajax_mciel_diag', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'mciel_diag', '_n', false ) ) {
		wp_send_json_error( array( 'message' => 'Session expirée : rechargez la page.' ), 403 );
	}
	$login = isset( $_POST['login'] ) ? sanitize_text_field( wp_unslash( $_POST['login'] ) ) : '';
	$pass  = isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : ''; // phpcs:ignore -- jamais enregistré
	wp_send_json_success( mciel_diagnose( $login, $pass ) );
} );

/** Ajoute une étape : $st = ok | warn | err | info */
function mciel_step( &$steps, $st, $label, $detail = '' ) {
	$steps[] = array( 'st' => $st, 'label' => $label, 'detail' => $detail );
}

/** Diagnostic complet ; retourne array( 'ok' => bool, 'steps' => [...], 'ms' => durée ) */
function mciel_diagnose( $login = '', $pass = '' ) {
	$t0    = microtime( true );
	$steps = array();
	$o     = mciel_opt();
	$fin   = function ( $ok ) use ( &$steps, $t0 ) { return array( 'ok' => $ok, 'steps' => $steps, 'ms' => (int) round( 1000 * ( microtime( true ) - $t0 ) ) ); };
	if ( 'auto' === $o['type'] && mciel_available() ) { mciel_detect_type( true ); }
	mciel_step( $steps, 'info', 'Annuaire : ' . ( mciel_is_syno() ? 'serveur LDAP du Synology (OpenLDAP)' : 'Active Directory' ) . ( 'auto' === $o['type'] ? ' — détecté automatiquement' : '' ), ( 'ldaps' === $o['chiffrement'] ? 'ldaps://' : 'ldap://' ) . $o['hote'] . ':' . (int) $o['port'] . ( 'starttls' === $o['chiffrement'] ? ' + StartTLS' : '' ) );

	/* 1. Extension PHP */
	if ( ! mciel_available() ) {
		mciel_step( $steps, 'err', 'Extension PHP LDAP absente', 'Installez-la sur le serveur web (Debian : apt install php-ldap ; Synology Web Station : cochez l\'extension « ldap » du profil PHP), puis redémarrez PHP.' );
		return $fin( false );
	}
	mciel_step( $steps, 'ok', 'Extension PHP LDAP présente', 'PHP ' . PHP_VERSION );

	/* 2. Résolution DNS */
	$host = trim( (string) $o['hote'], '[]' );
	if ( '' === $host ) { mciel_step( $steps, 'err', 'Aucun serveur indiqué', 'Renseignez le champ « Serveur ».' ); return $fin( false ); }
	if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
		$ip = $host;
		mciel_step( $steps, 'ok', 'Adresse IP : ' . $ip, 'Avec LDAPS ou StartTLS, préférez le nom DNS qui figure sur le certificat.' );
	} else {
		$ip = gethostbyname( $host );
		if ( $ip === $host ) {
			mciel_step( $steps, 'err', 'Nom introuvable : ' . $host, 'Le serveur web ne résout pas ce nom. Vérifiez le DNS (ou /etc/hosts) du serveur web, ou indiquez l\'adresse IP du NAS.' );
			return $fin( false );
		}
		mciel_step( $steps, 'ok', 'Résolution DNS : ' . $host . ' → ' . $ip );
	}

	/* 3. Port joignable */
	$port  = (int) $o['port'];
	$errno = 0; $errstr = '';
	$tt    = microtime( true );
	$sock  = @fsockopen( $ip, $port, $errno, $errstr, max( 1, (int) $o['timeout'] ) ); // phpcs:ignore
	if ( ! $sock ) {
		mciel_step( $steps, 'err', 'Port ' . $port . ' injoignable sur ' . $ip, trim( $errstr ) . '. Vérifiez que le serveur LDAP est démarré (Synology : LDAP Server activé), le pare-feu du NAS et du réseau (pfSense, VLAN), et le port : 636 pour LDAPS, 389 pour LDAP/StartTLS.' );
		return $fin( false );
	}
	fclose( $sock ); // phpcs:ignore
	mciel_step( $steps, 'ok', 'Port ' . $port . ' ouvert', round( 1000 * ( microtime( true ) - $tt ) ) . ' ms' );
	if ( 'aucun' === $o['chiffrement'] ) {
		mciel_step( $steps, 'warn', 'Connexion sans chiffrement', 'Les mots de passe circulent en clair : passez en LDAPS (636) ou StartTLS (389).' );
	} elseif ( ! $o['verif_cert'] ) {
		mciel_step( $steps, 'warn', 'Certificat non vérifié', 'Acceptable en lab ; en production, installez l\'autorité de certification sur le serveur web et cochez « Vérifier le certificat ».' );
	}

	/* 4. Chiffrement + compte de service */
	$conn = mciel_connect();
	if ( is_wp_error( $conn ) ) {
		$m    = $conn->get_error_message();
		$hint = '';
		if ( false !== stripos( $m, 'contact LDAP server' ) ) {
			$hint = 'Le port répond mais la session LDAP échoue : le plus souvent un problème de certificat (nom différent du certificat, autorité non reconnue) ou LDAPS non activé sur le serveur. Essayez temporairement de décocher « Vérifier le certificat » pour confirmer.';
		} elseif ( false !== stripos( $m, 'Invalid credentials' ) ) {
			$hint = mciel_is_syno() ? 'DN ou mot de passe du compte refusé. Sur le Synology, le Bind DN est affiché dans LDAP Server > Paramètres (ex. uid=root,cn=users,dc=…).' : 'Identifiant ou mot de passe du compte de service refusé (compte verrouillé, mot de passe changé ?).';
		} elseif ( false !== stripos( $m, 'StartTLS' ) ) {
			$hint = 'Le serveur refuse StartTLS ou son certificat n\'est pas reconnu.';
		}
		mciel_step( $steps, 'err', 'Connexion au serveur LDAP refusée', $m . ( $hint ? ' — ' . $hint : '' ) );
		return $fin( false );
	}
	mciel_step( $steps, 'ok', ( 'aucun' === $o['chiffrement'] ? 'Session LDAP ouverte' : 'Session chiffrée ouverte (' . ( 'ldaps' === $o['chiffrement'] ? 'LDAPS' : 'StartTLS' ) . ')' ), '' );
	mciel_step( $steps, 'ok', 'Compte de service accepté', mciel_bind_dn() . ( mciel_bind_dn() !== trim( (string) $o['bind_dn'] ) && '' !== trim( (string) $o['bind_dn'] ) ? ' (converti depuis « ' . $o['bind_dn'] . ' »)' : '' ) );

	/* 5. DN de base */
	$base = mciel_base();
	$sr   = @ldap_read( $conn, $base, '(objectClass=*)', array( 'dn' ) ); // phpcs:ignore
	if ( ! $sr || ! ldap_count_entries( $conn, $sr ) ) {
		mciel_step( $steps, 'err', 'DN de base introuvable : ' . $base, ldap_error( $conn ) . '. Synology : voir « DN de base » dans LDAP Server > Paramètres ; AD : DC=exemple,DC=lan.' );
		ldap_unbind( $conn );
		return $fin( false );
	}
	mciel_step( $steps, 'ok', 'DN de base lisible', $base );

	/* 6. Utilisateurs visibles : plusieurs filtres pour comprendre la structure de l'annuaire */
	$count = function ( $f, $b = null ) use ( $conn, $base ) {
		$sr = @ldap_search( $conn, null === $b ? $base : $b, $f, array( 'dn' ), 1, 1000 ); // phpcs:ignore
		return $sr ? ldap_count_entries( $conn, $sr ) : -1;
	};
	if ( mciel_is_syno() ) {
		$tries = array(
			'posixAccount'  => '(objectClass=posixAccount)',
			'inetOrgPerson' => '(objectClass=inetOrgPerson)',
			'person'        => '(objectClass=person)',
			'uid=*'         => '(uid=*)',
		);
	} else {
		$tries = array( 'user' => '(&(objectCategory=person)(objectClass=user))', 'sAMAccountName=*' => '(sAMAccountName=*)' );
	}
	$res = array();
	foreach ( $tries as $k => $f ) { $res[ $k ] = $count( $f ); }
	$n        = max( $res );
	$users_ok = $n > 0;
	if ( $n > 0 ) {
		mciel_step( $steps, 'ok', $n . ( $n >= 1000 ? '+' : '' ) . ' compte(s) utilisateur visible(s)', implode( ' · ', array_map( function ( $k, $v ) { return $k . ' : ' . max( 0, $v ); }, array_keys( $res ), $res ) ) );
	} else {
		$all = $count( '(objectClass=*)' );
		$kid = array();
		$sr  = @ldap_list( $conn, $base, '(objectClass=*)', array( 'dn' ), 1, 15 ); // phpcs:ignore
		if ( $sr ) { $e = ldap_get_entries( $conn, $sr ); for ( $i = 0; $i < (int) $e['count']; $i++ ) { $kid[] = $e[ $i ]['dn']; } }
		mciel_step( $steps, 'err', 'Aucun compte utilisateur visible',
			'Entrées lisibles sous ' . $base . ' : ' . max( 0, $all ) . ( $kid ? ' ; contenu : ' . implode( ' | ', $kid ) : '' ) . '. '
			. ( $all <= 1
				? 'Le compte utilisé (' . mciel_bind_dn() . ') ne voit rien sous le DN de base : sur le Synology, utilisez le Bind DN de LDAP Server > Paramètres (uid=root,cn=users,…) ou vérifiez que le DN de base correspond exactement à celui affiché.'
				: 'Des entrées existent mais aucune ne ressemble à un compte : vérifiez que les utilisateurs ont bien été créés dans LDAP Server > Gérer les utilisateurs.' ) );
	}

	/* 7. Groupes configurés, et groupes disponibles pour la correspondance groupes → rôles */
	$groups = array();
	foreach ( mciel_role_map() as $m ) { $groups[ $m[0] ] = '→ rôle ' . $m[1]; }
	if ( '' !== trim( (string) $o['groupe_requis'] ) ) { $groups[ trim( $o['groupe_requis'] ) ] = '(groupe requis)'; }
	foreach ( $groups as $g => $why ) {
		$gr = @ldap_read( $conn, $g, '(objectClass=*)', array( 'dn' ) ); // phpcs:ignore
		$gr = $gr && ldap_count_entries( $conn, $gr ) > 0;
		$ex = ! $gr && mciel_is_syno() && false !== stripos( $g, 'OU=Groupes,DC=exemple' );
		mciel_step( $steps, $gr ? 'ok' : 'warn', 'Groupe ' . ( $gr ? 'trouvé' : 'INTROUVABLE' ) . ' ' . $why, $g . ( $ex ? ' — exemple Active Directory livré avec l\'extension : remplacez-le par un groupe du Synology (liste ci-dessous) ou supprimez la ligne.' : '' ) );
	}
	$gf = mciel_is_syno() ? '(|(objectClass=posixGroup)(objectClass=groupOfNames)(objectClass=groupOfUniqueNames))' : '(objectClass=group)';
	$sr = @ldap_search( $conn, $base, $gf, array( 'cn' ), 0, 40 ); // phpcs:ignore
	if ( $sr ) {
		$e    = ldap_get_entries( $conn, $sr );
		$list = array();
		for ( $i = 0; $i < (int) $e['count']; $i++ ) { $list[] = $e[ $i ]['dn']; }
		if ( $list ) {
			mciel_step( $steps, 'info', count( $list ) . ' groupe(s) disponible(s) pour « Groupes → rôles »', implode( ' | ', $list ) . ' — format d\'une ligne : DN du groupe | rôle, ex. ' . $list[0] . ' | mcie_technicien' );
		}
	}
	if ( mciel_is_syno() && $o['auto_creer'] ) {
		mciel_step( $steps, 'info', 'Création des comptes à l\'inscription activée', 'Utilisez aussi « Tester l\'écriture » plus bas pour vérifier le compte d\'administration et les groupes.' );
	}

	/* 8. Utilisateur et mot de passe (facultatif) */
	if ( '' !== $login ) {
		$lg = mciel_normalize_login( $login );
		$e  = mciel_find_user( $conn, $lg );
		ldap_unbind( $conn );
		if ( ! $e ) {
			mciel_step( $steps, 'err', 'Utilisateur « ' . $lg . ' » introuvable', 'Vérifiez l\'identifiant, le filtre utilisateur et le DN de base.' );
			return $fin( false );
		}
		mciel_step( $steps, 'ok', 'Utilisateur trouvé : ' . mciel_entry_display( $e ), $e['dn'] . ( mciel_first( $e, 'mail' ) ? ' · ' . mciel_first( $e, 'mail' ) : ' · pas d\'e-mail' ) );
		if ( '' !== $pass ) {
			delete_transient( 'mciel_hs' ); /* l'annuaire vient de répondre : pas de pause pour le test */
			$r = mciel_check( $lg, $pass );
			if ( is_wp_error( $r ) ) {
				mciel_step( $steps, 'err', 'Connexion de « ' . $lg . ' » refusée', wp_strip_all_tags( $r->get_error_message() ) );
				return $fin( false );
			}
			mciel_step( $steps, 'ok', 'Mot de passe accepté : « ' . $lg . ' » peut se connecter', 'Rôle WordPress attribué : ' . $r[1] . ( ! $o['actif'] ? ' — la connexion par l\'annuaire n\'est pas encore activée (case « Activer »).' : '' ) );
		} else {
			mciel_step( $steps, 'info', 'Mot de passe non testé', 'Indiquez aussi un mot de passe pour tester une vraie connexion.' );
		}
	} else {
		ldap_unbind( $conn );
	}
	return $fin( $users_ok );
}

/** Encadré du bouton (en haut de la page de réglages) */
function mciel_diag_box() {
	?>
	<div id="mciel-test" class="card" style="max-width:none;margin:16px 0 8px;padding:14px 18px">
		<h2 style="margin-top:4px">Tester la connexion au serveur LDAP</h2>
		<p style="margin:4px 0 12px">Diagnostic pas à pas avec les réglages <strong>enregistrés</strong> : extension PHP, DNS, port, chiffrement, compte de service, DN de base, utilisateurs et groupes. Rien n'est modifié ; le mot de passe saisi n'est pas conservé.</p>
		<p style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
			<input type="text" id="mciel-d-login" class="regular-text" style="width:16em" placeholder="Identifiant (facultatif)" autocomplete="off">
			<input type="password" id="mciel-d-pass" class="regular-text" style="width:14em" placeholder="Mot de passe (facultatif)" autocomplete="new-password">
			<button type="button" class="button button-primary" id="mciel-d-btn"><span class="dashicons dashicons-admin-network" style="margin:4px 4px 0 -2px"></span>Tester la connexion</button>
			<span id="mciel-d-state" style="font-weight:600"></span>
		</p>
		<ol id="mciel-d-out" style="list-style:none;margin:10px 0 0;padding:0"></ol>
	</div>
	<style>
		#mciel-d-out li{display:grid;grid-template-columns:24px 1fr;gap:2px 8px;padding:7px 0;border-top:1px solid #f0f0f1}
		#mciel-d-out li:first-child{border-top:0}
		#mciel-d-out .i{font-weight:700;text-align:center;border-radius:50%;width:20px;height:20px;line-height:20px;font-size:12px;color:#fff;grid-row:1/3}
		#mciel-d-out .ok .i{background:#00a32a}#mciel-d-out .err .i{background:#d63638}#mciel-d-out .warn .i{background:#dba617}#mciel-d-out .info .i{background:#72aee6}
		#mciel-d-out b{font-weight:600}#mciel-d-out small{color:#646970;word-break:break-word}
		#mciel-d-btn.is-busy{pointer-events:none;opacity:.7}
	</style>
	<script>
	(function () {
		var btn = document.getElementById('mciel-d-btn'), out = document.getElementById('mciel-d-out'), st = document.getElementById('mciel-d-state');
		var icons = { ok: '✓', err: '✕', warn: '!', info: 'i' };
		function run() {
			btn.classList.add('is-busy'); out.innerHTML = ''; st.style.color = '#646970'; st.textContent = 'Test en cours…';
			var fd = new FormData();
			fd.append('action', 'mciel_diag'); fd.append('_n', <?php echo wp_json_encode( wp_create_nonce( 'mciel_diag' ) ); ?>);
			fd.append('login', document.getElementById('mciel-d-login').value); fd.append('pass', document.getElementById('mciel-d-pass').value);
			fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (r) {
					document.getElementById('mciel-d-pass').value = '';
					if (!r.success) { throw new Error(r.data && r.data.message ? r.data.message : 'Erreur'); }
					r.data.steps.forEach(function (s) {
						var li = document.createElement('li'); li.className = s.st;
						var i = document.createElement('span'); i.className = 'i'; i.textContent = icons[s.st] || '·';
						var b = document.createElement('b'); b.textContent = s.label;
						li.appendChild(i); li.appendChild(b);
						if (s.detail) { var sm = document.createElement('small'); sm.textContent = s.detail; li.appendChild(sm); }
						out.appendChild(li);
					});
					st.style.color = r.data.ok ? '#00a32a' : '#d63638';
					st.textContent = (r.data.ok ? 'Connexion réussie' : 'Échec') + ' · ' + r.data.ms + ' ms';
				})
				.catch(function (e) { st.style.color = '#d63638'; st.textContent = e.message || 'Le test n\'a pas pu s\'exécuter (délai dépassé ?).'; })
				.then(function () { btn.classList.remove('is-busy'); });
		}
		btn.addEventListener('click', run);
		document.getElementById('mciel-d-pass').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); run(); } });
		document.getElementById('mciel-d-login').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); run(); } });
		if (location.hash === '#mciel-test') { setTimeout(run, 300); }
	})();
	</script>
	<?php
}

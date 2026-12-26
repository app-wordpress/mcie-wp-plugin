<?php
/**
 * Suppression forcée d'un compte : annuaire du Synology ET autres serveurs LDAP (OpenLDAP, Active Directory…).
 *
 *  - « Autres serveurs LDAP » (page Comptes et applications › Serveurs LDAP) : adresse, chiffrement,
 *    compte d'administration, base de recherche, type (OpenLDAP / Synology ou Active Directory).
 *  - Forcer : le compte est cherché sur chaque serveur par son identifiant (uid ou sAMAccountName),
 *    retiré de tous les groupes (memberUid, member, uniqueMember), puis supprimé avec ses sous-entrées ;
 *    une erreur sur un serveur n'arrête pas les autres ; le compte du site est supprimé même
 *    s'il n'existe plus dans l'annuaire. Rapport détaillé et journal.
 *  - Jamais forcé : votre propre compte, un administrateur du site, le compte d'administration de
 *    l'annuaire, un membre des groupes protégés (administrators…) du Synology.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciel_serveurs() {
	$out = array();
	foreach ( (array) get_option( 'mciel_serveurs', array() ) as $id => $s ) {
		$out[ $id ] = wp_parse_args( (array) $s, array( 'nom' => '', 'hote' => '', 'port' => 636, 'chiffrement' => 'ldaps', 'verif_cert' => 0, 'bind_dn' => '', 'pass' => '', 'base' => '', 'type' => 'openldap', 'actif' => 1 ) );
	}
	return $out;
}

/** Connexion administrateur à un autre serveur. Ressource ou WP_Error. */
function mciel_srv_connect( $s ) {
	if ( ! function_exists( 'ldap_connect' ) ) { return new WP_Error( 'mciel_ext', 'Extension PHP LDAP absente.' ); }
	if ( 'aucun' !== $s['chiffrement'] && ! $s['verif_cert'] && defined( 'LDAP_OPT_X_TLS_REQUIRE_CERT' ) ) { ldap_set_option( null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_NEVER ); } // phpcs:ignore
	$uri  = ( 'ldaps' === $s['chiffrement'] ? 'ldaps://' : 'ldap://' ) . $s['hote'] . ':' . (int) $s['port'];
	$conn = @ldap_connect( $uri ); // phpcs:ignore
	if ( ! $conn ) { return new WP_Error( 'mciel_uri', 'Adresse invalide : ' . $uri ); }
	ldap_set_option( $conn, LDAP_OPT_PROTOCOL_VERSION, 3 );
	ldap_set_option( $conn, LDAP_OPT_REFERRALS, 0 );
	ldap_set_option( $conn, LDAP_OPT_NETWORK_TIMEOUT, 8 );
	if ( 'starttls' === $s['chiffrement'] && ! @ldap_start_tls( $conn ) ) { return new WP_Error( 'mciel_tls', 'StartTLS refusé : ' . ldap_error( $conn ) ); } // phpcs:ignore
	if ( ! @ldap_bind( $conn, $s['bind_dn'], mciel_decrypt( $s['pass'] ) ) ) { return new WP_Error( 'mciel_bind', 'Connexion refusée : ' . ldap_error( $conn ) ); } // phpcs:ignore
	return $conn;
}

/** Supprime une entrée et toutes ses sous-entrées (les plus profondes d'abord) */
function mciel_ldap_suppr_arbre( $conn, $dn ) {
	$sr = @ldap_list( $conn, $dn, '(objectClass=*)', array( 'dn' ) ); // phpcs:ignore
	if ( $sr ) {
		$e = ldap_get_entries( $conn, $sr );
		for ( $i = 0; $i < (int) $e['count']; $i++ ) { mciel_ldap_suppr_arbre( $conn, $e[ $i ]['dn'] ); }
	}
	return @ldap_delete( $conn, $dn ); // phpcs:ignore
}

/**
 * Supprime un identifiant sur une connexion : groupes puis entrée. Retourne array( lignes du rapport, nb supprimés ).
 * $type : openldap (uid, memberUid/member/uniqueMember) | ad (sAMAccountName, member).
 */
function mciel_srv_supprimer_uid( $conn, $base, $type, $uid ) {
	$lignes = array();
	$n      = 0;
	$esc    = ldap_escape( $uid, '', LDAP_ESCAPE_FILTER );
	$f      = 'ad' === $type ? '(&(objectClass=user)(sAMAccountName=' . $esc . '))' : '(&(|(objectClass=posixAccount)(objectClass=inetOrgPerson)(objectClass=person)(objectClass=account))(uid=' . $esc . '))';
	$sr     = @ldap_search( $conn, $base, $f, array( 'dn' ), 0, 10 ); // phpcs:ignore
	$e      = $sr ? ldap_get_entries( $conn, $sr ) : array( 'count' => 0 );
	/* groupes : par identifiant (memberUid) même si l'entrée n'existe plus */
	$dns = array();
	for ( $i = 0; $i < (int) $e['count']; $i++ ) { $dns[] = $e[ $i ]['dn']; }
	$gf = '(|(memberUid=' . $esc . ')';
	foreach ( $dns as $dn ) { $d = ldap_escape( $dn, '', LDAP_ESCAPE_FILTER ); $gf .= '(member=' . $d . ')(uniqueMember=' . $d . ')'; }
	$gf .= ')';
	$gs = @ldap_search( $conn, $base, $gf, array( 'cn', 'memberuid', 'member', 'uniquemember' ), 0, 500 ); // phpcs:ignore
	$g  = $gs ? ldap_get_entries( $conn, $gs ) : array( 'count' => 0 );
	for ( $i = 0; $i < (int) $g['count']; $i++ ) {
		$gdn = $g[ $i ]['dn'];
		$ok  = true;
		foreach ( array( 'memberuid' => array( $uid ), 'member' => $dns, 'uniquemember' => $dns ) as $attr => $vals ) {
			if ( empty( $g[ $i ][ $attr ] ) ) { continue; }
			$have = array();
			for ( $k = 0; $k < (int) $g[ $i ][ $attr ]['count']; $k++ ) { $have[] = $g[ $i ][ $attr ][ $k ]; }
			foreach ( $have as $h ) {
				foreach ( $vals as $v ) {
					if ( 0 === strcasecmp( $h, $v ) && ! @ldap_mod_del( $conn, $gdn, array( $attr => array( $h ) ) ) ) { $ok = false; } // phpcs:ignore
				}
			}
		}
		$lignes[] = ( $ok ? 'retiré du groupe ' : 'ÉCHEC retrait du groupe ' ) . ( $g[ $i ]['cn'][0] ?? $gdn ) . ( $ok ? '' : ' (' . ldap_error( $conn ) . ')' );
	}
	foreach ( $dns as $dn ) {
		if ( mciel_ldap_suppr_arbre( $conn, $dn ) ) { $lignes[] = 'entrée supprimée : ' . $dn; $n++; }
		else { $lignes[] = 'ÉCHEC suppression de ' . $dn . ' : ' . ldap_error( $conn ); }
	}
	if ( ! $dns ) { $lignes[] = 'aucune entrée « ' . $uid . ' » sur ce serveur'; }
	return array( $lignes, $n );
}

/** Raison de refuser même une suppression forcée ('' = autorisé) */
function mciel_force_refus( $uid ) {
	$moi = wp_get_current_user();
	if ( strtolower( $moi->user_login ) === $uid ) { return 'votre propre compte'; }
	$wp = get_user_by( 'login', $uid );
	if ( $wp && user_can( $wp->ID, 'promote_users' ) ) { return 'administrateur du site (retirez-lui ce rôle d\'abord)'; }
	$conn = mciel_connect( true );
	if ( ! is_wp_error( $conn ) ) {
		$e = mciel_find_user( $conn, $uid );
		if ( $e ) {
			if ( strtolower( $e['dn'] ) === strtolower( mciel_dn( 'admin_dn' ) ) ) { ldap_unbind( $conn ); return 'compte d\'administration de l\'annuaire'; }
			foreach ( mciel_user_groups( mciel_ldap_groups( $conn ), $uid, $e['dn'] ) as $cn ) {
				if ( mciel_group_protected( $cn ) ) { ldap_unbind( $conn ); return 'membre du groupe protégé « ' . $cn . ' » (administrateur du NAS)'; }
			}
		}
		ldap_unbind( $conn );
	}
	return '';
}

/**
 * Suppression forcée. $opt : synology (bool), serveurs (ids), site (bool), contenus (moi|suppr), prevenir (bool).
 * Retourne array( ok (bool), rapport (lignes) ).
 */
function mciel_suppression_forcee( $uid, $opt ) {
	$uid = strtolower( sanitize_user( $uid, true ) );
	if ( '' === $uid ) { return array( false, array( 'Identifiant vide.' ) ); }
	$why = mciel_force_refus( $uid );
	if ( $why ) { return array( false, array( 'Refusé : ' . $why . '.' ) ); }
	$r    = array();
	$tout = true;
	$wp   = get_user_by( 'login', $uid );
	$mail = $wp ? $wp->user_email : '';
	if ( ! empty( $opt['prevenir'] ) && $mail ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		wp_mail( $mail, "[$site] Suppression de votre compte", "Bonjour,\n\nVotre compte « $uid » a été supprimé (site, NAS, applications et annuaires).\n" );
	}
	if ( ! empty( $opt['synology'] ) ) {
		$conn = mciel_connect( true );
		if ( is_wp_error( $conn ) ) { $r[] = '[Synology] ' . $conn->get_error_message(); $tout = false; }
		else {
			mciel_syncing( true );
			list( $l, ) = mciel_srv_supprimer_uid( $conn, mciel_base(), 'openldap', $uid );
			mciel_syncing( false );
			foreach ( $l as $x ) { $r[] = '[Synology] ' . $x; if ( 0 === strpos( $x, 'ÉCHEC' ) ) { $tout = false; } }
			ldap_unbind( $conn );
		}
	}
	$srv = mciel_serveurs();
	foreach ( (array) ( $opt['serveurs'] ?? array() ) as $id ) {
		if ( ! isset( $srv[ $id ] ) ) { continue; }
		$s    = $srv[ $id ];
		$nom  = $s['nom'] ? $s['nom'] : $s['hote'];
		$conn = mciel_srv_connect( $s );
		if ( is_wp_error( $conn ) ) { $r[] = '[' . $nom . '] ' . $conn->get_error_message(); $tout = false; continue; }
		list( $l, ) = mciel_srv_supprimer_uid( $conn, $s['base'], $s['type'], $uid );
		foreach ( $l as $x ) { $r[] = '[' . $nom . '] ' . $x; if ( 0 === strpos( $x, 'ÉCHEC' ) ) { $tout = false; } }
		ldap_unbind( $conn );
	}
	if ( ! empty( $opt['site'] ) ) {
		if ( $wp ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			mciel_syncing( true );
			$ok = wp_delete_user( $wp->ID, 'moi' === ( $opt['contenus'] ?? 'moi' ) ? get_current_user_id() : null );
			mciel_syncing( false );
			$r[] = '[Site] ' . ( $ok ? 'compte supprimé' : 'ÉCHEC suppression du compte' );
			if ( ! $ok ) { $tout = false; }
		} else {
			$r[] = '[Site] aucun compte « ' . $uid . ' »';
		}
	}
	delete_transient( 'mciel_ldap_exp' );
	$log = (array) get_option( 'mciel_suppr_log', array() );
	array_unshift( $log, array( time(), $uid, $wp ? $wp->display_name : $uid, 'FORCÉE — ' . implode( ' ; ', $r ), wp_get_current_user()->display_name ) );
	update_option( 'mciel_suppr_log', array_slice( $log, 0, 50 ), false );
	return array( $tout, $r );
}

/** Lecture des options de suppression forcée envoyées par un formulaire */
function mciel_force_opts_post() {
	return array(
		'synology' => ! empty( $_POST['f_synology'] ), // phpcs:ignore
		'serveurs' => array_map( 'sanitize_key', (array) wp_unslash( $_POST['f_serveurs'] ?? array() ) ), // phpcs:ignore
		'site'     => ! empty( $_POST['f_site'] ), // phpcs:ignore
		'contenus' => sanitize_key( wp_unslash( $_POST['contenus'] ?? 'moi' ) ), // phpcs:ignore
		'prevenir' => ! empty( $_POST['prevenir'] ), // phpcs:ignore
	);
}

/** Cases « où supprimer » (fiche du compte et outil par identifiant) */
function mciel_force_cases( $wp_existe = true ) {
	echo '<ul class="mciel-checks">';
	echo '<li><label><input type="checkbox" name="f_synology" value="1" checked><span>Annuaire LDAP du Synology<small>' . esc_html( (string) mciel_opt( 'hote' ) ) . ' — entrée et appartenance à tous les groupes (même si l\'entrée a déjà disparu)</small></span></label></li>';
	foreach ( mciel_serveurs() as $id => $s ) {
		if ( ! $s['actif'] ) { continue; }
		echo '<li><label><input type="checkbox" name="f_serveurs[]" value="' . esc_attr( $id ) . '" checked><span>' . esc_html( $s['nom'] ? $s['nom'] : $s['hote'] ) . '<small>' . esc_html( $s['hote'] . ' · ' . ( 'ad' === $s['type'] ? 'Active Directory' : 'OpenLDAP' ) . ' · ' . $s['base'] ) . '</small></span></label></li>';
	}
	echo '<li><label><input type="checkbox" name="f_site" value="1" checked><span>Compte du site (WordPress)<small>' . ( $wp_existe ? 'profil, abonnement, préférences' : 'aucun compte sur le site pour l\'instant' ) . '</small></span></label></li>';
	echo '</ul>';
	if ( ! mciel_serveurs() ) { echo '<p class="muted mciel-small">Autres serveurs LDAP : ajoutez-les dans l\'onglet « Serveurs LDAP ».</p>'; }
}

/* ------------------------------------------------------------------ */
/* Réglages des autres serveurs                                         */
/* ------------------------------------------------------------------ */
function mciel_serveurs_post() {
	$old = mciel_serveurs();
	$new = array();
	foreach ( (array) wp_unslash( $_POST['srv'] ?? array() ) as $id => $s ) { // phpcs:ignore
		$hote = preg_replace( '/[^A-Za-z0-9.:\[\]-]/', '', (string) ( $s['hote'] ?? '' ) );
		if ( '' === $hote || ! empty( $s['retirer'] ) ) { continue; }
		$id    = preg_match( '/^s[0-9a-f]{6,}$/', $id ) ? $id : 's' . substr( md5( $hote . microtime() ), 0, 8 );
		$pass  = (string) ( $s['pass'] ?? '' );
		$new[ $id ] = array(
			'nom'         => sanitize_text_field( $s['nom'] ?? '' ),
			'hote'        => $hote,
			'port'        => max( 1, min( 65535, (int) ( $s['port'] ?? 636 ) ) ),
			'chiffrement' => in_array( $s['chiffrement'] ?? '', array( 'ldaps', 'starttls', 'aucun' ), true ) ? $s['chiffrement'] : 'ldaps',
			'verif_cert'  => empty( $s['verif_cert'] ) ? 0 : 1,
			'bind_dn'     => sanitize_text_field( $s['bind_dn'] ?? '' ),
			'pass'        => '' !== $pass ? mciel_encrypt( $pass ) : ( $old[ $id ]['pass'] ?? '' ), /* vide : mot de passe inchangé */
			'base'        => sanitize_text_field( $s['base'] ?? '' ),
			'type'        => 'ad' === ( $s['type'] ?? '' ) ? 'ad' : 'openldap',
			'actif'       => empty( $s['actif'] ) ? 0 : 1,
		);
	}
	update_option( 'mciel_serveurs', $new, false );
	$msg = count( $new ) . ' serveur(s) enregistré(s).';
	$t   = sanitize_key( wp_unslash( $_POST['tester'] ?? '' ) ); // phpcs:ignore
	if ( $t && isset( $new[ $t ] ) ) {
		$c   = mciel_srv_connect( wp_parse_args( $new[ $t ], array() ) );
		$msg .= ' Test de « ' . ( $new[ $t ]['nom'] ?: $new[ $t ]['hote'] ) . ' » : ' . ( is_wp_error( $c ) ? $c->get_error_message() : 'connexion réussie.' );
		if ( ! is_wp_error( $c ) ) {
			$sr = @ldap_read( $c, $new[ $t ]['base'], '(objectClass=*)', array( 'dn' ) ); // phpcs:ignore
			$msg .= $sr ? ' Base de recherche trouvée.' : ' Base de recherche introuvable : ' . ldap_error( $c ) . '.';
			ldap_unbind( $c );
		}
		mciel_comptes_back( array( 'onglet' => 'serveurs' ), $msg, is_wp_error( $c ) ? 'err' : 'ok' );
	}
	mciel_comptes_back( array( 'onglet' => 'serveurs' ), $msg );
}

function mciel_serveurs_panel( $form ) {
	$srv   = mciel_serveurs();
	$srv[ 'n' . wp_rand( 1000, 9999 ) ] = array( 'nom' => '', 'hote' => '', 'port' => 636, 'chiffrement' => 'ldaps', 'verif_cert' => 0, 'bind_dn' => '', 'pass' => '', 'base' => '', 'type' => 'openldap', 'actif' => 1, 'nouveau' => 1 );
	?>
	<form method="post" class="panel mciel-srv"><?php $form( 'serveurs', '', 'serveurs' ); ?>
		<h2>Autres serveurs LDAP</h2>
		<p class="muted">Serveurs où un compte peut exister en plus de l'annuaire du Synology (<?php echo esc_html( (string) mciel_opt( 'hote' ) ); ?>) : un autre NAS, un OpenLDAP, un contrôleur de domaine Active Directory… Ils servent à la <b>suppression forcée</b> d'un compte (fiche « Gérer » et outil de l'onglet Comptes). Le compte d'administration doit pouvoir supprimer des comptes et modifier les groupes.</p>
		<?php foreach ( $srv as $id => $s ) : $n = ! empty( $s['nouveau'] ); ?>
		<fieldset class="mciel-srv-row">
			<legend><?php echo $n ? 'Ajouter un serveur' : esc_html( $s['nom'] ? $s['nom'] : $s['hote'] ); ?></legend>
			<div class="mciel-f3">
				<p><label>Nom <small>ex. « AD exemple.lan »</small><input name="srv[<?php echo esc_attr( $id ); ?>][nom]" value="<?php echo esc_attr( $s['nom'] ); ?>"></label></p>
				<p><label>Adresse du serveur <small>nom ou IP, sans ldap://</small><input name="srv[<?php echo esc_attr( $id ); ?>][hote]" value="<?php echo esc_attr( $s['hote'] ); ?>" placeholder="dc01.exemple.lan"></label></p>
				<p><label>Type d'annuaire<select name="srv[<?php echo esc_attr( $id ); ?>][type]"><option value="openldap"<?php selected( $s['type'], 'openldap' ); ?>>OpenLDAP / Synology (uid)</option><option value="ad"<?php selected( $s['type'], 'ad' ); ?>>Active Directory (sAMAccountName)</option></select></label></p>
				<p><label>Chiffrement<select name="srv[<?php echo esc_attr( $id ); ?>][chiffrement]"><option value="ldaps"<?php selected( $s['chiffrement'], 'ldaps' ); ?>>LDAPS (port 636)</option><option value="starttls"<?php selected( $s['chiffrement'], 'starttls' ); ?>>StartTLS (port 389)</option><option value="aucun"<?php selected( $s['chiffrement'], 'aucun' ); ?>>Aucun (déconseillé)</option></select></label></p>
				<p><label>Port<input type="number" name="srv[<?php echo esc_attr( $id ); ?>][port]" value="<?php echo (int) $s['port']; ?>" min="1" max="65535"></label></p>
				<p><label>Base de recherche <small>ex. dc=exemple,dc=lan</small><input name="srv[<?php echo esc_attr( $id ); ?>][base]" value="<?php echo esc_attr( $s['base'] ); ?>"></label></p>
				<p><label>Compte d'administration (DN) <small>ex. uid=root,cn=users,dc=… ou CN=Administrateur,CN=Users,DC=…</small><input name="srv[<?php echo esc_attr( $id ); ?>][bind_dn]" value="<?php echo esc_attr( $s['bind_dn'] ); ?>"></label></p>
				<p><label>Mot de passe <small><?php echo $s['pass'] ? 'enregistré (chiffré) ; vide = inchangé' : 'chiffré dans la base du site'; ?></small><input type="password" name="srv[<?php echo esc_attr( $id ); ?>][pass]" autocomplete="new-password"></label></p>
			</div>
			<p class="mciel-chips">
				<label class="mciel-chip"><input type="checkbox" name="srv[<?php echo esc_attr( $id ); ?>][actif]" value="1"<?php checked( $s['actif'] ); ?>> actif</label>
				<label class="mciel-chip"><input type="checkbox" name="srv[<?php echo esc_attr( $id ); ?>][verif_cert]" value="1"<?php checked( $s['verif_cert'] ); ?>> vérifier le certificat</label>
				<?php if ( ! $n ) : ?>
				<label class="mciel-chip"><input type="checkbox" name="srv[<?php echo esc_attr( $id ); ?>][retirer]" value="1"> retirer ce serveur</label>
				<button class="btn" name="tester" value="<?php echo esc_attr( $id ); ?>">Enregistrer et tester la connexion</button>
				<?php endif; ?>
			</p>
		</fieldset>
		<?php endforeach; ?>
		<p><button class="btn primary">Enregistrer les serveurs</button></p>
	</form>
	<?php
}

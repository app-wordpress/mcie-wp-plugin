<?php
/**
 * MCIE LDAP – page Réglages > Annuaire LDAP, test de connexion, colonne « AD » des utilisateurs.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'admin_menu', function () {
	add_options_page( 'Annuaire (AD / LDAP)', 'Annuaire LDAP', 'manage_options', 'mciel', 'mciel_page' );
} );

add_filter( 'plugin_action_links_' . plugin_basename( MCIEL_FILE ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=mciel' ) ) . '">Réglages</a>', '<a href="' . esc_url( admin_url( 'options-general.php?page=mciel#mciel-test' ) ) . '">Tester la connexion</a>' );
	return $links;
} );

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	if ( ! mciel_available() ) {
		echo '<div class="notice notice-error"><p><strong>MCIE LDAP</strong> : l\'extension PHP LDAP est absente. Sous Debian : <code>apt install php-ldap</code> puis redémarrer Apache ou PHP-FPM.</p></div>';
	} elseif ( ! mciel_opt( 'actif' ) ) {
		$screen = get_current_screen();
		if ( $screen && in_array( $screen->id, array( 'plugins', 'settings_page_mciel' ), true ) ) {
			echo '<div class="notice notice-info"><p><strong>MCIE LDAP</strong> est installé mais pas encore activé : configurez-le dans <a href="' . esc_url( admin_url( 'options-general.php?page=mciel' ) ) . '">Réglages > Annuaire LDAP</a>, testez, puis cochez « Activer ».</p></div>';
		}
	}
} );

add_action( 'admin_init', function () {
	register_setting( 'mciel', 'mciel_reglages', array(
		'type'              => 'array',
		'sanitize_callback' => 'mciel_sanitize',
	) );
} );

function mciel_sanitize( $in ) {
	$in  = (array) $in;
	$old = mciel_opt();
	$out = array(
		'actif'          => empty( $in['actif'] ) ? 0 : 1,
		'hote'           => isset( $in['hote'] ) ? preg_replace( '/[^A-Za-z0-9.\-:\[\]]/', '', $in['hote'] ) : $old['hote'],
		'port'           => isset( $in['port'] ) ? max( 1, min( 65535, (int) $in['port'] ) ) : $old['port'],
		'chiffrement'    => isset( $in['chiffrement'] ) && in_array( $in['chiffrement'], array( 'ldaps', 'starttls', 'aucun' ), true ) ? $in['chiffrement'] : 'ldaps',
		'verif_cert'     => empty( $in['verif_cert'] ) ? 0 : 1,
		'base_dn'        => isset( $in['base_dn'] ) ? sanitize_text_field( $in['base_dn'] ) : $old['base_dn'],
		'bind_dn'        => isset( $in['bind_dn'] ) ? sanitize_text_field( $in['bind_dn'] ) : $old['bind_dn'],
		'bind_pass'      => isset( $in['bind_pass'] ) && 0 === strpos( (string) $in['bind_pass'], 'enc:' ) ? $in['bind_pass'] : $old['bind_pass'], /* 2e passage de WordPress à la création */
		'netbios'        => isset( $in['netbios'] ) ? strtoupper( sanitize_key( $in['netbios'] ) ) : $old['netbios'],
		'domaine'        => isset( $in['domaine'] ) ? strtolower( preg_replace( '/[^A-Za-z0-9.\-]/', '', $in['domaine'] ) ) : $old['domaine'],
		'filtre'         => isset( $in['filtre'] ) && false !== strpos( $in['filtre'], '%s' ) ? trim( (string) $in['filtre'] ) : $old['filtre'],
		'groupe_requis'  => isset( $in['groupe_requis'] ) ? sanitize_text_field( $in['groupe_requis'] ) : '',
		'roles'          => isset( $in['roles'] ) ? sanitize_textarea_field( $in['roles'] ) : $old['roles'],
		'role_defaut'    => isset( $in['role_defaut'] ) && get_role( $in['role_defaut'] ) && 'administrator' !== $in['role_defaut'] ? $in['role_defaut'] : 'subscriber',
		'creer'          => empty( $in['creer'] ) ? 0 : 1,
		'lier_existants' => empty( $in['lier_existants'] ) ? 0 : 1,
		'lien_mdp'       => isset( $in['lien_mdp'] ) ? esc_url_raw( $in['lien_mdp'] ) : '',
		'timeout'        => isset( $in['timeout'] ) ? max( 1, min( 30, (int) $in['timeout'] ) ) : 5,
		'type'           => isset( $in['type'] ) && in_array( $in['type'], array( 'auto', 'ad', 'synology' ), true ) ? $in['type'] : 'auto',
		'auto_creer'     => empty( $in['auto_creer'] ) ? 0 : 1,
		'users_dn'       => isset( $in['users_dn'] ) ? sanitize_text_field( $in['users_dn'] ) : $old['users_dn'],
		'groups_dn'      => isset( $in['groups_dn'] ) ? sanitize_text_field( $in['groups_dn'] ) : $old['groups_dn'],
		'admin_dn'       => isset( $in['admin_dn'] ) ? sanitize_text_field( $in['admin_dn'] ) : $old['admin_dn'],
		'admin_pass'     => isset( $in['admin_pass'] ) && 0 === strpos( (string) $in['admin_pass'], 'enc:' ) ? $in['admin_pass'] : $old['admin_pass'],
		'groupe_principal' => isset( $in['groupe_principal'] ) ? sanitize_text_field( $in['groupe_principal'] ) : $old['groupe_principal'],
		'groupes_sup'    => isset( $in['groupes_sup'] ) ? sanitize_text_field( $in['groupes_sup'] ) : '',
		'uid_min'        => isset( $in['uid_min'] ) ? max( 1000, (int) $in['uid_min'] ) : $old['uid_min'],
		'shell'          => isset( $in['shell'] ) && preg_match( '#^/[A-Za-z0-9/_.-]+$#', $in['shell'] ) ? $in['shell'] : $old['shell'],
		'home_base'      => isset( $in['home_base'] ) && preg_match( '#^/[A-Za-z0-9/_.-]*$#', $in['home_base'] ) ? $in['home_base'] : $old['home_base'],
		'samba'          => empty( $in['samba'] ) ? 0 : 1,
		'mdp_min'        => isset( $in['mdp_min'] ) ? max( 6, min( 64, (int) $in['mdp_min'] ) ) : 10,
		'mdp_maj'        => empty( $in['mdp_maj'] ) ? 0 : 1,
		'mdp_chiffre'    => empty( $in['mdp_chiffre'] ) ? 0 : 1,
		'mdp_special'    => empty( $in['mdp_special'] ) ? 0 : 1,
		'mdp_nom'        => empty( $in['mdp_nom'] ) ? 0 : 1,
		'politique_tous' => empty( $in['politique_tous'] ) ? 0 : 1,
		'roles_groupes'  => empty( $in['roles_groupes'] ) ? 0 : 1,
		'roles_ignores'  => isset( $in['roles_ignores'] ) ? strtolower( sanitize_text_field( $in['roles_ignores'] ) ) : $old['roles_ignores'],
		'sync_wp'        => empty( $in['sync_wp'] ) ? 0 : 1,
		'sync_suppr'     => empty( $in['sync_suppr'] ) ? 0 : 1,
		'sync_creer'     => empty( $in['sync_creer'] ) ? 0 : 1,
		'groupes_roles'  => empty( $in['groupes_roles'] ) ? 0 : 1,
		'groupes_exclus' => isset( $in['groupes_exclus'] ) ? strtolower( sanitize_text_field( $in['groupes_exclus'] ) ) : $old['groupes_exclus'],
		'import_auto'    => empty( $in['import_auto'] ) ? 0 : 1,
		'profils_groupes' => isset( $in['profils_groupes'] ) ? sanitize_textarea_field( $in['profils_groupes'] ) : $old['profils_groupes'],
		'creer_groupes'  => empty( $in['creer_groupes'] ) ? 0 : 1,
		'gid_min'        => isset( $in['gid_min'] ) ? max( 1000, (int) $in['gid_min'] ) : $old['gid_min'],
		'domaines_email' => isset( $in['domaines_email'] ) ? strtolower( preg_replace( '/[^A-Za-z0-9.,\-]/', '', str_replace( array( '@', ' ' ), '', $in['domaines_email'] ) ) ) : '',
	);
	if ( isset( $in['admin_pass_new'] ) && '' !== $in['admin_pass_new'] ) {
		$out['admin_pass'] = mciel_encrypt( (string) $in['admin_pass_new'] );
	}
	if ( ! empty( $in['admin_pass_clear'] ) ) { $out['admin_pass'] = ''; }
	delete_option( 'mciel_type_detecte' );
	foreach ( array( $old, $out ) as $x ) { delete_transient( 'mciel_type_' . md5( $x['hote'] . ':' . $x['port'] . ':' . $x['chiffrement'] ) ); }
	if ( isset( $in['bind_pass_new'] ) && '' !== $in['bind_pass_new'] ) {
		$out['bind_pass'] = mciel_encrypt( (string) $in['bind_pass_new'] );
	}
	if ( ! empty( $in['bind_pass_clear'] ) ) { $out['bind_pass'] = ''; }
	return $out;
}

/** Test : liaison du compte de service, puis recherche facultative d'un utilisateur (sans son mot de passe) */
function mciel_run_test( $login ) {
	$lines = array();
	$conn  = mciel_connect();
	if ( is_wp_error( $conn ) ) { return array( false, array( $conn->get_error_message() ) ); }
	$lines[] = 'Connexion au serveur et liaison du compte de service : OK.';
	if ( '' !== $login ) {
		$login = mciel_normalize_login( $login );
		$e     = mciel_find_user( $conn, $login );
		if ( ! $e ) {
			$lines[] = 'Utilisateur « ' . $login . ' » : introuvable avec le filtre et la base indiqués.';
			ldap_unbind( $conn );
			return array( false, $lines );
		}
		$lines[] = 'Utilisateur trouvé : ' . $e['dn'];
		$lines[] = 'Nom : ' . mciel_entry_display( $e ) . ' · e-mail : ' . ( mciel_first( $e, 'mail' ) ? mciel_first( $e, 'mail' ) : '(vide)' );
		if ( ! mciel_is_syno() ) { $lines[] = ( (int) mciel_first( $e, 'useraccountcontrol' ) & 2 ) ? 'Compte DÉSACTIVÉ dans l\'annuaire.' : 'Compte actif.'; }
		$req = trim( (string) mciel_opt( 'groupe_requis' ) );
		$uid = mciel_entry_login( $e );
		if ( '' !== $req ) { $lines[] = 'Groupe requis : ' . ( mciel_in_group( $conn, $e['dn'], $req, $uid ) ? 'membre' : 'NON membre (connexion refusée)' ); }
		foreach ( mciel_role_map() as $m ) {
			$lines[] = 'Groupe ' . $m[0] . ' → ' . $m[1] . ' : ' . ( ! get_role( $m[1] ) ? 'rôle WordPress inexistant' : ( mciel_in_group( $conn, $e['dn'], $m[0], $uid ) ? 'membre' : 'non membre' ) );
		}
		$lines[] = 'Rôle WordPress attribué : ' . mciel_role_for( $conn, $e['dn'], $uid );
	}
	ldap_unbind( $conn );
	return array( true, $lines );
}

function mciel_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$o    = mciel_opt();
	$test = null;
	if ( isset( $_POST['mciel_test'] ) && check_admin_referer( 'mciel_test' ) ) {
		$test = mciel_run_test( isset( $_POST['mciel_login'] ) ? sanitize_text_field( wp_unslash( $_POST['mciel_login'] ) ) : '' );
	}
	if ( isset( $_POST['mciel_wtest'] ) && check_admin_referer( 'mciel_wtest' ) ) {
		$test = mciel_run_write_test();
	}
	if ( isset( $_POST['mciel_mkgroups'] ) && check_admin_referer( 'mciel_mkgroups' ) ) {
		$test = mciel_ensure_profile_groups();
	}
	if ( isset( $_POST['mciel_sync_now'] ) && check_admin_referer( 'mciel_sync_now' ) ) {
		$test = mciel_import_all();
	}
	if ( isset( $_POST['mciel_read_policy'] ) && check_admin_referer( 'mciel_read_policy' ) ) {
		$test = mciel_read_policy();
	}
	if ( isset( $_POST['mciel_new_role'] ) && check_admin_referer( 'mciel_new_role' ) ) {
		$test = mciel_admin_create_role( wp_unslash( $_POST['mciel_role_name'] ?? '' ), sanitize_key( wp_unslash( $_POST['mciel_role_copy'] ?? 'subscriber' ) ) ); // phpcs:ignore
	}
	if ( isset( $_POST['mciel_roles_backfill'] ) && check_admin_referer( 'mciel_roles_backfill' ) ) {
		$test = mciel_groups_for_existing_roles();
	}
	$roles = wp_roles()->get_names();
	?>
	<div class="wrap">
		<h1>Connexion à l'annuaire (Active Directory / LDAP Synology)</h1>
		<?php mciel_diag_box(); ?>
		<?php if ( $test ) : ?>
		<div class="notice <?php echo $test[0] ? 'notice-success' : 'notice-error'; ?>"><p><strong>Test :</strong></p><ul style="list-style:disc;margin-left:20px">
			<?php foreach ( $test[1] as $l ) : ?><li><?php echo esc_html( $l ); ?></li><?php endforeach; ?>
		</ul></div>
		<?php endif; ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'mciel' ); ?>
			<h2>Activation</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Connexion par l'annuaire</th><td><label><input type="checkbox" name="mciel_reglages[actif]" value="1" <?php checked( $o['actif'] ); ?>> Activer (testez d'abord la connexion ci-dessous)</label>
					<p class="description">Les comptes locaux WordPress (ex. : administrateur de secours) continuent de fonctionner.</p></td></tr>
			</table>
			<h2>Serveur</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="mciel-type">Type d'annuaire</label></th><td><select id="mciel-type" name="mciel_reglages[type]">
					<?php $det = get_option( 'mciel_type_detecte' ); ?>
					<option value="auto" <?php selected( $o['type'], 'auto' ); ?>>Détection automatique (recommandé)<?php echo is_array( $det ) ? ' – détecté : ' . ( 'ad' === $det['type'] ? 'Active Directory' : 'LDAP Synology' ) : ''; ?></option>
					<option value="ad" <?php selected( $o['type'], 'ad' ); ?>>Active Directory (Windows Server, Samba AD)</option>
					<option value="synology" <?php selected( $o['type'], 'synology' ); ?>>Serveur LDAP du Synology (LDAP Server / OpenLDAP)</option>
				</select>
					<p class="description">Synology : hôte = le NAS (ex. nas.exemple.lan), LDAPS 636 ou StartTLS 389, DN de base indiqué dans <em>LDAP Server &gt; Paramètres</em> (ex. dc=exemple,dc=lan), filtre <code>(&amp;(objectClass=posixAccount)(uid=%s))</code>.</p></td></tr>
				<tr><th scope="row"><label for="mciel-hote">Contrôleur de domaine</label></th><td><input id="mciel-hote" class="regular-text" name="mciel_reglages[hote]" value="<?php echo esc_attr( $o['hote'] ); ?>">
					<p class="description">Nom DNS (recommandé, doit correspondre au certificat) ou adresse IP, ex. dc01.exemple.lan / 192.168.10.10.</p></td></tr>
				<tr><th scope="row">Chiffrement et port</th><td>
					<select name="mciel_reglages[chiffrement]">
						<option value="ldaps" <?php selected( $o['chiffrement'], 'ldaps' ); ?>>LDAPS (port 636) – recommandé</option>
						<option value="starttls" <?php selected( $o['chiffrement'], 'starttls' ); ?>>LDAP + StartTLS (port 389)</option>
						<option value="aucun" <?php selected( $o['chiffrement'], 'aucun' ); ?>>Sans chiffrement (port 389) – déconseillé</option>
					</select>
					<input class="small-text" type="number" name="mciel_reglages[port]" value="<?php echo (int) $o['port']; ?>" aria-label="Port">
					<p><label><input type="checkbox" name="mciel_reglages[verif_cert]" value="1" <?php checked( $o['verif_cert'] ); ?>> Vérifier le certificat du serveur</label></p>
					<p class="description">Sans chiffrement, les mots de passe circulent en clair sur le réseau. Décochez la vérification uniquement en lab avec un certificat auto-signé ; en production, installez la racine de l'autorité de certification sur le serveur web.</p></td></tr>
				<tr><th scope="row"><label for="mciel-timeout">Délai maximal</label></th><td><input id="mciel-timeout" class="small-text" type="number" name="mciel_reglages[timeout]" value="<?php echo (int) $o['timeout']; ?>"> secondes</td></tr>
			</table>
			<h2>Annuaire</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="mciel-dom">Domaine</label></th><td><input id="mciel-dom" class="regular-text" name="mciel_reglages[domaine]" value="<?php echo esc_attr( $o['domaine'] ); ?>"> NetBIOS <input class="small-text" style="width:9em" name="mciel_reglages[netbios]" value="<?php echo esc_attr( $o['netbios'] ); ?>">
					<p class="description">Les formes <code><?php echo esc_html( $o['netbios'] ); ?>\jdupont</code> et <code>jdupont@<?php echo esc_html( $o['domaine'] ); ?></code> sont acceptées.</p></td></tr>
				<tr><th scope="row"><label for="mciel-base">DN de base</label></th><td><input id="mciel-base" class="large-text" name="mciel_reglages[base_dn]" value="<?php echo esc_attr( $o['base_dn'] ); ?>">
					<p class="description">Ex. DC=exemple,DC=lan, ou une OU précise : OU=Utilisateurs,DC=exemple,DC=lan.</p></td></tr>
				<tr><th scope="row"><label for="mciel-bind">Compte de service</label></th><td><input id="mciel-bind" class="large-text" name="mciel_reglages[bind_dn]" value="<?php echo esc_attr( $o['bind_dn'] ); ?>" autocomplete="off">
					<p class="description">AD : compte standard en lecture seule, ex. svc-wordpress@exemple.lan. Synology : DN complet (ex. uid=svc-wordpress,cn=users,dc=exemple,dc=lan) ou vide pour utiliser le compte d'administration ci-dessous.</p></td></tr>
				<tr><th scope="row"><label for="mciel-pass">Mot de passe du compte de service</label></th><td>
					<?php if ( defined( 'MCIE_LDAP_BIND_PASS' ) ) : ?>
						<p>Défini dans <code>wp-config.php</code> (constante MCIE_LDAP_BIND_PASS).</p>
					<?php else : ?>
						<input id="mciel-pass" type="password" class="regular-text" name="mciel_reglages[bind_pass_new]" value="" autocomplete="new-password" placeholder="<?php echo $o['bind_pass'] ? '•••••••• (enregistré, laisser vide pour conserver)' : ''; ?>">
						<?php if ( $o['bind_pass'] ) : ?><label><input type="checkbox" name="mciel_reglages[bind_pass_clear]" value="1"> Effacer</label><?php endif; ?>
						<p class="description">Stocké chiffré en base. Plus sûr : <code>define( 'MCIE_LDAP_BIND_PASS', '…' );</code> dans wp-config.php.</p>
					<?php endif; ?></td></tr>
				<tr><th scope="row"><label for="mciel-filtre">Filtre utilisateur</label></th><td><input id="mciel-filtre" class="large-text code" name="mciel_reglages[filtre]" value="<?php echo esc_attr( $o['filtre'] ); ?>">
					<p class="description"><code>%s</code> = identifiant saisi (échappé automatiquement).</p></td></tr>
			</table>
			<h2>Comptes et rôles</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Création des comptes</th><td>
					<label><input type="checkbox" name="mciel_reglages[creer]" value="1" <?php checked( $o['creer'] ); ?>> Créer le compte WordPress à la première connexion</label><br>
					<label><input type="checkbox" name="mciel_reglages[lier_existants]" value="1" <?php checked( $o['lier_existants'] ); ?>> Relier un compte WordPress existant du même identifiant</label>
					<p class="description">Laissez la deuxième case décochée tant que des comptes locaux portent les mêmes noms que des comptes AD (risque de prise de contrôle).</p></td></tr>
				<tr><th scope="row"><label for="mciel-req">Groupe requis</label></th><td><input id="mciel-req" class="large-text" name="mciel_reglages[groupe_requis]" value="<?php echo esc_attr( $o['groupe_requis'] ); ?>" placeholder="CN=GG_Intranet,OU=Groupes,DC=exemple,DC=lan">
					<p class="description">Facultatif : seuls les membres de ce groupe (groupes imbriqués compris) peuvent se connecter.</p></td></tr>
				<tr><th scope="row"><label for="mciel-roles">Groupes → rôles</label></th><td><textarea id="mciel-roles" class="large-text code" rows="5" name="mciel_reglages[roles]"><?php echo esc_textarea( $o['roles'] ); ?></textarea>
					<p class="description">Une ligne par groupe : <code>DN du groupe | rôle</code>, du rôle le plus fort au plus faible (le premier groupe trouvé l'emporte). Rôles disponibles : <?php echo esc_html( implode( ', ', array_keys( $roles ) ) ); ?>. Un administrateur WordPress n'est jamais rétrogradé.</p></td></tr>
				<tr><th scope="row"><label for="mciel-def">Rôle par défaut</label></th><td><select id="mciel-def" name="mciel_reglages[role_defaut]">
					<?php foreach ( $roles as $k => $l ) : if ( 'administrator' === $k ) { continue; } ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $o['role_defaut'], $k ); ?>><?php echo esc_html( translate_user_role( $l ) ); ?></option><?php endforeach; ?>
				</select></td></tr>
				<tr><th scope="row"><label for="mciel-lien">Lien « changer mon mot de passe »</label></th><td><input id="mciel-lien" class="large-text" name="mciel_reglages[lien_mdp]" value="<?php echo esc_attr( $o['lien_mdp'] ); ?>" placeholder="https://rds01.exemple.lan/RDWeb/Pages/fr-FR/password.aspx">
					<p class="description">Facultatif : affiché sur l'écran de connexion et quand le mot de passe AD a expiré (ex. page RD Web Access).</p></td></tr>
			</table>
			<h2>Création des comptes à l'inscription (serveur LDAP du Synology)</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Création automatique</th><td><label><input type="checkbox" name="mciel_reglages[auto_creer]" value="1" <?php checked( $o['auto_creer'] ); ?>> Créer le compte sur le serveur LDAP dès l'envoi du formulaire d'inscription du site</label>
					<p class="description">Le formulaire demande alors un mot de passe ; le compte (annuaire + WordPress) est utilisable tout de suite sur le site et sur les applications Synology. Nécessite le type « Serveur LDAP du Synology ». Testez l'écriture ci-dessous avant d'activer.</p></td></tr>
				<tr><th scope="row"><label for="mciel-adm">Compte d'administration LDAP</label></th><td><input id="mciel-adm" class="large-text" name="mciel_reglages[admin_dn]" value="<?php echo esc_attr( $o['admin_dn'] ); ?>" autocomplete="off">
					<p class="description">Compte autorisé à créer des entrées : « Bind DN » affiché dans <em>LDAP Server &gt; Paramètres</em> (ex. uid=root,cn=users,dc=exemple,dc=lan).</p></td></tr>
				<tr><th scope="row"><label for="mciel-admp">Mot de passe d'administration</label></th><td>
					<?php if ( defined( 'MCIE_LDAP_ADMIN_PASS' ) ) : ?>
						<p>Défini dans <code>wp-config.php</code> (constante MCIE_LDAP_ADMIN_PASS).</p>
					<?php else : ?>
						<input id="mciel-admp" type="password" class="regular-text" name="mciel_reglages[admin_pass_new]" value="" autocomplete="new-password" placeholder="<?php echo $o['admin_pass'] ? '•••••••• (enregistré, laisser vide pour conserver)' : ''; ?>">
						<?php if ( $o['admin_pass'] ) : ?><label><input type="checkbox" name="mciel_reglages[admin_pass_clear]" value="1"> Effacer</label><?php endif; ?>
						<p class="description">Stocké chiffré en base. Plus sûr : <code>define( 'MCIE_LDAP_ADMIN_PASS', '…' );</code> dans wp-config.php.</p>
					<?php endif; ?></td></tr>
				<tr><th scope="row"><label for="mciel-udn">Conteneurs</label></th><td>
					<p><label>Utilisateurs <input id="mciel-udn" class="large-text" name="mciel_reglages[users_dn]" value="<?php echo esc_attr( $o['users_dn'] ); ?>"></label></p>
					<p><label>Groupes <input class="large-text" name="mciel_reglages[groups_dn]" value="<?php echo esc_attr( $o['groups_dn'] ); ?>"></label></p></td></tr>
				<tr><th scope="row"><label for="mciel-gp">Groupes</label></th><td>
					Principal <input id="mciel-gp" class="regular-text" name="mciel_reglages[groupe_principal]" value="<?php echo esc_attr( $o['groupe_principal'] ); ?>">
					<p style="margin-top:8px">Supplémentaires <input class="large-text" name="mciel_reglages[groupes_sup]" value="<?php echo esc_attr( $o['groupes_sup'] ); ?>" placeholder="inscrits, etudiants"></p>
					<p class="description">Noms (cn) des groupes LDAP, séparés par des virgules. Donnez les droits sur les applications et dossiers partagés à ces groupes dans DSM ; un groupe dédié (ex. « inscrits ») permet de limiter ce que les nouveaux comptes peuvent ouvrir.</p></td></tr>
				<tr><th scope="row"><label for="mciel-pg">Profils → groupes</label></th><td><textarea id="mciel-pg" class="large-text code" rows="7" name="mciel_reglages[profils_groupes]"><?php echo esc_textarea( $o['profils_groupes'] ); ?></textarea>
					<p class="description">Une ligne par profil du formulaire d'inscription : <code>profil | groupe</code> (plusieurs groupes séparés par des virgules). Le compte est ajouté à ces groupes en plus du groupe principal.
					<?php if ( function_exists( 'mcie_signup_profiles' ) ) : ?><br>Profils du formulaire : <?php echo esc_html( implode( ' · ', array_map( function ( $k, $l ) { return $k . ' (' . $l . ')'; }, array_keys( mcie_signup_profiles() ), mcie_signup_profiles() ) ) ); ?>.<?php endif; ?></p>
					<p><label><input type="checkbox" name="mciel_reglages[creer_groupes]" value="1" <?php checked( $o['creer_groupes'] ); ?>> Créer sur le Synology les groupes qui n'existent pas encore</label> · gidNumber minimal <input class="small-text" style="width:8em" type="number" name="mciel_reglages[gid_min]" value="<?php echo (int) $o['gid_min']; ?>"></p>
					<p class="description">Donnez ensuite à chaque groupe ses droits dans DSM (Panneau de configuration > Groupe > Applications / Dossiers partagés).</p></td></tr>
				<tr><th scope="row">Attributs POSIX</th><td>
					uidNumber minimal <input class="small-text" style="width:8em" type="number" name="mciel_reglages[uid_min]" value="<?php echo (int) $o['uid_min']; ?>">
					· Shell <input class="regular-text" style="width:9em" name="mciel_reglages[shell]" value="<?php echo esc_attr( $o['shell'] ); ?>">
					· Dossiers personnels <input class="regular-text" style="width:9em" name="mciel_reglages[home_base]" value="<?php echo esc_attr( $o['home_base'] ); ?>">
					<p><label><input type="checkbox" name="mciel_reglages[samba]" value="1" <?php checked( $o['samba'] ); ?>> Préparer l'accès SMB (sambaSamAccount) si le domaine Samba du Synology est trouvé</label></p></td></tr>
				<tr><th scope="row">Sécurité</th><td>
					<p style="margin-top:8px">Adresses autorisées <input class="large-text" name="mciel_reglages[domaines_email]" value="<?php echo esc_attr( $o['domaines_email'] ); ?>" placeholder="esup.fr, inframcie.fr"></p>
					<p class="description">Facultatif mais conseillé : seuls ces domaines d'e-mail peuvent créer un compte automatiquement. Le formulaire garde ses protections (anti-robot, 3 envois par heure et par adresse IP).</p></td></tr>
			</table>
			<h2>Politique des mots de passe (identique au Synology)</h2>
			<?php $pl = get_option( 'mciel_politique_lue' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Règles</th><td>
					Longueur minimale <input class="small-text" type="number" min="6" max="64" name="mciel_reglages[mdp_min]" value="<?php echo (int) $o['mdp_min']; ?>"> caractères<?php echo ! empty( $pl['min'] ) ? ' <em>(lue sur le Synology : ' . (int) $pl['min'] . ')</em>' : ''; ?><br>
					<label><input type="checkbox" name="mciel_reglages[mdp_maj]" value="1" <?php checked( $o['mdp_maj'] ); ?>> Inclure des majuscules et des minuscules</label><br>
					<label><input type="checkbox" name="mciel_reglages[mdp_chiffre]" value="1" <?php checked( $o['mdp_chiffre'] ); ?>> Inclure des chiffres</label><br>
					<label><input type="checkbox" name="mciel_reglages[mdp_special]" value="1" <?php checked( $o['mdp_special'] ); ?>> Inclure des caractères spéciaux</label><br>
					<label><input type="checkbox" name="mciel_reglages[mdp_nom]" value="1" <?php checked( $o['mdp_nom'] ); ?>> Exclure le nom d'utilisateur (identifiant, prénom, nom)</label>
					<p class="description">Cochez les mêmes cases que dans DSM &gt; LDAP Server &gt; Paramètres &gt; Politique de mot de passe. Ces règles sont affichées et vérifiées en direct dans le formulaire d'inscription et la page « Mot de passe oublié ».</p>
					<p><label><input type="checkbox" name="mciel_reglages[politique_tous]" value="1" <?php checked( $o['politique_tous'] ); ?>> Appliquer aussi cette politique aux comptes locaux WordPress</label></p></td></tr>
			</table>
			<h2>Rôles WordPress → groupes du Synology</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Création des groupes</th><td>
					<label><input type="checkbox" name="mciel_reglages[roles_groupes]" value="1" <?php checked( $o['roles_groupes'] ); ?>> Quand un rôle est créé dans WordPress (ci-dessous ou par une autre extension), créer le groupe LDAP correspondant sur le Synology</label>
					<p style="margin-top:8px">Rôles sans groupe : <input class="large-text" name="mciel_reglages[roles_ignores]" value="<?php echo esc_attr( $o['roles_ignores'] ); ?>"></p>
					<p class="description">Le groupe porte le nom du rôle (ex. rôle « chef_projet » → groupe « chef_projet »). Donner ou retirer ce rôle à un compte de l'annuaire l'ajoute ou le retire du groupe. Supprimer le rôle conserve le groupe sur le Synology.</p></td></tr>
			</table>
			<h2>Synchronisation WordPress ↔ annuaire (Synology)</h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row">WordPress → Synology</th><td>
					<label><input type="checkbox" name="mciel_reglages[sync_wp]" value="1" <?php checked( $o['sync_wp'] ); ?>> Envoyer à l'annuaire les modifications des comptes reliés : prénom, nom, nom affiché, e-mail, mot de passe, groupes et rôles « Groupe : … »</label><br>
					<label><input type="checkbox" name="mciel_reglages[sync_suppr]" value="1" <?php checked( $o['sync_suppr'] ); ?>> Supprimer le compte de l'annuaire quand il est supprimé dans WordPress</label><br>
					<label><input type="checkbox" name="mciel_reglages[sync_creer]" value="1" <?php checked( $o['sync_creer'] ); ?>> Proposer de créer aussi dans l'annuaire les comptes ajoutés dans Comptes &gt; Ajouter</label>
					<p class="description">Le compte d'administration LDAP (Bind DN) n'est jamais modifié ni supprimé. Les comptes WordPress locaux non reliés ne sont pas concernés.</p></td></tr>
				<tr><th scope="row">Synology → WordPress</th><td>
					<label><input type="checkbox" name="mciel_reglages[groupes_roles]" value="1" <?php checked( $o['groupes_roles'] ); ?>> Créer un rôle WordPress « Groupe : nom » pour chaque groupe LDAP, attribué selon l'appartenance au groupe</label>
					<p style="margin-top:8px">Groupes sans rôle : <input class="regular-text" name="mciel_reglages[groupes_exclus]" value="<?php echo esc_attr( $o['groupes_exclus'] ); ?>"></p>
					<label><input type="checkbox" name="mciel_reglages[import_auto]" value="1" <?php checked( $o['import_auto'] ); ?>> Importer et mettre à jour les comptes et les groupes de l'annuaire chaque heure</label>
					<p class="description">Les rôles « Groupe : … » s'ajoutent au rôle principal (abonné, éditeur, technicien…) ; utilisez-les pour réserver des pages ou des droits. Les comptes absents de l'annuaire sont signalés, jamais supprimés automatiquement.</p></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2>Lire la politique du Synology</h2>
		<form method="post">
			<?php wp_nonce_field( 'mciel_read_policy' ); ?>
			<p>Récupère ce que le LDAP Server publie de sa politique (longueur minimale, durée de validité, verrouillage…). La longueur minimale trouvée est appliquée au site ; les autres règles se cochent ci-dessus.</p>
			<p><button class="button" name="mciel_read_policy" value="1">Lire la politique du Synology</button></p>
		</form>

		<h2>Créer un rôle (et son groupe sur le Synology)</h2>
		<form method="post">
			<?php wp_nonce_field( 'mciel_new_role' ); ?>
			<p><input class="regular-text" name="mciel_role_name" placeholder="Nom du rôle, ex. Chef de projet" required>
			avec les droits de <select name="mciel_role_copy"><?php foreach ( wp_roles()->get_names() as $k => $l ) : if ( 'administrator' === $k ) { continue; } ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $k, 'subscriber' ); ?>><?php echo esc_html( translate_user_role( $l ) ); ?></option><?php endforeach; ?></select>
			<button class="button button-primary" name="mciel_new_role" value="1">Créer le rôle</button></p>
		</form>
		<form method="post">
			<?php wp_nonce_field( 'mciel_roles_backfill' ); ?>
			<p><button class="button" name="mciel_roles_backfill" value="1">Créer les groupes des rôles existants</button> <span class="description">Pour les rôles créés avant cette version (hors rôles standard).</span></p>
		</form>

		<h2>Synchroniser maintenant</h2>
		<form method="post">
			<?php wp_nonce_field( 'mciel_sync_now' ); ?>
			<p>Crée les rôles « Groupe : … », importe les nouveaux comptes du Synology et met à jour les noms, e-mails et groupes des comptes reliés.</p>
			<p><button class="button button-primary" name="mciel_sync_now" value="1">Synchroniser maintenant</button></p>
			<?php $last = get_option( 'mciel_derniere_synchro' ); if ( is_array( $last ) ) : ?>
			<p class="description">Dernière synchronisation : <?php echo esc_html( wp_date( 'd/m/Y H:i', (int) $last['le'] ) ); ?> — <?php echo esc_html( (string) ( $last['lignes'][0] ?? '' ) ); ?></p>
			<?php endif; ?>
		</form>

		<h2>Tester la création de comptes</h2>
		<form method="post">
			<?php wp_nonce_field( 'mciel_wtest' ); ?>
			<p>Vérifie le compte d'administration, les conteneurs, les groupes, le prochain uidNumber et le domaine Samba, <strong>sans rien créer</strong>.</p>
			<p><button class="button button-secondary" name="mciel_wtest" value="1">Tester l'écriture</button></p>
		</form>
		<h2>Groupes des profils</h2>
		<form method="post">
			<?php wp_nonce_field( 'mciel_mkgroups' ); ?>
			<p>Crée maintenant sur le serveur LDAP les groupes de la table « Profils → groupes » qui n'existent pas encore, pour leur donner leurs droits dans DSM avant les premières inscriptions. Les groupes existants ne sont pas modifiés.</p>
			<p><button class="button button-secondary" name="mciel_mkgroups" value="1">Créer les groupes manquants</button></p>
		</form>

		<h2>Tester la connexion</h2>
		<form method="post">
			<?php wp_nonce_field( 'mciel_test' ); ?>
			<p>Enregistrez d'abord les réglages. Le test lie le compte de service puis, si vous indiquez un identifiant, recherche l'utilisateur et ses groupes (sans son mot de passe).</p>
			<p><input class="regular-text" name="mciel_login" placeholder="Identifiant à rechercher (facultatif), ex. jdupont"> <button class="button button-secondary" name="mciel_test" value="1">Tester</button></p>
		</form>
	</div>
	<?php
}

/* Colonne « AD » dans la liste des utilisateurs */
add_filter( 'manage_users_columns', function ( $c ) { $c['mciel'] = 'AD'; return $c; } );
add_filter( 'manage_users_custom_column', function ( $v, $col, $uid ) {
	return 'mciel' === $col ? ( mciel_is_linked( $uid ) ? '<span title="' . esc_attr( get_user_meta( $uid, 'mciel_dn', true ) ) . '">✔ annuaire</span>' : '—' ) : $v;
}, 10, 3 );

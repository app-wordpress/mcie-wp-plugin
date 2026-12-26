<?php
/**
 * MCIE Assistance – rôles de l'application, reliés aux groupes du Synology (via MCIE LDAP).
 *
 *   Technicien (niveau 1)                          (mciea_tech_n1, groupe support-n1)
 *   Administrateur Comptes et applications (niv. 2) (mciea_tech_n2, groupe support-n2)
 *   Administrateur WordPress (niveau 3)            (mciea_tech_n3, groupe admins-wordpress)
 *   Demandeur assistance                           (mciea_demandeur)
 *   Les administrateurs du site gèrent l'assistance (réglages, rôles, base de connaissances).
 *
 * Chaque rôle est relié à un groupe du LDAP Server du Synology (nom modifiable) : donner le rôle
 * ajoute le compte au groupe ; ajouter le compte au groupe sur le Synology donne le rôle
 * (à la connexion et à l'import horaire de MCIE LDAP).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCIEA_ROLES_VERSION', '3' ); /* 2 : administrators ; 3 : techniciens N1, N2, N3 et administrateurs systèmes et réseaux */
define( 'MCIEA_CAP_GERER', 'mciea_gerer' );      /* réglages, rôles, base de connaissances */
define( 'MCIEA_CAP_DEMANDER', 'mciea_demander' ); /* ouvrir des demandes (si l'accès est restreint) */

function mciea_app_roles() {
	return array(
		'mciea_tech_n3'   => array( 'Niveau 3 – Système et réseau Synology', 'support-n3-systeme', 'Niveau 3 : NAS Synology, annuaire, réseau, serveurs et sécurité ; base de connaissances niveaux 1 à 3. Le site WordPress relève du niveau 3 « Administrateur WordPress » (groupe support-n3-wordpress).' ),
		'mciea_tech_n2'   => array( 'Administrateur Utilisateurs et applications (niveau 2)', 'support-n2', 'Niveau 2 : gère uniquement les comptes (Utilisateurs et applications) et les applications du Synology ; base de connaissances niveaux 1 et 2.' ),
		'mciea_tech_n1'   => array( 'Technicien (niveau 1)', 'support-n1', 'Niveau 1 : support de proximité, premier diagnostic, escalade ; base de connaissances niveau 1.' ),
		'mciea_demandeur' => array( 'Demandeur assistance', 'assistance-demandeurs', 'Ouvre des demandes d\'assistance et suit leur traitement.' ),
	);
}

/** Groupe choisi pour un rôle */
function mciea_role_group( $slug ) {
	$g = (array) get_option( 'mciea_role_groupes', array() );
	$d = mciea_app_roles();
	if ( 'mciea_admin' === $slug && ( $g[ $slug ] ?? '' ) === 'assistance-admins' ) { return 'administrators'; } /* ancien réglage 1.6.0 */
	return isset( $g[ $slug ] ) && '' !== $g[ $slug ] ? $g[ $slug ] : ( $d[ $slug ][1] ?? '' );
}

/** Capacités de chaque rôle */
function mciea_role_caps( $slug ) {
	$tech = array_fill_keys( mciea_caps(), true );
	switch ( $slug ) {
		case 'mciea_admin':     return array_merge( $tech, array( MCIEA_CAP_GERER => true, MCIEA_CAP_DEMANDER => true, 'list_users' => true ) );
		case 'mciea_admin_sr':  return array_merge( $tech, array( MCIEA_CAP_DEMANDER => true, 'mciea_kb_niveau_3' => true ) );
		/* N3 Système et réseau Synology : N2 + base niveau 3 (sans administration WordPress, 1.25.0) */
		case 'mciea_tech_n3':   return array_merge( $tech, array( MCIEA_CAP_GERER => true, MCIEA_CAP_DEMANDER => true, 'mciea_kb_niveau_3' => true, 'mciel_comptes' => true, 'list_users' => true ) );
		/* N3 Administrateur WordPress (rôle mcie_dev_web de MCIE LDAP) : droits d'assistance du niveau 3 */
		case 'mcie_dev_web':    return array_merge( $tech, array( MCIEA_CAP_GERER => true, MCIEA_CAP_DEMANDER => true, 'mciea_kb_niveau_3' => true, 'mciel_comptes' => true, 'list_users' => true ) );
		/* N2 : N1 + Comptes et applications */
		case 'mciea_tech_n2':   return array_merge( $tech, array( MCIEA_CAP_GERER => true, MCIEA_CAP_DEMANDER => true, 'mciea_kb_niveau_2' => true, 'mciel_comptes' => true, 'list_users' => true ) );
		case 'mciea_tech_n1':   return array_merge( $tech, array( MCIEA_CAP_DEMANDER => true, 'mciea_kb_niveau_1' => true ) );
		case 'mcie_technicien': return array_merge( $tech, array( MCIEA_CAP_DEMANDER => true ) );
		default:                return array( 'read' => true, MCIEA_CAP_DEMANDER => true );
	}
}

/** Droits WordPress du niveau 3 : ceux d'un administrateur WordPress (éditeur + extensions, thèmes, cache) */
function mciea_caps_wp_n3() {
	if ( function_exists( 'mciel_devweb_caps' ) ) { return mciel_devweb_caps(); }
	$ed = get_role( 'editor' );
	return array_merge( $ed ? $ed->capabilities : array( 'read' => true ), array( 'edit_theme_options' => true, 'install_plugins' => true, 'activate_plugins' => true, 'update_plugins' => true, 'install_themes' => true, 'update_themes' => true, 'mcie_dev_web' => true ) );
}

/* Droits mis à jour sur les rôles existants : tous les comptes de chaque niveau en profitent */
add_action( 'init', function () {
	if ( get_option( 'mciea_caps_niveaux_v' ) === '3' ) { return; } /* 3 : N2 et N3 administrateurs de l'assistance */
	foreach ( array( 'mciea_tech_n1', 'mciea_tech_n2', 'mciea_tech_n3' ) as $slug ) {
		$role = get_role( $slug );
		if ( ! $role ) { add_role( $slug, mciea_app_roles()[ $slug ][0], mciea_role_caps( $slug ) ); continue; }
		foreach ( mciea_role_caps( $slug ) as $c => $on ) { if ( $on ) { $role->add_cap( $c ); } }
	}
	update_option( 'mciea_caps_niveaux_v', '3', false );
}, 25 );

/* Niveau 3 = Administrateurs WordPress : l'ancien groupe support-n3 est remplacé par admins-wordpress */
add_action( 'init', function () {
	if ( get_option( 'mciea_n3_wp_v' ) === '1' ) { return; }
	update_option( 'mciea_n3_wp_v', '1', false );
	$g = (array) get_option( 'mciea_role_groupes', array() );
	if ( ( $g['mciea_tech_n3'] ?? '' ) === 'support-n3' ) { $g['mciea_tech_n3'] = 'admins-wordpress'; update_option( 'mciea_role_groupes', $g ); }
	global $wpdb;
	$wpdb->update( $wpdb->postmeta, array( 'meta_value' => 'admins-wordpress' ), array( 'meta_key' => '_mciea_groupe', 'meta_value' => 'support-n3' ) ); // phpcs:ignore
	if ( function_exists( 'mciel_link_role_group' ) ) { mciel_link_role_group( 'mciea_tech_n3', 'admins-wordpress', 'MCIE Assistance : Administrateur WordPress (niveau 3)' ); }
	foreach ( array( 'mciea_tech_n1', 'mciea_tech_n2', 'mciea_tech_n3' ) as $slug ) { $r = get_role( $slug ); if ( $r ) { wp_roles()->roles[ $slug ]['name'] = mciea_app_roles()[ $slug ][0]; } }
	update_option( wp_roles()->role_key, wp_roles()->roles );
	wp_schedule_single_event( time() + 30, 'mciea_niveaux_tous' ); /* membres de support-n3 recopiés dans admins-wordpress */
	if ( function_exists( 'mciea_kb_flush' ) ) { mciea_kb_flush(); }
}, 26 );

/*
 * 1.25.0 – Niveau 3 en deux sous-catégories :
 *   - Système et réseau Synology : rôle mciea_tech_n3 ↔ groupe support-n3-systeme ;
 *   - Administrateur WordPress   : rôle mcie_dev_web ↔ groupe support-n3-wordpress (ancien admins-wordpress, renommé par MCIE LDAP).
 * Les anciens niveaux 3 (administrateurs WordPress) gardent leurs droits : ils reçoivent le rôle Administrateur WordPress
 * et quittent le rôle « Système et réseau » (qui n'a plus les droits WordPress). Aucun compte n'est supprimé.
 */
add_action( 'init', function () {
	if ( get_option( 'mciea_n3_split_v' ) === '1' || ! get_role( 'mciea_tech_n3' ) ) { return; }
	update_option( 'mciea_n3_split_v', '1', false );
	$g = (array) get_option( 'mciea_role_groupes', array() );
	if ( in_array( $g['mciea_tech_n3'] ?? '', array( '', 'admins-wordpress', 'support-n3' ), true ) ) { $g['mciea_tech_n3'] = 'support-n3-systeme'; update_option( 'mciea_role_groupes', $g ); }
	$map = (array) get_option( 'mciel_ldap_roles', array() );
	if ( isset( $map['mciea_tech_n3'] ) && in_array( $map['mciea_tech_n3'], array( 'admins-wordpress', 'support-n3' ), true ) ) { unset( $map['mciea_tech_n3'] ); update_option( 'mciel_ldap_roles', $map, false ); }
	/* anciens niveaux 3 = administrateurs WordPress */
	$dev = get_role( 'mcie_dev_web' ) ? 'mcie_dev_web' : '';
	foreach ( get_users( array( 'role' => 'mciea_tech_n3', 'fields' => 'ID' ) ) as $id ) {
		$u = get_userdata( $id );
		if ( ! $u || ! $dev ) { continue; }
		if ( ! in_array( $dev, (array) $u->roles, true ) ) { $u->add_role( $dev ); }
		$u->remove_role( 'mciea_tech_n3' );
	}
	/* droits du rôle Système et réseau : sans administration WordPress */
	$r = get_role( 'mciea_tech_n3' );
	$garde = mciea_role_caps( 'mciea_tech_n3' );
	foreach ( array_keys( mciea_caps_wp_n3() ) as $cap ) { if ( empty( $garde[ $cap ] ) && 'read' !== $cap ) { $r->remove_cap( $cap ); } }
	foreach ( $garde as $c => $on ) { if ( $on ) { $r->add_cap( $c ); } }
	wp_roles()->roles['mciea_tech_n3']['name'] = mciea_app_roles()['mciea_tech_n3'][0];
	if ( isset( wp_roles()->roles['mciea_tech_n2'] ) ) { wp_roles()->roles['mciea_tech_n2']['name'] = mciea_app_roles()['mciea_tech_n2'][0]; }
	update_option( wp_roles()->role_key, wp_roles()->roles );
	if ( function_exists( 'mciel_link_role_group' ) ) { mciel_link_role_group( 'mciea_tech_n3', 'support-n3-systeme', 'Niveau 3 – Système et réseau Synology' ); }
	global $wpdb;
	$wpdb->update( $wpdb->postmeta, array( 'meta_value' => 'support-n3-wordpress' ), array( 'meta_key' => '_mciea_groupe', 'meta_value' => 'admins-wordpress' ) ); // phpcs:ignore
	if ( function_exists( 'mciea_kb_flush' ) ) { mciea_kb_flush(); }
}, 28 );

/* Administrateurs WordPress (niveau 3) : droits d'assistance ajoutés au rôle mcie_dev_web */
add_action( 'init', function () {
	$r = get_role( 'mcie_dev_web' );
	if ( ! $r || get_option( 'mciea_devweb_caps_v' ) === '1' ) { return; }
	foreach ( mciea_role_caps( 'mcie_dev_web' ) as $c => $on ) { if ( $on ) { $r->add_cap( $c ); } }
	update_option( 'mciea_devweb_caps_v', '1', false );
}, 29 );

/*
 * Suppression des rôles et groupes « Administrateur systèmes et réseaux », « Technicien assistance »
 * et « Administrateur assistance » : leurs comptes passent aux niveaux (N1 techniciens, N2 administrateurs
 * Comptes et applications), les tickets suivent, les groupes du Synology admins-systemes-reseaux et support
 * sont vidés dans support-n2 / support-n1 puis supprimés. Le groupe administrators du NAS n'est jamais touché.
 */
function mciea_anciens_roles_supprimer() {
	$moves = array( 'mcie_technicien' => 'mciea_tech_n1', 'mciea_admin_sr' => 'mciea_tech_n2', 'mciea_admin' => 'mciea_tech_n2' );
	$grps  = array( 'support' => 'support-n1', 'admins-systemes-reseaux' => 'support-n2' );
	$bilan = array( 'comptes' => 0, 'tickets' => 0, 'ldap' => array() );
	/* 1. Plus de lien rôle ↔ groupe pour les anciens rôles (sinon MCIE LDAP les redonnerait) */
	$map = (array) get_option( 'mciel_ldap_roles', array() );
	foreach ( array_keys( $moves ) as $old ) { unset( $map[ $old ] ); }
	update_option( 'mciel_ldap_roles', $map, false );
	$rg = (array) get_option( 'mciea_role_groupes', array() );
	foreach ( array_keys( $moves ) as $old ) { unset( $rg[ $old ] ); }
	update_option( 'mciea_role_groupes', $rg );
	/* 2. Annuaire : membres recopiés dans les groupes de niveau, puis anciens groupes supprimés */
	if ( function_exists( 'mciel_connect' ) ) {
		$conn = mciel_connect( true );
		if ( ! is_wp_error( $conn ) ) {
			$groups = mciel_ldap_groups( $conn );
			$dns = array();
			$sr  = @ldap_search( $conn, mciel_dn( 'users_dn' ), '(objectClass=posixAccount)', array( 'uid' ) ); // phpcs:ignore
			if ( $sr ) { $e = ldap_get_entries( $conn, $sr ); for ( $i = 0; $i < (int) $e['count']; $i++ ) { $dns[ strtolower( (string) ( $e[ $i ]['uid'][0] ?? '' ) ) ] = (string) $e[ $i ]['dn']; } }
			foreach ( $grps as $old => $new ) {
				if ( ! isset( $groups[ $old ] ) ) { continue; }
				if ( ! isset( $groups[ $new ] ) && function_exists( 'mciel_create_group' ) ) { mciel_create_group( $conn, $new, 'MCIE Assistance' ); $groups = mciel_ldap_groups( $conn ); }
				$n = 0;
				foreach ( $groups[ $old ][3] as $uid ) {
					if ( isset( $groups[ $new ], $dns[ $uid ] ) && ! in_array( $uid, $groups[ $new ][3], true ) && ! is_wp_error( mciel_set_membership( $conn, $groups[ $new ], $uid, $dns[ $uid ], true ) ) ) { $n++; }
				}
				$del = @ldap_delete( $conn, $groups[ $old ][0] ); // phpcs:ignore
				$bilan['ldap'][] = $old . ' : ' . $n . ' membre(s) repris dans ' . $new . ( $del ? ', groupe supprimé' : ', suppression refusée (' . ldap_error( $conn ) . ')' );
			}
			ldap_unbind( $conn );
		} else { $bilan['ldap'][] = $conn->get_error_message(); }
	}
	/* 3. Comptes du site */
	foreach ( $moves as $old => $new ) {
		foreach ( get_users( array( 'role' => $old, 'fields' => 'ID' ) ) as $id ) {
			$u = get_userdata( $id );
			$u->add_role( $new );
			$u->remove_role( $old );
			$bilan['comptes']++;
		}
	}
	foreach ( array_keys( $moves ) as $old ) { remove_role( $old ); }
	/* rôles « Groupe : … » des groupes supprimés */
	foreach ( array_keys( $grps ) as $cn ) { foreach ( array( 'groupe_' . $cn, 'mciel_grp_' . $cn ) as $slug ) { if ( get_role( $slug ) ) { foreach ( get_users( array( 'role' => $slug, 'fields' => 'ID' ) ) as $id ) { get_userdata( $id )->remove_role( $slug ); } remove_role( $slug ); } } }
	/* 4. Tickets */
	global $wpdb;
	foreach ( array( 'support' => 'support-n1', 'admins-systemes-reseaux' => 'support-n2', 'administrators' => 'support-n2' ) as $old => $new ) {
		$bilan['tickets'] += (int) $wpdb->update( $wpdb->postmeta, array( 'meta_value' => $new ), array( 'meta_key' => '_mciea_groupe', 'meta_value' => $old ) ); // phpcs:ignore
	}
	/* Capacités des administrateurs du site conservées (gestion de l'assistance) */
	$adm = get_role( 'administrator' );
	if ( $adm ) { foreach ( array_merge( mciea_caps(), array( MCIEA_CAP_GERER, MCIEA_CAP_DEMANDER ) ) as $c ) { $adm->add_cap( $c ); } }
	if ( function_exists( 'mciea_kb_flush' ) ) { mciea_kb_flush(); }
	$bilan['date'] = time();
	update_option( 'mciea_anciens_roles_bilan', $bilan, false );
	return $bilan;
}
add_action( 'mciea_anciens_roles', 'mciea_anciens_roles_supprimer' );
add_action( 'init', function () {
	if ( get_option( 'mciea_anciens_roles_v' ) === '1' ) { return; }
	update_option( 'mciea_anciens_roles_v', '1', false );
	wp_schedule_single_event( time() + 10, 'mciea_anciens_roles' );
}, 27 );

/* Niveaux 2 et 3 : accès à « Comptes et applications » (MCIE LDAP) */
add_filter( 'mciel_comptes_can', function ( $ok ) { return $ok || current_user_can( 'mciel_comptes' ); } );

/** Niveau de support du compte connecté (0 = pas technicien) */
function mciea_niveau_compte( $user_id = 0 ) {
	$u = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
	if ( ! $u || ! $u->exists() ) { return 0; }
	$r   = (array) $u->roles;
	$cns = array_map( 'strtolower', (array) get_user_meta( $u->ID, 'mciel_cns', true ) );
	if ( array_intersect( array( 'mciea_tech_n3', 'mcie_dev_web', 'administrator' ), $r ) || array_intersect( function_exists( 'mciea_groupes_n3' ) ? mciea_groupes_n3() : array( 'support-n3', 'support-n3-systeme', 'support-n3-wordpress', 'admins-wordpress' ), $cns ) ) { return 3; }
	if ( in_array( 'mciea_tech_n2', $r, true ) || in_array( 'support-n2', $cns, true ) ) { return 2; }
	if ( in_array( 'mciea_tech_n1', $r, true ) || in_array( 'support-n1', $cns, true ) || user_can( $u, MCIEA_CAP ) ) { return 1; }
	return 0;
}

/** Relie les rôles aux groupes du Synology (rôles créés si besoin). Lignes de compte rendu. */
function mciea_roles_sync() {
	$out = array();
	foreach ( mciea_app_roles() as $slug => $r ) {
		$cn = mciea_role_group( $slug );
		if ( function_exists( 'mciel_link_role_group' ) ) {
			$res   = mciel_link_role_group( $slug, $cn, 'MCIE Assistance : ' . $r[0] ); /* avant add_role : pas de groupe au nom du rôle */
			$out[] = $r[0] . ' ↔ groupe « ' . $cn . ' » : ' . ( is_wp_error( $res ) ? $res->get_error_message() : 'relié.' );
		}
		$role = get_role( $slug );
		if ( ! $role ) { add_role( $slug, $r[0], mciea_role_caps( $slug ) ); }
		else { foreach ( mciea_role_caps( $slug ) as $c => $on ) { $role->add_cap( $c ); } }
	}
	$admin = get_role( 'administrator' );
	if ( $admin ) { $admin->add_cap( MCIEA_CAP_GERER ); $admin->add_cap( MCIEA_CAP_DEMANDER ); }
	if ( ! function_exists( 'mciel_link_role_group' ) ) { $out[] = 'Rôles créés. Extension MCIE LDAP absente : aucun groupe du Synology relié.'; }
	update_option( 'mciea_roles_version', MCIEA_ROLES_VERSION, false );
	return $out;
}

/* Première installation / mise à jour : rôles créés et reliés une fois */
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || wp_doing_cron() || MCIEA_ROLES_VERSION === get_option( 'mciea_roles_version' ) || ! current_user_can( 'manage_options' ) ) { return; }
	update_option( 'mciea_roles_version', MCIEA_ROLES_VERSION, false ); /* une seule tentative, même si l'annuaire ne répond pas */
	set_transient( 'mciea_roles_msg', mciea_roles_sync(), 5 * MINUTE_IN_SECONDS );
} );

/** Peut gérer l'assistance ? */
function mciea_can_manage() { return current_user_can( 'manage_options' ) || current_user_can( MCIEA_CAP_GERER ); }

/** Peut ouvrir une demande ? (option : réservé au rôle Demandeur et aux techniciens) */
function mciea_can_request() {
	if ( ! is_user_logged_in() ) { return true; } /* visiteurs : réglage « Demandes sans compte » */
	return ! mciea_opt( 'demandeurs_seuls' ) || current_user_can( MCIEA_CAP_DEMANDER ) || mciea_is_tech();
}

/* Enregistrement depuis l'espace d'administration du site ou les réglages */
function mciea_do_roles() {
	if ( ! mciea_can_manage() ) { mciea_redirect( array( 'mciea_err' => 'acces' ) ); }
	$g = array();
	foreach ( array_keys( mciea_app_roles() ) as $slug ) {
		$v = isset( $_POST['groupe'][ $slug ] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['groupe'][ $slug ] ) ) ) : ''; // phpcs:ignore
		$g[ $slug ] = preg_replace( '/[^a-z0-9._-]/', '', $v );
	}
	update_option( 'mciea_role_groupes', $g, false );
	$o = (array) get_option( 'mciea_reglages', array() );
	$o['demandeurs_seuls'] = empty( $_POST['demandeurs_seuls'] ) ? 0 : 1; // phpcs:ignore
	update_option( 'mciea_reglages', $o );
	set_transient( 'mciea_roles_msg', mciea_roles_sync(), 5 * MINUTE_IN_SECONDS );
	$back = sanitize_key( wp_unslash( $_POST['retour'] ?? '' ) ); // phpcs:ignore
	if ( 'wpadmin' === $back ) { wp_safe_redirect( admin_url( 'edit.php?post_type=' . MCIEA_CPT . '&page=mciea-reglages#roles' ) ); exit; }
	wp_safe_redirect( mciea_outils_url( array( 'mciea_ok' => 'roles' ) ) . '#roles' ); exit;
}

/** Tableau des rôles (espace d'administration du site et page Réglages) */
function mciea_roles_box( $context = 'front' ) {
	if ( ! mciea_can_manage() ) { return; }
	$msg   = get_transient( 'mciea_roles_msg' );
	delete_transient( 'mciea_roles_msg' );
	$ldap  = function_exists( 'mciel_link_role_group' );
	$users = count_users();
	$action = 'front' === $context ? mciea_page_url() : admin_url( 'edit.php?post_type=' . MCIEA_CPT . '&page=mciea-reglages' );
	?>
	<div class="mciea-box mciea-roles" id="roles">
		<div class="mciea-af-card-head"><h3>Rôles de l'assistance et groupes du Synology</h3></div>
		<p class="mciea-muted mciea-small">Chaque rôle correspond à un groupe du LDAP Server du Synology : donner le rôle à un compte l'ajoute au groupe, et ajouter un compte au groupe sur le Synology lui donne le rôle (à sa connexion ou à l'import horaire).</p>
		<?php if ( $msg ) : ?><div class="mciea-notice is-ok" role="status"><?php echo esc_html( implode( ' · ', (array) $msg ) ); ?></div><?php endif; ?>
		<form method="post" action="<?php echo esc_url( $action ); ?>">
			<?php if ( 'front' === $context ) { mciea_nonce( 'roles' ); } else { wp_nonce_field( 'mciea_roles', '_mciea_roles' ); echo '<input type="hidden" name="mciea_roles_admin" value="1"><input type="hidden" name="retour" value="wpadmin">'; } ?>
			<div class="mciea-table-wrap"><table class="mciea-table widefat">
				<thead><tr><th>Rôle</th><th>Droits</th><th>Groupe du Synology</th><th>Comptes</th></tr></thead>
				<tbody>
				<?php foreach ( mciea_app_roles() as $slug => $r ) :
					$linked = $ldap && function_exists( 'mciel_role_group' ) ? mciel_role_group( $slug ) : '';
					$n      = (int) ( $users['avail_roles'][ $slug ] ?? 0 ); ?>
					<tr>
						<td><b><?php echo esc_html( $r[0] ); ?></b><span class="mciea-sub"><code><?php echo esc_html( $slug ); ?></code></span></td>
						<td class="mciea-small"><?php echo esc_html( $r[2] ); ?></td>
						<td><input type="text" name="groupe[<?php echo esc_attr( $slug ); ?>]" value="<?php echo esc_attr( mciea_role_group( $slug ) ); ?>" pattern="[a-z0-9._-]+" required aria-label="<?php echo esc_attr( 'Groupe du Synology pour ' . $r[0] ); ?>">
							<span class="mciea-sub"><?php echo $linked ? '✓ relié à « ' . esc_html( $linked ) . ' »' : ( $ldap ? 'pas encore relié' : 'MCIE LDAP absent' ); ?></span>
							<?php if ( function_exists( 'mciel_group_protected' ) && mciel_group_protected( mciea_role_group( $slug ) ) ) : ?><span class="mciea-sub">Groupe des administrateurs du Synology : le rôle suit le groupe (Synology → site). Donner le rôle sur le site ne rend pas administrateur du NAS.</span><?php endif; ?></td>
						<td><a href="<?php echo esc_url( 'front' === $context && function_exists( 'mciea_outils_url' ) ? mciea_outils_url() . '#equipe' : admin_url( 'users.php?role=' . $slug ) ); ?>"><?php echo (int) $n; ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
			<label class="mciea-check"><input type="checkbox" name="demandeurs_seuls" value="1" <?php checked( (bool) mciea_opt( 'demandeurs_seuls' ) ); ?>> Réserver l'ouverture de tickets aux comptes « Demandeur assistance » (et aux techniciens)</label>
			<div class="mciea-actions"><button class="btn primary" type="submit">Enregistrer et relier au Synology</button></div>
		</form>
	</div>
	<?php
}

/* Page Réglages (wp-admin) : traitement du formulaire */
add_action( 'admin_init', function () {
	if ( empty( $_POST['mciea_roles_admin'] ) ) { return; } // phpcs:ignore
	check_admin_referer( 'mciea_roles', '_mciea_roles' );
	mciea_do_roles();
} );

/* Les administrateurs assistance accèdent aux réglages de l'assistance */
add_filter( 'option_page_capability_mciea_reglages', function () { return MCIEA_CAP_GERER; } );

/**
 * Niveau de la base de connaissances visible par le compte connecté :
 * N1 → fiches de niveau 1 ; N2 → 1 et 2 ; N3, administrateurs systèmes et réseaux, administrateurs
 * et « Technicien assistance » (sans niveau) → tout.
 */
function mciea_kb_user_level() {
	if ( current_user_can( 'manage_options' ) || current_user_can( MCIEA_CAP_GERER ) || current_user_can( 'mciea_kb_niveau_3' ) ) { return 3; }
	$u = wp_get_current_user();
	$r = (array) $u->roles;
	if ( current_user_can( 'mcie_dev_web' ) ) { return 3; } /* administrateur WordPress : toutes les fiches WordPress */
	if ( current_user_can( 'mciea_kb_niveau_2' ) ) { return 2; }
	if ( current_user_can( 'mciea_kb_niveau_1' ) ) { return 1; }
	if ( mciea_is_tech() ) { return 3; }
	return is_user_logged_in() ? 1 : 0; /* utilisateurs : fiches de niveau 1 */
}

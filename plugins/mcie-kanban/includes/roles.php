<?php
/**
 * MCIE Kanban – rôles de l'application, reliés aux groupes du Synology (via MCIE LDAP).
 *
 *   Administrateur Kanban (mck_admin)       : gère tous les projets (comme un administrateur du site)
 *   Utilisateur Kanban    (mck_utilisateur) : crée ses projets et travaille dans ceux dont il est membre
 *
 * Réglages > Kanban : nom du groupe du Synology de chaque rôle, et option « réserver la création
 * de projets aux Utilisateurs Kanban ».
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCK_ROLES_VERSION', '1' );

function mck_app_roles() {
	return array(
		'mck_admin'       => array( 'Administrateur Kanban', 'kanban-admins', 'Voit et gère tous les projets, leurs membres et leurs réglages.' ),
		'mck_utilisateur' => array( 'Utilisateur Kanban', 'kanban-utilisateurs', 'Crée des projets et travaille dans les projets dont il est membre.' ),
	);
}

function mck_opt( $k ) {
	$o = wp_parse_args( (array) get_option( 'mck_reglages', array() ), array( 'creation_reservee' => 0, 'groupes' => array() ) );
	return $o[ $k ] ?? null;
}

function mck_role_group( $slug ) {
	$g = (array) mck_opt( 'groupes' );
	$d = mck_app_roles();
	return ! empty( $g[ $slug ] ) ? $g[ $slug ] : ( $d[ $slug ][1] ?? '' );
}

function mck_role_caps( $slug ) {
	return 'mck_admin' === $slug
		? array( 'read' => true, 'mck_gerer_tout' => true, 'mck_creer_projets' => true )
		: array( 'read' => true, 'mck_creer_projets' => true );
}

/** Crée les rôles et les relie aux groupes du Synology */
function mck_roles_sync() {
	$out = array();
	foreach ( mck_app_roles() as $slug => $r ) {
		$cn = mck_role_group( $slug );
		if ( function_exists( 'mciel_link_role_group' ) ) {
			$res   = mciel_link_role_group( $slug, $cn, 'MCIE Kanban : ' . $r[0] ); /* avant add_role */
			$out[] = $r[0] . ' ↔ groupe « ' . $cn . ' » : ' . ( is_wp_error( $res ) ? $res->get_error_message() : 'relié.' );
		}
		$role = get_role( $slug );
		if ( ! $role ) { add_role( $slug, $r[0], mck_role_caps( $slug ) ); }
		else { foreach ( mck_role_caps( $slug ) as $c => $on ) { $role->add_cap( $c ); } }
	}
	$admin = get_role( 'administrator' );
	if ( $admin ) { $admin->add_cap( 'mck_gerer_tout' ); $admin->add_cap( 'mck_creer_projets' ); }
	if ( ! function_exists( 'mciel_link_role_group' ) ) { $out[] = 'Rôles créés. Extension MCIE LDAP absente : aucun groupe du Synology relié.'; }
	update_option( 'mck_roles_version', MCK_ROLES_VERSION, false );
	return $out;
}

add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || wp_doing_cron() || MCK_ROLES_VERSION === get_option( 'mck_roles_version' ) || ! current_user_can( 'manage_options' ) ) { return; }
	update_option( 'mck_roles_version', MCK_ROLES_VERSION, false ); /* une seule tentative */
	set_transient( 'mck_roles_msg', mck_roles_sync(), 5 * MINUTE_IN_SECONDS );
} );

/* Droits : l'Administrateur Kanban gère tous les projets ; création éventuellement réservée */
add_filter( 'mck_is_admin', function ( $is, $uid ) { return $is || user_can( $uid, 'mck_gerer_tout' ); }, 10, 2 );
add_filter( 'mck_can_create_project', function ( $can ) {
	if ( ! $can || ! mck_opt( 'creation_reservee' ) ) { return $can; }
	return current_user_can( 'mck_creer_projets' ) || current_user_can( 'mck_gerer_tout' );
} );

/* Page Réglages > Kanban */
add_action( 'admin_menu', function () {
	add_options_page( 'Kanban', 'Kanban', 'manage_options', 'mck-reglages', 'mck_page_reglages' );
} );

add_action( 'admin_init', function () {
	if ( empty( $_POST['mck_roles'] ) ) { return; } // phpcs:ignore
	check_admin_referer( 'mck_roles' );
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$g = array();
	foreach ( array_keys( mck_app_roles() ) as $slug ) {
		$v          = isset( $_POST['groupe'][ $slug ] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['groupe'][ $slug ] ) ) ) : ''; // phpcs:ignore
		$g[ $slug ] = preg_replace( '/[^a-z0-9._-]/', '', $v );
	}
	update_option( 'mck_reglages', array( 'groupes' => $g, 'creation_reservee' => empty( $_POST['creation_reservee'] ) ? 0 : 1 ), false ); // phpcs:ignore
	set_transient( 'mck_roles_msg', mck_roles_sync(), 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'options-general.php?page=mck-reglages' ) );
	exit;
} );

function mck_page_reglages() {
	$msg = get_transient( 'mck_roles_msg' );
	delete_transient( 'mck_roles_msg' );
	$ldap  = function_exists( 'mciel_link_role_group' );
	$users = count_users();
	?>
	<div class="wrap">
		<h1>Kanban – rôles et groupes du Synology</h1>
		<?php if ( $msg ) : ?><div class="notice notice-success"><p><?php echo esc_html( implode( ' · ', (array) $msg ) ); ?></p></div><?php endif; ?>
		<p>Chaque rôle du Kanban correspond à un groupe du LDAP Server du Synology : donner le rôle à un compte l'ajoute au groupe, et ajouter un compte au groupe sur le Synology lui donne le rôle (à sa connexion ou à l'import horaire de MCIE LDAP).</p>
		<form method="post">
			<?php wp_nonce_field( 'mck_roles' ); ?>
			<input type="hidden" name="mck_roles" value="1">
			<table class="widefat striped" style="max-width:980px">
				<thead><tr><th>Rôle</th><th>Droits</th><th>Groupe du Synology</th><th>Comptes</th></tr></thead>
				<tbody>
				<?php foreach ( mck_app_roles() as $slug => $r ) :
					$linked = $ldap && function_exists( 'mciel_role_group' ) ? mciel_role_group( $slug ) : ''; ?>
					<tr>
						<td><b><?php echo esc_html( $r[0] ); ?></b><br><code><?php echo esc_html( $slug ); ?></code></td>
						<td><?php echo esc_html( $r[2] ); ?></td>
						<td><input type="text" name="groupe[<?php echo esc_attr( $slug ); ?>]" value="<?php echo esc_attr( mck_role_group( $slug ) ); ?>" pattern="[a-z0-9._-]+" required>
							<p class="description"><?php echo $linked ? '✓ relié à « ' . esc_html( $linked ) . ' »' : ( $ldap ? 'pas encore relié' : 'MCIE LDAP absent' ); ?></p></td>
						<td><a href="<?php echo esc_url( admin_url( 'users.php?role=' . $slug ) ); ?>"><?php echo (int) ( $users['avail_roles'][ $slug ] ?? 0 ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><label><input type="checkbox" name="creation_reservee" value="1" <?php checked( (bool) mck_opt( 'creation_reservee' ) ); ?>> Réserver la création de projets aux « Utilisateurs Kanban » et « Administrateurs Kanban »</label></p>
			<p><button class="button button-primary">Enregistrer et relier au Synology</button></p>
		</form>
	</div>
	<?php
}

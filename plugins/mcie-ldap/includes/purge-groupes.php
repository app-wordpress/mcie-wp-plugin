<?php
/**
 * Outils › Groupes inutiles : purge des groupes vides du LDAP Server du Synology et des rôles WordPress
 * « Groupe : … » devenus inutiles. Réservé aux administrateurs et aux administrateurs WordPress.
 *
 * Jamais proposés à la suppression :
 *  - groupes système et protégés (administrators, users, http…) et le groupe principal des comptes ;
 *  - groupes reliés à un rôle (Assistance, Kanban, Administrateur WordPress…), groupes d'applications (app-…),
 *    groupes des profils d'inscription, groupes cités par un code promo ;
 *  - groupes qui ont au moins un membre, ou qui servent de groupe principal (gidNumber) à un compte.
 * Rien n'est supprimé sans sélection et confirmation ; un journal garde la trace des suppressions.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciel_purge_can() { return current_user_can( 'promote_users' ) || current_user_can( 'mcie_dev_web' ); }
function mciel_purge_url() { return admin_url( 'tools.php?page=mciel-purge' ); }

/** Groupes à garder quoi qu'il arrive : cn => raison */
function mciel_purge_proteges() {
	$keep = array();
	foreach ( array( 'administrators', 'admin', 'users', 'http', 'root', 'wheel', 'sudo', 'system', 'everyone', 'domain users', 'domain admins' ) as $cn ) { $keep[ $cn ] = 'groupe système'; }
	$p = strtolower( (string) mciel_opt( 'groupe_principal' ) );
	if ( '' !== $p ) { $keep[ $p ] = 'groupe principal des comptes'; }
	foreach ( (array) get_option( 'mciel_wp_roles', array() ) as $slug => $cn ) { $keep[ strtolower( $cn ) ] = 'relié au rôle « ' . $slug . ' »'; }
	foreach ( (array) get_option( 'mciel_ldap_roles', array() ) as $slug => $cn ) { if ( 0 !== strpos( $slug, 'ldap_' ) ) { $keep[ strtolower( $cn ) ] = 'relié au rôle « ' . $slug . ' »'; } }
	if ( function_exists( 'mciel_apps' ) ) { foreach ( mciel_apps() as $a ) { $keep[ $a['cn'] ] = 'application ' . $a['name']; } }
	if ( function_exists( 'mciel_profile_map' ) ) { foreach ( mciel_profile_map() as $pr => $gs ) { foreach ( $gs as $g ) { $keep[ $g ] = 'profil d\'inscription « ' . $pr . ' »'; } } }
	if ( function_exists( 'mciel_promos' ) ) { foreach ( mciel_promos() as $pc ) { foreach ( $pc['groupes'] as $g ) { $keep[ $g ] = 'code promo ' . $pc['code']; } } }
	if ( function_exists( 'mciel_promo_groupes' ) ) { foreach ( mciel_promo_groupes() as $pk => $g ) { $keep[ $g ] = 'promotion ' . $pk; } }
	if ( defined( 'MCIEL_DEVWEB_GROUP' ) ) { $keep[ MCIEL_DEVWEB_GROUP ] = 'rôle Administrateur WordPress'; }
	return (array) apply_filters( 'mciel_purge_proteges', $keep );
}

/** gidNumber utilisés comme groupe principal par des comptes */
function mciel_purge_gids( $conn ) {
	$g  = array();
	$sr = @ldap_search( $conn, mciel_dn( 'users_dn' ), '(objectClass=posixAccount)', array( 'gidnumber' ), 0, 5000 ); // phpcs:ignore
	if ( $sr ) {
		$e = ldap_get_entries( $conn, $sr );
		for ( $i = 0; $i < (int) $e['count']; $i++ ) { if ( isset( $e[ $i ]['gidnumber'][0] ) ) { $g[ (int) $e[ $i ]['gidnumber'][0] ] = true; } }
	}
	return $g;
}

/**
 * Analyse : array( 'ldap' => [ cn => [dn, raison_suppr] ], 'gardes' => [ cn => raison ], 'roles' => [ slug => [nom, raison] ], 'erreur' => '' )
 */
function mciel_purge_analyse() {
	$out  = array( 'ldap' => array(), 'gardes' => array(), 'roles' => array(), 'erreur' => '' );
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { $out['erreur'] = $conn->get_error_message(); $groups = array(); }
	else {
		$groups = mciel_ldap_groups( $conn );
		$gids   = mciel_purge_gids( $conn );
		$keep   = mciel_purge_proteges();
		foreach ( $groups as $cn => $g ) {
			$membres = count( $g[3] ) + count( array_filter( $g[4], function ( $m ) { return '' !== $m; } ) );
			if ( isset( $keep[ $cn ] ) ) { $out['gardes'][ $cn ] = $keep[ $cn ] . ( $membres ? ' · ' . $membres . ' membre(s)' : '' ); continue; }
			if ( function_exists( 'mciel_group_protected' ) && mciel_group_protected( $cn ) ) { $out['gardes'][ $cn ] = 'groupe protégé'; continue; }
			if ( ! mciel_valid_group_name( $cn ) ) { $out['gardes'][ $cn ] = 'nom système'; continue; }
			if ( $g[1] && isset( $gids[ $g[1] ] ) ) { $out['gardes'][ $cn ] = 'groupe principal (gid ' . $g[1] . ') d\'au moins un compte'; continue; }
			if ( $membres ) { $out['gardes'][ $cn ] = $membres . ' membre(s)'; continue; }
			$out['ldap'][ $cn ] = array( $g[0], 'aucun membre' );
		}
		ldap_unbind( $conn );
	}
	/* Rôles WordPress « Groupe : … » (créés par la synchronisation) sans utilisateur, ou dont le groupe a disparu / sera supprimé */
	$counts = count_users();
	foreach ( wp_roles()->roles as $slug => $r ) {
		if ( 0 !== strpos( $slug, 'ldap_' ) ) { continue; }
		$n  = (int) ( $counts['avail_roles'][ $slug ] ?? 0 );
		$cn = (string) ( ( (array) get_option( 'mciel_ldap_roles', array() ) )[ $slug ] ?? '' );
		if ( $n ) { continue; }
		$why = '' === $cn || ( ! $out['erreur'] && ! isset( $groups[ $cn ] ) ) ? 'groupe absent de l\'annuaire' : ( isset( $out['ldap'][ $cn ] ) ? 'groupe vide (supprimable)' : 'aucun utilisateur' );
		$out['roles'][ $slug ] = array( translate_user_role( $r['name'] ), $why, $cn );
	}
	return $out;
}

add_action( 'admin_menu', function () {
	add_management_page( 'Groupes inutiles', 'Groupes inutiles', 'read', 'mciel-purge', 'mciel_purge_page' );
} );
/* Page visible seulement par les administrateurs et les administrateurs WordPress */
add_action( 'admin_menu', function () {
	if ( ! mciel_purge_can() ) { remove_submenu_page( 'tools.php', 'mciel-purge' ); }
}, 99 );

add_action( 'admin_post_mciel_purge', function () {
	if ( ! mciel_purge_can() ) { wp_die( 'Action réservée aux administrateurs et aux administrateurs WordPress.', 403 ); }
	check_admin_referer( 'mciel_purge' );
	$ldap  = array_map( 'strtolower', array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['ldap'] ?? array() ) ) );
	$roles = array_map( 'sanitize_key', (array) wp_unslash( $_POST['roles'] ?? array() ) );
	$an    = mciel_purge_analyse(); /* nouvelle vérification au moment de supprimer */
	$fait  = array(); $err = array();
	if ( $ldap ) {
		$conn = mciel_connect( true );
		if ( is_wp_error( $conn ) ) { $err[] = $conn->get_error_message(); }
		else {
			$map = (array) get_option( 'mciel_ldap_roles', array() );
			foreach ( $ldap as $cn ) {
				if ( ! isset( $an['ldap'][ $cn ] ) ) { $err[] = $cn . ' : n\'est plus supprimable (membre ajouté ou groupe protégé)'; continue; }
				if ( @ldap_delete( $conn, $an['ldap'][ $cn ][0] ) ) { // phpcs:ignore
					$fait[] = 'groupe LDAP ' . $cn;
					foreach ( $map as $slug => $c ) {
						if ( $c === $cn && 0 === strpos( $slug, 'ldap_' ) ) { if ( ! (int) ( count_users()['avail_roles'][ $slug ] ?? 0 ) ) { remove_role( $slug ); $fait[] = 'rôle ' . $slug; } unset( $map[ $slug ] ); }
					}
				} else {
					$err[] = $cn . ' : ' . ldap_error( $conn );
				}
			}
			update_option( 'mciel_ldap_roles', $map, false );
			ldap_unbind( $conn );
		}
	}
	foreach ( $roles as $slug ) {
		if ( ! isset( $an['roles'][ $slug ] ) || ! get_role( $slug ) ) { continue; }
		remove_role( $slug );
		$fait[] = 'rôle ' . $slug;
	}
	$log   = (array) get_option( 'mciel_purge_log', array() );
	$log[] = array( time(), get_current_user_id(), $fait, $err );
	update_option( 'mciel_purge_log', array_slice( $log, -20 ), false );
	set_transient( 'mciel_purge_msg_' . get_current_user_id(), array( $fait, $err ), 120 );
	wp_safe_redirect( mciel_purge_url() );
	exit;
} );

function mciel_purge_page() {
	if ( ! mciel_purge_can() ) { wp_die( 'Page réservée aux administrateurs et aux administrateurs WordPress.', 403 ); }
	$an  = mciel_purge_analyse();
	$msg = get_transient( 'mciel_purge_msg_' . get_current_user_id() );
	if ( $msg ) { delete_transient( 'mciel_purge_msg_' . get_current_user_id() ); }
	?>
	<div class="wrap">
		<h1>Groupes inutiles (LDAP et WordPress)</h1>
		<p>Groupes vides du LDAP Server du Synology et rôles WordPress « Groupe : … » sans utilisateur. Cochez ce que vous voulez supprimer : <b>la suppression d'un groupe de l'annuaire est définitive</b>. Les groupes système, protégés, reliés à un rôle, à une application, à un profil d'inscription ou à un code promo ne sont jamais proposés.</p>
		<?php if ( $msg ) : ?>
			<?php if ( $msg[0] ) : ?><div class="notice notice-success"><p>Supprimé : <?php echo esc_html( implode( ', ', $msg[0] ) ); ?>.</p></div><?php endif; ?>
			<?php if ( $msg[1] ) : ?><div class="notice notice-error"><p><?php echo esc_html( implode( ' · ', $msg[1] ) ); ?></p></div><?php endif; ?>
			<?php if ( ! $msg[0] && ! $msg[1] ) : ?><div class="notice notice-info"><p>Rien n'a été sélectionné.</p></div><?php endif; ?>
		<?php endif; ?>
		<?php if ( $an['erreur'] ) : ?><div class="notice notice-warning"><p>Annuaire injoignable : <?php echo esc_html( $an['erreur'] ); ?>. Seuls les rôles WordPress sont analysés.</p></div><?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Supprimer définitivement les éléments cochés ?');">
			<?php wp_nonce_field( 'mciel_purge' ); ?><input type="hidden" name="action" value="mciel_purge">
			<h2>Groupes vides du LDAP Server (<?php echo count( $an['ldap'] ); ?>)</h2>
			<?php if ( $an['ldap'] ) : ?>
			<table class="widefat striped" style="max-width:820px"><thead><tr><td class="check-column"><input type="checkbox" onclick="document.querySelectorAll('.mciel-l').forEach(c=>c.checked=this.checked)"></td><th>Groupe</th><th>DN</th><th>Raison</th></tr></thead><tbody>
			<?php foreach ( $an['ldap'] as $cn => $g ) : ?>
				<tr><th class="check-column"><input type="checkbox" class="mciel-l" name="ldap[]" value="<?php echo esc_attr( $cn ); ?>"></th><td><b><?php echo esc_html( $cn ); ?></b></td><td><code><?php echo esc_html( $g[0] ); ?></code></td><td><?php echo esc_html( $g[1] ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<?php else : ?><p><em>Aucun groupe vide à supprimer.</em></p><?php endif; ?>

			<h2>Rôles WordPress « Groupe : … » inutilisés (<?php echo count( $an['roles'] ); ?>)</h2>
			<?php if ( $an['roles'] ) : ?>
			<table class="widefat striped" style="max-width:820px"><thead><tr><td class="check-column"><input type="checkbox" onclick="document.querySelectorAll('.mciel-r').forEach(c=>c.checked=this.checked)"></td><th>Rôle</th><th>Identifiant</th><th>Raison</th></tr></thead><tbody>
			<?php foreach ( $an['roles'] as $slug => $r ) : ?>
				<tr><th class="check-column"><input type="checkbox" class="mciel-r" name="roles[]" value="<?php echo esc_attr( $slug ); ?>"></th><td><?php echo esc_html( $r[0] ); ?></td><td><code><?php echo esc_html( $slug ); ?></code></td><td><?php echo esc_html( $r[1] ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<?php else : ?><p><em>Aucun rôle inutilisé.</em></p><?php endif; ?>

			<?php if ( $an['ldap'] || $an['roles'] ) { submit_button( 'Supprimer la sélection', 'delete' ); } ?>
		</form>

		<details style="margin-top:24px"><summary><b>Groupes conservés (<?php echo count( $an['gardes'] ); ?>)</b></summary>
			<table class="widefat striped" style="max-width:820px;margin-top:8px"><tbody>
			<?php foreach ( $an['gardes'] as $cn => $why ) : ?><tr><td><code><?php echo esc_html( $cn ); ?></code></td><td><?php echo esc_html( $why ); ?></td></tr><?php endforeach; ?>
			</tbody></table>
		</details>
		<?php $log = array_reverse( (array) get_option( 'mciel_purge_log', array() ) ); if ( $log ) : ?>
		<details style="margin-top:12px"><summary><b>Journal des purges</b></summary><ul>
			<?php foreach ( $log as $l ) : $u = get_userdata( (int) $l[1] ); ?><li><?php echo esc_html( wp_date( 'd/m/Y H:i', $l[0] ) . ' — ' . ( $u ? $u->display_name : '?' ) . ' — ' . ( $l[2] ? implode( ', ', $l[2] ) : 'rien' ) . ( $l[3] ? ' (erreurs : ' . implode( ' · ', $l[3] ) . ')' : '' ) ); ?></li><?php endforeach; ?>
		</ul></details>
		<?php endif; ?>
	</div>
	<?php
}

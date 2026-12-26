<?php
/**
 * MCIE Kanban – interface d'administration (réservée aux administrateurs).
 * Affichée dans l'espace Administration du thème INFRAMCIE (section « Kanban »), sans passer par le tableau de bord WordPress.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mck_admin_url( $args = array() ) {
	return function_exists( 'mcie_adm_url' ) ? mcie_adm_url( 'kanban', $args ) : add_query_arg( $args, admin_url() );
}

function mck_admin_render() {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) { echo '<div class="adm-box"><p>Réservé aux administrateurs.</p></div>'; return; }
	$t   = array( 'p' => mck_t( 'projects' ), 't' => mck_t( 'tasks' ), 'm' => mck_t( 'members' ), 'k' => mck_t( 'teams' ), 'c' => mck_t( 'categories' ), 'f' => mck_t( 'files' ) );
	$all = (array) $wpdb->get_results( "SELECT * FROM {$t['p']} ORDER BY is_active DESC, name ASC" ); // phpcs:ignore
	$cnt = function ( $sql ) use ( $wpdb ) { return (int) $wpdb->get_var( $sql ); }; // phpcs:ignore
	$nopen  = $cnt( "SELECT COUNT(*) FROM {$t['t']} WHERE is_active = 1" );
	$nall   = $cnt( "SELECT COUNT(*) FROM {$t['t']}" );
	$nfiles = $cnt( "SELECT COUNT(*) FROM {$t['f']}" );
	$nteams = $cnt( "SELECT COUNT(*) FROM {$t['k']}" );
	$ldap   = function_exists( 'mck_ldap_available' ) && mck_ldap_available();
	$ldapw  = function_exists( 'mck_ldap_writable' ) && mck_ldap_writable();
	$act    = admin_url( 'admin-post.php' );

	echo '<div class="adm-stats">';
	foreach ( array( array( 'Projets', count( $all ) ), array( 'Tâches ouvertes', $nopen ), array( 'Tâches au total', $nall ), array( 'Fichiers joints', $nfiles ), array( 'Équipes', $nteams ) ) as $x ) {
		echo '<div class="adm-stat"><span>' . esc_html( $x[0] ) . '</span><b>' . esc_html( (string) $x[1] ) . '</b></div>';
	}
	echo '</div>';

	echo '<div class="adm-box"><p><b>Annuaire LDAP :</b> ' . ( $ldapw ? 'extension MCIE LDAP active, écriture autorisée (création des groupes d\'équipe possible).' : ( $ldap ? 'extension MCIE LDAP active mais sans droit d\'écriture : les équipes sont créées dans le Kanban seulement.' : 'extension MCIE LDAP absente ou inactive : seul le Kanban est mis à jour.' ) ) . '</p>';
	echo '<div class="adm-actions"><a class="btn primary" href="' . esc_url( mck_page_url() ) . '">Ouvrir le Kanban</a>';
	echo '<form method="post" action="' . esc_url( $act ) . '" style="display:inline"><input type="hidden" name="action" value="mck_admin_action"><input type="hidden" name="do" value="seed_all">' . wp_nonce_field( 'mck_admin_action', '_wpnonce', true, false ) . '<button class="btn" type="submit">Ajouter les catégories prédéfinies à tous les projets</button></form></div></div>';

	echo '<div class="adm-table"><table><thead><tr><th>Projet</th><th>Propriétaire</th><th>Membres</th><th>Tâches ouvertes / total</th><th>Équipes</th><th>État</th><th>Actions</th></tr></thead><tbody>';
	if ( ! $all ) { echo '<tr><td colspan="7">Aucun projet pour le moment.</td></tr>'; }
	foreach ( $all as $p ) {
		$own = mck_user_info( $p->owner_id );
		$to  = $cnt( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['t']} WHERE project_id = %d AND is_active = 1", $p->id ) ); // phpcs:ignore
		$ta  = $cnt( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['t']} WHERE project_id = %d", $p->id ) ); // phpcs:ignore
		$mm  = 1 + $cnt( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['m']} WHERE project_id = %d AND user_id <> %d", $p->id, $p->owner_id ) ); // phpcs:ignore
		$tm  = $cnt( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['k']} WHERE project_id = %d", $p->id ) ); // phpcs:ignore
		$btn = function ( $do, $label, $cls = '', $confirm = '' ) use ( $act, $p ) {
			return '<form method="post" action="' . esc_url( $act ) . '" style="display:inline"' . ( $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : '' ) . '><input type="hidden" name="action" value="mck_admin_action"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="pid" value="' . (int) $p->id . '">' . wp_nonce_field( 'mck_admin_action', '_wpnonce', true, false ) . '<button class="btn ' . esc_attr( $cls ) . '" type="submit">' . esc_html( $label ) . '</button></form> ';
		};
		echo '<tr><td><a href="' . esc_url( mck_page_url() . '#/projet/' . (int) $p->id ) . '"><b>' . esc_html( $p->name ) . '</b></a>' . ( $p->identifier ? ' <small>' . esc_html( $p->identifier ) . '</small>' : '' ) . '</td>';
		echo '<td>' . esc_html( $own ? $own['name'] : '—' ) . '</td><td>' . (int) $mm . '</td><td>' . (int) $to . ' / ' . (int) $ta . '</td><td>' . (int) $tm . '</td>';
		echo '<td><span class="adm-tag ' . ( $p->is_active ? 'ok' : 'warn' ) . '">' . ( $p->is_active ? 'actif' : 'archivé' ) . '</span>' . ( $p->is_public ? ' <span class="adm-tag">public</span>' : '' ) . '</td><td>';
		echo $btn( $p->is_active ? 'archive' : 'restore', $p->is_active ? 'Archiver' : 'Réactiver' ) . $btn( 'delete', 'Supprimer', 'is-danger', 'Supprimer définitivement « ' . $p->name . ' », ses tâches et ses fichiers ?' );
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';

	$teams = (array) $wpdb->get_results( "SELECT k.*, p.name AS pname FROM {$t['k']} k LEFT JOIN {$t['p']} p ON p.id = k.project_id ORDER BY k.name ASC" ); // phpcs:ignore
	echo '<h3>Équipes</h3><div class="adm-table"><table><thead><tr><th>Équipe</th><th>Projet</th><th>Groupe</th><th>Sous-groupe</th><th>LDAP</th></tr></thead><tbody>';
	if ( ! $teams ) { echo '<tr><td colspan="5">Aucune équipe créée.</td></tr>'; }
	foreach ( $teams as $k ) {
		echo '<tr><td>' . esc_html( $k->name ) . '</td><td>' . esc_html( (string) $k->pname ) . '</td><td><code>' . esc_html( $k->group_cn ) . '</code></td><td><code>' . esc_html( $k->lead_cn ) . '</code></td><td>' . ( $k->ldap ? 'créés' : 'non' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}

add_action( 'admin_post_mck_admin_action', function () {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé' ); }
	check_admin_referer( 'mck_admin_action' );
	global $wpdb;
	$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; // phpcs:ignore
	$pid = isset( $_POST['pid'] ) ? (int) $_POST['pid'] : 0; // phpcs:ignore
	$msg = 'Fait.';
	if ( 'seed_all' === $do ) {
		$n = 0;
		foreach ( (array) $wpdb->get_col( 'SELECT id FROM ' . mck_t( 'projects' ) ) as $id ) { $n += mck_seed_categories( (int) $id ); } // phpcs:ignore
		$msg = $n . ' catégorie(s) ajoutée(s).';
	} elseif ( $pid && in_array( $do, array( 'archive', 'restore' ), true ) ) {
		$wpdb->update( mck_t( 'projects' ), array( 'is_active' => 'restore' === $do ? 1 : 0, 'updated_at' => mck_now() ), array( 'id' => $pid ) ); // phpcs:ignore
		$msg = 'restore' === $do ? 'Projet réactivé.' : 'Projet archivé.';
	} elseif ( $pid && 'delete' === $do ) {
		$p = mck_project( $pid );
		if ( $p ) {
			$r = new WP_REST_Request( 'DELETE', '/mck/v1/projects/' . $pid );
			$r->set_param( 'id', $pid );
			$res = mck_api_project_delete( $r );
			$msg = is_wp_error( $res ) ? $res->get_error_message() : 'Projet supprimé.';
		}
	}
	if ( function_exists( 'mcie_adm_flash' ) ) { mcie_adm_flash( 'ok', $msg ); }
	wp_safe_redirect( mck_admin_url() );
	exit;
} );

<?php
/**
 * MCIE Assistance – page « Outils d'administration » sur le site (?vue=outils), sans passer par
 * l'administration WordPress. Réservée aux administrateurs (site ou assistance).
 *
 *   Équipe du support      : comptes et rôles (techniciens N1 à N3, administrateurs…), ajout/retrait
 *   Réglages               : e-mail du support, préfixe, catégories, réponses types, accès, base de connaissances
 *   Rôles et groupes       : liens avec les groupes du Synology
 *   Tickets d'exemple / KB : ajout des tickets résolus
 *   Maintenance            : tâches planifiées en retard, cache de la base de connaissances
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciea_outils_url( $args = array() ) { return mciea_page_url( array_merge( array( 'vue' => 'outils' ), $args ) ); }

/* ------------------------------------------------------------------ */
/* Traitements                                                         */
/* ------------------------------------------------------------------ */
function mciea_do_outils() {
	if ( ! mciea_can_manage() ) { mciea_redirect( array( 'mciea_err' => 'acces' ) ); }
	$quoi = mciea_post( 'quoi', 'key' );
	$msg  = '';
	switch ( $quoi ) {
		case 'reglages':
			$o   = (array) get_option( 'mciea_reglages', array() );
			$old = mciea_opt();
			$em  = mciea_post( 'email', 'email' );
			$o['email']      = is_email( $em ) ? $em : $old['email'];
			$o['prefixe']    = substr( strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', mciea_post( 'prefixe' ) ) ), 0, 8 );
			$o['prefixe']    = '' !== $o['prefixe'] ? $o['prefixe'] : 'AST';
			$o['categories'] = mciea_post( 'categories', 'textarea' );
			$o['reponses']   = mciea_post( 'reponses', 'textarea' );
			foreach ( array( 'invites', 'menu', 'kb_actif', 'kb_auto', 'demandeurs_seuls' ) as $k ) { $o[ $k ] = '1' === mciea_post( $k ) ? 1 : 0; }
			update_option( 'mciea_reglages', $o );
			if ( function_exists( 'mciea_kb_flush' ) ) { mciea_kb_flush(); }
			$msg = 'Réglages enregistrés.';
			break;

		case 'role_ajouter':
			$who  = mciea_post( 'compte' );
			$role = mciea_post( 'role', 'key' );
			$u    = is_email( $who ) ? get_user_by( 'email', $who ) : get_user_by( 'login', $who );
			if ( ! $u ) { $msg = 'Compte introuvable : « ' . $who . ' » (identifiant prenom.nom ou adresse e-mail).'; break; }
			if ( ! isset( mciea_app_roles()[ $role ] ) ) { $msg = 'Rôle inconnu.'; break; }
			if ( 'mciea_admin' === $role && ! current_user_can( 'manage_options' ) ) { $msg = 'Seul un administrateur du site peut nommer un Administrateur assistance.'; break; }
			if ( 'mciea_tech_n3' === $role && ! current_user_can( 'manage_options' ) && ! current_user_can( 'mcie_dev_web' ) ) { $msg = 'Seul un niveau 3 ou un administrateur du site peut donner le niveau 3 (droits WordPress).'; break; }
			$u->add_role( $role ); /* MCIE LDAP : compte ajouté au groupe du Synology correspondant */
			$msg = mciea_app_roles()[ $role ][0] . ' donné à ' . $u->display_name . ' (' . $u->user_login . ').';
			break;

		case 'niveaux':
			if ( ! current_user_can( 'manage_options' ) ) { $msg = 'Réservé aux administrateurs du site.'; break; }
			$b   = mciea_niveaux_appliquer_tous();
			$msg = sprintf( 'Niveaux appliqués : %d ajout(s) dans l\'annuaire, %d rôle(s) donné(s) sur le site.', $b['ldap'], $b['site'] ) . ( $b['erreurs'] ? ' Erreurs : ' . implode( ' ; ', $b['erreurs'] ) : '' );
			break;

		case 'role_retirer':
			$u    = get_userdata( mciea_post( 'user', 'int' ) );
			$role = mciea_post( 'role', 'key' );
			if ( ! $u || ! isset( mciea_app_roles()[ $role ] ) ) { $msg = 'Compte ou rôle introuvable.'; break; }
			if ( 'mciea_admin' === $role && ! current_user_can( 'manage_options' ) ) { $msg = 'Seul un administrateur du site peut retirer ce rôle.'; break; }
			if ( (int) $u->ID === get_current_user_id() && 'mciea_admin' === $role ) { $msg = 'Vous ne pouvez pas retirer votre propre rôle d\'administrateur.'; break; }
			$u->remove_role( $role );
			if ( ! $u->roles ) { $u->add_role( 'subscriber' ); } /* toujours un rôle */
			$msg = mciea_app_roles()[ $role ][0] . ' retiré à ' . $u->display_name . '.';
			break;

		case 'kb_verser':
			$n   = function_exists( 'mciea_kb_verser_tout' ) ? mciea_kb_verser_tout() : 0;
			$msg = $n ? $n . ' résolution(s) ajoutée(s) à la base de connaissances.' : 'Toutes les résolutions écrites sont déjà dans la base de connaissances.';
			break;

		case 'doublons':
			$n   = function_exists( 'mciea_modeles_dedoublonner' ) ? mciea_modeles_dedoublonner() : 0;
			$msg = $n ? $n . ' ticket(s) en double supprimé(s).' : 'Aucun doublon trouvé.';
			break;

		case 'maintenance':
			if ( function_exists( 'mciea_kb_flush' ) ) { delete_transient( 'mciea_kb_index' ); }
			if ( function_exists( 'mcie_cron_run_wp' ) ) {
				if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 180 ); } // phpcs:ignore
				delete_transient( 'doing_cron' );
				mcie_cron_run_wp();
				if ( function_exists( 'mcie_cron_run_action_scheduler' ) ) { for ( $i = 0; $i < 3; $i++ ) { mcie_cron_run_action_scheduler(); } }
				$msg = 'Tâches planifiées en retard exécutées et cache de la base de connaissances vidé.';
			} else {
				$msg = 'Cache de la base de connaissances vidé.';
			}
			break;
	}
	set_transient( 'mciea_outils_msg_' . get_current_user_id(), $msg, 5 * MINUTE_IN_SECONDS );
	$ancre = array( 'reglages' => 'reglages', 'role_ajouter' => 'equipe', 'role_retirer' => 'equipe', 'niveaux' => 'equipe', 'maintenance' => 'maintenance', 'doublons' => 'maintenance', 'kb_verser' => 'maintenance' )[ $quoi ] ?? 'outils';
	wp_safe_redirect( mciea_outils_url() . '#' . $ancre );
	exit;
}

/* ------------------------------------------------------------------ */
/* Page                                                                */
/* ------------------------------------------------------------------ */
function mciea_view_outils() {
	if ( ! mciea_can_manage() ) {
		echo '<div class="mciea-box mciea-empty"><p><b>Outils réservés aux administrateurs de l\'assistance.</b></p></div>';
		return;
	}
	$o     = mciea_opt();
	$msg   = get_transient( 'mciea_outils_msg_' . get_current_user_id() );
	delete_transient( 'mciea_outils_msg_' . get_current_user_id() );
	$roles = mciea_app_roles();
	$team  = get_users( array( 'role__in' => array_merge( array_keys( $roles ), array( 'administrator' ) ), 'orderby' => 'display_name' ) );
	$late  = null;
	if ( function_exists( '_get_cron_array' ) ) { $late = 0; foreach ( (array) _get_cron_array() as $ts => $h ) { if ( $ts <= time() ) { $late += count( $h ); } } }
	$as    = function_exists( 'as_get_scheduled_actions' ) ? count( as_get_scheduled_actions( array( 'status' => 'pending', 'date' => gmdate( 'Y-m-d H:i:s' ), 'date_compare' => '<=', 'per_page' => 500 ), 'ids' ) ) : null;
	?>
	<section class="mciea-outils" id="outils">
		<header class="mciea-af-head">
			<div><p class="mciea-af-hello">Administration de l'assistance</p><h2>Outils d'administration</h2></div>
			<nav class="mciea-outils-nav" aria-label="Sections">
				<a href="#equipe">Équipe</a><a href="#reglages">Réglages</a><a href="#roles">Rôles et groupes</a><a href="#exemples">Tickets et base</a><a href="#maintenance">Maintenance</a>
			</nav>
		</header>
		<?php if ( $msg ) : ?><div class="mciea-notice is-ok" role="status"><?php echo esc_html( $msg ); ?></div><?php endif; ?>

		<!-- Équipe -->
		<div class="mciea-box" id="equipe">
			<div class="mciea-af-card-head"><h3>Équipe du support</h3><span class="mciea-muted mciea-small"><?php echo count( $team ); ?> compte(s)</span></div>
			<div class="mciea-table-wrap"><table class="mciea-table">
				<thead><tr><th>Compte</th><th>Rôles de l'assistance</th><th>Tickets ouverts assignés</th></tr></thead>
				<tbody>
				<?php foreach ( $team as $u ) :
					$mine = function_exists( 'mciea_af_count' ) && function_exists( 'mciea_af_ouverts' ) ? mciea_af_count( array( mciea_af_ouverts(), array( 'key' => '_mciea_tech', 'value' => (int) $u->ID ) ) ) : 0; ?>
					<tr>
						<td><b><?php echo esc_html( $u->display_name ); ?></b><span class="mciea-sub"><?php echo esc_html( $u->user_login . ' · ' . $u->user_email ); ?></span></td>
						<td class="mciea-roles-cell">
							<?php if ( in_array( 'administrator', (array) $u->roles, true ) ) : ?><span class="mciea-prio">Administrateur du site</span><?php endif; ?>
							<?php foreach ( $roles as $slug => $r ) : if ( ! in_array( $slug, (array) $u->roles, true ) ) { continue; } ?>
							<form method="post" action="<?php echo esc_url( mciea_page_url() ); ?>" class="mciea-chip-form">
								<?php mciea_nonce( 'outils' ); ?><input type="hidden" name="quoi" value="role_retirer"><input type="hidden" name="user" value="<?php echo (int) $u->ID; ?>"><input type="hidden" name="role" value="<?php echo esc_attr( $slug ); ?>">
								<span class="mciea-chip"><?php echo esc_html( $r[0] ); ?><button type="submit" title="Retirer ce rôle" aria-label="<?php echo esc_attr( 'Retirer le rôle ' . $r[0] . ' à ' . $u->display_name ); ?>">×</button></span>
							</form>
							<?php endforeach; ?>
						</td>
						<td><a href="<?php echo esc_url( mciea_page_url( array( 'vue' => 'file', 'tech' => (int) $u->ID ) ) ); ?>"><?php echo (int) $mine; ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
			<form class="mciea-form mciea-row mciea-team-add" method="post" action="<?php echo esc_url( mciea_page_url() ); ?>">
				<?php mciea_nonce( 'outils' ); ?><input type="hidden" name="quoi" value="role_ajouter">
				<label>Compte (identifiant ou e-mail)<input type="text" name="compte" required placeholder="prenom.nom" list="mciea-comptes" autocomplete="off"></label>
				<datalist id="mciea-comptes"><?php foreach ( get_users( array( 'number' => 300, 'orderby' => 'login', 'fields' => array( 'user_login', 'display_name' ) ) ) as $c ) : ?><option value="<?php echo esc_attr( $c->user_login ); ?>"><?php echo esc_html( $c->display_name ); ?></option><?php endforeach; ?></datalist>
				<label>Rôle<select name="role"><?php foreach ( $roles as $slug => $r ) : if ( ( 'mciea_admin' === $slug && ! current_user_can( 'manage_options' ) ) || ( 'mciea_tech_n3' === $slug && ! current_user_can( 'manage_options' ) && ! current_user_can( 'mcie_dev_web' ) ) ) { continue; } ?><option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $slug, 'mciea_tech_n1' ); ?>><?php echo esc_html( $r[0] ); ?></option><?php endforeach; ?></select></label>
				<div class="mciea-actions"><button class="btn primary" type="submit">Donner le rôle</button></div>
			</form>
			<?php $mciea_nb = get_option( 'mciea_niveaux_bilan' ); ?>
			<?php $mciea_ab = get_option( 'mciea_anciens_roles_bilan' ); if ( $mciea_ab ) : ?><p class="mciea-muted mciea-small">Anciens rôles supprimés (Administrateur systèmes et réseaux, Technicien assistance, Administrateur assistance) le <?php echo esc_html( wp_date( 'd/m/Y H:i', $mciea_ab['date'] ) . ' : ' . $mciea_ab['comptes'] . ' compte(s) passé(s) aux niveaux, ' . $mciea_ab['tickets'] . ' ticket(s) réaffecté(s)' . ( $mciea_ab['ldap'] ? ' — ' . implode( ' ; ', $mciea_ab['ldap'] ) : '' ) ); ?>.</p><?php endif; ?>
			<form class="mciea-form mciea-niveaux" method="post" action="<?php echo esc_url( mciea_page_url() ); ?>" style="margin-top:14px">
				<?php mciea_nonce( 'outils' ); ?><input type="hidden" name="quoi" value="niveaux">
				<p><b>Niveaux</b> : <b>niveau 1</b> = techniciens (groupe support-n1) · <b>niveau 2</b> = administrateurs Comptes et applications (groupe support-n2) · <b>niveau 3</b> = administrateurs WordPress (groupe admins-wordpress). Appliqué à tous les comptes de l'annuaire LDAP et du site, à chaque connexion et chaque nuit ; aucun rôle n'est retiré.<?php if ( $mciea_nb ) : ?> <span class="mciea-muted">Dernière application : <?php echo esc_html( wp_date( 'd/m/Y H:i', $mciea_nb['date'] ) . ' — ' . $mciea_nb['ldap'] . ' ajout(s) annuaire, ' . $mciea_nb['site'] . ' rôle(s) site' . ( $mciea_nb['erreurs'] ? ' — erreurs : ' . implode( ' ; ', $mciea_nb['erreurs'] ) : '' ) ); ?>.</span><?php endif; ?></p>
				<?php if ( current_user_can( 'manage_options' ) ) : ?><div class="mciea-actions"><button class="btn" type="submit">Appliquer les niveaux à tous les comptes maintenant</button></div><?php endif; ?>
			</form>
			<p class="mciea-muted mciea-small">Donner un rôle ajoute le compte au groupe correspondant du Synology (sauf le groupe des administrateurs du NAS, qui se gère sur le Synology).</p>
		</div>

		<!-- Réglages -->
		<form class="mciea-box mciea-form" id="reglages" method="post" action="<?php echo esc_url( mciea_page_url() ); ?>">
			<?php mciea_nonce( 'outils' ); ?><input type="hidden" name="quoi" value="reglages">
			<div class="mciea-af-card-head"><h3>Réglages de l'assistance</h3></div>
			<div class="mciea-row">
				<label>E-mail du support<input type="email" name="email" value="<?php echo esc_attr( $o['email'] ); ?>" required></label>
				<label>Préfixe des numéros<input type="text" name="prefixe" value="<?php echo esc_attr( $o['prefixe'] ); ?>" maxlength="8"><span class="mciea-sub">Ex. <?php echo esc_html( ( $o['prefixe'] ? $o['prefixe'] : 'AST' ) . '-' . wp_date( 'Y' ) . '-0001' ); ?></span></label>
			</div>
			<div class="mciea-row">
				<label>Catégories (une par ligne)<textarea name="categories" rows="8"><?php echo esc_textarea( $o['categories'] ); ?></textarea></label>
				<label>Réponses types (Titre | texte, une par ligne)<textarea name="reponses" rows="8"><?php echo esc_textarea( $o['reponses'] ); ?></textarea></label>
			</div>
			<fieldset class="mciea-checks">
				<legend>Accès et fonctions</legend>
				<label class="mciea-check"><input type="checkbox" name="invites" value="1" <?php checked( (bool) $o['invites'] ); ?>> Demandes sans compte (nom + e-mail, suivi par lien privé)</label>
				<label class="mciea-check"><input type="checkbox" name="demandeurs_seuls" value="1" <?php checked( (bool) $o['demandeurs_seuls'] ); ?>> Tickets réservés aux comptes « Demandeur assistance » (et aux techniciens)</label>
				<label class="mciea-check"><input type="checkbox" name="menu" value="1" <?php checked( (bool) $o['menu'] ); ?>> « MCIE Assistance » dans le sous-menu Applications</label>
				<label class="mciea-check"><input type="checkbox" name="kb_actif" value="1" <?php checked( (bool) $o['kb_actif'] ); ?>> Base de connaissances (techniciens et administrateurs)</label>
				<label class="mciea-check"><input type="checkbox" name="kb_auto" value="1" <?php checked( (bool) $o['kb_auto'] ); ?>> Publier automatiquement les tickets résolus et clos dans la base</label>
			</fieldset>
			<div class="mciea-actions"><button class="btn primary" type="submit">Enregistrer les réglages</button></div>
		</form>

		<!-- Rôles et groupes du Synology -->
		<?php if ( function_exists( 'mciea_roles_box' ) ) { mciea_roles_box( 'front' ); } ?>

		<!-- Tickets d'exemple et base de connaissances -->
		<div id="exemples"><?php if ( function_exists( 'mciea_modeles_front_box' ) ) { mciea_modeles_front_box(); } ?></div>

		<!-- Maintenance -->
		<div class="mciea-box" id="maintenance">
			<div class="mciea-af-card-head"><h3>Maintenance</h3></div>
			<dl class="mciea-meta">
				<div><dt>Tickets (tous statuts)</dt><dd><?php echo (int) array_sum( mciea_compter() ); ?></dd></div>
				<div><dt>Fiches de la base</dt><dd><?php echo function_exists( 'mciea_kb_index' ) ? (int) count( mciea_kb_index() ) : 0; ?></dd></div>
				<div><dt>Tâches WordPress en retard</dt><dd><?php echo null === $late ? '—' : (int) $late; ?></dd></div>
				<div><dt>Actions Action Scheduler en retard</dt><dd><?php echo null === $as ? 'non installé' : (int) $as; ?></dd></div>
			</dl>
			<form method="post" action="<?php echo esc_url( mciea_page_url() ); ?>" class="mciea-actions">
				<?php mciea_nonce( 'outils' ); ?><input type="hidden" name="quoi" value="maintenance">
				<button class="btn" type="submit">Exécuter les tâches en retard et vider le cache</button>
			</form>
			<form method="post" action="<?php echo esc_url( mciea_page_url() ); ?>" class="mciea-actions">
				<?php mciea_nonce( 'outils' ); ?><input type="hidden" name="quoi" value="kb_verser">
				<button class="btn" type="submit">Verser toutes les résolutions dans la base de connaissances</button>
				<span class="mciea-muted mciea-small">Tickets résolus et clos avec une résolution écrite ; ceux exclus à la main restent exclus.</span>
			</form>
			<form method="post" action="<?php echo esc_url( mciea_page_url() ); ?>" class="mciea-actions">
				<?php mciea_nonce( 'outils' ); ?><input type="hidden" name="quoi" value="doublons">
				<button class="btn" type="submit">Supprimer les tickets d'exemple en double</button>
				<span class="mciea-muted mciea-small">Les vrais tickets ne sont jamais supprimés.</span>
			</form>
		</div>
	</section>
	<?php
}

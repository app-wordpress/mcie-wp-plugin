<?php
/**
 * Comptes et applications › onglet « Groupes » (MCIE LDAP 1.25.0) :
 * liste des groupes de l'annuaire LDAP du Synology, avec un menu par groupe pour
 * Modifier (renommer, changer la description), Supprimer, et un bouton Créer un groupe.
 *
 *  - Renommer garde les membres (renommage LDAP) et met à jour le site : rôles reliés, applications,
 *    groupes des comptes, tickets assignés à ce groupe, profils et codes promo.
 *  - Groupes système (administrators, users, http…) et groupe principal des comptes : ni renommés ni supprimés.
 *  - Groupes reliés au site (application, rôle, niveau de support, profil, code promo) : suppression refusée
 *    avec la raison ; renommage autorisé (le lien suit le nouveau nom).
 *  - Groupe servant de groupe principal (gidNumber) à un compte : suppression refusée.
 *
 * @package mcie-ldap
 */

defined( 'ABSPATH' ) || exit;

/** Groupes système : jamais modifiés depuis le site */
function mciel_grp_systeme( $cn ) {
	$cn = strtolower( (string) $cn );
	if ( in_array( $cn, array( 'administrators', 'administrateurs', 'admin', 'users', 'http', 'root', 'wheel', 'sudo', 'system', 'everyone', 'domain users', 'domain admins', 'guests' ), true ) ) { return 'groupe système du Synology'; }
	if ( strtolower( (string) mciel_opt( 'groupe_principal' ) ) === $cn ) { return 'groupe principal des comptes'; }
	if ( function_exists( 'mciel_group_protected' ) && mciel_group_protected( $cn ) ) { return 'groupe protégé'; }
	return '';
}

/** Liens avec le site (bloquent la suppression) : liste de raisons */
function mciel_grp_liens( $cn ) {
	$r = array();
	foreach ( array( 'support-n1' => 'niveau 1 (techniciens)', 'support-n2' => 'niveau 2 (utilisateurs et applications)', 'support-n3' => 'niveau 3 (ancien groupe)', 'support-n3-systeme' => 'niveau 3 – système et réseau Synology', 'support-n3-wordpress' => 'niveau 3 – administrateurs WordPress', 'admins-wordpress' => 'administrateurs WordPress (ancien groupe)' ) as $g => $l ) { if ( $g === $cn ) { $r[] = $l; } }
	if ( function_exists( 'mciel_purge_proteges' ) ) {
		$k = mciel_purge_proteges();
		if ( isset( $k[ $cn ] ) && 'groupe système' !== $k[ $cn ] ) { $r[] = $k[ $cn ]; }
	}
	return array_values( array_unique( $r ) );
}

/** Groupes avec description : cn => [dn, gid, objectclasses, memberuids, description] */
function mciel_grp_liste( $conn ) {
	$out = array();
	$sr  = @ldap_search( $conn, mciel_dn( 'groups_dn' ), '(|(objectClass=posixGroup)(objectClass=groupOfNames))', array( 'cn', 'gidnumber', 'objectclass', 'memberuid', 'description' ) ); // phpcs:ignore
	if ( ! $sr ) { return $out; }
	$e = ldap_get_entries( $conn, $sr );
	for ( $i = 0; $i < (int) $e['count']; $i++ ) {
		$cn = strtolower( (string) ( $e[ $i ]['cn'][0] ?? '' ) );
		if ( '' === $cn ) { continue; }
		$m = array(); $oc = array();
		for ( $j = 0; $j < (int) ( $e[ $i ]['memberuid']['count'] ?? 0 ); $j++ ) { $m[] = strtolower( $e[ $i ]['memberuid'][ $j ] ); }
		for ( $j = 0; $j < (int) ( $e[ $i ]['objectclass']['count'] ?? 0 ); $j++ ) { $oc[] = strtolower( $e[ $i ]['objectclass'][ $j ] ); }
		$out[ $cn ] = array( $e[ $i ]['dn'], (int) ( $e[ $i ]['gidnumber'][0] ?? 0 ), $oc, $m, (string) ( $e[ $i ]['description'][0] ?? '' ) );
	}
	ksort( $out );
	return $out;
}

/** Remplace un nom de groupe dans les réglages du site */
function mciel_grp_suivre( $old, $new ) {
	global $wpdb;
	foreach ( array( 'mciel_wp_roles', 'mciel_ldap_roles', 'mciel_app_groups_ok' ) as $o ) {
		$v = get_option( $o, null );
		if ( ! is_array( $v ) ) { continue; }
		foreach ( $v as $k => $cn ) {
			if ( strtolower( (string) $cn ) !== $old ) { continue; }
			if ( null === $new ) { unset( $v[ $k ] ); } else { $v[ $k ] = $new; }
		}
		update_option( $o, 'mciel_app_groups_ok' === $o ? array_values( $v ) : $v, false );
	}
	/* applications (réglage « groupes » de Comptes et applications) */
	if ( function_exists( 'mciel_cset' ) ) {
		$o = mciel_cset();
		if ( ! empty( $o['groupes'] ) && is_array( $o['groupes'] ) ) {
			foreach ( $o['groupes'] as $k => $cn ) { if ( strtolower( (string) $cn ) === $old ) { if ( null === $new ) { unset( $o['groupes'][ $k ] ); } else { $o['groupes'][ $k ] = $new; } } }
			update_option( 'mciel_comptes', $o, false );
		}
	}
	/* groupes connus de chaque compte */
	foreach ( get_users( array( 'meta_key' => 'mciel_cns', 'fields' => 'ID', 'number' => -1 ) ) as $uid ) { // phpcs:ignore
		$cns = array_map( 'strtolower', (array) get_user_meta( $uid, 'mciel_cns', true ) );
		if ( ! in_array( $old, $cns, true ) ) { continue; }
		$cns = array_values( array_diff( $cns, array( $old ) ) );
		if ( null !== $new ) { $cns[] = $new; }
		update_user_meta( $uid, 'mciel_cns', array_values( array_unique( $cns ) ) );
	}
	/* tickets d'assistance assignés à ce groupe */
	if ( null !== $new ) {
		$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $new ), array( 'meta_key' => '_mciea_groupe', 'meta_value' => $old ) ); // phpcs:ignore
	}
	do_action( 'mciel_groupe_renomme', $old, $new );
	wp_cache_flush();
}

/** Renomme un groupe (membres conservés) et/ou change sa description */
function mciel_grp_modifier( $old, $new, $desc ) {
	$old = strtolower( $old ); $new = strtolower( trim( $new ) );
	if ( '' !== ( $s = mciel_grp_systeme( $old ) ) ) { return new WP_Error( 'sys', '« ' . $old . ' » est un ' . $s . ' : il se modifie seulement dans DSM.' ); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return $conn; }
	mciel_syncing( true );
	$l = mciel_grp_liste( $conn );
	if ( ! isset( $l[ $old ] ) ) { mciel_syncing( false ); ldap_unbind( $conn ); return new WP_Error( 'absent', 'Groupe « ' . $old . ' » introuvable dans l\'annuaire.' ); }
	$g   = $l[ $old ];
	$dn  = $g[0];
	$msg = array();
	if ( '' !== $new && $new !== $old ) {
		if ( ! mciel_valid_group_name( $new ) || '' !== mciel_grp_systeme( $new ) ) { mciel_syncing( false ); ldap_unbind( $conn ); return new WP_Error( 'nom', 'Nom refusé : « ' . $new . ' » (minuscules, chiffres, point, tiret ; 2 à 64 caractères ; pas de nom système).' ); }
		if ( isset( $l[ $new ] ) ) { mciel_syncing( false ); ldap_unbind( $conn ); return new WP_Error( 'existe', 'Un groupe « ' . $new . ' » existe déjà.' ); }
		$rdn = 'cn=' . ldap_escape( $new, '', LDAP_ESCAPE_DN );
		if ( @ldap_rename( $conn, $dn, $rdn, null, true ) ) { // phpcs:ignore
			$dn = $rdn . ',' . mciel_dn( 'groups_dn' );
		} else {
			/* annuaire qui refuse le renommage : nouveau groupe, même gidNumber impossible -> copie des membres puis suppression */
			$c = mciel_create_group( $conn, $new, '' !== $desc ? $desc : $g[4] );
			if ( is_wp_error( $c ) ) { mciel_syncing( false ); ldap_unbind( $conn ); return $c; }
			$ng = mciel_group( $conn, $new );
			foreach ( $g[3] as $uid ) { @ldap_mod_add( $conn, $ng[0], array( 'memberUid' => $uid ) ); } // phpcs:ignore
			@ldap_delete( $conn, $g[0] ); // phpcs:ignore
			$dn = $ng[0];
			$msg[] = 'renommage direct refusé par l\'annuaire : groupe recréé sous le nouveau nom avec ses ' . count( $g[3] ) . ' membre(s)';
		}
		if ( in_array( 'sambagroupmapping', $g[2], true ) ) { @ldap_mod_replace( $conn, $dn, array( 'displayName' => $new ) ); } // phpcs:ignore
		mciel_grp_suivre( $old, $new );
		$msg[] = '« ' . $old . ' » renommé « ' . $new . ' » (' . count( $g[3] ) . ' membre(s) conservé(s))';
	}
	if ( $desc !== $g[4] ) {
		$ok = '' === $desc ? @ldap_mod_del( $conn, $dn, array( 'description' => array() ) ) : @ldap_mod_replace( $conn, $dn, array( 'description' => $desc ) ); // phpcs:ignore
		$msg[] = $ok ? 'description enregistrée' : 'description refusée (' . ldap_error( $conn ) . ')';
	}
	mciel_syncing( false );
	ldap_unbind( $conn );
	return $msg ? ucfirst( implode( ' ; ', $msg ) ) . '.' : 'Aucun changement.';
}

/** Supprime un groupe (les comptes ne sont pas supprimés) */
function mciel_grp_supprimer( $cn ) {
	$cn = strtolower( $cn );
	if ( '' !== ( $s = mciel_grp_systeme( $cn ) ) ) { return new WP_Error( 'sys', '« ' . $cn . ' » est un ' . $s . ' : suppression interdite.' ); }
	if ( $li = mciel_grp_liens( $cn ) ) { return new WP_Error( 'lien', '« ' . $cn . ' » est utilisé par le site (' . implode( ', ', $li ) . ') : supprimez d\'abord ce lien, ou renommez le groupe.' ); }
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return $conn; }
	$l = mciel_grp_liste( $conn );
	if ( ! isset( $l[ $cn ] ) ) { ldap_unbind( $conn ); return new WP_Error( 'absent', 'Groupe « ' . $cn . ' » introuvable.' ); }
	if ( $l[ $cn ][1] && function_exists( 'mciel_purge_gids' ) && isset( mciel_purge_gids( $conn )[ $l[ $cn ][1] ] ) ) { ldap_unbind( $conn ); return new WP_Error( 'gid', '« ' . $cn . ' » est le groupe principal d\'au moins un compte : changez d\'abord le groupe principal de ces comptes dans DSM.' ); }
	mciel_syncing( true );
	$ok = @ldap_delete( $conn, $l[ $cn ][0] ); // phpcs:ignore
	$er = $ok ? '' : ldap_error( $conn );
	mciel_syncing( false );
	ldap_unbind( $conn );
	if ( ! $ok ) { return new WP_Error( 'ldap', 'Suppression refusée par l\'annuaire : ' . $er ); }
	mciel_grp_suivre( $cn, null );
	$j = (array) get_option( 'mciel_grp_journal', array() );
	array_unshift( $j, array( 'date' => time(), 'cn' => $cn, 'membres' => count( $l[ $cn ][3] ), 'par' => wp_get_current_user()->user_login ) );
	update_option( 'mciel_grp_journal', array_slice( $j, 0, 50 ), false );
	return 'Groupe « ' . $cn . ' » supprimé (' . count( $l[ $cn ][3] ) . ' membre(s) retiré(s) ; leurs comptes sont conservés).';
}

/* Actions du formulaire (avant le traitement général de la page) */
add_action( 'template_redirect', function () {
	if ( ! get_query_var( 'mciel_comptes' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! function_exists( 'mciel_comptes_can' ) || ! mciel_comptes_can() ) { return; } // phpcs:ignore
	$do = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ); // phpcs:ignore
	if ( ! in_array( $do, array( 'grp_creer', 'grp_modifier', 'grp_supprimer' ), true ) ) { return; }
	check_admin_referer( 'mciel_comptes' );
	$back = array( 'onglet' => 'groupes' );
	$cn   = strtolower( sanitize_text_field( wp_unslash( $_POST['cn'] ?? '' ) ) ); // phpcs:ignore
	$desc = sanitize_text_field( wp_unslash( $_POST['description'] ?? '' ) ); // phpcs:ignore
	if ( 'grp_creer' === $do ) {
		$cn = trim( preg_replace( '/[^a-z0-9._-]+/', '-', strtolower( remove_accents( $cn ) ) ), '-._' );
		if ( ! mciel_valid_group_name( $cn ) || '' !== mciel_grp_systeme( $cn ) ) { mciel_comptes_back( $back, 'Nom de groupe refusé : « ' . $cn . ' ».', 'err' ); }
		$conn = mciel_connect( true );
		if ( is_wp_error( $conn ) ) { mciel_comptes_back( $back, $conn->get_error_message(), 'err' ); }
		if ( mciel_group( $conn, $cn ) ) { ldap_unbind( $conn ); mciel_comptes_back( $back, 'Le groupe « ' . $cn . ' » existe déjà.', 'warn' ); }
		$r = mciel_create_group( $conn, $cn, '' !== $desc ? $desc : 'Créé depuis Comptes et applications (' . wp_get_current_user()->user_login . ')' );
		ldap_unbind( $conn );
		mciel_comptes_back( $back, is_wp_error( $r ) ? $r->get_error_message() : 'Groupe « ' . $cn . ' » créé sur le Synology.', is_wp_error( $r ) ? 'err' : 'ok' );
	}
	if ( 'grp_modifier' === $do ) {
		$r = mciel_grp_modifier( $cn, sanitize_text_field( wp_unslash( $_POST['nouveau'] ?? '' ) ), $desc ); // phpcs:ignore
		mciel_comptes_back( $back, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) ? 'err' : 'ok' );
	}
	$r = mciel_grp_supprimer( $cn );
	mciel_comptes_back( $back, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) ? 'err' : 'ok' );
}, 5 );

/** Contenu de l'onglet « Groupes » */
function mciel_groupes_panel( $form ) {
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { echo '<div class="notice err">Annuaire LDAP non joignable : ' . esc_html( $conn->get_error_message() ) . '</div>'; return; }
	$l    = mciel_grp_liste( $conn );
	$gids = function_exists( 'mciel_purge_gids' ) ? mciel_purge_gids( $conn ) : array();
	ldap_unbind( $conn );
	?>
	<section class="panel">
		<div class="mciel-head-row"><h2>Groupes de l'annuaire (<?php echo count( $l ); ?>)</h2>
			<details class="mciel-grp-new"><summary class="btn primary">+ Créer un groupe</summary>
				<form method="post" class="mciel-grp-form"><?php $form( 'grp_creer', '', 'groupes' ); ?>
					<label>Nom <small>minuscules, chiffres, point, tiret</small><input name="cn" required pattern="[A-Za-z0-9À-ÿ ._-]{2,64}" placeholder="ex. sio2-sisr"></label>
					<label>Description <small>facultative, visible dans DSM</small><input name="description" placeholder="ex. Étudiants BTS SIO 2 SISR"></label>
					<p><button class="btn primary">Créer</button></p>
				</form>
			</details>
		</div>
		<p class="muted">Chaque groupe a un menu <b>⋯</b> : <b>Modifier</b> (renommer, description) ou <b>Supprimer</b>. Renommer garde les membres et met à jour le site (rôles, applications, tickets). Supprimer un groupe ne supprime pas les comptes.</p>
		<input type="search" class="mciel-grp-filtre" placeholder="Filtrer les groupes…" data-grp-filtre="grp-liste" aria-label="Filtrer les groupes">
		<div class="mciel-table-wrap"><table class="mciel-table mciel-grp-table" data-group="grp-liste">
			<thead><tr><th>Groupe</th><th>Description</th><th>Membres</th><th>Utilisé par</th><th class="r">Actions</th></tr></thead><tbody>
			<?php foreach ( $l as $cn => $g ) :
				$sys  = mciel_grp_systeme( $cn );
				$lien = mciel_grp_liens( $cn );
				$prin = $g[1] && isset( $gids[ $g[1] ] );
				$suppr_ko = $sys ? $sys : ( $lien ? 'utilisé par le site' : ( $prin ? 'groupe principal de comptes' : '' ) );
				?>
			<tr>
				<td><b><?php echo esc_html( $cn ); ?></b><?php echo $sys ? ' <span class="tag">' . esc_html( $sys ) . '</span>' : ''; ?></td>
				<td class="muted"><?php echo esc_html( $g[4] ); ?></td>
				<td title="<?php echo esc_attr( implode( ', ', $g[3] ) ); ?>"><?php echo (int) count( $g[3] ); ?><?php echo $g[3] ? '<small class="muted"> · ' . esc_html( implode( ', ', array_slice( $g[3], 0, 3 ) ) ) . ( count( $g[3] ) > 3 ? '…' : '' ) . '</small>' : ''; ?></td>
				<td class="muted"><?php echo esc_html( implode( ' · ', $lien ) ); ?><?php echo $prin ? esc_html( ( $lien ? ' · ' : '' ) . 'groupe principal (gid ' . $g[1] . ')' ) : ''; ?></td>
				<td class="r">
					<?php if ( $sys ) : ?><span class="muted">géré dans DSM</span>
					<?php else : ?>
					<details class="mciel-grp-menu"><summary class="btn" aria-label="Actions pour <?php echo esc_attr( $cn ); ?>">⋯ Modifier</summary>
						<div class="mciel-grp-pop">
							<form method="post" class="mciel-grp-form"><?php $form( 'grp_modifier', '', 'groupes' ); ?><input type="hidden" name="cn" value="<?php echo esc_attr( $cn ); ?>">
								<label>Renommer <input name="nouveau" value="<?php echo esc_attr( $cn ); ?>" pattern="[a-z0-9][a-z0-9._-]{1,63}" title="minuscules, chiffres, point, tiret"></label>
								<label>Description <input name="description" value="<?php echo esc_attr( $g[4] ); ?>"></label>
								<p><button class="btn primary">Enregistrer</button></p>
							</form>
							<form method="post" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( 'Supprimer le groupe « ' . $cn . ' » (' . count( $g[3] ) . ' membre(s)) ? Les comptes sont conservés.' ) ); ?>)"><?php $form( 'grp_supprimer', '', 'groupes' ); ?><input type="hidden" name="cn" value="<?php echo esc_attr( $cn ); ?>">
								<?php if ( $suppr_ko ) : ?><p class="muted">Suppression impossible : <?php echo esc_html( $suppr_ko ); ?>.</p>
								<?php else : ?><button class="btn danger">Supprimer le groupe</button><?php endif; ?>
							</form>
						</div>
					</details>
					<?php endif; ?>
				</td>
			</tr>
			<?php endforeach; ?>
			</tbody></table></div>
	</section>
	<?php $j = (array) get_option( 'mciel_grp_journal', array() ); if ( $j ) : ?>
	<details class="panel"><summary><b>Groupes supprimés récemment</b> (<?php echo count( $j ); ?>)</summary><ul>
		<?php foreach ( array_slice( $j, 0, 20 ) as $e ) : ?><li><?php echo esc_html( wp_date( 'd/m/Y H:i', $e['date'] ) . ' — ' . $e['cn'] . ' (' . $e['membres'] . ' membre(s)) par ' . $e['par'] ); ?></li><?php endforeach; ?>
	</ul></details>
	<?php endif; ?>
	<style>
	.mciel-grp-table td{vertical-align:top}.mciel-grp-table .r{text-align:right;white-space:nowrap}
	.mciel-grp-menu{position:relative;display:inline-block;text-align:left}.mciel-grp-menu>summary{list-style:none;cursor:pointer}.mciel-grp-menu>summary::-webkit-details-marker{display:none}
	.mciel-grp-pop{position:absolute;right:0;top:calc(100% + 6px);z-index:30;width:min(340px,86vw);padding:14px;border:1px solid var(--line);border-radius:12px;background:var(--page,#fff);box-shadow:0 18px 40px rgba(0,0,0,.25);display:grid;gap:8px;white-space:normal}
	.mciel-grp-form label{display:block;font-weight:600;margin:0 0 8px}.mciel-grp-form label small{display:block;font-weight:400;color:var(--muted);font-size:.8rem}
	.mciel-grp-form input{width:100%;padding:8px 11px;border:1px solid var(--line);border-radius:9px;background:var(--bg);color:var(--fg);font:inherit;margin-top:4px}
	.mciel-grp-new{position:relative}.mciel-grp-new>summary{list-style:none;cursor:pointer}.mciel-grp-new>summary::-webkit-details-marker{display:none}
	.mciel-grp-new[open] .mciel-grp-form{position:absolute;right:0;top:calc(100% + 6px);z-index:30;width:min(340px,86vw);padding:14px;border:1px solid var(--line);border-radius:12px;background:var(--page,#fff);box-shadow:0 18px 40px rgba(0,0,0,.25)}
	.mciel-grp-filtre{width:100%;margin:6px 0 10px;padding:8px 12px;border:1px solid var(--line);border-radius:10px;background:var(--bg);color:var(--fg);font:inherit}
	.btn.danger{background:#c62828;color:#fff;border-color:#c62828}
	</style>
	<script>(function(){
		/* un seul menu ouvert à la fois ; clic à l'extérieur = fermeture */
		document.addEventListener('click',function(e){document.querySelectorAll('.mciel-grp-menu[open],.mciel-grp-new[open]').forEach(function(d){if(!d.contains(e.target)){d.removeAttribute('open');}});});
		document.addEventListener('input',function(e){var t=e.target;if(!t.matches||!t.matches('[data-grp-filtre="grp-liste"]')){return;}var q=t.value.toLowerCase().trim(),tb=document.querySelector('[data-group="grp-liste"]');tb.querySelectorAll('tbody tr').forEach(function(tr){tr.hidden=q&&tr.textContent.toLowerCase().indexOf(q)<0;});});
	})();</script>
	<?php
}

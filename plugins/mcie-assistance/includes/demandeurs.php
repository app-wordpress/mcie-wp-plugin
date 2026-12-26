<?php
/**
 * Création d'un ticket par un technicien pour un autre utilisateur :
 * liste des utilisateurs classés par groupe (groupes de l'annuaire Synology si MCIE LDAP est actif,
 * sinon rôles WordPress).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** array( libellé du groupe => array( array( id, nom, email, login ) ) ) — mis en cache 10 min */
function mciea_users_by_group() {
	$c = get_transient( 'mciea_users_grp' );
	if ( is_array( $c ) ) { return $c; }
	$users = get_users( array( 'fields' => array( 'ID', 'display_name', 'user_email', 'user_login' ), 'number' => 2000, 'orderby' => 'display_name' ) );
	$by_login = array();
	foreach ( $users as $u ) { $by_login[ strtolower( $u->user_login ) ] = array( (int) $u->ID, $u->display_name, $u->user_email, $u->user_login ); }
	$out  = array();
	$seen = array();
	if ( function_exists( 'mciel_connect' ) && function_exists( 'mciel_ldap_groups' ) ) {
		$conn = mciel_connect( false );
		if ( ! is_wp_error( $conn ) ) {
			foreach ( mciel_ldap_groups( $conn ) as $cn => $g ) {
				$list = array();
				foreach ( $g[3] as $uid ) { if ( isset( $by_login[ $uid ] ) ) { $list[] = $by_login[ $uid ]; $seen[ $uid ] = true; } }
				if ( $list ) { usort( $list, function ( $a, $b ) { return strcasecmp( $a[1], $b[1] ); } ); $out[ 'Groupe ' . $cn ] = $list; }
			}
			ldap_unbind( $conn );
		}
	}
	if ( ! $out ) { /* sans annuaire : par rôle WordPress */
		$names = wp_roles()->get_names();
		foreach ( $users as $u ) {
			$wu = get_userdata( $u->ID );
			foreach ( (array) $wu->roles as $r ) { $out[ translate_user_role( $names[ $r ] ?? $r ) ][] = $by_login[ strtolower( $u->user_login ) ]; }
			$seen[ strtolower( $u->user_login ) ] = true;
		}
		ksort( $out );
	}
	$rest = array_diff_key( $by_login, $seen );
	if ( $rest ) { $out['Sans groupe'] = array_values( $rest ); }
	set_transient( 'mciea_users_grp', $out, 10 * MINUTE_IN_SECONDS );
	return $out;
}
add_action( 'user_register', function () { delete_transient( 'mciea_users_grp' ); } );
add_action( 'profile_update', function () { delete_transient( 'mciea_users_grp' ); } );

/** Liste déroulante « Demandeur » (techniciens) : nom et e-mail remplis automatiquement */
function mciea_demandeur_select( $current = 0, $fill = false ) {
	$groups = mciea_users_by_group();
	ob_start();
	?>
	<div class="mciea-demandeur">
		<label for="mciea-pour">Demandeur <span class="mciea-muted">(utilisateurs par groupe)</span></label>
		<input type="search" id="mciea-pour-q" class="mciea-pour-q" placeholder="Filtrer : nom, identifiant, groupe…" aria-controls="mciea-pour">
		<select name="pour" id="mciea-pour"<?php echo $fill ? ' data-fill="1"' : ''; ?>>
			<option value="0">— Moi-même —</option>
			<?php foreach ( $groups as $g => $list ) : ?>
			<optgroup label="<?php echo esc_attr( $g . ' (' . count( $list ) . ')' ); ?>">
				<?php foreach ( $list as $u ) : ?>
				<option value="<?php echo esc_attr( $u[0] ); ?>" data-nom="<?php echo esc_attr( $u[1] ); ?>" data-email="<?php echo esc_attr( $u[2] ); ?>" data-q="<?php echo esc_attr( strtolower( remove_accents( $u[1] . ' ' . $u[3] . ' ' . $g ) ) ); ?>"<?php selected( (int) $current, $u[0] ); ?>><?php echo esc_html( $u[1] . ' — ' . $u[3] ); ?></option>
				<?php endforeach; ?>
			</optgroup>
			<?php endforeach; ?>
		</select>
	</div>
	<script>
	(function () {
		var q = document.getElementById('mciea-pour-q'), s = document.getElementById('mciea-pour');
		if (!q || !s) { return; }
		var norm = function (t) { return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
		q.addEventListener('input', function () {
			var v = norm(q.value.trim()), first = null;
			s.querySelectorAll('optgroup').forEach(function (g) {
				var any = false;
				g.querySelectorAll('option').forEach(function (o) { var ok = !v || (o.dataset.q || '').indexOf(v) > -1; o.hidden = !ok; o.disabled = !ok; if (ok) { any = true; if (!first) { first = o; } } });
				g.hidden = !any;
			});
			if (v && first) { s.value = first.value; s.dispatchEvent(new Event('change')); }
		});
		if (s.dataset.fill) {
			s.addEventListener('change', function () {
				var o = s.options[s.selectedIndex], f = s.form;
				if (!o || !f || !o.dataset.nom) { return; }
				if (f.nom) { f.nom.value = o.dataset.nom; } if (f.email) { f.email.value = o.dataset.email; }
			});
		}
	})();
	</script>
	<?php
	return ob_get_clean();
}

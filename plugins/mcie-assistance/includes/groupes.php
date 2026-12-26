<?php
/**
 * MCIE Assistance – affectation des tickets par groupe, résolution et clôture en lot,
 * clôture automatique des tickets résolus, versement des résolutions dans la base de connaissances.
 *
 * Groupe affecté : _mciea_groupe = nom du groupe de l'annuaire (support-n1 techniciens, support-n2 administrateurs Comptes et applications, admins-wordpress niveau 3,
 * admins-wordpress).
 * Par défaut : tout ce qui concerne WordPress → administrateurs WordPress (tous niveaux) ;
 * le reste : niveau 1 → techniciens N1, niveau 2 → N2, niveau 3 → N3, niveau 3 « Annuaire LDAP (Synology) » → administrateurs systèmes et réseaux.
 * Une escalade de niveau déplace le ticket vers le groupe du nouveau niveau (sauf groupe choisi à la main).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCIEA_GROUPES_V', '3' ); /* 2 : developpeur-web renommé admins-wordpress ; 3 : tout WordPress → admins WordPress */
if ( ! defined( 'MCIEA_GROUPE_WP' ) ) { define( 'MCIEA_GROUPE_WP', 'support-n3-wordpress' ); } /* 1.25.0 : admins-wordpress → support-n3-wordpress */

/** Groupes d'affectation : cn => libellé */
function mciea_groupes() {
	$out = array();
	foreach ( array( 'mciea_tech_n1', 'mciea_tech_n2', 'mciea_tech_n3' ) as $slug ) {
		$r = mciea_app_roles()[ $slug ] ?? null;
		if ( ! $r ) { continue; }
		$cn = function_exists( 'mciea_role_group' ) ? mciea_role_group( $slug ) : $r[1];
		if ( $cn ) { $out[ $cn ] = $r[0]; }
	}
	$out[ MCIEA_GROUPE_WP ] = 'Niveau 3 – Administrateur WordPress';
	return (array) apply_filters( 'mciea_groupes', $out );
}

function mciea_groupe_label( $cn ) {
	$g = mciea_groupes();
	return $cn ? ( $g[ $cn ] ?? $cn ) : '';
}

/**
 * Groupe par défaut selon la catégorie et le niveau :
 *  - tout ce qui concerne WordPress (catégorie « Site intranet (WordPress) »), quel que soit le niveau
 *    → Administrateurs WordPress ;
 *  - le reste : niveau 1 → techniciens N1, niveau 2 → N2, niveau 3 → N3,
 *    niveau 3 « Annuaire LDAP (Synology) » → administrateurs systèmes et réseaux.
 */
function mciea_groupe_defaut( $niveau, $cat = '' ) {
	if ( mciea_cat_wordpress( $cat ) ) { return MCIEA_GROUPE_WP; }
	$role = array( '1' => 'mciea_tech_n1', '2' => 'mciea_tech_n2', '3' => 'mciea_tech_n3' )[ (string) $niveau ] ?? 'mciea_tech_n1';
	if ( '3' === (string) $niveau && false !== stripos( (string) $cat, 'LDAP' ) ) { $role = 'mciea_tech_n2'; } /* annuaire LDAP : administrateurs Comptes et applications */
	return function_exists( 'mciea_role_group' ) ? mciea_role_group( $role ) : ( mciea_app_roles()[ $role ][1] ?? '' );
}

/** Catégorie liée à WordPress (site intranet) */
function mciea_cat_wordpress( $cat ) {
	return false !== stripos( (string) $cat, 'WordPress' );
}

/** Groupes de l'utilisateur connecté (rôles de l'assistance + groupes de l'annuaire) */
function mciea_mes_groupes( $uid = 0 ) {
	$uid = $uid ? $uid : get_current_user_id();
	$u   = get_userdata( $uid );
	if ( ! $u ) { return array(); }
	$out = array_map( 'strtolower', (array) get_user_meta( $uid, 'mciel_cns', true ) );
	foreach ( (array) $u->roles as $r ) {
		if ( isset( mciea_app_roles()[ $r ] ) ) { $out[] = function_exists( 'mciea_role_group' ) ? mciea_role_group( $r ) : mciea_app_roles()[ $r ][1]; }
		if ( 'mcie_dev_web' === $r ) { $out[] = MCIEA_GROUPE_WP; }
	}
	if ( array_intersect( array( 'developpeur-web', 'admins-wordpress' ), $out ) ) { $out[] = MCIEA_GROUPE_WP; } /* anciens noms du groupe */
	return array_values( array_unique( array_filter( $out ) ) );
}

/* ------------------------------------------------------------------ */
/* Base de connaissances attribuée à chaque groupe                     */
/* ------------------------------------------------------------------ */
/** Groupe responsable d'une fiche de la base (même règle que les tickets) */
function mciea_kb_groupe_article( $a ) {
	return mciea_groupe_defaut( (string) ( $a['niveau'] ?? '' ) ?: '1', (string) ( $a['cat'] ?? '' ) );
}

/**
 * Groupes dont l'utilisateur voit les fiches dans « Ma base » :
 *  - administrateurs du site / de l'assistance (groupe administrators) : tous ;
 *  - administrateurs systèmes et réseaux : les leurs + N1, N2, N3 (ils traitent tous les niveaux) ;
 *  - technicien assistance (groupe support) : N1, N2, N3 ;
 *  - techniciens N1, N2, N3, administrateurs WordPress : leur groupe.
 */
function mciea_kb_groupes_couverts( $uid = 0 ) {
	$uid = $uid ? $uid : get_current_user_id();
	$mes = mciea_mes_groupes( $uid );
	$all = array_keys( mciea_groupes() );
	if ( user_can( $uid, 'manage_options' ) || user_can( $uid, MCIEA_CAP_GERER ) || in_array( 'administrators', $mes, true ) ) { return $all; }
	$niv = array_filter( array( mciea_role_group( 'mciea_tech_n1' ), mciea_role_group( 'mciea_tech_n2' ), mciea_role_group( 'mciea_tech_n3' ) ) );
	return array_values( array_intersect( $all, array_unique( $mes ) ) );
}

/** Compte limité à sa base attribuée (administrateur WordPress qui n'est ni technicien ni administrateur) */
function mciea_kb_limite() {
	return ! mciea_is_tech() && ! current_user_can( 'manage_options' ) && ! current_user_can( MCIEA_CAP_GERER ) && current_user_can( 'mcie_dev_web' );
}

/** La fiche fait-elle partie de la base attribuée à l'utilisateur ? */
function mciea_kb_attribuee( $a ) {
	return in_array( mciea_kb_groupe_article( $a ), mciea_kb_groupes_couverts(), true );
}

/** Affecte un ticket à un groupe (message dans le fil) */
function mciea_affecter_groupe( $id, $cn, $uid = 0, $manuel = false ) {
	$old = (string) mciea_get( $id, 'groupe' );
	if ( $old === $cn ) { return; }
	update_post_meta( $id, '_mciea_groupe', $cn );
	if ( $manuel ) { update_post_meta( $id, '_mciea_groupe_manuel', 1 ); }
	mciea_add_message( $id, $cn ? 'Affecté au groupe ' . mciea_groupe_label( $cn ) : 'Groupe retiré', 'systeme', false, $uid );
	do_action( 'mciea_groupe_affecte', $id, $cn, $uid );
}

/* Nouveau ticket : groupe par défaut */
add_action( 'wp_insert_post', function ( $id, $post, $update ) {
	if ( $update || MCIEA_CPT !== $post->post_type || mciea_get( $id, 'groupe' ) ) { return; }
	update_post_meta( $id, '_mciea_groupe', mciea_groupe_defaut( (string) mciea_get( $id, 'niveau' ) ?: '1', (string) mciea_get( $id, 'cat' ) ) );
}, 20, 3 );

/* Escalade de niveau : le ticket suit le groupe du niveau (sauf affectation manuelle) */
add_action( 'updated_post_meta', function ( $mid, $id, $key, $val ) {
	if ( '_mciea_niveau' !== $key || MCIEA_CPT !== get_post_type( $id ) || get_post_meta( $id, '_mciea_groupe_manuel', true ) ) { return; }
	$cn = mciea_groupe_defaut( (string) $val, (string) mciea_get( $id, 'cat' ) );
	if ( $cn && $cn !== mciea_get( $id, 'groupe' ) ) { mciea_affecter_groupe( $id, $cn ); }
}, 10, 4 );

/*
 * Mise à niveau : groupe des tickets existants (par lots de 300), tous statuts.
 * Tickets sans groupe ou au groupe calculé automatiquement : groupe recalculé selon la règle actuelle
 * (WordPress → administrateurs WordPress ; le reste → N1, N2, N3, administrateurs systèmes et réseaux).
 * Les groupes choisis à la main sont gardés.
 */
add_action( 'admin_init', function () {
	if ( MCIEA_GROUPES_V === get_option( 'mciea_groupes_v' ) || wp_doing_ajax() || wp_doing_cron() ) { return; }
	if ( get_transient( 'mciea_groupes_lock' ) ) { return; }
	set_transient( 'mciea_groupes_lock', 1, MINUTE_IN_SECONDS );
	global $wpdb;
	$wpdb->update( $wpdb->postmeta, array( 'meta_value' => MCIEA_GROUPE_WP ), array( 'meta_key' => '_mciea_groupe', 'meta_value' => 'developpeur-web' ) ); // phpcs:ignore
	$ids = get_posts( array( 'post_type' => MCIEA_CPT, 'post_status' => 'any', 'posts_per_page' => 300, 'fields' => 'ids', 'no_found_rows' => true, 'mciea_avec_modeles' => true,
		'meta_query' => array(
			array( 'relation' => 'OR', array( 'key' => '_mciea_groupes_v', 'compare' => 'NOT EXISTS' ), array( 'key' => '_mciea_groupes_v', 'value' => MCIEA_GROUPES_V, 'compare' => '!=' ) ),
		) ) ); // phpcs:ignore
	foreach ( $ids as $id ) {
		update_post_meta( $id, '_mciea_groupes_v', MCIEA_GROUPES_V );
		if ( get_post_meta( $id, '_mciea_groupe_manuel', true ) ) { continue; }
		$cn = mciea_groupe_defaut( (string) mciea_get( $id, 'niveau' ) ?: '1', (string) mciea_get( $id, 'cat' ) );
		$old = (string) mciea_get( $id, 'groupe' );
		if ( $cn === $old ) { continue; }
		if ( '' === $old || get_post_meta( $id, '_mciea_modele', true ) ) { update_post_meta( $id, '_mciea_groupe', $cn ); } /* sans message */
		else { mciea_affecter_groupe( $id, $cn ); }
	}
	if ( count( $ids ) < 300 ) { update_option( 'mciea_groupes_v', MCIEA_GROUPES_V, false ); }
	wp_cache_flush();
	delete_transient( 'mciea_groupes_lock' );
} );

/* Catégorie changée (à la main ou par le classement automatique) : le groupe suit, sauf choix manuel */
add_action( 'updated_post_meta', function ( $mid, $id, $key, $val ) {
	if ( '_mciea_cat' !== $key || MCIEA_CPT !== get_post_type( $id ) || get_post_meta( $id, '_mciea_groupe_manuel', true ) ) { return; }
	$cn = mciea_groupe_defaut( (string) mciea_get( $id, 'niveau' ) ?: '1', (string) $val );
	if ( $cn && $cn !== mciea_get( $id, 'groupe' ) ) { mciea_affecter_groupe( $id, $cn ); }
}, 10, 4 );

/* ------------------------------------------------------------------ */
/* Résoudre / clore en lot                                             */
/* ------------------------------------------------------------------ */
/**
 * $quoi : resolu | clos | groupe. $solution : texte de résolution (visible par le demandeur,
 * repris dans la base de connaissances). Retourne le nombre de tickets traités.
 */
function mciea_lot( $ids, $quoi, $solution = '', $groupe = '', $tech = 0 ) {
	$uid = get_current_user_id();
	$n   = 0;
	foreach ( array_unique( array_map( 'intval', (array) $ids ) ) as $id ) {
		if ( MCIEA_CPT !== get_post_type( $id ) ) { continue; }
		$st = (string) mciea_get( $id, 'statut' );
		if ( 'assigner' === $quoi ) {
			if ( function_exists( 'mciea_assigner' ) && mciea_assigner( $id, (int) $tech, $uid ) ) { $n++; }
			continue;
		}
		if ( 'groupe' === $quoi ) {
			if ( isset( mciea_groupes()[ $groupe ] ) ) { mciea_affecter_groupe( $id, $groupe, $uid, true ); $n++; }
			continue;
		}
		if ( '' !== $solution ) {
			mciea_add_message( $id, 'Résolution : ' . $solution, 'technicien', false, $uid );
			if ( '' === trim( (string) mciea_get( $id, 'kb_solution' ) ) ) { update_post_meta( $id, '_mciea_kb_solution', $solution ); }
		}
		if ( ! mciea_get( $id, 'tech' ) && ! mciea_get( $id, 'tech_nom' ) ) { update_post_meta( $id, '_mciea_tech', $uid ); }
		if ( 'resolu' === $quoi && ! in_array( $st, array( 'resolu', 'clos' ), true ) ) { mciea_set_statut( $id, 'resolu', $uid ); $n++; }
		if ( 'clos' === $quoi && 'clos' !== $st ) {
			if ( 'resolu' !== $st ) { mciea_set_statut( $id, 'resolu', $uid ); }
			mciea_set_statut( $id, 'clos', $uid );
			$n++;
		}
		if ( 'oui' !== mciea_get( $id, 'kb' ) && 'non' !== mciea_get( $id, 'kb' ) ) { update_post_meta( $id, '_mciea_kb', 'oui' ); } /* résolution versée dans la base */
	}
	if ( function_exists( 'mciea_kb_flush' ) ) { mciea_kb_flush(); }
	return $n;
}

function mciea_do_lot() {
	if ( ! mciea_is_tech() ) { mciea_redirect( array( 'mciea_err' => 'acces' ) ); }
	$ids  = array_map( 'intval', (array) wp_unslash( $_POST['tickets'] ?? array() ) ); // phpcs:ignore
	$quoi = mciea_post( 'lot_quoi', 'key' );
	$sol  = mb_substr( mciea_post( 'lot_solution', 'textarea' ), 0, 4000 );
	$grp  = sanitize_text_field( wp_unslash( $_POST['lot_groupe'] ?? '' ) ); // phpcs:ignore
	$tch  = mciea_post( 'lot_tech', 'int' );
	$n    = $ids && in_array( $quoi, array( 'resolu', 'clos', 'groupe', 'assigner' ), true ) ? mciea_lot( $ids, $quoi, $sol, $grp, $tch ) : 0;
	$tu   = $tch ? get_userdata( $tch ) : null;
	set_transient( 'mciea_lot_msg_' . get_current_user_id(), $n ? sprintf( '%d ticket(s) %s.', $n, array( 'resolu' => 'résolu(s)', 'clos' => 'clos', 'groupe' => 'affecté(s) au groupe ' . mciea_groupe_label( $grp ), 'assigner' => 'assigné(s) à ' . ( $tu ? $tu->display_name : '' ) )[ $quoi ] ) : 'Aucun ticket modifié : cochez des tickets et choisissez une action.', 120 );
	$back = array( 'vue' => 'file' );
	foreach ( array( 'statut', 'groupe', 'tech', 'q' ) as $k ) { $v = mciea_post( 'f_' . $k ); if ( '' !== $v ) { $back[ $k ] = $v; } }
	mciea_redirect( $back );
}

/** Barre d'actions groupées au-dessus de la file */
function mciea_lot_barre() {
	$m = get_transient( 'mciea_lot_msg_' . get_current_user_id() );
	if ( $m ) { delete_transient( 'mciea_lot_msg_' . get_current_user_id() ); echo '<div class="mciea-box mciea-ok" role="status">' . esc_html( $m ) . '</div>'; }
	?>
	<div class="mciea-lot" id="mciea-lot">
		<label class="mciea-lot-all"><input type="checkbox" id="mciea-lot-all" form="mciea-lot-form"> Tout cocher</label>
		<select name="lot_quoi" form="mciea-lot-form" aria-label="Action groupée">
			<option value="">Action sur la sélection…</option>
			<option value="resolu">Marquer résolus</option>
			<option value="clos">Clore (résolus et clos)</option>
			<option value="groupe">Assigner un groupe…</option>
			<option value="assigner">Assigner à…</option>
		</select>
		<?php echo function_exists( 'mciea_assigner_select' ) ? mciea_assigner_select( 'lot_tech', 0, '— Choisir —', 'form="mciea-lot-form" aria-label="Assigner à"' ) : ''; // phpcs:ignore ?>
		<select name="lot_groupe" form="mciea-lot-form" aria-label="Groupe">
			<?php foreach ( mciea_groupes() as $cn => $l ) : ?><option value="<?php echo esc_attr( $cn ); ?>"><?php echo esc_html( $l . ' (' . $cn . ')' ); ?></option><?php endforeach; ?>
		</select>
		<textarea name="lot_solution" form="mciea-lot-form" rows="1" placeholder="Résolution (facultatif) : visible par le demandeur et ajoutée à la base de connaissances" aria-label="Résolution"></textarea>
		<button class="btn primary" type="submit" form="mciea-lot-form">Appliquer</button>
	</div>
	<script>
	(function () {
		var all = document.getElementById('mciea-lot-all'); if (!all) { return; }
		all.addEventListener('change', function () { document.querySelectorAll('.mciea-lot-cb').forEach(function (c) { c.checked = all.checked; }); });
		var q = document.querySelector('#mciea-lot select[name=lot_quoi]'), g = document.querySelector('#mciea-lot select[name=lot_groupe]'), t = document.querySelector('#mciea-lot textarea'), a = document.querySelector('#mciea-lot select[name=lot_tech]');
		function sync() { g.hidden = q.value !== 'groupe'; if (a) { a.hidden = q.value !== 'assigner'; } t.hidden = q.value === 'groupe' || q.value === 'assigner' || q.value === ''; }
		q.addEventListener('change', sync); sync();
	})();
	</script>
	<?php
}

/* ------------------------------------------------------------------ */
/* Clôture automatique des tickets résolus                             */
/* ------------------------------------------------------------------ */
function mciea_auto_clore_jours() { return (int) apply_filters( 'mciea_auto_clore_jours', 7 ); }
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'mciea_auto_clore' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mciea_auto_clore' ); }
} );
add_action( 'mciea_auto_clore', function () {
	$j = mciea_auto_clore_jours();
	if ( $j <= 0 ) { return; }
	$ids = get_posts( array( 'post_type' => MCIEA_CPT, 'post_status' => 'private', 'posts_per_page' => 200, 'fields' => 'ids', 'no_found_rows' => true,
		'meta_query' => array( array( 'key' => '_mciea_statut', 'value' => 'resolu' ), array( 'key' => '_mciea_resolu_le', 'value' => time() - $j * DAY_IN_SECONDS, 'compare' => '<', 'type' => 'NUMERIC' ) ) ) ); // phpcs:ignore
	foreach ( $ids as $id ) {
		mciea_set_statut( $id, 'clos', 0 );
		mciea_add_message( $id, sprintf( 'Clôture automatique : ticket résolu depuis plus de %d jours sans nouvelle réponse.', $j ), 'systeme' );
	}
} );

/* ------------------------------------------------------------------ */
/* Base de connaissances : verser toutes les résolutions               */
/* ------------------------------------------------------------------ */
/** Publie dans la base tous les tickets résolus ou clos qui ont une résolution écrite. Retourne le nombre ajouté. */
function mciea_kb_verser_tout() {
	$n   = 0;
	$ids = get_posts( array( 'post_type' => MCIEA_CPT, 'post_status' => 'private', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'mciea_avec_modeles' => true,
		'meta_query' => array( array( 'key' => '_mciea_statut', 'value' => array( 'resolu', 'clos' ), 'compare' => 'IN' ) ) ) ); // phpcs:ignore
	$GLOBALS['mciea_kb_pause'] = true;
	foreach ( $ids as $id ) {
		if ( 'non' === mciea_get( $id, 'kb' ) || 'oui' === mciea_get( $id, 'kb' ) ) { continue; }
		$a = function_exists( 'mciea_kb_article' ) ? mciea_kb_article( $id ) : null;
		if ( ! $a || '' === trim( (string) $a['solution'] ) ) { continue; }
		update_post_meta( $id, '_mciea_kb', 'oui' );
		$n++;
	}
	$GLOBALS['mciea_kb_pause'] = false;
	if ( function_exists( 'mciea_kb_flush' ) ) { mciea_kb_flush(); }
	return $n;
}

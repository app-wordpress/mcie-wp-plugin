<?php
/**
 * MCIE Assistance – administration : liste des tickets, fiche de traitement, réglages, widget.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* Un ticket reste toujours privé (jamais publié sur le site) */
add_filter( 'wp_insert_post_data', function ( $data ) {
	if ( MCIEA_CPT === $data['post_type'] && ! in_array( $data['post_status'], array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
		$data['post_status'] = 'private';
	}
	return $data;
} );

/* Ticket créé depuis l'administration : numéro et valeurs par défaut */
add_action( 'save_post_' . MCIEA_CPT, function ( $id, $post, $update ) {
	if ( wp_is_post_revision( $id ) || 'auto-draft' === $post->post_status || 'trash' === $post->post_status ) { return; }
	if ( mciea_get( $id, 'num' ) ) { return; }
	$u = get_userdata( (int) $post->post_author );
	update_post_meta( $id, '_mciea_num', mciea_next_num() );
	update_post_meta( $id, '_mciea_cle', wp_generate_password( 24, false, false ) );
	foreach ( array( 'type' => 'incident', 'cat' => 'Autre', 'prio' => 'normale', 'statut' => 'nouveau' ) as $k => $v ) {
		if ( '' === (string) mciea_get( $id, $k ) ) { update_post_meta( $id, '_mciea_' . $k, $v ); }
	}
	if ( '' === (string) mciea_get( $id, 'nom' ) && $u ) {
		update_post_meta( $id, '_mciea_nom', $u->display_name );
		update_post_meta( $id, '_mciea_email', $u->user_email );
	}
	update_post_meta( $id, '_mciea_maj', time() );
}, 5, 3 );

/* ------------------------------------------------------------------ */
/* Liste des tickets                                                   */
/* ------------------------------------------------------------------ */
add_filter( 'manage_' . MCIEA_CPT . '_posts_columns', function () {
	return array(
		'cb'           => '<input type="checkbox">',
		'mciea_num'    => 'Numéro',
		'title'        => 'Objet',
		'mciea_dem'    => 'Demandeur',
		'mciea_cat'    => 'Catégorie',
		'mciea_prio'   => 'Priorité',
		'mciea_statut' => 'Statut',
		'mciea_tech'   => 'Technicien',
		'date'         => 'Ouvert le',
	);
} );

add_action( 'manage_' . MCIEA_CPT . '_posts_custom_column', function ( $col, $id ) {
	$t = mciea_ticket( $id );
	switch ( $col ) {
		case 'mciea_num':    echo '<strong>' . esc_html( $t['num'] ) . '</strong>'; break;
		case 'mciea_dem':    echo esc_html( $t['nom'] ) . '<br><small>' . esc_html( $t['email'] ) . '</small>'; break;
		case 'mciea_cat':    echo esc_html( mciea_type_court( $t['type'] ) . ' · ' . $t['cat'] ); break;
		case 'mciea_prio':   echo mciea_prio_badge( $t['prio'] ); break; // phpcs:ignore
		case 'mciea_statut': echo mciea_badge( $t['statut'] ); break; // phpcs:ignore
		case 'mciea_tech':
			$u = $t['tech'] ? get_userdata( $t['tech'] ) : null;
			echo $u ? esc_html( $u->display_name ) : '—';
			break;
	}
}, 10, 2 );

add_filter( 'post_row_actions', function ( $actions, $post ) {
	if ( MCIEA_CPT === $post->post_type ) {
		unset( $actions['inline hide-if-no-js'], $actions['view'] );
		$actions['mciea_front'] = '<a href="' . esc_url( mciea_page_url( array( 'ticket' => $post->ID ) ) ) . '">Traiter sur la page Assistance</a>';
	}
	return $actions;
}, 10, 2 );

/* Filtre par statut */
add_action( 'restrict_manage_posts', function ( $type ) {
	if ( MCIEA_CPT !== $type ) { return; }
	$cur = isset( $_GET['mciea_statut'] ) ? sanitize_key( wp_unslash( $_GET['mciea_statut'] ) ) : ''; // phpcs:ignore
	echo '<select name="mciea_statut"><option value="">Tous les statuts</option>';
	foreach ( mciea_statuts() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select>';
} );

add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || MCIEA_CPT !== $q->get( 'post_type' ) ) { return; }
	$s = isset( $_GET['mciea_statut'] ) ? sanitize_key( wp_unslash( $_GET['mciea_statut'] ) ) : ''; // phpcs:ignore
	if ( isset( mciea_statuts()[ $s ] ) ) {
		$q->set( 'meta_query', array( array( 'key' => '_mciea_statut', 'value' => $s ) ) );
	}
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$screen = get_current_screen();
	if ( $screen && ( MCIEA_CPT === $screen->post_type || 'dashboard' === $screen->id ) ) {
		wp_enqueue_style( 'mcie-assistance-admin', MCIEA_URL . 'assets/admin.css', array(), MCIEA_VERSION );
	}
} );

/* ------------------------------------------------------------------ */
/* Fiche de traitement                                                 */
/* ------------------------------------------------------------------ */
add_action( 'add_meta_boxes_' . MCIEA_CPT, function () {
	add_meta_box( 'mciea_suivi', 'Traitement', 'mciea_box_suivi', MCIEA_CPT, 'side', 'high' );
	add_meta_box( 'mciea_fil', 'Échanges', 'mciea_box_fil', MCIEA_CPT, 'normal', 'high' );
} );

function mciea_box_suivi( $post ) {
	$t = mciea_ticket( $post );
	wp_nonce_field( 'mciea_admin_save', '_mciea_admin' );
	echo '<p><strong>' . esc_html( $t['num'] ? $t['num'] : 'Nouveau ticket' ) . '</strong></p>';
	echo '<p><label>Type<br><select name="mciea[type]" class="widefat">';
	foreach ( mciea_types() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $t['type'], $k, false ) . '>' . esc_html( mciea_type_court( $k ) ) . '</option>'; }
	echo '</select></label></p><p><label>Catégorie<br><select name="mciea[cat]" class="widefat">';
	$cats = mciea_categories();
	if ( $t['cat'] && ! in_array( $t['cat'], $cats, true ) ) { $cats[] = $t['cat']; }
	foreach ( $cats as $c ) { echo '<option' . selected( $t['cat'], $c, false ) . '>' . esc_html( $c ) . '</option>'; }
	echo '</select></label></p><p><label>Priorité<br><select name="mciea[prio]" class="widefat">';
	foreach ( mciea_priorites() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $t['prio'] ? $t['prio'] : 'normale', $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select></label></p><p><label>Statut<br><select name="mciea[statut]" class="widefat">';
	foreach ( mciea_statuts() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $t['statut'] ? $t['statut'] : 'nouveau', $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select></label></p><p><label>Technicien<br><select name="mciea[tech]" class="widefat"><option value="0">— Non assigné —</option>';
	foreach ( mciea_techniciens() as $u ) { echo '<option value="' . (int) $u->ID . '"' . selected( $t['tech'], (int) $u->ID, false ) . '>' . esc_html( $u->display_name ) . '</option>'; }
	echo '</select></label></p>';
	if ( function_exists( 'mciea_groupe_select' ) ) { echo '<p><label>Assigner un groupe<br>' . mciea_groupe_select( 'mciea[groupe]', (string) mciea_get( $t['id'], 'groupe' ), '— Aucun —', 'class="widefat"' ) . '</label></p>'; } // phpcs:ignore
	echo '<hr><p><label>Demandeur<br><input class="widefat" name="mciea[nom]" value="' . esc_attr( $t['nom'] ) . '"></label></p>';
	echo '<p><label>E-mail<br><input class="widefat" type="email" name="mciea[email]" value="' . esc_attr( $t['email'] ) . '"></label></p>';
	echo '<p><label>Poste ou salle<br><input class="widefat" name="mciea[poste]" value="' . esc_attr( $t['poste'] ) . '"></label></p>';
	if ( $t['num'] ) {
		echo '<p><a href="' . esc_url( mciea_page_url( array( 'ticket' => $post->ID ) ) ) . '">Voir sur la page Assistance →</a></p>';
	}
}

function mciea_box_fil( $post ) {
	$msgs = mciea_messages( $post->ID, true );
	echo '<ol class="mciea-admin-thread">';
	if ( ! $msgs ) { echo '<li class="is-systeme">Aucun échange pour le moment.</li>'; }
	foreach ( $msgs as $m ) {
		$who = 'systeme' === $m['role'] ? '' : '<b>' . esc_html( $m['nom'] ) . '</b> · ' . ( 'technicien' === $m['role'] ? 'Technicien' : 'Demandeur' ) . ( ! empty( $m['interne'] ) ? ' · note interne' : '' ) . ' · ';
		echo '<li class="is-' . esc_attr( $m['role'] ) . ( ! empty( $m['interne'] ) ? ' is-interne' : '' ) . '"><div class="mciea-h">' . $who . esc_html( wp_date( 'd/m/Y H:i', (int) $m['date'] ) ) . '</div>' // phpcs:ignore
			. wp_kses_post( wpautop( esc_html( $m['texte'] ) ) ) . '</li>';
	}
	echo '</ol>';
	echo '<p><label for="mciea_reponse"><strong>Ajouter une réponse</strong> (envoyée au demandeur par e-mail à l\'enregistrement)</label>';
	echo '<textarea id="mciea_reponse" name="mciea_reponse" rows="4" class="widefat"></textarea></p>';
	echo '<p><label><input type="checkbox" name="mciea_interne" value="1"> Note interne (invisible pour le demandeur, pas d\'e-mail)</label></p>';
	if ( function_exists( 'mciea_pj_champ' ) ) { echo mciea_pj_champ() . mciea_pj_erreurs() . mciea_pj_liste( $post->ID, true ); } // phpcs:ignore
}

add_action( 'save_post_' . MCIEA_CPT, function ( $id ) {
	if ( ! isset( $_POST['_mciea_admin'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_mciea_admin'] ) ), 'mciea_admin_save' ) ) { return; }
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
	if ( ! current_user_can( 'edit_post', $id ) || ! mciea_is_tech() ) { return; }
	$in  = isset( $_POST['mciea'] ) && is_array( $_POST['mciea'] ) ? wp_unslash( $_POST['mciea'] ) : array(); // phpcs:ignore
	$uid = get_current_user_id();
	$t   = mciea_ticket( $id );

	if ( isset( $in['type'] ) && isset( mciea_types()[ $in['type'] ] ) ) { update_post_meta( $id, '_mciea_type', sanitize_key( $in['type'] ) ); }
	if ( isset( $in['cat'] ) ) { update_post_meta( $id, '_mciea_cat', sanitize_text_field( $in['cat'] ) ); }
	foreach ( array( 'nom', 'poste' ) as $k ) {
		if ( isset( $in[ $k ] ) ) { update_post_meta( $id, '_mciea_' . $k, sanitize_text_field( $in[ $k ] ) ); }
	}
	if ( isset( $in['email'] ) && is_email( $in['email'] ) ) { update_post_meta( $id, '_mciea_email', sanitize_email( $in['email'] ) ); }
	if ( isset( $in['prio'] ) && isset( mciea_priorites()[ $in['prio'] ] ) && $in['prio'] !== $t['prio'] ) {
		update_post_meta( $id, '_mciea_prio', sanitize_key( $in['prio'] ) );
		if ( $t['prio'] ) { mciea_add_message( $id, 'Priorité : ' . mciea_label( mciea_priorites(), $t['prio'] ) . ' → ' . mciea_priorites()[ $in['prio'] ], 'systeme' ); }
	}
	if ( isset( $in['tech'] ) ) {
		$tech = (int) $in['tech'];
		if ( $tech !== $t['tech'] && ( 0 === $tech || mciea_is_tech( $tech ) || ( function_exists( 'mciea_assignable' ) && mciea_assignable( $tech ) ) ) ) {
			update_post_meta( $id, '_mciea_tech', $tech );
			$u = $tech ? get_userdata( $tech ) : null;
			mciea_add_message( $id, $u ? 'Assigné à ' . $u->display_name : 'Ticket désassigné', 'systeme' );
			if ( $tech ) { do_action( 'mciea_assigne', $id, $tech, $uid ); }
		}
	}
	if ( ! empty( $in['groupe'] ) && function_exists( 'mciea_groupes' ) && isset( mciea_groupes()[ $in['groupe'] ] ) ) { mciea_affecter_groupe( $id, sanitize_text_field( $in['groupe'] ), $uid, true ); }
	$rep = isset( $_POST['mciea_reponse'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['mciea_reponse'] ) ) ) : '';
	if ( '' !== $rep ) {
		$interne = ! empty( $_POST['mciea_interne'] );
		mciea_add_message( $id, $rep, 'technicien', $interne, $uid );
		do_action( 'mciea_message_ajoute', $id, 'technicien', $rep, $interne );
	}
	if ( isset( $in['statut'] ) && $t['statut'] ) { mciea_set_statut( $id, sanitize_key( $in['statut'] ), $uid ); }
}, 20 );

/* ------------------------------------------------------------------ */
/* Réglages                                                            */
/* ------------------------------------------------------------------ */
add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . MCIEA_CPT, 'Réglages de l\'assistance', 'Réglages', 'mciea_gerer', 'mciea-reglages', 'mciea_page_reglages' );
} );

add_action( 'admin_init', function () {
	register_setting( 'mciea_reglages', 'mciea_reglages', array(
		'type'              => 'array',
		'sanitize_callback' => function ( $in ) {
			$in  = (array) $in;
			$old = mciea_opt();
			return array(
				'email'      => isset( $in['email'] ) && is_email( $in['email'] ) ? sanitize_email( $in['email'] ) : $old['email'],
				'prefixe'    => isset( $in['prefixe'] ) ? substr( strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $in['prefixe'] ) ), 0, 8 ) : 'AST',
				'categories' => isset( $in['categories'] ) ? sanitize_textarea_field( $in['categories'] ) : $old['categories'],
				'invites'    => empty( $in['invites'] ) ? 0 : 1,
				'menu'       => empty( $in['menu'] ) ? 0 : 1,
				'kb_actif'   => empty( $in['kb_actif'] ) ? 0 : 1,
				'kb_auto'    => empty( $in['kb_auto'] ) ? 0 : 1,
				'kb_public'  => 0,
				'demandeurs_seuls' => isset( $in['demandeurs_seuls'] ) ? (int) $in['demandeurs_seuls'] : (int) $old['demandeurs_seuls'],
				'page_id'    => isset( $in['page_id'] ) ? absint( $in['page_id'] ) : $old['page_id'],
				'reponses'   => isset( $in['reponses'] ) ? sanitize_textarea_field( $in['reponses'] ) : $old['reponses'],
			);
		},
	) );
} );

function mciea_page_reglages() {
	$o = mciea_opt();
	?>
	<div class="wrap">
		<h1>Réglages de l'assistance</h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'mciea_reglages' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="mciea-email">E-mail du support</label></th>
					<td><input id="mciea-email" type="email" class="regular-text" name="mciea_reglages[email]" value="<?php echo esc_attr( $o['email'] ); ?>">
					<p class="description">Reçoit les nouveaux tickets et les messages des tickets non assignés.</p></td></tr>
				<tr><th scope="row"><label for="mciea-prefixe">Préfixe des numéros</label></th>
					<td><input id="mciea-prefixe" class="small-text" name="mciea_reglages[prefixe]" value="<?php echo esc_attr( $o['prefixe'] ); ?>">
					<p class="description">Exemple : <?php echo esc_html( ( $o['prefixe'] ? $o['prefixe'] : 'AST' ) . '-' . wp_date( 'Y' ) . '-0001' ); ?></p></td></tr>
				<tr><th scope="row"><label for="mciea-cats">Catégories</label></th>
					<td><textarea id="mciea-cats" class="large-text" rows="7" name="mciea_reglages[categories]"><?php echo esc_textarea( $o['categories'] ); ?></textarea>
					<p class="description">Une catégorie par ligne.</p></td></tr>
				<tr><th scope="row"><label for="mciea-rep">Réponses types</label></th>
					<td><textarea id="mciea-rep" class="large-text" rows="6" name="mciea_reglages[reponses]"><?php echo esc_textarea( $o['reponses'] ); ?></textarea>
					<p class="description">Une par ligne : <code>Titre | texte de la réponse</code>. Proposées aux techniciens dans l'Espace technicien.</p></td></tr>
				<tr><th scope="row">Demandes sans compte</th>
					<td><label><input type="checkbox" name="mciea_reglages[invites]" value="1" <?php checked( $o['invites'] ); ?>> Autoriser les visiteurs non connectés (nom + e-mail, suivi par lien privé)</label></td></tr>
				<tr><th scope="row"><label for="mciea-page">Page Assistance</label></th>
					<td><?php wp_dropdown_pages( array( 'name' => 'mciea_reglages[page_id]', 'id' => 'mciea-page', 'selected' => (int) $o['page_id'], 'show_option_none' => '— Choisir —', 'option_none_value' => 0 ) ); ?>
					<p class="description">Page qui contient le shortcode <code>[mcie_assistance]</code>.</p></td></tr>
				<tr><th scope="row">Menu</th>
					<td><label><input type="checkbox" name="mciea_reglages[menu]" value="1" <?php checked( $o['menu'] ); ?>> Ajouter « Assistance » au sous-menu « Applications » et à la page Applications</label></td></tr>
				<tr><th scope="row">Base de connaissances</th>
					<td><label><input type="checkbox" name="mciea_reglages[kb_actif]" value="1" <?php checked( $o['kb_actif'] ); ?>> Activer la base de connaissances (onglet « Base de connaissances » de l'espace d'administration de l'assistance)</label><br>
					<label><input type="checkbox" name="mciea_reglages[kb_auto]" value="1" <?php checked( $o['kb_auto'] ); ?>> Publier automatiquement les tickets résolus et clos (sinon : seulement ceux qu'un technicien publie)</label><br>
					<em>Réservée aux techniciens et aux administrateurs : elle n'est jamais visible des demandeurs.</em>
					<p class="description">Les fiches sont anonymisées : ni nom, ni e-mail, ni poste ; les notes internes ne sont jamais publiées. Dans chaque ticket, un technicien peut exclure la fiche, changer son titre ou rédiger la solution.</p></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php if ( function_exists( 'mciea_modeles_box' ) ) { mciea_modeles_box(); } ?>
		<?php if ( function_exists( 'mciea_roles_box' ) ) { echo '<div class="mciea">'; mciea_roles_box( 'admin' ); echo '</div>'; } ?>
		<h2>Techniciens</h2>
		<p>Donnez le rôle <strong>Technicien assistance</strong> aux comptes qui traitent les tickets (Utilisateurs → Modifier → Rôle). Les administrateurs sont aussi techniciens.</p>
		<ul>
			<?php foreach ( mciea_techniciens() as $u ) : ?><li><?php echo esc_html( $u->display_name . ' – ' . $u->user_email ); ?></li><?php endforeach; ?>
		</ul>
	</div>
	<?php
}

/* ------------------------------------------------------------------ */
/* Widget du tableau de bord                                            */
/* ------------------------------------------------------------------ */
add_action( 'wp_dashboard_setup', function () {
	if ( ! mciea_is_tech() ) { return; }
	wp_add_dashboard_widget( 'mciea_widget', 'Assistance', function () {
		$c = mciea_compter();
		echo '<ul class="mciea-dash">';
		foreach ( array( 'nouveau', 'en_cours', 'attente' ) as $s ) {
			echo '<li>' . mciea_badge( $s ) . ' <b>' . (int) $c[ $s ] . '</b></li>'; // phpcs:ignore
		}
		echo '</ul><p><a class="button button-primary" href="' . esc_url( admin_url( 'edit.php?post_type=' . MCIEA_CPT . '&page=mciea-espace' ) ) . '">Ouvrir l\'espace technicien</a> <a class="button" href="' . esc_url( mciea_page_url( array( 'vue' => 'file' ) ) ) . '">File sur le site</a></p>';
	} );
} );

/* Lien « Réglages » dans la liste des extensions */
add_filter( 'plugin_action_links_' . plugin_basename( MCIEA_FILE ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . MCIEA_CPT . '&page=mciea-reglages' ) ) . '">Réglages</a>' );
	return $links;
} );

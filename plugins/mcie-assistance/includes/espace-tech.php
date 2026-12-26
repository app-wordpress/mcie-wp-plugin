<?php
/**
 * MCIE Assistance – Espace technicien (administration) : tableau de bord, file des tickets,
 * fiche de traitement, création d'un ticket pour un utilisateur, réponses types.
 * Menu : Assistance > Espace technicien.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciea_esp_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'post_type' => MCIEA_CPT, 'page' => 'mciea-espace' ), $args ), admin_url( 'edit.php' ) );
}

function mciea_esp_action_url( $do, $id = 0 ) {
	return wp_nonce_url( add_query_arg( array( 'action' => 'mciea_esp', 'do' => $do, 'id' => $id ), admin_url( 'admin-post.php' ) ), 'mciea_esp' );
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . MCIEA_CPT, 'Espace technicien', 'Espace technicien', MCIEA_CAP, 'mciea-espace', 'mciea_esp_page', 0 );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false !== strpos( (string) $hook, 'mciea-espace' ) ) {
		wp_enqueue_style( 'mcie-assistance-admin', MCIEA_URL . 'assets/admin.css', array(), MCIEA_VERSION );
	}
} );

/* ------------------------------------------------------------------ */
/* Requêtes                                                            */
/* ------------------------------------------------------------------ */
function mciea_esp_filters() {
	$g = function ( $k ) { return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; }; // phpcs:ignore
	return array(
		'statut' => $g( 'f_statut' ) ? $g( 'f_statut' ) : 'ouverts',
		'prio'   => $g( 'f_prio' ),
		'type'   => $g( 'f_type' ),
		'tech'   => $g( 'f_tech' ),
		's'      => $g( 's' ),
		'paged'  => max( 1, (int) $g( 'paged' ) ),
	);
}

function mciea_esp_meta( $f ) {
	$mq = array( 'relation' => 'AND' );
	if ( 'ouverts' === $f['statut'] ) {
		$mq[] = array( 'key' => '_mciea_statut', 'value' => array( 'nouveau', 'en_cours', 'attente' ), 'compare' => 'IN' );
	} elseif ( isset( mciea_statuts()[ $f['statut'] ] ) ) {
		$mq[] = array( 'key' => '_mciea_statut', 'value' => $f['statut'] );
	}
	if ( isset( mciea_priorites()[ $f['prio'] ] ) ) { $mq[] = array( 'key' => '_mciea_prio', 'value' => $f['prio'] ); }
	if ( isset( mciea_types()[ $f['type'] ] ) ) { $mq[] = array( 'key' => '_mciea_type', 'value' => $f['type'] ); }
	if ( 'aucun' === $f['tech'] ) {
		$mq[] = array( 'relation' => 'OR', array( 'key' => '_mciea_tech', 'compare' => 'NOT EXISTS' ), array( 'key' => '_mciea_tech', 'value' => '0' ) );
	} elseif ( 'moi' === $f['tech'] ) {
		$mq[] = array( 'key' => '_mciea_tech', 'value' => get_current_user_id() );
	} elseif ( ctype_digit( (string) $f['tech'] ) && (int) $f['tech'] > 0 ) {
		$mq[] = array( 'key' => '_mciea_tech', 'value' => (int) $f['tech'] );
	}
	return $mq;
}

function mciea_esp_query( $f ) {
	$args = array(
		'post_type'      => MCIEA_CPT,
		'post_status'    => 'private',
		'posts_per_page' => 20,
		'paged'          => $f['paged'],
		'meta_key'       => '_mciea_maj', // phpcs:ignore
		'orderby'        => 'meta_value_num',
		'order'          => 'DESC',
		'meta_query'     => mciea_esp_meta( $f ), // phpcs:ignore
	);
	if ( '' !== $f['s'] ) {
		if ( preg_match( '/^[A-Za-z0-9]+-\d{4}-\d+$/', $f['s'] ) ) {
			$args['meta_query'][] = array( 'key' => '_mciea_num', 'value' => strtoupper( $f['s'] ) );
		} else {
			$args['s'] = $f['s'];
		}
	}
	return new WP_Query( $args );
}

function mciea_esp_count( $mq ) {
	$q = new WP_Query( array( 'post_type' => MCIEA_CPT, 'post_status' => 'private', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_query' => $mq ) ); // phpcs:ignore
	return (int) $q->found_posts;
}

/* ------------------------------------------------------------------ */
/* Réponses types                                                      */
/* ------------------------------------------------------------------ */
function mciea_reponses_types() {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) mciea_opt( 'reponses' ) ) as $l ) {
		if ( false === strpos( $l, '|' ) ) { continue; }
		list( $titre, $texte ) = array_map( 'trim', explode( '|', $l, 2 ) );
		if ( '' !== $titre && '' !== $texte ) { $out[ $titre ] = str_replace( '\n', "\n", $texte ); }
	}
	return $out;
}

/* ------------------------------------------------------------------ */
/* Traitement des actions                                              */
/* ------------------------------------------------------------------ */
add_action( 'admin_post_mciea_esp', 'mciea_esp_post' );

function mciea_esp_back( $args = array() ) {
	wp_safe_redirect( mciea_esp_url( $args ) );
	exit;
}

function mciea_esp_assigner( $id, $tech, $par ) {
	$t = mciea_ticket( $id );
	if ( ! $t || $tech === $t['tech'] ) { return; }
	if ( 0 !== $tech && ! mciea_is_tech( $tech ) && ! ( function_exists( 'mciea_assignable' ) && mciea_assignable( $tech ) ) ) { return; }
	update_post_meta( $id, '_mciea_tech', $tech );
	$u = $tech ? get_userdata( $tech ) : null;
	mciea_add_message( $id, $u ? 'Assigné à ' . $u->display_name : 'Ticket désassigné', 'systeme' );
	if ( $tech ) { do_action( 'mciea_assigne', $id, $tech, $par ); }
}

function mciea_esp_prendre( $id ) {
	$uid = get_current_user_id();
	$t   = mciea_ticket( $id );
	if ( ! $t ) { return; }
	if ( $t['tech'] !== $uid ) {
		update_post_meta( $id, '_mciea_tech', $uid );
		mciea_add_message( $id, 'Pris en charge par ' . wp_get_current_user()->display_name, 'systeme' );
	}
	if ( 'nouveau' === $t['statut'] ) { mciea_set_statut( $id, 'en_cours', $uid ); }
}

function mciea_esp_post() {
	if ( ! mciea_is_tech() ) { wp_die( 'Accès refusé.', 403 ); }
	check_admin_referer( 'mciea_esp' );
	$do  = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : ''; // phpcs:ignore
	$id  = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0; // phpcs:ignore
	$uid = get_current_user_id();

	if ( 'prendre' === $do && mciea_ticket( $id ) ) {
		mciea_esp_prendre( $id );
		mciea_esp_back( array( 'vue' => 'ticket', 'id' => $id, 'm' => 'ok' ) );
	}

	if ( 'bulk' === $do ) {
		$ids  = isset( $_POST['ids'] ) ? array_map( 'absint', (array) $_POST['ids'] ) : array(); // phpcs:ignore
		$bulk = isset( $_POST['bulk'] ) ? sanitize_text_field( wp_unslash( $_POST['bulk'] ) ) : '';
		$n    = 0;
		foreach ( $ids as $i ) {
			if ( ! mciea_ticket( $i ) ) { continue; }
			if ( 'prendre' === $bulk ) { mciea_esp_prendre( $i ); ++$n; }
			elseif ( 0 === strpos( $bulk, 'statut:' ) ) {
				$s = substr( $bulk, 7 );
				if ( isset( mciea_statuts()[ $s ] ) ) {
					if ( 'nouveau' !== $s && ! (int) mciea_get( $i, 'tech' ) ) { mciea_esp_assigner( $i, $uid, $uid ); }
					mciea_set_statut( $i, $s, $uid ); ++$n;
				}
			} elseif ( 0 === strpos( $bulk, 'prio:' ) ) {
				$p = substr( $bulk, 5 ); $old = (string) mciea_get( $i, 'prio' );
				if ( isset( mciea_priorites()[ $p ] ) && $p !== $old ) {
					update_post_meta( $i, '_mciea_prio', $p );
					mciea_add_message( $i, 'Priorité : ' . mciea_label( mciea_priorites(), $old ) . ' → ' . mciea_priorites()[ $p ], 'systeme' ); ++$n;
				}
			} elseif ( 0 === strpos( $bulk, 'tech:' ) ) {
				mciea_esp_assigner( $i, (int) substr( $bulk, 5 ), $uid ); ++$n;
			} elseif ( 0 === strpos( $bulk, 'grp:' ) && function_exists( 'mciea_groupes' ) && isset( mciea_groupes()[ substr( $bulk, 4 ) ] ) ) {
				mciea_affecter_groupe( $i, substr( $bulk, 4 ), $uid, true ); ++$n;
			}
		}
		mciea_esp_back( array( 'm' => $n ? 'bulk' : 'rien', 'n' => $n ) );
	}

	if ( 'maj' === $do && mciea_ticket( $id ) ) {
		$t  = mciea_ticket( $id );
		$in = isset( $_POST['mciea'] ) && is_array( $_POST['mciea'] ) ? wp_unslash( $_POST['mciea'] ) : array(); // phpcs:ignore
		if ( isset( $in['type'] ) && isset( mciea_types()[ $in['type'] ] ) ) { update_post_meta( $id, '_mciea_type', sanitize_key( $in['type'] ) ); }
		if ( isset( $in['cat'] ) && in_array( $in['cat'], mciea_categories(), true ) ) { update_post_meta( $id, '_mciea_cat', $in['cat'] ); }
		if ( isset( $in['prio'] ) && isset( mciea_priorites()[ $in['prio'] ] ) && $in['prio'] !== $t['prio'] ) {
			update_post_meta( $id, '_mciea_prio', $in['prio'] );
			mciea_add_message( $id, 'Priorité : ' . mciea_label( mciea_priorites(), $t['prio'] ) . ' → ' . mciea_priorites()[ $in['prio'] ], 'systeme' );
		}
		if ( isset( $in['tech'] ) ) { mciea_esp_assigner( $id, (int) $in['tech'], $uid ); }
		if ( function_exists( 'mciea_pj_enregistrer' ) ) { mciea_pj_enregistrer( $id, 'mciea_pj', ! empty( $_POST['mciea_interne'] ) ); } // phpcs:ignore
		if ( ! empty( $in['groupe'] ) && function_exists( 'mciea_groupes' ) && isset( mciea_groupes()[ $in['groupe'] ] ) ) { mciea_affecter_groupe( $id, sanitize_text_field( $in['groupe'] ), $uid, true ); }

		$rep     = isset( $_POST['mciea_reponse'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['mciea_reponse'] ) ) ) : '';
		$interne = ! empty( $_POST['mciea_interne'] );
		if ( '' !== $rep ) {
			mciea_add_message( $id, mb_substr( $rep, 0, 8000 ), 'technicien', $interne, $uid );
			do_action( 'mciea_message_ajoute', $id, 'technicien', $rep, $interne );
		}
		$statut = isset( $in['statut'] ) ? sanitize_key( $in['statut'] ) : $t['statut'];
		/* Première réponse à un ticket « Nouveau » : il passe « En cours » */
		if ( '' !== $rep && ! $interne && 'nouveau' === $statut && 'nouveau' === $t['statut'] ) { $statut = 'en_cours'; }
		if ( isset( mciea_statuts()[ $statut ] ) && 'nouveau' !== $statut && ! (int) mciea_get( $id, 'tech' ) ) { mciea_esp_assigner( $id, $uid, $uid ); }
		mciea_set_statut( $id, $statut, $uid );
		mciea_esp_back( array( 'vue' => 'ticket', 'id' => $id, 'm' => 'ok' ) );
	}

	if ( 'creer' === $do ) {
		$p = function ( $k, $f = 'text' ) {
			$v = isset( $_POST[ $k ] ) ? wp_unslash( $_POST[ $k ] ) : ''; // phpcs:ignore
			return 'textarea' === $f ? sanitize_textarea_field( $v ) : ( 'email' === $f ? sanitize_email( $v ) : sanitize_text_field( $v ) );
		};
		$f = array(
			'nom' => mb_substr( $p( 'nom' ), 0, 80 ), 'email' => $p( 'email', 'email' ), 'poste' => mb_substr( $p( 'poste' ), 0, 60 ),
			'type' => $p( 'type' ), 'cat' => $p( 'cat' ), 'prio' => $p( 'prio' ),
			'objet' => mb_substr( $p( 'objet' ), 0, 150 ), 'texte' => mb_substr( $p( 'texte', 'textarea' ), 0, 8000 ), 'tech' => (int) $p( 'tech' ),
		);
		if ( ! isset( mciea_types()[ $f['type'] ] ) ) { $f['type'] = 'incident'; }
		if ( ! in_array( $f['cat'], mciea_categories(), true ) ) { $f['cat'] = 'Autre'; }
		if ( ! isset( mciea_priorites()[ $f['prio'] ] ) ) { $f['prio'] = 'normale'; }
		if ( '' === $f['nom'] || ! is_email( $f['email'] ) || mb_strlen( $f['objet'] ) < 5 || mb_strlen( $f['texte'] ) < 10 ) {
			set_transient( 'mciea_esp_form_' . $uid, $f, 10 * MINUTE_IN_SECONDS );
			mciea_esp_back( array( 'vue' => 'nouveau', 'm' => 'champs' ) );
		}
		$user = get_user_by( 'email', $f['email'] );
		$tech = $f['tech'] && ( mciea_is_tech( $f['tech'] ) || ( function_exists( 'mciea_assignable' ) && mciea_assignable( $f['tech'] ) ) ) ? $f['tech'] : 0;
		$new  = wp_insert_post( array(
			'post_type' => MCIEA_CPT, 'post_status' => 'private', 'post_title' => $f['objet'], 'post_content' => $f['texte'],
			'post_author' => $user ? $user->ID : 0,
			'meta_input' => array(
				'_mciea_num' => mciea_next_num(), '_mciea_type' => $f['type'], '_mciea_cat' => $f['cat'], '_mciea_prio' => $f['prio'],
				'_mciea_statut' => $tech ? 'en_cours' : 'nouveau', '_mciea_tech' => $tech, '_mciea_nom' => $f['nom'], '_mciea_email' => $f['email'],
				'_mciea_poste' => $f['poste'], '_mciea_cle' => wp_generate_password( 24, false, false ), '_mciea_maj' => time(),
			),
		), true );
		if ( is_wp_error( $new ) || ! $new ) { mciea_esp_back( array( 'vue' => 'nouveau', 'm' => 'erreur' ) ); }
		mciea_add_message( $new, 'Ticket ouvert par ' . wp_get_current_user()->display_name . ' pour le demandeur.', 'systeme' );
		if ( function_exists( 'mciea_pj_enregistrer' ) ) { mciea_pj_enregistrer( $new ); }
		do_action( 'mciea_ticket_cree', $new );
		if ( $tech && $tech !== $uid ) { do_action( 'mciea_assigne', $new, $tech, $uid ); }
		delete_transient( 'mciea_esp_form_' . $uid );
		mciea_esp_back( array( 'vue' => 'ticket', 'id' => $new, 'm' => 'cree' ) );
	}
	mciea_esp_back();
}

/* ------------------------------------------------------------------ */
/* Affichage                                                           */
/* ------------------------------------------------------------------ */
function mciea_esp_page() {
	if ( ! mciea_is_tech() ) { return; }
	$vue = isset( $_GET['vue'] ) ? sanitize_key( wp_unslash( $_GET['vue'] ) ) : 'file'; // phpcs:ignore
	$m   = isset( $_GET['m'] ) ? sanitize_key( wp_unslash( $_GET['m'] ) ) : ''; // phpcs:ignore
	$msg = array(
		'ok' => array( 'updated', 'Ticket enregistré.' ), 'cree' => array( 'updated', 'Ticket créé : le demandeur a reçu son accusé de réception.' ),
		'bulk' => array( 'updated', ( isset( $_GET['n'] ) ? (int) $_GET['n'] : 0 ) . ' ticket(s) mis à jour.' ), // phpcs:ignore
		'rien' => array( 'notice-warning', 'Aucun ticket sélectionné ou aucune action choisie.' ),
		'champs' => array( 'notice-error', 'Champs incomplets : nom, e-mail valide, objet (5 caractères) et description (10 caractères) sont obligatoires.' ),
		'erreur' => array( 'notice-error', 'Le ticket n\'a pas pu être créé.' ),
	);
	echo '<div class="wrap mciea-esp"><h1 class="wp-heading-inline">Espace technicien</h1>';
	echo ' <a class="page-title-action" href="' . esc_url( mciea_esp_url( array( 'vue' => 'nouveau' ) ) ) . '">Ouvrir un ticket pour un utilisateur</a><hr class="wp-header-end">';
	if ( isset( $msg[ $m ] ) ) { echo '<div class="notice ' . esc_attr( $msg[ $m ][0] ) . ' is-dismissible"><p>' . esc_html( $msg[ $m ][1] ) . '</p></div>'; }
	if ( 'ticket' === $vue ) { mciea_esp_ticket( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 ); } // phpcs:ignore
	elseif ( 'nouveau' === $vue ) { mciea_esp_nouveau(); }
	else { mciea_esp_file(); }
	echo '</div>';
}

function mciea_esp_select( $name, $opts, $cur, $first = '' ) {
	$h = '<select name="' . esc_attr( $name ) . '">';
	if ( '' !== $first ) { $h .= '<option value="">' . esc_html( $first ) . '</option>'; }
	foreach ( $opts as $k => $l ) { $h .= '<option value="' . esc_attr( $k ) . '"' . selected( (string) $cur, (string) $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	return $h . '</select>';
}

function mciea_esp_file() {
	$f   = mciea_esp_filters();
	$uid = get_current_user_id();
	$c   = mciea_compter();
	$ouv = array( array( 'key' => '_mciea_statut', 'value' => array( 'nouveau', 'en_cours', 'attente' ), 'compare' => 'IN' ) );
	$stats = array(
		array( 'Nouveaux', $c['nouveau'], array( 'f_statut' => 'nouveau' ), 'nouveau' ),
		array( 'En cours', $c['en_cours'], array( 'f_statut' => 'en_cours' ), 'en_cours' ),
		array( 'En attente du demandeur', $c['attente'], array( 'f_statut' => 'attente' ), 'attente' ),
		array( 'Non assignés (ouverts)', mciea_esp_count( array_merge( $ouv, array( array( 'relation' => 'OR', array( 'key' => '_mciea_tech', 'compare' => 'NOT EXISTS' ), array( 'key' => '_mciea_tech', 'value' => '0' ) ) ) ) ), array( 'f_tech' => 'aucun' ), 'warn' ),
		array( 'Mes tickets ouverts', mciea_esp_count( array_merge( $ouv, array( array( 'key' => '_mciea_tech', 'value' => $uid ) ) ) ), array( 'f_tech' => 'moi' ), 'moi' ),
		array( 'Urgents ouverts', mciea_esp_count( array_merge( $ouv, array( array( 'key' => '_mciea_prio', 'value' => 'urgente' ) ) ) ), array( 'f_prio' => 'urgente' ), 'urgent' ),
		array( 'Résolus', $c['resolu'], array( 'f_statut' => 'resolu' ), 'resolu' ),
	);
	echo '<div class="mciea-cards">';
	foreach ( $stats as $s ) {
		echo '<a class="mciea-card c-' . esc_attr( $s[3] ) . '" href="' . esc_url( mciea_esp_url( $s[2] ) ) . '"><b>' . (int) $s[1] . '</b><span>' . esc_html( $s[0] ) . '</span></a>';
	}
	echo '</div>';

	$techs = array();
	foreach ( mciea_techniciens() as $u ) { $techs[ $u->ID ] = $u->display_name; }
	echo '<form method="get" class="mciea-filtres"><input type="hidden" name="post_type" value="' . esc_attr( MCIEA_CPT ) . '"><input type="hidden" name="page" value="mciea-espace">';
	echo mciea_esp_select( 'f_statut', array( 'ouverts' => 'Tickets ouverts', 'tous' => 'Tous les statuts' ) + mciea_statuts(), $f['statut'] ); // phpcs:ignore
	echo mciea_esp_select( 'f_prio', mciea_priorites(), $f['prio'], 'Toutes priorités' ); // phpcs:ignore
	echo mciea_esp_select( 'f_type', array( 'incident' => 'Incidents', 'demande' => 'Demandes' ), $f['type'], 'Incidents et demandes' ); // phpcs:ignore
	echo mciea_esp_select( 'f_tech', array( 'moi' => 'Assignés à moi', 'aucun' => 'Non assignés' ) + $techs, $f['tech'], 'Tous les techniciens' ); // phpcs:ignore
	echo ' <input type="search" name="s" value="' . esc_attr( $f['s'] ) . '" placeholder="N° (AST-2026-0001) ou mots"> <button class="button">Filtrer</button> <a class="button-link" href="' . esc_url( mciea_esp_url() ) . '">Réinitialiser</a></form>';

	$q = mciea_esp_query( $f );
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mciea_esp' );
	echo '<input type="hidden" name="action" value="mciea_esp"><input type="hidden" name="do" value="bulk">';
	echo '<div class="tablenav top"><div class="alignleft actions"><select name="bulk"><option value="">Actions groupées</option><option value="prendre">Prendre en charge</option>';
	foreach ( array( 'en_cours', 'attente', 'resolu', 'clos' ) as $s ) { echo '<option value="statut:' . esc_attr( $s ) . '">Statut : ' . esc_html( mciea_statuts()[ $s ] ) . '</option>'; }
	foreach ( mciea_priorites() as $k => $l ) { echo '<option value="prio:' . esc_attr( $k ) . '">Priorité : ' . esc_html( $l ) . '</option>'; }
	foreach ( $techs as $k => $l ) { echo '<option value="tech:' . (int) $k . '">Assigner à ' . esc_html( $l ) . '</option>'; }
	if ( function_exists( 'mciea_groupes' ) ) { foreach ( mciea_groupes() as $k => $l ) { echo '<option value="grp:' . esc_attr( $k ) . '">Assigner au groupe ' . esc_html( $l ) . '</option>'; } }
	echo '</select> <button class="button">Appliquer</button></div><div class="tablenav-pages"><span class="displaying-num">' . (int) $q->found_posts . ' ticket(s)</span>';
	if ( $q->max_num_pages > 1 ) {
		echo paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $f['paged'], 'total' => $q->max_num_pages ) ); // phpcs:ignore
	}
	echo '</div></div>';
	echo '<table class="wp-list-table widefat fixed striped mciea-file"><thead><tr><td class="check-column"><input type="checkbox" onclick="document.querySelectorAll(\'.mciea-file tbody input[type=checkbox]\').forEach(function(c){c.checked=this.checked}.bind(this))"></td><th style="width:125px">Numéro</th><th>Objet</th><th>Demandeur</th><th style="width:110px">Priorité</th><th style="width:150px">Statut</th><th style="width:120px">Technicien</th><th style="width:110px">Activité</th></tr></thead><tbody>';
	if ( ! $q->have_posts() ) { echo '<tr><td colspan="8">Aucun ticket pour ces filtres.</td></tr>'; }
	foreach ( $q->posts as $p ) {
		$t   = mciea_ticket( $p );
		$u   = $t['tech'] ? get_userdata( $t['tech'] ) : null;
		$url = mciea_esp_url( array( 'vue' => 'ticket', 'id' => $t['id'] ) );
		echo '<tr><th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $t['id'] . '"></th><td><strong>' . esc_html( $t['num'] ) . '</strong></td>';
		echo '<td><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( $t['objet'] ) . '</a><br><small>' . esc_html( mciea_type_court( $t['type'] ) . ' · ' . $t['cat'] ) . '</small>';
		echo '<div class="row-actions"><span><a href="' . esc_url( $url ) . '">Traiter</a></span>';
		if ( ! in_array( $t['statut'], array( 'resolu', 'clos' ), true ) && $t['tech'] !== $uid ) { echo ' | <span><a href="' . esc_url( mciea_esp_action_url( 'prendre', $t['id'] ) ) . '">Prendre en charge</a></span>'; }
		echo '</div></td><td>' . esc_html( $t['nom'] ) . '<br><small>' . esc_html( $t['poste'] ? $t['poste'] : $t['email'] ) . '</small></td>';
		echo '<td>' . mciea_prio_badge( $t['prio'] ) . '</td><td>' . mciea_badge( $t['statut'] ) . '</td><td>' . ( $u ? esc_html( $u->display_name ) : '<em>—</em>' ) . '</td><td>' . esc_html( mciea_depuis( $t['maj'] ) ) . '</td></tr>'; // phpcs:ignore
	}
	echo '</tbody></table></form>';
}

function mciea_esp_ticket( $id ) {
	$t = mciea_ticket( $id );
	if ( ! $t ) { echo '<p>Ticket introuvable. <a href="' . esc_url( mciea_esp_url() ) . '">Retour à la file</a></p>'; return; }
	$uid = get_current_user_id();
	echo '<p><a href="' . esc_url( mciea_esp_url() ) . '">← File des tickets</a></p>';
	echo '<h2 style="margin-bottom:4px">' . esc_html( $t['num'] . ' · ' . $t['objet'] ) . '</h2><p>' . mciea_badge( $t['statut'] ) . ' ' . mciea_prio_badge( $t['prio'] ) . ' <span class="description">ouvert le ' . esc_html( wp_date( 'd/m/Y H:i', strtotime( $t['date'] ) ) ) . '</span></p>'; // phpcs:ignore
	echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mciea-ticket-grid">';
	wp_nonce_field( 'mciea_esp' );
	echo '<input type="hidden" name="action" value="mciea_esp"><input type="hidden" name="do" value="maj"><input type="hidden" name="id" value="' . (int) $id . '">';
	echo '<div class="mciea-main">';
	echo '<ol class="mciea-admin-thread"><li class="is-demandeur"><div class="mciea-h"><b>' . esc_html( $t['nom'] ) . '</b> · Demandeur · description initiale</div>' . wp_kses_post( wpautop( esc_html( wp_strip_all_tags( $t['texte'] ) ) ) ) . '</li>';
	foreach ( mciea_messages( $id, true ) as $m ) {
		$who = 'systeme' === $m['role'] ? '' : '<b>' . esc_html( $m['nom'] ) . '</b> · ' . ( 'technicien' === $m['role'] ? 'Technicien' : 'Demandeur' ) . ( ! empty( $m['interne'] ) ? ' · note interne' : '' ) . ' · ';
		echo '<li class="is-' . esc_attr( $m['role'] ) . ( ! empty( $m['interne'] ) ? ' is-interne' : '' ) . '"><div class="mciea-h">' . $who . esc_html( wp_date( 'd/m/Y H:i', (int) $m['date'] ) ) . '</div>' . wp_kses_post( wpautop( esc_html( $m['texte'] ) ) ) . '</li>'; // phpcs:ignore
	}
	echo '</ol>';
	if ( function_exists( 'mciea_pj_liste' ) ) { echo mciea_pj_erreurs() . mciea_pj_liste( $id, true ); } // phpcs:ignore
	echo '<h3>Répondre</h3>';
	$types = mciea_reponses_types();
	if ( $types ) {
		echo '<p><select id="mciea-rt"><option value="">Insérer une réponse type…</option>';
		foreach ( $types as $titre => $texte ) { echo '<option value="' . esc_attr( $texte ) . '">' . esc_html( $titre ) . '</option>'; }
		echo '</select></p>';
	}
	echo '<textarea id="mciea-rep" name="mciea_reponse" rows="6" class="widefat" placeholder="Votre réponse au demandeur (envoyée par e-mail)…"></textarea>';
	echo '<p><label><input type="checkbox" name="mciea_interne" value="1"> Note interne (invisible pour le demandeur, aucun e-mail)</label></p>';
	if ( function_exists( 'mciea_pj_champ' ) ) { echo mciea_pj_champ(); } // phpcs:ignore
	echo '<p><button class="button button-primary button-large">Enregistrer</button></p></div>';
	echo '<aside class="mciea-side"><div class="mciea-box"><h3>Traitement</h3>';
	echo '<p><label>Statut<br>' . mciea_esp_select( 'mciea[statut]', mciea_statuts(), $t['statut'] ) . '</label></p>'; // phpcs:ignore
	echo '<p><label>Priorité<br>' . mciea_esp_select( 'mciea[prio]', mciea_priorites(), $t['prio'] ? $t['prio'] : 'normale' ) . '</label></p>'; // phpcs:ignore
	$techs = array( 0 => '— Non assigné —' );
	foreach ( mciea_techniciens() as $u ) { $techs[ $u->ID ] = $u->display_name; }
	echo '<p><label>Technicien<br>' . mciea_esp_select( 'mciea[tech]', $techs, $t['tech'] ) . '</label></p>'; // phpcs:ignore
	if ( function_exists( 'mciea_groupes' ) ) { echo '<p><label>Assigner un groupe<br>' . mciea_esp_select( 'mciea[groupe]', mciea_groupes(), (string) mciea_get( $id, 'groupe' ) ) . '</label></p>'; } // phpcs:ignore
	echo '<p><label>Type<br>' . mciea_esp_select( 'mciea[type]', array( 'incident' => 'Incident', 'demande' => 'Demande' ), $t['type'] ) . '</label></p>'; // phpcs:ignore
	$cats = mciea_categories(); if ( $t['cat'] && ! in_array( $t['cat'], $cats, true ) ) { $cats[] = $t['cat']; }
	echo '<p><label>Catégorie<br>' . mciea_esp_select( 'mciea[cat]', array_combine( $cats, $cats ), $t['cat'] ) . '</label></p>'; // phpcs:ignore
	if ( $t['tech'] !== $uid && ! in_array( $t['statut'], array( 'resolu', 'clos' ), true ) ) { echo '<p><a class="button" href="' . esc_url( mciea_esp_action_url( 'prendre', $id ) ) . '">Prendre en charge</a></p>'; }
	echo '</div><div class="mciea-box"><h3>Demandeur</h3><p><b>' . esc_html( $t['nom'] ) . '</b><br><a href="mailto:' . esc_attr( $t['email'] ) . '">' . esc_html( $t['email'] ) . '</a>';
	if ( $t['poste'] ) { echo '<br>Poste / salle : ' . esc_html( $t['poste'] ); }
	echo '</p><p><a href="' . esc_url( mciea_lien_demandeur( $t ) ) . '" target="_blank" rel="noopener">Vue du demandeur ↗</a></p>';
	$autres = new WP_Query( array( 'post_type' => MCIEA_CPT, 'post_status' => 'private', 'posts_per_page' => 5, 'post__not_in' => array( $id ), 'meta_query' => array( array( 'key' => '_mciea_email', 'value' => $t['email'] ) ), 'no_found_rows' => true ) ); // phpcs:ignore
	if ( $autres->posts ) {
		echo '<p><b>Autres demandes</b></p><ul>';
		foreach ( $autres->posts as $a ) { $ta = mciea_ticket( $a ); echo '<li><a href="' . esc_url( mciea_esp_url( array( 'vue' => 'ticket', 'id' => $a->ID ) ) ) . '">' . esc_html( $ta['num'] ) . '</a> · ' . esc_html( mciea_label( mciea_statuts(), $ta['statut'] ) ) . '</li>'; }
		echo '</ul>';
	}
	echo '</div></aside></form>';
	echo '<script>(function(){var s=document.getElementById("mciea-rt"),t=document.getElementById("mciea-rep");if(s&&t){s.addEventListener("change",function(){if(s.value){t.value+=(t.value?"\\n\\n":"")+s.value;t.focus();s.selectedIndex=0;}});}})();</script>';
}

function mciea_esp_nouveau() {
	$uid = get_current_user_id();
	$v   = wp_parse_args( (array) get_transient( 'mciea_esp_form_' . $uid ), array( 'nom' => '', 'email' => '', 'poste' => '', 'type' => 'incident', 'cat' => '', 'prio' => 'normale', 'objet' => '', 'texte' => '', 'tech' => 0 ) );
	$cats = mciea_categories();
	$techs = array( 0 => '— Non assigné —' );
	foreach ( mciea_techniciens() as $u ) { $techs[ $u->ID ] = $u->display_name; }
	echo '<p><a href="' . esc_url( mciea_esp_url() ) . '">← File des tickets</a></p><h2>Ouvrir un ticket pour un utilisateur</h2><p class="description">Pour une demande reçue par téléphone, en personne ou par e-mail. Le demandeur reçoit un accusé de réception avec son lien de suivi.</p>';
	echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mciea_esp' );
	echo '<input type="hidden" name="action" value="mciea_esp"><input type="hidden" name="do" value="creer"><table class="form-table" role="presentation">';
	if ( function_exists( 'mciea_demandeur_select' ) ) { echo '<tr><th>Utilisateur du site</th><td>' . mciea_demandeur_select( 0, true ) . '<p class="description">Choisissez un utilisateur (classés par groupe) : nom et e-mail sont remplis automatiquement.</p></td></tr>'; } // phpcs:ignore
	echo '<tr><th>Nom du demandeur *</th><td><input class="regular-text" name="nom" required value="' . esc_attr( $v['nom'] ) . '"></td></tr>';
	echo '<tr><th>E-mail *</th><td><input class="regular-text" type="email" name="email" required value="' . esc_attr( $v['email'] ) . '"><p class="description">Si un compte du site existe avec cette adresse, le ticket apparaît dans « Mes demandes » de l\'utilisateur.</p></td></tr>';
	echo '<tr><th>Poste ou salle</th><td><input class="regular-text" name="poste" value="' . esc_attr( $v['poste'] ) . '"></td></tr>';
	echo '<tr><th>Type</th><td>' . mciea_esp_select( 'type', mciea_types(), $v['type'] ) . ' ' . mciea_esp_select( 'cat', array_combine( $cats, $cats ), $v['cat'] ) . ' ' . mciea_esp_select( 'prio', mciea_priorites(), $v['prio'] ) . '</td></tr>'; // phpcs:ignore
	echo '<tr><th>Objet *</th><td><input class="large-text" name="objet" required maxlength="150" value="' . esc_attr( $v['objet'] ) . '"></td></tr>';
	echo '<tr><th>Description *</th><td><textarea class="large-text" rows="7" name="texte" required>' . esc_textarea( $v['texte'] ) . '</textarea></td></tr>';
	if ( function_exists( 'mciea_pj_champ' ) ) { echo '<tr><th>Pièces jointes</th><td>' . mciea_pj_champ() . '</td></tr>'; } // phpcs:ignore
	echo '<tr><th>Assigner à</th><td>' . mciea_esp_select( 'tech', $techs, (int) $v['tech'] ) . '</td></tr></table>'; // phpcs:ignore
	submit_button( 'Créer le ticket' );
	echo '</form>';
}

<?php
/**
 * MCIE Prospection – administration : tableau de bord, contacts, import/export (Excel, CSV, modèle), campagnes, réglages.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciepr_admin_url( $onglet = 'tableau', $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'mcie-prospection', 'onglet' => $onglet ), $args ), admin_url( 'admin.php' ) );
}

add_action( 'admin_menu', function () {
	add_menu_page( 'Prospection', 'Prospection', 'mciepr_acces', 'mcie-prospection', 'mciepr_admin', 'dashicons-megaphone', 27 );
} );
add_filter( 'plugin_action_links_' . plugin_basename( MCIEPR_FILE ), function ( $l ) {
	array_unshift( $l, '<a href="' . esc_url( mciepr_admin_url() ) . '">Ouvrir</a>' );
	return $l;
} );

/* Messages après redirection */
function mciepr_flash( $type, $texte ) { set_transient( 'mciepr_flash_' . get_current_user_id(), array( $type, $texte ), 120 ); }
function mciepr_flash_afficher() {
	$m = get_transient( 'mciepr_flash_' . get_current_user_id() );
	if ( ! $m ) { return; }
	delete_transient( 'mciepr_flash_' . get_current_user_id() );
	echo '<div class="notice notice-' . esc_attr( $m[0] ) . ' is-dismissible"><p>' . wp_kses_post( $m[1] ) . '</p></div>';
}

function mciepr_form( $do, $attrs = '' ) {
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $attrs . '>'
		. '<input type="hidden" name="action" value="mciepr"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">'
		. wp_nonce_field( 'mciepr', '_wpnonce', true, false );
}

function mciepr_post( $k, $def = '' ) {
	return isset( $_POST[ $k ] ) ? wp_unslash( $_POST[ $k ] ) : $def; // phpcs:ignore
}

/* ------------------------------------------------------------------ */
/* Actions (admin-post.php)                                            */
/* ------------------------------------------------------------------ */
add_action( 'admin_post_mciepr', function () {
	if ( ! mciepr_autorise() ) { wp_die( 'Accès réservé au niveau 3, aux administrateurs WordPress et aux développeurs web.', 'Accès refusé', array( 'response' => 403 ) ); }
	check_admin_referer( 'mciepr' );
	global $wpdb;
	$do = sanitize_key( mciepr_post( 'do' ) );
	$id = (int) mciepr_post( 'id', 0 );

	switch ( $do ) {
		case 'contact':
			$r = mciepr_enregistrer( (array) mciepr_post( 'c', array() ), $id, true );
			$t = array(
				'ajoute' => array( 'success', 'Contact ajouté.' ), 'maj' => array( 'success', 'Contact enregistré.' ),
				'existe' => array( 'error', 'Cette adresse existe déjà.' ), 'invalide' => array( 'error', 'Adresse e-mail invalide.' ),
				'oppose' => array( 'error', 'Cette adresse s\'est désinscrite : elle ne peut pas être ajoutée.' ),
				'limite' => array( 'error', 'Limite de ' . mciepr_max() . ' contacts atteinte.' ),
			);
			mciepr_flash( $t[ $r['r'] ][0], $t[ $r['r'] ][1] );
			wp_safe_redirect( mciepr_admin_url( 'contacts' ) ); exit;

		case 'contacts_lot':
			$ids = array_filter( array_map( 'intval', (array) mciepr_post( 'ids', array() ) ) );
			$act = sanitize_key( mciepr_post( 'lot' ) );
			if ( $ids ) {
				$in = implode( ',', $ids );
				if ( 'supprimer' === $act ) { $n = mciepr_supprimer_contacts( $ids ); mciepr_flash( 'success', $n . ' contact(s) supprimé(s).' ); }
				if ( 'desinscrire' === $act ) { foreach ( $ids as $i ) { mciepr_desinscrire( mciepr_get_contact( $i ) ); } mciepr_flash( 'success', count( $ids ) . ' contact(s) désinscrit(s) et ajouté(s) à la liste d\'opposition.' ); }
				if ( 'pause' === $act ) { $wpdb->query( 'UPDATE ' . mciepr_t( 'contacts' ) . " SET statut = 'pause' WHERE id IN ($in) AND statut = 'actif'" ); mciepr_flash( 'success', 'Contacts mis en pause.' ); } // phpcs:ignore
				if ( 'actif' === $act ) { $wpdb->query( 'UPDATE ' . mciepr_t( 'contacts' ) . " SET statut = 'actif' WHERE id IN ($in) AND statut IN ('pause','rebond')" ); mciepr_flash( 'success', 'Contacts réactivés (les désinscrits restent désinscrits).' ); } // phpcs:ignore
			}
			wp_safe_redirect( wp_get_referer() ? wp_get_referer() : mciepr_admin_url( 'contacts' ) ); exit;

		case 'importer':
			$f = $_FILES['fichier'] ?? null; // phpcs:ignore
			if ( ! $f || UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
				mciepr_flash( 'error', 'Aucun fichier reçu.' );
			} elseif ( (int) $f['size'] > 10 * MB_IN_BYTES ) {
				mciepr_flash( 'error', 'Fichier trop volumineux (10 Mo au plus).' );
			} else {
				$r = mciepr_importer_fichier( $f['tmp_name'], sanitize_file_name( $f['name'] ), array(
					'type'       => sanitize_key( mciepr_post( 'type' ) ),
					'etiquettes' => sanitize_text_field( mciepr_post( 'etiquettes' ) ),
					'source'     => sanitize_text_field( mciepr_post( 'source' ) ),
					'base'       => sanitize_key( mciepr_post( 'base', 'interet' ) ),
					'maj'        => '1' === mciepr_post( 'maj' ),
				) );
				if ( isset( $r['erreur'] ) ) {
					mciepr_flash( 'error', esc_html( $r['erreur'] ) );
				} else {
					mciepr_flash( $r['limite'] ? 'warning' : 'success', sprintf(
						'Import terminé : <b>%d</b> ligne(s) lue(s), <b>%d</b> ajouté(s), <b>%d</b> mis à jour, %d déjà présent(s), %d adresse(s) invalide(s), %d désinscrit(s) ignoré(s)%s.',
						$r['lignes'], $r['ajoute'], $r['maj'], $r['existe'], $r['invalide'], $r['oppose'],
						$r['limite'] ? ', <b>' . (int) $r['limite'] . ' non importé(s) : limite de ' . mciepr_max() . ' contacts atteinte</b>' : ''
					) );
				}
			}
			wp_safe_redirect( mciepr_admin_url( 'fichiers' ) ); exit;

		case 'exporter':
			mciepr_exporter( 'xlsx' === mciepr_post( 'format' ) ? 'xlsx' : 'csv', (array) mciepr_post( 'seg', array() ) );
			exit;

		case 'modele':
			mciepr_modele( 'xlsx' === mciepr_post( 'format' ) ? 'xlsx' : 'csv' );
			exit;

		case 'campagne':
			$id = mciepr_campagne_enregistrer( array(
				'titre' => mciepr_post( 'titre' ), 'sujet' => mciepr_post( 'sujet' ), 'preheader' => mciepr_post( 'preheader' ),
				'corps' => mciepr_post( 'corps' ), 'segment' => (array) mciepr_post( 'seg', array() ),
			), $id );
			$bouton = sanitize_key( mciepr_post( 'bouton' ) );
			if ( 'test' === $bouton ) {
				$a = sanitize_email( mciepr_post( 'test_a' ) );
				update_user_meta( get_current_user_id(), 'mciepr_test_a', $a );
				$r = mciepr_envoyer_test( mciepr_campagne( $id ), $a );
				mciepr_flash( true === $r ? 'success' : 'error', true === $r ? 'E-mail de test envoyé à ' . esc_html( $a ) . '.' : 'Échec de l\'envoi de test : ' . esc_html( $r ) );
			} elseif ( 'lancer' === $bouton ) {
				$r = mciepr_campagne_lancer( $id, str_replace( 'T', ' ', sanitize_text_field( mciepr_post( 'programme' ) ) ) );
				if ( is_wp_error( $r ) ) {
					mciepr_flash( 'error', esc_html( $r->get_error_message() ) );
				} else {
					$c = mciepr_campagne( $id );
					mciepr_flash( 'success', 'programmee' === $c->statut
						? sprintf( 'Campagne programmée pour le %s : %d destinataire(s).', esc_html( mysql2date( 'd/m/Y à H:i', $c->programme ) ), $r )
						: sprintf( 'Campagne lancée : %d destinataire(s). Les e-mails partent par lots toutes les 5 minutes, dans la limite des quotas.', $r ) );
					wp_safe_redirect( mciepr_admin_url( 'campagnes', array( 'voir' => $id ) ) ); exit;
				}
			} else {
				mciepr_flash( 'success', 'Campagne enregistrée.' );
			}
			wp_safe_redirect( mciepr_admin_url( 'campagnes', array( 'edit' => $id ) ) ); exit;

		case 'depuis_newsletter':
			$nid = mciepr_campagne_depuis_newsletter( (int) mciepr_post( 'lettre' ) );
			mciepr_flash( $nid ? 'success' : 'error', $nid ? 'Newsletter copiée dans une nouvelle campagne : choisissez les destinataires, envoyez-vous un test, puis lancez-la.' : 'Newsletter introuvable.' );
			wp_safe_redirect( $nid ? mciepr_admin_url( 'campagnes', array( 'edit' => $nid ) ) : mciepr_admin_url( 'campagnes' ) ); exit;

		case 'derniere_newsletter': /* 1.1.3 : dernière newsletter → toute la liste de prospection, en un clic */
			$ln = array_keys( mciepr_newsletters() );
			if ( ! $ln ) { mciepr_flash( 'error', 'Aucune newsletter dans MCIE Newsletter.' ); wp_safe_redirect( mciepr_admin_url( 'tableau' ) ); exit; }
			$nid = mciepr_campagne_depuis_newsletter( (int) $ln[0] );
			$r   = $nid ? mciepr_campagne_lancer( $nid ) : new WP_Error( 'x', 'Campagne non créée.' );
			if ( is_wp_error( $r ) ) { mciepr_flash( 'error', $r->get_error_message() ); }
			else { mciepr_flash( 'success', 'Campagne « ' . get_the_title( (int) $ln[0] ) . ' » lancée vers toute la liste de prospection (désinscrits exclus). Envoi étalé selon le quota du jour (' . (int) ( function_exists( 'mciepr_jour_max' ) ? mciepr_jour_max() : 0 ) . ' / jour) ; le reste part les jours suivants.' ); }
			wp_safe_redirect( $nid ? mciepr_admin_url( 'campagnes', array( 'edit' => $nid ) ) : mciepr_admin_url( 'tableau' ) ); exit;

		case 'campagne_etat':
			$c = mciepr_campagne( $id );
			$e = sanitize_key( mciepr_post( 'etat' ) );
			if ( $c && 'pause' === $e && in_array( $c->statut, array( 'en_cours', 'programmee' ), true ) ) { mciepr_campagne_etat( $id, 'pause' ); mciepr_flash( 'success', 'Campagne mise en pause.' ); }
			if ( $c && 'reprendre' === $e && 'pause' === $c->statut ) { mciepr_campagne_etat( $id, 'en_cours' ); mciepr_flash( 'success', 'Envoi repris.' ); }
			wp_safe_redirect( mciepr_admin_url( 'campagnes', array( 'voir' => $id ) ) ); exit;

		case 'campagne_dupliquer':
			$nid = mciepr_campagne_dupliquer( $id );
			mciepr_flash( 'success', 'Campagne dupliquée (brouillon).' );
			wp_safe_redirect( mciepr_admin_url( 'campagnes', array( 'edit' => $nid ) ) ); exit;

		case 'campagne_supprimer':
			mciepr_campagne_supprimer( $id );
			mciepr_flash( 'success', 'Campagne supprimée.' );
			wp_safe_redirect( mciepr_admin_url( 'campagnes' ) ); exit;

		case 'lot':
			delete_transient( 'mciepr_verrou' );
			$n = mciepr_lot();
			mciepr_flash( 'success', $n . ' e-mail(s) envoyé(s). Quota restant maintenant : ' . mciepr_quota() . '.' );
			wp_safe_redirect( wp_get_referer() ? wp_get_referer() : mciepr_admin_url() ); exit;

		case 'reglages':
			$o = mciepr_opt();
			foreach ( array( 'nom_exp', 'identite' ) as $k ) { $o[ $k ] = sanitize_text_field( mciepr_post( $k ) ); }
			$o['motif'] = sanitize_textarea_field( mciepr_post( 'motif' ) );
			foreach ( array( 'email_exp', 'reply' ) as $k ) { $o[ $k ] = sanitize_email( mciepr_post( $k ) ); }
			foreach ( array( 'lot' => array( 1, 200 ), 'heure_max' => array( 0, 5000 ), 'jour_max' => array( 0, 2000 ), 'limite_heb' => array( 0, 100000 ), 'marge' => array( 0, 5000 ), 'max_contacts' => array( 2000, 1000000 ), 'conservation' => array( 0, 120 ) ) as $k => $b ) {
				if ( null === mciepr_post( $k, null ) &&! in_array( $k, array( 'lot', 'heure_max', 'jour_max', 'conservation' ), true ) ) { continue; }
				$o[ $k ] = max( $b[0], min( $b[1], (int) mciepr_post( $k ) ) );
			}
			$o['suivi'] = '1' === mciepr_post( 'suivi' ) ? 'oui' : 'non';
			$o['jour_auto'] = '1' === mciepr_post( 'jour_auto' ) ? 'oui' : 'non';
			update_option( 'mciepr_opts', $o, false );
			mciepr_flash( 'success', 'Réglages enregistrés.' );
			wp_safe_redirect( mciepr_admin_url( 'reglages' ) ); exit;
	}
	wp_safe_redirect( mciepr_admin_url() ); exit;
} );

/* ------------------------------------------------------------------ */
/* Page                                                                */
/* ------------------------------------------------------------------ */
function mciepr_admin() {
	if ( ! mciepr_autorise() ) { wp_die( 'Accès réservé au niveau 3, aux administrateurs WordPress et aux développeurs web.', 'Accès refusé', array( 'response' => 403 ) ); }
	$onglets = array( 'tableau' => 'Tableau de bord', 'contacts' => 'Contacts', 'fichiers' => 'Importer / Exporter', 'campagnes' => 'Campagnes', 'annuaire' => 'Annuaire France', 'reglages' => 'Réglages' );
	$cur     = sanitize_key( $_GET['onglet'] ?? 'tableau' ); // phpcs:ignore
	if ( ! isset( $onglets[ $cur ] ) ) { $cur = 'tableau'; }
	echo '<div class="wrap mciepr"><h1>Prospection</h1>';
	echo '<style>.mciepr .cartes{display:flex;gap:12px;flex-wrap:wrap;margin:14px 0}.mciepr .carte{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:14px 18px;min-width:150px}.mciepr .carte b{display:block;font-size:24px;line-height:1.3}.mciepr .carte span{color:#646970}.mciepr .barre{height:8px;background:#e5e7eb;border-radius:9px;overflow:hidden;max-width:420px}.mciepr .barre i{display:block;height:100%;background:#2457ff}.mciepr .pill{display:inline-block;padding:2px 8px;border-radius:9px;background:#e3eaff;color:#1d3fc4;font-size:12px}.mciepr .pill.ok{background:#dcf5ea;color:#0e6b4a}.mciepr .pill.err{background:#fde4e1;color:#9b1c13}.mciepr .boutons form{display:inline-block;margin:0 6px 6px 0}.mciepr .grille{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px}.mciepr .panneau{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px 20px}.mciepr .panneau h2{margin-top:0}</style>';
	echo '<nav class="nav-tab-wrapper">';
	foreach ( $onglets as $k => $l ) { echo '<a class="nav-tab' . ( $k === $cur ? ' nav-tab-active' : '' ) . '" href="' . esc_url( mciepr_admin_url( $k ) ) . '">' . esc_html( $l ) . '</a>'; }
	echo '</nav>';
	mciepr_flash_afficher();
	call_user_func( 'mciepr_page_' . $cur );
	echo '</div>';
}

/* Tableau de bord */
function mciepr_page_tableau() {
	global $wpdb;
	$n   = mciepr_nb_contacts();
	$max = mciepr_max();
	echo '<div class="cartes">'
		. '<div class="carte"><b>' . (int) $n . ' / ' . (int) $max . '</b><span>contacts</span></div>'
		. '<div class="carte"><b>' . mciepr_nb_contacts( 'actif' ) . '</b><span>actifs</span></div>'
		. '<div class="carte"><b>' . mciepr_nb_contacts( 'desinscrit' ) . '</b><span>désinscrits</span></div>'
		. '<div class="carte"><b>' . mciepr_envoyes_depuis( DAY_IN_SECONDS ) . '</b><span>envoyés sur 24 h</span></div>'
		. '<div class="carte"><b>' . mciepr_quota() . '</b><span>envois possibles maintenant</span></div></div>';
	echo '<div class="barre" title="Contacts utilisés"><i style="width:' . esc_attr( min( 100, round( 100 * $n / $max ) ) ) . '%"></i></div>';
	echo '<p class="boutons" style="margin-top:16px"><a class="button button-primary" href="' . esc_url( mciepr_admin_url( 'campagnes', array( 'edit' => 0 ) ) ) . '">Nouvelle campagne</a> '
		. '<a class="button" href="' . esc_url( mciepr_admin_url( 'fichiers' ) ) . '">Importer des contacts</a> '
		. mciepr_form( 'lot' ) . '<button class="button">Envoyer un lot maintenant</button></form></p>';
	$mciepr_nl = mciepr_newsletters();
	if ( $mciepr_nl ) {
		$mciepr_t = reset( $mciepr_nl );
		echo '<div class="notice notice-info inline" style="padding:12px 14px;margin:14px 0"><p><b>Dernière newsletter :</b> ' . esc_html( $mciepr_t ) . ' — ' . (int) mciepr_nb_contacts( 'actif' ) . ' contact(s) actif(s).</p>'
			. mciepr_form( 'derniere_newsletter' ) . '<button class="button button-primary" onclick="return confirm(\'Envoyer la dernière newsletter à toute la liste de prospection ? Les désinscrits sont exclus ; l\\\'envoi est étalé selon le quota du jour.\');">Envoyer la dernière newsletter à toute la liste de prospection</button></form></div>';
	}
	if ( function_exists( 'mciepr_bts_panneau' ) ) { mciepr_bts_panneau(); } /* 1.3.0 */
	if ( function_exists( 'mciepr_etab_panneau' ) ) { mciepr_etab_panneau(); } /* 1.2.0 */
	$camps =$wpdb->get_results( 'SELECT id FROM ' . mciepr_t( 'campagnes' ) . " WHERE statut <> 'brouillon' ORDER BY lance DESC LIMIT 5" ); // phpcs:ignore
	echo '<h2>Dernières campagnes</h2>';
	if ( ! $camps ) { echo '<p>Aucune campagne lancée pour l\'instant.</p>'; }
	else { mciepr_tableau_campagnes( wp_list_pluck( $camps, 'id' ) ); }
	echo '<p class="description">Les e-mails partent par wp_mail() : le serveur SMTP réglé dans MCIE Newsletter (ou une extension SMTP) est utilisé. Prochain passage automatique : '
		. esc_html( wp_next_scheduled( 'mciepr_lot' ) ? wp_date( 'H:i', wp_next_scheduled( 'mciepr_lot' ) ) : '—' ) . '.</p>';
}

/* Contacts */
function mciepr_page_contacts() {
	global $wpdb;
	if ( isset( $_GET['edit'] ) ) { mciepr_page_contact( (int) $_GET['edit'] ); return; } // phpcs:ignore
	$q   = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ); // phpcs:ignore
	$st  = sanitize_key( $_GET['statut'] ?? '' ); // phpcs:ignore
	$ty  = sanitize_key( $_GET['type'] ?? '' ); // phpcs:ignore
	$et  = sanitize_text_field( wp_unslash( $_GET['etiquette'] ?? '' ) ); // phpcs:ignore
	$pg  = max( 1, (int) ( $_GET['p'] ?? 1 ) ); // phpcs:ignore
	$par = 50;
	$w   = array( '1=1' );
	$a   = array();
	if ( '' !== $q ) { $like = '%' . $wpdb->esc_like( $q ) . '%'; $w[] = '(email LIKE %s OR nom LIKE %s OR prenom LIKE %s OR organisation LIKE %s OR ville LIKE %s)'; array_push( $a, $like, $like, $like, $like, $like ); }
	if ( isset( mciepr_statuts()[ $st ] ) ) { $w[] = 'statut = %s'; $a[] = $st; }
	if ( isset( mciepr_types()[ $ty ] ) ) { $w[] = 'type = %s'; $a[] = $ty; }
	if ( '' !== $et ) { $w[] = 'FIND_IN_SET(%s, etiquettes) > 0'; $a[] = mb_strtolower( $et ); }
	$ct    = mciepr_t( 'contacts' );
	$where = implode( ' AND ', $w );
	$total = (int) ( $a ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $ct WHERE $where", $a ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM $ct WHERE $where" ) ); // phpcs:ignore
	$sql   = "SELECT * FROM $ct WHERE $where ORDER BY maj DESC LIMIT %d OFFSET %d";
	$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $a, array( $par, ( $pg - 1 ) * $par ) ) ) ); // phpcs:ignore

	echo '<p><a class="button button-primary" href="' . esc_url( mciepr_admin_url( 'contacts', array( 'edit' => 0 ) ) ) . '">Ajouter un contact</a> '
		. '<a class="button" href="' . esc_url( mciepr_admin_url( 'fichiers' ) ) . '">Importer / Exporter (Excel, CSV)</a> '
		. '<span class="description">' . mciepr_nb_contacts() . ' / ' . mciepr_max() . ' contacts</span></p>';
	echo '<form method="get"><input type="hidden" name="page" value="mcie-prospection"><input type="hidden" name="onglet" value="contacts">'
		. '<input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Rechercher (e-mail, nom, organisation, ville)" style="min-width:300px"> '
		. '<select name="type"><option value="">Tous les types</option>';
	foreach ( mciepr_types() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $ty, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select> <select name="statut"><option value="">Tous les statuts</option>';
	foreach ( mciepr_statuts() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $st, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select> <select name="etiquette"><option value="">Toutes les étiquettes</option>';
	foreach ( mciepr_toutes_etiquettes() as $k => $nb ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $et, $k, false ) . '>' . esc_html( $k . ' (' . $nb . ')' ) . '</option>'; }
	echo '</select> <button class="button">Filtrer</button></form>';

	echo mciepr_form( 'contacts_lot' ); // phpcs:ignore
	echo '<p><select name="lot"><option value="">Action groupée…</option><option value="desinscrire">Désinscrire</option><option value="pause">Mettre en pause</option><option value="actif">Réactiver</option><option value="supprimer">Supprimer</option></select> <button class="button" onclick="return this.form.lot.value!==\'supprimer\'||confirm(\'Supprimer définitivement les contacts cochés ?\')">Appliquer</button> <span class="description">' . (int) $total . ' contact(s)</span></p>';
	echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" onclick="document.querySelectorAll(\'.mciepr-cb\').forEach(function(c){c.checked=this.checked}.bind(this))"></td><th>E-mail</th><th>Nom</th><th>Organisation</th><th>Type</th><th>Ville</th><th>Étiquettes</th><th>Statut</th><th>Activité</th></tr></thead><tbody>';
	if ( ! $rows ) { echo '<tr><td colspan="9">Aucun contact.</td></tr>'; }
	foreach ( (array) $rows as $r ) {
		$cls = 'actif' === $r->statut ? 'ok' : ( 'desinscrit' === $r->statut || 'rebond' === $r->statut ? 'err' : '' );
		echo '<tr><th class="check-column"><input class="mciepr-cb" type="checkbox" name="ids[]" value="' . (int) $r->id . '"></th>'
			. '<td><a href="' . esc_url( mciepr_admin_url( 'contacts', array( 'edit' => $r->id ) ) ) . '"><b>' . esc_html( $r->email ) . '</b></a></td>'
			. '<td>' . esc_html( trim( $r->prenom . ' ' . $r->nom ) ) . '</td><td>' . esc_html( $r->organisation ) . '</td>'
			. '<td>' . esc_html( mciepr_label( mciepr_types(), $r->type ) ) . '</td><td>' . esc_html( $r->ville ) . '</td>'
			. '<td>' . esc_html( str_replace( ',', ', ', $r->etiquettes ) ) . '</td>'
			. '<td><span class="pill ' . esc_attr( $cls ) . '">' . esc_html( mciepr_label( mciepr_statuts(), $r->statut ) ) . '</span></td>'
			. '<td>' . esc_html( $r->activite ? mysql2date( 'd/m/Y', $r->activite ) : '—' ) . '</td></tr>';
	}
	echo '</tbody></table></form>';
	$pages = (int) ceil( $total / $par );
	if ( $pages > 1 ) {
		echo '<p>';
		for ( $i = 1; $i <= $pages; $i++ ) {
			$u = add_query_arg( array( 'p' => $i, 'q' => $q, 'statut' => $st, 'type' => $ty, 'etiquette' => $et ), mciepr_admin_url( 'contacts' ) );
			echo $i === $pg ? '<b class="button disabled">' . (int) $i . '</b> ' : '<a class="button" href="' . esc_url( $u ) . '">' . (int) $i . '</a> ';
		}
		echo '</p>';
	}
}

function mciepr_page_contact( $id ) {
	$c = $id ? mciepr_get_contact( $id ) : null;
	$v = function ( $k ) use ( $c ) { return $c ? (string) $c->$k : ''; };
	echo '<h2>' . ( $c ? 'Modifier le contact' : 'Ajouter un contact' ) . '</h2>';
	echo mciepr_form( 'contact' ) . '<input type="hidden" name="id" value="' . (int) ( $c ? $c->id : 0 ) . '"><table class="form-table">'; // phpcs:ignore
	$champs = array( 'email' => 'E-mail *', 'prenom' => 'Prénom', 'nom' => 'Nom', 'organisation' => 'Organisation', 'fonction' => 'Fonction', 'telephone' => 'Téléphone', 'ville' => 'Ville', 'code_postal' => 'Code postal', 'secteur' => 'Secteur', 'etiquettes' => 'Étiquettes (séparées par des virgules)', 'source' => 'Source (origine du contact)' );
	foreach ( $champs as $k => $l ) {
		echo '<tr><th><label for="c-' . esc_attr( $k ) . '">' . esc_html( $l ) . '</label></th><td><input class="regular-text" id="c-' . esc_attr( $k ) . '" name="c[' . esc_attr( $k ) . ']" type="' . ( 'email' === $k ? 'email' : 'text' ) . '" value="' . esc_attr( 'etiquettes' === $k ? str_replace( ',', ', ', $v( $k ) ) : $v( $k ) ) . '"' . ( 'email' === $k ? ' required' : '' ) . '></td></tr>';
	}
	foreach ( array( 'type' => array( 'Type', mciepr_types() ), 'base' => array( 'Base légale', mciepr_bases() ), 'statut' => array( 'Statut', mciepr_statuts() ) ) as $k => $def ) {
		echo '<tr><th>' . esc_html( $def[0] ) . '</th><td><select name="c[' . esc_attr( $k ) . ']">';
		foreach ( $def[1] as $kk => $ll ) { echo '<option value="' . esc_attr( $kk ) . '"' . selected( $v( $k ) ? $v( $k ) : key( $def[1] ), $kk, false ) . '>' . esc_html( $ll ) . '</option>'; }
		echo '</select></td></tr>';
	}
	echo '<tr><th>Notes</th><td><textarea name="c[notes]" rows="4" class="large-text">' . esc_textarea( $v( 'notes' ) ) . '</textarea></td></tr></table>';
	echo '<p><button class="button button-primary">Enregistrer</button> <a class="button" href="' . esc_url( mciepr_admin_url( 'contacts' ) ) . '">Annuler</a></p></form>';
	if ( $c ) { echo '<p class="description">Ajouté le ' . esc_html( mysql2date( 'd/m/Y', $c->cree ) ) . ( $c->activite ? ' · dernière activité le ' . esc_html( mysql2date( 'd/m/Y', $c->activite ) ) : '' ) . '.</p>'; }
}

/* Importer / Exporter */
function mciepr_champs_segment( $seg, $nom = 'seg' ) {
	$seg = mciepr_segment( $seg );
	$h   = '<p><b>Types</b> (aucun coché = tous) : ';
	foreach ( mciepr_types() as $k => $l ) { $h .= '<label style="margin-right:12px"><input type="checkbox" name="' . $nom . '[types][]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, $seg['types'], true ), true, false ) . '> ' . esc_html( $l ) . '</label>'; }
	$h .= '</p><p><label>Étiquette <select name="' . $nom . '[etiquette]"><option value="">Toutes</option>';
	foreach ( mciepr_toutes_etiquettes() as $k => $nb ) { $h .= '<option value="' . esc_attr( $k ) . '"' . selected( $seg['etiquette'], $k, false ) . '>' . esc_html( $k . ' (' . $nb . ')' ) . '</option>'; }
	$h .= '</select></label> <label>Ville ou code postal <input name="' . $nom . '[ville]" value="' . esc_attr( $seg['ville'] ) . '" placeholder="ex. 91 ou Dourdan"></label> '
		. '<label>Secteur <input name="' . $nom . '[secteur]" value="' . esc_attr( $seg['secteur'] ) . '"></label> '
		. '<label>Base légale <select name="' . $nom . '[base]"><option value="">Toutes</option>';
	foreach ( mciepr_bases() as $k => $l ) { $h .= '<option value="' . esc_attr( $k ) . '"' . selected( $seg['base'], $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	return $h . '</select></label></p>';
}

function mciepr_page_fichiers() {
	$xl = mciepr_xlsx_dispo();
	echo '<div class="grille">';

	/* Import */
	echo '<div class="panneau"><h2>Importer des contacts</h2>'
		. '<p>Fichier <b>Excel (.xlsx)</b> ou <b>CSV</b>, première ligne = noms des colonnes (seule « E-mail » est obligatoire). Partez du <b>modèle</b> ci-contre pour être sûr du format.</p>'
		. mciepr_form( 'importer', 'enctype="multipart/form-data"' )
		. '<p><input type="file" name="fichier" accept=".xlsx,.csv,.txt,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required></p>'
		. '<p><label>Type par défaut <select name="type"><option value="">Selon le fichier (sinon Personne)</option>';
	foreach ( mciepr_types() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>'; }
	echo '</select></label></p>'
		. '<p><label>Ajouter les étiquettes <input name="etiquettes" placeholder="ex. bts sio, salon 2026"></label></p>'
		. '<p><label>Source <input name="source" placeholder="ex. Annuaire de l\'éducation"></label></p>'
		. '<p><label>Base légale par défaut <select name="base">';
	foreach ( mciepr_bases() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>'; }
	echo '</select></label></p>'
		. '<p><label><input type="checkbox" name="maj" value="1" checked> Mettre à jour les contacts déjà présents</label></p>'
		. '<p><button class="button button-primary">Importer le fichier</button></p></form>'
		. '<p class="description">' . mciepr_nb_contacts() . ' / ' . mciepr_max() . ' contacts. Les adresses désinscrites ne sont jamais réimportées. Les lignes d\'exemple du modèle (@example.org) sont ignorées.</p></div>';

	/* Modèle */
	echo '<div class="panneau"><h2>Modèle d\'import</h2><p>Les colonnes attendues, trois lignes d\'exemple et, dans la version Excel, une feuille « Aide » qui explique chaque colonne.</p><p class="boutons">'
		. ( $xl ? mciepr_form( 'modele' ) . '<input type="hidden" name="format" value="xlsx"><button class="button button-primary">Télécharger le modèle Excel (.xlsx)</button></form>' : '' )
		. mciepr_form( 'modele' ) . '<input type="hidden" name="format" value="csv"><button class="button">Télécharger le modèle CSV</button></form></p>'
		. '<p><b>Colonnes :</b> ' . esc_html( implode( ' · ', mciepr_colonnes() ) ) . '</p></div>';

	/* Export */
	echo '<div class="panneau"><h2>Exporter les contacts</h2><p>Tous les contacts, ou seulement ceux qui correspondent aux critères. Le fichier exporté peut être modifié puis réimporté.</p>'
		. mciepr_form( 'exporter' ) . mciepr_champs_segment( array() )
		. '<p class="boutons">' . ( $xl ? '<button class="button button-primary" name="format" value="xlsx">Exporter en Excel (.xlsx)</button> ' : '' )
		. '<button class="button" name="format" value="csv">Exporter en CSV</button></p></form>'
		. ( $xl ? '' : '<p class="description">L\'extension PHP « zip » est absente du serveur : seul le CSV est disponible.</p>' ) . '</div>';
	echo '</div>';
}

/* Campagnes */
function mciepr_tableau_campagnes( $ids ) {
	echo '<table class="widefat striped"><thead><tr><th>Campagne</th><th>État</th><th>Destinataires</th><th>Envoyés</th><th>Ouvertures</th><th>Clics</th><th>Désinscrits</th><th>Erreurs</th><th></th></tr></thead><tbody>';
	foreach ( $ids as $id ) {
		$c = mciepr_campagne( $id );
		if ( ! $c ) { continue; }
		$s   = mciepr_stats( $id );
		$lnk = 'brouillon' === $c->statut ? mciepr_admin_url( 'campagnes', array( 'edit' => $id ) ) : mciepr_admin_url( 'campagnes', array( 'voir' => $id ) );
		echo '<tr><td><a href="' . esc_url( $lnk ) . '"><b>' . esc_html( $c->titre ) . '</b></a><br><span class="description">' . esc_html( $c->sujet ) . '</span></td>'
			. '<td><span class="pill' . ( 'terminee' === $c->statut ? ' ok' : '' ) . '">' . esc_html( mciepr_label( mciepr_etats(), $c->statut ) ) . '</span>' . ( 'programmee' === $c->statut ? '<br><small>' . esc_html( mysql2date( 'd/m/Y H:i', $c->programme ) ) . '</small>' : '' ) . '</td>'
			. '<td>' . ( 'brouillon' === $c->statut ? '≈ ' . mciepr_segment_compter( $c->seg ) : (int) $s['total'] ) . '</td>'
			. '<td>' . (int) $s['envoyes'] . '</td><td>' . (int) $s['ouverts'] . ' (' . esc_html( $s['taux_ouverture'] ) . ' %)</td>'
			. '<td>' . (int) $s['cliqueurs'] . ' (' . esc_html( $s['taux_clic'] ) . ' %)</td><td>' . (int) $s['desinscrits'] . '</td><td>' . (int) $s['erreurs'] . '</td>'
			. '<td><a class="button" href="' . esc_url( $lnk ) . '">' . ( 'brouillon' === $c->statut ? 'Modifier' : 'Voir' ) . '</a></td></tr>';
	}
	echo '</tbody></table>';
}

function mciepr_page_campagnes() {
	global $wpdb;
	if ( isset( $_GET['edit'] ) ) { mciepr_page_campagne_edit( (int) $_GET['edit'] ); return; } // phpcs:ignore
	if ( isset( $_GET['voir'] ) ) { mciepr_page_campagne_voir( (int) $_GET['voir'] ); return; } // phpcs:ignore
	echo '<p class="boutons"><a class="button button-primary" href="' . esc_url( mciepr_admin_url( 'campagnes', array( 'edit' => 0 ) ) ) . '">Nouvelle campagne</a></p>';
	$nl = mciepr_newsletters();
	echo '<div class="panneau" style="max-width:820px;margin-bottom:16px"><h2>Envoyer une newsletter à la liste de prospection</h2>';
	if ( $nl ) {
		echo '<p>Copie une newsletter de la bibliothèque MCIE Newsletter dans une nouvelle campagne (« Bonjour {prenom|Madame, Monsieur}, » ajouté en tête). Vous choisissez ensuite les destinataires, vous vous envoyez un test, puis vous la lancez.</p>'
			. mciepr_form( 'depuis_newsletter' ) . '<select name="lettre" style="max-width:520px">';
		foreach ( $nl as $k => $t ) { echo '<option value="' . (int) $k . '">' . esc_html( $t ) . '</option>'; }
		echo '</select> <button class="button button-primary">Préparer la campagne</button></form>';
	} else {
		echo '<p>Aucune newsletter trouvée : l\'extension MCIE Newsletter doit être active et contenir au moins une lettre.</p>';
	}
	echo '</div>';
	$ids = $wpdb->get_col( 'SELECT id FROM ' . mciepr_t( 'campagnes' ) . ' ORDER BY maj DESC LIMIT 200' ); // phpcs:ignore
	if ( ! $ids ) { echo '<p>Aucune campagne.</p>'; return; }
	mciepr_tableau_campagnes( $ids );
}

function mciepr_page_campagne_edit( $id ) {
	$c = $id ? mciepr_campagne( $id ) : null;
	if ( $c && ! in_array( $c->statut, array( 'brouillon' ), true ) ) { mciepr_page_campagne_voir( $id ); return; }
	$seg = $c ? $c->seg : array();
	echo '<h2>' . ( $c ? 'Modifier la campagne' : 'Nouvelle campagne' ) . '</h2>';
	echo mciepr_form( 'campagne' ) . '<input type="hidden" name="id" value="' . (int) ( $c ? $c->id : 0 ) . '">'; // phpcs:ignore
	echo '<table class="form-table">'
		. '<tr><th>Nom interne</th><td><input class="regular-text" name="titre" value="' . esc_attr( $c ? $c->titre : '' ) . '" placeholder="ex. Lycées BTS SIO – janvier"></td></tr>'
		. '<tr><th>Objet de l\'e-mail *</th><td><input class="large-text" name="sujet" value="' . esc_attr( $c ? $c->sujet : '' ) . '" required></td></tr>'
		. '<tr><th>Texte d\'aperçu</th><td><input class="large-text" name="preheader" value="' . esc_attr( $c ? $c->preheader : '' ) . '" placeholder="Affiché après l\'objet dans la boîte de réception"></td></tr></table>';
	echo '<p><b>Personnalisation :</b> ';
	foreach ( mciepr_balises() as $k => $l ) { echo '<code>{' . esc_html( $k ) . '}</code> '; }
	echo '— valeur par défaut si le champ est vide : <code>{prenom|Madame, Monsieur}</code>. Le lien de désinscription est ajouté automatiquement en pied de message.</p>';
	wp_editor( $c ? $c->corps : '<p>Bonjour {prenom|Madame, Monsieur},</p><p></p>', 'mciepr_corps', array( 'textarea_name' => 'corps', 'textarea_rows' => 16, 'media_buttons' => current_user_can( 'upload_files' ) ) );
	echo '<h2>Destinataires</h2>' . mciepr_champs_segment( $seg ) // phpcs:ignore
		. '<p><b>' . (int) mciepr_segment_compter( $seg ) . '</b> contact(s) actif(s) correspondent aux critères enregistrés <span class="description">(enregistrez pour mettre à jour).</span></p>';
	$test = (string) get_user_meta( get_current_user_id(), 'mciepr_test_a', true );
	echo '<h2>Test et lancement</h2><p><label>Envoyer un test à <input type="email" name="test_a" value="' . esc_attr( $test ? $test : wp_get_current_user()->user_email ) . '"></label> '
		. '<button class="button" name="bouton" value="test">Enregistrer et envoyer un test</button></p>'
		. '<p><label>Programmer pour <input type="datetime-local" name="programme"></label> <span class="description">(vide = envoi immédiat, par lots)</span></p>'
		. '<p class="boutons"><button class="button button-primary" name="bouton" value="enregistrer">Enregistrer le brouillon</button> '
		. '<button class="button button-primary" name="bouton" value="lancer" onclick="return confirm(\'Lancer la campagne vers les contacts sélectionnés ?\')" style="background:#0e8a5f;border-color:#0e8a5f">Lancer la campagne</button> '
		. '<a class="button" href="' . esc_url( mciepr_admin_url( 'campagnes' ) ) . '">Retour</a></p></form>';
	if ( $c ) {
		echo '<p class="boutons">' . mciepr_form( 'campagne_dupliquer' ) . '<input type="hidden" name="id" value="' . (int) $c->id . '"><button class="button">Dupliquer</button></form>'
			. mciepr_form( 'campagne_supprimer', 'onsubmit="return confirm(\'Supprimer cette campagne ?\')"' ) . '<input type="hidden" name="id" value="' . (int) $c->id . '"><button class="button-link-delete">Supprimer</button></form></p>'; // phpcs:ignore
	}
}

function mciepr_page_campagne_voir( $id ) {
	global $wpdb;
	$c = mciepr_campagne( $id );
	if ( ! $c ) { echo '<p>Campagne introuvable.</p>'; return; }
	$s = mciepr_stats( $id );
	echo '<h2>' . esc_html( $c->titre ) . ' <span class="pill">' . esc_html( mciepr_label( mciepr_etats(), $c->statut ) ) . '</span></h2><p><b>Objet :</b> ' . esc_html( $c->sujet ) . '</p>';
	echo '<div class="cartes">';
	foreach ( array( 'total' => 'destinataires', 'envoyes' => 'envoyés', 'attente' => 'en attente', 'ouverts' => 'ouvertures (' . $s['taux_ouverture'] . ' %)', 'cliqueurs' => 'cliqueurs (' . $s['taux_clic'] . ' %)', 'desinscrits' => 'désinscrits', 'erreurs' => 'erreurs' ) as $k => $l ) {
		echo '<div class="carte"><b>' . (int) $s[ $k ] . '</b><span>' . esc_html( $l ) . '</span></div>';
	}
	echo '</div><div class="barre"><i style="width:' . esc_attr( $s['total'] ? round( 100 * ( $s['envoyes'] + $s['erreurs'] ) / $s['total'] ) : 0 ) . '%"></i></div>';
	echo '<p class="boutons" style="margin-top:14px">';
	if ( in_array( $c->statut, array( 'en_cours', 'programmee' ), true ) ) { echo mciepr_form( 'campagne_etat' ) . '<input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="etat" value="pause"><button class="button">Mettre en pause</button></form>'; } // phpcs:ignore
	if ( 'pause' === $c->statut ) { echo mciepr_form( 'campagne_etat' ) . '<input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="etat" value="reprendre"><button class="button button-primary">Reprendre l\'envoi</button></form>'; } // phpcs:ignore
	if ( 'en_cours' === $c->statut ) { echo mciepr_form( 'lot' ) . '<button class="button">Envoyer un lot maintenant</button></form>'; } // phpcs:ignore
	echo mciepr_form( 'campagne_dupliquer' ) . '<input type="hidden" name="id" value="' . (int) $id . '"><button class="button">Dupliquer (nouvelle campagne)</button></form>'; // phpcs:ignore
	echo '<a class="button" href="' . esc_url( mciepr_admin_url( 'campagnes' ) ) . '">Retour</a></p>';
	$err = $wpdb->get_results( $wpdb->prepare( 'SELECT c.email, e.erreur FROM ' . mciepr_t( 'envois' ) . ' e JOIN ' . mciepr_t( 'contacts' ) . " c ON c.id = e.contact_id WHERE e.campagne_id = %d AND e.statut = 'erreur' LIMIT 50", $id ) ); // phpcs:ignore
	if ( $err ) {
		echo '<h3>Erreurs d\'envoi</h3><table class="widefat striped"><thead><tr><th>Adresse</th><th>Erreur</th></tr></thead><tbody>';
		foreach ( $err as $e ) { echo '<tr><td>' . esc_html( $e->email ) . '</td><td>' . esc_html( $e->erreur ) . '</td></tr>'; }
		echo '</tbody></table>';
	}
	echo '<h3>Contenu</h3><div class="panneau" style="max-width:720px">' . wp_kses_post( $c->corps ) . '</div>';
}

/* Réglages */
function mciepr_page_reglages() {
	$o = mciepr_opt();
	echo mciepr_form( 'reglages' ) . '<table class="form-table">' // phpcs:ignore
		. '<tr><th>Nom de l\'expéditeur</th><td><input class="regular-text" name="nom_exp" value="' . esc_attr( $o['nom_exp'] ) . '"></td></tr>'
		. '<tr><th>Adresse d\'expédition</th><td><input class="regular-text" type="email" name="email_exp" value="' . esc_attr( $o['email_exp'] ) . '"><p class="description">Vide = adresse par défaut du site. Utilisez une adresse du domaine du site (SPF/DKIM), sinon les messages risquent d\'être classés en indésirables.</p></td></tr>'
		. '<tr><th>Adresse de réponse</th><td><input class="regular-text" type="email" name="reply" value="' . esc_attr( $o['reply'] ) . '"></td></tr>'
		. '<tr><th>Identité de l\'expéditeur</th><td><input class="large-text" name="identite" value="' . esc_attr( $o['identite'] ) . '"><p class="description">Obligatoire en pied de chaque e-mail : nom de la structure et coordonnées.</p></td></tr>'
		. '<tr><th>Motif de l\'envoi</th><td><textarea class="large-text" rows="2" name="motif">' . esc_textarea( $o['motif'] ) . '</textarea></td></tr>'
		. '<tr><th>Rythme d\'envoi</th><td><label><input type="number" min="1" max="200" name="lot" value="' . (int) $o['lot'] . '" style="width:80px"> e-mails toutes les 5 minutes</label><br>'
		. '<label><input type="number" min="0" max="5000" name="heure_max" value="' . (int) $o['heure_max'] . '" style="width:80px"> par heure au plus</label><br>'
		. '<label><input type="checkbox" name="jour_auto" value="1"' . checked( 'oui', $o['jour_auto'], false ) . '> <b>Quota du jour calculé</b> : limite de l\'hébergeur − marge − tous les comptes du site (+ abonnés sans compte)</label><br>'
		. '<label><input type="number" min="0" max="100000" name="limite_heb" value="' . (int) $o['limite_heb'] . '" style="width:90px"> e-mails par jour autorisés par l\'hébergeur pour l\'adresse d\'envoi</label><br>'
		. '<label><input type="number" min="0" max="5000" name="marge" value="' . (int) $o['marge'] . '" style="width:80px"> e-mails gardés en réserve (Contact, Assistance)</label><br>'
		. '<label><input type="number" min="0" max="2000" name="jour_max" value="' . (int) $o['jour_max'] . '" style="width:80px"> par jour au plus si le calcul est désactivé (0 = 2 000)</label>'
		. '<p class="description">Amen : 500 envois par jour et par boîte (offre Email Personal), 1 000 annoncés pour l\'offre Professional ; vérifiez votre offre dans l\'espace client Amen. Calcul actuel : '
		. (int) $o['limite_heb'] . ' − ' . (int) $o['marge'] . ' − ' . mciepr_abonnes_newsletter() . ' compte(s) et abonné(s) (destinataires des lettres de nouveautés et de veille) = <b>' . mciepr_jour_max() . ' e-mails de prospection par jour</b> (2 000 au plus). Les contacts non servis aujourd\'hui reçoivent la campagne le lendemain.</p>'
		. '</td></tr>'
		. '<tr><th>Suivi</th><td><label><input type="checkbox" name="suivi" value="1"' . checked( 'oui', $o['suivi'], false ) . '> Mesurer les ouvertures et les clics</label></td></tr>'
		. '<tr><th>Nombre maximal de contacts</th><td><input type="number" min="2000" max="1000000" step="1000" name="max_contacts" value="' . (int) mciepr_max() . '" style="width:110px"> <p class="description">Au-delà, les nouveaux contacts sont refusés. Le nombre d\'e-mails envoyés par jour reste limité par le quota ci-dessus : une campagne vers beaucoup de contacts part sur plusieurs jours.</p></td></tr>'
		. '<tr><th>Conservation (RGPD)</th><td><input type="number" min="0" max="120" name="conservation" value="' . (int) $o['conservation'] . '" style="width:80px"> mois sans ouverture ni clic avant suppression automatique du contact <p class="description">La CNIL recommande 3 ans (36 mois) pour un prospect. 0 = jamais. Les adresses désinscrites restent dans la liste d\'opposition.</p></td></tr>'
		. '</table><p><button class="button button-primary">Enregistrer</button></p></form>';
	echo '<div class="panneau" style="max-width:820px"><h2>Rappel RGPD (CNIL)</h2><ul style="list-style:disc;padding-left:20px">'
		. '<li><b>Professionnels</b> (adresse professionnelle, message en rapport avec leur fonction) : prospection possible sans accord préalable, à condition d\'informer et de permettre la désinscription à chaque envoi.</li>'
		. '<li><b>Particuliers</b> : accord préalable obligatoire (base « Consentement »).</li>'
		. '<li>Chaque e-mail contient l\'identité de l\'expéditeur et un lien de désinscription en un clic ; les désinscriptions sont définitives (liste d\'opposition).</li>'
		. '<li>Conservez la source de chaque contact et supprimez les prospects inactifs après 3 ans.</li></ul></div>';
}

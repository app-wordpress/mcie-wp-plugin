<?php
/**
 * MCIE Mail Block – administration : menu, enregistrements, import/export, widget.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'admin_menu', function () {
	$cap = mciemb_cap();
	$n   = mciemb_compte_24h();
	add_menu_page( 'Blocage des e-mails', 'Blocage e-mails' . ( $n ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '' ), $cap, 'mciemb', 'mciemb_page', 'dashicons-shield', 81 );
	foreach ( mciemb_onglets() as $k => $l ) {
		add_submenu_page( 'mciemb', $l . ' – Blocage des e-mails', $l, $cap, 'tableau' === $k ? 'mciemb' : 'mciemb&onglet=' . $k, 'tableau' === $k ? 'mciemb_page' : '__return_null' );
	}
} );

function mciemb_onglets() {
	return array( 'tableau' => 'Tableau de bord', 'regles' => 'Règles de blocage', 'blanche' => 'Liste blanche', 'journal' => 'Journal', 'tester' => 'Tester', 'reglages' => 'Réglages', 'outils' => 'Import / export', 'aide' => 'Aide' );
}

function mciemb_url( $args = array() ) { return add_query_arg( $args, admin_url( 'admin.php?page=mciemb' ) ); }

function mciemb_compte_24h() {
	$n = get_transient( 'mciemb_n24' );
	if ( false === $n ) {
		global $wpdb;
		$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mciemb_table( 'journal' ) . " WHERE date > %s AND action IN ('bloquer','silencieux','spam')", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore
		set_transient( 'mciemb_n24', $n, 5 * MINUTE_IN_SECONDS );
	}
	return (int) $n;
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false === strpos( (string) $hook, 'mciemb' ) && 'index.php' !== $hook ) { return; }
	wp_enqueue_style( 'mciemb', MCIEMB_URL . 'assets/admin.css', array(), MCIEMB_VERSION );
	wp_enqueue_script( 'mciemb', MCIEMB_URL . 'assets/admin.js', array(), MCIEMB_VERSION, true );
} );

add_filter( 'plugin_action_links_' . plugin_basename( MCIEMB_FILE ), function ( $l ) {
	array_unshift( $l, '<a href="' . esc_url( mciemb_url() ) . '">Tableau de bord</a>', '<a href="' . esc_url( mciemb_url( array( 'onglet' => 'reglages' ) ) ) . '">Réglages</a>' );
	return $l;
} );

/* Avertissement : mode test, extension coupée */
add_action( 'admin_notices', function () {
	if ( ! current_user_can( mciemb_cap() ) ) { return; }
	if ( defined( 'MCIEMB_DESACTIVER' ) && MCIEMB_DESACTIVER ) { echo '<div class="notice notice-warning"><p><b>MCIE Mail Block</b> est coupé par la constante MCIEMB_DESACTIVER (wp-config.php) : aucun blocage.</p></div>'; return; }
	if ( ! mciemb_opt( 'actif' ) ) { echo '<div class="notice notice-warning"><p><b>MCIE Mail Block</b> est désactivé : aucun envoi n\'est contrôlé. <a href="' . esc_url( mciemb_url( array( 'onglet' => 'reglages' ) ) ) . '">Réglages</a></p></div>'; }
	elseif ( mciemb_opt( 'mode_test' ) ) { echo '<div class="notice notice-info"><p><b>MCIE Mail Block</b> est en <b>mode test</b> : les envois qui seraient bloqués sont seulement journalisés. <a href="' . esc_url( mciemb_url( array( 'onglet' => 'reglages' ) ) ) . '">Réglages</a></p></div>'; }
} );

/* Message après une action */
function mciemb_flash( $msg, $type = 'success' ) { set_transient( 'mciemb_flash_' . get_current_user_id(), array( $type, $msg ), 120 ); }
function mciemb_retour( $args, $msg = '', $type = 'success' ) {
	if ( '' !== $msg ) { mciemb_flash( $msg, $type ); }
	wp_safe_redirect( mciemb_url( $args ) );
	exit;
}

/* ------------------------------------------------------------------ */
/* Enregistrements (admin-post.php?action=mciemb)                       */
/* ------------------------------------------------------------------ */
add_action( 'admin_post_mciemb', 'mciemb_post' );
function mciemb_post() {
	if ( ! current_user_can( mciemb_cap() ) ) { wp_die( 'Accès refusé.', 403 ); }
	check_admin_referer( 'mciemb' );
	global $wpdb;
	$do   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	$tab  = sanitize_key( wp_unslash( $_POST['onglet'] ?? 'regles' ) );
	$t    = mciemb_table( 'regles' );
	$back = array( 'onglet' => $tab );

	/* Ajout / modification d'une règle */
	if ( 'regle' === $do ) {
		$id  = (int) ( $_POST['id'] ?? 0 );
		$a   = mciemb_regle_depuis_post();
		if ( $id ) {
			$err = mciemb_regle_valider( $a );
			if ( $err ) { mciemb_retour( array( 'onglet' => $tab, 'modifier' => $id ), $err, 'error' ); }
			$wpdb->update( $t, array( 'type' => $a['type'], 'valeur' => $a['valeur'], 'mode' => $a['mode'], 'canaux' => $a['canaux'], 'action' => $a['action'], 'note' => $a['note'], 'actif' => $a['actif'], 'expire' => $a['expire'] ), array( 'id' => $id ) );
			mciemb_cache_vider();
			mciemb_retour( $back, 'Règle n° ' . $id . ' modifiée.' );
		}
		$r = mciemb_regle_ajouter( $a );
		mciemb_retour( $back, is_wp_error( $r ) ? $r->get_error_message() : 'Règle n° ' . $r . ' ajoutée : ' . mciemb_regle_texte( $a ) . '.', is_wp_error( $r ) ? 'error' : 'success' );
	}

	/* Ajout rapide : une valeur par ligne, type deviné */
	if ( 'rapide' === $do ) {
		$liste = 'blanc' === ( $_POST['liste'] ?? '' ) ? 'blanc' : 'bloc';
		$type  = sanitize_key( wp_unslash( $_POST['type'] ?? 'auto' ) );
		$exp   = mciemb_expire_depuis_post();
		$ok = 0; $err = array();
		foreach ( preg_split( '/[\r\n]+/', (string) wp_unslash( $_POST['valeurs'] ?? '' ) ) as $v ) {
			$v = trim( sanitize_text_field( $v ) );
			if ( '' === $v || '#' === $v[0] ) { continue; }
			$r = mciemb_regle_ajouter( array( 'liste' => $liste, 'type' => 'auto' === $type ? mciemb_deviner_type( $v ) : $type, 'valeur' => $v, 'note' => sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ), 'expire' => $exp, 'canaux' => mciemb_canaux_depuis_post() ) );
			if ( is_wp_error( $r ) ) { $err[] = $v . ' (' . $r->get_error_message() . ')'; } else { $ok++; }
		}
		mciemb_retour( $back, $ok . ' règle(s) ajoutée(s).' . ( $err ? ' Refusées : ' . implode( ' ; ', array_slice( $err, 0, 10 ) ) : '' ), $err ? 'warning' : 'success' );
	}

	/* Actions groupées */
	if ( 'lot' === $do ) {
		$ids  = array_filter( array_map( 'intval', (array) ( $_POST['ids'] ?? array() ) ) );
		$quoi = sanitize_key( wp_unslash( $_POST['quoi'] ?? '' ) );
		if ( ! $ids ) { mciemb_retour( $back, 'Cochez au moins une règle.', 'error' ); }
		$in = implode( ',', $ids );
		if ( 'activer' === $quoi ) { $wpdb->query( "UPDATE $t SET actif = 1 WHERE id IN ($in)" ); } // phpcs:ignore
		elseif ( 'desactiver' === $quoi ) { $wpdb->query( "UPDATE $t SET actif = 0 WHERE id IN ($in)" ); } // phpcs:ignore
		elseif ( 'supprimer' === $quoi ) { $wpdb->query( "DELETE FROM $t WHERE id IN ($in)" ); } // phpcs:ignore
		elseif ( 'compteurs' === $quoi ) { $wpdb->query( "UPDATE $t SET hits = 0, dernier = NULL WHERE id IN ($in)" ); } // phpcs:ignore
		elseif ( 'permanent' === $quoi ) { $wpdb->query( "UPDATE $t SET expire = NULL WHERE id IN ($in)" ); } // phpcs:ignore
		elseif ( 'blanche' === $quoi || 'bloc' === $quoi ) { $wpdb->query( $wpdb->prepare( "UPDATE $t SET liste = %s WHERE id IN ($in)", 'blanche' === $quoi ? 'blanc' : 'bloc' ) ); } // phpcs:ignore
		elseif ( 'exporter' === $quoi ) { mciemb_export( 'json', $ids ); }
		mciemb_cache_vider();
		mciemb_retour( $back, count( $ids ) . ' règle(s) traitée(s).' );
	}

	/* Bloquer depuis le journal */
	if ( 'depuis_journal' === $do ) {
		$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		$val  = sanitize_text_field( wp_unslash( $_POST['valeur'] ?? '' ) );
		$liste = 'blanc' === ( $_POST['liste'] ?? '' ) ? 'blanc' : 'bloc';
		$r = mciemb_regle_ajouter( array( 'liste' => $liste, 'type' => $type, 'valeur' => $val, 'mode' => 'email' === $type ? 'exact' : ( 'nom' === $type ? 'exact' : 'auto' ), 'note' => 'Depuis le journal' ) );
		mciemb_retour( array( 'onglet' => 'journal' ), is_wp_error( $r ) ? $r->get_error_message() : ( 'blanc' === $liste ? 'Ajouté à la liste blanche : ' : 'Bloqué : ' ) . $val . '.', is_wp_error( $r ) ? 'error' : 'success' );
	}

	/* Journal : vider, supprimer des lignes, exporter */
	if ( 'journal' === $do ) {
		$quoi = sanitize_key( wp_unslash( $_POST['quoi'] ?? '' ) );
		$j    = mciemb_table( 'journal' );
		if ( 'vider' === $quoi ) { $wpdb->query( "TRUNCATE TABLE $j" ); delete_transient( 'mciemb_n24' ); mciemb_retour( array( 'onglet' => 'journal' ), 'Journal vidé.' ); } // phpcs:ignore
		if ( 'csv' === $quoi ) { mciemb_export_journal(); }
		$ids = array_filter( array_map( 'intval', (array) ( $_POST['ids'] ?? array() ) ) );
		if ( 'supprimer' === $quoi && $ids ) { $wpdb->query( "DELETE FROM $j WHERE id IN (" . implode( ',', $ids ) . ')' ); } // phpcs:ignore
		if ( in_array( $quoi, array( 'bloquer_ip', 'bloquer_email', 'bloquer_nom' ), true ) && $ids ) {
			$col = substr( $quoi, 8 );
			$n   = 0;
			foreach ( (array) $wpdb->get_col( "SELECT DISTINCT $col FROM $j WHERE id IN (" . implode( ',', $ids ) . ')' ) as $v ) { // phpcs:ignore
				foreach ( array_filter( array_map( 'trim', explode( ',', (string) $v ) ) ) as $vv ) {
					$r = mciemb_regle_ajouter( array( 'type' => $col, 'valeur' => $vv, 'mode' => 'ip' === $col ? 'auto' : 'exact', 'note' => 'Depuis le journal' ) );
					if ( ! is_wp_error( $r ) ) { $n++; }
				}
			}
			mciemb_retour( array( 'onglet' => 'journal' ), $n . ' règle(s) créée(s) depuis le journal.' );
		}
		mciemb_retour( array( 'onglet' => 'journal' ), 'Journal mis à jour.' );
	}

	/* Réglages */
	if ( 'reglages' === $do ) {
		$in = wp_unslash( $_POST );
		$o  = mciemb_defauts();
		$v  = array();
		foreach ( array( 'actif', 'mode_test', 'message_ref', 'ip_mail_sortant', 'gmail_normaliser', 'sous_domaines', 'noms_accents', 'noms_invisibles', 'jetables', 'sans_email', 'exempter_connectes', 'limite_actif', 'auto_actif', 'journal', 'journal_contenu', 'journal_anonyme', 'journal_autorises', 'widget', 'desinstaller', 'generique', 'test_actif', 'test_noms' ) as $k ) { $v[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
		foreach ( array( 'liens_max' => array( 0, 100 ), 'limite_n' => array( 1, 1000 ), 'limite_min' => array( 1, 1440 ), 'limite_bloquer_h' => array( 0, 8760 ), 'auto_n' => array( 1, 1000 ), 'auto_min' => array( 1, 10080 ), 'auto_h' => array( 0, 8760 ), 'journal_jours' => array( 0, 3650 ) ) as $k => $b ) { $v[ $k ] = max( $b[0], min( $b[1], (int) ( $in[ $k ] ?? $o[ $k ] ) ) ); }
		$v['action_defaut'] = in_array( $in['action_defaut'] ?? '', array( 'bloquer', 'silencieux', 'spam' ), true ) ? $in['action_defaut'] : 'bloquer';
		$v['message']       = sanitize_textarea_field( $in['message'] ?? $o['message'] );
		$v['test_mots']     = sanitize_textarea_field( $in['test_mots'] ?? $o['test_mots'] );
		$v['test_message']  = sanitize_textarea_field( $in['test_message'] ?? $o['test_message'] );
		$v['ip_source']     = in_array( $in['ip_source'] ?? '', array( 'remote', 'xff', 'cloudflare', 'xrealip' ), true ) ? $in['ip_source'] : 'remote';
		$v['proxys']        = sanitize_textarea_field( $in['proxys'] ?? '' );
		$v['jetables_liste']= strtolower( sanitize_textarea_field( $in['jetables_liste'] ?? '' ) );
		$v['canaux']        = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $in['canaux'] ?? array() ) ), array_keys( mciemb_canaux() ) ) );
		$v['exempter_roles']= array_values( array_intersect( array_map( 'sanitize_key', (array) ( $in['exempter_roles'] ?? array() ) ), array_keys( wp_roles()->roles ) ) );
		$v['notif']         = in_array( $in['notif'] ?? '', array( 'aucune', 'immediate', 'quotidienne' ), true ) ? $in['notif'] : 'aucune';
		$v['notif_email']   = sanitize_email( $in['notif_email'] ?? '' );
		$v['capacite']      = in_array( $in['capacite'] ?? '', array( 'manage_options', 'moderate_comments', 'edit_others_posts', 'list_users' ), true ) ? $in['capacite'] : 'manage_options';
		update_option( 'mciemb_reglages', $v );
		mciemb_opt( 'reset' );
		mciemb_retour( array( 'onglet' => 'reglages' ), 'Réglages enregistrés.' );
	}
	if ( 'reglages_defaut' === $do ) { update_option( 'mciemb_reglages', mciemb_defauts() ); mciemb_retour( array( 'onglet' => 'reglages' ), 'Réglages par défaut rétablis.' ); }

	/* Import */
	if ( 'importer' === $do ) {
		$txt = '';
		if ( ! empty( $_FILES['fichier']['tmp_name'] ) && is_uploaded_file( $_FILES['fichier']['tmp_name'] ) ) { $txt = (string) file_get_contents( $_FILES['fichier']['tmp_name'] ); } // phpcs:ignore
		if ( '' === trim( $txt ) ) { $txt = (string) wp_unslash( $_POST['texte'] ?? '' ); }
		list( $ok, $err ) = mciemb_import( $txt, ! empty( $_POST['remplacer'] ) );
		mciemb_retour( array( 'onglet' => 'outils' ), $ok . ' règle(s) importée(s).' . ( $err ? ' ' . count( $err ) . ' refusée(s) : ' . implode( ' ; ', array_slice( $err, 0, 8 ) ) : '' ), $err ? 'warning' : 'success' );
	}
	if ( 'exporter' === $do ) { mciemb_export( sanitize_key( wp_unslash( $_POST['format'] ?? 'json' ) ) ); }
	if ( 'purger_auto' === $do ) {
		$wpdb->query( "DELETE FROM $t WHERE origine IN ('auto','limite')" ); // phpcs:ignore
		mciemb_cache_vider();
		mciemb_retour( array( 'onglet' => 'outils' ), 'Blocages automatiques supprimés.' );
	}
	mciemb_retour( $back );
}

/* Actions par lien (activer/désactiver/supprimer une règle) */
add_action( 'admin_post_mciemb_lien', function () {
	if ( ! current_user_can( mciemb_cap() ) ) { wp_die( 'Accès refusé.', 403 ); }
	$id   = (int) ( $_GET['id'] ?? 0 );
	$quoi = sanitize_key( wp_unslash( $_GET['quoi'] ?? '' ) );
	check_admin_referer( 'mciemb_lien_' . $quoi . '_' . $id );
	global $wpdb;
	$t = mciemb_table( 'regles' );
	if ( 'basculer' === $quoi ) { $wpdb->query( $wpdb->prepare( "UPDATE $t SET actif = 1 - actif WHERE id = %d", $id ) ); } // phpcs:ignore
	if ( 'supprimer' === $quoi ) { $wpdb->delete( $t, array( 'id' => $id ) ); }
	mciemb_cache_vider();
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : mciemb_url() );
	exit;
} );
/* Liens rapides du journal : bloquer / liste blanche */
add_action( 'admin_post_mciemb_qb', function () {
	if ( ! current_user_can( mciemb_cap() ) ) { wp_die( 'Accès refusé.', 403 ); }
	check_admin_referer( 'mciemb_qb' );
	$type  = sanitize_key( wp_unslash( $_GET['type'] ?? '' ) );
	$val   = sanitize_text_field( rawurldecode( wp_unslash( $_GET['valeur'] ?? '' ) ) );
	$liste = 'blanc' === ( $_GET['liste'] ?? '' ) ? 'blanc' : 'bloc';
	$r     = mciemb_regle_ajouter( array( 'liste' => $liste, 'type' => $type, 'valeur' => $val, 'mode' => 'ip' === $type ? 'auto' : 'exact', 'note' => 'Depuis le journal' ) );
	mciemb_flash( is_wp_error( $r ) ? $r->get_error_message() : ( 'blanc' === $liste ? 'Ajouté à la liste blanche : ' : 'Bloqué partout : ' ) . $val . '.', is_wp_error( $r ) ? 'error' : 'success' );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : mciemb_url( array( 'onglet' => 'journal' ) ) );
	exit;
} );
function mciemb_lien( $quoi, $id ) { return wp_nonce_url( admin_url( 'admin-post.php?action=mciemb_lien&quoi=' . $quoi . '&id=' . (int) $id ), 'mciemb_lien_' . $quoi . '_' . $id ); }

function mciemb_canaux_depuis_post() {
	$c = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $_POST['canaux'] ?? array() ) ), array_keys( mciemb_canaux() ) ) ); // phpcs:ignore
	return ! $c || count( $c ) === count( mciemb_canaux() ) ? '*' : implode( ',', $c );
}
function mciemb_expire_depuis_post() {
	$d = sanitize_text_field( wp_unslash( $_POST['duree'] ?? '' ) ); // phpcs:ignore
	if ( '' === $d || '0' === $d ) { return null; }
	if ( 'date' === $d ) {
		$x = sanitize_text_field( wp_unslash( $_POST['expire'] ?? '' ) ); // phpcs:ignore
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', $x ) ) { return null; }
		$dt = date_create( str_replace( 'T', ' ', $x ), wp_timezone() );
		return $dt ? gmdate( 'Y-m-d H:i:s', $dt->getTimestamp() ) : null;
	}
	return gmdate( 'Y-m-d H:i:s', time() + max( 1, (int) $d ) * HOUR_IN_SECONDS );
}
function mciemb_regle_depuis_post() {
	$type = sanitize_key( wp_unslash( $_POST['type'] ?? 'ip' ) ); // phpcs:ignore
	$type = isset( mciemb_types()[ $type ] ) ? $type : 'ip';
	$mode = sanitize_key( wp_unslash( $_POST[ 'mode_' . $type ] ?? 'auto' ) ); // phpcs:ignore
	return array(
		'liste'  => 'blanc' === ( $_POST['liste'] ?? '' ) ? 'blanc' : 'bloc', // phpcs:ignore
		'type'   => $type,
		'valeur' => trim( (string) wp_unslash( $_POST['valeur'] ?? '' ) ), // phpcs:ignore -- expression régulière possible : pas de sanitize_text_field
		'mode'   => isset( mciemb_types()[ $type ][1][ $mode ] ) ? $mode : 'auto',
		'canaux' => mciemb_canaux_depuis_post(),
		'action' => array_key_exists( $_POST['action_regle'] ?? '', mciemb_actions() ) ? sanitize_key( $_POST['action_regle'] ) : 'defaut', // phpcs:ignore
		'note'   => sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ), // phpcs:ignore
		'actif'  => empty( $_POST['actif'] ) ? 0 : 1, // phpcs:ignore
		'expire' => mciemb_expire_depuis_post(),
	);
}

function mciemb_regle_texte( $a ) {
	return ( mciemb_types()[ $a['type'] ][0] ?? $a['type'] ) . ' « ' . $a['valeur'] . ' »';
}

/* ------------------------------------------------------------------ */
/* Import / export                                                      */
/* ------------------------------------------------------------------ */
function mciemb_export( $format = 'json', $ids = array() ) {
	global $wpdb;
	$t    = mciemb_table( 'regles' );
	$w    = $ids ? ' WHERE id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' : '';
	$rows = $wpdb->get_results( "SELECT liste, type, valeur, mode, canaux, action, note, actif, expire FROM $t$w ORDER BY id", ARRAY_A ); // phpcs:ignore
	nocache_headers();
	$nom = 'mcie-mailblock-regles-' . gmdate( 'Y-m-d' );
	if ( 'csv' === $format ) {
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $nom . '.csv' );
		$f = fopen( 'php://output', 'w' );
		fwrite( $f, "\xEF\xBB\xBF" );
		fputcsv( $f, array( 'liste', 'type', 'valeur', 'mode', 'canaux', 'action', 'note', 'actif', 'expire' ), ';' );
		foreach ( $rows as $r ) { fputcsv( $f, $r, ';' ); }
		fclose( $f ); // phpcs:ignore
		exit;
	}
	if ( 'txt' === $format ) {
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $nom . '.txt' );
		foreach ( $rows as $r ) { if ( 'bloc' === $r['liste'] ) { echo $r['valeur'] . "\n"; } } // phpcs:ignore
		exit;
	}
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=' . $nom . '.json' );
	echo wp_json_encode( array( 'mcie_mailblock' => MCIEMB_VERSION, 'date' => gmdate( 'c' ), 'regles' => $rows ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore
	exit;
}

/** Import JSON (export de l'extension), CSV (mêmes colonnes) ou texte (une valeur par ligne) */
function mciemb_import( $txt, $remplacer = false ) {
	global $wpdb;
	$txt  = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $txt );
	$rows = array();
	$j    = json_decode( $txt, true );
	if ( is_array( $j ) ) {
		$rows = isset( $j['regles'] ) ? (array) $j['regles'] : $j;
	} elseif ( preg_match( '/^liste;type;valeur/m', $txt ) ) {
		$lines = preg_split( '/\r\n|\n|\r/', trim( $txt ) );
		$head  = str_getcsv( array_shift( $lines ), ';' );
		foreach ( $lines as $l ) { if ( '' !== trim( $l ) ) { $rows[] = array_combine( $head, array_pad( str_getcsv( $l, ';' ), count( $head ), '' ) ); } }
	} else {
		foreach ( preg_split( '/\r\n|\n|\r/', $txt ) as $l ) {
			$l = trim( $l );
			if ( '' === $l || '#' === $l[0] ) { continue; }
			$rows[] = array( 'type' => mciemb_deviner_type( $l ), 'valeur' => $l, 'note' => 'Import' );
		}
	}
	if ( $remplacer ) { $wpdb->query( 'DELETE FROM ' . mciemb_table( 'regles' ) . " WHERE origine <> 'auto'" ); } // phpcs:ignore
	$ok = 0; $err = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) { continue; }
		$r['expire'] = ! empty( $r['expire'] ) ? $r['expire'] : null;
		$r['origine'] = 'import';
		$x = mciemb_regle_ajouter( array_intersect_key( $r, array_flip( array( 'liste', 'type', 'valeur', 'mode', 'canaux', 'action', 'note', 'actif', 'expire', 'origine' ) ) ) );
		if ( is_wp_error( $x ) ) { $err[] = ( $r['valeur'] ?? '?' ) . ' : ' . $x->get_error_message(); } else { $ok++; }
	}
	return array( $ok, $err );
}

function mciemb_export_journal() {
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT id, date, canal, action, raison, regle_id, ip, email, nom, sujet, extrait, url, ua FROM ' . mciemb_table( 'journal' ) . ' ORDER BY id DESC LIMIT 50000', ARRAY_A ); // phpcs:ignore
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=mcie-mailblock-journal-' . gmdate( 'Y-m-d' ) . '.csv' );
	$f = fopen( 'php://output', 'w' );
	fwrite( $f, "\xEF\xBB\xBF" );
	fputcsv( $f, array( 'id', 'date (UTC)', 'canal', 'action', 'raison', 'règle', 'ip', 'email', 'nom', 'sujet', 'extrait', 'url', 'navigateur' ), ';' );
	foreach ( $rows as $r ) { fputcsv( $f, $r, ';' ); }
	fclose( $f ); // phpcs:ignore
	exit;
}

/* ------------------------------------------------------------------ */
/* Widget du tableau de bord                                            */
/* ------------------------------------------------------------------ */
add_action( 'wp_dashboard_setup', function () {
	if ( ! mciemb_opt( 'widget' ) || ! current_user_can( mciemb_cap() ) ) { return; }
	wp_add_dashboard_widget( 'mciemb_widget', 'Blocage des e-mails', function () {
		$s = mciemb_stats();
		echo '<div class="mciemb-w"><p><b>' . (int) $s['j1'] . '</b> envoi(s) bloqué(s) en 24 h · <b>' . (int) $s['j7'] . '</b> en 7 jours · <b>' . (int) $s['regles'] . '</b> règle(s) active(s)</p>';
		if ( $s['top_ip'] ) { echo '<p>IP la plus bloquée (7 j) : <code>' . esc_html( $s['top_ip'][0]['v'] ) . '</code> (' . (int) $s['top_ip'][0]['n'] . ')</p>'; }
		echo '<p><a class="button" href="' . esc_url( mciemb_url( array( 'onglet' => 'journal' ) ) ) . '">Journal</a> <a class="button" href="' . esc_url( mciemb_url( array( 'onglet' => 'regles' ) ) ) . '">Règles</a></p></div>';
	} );
} );

/** Statistiques (5 minutes en cache) */
function mciemb_stats() {
	$s = get_transient( 'mciemb_stats' );
	if ( is_array( $s ) ) { return $s; }
	global $wpdb;
	$j   = mciemb_table( 'journal' );
	$bl  = "action IN ('bloquer','silencieux','spam')";
	$d   = function ( $n ) { return gmdate( 'Y-m-d H:i:s', time() - $n * DAY_IN_SECONDS ); };
	$s   = array(
		'j1'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $j WHERE $bl AND date > %s", $d( 1 ) ) ), // phpcs:ignore
		'j7'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $j WHERE $bl AND date > %s", $d( 7 ) ) ), // phpcs:ignore
		'j30'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $j WHERE $bl AND date > %s", $d( 30 ) ) ), // phpcs:ignore
		'test'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $j WHERE action = 'test' AND date > %s", $d( 7 ) ) ), // phpcs:ignore
		'regles' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mciemb_table( 'regles' ) . " WHERE actif = 1 AND liste = 'bloc' AND ( expire IS NULL OR expire > %s )", current_time( 'mysql', true ) ) ), // phpcs:ignore
		'auto'   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mciemb_table( 'regles' ) . " WHERE actif = 1 AND origine IN ('auto','limite') AND ( expire IS NULL OR expire > %s )", current_time( 'mysql', true ) ) ), // phpcs:ignore
		'canaux' => $wpdb->get_results( $wpdb->prepare( "SELECT canal v, COUNT(*) n FROM $j WHERE $bl AND date > %s GROUP BY canal ORDER BY n DESC", $d( 30 ) ), ARRAY_A ), // phpcs:ignore
		'raisons'=> $wpdb->get_results( $wpdb->prepare( "SELECT raison v, COUNT(*) n FROM $j WHERE $bl AND date > %s GROUP BY raison ORDER BY n DESC", $d( 30 ) ), ARRAY_A ), // phpcs:ignore
		'top_ip' => $wpdb->get_results( $wpdb->prepare( "SELECT ip v, COUNT(*) n FROM $j WHERE $bl AND date > %s AND ip <> '' GROUP BY ip ORDER BY n DESC LIMIT 10", $d( 7 ) ), ARRAY_A ), // phpcs:ignore
		'top_em' => $wpdb->get_results( $wpdb->prepare( "SELECT email v, COUNT(*) n FROM $j WHERE $bl AND date > %s AND email <> '' GROUP BY email ORDER BY n DESC LIMIT 10", $d( 30 ) ), ARRAY_A ), // phpcs:ignore
		'top_nm' => $wpdb->get_results( $wpdb->prepare( "SELECT nom v, COUNT(*) n FROM $j WHERE $bl AND date > %s AND nom <> '' GROUP BY nom ORDER BY n DESC LIMIT 10", $d( 30 ) ), ARRAY_A ), // phpcs:ignore
		'jours'  => $wpdb->get_results( $wpdb->prepare( "SELECT DATE(date) v, COUNT(*) n FROM $j WHERE $bl AND date > %s GROUP BY DATE(date) ORDER BY v", $d( 30 ) ), ARRAY_A ), // phpcs:ignore
	);
	set_transient( 'mciemb_stats', $s, 5 * MINUTE_IN_SECONDS );
	return $s;
}

<?php
/**
 * MCIE Assistance – pièces jointes des tickets.
 *
 * - Ajout : création d'une demande (site, Espace technicien), réponse (site, Espace technicien, wp-admin).
 * - Jusqu'à 5 fichiers par envoi, 10 Mo chacun ; images, PDF, textes, journaux, documents bureautiques, archives ZIP.
 * - Stockage privé : wp-content/uploads/mciea-pj/<ticket>/<nom aléatoire>, dossier interdit en accès direct.
 *   Téléchargement par le site seulement, avec les mêmes droits que le ticket (demandeur, lien personnel, techniciens).
 * - Pièce jointe d'une note interne : visible des seuls techniciens.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const MCIEA_PJ_MAX    = 5;
const MCIEA_PJ_TAILLE = 10485760; /* 10 Mo */

function mciea_pj_types() {
	return (array) apply_filters( 'mciea_pj_types', array(
		'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
		'pdf' => 'application/pdf', 'txt|log' => 'text/plain', 'csv' => 'text/csv',
		'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'odt' => 'application/vnd.oasis.opendocument.text', 'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
		'zip' => 'application/zip',
	) );
}
function mciea_pj_extensions() { return str_replace( '|', ', ', implode( ', ', array_keys( mciea_pj_types() ) ) ); }

/** Dossier privé (créé et protégé au besoin) */
function mciea_pj_dir( $ticket = 0 ) {
	$u    = wp_upload_dir( null, false );
	$base = trailingslashit( $u['basedir'] ) . 'mciea-pj';
	if ( ! is_dir( $base ) ) { wp_mkdir_p( $base ); }
	if ( ! file_exists( $base . '/.htaccess' ) ) { @file_put_contents( $base . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); } // phpcs:ignore
	if ( ! file_exists( $base . '/index.php' ) ) { @file_put_contents( $base . '/index.php', "<?php // Silence.\n" ); } // phpcs:ignore
	if ( ! $ticket ) { return $base; }
	$d = $base . '/' . (int) $ticket;
	if ( ! is_dir( $d ) ) { wp_mkdir_p( $d ); @file_put_contents( $d . '/index.php', "<?php // Silence.\n" ); } // phpcs:ignore
	return $d;
}

/** Pièces jointes d'un ticket (sans celles des notes internes si $internes = false) */
function mciea_pj( $ticket, $internes = false ) {
	$out = array();
	foreach ( (array) get_post_meta( $ticket, '_mciea_pj', false ) as $p ) {
		if ( ! is_array( $p ) || ( ! empty( $p['interne'] ) && ! $internes ) ) { continue; }
		$out[] = $p;
	}
	return $out;
}

/**
 * Enregistre les fichiers envoyés dans le champ $champ (multiple) pour le ticket.
 * Retourne array( noms enregistrés[], erreurs[] ).
 */
function mciea_pj_enregistrer( $ticket, $champ = 'mciea_pj', $interne = false, $uid = 0 ) {
	if ( empty( $_FILES[ $champ ] ) || ! is_array( $_FILES[ $champ ]['name'] ?? null ) ) { return array( array(), array() ); } // phpcs:ignore
	$f    = $_FILES[ $champ ]; // phpcs:ignore
	$ok   = array();
	$errs = array();
	$uid  = $uid ? $uid : get_current_user_id();
	$n    = 0;
	foreach ( $f['name'] as $i => $nom ) {
		if ( '' === (string) $nom || UPLOAD_ERR_NO_FILE === (int) $f['error'][ $i ] ) { continue; }
		$nom = sanitize_file_name( wp_unslash( $nom ) );
		if ( ++$n > MCIEA_PJ_MAX ) { $errs[] = $nom . ' : ' . MCIEA_PJ_MAX . ' fichiers au plus par envoi'; continue; }
		if ( UPLOAD_ERR_OK !== (int) $f['error'][ $i ] ) { $errs[] = $nom . ' : envoi interrompu ou fichier trop lourd'; continue; }
		if ( (int) $f['size'][ $i ] > MCIEA_PJ_TAILLE ) { $errs[] = $nom . ' : plus de 10 Mo'; continue; }
		$tmp = $f['tmp_name'][ $i ];
		if ( ! is_uploaded_file( $tmp ) ) { $errs[] = $nom . ' : fichier refusé'; continue; }
		$chk = wp_check_filetype_and_ext( $tmp, $nom, mciea_pj_types() );
		if ( empty( $chk['ext'] ) || empty( $chk['type'] ) ) { $errs[] = $nom . ' : type de fichier non autorisé (' . mciea_pj_extensions() . ')'; continue; }
		$cle = wp_generate_password( 32, false, false );
		$dst = mciea_pj_dir( $ticket ) . '/' . $cle . '.' . $chk['ext'];
		if ( ! @move_uploaded_file( $tmp, $dst ) ) { $errs[] = $nom . ' : enregistrement impossible'; continue; } // phpcs:ignore
		@chmod( $dst, 0640 ); // phpcs:ignore
		$u = get_userdata( $uid );
		add_post_meta( $ticket, '_mciea_pj', array(
			'id'      => $cle,
			'nom'     => $nom,
			'fichier' => basename( $dst ),
			'taille'  => (int) $f['size'][ $i ],
			'type'    => $chk['type'],
			'date'    => time(),
			'user'    => (int) $uid,
			'par'     => $u ? $u->display_name : (string) mciea_get( $ticket, 'nom' ),
			'interne' => $interne ? 1 : 0,
		) );
		$ok[] = $nom;
	}
	if ( $ok ) {
		mciea_add_message( $ticket, ( 1 === count( $ok ) ? 'Pièce jointe ajoutée : ' : 'Pièces jointes ajoutées : ' ) . implode( ', ', $ok ), 'systeme', $interne, $uid );
		update_post_meta( $ticket, '_mciea_maj', time() );
	}
	if ( $errs ) { set_transient( 'mciea_pj_err_' . ( $uid ? $uid : md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) ), $errs, 10 * MINUTE_IN_SECONDS ); } // phpcs:ignore
	return array( $ok, $errs );
}

/** Adresse de téléchargement (mêmes droits que le ticket) */
function mciea_pj_url( $ticket, $pj, $cle = '' ) {
	$a = array( 'mciea_pj' => $pj['id'], 'ticket' => (int) $ticket );
	if ( '' !== $cle ) { $a['cle'] = $cle; }
	return add_query_arg( $a, home_url( '/' ) );
}

function mciea_pj_taille( $o ) { return $o >= 1048576 ? number_format_i18n( $o / 1048576, 1 ) . ' Mo' : max( 1, (int) round( $o / 1024 ) ) . ' Ko'; }

/* Téléchargement */
add_action( 'template_redirect', function () {
	if ( empty( $_GET['mciea_pj'] ) || empty( $_GET['ticket'] ) ) { return; } // phpcs:ignore
	$id  = absint( $_GET['ticket'] ); // phpcs:ignore
	$pid = preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_GET['mciea_pj'] ) ); // phpcs:ignore
	$cle = isset( $_GET['cle'] ) ? sanitize_text_field( wp_unslash( $_GET['cle'] ) ) : ''; // phpcs:ignore
	if ( ! mciea_can_view( $id, $cle ) ) { status_header( 403 ); wp_die( 'Accès refusé à cette pièce jointe.', 'Accès refusé', array( 'response' => 403 ) ); }
	foreach ( mciea_pj( $id, mciea_is_tech() ) as $p ) {
		if ( ! hash_equals( (string) $p['id'], $pid ) ) { continue; }
		$path = mciea_pj_dir( $id ) . '/' . basename( $p['fichier'] );
		if ( ! is_file( $path ) ) { break; }
		$inline = 0 === strpos( $p['type'], 'image/' ) || 'application/pdf' === $p['type'];
		nocache_headers();
		header( 'Content-Type: ' . $p['type'] );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . "; filename*=UTF-8''" . rawurlencode( $p['nom'] ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox" );
		while ( ob_get_level() ) { ob_end_clean(); }
		readfile( $path ); // phpcs:ignore
		exit;
	}
	status_header( 404 ); wp_die( 'Pièce jointe introuvable.', 'Introuvable', array( 'response' => 404 ) );
}, 1 );

/* Ticket supprimé définitivement : fichiers supprimés */
add_action( 'before_delete_post', function ( $id ) {
	if ( MCIEA_CPT !== get_post_type( $id ) ) { return; }
	$d = mciea_pj_dir() . '/' . (int) $id;
	if ( is_dir( $d ) ) { foreach ( (array) glob( $d . '/*' ) as $f ) { @unlink( $f ); } @rmdir( $d ); } // phpcs:ignore
} );

/* ------------------------------------------------------------------ */
/* Affichage                                                           */
/* ------------------------------------------------------------------ */
/** Champ d'envoi (formulaires) */
function mciea_pj_champ( $classe = '' ) {
	return '<div class="mciea-pj-champ ' . esc_attr( $classe ) . '"><label><span class="mciea-pj-lab">📎 Pièces jointes <small>(facultatif — ' . MCIEA_PJ_MAX . ' fichiers, 10 Mo chacun : captures, PDF, journaux, documents…)</small></span>'
		. '<input type="file" name="mciea_pj[]" multiple accept=".' . esc_attr( str_replace( array( ', ', '|' ), ',.', mciea_pj_extensions() ) ) . '"></label>'
		. '<span class="mciea-small mciea-muted">Ne joignez jamais de fichier contenant un mot de passe.</span></div>';
}

/** Liste des pièces jointes d'un ticket */
function mciea_pj_liste( $ticket, $tech = false, $cle = '' ) {
	$l = mciea_pj( $ticket, $tech );
	if ( ! $l ) { return ''; }
	$h = '<div class="mciea-box mciea-pj-liste"><h3>📎 Pièces jointes (' . count( $l ) . ')</h3><ul>';
	foreach ( $l as $p ) {
		$img = 0 === strpos( $p['type'], 'image/' );
		$h  .= '<li' . ( ! empty( $p['interne'] ) ? ' class="is-interne"' : '' ) . '><a href="' . esc_url( mciea_pj_url( $ticket, $p, $cle ) ) . '" target="_blank" rel="noopener">'
			. ( $img ? '<img src="' . esc_url( mciea_pj_url( $ticket, $p, $cle ) ) . '" alt="" loading="lazy">' : '<span class="mciea-pj-ico">' . esc_html( strtoupper( pathinfo( $p['nom'], PATHINFO_EXTENSION ) ) ) . '</span>' )
			. '<span><b>' . esc_html( $p['nom'] ) . '</b><small>' . esc_html( mciea_pj_taille( (int) $p['taille'] ) . ' · ' . $p['par'] . ' · ' . wp_date( 'd/m/Y H:i', (int) $p['date'] ) . ( ! empty( $p['interne'] ) ? ' · note interne' : '' ) ) . '</small></span></a></li>';
	}
	return $h . '</ul></div>';
}

/** Erreurs du dernier envoi */
function mciea_pj_erreurs() {
	$k = 'mciea_pj_err_' . ( get_current_user_id() ? get_current_user_id() : md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) ); // phpcs:ignore
	$e = get_transient( $k );
	if ( ! $e ) { return ''; }
	delete_transient( $k );
	return '<div class="mciea-box mciea-err" role="alert"><b>Certaines pièces jointes n\'ont pas été ajoutées :</b><ul>' . implode( '', array_map( function ( $x ) { return '<li>' . esc_html( $x ) . '</li>'; }, (array) $e ) ) . '</ul></div>';
}

/* wp-admin : formulaire du ticket en multipart, champ et liste dans « Échanges » */
add_action( 'post_edit_form_tag', function ( $post ) {
	if ( $post && MCIEA_CPT === $post->post_type ) { echo ' enctype="multipart/form-data"'; }
} );
add_action( 'save_post_' . MCIEA_CPT, function ( $id ) {
	if ( ! current_user_can( 'edit_post', $id ) || ! mciea_is_tech() || wp_is_post_revision( $id ) ) { return; }
	if ( ! empty( $_FILES['mciea_pj'] ) ) { mciea_pj_enregistrer( $id, 'mciea_pj', ! empty( $_POST['mciea_interne'] ) ); } // phpcs:ignore
}, 20 );

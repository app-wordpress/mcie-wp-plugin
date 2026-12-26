<?php
/**
 * 1.6.0 — Fichier Excel de prospection : écoles d'informatique (Bac+1 à Bac+5) et grandes entreprises / ETI de France.
 *
 * « Préparer le fichier » lance une tâche de fond (WP-Cron, 30 appels par minute au répertoire national SIRENE,
 * recherche-entreprises.api.gouv.fr) :
 *  - écoles et centres de formation (NAF 85.32Z, 85.41Z, 85.42Z, 85.59A, 85.59B) dont le nom correspond à
 *    l'informatique (informatique, numérique, digital, cybersécurité, réseaux, développement, data, IA, web,
 *    ingénieurs…), toute la France ;
 *  - toutes les grandes entreprises (GE) et entreprises de taille intermédiaire (ETI) actives, tous secteurs.
 * Les résultats vont dans l'annuaire de prospection (sans doublon, par SIREN). « Télécharger le fichier Excel »
 * fabrique le classeur à partir de l'annuaire et des listes d'établissements fournies avec l'extension
 * (BTS SIO de l'ONISEP / Annuaire de l'éducation, adresses officielles quand elles sont connues).
 * Le répertoire national ne publie aucune adresse e-mail : la colonne E-mail des entreprises est à compléter.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Mots-clés des écoles d'informatique */
function mciepr_fic_mots() {
	return (array) apply_filters( 'mciepr_fic_mots', array( 'informatique', 'numerique', 'digital', 'cybersecurite', 'cyber', 'reseaux', 'developpement', 'developpeur', 'data', 'intelligence artificielle', 'web', 'ingenieurs', 'ingenieur', 'technologie', 'logiciel', 'code', 'systemes', 'epitech', 'epita', 'esiea', 'efrei', 'supinfo', 'ynov', 'esgi', 'iut' ) );
}

function mciepr_fic_job( $set = null ) {
	if ( null !== $set ) { update_option( 'mciepr_fic_job', $set, false ); return $set; }
	return (array) get_option( 'mciepr_fic_job', array() );
}

function mciepr_fic_demarrer() {
	$file = array();
	foreach ( mciepr_fic_mots() as $m ) { $file[] = array( 'k' => 'ecole', 'q' => $m, 'page' => 1 ); }
	$file[] = array( 'k' => 'GE', 'q' => '', 'page' => 1 );
	/* ETI : plus de 6 000 ; découpées par section d'activité pour rester sous la limite de 10 000 résultats */
	foreach ( array_keys( mciepr_ann_sections() ) as $sec ) { $file[] = array( 'k' => 'ETI', 'q' => '', 'sec' => $sec, 'page' => 1 ); }
	mciepr_fic_job( array( 'etat' => 'en_cours', 'debut' => time(), 'fin' => 0, 'file' => $file, 'total' => count( $file ), 'ecoles' => 0, 'entreprises' => 0, 'erreurs' => array() ) );
	wp_clear_scheduled_hook( 'mciepr_fic_lot' );
	wp_schedule_single_event( time() + 5, 'mciepr_fic_lot' );
	spawn_cron();
}

add_action( 'mciepr_fic_lot', function () {
	$j = mciepr_fic_job();
	if ( 'en_cours' !== ( $j['etat'] ?? '' ) || get_transient( 'mciepr_fic_verrou' ) ) { return; }
	set_transient( 'mciepr_fic_verrou', 1, 5 * MINUTE_IN_SECONDS );
	@set_time_limit( 240 ); // phpcs:ignore
	global $wpdb;
	$t = mciepr_t( 'annuaire' );
	$appels = 0;
	while ( $j['file'] && $appels < 30 ) {
		$x    = $j['file'][0];
		$args = array( 'page' => $x['page'], 'per_page' => 25 );
		if ( 'ecole' === $x['k'] ) { $args['q'] = $x['q']; $args['activite_principale'] = implode( ',', mciepr_ann_naf_ecoles() ); }
		else { $args['categorie_entreprise'] = $x['k']; if ( ! empty( $x['sec'] ) ) { $args['section_activite_principale'] = $x['sec']; } }
		$r = mciepr_ann_api( $args );
		$appels++;
		usleep( 160000 );
		if ( is_wp_error( $r ) ) {
			$j['erreurs'][] = $x['k'] . ' ' . ( $x['q'] ?? '' ) . ( $x['sec'] ?? '' ) . ' p.' . $x['page'] . ' : ' . $r->get_error_message();
			$j['erreurs'] = array_slice( $j['erreurs'], -20 );
			break;
		}
		foreach ( $r['items'] as $it ) {
			if ( '' === $it['siren'] ) { continue; }
			$row = $it;
			if ( 'ecole' === $x['k'] ) { $row['genre'] = 'ecole'; $row['theme'] = 'informatique'; $j['ecoles']++; }
			else { $row['genre'] = 'entreprise'; $row['categorie'] = $x['k']; $j['entreprises']++; }
			$ex = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE siren = %s", $it['siren'] ) ); // phpcs:ignore
			if ( $ex ) { unset( $row['email'], $row['telephone'] ); $wpdb->update( $t, $row, array( 'id' => $ex ) ); } // phpcs:ignore
			else { $row['importe'] = current_time( 'mysql' ); $wpdb->insert( $t, $row ); } // phpcs:ignore
		}
		if ( (int) $x['page'] >= min( (int) $r['pages'], 400 ) || ! $r['items'] ) { array_shift( $j['file'] ); } else { $j['file'][0]['page'] = (int) $x['page'] + 1; }
	}
	if ( ! $j['file'] ) { $j['etat'] = 'termine'; $j['fin'] = time(); }
	mciepr_fic_job( $j );
	delete_transient( 'mciepr_fic_verrou' );
	if ( 'en_cours' === $j['etat'] ) { wp_schedule_single_event( time() + 60, 'mciepr_fic_lot' ); }
} );

/* ------------------------------------------------------------------ */
/* Construction du classeur                                            */
/* ------------------------------------------------------------------ */
function mciepr_fic_norm( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( (string) $s ) ) ) ); }

/** Niveaux probables (Bac+1 à Bac+5) d'après le nom et les formations */
function mciepr_fic_niveaux( $texte ) {
	$t = mciepr_fic_norm( $texte );
	$n = array();
	if ( preg_match( '/\b(bts|sio|lycee|ciel|bac 2)\b/', $t ) ) { $n[] = 'Bac+1 et Bac+2'; }
	if ( preg_match( '/\b(bachelor|licence|but|iut|bac 3|administrateur systemes)\b/', $t ) ) { $n[] = 'Bac+3'; }
	if ( preg_match( '/\b(master|mastere|msc|ingenieur|ingenieurs|expert|bac 5|universite|epitech|epita|efrei|esiea|supinfo|ynov|esgi|42)\b/', $t ) ) { $n[] = 'Bac+4 et Bac+5'; }
	return $n ? implode( ', ', $n ) : 'À vérifier';
}

/** Section d'activité (A à U) d'un code NAF */
function mciepr_fic_section( $naf ) {
	$d = (int) substr( preg_replace( '/\D/', '', (string) $naf ), 0, 2 );
	if ( ! $d ) { return ''; }
	foreach ( array( 'A' => 3, 'B' => 9, 'C' => 33, 'D' => 35, 'E' => 39, 'F' => 43, 'G' => 47, 'H' => 53, 'I' => 56, 'J' => 63, 'K' => 66, 'L' => 68, 'M' => 75, 'N' => 82, 'O' => 84, 'P' => 85, 'Q' => 88, 'R' => 93, 'S' => 96, 'T' => 98, 'U' => 99 ) as $s => $max ) {
		if ( $d <= $max ) { return $s . ' — ' . ( mciepr_ann_sections()[ $s ] ?? '' ); }
	}
	return '';
}

function mciepr_fic_effectif( $code ) {
	$l = array( '00' => '0 salarié', '01' => '1 ou 2', '02' => '3 à 5', '03' => '6 à 9', '11' => '10 à 19', '12' => '20 à 49', '21' => '50 à 99', '22' => '100 à 199', '31' => '200 à 249', '32' => '250 à 499', '41' => '500 à 999', '42' => '1 000 à 1 999', '51' => '2 000 à 4 999', '52' => '5 000 à 9 999', '53' => '10 000 et plus' );
	return $l[ (string) $code ] ?? '';
}

function mciepr_fic_csv( $f ) {
	$p = MCIEPR_DIR . 'data/' . $f;
	if ( ! is_readable( $p ) ) { return array(); }
	$h = fopen( $p, 'r' ); // phpcs:ignore
	$out = array(); $tete = null;
	while ( false !== ( $l = fgetcsv( $h, 0, ';' ) ) ) {
		if ( null === $tete ) { $l[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $l[0] ); $tete = $l; continue; }
		if ( count( $l ) === count( $tete ) ) { $out[] = array_combine( $tete, $l ); }
	}
	fclose( $h ); // phpcs:ignore
	return $out;
}

/** Feuilles du classeur */
function mciepr_fic_feuilles() {
	global $wpdb;
	$t = mciepr_t( 'annuaire' );
	/* 1. Écoles : listes de l'extension (adresses officielles), puis répertoire national */
	$ec = array(); $cle = function ( $nom, $cp ) { return mciepr_fic_norm( $nom ) . '|' . substr( preg_replace( '/\D/', '', (string) $cp ), 0, 2 ); };
	foreach ( mciepr_fic_csv( 'etablissements-informatique.csv' ) as $r ) {
		$notes = (string) ( $r['Notes'] ?? '' );
		preg_match( '/UAI\s+([0-9A-Z]{8})/', $notes, $u ); preg_match( '#(https?://\S+)#', $notes, $w ); preg_match( '/Formations\s*:\s*([^·]+)/u', $notes, $fo );
		$ec[ $cle( $r['Organisation'], $r['Code postal'] ) ] = array( $r['Organisation'], mciepr_fic_niveaux( $r['Organisation'] . ' ' . ( $fo[1] ?? '' ) . ' bts' ), trim( $fo[1] ?? 'BTS SIO' ), $r['Secteur'], $r['Ville'], $r['Code postal'], trim( $r['Téléphone'] ), $w[1] ?? '', $r['E-mail'], $u[1] ?? '', '', '', 'ONISEP + Annuaire de l\'éducation' );
	}
	foreach ( mciepr_fic_csv( 'etablissements-a-completer.csv' ) as $r ) {
		$k = $cle( $r['Organisation'], $r['Code postal'] );
		if ( isset( $ec[ $k ] ) ) { continue; }
		$ec[ $k ] = array( $r['Organisation'], mciepr_fic_niveaux( $r['Organisation'] . ' ' . $r['Formations'] ), $r['Formations'], 'Enseignement ' . $r['Statut'] . ' · académie de ' . $r['Académie'], $r['Ville'], $r['Code postal'], $r['Téléphone'], $r['Site web'], $r['E-mail (à compléter)'], $r['UAI'], '', '', 'ONISEP + Annuaire de l\'éducation' );
	}
	if ( function_exists( 'mcie_etablissements_sio' ) ) { /* établissements BTS SIO de l'inscription de l'intranet */
		foreach ( mcie_etablissements_sio() as $e ) {
			if ( ! preg_match( '/^(.*)\s+\((.*)\s+-\s+(\d[0-9AB]?)\)\s*$/u', $e, $m ) ) { continue; }
			$k = mciepr_fic_norm( $m[1] ) . '|' . substr( $m[3], 0, 2 );
			if ( isset( $ec[ $k ] ) ) { continue; }
			$ec[ $k ] = array( $m[1], 'Bac+1 et Bac+2', 'BTS SIO', '', $m[2], $m[3], '', '', '', '', '', '', 'Liste BTS SIO de l\'intranet' );
		}
	}
	foreach ( (array) $wpdb->get_results( "SELECT * FROM $t WHERE genre = 'ecole' AND theme = 'informatique' ORDER BY dep, ville, nom" ) as $o ) { // phpcs:ignore
		$k = $cle( $o->nom, $o->code_postal );
		if ( isset( $ec[ $k ] ) ) { $ec[ $k ][10] = $o->siren; $ec[ $k ][11] = $o->naf; continue; }
		$ec[ $k ] = array( $o->nom, mciepr_fic_niveaux( $o->nom ), '', 'NAF ' . $o->naf, $o->ville, $o->code_postal, $o->telephone, '', $o->email, '', $o->siren, $o->naf, 'Répertoire national SIRENE' );
	}
	uasort( $ec, function ( $a, $b ) { return strcmp( $a[5] . $a[4] . $a[0], $b[5] . $b[4] . $b[0] ); } );
	$f1 = array( array( 'Organisation', 'Niveaux (probables)', 'Formations', 'Statut / secteur', 'Ville', 'Code postal', 'Téléphone', 'Site web', 'E-mail', 'UAI', 'SIREN', 'NAF', 'Source' ) );
	foreach ( $ec as $r ) { $f1[] = $r; }

	/* 2. Grandes entreprises et ETI */
	$f2 = array( array( 'Entreprise', 'Catégorie', 'Secteur', 'NAF', 'Effectif', 'Adresse du siège', 'Code postal', 'Ville', 'Département', 'Dirigeant', 'E-mail (à compléter)', 'Téléphone', 'SIREN', 'SIRET (siège)' ) );
	foreach ( (array) $wpdb->get_results( "SELECT * FROM $t WHERE genre = 'entreprise' AND categorie IN ('GE','ETI') ORDER BY FIELD(categorie,'GE','ETI'), nom" ) as $o ) { // phpcs:ignore
		$f2[] = array( $o->nom, 'GE' === $o->categorie ? 'Grande entreprise' : 'ETI', mciepr_fic_section( $o->naf ), $o->naf, mciepr_fic_effectif( $o->effectif ), $o->adresse, $o->code_postal, $o->ville, $o->dep, $o->dirigeant, $o->email, $o->telephone, $o->siren, $o->siret );
	}

	/* 3. Mode d'emploi */
	$j  = mciepr_fic_job();
	$f3 = array(
		array( 'Fichier de prospection INFRAMCIE', '' ),
		array( 'Créé le', wp_date( 'd/m/Y H:i' ) ),
		array( 'Écoles d\'informatique', ( count( $f1 ) - 1 ) . ' établissements (Bac+1 à Bac+5). Niveaux déduits du nom et des formations : à vérifier.' ),
		array( 'Grandes entreprises et ETI', ( count( $f2 ) - 1 ) . ' entreprises actives, tous secteurs (catégories INSEE : GE = 5 000 salariés et plus ou très gros chiffre d\'affaires ; ETI = 250 à 4 999 salariés).' ),
		array( 'Préparation', ! empty( $j['fin'] ) ? 'Répertoire national interrogé le ' . wp_date( 'd/m/Y H:i', (int) $j['fin'] ) : 'Répertoire national pas encore interrogé : cliquez sur « Préparer le fichier » dans MCIE Prospection › Annuaire France.' ),
		array( 'Sources', 'Répertoire national des entreprises (SIRENE, INSEE, via recherche-entreprises.api.gouv.fr) ; ONISEP et Annuaire de l\'éducation (adresses officielles des établissements).' ),
		array( 'Adresses e-mail', 'Le répertoire national n\'en publie pas : complétez la colonne E-mail, puis importez le fichier dans MCIE Prospection › Importer / Exporter.' ),
		array( 'RGPD', 'Prospection B2B : base légale « intérêt légitime ». Chaque e-mail doit proposer la désinscription ; respectez la liste d\'opposition.' ),
	);
	return array( 'Écoles informatique' => $f1, 'Grandes entreprises et ETI' => $f2, 'Mode d\'emploi' => $f3 );
}

/* ------------------------------------------------------------------ */
/* Actions et panneau                                                  */
/* ------------------------------------------------------------------ */
add_action( 'admin_post_mciepr', function () {
	$do = sanitize_key( mciepr_post( 'do' ) );
	if ( ! in_array( $do, array( 'fic_preparer', 'fic_arreter', 'fic_telecharger' ), true ) ) { return; }
	if ( ! mciepr_autorise() ) { wp_die( 'Accès refusé', 'Accès refusé', array( 'response' => 403 ) ); }
	check_admin_referer( 'mciepr' );
	if ( 'fic_preparer' === $do ) { mciepr_fic_demarrer(); mciepr_flash( 'success', 'Préparation lancée en arrière-plan (environ 10 à 15 minutes). Cette page affiche l\'avancement ; le fichier se télécharge ensuite.' ); }
	if ( 'fic_arreter' === $do ) { $j = mciepr_fic_job(); $j['etat'] = 'arrete'; $j['fin'] = time(); mciepr_fic_job( $j ); wp_clear_scheduled_hook( 'mciepr_fic_lot' ); mciepr_flash( 'success', 'Préparation arrêtée.' ); }
	if ( 'fic_telecharger' === $do ) {
		@set_time_limit( 180 ); // phpcs:ignore
		mciepr_xlsx_telecharger( 'prospection-ecoles-informatique-et-entreprises-' . wp_date( 'Y-m-d' ) . '.xlsx', mciepr_fic_feuilles(), array(
			'Écoles informatique'        => array( 44, 20, 34, 34, 20, 10, 15, 34, 32, 11, 11, 8, 26 ),
			'Grandes entreprises et ETI' => array( 44, 17, 40, 8, 16, 44, 10, 22, 10, 32, 30, 15, 11, 16 ),
			'Mode d\'emploi'             => array( 26, 120 ),
		) );
	}
	wp_safe_redirect( mciepr_admin_url( 'annuaire' ) );
	exit;
}, 3 );

/** Panneau affiché en tête de l'onglet Annuaire France */
function mciepr_fic_panneau() {
	$j = mciepr_fic_job();
	echo '<div class="panneau" style="margin-bottom:14px"><h2>Fichier Excel de prospection</h2><p>Écoles d\'informatique du Bac+1 au Bac+5 et grandes entreprises / ETI de France (tous secteurs), dans un seul classeur Excel.</p>';
	if ( $j ) {
		$fait = (int) $j['total'] - count( (array) $j['file'] );
		$pct  = $j['total'] ? (int) round( 100 * $fait / $j['total'] ) : 0;
		echo '<p><b>' . esc_html( array( 'en_cours' => 'Préparation en cours', 'termine' => 'Prêt', 'arrete' => 'Arrêté' )[ $j['etat'] ] ?? $j['etat'] ) . '</b> · ' . number_format_i18n( (int) $j['ecoles'] ) . ' écoles et ' . number_format_i18n( (int) $j['entreprises'] ) . ' entreprises lues · ' . (int) $pct . ' %</p><div class="barre"><i style="width:' . (int) $pct . '%"></i></div>';
		if ( $j['erreurs'] ) { echo '<details><summary>Erreurs récentes (' . count( $j['erreurs'] ) . ')</summary><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $j['erreurs'] ) ) . '</li></ul></details>'; }
		if ( 'en_cours' === $j['etat'] ) { echo '<script>setTimeout(function(){location.reload();},30000);</script>'; }
	}
	echo '<p class="boutons">';
	if ( 'en_cours' !== ( $j['etat'] ?? '' ) ) { echo mciepr_form( 'fic_preparer' ) . '<button class="button button-primary">' . ( $j ? 'Mettre à jour depuis le répertoire national' : 'Préparer le fichier' ) . '</button></form> '; } // phpcs:ignore
	else { echo mciepr_form( 'fic_arreter' ) . '<button class="button">Arrêter</button></form> '; } // phpcs:ignore
	echo mciepr_form( 'fic_telecharger' ) . '<button class="button' . ( 'termine' === ( $j['etat'] ?? '' ) ? ' button-primary' : '' ) . '">Télécharger le fichier Excel</button></form></p>'; // phpcs:ignore
	echo '<p class="description">Le répertoire national ne publie pas d\'adresse e-mail : seules les écoles des listes officielles en ont une. Sans préparation, le fichier contient déjà les établissements BTS SIO connus.</p></div>';
}

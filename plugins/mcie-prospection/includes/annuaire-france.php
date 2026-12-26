<?php
/**
 * 1.4.0 — Annuaire France : écoles, centres de formation et entreprises de France, pour la prospection.
 *
 * Source : API publique et gratuite « Recherche d'entreprises » de l'État (recherche-entreprises.api.gouv.fr,
 * base SIRENE de l'INSEE) — établissements ACTIFS uniquement, tous secteurs. Elle donne le nom, le SIREN/SIRET,
 * l'adresse du siège, l'activité (NAF), la tranche d'effectif et le dirigeant, mais AUCUNE adresse e-mail :
 * les organisations importées vont dans l'annuaire de prospection ; seules celles dont l'adresse e-mail est connue
 * (saisie, fichier complété puis réimporté, ou liste des établissements d'informatique) deviennent des contacts
 * de campagne. Pas de limite de 2 000 : la limite de contacts est réglable (Réglages, 100 000 par défaut).
 *
 * L'import tourne en tâche de fond (WP-Cron, environ 750 organisations par minute) : toute la France est découpée
 * par département, puis par secteur d'activité si un département dépasse 10 000 résultats (limite de l'API).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCIEPR_ANN_DB', 2 ); /* 2 (1.6.0) : catégorie d'entreprise (GE, ETI, PME) et thème */

function mciepr_ann_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( 'CREATE TABLE ' . mciepr_t( 'annuaire' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		siren varchar(9) NOT NULL,
		siret varchar(14) NOT NULL DEFAULT '',
		nom varchar(190) NOT NULL DEFAULT '',
		genre varchar(12) NOT NULL DEFAULT 'entreprise',
		naf varchar(8) NOT NULL DEFAULT '',
		effectif varchar(4) NOT NULL DEFAULT '',
		categorie varchar(4) NOT NULL DEFAULT '',
		theme varchar(20) NOT NULL DEFAULT '',
		adresse varchar(255) NOT NULL DEFAULT '',
		code_postal varchar(12) NOT NULL DEFAULT '',
		ville varchar(100) NOT NULL DEFAULT '',
		dep varchar(3) NOT NULL DEFAULT '',
		dirigeant varchar(160) NOT NULL DEFAULT '',
		email varchar(190) NOT NULL DEFAULT '',
		telephone varchar(40) NOT NULL DEFAULT '',
		contact_id bigint(20) unsigned NOT NULL DEFAULT 0,
		importe datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY siren (siren),
		KEY genre (genre),
		KEY dep (dep),
		KEY categorie (categorie),
		KEY theme (theme),
		KEY email (email)
	) " . $wpdb->get_charset_collate() . ';' );
	update_option( 'mciepr_ann_db', MCIEPR_ANN_DB, false );
}
add_action( 'plugins_loaded', function () { if ( (int) get_option( 'mciepr_ann_db' ) !== MCIEPR_ANN_DB ) { mciepr_ann_install(); } } );

/** Départements (métropole, Corse, outre-mer) */
function mciepr_ann_departements() {
	$d = array();
	for ( $i = 1; $i <= 95; $i++ ) { if ( 20 === $i ) { $d[] = '2A'; $d[] = '2B'; continue; } $d[] = sprintf( '%02d', $i ); }
	return array_merge( $d, array( '971', '972', '973', '974', '976' ) );
}
/** Sections d'activité NAF (découpage des départements trop grands) */
function mciepr_ann_sections() {
	return array( 'A' => 'Agriculture', 'B' => 'Industries extractives', 'C' => 'Industrie manufacturière', 'D' => 'Énergie', 'E' => 'Eau, déchets', 'F' => 'Construction', 'G' => 'Commerce', 'H' => 'Transports', 'I' => 'Hébergement, restauration', 'J' => 'Information et communication', 'K' => 'Finance, assurance', 'L' => 'Immobilier', 'M' => 'Activités spécialisées, scientifiques et techniques', 'N' => 'Services administratifs et de soutien', 'O' => 'Administration publique', 'P' => 'Enseignement', 'Q' => 'Santé, action sociale', 'R' => 'Arts, spectacles', 'S' => 'Autres services', 'T' => 'Ménages employeurs', 'U' => 'Organisations extraterritoriales' );
}
/** Codes NAF des écoles et centres de formation */
function mciepr_ann_naf_ecoles() {
	return function_exists( 'mcie_annuaire_naf_ecoles' ) ? mcie_annuaire_naf_ecoles() : array( '85.32Z', '85.41Z', '85.42Z', '85.59A', '85.59B' );
}
/** Tranches d'effectif SIRENE (code => libellé) */
function mciepr_ann_effectifs() {
	return array( '' => 'Toutes tailles', '01' => '1 salarié ou plus', '03' => '6 ou plus', '11' => '10 ou plus', '12' => '20 ou plus', '21' => '50 ou plus', '22' => '100 ou plus', '31' => '200 ou plus', '41' => '500 ou plus' );
}

/** Appel de l'API (sans dépendre du thème). array( items, total, pages ) ou WP_Error */
function mciepr_ann_api( $args ) {
	$args = array_merge( array( 'per_page' => 25, 'page' => 1, 'etat_administratif' => 'A' ), array_filter( $args, function ( $v ) { return '' !== (string) $v; } ) );
	$url  = add_query_arg( array_map( 'rawurlencode', $args ), 'https://recherche-entreprises.api.gouv.fr/search' );
	for ( $essai = 0; $essai < 3; $essai++ ) {
		$res = wp_remote_get( $url, array( 'timeout' => 20, 'headers' => array( 'Accept' => 'application/json' ), 'user-agent' => 'MCIE-Prospection/' . MCIEPR_VERSION . ' (' . home_url() . ')' ) );
		if ( is_wp_error( $res ) ) { return $res; }
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 429 === $code ) { sleep( 2 ); continue; }
		if ( 200 !== $code ) { return new WP_Error( 'mciepr_ann', 'Répertoire national : HTTP ' . $code ); }
		$j = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $j ) ) { return new WP_Error( 'mciepr_ann', 'Réponse illisible du répertoire national' ); }
		$items = array();
		foreach ( (array) ( $j['results'] ?? array() ) as $e ) {
			$s = (array) ( $e['siege'] ?? array() );
			$cp = (string) ( $s['code_postal'] ?? '' );
			$dir = '';
			foreach ( (array) ( $e['dirigeants'] ?? array() ) as $d ) { if ( ! empty( $d['nom'] ) && 'personne morale' !== strtolower( (string) ( $d['type_dirigeant'] ?? '' ) ) ) { $dir = trim( ( $d['prenoms'] ?? '' ) . ' ' . $d['nom'] . ( ! empty( $d['qualite'] ) ? ' (' . $d['qualite'] . ')' : '' ) ); break; } }
			$cas = function ( $x ) { return function_exists( 'mcie_annuaire_casse' ) ? mcie_annuaire_casse( (string) $x ) : (string) $x; };
			$items[] = array(
				'siren' => (string) ( $e['siren'] ?? '' ), 'siret' => (string) ( $s['siret'] ?? '' ),
				'nom' => $cas( trim( (string) ( $e['nom_complet'] ?? $e['nom_raison_sociale'] ?? '' ) ) ),
				'naf' => (string) ( $e['activite_principale'] ?? $s['activite_principale'] ?? '' ),
				'effectif' => (string) ( $e['tranche_effectif_salarie'] ?? '' ),
				'categorie' => (string) ( $e['categorie_entreprise'] ?? '' ),
				'adresse' => (string) ( $s['adresse'] ?? $s['geo_adresse'] ?? '' ), 'code_postal' => $cp,
				'ville' => $cas( (string) ( $s['libelle_commune'] ?? '' ) ),
				'dep' => '' !== $cp ? ( '97' === substr( $cp, 0, 2 ) ? substr( $cp, 0, 3 ) : ( '20' === substr( $cp, 0, 2 ) ? ( (int) $cp < 20200 ? '2A' : '2B' ) : substr( $cp, 0, 2 ) ) ) : '',
				'dirigeant' => $cas( $dir ),
			);
		}
		return array( 'items' => $items, 'total' => (int) ( $j['total_results'] ?? 0 ), 'pages' => (int) ( $j['total_pages'] ?? 0 ) );
	}
	return new WP_Error( 'mciepr_ann', 'Répertoire national : trop de requêtes (réessai plus tard)' );
}

/* ------------------------- Tâche d'import ------------------------- */
function mciepr_ann_job( $set = null ) {
	if ( null !== $set ) { update_option( 'mciepr_ann_job', $set, false ); return $set; }
	return (array) get_option( 'mciepr_ann_job', array() );
}

/** Démarre un import. $o : genre (ecole|entreprise|tous), q, deps (liste ou vide = France), section, effectif, max */
function mciepr_ann_demarrer( $o ) {
	$genres = 'tous' === $o['genre'] ? array( 'ecole', 'entreprise' ) : array( 'ecole' === $o['genre'] ? 'ecole' : 'entreprise' );
	$deps   = $o['deps'] ? $o['deps'] : mciepr_ann_departements();
	$file   = array();
	foreach ( $genres as $g ) { foreach ( $deps as $d ) { $file[] = array( 'genre' => $g, 'dep' => $d, 'section' => (string) $o['section'], 'page' => 1 ); } }
	mciepr_ann_job( array(
		'etat' => 'en_cours', 'debut' => time(), 'fin' => 0, 'q' => (string) $o['q'], 'effectif' => (string) $o['effectif'],
		'max' => max( 100, (int) $o['max'] ), 'file' => $file, 'vus' => 0, 'ajoutes' => 0, 'maj' => 0, 'tronques' => array(), 'erreurs' => array(),
		'total_prevu' => 0, 'auto_contacts' => ! empty( $o['auto_contacts'] ),
	) );
	wp_clear_scheduled_hook( 'mciepr_ann_lot' );
	wp_schedule_single_event( time() + 5, 'mciepr_ann_lot' );
	spawn_cron();
}

/** Un passage : au plus 30 appels à l'API (~750 organisations), puis relance dans une minute */
add_action( 'mciepr_ann_lot', function () {
	$j = mciepr_ann_job();
	if ( 'en_cours' !== ( $j['etat'] ?? '' ) ) { return; }
	if ( get_transient( 'mciepr_ann_verrou' ) ) { return; }
	set_transient( 'mciepr_ann_verrou', 1, 5 * MINUTE_IN_SECONDS );
	@set_time_limit( 240 ); // phpcs:ignore
	global $wpdb;
	$t = mciepr_t( 'annuaire' );
	$appels = 0;
	while ( $j['file'] && $appels < 30 && ( $j['ajoutes'] + $j['maj'] ) < $j['max'] ) {
		$tache = $j['file'][0];
		$args  = array( 'q' => $j['q'], 'departement' => $tache['dep'], 'page' => $tache['page'], 'per_page' => 25, 'tranche_effectif_salarie' => $j['effectif'] );
		if ( 'ecole' === $tache['genre'] ) { $args['activite_principale'] = implode( ',', mciepr_ann_naf_ecoles() ); }
		elseif ( '' !== $tache['section'] ) { $args['section_activite_principale'] = $tache['section']; }
		if ( 'entreprise' === $tache['genre'] && '' === $j['q'] && '' === $tache['section'] && 1 === (int) $tache['page'] ) {
			/* « toutes les entreprises » d'un département : découpage d'office par secteur (limite de 10 000 résultats par recherche) */
			array_shift( $j['file'] );
			foreach ( array_reverse( array_keys( mciepr_ann_sections() ) ) as $sec ) { array_unshift( $j['file'], array_merge( $tache, array( 'section' => $sec ) ) ); }
			continue;
		}
		$r = mciepr_ann_api( $args );
		$appels++;
		usleep( 160000 ); /* ≤ 7 requêtes par seconde */
		if ( is_wp_error( $r ) ) {
			$j['erreurs'][] = $tache['genre'] . ' ' . $tache['dep'] . ( $tache['section'] ? '/' . $tache['section'] : '' ) . ' p.' . $tache['page'] . ' : ' . $r->get_error_message();
			$j['erreurs'] = array_slice( $j['erreurs'], -20 );
			if ( count( $j['erreurs'] ) >= 20 && 0 === $j['vus'] ) { $j['etat'] = 'erreur'; }
			break; /* nouvel essai au passage suivant */
		}
		if ( 1 === (int) $tache['page'] ) {
			$j['total_prevu'] += min( 10000, $r['total'] );
			if ( $r['total'] > 10000 ) { $j['tronques'][] = $tache['genre'] . ' ' . $tache['dep'] . ( $tache['section'] ? '/' . $tache['section'] : '' ) . ' (' . $r['total'] . ' résultats, 10 000 importés : ajoutez un mot-clé ou une taille d\'entreprise)'; }
		}
		foreach ( $r['items'] as $it ) {
			if ( '' === $it['siren'] ) { continue; }
			$j['vus']++;
			$row = array_merge( $it, array( 'genre' => $tache['genre'] ) );
			$ex  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE siren = %s", $it['siren'] ) ); // phpcs:ignore
			if ( $ex ) { $wpdb->update( $t, $row, array( 'id' => $ex ) ); $j['maj']++; } // phpcs:ignore
			else { $row['importe'] = current_time( 'mysql' ); $wpdb->insert( $t, $row ); $j['ajoutes']++; } // phpcs:ignore
		}
		$fin_tache = (int) $tache['page'] >= min( (int) $r['pages'], 400 ) || ! $r['items'];
		if ( $fin_tache ) { array_shift( $j['file'] ); } else { $j['file'][0]['page'] = (int) $tache['page'] + 1; }
	}
	if ( ! $j['file'] || ( $j['ajoutes'] + $j['maj'] ) >= $j['max'] ) {
		$j['etat'] = 'termine'; $j['fin'] = time();
		if ( ! empty( $j['auto_contacts'] ) ) { $j['contacts'] = mciepr_ann_vers_contacts(); }
	}
	mciepr_ann_job( $j );
	delete_transient( 'mciepr_ann_verrou' );
	if ( 'en_cours' === $j['etat'] ) { wp_schedule_single_event( time() + 60, 'mciepr_ann_lot' ); }
} );

/**
 * Copie dans les contacts de campagne les organisations qui ont une adresse e-mail. Retourne les compteurs.
 * Contacts : type établissement (écoles) ou organisme (entreprises), base légale « intérêt légitime » (B2B).
 */
function mciepr_ann_vers_contacts( $ids = array() ) {
	global $wpdb;
	$t = mciepr_t( 'annuaire' );
	$w = "email <> ''";
	if ( $ids ) { $w .= ' AND id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')'; }
	$n = array( 'ajoute' => 0, 'maj' => 0, 'existe' => 0, 'invalide' => 0, 'oppose' => 0, 'limite' => 0 );
	foreach ( (array) $wpdb->get_results( "SELECT * FROM $t WHERE $w" ) as $o ) { // phpcs:ignore
		$r = mciepr_enregistrer( array(
			'email' => $o->email, 'organisation' => $o->nom, 'type' => 'ecole' === $o->genre ? 'etablissement' : 'organisme',
			'fonction' => $o->dirigeant, 'telephone' => $o->telephone, 'ville' => $o->ville, 'code_postal' => $o->code_postal,
			'secteur' => 'NAF ' . $o->naf, 'etiquettes' => 'annuaire-france,' . ( 'ecole' === $o->genre ? 'ecole,etablissement' : 'entreprise' ) . ',dep-' . strtolower( $o->dep ),
			'source' => 'Répertoire national SIRENE (SIREN ' . $o->siren . ')', 'base' => 'interet',
		), 0, false );
		$n[ $r['r'] ] = ( $n[ $r['r'] ] ?? 0 ) + 1;
		if ( ! empty( $r['id'] ) ) { $wpdb->update( $t, array( 'contact_id' => (int) $r['id'] ), array( 'id' => $o->id ) ); } // phpcs:ignore
	}
	return $n;
}

/** Lignes d'export (CSV / Excel) au format d'import des contacts : la colonne E-mail est à compléter */
function mciepr_ann_lignes( $genre = '', $dep = '', $sans_email = false ) {
	global $wpdb;
	$t = mciepr_t( 'annuaire' );
	$w = array( '1=1' ); $p = array();
	if ( $genre ) { $w[] = 'genre = %s'; $p[] = $genre; }
	if ( $dep ) { $w[] = 'dep = %s'; $p[] = $dep; }
	if ( $sans_email ) { $w[] = "email = ''"; }
	$sql = "SELECT * FROM $t WHERE " . implode( ' AND ', $w ) . ' ORDER BY dep, ville, nom';
	$rows = $p ? $wpdb->get_results( $wpdb->prepare( $sql, $p ) ) : $wpdb->get_results( $sql ); // phpcs:ignore
	$l = array( array( 'E-mail', 'Organisation', 'Type', 'Fonction', 'Téléphone', 'Ville', 'Code postal', 'Secteur', 'Étiquettes', 'Source', 'Base légale', 'Notes' ) );
	foreach ( (array) $rows as $o ) {
		$l[] = array( $o->email, $o->nom, 'ecole' === $o->genre ? 'etablissement' : 'organisme', $o->dirigeant, $o->telephone, $o->ville, $o->code_postal, 'NAF ' . $o->naf,
			'annuaire-france, ' . ( 'ecole' === $o->genre ? 'ecole' : 'entreprise' ) . ', dep-' . strtolower( $o->dep ), 'Répertoire national SIRENE', 'interet', 'SIREN ' . $o->siren . ' · SIRET ' . $o->siret . ' · ' . $o->adresse . ' · effectif ' . $o->effectif );
	}
	return $l;
}

/* ------------------------- Actions ------------------------- */
add_action( 'admin_post_mciepr', function () {
	$do = sanitize_key( mciepr_post( 'do' ) );
	if ( ! in_array( $do, array( 'ann_demarrer', 'ann_arreter', 'ann_contacts', 'ann_export', 'ann_email' ), true ) ) { return; }
	if ( ! mciepr_autorise() ) { wp_die( 'Accès refusé', 'Accès refusé', array( 'response' => 403 ) ); }
	check_admin_referer( 'mciepr' );
	global $wpdb;
	switch ( $do ) {
		case 'ann_demarrer':
			$deps = array_values( array_intersect( array_map( 'strtoupper', array_map( 'trim', preg_split( '/[\s,;]+/', (string) mciepr_post( 'deps' ) ) ) ), mciepr_ann_departements() ) );
			$sec  = strtoupper( sanitize_key( mciepr_post( 'section' ) ) );
			mciepr_ann_demarrer( array(
				'genre' => in_array( mciepr_post( 'genre' ), array( 'ecole', 'entreprise', 'tous' ), true ) ? mciepr_post( 'genre' ) : 'ecole',
				'q' => mb_substr( sanitize_text_field( mciepr_post( 'q' ) ), 0, 80 ), 'deps' => $deps,
				'section' => isset( mciepr_ann_sections()[ $sec ] ) ? $sec : '', 'effectif' => isset( mciepr_ann_effectifs()[ mciepr_post( 'effectif' ) ] ) ? (string) mciepr_post( 'effectif' ) : '',
				'max' => (int) mciepr_post( 'max', 50000 ), 'auto_contacts' => (bool) mciepr_post( 'auto_contacts' ),
			) );
			mciepr_flash( 'success', 'Import lancé en arrière-plan (environ 750 organisations par minute). Cette page affiche l\'avancement.' );
			break;
		case 'ann_arreter':
			$j = mciepr_ann_job(); $j['etat'] = 'arrete'; $j['fin'] = time(); mciepr_ann_job( $j );
			wp_clear_scheduled_hook( 'mciepr_ann_lot' );
			mciepr_flash( 'success', 'Import arrêté.' );
			break;
		case 'ann_contacts':
			$n = mciepr_ann_vers_contacts();
			mciepr_flash( 'success', sprintf( 'Contacts : %d ajouté(s), %d déjà présent(s), %d en opposition, %d invalide(s), %d au-delà de la limite.', $n['ajoute'], $n['existe'] + $n['maj'], $n['oppose'], $n['invalide'], $n['limite'] ) );
			break;
		case 'ann_email':
			$id = (int) mciepr_post( 'id' );
			$em = strtolower( sanitize_email( mciepr_post( 'email' ) ) );
			$wpdb->update( mciepr_t( 'annuaire' ), array( 'email' => is_email( $em ) ? $em : '', 'telephone' => mb_substr( sanitize_text_field( mciepr_post( 'telephone' ) ), 0, 40 ) ), array( 'id' => $id ) ); // phpcs:ignore
			if ( is_email( $em ) ) { mciepr_ann_vers_contacts( array( $id ) ); }
			mciepr_flash( 'success', is_email( $em ) ? 'Adresse enregistrée et contact ajouté.' : 'Enregistré (adresse e-mail absente ou invalide).' );
			wp_safe_redirect( wp_get_referer() ?: mciepr_admin_url( 'annuaire' ) );
			exit;
		case 'ann_export':
			$g = in_array( mciepr_post( 'genre' ), array( 'ecole', 'entreprise' ), true ) ? mciepr_post( 'genre' ) : '';
			$l = mciepr_ann_lignes( $g, strtoupper( sanitize_key( mciepr_post( 'dep' ) ) ), (bool) mciepr_post( 'sans_email' ) );
			$nom = 'annuaire-france-' . ( $g ? $g . 's-' : '' ) . wp_date( 'Y-m-d' );
			if ( 'xlsx' === mciepr_post( 'format' ) && function_exists( 'mciepr_xlsx_telecharger' ) && count( $l ) <= 100001 ) { mciepr_xlsx_telecharger( $nom . '.xlsx', array( 'Annuaire' => $l ), array( 'Annuaire' => array( 30, 40, 14, 30, 16, 22, 11, 12, 30, 26, 11, 60 ) ) ); }
			mciepr_csv_telecharger( $nom . '.csv', $l );
	}
	wp_safe_redirect( mciepr_admin_url( 'annuaire' ) );
	exit;
}, 4 );

/* ------------------------- Onglet ------------------------- */
function mciepr_page_annuaire() {
	global $wpdb;
	$t  = mciepr_t( 'annuaire' );
	$j  = mciepr_ann_job();
	$nb = function ( $w ) use ( $wpdb, $t ) { return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $w" ); }; // phpcs:ignore
	if ( function_exists( 'mciepr_fic_panneau' ) ) { mciepr_fic_panneau(); } /* 1.6.0 : fichier Excel de prospection */
	echo '<div class="cartes"><div class="carte"><b>' . number_format_i18n( $nb( "genre='ecole'" ) ) . '</b><span>écoles et centres de formation</span></div><div class="carte"><b>' . number_format_i18n( $nb( "genre='entreprise'" ) ) . '</b><span>entreprises</span></div><div class="carte"><b>' . number_format_i18n( $nb( "email<>''" ) ) . '</b><span>avec adresse e-mail</span></div><div class="carte"><b>' . number_format_i18n( $nb( 'contact_id>0' ) ) . '</b><span>devenues contacts</span></div></div>';
	if ( $j ) {
		$fait = (int) $j['ajoutes'] + (int) $j['maj'];
		$pct  = $j['total_prevu'] ? min( 100, round( 100 * $fait / max( 1, min( $j['total_prevu'], $j['max'] ) ) ) ) : 0;
		echo '<div class="panneau" style="margin-bottom:14px"><h2>Import ' . esc_html( array( 'en_cours' => 'en cours', 'termine' => 'terminé', 'arrete' => 'arrêté', 'erreur' => 'en erreur' )[ $j['etat'] ] ?? $j['etat'] ) . '</h2>';
		echo '<p>' . number_format_i18n( (int) $j['ajoutes'] ) . ' ajoutée(s), ' . number_format_i18n( (int) $j['maj'] ) . ' mise(s) à jour · ' . count( (array) $j['file'] ) . ' recherche(s) restante(s)' . ( $j['total_prevu'] ? ' · environ ' . number_format_i18n( (int) $j['total_prevu'] ) . ' résultats prévus' : '' ) . '</p>';
		echo '<div class="barre"><i style="width:' . (int) $pct . '%"></i></div>';
		if ( ! empty( $j['contacts'] ) ) { echo '<p>Contacts créés automatiquement : ' . (int) $j['contacts']['ajoute'] . '.</p>'; }
		if ( $j['tronques'] ) { echo '<details><summary>' . count( $j['tronques'] ) . ' recherche(s) limitée(s) à 10 000 résultats</summary><ul><li>' . implode( '</li><li>', array_map( 'esc_html', array_slice( $j['tronques'], 0, 50 ) ) ) . '</li></ul></details>'; }
		if ( $j['erreurs'] ) { echo '<details><summary>Erreurs récentes (' . count( $j['erreurs'] ) . ')</summary><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $j['erreurs'] ) ) . '</li></ul></details>'; }
		if ( 'en_cours' === $j['etat'] ) { echo '<p class="boutons">' . mciepr_form( 'ann_arreter' ) . '<button class="button">Arrêter l\'import</button></form></p><script>setTimeout(function(){location.reload();},30000);</script>'; } // phpcs:ignore
		echo '</div>';
	}
	echo '<div class="grille"><div class="panneau"><h2>Importer depuis le répertoire national</h2>';
	echo '<p>Écoles, centres de formation et entreprises <b>actives</b> de France (tous secteurs), d\'après la base SIRENE de l\'INSEE. Le répertoire ne publie <b>pas d\'adresse e-mail</b> : complétez-les (ici ou dans le fichier exporté), puis copiez-les dans les contacts.</p>';
	echo mciepr_form( 'ann_demarrer' ); // phpcs:ignore
	echo '<p><label>Quoi<br><select name="genre"><option value="ecole">Écoles et centres de formation</option><option value="entreprise">Entreprises</option><option value="tous">Les deux</option></select></label></p>';
	echo '<p><label>Mot-clé (facultatif)<br><input type="text" name="q" class="regular-text" placeholder="informatique, numérique, développement…"></label></p>';
	echo '<p><label>Départements (facultatif, vide = toute la France)<br><input type="text" name="deps" class="regular-text" placeholder="91, 75, 92, 2A, 974"></label></p>';
	echo '<p><label>Secteur des entreprises<br><select name="section"><option value="">Tous les secteurs</option>';
	foreach ( mciepr_ann_sections() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $k . ' — ' . $l ) . '</option>'; }
	echo '</select></label></p><p><label>Taille<br><select name="effectif">';
	foreach ( mciepr_ann_effectifs() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>'; }
	echo '</select></label></p><p><label>Nombre maximal d\'organisations<br><input type="number" name="max" min="100" step="100" value="50000"></label></p>';
	echo '<p><label><input type="checkbox" name="auto_contacts" value="1" checked> À la fin, copier dans les contacts celles qui ont une adresse e-mail</label></p>';
	echo '<p><button class="button button-primary">Lancer l\'import</button></p></form>';
	echo '<p class="description">Sans mot-clé ni secteur, « toutes les entreprises » de France représentent plusieurs millions d\'organisations : la recherche est découpée par département et par secteur, et s\'arrête au nombre maximal choisi.</p></div>';
	echo '<div class="panneau"><h2>Exporter et compléter</h2><p>Fichier au format d\'import des contacts (même colonnes) : remplissez la colonne E-mail, puis importez-le dans « Importer / Exporter ».</p>';
	echo mciepr_form( 'ann_export' ) . '<p><select name="genre"><option value="">Tout</option><option value="ecole">Écoles et centres de formation</option><option value="entreprise">Entreprises</option></select> <input type="text" name="dep" size="4" placeholder="Dép."> <select name="format"><option value="csv">CSV</option><option value="xlsx">Excel</option></select></p><p><label><input type="checkbox" name="sans_email" value="1" checked> Seulement celles sans adresse e-mail</label></p><p><button class="button">Télécharger</button></p></form>'; // phpcs:ignore
	echo mciepr_form( 'ann_contacts' ) . '<p><button class="button button-primary">Copier dans les contacts (organisations avec adresse e-mail)</button></p></form></div></div>'; // phpcs:ignore

	$q  = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ); // phpcs:ignore
	$pg = max( 1, (int) ( $_GET['p'] ?? 1 ) ); // phpcs:ignore
	$w  = '1=1'; $args = array();
	if ( '' !== $q ) { $w = '(nom LIKE %s OR ville LIKE %s OR siren = %s OR dep = %s)'; $l = '%' . $wpdb->esc_like( $q ) . '%'; $args = array( $l, $l, $q, strtoupper( $q ) ); }
	$sql  = "SELECT * FROM $t WHERE $w ORDER BY importe DESC, id DESC LIMIT 50 OFFSET " . ( ( $pg - 1 ) * 50 );
	$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore
	echo '<h2 style="margin-top:20px">Organisations</h2><form method="get"><input type="hidden" name="page" value="mcie-prospection"><input type="hidden" name="onglet" value="annuaire"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Nom, ville, SIREN ou département"> <button class="button">Rechercher</button></form>';
	echo '<table class="widefat striped" style="margin-top:8px"><thead><tr><th>Organisation</th><th>Type</th><th>Ville</th><th>Dirigeant</th><th>Adresse e-mail / téléphone</th></tr></thead><tbody>';
	foreach ( (array) $rows as $o ) {
		echo '<tr><td><b>' . esc_html( $o->nom ) . '</b><br><small>SIREN ' . esc_html( $o->siren ) . ' · NAF ' . esc_html( $o->naf ) . '</small></td><td>' . ( 'ecole' === $o->genre ? 'École / formation' : 'Entreprise' ) . '</td><td>' . esc_html( $o->ville . ' (' . $o->dep . ')' ) . '</td><td>' . esc_html( $o->dirigeant ) . '</td><td>'
			. mciepr_form( 'ann_email', 'style="display:flex;gap:4px"' ) . '<input type="hidden" name="id" value="' . (int) $o->id . '"><input type="email" name="email" value="' . esc_attr( $o->email ) . '" placeholder="adresse@…" style="width:190px"><input type="text" name="telephone" value="' . esc_attr( $o->telephone ) . '" placeholder="Téléphone" style="width:110px"><button class="button">OK</button></form>' . ( $o->contact_id ? ' <span class="pill ok">contact</span>' : '' ) . '</td></tr>'; // phpcs:ignore
	}
	if ( ! $rows ) { echo '<tr><td colspan="5">Aucune organisation pour l\'instant : lancez un import.</td></tr>'; }
	echo '</tbody></table><p>' . ( $pg > 1 ? '<a class="button" href="' . esc_url( mciepr_admin_url( 'annuaire', array( 'q' => $q, 'p' => $pg - 1 ) ) ) . '">← Précédentes</a> ' : '' ) . ( count( (array) $rows ) === 50 ? '<a class="button" href="' . esc_url( mciepr_admin_url( 'annuaire', array( 'q' => $q, 'p' => $pg + 1 ) ) ) . '">Suivantes →</a>' : '' ) . '</p>';
}

<?php
/**
 * MCIE Prospection – contacts : ajout, modification, suppression, import et export CSV, segments.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Champs modifiables d'un contact => longueur maximale */
function mciepr_champs() {
	return array(
		'email' => 190, 'prenom' => 80, 'nom' => 80, 'organisation' => 160, 'type' => 16, 'fonction' => 120,
		'telephone' => 40, 'ville' => 100, 'code_postal' => 12, 'secteur' => 100, 'etiquettes' => 255,
		'source' => 120, 'base' => 16, 'statut' => 12,
	);
}

function mciepr_nb_contacts( $statut = '' ) {
	global $wpdb;
	$c = mciepr_t( 'contacts' );
	if ( $statut ) { return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $c WHERE statut = %s", $statut ) ); } // phpcs:ignore
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $c" ); // phpcs:ignore
}

function mciepr_get_contact( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mciepr_t( 'contacts' ) . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore
}

/** Étiquettes : « a, b ,c » -> « a,b,c » (minuscules, sans doublon) */
function mciepr_etiquettes( $s ) {
	$t = array_filter( array_map( function ( $x ) { return mb_strtolower( trim( $x ) ); }, preg_split( '/[,;|]/', (string) $s ) ) );
	return implode( ',', array_unique( $t ) );
}

/** Nettoie les données d'un contact (formulaire ou ligne CSV) */
function mciepr_nettoyer( $d ) {
	$out = array();
	foreach ( mciepr_champs() as $k => $max ) {
		if ( ! array_key_exists( $k, $d ) ) { continue; }
		$v = trim( sanitize_text_field( (string) $d[ $k ] ) );
		$out[ $k ] = mb_substr( $v, 0, $max );
	}
	if ( isset( $out['email'] ) ) { $out['email'] = strtolower( sanitize_email( $out['email'] ) ); }
	if ( isset( $out['type'] ) ) {
		$t = sanitize_key( remove_accents( $out['type'] ) );
		$alias = array( 'etablissement' => 'etablissement', 'ecole' => 'etablissement', 'lycee' => 'etablissement', 'college' => 'etablissement', 'universite' => 'etablissement', 'entreprise' => 'organisme', 'societe' => 'organisme', 'association' => 'organisme', 'organisme' => 'organisme', 'collectivite' => 'organisme', 'mairie' => 'organisme', 'personne' => 'personne', 'particulier' => 'personne', 'contact' => 'personne' );
		$out['type'] = $alias[ $t ] ?? ( isset( mciepr_types()[ $t ] ) ? $t : 'personne' );
	}
	if ( isset( $out['base'] ) ) { /* code ou libellé (« Intérêt légitime… », « Consentement ») */
		$b = strtolower( remove_accents( $out['base'] ) );
		$out['base'] = false !== strpos( $b, 'consent' ) ? 'consentement' : 'interet';
	}
	if ( isset( $out['statut'] ) ) { /* code ou libellé */
		$s = strtolower( remove_accents( $out['statut'] ) );
		$out['statut'] = false !== strpos( $s, 'desinscri' ) ? 'desinscrit' : ( ( false !== strpos( $s, 'rebond' ) || false !== strpos( $s, 'invalide' ) ) ? 'rebond' : ( false !== strpos( $s, 'pause' ) ? 'pause' : 'actif' ) );
	}
	if ( isset( $out['etiquettes'] ) ) { $out['etiquettes'] = mb_substr( mciepr_etiquettes( $out['etiquettes'] ), 0, 255 ); }
	if ( array_key_exists( 'notes', $d ) ) { $out['notes'] = mb_substr( sanitize_textarea_field( (string) $d['notes'] ), 0, 5000 ); }
	return $out;
}

/**
 * Ajoute ou met à jour un contact.
 *
 * @param array $d        Données brutes.
 * @param int   $id       ID à modifier (0 = selon l'adresse e-mail).
 * @param bool  $maj      Mettre à jour un contact existant de même adresse.
 * @return array array( 'r' => ajoute|maj|existe|invalide|oppose|limite, 'id' => int )
 */
function mciepr_enregistrer( $d, $id = 0, $maj = true ) {
	global $wpdb;
	$c = mciepr_t( 'contacts' );
	$d = mciepr_nettoyer( $d );
	if ( empty( $d['email'] ) || ! is_email( $d['email'] ) ) { return array( 'r' => 'invalide', 'id' => 0 ); }

	$ex = $id ? mciepr_get_contact( $id ) : $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $c WHERE email = %s", $d['email'] ) ); // phpcs:ignore
	if ( $id && ! $ex ) { return array( 'r' => 'invalide', 'id' => 0 ); }

	/* Adresse déjà prise par un autre contact */
	if ( $ex && $d['email'] !== $ex->email ) {
		$autre = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $c WHERE email = %s AND id <> %d", $d['email'], $ex->id ) ); // phpcs:ignore
		if ( $autre ) { return array( 'r' => 'existe', 'id' => $autre ); }
	}

	if ( $ex ) {
		if ( ! $maj ) { return array( 'r' => 'existe', 'id' => (int) $ex->id ); }
		/* Un désinscrit ne redevient actif que par une modification manuelle explicite (formulaire) */
		if ( ! $id && 'desinscrit' === $ex->statut ) { unset( $d['statut'] ); }
		if ( isset( $d['statut'] ) && 'actif' === $d['statut'] && 'desinscrit' === $ex->statut ) { mciepr_lever_opposition( $ex->email ); }
		if ( isset( $d['statut'] ) && 'desinscrit' === $d['statut'] ) { mciepr_opposer( $d['email'] ); }
		$d['maj'] = mciepr_now();
		$wpdb->update( $c, $d, array( 'id' => $ex->id ) ); // phpcs:ignore
		return array( 'r' => 'maj', 'id' => (int) $ex->id );
	}

	if ( mciepr_opposee( $d['email'] ) ) { return array( 'r' => 'oppose', 'id' => 0 ); }
	if ( mciepr_nb_contacts() >= mciepr_max() ) { return array( 'r' => 'limite', 'id' => 0 ); }
	$d = wp_parse_args( $d, array( 'type' => 'personne', 'base' => 'interet', 'statut' => 'actif' ) );
	if ( 'desinscrit' === $d['statut'] ) { mciepr_opposer( $d['email'] ); }
	$d['jeton'] = wp_generate_password( 32, false, false );
	$d['cree']  = mciepr_now();
	$d['maj']   = $d['cree'];
	$ok = $wpdb->insert( $c, $d ); // phpcs:ignore
	return $ok ? array( 'r' => 'ajoute', 'id' => (int) $wpdb->insert_id ) : array( 'r' => 'invalide', 'id' => 0 );
}

function mciepr_supprimer_contacts( $ids ) {
	global $wpdb;
	$ids = array_filter( array_map( 'intval', (array) $ids ) );
	if ( ! $ids ) { return 0; }
	$in = implode( ',', $ids );
	$wpdb->query( 'DELETE FROM ' . mciepr_t( 'envois' ) . " WHERE contact_id IN ($in) AND statut = 'attente'" ); // phpcs:ignore
	return (int) $wpdb->query( 'DELETE FROM ' . mciepr_t( 'contacts' ) . " WHERE id IN ($in)" ); // phpcs:ignore
}

/** Désinscription d'un contact (lien de l'e-mail ou action manuelle) */
function mciepr_desinscrire( $contact, $envoi_id = 0 ) {
	global $wpdb;
	if ( ! $contact ) { return; }
	$wpdb->update( mciepr_t( 'contacts' ), array( 'statut' => 'desinscrit', 'maj' => mciepr_now() ), array( 'id' => $contact->id ) ); // phpcs:ignore
	mciepr_opposer( $contact->email );
	if ( $envoi_id ) { $wpdb->update( mciepr_t( 'envois' ), array( 'desinscrit' => 1 ), array( 'id' => (int) $envoi_id ) ); } // phpcs:ignore
	/* Envois encore en attente annulés */
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . mciepr_t( 'envois' ) . " WHERE contact_id = %d AND statut = 'attente'", $contact->id ) ); // phpcs:ignore
	do_action( 'mciepr_desinscrit', $contact );
}

/* ------------------------------------------------------------------ */
/* Import CSV                                                          */
/* ------------------------------------------------------------------ */
/** En-têtes reconnus (sans accents, minuscules) => champ */
function mciepr_alias_entetes() {
	return array(
		'email' => 'email', 'e-mail' => 'email', 'mail' => 'email', 'courriel' => 'email', 'adresse e-mail' => 'email', 'adresse mail' => 'email', 'adresse email' => 'email',
		'prenom' => 'prenom', 'first name' => 'prenom', 'firstname' => 'prenom',
		'nom' => 'nom', 'last name' => 'nom', 'lastname' => 'nom', 'nom de famille' => 'nom',
		'organisation' => 'organisation', 'organisme' => 'organisation', 'etablissement' => 'organisation', 'entreprise' => 'organisation', 'societe' => 'organisation', 'structure' => 'organisation', 'raison sociale' => 'organisation', 'company' => 'organisation',
		'type' => 'type', 'categorie' => 'type',
		'fonction' => 'fonction', 'poste' => 'fonction', 'titre' => 'fonction', 'job title' => 'fonction',
		'telephone' => 'telephone', 'tel' => 'telephone', 'tel.' => 'telephone', 'phone' => 'telephone', 'portable' => 'telephone',
		'ville' => 'ville', 'commune' => 'ville', 'city' => 'ville',
		'code postal' => 'code_postal', 'cp' => 'code_postal', 'code_postal' => 'code_postal', 'zip' => 'code_postal',
		'secteur' => 'secteur', 'activite' => 'secteur', 'secteur d\'activite' => 'secteur', 'industry' => 'secteur',
		'etiquettes' => 'etiquettes', 'etiquette' => 'etiquettes', 'tags' => 'etiquettes', 'tag' => 'etiquettes', 'groupe' => 'etiquettes',
		'source' => 'source', 'origine' => 'source',
		'notes' => 'notes', 'commentaire' => 'notes', 'remarques' => 'notes',
		'base legale' => 'base', 'base' => 'base', 'consentement' => 'base',
		'statut' => 'statut', 'etat' => 'statut',
	);
}

/* ------------------------------------------------------------------ */
/* Colonnes des fichiers (import, export, modèle)                      */
/* ------------------------------------------------------------------ */
function mciepr_colonnes() {
	return array(
		'email' => 'E-mail', 'prenom' => 'Prénom', 'nom' => 'Nom', 'organisation' => 'Organisation', 'type' => 'Type',
		'fonction' => 'Fonction', 'telephone' => 'Téléphone', 'ville' => 'Ville', 'code_postal' => 'Code postal',
		'secteur' => 'Secteur', 'etiquettes' => 'Étiquettes', 'source' => 'Source', 'base' => 'Base légale',
		'statut' => 'Statut', 'notes' => 'Notes',
	);
}

/** Lit un CSV (séparateur ; , ou tabulation, UTF-8 ou Windows-1252) : tableau de lignes */
function mciepr_lire_csv( $chemin ) {
	$h = fopen( $chemin, 'r' ); // phpcs:ignore
	if ( ! $h ) { return new WP_Error( 'csv', 'Fichier illisible.' ); }
	$premiere = preg_replace( '/^\xEF\xBB\xBF/', '', (string) fgets( $h ) );
	$n = array( ';' => substr_count( $premiere, ';' ), ',' => substr_count( $premiere, ',' ), "\t" => substr_count( $premiere, "\t" ) );
	arsort( $n );
	$sep  = reset( $n ) > 0 ? key( $n ) : ';';
	$conv = function ( $s ) { return mb_check_encoding( (string) $s, 'UTF-8' ) ? (string) $s : mb_convert_encoding( (string) $s, 'UTF-8', 'Windows-1252' ); };
	$lignes = array( array_map( $conv, str_getcsv( trim( $premiere ), $sep ) ) );
	while ( false !== ( $l = fgetcsv( $h, 0, $sep ) ) ) {
		$lignes[] = array_map( $conv, (array) $l );
		if ( count( $lignes ) > 20001 ) { break; } /* garde-fou */
	}
	fclose( $h ); // phpcs:ignore
	return $lignes;
}

/**
 * Importe un fichier CSV ou Excel (.xlsx). Première ligne = en-têtes (voir le modèle).
 *
 * @param string $chemin Fichier téléversé.
 * @param string $nom    Nom d'origine (pour l'extension).
 * @param array  $o      type, etiquettes, base, source, maj (bool).
 * @return array Compteurs : ajoute, maj, existe, invalide, oppose, limite, lignes ; ou array( 'erreur' => '…' ).
 */
function mciepr_importer_fichier( $chemin, $nom, $o ) {
	$ext    = strtolower( pathinfo( (string) $nom, PATHINFO_EXTENSION ) );
	if ( 'xls' === $ext ) { return array( 'erreur' => 'Ancien format Excel (.xls) : ouvrez le fichier dans Excel et enregistrez-le au format .xlsx, ou utilisez le modèle.' ); }
	$lignes = 'xlsx' === $ext ? mciepr_xlsx_lire( $chemin ) : mciepr_lire_csv( $chemin );
	if ( is_wp_error( $lignes ) ) { return array( 'erreur' => $lignes->get_error_message() ); }
	return mciepr_importer_lignes( $lignes, $o );
}

function mciepr_importer_lignes( $lignes, $o ) {
	$alias = mciepr_alias_entetes();
	foreach ( mciepr_colonnes() as $k => $libelle ) { $alias[ strtolower( remove_accents( $libelle ) ) ] = $k; }
	$cols = array();
	foreach ( (array) ( $lignes[0] ?? array() ) as $i => $e ) {
		$k = trim( strtolower( remove_accents( (string) $e ) ), " \t\"'*" );
		if ( isset( $alias[ $k ] ) ) { $cols[ $i ] = $alias[ $k ]; }
	}
	if ( ! in_array( 'email', $cols, true ) ) {
		return array( 'erreur' => 'Colonne « E-mail » introuvable dans la première ligne. Téléchargez le modèle pour voir les colonnes attendues.' );
	}
	$res      = array( 'ajoute' => 0, 'maj' => 0, 'existe' => 0, 'invalide' => 0, 'oppose' => 0, 'limite' => 0, 'lignes' => 0 );
	$tags_def = mciepr_etiquettes( $o['etiquettes'] ?? '' );
	foreach ( array_slice( $lignes, 1 ) as $l ) {
		if ( ! array_filter( (array) $l, function ( $x ) { return '' !== trim( (string) $x ); } ) ) { continue; }
		$res['lignes']++;
		$d = array();
		foreach ( $cols as $i => $champ ) { if ( isset( $l[ $i ] ) ) { $d[ $champ ] = (string) $l[ $i ]; } }
		/* Lignes d'exemple du modèle ignorées */
		if ( isset( $d['email'] ) && preg_match( '/@example\.(org|com|net)$/i', trim( $d['email'] ) ) ) { $res['lignes']--; continue; }
		if ( '' === trim( $d['type'] ?? '' ) && ! empty( $o['type'] ) ) { $d['type'] = $o['type']; }
		if ( $tags_def ) { $d['etiquettes'] = trim( ( $d['etiquettes'] ?? '' ) . ',' . $tags_def, ',' ); }
		if ( '' === trim( $d['source'] ?? '' ) && ! empty( $o['source'] ) ) { $d['source'] = $o['source']; }
		if ( '' === trim( $d['base'] ?? '' ) ) { $d['base'] = $o['base'] ?? 'interet'; }
		if ( '' === trim( $d['statut'] ?? '' ) ) { unset( $d['statut'] ); }
		$r = mciepr_enregistrer( $d, 0, ! empty( $o['maj'] ) );
		$res[ $r['r'] ] = ( $res[ $r['r'] ] ?? 0 ) + 1;
	}
	return $res;
}

/** Lignes d'export : en-têtes + contacts (tous ou un segment), valeurs lisibles */
function mciepr_export_lignes( $seg = array() ) {
	global $wpdb;
	list( $w, $args ) = mciepr_segment_sql( $seg, false );
	$sql  = 'SELECT * FROM ' . mciepr_t( 'contacts' ) . " WHERE $w ORDER BY organisation, nom, email";
	$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore
	$cols = mciepr_colonnes();
	$out  = array( array_merge( array_values( $cols ), array( 'Ajouté le', 'Dernière activité' ) ) );
	foreach ( (array) $rows as $r ) {
		$l = array();
		foreach ( array_keys( $cols ) as $k ) {
			$v = (string) ( $r[ $k ] ?? '' );
			if ( 'type' === $k ) { $v = mciepr_label( mciepr_types(), $v ); }
			if ( 'base' === $k ) { $v = mciepr_label( mciepr_bases(), $v ); }
			if ( 'statut' === $k ) { $v = mciepr_label( mciepr_statuts(), $v ); }
			if ( 'etiquettes' === $k ) { $v = str_replace( ',', ', ', $v ); }
			$l[] = $v;
		}
		$l[]   = $r['cree'] ? mysql2date( 'd/m/Y', $r['cree'] ) : '';
		$l[]   = $r['activite'] ? mysql2date( 'd/m/Y', $r['activite'] ) : '';
		$out[] = $l;
	}
	return $out;
}

function mciepr_largeurs() { return array( 30, 14, 16, 30, 14, 22, 16, 18, 11, 20, 24, 18, 30, 14, 30, 12, 16 ); }

/** Envoie des lignes en CSV (UTF-8 avec BOM, séparateur ;, protégé contre l'injection de formules) */
function mciepr_csv_telecharger( $nom_fichier, $lignes ) {
	nocache_headers();
	header( 'Content-Type: text/csv; charset=UTF-8' );
	header( 'Content-Disposition: attachment; filename=' . $nom_fichier );
	$out = fopen( 'php://output', 'w' ); // phpcs:ignore
	fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore
	foreach ( $lignes as $l ) {
		fputcsv( $out, array_map( function ( $v ) {
			$v = (string) $v;
			return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) ) ? "'" . $v : $v;
		}, (array) $l ), ';' );
	}
	fclose( $out ); // phpcs:ignore
	exit;
}

/** Export : format csv ou xlsx */
function mciepr_exporter( $format, $seg = array() ) {
	$lignes = mciepr_export_lignes( $seg );
	$nom    = 'prospection-contacts-' . wp_date( 'Y-m-d' );
	if ( 'xlsx' === $format ) {
		foreach ( $lignes as $i => $l ) { $lignes[ $i ] = array_map( function ( $v ) { $v = (string) $v; return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) ) ? "'" . $v : $v; }, $l ); }
		mciepr_xlsx_telecharger( $nom . '.xlsx', array( 'Contacts' => $lignes ), array( 'Contacts' => mciepr_largeurs() ) );
	}
	mciepr_csv_telecharger( $nom . '.csv', $lignes );
}

/** Modèle d'import : colonnes, 3 exemples (ignorés à l'import) et, en Excel, une feuille d'aide */
function mciepr_modele( $format ) {
	$cols   = mciepr_colonnes();
	$lignes = array(
		array_values( $cols ),
		array( 'camille.martin@example.org', 'Camille', 'Martin', '', 'Personne', 'Formatrice indépendante', '06 12 34 56 78', 'Dourdan', '91410', 'Formation', 'formation, essonne', 'Salon 2026', 'Intérêt légitime (prospection B2B)', 'Actif', 'Exemple : ligne ignorée à l\'import' ),
		array( 'secretariat@example.org', 'Jean', 'Durand', 'Lycée Exemple', 'Établissement', 'Proviseur', '01 23 45 67 89', 'Étampes', '91150', 'Éducation', 'lycées, bts sio', 'Annuaire de l\'éducation', 'Intérêt légitime (prospection B2B)', 'Actif', 'Exemple : ligne ignorée à l\'import' ),
		array( 'contact@example.org', '', '', 'Association Exemple', 'Organisme', 'Service informatique', '', 'Évry-Courcouronnes', '91000', 'Associatif', 'associations', 'Site web', 'Consentement', 'Actif', 'Exemple : ligne ignorée à l\'import' ),
	);
	if ( 'xlsx' === $format ) {
		$aide = array(
			array( 'Colonne', 'Obligatoire', 'Valeurs acceptées / conseils' ),
			array( 'E-mail', 'Oui', 'Une adresse par ligne. Les doublons sont regroupés ; une adresse désinscrite n\'est jamais réimportée.' ),
			array( 'Prénom, Nom', 'Non', 'Utilisés dans les e-mails avec {prenom} et {nom}.' ),
			array( 'Organisation', 'Non', 'Établissement, entreprise, association, collectivité… ({organisation}).' ),
			array( 'Type', 'Non', 'Personne, Établissement ou Organisme (école, lycée, université → Établissement ; entreprise, association, mairie → Organisme).' ),
			array( 'Fonction, Téléphone, Ville, Code postal, Secteur', 'Non', 'Texte libre. Ville / code postal et secteur servent à cibler les campagnes.' ),
			array( 'Étiquettes', 'Non', 'Mots séparés par des virgules (ex. « lycées, essonne ») : servent à cibler une campagne.' ),
			array( 'Source', 'Non', 'Origine du contact (salon, annuaire, site web…) : à conserver pour le RGPD.' ),
			array( 'Base légale', 'Non', 'Intérêt légitime (prospection B2B, adresse professionnelle) ou Consentement (obligatoire pour un particulier).' ),
			array( 'Statut', 'Non', 'Actif (par défaut), En pause, Désinscrit ou Adresse invalide.' ),
			array( 'Notes', 'Non', 'Texte libre.' ),
			array( '', '', '' ),
			array( 'Limite', '', 'Au plus ' . mciepr_max() . ' contacts au total.' ),
			array( 'Exemples', '', 'Les 3 lignes d\'exemple (adresses @example.org) sont ignorées à l\'import : remplacez-les par vos contacts.' ),
			array( 'Formats', '', 'Excel .xlsx ou CSV (séparateur point-virgule ou virgule, UTF-8 de préférence).' ),
		);
		mciepr_xlsx_telecharger( 'modele-prospection.xlsx', array( 'Contacts' => $lignes, 'Aide' => $aide ), array( 'Contacts' => mciepr_largeurs(), 'Aide' => array( 34, 12, 110 ) ) );
	}
	mciepr_csv_telecharger( 'modele-prospection.csv', $lignes );
}

/* ------------------------------------------------------------------ */
/* Segments                                                            */
/* ------------------------------------------------------------------ */
/** Segment nettoyé : types[], etiquette, ville, secteur, base, recherche */
function mciepr_segment( $s ) {
	$s = (array) $s;
	return array(
		'types'     => array_values( array_intersect( array_keys( mciepr_types() ), array_map( 'sanitize_key', (array) ( $s['types'] ?? array() ) ) ) ),
		'etiquette' => mb_strtolower( trim( sanitize_text_field( (string) ( $s['etiquette'] ?? '' ) ) ) ),
		'ville'     => trim( sanitize_text_field( (string) ( $s['ville'] ?? '' ) ) ),
		'secteur'   => trim( sanitize_text_field( (string) ( $s['secteur'] ?? '' ) ) ),
		'base'      => isset( mciepr_bases()[ $s['base'] ?? '' ] ) ? $s['base'] : '',
	);
}

/**
 * Clause WHERE d'un segment.
 *
 * @param array $seg       Segment.
 * @param bool  $actifs    Seulement les contacts actifs (envoi).
 * @return array array( sql, args )
 */
function mciepr_segment_sql( $seg, $actifs = true ) {
	global $wpdb;
	$seg  = mciepr_segment( $seg );
	$w    = array( '1=1' );
	$args = array();
	if ( $actifs ) { $w[] = "statut = 'actif'"; }
	if ( $seg['types'] ) {
		$w[]  = 'type IN (' . implode( ',', array_fill( 0, count( $seg['types'] ), '%s' ) ) . ')';
		$args = array_merge( $args, $seg['types'] );
	}
	if ( '' !== $seg['etiquette'] ) {
		$w[]    = "FIND_IN_SET(%s, etiquettes) > 0";
		$args[] = mciepr_etiquettes( $seg['etiquette'] );
	}
	if ( '' !== $seg['ville'] ) {
		$w[]    = '(ville LIKE %s OR code_postal LIKE %s)';
		$args[] = '%' . $wpdb->esc_like( $seg['ville'] ) . '%';
		$args[] = $wpdb->esc_like( $seg['ville'] ) . '%';
	}
	if ( '' !== $seg['secteur'] ) {
		$w[]    = 'secteur LIKE %s';
		$args[] = '%' . $wpdb->esc_like( $seg['secteur'] ) . '%';
	}
	if ( '' !== $seg['base'] ) {
		$w[]    = 'base = %s';
		$args[] = $seg['base'];
	}
	return array( implode( ' AND ', $w ), $args );
}

function mciepr_segment_compter( $seg ) {
	global $wpdb;
	list( $w, $args ) = mciepr_segment_sql( $seg );
	$sql = 'SELECT COUNT(*) FROM ' . mciepr_t( 'contacts' ) . " WHERE $w";
	return (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_var( $sql ) ); // phpcs:ignore
}

/** Étiquettes utilisées (pour les listes de choix) */
function mciepr_toutes_etiquettes() {
	global $wpdb;
	$t = array();
	foreach ( (array) $wpdb->get_col( 'SELECT etiquettes FROM ' . mciepr_t( 'contacts' ) . " WHERE etiquettes <> ''" ) as $e ) { // phpcs:ignore
		foreach ( explode( ',', $e ) as $x ) { if ( '' !== $x ) { $t[ $x ] = ( $t[ $x ] ?? 0 ) + 1; } }
	}
	ksort( $t );
	return $t;
}

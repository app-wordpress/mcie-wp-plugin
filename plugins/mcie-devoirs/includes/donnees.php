<?php
/**
 * MCIE Devoirs – données : types de contenus, réglages, droits, attribution, fichiers, journal, rappels.
 *
 * Trois types de contenus (non publics) :
 *  - mcied_modele : modèle de devoir (énoncé, barème, attendus, consignes de correction, options par défaut) ;
 *  - mcied_devoir : devoir donné (copie d'un modèle ou devoir libre) avec dates, attribution et options ;
 *  - mcied_rendu  : copie d'un élève (texte, fichiers), correction IA, note et commentaire de l'enseignant.
 */
defined( 'ABSPATH' ) || exit;

/* ======================================================================
 * Constantes de travail
 * ==================================================================== */

/** Portails : clé => libellé */
function mcied_portails() {
	return (array) apply_filters( 'mcied_portails', array(
		'sio1-sisr' => 'SIO1 · SISR',
		'sio2-sisr' => 'SIO2 · SISR',
		'sio1-slam' => 'SIO1 · SLAM',
		'sio2-slam' => 'SIO2 · SLAM',
	) );
}

/** Statuts d'un devoir */
function mcied_statuts_devoir() {
	return array( 'brouillon' => 'Brouillon', 'publie' => 'Ouvert', 'clos' => 'Clos', 'archive' => 'Archivé' );
}

/** Statuts d'une copie */
function mcied_statuts_rendu() {
	return array(
		'brouillon'  => 'Brouillon (non remis)',
		'remis'      => 'Remis',
		'correction' => 'Correction IA en cours',
		'corrige_ia' => 'Corrigé par l\'IA',
		'erreur_ia'  => 'Correction IA impossible',
		'valide'     => 'Note validée',
		'a_revoir'   => 'À refaire',
	);
}

/** Réglages avec valeurs par défaut */
function mcied_reglages( $k = null ) {
	$d = array(
		/* IA */
		'ia_actif'        => 1,
		'ia_fournisseur'  => 'anthropic',              // anthropic | openai | mistral | compatible
		'ia_modele'       => 'claude-sonnet-5-5',
		'ia_url'          => '',                       // point d'accès OpenAI-compatible (Ollama, LM Studio, serveur interne)
		'ia_temperature'  => 0.2,
		'ia_max_tokens'   => 2500,
		'ia_delai'        => 90,
		'ia_consignes'    => "Tu es correcteur de BTS SIO. Corrige avec bienveillance et exigence, en français. Justifie chaque point par un élément précis de la copie. N'invente pas ce que la copie ne contient pas. Signale les mots de passe en clair, les risques de sécurité et les éléments qui semblent copiés.",
		'ia_auto'         => 1,                        // corriger dès la remise
		'ia_detecter_ia'  => 1,                        // estimer si la copie semble rédigée par une IA
		'ia_regle'        => 1,                        // appliquer la règle de notation liée à la part rédigée par l'IA
		'ia_seuil'        => 50,                       // % jusqu'auquel la note n'est pas réduite
		'ia_zero'         => 100,                      // % à partir duquel la note vaut 0
		'ia_max_car'      => 60000,                    // longueur maximale de copie envoyée à l'IA
		/* Notes */
		'note_sur'        => 20,
		'note_visible'    => 'apres_validation',       // immediat | apres_validation | apres_echeance
		'arrondi'         => 0.5,
		/* Remise */
		'formats'         => 'pdf,docx,odt,txt,md,zip,png,jpg,sh,ps1,cmd,bat,py,php,sql,html,css,js,json,csv,xlsx,pka,pkt',
		'taille_max_mo'   => 20,
		'fichiers_max'    => 5,
		'tentatives'      => 1,
		'retard_toleres'  => 1,
		'penalite_jour'   => 1,                        // points par jour de retard
		'retard_max_j'    => 7,
		/* Anti-plagiat */
		'plagiat_actif'   => 1,
		'plagiat_seuil'   => 70,                       // % de similarité signalé
		/* E-mails */
		'mail_attribution'=> 1,
		'mail_rappel'     => 1,
		'rappels_j'       => '3,1',
		'mail_note'       => 1,
		'mail_enseignant' => 1,
		/* Droits */
		'roles_enseignant'=> array( 'administrator', 'editor' ),
		/* Confidentialité */
		'purge_mois'      => 24,
		'page_eleve'      => 'mes-devoirs',
	);
	$o = get_option( 'mcied_reglages', array() );
	$o = wp_parse_args( is_array( $o ) ? $o : array(), $d );
	return null === $k ? $o : ( $o[ $k ] ?? null );
}

/* ======================================================================
 * Types de contenus et droits
 * ==================================================================== */

add_action( 'init', function () {
	$base = array( 'public' => false, 'show_ui' => false, 'show_in_rest' => false, 'exclude_from_search' => true, 'publicly_queryable' => false, 'rewrite' => false, 'capability_type' => 'post', 'map_meta_cap' => true );
	register_post_type( 'mcied_modele', array_merge( $base, array( 'label' => 'Modèles de devoirs', 'supports' => array( 'title', 'editor', 'author', 'revisions' ) ) ) );
	register_post_type( 'mcied_devoir', array_merge( $base, array( 'label' => 'Devoirs', 'supports' => array( 'title', 'editor', 'author', 'revisions' ) ) ) );
	register_post_type( 'mcied_rendu', array_merge( $base, array( 'label' => 'Copies', 'supports' => array( 'title', 'editor', 'author' ) ) ) );
	add_rewrite_rule( '^' . preg_quote( mcied_reglages( 'page_eleve' ), '#' ) . '/?$', 'index.php?mcied_eleve=liste', 'top' );
	add_rewrite_rule( '^' . preg_quote( mcied_reglages( 'page_eleve' ), '#' ) . '/([0-9]+)/?$', 'index.php?mcied_eleve=$matches[1]', 'top' );
	if ( get_option( 'mcied_rw' ) !== MCIED_VERSION . mcied_reglages( 'page_eleve' ) ) { flush_rewrite_rules( false ); update_option( 'mcied_rw', MCIED_VERSION . mcied_reglages( 'page_eleve' ) ); }
} );
add_filter( 'query_vars', function ( $v ) { $v[] = 'mcied_eleve'; return $v; } );

/** L'utilisateur est-il enseignant (gestion des devoirs) ? */
function mcied_est_enseignant( $uid = 0 ) {
	$uid = $uid ? (int) $uid : get_current_user_id();
	if ( ! $uid ) { return false; }
	if ( user_can( $uid, 'manage_options' ) || user_can( $uid, 'mcied_gerer' ) ) { return true; }
	$u = get_userdata( $uid );
	return $u && array_intersect( (array) $u->roles, (array) mcied_reglages( 'roles_enseignant' ) );
}

function mcied_activation() {
	foreach ( (array) mcied_reglages( 'roles_enseignant' ) as $r ) { $role = get_role( $r ); if ( $role ) { $role->add_cap( 'mcied_gerer' ); } }
	if ( ! wp_next_scheduled( 'mcied_quotidien' ) ) { wp_schedule_event( time() + 300, 'hourly', 'mcied_quotidien' ); }
	mcied_dossier();
	if ( ! get_option( 'mcied_modeles_installes' ) ) { mcied_installer_modeles(); }
	delete_option( 'mcied_rw' );
}

/* ======================================================================
 * Méta-données
 * ==================================================================== */

/** Champs d'un modèle / d'un devoir et valeurs par défaut */
function mcied_champs() {
	return array(
		'portails'     => array(),          // portails concernés
		'matiere'      => '',
		'duree'        => '1 mois',
		'modalite'     => 'individuel',      // individuel | binome | groupe
		'competences'  => '',
		'tags'         => '',
		'bareme'       => array(),          // [ { id, libelle, points, description } ]
		'attendus'     => '',               // corrigé / éléments attendus (jamais montrés à l'élève)
		'consignes_ia' => '',               // consignes de correction propres au devoir
		'consignes'    => '',               // consignes de remise affichées à l'élève
		'pdf'          => '',               // URL de l'énoncé PDF (portail)
		'formats'      => '',               // vide : réglage général
		'tentatives'   => 0,                // 0 : réglage général
		'texte_requis' => 0,
		'fichier_requis'=> 0,
	);
}

/** Champs propres à un devoir donné */
function mcied_champs_devoir() {
	return array(
		'modele'       => 0,
		'statut'       => 'brouillon',
		'ouverture'    => 0,
		'echeance'     => 0,
		'cibles_users' => array(),
		'cibles_roles' => array(),
		'cibles_groupes' => array(),
		'cibles_portails' => array(),
		'tous'         => 0,
		'ia_auto'      => -1,               // -1 : réglage général
		'note_visible' => '',               // '' : réglage général
		'penalite_jour'=> -1,
		'retard_max_j' => -1,
		'note_sur'     => 0,
		'coef'         => 1,
		'publier_correction' => 0,          // montrer les attendus après l'échéance
	);
}

function mcied_meta( $post_id, $k, $defaut = null ) {
	$v = get_post_meta( $post_id, '_mcied_' . $k, true );
	if ( '' === $v || null === $v ) {
		$all = array_merge( mcied_champs(), mcied_champs_devoir() );
		return null !== $defaut ? $defaut : ( $all[ $k ] ?? '' );
	}
	return $v;
}

function mcied_set_meta( $post_id, $k, $v ) { update_post_meta( $post_id, '_mcied_' . $k, $v ); }

/** Total du barème */
function mcied_bareme_total( $bareme ) {
	$t = 0;
	foreach ( (array) $bareme as $c ) { $t += (float) ( $c['points'] ?? 0 ); }
	return $t;
}

/** Valeur effective d'une option d'un devoir (option du devoir, sinon réglage général) */
function mcied_opt( $devoir_id, $k ) {
	$v = mcied_meta( $devoir_id, $k );
	switch ( $k ) {
		case 'ia_auto':       return (int) $v >= 0 ? (int) $v : (int) mcied_reglages( 'ia_auto' );
		case 'note_visible':  return '' !== (string) $v ? $v : mcied_reglages( 'note_visible' );
		case 'penalite_jour': return (float) $v >= 0 ? (float) $v : (float) mcied_reglages( 'penalite_jour' );
		case 'retard_max_j':  return (int) $v >= 0 ? (int) $v : (int) mcied_reglages( 'retard_max_j' );
		case 'note_sur':      return (float) $v > 0 ? (float) $v : (float) mcied_reglages( 'note_sur' );
		case 'tentatives':    return (int) $v > 0 ? (int) $v : (int) mcied_reglages( 'tentatives' );
		case 'formats':       return '' !== trim( (string) $v ) ? $v : mcied_reglages( 'formats' );
	}
	return $v;
}

/* ======================================================================
 * Attribution
 * ==================================================================== */

/** Groupes disponibles : cn => libellé (MCIE LDAP si présent, sinon groupes de promotion) */
function mcied_groupes() {
	$c = get_transient( 'mcied_groupes' );
	if ( is_array( $c ) ) { return $c; }
	$out = array();
	if ( function_exists( 'mcie_adm_ldap_groups' ) ) {
		foreach ( (array) mcie_adm_ldap_groups() as $cn => $desc ) { $out[ $cn ] = $desc ? $cn . ' – ' . $desc : $cn; }
	}
	$out = (array) apply_filters( 'mcied_groupes', $out );
	ksort( $out );
	set_transient( 'mcied_groupes', $out, HOUR_IN_SECONDS );
	return $out;
}

/** Groupes LDAP d'un compte (cache 6 h) */
function mcied_groupes_compte( $uid ) {
	$k = 'mcied_gu_' . (int) $uid;
	$c = get_transient( $k );
	if ( is_array( $c ) ) { return $c; }
	$out = array();
	if ( function_exists( 'mciel_wp_ldap_ids' ) && function_exists( 'mciel_connect' ) && function_exists( 'mciel_ldap_groups' ) && function_exists( 'mciel_user_groups' ) ) {
		$ids = mciel_wp_ldap_ids( (int) $uid );
		if ( $ids ) {
			$conn = mciel_connect( true );
			if ( $conn && ! is_wp_error( $conn ) ) {
				$out = array_map( 'strtolower', (array) mciel_user_groups( mciel_ldap_groups( $conn ), $ids[0], $ids[1] ) );
				@ldap_unbind( $conn ); // phpcs:ignore
			}
		}
	}
	$out = (array) apply_filters( 'mcied_groupes_compte', $out, $uid );
	set_transient( $k, $out, 6 * HOUR_IN_SECONDS );
	return $out;
}

/** Portails d'un compte (promotion déclarée, filtre mcied_portails_compte) */
function mcied_portails_compte( $uid ) {
	$p = array();
	$classe = strtolower( (string) get_user_meta( $uid, 'mcie_classe', true ) . ' ' . (string) get_user_meta( $uid, 'mciel_classe', true ) );
	foreach ( array( 'sisr 1' => 'sio1-sisr', 'sisr1' => 'sio1-sisr', 'sisr 2' => 'sio2-sisr', 'sisr2' => 'sio2-sisr', 'slam 1' => 'sio1-slam', 'slam1' => 'sio1-slam', 'slam 2' => 'sio2-slam', 'slam2' => 'sio2-slam' ) as $m => $k ) {
		if ( false !== strpos( $classe, $m ) ) { $p[] = $k; }
	}
	foreach ( mcied_groupes_compte( $uid ) as $g ) {
		if ( preg_match( '/(sisr|slam)\s*-?([12])/', $g, $m ) ) { $p[] = 'sio' . $m[2] . '-' . $m[1]; }
	}
	return array_values( array_unique( (array) apply_filters( 'mcied_portails_compte', $p, $uid ) ) );
}

/** Le devoir est-il attribué à ce compte ? */
function mcied_attribue( $devoir_id, $uid ) {
	$uid = (int) $uid;
	if ( ! $uid ) { return false; }
	if ( (int) mcied_meta( $devoir_id, 'tous' ) ) { return true; }
	if ( in_array( $uid, array_map( 'intval', (array) mcied_meta( $devoir_id, 'cibles_users' ) ), true ) ) { return true; }
	$u = get_userdata( $uid );
	if ( $u && array_intersect( (array) $u->roles, (array) mcied_meta( $devoir_id, 'cibles_roles' ) ) ) { return true; }
	$g = array_map( 'strtolower', (array) mcied_meta( $devoir_id, 'cibles_groupes' ) );
	if ( $g && array_intersect( $g, mcied_groupes_compte( $uid ) ) ) { return true; }
	$p = (array) mcied_meta( $devoir_id, 'cibles_portails' );
	if ( $p && array_intersect( $p, mcied_portails_compte( $uid ) ) ) { return true; }
	return (bool) apply_filters( 'mcied_attribue', false, $devoir_id, $uid );
}

/** Comptes visés par un devoir (pour les e-mails et le suivi) : liste d'IDs */
function mcied_destinataires( $devoir_id ) {
	$ids = array_map( 'intval', (array) mcied_meta( $devoir_id, 'cibles_users' ) );
	$roles = (array) mcied_meta( $devoir_id, 'cibles_roles' );
	if ( $roles ) { $ids = array_merge( $ids, get_users( array( 'role__in' => $roles, 'fields' => 'ID', 'number' => 2000 ) ) ); }
	if ( (int) mcied_meta( $devoir_id, 'tous' ) || mcied_meta( $devoir_id, 'cibles_groupes' ) || mcied_meta( $devoir_id, 'cibles_portails' ) ) {
		foreach ( get_users( array( 'fields' => 'ID', 'number' => 2000 ) ) as $id ) {
			if ( mcied_attribue( $devoir_id, (int) $id ) ) { $ids[] = (int) $id; }
		}
	}
	return array_values( array_unique( array_map( 'intval', $ids ) ) );
}

/** Devoirs ouverts attribués à un compte */
function mcied_devoirs_de( $uid, $statuts = array( 'publie', 'clos' ) ) {
	$q = get_posts( array( 'post_type' => 'mcied_devoir', 'post_status' => 'any', 'numberposts' => 500, 'meta_key' => '_mcied_echeance', 'orderby' => 'meta_value_num', 'order' => 'ASC' ) );
	return array_values( array_filter( $q, function ( $d ) use ( $uid, $statuts ) {
		return in_array( mcied_meta( $d->ID, 'statut' ), $statuts, true ) && mcied_attribue( $d->ID, $uid ) && ( ! (int) mcied_meta( $d->ID, 'ouverture' ) || (int) mcied_meta( $d->ID, 'ouverture' ) <= time() );
	} ) );
}

/* ======================================================================
 * Copies
 * ==================================================================== */

/** Copies d'un élève pour un devoir (plus récente d'abord) */
function mcied_rendus( $devoir_id, $uid = 0 ) {
	$args = array( 'post_type' => 'mcied_rendu', 'post_status' => 'any', 'numberposts' => -1, 'post_parent' => (int) $devoir_id, 'orderby' => 'date', 'order' => 'DESC' );
	if ( $uid ) { $args['author'] = (int) $uid; }
	return get_posts( $args );
}

/** Copie la plus récente remise (hors brouillon) */
function mcied_rendu_courant( $devoir_id, $uid ) {
	foreach ( mcied_rendus( $devoir_id, $uid ) as $r ) { if ( 'brouillon' !== mcied_meta( $r->ID, 'statut_rendu', 'brouillon' ) ) { return $r; } }
	return null;
}

/** Jours de retard (arrondis au jour supérieur) à une date de remise */
function mcied_retard_jours( $devoir_id, $ts ) {
	$e = (int) mcied_meta( $devoir_id, 'echeance' );
	return ( $e && $ts > $e ) ? (int) ceil( ( $ts - $e ) / DAY_IN_SECONDS ) : 0;
}

/** Note finale d'une copie : note de l'enseignant si saisie, sinon note IA, moins la pénalité de retard */
function mcied_note_finale( $rendu_id ) {
	$ens = get_post_meta( $rendu_id, '_mcied_note_ens', true );
	$ia  = get_post_meta( $rendu_id, '_mcied_note_ia', true );
	$n   = '' !== $ens ? (float) $ens : ( '' !== $ia ? (float) $ia : null );
	if ( null === $n ) { return null; }
	$d   = (int) wp_get_post_parent_id( $rendu_id );
	$n  *= mcied_facteur_ia( $rendu_id );
	if ( ! get_post_meta( $rendu_id, '_mcied_sans_penalite', true ) ) { $n -= mcied_retard_jours( $d, (int) get_post_meta( $rendu_id, '_mcied_remis_le', true ) ) * mcied_opt( $d, 'penalite_jour' ); }
	$sur = mcied_opt( $d, 'note_sur' );
	$ar  = (float) mcied_reglages( 'arrondi' );
	$n   = max( 0, min( $sur, $n ) );
	return $ar > 0 ? round( $n / $ar ) * $ar : round( $n, 2 );
}

/**
 * Règle de notation liée à l'IA : part de la copie entièrement rédigée par une IA (0 à 1, estimée à la correction,
 * modifiable par l'enseignant). Jusqu'au seuil (50 %) : note entière ; au-delà, réduction proportionnelle
 * jusqu'à 0 au plafond (100 %). Ex. : 60 % → 80 % de la note, 70 % → 60 %, 80 % → 40 %, 90 % → 20 %, 100 % → 0.
 */
function mcied_part_ia( $rendu_id ) {
	$m = get_post_meta( $rendu_id, '_mcied_part_ia_ens', true );
	if ( '' !== $m ) { return max( 0, min( 1, (float) $m / 100 ) ); }
	$c = (array) get_post_meta( $rendu_id, '_mcied_correction', true );
	return isset( $c['redige_par_ia'] ) ? max( 0, min( 1, (float) $c['redige_par_ia'] ) ) : 0;
}
function mcied_facteur_ia( $rendu_id ) {
	if ( ! (int) mcied_reglages( 'ia_regle' ) || get_post_meta( $rendu_id, '_mcied_sans_reduction_ia', true ) ) { return 1; }
	$p = 100 * mcied_part_ia( $rendu_id );
	$s = (float) mcied_reglages( 'ia_seuil' ); $z = max( $s + 1, (float) mcied_reglages( 'ia_zero' ) );
	if ( $p <= $s ) { return 1; }
	if ( $p >= $z ) { return 0; }
	return round( ( $z - $p ) / ( $z - $s ), 4 );
}

/** L'élève peut-il voir sa note ? */
function mcied_note_visible( $rendu_id ) {
	$d = (int) wp_get_post_parent_id( $rendu_id );
	switch ( mcied_opt( $d, 'note_visible' ) ) {
		case 'immediat':       return true;
		case 'apres_echeance': return (int) mcied_meta( $d, 'echeance' ) < time() && in_array( mcied_meta( $rendu_id, 'statut_rendu' ), array( 'corrige_ia', 'valide' ), true );
		default:               return 'valide' === mcied_meta( $rendu_id, 'statut_rendu' );
	}
}

/* ======================================================================
 * Fichiers des copies (hors de la racine publique : accès contrôlé)
 * ==================================================================== */

function mcied_dossier() {
	$u = wp_upload_dir();
	$d = trailingslashit( $u['basedir'] ) . 'mcie-devoirs';
	if ( ! is_dir( $d ) ) {
		wp_mkdir_p( $d );
		@file_put_contents( $d . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		@file_put_contents( $d . '/index.php', "<?php // Silence.\n" ); // phpcs:ignore
	}
	return $d;
}

/** Enregistre les fichiers envoyés pour une copie. Retourne array( fichiers, erreurs ) */
function mcied_enregistrer_fichiers( $rendu_id, $devoir_id, $files ) {
	$ok = array(); $err = array();
	if ( empty( $files['name'] ) ) { return array( $ok, $err ); }
	$formats = array_filter( array_map( 'trim', explode( ',', strtolower( (string) mcied_opt( $devoir_id, 'formats' ) ) ) ) );
	$max     = (float) mcied_reglages( 'taille_max_mo' ) * 1048576;
	$nb      = (int) mcied_reglages( 'fichiers_max' );
	$dir     = mcied_dossier() . '/' . (int) $devoir_id . '/' . (int) $rendu_id;
	wp_mkdir_p( $dir );
	foreach ( (array) $files['name'] as $i => $nom ) {
		if ( '' === (string) $nom ) { continue; }
		if ( count( $ok ) >= $nb ) { $err[] = sprintf( '%s : %d fichiers au plus.', $nom, $nb ); continue; }
		if ( UPLOAD_ERR_OK !== (int) $files['error'][ $i ] || ! is_uploaded_file( $files['tmp_name'][ $i ] ) ) { $err[] = $nom . ' : envoi incomplet.'; continue; }
		$ext = strtolower( pathinfo( $nom, PATHINFO_EXTENSION ) );
		if ( $formats && ! in_array( $ext, $formats, true ) ) { $err[] = $nom . ' : format non accepté (' . implode( ', ', $formats ) . ').'; continue; }
		if ( $files['size'][ $i ] > $max ) { $err[] = $nom . ' : fichier trop lourd (' . size_format( $max ) . ' au plus).'; continue; }
		$sur = sanitize_file_name( $nom );
		$dst = $dir . '/' . wp_unique_filename( $dir, $sur );
		if ( ! @move_uploaded_file( $files['tmp_name'][ $i ], $dst ) ) { $err[] = $nom . ' : enregistrement impossible.'; continue; } // phpcs:ignore
		$ok[] = array( 'nom' => $nom, 'chemin' => $dst, 'taille' => (int) filesize( $dst ), 'type' => $ext );
	}
	return array( $ok, $err );
}

/** URL de téléchargement contrôlé d'un fichier de copie */
function mcied_fichier_url( $rendu_id, $i ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=mcied_fichier&r=' . (int) $rendu_id . '&i=' . (int) $i ), 'mcied_fichier_' . (int) $rendu_id );
}

add_action( 'admin_post_mcied_fichier', function () {
	$r = (int) ( $_GET['r'] ?? 0 ); $i = (int) ( $_GET['i'] ?? 0 );
	check_admin_referer( 'mcied_fichier_' . $r );
	$p = get_post( $r );
	if ( ! $p || 'mcied_rendu' !== $p->post_type || ( (int) $p->post_author !== get_current_user_id() && ! mcied_est_enseignant() ) ) { wp_die( 'Accès refusé.', 403 ); }
	$f = (array) get_post_meta( $r, '_mcied_fichiers', true );
	if ( empty( $f[ $i ]['chemin'] ) || ! is_file( $f[ $i ]['chemin'] ) || 0 !== strpos( wp_normalize_path( $f[ $i ]['chemin'] ), wp_normalize_path( mcied_dossier() ) ) ) { wp_die( 'Fichier introuvable.', 404 ); }
	nocache_headers();
	header( 'Content-Type: application/octet-stream' );
	header( 'Content-Disposition: attachment; filename="' . rawurlencode( $f[ $i ]['nom'] ) . '"; filename*=UTF-8\'\'' . rawurlencode( $f[ $i ]['nom'] ) );
	header( 'Content-Length: ' . filesize( $f[ $i ]['chemin'] ) );
	while ( ob_get_level() ) { ob_end_clean(); }
	readfile( $f[ $i ]['chemin'] ); // phpcs:ignore
	exit;
} );

/** Texte lisible des fichiers d'une copie (pour l'IA et l'anti-plagiat) */
function mcied_texte_fichiers( $fichiers ) {
	$txt = '';
	$texte = array( 'txt', 'md', 'sh', 'ps1', 'psm1', 'cmd', 'bat', 'py', 'php', 'sql', 'html', 'htm', 'css', 'js', 'json', 'csv', 'xml', 'yml', 'yaml', 'conf', 'cfg', 'ini', 'log', 'java', 'c', 'cpp', 'cs' );
	foreach ( (array) $fichiers as $f ) {
		if ( empty( $f['chemin'] ) || ! is_readable( $f['chemin'] ) ) { continue; }
		$ext = strtolower( (string) $f['type'] );
		$t   = '';
		if ( in_array( $ext, $texte, true ) ) {
			$t = (string) file_get_contents( $f['chemin'], false, null, 0, 400000 ); // phpcs:ignore
		} elseif ( in_array( $ext, array( 'docx', 'odt' ), true ) && class_exists( 'ZipArchive' ) ) {
			$z = new ZipArchive();
			if ( true === $z->open( $f['chemin'] ) ) {
				$x = $z->getFromName( 'docx' === $ext ? 'word/document.xml' : 'content.xml' );
				$z->close();
				if ( $x ) { $t = html_entity_decode( wp_strip_all_tags( preg_replace( '#</(w:p|text:p|text:h)>#', "\n", $x ) ), ENT_QUOTES | ENT_XML1, 'UTF-8' ); }
			}
		} elseif ( 'pdf' === $ext ) {
			$t = mcied_texte_pdf( $f['chemin'] );
		} elseif ( 'zip' === $ext && class_exists( 'ZipArchive' ) ) {
			$z = new ZipArchive();
			if ( true === $z->open( $f['chemin'] ) ) {
				for ( $k = 0; $k < min( 60, $z->numFiles ); $k++ ) {
					$n = $z->getNameIndex( $k );
					if ( in_array( strtolower( pathinfo( $n, PATHINFO_EXTENSION ) ), $texte, true ) ) { $t .= "\n--- " . $n . " ---\n" . substr( (string) $z->getFromIndex( $k ), 0, 30000 ); }
				}
				$z->close();
			}
		}
		if ( '' !== trim( $t ) ) { $txt .= "\n\n===== Fichier : " . $f['nom'] . " =====\n" . trim( $t ); }
	}
	return $txt;
}

/** Extraction simple du texte d'un PDF (pdftotext si présent, sinon flux texte non compressés ou compressés en Flate) */
function mcied_texte_pdf( $chemin ) {
	if ( function_exists( 'shell_exec' ) && ! in_array( 'shell_exec', array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) ), true ) ) {
		$bin = trim( (string) @shell_exec( 'command -v pdftotext 2>/dev/null' ) ); // phpcs:ignore
		if ( $bin ) { $t = (string) @shell_exec( escapeshellcmd( $bin ) . ' -layout -q ' . escapeshellarg( $chemin ) . ' - 2>/dev/null' ); if ( '' !== trim( $t ) ) { return $t; } } // phpcs:ignore
	}
	$raw = (string) file_get_contents( $chemin, false, null, 0, 8000000 ); // phpcs:ignore
	$out = '';
	if ( preg_match_all( '#stream\r?\n(.*?)\r?\nendstream#s', $raw, $m ) ) {
		foreach ( $m[1] as $s ) {
			$d = @gzuncompress( $s ); // phpcs:ignore
			if ( false === $d ) { $d = $s; }
			if ( preg_match_all( '#\((.*?)(?<!\\\\)\)\s*Tj|\[(.*?)\]\s*TJ#s', $d, $mm ) ) {
				foreach ( $mm[0] as $frag ) {
					if ( preg_match_all( '#\(((?:\\\\.|[^\\\\)])*)\)#s', $frag, $p ) ) { $out .= implode( '', array_map( 'stripcslashes', $p[1] ) ); }
					$out .= ' ';
				}
				$out .= "\n";
			}
		}
	}
	return trim( preg_replace( '/[^\P{C}\n\t]/u', '', (string) @iconv( 'UTF-8', 'UTF-8//IGNORE', $out ) ) );
}

/* ======================================================================
 * Anti-plagiat : similarité entre copies d'un même devoir
 * ==================================================================== */

function mcied_empreinte( $texte ) {
	$t = strtolower( remove_accents( (string) $texte ) );
	$t = preg_replace( '/[^a-z0-9]+/', ' ', $t );
	$w = array_values( array_filter( explode( ' ', $t ), function ( $x ) { return strlen( $x ) > 2; } ) );
	$g = array();
	for ( $i = 0; $i + 4 < count( $w ); $i++ ) { $g[ crc32( implode( ' ', array_slice( $w, $i, 5 ) ) ) ] = 1; }
	return array_keys( $g );
}

/** Copie la plus proche parmi les autres copies du devoir : array( rendu_id, pourcentage ) */
function mcied_plagiat( $rendu_id ) {
	$d  = (int) wp_get_post_parent_id( $rendu_id );
	$a  = (array) get_post_meta( $rendu_id, '_mcied_empreinte', true );
	if ( count( $a ) < 20 ) { return array( 0, 0 ); }
	$best = array( 0, 0 );
	$me   = (int) get_post_field( 'post_author', $rendu_id );
	foreach ( mcied_rendus( $d ) as $r ) {
		if ( (int) $r->ID === (int) $rendu_id || (int) $r->post_author === $me ) { continue; }
		$b = (array) get_post_meta( $r->ID, '_mcied_empreinte', true );
		if ( count( $b ) < 20 ) { continue; }
		$p = (int) round( 100 * count( array_intersect( $a, $b ) ) / max( 1, min( count( $a ), count( $b ) ) ) );
		if ( $p > $best[1] ) { $best = array( (int) $r->ID, $p ); }
	}
	return $best;
}

/* ======================================================================
 * Journal
 * ==================================================================== */

function mcied_log( $quoi, $objet = 0, $detail = '' ) {
	$l = get_option( 'mcied_journal', array() );
	if ( ! is_array( $l ) ) { $l = array(); }
	array_unshift( $l, array( 't' => time(), 'u' => get_current_user_id(), 'q' => $quoi, 'o' => (int) $objet, 'd' => mb_substr( (string) $detail, 0, 300 ) ) );
	update_option( 'mcied_journal', array_slice( $l, 0, 500 ), false );
}

/* ======================================================================
 * E-mails
 * ==================================================================== */

function mcied_mail( $uid, $sujet, $corps ) {
	$u = get_userdata( (int) $uid );
	if ( ! $u || ! is_email( $u->user_email ) ) { return false; }
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	return wp_mail( $u->user_email, '[' . $site . '] ' . $sujet, "Bonjour " . $u->display_name . ",\n\n" . $corps . "\n\nMes devoirs : " . mcied_url_eleve() . "\n" );
}

/** Rappels avant l'échéance, clôture automatique, purge (toutes les heures) */
add_action( 'mcied_quotidien', function () {
	$jours = array_filter( array_map( 'intval', explode( ',', (string) mcied_reglages( 'rappels_j' ) ) ) );
	foreach ( get_posts( array( 'post_type' => 'mcied_devoir', 'post_status' => 'any', 'numberposts' => 300 ) ) as $d ) {
		$st = mcied_meta( $d->ID, 'statut' );
		$e  = (int) mcied_meta( $d->ID, 'echeance' );
		/* clôture après le délai de retard toléré */
		if ( 'publie' === $st && $e && time() > $e + ( (int) mcied_reglages( 'retard_toleres' ) ? mcied_opt( $d->ID, 'retard_max_j' ) : 0 ) * DAY_IN_SECONDS ) {
			mcied_set_meta( $d->ID, 'statut', 'clos' ); mcied_log( 'Devoir clos automatiquement', $d->ID, $d->post_title ); continue;
		}
		if ( 'publie' !== $st || ! $e || ! mcied_reglages( 'mail_rappel' ) ) { continue; }
		$fait = (array) get_post_meta( $d->ID, '_mcied_rappels', true );
		foreach ( $jours as $j ) {
			if ( in_array( $j, $fait, true ) || $e - time() > $j * DAY_IN_SECONDS || $e < time() ) { continue; }
			foreach ( mcied_destinataires( $d->ID ) as $uid ) {
				if ( mcied_rendu_courant( $d->ID, $uid ) ) { continue; }
				mcied_mail( $uid, sprintf( 'Rappel : « %s » à rendre le %s', $d->post_title, wp_date( 'j F Y à H:i', $e ) ), sprintf( "Le devoir « %s » est à rendre le %s. Vous ne l'avez pas encore remis.", $d->post_title, wp_date( 'j F Y à H:i', $e ) ) );
			}
			$fait[] = $j;
		}
		update_post_meta( $d->ID, '_mcied_rappels', $fait );
	}
	/* purge des copies anciennes (RGPD) */
	$mois = (int) mcied_reglages( 'purge_mois' );
	if ( $mois > 0 && ! get_transient( 'mcied_purge' ) ) {
		set_transient( 'mcied_purge', 1, DAY_IN_SECONDS );
		foreach ( get_posts( array( 'post_type' => 'mcied_rendu', 'post_status' => 'any', 'numberposts' => 200, 'date_query' => array( array( 'before' => $mois . ' months ago' ) ) ) ) as $r ) { mcied_supprimer_rendu( $r->ID ); }
	}
} );

/** Supprime une copie et ses fichiers */
function mcied_supprimer_rendu( $rendu_id ) {
	foreach ( (array) get_post_meta( $rendu_id, '_mcied_fichiers', true ) as $f ) { if ( ! empty( $f['chemin'] ) && is_file( $f['chemin'] ) ) { @unlink( $f['chemin'] ); } } // phpcs:ignore
	$d = mcied_dossier() . '/' . (int) wp_get_post_parent_id( $rendu_id ) . '/' . (int) $rendu_id;
	if ( is_dir( $d ) ) { @rmdir( $d ); } // phpcs:ignore
	wp_delete_post( $rendu_id, true );
}

/* ======================================================================
 * Modèles fournis à l'installation
 * ==================================================================== */

function mcied_installer_modeles() {
	$b4 = function ( $a, $b, $c, $d ) { return array( array( 'id' => 'c1', 'libelle' => $a[0], 'points' => $a[1], 'description' => $a[2] ), array( 'id' => 'c2', 'libelle' => $b[0], 'points' => $b[1], 'description' => $b[2] ), array( 'id' => 'c3', 'libelle' => $c[0], 'points' => $c[1], 'description' => $c[2] ), array( 'id' => 'c4', 'libelle' => $d[0], 'points' => $d[1], 'description' => $d[2] ) ); };
	$modeles = array(
		array( 'Devoir technique SISR – mise en service d\'un service réseau', array( 'sio1-sisr', 'sio2-sisr' ),
			"<p>Mettre en service le service demandé dans l'infrastructure INFRAMCIE (exemple.lan), le tester et le documenter.</p><ol><li>Préparer la machine et le plan d'adressage.</li><li>Installer et configurer le service.</li><li>Tester avec des preuves (captures, sorties de commandes).</li><li>Rédiger la procédure et le dossier.</li></ol>",
			$b4( array( 'Configuration du service', 8, 'Le service est installé, configuré selon le cahier des charges et fonctionne.' ), array( 'Tests et preuves', 5, 'Tests identifiés, captures ou sorties de commandes datées, résultats attendus et obtenus.' ), array( 'Procédure et dossier', 5, 'Procédure reproductible, schéma, tableau d\'adressage, sans mot de passe en clair.' ), array( 'Sécurité et bonnes pratiques', 2, 'Comptes nominatifs, droits minimaux, sauvegarde de la configuration.' ) ),
			"Le service répond depuis un poste du VLAN 20 ; la configuration est exportée ; la procédure permet de reproduire l'installation ; aucun mot de passe en clair." ),
		array( 'Devoir de développement SLAM – fonctionnalité d\'application web', array( 'sio1-slam', 'sio2-slam' ),
			"<p>Réaliser une fonctionnalité de l'application MC-Interventions : analyse, code, tests et documentation. Le code est remis dans un zip ou un lien vers le dépôt Git.</p>",
			$b4( array( 'Analyse et conception', 4, 'Cas d\'utilisation, modèle de données ou maquette cohérents avec le besoin.' ), array( 'Code fonctionnel', 8, 'La fonctionnalité marche, code lisible, requêtes préparées, validation des saisies.' ), array( 'Tests', 4, 'Jeu d\'essai, tests unitaires ou fiches de recette.' ), array( 'Sécurité et qualité', 4, 'Échappement des sorties, gestion des erreurs, commits réguliers, pas de secret dans le dépôt.' ) ),
			"Requêtes préparées PDO ; échappement htmlspecialchars ; contrôle des droits ; tests de recette passés." ),
		array( 'Compte rendu de TP', array(),
			"<p>Rendre le compte rendu du TP : objectifs, environnement, étapes réalisées, résultats, difficultés et conclusion.</p>",
			$b4( array( 'Contexte et objectifs', 3, 'Objectifs reformulés, environnement décrit.' ), array( 'Démarche', 7, 'Étapes complètes, commandes et paramètres justifiés.' ), array( 'Résultats et preuves', 6, 'Résultats vérifiables, captures légendées.' ), array( 'Analyse et rédaction', 4, 'Difficultés analysées, conclusion, orthographe et mise en forme.' ) ),
			'' ),
		array( 'Script d\'administration (Bash, PowerShell ou Batch)', array( 'sio1-sisr', 'sio2-sisr' ),
			"<p>Écrire un script commenté qui automatise la tâche demandée, avec une capture de son exécution et une courte note d'utilisation.</p>",
			$b4( array( 'Fonctionnement', 8, 'Le script fait ce qui est demandé, y compris dans les cas limites.' ), array( 'Robustesse', 5, 'Contrôle des arguments et des erreurs, codes de retour, journalisation.' ), array( 'Lisibilité', 4, 'En-tête, commentaires, noms clairs, fonctions.' ), array( 'Sécurité', 3, 'Aucun mot de passe en clair, droits minimaux, mode simulation si le script modifie le système.' ) ),
			"Bash : set -euo pipefail, variables entre guillemets. PowerShell : param() validé, try/catch, -WhatIf. Batch : setlocal, guillemets, exit /b." ),
		array( 'Questions de cours', array(),
			"<p>Répondre aux questions suivantes de façon précise et argumentée.</p><ol><li>…</li><li>…</li></ol>",
			$b4( array( 'Exactitude', 10, 'Réponses justes.' ), array( 'Précision', 5, 'Vocabulaire technique exact, exemples.' ), array( 'Argumentation', 3, 'Réponses justifiées.' ), array( 'Rédaction', 2, 'Clarté et orthographe.' ) ),
			'' ),
	);
	foreach ( $modeles as $m ) {
		$id = wp_insert_post( array( 'post_type' => 'mcied_modele', 'post_status' => 'publish', 'post_title' => $m[0], 'post_content' => $m[2], 'post_author' => get_current_user_id() ?: 1 ) );
		if ( ! $id || is_wp_error( $id ) ) { continue; }
		mcied_set_meta( $id, 'portails', $m[1] );
		mcied_set_meta( $id, 'bareme', $m[3] );
		mcied_set_meta( $id, 'attendus', $m[4] );
		mcied_set_meta( $id, 'duree', '2 semaines' );
	}
	update_option( 'mcied_modeles_installes', 1, false );
}

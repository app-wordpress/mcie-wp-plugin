<?php
/**
 * MCIE Assistance – solutions types du support (niveaux 1, 2 et 3) ajoutées à la base de connaissances.
 *
 * Source : data/kb-modeles.txt. Chaque solution devient un ticket « clos » marqué comme modèle
 * (_mciea_modele = identifiant), sans demandeur, avec son niveau (_mciea_niveau = 1, 2 ou 3).
 * Import automatique une fois (puis à chaque nouvelle version du fichier) ; les fiches déjà
 * importées ne sont pas dupliquées et celles modifiées par un technicien ne sont pas écrasées.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* 2 : tickets d'exemple complets (demandeur, technicien, fil d'échanges, dates) visibles dans la file */
define( 'MCIEA_MODELES_DATA', '3' ); /* 3 : groupe d'affectation */

function mciea_niveaux() {
	return array( '1' => 'Niveau 1', '2' => 'Niveau 2', '3' => 'Niveau 3' );
}
function mciea_niveau_aide() {
	return array(
		'1' => 'Utilisateur et support de proximité',
		'2' => 'Technicien : poste, réseau, comptes',
		'3' => 'Administrateur : serveurs, annuaire, sécurité',
	);
}

/** Lit le fichier des solutions types */
function mciea_modeles_parse() {
	$file = MCIEA_DIR . 'data/kb-modeles.txt';
	if ( ! is_readable( $file ) ) { return array(); }
	$out = array();
	$cur = null;
	$sol = false;
	$push = function () use ( &$out, &$cur ) { if ( $cur ) { $out[ $cur['id'] ] = $cur; } };
	foreach ( preg_split( '/\r\n|\r|\n/', (string) file_get_contents( $file ) ) as $l ) { // phpcs:ignore
		if ( 0 === strpos( $l, '### ' ) ) {
			$push();
			$p   = array_map( 'trim', explode( '|', substr( $l, 4 ) ) );
			$cur = array( 'id' => $p[0], 'niveau' => $p[1] ?? '1', 'cat' => $p[2] ?? 'Autre', 'type' => $p[3] ?? 'incident', 'statut' => $p[4] ?? '', 'titre' => '', 'probleme' => '', 'solution' => array() );
			$sol = false;
			continue;
		}
		if ( null === $cur || ( '' !== $l && '#' === $l[0] ) ) { continue; }
		if ( 0 === strpos( $l, 'T: ' ) ) { $cur['titre'] = trim( substr( $l, 3 ) ); continue; }
		if ( 0 === strpos( $l, 'P: ' ) ) { $cur['probleme'] = trim( substr( $l, 3 ) ); continue; }
		if ( 0 === strpos( $l, 'S:' ) ) { $sol = true; continue; }
		if ( $sol && '' !== trim( $l ) ) { $cur['solution'][] = rtrim( $l ); }
	}
	$push();
	return $out;
}

/** Version du fichier (empreinte) */
function mciea_modeles_version() {
	$file = MCIEA_DIR . 'data/kb-modeles.txt';
	return is_readable( $file ) ? MCIEA_MODELES_DATA . '-' . md5_file( $file ) : '';
}

/** Tickets modèles déjà présents : identifiant => ID */
function mciea_modeles_existants() {
	$ids = get_posts( array( 'post_type' => MCIEA_CPT, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_mciea_modele', 'no_found_rows' => true, 'mciea_avec_modeles' => true ) ); // phpcs:ignore
	$out = array();
	foreach ( $ids as $id ) { $out[ (string) get_post_meta( $id, '_mciea_modele', true ) ] = (int) $id; }
	return $out;
}

/**
 * Importe les solutions types, par lots (pour ne jamais bloquer le site).
 * $max : nombre maximal de fiches créées ou mises à jour dans cet appel (0 = toutes).
 * @return array( créées, mises à jour, inchangées, restantes )
 */
function mciea_modeles_import( $max = 0 ) {
	$GLOBALS['mciea_kb_pause'] = true;
	if ( ! $max ) { mciea_modeles_dedoublonner(); } /* import complet : doublons retirés d'abord */
	$have = mciea_modeles_existants();
	$n    = array( 0, 0, 0, 0 );
	$cats = mciea_categories();
	$seq  = count( $have );
	$rang = 0;
	foreach ( mciea_modeles_parse() as $slug => $m ) {
		$rang++;
		if ( '' === $m['titre'] || ! $m['solution'] ) { continue; }
		$texte = implode( "\n", $m['solution'] );
		$hash  = md5( MCIEA_MODELES_DATA . $m['titre'] . $m['probleme'] . $texte . $m['cat'] . $m['niveau'] . ( $m['statut'] ? '|' . $m['statut'] : '' ) );
		if ( isset( $have[ $slug ] ) ) {
			$id = $have[ $slug ];
			if ( get_post_meta( $id, '_mciea_modele_hash', true ) === $hash || get_post_meta( $id, '_mciea_modele_edite', true ) ) { $n[2]++; continue; }
			if ( $max && ( $n[0] + $n[1] ) >= $max ) { $n[3]++; continue; }
			$x = mciea_exemple( $m, $rang );
			wp_update_post( array( 'ID' => $id, 'post_title' => $m['titre'], 'post_content' => $m['probleme'], 'post_date' => $x['date'], 'post_date_gmt' => get_gmt_from_date( $x['date'] ) ) );
			foreach ( array_merge( $x['meta'], array( 'cat' => $m['cat'], 'niveau' => $m['niveau'], 'type' => $m['type'], 'kb_solution' => $texte, 'modele_hash' => $hash ) ) as $k => $v ) {
				update_post_meta( $id, '_mciea_' . $k, $v );
			}
			mciea_exemple_fil( $id, $m, $x );
			$n[1]++;
			continue;
		}
		if ( $max && ( $n[0] + $n[1] ) >= $max ) { $n[3]++; continue; }
		$seq++;
		$x    = mciea_exemple( $m, $rang );
		$meta = array();
		foreach ( array(
			/* le numéro est donné tout de suite : le compteur des vrais tickets (AST-…) n'est pas utilisé */
			'num'         => 'KB-N' . $m['niveau'] . '-' . str_pad( (string) $seq, 3, '0', STR_PAD_LEFT ),
			'type'        => $m['type'],
			'cat'         => $m['cat'],
			'niveau'      => $m['niveau'],
			'kb'          => 'oui',
			'kb_solution' => $texte,
			'modele'      => $slug,
			'modele_hash' => $hash,
		) + $x['meta'] as $k => $v ) {
			$meta[ '_mciea_' . $k ] = $v;
		}
		$id = wp_insert_post( array(
			'post_type'    => MCIEA_CPT,
			'post_status'  => 'private',
			'post_title'   => $m['titre'],
			'post_content' => $m['probleme'],
			'post_author'  => 0,
			'post_date'    => $x['date'],
			'meta_input'   => $meta,
		), true );
		if ( is_wp_error( $id ) || ! $id ) { continue; }
		mciea_exemple_fil( $id, $m, $x );
		if ( ! in_array( $m['cat'], $cats, true ) ) { $cats[] = $m['cat']; }
		$n[0]++;
	}
	if ( $cats !== mciea_categories() ) {
		$o = (array) get_option( 'mciea_reglages', array() );
		$o['categories'] = implode( "\n", array_unique( $cats ) );
		update_option( 'mciea_reglages', $o );
	}
	if ( 0 === $n[3] ) { update_option( 'mciea_modeles_version', mciea_modeles_version(), false ); }
	$GLOBALS['mciea_kb_pause'] = false;
	if ( function_exists( 'mciea_kb_flush' ) ) { mciea_kb_flush(); }
	return $n;
}

/**
 * Remet le compteur des numéros de tickets (AST-ANNÉE-0001) sur le dernier vrai ticket :
 * la version 1.6.0 pouvait l'avancer en créant les solutions types.
 */
function mciea_compteur_reparer() {
	$pre = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) mciea_opt( 'prefixe' ) ) );
	$pre = $pre ? $pre : 'AST';
	$max = array();
	$ids = get_posts( array( 'post_type' => MCIEA_CPT, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ) ); /* hors solutions types (filtre pre_get_posts) */
	foreach ( $ids as $id ) {
		if ( preg_match( '/^' . preg_quote( $pre, '/' ) . '-(\d{4})-(\d+)$/', (string) get_post_meta( $id, '_mciea_num', true ), $mm ) ) {
			$max[ (int) $mm[1] ] = max( $max[ (int) $mm[1] ] ?? 0, (int) $mm[2] );
		}
	}
	$c = (array) get_option( 'mciea_compteur', array() );
	foreach ( $c as $y => $v ) { $c[ $y ] = $max[ (int) $y ] ?? 0; }
	foreach ( $max as $y => $v ) { $c[ $y ] = $v; }
	update_option( 'mciea_compteur', $c, false );
}

/** Supprime les solutions types (pas les tickets réels) */
function mciea_modeles_supprimer() {
	$n = 0;
	foreach ( mciea_modeles_existants() as $id ) { if ( wp_delete_post( $id, true ) ) { $n++; } }
	update_option( 'mciea_modeles_version', 'supprimes', false );
	if ( function_exists( 'mciea_kb_flush' ) ) { mciea_kb_flush(); }
	return $n;
}

/* Import automatique (première fois et nouvelle version du fichier), sauf si l'administrateur les a retirées */
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || wp_doing_cron() ) { return; }
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'mciea_gerer' ) ) { return; }
	if ( '1' !== get_option( 'mciea_compteur_repare' ) ) { mciea_compteur_reparer(); update_option( 'mciea_compteur_repare', '1', false ); }
	$v = get_option( 'mciea_modeles_version' );
	if ( 'supprimes' === $v || mciea_modeles_version() === $v ) { return; }
	if ( get_transient( 'mciea_modeles_verrou' ) ) { return; } /* un import est déjà en cours */
	set_transient( 'mciea_modeles_verrou', 1, MINUTE_IN_SECONDS );
	$n = mciea_modeles_import( 15 ); /* 15 fiches par page affichée : jamais de blocage */
	delete_transient( 'mciea_modeles_verrou' );
	if ( $n[0] || $n[1] ) {
		set_transient( 'mciea_modeles_msg', sprintf( 'Base de connaissances : %d solution(s) type(s) ajoutée(s), %d mise(s) à jour%s.', $n[0], $n[1], $n[3] ? sprintf( ' ; %d restante(s), ajoutée(s) aux prochaines pages', $n[3] ) : '' ), 5 * MINUTE_IN_SECONDS );
	}
}, 20 );

add_action( 'admin_notices', function () {
	$m = get_transient( 'mciea_modeles_msg' );
	if ( ! $m ) { return; }
	delete_transient( 'mciea_modeles_msg' );
	echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $m ) . '</p></div>';
} );

/* Une fiche modèle modifiée par un technicien n'est plus mise à jour par l'import */
add_action( 'updated_post_meta', function ( $mid, $pid, $key ) {
	if ( in_array( $key, array( '_mciea_kb_titre', '_mciea_kb_solution' ), true ) && get_post_meta( $pid, '_mciea_modele', true ) && ! doing_action( 'admin_init' ) ) {
		update_post_meta( $pid, '_mciea_modele_edite', 1 );
	}
}, 10, 3 );

/* Boutons dans Réglages */
add_action( 'admin_init', function () {
	if ( isset( $_POST['mciea_modeles'] ) ) { // phpcs:ignore
		check_admin_referer( 'mciea_modeles' );
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'mciea_gerer' ) ) { return; }
		if ( 'supprimer' === $_POST['mciea_modeles'] ) { // phpcs:ignore
			$n = mciea_modeles_supprimer();
			set_transient( 'mciea_modeles_msg', sprintf( '%d solution(s) type(s) retirée(s) de la base de connaissances.', $n ), 5 * MINUTE_IN_SECONDS );
		} else {
			if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 120 ); } // phpcs:ignore
			$n = mciea_modeles_import();
			set_transient( 'mciea_modeles_msg', sprintf( 'Base de connaissances : %d solution(s) type(s) ajoutée(s), %d mise(s) à jour, %d inchangée(s).', $n[0], $n[1], $n[2] ), 5 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . MCIEA_CPT . '&page=mciea-reglages#modeles' ) );
		exit;
	}
} );

function mciea_modeles_box() {
	$have = count( mciea_modeles_existants() );
	$all  = mciea_modeles_parse();
	$par  = array( '1' => 0, '2' => 0, '3' => 0 );
	foreach ( $all as $m ) { $par[ $m['niveau'] ] = ( $par[ $m['niveau'] ] ?? 0 ) + 1; }
	?>
	<h2 id="modeles">Solutions types du support (niveaux 1, 2 et 3)</h2>
	<p><?php printf( 'Le fichier contient %d solutions : %d de niveau 1 (utilisateur), %d de niveau 2 (technicien), %d de niveau 3 (administrateur). %d sont dans la base de connaissances.', count( $all ), (int) $par['1'], (int) $par['2'], (int) $par['3'], (int) $have ); ?></p>
	<form method="post" style="display:flex;gap:8px;flex-wrap:wrap">
		<?php wp_nonce_field( 'mciea_modeles' ); ?>
		<button class="button button-primary" name="mciea_modeles" value="importer">Ajouter / mettre à jour les solutions types</button>
		<button class="button" name="mciea_modeles" value="supprimer" onclick="return confirm('Retirer les solutions types de la base de connaissances ? Les vrais tickets ne sont pas touchés.')">Retirer les solutions types</button>
	</form>
	<p class="description">Ces fiches sont des tickets « clos » sans demandeur (numéros KB-N1-…, KB-N2-…, KB-N3-…). Un technicien peut les modifier depuis la base de connaissances (ticket d'origine) ; une fiche modifiée n'est plus écrasée par les mises à jour.</p>
	<?php
}


/* ------------------------------------------------------------------ */
/* Tickets d'exemple : demandeur, technicien, dates et fil d'échanges  */
/* ------------------------------------------------------------------ */
function mciea_exemple_personnes() {
	return array(
		array( 'Camille Laurent', 'Comptabilité', 'PC-COMPTA-02' ), array( 'Julien Moreau', 'Direction', 'PC-DIR-01' ),
		array( 'Sophie Bernard', 'Ressources humaines', 'PC-RH-03' ), array( 'Thomas Petit', 'Commercial', 'PORT-COM-07' ),
		array( 'Léa Dubois', 'Accueil', 'PC-ACC-01' ), array( 'Nicolas Robert', 'Production', 'PC-PROD-05' ),
		array( 'Emma Richard', 'Formation SIO 1', 'PC-SIO1-12' ), array( 'Lucas Durand', 'Formation SIO 2', 'PC-SIO2-08' ),
		array( 'Chloé Lefebvre', 'Marketing', 'PORT-MKT-02' ), array( 'Hugo Michel', 'Logistique', 'PC-LOG-04' ),
		array( 'Manon Garcia', 'Secrétariat', 'PC-SEC-02' ), array( 'Antoine Roux', 'Développement', 'WEBDEV01' ),
		array( 'Inès Fournier', 'Juridique', 'PC-JUR-01' ), array( 'Maxime Girard', 'Formation CIEL', 'PC-CIEL-06' ),
		array( 'Clara Bonnet', 'Achats', 'PC-ACH-03' ), array( 'Paul Lambert', 'Service informatique', 'ADMIN01' ),
	);
}
function mciea_exemple_techs() {
	return array( '1' => 'Maria Bah (support N1)', '2' => 'Hervé Nyame (technicien N2)', '3' => 'Claire Grimeau (administratrice systèmes et réseaux N3)' );
}

function mciea_exemple_tech_wp() { return 'Yanis Haddad (administrateur WordPress)'; }

/** Données d'un ticket d'exemple (déterministes : identiques à chaque import) */
function mciea_exemple( $m, $rang ) {
	$p      = mciea_exemple_personnes();
	$who    = $p[ ( $rang * 7 ) % count( $p ) ];
	$niv    = in_array( $m['niveau'], array( '1', '2', '3' ), true ) ? $m['niveau'] : '1';
	$jours  = 3 + ( ( $rang * 37 ) % 170 );                      /* ouvert il y a 3 à 172 jours */
	$heure  = 8 + ( $rang % 9 );
	$ouvert = strtotime( '-' . $jours . ' days', strtotime( wp_date( 'Y-m-d' ) . ' ' . $heure . ':' . str_pad( (string) ( ( $rang * 13 ) % 60 ), 2, '0', STR_PAD_LEFT ) . ':00' ) );
	$duree  = array( '1' => 2, '2' => 20, '3' => 52 )[ $niv ] * HOUR_IN_SECONDS * ( 1 + $rang % 3 ) / 2;
	$resolu = min( time() - HOUR_IN_SECONDS, $ouvert + (int) $duree );
	$clos   = 'resolu' === ( $m['statut'] ?? '' ) ? false : 0 !== $rang % 4; /* 3 sur 4 clos, les autres résolus (5e champ « resolu » : toujours résolu) */
	$prio   = 'incident' === $m['type'] ? ( '3' === $niv ? ( 0 === $rang % 3 ? 'urgente' : 'haute' ) : ( '2' === $niv ? 'haute' : 'normale' ) ) : ( '1' === $niv ? 'basse' : 'normale' );
	$login  = strtolower( remove_accents( str_replace( ' ', '.', $who[0] ) ) );
	return array(
		'date'   => wp_date( 'Y-m-d H:i:s', $ouvert ),
		'ouvert' => $ouvert,
		'resolu' => $resolu,
		'clos'   => $clos,
		'who'    => $who,
		'tech'   => function_exists( 'mciea_cat_wordpress' ) && mciea_cat_wordpress( $m['cat'] ) ? mciea_exemple_tech_wp() : mciea_exemple_techs()[ $niv ],
		'meta'   => array(
			'prio'      => $prio,
			'statut'    => $clos ? 'clos' : 'resolu',
			'nom'       => $who[0],
			'email'     => $login . '@exemple.invalid',   /* adresse fictive, aucun e-mail ne part */
			'poste'     => $who[2],
			'service'   => $who[1],
			'tech'      => 0,
			'tech_nom'  => function_exists( 'mciea_cat_wordpress' ) && mciea_cat_wordpress( $m['cat'] ) ? mciea_exemple_tech_wp() : mciea_exemple_techs()[ $niv ],
			'exemple'   => 1,
			'resolu_le' => $resolu,
			'maj'       => $clos ? $resolu + DAY_IN_SECONDS : $resolu,
			'groupe'    => function_exists( 'mciea_groupe_defaut' ) ? mciea_groupe_defaut( $niv, $m['cat'] ) : '',
		),
	);
}

/** Fil d'échanges réaliste (remplace l'ancien fil de la fiche d'exemple) */
function mciea_exemple_fil( $id, $m, $x ) {
	delete_post_meta( $id, '_mciea_msg' );
	$t   = $x['ouvert'];
	$niv = $m['niveau'];
	$add = function ( $role, $nom, $texte, $quand ) use ( $id ) {
		add_post_meta( $id, '_mciea_msg', array( 'date' => (int) $quand, 'role' => $role, 'user' => 0, 'nom' => $nom, 'texte' => $texte, 'interne' => 0 ) );
	};
	$prenom = strtok( $x['who'][0], ' ' );
	if ( ! empty( $x['meta']['groupe'] ) && function_exists( 'mciea_groupe_label' ) ) { $add( 'systeme', '', 'Affecté au groupe ' . mciea_groupe_label( $x['meta']['groupe'] ), $t + 300 ); }
	$add( 'systeme', '', 'Assigné à ' . ( '1' === $niv ? $x['tech'] : mciea_exemple_techs()['1'] ), $t + 600 );
	$add( 'systeme', '', 'Statut : Nouveau → En cours', $t + 660 );
	if ( '1' !== $niv ) {
		add_post_meta( $id, '_mciea_msg', array( 'date' => $t + 1800, 'role' => 'technicien', 'user' => 0, 'nom' => mciea_exemple_techs()['1'], 'texte' => 'Premier diagnostic réalisé au niveau 1 : le problème dépasse le périmètre du support de proximité. Escalade au niveau ' . $niv . '.', 'interne' => 1 ) );
		$add( 'systeme', '', 'Escaladé au niveau ' . $niv . ' · assigné à ' . $x['tech'], $t + 1860 );
	}
	$add( 'technicien', $x['tech'], 'Bonjour ' . $prenom . ', nous prenons en charge votre ' . ( 'incident' === $m['type'] ? 'incident' : 'demande' ) . '.', $t + 2400 );
	$add( 'technicien', $x['tech'], ( 'incident' === $m['type'] ? "Voici ce qui a été fait pour résoudre le problème :\n" : "Voici comment votre demande a été traitée :\n" ) . implode( "\n", $m['solution'] ), $x['resolu'] - 300 );
	$add( 'systeme', '', 'Statut : En cours → Résolu (par ' . $x['tech'] . ')', $x['resolu'] );
	if ( $x['clos'] ) {
		$add( 'demandeur', $x['who'][0], 'Merci, tout fonctionne de nouveau de mon côté.', $x['resolu'] + 3 * HOUR_IN_SECONDS );
		$add( 'systeme', '', 'Statut : Résolu → Clos', $x['resolu'] + DAY_IN_SECONDS );
	}
}

/* Espace « Administration » du site : bouton pour ajouter tout de suite les tickets d'exemple */
function mciea_do_modeles_front() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'mciea_gerer' ) ) { mciea_redirect( array( 'mciea_err' => 'acces' ) ); }
	if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 180 ); } // phpcs:ignore
	$n = mciea_modeles_import();
	set_transient( 'mciea_modeles_msg', sprintf( '%d ticket(s) résolu(s) ajouté(s), %d mis à jour, %d déjà présent(s).', $n[0], $n[1], $n[2] ), 5 * MINUTE_IN_SECONDS );
	mciea_redirect( array( 'vue' => 'file', 'statut' => 'termines', 'mciea_ok' => 'modeles' ) );
}

function mciea_modeles_front_box() {
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'mciea_gerer' ) ) { return; }
	$have = count( mciea_modeles_existants() );
	$all  = count( mciea_modeles_parse() );
	?>
	<div class="mciea-box mciea-roles">
		<div class="mciea-af-card-head"><h3>Tickets résolus d'exemple et base de connaissances</h3></div>
		<p class="mciea-muted mciea-small"><?php printf( '%d tickets résolus ou clos (incidents et demandes, niveaux 1 à 3, toutes les catégories) alimentent la file et la base de connaissances : %d sur %d sont en place.', (int) $all, (int) $have, (int) $all ); ?></p>
		<form method="post" action="<?php echo esc_url( mciea_page_url() ); ?>" class="mciea-actions">
			<?php mciea_nonce( 'modeles' ); ?>
			<button class="btn primary" type="submit"><?php echo $have < $all ? 'Ajouter les tickets maintenant' : 'Mettre à jour les tickets'; ?></button>
			<a class="btn" href="<?php echo esc_url( mciea_page_url( array( 'vue' => 'file', 'statut' => 'termines' ) ) ); ?>">Voir les tickets terminés</a>
			<?php if ( function_exists( 'mciea_kb_url' ) ) : ?><a class="btn" href="<?php echo esc_url( mciea_kb_url() ); ?>">Base de connaissances</a><?php endif; ?>
		</form>
	</div>
	<?php
}

/* Administration WordPress : Assistance > Base de connaissances (techniciens et administrateurs) */
add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . MCIEA_CPT, 'Base de connaissances', 'Base de connaissances', MCIEA_CAP, 'mciea-kb', function () {
		echo '<div class="wrap"><h1>Base de connaissances</h1><div class="mciea">';
		$_GET['vue'] = 'kb'; // phpcs:ignore
		mciea_view_kb();
		echo '</div></div>';
	} );
}, 20 );
add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false !== strpos( (string) $hook, 'mciea-kb' ) || false !== strpos( (string) $hook, 'mciea-reglages' ) ) {
		wp_enqueue_style( 'mcie-assistance', MCIEA_URL . 'assets/assistance.css', array(), MCIEA_VERSION );
	}
} );

/* ------------------------------------------------------------------ */
/* Doublons des tickets d'exemple                                      */
/* ------------------------------------------------------------------ */
/**
 * Supprime les tickets d'exemple en double (imports interrompus ou lancés deux fois en 1.6.x).
 * Un doublon = ticket sans demandeur réel (auteur 0) dont le titre est celui d'une solution type,
 * marqué comme solution type, numéroté KB-… ou au nom « Base de connaissances ».
 * On garde une seule fiche par solution : celle modifiée par un technicien, sinon la plus ancienne.
 * Les vrais tickets (demandeur réel) ne sont jamais touchés.
 * @return int nombre de doublons supprimés
 */
function mciea_modeles_dedoublonner() {
	$titres = array();
	foreach ( mciea_modeles_parse() as $slug => $m ) { $titres[ mciea_kb_fold( $m['titre'] ) ] = $slug; }
	$ids = get_posts( array( 'post_type' => MCIEA_CPT, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'mciea_avec_modeles' => true, 'orderby' => 'ID', 'order' => 'ASC' ) );
	$groupes = array();
	foreach ( $ids as $id ) {
		$p = get_post( $id );
		if ( ! $p || (int) $p->post_author ) { continue; }
		$slug = (string) get_post_meta( $id, '_mciea_modele', true );
		$num  = (string) get_post_meta( $id, '_mciea_num', true );
		$nom  = (string) get_post_meta( $id, '_mciea_nom', true );
		$t    = mciea_kb_fold( $p->post_title );
		if ( '' === $slug && isset( $titres[ $t ] ) && ( 0 === strpos( $num, 'KB-' ) || 'Base de connaissances' === $nom || '' !== (string) get_post_meta( $id, '_mciea_kb_solution', true ) ) ) {
			$slug = $titres[ $t ];
		}
		if ( '' === $slug ) { continue; }
		$groupes[ $slug ][] = (int) $id;
	}
	$n = 0;
	foreach ( $groupes as $slug => $list ) {
		if ( count( $list ) < 2 ) {
			if ( ! get_post_meta( $list[0], '_mciea_modele', true ) ) { update_post_meta( $list[0], '_mciea_modele', $slug ); }
			continue;
		}
		$garde = $list[0];
		foreach ( $list as $id ) { if ( get_post_meta( $id, '_mciea_modele_edite', true ) ) { $garde = $id; break; } }
		update_post_meta( $garde, '_mciea_modele', $slug );
		foreach ( $list as $id ) {
			if ( $id !== $garde && wp_delete_post( $id, true ) ) { $n++; }
		}
	}
	if ( $n ) {
		delete_transient( 'mciea_kb_index' );
		mciea_compteur_reparer(); /* numéros AST pris par des doublons : compteur recalé */
	}
	return $n;
}

/* Nettoyage automatique une fois, avant de compléter les tickets */
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || wp_doing_cron() || '1' === get_option( 'mciea_doublons_ok' ) ) { return; }
	if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'mciea_gerer' ) ) { return; }
	update_option( 'mciea_doublons_ok', '1', false );
	$n = mciea_modeles_dedoublonner();
	if ( $n ) { set_transient( 'mciea_modeles_msg', sprintf( '%d ticket(s) en double supprimé(s).', $n ), 5 * MINUTE_IN_SECONDS ); }
}, 15 );

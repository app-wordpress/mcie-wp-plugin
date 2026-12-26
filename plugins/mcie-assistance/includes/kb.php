<?php
/**
 * MCIE Assistance – base de connaissances construite à partir des tickets résolus et clos.
 *
 * Vue ?vue=kb (liste, recherche, catégories) et ?vue=kb&article=ID (fiche).
 * Une fiche = un ticket résolu ou clos, anonymisé :
 *   - titre : objet du ticket (ou titre public saisi par un technicien) ;
 *   - problème : description du demandeur ;
 *   - solution : réponses des techniciens visibles par le demandeur (jamais les notes internes),
 *     ou résumé rédigé par un technicien ;
 *   - jamais de nom, d'e-mail, de poste ni de numéro de téléphone (masqués dans les textes).
 * Métadonnées du ticket :
 *   _mciea_kb          '' (automatique) | 'oui' (publié) | 'non' (exclu)
 *   _mciea_kb_titre    titre public
 *   _mciea_kb_solution solution rédigée
 *   _mciea_kb_vues, _mciea_kb_oui, _mciea_kb_non   compteurs
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Règles                                                              */
/* ------------------------------------------------------------------ */
function mciea_kb_on() { return (bool) mciea_opt( 'kb_actif' ); }

/** Qui peut consulter la base ? */
function mciea_kb_can_read() {
	if ( ! mciea_kb_on() ) { return false; }
	/* réservée aux techniciens et aux administrateurs (partie administration de l'assistance) */
	if ( mciea_is_tech() || current_user_can( 'manage_options' ) || current_user_can( 'mciea_gerer' ) || current_user_can( 'mcie_dev_web' ) ) { return true; } /* administrateurs WordPress : fiches WordPress */
	/* utilisateurs connectés : fiches de niveau 1 (solutions pratiques), sauf si désactivé par le filtre */
	return is_user_logged_in() && (bool) apply_filters( 'mciea_kb_utilisateurs', true );
}

/** Le ticket figure-t-il dans la base ? */
function mciea_kb_published( $id ) {
	$st = (string) mciea_get( $id, 'statut' );
	if ( ! in_array( $st, array( 'resolu', 'clos' ), true ) ) { return false; }
	$f = (string) mciea_get( $id, 'kb' );
	if ( 'non' === $f ) { return false; }
	if ( 'oui' === $f ) { return true; }
	return (bool) mciea_opt( 'kb_auto' );
}

/** Masque e-mails, téléphones, adresses IP publiques… et les noms connus du ticket */
function mciea_kb_clean( $txt, $noms = array(), $poste = '' ) {
	$txt = (string) $txt;
	if ( mb_strlen( trim( (string) $poste ) ) >= 3 ) { $txt = str_ireplace( trim( (string) $poste ), '[poste]', $txt ); }
	$txt = preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[adresse e-mail]', $txt );
	$txt = preg_replace( '/(?<![\d.])(?:\+33\s?|0)[1-9](?:[\s.\-]?\d{2}){4}(?![\d.])/', '[téléphone]', $txt );
	$txt = preg_replace( '/\b(?:mot de passe|password|mdp)\s*[:=]\s*\S+/iu', 'mot de passe : [masqué]', $txt );
	foreach ( array_filter( array_unique( (array) $noms ) ) as $n ) {
		foreach ( preg_split( '/\s+/u', trim( $n ) ) as $part ) {
			if ( mb_strlen( $part ) >= 3 ) { $txt = preg_replace( '/\b' . preg_quote( $part, '/' ) . '\b/iu', '…', $txt ); }
		}
	}
	return trim( $txt );
}

function mciea_kb_fold( $s ) {
	return strtolower( remove_accents( wp_strip_all_tags( (string) $s ) ) );
}

/** Contenu public d'une fiche (anonymisé) */
function mciea_kb_article( $id ) {
	$t = mciea_ticket( $id );
	if ( ! $t ) { return null; }
	$noms = mciea_get( $id, 'modele' ) ? array() : array( $t['nom'] ); /* solution type : pas de demandeur */
	$au   = $t['auteur'] ? get_userdata( $t['auteur'] ) : null;
	if ( $au ) { $noms[] = $au->first_name; $noms[] = $au->last_name; $noms[] = $au->display_name; }
	$sol = trim( (string) mciea_get( $id, 'kb_solution' ) );
	$auto = array();
	foreach ( mciea_messages( $id, false ) as $m ) {
		if ( 'technicien' !== $m['role'] || ! empty( $m['interne'] ) ) { continue; }
		$tx = trim( (string) $m['texte'] );
		/* formules sans contenu technique ignorées */
		if ( mb_strlen( $tx ) < 25 || preg_match( '/^bonjour,?\s+nous avons bien pris en charge/iu', $tx ) ) { continue; }
		$auto[] = $tx;
	}
	$titre = trim( (string) mciea_get( $id, 'kb_titre' ) );
	return array(
		'id'       => (int) $id,
		'titre'    => '' !== $titre ? $titre : mciea_kb_clean( $t['objet'], $noms, $t['poste'] ),
		'cat'      => $t['cat'],
		'niveau'   => (string) mciea_get( $id, 'niveau' ),
		'type'     => $t['type'],
		'statut'   => $t['statut'],
		'probleme' => mciea_kb_clean( $t['texte'], $noms, $t['poste'] ),
		'solution' => '' !== $sol ? mciea_kb_clean( $sol, $noms, $t['poste'] ) : mciea_kb_clean( implode( "\n\n", $auto ), $noms, $t['poste'] ),
		'redigee'  => '' !== $sol,
		'date'     => (int) ( mciea_get( $id, 'resolu_le' ) ? mciea_get( $id, 'resolu_le' ) : strtotime( $t['date'] ) ),
		'vues'     => (int) mciea_get( $id, 'kb_vues' ),
		'oui'      => (int) mciea_get( $id, 'kb_oui' ),
		'non'      => (int) mciea_get( $id, 'kb_non' ),
		'num'      => $t['num'],
	);
}

/** Index de la base (mis en cache, vidé à chaque changement) */
function mciea_kb_index() {
	$idx = get_transient( 'mciea_kb_index' );
	if ( is_array( $idx ) ) { return $idx; }
	$ids = get_posts( array(
		'post_type'      => MCIEA_CPT,
		'post_status'    => 'private',
		'posts_per_page' => 1000,
		'fields'         => 'ids',
		'meta_query'     => array( array( 'key' => '_mciea_statut', 'value' => array( 'resolu', 'clos' ), 'compare' => 'IN' ) ), // phpcs:ignore
		'orderby'        => 'modified',
		'order'          => 'DESC',
		'no_found_rows'  => true,
		'mciea_avec_modeles' => true,
	) );
	$idx = array();
	foreach ( $ids as $id ) {
		if ( ! mciea_kb_published( $id ) ) { continue; }
		$a = mciea_kb_article( $id );
		if ( ! $a || '' === $a['solution'] ) { continue; } /* pas de solution écrite : rien à partager */
		$a['f'] = mciea_kb_fold( $a['titre'] . ' ' . $a['cat'] . ' ' . $a['probleme'] . ' ' . $a['solution'] );
		$a['ft'] = mciea_kb_fold( $a['titre'] );
		$idx[] = $a;
	}
	set_transient( 'mciea_kb_index', $idx, 12 * HOUR_IN_SECONDS );
	return $idx;
}
function mciea_kb_flush() { if ( empty( $GLOBALS['mciea_kb_pause'] ) ) { delete_transient( 'mciea_kb_index' ); } }
add_action( 'mciea_statut_change', 'mciea_kb_flush' );
add_action( 'added_post_meta', function ( $mid, $pid, $key ) { if ( 0 === strpos( (string) $key, '_mciea_' ) && '_mciea_kb_vues' !== $key ) { mciea_kb_flush(); } }, 10, 3 );
add_action( 'updated_post_meta', function ( $mid, $pid, $key ) { if ( in_array( $key, array( '_mciea_kb', '_mciea_kb_titre', '_mciea_kb_solution', '_mciea_cat', '_mciea_statut', '_mciea_niveau' ), true ) ) { mciea_kb_flush(); } }, 10, 3 );
add_action( 'deleted_post', 'mciea_kb_flush' );
add_action( 'update_option_mciea_reglages', 'mciea_kb_flush' );

/** Clé de catégorie stable dans l'URL (sans accents ni espaces) : « Téléphonie » → telephonie */
function mciea_kb_cat_cle( $c ) { return sanitize_title( remove_accents( html_entity_decode( trim( (string) $c ), ENT_QUOTES, 'UTF-8' ) ) ); }
function mciea_kb_cat_ok( $c, $f ) { return '' === (string) $f || mciea_kb_cat_cle( $c ) === mciea_kb_cat_cle( $f ); }

/** Recherche : mots (sans accents), tous présents ; tri par pertinence */
function mciea_kb_search( $q = '', $cat = '', $niv = '' ) {
	$words = array_filter( preg_split( '/[\s,;:!?\'"’()]+/u', mciea_kb_fold( $q ) ), function ( $w ) { return mb_strlen( $w ) >= 2; } );
	$out   = array();
	foreach ( mciea_kb_index() as $a ) {
		if ( '' !== $cat && ! mciea_kb_cat_ok( $a['cat'], $cat ) ) { continue; }
		if ( '' !== $niv && ( $a['niveau'] ?? '' ) !== $niv ) { continue; }
		if ( '' !== ( $a['niveau'] ?? '' ) && function_exists( 'mciea_kb_user_level' ) && (int) $a['niveau'] > mciea_kb_user_level() ) { continue; }
		$score = 0;
		foreach ( $words as $w ) {
			if ( false === strpos( $a['f'], $w ) ) { $score = -1; break; }
			$score += ( false !== strpos( $a['ft'], $w ) ? 5 : 1 ) + substr_count( $a['f'], $w );
		}
		if ( $score < 0 ) { continue; }
		$a['score'] = $score + min( 3, $a['oui'] - $a['non'] );
		$out[]      = $a;
	}
	usort( $out, function ( $x, $y ) use ( $words ) {
		return $words ? ( $y['score'] <=> $x['score'] ?: $y['date'] <=> $x['date'] ) : $y['date'] <=> $x['date'];
	} );
	return $out;
}

/** Extrait avec le premier mot cherché surligné */
function mciea_kb_snip( $txt, $q, $len = 190 ) {
	$txt   = preg_replace( '/\s+/u', ' ', (string) $txt );
	$words = array_filter( preg_split( '/\s+/u', trim( (string) $q ) ) );
	$pos   = 0;
	foreach ( $words as $w ) { $p = mb_stripos( remove_accents( $txt ), remove_accents( $w ) ); if ( false !== $p ) { $pos = max( 0, $p - 50 ); break; } }
	$s = ( $pos ? '…' : '' ) . mb_substr( $txt, $pos, $len ) . ( mb_strlen( $txt ) > $pos + $len ? '…' : '' );
	return mciea_kb_hl( $s, $q );
}
function mciea_kb_hl( $txt, $q ) {
	$html = esc_html( $txt );
	foreach ( array_filter( preg_split( '/\s+/u', trim( (string) $q ) ), function ( $w ) { return mb_strlen( $w ) >= 2; } ) as $w ) {
		$html = preg_replace( '/(' . preg_quote( esc_html( $w ), '/' ) . ')/iu', '<mark>$1</mark>', $html );
	}
	return $html;
}

/* ------------------------------------------------------------------ */
/* Affichage                                                           */
/* ------------------------------------------------------------------ */
function mciea_kb_url( $args = array() ) {
	if ( is_admin() && ! wp_doing_ajax() ) { /* Assistance > Base de connaissances (administration WordPress) */
		return add_query_arg( array_merge( array( 'post_type' => MCIEA_CPT, 'page' => 'mciea-kb' ), $args ), admin_url( 'edit.php' ) );
	}
	return mciea_page_url( array_merge( array( 'vue' => 'kb' ), $args ) );
}

function mciea_view_kb() {
	if ( ! mciea_kb_on() ) { echo '<div class="mciea-box mciea-empty"><p>La base de connaissances n\'est pas activée.</p></div>'; return; }
	if ( ! mciea_kb_can_read() ) {
		echo '<div class="mciea-box mciea-empty"><p><b>La base de connaissances est réservée aux techniciens et aux administrateurs de l\'assistance.</b></p>' . ( is_user_logged_in() ? '' : '<p><a class="btn primary" href="' . esc_url( wp_login_url( mciea_kb_url() ) ) . '">Se connecter</a></p>' ) . '</div>';
		return;
	}
	$art = isset( $_GET['article'] ) ? absint( $_GET['article'] ) : 0; // phpcs:ignore
	if ( $art ) { mciea_view_kb_article( $art ); return; }

	$q    = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore
	/* « kbcat » et non « cat » : « cat » est réservé par WordPress (catégorie d'articles) et vidait la liste */
	$cat  = isset( $_GET['kbcat'] ) ? sanitize_title( wp_unslash( $_GET['kbcat'] ) ) : ( isset( $_GET['cat'] ) ? sanitize_text_field( wp_unslash( $_GET['cat'] ) ) : '' ); // phpcs:ignore
	$niv  = isset( $_GET['niveau'] ) ? preg_replace( '/[^1-3]/', '', sanitize_key( wp_unslash( $_GET['niveau'] ) ) ) : ''; // phpcs:ignore
	$all  = mciea_kb_index();
	if ( '' !== $cat ) { /* clé d'URL → nom réel de la catégorie */
		foreach ( $all as $a ) { if ( mciea_kb_cat_ok( $a['cat'], $cat ) ) { $cat = $a['cat']; break; } }
	}
	$rows = mciea_kb_search( $q, $cat, $niv );
	/* Base attribuée : fiches des groupes de l'utilisateur (« Ma base ») ou toute la base */
	$grp  = isset( $_GET['groupe'] ) ? sanitize_key( wp_unslash( $_GET['groupe'] ) ) : 'mes'; // phpcs:ignore
	$lim  = function_exists( 'mciea_kb_limite' ) && mciea_kb_limite();
	$couv = function_exists( 'mciea_kb_groupes_couverts' ) ? mciea_kb_groupes_couverts() : array();
	$tout = ! function_exists( 'mciea_groupes' ) || ( ! $lim && ( 'tous' === $grp || ! $couv || ! array_diff( array_keys( mciea_groupes() ), $couv ) ) );
	if ( ! $tout ) {
		$f    = function ( $a ) { return mciea_kb_attribuee( $a ); };
		$all  = array_values( array_filter( $all, $f ) );
		$rows = array_values( array_filter( $rows, $f ) );
	}
	$gq   = $tout ? ( 'tous' === $grp ? 'tous' : '' ) : '';
	$nivs = array();
	$lvl  = function_exists( 'mciea_kb_user_level' ) ? mciea_kb_user_level() : 3;
	$all  = array_values( array_filter( $all, function ( $a ) use ( $lvl ) { return '' === ( $a['niveau'] ?? '' ) || (int) $a['niveau'] <= $lvl; } ) );
	foreach ( $all as $a ) { if ( '' !== ( $a['niveau'] ?? '' ) && mciea_kb_cat_ok( $a['cat'], $cat ) ) { $nivs[ $a['niveau'] ] = ( $nivs[ $a['niveau'] ] ?? 0 ) + 1; } }
	ksort( $nivs );
	$per  = 20;
	$page = max( 1, isset( $_GET['kbp'] ) ? absint( $_GET['kbp'] ) : 1 ); // phpcs:ignore
	$nb   = count( $rows );
	$rows = array_slice( $rows, ( $page - 1 ) * $per, $per );
	$cats = array();
	foreach ( $all as $a ) { $cats[ $a['cat'] ] = ( $cats[ $a['cat'] ] ?? 0 ) + 1; }
	ksort( $cats );
	?>
	<section class="mciea-kb" aria-labelledby="mciea-kb-h">
		<div class="mciea-box mciea-kb-hero">
			<h2 id="mciea-kb-h">Base de connaissances</h2>
			<p class="mciea-muted"><?php if ( ! mciea_kb_utilisateur_simple() ) : ?>Espace technicien · les solutions des tickets résolus et clos, et les solutions types de niveau 1, 2 et 3. Réservée aux techniciens et aux administrateurs.<?php else : ?>Solutions pratiques aux problèmes courants : mot de passe, connexion, site intranet, imprimante, Wi-Fi, messagerie… Si rien ne correspond, créez un ticket.<?php endif; ?></p>
			<?php if ( ! mciea_kb_utilisateur_simple() ) : ?><p class="mciea-small"><b>Votre accès :</b> <?php echo 3 === $lvl ? 'niveaux 1 à 3 (toutes les fiches)' : ( 2 === $lvl ? 'niveaux 1 et 2' : 'niveau 1' ); ?></p><?php endif; ?>
			<?php if ( $couv && function_exists( 'mciea_groupes' ) && array_diff( array_keys( mciea_groupes() ), $couv ) ) : ?>
			<p class="mciea-small"><b>Base attribuée :</b> <?php echo esc_html( implode( ', ', array_map( 'mciea_groupe_label', $couv ) ) ); ?></p>
			<?php if ( ! $lim ) : ?>
			<nav class="mciea-kb-cats mciea-kb-scope" aria-label="Étendue">
				<a href="<?php echo esc_url( mciea_kb_url( array_filter( array( 'q' => $q, 'kbcat' => mciea_kb_cat_cle( $cat ), 'niveau' => $niv ) ) ) ); ?>"<?php echo $tout ? '' : ' aria-current="page"'; ?>>Ma base attribuée</a>
				<a href="<?php echo esc_url( mciea_kb_url( array_filter( array( 'groupe' => 'tous', 'q' => $q, 'kbcat' => mciea_kb_cat_cle( $cat ), 'niveau' => $niv ) ) ) ); ?>"<?php echo $tout ? ' aria-current="page"' : ''; ?>>Toute la base</a>
			</nav>
			<?php endif; ?>
			<?php endif; ?>
			<form class="mciea-kb-search" role="search" method="get" action="<?php echo esc_url( is_admin() ? admin_url( 'edit.php' ) : mciea_page_url() ); ?>">
				<?php if ( is_admin() ) : ?><input type="hidden" name="post_type" value="<?php echo esc_attr( MCIEA_CPT ); ?>"><input type="hidden" name="page" value="mciea-kb"><?php else : ?><input type="hidden" name="vue" value="kb"><?php endif; ?>
				<?php if ( '' !== $cat ) : ?><input type="hidden" name="kbcat" value="<?php echo esc_attr( mciea_kb_cat_cle( $cat ) ); ?>"><?php endif; ?>
				<?php if ( '' !== $niv ) : ?><input type="hidden" name="niveau" value="<?php echo esc_attr( $niv ); ?>"><?php endif; ?>
				<?php if ( '' !== $gq ) : ?><input type="hidden" name="groupe" value="<?php echo esc_attr( $gq ); ?>"><?php endif; ?>
				<label class="screen-reader-text" for="mciea-kb-q">Rechercher dans la base de connaissances</label>
				<input id="mciea-kb-q" type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="Ex. imprimante, VPN, mot de passe, Wi-Fi…" autocomplete="off" data-kb-live>
				<button class="btn primary" type="submit">Rechercher</button>
			</form>
			<?php if ( $cats ) : ?>
			<nav class="mciea-kb-cats" aria-label="Catégories">
				<a href="<?php echo esc_url( mciea_kb_url( array_filter( array( 'groupe' => $gq, 'q' => $q, 'niveau' => $niv ) ) ) ); ?>"<?php echo '' === $cat ? ' aria-current="page"' : ''; ?>>Toutes <span><?php echo count( $all ); ?></span></a>
				<?php foreach ( $cats as $c => $n ) : ?>
				<a href="<?php echo esc_url( mciea_kb_url( array_filter( array( 'groupe' => $gq, 'kbcat' => mciea_kb_cat_cle( $c ), 'q' => $q, 'niveau' => $niv ) ) ) ); ?>"<?php echo '' !== $cat && mciea_kb_cat_ok( $c, $cat ) ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $c ); ?> <span><?php echo (int) $n; ?></span></a>
				<?php endforeach; ?>
			</nav>
			<?php endif; ?>
			<?php if ( $nivs ) : $aide = mciea_niveau_aide(); ?>
			<nav class="mciea-kb-cats mciea-kb-levels" aria-label="Niveaux de support">
				<a href="<?php echo esc_url( mciea_kb_url( array_filter( array( 'groupe' => $gq, 'q' => $q, 'kbcat' => mciea_kb_cat_cle( $cat ) ) ) ) ); ?>"<?php echo '' === $niv ? ' aria-current="page"' : ''; ?>>Tous niveaux</a>
				<?php foreach ( $nivs as $l => $n ) : ?>
				<a class="lv-<?php echo esc_attr( $l ); ?>" title="<?php echo esc_attr( $aide[ $l ] ?? '' ); ?>" href="<?php echo esc_url( mciea_kb_url( array_filter( array( 'groupe' => $gq, 'q' => $q, 'kbcat' => mciea_kb_cat_cle( $cat ), 'niveau' => $l ) ) ) ); ?>"<?php echo $niv === (string) $l ? ' aria-current="page"' : ''; ?>>Niveau <?php echo esc_html( $l ); ?> <span><?php echo (int) $n; ?></span></a>
				<?php endforeach; ?>
			</nav>
			<?php endif; ?>
		</div>

		<p class="mciea-muted mciea-kb-count" aria-live="polite"><?php
		if ( '' !== $q ) {
			printf( esc_html( _n( '%1$d solution pour « %2$s »', '%1$d solutions pour « %2$s »', $nb, 'mcie-assistance' ) ), (int) $nb, esc_html( $q ) );
		} else {
			printf( esc_html( _n( '%d solution', '%d solutions', $nb, 'mcie-assistance' ) ), (int) $nb );
		}
		?></p>

		<?php if ( ! $rows ) : ?>
			<div class="mciea-box mciea-empty">
				<p><b><?php echo '' !== $q ? 'Aucune solution ne correspond à cette recherche.' : 'La base est encore vide : elle se remplit avec les tickets résolus.'; ?></b></p>
				<p>Essayez d'autres mots ou une autre catégorie.</p>
			</div>
		<?php else : ?>
			<ol class="mciea-kb-list">
			<?php foreach ( $rows as $a ) : ?>
				<li class="mciea-box mciea-kb-item">
					<a class="mciea-kb-title" href="<?php echo esc_url( mciea_kb_url( array( 'article' => $a['id'], 'q' => $q ) ) ); ?>"><?php echo mciea_kb_hl( $a['titre'], $q ); // phpcs:ignore ?></a>
					<p class="mciea-kb-snip"><?php echo mciea_kb_snip( $a['solution'], $q ); // phpcs:ignore ?></p>
					<p class="mciea-kb-meta"><?php if ( ! empty( $a['niveau'] ) ) : ?><span class="mciea-lv lv-<?php echo esc_attr( $a['niveau'] ); ?>" title="<?php echo esc_attr( mciea_niveau_aide()[ $a['niveau'] ] ?? '' ); ?>">N<?php echo esc_html( $a['niveau'] ); ?></span><?php endif; ?><span class="mciea-prio"><?php echo esc_html( $a['cat'] ); ?></span><?php echo mciea_kb_groupe_badge( $a ); ?> <span><?php echo esc_html( mciea_type_court( $a['type'] ) ); ?></span> · <span>Résolu le <?php echo esc_html( wp_date( 'd/m/Y', $a['date'] ) ); ?></span><?php if ( $a['oui'] ) : ?> · <span><?php printf( esc_html( _n( '%d personne aidée', '%d personnes aidées', $a['oui'], 'mcie-assistance' ) ), (int) $a['oui'] ); ?></span><?php endif; ?></p>
				</li>
			<?php endforeach; ?>
			</ol>
			<?php if ( $nb > $per ) : ?>
			<nav class="mciea-kb-pages" aria-label="Pages">
				<?php for ( $i = 1; $i <= (int) ceil( $nb / $per ); $i++ ) : ?>
				<a href="<?php echo esc_url( mciea_kb_url( array_filter( array( 'groupe' => $gq, 'q' => $q, 'kbcat' => mciea_kb_cat_cle( $cat ), 'niveau' => $niv, 'kbp' => $i > 1 ? $i : null ) ) ) ); ?>"<?php echo $i === $page ? ' aria-current="page"' : ''; ?>><?php echo (int) $i; ?></a>
				<?php endfor; ?>
			</nav>
			<?php endif; ?>
		<?php endif; ?>
	</section>
	<?php
}

function mciea_view_kb_article( $id ) {
	$ok = MCIEA_CPT === get_post_type( $id ) && mciea_kb_published( $id ) && ( ! function_exists( 'mciea_kb_user_level' ) || (int) mciea_get( $id, 'niveau' ) <= mciea_kb_user_level() );
	$a  = $ok ? mciea_kb_article( $id ) : null;
	if ( $a && function_exists( 'mciea_kb_limite' ) && mciea_kb_limite() && ! mciea_kb_attribuee( $a ) ) { $a = null; } /* hors de sa base attribuée */
	if ( ! $a || '' === $a['solution'] ) {
		echo '<div class="mciea-box mciea-empty"><p><b>Cette fiche n\'existe pas ou n\'est plus publiée.</b></p><p><a class="btn" href="' . esc_url( mciea_kb_url() ) . '">Base de connaissances</a></p></div>';
		return;
	}
	if ( empty( $_COOKIE[ 'mciea_kbv_' . $id ] ) ) { update_post_meta( $id, '_mciea_kb_vues', $a['vues'] + 1 ); } // phpcs:ignore
	$q     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore
	$voted = ! empty( $_COOKIE[ 'mciea_kb_' . $id ] ); // phpcs:ignore
	$merci = isset( $_GET['merci'] ); // phpcs:ignore
	$tech  = mciea_is_tech();
	$like  = array_slice( array_values( array_filter( mciea_kb_search( '', $a['cat'] ), function ( $x ) use ( $id ) { return (int) $x['id'] !== (int) $id; } ) ), 0, 4 );
	?>
	<article class="mciea-kb-article" data-kbv="<?php echo (int) $id; ?>">
		<p><a class="mciea-small" href="<?php echo esc_url( mciea_kb_url( '' !== $q ? array( 'q' => $q ) : array() ) ); ?>">← <?php echo '' !== $q ? 'Retour aux résultats' : 'Toutes les solutions'; ?></a></p>
		<header class="mciea-box">
			<p class="mciea-kb-meta"><?php if ( ! empty( $a['niveau'] ) ) : ?><span class="mciea-lv lv-<?php echo esc_attr( $a['niveau'] ); ?>" title="<?php echo esc_attr( mciea_niveau_aide()[ $a['niveau'] ] ?? '' ); ?>">N<?php echo esc_html( $a['niveau'] ); ?></span><?php endif; ?><span class="mciea-prio"><?php echo esc_html( $a['cat'] ); ?></span><?php echo mciea_kb_groupe_badge( $a ); ?> <span><?php echo esc_html( mciea_type_court( $a['type'] ) ); ?></span> · <span>Résolu le <?php echo esc_html( wp_date( 'd/m/Y', $a['date'] ) ); ?></span> · <span><?php printf( esc_html( _n( '%d consultation', '%d consultations', max( 1, $a['vues'] + 1 ), 'mcie-assistance' ) ), (int) max( 1, $a['vues'] + 1 ) ); ?></span></p>
			<h2><?php echo esc_html( $a['titre'] ); ?></h2>
			<?php if ( $tech ) : ?><p class="mciea-small"><a href="<?php echo esc_url( mciea_page_url( array( 'ticket' => $a['id'] ) ) ); ?>">Ticket d'origine <?php echo esc_html( $a['num'] ); ?></a> · visible des techniciens seulement</p><?php endif; ?>
		</header>
		<section class="mciea-box mciea-kb-part">
			<h3>Le problème</h3>
			<div class="mciea-kb-text"><?php echo wp_kses_post( wpautop( esc_html( $a['probleme'] ) ) ); ?></div>
		</section>
		<section class="mciea-box mciea-kb-part is-solution">
			<h3>La solution</h3>
			<div class="mciea-kb-text"><?php echo wp_kses_post( make_clickable( wpautop( esc_html( $a['solution'] ) ) ) ); ?></div>
		</section>
		<div class="mciea-box mciea-kb-vote">
			<?php if ( $merci || $voted ) : ?>
				<p><b>Merci pour votre retour.</b> Il améliore le classement des solutions.</p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( mciea_page_url() ); ?>" class="mciea-kb-voteform">
					<?php mciea_nonce( 'kb_vote' ); ?>
					<input type="hidden" name="article" value="<?php echo (int) $a['id']; ?>">
					<span>Cette solution a-t-elle permis de résoudre le ticket ?</span>
					<button class="btn" type="submit" name="vote" value="oui">Oui</button>
					<button class="btn" type="submit" name="vote" value="non">Non</button>
				</form>
			<?php endif; ?>
		</div>
		<?php if ( $like ) : ?>
		<aside class="mciea-kb-like">
			<h3>Dans la même catégorie</h3>
			<ul><?php foreach ( $like as $l ) : ?><li><a href="<?php echo esc_url( mciea_kb_url( array( 'article' => $l['id'] ) ) ); ?>"><?php echo esc_html( $l['titre'] ); ?></a></li><?php endforeach; ?></ul>
		</aside>
		<?php endif; ?>
	</article>
	<script>try{document.cookie='mciea_kbv_<?php echo (int) $id; ?>=1;path=/;max-age=86400;SameSite=Lax'}catch(e){}</script>
	<?php
}

/* ------------------------------------------------------------------ */
/* Formulaires : vote, réglage d'une fiche par un technicien           */
/* ------------------------------------------------------------------ */
function mciea_do_kb_vote() {
	$id   = mciea_post( 'article', 'int' );
	$vote = mciea_post( 'vote', 'key' );
	if ( ! mciea_kb_can_read() || ! $id || ! mciea_kb_published( $id ) || ! in_array( $vote, array( 'oui', 'non' ), true ) ) { mciea_redirect( array( 'vue' => 'kb' ) ); }
	if ( empty( $_COOKIE[ 'mciea_kb_' . $id ] ) ) { // phpcs:ignore
		$k = '_mciea_kb_' . $vote;
		update_post_meta( $id, $k, (int) get_post_meta( $id, $k, true ) + 1 );
		mciea_kb_flush();
		setcookie( 'mciea_kb_' . $id, '1', array( 'expires' => time() + YEAR_IN_SECONDS, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	}
	mciea_redirect( array( 'vue' => 'kb', 'article' => $id, 'merci' => 1 ) );
}

function mciea_do_kb_edit() {
	$id = mciea_post( 'ticket', 'int' );
	if ( ! mciea_is_tech() || ! $id || MCIEA_CPT !== get_post_type( $id ) ) { mciea_redirect( array( 'mciea_err' => 'acces' ) ); }
	$etat = mciea_post( 'kb_etat', 'key' );
	update_post_meta( $id, '_mciea_kb', in_array( $etat, array( 'oui', 'non' ), true ) ? $etat : '' );
	update_post_meta( $id, '_mciea_kb_titre', mb_substr( mciea_post( 'kb_titre' ), 0, 150 ) );
	$nv = mciea_post( 'kb_niveau', 'key' );
	update_post_meta( $id, '_mciea_niveau', in_array( $nv, array( '1', '2', '3' ), true ) ? $nv : '' );
	update_post_meta( $id, '_mciea_kb_solution', mb_substr( mciea_post( 'kb_solution', 'textarea' ), 0, 8000 ) );
	mciea_kb_flush();
	mciea_redirect( array( 'ticket' => $id, 'mciea_ok' => 'kb' ) );
}

/** Encadré « Base de connaissances » dans la fiche d'un ticket (techniciens) */
function mciea_kb_ticket_box( $id ) {
	if ( ! mciea_kb_on() || ! mciea_is_tech() ) { return; }
	$st   = (string) mciea_get( $id, 'statut' );
	$fin  = in_array( $st, array( 'resolu', 'clos' ), true );
	$etat = (string) mciea_get( $id, 'kb' );
	$a    = mciea_kb_article( $id );
	$pub  = $fin && mciea_kb_published( $id ) && $a && '' !== $a['solution'];
	?>
	<details class="mciea-box mciea-kb-box"<?php echo $fin ? ' open' : ''; ?>>
		<summary><b>Base de connaissances</b> ·
			<?php if ( ! $fin ) : ?><span class="mciea-muted">ajouté automatiquement une fois le ticket résolu<?php echo 'non' === $etat ? ' (exclu)' : ''; ?></span>
			<?php elseif ( $pub ) : ?><span class="mciea-badge s-resolu">Publié</span> <a href="<?php echo esc_url( mciea_kb_url( array( 'article' => $id ) ) ); ?>">voir la fiche</a>
			<?php else : ?><span class="mciea-badge s-clos"><?php echo 'non' === $etat ? 'Exclu' : ( $a && '' === $a['solution'] ? 'Sans solution écrite' : 'Non publié' ); ?></span><?php endif; ?>
		</summary>
		<form class="mciea-form" method="post" action="<?php echo esc_url( mciea_page_url() ); ?>">
			<?php mciea_nonce( 'kb_edit' ); ?>
			<input type="hidden" name="ticket" value="<?php echo (int) $id; ?>">
			<p class="mciea-muted mciea-small">La fiche reprend l'objet, la description et vos réponses au demandeur (jamais les notes internes). Les noms, e-mails et numéros de téléphone sont masqués.</p>
			<fieldset class="mciea-types">
				<legend>Publication</legend>
				<label class="mciea-choice"><input type="radio" name="kb_etat" value="" <?php checked( $etat, '' ); ?>> <span>Automatique <?php echo mciea_opt( 'kb_auto' ) ? '(publié une fois résolu)' : '(non publié : publication manuelle activée)'; ?></span></label>
				<label class="mciea-choice"><input type="radio" name="kb_etat" value="oui" <?php checked( $etat, 'oui' ); ?>> <span>Publier dans la base</span></label>
				<label class="mciea-choice"><input type="radio" name="kb_etat" value="non" <?php checked( $etat, 'non' ); ?>> <span>Ne pas publier (cas personnel, sans intérêt pour les autres)</span></label>
			</fieldset>
			<label>Niveau de support
				<select name="kb_niveau"><option value="">—</option><?php foreach ( mciea_niveaux() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( (string) mciea_get( $id, 'niveau' ), (string) $k ); ?>><?php echo esc_html( $l . ' · ' . mciea_niveau_aide()[ $k ] ); ?></option><?php endforeach; ?></select>
			</label>
			<label>Titre public <span class="mciea-muted">(facultatif, sinon l'objet du ticket)</span>
				<input type="text" name="kb_titre" maxlength="150" value="<?php echo esc_attr( (string) mciea_get( $id, 'kb_titre' ) ); ?>" placeholder="<?php echo esc_attr( $a ? $a['titre'] : '' ); ?>">
			</label>
			<label>Solution rédigée <span class="mciea-muted">(facultatif, sinon vos réponses au demandeur)</span>
				<textarea name="kb_solution" rows="5" maxlength="8000" placeholder="Étapes de résolution, réutilisables par d'autres utilisateurs…"><?php echo esc_textarea( (string) mciea_get( $id, 'kb_solution' ) ); ?></textarea>
			</label>
			<div class="mciea-actions"><button class="btn primary" type="submit">Enregistrer la fiche</button></div>
		</form>
	</details>
	<?php
}

/* ------------------------------------------------------------------ */
/* Suggestions pendant la saisie d'un nouveau ticket                   */
/* ------------------------------------------------------------------ */
function mciea_kb_suggest() {
	$q   = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore
	$out = array();
	if ( mciea_kb_can_read() && mb_strlen( $q ) >= 3 ) {
		/* au moins un mot significatif suffit : on essaie mot par mot les plus longs */
		$words = array_filter( preg_split( '/\s+/u', $q ), function ( $w ) { return mb_strlen( $w ) >= 4; } );
		usort( $words, function ( $a, $b ) { return mb_strlen( $b ) - mb_strlen( $a ); } );
		$seen = array();
		foreach ( array_merge( array( $q ), array_slice( $words, 0, 3 ) ) as $w ) {
			foreach ( mciea_kb_search( $w ) as $a ) {
				if ( isset( $seen[ $a['id'] ] ) ) { continue; }
				$seen[ $a['id'] ] = 1;
				$out[] = array( 'titre' => $a['titre'], 'cat' => $a['cat'], 'url' => mciea_kb_url( array( 'article' => $a['id'] ) ) );
				if ( count( $out ) >= 5 ) { break 2; }
			}
		}
	}
	wp_send_json( $out );
}
add_action( 'wp_ajax_mciea_kb', 'mciea_kb_suggest' );

/** Groupe responsable d'une fiche (visible par les techniciens) : WordPress → administrateurs WordPress, sinon N1/N2/N3/ASR */
function mciea_kb_groupe_badge( $a ) {
	if ( ! function_exists( 'mciea_groupe_defaut' ) || ! mciea_is_tech() ) { return ''; }
	$cn = mciea_groupe_defaut( (string) ( $a['niveau'] ?? '1' ) ?: '1', (string) ( $a['cat'] ?? '' ) );
	return $cn ? ' <span class="mciea-grp-kb" title="Groupe responsable">' . esc_html( mciea_groupe_label( $cn ) ) . '</span>' : '';
}

/** Utilisateur sans rôle de support (ni technicien, ni administrateur, ni administrateur WordPress) */
function mciea_kb_utilisateur_simple() {
	return ! mciea_is_tech() && ! current_user_can( 'manage_options' ) && ! current_user_can( 'mciea_gerer' ) && ! current_user_can( 'mcie_dev_web' );
}

<?php
/**
 * MCIE Assistance – « Administration assistance » côté site (aux couleurs du thème).
 *
 * Réservé aux techniciens (capacité mcie_traiter_tickets) et aux administrateurs.
 * Adresse : page Assistance + ?vue=admin  (ex. https://inframcie.fr/assistance/?vue=admin)
 * Accès : menu du profil connecté (thème INFRAMCIE 2.23.24 et plus), onglet « Administration »
 * de la page Assistance.
 *
 * Contenu : indicateurs cliquables, tickets à traiter en priorité (prise en charge en un clic),
 * mes tickets, charge de l'équipe, activité récente, raccourcis d'administration.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Adresse de l'espace d'administration (utilisée par le thème) */
function mciea_admin_front_url( $args = array() ) {
	return mciea_page_url( array_merge( array( 'vue' => 'admin' ), $args ) );
}

/** Sommes-nous sur l'espace d'administration ? */
function mciea_is_admin_front() {
	$pid = (int) mciea_opt( 'page_id' );
	return $pid && is_page( $pid ) && isset( $_GET['vue'] ) && 'admin' === sanitize_key( wp_unslash( $_GET['vue'] ) ); // phpcs:ignore
}

/* Titre de la page et de l'onglet du navigateur */
add_filter( 'the_title', function ( $title, $id = 0 ) {
	if ( ! is_admin() && (int) $id === (int) mciea_opt( 'page_id' ) && mciea_is_admin_front() ) {
		return 'Administration assistance';
	}
	return $title;
}, 10, 2 );
add_filter( 'document_title_parts', function ( $parts ) {
	if ( mciea_is_admin_front() ) { $parts['title'] = 'Administration assistance'; }
	return $parts;
} );
/* Espace privé : jamais indexé */
add_action( 'wp_head', function () {
	if ( mciea_is_admin_front() ) { echo '<meta name="robots" content="noindex, nofollow">' . "\n"; }
}, 1 );

/* ------------------------------------------------------------------ */
/* Requêtes                                                            */
/* ------------------------------------------------------------------ */
function mciea_af_ouverts() {
	return array( 'key' => '_mciea_statut', 'value' => array( 'nouveau', 'en_cours', 'attente' ), 'compare' => 'IN' );
}

function mciea_af_non_assigne() {
	return array( 'relation' => 'OR', array( 'key' => '_mciea_tech', 'compare' => 'NOT EXISTS' ), array( 'key' => '_mciea_tech', 'value' => '0' ) );
}

function mciea_af_count( $meta ) {
	$q = new WP_Query( array(
		'post_type'      => MCIEA_CPT,
		'post_status'    => 'private',
		'posts_per_page' => 1,
		'fields'         => 'ids',
		'no_found_rows'  => false,
		'meta_query'     => array_merge( array( 'relation' => 'AND' ), $meta ), // phpcs:ignore
	) );
	return (int) $q->found_posts;
}

function mciea_af_list( $meta, $n = 8 ) {
	$q = new WP_Query( array(
		'post_type'      => MCIEA_CPT,
		'post_status'    => 'private',
		'posts_per_page' => $n,
		'no_found_rows'  => true,
		'meta_key'       => '_mciea_maj', // phpcs:ignore
		'orderby'        => 'meta_value_num',
		'order'          => 'DESC',
		'meta_query'     => array_merge( array( 'relation' => 'AND' ), $meta ), // phpcs:ignore
	) );
	return array_filter( array_map( 'mciea_ticket', $q->posts ) );
}

/* ------------------------------------------------------------------ */
/* Affichage                                                           */
/* ------------------------------------------------------------------ */
function mciea_view_admin() {
	if ( ! mciea_is_tech() ) {
		echo '<div class="mciea-box mciea-empty"><p><b>Espace réservé aux techniciens du support.</b></p>';
		if ( ! is_user_logged_in() ) {
			echo '<p><a class="btn primary" href="' . esc_url( wp_login_url( mciea_admin_front_url() ) ) . '">Se connecter</a></p>';
		}
		echo '</div>';
		return;
	}
	$uid   = get_current_user_id();
	$moi   = array( 'key' => '_mciea_tech', 'value' => $uid );
	$hp    = array( 'key' => '_mciea_prio', 'value' => array( 'haute', 'urgente' ), 'compare' => 'IN' );
	$sem   = array( 'key' => '_mciea_resolu_le', 'value' => time() - 7 * DAY_IN_SECONDS, 'compare' => '>=', 'type' => 'NUMERIC' );
	$kpis  = array(
		array( 'Nouveaux', mciea_af_count( array( array( 'key' => '_mciea_statut', 'value' => 'nouveau' ) ) ), array( 'statut' => 'nouveau' ), 's-nouveau' ),
		array( 'Non assignés', mciea_af_count( array( mciea_af_ouverts(), mciea_af_non_assigne() ) ), array( 'statut' => 'ouverts', 'tech' => 'aucun' ), 'is-warn' ),
		array( 'Mes tickets ouverts', mciea_af_count( array( mciea_af_ouverts(), $moi ) ), array( 'statut' => 'ouverts', 'tech' => 'moi' ), 'is-mine' ),
		array( 'Urgents / haute', mciea_af_count( array( mciea_af_ouverts(), $hp ) ), array( 'statut' => 'ouverts', 'prio' => 'hp' ), 'is-urgent' ),
		array( 'En attente du demandeur', mciea_af_count( array( array( 'key' => '_mciea_statut', 'value' => 'attente' ) ) ), array( 'statut' => 'attente' ), 's-attente' ),
		array( 'Résolus (7 jours)', mciea_af_count( array( $sem ) ), array( 'statut' => 'resolu' ), 's-resolu' ),
	);
	$prio  = mciea_af_list( array( mciea_af_ouverts(), array( 'relation' => 'OR', $hp, mciea_af_non_assigne() ) ), 8 );
	$mes   = mciea_af_list( array( mciea_af_ouverts(), $moi ), 8 );
	$recent = mciea_af_list( array(), 8 );
	$u     = wp_get_current_user();
	?>
	<section class="mciea-af">
		<header class="mciea-af-head">
			<div>
				<p class="mciea-af-hello">Bonjour <?php echo esc_html( $u->display_name ); ?> · <?php echo esc_html( wp_date( 'l j F Y' ) ); ?></p>
				<h2>Tableau de bord du support</h2>
			</div>
			<div class="mciea-af-actions">
				<a class="btn primary" href="<?php echo esc_url( mciea_page_url( array( 'vue' => 'nouveau' ) ) ); ?>">Ouvrir un ticket pour un utilisateur</a>
				<a class="btn" href="<?php echo esc_url( mciea_page_url( array( 'vue' => 'file' ) ) ); ?>">File des tickets</a>
			</div>
		</header>

		<div class="mciea-stats mciea-af-kpis">
			<?php foreach ( $kpis as $k ) : ?>
			<a class="mciea-stat <?php echo esc_attr( $k[3] ); ?>" href="<?php echo esc_url( mciea_page_url( array_merge( array( 'vue' => 'file' ), $k[2] ) ) ); ?>"><b><?php echo (int) $k[1]; ?></b><span><?php echo esc_html( $k[0] ); ?></span></a>
			<?php endforeach; ?>
		</div>

		<div class="mciea-af-grid">
			<div class="mciea-box mciea-af-card">
				<div class="mciea-af-card-head"><h3>À traiter en priorité</h3><span class="mciea-muted mciea-small">Urgents, haute priorité et non assignés</span></div>
				<?php mciea_af_rows( $prio, true ); ?>
			</div>
			<div class="mciea-box mciea-af-card">
				<div class="mciea-af-card-head"><h3>Mes tickets en cours</h3><a class="mciea-small" href="<?php echo esc_url( mciea_page_url( array( 'vue' => 'file', 'tech' => 'moi' ) ) ); ?>">Tout voir →</a></div>
				<?php mciea_af_rows( $mes, false ); ?>
			</div>
			<div class="mciea-box mciea-af-card">
				<div class="mciea-af-card-head"><h3>Charge de l'équipe</h3><span class="mciea-muted mciea-small">Tickets ouverts par technicien</span></div>
				<?php mciea_af_equipe(); ?>
			</div>
			<div class="mciea-box mciea-af-card">
				<div class="mciea-af-card-head"><h3>Activité récente</h3><a class="mciea-small" href="<?php echo esc_url( mciea_page_url( array( 'vue' => 'file', 'statut' => 'tous' ) ) ); ?>">Tous les tickets →</a></div>
				<?php mciea_af_rows( $recent, false, true ); ?>
			</div>
		</div>

		<div class="mciea-box mciea-af-links">
			<h3>Outils d'administration</h3>
			<ul>
				<li><a href="<?php echo esc_url( mciea_page_url( array( 'vue' => 'file' ) ) ); ?>"><b>File des tickets</b><span>Filtres, recherche par numéro ou par mots</span></a></li>
				<?php if ( function_exists( 'mciea_kb_on' ) && mciea_kb_on() ) : ?><li><a href="<?php echo esc_url( mciea_kb_url() ); ?>"><b>Base de connaissances</b><span><?php echo (int) count( mciea_kb_index() ); ?> solution(s) issues des tickets résolus et clos</span></a></li><?php endif; ?>
				<li><a href="<?php echo esc_url( mciea_page_url( array( 'vue' => 'file', 'statut' => 'termines' ) ) ); ?>"><b>Tickets terminés</b><span>Résolus et clos, avec leur fil d'échanges</span></a></li>
				<?php if ( function_exists( 'mciea_can_manage' ) && mciea_can_manage() ) : ?>
				<li><a href="<?php echo esc_url( mciea_outils_url() ); ?>"><b>Outils d'administration</b><span>Équipe et rôles, réglages, groupes du Synology, tickets d'exemple, maintenance</span></a></li>
				<li><a href="<?php echo esc_url( mciea_outils_url() . '#equipe' ); ?>"><b>Équipe du support</b><span>Techniciens N1, N2, N3, administrateurs : donner ou retirer un rôle</span></a></li>
				<li><a href="<?php echo esc_url( mciea_outils_url() . '#reglages' ); ?>"><b>Réglages de l'assistance</b><span>E-mail du support, catégories, réponses types, accès</span></a></li>
				<?php endif; ?>
			</ul>
		</div>
	</section>
	<?php
}

/** Lignes compactes de tickets ; $prendre : bouton « Prendre » ; $tech : afficher le technicien */
function mciea_af_rows( $tickets, $prendre = false, $tech = false ) {
	if ( ! $tickets ) {
		echo '<p class="mciea-af-empty">Rien à signaler.</p>';
		return;
	}
	echo '<ul class="mciea-af-list">';
	foreach ( $tickets as $t ) {
		$url = mciea_page_url( array( 'ticket' => $t['id'] ) );
		$tu  = $t['tech'] ? get_userdata( $t['tech'] ) : null;
		echo '<li class="s-' . esc_attr( $t['statut'] ) . '">';
		echo '<div class="mciea-af-main"><a href="' . esc_url( $url ) . '"><span class="mciea-num">' . esc_html( $t['num'] ) . '</span> ' . esc_html( $t['objet'] ) . '</a>';
		echo '<span class="mciea-sub">' . esc_html( $t['nom'] ) . ' · ' . esc_html( mciea_depuis( $t['maj'] ? $t['maj'] : strtotime( $t['date'] ) ) )
			. ( $tech ? ' · ' . ( $tu ? esc_html( $tu->display_name ) : 'non assigné' ) : '' ) . '</span></div>';
		echo '<div class="mciea-af-tags">' . mciea_prio_badge( $t['prio'] ) . mciea_badge( $t['statut'] ); // phpcs:ignore
		if ( $prendre && $t['tech'] !== get_current_user_id() && ! in_array( $t['statut'], array( 'resolu', 'clos' ), true ) ) {
			echo '<form method="post" action="' . esc_url( mciea_page_url() ) . '">';
			mciea_nonce( 'etat' );
			echo '<input type="hidden" name="ticket" value="' . (int) $t['id'] . '"><input type="hidden" name="quoi" value="prendre"><input type="hidden" name="retour" value="admin">';
			echo '<button class="btn mciea-af-take" type="submit" title="Prendre en charge">Prendre</button></form>';
		}
		if ( function_exists( 'mciea_assigner_form' ) ) { echo mciea_assigner_form( $t, 'admin' ); } // phpcs:ignore
		echo '</div></li>';
	}
	echo '</ul>';
}

/** Charge par technicien (tickets ouverts) */
function mciea_af_equipe() {
	$rows = array();
	foreach ( mciea_techniciens() as $tu ) {
		$rows[] = array( $tu->display_name, mciea_af_count( array( mciea_af_ouverts(), array( 'key' => '_mciea_tech', 'value' => (int) $tu->ID ) ) ), array( 'tech' => (int) $tu->ID ) );
	}
	$rows[] = array( 'Non assignés', mciea_af_count( array( mciea_af_ouverts(), mciea_af_non_assigne() ) ), array( 'tech' => 'aucun' ) );
	$max    = max( 1, max( wp_list_pluck( $rows, 1 ) ) );
	echo '<ul class="mciea-af-team">';
	foreach ( $rows as $r ) {
		echo '<li><a href="' . esc_url( mciea_page_url( array_merge( array( 'vue' => 'file', 'statut' => 'ouverts' ), $r[2] ) ) ) . '"><span class="mciea-af-who">' . esc_html( $r[0] ) . '</span>'
			. '<span class="mciea-af-bar"><i style="width:' . (int) round( 100 * $r[1] / $max ) . '%"></i></span><b>' . (int) $r[1] . '</b></a></li>';
	}
	echo '</ul>';
}

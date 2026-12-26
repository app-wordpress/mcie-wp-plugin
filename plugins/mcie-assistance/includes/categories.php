<?php
/**
 * MCIE Assistance – catégories construites à partir de la base de connaissances et des tickets existants.
 *
 *  - Inventaire : chaque catégorie utilisée par une fiche de la base, une solution type ou un ticket
 *    (nouveau, en cours, en attente, résolu, clos) est ajoutée à la liste des catégories (Réglages).
 *  - Classement : les tickets sans catégorie, en « Autre » ou dans une catégorie inconnue sont classés
 *    d'après leur objet et leur description (mots-clés + titres des fiches de la base de chaque catégorie).
 *    L'ancienne catégorie est gardée (_mciea_cat_avant) et une ligne est ajoutée dans le fil.
 *  - Les nouveaux tickets envoyés en « Autre » sont classés de la même façon.
 *  - Vue « Catégories » (?vue=categories) : nombre de tickets par catégorie et par statut, fiches de la base.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCIEA_CATEGORIES_V', '1' );

/** Mots-clés de chaque catégorie (texte sans accents, en minuscules) */
function mciea_categories_motscles() {
	return (array) apply_filters( 'mciea_categories_motscles', array(
		'Site intranet (WordPress)'    => array( 'site', 'intranet', 'wordpress', 'inframcie', 'wp-admin', 'page', 'abonnement', 'essai', 'paiement', 'stripe', 'paypal', 'cache', 'extension', 'theme', '404', 'profil', 'menu', 'ticket' ),
		'Annuaire LDAP (Synology)'     => array( 'ldap', 'annuaire', 'dsm', 'synology', 'nas', 'groupe', 'ldaps', 'smnas', 'drive', 'application synology' ),
		'Compte et mot de passe'       => array( 'mot de passe', 'mdp', 'compte', 'verrouille', 'identifiant', 'mfa', 'double authentification', 'expire', 'session', 'oublie' ),
		'Logiciel et applications'     => array( 'logiciel', 'application', 'installer', 'installation', 'office', 'word', 'excel', 'teams', 'licence', 'plante', 'demarre pas', 'navigateur', 'chrome', 'firefox' ),
		'Matériel (poste, imprimante)' => array( 'imprimante', 'impression', 'imprimer', 'ecran', 'clavier', 'souris', 'poste', 'ordinateur', 'pc ', 'portable', 'disque', 'bitlocker', 'son', 'casque', 'micro', 'camera', 'toner', 'scanner', 'ecran bleu' ),
		'Messagerie'                   => array( 'mail', 'e-mail', 'courriel', 'outlook', 'messagerie', 'boite', 'piece jointe', 'spam', 'liste de diffusion', 'thunderbird' ),
		'Réseau et Internet'           => array( 'reseau', 'internet', 'wifi', 'wi-fi', 'vpn', 'dns', 'dhcp', 'adresse ip', 'cable', 'switch', 'lenteur', 'connexion internet', 'proxy', 'ping' ),
		'Serveurs et infrastructure'   => array( 'serveur', 'sauvegarde', 'restauration', 'machine virtuelle', ' vm', 'hyperviseur', 'proxmox', 'esxi', 'hyper-v', 'active directory', 'gpo', 'wsus', 'pfsense', 'pare-feu', 'controleur de domaine', 'zabbix', 'glpi' ),
		'Sécurité'                     => array( 'virus', 'hameconnage', 'phishing', 'rancon', 'malware', 'pirate', 'piratage', 'compromis', 'suspect', 'certificat', 'antivirus', 'fuite' ),
		'Téléphonie'                   => array( 'telephone', 'telephonie', 'softphone', 'appel', 'standard', 'voip', 'sip', 'combine' ),
	) );
}

/** Texte replié (minuscules, sans accents) */
function mciea_cat_fold( $s ) {
	return function_exists( 'mciea_kb_fold' ) ? mciea_kb_fold( $s ) : strtolower( remove_accents( (string) $s ) );
}

/** Mots significatifs des titres de la base de connaissances, par catégorie (cache 12 h) */
function mciea_categories_mots_kb() {
	$c = get_transient( 'mciea_cat_mots_kb' );
	if ( is_array( $c ) ) { return $c; }
	$vide = array( 'avec', 'dans', 'pour', 'sans', 'plus', 'votre', 'apres', 'avant', 'depuis', 'entre', 'comment', 'ouvrir', 'impossible', 'probleme', 'demande', 'nouveau', 'nouvelle', 'utilisateur', 'faire' );
	$out  = array();
	if ( function_exists( 'mciea_kb_search' ) ) {
		foreach ( mciea_kb_search( '', '' ) as $a ) {
			foreach ( preg_split( '/[^a-z0-9-]+/', mciea_cat_fold( $a['titre'] ) ) as $w ) {
				if ( strlen( $w ) >= 5 && ! in_array( $w, $vide, true ) ) { $out[ $a['cat'] ][ $w ] = ( $out[ $a['cat'] ][ $w ] ?? 0 ) + 1; }
			}
		}
	}
	set_transient( 'mciea_cat_mots_kb', $out, 12 * HOUR_IN_SECONDS );
	return $out;
}

/** Catégorie la plus probable pour un texte ('' si rien de sûr) */
function mciea_categorie_deviner( $texte ) {
	$t     = ' ' . preg_replace( '/\s+/', ' ', mciea_cat_fold( $texte ) ) . ' ';
	$cats  = mciea_categories();
	$score = array();
	foreach ( mciea_categories_motscles() as $cat => $mots ) {
		foreach ( $mots as $m ) {
			$m = trim( $m );
			$f = strlen( $m ) < 5 ? '([^a-z0-9]|$)' : ''; /* mots courts : mot entier (son ≠ sonne) */
			if ( preg_match( '/(^|[^a-z0-9])' . preg_quote( $m, '/' ) . $f . '/', $t ) ) { $score[ $cat ] = ( $score[ $cat ] ?? 0 ) + 2; }
		}
	}
	foreach ( mciea_categories_mots_kb() as $cat => $mots ) {
		foreach ( $mots as $w => $n ) {
			if ( false !== strpos( $t, ' ' . $w ) ) { $score[ $cat ] = ( $score[ $cat ] ?? 0 ) + 1; }
		}
	}
	foreach ( array_keys( $score ) as $c ) { if ( ! in_array( $c, $cats, true ) || 'Autre' === $c ) { unset( $score[ $c ] ); } }
	if ( ! $score ) { return ''; }
	if ( isset( $score['Sécurité'] ) ) { $score['Sécurité'] += 0.5; } /* à égalité, la sécurité l'emporte (hameçonnage par mail…) */
	arsort( $score );
	$best = array_slice( $score, 0, 2, true );
	$v    = array_values( $best );
	/* au moins 2 points et une avance nette sur la deuxième catégorie */
	return ( $v[0] >= 2 && ( ! isset( $v[1] ) || $v[0] > $v[1] ) ) ? (string) array_key_first( $best ) : '';
}

/** Comptage des tickets par catégorie et par statut (hors solutions types) */
function mciea_categories_stats() {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore
		"SELECT COALESCE(c.meta_value,'') AS cat, COALESCE(s.meta_value,'nouveau') AS statut, COUNT(*) AS n
		 FROM {$wpdb->posts} p
		 LEFT JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = '_mciea_cat'
		 LEFT JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_mciea_statut'
		 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_mciea_modele'
		 WHERE p.post_type = %s AND p.post_status = 'private' AND m.meta_id IS NULL
		 GROUP BY cat, statut", MCIEA_CPT ), ARRAY_A );
	$out = array();
	foreach ( (array) $rows as $r ) {
		$c = '' !== trim( $r['cat'] ) ? trim( $r['cat'] ) : 'Autre';
		$out[ $c ][ $r['statut'] ] = ( $out[ $c ][ $r['statut'] ] ?? 0 ) + (int) $r['n'];
	}
	return $out;
}

/** Nombre de fiches publiées dans la base, par catégorie */
function mciea_categories_kb() {
	$out = array();
	if ( function_exists( 'mciea_kb_search' ) ) { foreach ( mciea_kb_search( '', '' ) as $a ) { $out[ $a['cat'] ] = ( $out[ $a['cat'] ] ?? 0 ) + 1; } }
	return $out;
}

/**
 * Ajoute à la liste des catégories celles de la base de connaissances (fiches et solutions types)
 * et celles des tickets de tous les statuts. « Autre » reste en dernier. Retourne les catégories ajoutées.
 */
function mciea_categories_sync() {
	$liste = mciea_categories();
	$vues  = array();
	if ( function_exists( 'mciea_modeles_parse' ) ) { foreach ( mciea_modeles_parse() as $m ) { $vues[] = $m['cat']; } }
	$vues = array_merge( $vues, array_keys( mciea_categories_kb() ), array_keys( mciea_categories_stats() ) );
	$new  = array();
	foreach ( array_unique( array_filter( array_map( 'trim', $vues ) ) ) as $c ) {
		if ( ! in_array( $c, $liste, true ) && 'Autre' !== $c ) { $liste[] = $c; $new[] = $c; }
	}
	$liste   = array_values( array_diff( $liste, array( 'Autre' ) ) );
	$liste[] = 'Autre';
	$o       = (array) get_option( 'mciea_reglages', array() );
	$txt     = implode( "\n", $liste );
	if ( ( $o['categories'] ?? '' ) !== $txt ) { $o['categories'] = $txt; update_option( 'mciea_reglages', $o ); }
	return $new;
}

/**
 * Classe les tickets (tous statuts) sans catégorie, en « Autre » ou dans une catégorie inconnue.
 * $max : nombre de tickets examinés. Retourne array( classés, examinés ).
 */
function mciea_categories_classer( $max = 300, $toutes = false ) {
	$cats = mciea_categories();
	$ids  = get_posts( array( 'post_type' => MCIEA_CPT, 'post_status' => 'private', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'mciea_avec_modeles' => true,
		'meta_query' => array( array( 'key' => '_mciea_modele', 'compare' => 'NOT EXISTS' ) ) ) ); // phpcs:ignore
	$n = 0; $vu = 0;
	foreach ( $ids as $id ) {
		if ( $vu >= $max ) { break; }
		$cat = trim( (string) get_post_meta( $id, '_mciea_cat', true ) );
		if ( ! $toutes && '' !== $cat && 'Autre' !== $cat && in_array( $cat, $cats, true ) ) { continue; }
		if ( get_post_meta( $id, '_mciea_cat_examine', true ) === MCIEA_CATEGORIES_V && ! $toutes ) { continue; }
		$vu++;
		update_post_meta( $id, '_mciea_cat_examine', MCIEA_CATEGORIES_V );
		$p   = get_post( $id );
		$new = $p ? mciea_categorie_deviner( $p->post_title . ' ' . $p->post_title . ' ' . $p->post_content ) : '';
		if ( '' === $new || $new === $cat ) { continue; }
		if ( '' !== $cat && ! get_post_meta( $id, '_mciea_cat_avant', true ) ) { update_post_meta( $id, '_mciea_cat_avant', $cat ); }
		update_post_meta( $id, '_mciea_cat', $new );
		mciea_add_message( $id, 'Catégorie : ' . $new . ( '' !== $cat ? ' (au lieu de « ' . $cat . ' »)' : '' ) . ' — classement automatique d\'après la base de connaissances.', 'systeme' );
		$n++;
	}
	if ( $n && function_exists( 'mciea_kb_flush' ) ) { mciea_kb_flush(); }
	return array( $n, $vu );
}

/* Mise à niveau : inventaire des catégories puis classement des tickets existants (par lots) */
add_action( 'admin_init', function () {
	if ( MCIEA_CATEGORIES_V === get_option( 'mciea_categories_v' ) || wp_doing_ajax() || wp_doing_cron() ) { return; }
	if ( get_transient( 'mciea_cat_lock' ) ) { return; }
	set_transient( 'mciea_cat_lock', 1, MINUTE_IN_SECONDS );
	mciea_categories_sync();
	list( , $vu ) = mciea_categories_classer( 300 );
	if ( $vu < 300 ) { update_option( 'mciea_categories_v', MCIEA_CATEGORIES_V, false ); }
	delete_transient( 'mciea_cat_lock' );
} );

/* Nouveau ticket en « Autre » : catégorie devinée (avant le choix du groupe, priorité 20) */
add_action( 'wp_insert_post', function ( $id, $post, $update ) {
	if ( $update || MCIEA_CPT !== $post->post_type || get_post_meta( $id, '_mciea_modele', true ) ) { return; }
	$cat = (string) get_post_meta( $id, '_mciea_cat', true );
	if ( '' !== $cat && 'Autre' !== $cat ) { return; }
	$new = mciea_categorie_deviner( $post->post_title . ' ' . $post->post_title . ' ' . $post->post_content );
	if ( '' !== $new ) {
		update_post_meta( $id, '_mciea_cat', $new );
		update_post_meta( $id, '_mciea_cat_auto', 1 );
	}
}, 15, 3 );

/* La liste est remise à jour quand la base change (nouvelle fiche, nouvelle catégorie dans un ticket) */
add_action( 'updated_post_meta', 'mciea_categories_maj', 10, 3 );
add_action( 'added_post_meta', 'mciea_categories_maj', 10, 3 );
function mciea_categories_maj( $mid, $id, $key ) {
	if ( in_array( $key, array( '_mciea_cat', '_mciea_kb' ), true ) ) { delete_transient( 'mciea_cat_mots_kb' ); }
}

/* ------------------------------------------------------------------ */
/* Vue « Catégories »                                                  */
/* ------------------------------------------------------------------ */
function mciea_view_categories() {
	if ( ! mciea_is_tech() ) { echo '<div class="mciea-box mciea-empty"><p>Page réservée aux techniciens.</p></div>'; return; }
	$m = get_transient( 'mciea_cat_msg_' . get_current_user_id() );
	if ( $m ) { delete_transient( 'mciea_cat_msg_' . get_current_user_id() ); echo '<div class="mciea-box mciea-ok" role="status">' . esc_html( $m ) . '</div>'; }
	$stats = mciea_categories_stats();
	$kb    = mciea_categories_kb();
	$cats  = mciea_categories();
	foreach ( array_keys( $stats + $kb ) as $c ) { if ( ! in_array( $c, $cats, true ) ) { $cats[] = $c; } }
	$st    = array( 'nouveau', 'en_cours', 'attente', 'resolu', 'clos' );
	$tot   = array_fill_keys( array_merge( $st, array( 'total', 'kb' ) ), 0 );
	?>
	<div class="mciea-head"><h2>Catégories</h2></div>
	<p class="mciea-muted">Catégories de la base de connaissances et des tickets déjà créés, avec le nombre de tickets par statut. Cliquez sur un nombre pour ouvrir la file filtrée.</p>
	<div class="mciea-table-wrap"><table class="mciea-table mciea-cats">
		<thead><tr><th>Catégorie</th><?php foreach ( $st as $s ) : ?><th class="num"><?php echo esc_html( mciea_label( mciea_statuts(), $s ) ); ?></th><?php endforeach; ?><th class="num">Total</th><th class="num">Fiches de la base</th></tr></thead>
		<tbody>
		<?php foreach ( $cats as $c ) :
			$r = $stats[ $c ] ?? array(); $t = array_sum( $r ); $k = (int) ( $kb[ $c ] ?? 0 );
			foreach ( $st as $s ) { $tot[ $s ] += (int) ( $r[ $s ] ?? 0 ); }
			$tot['total'] += $t; $tot['kb'] += $k;
			?>
			<tr>
				<th scope="row"><?php echo esc_html( $c ); ?><?php echo in_array( $c, mciea_categories(), true ) ? '' : ' <span class="mciea-muted">(hors liste)</span>'; ?></th>
				<?php foreach ( $st as $s ) : $v = (int) ( $r[ $s ] ?? 0 ); ?>
					<td class="num"><?php echo $v ? '<a href="' . esc_url( mciea_page_url( array( 'vue' => 'file', 'statut' => $s, 'cat' => $c ) ) ) . '">' . $v . '</a>' : '<span class="mciea-muted">0</span>'; ?></td>
				<?php endforeach; ?>
				<td class="num"><b><?php echo $t ? '<a href="' . esc_url( mciea_page_url( array( 'vue' => 'file', 'statut' => 'tous', 'cat' => $c ) ) ) . '">' . (int) $t . '</a>' : '0'; ?></b></td>
				<td class="num"><?php echo $k ? '<a href="' . esc_url( mciea_kb_url( array( 'cat' => $c ) ) ) . '">' . $k . '</a>' : '<span class="mciea-muted">0</span>'; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
		<tfoot><tr><th scope="row">Total</th><?php foreach ( $st as $s ) : ?><td class="num"><?php echo (int) $tot[ $s ]; ?></td><?php endforeach; ?><td class="num"><b><?php echo (int) $tot['total']; ?></b></td><td class="num"><?php echo (int) $tot['kb']; ?></td></tr></tfoot>
	</table></div>
	<?php if ( function_exists( 'mciea_can_manage' ) && mciea_can_manage() ) : ?>
	<form method="post" action="<?php echo esc_url( mciea_page_url() ); ?>" class="mciea-actions">
		<?php mciea_nonce( 'categories' ); ?>
		<button class="btn primary" type="submit" name="cat_quoi" value="sync">Mettre à jour les catégories et classer les tickets</button>
		<button class="btn" type="submit" name="cat_quoi" value="tout">Reclasser tous les tickets</button>
		<span class="mciea-muted mciea-small">Ajoute les catégories de la base et des tickets, puis classe les tickets en « Autre » ou sans catégorie. « Reclasser tous » revoit aussi les tickets déjà classés (une ligne est ajoutée dans leur fil). La liste se modifie dans Outils d'administration › Réglages.</span>
	</form>
	<?php endif;
}

function mciea_do_categories() {
	if ( ! function_exists( 'mciea_can_manage' ) || ! mciea_can_manage() ) { mciea_redirect( array( 'mciea_err' => 'acces' ) ); }
	$tout = 'tout' === mciea_post( 'cat_quoi', 'key' );
	$new  = mciea_categories_sync();
	delete_transient( 'mciea_cat_mots_kb' );
	list( $n, $vu ) = mciea_categories_classer( 2000, $tout );
	$msg = ( $new ? count( $new ) . ' catégorie(s) ajoutée(s) : ' . implode( ', ', $new ) . '. ' : 'Aucune nouvelle catégorie. ' )
		. sprintf( '%d ticket(s) examiné(s), %d classé(s).', $vu, $n );
	set_transient( 'mciea_cat_msg_' . get_current_user_id(), $msg, 120 );
	mciea_redirect( array( 'vue' => 'categories' ) );
}

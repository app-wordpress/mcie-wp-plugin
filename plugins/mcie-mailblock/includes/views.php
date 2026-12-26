<?php
/**
 * MCIE Mail Block – pages d'administration.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciemb_form_debut( $do, $onglet, $attrs = '' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $attrs . '>'; // phpcs:ignore
	wp_nonce_field( 'mciemb' );
	echo '<input type="hidden" name="action" value="mciemb"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="onglet" value="' . esc_attr( $onglet ) . '">';
}

function mciemb_aide( $t ) { return '<span class="mciemb-i" tabindex="0" role="note" aria-label="' . esc_attr( $t ) . '" data-tip="' . esc_attr( $t ) . '">?</span>'; }

function mciemb_page() {
	if ( ! current_user_can( mciemb_cap() ) ) { wp_die( 'Accès refusé.' ); }
	$tab = isset( $_GET['onglet'] ) ? sanitize_key( wp_unslash( $_GET['onglet'] ) ) : 'tableau'; // phpcs:ignore
	if ( ! isset( mciemb_onglets()[ $tab ] ) ) { $tab = 'tableau'; }
	echo '<div class="wrap mciemb">';
	echo '<h1 class="mciemb-titre"><span class="dashicons dashicons-shield"></span> Blocage des e-mails <small>MCIE Mail Block ' . esc_html( MCIEMB_VERSION ) . '</small>';
	echo mciemb_opt( 'actif' ) ? ( mciemb_opt( 'mode_test' ) ? ' <span class="mciemb-etat test">Mode test</span>' : ' <span class="mciemb-etat on">Protection active</span>' ) : ' <span class="mciemb-etat off">Désactivé</span>';
	echo '</h1>';
	echo '<nav class="nav-tab-wrapper">';
	foreach ( mciemb_onglets() as $k => $l ) { printf( '<a class="nav-tab%s" href="%s">%s</a>', $k === $tab ? ' nav-tab-active' : '', esc_url( mciemb_url( array( 'onglet' => $k ) ) ), esc_html( $l ) ); }
	echo '</nav>';
	$f = get_transient( 'mciemb_flash_' . get_current_user_id() );
	if ( $f ) { delete_transient( 'mciemb_flash_' . get_current_user_id() ); printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $f[0] ), esc_html( $f[1] ) ); }
	delete_transient( 'mciemb_stats' );
	call_user_func( 'mciemb_vue_' . $tab );
	echo '</div>';
}

/* ================================================================== */
function mciemb_vue_tableau() {
	$s   = mciemb_stats();
	$max = max( 1, (int) max( array_merge( array( 1 ), array_map( 'intval', wp_list_pluck( $s['jours'], 'n' ) ) ) ) );
	?>
	<div class="mciemb-cartes">
		<div class="mciemb-carte"><b><?php echo (int) $s['j1']; ?></b><span>bloqués en 24 h</span></div>
		<div class="mciemb-carte"><b><?php echo (int) $s['j7']; ?></b><span>bloqués en 7 jours</span></div>
		<div class="mciemb-carte"><b><?php echo (int) $s['j30']; ?></b><span>bloqués en 30 jours</span></div>
		<div class="mciemb-carte"><b><?php echo (int) $s['regles']; ?></b><span>règles actives</span></div>
		<div class="mciemb-carte"><b><?php echo (int) $s['auto']; ?></b><span>IP bloquées automatiquement</span></div>
		<?php if ( $s['test'] ) : ?><div class="mciemb-carte test"><b><?php echo (int) $s['test']; ?></b><span>auraient été bloqués (mode test, 7 j)</span></div><?php endif; ?>
	</div>
	<div class="mciemb-grille">
		<section class="mciemb-boite mciemb-large">
			<h2>Envois bloqués par jour (30 jours)</h2>
			<?php if ( ! $s['jours'] ) : ?><p class="description">Aucun envoi bloqué pour l'instant.</p><?php else : ?>
			<div class="mciemb-histo" role="img" aria-label="Envois bloqués par jour">
				<?php foreach ( $s['jours'] as $j ) : ?><span style="--h:<?php echo esc_attr( round( 100 * $j['n'] / $max ) ); ?>%" title="<?php echo esc_attr( wp_date( 'd/m', strtotime( $j['v'] ) ) . ' : ' . $j['n'] ); ?>"><i><?php echo (int) $j['n']; ?></i></span><?php endforeach; ?>
			</div>
			<?php endif; ?>
		</section>
		<?php
		$blocs = array(
			'canaux'  => array( 'Par canal (30 j)', function ( $v ) { return mciemb_canaux()[ $v ][0] ?? $v; } ),
			'raisons' => array( 'Par raison (30 j)', function ( $v ) { return mciemb_raisons()[ $v ] ?? $v; } ),
			'top_ip'  => array( 'IP les plus bloquées (7 j)', null, 'ip' ),
			'top_em'  => array( 'Adresses les plus bloquées (30 j)', null, 'email' ),
			'top_nm'  => array( 'Noms les plus bloqués (30 j)', null, 'nom' ),
		);
		foreach ( $blocs as $k => $b ) :
			?>
			<section class="mciemb-boite"><h2><?php echo esc_html( $b[0] ); ?></h2>
			<?php if ( ! $s[ $k ] ) : ?><p class="description">—</p><?php else : $m = max( 1, (int) $s[ $k ][0]['n'] ); ?>
				<ul class="mciemb-barres">
				<?php foreach ( $s[ $k ] as $r ) : ?>
					<li><span class="l"><?php echo esc_html( $b[1] ? $b[1]( $r['v'] ) : $r['v'] ); ?></span><span class="b"><i style="width:<?php echo esc_attr( round( 100 * $r['n'] / $m ) ); ?>%"></i></span><span class="n"><?php echo (int) $r['n']; ?></span>
					<?php if ( ! empty( $b[2] ) ) : ?><a class="mciemb-mini" href="<?php echo esc_url( mciemb_url( array( 'onglet' => 'journal', 'q' => $r['v'] ) ) ); ?>">voir</a><?php endif; ?></li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			</section>
		<?php endforeach; ?>
		<section class="mciemb-boite"><h2>Ajout rapide</h2>
			<?php mciemb_form_debut( 'rapide', 'tableau' ); ?>
				<p><label for="mb-rap" class="screen-reader-text">Valeurs à bloquer</label><textarea id="mb-rap" name="valeurs" rows="5" class="large-text code" placeholder="203.0.113.7&#10;198.51.100.0/24&#10;spam@exemple.com&#10;@domaine-douteux.ru&#10;Crypto Bonus"></textarea></p>
				<p class="description">Une valeur par ligne. Le type est deviné : IP, réseau ou plage → IP ; contient @ ou ressemble à un domaine → e-mail ; sinon → nom affiché (contient).</p>
				<p><button class="button button-primary">Bloquer partout</button></p>
			</form>
		</section>
	</div>
	<?php
}

/* ================================================================== */
function mciemb_vue_regles() { mciemb_vue_liste( 'bloc' ); }
function mciemb_vue_blanche() { mciemb_vue_liste( 'blanc' ); }

function mciemb_vue_liste( $liste ) {
	global $wpdb;
	$onglet = 'bloc' === $liste ? 'regles' : 'blanche';
	$t      = mciemb_table( 'regles' );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$ftype  = isset( $_GET['ftype'] ) ? sanitize_key( wp_unslash( $_GET['ftype'] ) ) : '';
	$fetat  = isset( $_GET['fetat'] ) ? sanitize_key( wp_unslash( $_GET['fetat'] ) ) : '';
	$forig  = isset( $_GET['forig'] ) ? sanitize_key( wp_unslash( $_GET['forig'] ) ) : '';
	$q      = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	$tri    = isset( $_GET['tri'] ) && in_array( $_GET['tri'], array( 'id', 'hits', 'dernier', 'valeur', 'expire' ), true ) ? sanitize_key( $_GET['tri'] ) : 'id';
	$p      = max( 1, (int) ( $_GET['p'] ?? 1 ) );
	$modif  = (int) ( $_GET['modifier'] ?? 0 );
	// phpcs:enable
	$now    = current_time( 'mysql', true );
	$w      = $wpdb->prepare( 'liste = %s', $liste );
	if ( $ftype ) { $w .= $wpdb->prepare( ' AND type = %s', $ftype ); }
	if ( 'actives' === $fetat ) { $w .= $wpdb->prepare( ' AND actif = 1 AND ( expire IS NULL OR expire > %s )', $now ); }
	if ( 'inactives' === $fetat ) { $w .= ' AND actif = 0'; }
	if ( 'expirees' === $fetat ) { $w .= $wpdb->prepare( ' AND expire IS NOT NULL AND expire <= %s', $now ); }
	if ( 'temporaires' === $fetat ) { $w .= $wpdb->prepare( ' AND expire IS NOT NULL AND expire > %s', $now ); }
	if ( $forig ) { $w .= $wpdb->prepare( ' AND origine = %s', $forig ); }
	if ( '' !== $q ) { $like = '%' . $wpdb->esc_like( $q ) . '%'; $w .= $wpdb->prepare( ' AND ( valeur LIKE %s OR note LIKE %s )', $like, $like ); }
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $w" ); // phpcs:ignore
	$par   = 50;
	$rows  = $wpdb->get_results( "SELECT * FROM $t WHERE $w ORDER BY $tri " . ( 'valeur' === $tri ? 'ASC' : 'DESC' ) . ' LIMIT ' . ( ( $p - 1 ) * $par ) . ", $par", ARRAY_A ); // phpcs:ignore
	$edit  = $modif ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $modif ), ARRAY_A ) : null; // phpcs:ignore
	$blanc = 'blanc' === $liste;
	?>
	<div class="mciemb-grille mciemb-g2">
	<section class="mciemb-boite" id="mb-form">
		<h2><?php echo $edit ? 'Modifier la règle n° ' . (int) $edit['id'] : ( $blanc ? 'Ajouter à la liste blanche' : 'Ajouter une règle de blocage' ); ?></h2>
		<?php if ( $blanc ) : ?><p class="description">Les envois qui correspondent à la liste blanche ne sont <b>jamais</b> bloqués, quelles que soient les autres règles (sauf l'interrupteur général). Exemples : l'IP de votre bureau, vos propres adresses, un partenaire.</p><?php endif; ?>
		<?php mciemb_form_debut( 'regle', $onglet, 'class="mciemb-form"' ); ?>
			<input type="hidden" name="liste" value="<?php echo esc_attr( $liste ); ?>">
			<input type="hidden" name="id" value="<?php echo (int) ( $edit['id'] ?? 0 ); ?>">
			<p class="mciemb-types">
				<?php foreach ( mciemb_types() as $k => $ty ) : ?><label><input type="radio" name="type" value="<?php echo esc_attr( $k ); ?>"<?php checked( $edit ? $edit['type'] : 'ip', $k ); ?> data-type> <?php echo esc_html( $ty[0] ); ?></label><?php endforeach; ?>
			</p>
			<p><label for="mb-val"><b>Valeur</b> <span class="description" data-exemple></span></label>
			<input id="mb-val" name="valeur" class="large-text code" required value="<?php echo esc_attr( $edit['valeur'] ?? '' ); ?>" autocomplete="off" spellcheck="false"></p>
			<?php foreach ( mciemb_types() as $k => $ty ) : ?>
			<p data-mode="<?php echo esc_attr( $k ); ?>"><label>Correspondance <?php echo mciemb_aide( 'Automatique : le mode est déduit de la valeur (/…/ = expression régulière, * = joker, @domaine = domaine, réseau/plage pour les IP).' ); // phpcs:ignore ?>
				<select name="mode_<?php echo esc_attr( $k ); ?>"><?php foreach ( $ty[1] as $mk => $ml ) : ?><option value="<?php echo esc_attr( $mk ); ?>"<?php selected( $edit && $edit['type'] === $k ? $edit['mode'] : 'auto', $mk ); ?>><?php echo esc_html( $ml ); ?></option><?php endforeach; ?></select></label></p>
			<?php endforeach; ?>
			<?php if ( ! $blanc ) : ?>
			<p><label>Action <select name="action_regle"><?php foreach ( mciemb_actions() as $ak => $al ) : ?><option value="<?php echo esc_attr( $ak ); ?>"<?php selected( $edit['action'] ?? 'defaut', $ak ); ?>><?php echo esc_html( $al ); ?></option><?php endforeach; ?></select></label></p>
			<?php endif; ?>
			<fieldset class="mciemb-canaux"><legend>S'applique à <?php echo mciemb_aide( 'Aucune case cochée = partout. Exemple : bloquer un nom seulement dans les commentaires.' ); // phpcs:ignore ?></legend>
				<?php $cs = $edit && '*' !== $edit['canaux'] ? explode( ',', $edit['canaux'] ) : array(); foreach ( mciemb_canaux() as $ck => $cl ) : ?>
				<label title="<?php echo esc_attr( $cl[1] ); ?>"><input type="checkbox" name="canaux[]" value="<?php echo esc_attr( $ck ); ?>"<?php checked( in_array( $ck, $cs, true ) ); ?>> <?php echo esc_html( $cl[0] ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<p><label>Durée <select name="duree" data-duree>
				<option value="0"<?php selected( empty( $edit['expire'] ) ); ?>>Permanente</option>
				<option value="1">1 heure</option><option value="24">24 heures</option><option value="168">7 jours</option><option value="720">30 jours</option><option value="2160">90 jours</option><option value="8760">1 an</option>
				<option value="date"<?php selected( ! empty( $edit['expire'] ) ); ?>>Jusqu'à une date…</option>
			</select></label>
			<input type="datetime-local" name="expire" data-expire value="<?php echo esc_attr( ! empty( $edit['expire'] ) ? wp_date( 'Y-m-d\TH:i', strtotime( $edit['expire'] . ' UTC' ) ) : '' ); ?>"></p>
			<p><label>Note <input name="note" class="regular-text" maxlength="255" value="<?php echo esc_attr( $edit['note'] ?? '' ); ?>" placeholder="ex. spam répété depuis mars"></label></p>
			<p><label><input type="checkbox" name="actif" value="1"<?php checked( $edit ? (int) $edit['actif'] : 1 ); ?>> Règle active</label></p>
			<p><button class="button button-primary"><?php echo $edit ? 'Enregistrer' : 'Ajouter'; ?></button> <?php if ( $edit ) : ?><a class="button" href="<?php echo esc_url( mciemb_url( array( 'onglet' => $onglet ) ) ); ?>">Annuler</a><?php endif; ?>
			<button type="button" class="button" data-tester>Tester cette valeur</button></p>
		</form>
	</section>
	<section class="mciemb-boite">
		<h2>Ajout en masse</h2>
		<?php mciemb_form_debut( 'rapide', $onglet ); ?>
			<input type="hidden" name="liste" value="<?php echo esc_attr( $liste ); ?>">
			<p><textarea name="valeurs" rows="8" class="large-text code" placeholder="Une valeur par ligne (# = commentaire)"></textarea></p>
			<p><label>Type <select name="type"><option value="auto">Deviner pour chaque ligne</option><?php foreach ( mciemb_types() as $k => $ty ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $ty[0] ); ?></option><?php endforeach; ?></select></label>
			<label>Durée <select name="duree"><option value="0">Permanente</option><option value="24">24 h</option><option value="168">7 jours</option><option value="720">30 jours</option></select></label></p>
			<p><label>Note <input name="note" class="regular-text"></label></p>
			<p><button class="button">Ajouter toutes les lignes</button></p>
		</form>
	</section>
	</div>

	<form method="get" class="mciemb-filtres">
		<input type="hidden" name="page" value="mciemb"><input type="hidden" name="onglet" value="<?php echo esc_attr( $onglet ); ?>">
		<input type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="Rechercher une valeur ou une note">
		<select name="ftype"><option value="">Tous les types</option><?php foreach ( mciemb_types() as $k => $ty ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $ftype, $k ); ?>><?php echo esc_html( $ty[0] ); ?></option><?php endforeach; ?></select>
		<select name="fetat"><option value="">Tous les états</option><?php foreach ( array( 'actives' => 'Actives', 'inactives' => 'Désactivées', 'temporaires' => 'Temporaires en cours', 'expirees' => 'Expirées' ) as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $fetat, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select>
		<select name="forig"><option value="">Toutes origines</option><?php foreach ( array( 'manuel' => 'Manuelles', 'auto' => 'Blocage automatique', 'limite' => 'Limite d\'envois', 'import' => 'Importées' ) as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $forig, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select>
		<select name="tri"><?php foreach ( array( 'id' => 'Plus récentes', 'hits' => 'Plus utilisées', 'dernier' => 'Dernière utilisation', 'valeur' => 'Valeur (A-Z)', 'expire' => 'Expiration' ) as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $tri, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select>
		<button class="button">Filtrer</button> <span class="description"><?php echo (int) $total; ?> règle(s)</span>
	</form>

	<?php mciemb_form_debut( 'lot', $onglet, 'id="mb-lot"' ); ?>
	<table class="widefat striped mciemb-table">
		<thead><tr><td class="check-column"><input type="checkbox" data-tout></td><th>N°</th><th>Type</th><th>Valeur</th><th>Correspondance</th><th>Canaux</th><?php if ( ! $blanc ) : ?><th>Action</th><?php endif; ?><th>Expiration</th><th>Utilisée</th><th>Origine / note</th><th>État</th><th></th></tr></thead>
		<tbody>
		<?php foreach ( $rows as $r ) :
			$exp  = $r['expire'] ? strtotime( $r['expire'] . ' UTC' ) : 0;
			$fini = $exp && $exp <= time();
			?>
			<tr class="<?php echo ! $r['actif'] || $fini ? 'mciemb-off' : ''; ?>">
				<th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $r['id']; ?>"></th>
				<td><?php echo (int) $r['id']; ?></td>
				<td><span class="mciemb-badge t-<?php echo esc_attr( $r['type'] ); ?>"><?php echo esc_html( mciemb_types()[ $r['type'] ][0] ?? $r['type'] ); ?></span></td>
				<td><code><?php echo esc_html( $r['valeur'] ); ?></code></td>
				<td><?php echo esc_html( mciemb_types()[ $r['type'] ][1][ $r['mode'] ] ?? $r['mode'] ); ?></td>
				<td><?php echo '*' === $r['canaux'] ? 'Partout' : esc_html( implode( ', ', array_map( function ( $c ) { return mciemb_canaux()[ $c ][0] ?? $c; }, explode( ',', $r['canaux'] ) ) ) ); ?></td>
				<?php if ( ! $blanc ) : ?><td><?php echo esc_html( 'defaut' === $r['action'] ? 'Par défaut' : ( array( 'bloquer' => 'Bloquer', 'silencieux' => 'Silencieux', 'spam' => 'Indésirable', 'journal' => 'Journal seul' )[ $r['action'] ] ?? $r['action'] ) ); ?></td><?php endif; ?>
				<td><?php echo $exp ? '<span class="' . ( $fini ? 'mciemb-rouge' : '' ) . '">' . esc_html( wp_date( 'd/m/Y H:i', $exp ) ) . '</span>' . ( $fini ? '<br><small>expirée</small>' : '' ) : '—'; ?></td>
				<td><?php echo (int) $r['hits']; ?><?php echo $r['dernier'] ? '<br><small>' . esc_html( human_time_diff( strtotime( $r['dernier'] . ' UTC' ) ) ) . '</small>' : ''; ?></td>
				<td><small><?php echo esc_html( array( 'manuel' => 'Manuelle', 'auto' => 'Automatique', 'limite' => 'Limite', 'import' => 'Import' )[ $r['origine'] ] ?? $r['origine'] ); ?></small><?php echo $r['note'] ? '<br>' . esc_html( $r['note'] ) : ''; ?></td>
				<td><?php echo $r['actif'] ? '<span class="mciemb-pastille on">Active</span>' : '<span class="mciemb-pastille off">Désactivée</span>'; ?></td>
				<td class="mciemb-act">
					<a href="<?php echo esc_url( mciemb_url( array( 'onglet' => $onglet, 'modifier' => $r['id'] ) ) . '#mb-form' ); ?>">Modifier</a> ·
					<a href="<?php echo esc_url( mciemb_lien( 'basculer', $r['id'] ) ); ?>"><?php echo $r['actif'] ? 'Désactiver' : 'Activer'; ?></a> ·
					<a href="<?php echo esc_url( mciemb_url( array( 'onglet' => 'journal', 'regle' => $r['id'] ) ) ); ?>">Journal</a> ·
					<a class="mciemb-rouge" href="<?php echo esc_url( mciemb_lien( 'supprimer', $r['id'] ) ); ?>" data-confirmer="Supprimer cette règle ?">Supprimer</a>
				</td>
			</tr>
		<?php endforeach; ?>
		<?php if ( ! $rows ) : ?><tr><td colspan="12"><?php echo $blanc ? 'La liste blanche est vide.' : 'Aucune règle. Ajoutez-en avec le formulaire ci-dessus, l\'ajout rapide ou depuis le journal.'; ?></td></tr><?php endif; ?>
		</tbody>
	</table>
	<p class="mciemb-lot">
		<select name="quoi"><option value="">Actions groupées…</option><option value="activer">Activer</option><option value="desactiver">Désactiver</option><option value="permanent">Rendre permanentes</option><option value="compteurs">Remettre les compteurs à zéro</option><option value="<?php echo $blanc ? 'bloc' : 'blanche'; ?>"><?php echo $blanc ? 'Déplacer vers les règles de blocage' : 'Déplacer vers la liste blanche'; ?></option><option value="exporter">Exporter (JSON)</option><option value="supprimer">Supprimer</option></select>
		<button class="button" data-confirmer-lot>Appliquer</button>
		<?php mciemb_pagination( $total, $par, $p ); ?>
	</p>
	</form>
	<?php
}

function mciemb_pagination( $total, $par, $p ) {
	$n = (int) ceil( $total / $par );
	if ( $n < 2 ) { return; }
	echo '<span class="mciemb-pages">';
	for ( $i = 1; $i <= $n; $i++ ) {
		if ( $i > 3 && $i < $n - 2 && abs( $i - $p ) > 2 ) { if ( 4 === $i || $n - 3 === $i ) { echo '<span>…</span>'; } continue; }
		printf( '<a class="button%s" href="%s">%d</a>', $i === $p ? ' button-primary' : '', esc_url( add_query_arg( 'p', $i ) ), (int) $i );
	}
	echo '</span>';
}

/* ================================================================== */
function mciemb_vue_journal() {
	global $wpdb;
	$j = mciemb_table( 'journal' );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$q      = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	$canal  = isset( $_GET['canal'] ) ? sanitize_key( wp_unslash( $_GET['canal'] ) ) : '';
	$action = isset( $_GET['act'] ) ? sanitize_key( wp_unslash( $_GET['act'] ) ) : '';
	$raison = isset( $_GET['raison'] ) ? sanitize_key( wp_unslash( $_GET['raison'] ) ) : '';
	$regle  = (int) ( $_GET['regle'] ?? 0 );
	$du     = isset( $_GET['du'] ) ? sanitize_text_field( wp_unslash( $_GET['du'] ) ) : '';
	$au     = isset( $_GET['au'] ) ? sanitize_text_field( wp_unslash( $_GET['au'] ) ) : '';
	$p      = max( 1, (int) ( $_GET['p'] ?? 1 ) );
	$voir   = (int) ( $_GET['voir'] ?? 0 );
	// phpcs:enable
	$w = '1=1';
	if ( '' !== $q ) { $l = '%' . $wpdb->esc_like( $q ) . '%'; $w .= $wpdb->prepare( ' AND ( ip LIKE %s OR email LIKE %s OR nom LIKE %s OR sujet LIKE %s OR extrait LIKE %s )', $l, $l, $l, $l, $l ); }
	if ( $canal ) { $w .= $wpdb->prepare( ' AND canal = %s', $canal ); }
	if ( $action ) { $w .= $wpdb->prepare( ' AND action = %s', $action ); }
	if ( $raison ) { $w .= $wpdb->prepare( ' AND raison = %s', $raison ); }
	if ( $regle ) { $w .= $wpdb->prepare( ' AND regle_id = %d', $regle ); }
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $du ) ) { $w .= $wpdb->prepare( ' AND date >= %s', get_gmt_from_date( $du . ' 00:00:00' ) ); }
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $au ) ) { $w .= $wpdb->prepare( ' AND date <= %s', get_gmt_from_date( $au . ' 23:59:59' ) ); }
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $j WHERE $w" ); // phpcs:ignore
	$par   = 50;
	$rows  = $wpdb->get_results( "SELECT * FROM $j WHERE $w ORDER BY id DESC LIMIT " . ( ( $p - 1 ) * $par ) . ", $par", ARRAY_A ); // phpcs:ignore
	$acts  = array( 'bloquer' => 'Bloqué', 'silencieux' => 'Bloqué en silence', 'spam' => 'Indésirable', 'test' => 'Mode test (non bloqué)', 'autorise' => 'Autorisé (liste blanche)' );
	if ( $voir ) {
		$d = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $j WHERE id = %d", $voir ), ARRAY_A ); // phpcs:ignore
		if ( $d ) {
			echo '<section class="mciemb-boite mciemb-detail"><h2>Entrée n° ' . (int) $d['id'] . '</h2><dl>';
			foreach ( array( 'date' => 'Date', 'canal' => 'Canal', 'action' => 'Action', 'raison' => 'Raison', 'regle_id' => 'Règle', 'ip' => 'IP', 'email' => 'E-mail', 'nom' => 'Nom affiché', 'sujet' => 'Sujet', 'extrait' => 'Extrait', 'url' => 'Page', 'ua' => 'Navigateur' ) as $k => $l ) {
				$v = $d[ $k ];
				if ( 'date' === $k ) { $v = wp_date( 'd/m/Y H:i:s', strtotime( $v . ' UTC' ) ); }
				if ( 'canal' === $k ) { $v = mciemb_canaux()[ $v ][0] ?? $v; }
				if ( 'action' === $k ) { $v = $acts[ $v ] ?? $v; }
				if ( 'raison' === $k ) { $v = mciemb_raisons()[ $v ] ?? $v; }
				echo '<dt>' . esc_html( $l ) . '</dt><dd>' . ( 'extrait' === $k ? nl2br( esc_html( (string) $v ) ) : esc_html( (string) ( '' === (string) $v || '0' === (string) $v ? '—' : $v ) ) ) . '</dd>';
			}
			echo '</dl><p><a class="button" href="' . esc_url( remove_query_arg( 'voir' ) ) . '">Fermer</a></p></section>';
		}
	}
	?>
	<form method="get" class="mciemb-filtres">
		<input type="hidden" name="page" value="mciemb"><input type="hidden" name="onglet" value="journal">
		<input type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="IP, e-mail, nom, sujet…">
		<select name="canal"><option value="">Tous les canaux</option><?php foreach ( mciemb_canaux() as $k => $c ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $canal, $k ); ?>><?php echo esc_html( $c[0] ); ?></option><?php endforeach; ?></select>
		<select name="act"><option value="">Toutes les actions</option><?php foreach ( $acts as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $action, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select>
		<select name="raison"><option value="">Toutes les raisons</option><?php foreach ( mciemb_raisons() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $raison, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select>
		<label>du <input type="date" name="du" value="<?php echo esc_attr( $du ); ?>"></label> <label>au <input type="date" name="au" value="<?php echo esc_attr( $au ); ?>"></label>
		<?php if ( $regle ) : ?><input type="hidden" name="regle" value="<?php echo (int) $regle; ?>"><span class="mciemb-badge">Règle n° <?php echo (int) $regle; ?></span><?php endif; ?>
		<button class="button">Filtrer</button> <a class="button-link" href="<?php echo esc_url( mciemb_url( array( 'onglet' => 'journal' ) ) ); ?>">Réinitialiser</a>
		<span class="description"><?php echo (int) $total; ?> entrée(s) · conservées <?php echo (int) mciemb_opt( 'journal_jours' ) ?: '∞'; ?> jours</span>
	</form>
	<?php mciemb_form_debut( 'journal', 'journal' ); ?>
	<table class="widefat striped mciemb-table">
		<thead><tr><td class="check-column"><input type="checkbox" data-tout></td><th>Date</th><th>Canal</th><th>Action</th><th>Raison</th><th>IP</th><th>E-mail</th><th>Nom</th><th>Sujet</th><th></th></tr></thead>
		<tbody>
		<?php foreach ( $rows as $r ) : ?>
			<tr class="a-<?php echo esc_attr( $r['action'] ); ?>">
				<th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $r['id']; ?>"></th>
				<td><?php echo esc_html( wp_date( 'd/m/Y H:i', strtotime( $r['date'] . ' UTC' ) ) ); ?><br><small>#<?php echo (int) $r['id']; ?></small></td>
				<td><?php echo esc_html( mciemb_canaux()[ $r['canal'] ][0] ?? $r['canal'] ); ?></td>
				<td><span class="mciemb-pastille a-<?php echo esc_attr( $r['action'] ); ?>"><?php echo esc_html( $acts[ $r['action'] ] ?? $r['action'] ); ?></span></td>
				<td><?php echo esc_html( mciemb_raisons()[ $r['raison'] ] ?? $r['raison'] ); ?><?php echo $r['regle_id'] ? ' <a href="' . esc_url( mciemb_url( array( 'onglet' => 'regles', 'modifier' => $r['regle_id'] ) ) ) . '">n° ' . (int) $r['regle_id'] . '</a>' : ''; ?></td>
				<td><?php echo $r['ip'] ? '<code>' . esc_html( $r['ip'] ) . '</code>' . mciemb_bouton_bloquer( 'ip', $r['ip'] ) : '—'; // phpcs:ignore ?></td>
				<td><?php echo $r['email'] ? esc_html( $r['email'] ) . ( false === strpos( $r['email'], ',' ) ? mciemb_bouton_bloquer( 'email', $r['email'] ) : '' ) : '—'; // phpcs:ignore ?></td>
				<td><?php echo $r['nom'] ? esc_html( $r['nom'] ) . ( false === strpos( $r['nom'], ',' ) ? mciemb_bouton_bloquer( 'nom', $r['nom'] ) : '' ) : '—'; // phpcs:ignore ?></td>
				<td><?php echo esc_html( wp_trim_words( $r['sujet'], 8 ) ); ?></td>
				<td><a href="<?php echo esc_url( add_query_arg( 'voir', $r['id'] ) ); ?>">Détails</a></td>
			</tr>
		<?php endforeach; ?>
		<?php if ( ! $rows ) : ?><tr><td colspan="10">Aucune entrée.</td></tr><?php endif; ?>
		</tbody>
	</table>
	<p class="mciemb-lot">
		<select name="quoi"><option value="">Pour les lignes cochées…</option><option value="bloquer_ip">Bloquer les IP</option><option value="bloquer_email">Bloquer les adresses e-mail</option><option value="bloquer_nom">Bloquer les noms</option><option value="supprimer">Supprimer du journal</option></select>
		<button class="button">Appliquer</button>
		<button class="button" name="quoi" value="csv">Exporter tout le journal (CSV)</button>
		<button class="button mciemb-rouge" name="quoi" value="vider" data-confirmer="Vider tout le journal ?">Vider le journal</button>
		<?php mciemb_pagination( $total, $par, $p ); ?>
	</p>
	</form>
	<?php
}

/** Petits liens « bloquer » / « liste blanche » dans le journal */
function mciemb_bouton_bloquer( $type, $val ) {
	$h = '<span class="mciemb-qb">';
	foreach ( array( 'bloc' => array( '⛔', 'Bloquer' ), 'blanc' => array( '✓', 'Mettre en liste blanche' ) ) as $l => $x ) {
		$u  = wp_nonce_url( add_query_arg( array( 'action' => 'mciemb_qb', 'type' => $type, 'liste' => $l, 'valeur' => rawurlencode( $val ) ), admin_url( 'admin-post.php' ) ), 'mciemb_qb' );
		$h .= '<a href="' . esc_url( $u ) . '" title="' . esc_attr( $x[1] . ' : ' . $val ) . '" aria-label="' . esc_attr( $x[1] . ' ' . $val ) . '">' . $x[0] . '</a>';
	}
	return $h . '</span>';
}

/* ================================================================== */
function mciemb_vue_tester() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$g = array_map( function ( $v ) { return sanitize_text_field( wp_unslash( $v ) ); }, array(
		'ip' => $_GET['t_ip'] ?? mciemb_ip(), 'email' => $_GET['t_email'] ?? '', 'nom' => $_GET['t_nom'] ?? '', 'texte' => $_GET['t_texte'] ?? '', 'canal' => $_GET['t_canal'] ?? 'contact',
	) );
	$lance = isset( $_GET['t_go'] );
	// phpcs:enable
	?>
	<div class="mciemb-grille mciemb-g2">
	<section class="mciemb-boite">
		<h2>Tester un envoi</h2>
		<p class="description">Simule un envoi sans rien bloquer ni journaliser : vous voyez quelles règles correspondent et ce qui se passerait. Votre IP actuelle (vue par le site) : <code><?php echo esc_html( mciemb_ip() ); ?></code> <?php echo mciemb_aide( 'Si cette IP est celle de votre box ou d\'un proxy, réglez la « source de l\'adresse IP » dans les Réglages.' ); // phpcs:ignore ?></p>
		<form method="get">
			<input type="hidden" name="page" value="mciemb"><input type="hidden" name="onglet" value="tester"><input type="hidden" name="t_go" value="1">
			<p><label>Canal <select name="t_canal"><?php foreach ( mciemb_canaux() as $k => $c ) : ?><option value="<?php echo esc_attr( $k ); ?>"<?php selected( $g['canal'], $k ); ?>><?php echo esc_html( $c[0] ); ?></option><?php endforeach; ?></select></label></p>
			<p><label>Adresse IP <input name="t_ip" class="regular-text code" value="<?php echo esc_attr( $g['ip'] ); ?>"></label></p>
			<p><label>Adresse e-mail <input name="t_email" class="regular-text" value="<?php echo esc_attr( $g['email'] ); ?>"></label></p>
			<p><label>Nom affiché <input name="t_nom" class="regular-text" value="<?php echo esc_attr( $g['nom'] ); ?>"></label></p>
			<p><label>Sujet / message <textarea name="t_texte" rows="3" class="large-text"><?php echo esc_textarea( $g['texte'] ); ?></textarea></label></p>
			<p><button class="button button-primary">Tester</button></p>
		</form>
	</section>
	<section class="mciemb-boite">
		<h2>Résultat</h2>
		<?php
		if ( ! $lance ) { echo '<p class="description">Remplissez le formulaire puis « Tester ».</p>'; }
		else {
			$d = array( 'ip' => $g['ip'], 'emails' => array_filter( array( mciemb_norm_email( $g['email'] ) ) ), 'noms' => array_filter( array( mciemb_norm_texte( $g['nom'] ) ) ), 'texte' => mciemb_norm_texte( $g['texte'] ) );
			echo '<p class="description">Valeurs comparées (après normalisation) : e-mail <code>' . esc_html( implode( '', $d['emails'] ) ?: '—' ) . '</code>, nom <code>' . esc_html( implode( '', $d['noms'] ) ?: '—' ) . '</code></p>';
			$hits = array();
			foreach ( mciemb_regles_actives() as $r ) {
				if ( mciemb_regle_correspond( $r, $d ) ) { $hits[] = $r + array( 'canal_ok' => mciemb_regle_canal_ok( $r, $g['canal'] ) ); }
			}
			$blanc = array_filter( $hits, function ( $r ) { return 'blanc' === $r['liste'] && $r['canal_ok']; } );
			$bloc  = array_filter( $hits, function ( $r ) { return 'bloc' === $r['liste'] && $r['canal_ok']; } );
			$verdict = ! mciemb_opt( 'actif' ) || ! in_array( $g['canal'], (array) mciemb_opt( 'canaux' ), true ) ? array( 'gris', 'Autorisé : ' . ( ! mciemb_opt( 'actif' ) ? 'la protection est désactivée.' : 'ce canal n\'est pas contrôlé (Réglages › Canaux).' ) )
				: ( $blanc ? array( 'vert', 'Autorisé par la liste blanche (règle n° ' . (int) reset( $blanc )['id'] . ').' ) : ( $bloc ? array( 'rouge', 'Bloqué par la règle n° ' . (int) reset( $bloc )['id'] . ( mciemb_opt( 'mode_test' ) ? ' — mais le mode test est actif : seulement journalisé.' : '.' ) ) : array( 'vert', 'Autorisé : aucune règle ne correspond.' ) ) );
			if ( 'vert' === $verdict[0] && ! $blanc && mciemb_opt( 'jetables' ) && $d['emails'] ) {
				$dom = (string) substr( strrchr( $d['emails'][0], '@' ), 1 );
				foreach ( array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', strtolower( (string) mciemb_opt( 'jetables_liste' ) ) ) ) ) as $jj ) { if ( $dom === $jj || substr( $dom, -strlen( '.' . $jj ) ) === '.' . $jj ) { $verdict = array( 'rouge', 'Bloqué : adresse jetable (' . $jj . ').' ); } }
			}
			echo '<p class="mciemb-verdict ' . esc_attr( $verdict[0] ) . '">' . esc_html( $verdict[1] ) . '</p>';
			if ( $hits ) {
				echo '<table class="widefat striped"><thead><tr><th>Règle</th><th>Liste</th><th>Type</th><th>Valeur</th><th>Pour ce canal</th></tr></thead><tbody>';
				foreach ( $hits as $r ) { echo '<tr><td><a href="' . esc_url( mciemb_url( array( 'onglet' => 'blanc' === $r['liste'] ? 'blanche' : 'regles', 'modifier' => $r['id'] ) ) ) . '">n° ' . (int) $r['id'] . '</a></td><td>' . ( 'blanc' === $r['liste'] ? 'Liste blanche' : 'Blocage' ) . '</td><td>' . esc_html( mciemb_types()[ $r['type'] ][0] ) . '</td><td><code>' . esc_html( $r['valeur'] ) . '</code></td><td>' . ( $r['canal_ok'] ? 'oui' : 'non (autres canaux)' ) . '</td></tr>'; }
				echo '</tbody></table>';
			}
			echo '<p class="description">Non simulés ici : limite d\'envois par IP et blocage automatique (ils dépendent des envois réels).</p>';
		}
		?>
	</section>
	</div>
	<?php
}

/* ================================================================== */
function mciemb_vue_reglages() {
	$o = mciemb_opt();
	$c = function ( $k, $label, $aide = '' ) use ( $o ) {
		echo '<label class="mciemb-cb"><input type="checkbox" name="' . esc_attr( $k ) . '" value="1"' . checked( ! empty( $o[ $k ] ), true, false ) . '> <span>' . esc_html( $label ) . ( $aide ? '<small>' . esc_html( $aide ) . '</small>' : '' ) . '</span></label>';
	};
	$n = function ( $k, $min, $max ) use ( $o ) { echo '<input type="number" class="small-text" name="' . esc_attr( $k ) . '" min="' . (int) $min . '" max="' . (int) $max . '" value="' . (int) $o[ $k ] . '">'; };
	mciemb_form_debut( 'reglages', 'reglages', 'class="mciemb-reglages"' );
	?>
	<div class="mciemb-grille mciemb-g2">
	<section class="mciemb-boite"><h2>Général</h2>
		<?php $c( 'actif', 'Protection active', 'Décoché : aucun envoi n\'est contrôlé (le journal reste consultable).' ); ?>
		<?php $c( 'mode_test', 'Mode test', 'Rien n\'est bloqué : les envois qui le seraient sont journalisés avec l\'action « mode test ». Idéal pour régler les règles sans risque.' ); ?>
		<p><label><b>Action par défaut</b><br><select name="action_defaut">
			<option value="bloquer"<?php selected( $o['action_defaut'], 'bloquer' ); ?>>Bloquer et afficher le message de refus</option>
			<option value="silencieux"<?php selected( $o['action_defaut'], 'silencieux' ); ?>>Bloquer en silence (le visiteur croit que c'est envoyé)</option>
			<option value="spam"<?php selected( $o['action_defaut'], 'spam' ); ?>>Marquer comme indésirable quand c'est possible</option>
		</select></label></p>
		<p><label><b>Message de refus</b><textarea name="message" rows="3" class="large-text"><?php echo esc_textarea( $o['message'] ); ?></textarea></label></p>
		<?php $c( 'message_ref', 'Ajouter le numéro de référence au message', '« (Référence : #123) » : la personne peut vous le citer, vous retrouvez l\'entrée dans le journal.' ); ?>
	</section>

	<section class="mciemb-boite"><h2>Canaux contrôlés</h2>
		<?php foreach ( mciemb_canaux() as $k => $cl ) : ?>
		<label class="mciemb-cb"><input type="checkbox" name="canaux[]" value="<?php echo esc_attr( $k ); ?>"<?php checked( in_array( $k, (array) $o['canaux'], true ) ); ?>> <span><?php echo esc_html( $cl[0] ); ?><small><?php echo esc_html( $cl[1] ); ?></small></span></label>
		<?php endforeach; ?>
		<?php $c( 'generique', 'Contrôle générique des autres formulaires publics', 'Tout formulaire envoyé par un visiteur non connecté et contenant un champ e-mail ou nom est contrôlé (canal « Extensions de formulaires »). Utile pour un formulaire non reconnu ; à tester en mode test d\'abord.' ); ?>
	</section>

	<section class="mciemb-boite"><h2>Adresse IP du visiteur</h2>
		<p>IP vue actuellement : <code><?php echo esc_html( mciemb_ip() ); ?></code> · REMOTE_ADDR : <code><?php echo esc_html( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ); ?></code><?php echo ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? ' · X-Forwarded-For : <code>' . esc_html( (string) $_SERVER['HTTP_X_FORWARDED_FOR'] ) . '</code>' : ''; ?></p>
		<p><label><b>Source de l'adresse IP</b><br><select name="ip_source">
			<option value="remote"<?php selected( $o['ip_source'], 'remote' ); ?>>Connexion directe (REMOTE_ADDR) — sans proxy</option>
			<option value="xff"<?php selected( $o['ip_source'], 'xff' ); ?>>Derrière un proxy inverse (X-Forwarded-For) — ex. proxy inverse du Synology</option>
			<option value="cloudflare"<?php selected( $o['ip_source'], 'cloudflare' ); ?>>Cloudflare (CF-Connecting-IP)</option>
			<option value="xrealip"<?php selected( $o['ip_source'], 'xrealip' ); ?>>Nginx (X-Real-IP)</option>
		</select></label></p>
		<p><label><b>Proxys de confiance</b> <small>une IP, un réseau CIDR ou une plage par ligne ; vide = faire confiance à l'en-tête (déconseillé sur Internet)</small><textarea name="proxys" rows="3" class="large-text code" placeholder="127.0.0.1&#10;192.168.1.0/24"><?php echo esc_textarea( $o['proxys'] ); ?></textarea></label></p>
		<?php $c( 'ip_mail_sortant', 'Appliquer les règles IP aux e-mails envoyés par WordPress', 'L\'IP de la personne dont l\'action déclenche l\'e-mail (ex. formulaire). Les tâches planifiées n\'ont pas d\'IP.' ); ?>
	</section>

	<section class="mciemb-boite"><h2>Correspondances</h2>
		<?php $c( 'gmail_normaliser', 'Gmail : ignorer les points et les « +étiquettes »', 'jean.dupont+promo@gmail.com est traité comme jeandupont@gmail.com.' ); ?>
		<?php $c( 'sous_domaines', 'Un domaine bloque aussi ses sous-domaines', '@exemple.com bloque aussi @mail.exemple.com.' ); ?>
		<?php $c( 'noms_accents', 'Noms et mots-clés : ignorer les accents et la casse', '« JÉRÔME » = « jerome ».' ); ?>
		<?php $c( 'noms_invisibles', 'Ignorer les caractères invisibles et les espaces multiples', 'Déjoue « C r y p t o » écrit avec des caractères de largeur nulle.' ); ?>
		<?php $c( 'jetables', 'Bloquer les adresses e-mail jetables', 'Domaines de la liste ci-dessous (et leurs sous-domaines).' ); ?>
		<details><summary>Liste des domaines jetables (<?php echo count( array_filter( preg_split( '/[\r\n,]+/', (string) $o['jetables_liste'] ) ) ); ?>)</summary><textarea name="jetables_liste" rows="8" class="large-text code"><?php echo esc_textarea( $o['jetables_liste'] ); ?></textarea></details>
		<?php $c( 'sans_email', 'Refuser un formulaire sans adresse e-mail', 'Pour les canaux qui en attendent une (contact, commentaires…).' ); ?>
		<p><label>Refuser un message contenant plus de <?php $n( 'liens_max', 0, 100 ); ?> lien(s) <small>(0 = pas de limite)</small></label></p>
	</section>

	<section class="mciemb-boite"><h2>Tickets et messages « test »</h2>
		<?php $c( 'test_actif', 'Refuser un ticket ou un message dont la description vaut « test »', 'Pour tout le monde, administrateurs compris. Le ticket n\'est pas créé, le message n\'est pas envoyé, et une fenêtre affiche le message ci-dessous. Chaque refus est journalisé ; l\'IP n\'est pas bloquée.' ); ?>
		<?php $c( 'test_noms', 'Refuser aussi quand le nom ou le prénom du demandeur vaut « test »', '« Test », « Jean Test », « Test Martin »… Tickets, réponses et formulaires de contact ; même fenêtre, même message.' ); ?>
		<p><label><b>Descriptions refusées</b> <small>une par ligne ; texte exact (majuscules, accents et ponctuation finale ignorés : « Test ! » = « test »)</small><textarea name="test_mots" rows="3" class="large-text code"><?php echo esc_textarea( $o['test_mots'] ); ?></textarea></label></p>
		<p><label><b>Message de la fenêtre</b><textarea name="test_message" rows="2" class="large-text"><?php echo esc_textarea( $o['test_message'] ); ?></textarea></label></p>
	</section>

	<section class="mciemb-boite"><h2>Comptes exemptés</h2>
		<p class="description">Jamais contrôlés quand ils sont connectés (sauf les e-mails envoyés par WordPress).</p>
		<?php foreach ( wp_roles()->roles as $rk => $rv ) : ?>
		<label class="mciemb-cb inline"><input type="checkbox" name="exempter_roles[]" value="<?php echo esc_attr( $rk ); ?>"<?php checked( in_array( $rk, (array) $o['exempter_roles'], true ) ); ?>> <span><?php echo esc_html( translate_user_role( $rv['name'] ) ); ?></span></label>
		<?php endforeach; ?>
		<?php $c( 'exempter_connectes', 'Exempter tous les comptes connectés' ); ?>
	</section>

	<section class="mciemb-boite"><h2>Limitation et blocage automatique</h2>
		<?php $c( 'limite_actif', 'Limiter le nombre d\'envois par adresse IP' ); ?>
		<p>Au plus <?php $n( 'limite_n', 1, 1000 ); ?> envoi(s) en <?php $n( 'limite_min', 1, 1440 ); ?> minute(s) ; au-delà, refus et blocage de l'IP pendant <?php $n( 'limite_bloquer_h', 0, 8760 ); ?> heure(s) <small>(0 = refus seulement)</small>.</p>
		<hr>
		<?php $c( 'auto_actif', 'Bloquer automatiquement les IP insistantes' ); ?>
		<p>Après <?php $n( 'auto_n', 1, 1000 ); ?> tentative(s) bloquée(s) en <?php $n( 'auto_min', 1, 10080 ); ?> minute(s), l'IP est bloquée partout pendant <?php $n( 'auto_h', 0, 8760 ); ?> heure(s) <small>(0 = définitivement)</small>.</p>
		<p class="description">Les blocages automatiques apparaissent dans « Règles de blocage » (origine « Automatique ») ; expirés depuis 30 jours, ils sont supprimés.</p>
	</section>

	<section class="mciemb-boite"><h2>Journal</h2>
		<?php $c( 'journal', 'Tenir un journal des envois bloqués' ); ?>
		<?php $c( 'journal_contenu', 'Garder le sujet et un extrait du message (500 caractères)' ); ?>
		<?php $c( 'journal_anonyme', 'Anonymiser les adresses IP (RGPD)', 'Dernier octet IPv4 à 0, IPv6 tronquée à /48. Le blocage, lui, utilise l\'IP complète.' ); ?>
		<?php $c( 'journal_autorises', 'Journaliser aussi les envois autorisés par la liste blanche' ); ?>
		<p><label>Conserver <?php $n( 'journal_jours', 0, 3650 ); ?> jour(s) <small>(0 = sans limite ; purge chaque jour)</small></label></p>
	</section>

	<section class="mciemb-boite"><h2>Notifications</h2>
		<p><label><select name="notif">
			<option value="aucune"<?php selected( $o['notif'], 'aucune' ); ?>>Aucune</option>
			<option value="immediate"<?php selected( $o['notif'], 'immediate' ); ?>>À chaque blocage (au plus un e-mail toutes les 15 minutes)</option>
			<option value="quotidienne"<?php selected( $o['notif'], 'quotidienne' ); ?>>Résumé quotidien</option>
		</select></label></p>
		<p><label>Adresse <input type="email" name="notif_email" class="regular-text" value="<?php echo esc_attr( $o['notif_email'] ); ?>"></label></p>
	</section>

	<section class="mciemb-boite"><h2>Accès et désinstallation</h2>
		<p><label><b>Qui gère l'extension</b><br><select name="capacite">
			<option value="manage_options"<?php selected( $o['capacite'], 'manage_options' ); ?>>Administrateurs</option>
			<option value="list_users"<?php selected( $o['capacite'], 'list_users' ); ?>>Comptes qui peuvent voir les utilisateurs</option>
			<option value="edit_others_posts"<?php selected( $o['capacite'], 'edit_others_posts' ); ?>>Éditeurs et administrateurs</option>
			<option value="moderate_comments"<?php selected( $o['capacite'], 'moderate_comments' ); ?>>Modérateurs des commentaires</option>
		</select></label></p>
		<?php $c( 'widget', 'Afficher le résumé dans le tableau de bord de WordPress' ); ?>
		<?php $c( 'desinstaller', 'Supprimer règles, journal et réglages à la suppression de l\'extension' ); ?>
		<p class="description">Secours : <code>define( 'MCIEMB_DESACTIVER', true );</code> dans wp-config.php coupe tous les blocages (si vous vous êtes bloqué vous-même).</p>
	</section>
	</div>
	<p class="submit"><button class="button button-primary button-hero">Enregistrer les réglages</button></p>
	</form>
	<?php mciemb_form_debut( 'reglages_defaut', 'reglages', 'onsubmit="return confirm(\'Rétablir tous les réglages par défaut ? Les règles et le journal sont conservés.\');"' ); ?><p><button class="button">Rétablir les réglages par défaut</button></p></form>
	<?php
}

/* ================================================================== */
function mciemb_vue_outils() {
	?>
	<div class="mciemb-grille mciemb-g2">
	<section class="mciemb-boite"><h2>Exporter les règles</h2>
		<?php mciemb_form_debut( 'exporter', 'outils' ); ?>
			<p><label><input type="radio" name="format" value="json" checked> JSON (complet : listes, modes, canaux, actions, notes, expirations)</label><br>
			<label><input type="radio" name="format" value="csv"> CSV (tableur, séparateur « ; »)</label><br>
			<label><input type="radio" name="format" value="txt"> Texte (valeurs bloquées, une par ligne)</label></p>
			<p><button class="button button-primary">Télécharger</button></p>
		</form>
	</section>
	<section class="mciemb-boite"><h2>Importer des règles</h2>
		<?php mciemb_form_debut( 'importer', 'outils', 'enctype="multipart/form-data"' ); ?>
			<p><input type="file" name="fichier" accept=".json,.csv,.txt"></p>
			<p>ou collez le contenu :<textarea name="texte" rows="6" class="large-text code" placeholder="JSON exporté, CSV (liste;type;valeur;…) ou une valeur par ligne"></textarea></p>
			<p><label><input type="checkbox" name="remplacer" value="1"> Remplacer toutes les règles existantes (sauf les blocages automatiques)</label></p>
			<p><button class="button button-primary">Importer</button></p>
		</form>
	</section>
	<section class="mciemb-boite"><h2>Blocages automatiques</h2>
		<p class="description">Supprime toutes les IP bloquées automatiquement (insistance ou limite d'envois).</p>
		<?php mciemb_form_debut( 'purger_auto', 'outils', 'onsubmit="return confirm(\'Supprimer tous les blocages automatiques ?\');"' ); ?><p><button class="button">Supprimer les blocages automatiques</button></p></form>
	</section>
	<section class="mciemb-boite"><h2>Pour les développeurs</h2>
		<p>Contrôler un formulaire maison :</p>
		<pre class="mciemb-code">$r = apply_filters( 'mciemb_verifier', null, 'contact', array(
	'email'   => $email,
	'nom'     => $nom,
	'sujet'   => $sujet,
	'message' => $message,
) );
if ( $r &amp;&amp; $r['bloque'] ) { wp_die( esc_html( $r['message'] ) ); }</pre>
		<p>Retour : <code>bloque</code>, <code>action</code> (bloquer, silencieux, spam), <code>raison</code>, <code>regle_id</code>, <code>message</code>, <code>ref</code>.</p>
	</section>
	</div>
	<?php
}

/* ================================================================== */
function mciemb_vue_aide() {
	?>
	<div class="mciemb-boite mciemb-aide">
		<h2>Comment ça marche</h2>
		<ol>
			<li><b>Un envoi arrive</b> sur un canal contrôlé (formulaire, commentaire, inscription… ou e-mail envoyé par WordPress).</li>
			<li>Les comptes exemptés (administrateurs par défaut) passent sans contrôle.</li>
			<li><b>Liste blanche</b> : si une de ses règles correspond, l'envoi passe.</li>
			<li><b>Règles de blocage</b> : la première qui correspond décide de l'action.</li>
			<li>Puis : adresses jetables, formulaire sans e-mail, trop de liens, limite d'envois par IP.</li>
			<li>En cas de blocage : journal, compteur de la règle, blocage automatique de l'IP si elle insiste, notification.</li>
		</ol>
		<h2>Écrire une règle</h2>
		<table class="widefat striped"><thead><tr><th>Type</th><th>Exemples</th><th>Effet</th></tr></thead><tbody>
			<tr><td>IP exacte</td><td><code>203.0.113.7</code>, <code>2001:db8::1</code></td><td>Une seule adresse</td></tr>
			<tr><td>Réseau CIDR</td><td><code>198.51.100.0/24</code>, <code>2001:db8::/32</code></td><td>Tout un réseau (256 adresses pour /24)</td></tr>
			<tr><td>Plage</td><td><code>10.0.0.1 - 10.0.0.50</code></td><td>Toutes les adresses entre les deux</td></tr>
			<tr><td>Joker IP</td><td><code>185.220.*.*</code></td><td>* = n'importe quel nombre</td></tr>
			<tr><td>E-mail exact</td><td><code>spam@exemple.com</code></td><td>Cette adresse seulement</td></tr>
			<tr><td>Domaine</td><td><code>@exemple.com</code> ou <code>exemple.com</code></td><td>Toutes les adresses du domaine (et sous-domaines si l'option est cochée)</td></tr>
			<tr><td>Joker e-mail</td><td><code>*@*.ru</code>, <code>promo*@*</code>, <code>*@*.xyz</code></td><td>* = n'importe quoi, ? = un caractère</td></tr>
			<tr><td>Nom affiché</td><td><code>crypto</code> (contient), <code>*bonus*</code>, <code>/^[A-Z]{10,}$/</code></td><td>Comparé sans accents ni majuscules ; « Nom &lt;adresse&gt; » est découpé pour les e-mails envoyés</td></tr>
			<tr><td>Mot-clé</td><td><code>casino</code>, <code>/viagra|cialis/i</code></td><td>Cherché dans le sujet et le message</td></tr>
			<tr><td>Expression régulière</td><td><code>/^[a-z]{12,}@gmail\.com$/</code></td><td>Entre barres obliques, options après (i, u…)</td></tr>
		</tbody></table>
		<h2>Actions</h2>
		<ul>
			<li><b>Bloquer</b> : l'envoi est refusé avec votre message (page 403, message d'erreur du formulaire).</li>
			<li><b>Silencieux</b> : le visiteur voit « envoyé » mais rien n'est transmis (contact du thème, CF7, e-mails sortants). Décourage les robots.</li>
			<li><b>Indésirable</b> : commentaires en « spam », CF7 et Gravity Forms en indésirable ; ailleurs, bloqué.</li>
			<li><b>Journal seul</b> : pour observer une règle avant de l'activer pour de bon.</li>
		</ul>
		<h2>Bon à savoir</h2>
		<ul>
			<li>Derrière le proxy inverse du Synology ou Cloudflare, réglez la <b>source de l'adresse IP</b>, sinon toutes les visites semblent venir de la même IP.</li>
			<li>Le canal « Connexion » est désactivé par défaut : une erreur de règle pourrait vous empêcher de vous connecter. Ajoutez votre IP en liste blanche avant de l'activer.</li>
			<li>Bloqué par erreur ? <code>define( 'MCIEMB_DESACTIVER', true );</code> dans wp-config.php, puis corrigez la règle.</li>
			<li>Les e-mails envoyés par WordPress sont filtrés avant l'envoi (wp_mail) : un destinataire bloqué est retiré, un expéditeur ou un nom affiché bloqué annule l'e-mail.</li>
		</ul>
	</div>
	<?php
}

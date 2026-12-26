<?php
/** Affichage des statistiques (espace Administration du thème et menu de l'administration WordPress). */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mst_n( $n ) { return number_format_i18n( (int) $n ); }
function mst_h( $s ) { return esc_html( (string) $s ); }

function mst_tabs() {
	return array(
		'apercu' => 'Vue d\'ensemble', 'pages' => 'Pages', 'sources' => 'Provenance', 'geo' => 'Géographie', 'audience' => 'Audience', 'goals' => 'Objectifs',
		'comments' => 'Commentaires', 'events' => 'Événements', 'birth' => 'Depuis la naissance', 'settings' => 'Réglages',
	);
}

function mst_base_url() { return remove_query_arg( array( 't', 'p', 'from', 'to', 'mst_msg' ), add_query_arg( array() ) ); }
function mst_url( $args = array() ) {
	$q = array( 't' => isset( $_GET['t'] ) ? sanitize_key( wp_unslash( $_GET['t'] ) ) : 'apercu', 'p' => isset( $_GET['p'] ) ? sanitize_key( wp_unslash( $_GET['p'] ) ) : '30' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'custom' === $q['p'] ) { $q['from'] = sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) ); $q['to'] = sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) ); } // phpcs:ignore WordPress.Security.NonceVerification
	return add_query_arg( array_merge( $q, $args ), mst_base_url() );
}

function mst_delta( $now, $prev ) {
	if ( $prev <= 0 ) { return $now > 0 ? '<i class="up">nouveau</i>' : ''; }
	$d = round( ( $now - $prev ) * 100 / $prev );
	return '<i class="' . ( $d >= 0 ? 'up' : 'dn' ) . '">' . ( $d >= 0 ? '▲ +' : '▼ ' ) . $d . ' %</i>';
}
function mst_kpi( $label, $val, $prev = null ) { return '<div class="mst-k"><span>' . mst_h( $label ) . '</span><b>' . mst_n( $val ) . '</b>' . ( null !== $prev ? mst_delta( $val, $prev ) : '' ) . '</div>'; }

/** Tableau à barres : lignes array( k, v, u ) ; $fmt transforme la clé en HTML déjà échappé */
function mst_bars( $rows, $head, $fmt = null, $users = true ) {
	if ( ! $rows ) { return '<p class="sm">Pas encore de données sur cette période.</p>'; }
	$max = 1; foreach ( $rows as $r ) { $max = max( $max, (int) $r['v'] ); }
	$h = '<table><thead><tr><th>' . mst_h( $head ) . '</th><th class="n">Vues</th>' . ( $users ? '<th class="n">Visiteurs</th>' : '' ) . '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$k = $fmt ? $fmt( $r ) : mst_h( '' === (string) $r['k'] ? 'Inconnu' : $r['k'] );
		$h .= '<tr><td class="l bar" style="--w:' . round( $r['v'] * 100 / $max ) . '%"><span>' . $k . '</span></td><td class="n">' . mst_n( $r['v'] ) . '</td>' . ( $users ? '<td class="n">' . mst_n( $r['u'] ) . '</td>' : '' ) . '</tr>';
	}
	return $h . '</tbody></table>';
}
function mst_box( $title, $body, $extra = '' ) { return '<div class="mst-box ' . $extra . '"><h3>' . mst_h( $title ) . '</h3>' . $body . '</div>'; }
function mst_chart( $labels, $series, $type = 'line' ) {
	$s = array(); foreach ( $series as $x ) { $s[] = array( 'n' => $x[0], 'v' => array_map( 'intval', $x[1] ) ) + ( isset( $x[2] ) ? array( 'c' => $x[2] ) : array() ); }
	$leg = '<div class="mst-leg">'; foreach ( $series as $k => $x ) { $leg .= '<span><i style="background:' . ( $x[2] ?? ( $k ? '#14b8a6' : 'var(--primary,#2457ff)' ) ) . '"></i>' . mst_h( $x[0] ) . '</span>'; } $leg .= '</div>';
	return $leg . '<div class="mst-chart" data-t="' . esc_attr( $type ) . '" data-l="' . esc_attr( wp_json_encode( $labels ) ) . '" data-s="' . esc_attr( wp_json_encode( $s ) ) . '"></div>';
}
function mst_country_fmt( $r ) { return mst_flag( $r['k'] ) . ' ' . mst_h( mst_country_name( $r['k'] ) ); }

/** Point d'entrée : affiche l'interface complète */
function mst_render() {
	if ( ! current_user_can( 'manage_options' ) ) { echo '<p>Droits insuffisants.</p>'; return; }
	static $assets = false;
	if ( ! $assets ) {
		$assets = true;
		echo '<style>' . file_get_contents( MST_DIR . 'assets/stats.css' ) . '</style><script>' . file_get_contents( MST_DIR . 'assets/chart.js' ) . '</script>'; // phpcs:ignore
	}
	$tabs = mst_tabs();
	$t = isset( $_GET['t'] ) ? sanitize_key( wp_unslash( $_GET['t'] ) ) : 'apercu'; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! isset( $tabs[ $t ] ) ) { $t = 'apercu'; }
	$rg = mst_range( isset( $_GET['p'] ) ? sanitize_key( wp_unslash( $_GET['p'] ) ) : '30', sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) ), sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	list( $a, $b, $pa, $pb, $label, $pk ) = $rg;

	echo '<div class="mst">';
	echo '<div class="mst-top"><nav class="mst-tabs" aria-label="Rubriques">';
	foreach ( $tabs as $k => $n ) { echo '<a href="' . esc_url( mst_url( array( 't' => $k ) ) ) . '"' . ( $k === $t ? ' class="on"' : '' ) . '>' . mst_h( $n ) . '</a>'; }
	echo '</nav></div>';
	if ( ! in_array( $t, array( 'settings', 'birth', 'comments' ), true ) ) {
		echo '<div class="mst-top"><div class="mst-per">';
		foreach ( array( 'today' => 'Aujourd\'hui', 'yesterday' => 'Hier', '7' => '7 jours', '30' => '30 jours', '90' => '90 jours', '365' => '12 mois', 'year' => 'Cette année', 'all' => 'Tout' ) as $k => $n ) { echo '<a href="' . esc_url( mst_url( array( 'p' => $k ) ) ) . '"' . ( (string) $k === (string) $pk ? ' class="on"' : '' ) . '>' . mst_h( $n ) . '</a>'; }
		echo '</div><form class="mst-range" method="get" action="">';
		foreach ( $_GET as $gk => $gv ) { if ( ! in_array( $gk, array( 'p', 'from', 'to', 'mst_msg' ), true ) && is_scalar( $gv ) ) { echo '<input type="hidden" name="' . esc_attr( $gk ) . '" value="' . esc_attr( wp_unslash( $gv ) ) . '">'; } } // phpcs:ignore WordPress.Security.NonceVerification
		echo '<input type="hidden" name="p" value="custom"><input type="date" name="from" value="' . esc_attr( $a ) . '"> → <input type="date" name="to" value="' . esc_attr( $b ) . '"><button type="submit">Appliquer</button></form></div>';
		echo '<p class="sm" style="margin:0 0 12px">' . mst_h( $label ) . ' (' . mysql2date( 'j M Y', $a ) . ' – ' . mysql2date( 'j M Y', $b ) . ')</p>';
	}
	mst_messages();
	$fn = 'mst_tab_' . $t; $fn( $a, $b, $pa, $pb );
	echo '<p class="mst-foot">Visiteurs : comptés par jour, sans cookie ni adresse IP enregistrée (empreinte anonyme renouvelée chaque jour). Les robots sont exclus. Suivi actif depuis le ' . mst_h( mysql2date( 'j F Y', (string) get_option( 'mst_since' ) ) ) . '.';
	if ( mst_geo_file() ) { $gi = get_option( 'mst_geo_info' ); if ( $gi ) { echo ' Géolocalisation : <a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a> (CC BY 4.0).'; } }
	echo '</p></div>';
}

function mst_messages() {
	$m = isset( $_GET['mst_msg'] ) ? sanitize_key( wp_unslash( $_GET['mst_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( '' === $m ) { return; }
	$map = array( 'saved' => array( 'ok', 'Réglages enregistrés.' ), 'geo_ok' => array( 'ok', 'Base de géolocalisation installée.' ), 'geo_del' => array( 'ok', 'Base de géolocalisation supprimée.' ), 'imp_ok' => array( 'ok', 'Historique importé.' ), 'reset' => array( 'ok', 'Statistiques remises à zéro.' ), 'mail_ok' => array( 'ok', 'Résumé envoyé.' ), 'err' => array( 'err', (string) get_transient( 'mst_err' ) ) );
	if ( isset( $map[ $m ] ) ) { echo '<div class="mst-note ' . esc_attr( $map[ $m ][0] ) . '" role="status">' . mst_h( $map[ $m ][1] ) . '</div>'; }
}

function mst_tab_apercu( $a, $b, $pa, $pb ) {
	$t = mst_totals( $a, $b ); $p = mst_totals( $pa, $pb ); list( $lab, $v, $u ) = mst_series( $a, $b ); list( $live, $last ) = mst_live();
	echo '<div class="mst-kpis">' . mst_kpi( 'Pages vues', $t['views'], $p['views'] ) . mst_kpi( 'Visiteurs', $t['visitors'], $p['visitors'] )
		. '<div class="mst-k"><span>Pages par visiteur</span><b>' . ( $t['visitors'] ? number_format_i18n( $t['views'] / $t['visitors'], 1 ) : '0' ) . '</b></div>'
		. mst_kpi( 'Téléchargements', $t['dl'], $p['dl'] ) . mst_kpi( 'Inscriptions', $t['signup'], $p['signup'] ) . mst_kpi( 'Connexions', $t['login'], $p['login'] ) . mst_kpi( 'Recherches', $t['search'] ) . mst_kpi( 'Pages introuvables', $t['e404'] )
		. '<div class="mst-k"><span>En ce moment (5 min)</span><b class="mst-live">' . mst_n( $live ) . '</b></div></div>';
	echo mst_box( 'Visites', mst_chart( $lab, array( array( 'Pages vues', $v ), array( 'Visiteurs', $u ) ) ) );
	echo '<div class="mst-grid">';
	echo mst_box( 'Pages les plus vues', mst_bars( array_map( function ( $r ) { return array( 'k' => $r['title'], 'v' => $r['v'], 'u' => $r['u'] ); }, mst_top_pages( $a, $b, 6 ) ), 'Page' ) );
	echo mst_box( 'Sources de trafic', mst_bars( mst_group( 'rtype', $a, $b, 6 ), 'Type', function ( $r ) { $n = array( 'direct' => 'Accès direct', 'recherche' => 'Moteurs de recherche', 'social' => 'Réseaux sociaux', 'site' => 'Autres sites', 'interne' => 'Navigation interne', 'campagne' => 'Campagnes' ); return mst_h( $n[ $r['k'] ] ?? 'Inconnu' ); } ) );
	echo mst_box( 'Pays', mst_bars( mst_group( 'country', $a, $b, 6 ), 'Pays', 'mst_country_fmt' ) );
	echo mst_box( 'Appareils', mst_bars( mst_group( 'device', $a, $b, 4 ), 'Appareil' ) );
	$mb = mst_members( $a, $b );
	echo mst_box( 'Membres connectés et visiteurs', mst_bars( array( array( 'k' => 'Visiteurs anonymes (prospects)', 'v' => (int) $mb['gv'], 'u' => (int) $mb['g'] ), array( 'k' => 'Membres connectés', 'v' => (int) $mb['mv'], 'u' => (int) $mb['m'] ) ), 'Public' ) );
	echo '</div>';
	if ( $last ) {
		echo mst_box( 'Activité récente (30 minutes)', '<table><thead><tr><th>Heure</th><th>Page</th><th>Lieu</th><th>Appareil</th></tr></thead><tbody>' . implode( '', array_map( function ( $r ) {
			$title = (int) $r['post_id'] ? get_the_title( (int) $r['post_id'] ) : ( '/' === $r['path'] ? 'Accueil' : $r['path'] );
			return '<tr><td>' . mst_h( mysql2date( 'H:i', $r['t'] ) ) . '</td><td class="l">' . mst_h( $title ) . '</td><td>' . mst_flag( $r['country'] ) . ' ' . mst_h( $r['city'] ? $r['city'] : mst_country_name( $r['country'] ) ) . '</td><td>' . mst_h( $r['device'] ) . '</td></tr>';
		}, $last ) ) . '</tbody></table>' );
	}
}

function mst_tab_pages( $a, $b ) {
	echo mst_box( 'Pages les plus vues', mst_bars( array_map( function ( $r ) { return array( 'k' => $r['title'] . '  ·  ' . $r['path'], 'v' => $r['v'], 'u' => $r['u'] ); }, mst_top_pages( $a, $b, 50 ) ), 'Page' ) );
	echo mst_box( 'Pages d\'atterrissage depuis un moteur de recherche', mst_bars( mst_group( 'path', $a, $b, 15, 'view', "AND rtype='recherche'" ), 'Page' ) );
}

function mst_tab_sources( $a, $b ) {
	echo '<div class="mst-grid">';
	echo mst_box( 'Types de provenance', mst_bars( mst_group( 'rtype', $a, $b, 8 ), 'Type', function ( $r ) { $n = array( 'direct' => 'Accès direct', 'recherche' => 'Moteurs de recherche', 'social' => 'Réseaux sociaux', 'site' => 'Autres sites', 'interne' => 'Navigation interne', 'campagne' => 'Campagnes (utm_source)' ); return mst_h( $n[ $r['k'] ] ?? 'Inconnu' ); } ) );
	echo mst_box( 'Moteurs de recherche', mst_bars( mst_group( 'rname', $a, $b, 10, 'view', "AND rtype='recherche'" ), 'Moteur' ) );
	echo mst_box( 'Réseaux sociaux', mst_bars( mst_group( 'rname', $a, $b, 10, 'view', "AND rtype='social'" ), 'Réseau' ) );
	echo mst_box( 'Campagnes', mst_bars( mst_group( 'rname', $a, $b, 10, 'view', "AND rtype='campagne'" ), 'utm_source' ) );
	echo '</div>';
	echo mst_box( 'Sites référents', mst_bars( mst_group( 'rhost', $a, $b, 30, 'view', "AND rtype='site'" ), 'Site' ) );
	echo mst_box( 'Adresses de provenance (liens entrants)', mst_bars( mst_group( 'rurl', $a, $b, 30, 'view', "AND rurl<>''" ), 'Adresse', function ( $r ) { return '<a href="' . esc_url( $r['k'] ) . '" target="_blank" rel="noopener nofollow">' . mst_h( $r['k'] ) . '</a>'; } ) );
}

function mst_tab_geo( $a, $b ) {
	$u = mst_unknown_share( $a, $b );
	if ( ! mst_geo_file() ) { echo '<div class="mst-note">Aucune base de géolocalisation installée : les pays ne sont connus que si votre relais (Cloudflare…) les transmet. <a href="' . esc_url( mst_url( array( 't' => 'settings' ) ) ) . '">Installer la base gratuite</a> (Réglages).</div>'; }
	if ( (int) $u['n'] > 0 ) { echo '<p class="sm">' . mst_n( $u['l'] ) . ' vue(s) depuis le réseau local, ' . mst_n( $u['u'] ) . ' de pays inconnu sur ' . mst_n( $u['n'] ) . '.</p>'; }
	echo '<div class="mst-grid">';
	echo mst_box( 'Pays', mst_bars( mst_group( 'country', $a, $b, 40 ), 'Pays', 'mst_country_fmt' ) );
	echo mst_box( 'Régions', mst_bars( mst_group( 'region', $a, $b, 25, 'view', "AND region<>''" ), 'Région' ) );
	echo mst_box( 'Villes', mst_bars( mst_group( 'city', $a, $b, 25, 'view', "AND city<>''" ), 'Ville' ) );
	echo '</div>';
	if ( ! preg_match( '/city/i', (string) basename( mst_geo_file() ) ) && mst_geo_file() ) { echo '<p class="sm">Régions et villes demandent la base « ville » (Réglages).</p>'; }
}

function mst_tab_audience( $a, $b ) {
	echo '<div class="mst-grid">';
	echo mst_box( 'Appareils', mst_bars( mst_group( 'device', $a, $b, 6 ), 'Appareil' ) );
	echo mst_box( 'Navigateurs', mst_bars( mst_group( 'browser', $a, $b, 10 ), 'Navigateur' ) );
	echo mst_box( 'Systèmes d\'exploitation', mst_bars( mst_group( 'os', $a, $b, 10 ), 'Système' ) );
	echo mst_box( 'Langues du navigateur', mst_bars( mst_group( 'lang', $a, $b, 10 ), 'Langue' ) );
	echo '</div>';
	$m = mst_heatmap( $a, $b ); $max = 1; foreach ( $m as $r ) { $max = max( $max, max( $r ) ); }
	$j = array( 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim' );
	$h = '<table class="mst-heat"><thead><tr><th></th>'; for ( $i = 0; $i < 24; $i++ ) { $h .= '<th>' . $i . '</th>'; } $h .= '</tr></thead><tbody>';
	for ( $d = 0; $d < 7; $d++ ) { $h .= '<tr><th>' . $j[ $d ] . '</th>'; for ( $i = 0; $i < 24; $i++ ) { $n = $m[ $d ][ $i ] ?? 0; $h .= '<td title="' . esc_attr( $j[ $d ] . ' ' . $i . ' h : ' . $n ) . '" style="background:color-mix(in srgb,var(--primary,#2457ff) ' . round( $n * 90 / $max ) . '%,transparent)">' . ( $n ?: '' ) . '</td>'; } $h .= '</tr>'; }
	echo mst_box( 'Fréquentation par jour et par heure', $h . '</tbody></table>' );
}

function mst_tab_events( $a, $b ) {
	$f = function ( $r ) { return '<a href="' . esc_url( $r['k'] ) . '" target="_blank" rel="noopener nofollow">' . mst_h( rawurldecode( preg_replace( '#^https?://#', '', $r['k'] ) ) ) . '</a>'; };
	echo '<div class="mst-grid">';
	echo mst_box( 'Téléchargements (PDF, archives, documents)', mst_bars( mst_group( 'extra', $a, $b, 30, 'download' ), 'Fichier', $f ) );
	echo mst_box( 'Clics vers l\'extérieur', mst_bars( mst_group( 'extra', $a, $b, 30, 'outbound' ), 'Adresse', $f ) );
	echo mst_box( 'Recherches sur le site', mst_bars( mst_group( 'extra', $a, $b, 30, 'search' ), 'Terme recherché', null, true ) );
	echo mst_box( 'Pages introuvables (404)', mst_bars( mst_group( 'path', $a, $b, 30, '404' ), 'Adresse demandée' ) );
	echo '</div>';
}

function mst_tab_comments() {
	$c = mst_comments_stats();
	echo '<div class="mst-kpis">'; foreach ( $c['by'] as $k => $n ) { echo mst_kpi( 'Commentaires ' . $k, $n ); } echo mst_kpi( 'Par des comptes connectés', $c['reg'] ) . '</div>';
	if ( $c['months'] ) { echo mst_box( 'Commentaires approuvés par mois (depuis la naissance du site)', mst_chart( array_map( function ( $r ) { return mysql2date( 'M Y', $r['k'] . '-01' ); }, $c['months'] ), array( array( 'Commentaires', array_column( $c['months'], 'n' ) ) ), 'bars' ) ); }
	if ( $c['left'] > 0 ) { echo '<div class="mst-note">' . mst_n( $c['left'] ) . ' commentaire(s) restent à géolocaliser : rechargez la page pour poursuivre.</div>'; }
	if ( ! mst_geo_file() ) { echo '<div class="mst-note">Installez la base de géolocalisation (Réglages) pour situer les commentaires hors réseau local.</div>'; }
	$rows = function ( $arr, $k = 'k' ) { return array_map( function ( $r ) use ( $k ) { return array( 'k' => $r[ $k ], 'v' => $r['n'], 'u' => 0 ); }, $arr ); };
	echo '<div class="mst-grid">';
	echo mst_box( 'Provenance géographique (pays)', str_replace( 'Vues', 'Commentaires', mst_bars( $rows( $c['geo'] ), 'Pays', 'mst_country_fmt', false ) ) );
	echo mst_box( 'Villes', str_replace( 'Vues', 'Commentaires', mst_bars( array_map( function ( $r ) { return array( 'k' => $r['k'] . ' (' . mst_country_name( $r['c'] ) . ')', 'v' => $r['n'], 'u' => 0 ); }, $c['city'] ), 'Ville', null, false ) ) );
	echo mst_box( 'Domaines des adresses e-mail', str_replace( 'Vues', 'Commentaires', mst_bars( $rows( $c['dom'] ), 'Domaine', null, false ) ) );
	echo mst_box( 'Auteurs les plus actifs', str_replace( 'Vues', 'Commentaires', mst_bars( $rows( $c['auth'] ), 'Auteur', null, false ) ) );
	echo mst_box( 'Articles les plus commentés', str_replace( 'Vues', 'Commentaires', mst_bars( array_map( function ( $r ) { return array( 'k' => get_the_title( (int) $r['id'] ), 'v' => $r['n'], 'u' => 0 ); }, $c['posts'] ), 'Article', null, false ) ) );
	echo mst_box( 'Navigateurs des commentateurs', str_replace( 'Vues', 'Commentaires', mst_bars( array_map( function ( $k, $n ) { return array( 'k' => $k, 'v' => $n, 'u' => 0 ); }, array_keys( $c['ua'] ), array_values( $c['ua'] ) ), 'Navigateur', null, false ) ) );
	echo '</div>';
}

function mst_tab_birth() {
	global $wpdb;
	$birth = mst_site_birth(); $s = mst_birth_summary();
	$yrs = max( 0, (int) ( ( time() - strtotime( $birth ) ) / YEAR_IN_SECONDS ) );
	$all = mst_alltime_views();
	$tot = function ( $arr ) { return array_sum( $arr ); };
	echo '<div class="mst-kpis"><div class="mst-k"><span>Naissance du site</span><b>' . mst_h( mysql2date( 'j M Y', $birth ) ) . '</b><span>' . (int) $yrs . ' an(s) d\'existence</span></div>'
		. mst_kpi( 'Visites cumulées (pages vues)', $all ) . mst_kpi( 'Articles publiés', $tot( $s['posts'] ) ) . mst_kpi( 'Pages publiées', $tot( $s['pages'] ) )
		. mst_kpi( 'Commentaires approuvés', $tot( $s['com'] ) ) . mst_kpi( 'Comptes créés', $tot( $s['usr'] ) ) . mst_kpi( 'Médias', $tot( $s['med'] ) ) . '</div>';
	echo '<div class="mst-note">Les <b>visites</b> sont comptées à partir du ' . mst_h( mysql2date( 'j F Y', (string) get_option( 'mst_since' ) ) ) . ', date d\'activation du plugin : WordPress ne conserve pas les visites passées. Pour intégrer l\'avant, ajoutez un total estimé ou importez un historique journalier (Réglages). Contenus, comptes et commentaires, eux, sont relus depuis la création du site.</div>';
	$labels = array_map( 'strval', $s['years'] );
	$col = function ( $arr ) use ( $s ) { return array_map( function ( $y ) use ( $arr ) { return $arr[ $y ] ?? 0; }, $s['years'] ); };
	echo mst_box( 'Pages vues par année', mst_chart( $labels, array( array( 'Pages vues', array_map( function ( $y ) use ( $s ) { return $s['vis'][ $y ][0] ?? 0; }, $s['years'] ) ) ), 'bars' ) );
	echo mst_box( 'Publications, commentaires et comptes par année', mst_chart( $labels, array( array( 'Articles', $col( $s['posts'] ) ), array( 'Commentaires', $col( $s['com'] ), '#f59e0b' ), array( 'Comptes créés', $col( $s['usr'] ), '#a855f7' ) ), 'bars' ) );
	$h = '<table><thead><tr><th>Année</th><th class="n">Pages vues</th><th class="n">Visiteurs</th><th class="n">Articles</th><th class="n">Pages</th><th class="n">Commentaires</th><th class="n">Comptes</th><th class="n">Médias</th></tr></thead><tbody>';
	foreach ( array_reverse( $s['years'] ) as $y ) { $h .= '<tr><td>' . (int) $y . '</td><td class="n">' . mst_n( $s['vis'][ $y ][0] ?? 0 ) . '</td><td class="n">' . mst_n( $s['vis'][ $y ][1] ?? 0 ) . '</td><td class="n">' . mst_n( $s['posts'][ $y ] ?? 0 ) . '</td><td class="n">' . mst_n( $s['pages'][ $y ] ?? 0 ) . '</td><td class="n">' . mst_n( $s['com'][ $y ] ?? 0 ) . '</td><td class="n">' . mst_n( $s['usr'][ $y ] ?? 0 ) . '</td><td class="n">' . mst_n( $s['med'][ $y ] ?? 0 ) . '</td></tr>'; }
	echo mst_box( 'Bilan année par année', $h . '</tbody></table>' );
}

function mst_form( $action, $inner, $btn, $cls = 'pri', $confirm = '', $enc = false ) {
	return '<form class="mst-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $enc ? ' enctype="multipart/form-data"' : '' ) . ( $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : '' ) . '><input type="hidden" name="action" value="' . esc_attr( $action ) . '">' . wp_nonce_field( $action, '_wpnonce', true, false ) . '<input type="hidden" name="back" value="' . esc_attr( mst_url( array( 't' => 'settings' ) ) ) . '">' . $inner . '<p><button class="' . esc_attr( $cls ) . '" type="submit">' . mst_h( $btn ) . '</button></p></form>';
}

function mst_tab_settings() {
	global $wpdb;
	$o = array( 'track' => mst_opt( 'track' ), 'skip' => (array) mst_opt( 'skip_roles' ), 'dnt' => mst_opt( 'dnt' ), 'proxy' => mst_opt( 'proxy' ), 'ret' => mst_opt( 'retention' ), 'off' => mst_opt( 'offset' ), 'del' => mst_opt( 'del_uninstall' ) );
	$roles = wp_roles()->get_names();
	$in = '<label><input type="checkbox" name="track" value="1"' . checked( $o['track'], 1, false ) . '> Activer le suivi des visites</label>';
	$in .= '<label>Ne pas compter les visites de ces rôles (connectés)</label>';
	foreach ( $roles as $k => $n ) { $in .= '<label style="font-weight:400;display:inline-block;margin-right:14px"><input type="checkbox" name="skip[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, $o['skip'], true ), true, false ) . '> ' . mst_h( translate_user_role( $n ) ) . '</label>'; }
	$in .= '<label><input type="checkbox" name="dnt" value="1"' . checked( $o['dnt'], 1, false ) . '> Respecter « Ne pas me suivre » (DNT) du navigateur</label>';
	$in .= '<label><input type="checkbox" name="proxy" value="1"' . checked( $o['proxy'], 1, false ) . '> Le site est derrière un relais (reverse proxy, Cloudflare, NAS) : lire l\'adresse réelle dans ses en-têtes</label><small>Les en-têtes ne sont lus que si la connexion arrive d\'une adresse privée.</small>';
	$in .= '<label>Conserver le détail des visites (jours, 0 = toujours)</label><input type="number" name="retention" min="0" value="' . (int) $o['ret'] . '"><small>Les totaux journaliers sont conservés sans limite ; seul le détail (pages, pays, appareils…) est purgé.</small>';
	$in .= '<label>Visites avant l\'installation du plugin (total estimé, ajouté au cumul)</label><input type="number" name="offset" min="0" value="' . (int) $o['off'] . '">';
	$in .= '<label>Parcours d\'inscription (une étape par ligne : <code>Libellé|/chemin/</code>, dans l\'ordre)</label><textarea name="funnel" rows="4">' . esc_textarea( (string) mst_opt( 'funnel' ) ) . '</textarea>';
	$in .= '<label>Pages cibles (<code>Libellé|/chemin/</code>, <code>*</code> final = tout ce qui commence par)</label><textarea name="goals" rows="5">' . esc_textarea( (string) mst_opt( 'goals' ) ) . '</textarea>';
	$in .= '<label><input type="checkbox" name="report" value="1"' . checked( mst_opt( 'report' ), 1, false ) . '> Recevoir un résumé par e-mail chaque lundi</label><input type="text" name="report_to" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '" value="' . esc_attr( (string) mst_opt( 'report_to' ) ) . '"><small>Adresse du destinataire (vide : adresse de l\'administrateur du site).</small>';
	$in .= '<label><input type="checkbox" name="del" value="1"' . checked( $o['del'], 1, false ) . '> Supprimer les données à la désinstallation du plugin</label>';
	echo mst_box( 'Collecte', mst_form( 'mst_save', $in, 'Enregistrer' ) );

	$f = mst_geo_file(); $gi = get_option( 'mst_geo_info' );
	$g = '<p><b>État :</b> ' . ( $f ? 'installée (' . mst_h( basename( $f ) ) . ', ' . mst_h( size_format( (int) filesize( $f ) ) ) . ( $gi ? ', DB-IP ' . mst_h( $gi['ym'] ) : '' ) . ')' : 'aucune base : pays connus seulement via un relais qui les transmet' ) . '</p>';
	$g .= '<p class="sm">La géolocalisation se fait sur votre serveur, à partir d\'une base d\'adresses IP : aucune adresse n\'est envoyée à un service tiers. La base gratuite DB-IP Lite (licence CC BY 4.0) peut être téléchargée ici ; vous pouvez aussi déposer un fichier MaxMind GeoLite2 (.mmdb) dans <code>' . mst_h( str_replace( ABSPATH, '', mst_geo_dir() ) ) . '</code>. Les adresses privées (réseau local) sont classées « Réseau local ».</p>';
	$g .= '<div style="display:flex;gap:10px;flex-wrap:wrap">' . mst_form( 'mst_geo_dl', '<input type="hidden" name="type" value="country">', 'Télécharger la base pays (légère)' ) . mst_form( 'mst_geo_dl', '<input type="hidden" name="type" value="city">', 'Télécharger la base villes (volumineuse)', '' );
	if ( $f ) { $g .= mst_form( 'mst_geo_del', '', 'Supprimer la base', 'dng', 'Supprimer la base de géolocalisation ?' ); }
	echo mst_box( 'Géolocalisation', $g . '</div>' );

	$im = '<label>Historique journalier à importer (une ligne par jour : <code>AAAA-MM-JJ;pages vues;visiteurs</code>)</label><textarea name="csv" rows="6" placeholder="2024-03-01;120;45"></textarea><small>Pour intégrer des chiffres d\'un ancien outil. Un jour déjà mesuré par ce plugin n\'est pas remplacé.</small>';
	echo mst_box( 'Importer un historique', mst_form( 'mst_import', $im, 'Importer' ) );

	$ex = '<p class="sm">Export CSV pour la période en cours (' . mst_h( mst_range( isset( $_GET['p'] ) ? sanitize_key( wp_unslash( $_GET['p'] ) ) : '30' )[4] ) . ') :</p><p>'; // phpcs:ignore WordPress.Security.NonceVerification
	foreach ( array( 'pages' => 'Pages', 'sources' => 'Sources', 'pays' => 'Pays', 'evenements' => 'Événements', 'jours' => 'Jours', 'visites' => 'Visites (détail)' ) as $k => $n ) {
		$ex .= '<a class="mst-btn" style="margin:0 6px 6px 0" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'mst_csv', 'what' => $k, 'p' => isset( $_GET['p'] ) ? sanitize_key( wp_unslash( $_GET['p'] ) ) : '30', 'from' => sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) ), 'to' => sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) ) ), admin_url( 'admin-post.php' ) ), 'mst_csv' ) ) . '">' . mst_h( $n ) . '</a>'; // phpcs:ignore WordPress.Security.NonceVerification
	}
	echo mst_box( 'Exporter', $ex . '</p>' );
	echo mst_box( 'Résumé par e-mail', '<p class="sm">Envoie tout de suite le bilan des 7 derniers jours.</p>' . mst_form( 'mst_report_test', '', 'Envoyer un essai', '' ) );
	$rows = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . mst_table( 'hits' ) ); // phpcs:ignore
	echo mst_box( 'Remise à zéro', '<p class="sm">' . mst_n( $rows ) . ' ligne(s) de visites enregistrée(s).</p>' . mst_form( 'mst_reset', '', 'Effacer toutes les statistiques', 'dng', 'Effacer définitivement toutes les statistiques de visites ?' ) );
}


function mst_tab_goals( $a, $b ) {
	$f = mst_funnel( $a, $b ); $g = mst_goals( $a, $b ); $t = mst_totals( $a, $b );
	if ( $f ) {
		$h = '<table><thead><tr><th>Étape</th><th class="n">Visiteurs</th><th class="n">Depuis l\'étape précédente</th><th class="n">Depuis la 1re étape</th></tr></thead><tbody>'; $first = max( 1, $f[0][1] );
		foreach ( $f as $i => $s ) { $h .= '<tr><td class="l bar" style="--w:' . round( $s[1] * 100 / $first ) . '%"><span>' . ( $i + 1 ) . '. ' . mst_h( $s[0] ) . '</span></td><td class="n">' . mst_n( $s[1] ) . '</td><td class="n">' . ( $i ? ( $f[ $i - 1 ][1] ? round( $s[1] * 100 / $f[ $i - 1 ][1] ) . ' %' : '–' ) : '' ) . '</td><td class="n">' . ( $i ? round( $s[1] * 100 / $first ) . ' %' : '100 %' ) . '</td></tr>'; }
		echo mst_box( 'Parcours d\'inscription', $h . '</tbody></table><p class="sm">Visiteurs (par jour) ayant vu chaque étape après les précédentes, le même jour. Inscriptions enregistrées sur la période : ' . mst_n( $t['signup'] ) . '.</p>' );
	}
	$h = '<table><thead><tr><th>Page cible</th><th class="n">Vues</th><th class="n">Visiteurs</th><th class="n">% des visiteurs</th></tr></thead><tbody>';
	foreach ( $g as $r ) { $h .= '<tr><td>' . mst_h( $r[0] ) . '</td><td class="n">' . mst_n( $r[1] ) . '</td><td class="n">' . mst_n( $r[2] ) . '</td><td class="n">' . ( $t['visitors'] ? round( $r[2] * 100 / $t['visitors'] ) . ' %' : '–' ) . '</td></tr>'; }
	echo mst_box( 'Pages cibles', $g ? $h . '</tbody></table>' : '<p class="sm">Aucun objectif défini : ajoutez-en dans Réglages.</p>' );
	echo '<div class="mst-grid">' . mst_box( 'Inscriptions par pays', mst_bars( mst_group( 'country', $a, $b, 15, 'signup' ), 'Pays', 'mst_country_fmt', false ) ) . mst_box( 'Connexions par appareil', mst_bars( mst_group( 'device', $a, $b, 6, 'login' ), 'Appareil', null, false ) ) . '</div>';
}

<?php
/** Requêtes de statistiques. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Période demandée : array( début, fin, début précédent, fin précédente, libellé, clé ) */
function mst_range( $p = '', $from = '', $to = '' ) {
	$today = current_time( 'Y-m-d' ); $ts = strtotime( $today );
	$day = function ( $n ) use ( $ts ) { return gmdate( 'Y-m-d', $ts + $n * DAY_IN_SECONDS ); };
	$p = $p ? $p : '30';
	switch ( $p ) {
		case 'today':     $a = $b = $today; $label = 'Aujourd\'hui'; break;
		case 'yesterday': $a = $b = $day( -1 ); $label = 'Hier'; break;
		case '7':         $a = $day( -6 ); $b = $today; $label = '7 derniers jours'; break;
		case '90':        $a = $day( -89 ); $b = $today; $label = '90 derniers jours'; break;
		case '365':       $a = $day( -364 ); $b = $today; $label = '12 derniers mois'; break;
		case 'year':      $a = gmdate( 'Y', $ts ) . '-01-01'; $b = $today; $label = 'Cette année'; break;
		case 'all':       $a = mst_first_day(); $b = $today; $label = 'Depuis le début'; break;
		case 'custom':
			$a = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : $day( -29 ); $b = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : $today;
			if ( $a > $b ) { $t = $a; $a = $b; $b = $t; }
			$label = 'Du ' . mysql2date( 'j M Y', $a ) . ' au ' . mysql2date( 'j M Y', $b ); break;
		default:          $p = '30'; $a = $day( -29 ); $b = $today; $label = '30 derniers jours';
	}
	$n  = max( 1, (int) round( ( strtotime( $b ) - strtotime( $a ) ) / DAY_IN_SECONDS ) + 1 );
	$pb = gmdate( 'Y-m-d', strtotime( $a ) - DAY_IN_SECONDS ); $pa = gmdate( 'Y-m-d', strtotime( $pb ) - ( $n - 1 ) * DAY_IN_SECONDS );
	return array( $a, $b, $pa, $pb, $label, $p );
}

/** Premier jour avec des données (visites, historique importé ou début du suivi) */
function mst_first_day() {
	global $wpdb;
	$h = $wpdb->get_var( 'SELECT MIN(d) FROM ' . mst_table( 'hits' ) ); // phpcs:ignore
	$d = $wpdb->get_var( 'SELECT MIN(d) FROM ' . mst_table( 'daily' ) ); // phpcs:ignore
	$s = substr( (string) get_option( 'mst_since', current_time( 'mysql' ) ), 0, 10 );
	$c = array_filter( array( $h, $d, $s ) );
	return $c ? min( $c ) : current_time( 'Y-m-d' );
}

/** Totaux d'une période : vues, visiteurs (uniques par jour), vues de pages 404, recherches, téléchargements */
function mst_totals( $a, $b ) {
	global $wpdb; $h = mst_table( 'hits' ); $d = mst_table( 'daily' );
	$r = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(kind='view') v, COUNT(DISTINCT CASE WHEN kind IN ('view','404','search') THEN vh END) u, SUM(kind='404') e, SUM(kind='search') s, SUM(kind='download') dl, SUM(kind='outbound') ob, SUM(kind='signup') su, SUM(kind='login') lg FROM $h WHERE bot=0 AND d BETWEEN %s AND %s", $a, $b ), ARRAY_A ); // phpcs:ignore
	$o = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(views) v, SUM(visitors) u FROM $d WHERE d BETWEEN %s AND %s AND d NOT IN (SELECT DISTINCT d FROM $h WHERE d BETWEEN %s AND %s)", $a, $b, $a, $b ), ARRAY_A ); // phpcs:ignore
	return array(
		'views' => (int) $r['v'] + (int) $o['v'], 'visitors' => (int) $r['u'] + (int) $o['u'],
		'e404' => (int) $r['e'], 'search' => (int) $r['s'], 'dl' => (int) $r['dl'], 'out' => (int) $r['ob'], 'signup' => (int) ( $r['su'] ?? 0 ), 'login' => (int) ( $r['lg'] ?? 0 ),
	);
}

/** Série par jour (ou par heure pour une seule journée) : array( étiquettes, vues, visiteurs ) */
function mst_series( $a, $b ) {
	global $wpdb; $h = mst_table( 'hits' ); $d = mst_table( 'daily' );
	$lab = array(); $v = array(); $u = array();
	if ( $a === $b ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT HOUR(t) k, SUM(kind='view') v, COUNT(DISTINCT CASE WHEN kind IN ('view','404','search') THEN vh END) u FROM $h WHERE bot=0 AND d=%s GROUP BY HOUR(t)", $a ), OBJECT_K ); // phpcs:ignore
		for ( $i = 0; $i < 24; $i++ ) { $lab[] = sprintf( '%02dh', $i ); $v[] = isset( $rows[ $i ] ) ? (int) $rows[ $i ]->v : 0; $u[] = isset( $rows[ $i ] ) ? (int) $rows[ $i ]->u : 0; }
		return array( $lab, $v, $u );
	}
	$raw = $wpdb->get_results( $wpdb->prepare( "SELECT d k, SUM(kind='view') v, COUNT(DISTINCT CASE WHEN kind IN ('view','404','search') THEN vh END) u FROM $h WHERE bot=0 AND d BETWEEN %s AND %s GROUP BY d", $a, $b ), OBJECT_K ); // phpcs:ignore
	$old = $wpdb->get_results( $wpdb->prepare( "SELECT d k, views v, visitors u FROM $d WHERE d BETWEEN %s AND %s", $a, $b ), OBJECT_K ); // phpcs:ignore
	$days = (int) round( ( strtotime( $b ) - strtotime( $a ) ) / DAY_IN_SECONDS ) + 1;
	if ( $days > 400 ) { /* longue période : regroupement par mois */
		$m = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$k = gmdate( 'Y-m-d', strtotime( $a ) + $i * DAY_IN_SECONDS ); $mk = substr( $k, 0, 7 );
			$r = $raw[ $k ] ?? ( $old[ $k ] ?? null );
			if ( ! isset( $m[ $mk ] ) ) { $m[ $mk ] = array( 0, 0 ); }
			if ( $r ) { $m[ $mk ][0] += (int) $r->v; $m[ $mk ][1] += (int) $r->u; }
		}
		foreach ( $m as $k => $x ) { $lab[] = mysql2date( 'M Y', $k . '-01' ); $v[] = $x[0]; $u[] = $x[1]; }
		return array( $lab, $v, $u );
	}
	for ( $i = 0; $i < $days; $i++ ) {
		$k = gmdate( 'Y-m-d', strtotime( $a ) + $i * DAY_IN_SECONDS );
		$r = $raw[ $k ] ?? ( $old[ $k ] ?? null );
		$lab[] = mysql2date( 'j M', $k ); $v[] = $r ? (int) $r->v : 0; $u[] = $r ? (int) $r->u : 0;
	}
	return array( $lab, $v, $u );
}

/** Regroupement générique : array( libellé, vues, visiteurs ) ; $col = colonne SQL de la liste blanche */
function mst_group( $col, $a, $b, $limit = 10, $kind = 'view', $where = '', $bot = 0 ) {
	global $wpdb; $h = mst_table( 'hits' );
	$cols = array( 'path', 'post_id', 'rname', 'rhost', 'rurl', 'rtype', 'country', 'region', 'city', 'device', 'browser', 'os', 'lang', 'extra', 'sw' );
	if ( ! in_array( $col, $cols, true ) ) { return array(); }
	$sql = "SELECT $col k, COUNT(*) v, COUNT(DISTINCT vh) u FROM $h WHERE bot=%d AND kind=%s AND d BETWEEN %s AND %s " . $where . " GROUP BY $col ORDER BY v DESC, u DESC LIMIT %d";
	return (array) $wpdb->get_results( $wpdb->prepare( $sql, $bot, $kind, $a, $b, $limit ), ARRAY_A ); // phpcs:ignore
}

/** Pages les plus vues avec titres */
function mst_top_pages( $a, $b, $limit = 10 ) {
	global $wpdb; $h = mst_table( 'hits' );
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT path, MAX(post_id) pid, COUNT(*) v, COUNT(DISTINCT vh) u FROM $h WHERE bot=0 AND kind='view' AND d BETWEEN %s AND %s GROUP BY path ORDER BY v DESC LIMIT %d", $a, $b, $limit ), ARRAY_A ); // phpcs:ignore
	foreach ( $rows as &$r ) {
		$t = '';
		if ( (int) $r['pid'] ) { $t = get_the_title( (int) $r['pid'] ); }
		if ( '' === $t ) { $t = ( '/' === $r['path'] ) ? 'Accueil' : $r['path']; }
		$r['title'] = $t;
	}
	return $rows;
}

function mst_heatmap( $a, $b ) {
	global $wpdb; $h = mst_table( 'hits' ); $m = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT WEEKDAY(t) w, HOUR(t) h, COUNT(*) n FROM $h WHERE bot=0 AND kind='view' AND d BETWEEN %s AND %s GROUP BY w,h", $a, $b ), ARRAY_A ) as $r ) { $m[ (int) $r['w'] ][ (int) $r['h'] ] = (int) $r['n']; } // phpcs:ignore
	return $m;
}

function mst_live() {
	global $wpdb; $h = mst_table( 'hits' ); $now = current_time( 'timestamp' );
	$since = gmdate( 'Y-m-d H:i:s', $now - 300 );
	$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT vh) FROM $h WHERE bot=0 AND kind IN ('view','404','search') AND t >= %s", $since ) ); // phpcs:ignore
	$last = (array) $wpdb->get_results( $wpdb->prepare( "SELECT t, path, post_id, country, city, device, rname, rtype FROM $h WHERE bot=0 AND kind='view' AND t >= %s ORDER BY id DESC LIMIT 12", gmdate( 'Y-m-d H:i:s', $now - 1800 ) ), ARRAY_A ); // phpcs:ignore
	return array( $n, $last );
}

/** Taux de pays inconnus / réseau local sur une période */
function mst_unknown_share( $a, $b ) {
	global $wpdb; $h = mst_table( 'hits' );
	return $wpdb->get_row( $wpdb->prepare( "SELECT SUM(country='') u, SUM(country='LAN') l, COUNT(*) n FROM $h WHERE bot=0 AND kind='view' AND d BETWEEN %s AND %s", $a, $b ), ARRAY_A ); // phpcs:ignore
}

/* ------------------------------------------------------------------ */
/* Commentaires : provenance (pays par adresse IP du commentaire, ...)  */
/* ------------------------------------------------------------------ */
function mst_comments_stats() {
	global $wpdb;
	$st = $wpdb->get_results( "SELECT comment_approved s, COUNT(*) n FROM {$wpdb->comments} GROUP BY comment_approved", OBJECT_K ); // phpcs:ignore
	$by = array( 'approuvés' => (int) ( $st['1']->n ?? 0 ), 'en attente' => (int) ( $st['0']->n ?? 0 ), 'spam' => (int) ( $st['spam']->n ?? 0 ), 'corbeille' => (int) ( $st['trash']->n ?? 0 ) );
	$months = (array) $wpdb->get_results( "SELECT DATE_FORMAT(comment_date,'%Y-%m') k, COUNT(*) n FROM {$wpdb->comments} WHERE comment_approved='1' GROUP BY k ORDER BY k", ARRAY_A ); // phpcs:ignore
	$posts = (array) $wpdb->get_results( "SELECT comment_post_ID id, COUNT(*) n FROM {$wpdb->comments} WHERE comment_approved='1' GROUP BY comment_post_ID ORDER BY n DESC LIMIT 10", ARRAY_A ); // phpcs:ignore
	$dom = (array) $wpdb->get_results( "SELECT SUBSTRING_INDEX(comment_author_email,'@',-1) k, COUNT(*) n FROM {$wpdb->comments} WHERE comment_approved='1' AND comment_author_email LIKE '%@%' GROUP BY k ORDER BY n DESC LIMIT 10", ARRAY_A ); // phpcs:ignore
	$auth = (array) $wpdb->get_results( "SELECT comment_author k, COUNT(*) n FROM {$wpdb->comments} WHERE comment_approved='1' GROUP BY comment_author ORDER BY n DESC LIMIT 10", ARRAY_A ); // phpcs:ignore
	$reg = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved='1' AND user_id>0" ); // phpcs:ignore

	/* provenance géographique : pays déduit de l'adresse IP du commentaire (mis en cache dans les métadonnées) */
	$todo = $wpdb->get_results( "SELECT c.comment_ID id, c.comment_author_IP ip FROM {$wpdb->comments} c LEFT JOIN {$wpdb->commentmeta} m ON m.comment_id=c.comment_ID AND m.meta_key='_mst_geo' WHERE m.meta_id IS NULL AND c.comment_approved IN ('1','0') AND c.comment_author_IP<>'' ORDER BY c.comment_ID DESC LIMIT 400", ARRAY_A ); // phpcs:ignore
	foreach ( (array) $todo as $r ) { $g = mst_geo( $r['ip'] ); update_comment_meta( (int) $r['id'], '_mst_geo', $g[0] . '|' . $g[1] . '|' . $g[2] ); }
	$geo = (array) $wpdb->get_results( "SELECT SUBSTRING_INDEX(meta_value,'|',1) k, COUNT(*) n FROM {$wpdb->commentmeta} WHERE meta_key='_mst_geo' GROUP BY k ORDER BY n DESC LIMIT 15", ARRAY_A ); // phpcs:ignore
	$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} c LEFT JOIN {$wpdb->commentmeta} m ON m.comment_id=c.comment_ID AND m.meta_key='_mst_geo' WHERE m.meta_id IS NULL AND c.comment_approved IN ('1','0') AND c.comment_author_IP<>''" ); // phpcs:ignore
	$city = (array) $wpdb->get_results( "SELECT SUBSTRING_INDEX(meta_value,'|',-1) k, SUBSTRING_INDEX(meta_value,'|',1) c, COUNT(*) n FROM {$wpdb->commentmeta} WHERE meta_key='_mst_geo' AND SUBSTRING_INDEX(meta_value,'|',-1)<>'' GROUP BY meta_value ORDER BY n DESC LIMIT 10", ARRAY_A ); // phpcs:ignore
	$ua = array();
	foreach ( (array) $wpdb->get_results( "SELECT comment_agent a FROM {$wpdb->comments} WHERE comment_approved='1' AND comment_agent<>'' ORDER BY comment_ID DESC LIMIT 1500", ARRAY_A ) as $r ) { $p = mst_parse_ua( (string) $r['a'] ); $ua[ $p[1] ] = ( $ua[ $p[1] ] ?? 0 ) + 1; } // phpcs:ignore
	arsort( $ua );
	return compact( 'by', 'months', 'posts', 'dom', 'auth', 'reg', 'geo', 'left', 'city', 'ua' );
}

/* ------------------------------------------------------------------ */
/* Depuis la naissance du site                                          */
/* ------------------------------------------------------------------ */
function mst_site_birth() {
	global $wpdb;
	$c = array_filter( array(
		$wpdb->get_var( "SELECT MIN(post_date) FROM {$wpdb->posts} WHERE post_status IN ('publish','private') AND post_type IN ('post','page')" ), // phpcs:ignore
		$wpdb->get_var( "SELECT MIN(user_registered) FROM {$wpdb->users} WHERE user_registered > '1971-01-01'" ), // phpcs:ignore
		$wpdb->get_var( "SELECT MIN(comment_date) FROM {$wpdb->comments}" ), // phpcs:ignore
	) );
	return $c ? substr( min( $c ), 0, 10 ) : current_time( 'Y-m-d' );
}

function mst_birth_summary() {
	global $wpdb;
	$year = function ( $sql ) use ( $wpdb ) { $o = array(); foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $r ) { $o[ $r['y'] ] = (int) $r['n']; } return $o; }; // phpcs:ignore
	$posts = $year( "SELECT YEAR(post_date) y, COUNT(*) n FROM {$wpdb->posts} WHERE post_status='publish' AND post_type='post' GROUP BY y" ); // phpcs:ignore
	$pages = $year( "SELECT YEAR(post_date) y, COUNT(*) n FROM {$wpdb->posts} WHERE post_status='publish' AND post_type='page' GROUP BY y" ); // phpcs:ignore
	$com   = $year( "SELECT YEAR(comment_date) y, COUNT(*) n FROM {$wpdb->comments} WHERE comment_approved='1' GROUP BY y" ); // phpcs:ignore
	$usr   = $year( "SELECT YEAR(user_registered) y, COUNT(*) n FROM {$wpdb->users} GROUP BY y" ); // phpcs:ignore
	$med   = $year( "SELECT YEAR(post_date) y, COUNT(*) n FROM {$wpdb->posts} WHERE post_type='attachment' GROUP BY y" ); // phpcs:ignore
	$d = mst_table( 'daily' ); $h = mst_table( 'hits' );
	$vis = array();
	foreach ( (array) $wpdb->get_results( "SELECT y, SUM(v) v, SUM(u) u FROM (SELECT YEAR(d) y, views v, visitors u FROM $d WHERE d NOT IN (SELECT DISTINCT d FROM $h) UNION ALL SELECT YEAR(d) y, SUM(kind='view') v, COUNT(DISTINCT CASE WHEN kind IN ('view','404','search') THEN vh END) u FROM $h WHERE bot=0 GROUP BY d) t GROUP BY y", ARRAY_A ) as $r ) { $vis[ $r['y'] ] = array( (int) $r['v'], (int) $r['u'] ); } // phpcs:ignore
	$years = array_unique( array_merge( array_keys( $posts ), array_keys( $pages ), array_keys( $com ), array_keys( $usr ), array_keys( $vis ), array( gmdate( 'Y', strtotime( mst_site_birth() ) ), current_time( 'Y' ) ) ) );
	sort( $years );
	return compact( 'years', 'posts', 'pages', 'com', 'usr', 'med', 'vis' );
}

function mst_alltime_views() {
	global $wpdb; $d = mst_table( 'daily' ); $h = mst_table( 'hits' );
	$a = (int) $wpdb->get_var( "SELECT SUM(views) FROM $d WHERE d NOT IN (SELECT DISTINCT d FROM $h)" ); // phpcs:ignore
	$b = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $h WHERE bot=0 AND kind='view'" ); // phpcs:ignore
	return $a + $b + (int) mst_opt( 'offset' );
}


/** Membres connectés / visiteurs anonymes (visiteurs par jour) */
function mst_members( $a, $b ) {
	global $wpdb; $h = mst_table( 'hits' );
	return $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT CASE WHEN uid>0 THEN vh END) m, COUNT(DISTINCT CASE WHEN uid=0 THEN vh END) g, SUM(uid>0) mv, SUM(uid=0) gv FROM $h WHERE bot=0 AND kind='view' AND d BETWEEN %s AND %s", $a, $b ), ARRAY_A ); // phpcs:ignore
}

/** Lignes « Libellé|/chemin/ » → array( array( libellé, motif LIKE ) ). « * » en fin de chemin = préfixe. */
function mst_parse_goals( $txt ) {
	global $wpdb; $o = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $txt ) as $l ) {
		if ( false === strpos( $l, '|' ) ) { continue; }
		list( $n, $p ) = array_map( 'trim', explode( '|', $l, 2 ) );
		if ( '' === $n || '' === $p || '/' !== $p[0] ) { continue; }
		$like = ( '*' === substr( $p, -1 ) ) ? $wpdb->esc_like( substr( $p, 0, -1 ) ) . '%' : $wpdb->esc_like( $p );
		$o[] = array( $n, $like );
	}
	return $o;
}

/** Objectifs : vues et visiteurs de chaque page cible */
function mst_goals( $a, $b ) {
	global $wpdb; $h = mst_table( 'hits' ); $o = array();
	foreach ( mst_parse_goals( mst_opt( 'goals' ) ) as $g ) {
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) v, COUNT(DISTINCT vh) u FROM $h WHERE bot=0 AND kind='view' AND d BETWEEN %s AND %s AND path LIKE %s", $a, $b, $g[1] ), ARRAY_A ); // phpcs:ignore
		$o[] = array( $g[0], (int) $r['v'], (int) $r['u'] );
	}
	return $o;
}

/** Entonnoir : visiteurs (par jour) ayant vu l'étape et toutes les précédentes, dans l'ordre, le même jour */
function mst_funnel( $a, $b ) {
	global $wpdb; $h = mst_table( 'hits' ); $steps = mst_parse_goals( mst_opt( 'funnel' ) ); $out = array();
	foreach ( $steps as $i => $s ) {
		$sql = "SELECT COUNT(DISTINCT h0.vh) FROM $h h0"; $args = array();
		for ( $j = 1; $j <= $i; $j++ ) { $sql .= " JOIN $h h$j ON h$j.vh=h" . ( $j - 1 ) . ".vh AND h$j.d=h0.d AND h$j.t>=h" . ( $j - 1 ) . ".t AND h$j.bot=0 AND h$j.kind='view' AND h$j.path LIKE %s"; $args[] = $steps[ $j ][1]; }
		$sql .= " WHERE h0.bot=0 AND h0.kind='view' AND h0.d BETWEEN %s AND %s AND h0.path LIKE %s";
		$args = array_merge( $args, array( $a, $b, $steps[0][1] ) );
		$out[] = array( $s[0], (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) ) ); // phpcs:ignore
	}
	return $out;
}

/** Résumé hebdomadaire par e-mail */
function mst_send_report() {
	$to = mst_opt( 'report_to' ); $to = is_email( $to ) ? $to : get_option( 'admin_email' );
	$a = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) ) - 7 * DAY_IN_SECONDS ); $b = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) ) - DAY_IN_SECONDS );
	$pa = gmdate( 'Y-m-d', strtotime( $a ) - 7 * DAY_IN_SECONDS ); $pb = gmdate( 'Y-m-d', strtotime( $a ) - DAY_IN_SECONDS );
	$t = mst_totals( $a, $b ); $p = mst_totals( $pa, $pb );
	$pct = function ( $n, $o ) { return $o > 0 ? sprintf( ' (%+d %%)', round( ( $n - $o ) * 100 / $o ) ) : ''; };
	$m = "Bilan de la semaine du $a au $b\n\n";
	$m .= 'Pages vues : ' . $t['views'] . $pct( $t['views'], $p['views'] ) . "\nVisiteurs : " . $t['visitors'] . $pct( $t['visitors'], $p['visitors'] ) . "\nInscriptions : " . $t['signup'] . "\nTéléchargements : " . $t['dl'] . "\n\nPages les plus vues :\n";
	foreach ( mst_top_pages( $a, $b, 5 ) as $r ) { $m .= ' - ' . $r['title'] . ' : ' . $r['v'] . "\n"; }
	$m .= "\nPays :\n"; foreach ( mst_group( 'country', $a, $b, 5 ) as $r ) { $m .= ' - ' . mst_country_name( $r['k'] ) . ' : ' . $r['v'] . "\n"; }
	$m .= "\nDétail : " . home_url( '/administration/statistiques/' ) . "\n";
	return wp_mail( $to, '[' . wp_specialchars_decode( get_bloginfo( 'name' ) ) . '] Statistiques de la semaine', $m );
}

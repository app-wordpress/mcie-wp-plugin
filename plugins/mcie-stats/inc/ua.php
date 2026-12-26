<?php
/** Analyse du User-Agent : robot, appareil, navigateur, système. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mst_is_bot( $ua ) {
	if ( '' === $ua ) { return true; }
	return (bool) preg_match( '/bot\b|bot\/|crawl|spider|slurp|bingpreview|facebookexternalhit|embedly|monitor|uptime|zabbix|centreon|nagios|pingdom|statuscake|curl\/|wget|python-requests|httpclient|go-http|headless|lighthouse|libwww|java\/|feedfetcher|feedly|validator|archive\.org|semrush|ahrefs|mj12|dataprovider|petalbot|bytespider|gptbot|claudebot|ccbot|scanner|preview/i', $ua );
}

/** array( appareil, navigateur, système ) */
function mst_parse_ua( $ua ) {
	$os = 'Autre';
	if ( preg_match( '/Windows NT/i', $ua ) ) { $os = 'Windows'; }
	elseif ( preg_match( '/iPhone|iPad|iPod/i', $ua ) ) { $os = 'iOS'; }
	elseif ( preg_match( '/Android/i', $ua ) ) { $os = 'Android'; }
	elseif ( preg_match( '/CrOS/i', $ua ) ) { $os = 'ChromeOS'; }
	elseif ( preg_match( '/Mac OS X|Macintosh/i', $ua ) ) { $os = 'macOS'; }
	elseif ( preg_match( '/Linux|X11/i', $ua ) ) { $os = 'Linux'; }
	$br = 'Autre';
	if ( preg_match( '/Edg(e|A|iOS)?\//', $ua ) ) { $br = 'Edge'; }
	elseif ( preg_match( '/OPR\/|Opera/', $ua ) ) { $br = 'Opera'; }
	elseif ( preg_match( '/SamsungBrowser/', $ua ) ) { $br = 'Samsung Internet'; }
	elseif ( preg_match( '/Firefox|FxiOS/', $ua ) ) { $br = 'Firefox'; }
	elseif ( preg_match( '/Chrome|CriOS|Chromium/', $ua ) ) { $br = 'Chrome'; }
	elseif ( preg_match( '/Safari/', $ua ) ) { $br = 'Safari'; }
	elseif ( preg_match( '/MSIE|Trident/', $ua ) ) { $br = 'Internet Explorer'; }
	$dev = 'desktop';
	if ( preg_match( '/iPad|Tablet|PlayBook|Silk/i', $ua ) || ( preg_match( '/Android/i', $ua ) && ! preg_match( '/Mobile/i', $ua ) ) ) { $dev = 'tablette'; }
	elseif ( preg_match( '/Mobi|iPhone|iPod|Android/i', $ua ) ) { $dev = 'mobile'; }
	return array( $dev, $br, $os );
}

/** array( type, nom ) : direct, recherche, social, site, interne, campagne */
function mst_classify_ref( $ref, $utm = '' ) {
	$home = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( '' !== $utm ) { return array( 'campagne', mb_substr( $utm, 0, 60 ) ); }
	if ( '' === $ref ) { return array( 'direct', '' ); }
	$h = strtolower( (string) wp_parse_url( $ref, PHP_URL_HOST ) );
	if ( '' === $h ) { return array( 'direct', '' ); }
	$h = preg_replace( '/^www\./', '', $h );
	if ( $home && ( $h === preg_replace( '/^www\./', '', strtolower( $home ) ) ) ) { return array( 'interne', '' ); }
	$se = array( 'google' => 'Google', 'bing.' => 'Bing', 'duckduckgo' => 'DuckDuckGo', 'qwant' => 'Qwant', 'ecosia' => 'Ecosia', 'yahoo.' => 'Yahoo', 'brave.' => 'Brave', 'startpage' => 'Startpage', 'yandex' => 'Yandex', 'baidu' => 'Baidu', 'lilo.' => 'Lilo' );
	foreach ( $se as $k => $n ) { if ( false !== strpos( $h, $k ) ) { return array( 'recherche', $n ); } }
	$so = array( 'facebook' => 'Facebook', 'fb.com' => 'Facebook', 'instagram' => 'Instagram', 'twitter' => 'X (Twitter)', 't.co' => 'X (Twitter)', 'x.com' => 'X (Twitter)', 'linkedin' => 'LinkedIn', 'lnkd.in' => 'LinkedIn', 'youtube' => 'YouTube', 'youtu.be' => 'YouTube', 'reddit' => 'Reddit', 'tiktok' => 'TikTok', 'whatsapp' => 'WhatsApp', 'pinterest' => 'Pinterest', 'discord' => 'Discord', 'mastodon' => 'Mastodon' );
	foreach ( $so as $k => $n ) { if ( false !== strpos( $h, $k ) ) { return array( 'social', $n ); } }
	return array( 'site', mb_substr( $h, 0, 100 ) );
}

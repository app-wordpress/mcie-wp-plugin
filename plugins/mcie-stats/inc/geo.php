<?php
/** Géolocalisation : lecteur MMDB (MaxMind GeoLite2 / DB-IP Lite) sans bibliothèque externe, noms de pays, drapeaux. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mst_ip_private( $ip ) {
	return ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
}

/** Adresse IP du visiteur ; les en-têtes d'un relais ne sont lus que si la connexion vient d'une adresse privée (reverse proxy). */
function mst_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) $_SERVER['REMOTE_ADDR'] ) : '';
	if ( $ip && mst_ip_private( $ip ) && mst_opt( 'proxy' ) ) {
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ) as $h ) {
			if ( empty( $_SERVER[ $h ] ) ) { continue; }
			foreach ( explode( ',', (string) $_SERVER[ $h ] ) as $c ) {
				$c = trim( $c );
				if ( filter_var( $c, FILTER_VALIDATE_IP ) && ! mst_ip_private( $c ) ) { return $c; }
			}
		}
	}
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
}

function mst_geo_dir() {
	$u = wp_upload_dir( null, false );
	return trailingslashit( $u['basedir'] ) . 'mcie-stats/';
}

/** Chemin de la base MMDB utilisée ('' si aucune) */
function mst_geo_file() {
	$d = mst_geo_dir();
	foreach ( array( 'geo-city.mmdb', 'geo-country.mmdb' ) as $f ) { if ( is_readable( $d . $f ) ) { return $d . $f; } }
	$g = glob( $d . '*.mmdb' );
	return $g ? $g[0] : '';
}

class MST_Mmdb {
	private $fh; private $meta; private $nodes; private $rec; private $tree; private $dstart; private $v4start = null; private $size;
	public function __construct( $file ) {
		$this->fh = fopen( $file, 'rb' ); // phpcs:ignore
		if ( ! $this->fh ) { throw new Exception( 'open' ); }
		fseek( $this->fh, 0, SEEK_END ); $this->size = ftell( $this->fh );
		$n = min( $this->size, 131072 ); fseek( $this->fh, -$n, SEEK_END ); $tail = fread( $this->fh, $n );
		$p = strrpos( $tail, "\xAB\xCD\xEFMaxMind.com" );
		if ( false === $p ) { throw new Exception( 'meta' ); }
		$this->meta = $this->decode_buf( $tail, $p + 14 );
		$this->nodes = (int) $this->meta['node_count']; $this->rec = (int) $this->meta['record_size'];
		$this->tree = (int) ( $this->nodes * $this->rec / 4 ); $this->dstart = $this->tree + 16;
	}
	public function __destruct() { if ( $this->fh ) { fclose( $this->fh ); } } // phpcs:ignore
	public function meta() { return $this->meta; }

	private function read( $off, $len ) { fseek( $this->fh, $off ); return (string) fread( $this->fh, $len ); }
	private function node( $n, $bit ) {
		$bs = (int) ( $this->rec / 4 ); $b = $this->read( $n * $bs, $bs );
		if ( strlen( $b ) < $bs ) { return $this->nodes; }
		$o = array_values( unpack( 'C*', $b ) );
		if ( 24 === $this->rec ) { return $bit ? ( ( $o[3] << 16 ) | ( $o[4] << 8 ) | $o[5] ) : ( ( $o[0] << 16 ) | ( $o[1] << 8 ) | $o[2] ); }
		if ( 28 === $this->rec ) { return $bit ? ( ( ( $o[3] & 15 ) << 24 ) | ( $o[4] << 16 ) | ( $o[5] << 8 ) | $o[6] ) : ( ( ( $o[3] & 0xF0 ) << 20 ) | ( $o[0] << 16 ) | ( $o[1] << 8 ) | $o[2] ); }
		return $bit ? ( ( $o[4] << 24 ) | ( $o[5] << 16 ) | ( $o[6] << 8 ) | $o[7] ) : ( ( $o[0] << 24 ) | ( $o[1] << 16 ) | ( $o[2] << 8 ) | $o[3] );
	}
	/** Enregistrement associé à une adresse IP (tableau) ou null */
	public function get( $ip ) {
		$bin = @inet_pton( $ip ); // phpcs:ignore
		if ( false === $bin ) { return null; }
		$v6 = 16 === strlen( $bin ); $ipv = (int) $this->meta['ip_version'];
		if ( $v6 && 4 === $ipv ) { return null; }
		$bits = $v6 ? 128 : 32; $node = 0;
		if ( ! $v6 && 6 === $ipv ) {
			if ( null === $this->v4start ) { $n = 0; for ( $i = 0; $i < 96 && $n < $this->nodes; $i++ ) { $n = $this->node( $n, 0 ); } $this->v4start = $n; }
			$node = $this->v4start;
		}
		for ( $i = 0; $i < $bits && $node < $this->nodes; $i++ ) {
			$bit = ( ord( $bin[ $i >> 3 ] ) >> ( 7 - ( $i & 7 ) ) ) & 1;
			$node = $this->node( $node, $bit );
		}
		if ( $node === $this->nodes ) { return null; }
		if ( $node < $this->nodes ) { return null; }
		$off = $node - $this->nodes + $this->tree;
		$buf = $this->read( $off, 4096 );
		$r = $this->decode_data( $buf, 0, $off );
		return is_array( $r ) ? $r : null;
	}

	/* --- décodeur de la section de données --- */
	private function decode_buf( $buf, $o ) { $x = $this->dec( $buf, $o, 0, false ); return $x[0]; }
	private function decode_data( $buf, $o, $abs ) {
		$x = $this->dec( $buf, $o, $abs, true ); return $x[0];
	}
	/** Décode une valeur ; $data : les pointeurs sont relatifs à la section de données (relus dans le fichier) */
	private function dec( $buf, $o, $abs, $data ) {
		$c = ord( $buf[ $o ] ); $o++; $t = $c >> 5;
		if ( 1 === $t ) {
			$ss = ( $c >> 3 ) & 3; $v = $c & 7;
			if ( 0 === $ss ) { $p = ( $v << 8 ) | ord( $buf[ $o ] ); $o += 1; }
			elseif ( 1 === $ss ) { $p = ( ( $v << 16 ) | ( ord( $buf[ $o ] ) << 8 ) | ord( $buf[ $o + 1 ] ) ) + 2048; $o += 2; }
			elseif ( 2 === $ss ) { $p = ( ( $v << 24 ) | ( ord( $buf[ $o ] ) << 16 ) | ( ord( $buf[ $o + 1 ] ) << 8 ) | ord( $buf[ $o + 2 ] ) ) + 526336; $o += 3; }
			else { $p = ( ord( $buf[ $o ] ) << 24 ) | ( ord( $buf[ $o + 1 ] ) << 16 ) | ( ord( $buf[ $o + 2 ] ) << 8 ) | ord( $buf[ $o + 3 ] ); $o += 4; }
			$b2 = $this->read( $this->dstart + $p, 4096 );
			$x = $this->dec( $b2, 0, $this->dstart + $p, true );
			return array( $x[0], $o );
		}
		if ( 0 === $t ) { $t = 7 + ord( $buf[ $o ] ); $o++; }
		$s = $c & 31;
		if ( $s >= 29 ) {
			if ( 29 === $s ) { $s = 29 + ord( $buf[ $o ] ); $o += 1; }
			elseif ( 30 === $s ) { $s = 285 + ( ord( $buf[ $o ] ) << 8 ) + ord( $buf[ $o + 1 ] ); $o += 2; }
			else { $s = 65821 + ( ord( $buf[ $o ] ) << 16 ) + ( ord( $buf[ $o + 1 ] ) << 8 ) + ord( $buf[ $o + 2 ] ); $o += 3; }
		}
		switch ( $t ) {
			case 2: return array( substr( $buf, $o, $s ), $o + $s );
			case 3: $d = unpack( 'E', substr( $buf, $o, 8 ) ); return array( $d[1], $o + 8 );
			case 15: $d = unpack( 'G', substr( $buf, $o, 4 ) ); return array( $d[1], $o + 4 );
			case 4: return array( substr( $buf, $o, $s ), $o + $s );
			case 5: case 6: case 9: case 10: $v = 0; for ( $i = 0; $i < $s; $i++ ) { $v = ( $v << 8 ) | ord( $buf[ $o + $i ] ); } return array( $v, $o + $s );
			case 8: $v = 0; for ( $i = 0; $i < $s; $i++ ) { $v = ( $v << 8 ) | ord( $buf[ $o + $i ] ); } if ( 4 === $s && $v >= 2147483648 ) { $v -= 4294967296; } return array( $v, $o + $s );
			case 14: return array( (bool) $s, $o );
			case 7:
				$m = array();
				for ( $i = 0; $i < $s; $i++ ) {
					$k = $this->dec( $buf, $o, $abs, $data ); $o = $k[1];
					$v = $this->dec( $buf, $o, $abs, $data ); $o = $v[1];
					$m[ (string) $k[0] ] = $v[0];
				}
				return array( $m, $o );
			case 11:
				$a = array();
				for ( $i = 0; $i < $s; $i++ ) { $v = $this->dec( $buf, $o, $abs, $data ); $o = $v[1]; $a[] = $v[0]; }
				return array( $a, $o );
		}
		return array( null, $o + $s );
	}
}

/** Pays, région, ville d'une adresse IP : array( code pays, région, ville ). 'LAN' = réseau local, '' = inconnu. */
function mst_geo( $ip, $hdr_country = '' ) {
	if ( '' === $ip ) { return array( '', '', '' ); }
	if ( mst_ip_private( $ip ) ) { return array( 'LAN', '', '' ); }
	static $db = false;
	if ( false === $db ) {
		$db = null; $f = mst_geo_file();
		if ( $f ) { try { $db = new MST_Mmdb( $f ); } catch ( Exception $e ) { $db = null; } }
	}
	if ( $db ) {
		try { $r = $db->get( $ip ); } catch ( Exception $e ) { $r = null; }
		if ( is_array( $r ) ) {
			$cc = isset( $r['country']['iso_code'] ) ? strtoupper( (string) $r['country']['iso_code'] ) : ( isset( $r['registered_country']['iso_code'] ) ? strtoupper( (string) $r['registered_country']['iso_code'] ) : '' );
			$nm = function ( $x ) { if ( ! is_array( $x ) || empty( $x['names'] ) ) { return ''; } $n = $x['names']; return (string) ( $n['fr'] ?? $n['en'] ?? reset( $n ) ); };
			$reg = ! empty( $r['subdivisions'][0] ) ? $nm( $r['subdivisions'][0] ) : '';
			$city = ! empty( $r['city'] ) ? $nm( $r['city'] ) : '';
			if ( $cc ) { return array( $cc, mb_substr( $reg, 0, 80 ), mb_substr( $city, 0, 80 ) ); }
		}
	}
	$hc = strtoupper( (string) $hdr_country );
	if ( preg_match( '/^[A-Z]{2}$/', $hc ) && ! in_array( $hc, array( 'XX', 'T1' ), true ) ) { return array( $hc, '', '' ); }
	return array( '', '', '' );
}

function mst_country_name( $cc ) {
	if ( 'LAN' === $cc ) { return __( 'Réseau local', 'mcie-stats' ); }
	if ( ! preg_match( '/^[A-Z]{2}$/', (string) $cc ) ) { return __( 'Inconnu', 'mcie-stats' ); }
	if ( class_exists( 'Locale' ) ) { $n = Locale::getDisplayRegion( '-' . $cc, 'fr' ); if ( $n && $n !== $cc ) { return $n; } }
	static $t = array( 'FR' => 'France', 'BE' => 'Belgique', 'CH' => 'Suisse', 'LU' => 'Luxembourg', 'DE' => 'Allemagne', 'ES' => 'Espagne', 'IT' => 'Italie', 'PT' => 'Portugal', 'GB' => 'Royaume-Uni', 'IE' => 'Irlande', 'NL' => 'Pays-Bas', 'US' => 'États-Unis', 'CA' => 'Canada', 'MA' => 'Maroc', 'DZ' => 'Algérie', 'TN' => 'Tunisie', 'SN' => 'Sénégal', 'CI' => 'Côte d\'Ivoire', 'CM' => 'Cameroun', 'RE' => 'La Réunion', 'MQ' => 'Martinique', 'GP' => 'Guadeloupe', 'GF' => 'Guyane', 'NC' => 'Nouvelle-Calédonie', 'PF' => 'Polynésie française', 'CN' => 'Chine', 'JP' => 'Japon', 'IN' => 'Inde', 'BR' => 'Brésil', 'RU' => 'Russie', 'SG' => 'Singapour', 'AU' => 'Australie' );
	return $t[ $cc ] ?? $cc;
}

function mst_flag( $cc ) {
	if ( ! preg_match( '/^[A-Z]{2}$/', (string) $cc ) ) { return 'LAN' === $cc ? '🖧' : '🌐'; }
	return '&#' . ( 127462 + ord( $cc[0] ) - 65 ) . ';&#' . ( 127462 + ord( $cc[1] ) - 65 ) . ';';
}

/** Télécharge la base gratuite DB-IP Lite (licence CC BY 4.0). $type : 'country' ou 'city'. true ou message d'erreur. */
function mst_geo_download( $type ) {
	if ( ! in_array( $type, array( 'country', 'city' ), true ) ) { return 'Type inconnu.'; }
	require_once ABSPATH . 'wp-admin/includes/file.php';
	@set_time_limit( 300 ); // phpcs:ignore
	$dir = mst_geo_dir();
	if ( ! wp_mkdir_p( $dir ) ) { return 'Dossier d\'écriture inaccessible.'; }
	@file_put_contents( $dir . '.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
	@file_put_contents( $dir . 'index.php', "<?php // silence\n" ); // phpcs:ignore
	$err = 'Téléchargement impossible.';
	foreach ( array( gmdate( 'Y-m' ), gmdate( 'Y-m', strtotime( '-1 month' ) ), gmdate( 'Y-m', strtotime( '-2 month' ) ) ) as $ym ) {
		$url = 'https://download.db-ip.com/free/dbip-' . $type . '-lite-' . $ym . '.mmdb.gz';
		$tmp = wp_tempnam( $url );
		$r = wp_remote_get( $url, array( 'timeout' => 280, 'stream' => true, 'filename' => $tmp ) );
		if ( is_wp_error( $r ) ) { $err = $r->get_error_message(); @unlink( $tmp ); continue; } // phpcs:ignore
		if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) ) { $err = 'Réponse ' . (int) wp_remote_retrieve_response_code( $r ) . ' pour ' . $ym; @unlink( $tmp ); continue; } // phpcs:ignore
		$dest = $dir . 'geo-' . $type . '.mmdb'; $part = $dest . '.part';
		$in = gzopen( $tmp, 'rb' ); $out = fopen( $part, 'wb' ); // phpcs:ignore
		if ( ! $in || ! $out ) { @unlink( $tmp ); return 'Décompression impossible.'; } // phpcs:ignore
		while ( ! gzeof( $in ) ) { fwrite( $out, gzread( $in, 1048576 ) ); } // phpcs:ignore
		gzclose( $in ); fclose( $out ); @unlink( $tmp ); // phpcs:ignore
		try { new MST_Mmdb( $part ); } catch ( Exception $e ) { @unlink( $part ); return 'Fichier téléchargé invalide.'; } // phpcs:ignore
		@rename( $part, $dest ); // phpcs:ignore
		if ( 'city' === $type ) { @unlink( $dir . 'geo-country.mmdb' ); } // phpcs:ignore
		update_option( 'mst_geo_info', array( 'type' => $type, 'ym' => $ym, 'at' => time() ), false );
		return true;
	}
	return $err;
}

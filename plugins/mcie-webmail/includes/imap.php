<?php
if ( ! defined( 'ABSPATH' ) && ! defined( 'MWM_TEST' ) ) { exit; }

/** Client IMAP minimal en PHP pur (aucune extension imap requise) */
class MWM_Imap {
	private $fp;
	private $n = 0;
	public $caps = array();
	public $error = '';
	public $selected = '';

	public function connect( $host, $port, $enc, $verify = true ) {
		$ctx = stream_context_create( array( 'ssl' => array( 'verify_peer' => (bool) $verify, 'verify_peer_name' => (bool) $verify, 'allow_self_signed' => ! $verify, 'peer_name' => $host ) ) );
		$this->fp = @stream_socket_client( ( 'ssl' === $enc ? 'ssl://' : 'tcp://' ) . $host . ':' . (int) $port, $en, $es, 10, STREAM_CLIENT_CONNECT, $ctx );
		if ( ! $this->fp ) { $this->error = 'Connexion IMAP impossible à ' . $host . ':' . $port . ' (' . $es . ')'; return false; }
		stream_set_timeout( $this->fp, 25 );
		$g = $this->readline();
		if ( false === $g || 0 !== strpos( $g, '* OK' ) ) { $this->error = 'Réponse IMAP inattendue : ' . trim( (string) $g ); return false; }
		if ( 'tls' === $enc ) {
			$r = $this->cmd( array( 'STARTTLS' ) );
			if ( ! $r['ok'] || ! @stream_socket_enable_crypto( $this->fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT ) ) { $this->error = 'STARTTLS refusé ou échoué.'; return false; }
		}
		$this->capability();
		return true;
	}
	public function capability() {
		$r = $this->cmd( array( 'CAPABILITY' ) );
		$this->caps = array();
		foreach ( $r['un'] as $u ) { if ( preg_match( '/^\* CAPABILITY (.*)$/i', $u['text'], $m ) ) { $this->caps = array_map( 'strtoupper', preg_split( '/\s+/', trim( $m[1] ) ) ); } }
	}
	public function has( $c ) { return in_array( strtoupper( $c ), $this->caps, true ); }

	public $server_msg = '';
	public function login( $user, $pass ) {
		$r = $this->cmd( array( 'LOGIN ' . $this->q( $user ) . ' ' . $this->q( $pass ) ) );
		if ( ! $r['ok'] ) { $this->error = 'Identifiants refusés par le serveur IMAP.'; $this->server_msg = trim( preg_replace( '/^a\d+\s+(NO|BAD)\s*/i', '', (string) ( $r['status'] ?? '' ) ) ); return false; }
		$this->capability();
		return true;
	}
	/** Authentification XOAUTH2 (Google, Microsoft) avec un jeton d'accès */
	public function login_xoauth2( $user, $token ) {
		if ( ! $this->fp ) { return false; }
		$tag = 'a' . ( ++$this->n );
		fwrite( $this->fp, $tag . ' AUTHENTICATE XOAUTH2 ' . base64_encode( 'user=' . $user . "\x01auth=Bearer " . $token . "\x01\x01" ) . "\r\n" );
		while ( true ) {
			$l = $this->readline();
			if ( false === $l ) { $this->error = 'Connexion interrompue.'; return false; }
			if ( '+' === substr( $l, 0, 1 ) ) { fwrite( $this->fp, "\r\n" ); continue; } // le serveur détaille l'erreur puis attend une ligne vide
			if ( 0 === strpos( $l, $tag . ' ' ) ) {
				$rest = trim( substr( $l, strlen( $tag ) + 1 ) );
				if ( 0 === stripos( $rest, 'OK' ) ) { $this->capability(); return true; }
				$this->error = 'Jeton refusé par le serveur IMAP.'; $this->server_msg = trim( preg_replace( '/^(NO|BAD)\s*/i', '', $rest ) ); return false;
			}
		}
	}
	public function logout() { if ( $this->fp ) { @fwrite( $this->fp, 'a' . ( ++$this->n ) . " LOGOUT\r\n" ); @fclose( $this->fp ); $this->fp = null; } }

	/* ------------------------- bas niveau ------------------------- */
	public function q( $s ) { return '"' . addcslashes( (string) $s, "\\\"" ) . '"'; }
	private function readline() {
		$l = fgets( $this->fp, 1048576 );
		return false === $l ? false : $l;
	}
	private function readn( $len ) {
		$buf = '';
		while ( strlen( $buf ) < $len ) {
			$c = fread( $this->fp, min( 65536, $len - strlen( $buf ) ) );
			if ( false === $c || '' === $c ) { if ( feof( $this->fp ) ) { break; } continue; }
			$buf .= $c;
		}
		return $buf;
	}
	/** $parts : chaînes ou array('lit'=>données) (littéral synchronisé) */
	public function cmd( $parts ) {
		if ( ! $this->fp ) { return array( 'ok' => false, 'status' => 'non connecté', 'un' => array() ); }
		$tag = 'a' . ( ++$this->n );
		$out = $tag . ' ';
		foreach ( $parts as $i => $p ) {
			if ( is_array( $p ) ) {
				$out .= '{' . strlen( $p['lit'] ) . "}\r\n";
				fwrite( $this->fp, $out );
				$l = $this->readline();
				if ( false === $l || '+' !== substr( $l, 0, 1 ) ) { return array( 'ok' => false, 'status' => trim( (string) $l ), 'un' => array() ); }
				fwrite( $this->fp, $p['lit'] );
				$out = '';
			} else { $out .= $p; }
		}
		fwrite( $this->fp, $out . "\r\n" );
		$un = array();
		while ( true ) {
			$l = $this->readline();
			if ( false === $l ) { return array( 'ok' => false, 'status' => 'connexion interrompue', 'un' => $un ); }
			$text = ''; $lits = array();
			while ( preg_match( '/\{(\d+)\}\r?\n$/', $l, $m ) ) {
				$text .= substr( $l, 0, -strlen( $m[0] ) ) . "\x00L" . count( $lits ) . "\x00";
				$lits[] = $this->readn( (int) $m[1] );
				$l = $this->readline();
				if ( false === $l ) { break; }
			}
			$text .= false === $l ? '' : rtrim( $l, "\r\n" );
			if ( 0 === strpos( $text, $tag . ' ' ) ) {
				$st = substr( $text, strlen( $tag ) + 1 );
				return array( 'ok' => 0 === stripos( $st, 'OK' ), 'status' => $st, 'un' => $un );
			}
			$un[] = array( 'text' => $text, 'lits' => $lits );
		}
	}

	/* --------------------- analyse des réponses --------------------- */
	/** Analyse une valeur IMAP (atome, chaîne, littéral, liste) à partir de $s à la position $i */
	public function parse( $s, &$i, $lits ) {
		$n = strlen( $s );
		while ( $i < $n && ' ' === $s[ $i ] ) { $i++; }
		if ( $i >= $n ) { return null; }
		$c = $s[ $i ];
		if ( '(' === $c ) {
			$i++; $list = array();
			while ( $i < $n ) {
				while ( $i < $n && ' ' === $s[ $i ] ) { $i++; }
				if ( $i < $n && ')' === $s[ $i ] ) { $i++; return $list; }
				$list[] = $this->parse( $s, $i, $lits );
			}
			return $list;
		}
		if ( '"' === $c ) {
			$i++; $v = '';
			while ( $i < $n && '"' !== $s[ $i ] ) { if ( '\\' === $s[ $i ] && $i + 1 < $n ) { $i++; } $v .= $s[ $i ]; $i++; }
			$i++;
			return $v;
		}
		if ( "\x00" === $c && preg_match( '/\G\x00L(\d+)\x00/', $s, $m, 0, $i ) ) { $i += strlen( $m[0] ); return $lits[ (int) $m[1] ] ?? ''; }
		$v = '';
		while ( $i < $n && ' ' !== $s[ $i ] && ')' !== $s[ $i ] && '(' !== $s[ $i ] ) {
			if ( '[' === $s[ $i ] ) { /* BODY[HEADER.FIELDS (A B)] : crochets pris en bloc */
				$e = strpos( $s, ']', $i );
				if ( false === $e ) { $e = $n - 1; }
				$v .= substr( $s, $i, $e - $i + 1 ); $i = $e + 1;
				if ( $i < $n && '<' === $s[ $i ] ) { $e = strpos( $s, '>', $i ); $v .= substr( $s, $i, $e - $i + 1 ); $i = $e + 1; }
				continue;
			}
			$v .= $s[ $i ]; $i++;
		}
		return 'NIL' === strtoupper( $v ) ? null : $v;
	}

	/* --------------------------- dossiers --------------------------- */
	public function folders() {
		$r = $this->cmd( array( 'LIST "" "*"' ) );
		$out = array();
		foreach ( $r['un'] as $u ) {
			if ( 0 !== stripos( $u['text'], '* LIST' ) ) { continue; }
			$i = 7; $fl = $this->parse( $u['text'], $i, $u['lits'] ); $dl = $this->parse( $u['text'], $i, $u['lits'] ); $nm = $this->parse( $u['text'], $i, $u['lits'] );
			if ( ! is_array( $fl ) || null === $nm ) { continue; }
			$fl = array_map( 'strtolower', $fl );
			if ( in_array( '\\noselect', $fl, true ) ) { continue; }
			$role = '';
			foreach ( array( 'sent' => '\\sent', 'drafts' => '\\drafts', 'trash' => '\\trash', 'junk' => '\\junk', 'archive' => '\\archive' ) as $k => $f ) { if ( in_array( $f, $fl, true ) ) { $role = $k; } }
			$name = mb_convert_encoding( (string) $nm, 'UTF-8', 'UTF7-IMAP' );
			if ( '' === $role ) {
				if ( 0 === strcasecmp( $nm, 'INBOX' ) ) { $role = 'inbox'; }
				else {
					$low = strtolower( $name );
					$map = array( 'sent' => array( 'sent', 'envoy', 'sent items', 'éléments envoyés' ), 'drafts' => array( 'drafts', 'brouillon' ), 'trash' => array( 'trash', 'corbeille', 'deleted items' ), 'junk' => array( 'junk', 'spam', 'indésirable', 'courrier indésirable' ), 'archive' => array( 'archive', 'archives' ) );
					foreach ( $map as $k => $names ) { foreach ( $names as $x ) { if ( $low === $x || ( 'sent' === $k && false !== strpos( $low, 'envoy' ) ) ) { $role = $k; } } }
				}
			}
			$out[] = array( 'name' => $name, 'raw' => (string) $nm, 'delim' => (string) $dl, 'role' => $role );
		}
		return $out;
	}
	public function status( $mbox_raw ) {
		$r = $this->cmd( array( 'STATUS ' . $this->q( $mbox_raw ) . ' (MESSAGES UNSEEN)' ) );
		foreach ( $r['un'] as $u ) {
			if ( preg_match( '/MESSAGES (\d+)/i', $u['text'], $a ) && preg_match( '/UNSEEN (\d+)/i', $u['text'], $b ) ) { return array( 'total' => (int) $a[1], 'unseen' => (int) $b[1] ); }
		}
		return array( 'total' => 0, 'unseen' => 0 );
	}
	public function select( $name_utf8, $readonly = false ) {
		$raw = mb_convert_encoding( $name_utf8, 'UTF7-IMAP', 'UTF-8' );
		$r = $this->cmd( array( ( $readonly ? 'EXAMINE ' : 'SELECT ' ) . $this->q( $raw ) ) );
		if ( ! $r['ok'] ) { $this->error = 'Dossier introuvable : ' . $name_utf8; return false; }
		$this->selected = $name_utf8;
		return true;
	}
	public function create( $n ) { $r = $this->cmd( array( 'CREATE ' . $this->q( mb_convert_encoding( $n, 'UTF7-IMAP', 'UTF-8' ) ) ) ); if ( $r['ok'] ) { $this->cmd( array( 'SUBSCRIBE ' . $this->q( mb_convert_encoding( $n, 'UTF7-IMAP', 'UTF-8' ) ) ) ); } return $r['ok']; }
	public function rename( $a, $b ) { return $this->cmd( array( 'RENAME ' . $this->q( mb_convert_encoding( $a, 'UTF7-IMAP', 'UTF-8' ) ) . ' ' . $this->q( mb_convert_encoding( $b, 'UTF7-IMAP', 'UTF-8' ) ) ) )['ok']; }
	public function delete_folder( $n ) { return $this->cmd( array( 'DELETE ' . $this->q( mb_convert_encoding( $n, 'UTF7-IMAP', 'UTF-8' ) ) ) )['ok']; }

	/* ---------------------------- messages ---------------------------- */
	/** UID triés (plus récents d'abord) ; $crit : critères de recherche IMAP sous forme de parties de commande */
	public function uids( $crit = array( 'ALL' ) ) {
		$sort = $this->has( 'SORT' );
		$parts = $sort ? array_merge( array( 'UID SORT (REVERSE DATE) UTF-8 ' ), $crit ) : array_merge( array( 'UID SEARCH CHARSET UTF-8 ' ), $crit );
		$r = $this->cmd( $parts );
		$ids = array();
		foreach ( $r['un'] as $u ) { if ( preg_match( '/^\* (?:SORT|SEARCH)\s*(.*)$/i', $u['text'], $m ) ) { $ids = array_merge( $ids, array_map( 'intval', array_filter( preg_split( '/\s+/', trim( $m[1] ) ) ) ) ); } }
		if ( ! $sort ) { rsort( $ids ); }
		return $ids;
	}
	/** En-têtes + drapeaux d'une liste d'UID, dans l'ordre demandé */
	public function headers( $uids ) {
		if ( ! $uids ) { return array(); }
		$r = $this->cmd( array( 'UID FETCH ' . implode( ',', $uids ) . ' (UID FLAGS RFC822.SIZE BODY.PEEK[HEADER.FIELDS (FROM TO CC SUBJECT DATE CONTENT-TYPE MESSAGE-ID)])' ) );
		$by = array();
		foreach ( $r['un'] as $u ) {
			if ( ! preg_match( '/^\* \d+ FETCH /i', $u['text'], $m ) ) { continue; }
			$i = strlen( $m[0] );
			$l = $this->parse( $u['text'], $i, $u['lits'] );
			if ( ! is_array( $l ) ) { continue; }
			$row = array( 'uid' => 0, 'flags' => array(), 'size' => 0, 'hdr' => '' );
			for ( $k = 0; $k + 1 < count( $l ); $k += 2 ) {
				$key = strtoupper( (string) $l[ $k ] );
				if ( 'UID' === $key ) { $row['uid'] = (int) $l[ $k + 1 ]; }
				elseif ( 'FLAGS' === $key ) { $row['flags'] = array_map( 'strtolower', (array) $l[ $k + 1 ] ); }
				elseif ( 'RFC822.SIZE' === $key ) { $row['size'] = (int) $l[ $k + 1 ]; }
				elseif ( 0 === strpos( $key, 'BODY[' ) ) { $row['hdr'] = (string) $l[ $k + 1 ]; }
			}
			if ( $row['uid'] ) { $by[ $row['uid'] ] = $row; }
		}
		$out = array();
		foreach ( $uids as $id ) { if ( isset( $by[ $id ] ) ) { $out[] = $by[ $id ]; } }
		return $out;
	}
	/** Message complet (source brute) et drapeaux */
	public function fetch_raw( $uid ) {
		$r = $this->cmd( array( 'UID FETCH ' . (int) $uid . ' (UID FLAGS BODY.PEEK[])' ) );
		foreach ( $r['un'] as $u ) {
			if ( ! preg_match( '/^\* \d+ FETCH /i', $u['text'], $m ) ) { continue; }
			$i = strlen( $m[0] );
			$l = $this->parse( $u['text'], $i, $u['lits'] );
			if ( ! is_array( $l ) ) { continue; }
			$raw = ''; $flags = array();
			for ( $k = 0; $k + 1 < count( $l ); $k += 2 ) {
				$key = strtoupper( (string) $l[ $k ] );
				if ( 'FLAGS' === $key ) { $flags = array_map( 'strtolower', (array) $l[ $k + 1 ] ); }
				elseif ( 0 === strpos( $key, 'BODY[' ) ) { $raw = (string) $l[ $k + 1 ]; }
			}
			return array( 'raw' => $raw, 'flags' => $flags );
		}
		return null;
	}
	public function store( $uids, $flag, $add = true ) {
		if ( ! $uids ) { return true; }
		return $this->cmd( array( 'UID STORE ' . implode( ',', array_map( 'intval', $uids ) ) . ' ' . ( $add ? '+' : '-' ) . 'FLAGS.SILENT (' . $flag . ')' ) )['ok'];
	}
	public function copy( $uids, $target ) {
		return $this->cmd( array( 'UID COPY ' . implode( ',', array_map( 'intval', $uids ) ) . ' ' . $this->q( mb_convert_encoding( $target, 'UTF7-IMAP', 'UTF-8' ) ) ) )['ok'];
	}
	public function move( $uids, $target ) {
		$set = implode( ',', array_map( 'intval', $uids ) );
		if ( $this->has( 'MOVE' ) ) { return $this->cmd( array( 'UID MOVE ' . $set . ' ' . $this->q( mb_convert_encoding( $target, 'UTF7-IMAP', 'UTF-8' ) ) ) )['ok']; }
		if ( ! $this->copy( $uids, $target ) ) { return false; }
		$this->store( $uids, '\\Deleted', true );
		$this->expunge( $uids );
		return true;
	}
	public function expunge( $uids = null ) {
		if ( $uids && $this->has( 'UIDPLUS' ) ) { return $this->cmd( array( 'UID EXPUNGE ' . implode( ',', array_map( 'intval', $uids ) ) ) )['ok']; }
		return $this->cmd( array( 'EXPUNGE' ) )['ok'];
	}
	public function append( $folder, $raw, $flags = '' ) {
		$r = $this->cmd( array( 'APPEND ' . $this->q( mb_convert_encoding( $folder, 'UTF7-IMAP', 'UTF-8' ) ) . ( '' !== $flags ? ' (' . $flags . ')' : '' ) . ' ', array( 'lit' => $raw ) ) );
		return $r['ok'];
	}
	public function quota() {
		if ( ! $this->has( 'QUOTA' ) ) { return null; }
		$r = $this->cmd( array( 'GETQUOTAROOT INBOX' ) );
		foreach ( $r['un'] as $u ) {
			if ( preg_match( '/^\* QUOTA .*STORAGE (\d+) (\d+)/i', $u['text'], $m ) ) { return array( 'used_kb' => (int) $m[1], 'limit_kb' => (int) $m[2] ); }
		}
		return null;
	}
}

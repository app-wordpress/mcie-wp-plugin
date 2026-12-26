<?php
if ( ! defined( 'ABSPATH' ) && ! defined( 'MWM_TEST' ) ) { exit; }

function mwm_hdr_decode( $s ) {
	$s = (string) $s;
	if ( false === strpos( $s, '=?' ) ) { return trim( $s ); }
	$d = @iconv_mime_decode( $s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8' );
	return false === $d ? trim( $s ) : trim( $d );
}
function mwm_to_utf8( $s, $cs ) {
	$cs = strtolower( trim( (string) $cs, " \"'" ) );
	if ( '' === $cs || 'utf-8' === $cs || 'utf8' === $cs || 'us-ascii' === $cs ) { return mb_check_encoding( $s, 'UTF-8' ) ? $s : mb_convert_encoding( $s, 'UTF-8', 'ISO-8859-1' ); }
	$r = @mb_convert_encoding( $s, 'UTF-8', $cs );
	if ( false === $r || ( '' === $r && '' !== $s ) ) { $r = @iconv( $cs, 'UTF-8//IGNORE', $s ); }
	return false === $r ? $s : $r;
}
/** En-têtes bruts → tableau nom (minuscule) => liste de valeurs (dépliées) */
function mwm_parse_headers( $raw ) {
	$raw = preg_replace( "/\r?\n[ \t]+/", ' ', (string) $raw );
	$h = array();
	foreach ( preg_split( "/\r?\n/", $raw ) as $l ) {
		if ( ! preg_match( '/^([A-Za-z0-9-]+):\s*(.*)$/', $l, $m ) ) { continue; }
		$h[ strtolower( $m[1] ) ][] = $m[2];
	}
	return $h;
}
function mwm_h1( $h, $k ) { return isset( $h[ $k ][0] ) ? $h[ $k ][0] : ''; }
/** « text/plain; charset=utf-8; name*=… » → array(type, params) */
function mwm_parse_ctype( $v ) {
	$parts = preg_split( '/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', (string) $v );
	$type = strtolower( trim( array_shift( $parts ) ) );
	$p = array(); $cont = array();
	foreach ( $parts as $x ) {
		if ( ! preg_match( '/^\s*([^=\s]+)\s*=\s*(.*?)\s*$/s', $x, $m ) ) { continue; }
		$k = strtolower( $m[1] ); $val = trim( $m[2], '"' );
		if ( preg_match( '/^(.+)\*(\d+)(\*)?$/', $k, $mm ) ) { $cont[ $mm[1] ][ (int) $mm[2] ] = array( $val, ! empty( $mm[3] ) ); continue; }
		if ( '*' === substr( $k, -1 ) ) { $k = substr( $k, 0, -1 ); $val = mwm_rfc2231( $val ); }
		$p[ $k ] = $val;
	}
	foreach ( $cont as $k => $segs ) {
		ksort( $segs ); $s = '';
		foreach ( $segs as $i => $sg ) { $s .= $sg[0]; }
		$p[ $k ] = mwm_rfc2231( $s, true );
	}
	return array( $type, $p );
}
function mwm_rfc2231( $v, $maybe = false ) {
	if ( preg_match( "/^([^']*)'[^']*'(.*)$/", $v, $m ) ) { return mwm_to_utf8( rawurldecode( $m[2] ), $m[1] ); }
	return $maybe && false !== strpos( $v, '%' ) ? rawurldecode( $v ) : $v;
}
function mwm_decode_body( $body, $enc ) {
	switch ( strtolower( trim( (string) $enc ) ) ) {
		case 'base64': return base64_decode( preg_replace( '/[^A-Za-z0-9+\/=]/', '', $body ) );
		case 'quoted-printable': return quoted_printable_decode( $body );
		default: return $body;
	}
}
/** Adresses « Nom <a@b> , c@d » → liste de array(name, email) */
function mwm_parse_addresses( $s ) {
	$s = mwm_hdr_decode( $s );
	$out = array();
	if ( '' === trim( $s ) ) { return $out; }
	foreach ( preg_split( '/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $s ) as $a ) {
		$a = trim( $a );
		if ( '' === $a ) { continue; }
		if ( preg_match( '/^(.*?)\s*<([^>]+)>\s*$/', $a, $m ) ) { $out[] = array( 'name' => trim( $m[1], " \"'" ), 'email' => trim( $m[2] ) ); }
		elseif ( preg_match( '/[^\s<>@]+@[^\s<>,;]+/', $a, $m ) ) { $out[] = array( 'name' => '', 'email' => $m[0] ); }
	}
	return $out;
}

/** Analyse d'un message complet. Retourne texte, html, pièces jointes (avec contenu) et images « cid ». */
function mwm_parse_message( $raw ) {
	$msg = array( 'text' => '', 'html' => '', 'attachments' => array(), 'cids' => array() );
	$pos = preg_match( "/\r?\n\r?\n/", $raw, $m, PREG_OFFSET_CAPTURE ) ? $m[0][1] : strlen( $raw );
	$hraw = substr( $raw, 0, $pos );
	$h = mwm_parse_headers( $hraw );
	$msg['headers'] = $h;
	$msg['subject']    = mwm_hdr_decode( mwm_h1( $h, 'subject' ) );
	$msg['from']       = mwm_parse_addresses( mwm_h1( $h, 'from' ) );
	$msg['to']         = mwm_parse_addresses( implode( ',', $h['to'] ?? array() ) );
	$msg['cc']         = mwm_parse_addresses( implode( ',', $h['cc'] ?? array() ) );
	$msg['reply_to']   = mwm_parse_addresses( mwm_h1( $h, 'reply-to' ) );
	$msg['date']       = (int) strtotime( mwm_h1( $h, 'date' ) );
	$msg['message_id'] = trim( mwm_h1( $h, 'message-id' ) );
	$msg['references'] = trim( mwm_h1( $h, 'references' ) );
	$msg['list_unsub'] = mwm_h1( $h, 'list-unsubscribe' );
	$counter = 0;
	mwm_walk_part( $raw, $msg, $counter, 0 );
	return $msg;
}
function mwm_walk_part( $raw, &$msg, &$counter, $depth ) {
	if ( $depth > 12 ) { return; }
	$pos  = preg_match( "/\r?\n\r?\n/", $raw, $m, PREG_OFFSET_CAPTURE ) ? $m[0][1] + strlen( $m[0][0] ) : strlen( $raw );
	$h    = mwm_parse_headers( substr( $raw, 0, $pos ) );
	$body = substr( $raw, $pos );
	list( $type, $par ) = mwm_parse_ctype( mwm_h1( $h, 'content-type' ) ?: 'text/plain; charset=us-ascii' );
	$enc  = mwm_h1( $h, 'content-transfer-encoding' );
	$disp = mwm_h1( $h, 'content-disposition' );
	list( $dtype, $dpar ) = mwm_parse_ctype( $disp );
	if ( 0 === strpos( $type, 'multipart/' ) && ! empty( $par['boundary'] ) ) {
		$b = preg_quote( $par['boundary'], '/' );
		$chunks = preg_split( '/\r?\n?--' . $b . '(?:--)?[ \t]*\r?\n?/', $body );
		array_shift( $chunks );
		foreach ( $chunks as $c ) {
			if ( '' === trim( $c ) ) { continue; }
			mwm_walk_part( ltrim( $c, "\r\n" ) === '' ? $c : $c, $msg, $counter, $depth + 1 );
		}
		return;
	}
	$counter++;
	$name = $dpar['filename'] ?? ( $par['name'] ?? '' );
	$name = mwm_hdr_decode( $name );
	$cid  = trim( mwm_h1( $h, 'content-id' ), '<> ' );
	$isatt = 'attachment' === $dtype || '' !== $name || ( 0 !== strpos( $type, 'text/' ) && 'message/rfc822' !== $type ) || ( 'message/rfc822' === $type );
	if ( ! $isatt && 'text/plain' === $type ) {
		$t = mwm_to_utf8( mwm_decode_body( $body, $enc ), $par['charset'] ?? '' );
		$msg['text'] .= ( '' !== $msg['text'] ? "\n" : '' ) . $t; return;
	}
	if ( ! $isatt && 'text/html' === $type ) {
		$msg['html'] .= mwm_to_utf8( mwm_decode_body( $body, $enc ), $par['charset'] ?? '' ); return;
	}
	$data = mwm_decode_body( $body, $enc );
	if ( '' === $name ) { $name = 'message/rfc822' === $type ? 'message.eml' : 'piece-jointe-' . $counter; }
	$msg['attachments'][] = array( 'id' => (string) $counter, 'name' => $name, 'type' => $type, 'size' => strlen( $data ), 'cid' => $cid, 'inline' => ( 'inline' === $dtype && '' !== $cid ), 'data' => $data );
	if ( '' !== $cid && 0 === strpos( $type, 'image/' ) ) { $msg['cids'][ $cid ] = $msg['attachments'][ count( $msg['attachments'] ) - 1 ]; }
}

/** HTML d'un message → fragment sûr (liste blanche), images distantes bloquées sauf demande */
function mwm_sanitize_html( $html, $cids = array(), $allow_remote = false, &$blocked = 0 ) {
	if ( '' === trim( $html ) ) { return ''; }
	$html = preg_replace( '#<(script|style|iframe|object|embed|form|meta|link|base|svg|math|template|noscript|applet|frame|frameset)\b[^>]*>.*?</\1>#is', '', $html );
	$html = preg_replace( '#<(script|style|iframe|object|embed|form|meta|link|base|input|button|textarea|select)\b[^>]*/?>#i', '', $html );
	$doc = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8" ?><div id="mwm-root">' . $html . '</div>', LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET );
	libxml_clear_errors(); libxml_use_internal_errors( $prev );
	$ok = array_flip( array( 'a','abbr','b','blockquote','br','caption','center','cite','code','col','colgroup','dd','del','div','dl','dt','em','font','h1','h2','h3','h4','h5','h6','hr','i','img','ins','li','mark','ol','p','pre','q','s','small','span','strike','strong','sub','sup','table','tbody','td','tfoot','th','thead','tr','tt','u','ul','body','html' ) );
	$okattr = array_flip( array( 'href','src','alt','title','width','height','align','valign','bgcolor','color','colspan','rowspan','border','cellpadding','cellspacing','style','dir','size','face','target','rel','class' ) );
	$all = array();
	foreach ( $doc->getElementsByTagName( '*' ) as $n ) { $all[] = $n; }
	foreach ( $all as $n ) {
		if ( ! $n->parentNode ) { continue; }
		$tag = strtolower( $n->nodeName );
		if ( 'div' === $tag && 'mwm-root' === $n->getAttribute( 'id' ) ) { continue; }
		if ( ! isset( $ok[ $tag ] ) ) {
			while ( $n->firstChild ) { $n->parentNode->insertBefore( $n->firstChild, $n ); }
			$n->parentNode->removeChild( $n ); continue;
		}
		$rm = array();
		foreach ( $n->attributes as $a ) {
			$an = strtolower( $a->nodeName ); $av = $a->nodeValue;
			if ( ! isset( $okattr[ $an ] ) ) { $rm[] = $a->nodeName; continue; }
			if ( 'style' === $an ) {
				if ( preg_match( '/expression|javascript:|behavior|@import|-moz-binding/i', $av ) ) { $rm[] = $a->nodeName; continue; }
				if ( preg_match( '/url\s*\(/i', $av ) ) { if ( $allow_remote ) { continue; } $n->setAttribute( 'style', preg_replace( '/url\s*\([^)]*\)/i', 'none', $av ) ); $blocked++; }
			}
		}
		foreach ( $rm as $r ) { $n->removeAttribute( $r ); }
		if ( 'a' === $tag ) {
			$href = trim( $n->getAttribute( 'href' ) );
			if ( $href && ! preg_match( '#^(https?:|mailto:|tel:|\#)#i', $href ) ) { $n->removeAttribute( 'href' ); }
			$n->setAttribute( 'target', '_blank' ); $n->setAttribute( 'rel', 'noopener noreferrer nofollow' );
		}
		if ( 'img' === $tag ) {
			$src = trim( $n->getAttribute( 'src' ) );
			if ( 0 === stripos( $src, 'cid:' ) ) {
				$c = substr( $src, 4 );
				if ( isset( $cids[ $c ] ) && $cids[ $c ]['size'] < 3 * 1048576 ) { $n->setAttribute( 'src', 'data:' . $cids[ $c ]['type'] . ';base64,' . base64_encode( $cids[ $c ]['data'] ) ); } else { $n->removeAttribute( 'src' ); }
			} elseif ( 0 === stripos( $src, 'data:image/' ) ) { /* ok */ }
			elseif ( preg_match( '#^https?://#i', $src ) ) {
				if ( $allow_remote ) { $n->setAttribute( 'referrerpolicy', 'no-referrer' ); } else { $n->setAttribute( 'data-blocked', $src ); $n->removeAttribute( 'src' ); $blocked++; }
			} else { $n->removeAttribute( 'src' ); }
		}
	}
	$root = $doc->getElementById( 'mwm-root' );
	if ( ! $root ) { return ''; }
	$out = '';
	foreach ( $root->childNodes as $c ) { $out .= $doc->saveHTML( $c ); }
	return $out;
}

function mwm_text_to_html( $t ) {
	$e = htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' );
	$e = preg_replace( '#(https?://[^\s<]+)#i', '<a href="$1">$1</a>', $e );
	return '<div style="white-space:pre-wrap;font-family:inherit">' . $e . '</div>';
}
function mwm_html_to_text( $html ) {
	$t = preg_replace( '#<(br|/p|/div|/tr|/li|/h[1-6])\b[^>]*>#i', "\n", $html );
	$t = preg_replace( '#<(style|script)\b.*?</\1>#is', '', $t );
	return trim( html_entity_decode( strip_tags( $t ), ENT_QUOTES, 'UTF-8' ) );
}
function mwm_fmt_addr( $a ) { return '' !== $a['name'] ? $a['name'] . ' <' . $a['email'] . '>' : $a['email']; }

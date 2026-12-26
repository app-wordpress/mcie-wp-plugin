<?php
/**
 * MCIE Prospection – fichiers Excel (.xlsx) : lecture et écriture sans bibliothèque externe (ZipArchive de PHP).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciepr_xlsx_dispo() { return class_exists( 'ZipArchive' ); }

/** « BC » -> 54 (indice de colonne, base 0) */
function mciepr_xlsx_col( $ref ) {
	$l = preg_replace( '/[^A-Z]/', '', strtoupper( (string) $ref ) );
	$n = 0;
	for ( $i = 0, $m = strlen( $l ); $i < $m; $i++ ) { $n = $n * 26 + ( ord( $l[ $i ] ) - 64 ); }
	return max( 0, $n - 1 );
}
function mciepr_xlsx_lettre( $i ) {
	$s = '';
	for ( $i++; $i > 0; $i = intdiv( $i - 1, 26 ) ) { $s = chr( 65 + ( $i - 1 ) % 26 ) . $s; }
	return $s;
}

/**
 * Lit la première feuille d'un classeur .xlsx.
 *
 * @return array|WP_Error Lignes (tableaux de chaînes).
 */
function mciepr_xlsx_lire( $chemin ) {
	if ( ! mciepr_xlsx_dispo() ) { return new WP_Error( 'zip', 'L\'extension PHP « zip » est absente du serveur : importez le fichier au format CSV.' ); }
	$z = new ZipArchive();
	if ( true !== $z->open( $chemin ) ) { return new WP_Error( 'xlsx', 'Fichier Excel illisible (seul le format .xlsx est accepté ; enregistrez un ancien .xls au format .xlsx).' ); }
	$prev = libxml_use_internal_errors( true );

	/* Textes partagés */
	$partages = array();
	$ss = $z->getFromName( 'xl/sharedStrings.xml' );
	if ( false !== $ss ) {
		$x = simplexml_load_string( $ss, 'SimpleXMLElement', LIBXML_NONET );
		if ( $x ) {
			foreach ( $x->si as $si ) {
				if ( isset( $si->t ) ) { $partages[] = (string) $si->t; continue; }
				$t = '';
				foreach ( $si->r as $r ) { $t .= (string) $r->t; }
				$partages[] = $t;
			}
		}
	}

	/* Première feuille du classeur */
	$feuille = 'xl/worksheets/sheet1.xml';
	$wb  = $z->getFromName( 'xl/workbook.xml' );
	$rel = $z->getFromName( 'xl/_rels/workbook.xml.rels' );
	if ( false !== $wb && false !== $rel ) {
		$w = simplexml_load_string( $wb, 'SimpleXMLElement', LIBXML_NONET );
		$r = simplexml_load_string( $rel, 'SimpleXMLElement', LIBXML_NONET );
		if ( $w && $r && isset( $w->sheets->sheet[0] ) ) {
			$rid = (string) $w->sheets->sheet[0]->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' )->id;
			foreach ( $r->Relationship as $rr ) {
				if ( (string) $rr['Id'] === $rid ) {
					$cible   = ltrim( (string) $rr['Target'], '/' );
					$feuille = 0 === strpos( $cible, 'xl/' ) ? $cible : 'xl/' . $cible;
				}
			}
		}
	}
	$xml = $z->getFromName( $feuille );
	$z->close();
	if ( false === $xml ) { libxml_use_internal_errors( $prev ); return new WP_Error( 'xlsx', 'Aucune feuille trouvée dans le classeur.' ); }
	$s = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET );
	libxml_use_internal_errors( $prev );
	if ( ! $s || ! isset( $s->sheetData ) ) { return new WP_Error( 'xlsx', 'Feuille Excel illisible.' ); }

	$lignes = array();
	foreach ( $s->sheetData->row as $row ) {
		$l = array();
		foreach ( $row->c as $c ) {
			$i = mciepr_xlsx_col( (string) $c['r'] );
			$t = (string) $c['t'];
			if ( 's' === $t ) { $v = $partages[ (int) $c->v ] ?? ''; }
			elseif ( 'inlineStr' === $t ) { $v = isset( $c->is->t ) ? (string) $c->is->t : ''; if ( '' === $v && isset( $c->is->r ) ) { foreach ( $c->is->r as $r ) { $v .= (string) $r->t; } } }
			elseif ( 'b' === $t ) { $v = (string) $c->v ? 'VRAI' : 'FAUX'; }
			else { $v = (string) $c->v; if ( is_numeric( $v ) && false !== strpos( $v, 'E' ) ) { $v = number_format( (float) $v, 0, '', '' ); } }
			$l[ $i ] = $v;
		}
		if ( $l ) {
			$max  = max( array_keys( $l ) );
			$full = array();
			for ( $k = 0; $k <= $max; $k++ ) { $full[] = $l[ $k ] ?? ''; }
			$lignes[] = $full;
		}
		if ( count( $lignes ) > 20001 ) { break; }
	}
	return $lignes;
}

/** Échappement XML (caractères de contrôle retirés) */
function mciepr_xml( $s ) {
	return htmlspecialchars( preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $s ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
}

/**
 * Écrit un classeur .xlsx.
 *
 * @param array $feuilles array( 'Nom' => array( lignes ) ) ; la première ligne de chaque feuille est en gras.
 * @param array $largeurs array( 'Nom' => array( largeurs de colonnes ) ) facultatif.
 * @return string|WP_Error Contenu binaire du fichier.
 */
function mciepr_xlsx_ecrire( $feuilles, $largeurs = array() ) {
	if ( ! mciepr_xlsx_dispo() ) { return new WP_Error( 'zip', 'L\'extension PHP « zip » est absente du serveur : utilisez le format CSV.' ); }
	$tmp = wp_tempnam( 'mciepr.xlsx' );
	$z   = new ZipArchive();
	if ( true !== $z->open( $tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) { return new WP_Error( 'zip', 'Création du fichier Excel impossible.' ); }

	$noms = array_keys( $feuilles );
	$ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
		. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
		. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
		. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
	$wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
	$wr = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
	foreach ( $noms as $i => $nom ) {
		$n   = $i + 1;
		$ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
		$wb .= '<sheet name="' . mciepr_xml( mb_substr( preg_replace( '/[\\\\\/?*\[\]:]/', ' ', $nom ), 0, 31 ) ) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
		$wr .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';

		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
		if ( ! empty( $largeurs[ $nom ] ) ) {
			$xml .= '<cols>';
			foreach ( array_values( $largeurs[ $nom ] ) as $k => $lg ) { $xml .= '<col min="' . ( $k + 1 ) . '" max="' . ( $k + 1 ) . '" width="' . (float) $lg . '" customWidth="1"/>'; }
			$xml .= '</cols>';
		}
		$xml .= '<sheetData>';
		foreach ( array_values( $feuilles[ $nom ] ) as $r => $ligne ) {
			$xml .= '<row r="' . ( $r + 1 ) . '">';
			foreach ( array_values( (array) $ligne ) as $c => $v ) {
				$xml .= '<c r="' . mciepr_xlsx_lettre( $c ) . ( $r + 1 ) . '" t="inlineStr"' . ( 0 === $r ? ' s="1"' : '' ) . '><is><t xml:space="preserve">' . mciepr_xml( $v ) . '</t></is></c>';
			}
			$xml .= '</row>';
		}
		$xml .= '</sheetData></worksheet>';
		$z->addFromString( 'xl/worksheets/sheet' . $n . '.xml', $xml );
	}
	$z->addFromString( '[Content_Types].xml', $ct . '</Types>' );
	$z->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );
	$z->addFromString( 'xl/workbook.xml', $wb . '</sheets></workbook>' );
	$z->addFromString( 'xl/_rels/workbook.xml.rels', $wr . '<Relationship Id="rId' . ( count( $noms ) + 1 ) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>' );
	$z->addFromString( 'xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
		. '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
		. '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF2457FF"/><bgColor indexed="64"/></patternFill></fill></fills>'
		. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
		. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
		. '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
		. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>' );
	$z->close();
	$bin = (string) file_get_contents( $tmp ); // phpcs:ignore
	@unlink( $tmp ); // phpcs:ignore
	return $bin;
}

/** Envoie un .xlsx au navigateur */
function mciepr_xlsx_telecharger( $nom_fichier, $feuilles, $largeurs = array() ) {
	$bin = mciepr_xlsx_ecrire( $feuilles, $largeurs );
	if ( is_wp_error( $bin ) ) { wp_die( esc_html( $bin->get_error_message() ) ); }
	nocache_headers();
	header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
	header( 'Content-Disposition: attachment; filename=' . $nom_fichier );
	header( 'Content-Length: ' . strlen( $bin ) );
	echo $bin; // phpcs:ignore
	exit;
}

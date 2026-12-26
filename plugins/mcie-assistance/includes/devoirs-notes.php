<?php
/**
 * MCIE Assistance 1.26.0 – correction et notes des devoirs.
 *
 * - Corrigés et modèles (menu « Devoirs déposés › Corrigés et modèles ») : pour chaque portail et chaque devoir,
 *   barème, points attendus (une ligne par point, « texte | poids »), corrigé rédigé et modèle de devoir.
 * - Modèle de devoir à télécharger (Word) et page « Remplir mon devoir en ligne » (/devoir-en-ligne/)
 *   depuis la rubrique Devoirs de chaque portail (SIO 1, SIO 2, SISR, SLAM) et depuis Mon profil.
 * - À chaque dépôt (fichiers ou devoir en ligne) :
 *     1. le texte du devoir est lu (txt, md, html, docx, odt, pdf simple) ;
 *     2. indice de provenance IA (formules et marques typiques des assistants IA, mise en forme, régularité du style) :
 *        au-dessus du seuil, note 0 proposée et devoir marqué « IA suspectée » ;
 *     3. sinon, comparaison avec le corrigé (points attendus et proximité du texte) : note proposée sur le barème.
 * - Un correcteur (formateur, niveau 1, niveau 3, développeur web, administrateur WordPress) valide la note,
 *   la modifie ou confirme le 0 pour IA, depuis son profil (« Corrections des devoirs ») ou l'administration.
 *   AUCUN détecteur d'IA n'est fiable à 100 % : le 0 pour IA n'est appliqué qu'après confirmation d'un correcteur.
 * - Note validée : visible dans Mon profil de l'élève (« Mes notes », par devoir et promotion), e-mail à l'élève,
 *   et copie du devoir corrigé dans le dossier partagé « correction » du NAS :
 *   correction/<devoir>/<classe>/<établissement>/<promotion>/<élève>/ (fichiers + fiche de correction).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Droits                                                              */
/* ------------------------------------------------------------------ */
/* Le niveau 1 corrige aussi (formateurs, niveau 3, développeur web et administrateurs déjà autorisés) */
add_filter( 'mciea_devoirs_autorise', function ( $ok, $u ) {
	return $ok || ( function_exists( 'mciea_niveau_compte' ) && 1 === (int) mciea_niveau_compte( $u->ID ) );
}, 10, 2 );
function mciea_dn_correcteur( $uid = 0 ) { return function_exists( 'mciea_devoirs_autorise' ) && mciea_devoirs_autorise( $uid ); }

function mciea_dn_opt( $k ) {
	$o = wp_parse_args( (array) get_option( 'mciea_dn_reglages', array() ), array( 'seuil_ia' => 60, 'auto' => 0, 'nas' => '/volume1/correction' ) );
	return $o[ $k ] ?? null;
}

/* ------------------------------------------------------------------ */
/* Corrigés et modèles                                                 */
/* ------------------------------------------------------------------ */
function mciea_dn_modele_defaut() {
	return "## En-tête\nNom, prénom, classe, établissement, date, binôme éventuel.\n## 1. Contexte et objectif\nPrésentez l'entreprise ou le cas, le besoin et l'objectif du devoir.\n## 2. Travail réalisé\nDécrivez les étapes, les commandes ou la configuration, avec vos choix techniques.\n## 3. Tests et résultats\nComment avez-vous vérifié que cela fonctionne ? Résultats obtenus.\n## 4. Difficultés et solutions\nProblèmes rencontrés et façon de les résoudre.\n## 5. Conclusion et veille\nCe que vous retenez, améliorations possibles, sources consultées.";
}
function mciea_dn_corriges() { return (array) get_option( 'mciea_corriges', array() ); }
function mciea_dn_norm( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( (string) $s ) ) ) ); }
/** Numéro du devoir dans un titre (« Devoir n° 3 – … » → 3), 0 sinon */
function mciea_dn_numero( $s ) { return preg_match( '/devoir\s*(?:n\s*o?\s*)?\D{0,3}(\d{1,2})/i', remove_accents( (string) $s ), $m ) ? (int) $m[1] : 0; }
/** Corrigé d'un devoir (même portail, même numéro ou même titre) ; null si aucun */
function mciea_dn_corrige_pour( $portail, $devoir ) {
	$num = mciea_dn_numero( $devoir ); $nd = mciea_dn_norm( $devoir ); $best = null;
	foreach ( mciea_dn_corriges() as $id => $c ) {
		if ( $c['portail'] && $portail && $c['portail'] !== $portail ) { continue; }
		$cn = mciea_dn_numero( $c['devoir'] );
		if ( ( $num && $cn === $num ) || ( '' !== $nd && ( false !== strpos( $nd, mciea_dn_norm( $c['devoir'] ) ) || false !== strpos( mciea_dn_norm( $c['devoir'] ), $nd ) ) ) ) { $c['id'] = $id; if ( $c['portail'] === $portail ) { return $c; } $best = $c; }
	}
	return $best;
}

/* ------------------------------------------------------------------ */
/* Lecture du texte des fichiers                                       */
/* ------------------------------------------------------------------ */
function mciea_dn_texte_fichier( $path, $nom ) {
	$ext = strtolower( pathinfo( (string) $nom, PATHINFO_EXTENSION ) );
	if ( ! is_readable( $path ) ) { return ''; }
	if ( in_array( $ext, array( 'txt', 'md', 'csv', 'log', 'conf', 'sh', 'ps1', 'py', 'php', 'sql', 'html', 'htm', 'xml', 'json', 'yml', 'yaml' ), true ) ) {
		return wp_strip_all_tags( (string) file_get_contents( $path, false, null, 0, 2000000 ) ); // phpcs:ignore
	}
	if ( in_array( $ext, array( 'docx', 'odt', 'pptx' ), true ) && class_exists( 'ZipArchive' ) ) {
		$z = new ZipArchive();
		if ( true !== $z->open( $path ) ) { return ''; }
		$x = '';
		if ( 'docx' === $ext ) { $x = (string) $z->getFromName( 'word/document.xml' ); }
		elseif ( 'odt' === $ext ) { $x = (string) $z->getFromName( 'content.xml' ); }
		else { for ( $i = 1; $i <= 80; $i++ ) { $s = $z->getFromName( 'ppt/slides/slide' . $i . '.xml' ); if ( false === $s ) { break; } $x .= $s . ' '; } }
		$meta = (string) $z->getFromName( 'docProps/app.xml' ) . (string) $z->getFromName( 'meta.xml' );
		$z->close();
		$x = preg_replace( '#</(w:p|text:p|text:h|a:p)>#', "\n", $x );
		return html_entity_decode( wp_strip_all_tags( $x ), ENT_QUOTES | ENT_XML1, 'UTF-8' ) . ( $meta ? "\n<!--meta " . wp_strip_all_tags( $meta ) . '-->' : '' );
	}
	if ( 'pdf' === $ext ) { return mciea_dn_texte_pdf( (string) file_get_contents( $path, false, null, 0, 15000000 ) ); } // phpcs:ignore
	return '';
}
/** Texte d'un PDF simple (flux compressés ou non, opérateurs Tj / TJ) ; lecture approximative */
function mciea_dn_texte_pdf( $bin ) {
	$out = '';
	$meta = preg_match( '#/(Producer|Creator)\s*\(([^)]{0,120})\)#', $bin, $mm ) ? "\n<!--meta " . $mm[2] . '-->' : '';
	if ( ! preg_match_all( '#stream\r?\n(.*?)\r?\nendstream#s', $bin, $m ) ) { return ''; }
	foreach ( $m[1] as $s ) {
		$d = @gzuncompress( $s ); // phpcs:ignore
		if ( false === $d ) { $d = @gzinflate( substr( $s, 2 ) ); } // phpcs:ignore
		if ( false === $d ) { $d = $s; }
		if ( ! preg_match_all( '#\[(.*?)\]\s*TJ|\((.*?)(?<!\\\\)\)\s*Tj|(T\*|ET)#s', $d, $t, PREG_SET_ORDER ) ) { continue; }
		foreach ( $t as $x ) {
			if ( ! empty( $x[3] ) ) { $out .= "\n"; continue; }
			$seg = ! empty( $x[1] ) ? ( preg_match_all( '#\((.*?)(?<!\\\\)\)#s', $x[1], $p ) ? implode( '', $p[1] ) : '' ) : $x[2];
			$out .= stripcslashes( $seg );
		}
		if ( strlen( $out ) > 400000 ) { break; }
	}
	$out = preg_replace( '/[^\P{C}\n]+/u', ' ', (string) @iconv( 'Windows-1252', 'UTF-8//IGNORE', $out ) ); // phpcs:ignore
	return trim( (string) $out ) . $meta;
}
function mciea_dn_texte_ticket( $id ) {
	$t = (string) get_post_meta( $id, '_mciea_devoir_texte', true );
	if ( function_exists( 'mciea_pj' ) ) {
		foreach ( mciea_pj( $id, true ) as $pj ) { $t .= "\n" . mciea_dn_texte_fichier( mciea_pj_dir( $id ) . '/' . basename( $pj['fichier'] ), $pj['nom'] ?? $pj['fichier'] ); }
	}
	return trim( $t );
}

/* ------------------------------------------------------------------ */
/* Indice de provenance IA (0 à 100) : indice, pas une preuve          */
/* ------------------------------------------------------------------ */
function mciea_dn_ia( $texte ) {
	$score = 0; $r = array();
	$n     = strtolower( remove_accents( (string) $texte ) );
	$mots  = max( 1, str_word_count( $n ) );
	$fortes = array( 'en tant qu\'ia', 'en tant qu\'intelligence artificielle', 'en tant que modele de langage', 'en tant qu\'assistant ia', 'as an ai', 'as a language model', 'i am an ai', 'je suis une ia', 'je suis un modele de langage', 'genere par chatgpt', 'genere par une ia', 'redige par chatgpt', 'redige par une ia', 'chatgpt', 'openai', 'gpt-4', 'gpt-3', 'mon dernier entrainement', 'ma date de coupure', 'knowledge cutoff' );
	foreach ( $fortes as $f ) { if ( false !== strpos( $n, $f ) ) { $score += 60; $r[] = sprintf( 'Formule ou marque d\'assistant IA : « %s »', $f ); } }
	if ( preg_match( '/<!--meta[^>]*(chatgpt|openai|copilot|gemini|claude|ai generated|genere par ia)/i', (string) $texte, $m ) ) { $score += 60; $r[] = 'Métadonnées du fichier : ' . $m[1]; }
	$typ = array( 'bien sur ! voici', 'bien sur, voici', 'voici une proposition', 'n\'hesitez pas a me', 'j\'espere que cela', 'il est important de noter', 'il convient de noter', 'en resume,', 'en conclusion,', 'dans le paysage', 'joue un role crucial', 'un atout majeur', 'tirer parti de' );
	$nt  = 0; foreach ( $typ as $f ) { $nt += substr_count( $n, $f ); }
	if ( $nt >= 3 ) { $score += min( 25, 6 * $nt ); $r[] = $nt . ' tournures typiques des textes générés'; }
	$md = preg_match_all( '/(\*\*[^*\n]{2,80}\*\*|^\s{0,3}#{1,4}\s|^\s*[-*]\s+\*\*)/m', (string) $texte );
	if ( $md >= 6 ) { $score += 15; $r[] = $md . ' marques de mise en forme Markdown (**gras**, ###) copiées telles quelles'; }
	$tirets = substr_count( (string) $texte, '—' ) * 1000 / $mots;
	if ( $tirets > 6 ) { $score += 5; $r[] = 'Tirets cadratins très fréquents'; }
	$ph = array_values( array_filter( array_map( 'str_word_count', preg_split( '/[.!?]+\s/', $n ) ), function ( $x ) { return $x >= 3; } ) );
	if ( count( $ph ) >= 10 ) {
		$moy = array_sum( $ph ) / count( $ph ); $var = 0; foreach ( $ph as $x ) { $var += ( $x - $moy ) ** 2; }
		$cv = $moy ? sqrt( $var / count( $ph ) ) / $moy : 1;
		if ( $cv < 0.3 && $moy > 14 ) { $score += 15; $r[] = sprintf( 'Phrases longues et de longueur très régulière (écart relatif %.2f)', $cv ); }
	}
	return array( (int) min( 100, $score ), $r );
}

/* ------------------------------------------------------------------ */
/* Note proposée : comparaison avec le corrigé                         */
/* ------------------------------------------------------------------ */
function mciea_dn_racines( $s ) {
	static $vides = null;
	if ( null === $vides ) { $vides = array_flip( explode( ' ', 'les des une un le la de du et en au aux pour par sur dans avec sans est sont qui que quoi dont ou mais donc car ses son sa leur leurs ces cet cette nous vous ils elles pas plus tres tout tous toute toutes etre avoir fait faire peut doit comme aussi ainsi entre the and for with that this from are was' ) ); }
	preg_match_all( '/[a-z0-9]{3,}/', strtolower( remove_accents( (string) $s ) ), $m );
	$o = array();
	foreach ( $m[0] as $w ) { if ( ! isset( $vides[ $w ] ) ) { $o[] = substr( $w, 0, 6 ); } }
	return $o;
}
function mciea_dn_cosinus( $a, $b ) {
	$fa = array_count_values( $a ); $fb = array_count_values( $b ); $p = 0; $na = 0; $nb = 0;
	foreach ( $fa as $k => $v ) { $na += $v * $v; if ( isset( $fb[ $k ] ) ) { $p += $v * $fb[ $k ]; } }
	foreach ( $fb as $v ) { $nb += $v * $v; }
	return ( $na && $nb ) ? $p / ( sqrt( $na ) * sqrt( $nb ) ) : 0;
}
/** array( note, details[] ) ; note null si aucun corrigé */
function mciea_dn_noter( $texte, $c ) {
	if ( ! $c ) { return array( null, array( 'Aucun corrigé pour ce devoir : note à saisir par le correcteur.' ) ); }
	$bar = max( 1, (float) ( $c['bareme'] ?? 20 ) );
	$rt  = mciea_dn_racines( $texte ); $set = array_flip( $rt ); $d = array();
	$tot = 0; $pts = 0;
	foreach ( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $c['criteres'] ) ) ) as $l ) {
		$pp = array_map( 'trim', explode( '|', $l, 2 ) ); $w = isset( $pp[1] ) ? max( 0.1, (float) str_replace( ',', '.', $pp[1] ) ) : 1;
		$rc = array_unique( mciea_dn_racines( $pp[0] ) ); if ( ! $rc ) { continue; }
		$h  = 0; foreach ( $rc as $x ) { if ( isset( $set[ $x ] ) ) { $h++; } }
		$f  = $h / count( $rc ); $g = $f >= 0.7 ? 1 : ( $f >= 0.4 ? 0.5 : 0 );
		$tot += $w; $pts += $w * $g;
		$d[] = ( 1 === $g ? '✔ ' : ( $g ? '½ ' : '✘ ' ) ) . $pp[0] . ( isset( $pp[1] ) ? ' (' . $w . ')' : '' );
	}
	$cos = min( 1, mciea_dn_cosinus( $rt, mciea_dn_racines( $c['corrige'] . ' ' . $c['criteres'] ) ) * 1.6 );
	$cov = $tot ? $pts / $tot : $cos;
	$note = $bar * ( 0.8 * $cov + 0.2 * $cos );
	$lc = count( mciea_dn_racines( $c['corrige'] ) );
	if ( $lc > 40 && count( $rt ) < 0.25 * $lc ) { $note *= 0.7; $d[] = 'Devoir beaucoup plus court que le corrigé (× 0,7)'; }
	if ( count( $rt ) < 20 ) { $note = 0; $d[] = 'Texte du devoir illisible ou presque vide : à corriger à la main'; }
	$d[] = sprintf( 'Points attendus couverts : %d %% · proximité avec le corrigé : %d %%', round( 100 * $cov ), round( 100 * $cos ) );
	return array( round( $note * 2 ) / 2, $d );
}

/* ------------------------------------------------------------------ */
/* Traitement d'un dépôt                                               */
/* ------------------------------------------------------------------ */
function mciea_dn_traiter( $id ) {
	$texte = mciea_dn_texte_ticket( $id );
	$port  = (string) get_post_meta( $id, '_mciea_devoir_portail', true );
	$dev   = (string) get_post_meta( $id, '_mciea_devoir_titre', true );
	$c     = mciea_dn_corrige_pour( $port, $dev );
	list( $ia, $raisons ) = mciea_dn_ia( $texte );
	list( $note, $det )   = mciea_dn_noter( $texte, $c );
	update_post_meta( $id, '_mciea_ia_score', $ia );
	update_post_meta( $id, '_mciea_ia_raisons', $raisons );
	update_post_meta( $id, '_mciea_note_details', $det );
	update_post_meta( $id, '_mciea_note_bareme', $c ? (float) $c['bareme'] : 20 );
	update_post_meta( $id, '_mciea_corrige', $c ? $c['id'] : '' );
	if ( $ia >= (int) mciea_dn_opt( 'seuil_ia' ) ) {
		update_post_meta( $id, '_mciea_note_auto', 0 );
		update_post_meta( $id, '_mciea_note_statut', 'ia' );
	} else {
		update_post_meta( $id, '_mciea_note_auto', null === $note ? '' : $note );
		update_post_meta( $id, '_mciea_note_statut', 'proposee' );
		if ( null !== $note && mciea_dn_opt( 'auto' ) ) { mciea_dn_valider( $id, $note, 'Note calculée automatiquement.', 0 ); }
	}
	if ( function_exists( 'mciea_add_message' ) ) { mciea_add_message( $id, sprintf( 'Correction automatique : indice IA %d / 100%s.', $ia, $ia >= (int) mciea_dn_opt( 'seuil_ia' ) ? ' (IA suspectée : 0 proposé, à confirmer)' : ( null === $note ? ', note à saisir' : ', note proposée ' . $note . ' / ' . ( $c ? $c['bareme'] : 20 ) ) ), 'systeme', true, 0 ); }
}
add_action( 'mciea_devoir_depose', 'mciea_dn_traiter' );

/** Valide une note (publiée à l'élève, copiée sur le NAS, e-mail). */
function mciea_dn_valider( $id, $note, $commentaire, $par ) {
	$bar = (float) get_post_meta( $id, '_mciea_note_bareme', true ); $bar = $bar ? $bar : 20;
	$note = max( 0, min( $bar, (float) $note ) );
	update_post_meta( $id, '_mciea_note', $note );
	update_post_meta( $id, '_mciea_note_statut', 'validee' );
	update_post_meta( $id, '_mciea_note_commentaire', sanitize_textarea_field( (string) $commentaire ) );
	update_post_meta( $id, '_mciea_note_par', $par ? get_userdata( $par )->user_login : 'automatique' );
	update_post_meta( $id, '_mciea_note_le', current_time( 'mysql' ) );
	if ( function_exists( 'mciea_set_statut' ) ) { mciea_set_statut( $id, 'resolu', $par ); }
	$nas = mciea_dn_nas( $id );
	update_post_meta( $id, '_mciea_note_nas', is_wp_error( $nas ) ? 'Erreur : ' . $nas->get_error_message() : $nas );
	$p = get_post( $id ); $u = $p ? get_userdata( (int) $p->post_author ) : null;
	if ( $u ) {
		wp_mail( $u->user_email, sprintf( '[%s] Note : %s', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), get_post_meta( $id, '_mciea_devoir_titre', true ) ),
			sprintf( "Bonjour %s,\n\nVotre devoir « %s » est corrigé : %s / %s.\n%s\n\nRetrouvez vos notes dans Mon profil : %s\n", $u->display_name, get_post_meta( $id, '_mciea_devoir_titre', true ), str_replace( '.', ',', (string) $note ), $bar, $commentaire ? "\nCommentaire : " . $commentaire : '', function_exists( 'mcie_profile_url' ) ? mcie_profile_url() : home_url( '/' ) ) );
	}
	return true;
}

/* ------------------------------------------------------------------ */
/* Dossier partagé « correction » du NAS                               */
/* ------------------------------------------------------------------ */
function mciea_dn_dossier( $s ) { $s = sanitize_file_name( remove_accents( trim( (string) $s ) ) ); return '' === $s ? 'Non-renseigne' : mb_substr( $s, 0, 80 ); }
/** Copie le devoir corrigé : correction/<devoir>/<classe>/<établissement>/<promotion>/<élève>/ ; chemin ou WP_Error */
function mciea_dn_nas( $id ) {
	$base = untrailingslashit( (string) mciea_dn_opt( 'nas' ) );
	if ( '' === $base || ! is_dir( $base ) || ! wp_is_writable( $base ) ) { return new WP_Error( 'nas', 'Dossier partagé « correction » absent ou non accessible en écriture (' . $base . ').' ); }
	$p = get_post( $id ); $uid = $p ? (int) $p->post_author : 0; $u = get_userdata( $uid );
	$port = (string) get_post_meta( $id, '_mciea_devoir_portail', true );
	$plab = function_exists( 'mciea_devoirs_portails' ) ? ( mciea_devoirs_portails()[ $port ] ?? $port ) : $port;
	$eco  = function_exists( 'mcie_ecole_get' ) ? mcie_ecole_get( $uid ) : '';
	$pro  = function_exists( 'mcie_promo_label' ) ? mcie_promo_label( $uid ) : '';
	$dir  = $base . '/' . implode( '/', array_map( 'mciea_dn_dossier', array( get_post_meta( $id, '_mciea_devoir_titre', true ), $plab, $eco, $pro, $u ? $u->display_name . ' ' . $u->user_login : 'eleve-' . $uid ) ) );
	if ( ! wp_mkdir_p( $dir ) ) { return new WP_Error( 'nas', 'Création du dossier impossible : ' . $dir ); }
	foreach ( function_exists( 'mciea_pj' ) ? mciea_pj( $id, true ) : array() as $pj ) { @copy( mciea_pj_dir( $id ) . '/' . basename( $pj['fichier'] ), $dir . '/' . sanitize_file_name( $pj['nom'] ?? $pj['fichier'] ) ); } // phpcs:ignore
	$txt = (string) get_post_meta( $id, '_mciea_devoir_texte', true );
	if ( '' !== $txt ) { file_put_contents( $dir . '/devoir-en-ligne.txt', $txt ); } // phpcs:ignore
	$fiche = sprintf( "Fiche de correction – %s\n\nÉlève : %s\nDevoir : %s\nPortail / classe : %s\nÉtablissement : %s\nPromotion : %s\nDéposé le : %s\n\nNote : %s / %s\nCorrigé par : %s le %s\nCommentaire : %s\n\nIndice de provenance IA : %d / 100\n%s\n\nDétail :\n%s\n",
		get_post_meta( $id, '_mciea_num', true ), $u ? $u->display_name . ' (' . $u->user_login . ')' : '', get_post_meta( $id, '_mciea_devoir_titre', true ), $plab, $eco, $pro, get_the_date( 'd/m/Y H:i', $id ),
		str_replace( '.', ',', (string) get_post_meta( $id, '_mciea_note', true ) ), get_post_meta( $id, '_mciea_note_bareme', true ), get_post_meta( $id, '_mciea_note_par', true ), get_post_meta( $id, '_mciea_note_le', true ), get_post_meta( $id, '_mciea_note_commentaire', true ),
		(int) get_post_meta( $id, '_mciea_ia_score', true ), implode( "\n", (array) get_post_meta( $id, '_mciea_ia_raisons', true ) ), implode( "\n", (array) get_post_meta( $id, '_mciea_note_details', true ) ) );
	file_put_contents( $dir . '/fiche-correction.txt', $fiche ); // phpcs:ignore
	return $dir;
}

/* ------------------------------------------------------------------ */
/* Actions des correcteurs                                             */
/* ------------------------------------------------------------------ */
add_action( 'admin_post_mciea_dn', function () {
	if ( ! mciea_dn_correcteur() ) { wp_die( 'Accès réservé aux correcteurs.', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'mciea_dn' );
	$op = sanitize_key( $_POST['op'] ?? '' ); // phpcs:ignore
	$id = absint( $_POST['ticket'] ?? 0 ); // phpcs:ignore
	$m  = 'Action inconnue.';
	if ( $id && function_exists( 'mciea_est_devoir' ) && mciea_est_devoir( $id ) ) {
		if ( 'valider' === $op ) { mciea_dn_valider( $id, (float) str_replace( ',', '.', (string) wp_unslash( $_POST['note'] ?? '0' ) ), wp_unslash( $_POST['commentaire'] ?? '' ), get_current_user_id() ); $m = 'Note validée et publiée.'; } // phpcs:ignore
		elseif ( 'ia' === $op ) { mciea_dn_valider( $id, 0, 'Devoir non retenu : provenance IA confirmée par le correcteur. ' . sanitize_textarea_field( wp_unslash( $_POST['commentaire'] ?? '' ) ), get_current_user_id() ); $m = '0 pour IA confirmé.'; } // phpcs:ignore
		elseif ( 'recalculer' === $op ) { mciea_dn_traiter( $id ); $m = 'Correction automatique relancée.'; }
	} elseif ( 'corrige' === $op ) {
		$l = mciea_dn_corriges(); $k = sanitize_key( $_POST['cid'] ?? '' ); $k = $k ? $k : 'c' . time(); // phpcs:ignore
		if ( ! empty( $_POST['supprimer'] ) ) { unset( $l[ $k ] ); $m = 'Corrigé supprimé.'; } // phpcs:ignore
		else {
			$l[ $k ] = array( 'portail' => sanitize_key( $_POST['portail'] ?? '' ), 'devoir' => sanitize_text_field( wp_unslash( $_POST['devoir'] ?? '' ) ), 'bareme' => max( 1, (float) ( $_POST['bareme'] ?? 20 ) ), // phpcs:ignore
				'criteres' => sanitize_textarea_field( wp_unslash( $_POST['criteres'] ?? '' ) ), 'corrige' => sanitize_textarea_field( wp_unslash( $_POST['corrige'] ?? '' ) ), 'modele' => sanitize_textarea_field( wp_unslash( $_POST['modele'] ?? '' ) ), 'maj' => current_time( 'mysql' ) ); // phpcs:ignore
			$m = 'Corrigé enregistré.';
		}
		update_option( 'mciea_corriges', $l, false );
	} elseif ( 'reglages' === $op && current_user_can( 'manage_options' ) ) {
		update_option( 'mciea_dn_reglages', array( 'seuil_ia' => max( 10, min( 100, (int) ( $_POST['seuil_ia'] ?? 60 ) ) ), 'auto' => empty( $_POST['auto'] ) ? 0 : 1, 'nas' => sanitize_text_field( wp_unslash( $_POST['nas'] ?? '/volume1/correction' ) ) ), false ); // phpcs:ignore
		$m = 'Réglages enregistrés.';
	}
	set_transient( 'mciea_dn_msg_' . get_current_user_id(), $m, 60 );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=mciea-corriges' ) );
	exit;
} );
function mciea_dn_flash() { $m = get_transient( 'mciea_dn_msg_' . get_current_user_id() ); if ( $m ) { delete_transient( 'mciea_dn_msg_' . get_current_user_id() ); return '<p class="notice ok" role="status" style="padding:8px 12px">' . esc_html( $m ) . '</p>'; } return ''; }

/** Tableau de correction (profil des correcteurs et administration) */
function mciea_dn_tableau_correction( $limite = 40 ) {
	$q = get_posts( array( 'post_type' => MCIEA_CPT, 'post_status' => 'private', 'posts_per_page' => $limite, 'meta_query' => array( array( 'key' => '_mciea_devoir', 'value' => 1 ) ), 'mciea_devoirs' => 1, 'suppress_filters' => false ) ); // phpcs:ignore
	if ( ! $q ) { return '<p class="muted">Aucun devoir déposé.</p>'; }
	$st = array( 'proposee' => 'Note proposée', 'ia' => '⚠️ IA suspectée (0 proposé)', 'validee' => 'Validée' );
	$h  = '<div class="adm-table" style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>Élève</th><th>Devoir · portail</th><th>Indice IA</th><th>Note</th><th>Corriger</th></tr></thead><tbody>';
	foreach ( $q as $p ) {
		$id = $p->ID; $u = get_userdata( (int) $p->post_author ); $s = (string) get_post_meta( $id, '_mciea_note_statut', true );
		if ( '' === $s && ( $GLOBALS['mciea_dn_n'] = ( $GLOBALS['mciea_dn_n'] ?? 0 ) + 1 ) <= 5 ) { mciea_dn_traiter( $id ); $s = (string) get_post_meta( $id, '_mciea_note_statut', true ); } /* anciens dépôts : 5 par affichage */
		$bar = (float) get_post_meta( $id, '_mciea_note_bareme', true ); $bar = $bar ? $bar : 20;
		$val = 'validee' === $s ? get_post_meta( $id, '_mciea_note', true ) : get_post_meta( $id, '_mciea_note_auto', true );
		$ia  = (int) get_post_meta( $id, '_mciea_ia_score', true );
		$fichiers = array(); foreach ( function_exists( 'mciea_pj' ) ? mciea_pj( $id, true ) : array() as $pj ) { $fichiers[] = '<a href="' . esc_url( mciea_pj_url( $id, $pj ) ) . '" target="_blank" rel="noopener">' . esc_html( $pj['nom'] ?? $pj['fichier'] ) . '</a>'; }
		$h .= '<tr><td><b>' . esc_html( $u ? $u->display_name : '—' ) . '</b><br><small>' . esc_html( get_the_date( 'd/m/Y H:i', $p ) ) . '</small></td>'
			. '<td>' . esc_html( (string) get_post_meta( $id, '_mciea_devoir_titre', true ) ) . '<br><small>' . esc_html( mciea_devoirs_portails()[ (string) get_post_meta( $id, '_mciea_devoir_portail', true ) ] ?? '' ) . '</small><br><small>' . implode( ' · ', $fichiers ) . ( get_post_meta( $id, '_mciea_devoir_texte', true ) ? ' · devoir en ligne' : '' ) . '</small></td>'
			. '<td title="' . esc_attr( implode( "\n", (array) get_post_meta( $id, '_mciea_ia_raisons', true ) ) ) . '">' . (int) $ia . ' / 100</td>'
			. '<td><b>' . esc_html( '' === (string) $val ? '—' : str_replace( '.', ',', (string) $val ) . ' / ' . $bar ) . '</b><br><small>' . esc_html( $st[ $s ] ?? $s ) . '</small><details><summary><small>Détail</small></summary><small>' . nl2br( esc_html( implode( "\n", (array) get_post_meta( $id, '_mciea_note_details', true ) ) . "\n" . implode( "\n", (array) get_post_meta( $id, '_mciea_ia_raisons', true ) ) ) ) . '</small></details></td><td>';
		$f = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:grid;gap:4px"><input type="hidden" name="action" value="mciea_dn"><input type="hidden" name="ticket" value="' . (int) $id . '">' . wp_nonce_field( 'mciea_dn', '_wpnonce', true, false );
		$h .= $f . '<input type="hidden" name="op" value="valider"><label>Note <input name="note" inputmode="decimal" style="width:5em" value="' . esc_attr( '' === (string) $val ? '' : str_replace( '.', ',', (string) $val ) ) . '" required> / ' . esc_html( $bar ) . '</label><textarea name="commentaire" rows="2" placeholder="Commentaire pour l\'élève">' . esc_textarea( (string) get_post_meta( $id, '_mciea_note_commentaire', true ) ) . '</textarea><button class="btn button button-primary" type="submit">Valider la note</button></form>';
		if ( 'validee' !== $s ) { $h .= $f . '<input type="hidden" name="op" value="ia"><button class="btn button" type="submit" onclick="return confirm(\'Confirmer la provenance IA et mettre 0 ?\');">Confirmer 0 (IA)</button></form>'; }
		$h .= $f . '<input type="hidden" name="op" value="recalculer"><button class="btn button" type="submit">Recalculer</button></form></td></tr>';
	}
	return $h . '</tbody></table></div>';
}

/* ------------------------------------------------------------------ */
/* Mon profil : « Mes notes » (élèves) et « Corrections » (correcteurs) */
/* ------------------------------------------------------------------ */
add_action( 'mcie_profile_sections', function ( $u ) {
	if ( ! $u || (int) $u->ID !== get_current_user_id() ) { return; }
	if ( mciea_dn_correcteur( $u->ID ) ) {
		echo '<section class="panel profile-sec" id="mciea-corrections"><h2>Corrections des devoirs</h2>' . mciea_dn_flash() // phpcs:ignore
			. '<p class="muted">Note proposée par comparaison avec le corrigé ; indice IA : à partir de ' . (int) mciea_dn_opt( 'seuil_ia' ) . ' / 100, 0 proposé. Rien n\'est publié à l\'élève avant votre validation. <a href="' . esc_url( admin_url( 'admin.php?page=mciea-corriges' ) ) . '">Corrigés et modèles</a></p>'
			. mciea_dn_tableau_correction( 30 ) . '</section>'; // phpcs:ignore
	}
	$q = get_posts( array( 'post_type' => MCIEA_CPT, 'post_status' => 'private', 'author' => $u->ID, 'posts_per_page' => 100, 'meta_query' => array( array( 'key' => '_mciea_devoir', 'value' => 1 ) ), 'mciea_devoirs' => 1, 'suppress_filters' => false ) ); // phpcs:ignore
	$pro = function_exists( 'mcie_promo_label' ) ? mcie_promo_label( $u->ID ) : '';
	echo '<section class="panel profile-sec" id="mciea-notes"><h2>Mes notes</h2>' . ( $pro ? '<p class="muted">Promotion : ' . esc_html( $pro ) . '</p>' : '' );
	if ( ! $q ) { echo '<p class="muted">Aucun devoir déposé pour l\'instant.</p></section>'; return; }
	echo '<div class="adm-table"><table><thead><tr><th>Devoir</th><th>Portail</th><th>Déposé le</th><th>Note</th><th>Commentaire</th></tr></thead><tbody>';
	$som = 0; $nb = 0;
	foreach ( $q as $p ) {
		$s = (string) get_post_meta( $p->ID, '_mciea_note_statut', true ); $bar = (float) get_post_meta( $p->ID, '_mciea_note_bareme', true ); $bar = $bar ? $bar : 20;
		$n = 'validee' === $s ? (float) get_post_meta( $p->ID, '_mciea_note', true ) : null;
		if ( null !== $n ) { $som += 20 * $n / $bar; $nb++; }
		echo '<tr><td>' . esc_html( (string) get_post_meta( $p->ID, '_mciea_devoir_titre', true ) ) . '</td><td>' . esc_html( mciea_devoirs_portails()[ (string) get_post_meta( $p->ID, '_mciea_devoir_portail', true ) ] ?? '' ) . '</td><td>' . esc_html( get_the_date( 'd/m/Y', $p ) ) . '</td><td><b>' . esc_html( null === $n ? 'En cours de correction' : str_replace( '.', ',', (string) $n ) . ' / ' . $bar ) . '</b></td><td>' . esc_html( null === $n ? '' : (string) get_post_meta( $p->ID, '_mciea_note_commentaire', true ) ) . '</td></tr>';
	}
	echo '</tbody></table></div>' . ( $nb ? '<p><b>Moyenne : ' . esc_html( str_replace( '.', ',', (string) round( $som / $nb, 2 ) ) ) . ' / 20</b> (' . (int) $nb . ' devoir(s) noté(s))</p>' : '' ) . '</section>';
}, 20 );

/* ------------------------------------------------------------------ */
/* Administration : Corrigés et modèles                                */
/* ------------------------------------------------------------------ */
add_action( 'admin_menu', function () {
	if ( ! mciea_dn_correcteur() ) { return; }
	add_submenu_page( 'mciea-devoirs', 'Corrigés et modèles', 'Corrigés et modèles', 'read', 'mciea-corriges', 'mciea_dn_page_corriges' );
	add_submenu_page( 'mciea-devoirs', 'Corrections et notes', 'Corrections et notes', 'read', 'mciea-corrections', function () { echo '<div class="wrap"><h1>Corrections et notes</h1>' . mciea_dn_flash() . mciea_dn_tableau_correction( 200 ) . '</div>'; } ); // phpcs:ignore
}, 20 );
function mciea_dn_page_corriges() {
	if ( ! mciea_dn_correcteur() ) { wp_die( 'Accès refusé.' ); }
	$l = mciea_dn_corriges(); $e = sanitize_key( $_GET['cid'] ?? '' ); $c = $e && isset( $l[ $e ] ) ? $l[ $e ] : array( 'portail' => '', 'devoir' => '', 'bareme' => 20, 'criteres' => '', 'corrige' => '', 'modele' => mciea_dn_modele_defaut() ); // phpcs:ignore
	echo '<div class="wrap"><h1>Corrigés et modèles de devoirs</h1>' . mciea_dn_flash(); // phpcs:ignore
	echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Portail</th><th>Devoir</th><th>Barème</th><th>Points attendus</th><th></th></tr></thead><tbody>';
	foreach ( $l as $k => $x ) { echo '<tr><td>' . esc_html( mciea_devoirs_portails()[ $x['portail'] ] ?? 'Tous' ) . '</td><td>' . esc_html( $x['devoir'] ) . '</td><td>' . esc_html( $x['bareme'] ) . '</td><td>' . (int) count( array_filter( preg_split( '/\r\n|\r|\n/', $x['criteres'] ) ) ) . '</td><td><a href="' . esc_url( admin_url( 'admin.php?page=mciea-corriges&cid=' . $k ) ) . '">Modifier</a></td></tr>'; }
	if ( ! $l ) { echo '<tr><td colspan="5">Aucun corrigé : ajoutez-en un ci-dessous pour que les devoirs soient notés automatiquement.</td></tr>'; }
	echo '</tbody></table><h2>' . ( $e ? 'Modifier le corrigé' : 'Nouveau corrigé' ) . '</h2>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="max-width:900px;display:grid;gap:10px"><input type="hidden" name="action" value="mciea_dn"><input type="hidden" name="op" value="corrige"><input type="hidden" name="cid" value="' . esc_attr( $e ) . '">' . wp_nonce_field( 'mciea_dn', '_wpnonce', true, false ); // phpcs:ignore
	echo '<label>Portail <select name="portail"><option value="">Tous les portails</option>'; foreach ( mciea_devoirs_portails() as $k => $x ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $c['portail'], $k, false ) . '>' . esc_html( $x ) . '</option>'; } echo '</select></label>';
	echo '<label>Devoir (titre tel qu\'il est déposé, ex. « Devoir n° 3 – Support ITIL 4 ») <input class="large-text" name="devoir" required value="' . esc_attr( $c['devoir'] ) . '"></label>';
	echo '<label>Barème <input type="number" name="bareme" min="1" max="100" step="0.5" value="' . esc_attr( $c['bareme'] ) . '"></label>';
	echo '<label>Points attendus — une ligne par point, poids facultatif après « | » (ex. « Matrice impact urgence priorité | 3 »)<textarea class="large-text code" name="criteres" rows="8">' . esc_textarea( $c['criteres'] ) . '</textarea></label>';
	echo '<label>Corrigé rédigé (sert aussi à mesurer la proximité du devoir)<textarea class="large-text" name="corrige" rows="8">' . esc_textarea( $c['corrige'] ) . '</textarea></label>';
	echo '<label>Modèle de devoir — sections « ## Titre » suivies de la consigne (devoir en ligne et fichier Word)<textarea class="large-text code" name="modele" rows="10">' . esc_textarea( $c['modele'] ) . '</textarea></label>';
	echo '<p><button class="button button-primary">Enregistrer</button> ' . ( $e ? '<button class="button" name="supprimer" value="1" onclick="return confirm(\'Supprimer ce corrigé ?\');">Supprimer</button>' : '' ) . '</p></form>';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<h2>Réglages</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="max-width:900px;display:grid;gap:8px"><input type="hidden" name="action" value="mciea_dn"><input type="hidden" name="op" value="reglages">' . wp_nonce_field( 'mciea_dn', '_wpnonce', true, false ); // phpcs:ignore
		echo '<label>Seuil de l\'indice IA (0 proposé au-dessus) <input type="number" name="seuil_ia" min="10" max="100" value="' . esc_attr( mciea_dn_opt( 'seuil_ia' ) ) . '"></label>';
		echo '<label><input type="checkbox" name="auto" value="1"' . checked( mciea_dn_opt( 'auto' ), 1, false ) . '> Publier les notes calculées sans validation (déconseillé : la note automatique est une estimation)</label>';
		echo '<label>Dossier partagé « correction » sur le NAS (chemin vu par le serveur web) <input class="regular-text code" name="nas" value="' . esc_attr( mciea_dn_opt( 'nas' ) ) . '"></label>';
		$b = (string) mciea_dn_opt( 'nas' );
		echo '<p>' . ( is_dir( $b ) && wp_is_writable( $b ) ? '✅ Dossier accessible en écriture.' : '⚠️ Dossier absent ou non accessible : dans DSM › Panneau de configuration › Dossier partagé, créez « correction » puis donnez la lecture / écriture au groupe http (Web Station).' ) . '</p>';
		echo '<p><button class="button">Enregistrer les réglages</button></p></form>';
	}
	echo '</div>';
}

/* ------------------------------------------------------------------ */
/* Modèle de devoir (Word) et page « Remplir mon devoir en ligne »     */
/* ------------------------------------------------------------------ */
function mciea_dn_modele_pour( $portail, $devoir ) { $c = mciea_dn_corrige_pour( $portail, $devoir ); return $c && trim( $c['modele'] ) ? $c['modele'] : mciea_dn_modele_defaut(); }
/** Sections d'un modèle : array( array( titre, consigne ) ) */
function mciea_dn_sections( $modele ) {
	$out = array(); $cur = null;
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $modele ) as $l ) {
		if ( preg_match( '/^#{1,3}\s*(.+)$/', trim( $l ), $m ) ) { if ( $cur ) { $out[] = $cur; } $cur = array( trim( $m[1] ), '' ); }
		elseif ( $cur ) { $cur[1] = trim( $cur[1] . ' ' . trim( $l ) ); }
	}
	if ( $cur ) { $out[] = $cur; }
	return $out ? $out : array( array( 'Devoir', '' ) );
}
add_action( 'admin_post_mciea_dn_modele', function () {
	$port = sanitize_key( $_GET['portail'] ?? '' ); $dev = sanitize_text_field( wp_unslash( $_GET['devoir'] ?? '' ) ); // phpcs:ignore
	$h = '<html><head><meta charset="utf-8"><title>Modèle de devoir</title></head><body style="font-family:Calibri,Arial"><h1>' . esc_html( $dev ? $dev : 'Devoir' ) . '</h1><p>' . esc_html( mciea_devoirs_portails()[ $port ] ?? '' ) . '</p>';
	foreach ( mciea_dn_sections( mciea_dn_modele_pour( $port, $dev ) ) as $s ) { $h .= '<h2>' . esc_html( $s[0] ) . '</h2><p style="color:#666"><i>' . esc_html( $s[1] ) . '</i></p><p>&nbsp;</p><p>&nbsp;</p>'; }
	nocache_headers();
	header( 'Content-Type: application/msword; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="modele-devoir' . ( $port ? '-' . $port : '' ) . '.doc"' );
	echo $h . '</body></html>'; // phpcs:ignore
	exit;
} );
function mciea_dn_ligne_url( $portail = '', $devoir = '' ) { return add_query_arg( array_filter( array( 'portail' => $portail, 'devoir' => $devoir ) ), home_url( '/devoir-en-ligne/' ) ); }
add_action( 'init', function () {
	add_rewrite_rule( '^devoir-en-ligne/?$', 'index.php?mciea_devoir_ligne=1', 'top' );
	if ( '1' !== get_option( 'mciea_dn_rw' ) ) { flush_rewrite_rules( false ); update_option( 'mciea_dn_rw', '1' ); }
} );
add_filter( 'query_vars', function ( $v ) { $v[] = 'mciea_devoir_ligne'; return $v; } );
add_action( 'template_redirect', function () {
	if ( '1' !== (string) get_query_var( 'mciea_devoir_ligne' ) ) { return; }
	if ( ! is_user_logged_in() ) { auth_redirect(); }
	global $wp_query; $wp_query->is_404 = false; status_header( 200 ); nocache_headers();
	$uid  = get_current_user_id();
	$port = sanitize_key( $_GET['portail'] ?? '' ); $port = $port ? $port : mciea_devoirs_portail_compte( $uid ); // phpcs:ignore
	$dev  = sanitize_text_field( wp_unslash( $_GET['devoir'] ?? '' ) ); // phpcs:ignore
	get_header();
	echo '<div class="wrap"><h1>Remplir mon devoir en ligne</h1>' . mciea_devoir_notice(); // phpcs:ignore
	echo '<form method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-bottom:14px"><label>Portail <select name="portail">'; foreach ( mciea_devoirs_portails() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $port, $k, false ) . '>' . esc_html( $l ) . '</option>'; } echo '</select></label><label>Devoir <input name="devoir" list="dn-devoirs" value="' . esc_attr( $dev ) . '" placeholder="Devoir n° 3 – …"></label><datalist id="dn-devoirs">';
	foreach ( mciea_dn_corriges() as $x ) { if ( ! $x['portail'] || $x['portail'] === $port ) { echo '<option value="' . esc_attr( $x['devoir'] ) . '">'; } }
	echo '</datalist><button class="btn">Afficher le modèle</button> <a class="btn" href="' . esc_url( add_query_arg( array( 'action' => 'mciea_dn_modele', 'portail' => $port, 'devoir' => $dev ), admin_url( 'admin-post.php' ) ) ) . '">📄 Télécharger le modèle (Word)</a></form>';
	echo '<form class="panel" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:grid;gap:12px"><input type="hidden" name="action" value="mciea_devoir_ligne"><input type="hidden" name="portail" value="' . esc_attr( $port ) . '">' . wp_nonce_field( 'mciea_devoir', '_mciea_dv', true, false ); // phpcs:ignore
	echo '<label><b>Devoir</b><input name="devoir" required maxlength="120" value="' . esc_attr( $dev ) . '"></label>';
	foreach ( mciea_dn_sections( mciea_dn_modele_pour( $port, $dev ) ) as $i => $s ) { echo '<label><b>' . esc_html( $s[0] ) . '</b>' . ( $s[1] ? '<small class="muted" style="display:block">' . esc_html( $s[1] ) . '</small>' : '' ) . '<input type="hidden" name="titres[' . (int) $i . ']" value="' . esc_attr( $s[0] ) . '"><textarea name="sections[' . (int) $i . ']" rows="6" required></textarea></label>'; }
	echo '<p class="muted">Rédigez avec vos propres mots : chaque devoir est comparé au corrigé et vérifié (provenance IA). Un devoir produit par une IA est noté 0 après vérification par le correcteur.</p><p><button class="btn primary" type="submit">📤 Envoyer mon devoir</button></p></form></div>';
	get_footer();
	exit;
} );
add_action( 'admin_post_nopriv_mciea_devoir_ligne', function () { auth_redirect(); } );
add_action( 'admin_post_mciea_devoir_ligne', function () {
	check_admin_referer( 'mciea_devoir', '_mciea_dv' );
	$u = wp_get_current_user();
	$port = sanitize_key( wp_unslash( $_POST['portail'] ?? '' ) ); // phpcs:ignore
	$dev  = mb_substr( sanitize_text_field( wp_unslash( $_POST['devoir'] ?? '' ) ), 0, 120 ); // phpcs:ignore
	$t = ''; $tit = (array) ( $_POST['titres'] ?? array() ); // phpcs:ignore
	foreach ( (array) ( $_POST['sections'] ?? array() ) as $i => $s ) { $t .= '## ' . sanitize_text_field( wp_unslash( $tit[ $i ] ?? '' ) ) . "\n" . sanitize_textarea_field( wp_unslash( $s ) ) . "\n\n"; } // phpcs:ignore
	$back = mciea_dn_ligne_url( $port, $dev );
	if ( '' === $dev || strlen( trim( $t ) ) < 20 ) { wp_safe_redirect( add_query_arg( 'devoir_err', 'devoir', $back ) ); exit; }
	$plab = mciea_devoirs_portails()[ $port ] ?? 'Portail non précisé';
	$id = mciea_creer_ticket( array( 'nom' => $u->display_name ? $u->display_name : $u->user_login, 'email' => $u->user_email, 'sujet' => 'Dépôt de devoir – ' . $plab . ' – ' . $dev, 'message' => "Devoir rempli en ligne\n\nÉlève : " . $u->display_name . ' (' . $u->user_login . ")\nPortail : $plab\nDevoir : $dev", 'source' => 'Devoir en ligne (' . $plab . ')', 'type' => 'demande', 'cat' => MCIEA_DEVOIRS_CAT ) );
	if ( is_wp_error( $id ) ) { wp_safe_redirect( add_query_arg( 'devoir_err', 'ticket', $back ) ); exit; }
	if ( ! (int) get_post_field( 'post_author', $id ) ) { wp_update_post( array( 'ID' => $id, 'post_author' => $u->ID ) ); }
	foreach ( array( '_mciea_devoir' => 1, '_mciea_devoir_portail' => $port, '_mciea_devoir_titre' => $dev, '_mciea_source' => 'devoir', '_mciea_devoir_texte' => mb_substr( $t, 0, 200000 ) ) as $k => $v ) { update_post_meta( $id, $k, $v ); }
	do_action( 'mciea_devoir_depose', $id );
	wp_safe_redirect( add_query_arg( 'devoir_ok', rawurlencode( (string) get_post_meta( $id, '_mciea_num', true ) ), $back ) );
	exit;
} );

/* Premier corrigé fourni : devoir n° 3 du portail SIO 2 – SISR (ITIL 4). Les formateurs ajoutent les autres. */
add_action( 'init', function () {
	if ( get_option( 'mciea_corriges_seed' ) ) { return; }
	$l = mciea_dn_corriges();
	$l['c-sio2-d3'] = array(
		'portail' => 'sio2', 'devoir' => 'Devoir n° 3 – Support et demandes de services selon ITIL 4', 'bareme' => 20, 'maj' => current_time( 'mysql' ),
		'criteres' => "Catalogue de services de l'entreprise | 2\nAccords de niveau de service SLA et OLA | 2\nMatrice impact urgence priorité | 2\nIncidents et demandes enregistrés dans GLPI | 2\nModèles de tickets et catégories GLPI | 1\nTraitement des tickets T01 à T08 | 2\nGestion des problèmes : 5 pourquoi et diagramme d'Ishikawa | 2\nDemande de changement RFC et comité CAB | 2\nBase de connaissances : articles rédigés | 2\nIndicateurs KPI et revue de service | 2\nAmélioration continue | 1",
		'corrige'  => "Le centre de services d'INFRAMCIE s'appuie sur ITIL 4. Le catalogue de services décrit chaque service (messagerie, poste de travail, réseau, applications) avec son responsable et ses niveaux de service. Les SLA fixent les délais de prise en charge et de résolution selon la priorité, calculée par la matrice impact × urgence ; les OLA engagent les équipes internes. Dans GLPI, les incidents et les demandes sont enregistrés avec des catégories et des modèles ; les tickets T01 à T08 sont qualifiés, priorisés, traités, documentés et clôturés. Un incident récurrent ouvre un problème : analyse des causes avec les 5 pourquoi et le diagramme d'Ishikawa, solution de contournement puis correction définitive. La correction passe par une demande de changement (RFC) évaluée en comité consultatif (CAB), avec plan de retour arrière. Les solutions alimentent la base de connaissances. Les indicateurs (taux de résolution au premier niveau, respect des SLA, délai moyen, satisfaction) sont présentés en revue de service et conduisent à des actions d'amélioration continue.",
		'modele'   => "## En-tête\nNoms du binôme, classe, établissement, date.\n## 1. Catalogue de services et SLA\nCatalogue, matrice impact × urgence, SLA et OLA.\n## 2. Incidents et demandes dans GLPI\nCatégories, modèles, traitement des tickets T01 à T08 (captures).\n## 3. Problème et changement\nAnalyse 5 pourquoi et Ishikawa, RFC, passage en CAB, retour arrière.\n## 4. Base de connaissances et indicateurs\nArticles rédigés, KPI, revue de service, améliorations.\n## 5. Conclusion\nBilan, difficultés, sources.",
	);
	update_option( 'mciea_corriges', $l, false );
	update_option( 'mciea_corriges_seed', 1, false );
}, 30 );

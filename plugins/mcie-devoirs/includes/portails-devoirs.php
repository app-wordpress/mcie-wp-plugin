<?php
/**
 * 1.2.0 — Devoirs des portails (SIO SISR et SLAM, Bachelor, Master 1 et Master 2) rendus en ligne.
 *
 *  - Liste déroulante « Choisir le devoir à rendre » : les devoirs du ou des portails du profil du compte
 *    (promotion de la fiche : SISR 1, SLAM 2, Bachelor SSR, Master 1 Cybersécurité…). Le choix ouvre le formulaire
 *    de remise ; le devoir est créé au premier choix (un par portail et par numéro, partagé par la promotion).
 *  - En-tête de la copie : nom, prénom, classe, établissement, date et binôme éventuel (bouton « + Ajouter un binôme »,
 *    choix parmi les comptes du même portail). Le binôme voit la copie dans « Mes devoirs ».
 * Liste des devoirs : fichier data/devoirs-portails.json du thème INFRAMCIE (2.97.0 et suivants).
 */
defined( 'ABSPATH' ) || exit;

/** Libellés des portails (complète la liste SIO d'origine) */
add_filter( 'mcied_portails', function ( $p ) {
	$p += array(
		'bssr' => 'Bachelor · SSR', 'bweb' => 'Bachelor · Web', 'bdev' => 'Bachelor · Développeur', 'bia' => 'Bachelor · Chef de projet IA', 'bcyber' => 'Bachelor · Cybersécurité',
	);
	foreach ( array( 1, 2 ) as $n ) {
		foreach ( array( 'cyber' => 'Cybersécurité', 'dev' => 'Développement d\'applications', 'web' => 'Développement web', 'ssr' => 'Sécurité des systèmes et réseaux', 'ia' => 'Intelligence artificielle' ) as $k => $l ) {
			$p[ 'm' . $n . $k ] = 'Master ' . $n . ' · ' . $l;
		}
	}
	return $p;
} );

/** Profil (promotion) → portail des devoirs */
function mcied_portail_du_profil( $promo ) {
	$m = array( 'sisr1' => 'sio1-sisr', 'sisr2' => 'sio2-sisr', 'slam1' => 'sio1-slam', 'slam2' => 'sio2-slam' );
	$promo = sanitize_key( (string) $promo );
	if ( isset( $m[ $promo ] ) ) { return $m[ $promo ]; }
	return preg_match( '/^(b(ssr|web|dev|ia|cyber)|m[12](cyber|dev|web|ssr|ia))$/', $promo ) ? $promo : '';
}

/* Portails du compte : aussi d'après le profil de la fiche (méta mcie_promo du thème) */
add_filter( 'mcied_portails_compte', function ( $p, $uid ) {
	$k = mcied_portail_du_profil( get_user_meta( $uid, 'mcie_promo', true ) );
	if ( '' !== $k ) { $p[] = $k; }
	return array_values( array_unique( $p ) );
}, 10, 2 );

/** Devoirs des portails (fichier du thème) : portail => array( famille, dir, devoirs[ n, titre, pdf ] ) */
function mcied_devoirs_portails() {
	static $l = null;
	if ( null !== $l ) { return $l; }
	$f = get_template_directory() . '/data/devoirs-portails.json';
	$j = is_readable( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null; // phpcs:ignore
	return $l = is_array( $j ) ? $j : array();
}

/** Adresse de l'énoncé PDF d'un devoir de portail (servi par le thème après contrôle du compte) */
function mcied_pdf_portail( $portail, $pdf ) {
	if ( '' === (string) $pdf ) { return ''; }
	$p = mcied_devoirs_portails()[ $portail ] ?? null;
	if ( ! $p ) { return ''; }
	$dir = basename( (string) $p['dir'] );
	if ( 'master' === $p['famille'] && function_exists( 'mcie_master_file_url' ) ) { return mcie_master_file_url( $dir, $pdf ); }
	if ( 'bachelor' === $p['famille'] && function_exists( 'mcie_bachelor_file_url' ) ) { return mcie_bachelor_file_url( $dir, $pdf ); }
	if ( 'slam' === $p['famille'] && function_exists( 'mcie_slam_file_url' ) ) { return mcie_slam_file_url( $dir, $pdf ); }
	return '';
}

/** Devoir (post) d'un portail et d'un numéro : retrouvé ou créé (publié, attribué au portail) */
function mcied_devoir_portail( $portail, $n ) {
	$ref = $portail . '#' . (int) $n;
	$ex  = get_posts( array( 'post_type' => 'mcied_devoir', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_mcied_ref_portail', 'meta_value' => $ref ) ); // phpcs:ignore
	if ( $ex ) { return (int) $ex[0]; }
	$dv = null;
	foreach ( (array) ( mcied_devoirs_portails()[ $portail ]['devoirs'] ?? array() ) as $x ) { if ( (int) $x['n'] === (int) $n ) { $dv = $x; break; } }
	if ( ! $dv ) { return 0; }
	$nom = mcied_portails()[ $portail ] ?? $portail;
	$id  = wp_insert_post( wp_slash( array(
		'post_type' => 'mcied_devoir', 'post_status' => 'publish', 'post_author' => (int) get_option( 'mcied_auteur_portails', 1 ),
		'post_title' => $nom . ' · Devoir n° ' . (int) $n . ' – ' . $dv['titre'],
		'post_content' => '<p>Devoir n° ' . (int) $n . ' du portail ' . esc_html( $nom ) . ( ! empty( $dv['projet'] ) ? ' (projet « ' . esc_html( $dv['projet'] ) . ' »)' : '' ) . '. L\'énoncé complet (contexte, déroulement, travail demandé, livrables, barème) est dans le PDF.</p>',
	) ) );
	if ( ! $id || is_wp_error( $id ) ) { return 0; }
	foreach ( array( 'statut' => 'publie', 'echeance' => 0, 'ouverture' => 0, 'cibles_portails' => array( $portail ), 'portails' => array( $portail ), 'note_sur' => 20, 'duree' => '1 mois', 'modalite' => 'binôme', 'pdf' => mcied_pdf_portail( $portail, $dv['pdf'] ?? '' ), 'tous' => 0 ) as $k => $v ) { mcied_set_meta( $id, $k, $v ); }
	update_post_meta( $id, '_mcied_ref_portail', $ref );
	mcied_log( 'Devoir de portail ouvert à la remise en ligne', $id, $ref );
	return (int) $id;
}

/** Portails proposés à un compte (profil ; enseignants : tous) */
function mcied_portails_proposes( $uid ) {
	$tous = array_keys( mcied_devoirs_portails() );
	return mcied_est_enseignant( $uid ) ? $tous : array_values( array_intersect( mcied_portails_compte( $uid ), $tous ) );
}

/** Liste déroulante « Choisir le devoir à rendre » */
function mcied_selecteur_html( $uid, $courant = '' ) {
	$ps = mcied_portails_proposes( $uid );
	$h  = '<form class="bloc mcied-choix" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mcied_choisir">' . wp_nonce_field( 'mcied_choisir', '_mcied', true, false );
	$h .= '<p><label for="mcied-choix"><strong>Remplir mon devoir en ligne</strong> — choisissez le devoir à rendre</label></p>';
	if ( ! $ps ) {
		$prof = function_exists( 'mcie_profile_url' ) ? mcie_profile_url() : home_url( '/profil/' );
		return $h . '<p class="muted">Votre profil n\'indique pas encore de promotion (SISR, SLAM, Bachelor ou Master). Indiquez-la dans <a href="' . esc_url( $prof ) . '">Mon profil</a> ou demandez-la à votre formateur : la liste des devoirs de votre portail s\'affichera ici.</p></form>';
	}
	$h .= '<p><input type="search" class="mcied-filtre" data-cible="mcied-choix" placeholder="Rechercher un devoir : numéro, titre, mot-clé…" autocomplete="off" style="width:100%;max-width:560px"></p>';
	$h .= '<select id="mcied-choix" name="choix" required style="max-width:100%" onchange="if(this.value){this.form.submit();}"><option value="">— Choisir un devoir —</option>';
	foreach ( $ps as $p ) {
		$h .= '<optgroup label="' . esc_attr( mcied_portails()[ $p ] ?? $p ) . '">';
		foreach ( (array) ( mcied_devoirs_portails()[ $p ]['devoirs'] ?? array() ) as $d ) { $v = $p . '#' . (int) $d['n']; $h .= '<option value="' . esc_attr( $v ) . '"' . selected( $v, $courant, false ) . '>' . esc_html( 'Devoir n° ' . (int) $d['n'] . ' – ' . $d['titre'] ) . '</option>'; }
		$h .= '</optgroup>';
	}
	return $h . '</select> <noscript><button class="btn">Ouvrir le formulaire</button></noscript>' . mcied_filtre_js() . '<p class="muted" style="margin:.5em 0 0">Dès que vous choisissez un devoir, son formulaire s\'ouvre avec l\'énoncé correspondant. La liste correspond à votre profil (' . esc_html( implode( ', ', array_map( function ( $p ) { return mcied_portails()[ $p ] ?? $p; }, $ps ) ) ) . ').</p></form>';
}

add_action( 'admin_post_mcied_choisir', function () {
	check_admin_referer( 'mcied_choisir', '_mcied' );
	$uid = get_current_user_id();
	list( $p, $n ) = array_pad( explode( '#', sanitize_text_field( wp_unslash( $_POST['choix'] ?? '' ) ), 2 ), 2, '' ); // phpcs:ignore
	if ( ! $uid || ! in_array( $p, mcied_portails_proposes( $uid ), true ) ) { wp_die( 'Ce devoir ne correspond pas à votre profil.', 403 ); }
	$id = mcied_devoir_portail( $p, (int) $n );
	if ( ! $id ) { wp_die( 'Devoir introuvable.', 404 ); }
	wp_safe_redirect( mcied_url_eleve( $id ) );
	exit;
} );

/** Lien « Remplir ce devoir en ligne » des portails : ?mcied_choisir=portail&n=3 (ou &pdf=devoirs/devoir3.pdf) */
add_action( 'template_redirect', function () {
	if ( empty( $_GET['mcied_choisir'] ) ) { return; } // phpcs:ignore
	$p = sanitize_key( wp_unslash( $_GET['mcied_choisir'] ) ); // phpcs:ignore
	if ( ! is_user_logged_in() ) { auth_redirect(); }
	$n = (int) ( $_GET['n'] ?? 0 ); // phpcs:ignore
	$pdf = ltrim( sanitize_text_field( wp_unslash( $_GET['pdf'] ?? '' ) ), '/' ); // phpcs:ignore
	if ( ! $n && $pdf ) { foreach ( (array) ( mcied_devoirs_portails()[ $p ]['devoirs'] ?? array() ) as $x ) { if ( '' !== $x['pdf'] && $x['pdf'] === $pdf ) { $n = (int) $x['n']; break; } } }
	if ( ! in_array( $p, mcied_portails_proposes( get_current_user_id() ), true ) ) { wp_safe_redirect( add_query_arg( array( 'mcied_msg' => 'profil' ), mcied_url_eleve() ) ); exit; }
	$id = $n ? mcied_devoir_portail( $p, $n ) : 0;
	wp_safe_redirect( $id ? mcied_url_eleve( $id ) : mcied_url_eleve() );
	exit;
}, 1 );

/** Clé « portail#n » d'un devoir créé depuis un portail */
function mcied_ref_de( $d ) { return (string) get_post_meta( $d, '_mcied_ref_portail', true ); }

/* ---------------- En-tête de la copie ---------------- */

/** Comptes proposés comme binôme : même portail que l'élève (200 au plus) */
function mcied_binomes_possibles( $uid, $devoir ) {
	$ps  = array_unique( array_merge( (array) mcied_meta( $devoir, 'cibles_portails' ), mcied_portails_compte( $uid ) ) );
	$out = array();
	foreach ( get_users( array( 'number' => 800, 'fields' => array( 'ID', 'display_name' ), 'orderby' => 'display_name', 'exclude' => array( $uid ) ) ) as $u ) {
		if ( array_intersect( $ps, mcied_portails_compte( $u->ID ) ) ) { $out[ (int) $u->ID ] = $u->display_name; }
		if ( count( $out ) >= 200 ) { break; }
	}
	return $out;
}

/** Champs de l'en-tête (formulaire de remise) */
function mcied_entete_html( $d, $uid ) {
	$u     = get_userdata( $uid );
	$promo = (string) get_user_meta( $uid, 'mcie_promo', true );
	$cl    = function_exists( 'mcie_signup_profiles_all' ) ? ( mcie_signup_profiles_all()[ $promo ] ?? '' ) : '';
	$cl    = trim( $cl . ( get_user_meta( $uid, 'mcie_classe', true ) ? ' · ' . get_user_meta( $uid, 'mcie_classe', true ) : '' ), ' ·' );
	$eco   = function_exists( 'mcie_ecole_get' ) ? (string) mcie_ecole_get( $uid ) : (string) get_user_meta( $uid, 'mcie_ecole', true );
	$bin   = mcied_binomes_possibles( $uid, $d );
	$opt   = '<option value="">— Choisir —</option>'; foreach ( $bin as $id => $n ) { $opt .= '<option value="' . (int) $id . '">' . esc_html( $n ) . '</option>'; }
	$h  = '<fieldset class="mcied-entete" style="border:1px solid #d0d7de;border-radius:10px;padding:12px 14px;margin:0 0 14px"><legend><strong>En-tête de la copie</strong></legend>';
	$h .= '<p style="margin:0 0 10px"><strong>Devoir :</strong> ' . esc_html( get_the_title( $d ) ) . '</p><input type="hidden" name="entete[devoir]" value="' . esc_attr( get_the_title( $d ) ) . '">';
	$h .= '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px">';
	foreach ( array( 'nom' => array( 'Nom', $u->last_name ), 'prenom' => array( 'Prénom', $u->first_name ) ) as $k => $f ) {
		$h .= '<label>' . esc_html( $f[0] ) . '<br><input name="entete[' . $k . ']" value="' . esc_attr( $f[1] ) . '" required style="width:100%"></label>';
	}
	/* 1.2.0 : listes déroulantes Classe (profils et classes du site) et Établissement (écoles Bac+1 à Bac+5), valeur du profil présélectionnée */
	$classes = array();
	if ( function_exists( 'mcie_signup_profiles_all' ) ) { foreach ( mcie_signup_profiles_all() as $lib ) { $classes[] = $lib; } }
	if ( function_exists( 'mcie_classes_sio' ) ) { $classes = array_merge( $classes, mcie_classes_sio() ); }
	$classes = array_values( array_unique( array_filter( array_merge( array( $cl ), $classes ) ) ) );
	$h .= '<label>Classe<br><select name="entete[classe]" required style="width:100%"><option value="">— Choisir —</option>';
	foreach ( $classes as $c ) { $h .= '<option' . selected( $c, $cl, false ) . '>' . esc_html( $c ) . '</option>'; }
	$h .= '</select></label>';
	$etabs = function_exists( 'mcie_etablissements_sio' ) ? mcie_etablissements_sio() : array();
	$h .= '<label>Établissement<br><input name="entete[etablissement]" list="mcied-etabs" value="' . esc_attr( $eco ) . '" required autocomplete="off" placeholder="Tapez pour chercher dans la liste" style="width:100%"></label><datalist id="mcied-etabs">';
	foreach ( $etabs as $e ) { $h .= '<option value="' . esc_attr( $e ) . '">'; }
	$h .= '</datalist>';
	$h .= '<label>Date<br><input type="date" name="entete[date]" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" required style="width:100%"></label></div>';
	$h .= '<p style="margin:10px 0 0"><a class="btn sec" href="' . esc_url( mcied_url_word( $d ) ) . '">⬇ Modèle Word de la copie (en-tête prérempli)</a> <span class="muted">Remplissez-le puis joignez-le dans « Fichiers ».</span></p>';
	$h .= '<div class="mcied-binomes" style="margin-top:10px"><strong>Binôme éventuel</strong><div class="mcied-bin-liste"></div>';
	$h .= '<button type="button" class="btn sec mcied-bin-plus" title="Ajouter un camarade du même portail">+ Ajouter un binôme</button> <span class="muted">Laissez vide si vous travaillez seul. Le binôme verra la copie dans « Mes devoirs ».</span></div>';
	$h .= '<template class="mcied-bin-modele"><p style="margin:6px 0"><input type="search" class="mcied-filtre" placeholder="Rechercher un camarade (nom, prénom)" autocomplete="off" style="max-width:260px"> <select name="binomes[]" style="max-width:100%">' . $opt . '</select> <button type="button" class="btn sec mcied-bin-moins" aria-label="Retirer ce binôme">−</button></p></template>';
	$h .= '<script>(function(){var f=document.currentScript.closest(".mcied-entete"),l=f.querySelector(".mcied-bin-liste"),m=f.querySelector(".mcied-bin-modele");f.querySelector(".mcied-bin-plus").addEventListener("click",function(){if(l.children.length>=2){return;}l.appendChild(m.content.cloneNode(true));});l.addEventListener("click",function(e){if(e.target.classList.contains("mcied-bin-moins")){e.target.parentNode.remove();}});})();</script>';
	return $h . mcied_filtre_js() . '</fieldset>';
}

/** Moteur de recherche des listes : filtre les options d'une liste pendant la saisie (champ .mcied-filtre) */
function mcied_filtre_js() {
	static $fait = false;
	if ( $fait ) { return ''; }
	$fait = true;
	return '<script>document.addEventListener("input",function(e){var f=e.target;if(!f.classList||!f.classList.contains("mcied-filtre")){return;}var s=f.dataset.cible?document.getElementById(f.dataset.cible):f.parentNode.querySelector("select");if(!s){return;}var q=f.value.toLowerCase().normalize("NFD").replace(/[\\u0300-\\u036f]/g,""),first=null;[].forEach.call(s.querySelectorAll("option"),function(o){if(!o.value){return;}var ok=!q||o.textContent.toLowerCase().normalize("NFD").replace(/[\\u0300-\\u036f]/g,"").indexOf(q)>=0;o.hidden=!ok;o.disabled=!ok;if(ok&&!first){first=o;}});[].forEach.call(s.querySelectorAll("optgroup"),function(g){g.hidden=![].some.call(g.children,function(o){return !o.hidden;});});if(q&&first){s.value=first.value;}});</script>';
}

/** Enregistre l'en-tête d'une copie (appelé à la remise et au brouillon) */
function mcied_entete_enregistrer( $rid, $uid ) {
	$e = array();
	foreach ( array( 'devoir', 'nom', 'prenom', 'classe', 'etablissement', 'date' ) as $k ) { $e[ $k ] = mb_substr( sanitize_text_field( wp_unslash( $_POST['entete'][ $k ] ?? '' ) ), 0, 160 ); } // phpcs:ignore
	$b = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $_POST['binomes'] ?? array() ) ) ) ) ); // phpcs:ignore
	$ok = array_keys( mcied_binomes_possibles( $uid, (int) get_post_field( 'post_parent', $rid ) ) );
	$e['binomes'] = array_values( array_intersect( $b, $ok ) );
	update_post_meta( $rid, '_mcied_entete', $e );
	delete_post_meta( $rid, '_mcied_binome' );
	foreach ( $e['binomes'] as $x ) { add_post_meta( $rid, '_mcied_binome', $x ); }
}

/** En-tête affiché avec la copie */
function mcied_entete_affiche( $rid ) {
	$e = (array) get_post_meta( $rid, '_mcied_entete', true );
	if ( empty( $e['nom'] ) && empty( $e['prenom'] ) ) { return ''; }
	$bin = array_map( function ( $id ) { $u = get_userdata( (int) $id ); return $u ? $u->display_name : ''; }, (array) ( $e['binomes'] ?? array() ) );
	return '<p class="muted"><strong>' . esc_html( trim( ( $e['prenom'] ?? '' ) . ' ' . ( $e['nom'] ?? '' ) ) ) . '</strong> · ' . esc_html( implode( ' · ', array_filter( array( $e['classe'] ?? '', $e['etablissement'] ?? '', ! empty( $e['date'] ) ? wp_date( 'd/m/Y', strtotime( $e['date'] ) ) : '' ) ) ) ) . ( array_filter( $bin ) ? ' · Binôme : ' . esc_html( implode( ', ', array_filter( $bin ) ) ) : '' ) . '</p>';
}

/* ---------------- Modèle Word de la copie (1.2.0) ----------------
 * Copie .docx préremplie : devoir sélectionné, nom, prénom, classe, établissement, date et binôme éventuel
 * (lignes vides à compléter), puis les rubriques de réponse. Téléchargée depuis le formulaire de remise. */

/** Valeurs de l'en-tête d'un compte pour un devoir */
function mcied_entete_valeurs( $d, $uid ) {
	$u     = get_userdata( $uid );
	$promo = (string) get_user_meta( $uid, 'mcie_promo', true );
	$cl    = function_exists( 'mcie_signup_profiles_all' ) ? ( mcie_signup_profiles_all()[ $promo ] ?? '' ) : '';
	$cl    = trim( $cl . ( get_user_meta( $uid, 'mcie_classe', true ) ? ' · ' . get_user_meta( $uid, 'mcie_classe', true ) : '' ), ' ·' );
	$eco   = function_exists( 'mcie_ecole_get' ) ? (string) mcie_ecole_get( $uid ) : (string) get_user_meta( $uid, 'mcie_ecole', true );
	return array( 'Devoir' => get_the_title( $d ), 'Nom' => $u ? $u->last_name : '', 'Prénom' => $u ? $u->first_name : '', 'Classe' => $cl, 'Établissement' => $eco, 'Date' => wp_date( 'd/m/Y' ), 'Binôme éventuel' => '' );
}

function mcied_docx( $titre, $entete, $rubriques ) {
	$x  = function ( $t ) { return htmlspecialchars( (string) $t, ENT_XML1 | ENT_QUOTES, 'UTF-8' ); };
	$p  = function ( $t, $style = '', $b = false ) use ( $x ) { return '<w:p>' . ( $style ? '<w:pPr><w:pStyle w:val="' . $style . '"/></w:pPr>' : '' ) . '<w:r>' . ( $b ? '<w:rPr><w:b/></w:rPr>' : '' ) . '<w:t xml:space="preserve">' . $x( $t ) . '</w:t></w:r></w:p>'; };
	$cell = function ( $t, $w, $b, $fond = '' ) use ( $x ) { return '<w:tc><w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/>' . ( $fond ? '<w:shd w:val="clear" w:color="auto" w:fill="' . $fond . '"/>' : '' ) . '</w:tcPr><w:p><w:r>' . ( $b ? '<w:rPr><w:b/></w:rPr>' : '' ) . '<w:t xml:space="preserve">' . $x( $t ) . '</w:t></w:r></w:p></w:tc>'; };
	$bord = '<w:tblBorders>' . implode( '', array_map( function ( $s ) { return '<w:' . $s . ' w:val="single" w:sz="4" w:space="0" w:color="8C959F"/>'; }, array( 'top', 'left', 'bottom', 'right', 'insideH', 'insideV' ) ) ) . '</w:tblBorders>';
	$tab  = '<w:tbl><w:tblPr><w:tblW w:w="9638" w:type="dxa"/>' . $bord . '</w:tblPr><w:tblGrid><w:gridCol w:w="2600"/><w:gridCol w:w="7038"/></w:tblGrid>';
	foreach ( $entete as $k => $v ) { $tab .= '<w:tr>' . $cell( $k, 2600, true, 'EAF2FB' ) . $cell( '' !== $v ? $v : ' ', 7038, false ) . '</w:tr>'; }
	$tab .= '</w:tbl>';
	$body = $p( 'INFRAMCIE · Copie de devoir', 'Sous' ) . $p( $titre, 'Titre' ) . $tab . $p( '' );
	$body .= $p( 'Binôme éventuel : si vous travaillez à deux, indiquez le nom et le prénom de votre binôme ci-dessus (une seule copie par binôme, déposée par l\'un des deux, qui l\'ajoute avec le bouton « + Ajouter un binôme »).', 'Note' );
	foreach ( $rubriques as $r ) { $body .= $p( $r, 'Rub' ) . $p( 'Votre réponse…' ) . $p( '' ); }
	$body .= $p( 'Ne mettez jamais de mot de passe réel dans votre copie.', 'Note' );
	$doc = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $body . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr></w:body></w:document>';
	$sty = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/><w:sz w:val="22"/><w:lang w:val="fr-FR"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="120"/></w:pPr></w:pPrDefault></w:docDefaults>'
		. '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
		. '<w:style w:type="paragraph" w:styleId="Titre"><w:name w:val="Title"/><w:pPr><w:spacing w:after="200"/></w:pPr><w:rPr><w:b/><w:color w:val="0B3D91"/><w:sz w:val="34"/></w:rPr></w:style>'
		. '<w:style w:type="paragraph" w:styleId="Sous"><w:name w:val="Subtitle"/><w:rPr><w:caps/><w:color w:val="57606A"/><w:sz w:val="18"/></w:rPr></w:style>'
		. '<w:style w:type="paragraph" w:styleId="Rub"><w:name w:val="heading 1"/><w:pPr><w:keepNext/><w:spacing w:before="240" w:after="80"/><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:color w:val="0B3D91"/><w:sz w:val="26"/></w:rPr></w:style>'
		. '<w:style w:type="paragraph" w:styleId="Note"><w:name w:val="Note"/><w:rPr><w:i/><w:color w:val="57606A"/><w:sz w:val="18"/></w:rPr></w:style></w:styles>';
	$tmp = wp_tempnam( 'copie.docx' );
	$z   = new ZipArchive();
	$z->open( $tmp, ZipArchive::OVERWRITE );
	$z->addFromString( '[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>' );
	$z->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>' );
	$z->addFromString( 'word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>' );
	$z->addFromString( 'word/document.xml', $doc );
	$z->addFromString( 'word/styles.xml', $sty );
	$z->close();
	return $tmp;
}

/** Rubriques de la copie : critères du barème, sinon un plan standard */
function mcied_rubriques_copie( $d ) {
	$r = array();
	foreach ( (array) mcied_meta( $d, 'bareme' ) as $c ) { if ( ! empty( $c['libelle'] ) ) { $r[] = $c['libelle'] . ( ! empty( $c['points'] ) ? ' (' . $c['points'] . ' pts)' : '' ); } }
	return $r ? $r : array( '1. Contexte et objectifs', '2. Travail réalisé (étapes, commandes, captures)', '3. Tests et vérifications', '4. Difficultés rencontrées et solutions', '5. Conclusion et livrables' );
}

add_action( 'admin_post_mcied_modele_word', function () {
	$d   = (int) ( $_GET['devoir'] ?? 0 ); // phpcs:ignore
	$uid = get_current_user_id();
	check_admin_referer( 'mcied_word_' . $d );
	if ( 'mcied_devoir' !== get_post_type( $d ) || ( ! mcied_attribue( $d, $uid ) && ! mcied_est_enseignant() ) ) { wp_die( 'Devoir introuvable.', 404 ); }
	if ( ! class_exists( 'ZipArchive' ) ) { wp_die( 'Extension PHP zip absente sur le serveur.', 500 ); }
	$f = mcied_docx( get_the_title( $d ), mcied_entete_valeurs( $d, $uid ), mcied_rubriques_copie( $d ) );
	$nom = sanitize_file_name( 'Copie - ' . get_the_title( $d ) . ' - ' . wp_get_current_user()->display_name . '.docx' );
	nocache_headers();
	header( 'Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document' );
	header( 'Content-Disposition: attachment; filename="' . $nom . '"' );
	header( 'Content-Length: ' . filesize( $f ) );
	readfile( $f ); // phpcs:ignore
	@unlink( $f ); // phpcs:ignore
	exit;
} );

/** Lien du modèle Word d'un devoir */
function mcied_url_word( $d ) { return wp_nonce_url( admin_url( 'admin-post.php?action=mcied_modele_word&devoir=' . (int) $d ), 'mcied_word_' . (int) $d ); }

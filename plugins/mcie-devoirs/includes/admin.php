<?php
/**
 * MCIE Devoirs – administration (menu « Devoirs ») :
 * Tableau de bord · Devoirs · Modèles · Copies · Notes · Réglages · Journal.
 */
defined( 'ABSPATH' ) || exit;

/* ======================================================================
 * Menu
 * ==================================================================== */

add_action( 'admin_menu', function () {
	if ( ! mcied_est_enseignant() ) { return; }
	$cap = current_user_can( 'manage_options' ) ? 'manage_options' : 'read';
	$n   = count( get_posts( array( 'post_type' => 'mcied_rendu', 'post_status' => 'any', 'numberposts' => 99, 'fields' => 'ids', 'meta_query' => array( array( 'key' => '_mcied_statut_rendu', 'value' => array( 'corrige_ia', 'remis', 'erreur_ia' ), 'compare' => 'IN' ) ) ) ) );
	$b   = $n ? ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count">' . $n . '</span></span>' : '';
	add_menu_page( 'Devoirs', 'Devoirs' . $b, $cap, 'mcied', 'mcied_admin', 'dashicons-welcome-learn-more', 26 );
	foreach ( array( '' => 'Tableau de bord', 'devoirs' => 'Devoirs', 'modeles' => 'Modèles', 'rendus' => 'Copies' . $b, 'notes' => 'Notes', 'reglages' => 'Réglages', 'journal' => 'Journal' ) as $v => $l ) {
		if ( in_array( $v, array( 'reglages', 'journal' ), true ) && ! current_user_can( 'manage_options' ) ) { continue; }
		add_submenu_page( 'mcied', $l, $l, $cap, '' === $v ? 'mcied' : 'mcied&vue=' . $v, 'mcied_admin' );
	}
} );

/* Les sous-menus « mcied&vue=… » pointent vers admin.php?page=mcied&vue=… */
add_filter( 'submenu_file', function ( $sf, $pf ) {
	if ( 'mcied' === $pf && isset( $_GET['vue'] ) ) { $v = sanitize_key( $_GET['vue'] ); $v = 'devoir' === $v ? 'devoirs' : ( 'modele' === $v ? 'modeles' : ( 'rendu' === $v ? 'rendus' : $v ) ); return 'mcied&vue=' . $v; }
	return $sf;
}, 10, 2 );
add_action( 'admin_init', function () {
	global $submenu;
	if ( empty( $submenu['mcied'] ) ) { return; }
	foreach ( $submenu['mcied'] as $k => $it ) { if ( 0 === strpos( $it[2], 'mcied&vue=' ) ) { $submenu['mcied'][ $k ][2] = 'admin.php?page=' . $it[2]; } }
} );

function mcied_url( $vue = '', $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'mcied' ), $vue ? array( 'vue' => $vue ) : array(), $args ), admin_url( 'admin.php' ) );
}

function mcied_form_debut( $op, $extra = '' ) {
	return '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . $extra . '><input type="hidden" name="action" value="mcied"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">' . wp_nonce_field( 'mcied', '_mcied', true, false );
}

function mcied_bouton( $op, $champs, $label, $cls = 'button', $confirm = '' ) {
	$h = mcied_form_debut( $op, ' style="display:inline"' . ( $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : '' ) );
	foreach ( $champs as $k => $v ) { $h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">'; }
	return $h . '<button class="' . esc_attr( $cls ) . '">' . esc_html( $label ) . '</button></form>';
}

function mcied_flash( $type, $txt ) { set_transient( 'mcied_msg_' . get_current_user_id(), array( $type, $txt ), 120 ); }
function mcied_aller( $url, $type = '', $txt = '' ) { if ( $txt ) { mcied_flash( $type, $txt ); } wp_safe_redirect( $url ); exit; }

function mcied_date_input( $ts ) { return $ts ? wp_date( 'Y-m-d\TH:i', (int) $ts ) : ''; }
function mcied_date_post( $v ) {
	$v = trim( (string) $v );
	if ( '' === $v ) { return 0; }
	$d = date_create( $v, wp_timezone() );
	return $d ? $d->getTimestamp() : 0;
}

/* ======================================================================
 * Styles et scripts
 * ==================================================================== */

add_action( 'admin_head', function () {
	if ( 'mcied' !== ( $_GET['page'] ?? '' ) ) { return; }
	?>
	<style>
	.mcied .cards{display:flex;gap:14px;flex-wrap:wrap;margin:14px 0}
	.mcied .card2{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 16px;min-width:180px;flex:1 1 180px}
	.mcied .card2 b.n{display:block;font-size:26px;line-height:1.2}
	.mcied .tag{display:inline-block;padding:0 8px;border-radius:9px;background:#f0f0f1;font-size:11px;line-height:18px;margin:0 2px}
	.mcied .tag.ok{background:#edfaef;color:#00631c}.mcied .tag.warn{background:#fcf0e3;color:#8a4600}.mcied .tag.err{background:#fcf0f1;color:#8a2424}.mcied .tag.info{background:#e7f0fb;color:#0a4b78}
	.mcied table.widefat td,.mcied table.widefat th{vertical-align:top}
	.mcied .grid2{display:grid;grid-template-columns:2fr 1fr;gap:18px;align-items:start}
	@media(max-width:1100px){.mcied .grid2{grid-template-columns:1fr}}
	.mcied .box{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:14px 18px;margin-bottom:16px}
	.mcied .box h2{margin-top:0;font-size:15px}
	.mcied label.bl{display:block;font-weight:600;margin:10px 0 4px}
	.mcied input.large,.mcied textarea.large,.mcied select.large{width:100%}
	.mcied textarea.code{font-family:Consolas,Monaco,monospace;font-size:12px}
	.mcied .bareme td input{width:100%}
	.mcied .bareme td.pts input{width:70px}
	.mcied .crit{border-left:3px solid #2271b1;padding:6px 10px;margin:8px 0;background:#f6f7f7}
	.mcied .notes th.r,.mcied .notes td.r{text-align:center;white-space:nowrap}
	.mcied .notes td.r a{text-decoration:none}
	.mcied .muted{color:#646970}
	.mcied select[multiple]{min-height:140px;width:100%}
	</style>
	<script>
	document.addEventListener('DOMContentLoaded',function(){
	  document.querySelectorAll('[data-filtre]').forEach(function(i){var s=document.getElementById(i.getAttribute('data-filtre'));i.addEventListener('input',function(){var v=i.value.toLowerCase();[].forEach.call(s.options,function(o){o.hidden=v&&o.text.toLowerCase().indexOf(v)<0;});});});
	  var t=document.querySelector('.bareme tbody');if(!t)return;
	  function tot(){var s=0;t.querySelectorAll('input[name$="[points]"]').forEach(function(x){s+=parseFloat(x.value||0)});var e=document.getElementById('bareme-total');if(e)e.textContent=s;}
	  t.addEventListener('input',tot);tot();
	  document.getElementById('bareme-ajout').addEventListener('click',function(){var n=t.children.length+1,id='c'+Date.now().toString(36);t.insertAdjacentHTML('beforeend','<tr><td><input name="bareme['+id+'][libelle]" placeholder="Critère '+n+'"><input type="hidden" name="bareme['+id+'][id]" value="'+id+'"></td><td class="pts"><input type="number" step="0.5" min="0" name="bareme['+id+'][points]" value="0"></td><td><input name="bareme['+id+'][description]" placeholder="Ce qui est attendu"></td><td><button type="button" class="button-link-delete bareme-suppr">Retirer</button></td></tr>');});
	  t.addEventListener('click',function(e){if(e.target.classList.contains('bareme-suppr')){e.target.closest('tr').remove();tot();}});
	});
	</script>
	<?php
} );

/* ======================================================================
 * Pages
 * ==================================================================== */

function mcied_admin() {
	if ( ! mcied_est_enseignant() ) { wp_die( 'Accès réservé aux enseignants.' ); }
	$vue = isset( $_GET['vue'] ) ? sanitize_key( $_GET['vue'] ) : '';
	echo '<div class="wrap mcied">';
	$m = get_transient( 'mcied_msg_' . get_current_user_id() );
	if ( $m ) { delete_transient( 'mcied_msg_' . get_current_user_id() ); echo '<div class="notice notice-' . esc_attr( 'err' === $m[0] ? 'error' : 'success' ) . ' is-dismissible"><p>' . wp_kses_post( $m[1] ) . '</p></div>'; }
	switch ( $vue ) {
		case 'devoirs':  mcied_page_devoirs(); break;
		case 'devoir':   mcied_page_devoir(); break;
		case 'modeles':  mcied_page_modeles(); break;
		case 'modele':   mcied_page_modele(); break;
		case 'rendus':   mcied_page_rendus(); break;
		case 'rendu':    mcied_page_rendu(); break;
		case 'notes':    mcied_page_notes(); break;
		case 'reglages': mcied_page_reglages(); break;
		case 'journal':  mcied_page_journal(); break;
		default:         mcied_page_tableau();
	}
	echo '</div>';
}

/* ---------- Tableau de bord ---------- */

function mcied_page_tableau() {
	$devs  = get_posts( array( 'post_type' => 'mcied_devoir', 'post_status' => 'any', 'numberposts' => -1 ) );
	$cnt   = array_count_values( array_map( function ( $d ) { return mcied_meta( $d->ID, 'statut' ); }, $devs ) );
	$rend  = get_posts( array( 'post_type' => 'mcied_rendu', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
	$st    = array_count_values( array_map( function ( $id ) { return mcied_meta( $id, 'statut_rendu', 'brouillon' ); }, $rend ) );
	echo '<h1 class="wp-heading-inline">Devoirs</h1> <a class="page-title-action" href="' . esc_url( mcied_url( 'devoir' ) ) . '">Nouveau devoir</a> <a class="page-title-action" href="' . esc_url( mcied_url( 'modele' ) ) . '">Nouveau modèle</a> <a class="page-title-action" href="' . esc_url( mcied_outil_url( 'test' ) ) . '">Créer un devoir de test (avec copie déposée)</a> <a class="page-title-action" href="' . esc_url( mcied_outil_url( 'modeles_projets' ) ) . '">Importer les modèles des projets des portails</a> <a class="page-title-action" href="' . esc_url( mcied_url_eleve() ) . '">Mes devoirs (vue élève)</a><hr class="wp-header-end">';
	if ( mcied_reglages( 'ia_actif' ) && '' === mcied_cle_ia() && 'compatible' !== mcied_reglages( 'ia_fournisseur' ) ) {
		echo '<div class="notice notice-warning"><p>La correction par l\'IA est activée mais aucune clé d\'API n\'est enregistrée : <a href="' . esc_url( mcied_url( 'reglages' ) ) . '">Réglages › Intelligence artificielle</a>.</p></div>';
	}
	echo '<div class="cards">';
	foreach ( array( array( 'Devoirs ouverts', $cnt['publie'] ?? 0, 'devoirs' ), array( 'Brouillons', $cnt['brouillon'] ?? 0, 'devoirs' ), array( 'Copies à valider', ( $st['corrige_ia'] ?? 0 ) + ( $st['remis'] ?? 0 ), 'rendus' ), array( 'Erreurs de correction', $st['erreur_ia'] ?? 0, 'rendus' ), array( 'Notes validées', $st['valide'] ?? 0, 'notes' ), array( 'Modèles', count( get_posts( array( 'post_type' => 'mcied_modele', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) ), 'modeles' ) ) as $c ) {
		echo '<a class="card2" style="text-decoration:none;color:inherit" href="' . esc_url( mcied_url( $c[2] ) ) . '"><span class="muted">' . esc_html( $c[0] ) . '</span><b class="n">' . (int) $c[1] . '</b></a>';
	}
	echo '</div><h2>Échéances à venir</h2>';
	$avenir = array_filter( $devs, function ( $d ) { return 'publie' === mcied_meta( $d->ID, 'statut' ); } );
	usort( $avenir, function ( $a, $b ) { return (int) mcied_meta( $a->ID, 'echeance' ) - (int) mcied_meta( $b->ID, 'echeance' ); } );
	mcied_table_devoirs( array_slice( $avenir, 0, 10 ) );
	echo '<h2>Dernières copies</h2>';
	mcied_table_rendus( get_posts( array( 'post_type' => 'mcied_rendu', 'post_status' => 'any', 'numberposts' => 10 ) ) );
}

/* ---------- Devoirs ---------- */

function mcied_table_devoirs( $devs ) {
	echo '<table class="widefat striped"><thead><tr><th>Devoir</th><th>Portails / attribution</th><th>Échéance</th><th>État</th><th>Copies</th><th>Moyenne</th><th></th></tr></thead><tbody>';
	if ( ! $devs ) { echo '<tr><td colspan="7" class="muted">Aucun devoir.</td></tr>'; }
	$sts = mcied_statuts_devoir();
	foreach ( $devs as $d ) {
		$st  = mcied_meta( $d->ID, 'statut' );
		$e   = (int) mcied_meta( $d->ID, 'echeance' );
		$rs  = mcied_rendus( $d->ID );
		$nb  = count( array_unique( array_map( function ( $r ) { return $r->post_author; }, $rs ) ) );
		$no  = array_filter( array_map( function ( $r ) { return mcied_note_finale( $r->ID ); }, $rs ), function ( $x ) { return null !== $x; } );
		$cib = array();
		if ( (int) mcied_meta( $d->ID, 'tous' ) ) { $cib[] = 'Tous'; }
		foreach ( (array) mcied_meta( $d->ID, 'cibles_portails' ) as $p ) { $cib[] = mcied_portails()[ $p ] ?? $p; }
		foreach ( (array) mcied_meta( $d->ID, 'cibles_groupes' ) as $g ) { $cib[] = 'groupe ' . $g; }
		foreach ( (array) mcied_meta( $d->ID, 'cibles_roles' ) as $g ) { $cib[] = 'rôle ' . $g; }
		$nu = count( (array) mcied_meta( $d->ID, 'cibles_users' ) );
		if ( $nu ) { $cib[] = $nu . ' élève(s)'; }
		echo '<tr><td><a href="' . esc_url( mcied_url( 'devoir', array( 'id' => $d->ID ) ) ) . '"><strong>' . esc_html( $d->post_title ) . '</strong></a></td><td>' . esc_html( implode( ', ', $cib ) ?: '—' ) . '</td>';
		echo '<td>' . ( $e ? esc_html( wp_date( 'd/m/Y H:i', $e ) ) . ( $e < time() && 'publie' === $st ? ' <span class="tag warn">dépassée</span>' : '' ) : '—' ) . '</td>';
		echo '<td><span class="tag ' . ( 'publie' === $st ? 'ok' : ( 'clos' === $st ? 'info' : '' ) ) . '">' . esc_html( $sts[ $st ] ?? $st ) . '</span></td><td>' . (int) $nb . '</td><td>' . ( $no ? esc_html( number_format_i18n( array_sum( $no ) / count( $no ), 2 ) ) : '—' ) . '</td>';
		echo '<td><a class="button" href="' . esc_url( mcied_url( 'rendus', array( 'devoir' => $d->ID ) ) ) . '">Copies</a></td></tr>';
	}
	echo '</tbody></table>';
}

function mcied_page_devoirs() {
	$st = isset( $_GET['statut'] ) ? sanitize_key( $_GET['statut'] ) : '';
	$q  = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	echo '<h1 class="wp-heading-inline">Devoirs</h1> <a class="page-title-action" href="' . esc_url( mcied_url( 'devoir' ) ) . '">Nouveau devoir</a> <a class="page-title-action" href="' . esc_url( mcied_url( 'modeles' ) ) . '">Créer depuis un modèle</a><hr class="wp-header-end">';
	echo '<ul class="subsubsub"><li><a href="' . esc_url( mcied_url( 'devoirs' ) ) . '"' . ( '' === $st ? ' class="current"' : '' ) . '>Tous</a></li>';
	foreach ( mcied_statuts_devoir() as $k => $l ) { echo ' | <li><a href="' . esc_url( mcied_url( 'devoirs', array( 'statut' => $k ) ) ) . '"' . ( $st === $k ? ' class="current"' : '' ) . '>' . esc_html( $l ) . '</a></li>'; }
	echo '</ul><form method="get" style="float:right"><input type="hidden" name="page" value="mcied"><input type="hidden" name="vue" value="devoirs"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Rechercher"> <button class="button">Rechercher</button></form><div style="clear:both"></div>';
	$devs = get_posts( array( 'post_type' => 'mcied_devoir', 'post_status' => 'any', 'numberposts' => -1, 's' => $q ) );
	if ( $st ) { $devs = array_filter( $devs, function ( $d ) use ( $st ) { return mcied_meta( $d->ID, 'statut' ) === $st; } ); }
	mcied_table_devoirs( $devs );
}

/** Formulaire commun (modèle ou devoir) */
function mcied_champs_communs( $id, $post ) {
	$bareme = (array) mcied_meta( $id, 'bareme' );
	if ( ! $bareme ) { $bareme = array( array( 'id' => 'c1', 'libelle' => '', 'points' => 20, 'description' => '' ) ); }
	echo '<div class="box"><label class="bl" for="m-titre">Titre</label><input class="large" id="m-titre" name="titre" required value="' . esc_attr( $post ? $post->post_title : '' ) . '">';
	echo '<label class="bl">Énoncé (visible par les élèves)</label>';
	wp_editor( $post ? $post->post_content : '', 'mcied_enonce', array( 'textarea_name' => 'enonce', 'textarea_rows' => 12, 'media_buttons' => true ) );
	echo '<label class="bl" for="m-pdf">Énoncé PDF (adresse, facultatif)</label><input class="large" id="m-pdf" name="pdf" value="' . esc_attr( mcied_meta( $id, 'pdf' ) ) . '" placeholder="https://inframcie.fr/portail/sio/sio1/sisr1/devoirs/devoir1.pdf">';
	echo '<label class="bl" for="m-consignes">Consignes de remise (visibles par les élèves)</label><textarea class="large" rows="3" id="m-consignes" name="consignes">' . esc_textarea( mcied_meta( $id, 'consignes' ) ) . '</textarea></div>';

	echo '<div class="box"><h2>Barème <span class="muted">(total : <span id="bareme-total"></span> points, ramené sur la note maximale)</span></h2><table class="widefat bareme"><thead><tr><th>Critère</th><th>Points</th><th>Description (aide la correction)</th><th></th></tr></thead><tbody>';
	foreach ( $bareme as $c ) {
		$cid = sanitize_key( $c['id'] ?? uniqid( 'c' ) );
		echo '<tr><td><input name="bareme[' . esc_attr( $cid ) . '][libelle]" value="' . esc_attr( $c['libelle'] ?? '' ) . '"><input type="hidden" name="bareme[' . esc_attr( $cid ) . '][id]" value="' . esc_attr( $cid ) . '"></td><td class="pts"><input type="number" step="0.5" min="0" name="bareme[' . esc_attr( $cid ) . '][points]" value="' . esc_attr( $c['points'] ?? 0 ) . '"></td><td><input name="bareme[' . esc_attr( $cid ) . '][description]" value="' . esc_attr( $c['description'] ?? '' ) . '"></td><td><button type="button" class="button-link-delete bareme-suppr">Retirer</button></td></tr>';
	}
	echo '</tbody></table><p><button type="button" class="button" id="bareme-ajout">Ajouter un critère</button></p></div>';

	echo '<div class="box"><h2>Correction</h2><label class="bl" for="m-att">Éléments attendus / corrigé <span class="muted">(jamais montrés aux élèves, sauf option « publier le corrigé »)</span></label><textarea class="large" rows="5" id="m-att" name="attendus">' . esc_textarea( mcied_meta( $id, 'attendus' ) ) . '</textarea>';
	echo '<label class="bl" for="m-cia">Consignes de correction pour l\'IA (propres à ce devoir)</label><textarea class="large" rows="3" id="m-cia" name="consignes_ia" placeholder="Ex. : retirer 2 points si un mot de passe apparaît ; accepter Proxmox ou Hyper-V.">' . esc_textarea( mcied_meta( $id, 'consignes_ia' ) ) . '</textarea></div>';
}

function mcied_champs_lateraux( $id ) {
	echo '<div class="box"><h2>Informations</h2><label class="bl">Portails</label>';
	foreach ( mcied_portails() as $k => $l ) { echo '<label style="display:block"><input type="checkbox" name="portails[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, (array) mcied_meta( $id, 'portails' ), true ), true, false ) . '> ' . esc_html( $l ) . '</label>'; }
	echo '<label class="bl" for="m-mat">Matière</label><input class="large" id="m-mat" name="matiere" value="' . esc_attr( mcied_meta( $id, 'matiere' ) ) . '">';
	echo '<label class="bl" for="m-duree">Durée</label><input class="large" id="m-duree" name="duree" value="' . esc_attr( mcied_meta( $id, 'duree' ) ) . '">';
	echo '<label class="bl" for="m-mod">Modalité</label><select class="large" id="m-mod" name="modalite">';
	foreach ( array( 'individuel' => 'Individuel', 'binome' => 'Binôme', 'groupe' => 'Groupe' ) as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( mcied_meta( $id, 'modalite' ), $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select><label class="bl" for="m-comp">Compétences (BTS SIO)</label><textarea class="large" rows="2" id="m-comp" name="competences">' . esc_textarea( mcied_meta( $id, 'competences' ) ) . '</textarea>';
	echo '<label class="bl" for="m-tags">Étiquettes</label><input class="large" id="m-tags" name="tags" value="' . esc_attr( mcied_meta( $id, 'tags' ) ) . '" placeholder="Debian, DNS, PowerShell"></div>';
	echo '<div class="box"><h2>Remise</h2><label class="bl" for="m-fmt">Formats acceptés <span class="muted">(vide : réglage général)</span></label><input class="large" id="m-fmt" name="formats" value="' . esc_attr( mcied_meta( $id, 'formats' ) ) . '">';
	echo '<label class="bl" for="m-tent">Tentatives <span class="muted">(0 : réglage général)</span></label><input type="number" min="0" id="m-tent" name="tentatives" value="' . (int) mcied_meta( $id, 'tentatives' ) . '">';
	echo '<label style="display:block;margin-top:8px"><input type="checkbox" name="texte_requis" value="1"' . checked( (int) mcied_meta( $id, 'texte_requis' ), 1, false ) . '> Réponse écrite obligatoire</label>';
	echo '<label style="display:block"><input type="checkbox" name="fichier_requis" value="1"' . checked( (int) mcied_meta( $id, 'fichier_requis' ), 1, false ) . '> Au moins un fichier obligatoire</label></div>';
}

function mcied_page_devoir() {
	$id   = (int) ( $_GET['id'] ?? 0 );
	$post = $id ? get_post( $id ) : null;
	if ( $post && 'mcied_devoir' !== $post->post_type ) { echo '<p>Devoir introuvable.</p>'; return; }
	echo '<h1>' . ( $post ? 'Modifier le devoir' : 'Nouveau devoir' ) . '</h1>';
	if ( $post ) {
		echo '<p>' . mcied_bouton( 'devoir_statut', array( 'id' => $id, 'statut' => 'publie' ), 'Ouvrir aux élèves', 'button button-primary' ) . ' ' . mcied_bouton( 'devoir_statut', array( 'id' => $id, 'statut' => 'clos' ), 'Clore' ) . ' ' . mcied_bouton( 'devoir_statut', array( 'id' => $id, 'statut' => 'archive' ), 'Archiver' ) . ' '
			. mcied_bouton( 'devoir_notifier', array( 'id' => $id ), 'Prévenir les élèves par e-mail' ) . ' ' . mcied_bouton( 'devoir_dup', array( 'id' => $id ), 'Dupliquer' ) . ' ' . mcied_bouton( 'devoir_vers_modele', array( 'id' => $id ), 'Enregistrer comme modèle' ) . ' '
			. '<a class="button" href="' . esc_url( mcied_url( 'rendus', array( 'devoir' => $id ) ) ) . '">Copies</a> <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mcied_csv&devoir=' . $id ), 'mcied_csv' ) ) . '">Exporter les notes (CSV)</a> '
			. mcied_bouton( 'devoir_del', array( 'id' => $id ), 'Supprimer', 'button button-link-delete', 'Supprimer ce devoir et toutes ses copies ?' ) . '</p>';
	}
	echo mcied_form_debut( 'devoir_save' ) . '<input type="hidden" name="id" value="' . (int) $id . '"><div class="grid2"><div>';
	mcied_champs_communs( $id, $post );
	echo '</div><div>';

	/* Calendrier et état */
	echo '<div class="box"><h2>Calendrier</h2><label class="bl" for="d-st">État</label><select class="large" id="d-st" name="statut">';
	foreach ( mcied_statuts_devoir() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( mcied_meta( $id, 'statut' ), $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select><label class="bl" for="d-ouv">Ouverture</label><input type="datetime-local" id="d-ouv" name="ouverture" value="' . esc_attr( mcied_date_input( mcied_meta( $id, 'ouverture' ) ) ) . '">';
	echo '<label class="bl" for="d-ech">Échéance</label><input type="datetime-local" id="d-ech" name="echeance" value="' . esc_attr( mcied_date_input( mcied_meta( $id, 'echeance' ) ) ) . '">';
	echo '<label class="bl" for="d-pen">Pénalité par jour de retard <span class="muted">(-1 : réglage général)</span></label><input type="number" step="0.5" id="d-pen" name="penalite_jour" value="' . esc_attr( mcied_meta( $id, 'penalite_jour' ) ) . '">';
	echo '<label class="bl" for="d-rmax">Retard maximal accepté, en jours <span class="muted">(-1 : réglage général)</span></label><input type="number" id="d-rmax" name="retard_max_j" value="' . esc_attr( mcied_meta( $id, 'retard_max_j' ) ) . '"></div>';

	/* Attribution */
	echo '<div class="box"><h2>Attribuer le devoir</h2><label><input type="checkbox" name="tous" value="1"' . checked( (int) mcied_meta( $id, 'tous' ), 1, false ) . '> À tous les comptes</label>';
	echo '<label class="bl">Aux élèves des portails</label>';
	foreach ( mcied_portails() as $k => $l ) { echo '<label style="display:block"><input type="checkbox" name="cibles_portails[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, (array) mcied_meta( $id, 'cibles_portails' ), true ), true, false ) . '> ' . esc_html( $l ) . '</label>'; }
	$gr = mcied_groupes();
	if ( $gr ) {
		echo '<label class="bl" for="d-gr">À des groupes (annuaire)</label><input type="search" data-filtre="d-gr" placeholder="Filtrer" class="large"><select multiple id="d-gr" name="cibles_groupes[]">';
		foreach ( $gr as $cn => $l ) { echo '<option value="' . esc_attr( $cn ) . '"' . selected( in_array( $cn, (array) mcied_meta( $id, 'cibles_groupes' ), true ), true, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select>';
	}
	echo '<label class="bl" for="d-ro">À des rôles WordPress</label><select multiple id="d-ro" name="cibles_roles[]" style="min-height:80px">';
	foreach ( wp_roles()->get_names() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( in_array( $k, (array) mcied_meta( $id, 'cibles_roles' ), true ), true, false ) . '>' . esc_html( translate_user_role( $l ) ) . '</option>'; }
	echo '</select><label class="bl" for="d-us">À des élèves précis</label><input type="search" data-filtre="d-us" placeholder="Filtrer par nom ou identifiant" class="large"><select multiple id="d-us" name="cibles_users[]">';
	$sel = array_map( 'intval', (array) mcied_meta( $id, 'cibles_users' ) );
	foreach ( get_users( array( 'number' => 3000, 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name', 'user_login' ) ) ) as $u ) { echo '<option value="' . (int) $u->ID . '"' . selected( in_array( (int) $u->ID, $sel, true ), true, false ) . '>' . esc_html( $u->display_name . ' (' . $u->user_login . ')' ) . '</option>'; }
	echo '</select><p class="muted">Ctrl ou Cmd + clic pour en choisir plusieurs.</p><label><input type="checkbox" name="notifier" value="1"> Prévenir les élèves par e-mail à l\'enregistrement</label></div>';

	/* Notes et IA */
	echo '<div class="box"><h2>Notes et correction</h2><label class="bl" for="d-sur">Noté sur <span class="muted">(0 : réglage général, ' . esc_html( mcied_reglages( 'note_sur' ) ) . ')</span></label><input type="number" step="0.5" min="0" id="d-sur" name="note_sur" value="' . esc_attr( mcied_meta( $id, 'note_sur' ) ) . '">';
	echo '<label class="bl" for="d-coef">Coefficient</label><input type="number" step="0.5" min="0" id="d-coef" name="coef" value="' . esc_attr( mcied_meta( $id, 'coef' ) ) . '">';
	echo '<label class="bl" for="d-ia">Correction par l\'IA</label><select class="large" id="d-ia" name="ia_auto">';
	foreach ( array( -1 => 'Réglage général', 1 => 'Automatique à la remise', 0 => 'À la demande de l\'enseignant' ) as $k => $l ) { echo '<option value="' . (int) $k . '"' . selected( (int) mcied_meta( $id, 'ia_auto' ), $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select><label class="bl" for="d-vis">Note visible par l\'élève</label><select class="large" id="d-vis" name="note_visible">';
	foreach ( array( '' => 'Réglage général', 'immediat' => 'Dès la correction par l\'IA', 'apres_validation' => 'Après validation par l\'enseignant', 'apres_echeance' => 'Après l\'échéance' ) as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( mcied_meta( $id, 'note_visible' ), $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select><label style="display:block;margin-top:8px"><input type="checkbox" name="publier_correction" value="1"' . checked( (int) mcied_meta( $id, 'publier_correction' ), 1, false ) . '> Publier le corrigé aux élèves après l\'échéance</label></div>';
	mcied_champs_lateraux( $id );
	echo '</div></div><p><button class="button button-primary button-large">Enregistrer le devoir</button></p></form>';
}

/* ---------- Modèles ---------- */

function mcied_page_modeles() {
	$q = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	$p = isset( $_GET['portail'] ) ? sanitize_key( $_GET['portail'] ) : '';
	echo '<h1 class="wp-heading-inline">Modèles de devoirs</h1> <a class="page-title-action" href="' . esc_url( mcied_url( 'modele' ) ) . '">Nouveau modèle</a> <a class="page-title-action" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mcied_export_modeles' ), 'mcied_export_modeles' ) ) . '">Exporter tous (JSON)</a><hr class="wp-header-end">';
	echo '<form method="get" class="cards" style="align-items:center"><input type="hidden" name="page" value="mcied"><input type="hidden" name="vue" value="modeles"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Rechercher un modèle"><select name="portail"><option value="">Tous les portails</option>';
	foreach ( mcied_portails() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $p, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select><button class="button">Filtrer</button></form>';
	$mods = get_posts( array( 'post_type' => 'mcied_modele', 'post_status' => 'any', 'numberposts' => -1, 's' => $q, 'orderby' => 'title', 'order' => 'ASC' ) );
	if ( $p ) { $mods = array_filter( $mods, function ( $m ) use ( $p ) { $x = (array) mcied_meta( $m->ID, 'portails' ); return ! $x || in_array( $p, $x, true ); } ); }
	echo mcied_form_debut( 'modeles_bulk', ' id="mcied-bulk"' ) . '<p><select name="faire"><option value="">Actions groupées</option><option value="dupliquer">Dupliquer</option><option value="supprimer">Supprimer</option></select> <button class="button" onclick="return this.form.faire.value!==\'supprimer\'||confirm(\'Supprimer les modèles cochés ?\')">Appliquer</button></p></form>';
	echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" form="mcied-bulk" onclick="document.querySelectorAll(\'.mcied-cb\').forEach(c=>c.checked=this.checked)"></td><th>Modèle</th><th>Portails</th><th>Barème</th><th>Utilisé</th><th>Modifié</th><th></th></tr></thead><tbody>';
	if ( ! $mods ) { echo '<tr><td colspan="7" class="muted">Aucun modèle.</td></tr>'; }
	foreach ( $mods as $m ) {
		$use = count( get_posts( array( 'post_type' => 'mcied_devoir', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_mcied_modele', 'meta_value' => $m->ID ) ) );
		$po  = array_map( function ( $k ) { return mcied_portails()[ $k ] ?? $k; }, (array) mcied_meta( $m->ID, 'portails' ) );
		echo '<tr><th class="check-column"><input type="checkbox" class="mcied-cb" form="mcied-bulk" name="ids[]" value="' . (int) $m->ID . '"></th><td><a href="' . esc_url( mcied_url( 'modele', array( 'id' => $m->ID ) ) ) . '"><strong>' . esc_html( $m->post_title ) . '</strong></a><br><span class="muted">' . esc_html( wp_trim_words( wp_strip_all_tags( $m->post_content ), 18 ) ) . '</span></td>';
		echo '<td>' . esc_html( $po ? implode( ', ', $po ) : 'Tous' ) . '</td><td>' . count( (array) mcied_meta( $m->ID, 'bareme' ) ) . ' critère(s) · ' . esc_html( mcied_bareme_total( mcied_meta( $m->ID, 'bareme' ) ) ) . ' pts</td><td>' . (int) $use . ' devoir(s)</td><td>' . esc_html( get_the_modified_date( 'd/m/Y', $m ) ) . '</td><td style="white-space:nowrap">';
		echo mcied_bouton( 'modele_vers_devoir', array( 'id' => $m->ID ), 'Créer un devoir', 'button button-primary' ) . ' <a class="button" href="' . esc_url( mcied_url( 'modele', array( 'id' => $m->ID ) ) ) . '">Modifier</a> ' . mcied_bouton( 'modele_dup', array( 'id' => $m->ID ), 'Dupliquer' ) . ' ' . mcied_bouton( 'modele_del', array( 'id' => $m->ID ), 'Supprimer', 'button button-link-delete', 'Supprimer ce modèle ? Les devoirs déjà créés ne sont pas touchés.' );
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<div class="box" style="margin-top:18px;max-width:700px"><h2>Importer des modèles (JSON)</h2>' . mcied_form_debut( 'modeles_import' ) . '<input type="file" name="fichier" accept=".json" required> <button class="button">Importer</button></form><p class="muted">Fichier produit par « Exporter tous ». Les modèles importés sont ajoutés (rien n\'est remplacé).</p></div>';
}

function mcied_page_modele() {
	$id   = (int) ( $_GET['id'] ?? 0 );
	$post = $id ? get_post( $id ) : null;
	if ( $post && 'mcied_modele' !== $post->post_type ) { echo '<p>Modèle introuvable.</p>'; return; }
	echo '<h1>' . ( $post ? 'Modifier le modèle' : 'Nouveau modèle' ) . '</h1>';
	if ( $post ) { echo '<p>' . mcied_bouton( 'modele_vers_devoir', array( 'id' => $id ), 'Créer un devoir à partir de ce modèle', 'button button-primary' ) . ' ' . mcied_bouton( 'modele_dup', array( 'id' => $id ), 'Dupliquer' ) . ' ' . mcied_bouton( 'modele_del', array( 'id' => $id ), 'Supprimer', 'button button-link-delete', 'Supprimer ce modèle ?' ) . '</p>'; }
	echo mcied_form_debut( 'modele_save' ) . '<input type="hidden" name="id" value="' . (int) $id . '"><div class="grid2"><div>';
	mcied_champs_communs( $id, $post );
	echo '</div><div>';
	mcied_champs_lateraux( $id );
	echo '</div></div><p><button class="button button-primary button-large">Enregistrer le modèle</button></p></form>';
}

/* ---------- Copies ---------- */

function mcied_table_rendus( $rendus, $bulk = false ) {
	$sts = mcied_statuts_rendu();
	if ( $bulk ) {
		echo mcied_form_debut( 'rendus_bulk', ' id="mcied-rbulk"' ) . '<p><select name="faire"><option value="">Actions groupées</option><option value="valider">Valider la note proposée par l\'IA</option><option value="corriger">Faire corriger par l\'IA</option><option value="supprimer">Supprimer</option></select> <button class="button" onclick="return this.form.faire.value!==\'supprimer\'||confirm(\'Supprimer les copies cochées et leurs fichiers ?\')">Appliquer</button></p></form>';
	}
	echo '<table class="widefat striped"><thead><tr>' . ( $bulk ? '<td class="check-column"><input type="checkbox" form="mcied-rbulk" onclick="document.querySelectorAll(\'.mcied-rcb\').forEach(c=>c.checked=this.checked)"></td>' : '' ) . '<th>Élève</th><th>Devoir</th><th>Remis le</th><th>État</th><th>Note IA</th><th>Note finale</th><th>Signalements</th><th></th></tr></thead><tbody>';
	if ( ! $rendus ) { echo '<tr><td colspan="9" class="muted">Aucune copie.</td></tr>'; }
	foreach ( $rendus as $r ) {
		$d   = (int) $r->post_parent;
		$st  = mcied_meta( $r->ID, 'statut_rendu', 'brouillon' );
		$ts  = (int) get_post_meta( $r->ID, '_mcied_remis_le', true );
		$ret = $ts ? mcied_retard_jours( $d, $ts ) : 0;
		$ia  = get_post_meta( $r->ID, '_mcied_note_ia', true );
		$fin = mcied_note_finale( $r->ID );
		$cor = (array) get_post_meta( $r->ID, '_mcied_correction', true );
		$pl  = (array) get_post_meta( $r->ID, '_mcied_plagiat', true );
		$sig = array();
		if ( $ret ) { $sig[] = '<span class="tag warn">retard ' . (int) $ret . ' j</span>'; }
		if ( ! empty( $pl[1] ) && $pl[1] >= (int) mcied_reglages( 'plagiat_seuil' ) ) { $sig[] = '<span class="tag err">similaire ' . (int) $pl[1] . ' %</span>'; }
		if ( mcied_facteur_ia( $r->ID ) < 1 ) { $sig[] = '<span class="tag err">IA ' . (int) round( 100 * mcied_part_ia( $r->ID ) ) . ' % · note × ' . round( mcied_facteur_ia( $r->ID ), 2 ) . '</span>'; }
		if ( ! empty( $cor['securite'] ) ) { $sig[] = '<span class="tag warn">sécurité</span>'; }
		$cls = array( 'valide' => 'ok', 'corrige_ia' => 'info', 'erreur_ia' => 'err', 'a_revoir' => 'warn', 'remis' => 'warn' );
		echo '<tr>' . ( $bulk ? '<th class="check-column"><input type="checkbox" class="mcied-rcb" form="mcied-rbulk" name="ids[]" value="' . (int) $r->ID . '"></th>' : '' ) . '<td>' . esc_html( get_the_author_meta( 'display_name', $r->post_author ) ) . '<br><span class="muted">' . esc_html( get_the_author_meta( 'user_login', $r->post_author ) ) . '</span></td>';
		echo '<td>' . esc_html( get_the_title( $d ) ) . ' <span class="muted">· tentative ' . (int) get_post_meta( $r->ID, '_mcied_tentative', true ) . '</span></td><td>' . ( $ts ? esc_html( wp_date( 'd/m/Y H:i', $ts ) ) : '—' ) . '</td>';
		echo '<td><span class="tag ' . esc_attr( $cls[ $st ] ?? '' ) . '">' . esc_html( $sts[ $st ] ?? $st ) . '</span></td><td>' . ( '' !== $ia ? esc_html( $ia ) : '—' ) . '</td><td><strong>' . ( null !== $fin ? esc_html( $fin . ' / ' . mcied_opt( $d, 'note_sur' ) ) : '—' ) . '</strong></td><td>' . implode( ' ', $sig ) . '</td>';
		echo '<td><a class="button" href="' . esc_url( mcied_url( 'rendu', array( 'id' => $r->ID ) ) ) . '">Ouvrir</a></td></tr>';
	}
	echo '</tbody></table>';
}

function mcied_page_rendus() {
	$dev = (int) ( $_GET['devoir'] ?? 0 );
	$st  = isset( $_GET['statut'] ) ? sanitize_key( $_GET['statut'] ) : '';
	$us  = (int) ( $_GET['eleve'] ?? 0 );
	echo '<h1 class="wp-heading-inline">Copies</h1>' . ( $dev ? ' <a class="page-title-action" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mcied_csv&devoir=' . $dev ), 'mcied_csv' ) ) . '">Exporter les notes (CSV)</a>' : '' ) . '<hr class="wp-header-end">';
	echo '<form method="get" class="cards" style="align-items:center"><input type="hidden" name="page" value="mcied"><input type="hidden" name="vue" value="rendus"><select name="devoir"><option value="">Tous les devoirs</option>';
	foreach ( get_posts( array( 'post_type' => 'mcied_devoir', 'post_status' => 'any', 'numberposts' => -1 ) ) as $d ) { echo '<option value="' . (int) $d->ID . '"' . selected( $dev, $d->ID, false ) . '>' . esc_html( $d->post_title ) . '</option>'; }
	echo '</select><select name="statut"><option value="">Tous les états</option>';
	foreach ( mcied_statuts_rendu() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $st, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select><button class="button">Filtrer</button></form>';
	$args = array( 'post_type' => 'mcied_rendu', 'post_status' => 'any', 'numberposts' => 500 );
	if ( $dev ) { $args['post_parent'] = $dev; }
	if ( $us ) { $args['author'] = $us; }
	if ( $st ) { $args['meta_query'] = array( array( 'key' => '_mcied_statut_rendu', 'value' => $st ) ); }
	$rs = get_posts( $args );
	if ( $dev ) {
		/* élèves attribués qui n'ont rien remis */
		$rendus_par = array_map( 'intval', wp_list_pluck( $rs, 'post_author' ) );
		$manque = array_diff( mcied_destinataires( $dev ), $rendus_par );
		if ( $manque && ! $st ) { echo '<div class="notice notice-info inline"><p><strong>' . count( $manque ) . ' élève(s) n\'ont rien remis :</strong> ' . esc_html( implode( ', ', array_map( function ( $u ) { return get_the_author_meta( 'display_name', $u ); }, array_slice( $manque, 0, 40 ) ) ) ) . ( count( $manque ) > 40 ? '…' : '' ) . '</p></div>'; }
	}
	mcied_table_rendus( $rs, true );
}

function mcied_page_rendu() {
	$id = (int) ( $_GET['id'] ?? 0 );
	$r  = get_post( $id );
	if ( ! $r || 'mcied_rendu' !== $r->post_type ) { echo '<p>Copie introuvable.</p>'; return; }
	$d    = (int) $r->post_parent;
	$sur  = mcied_opt( $d, 'note_sur' );
	$cor  = (array) get_post_meta( $id, '_mcied_correction', true );
	$st   = mcied_meta( $id, 'statut_rendu', 'brouillon' );
	$ts   = (int) get_post_meta( $id, '_mcied_remis_le', true );
	echo '<h1>Copie de ' . esc_html( get_the_author_meta( 'display_name', $r->post_author ) ) . ' – ' . esc_html( get_the_title( $d ) ) . '</h1>';
	echo '<p class="muted">Remise le ' . ( $ts ? esc_html( wp_date( 'd/m/Y à H:i', $ts ) ) : '—' ) . ' · tentative ' . (int) get_post_meta( $id, '_mcied_tentative', true ) . ' · ' . esc_html( mcied_statuts_rendu()[ $st ] ?? $st ) . ( $ts && mcied_retard_jours( $d, $ts ) ? ' · <strong>' . (int) mcied_retard_jours( $d, $ts ) . ' jour(s) de retard</strong>' : '' ) . '</p>';
	echo '<div class="grid2"><div>';
	echo '<div class="box"><h2>Réponse écrite</h2>' . ( '' !== trim( $r->post_content ) ? '<div style="white-space:pre-wrap">' . esc_html( $r->post_content ) . '</div>' : '<p class="muted">Aucune.</p>' ) . '</div>';
	echo '<div class="box"><h2>Fichiers</h2>';
	$fs = (array) get_post_meta( $id, '_mcied_fichiers', true );
	if ( ! $fs ) { echo '<p class="muted">Aucun fichier.</p>'; }
	foreach ( $fs as $i => $f ) { echo '<p><a class="button" href="' . esc_url( mcied_fichier_url( $id, $i ) ) . '">⬇ ' . esc_html( $f['nom'] ) . '</a> <span class="muted">' . esc_html( size_format( $f['taille'] ) ) . '</span></p>'; }
	echo '</div>';
	echo '<div class="box"><h2>Correction proposée par l\'IA</h2>';
	if ( 'erreur_ia' === $st ) { echo '<div class="notice notice-error inline"><p>' . esc_html( (string) get_post_meta( $id, '_mcied_erreur_ia', true ) ) . '</p></div>'; }
	if ( 'correction' === $st ) { echo '<p>Correction en cours… rechargez la page dans quelques instants.</p>'; }
	if ( ! empty( $cor['criteres'] ) ) {
		foreach ( $cor['criteres'] as $c ) {
			$lib = $c['id'];
			foreach ( (array) mcied_meta( $d, 'bareme' ) as $b ) { if ( $b['id'] === $c['id'] ) { $lib = $b['libelle']; } }
			echo '<div class="crit"><strong>' . esc_html( $lib ) . ' : ' . esc_html( $c['points'] . ' / ' . $c['max'] ) . '</strong><br>' . esc_html( $c['commentaire'] ?? '' ) . '</div>';
		}
		foreach ( array( 'points_forts' => 'Points forts', 'a_ameliorer' => 'À améliorer', 'securite' => 'Sécurité' ) as $k => $l ) {
			if ( ! empty( $cor[ $k ] ) ) { echo '<p><strong>' . esc_html( $l ) . ' :</strong></p><ul style="list-style:disc;margin-left:20px">' . implode( '', array_map( function ( $x ) { return '<li>' . esc_html( $x ) . '</li>'; }, (array) $cor[ $k ] ) ) . '</ul>'; }
		}
		echo '<p><strong>Commentaire :</strong> ' . esc_html( $cor['commentaire_general'] ?? '' ) . '</p>';
		$info = (array) get_post_meta( $id, '_mcied_ia_info', true );
		echo '<p class="muted">Note IA : ' . esc_html( get_post_meta( $id, '_mcied_note_ia', true ) . ' / ' . $sur ) . ' · confiance ' . esc_html( isset( $cor['confiance'] ) ? round( 100 * (float) $cor['confiance'] ) . ' %' : '—' ) . ( isset( $cor['redige_par_ia'] ) ? ' · probabilité de rédaction par une IA : ' . (int) round( 100 * (float) $cor['redige_par_ia'] ) . ' %' : '' ) . ( $info ? ' · ' . esc_html( $info['fournisseur'] . ' / ' . $info['modele'] . ', ' . $info['duree'] . ' s' ) : '' ) . '</p>';
	} elseif ( ! in_array( $st, array( 'correction', 'erreur_ia' ), true ) ) { echo '<p class="muted">Pas encore corrigée.</p>'; }
	echo '<p>' . mcied_bouton( 'rendu_corriger', array( 'id' => $id ), empty( $cor ) ? 'Faire corriger par l\'IA' : 'Refaire la correction IA' ) . '</p></div>';
	$pl = (array) get_post_meta( $id, '_mcied_plagiat', true );
	if ( ! empty( $pl[1] ) ) { echo '<div class="box"><h2>Similarité</h2><p>Copie la plus proche : <a href="' . esc_url( mcied_url( 'rendu', array( 'id' => $pl[0] ) ) ) . '">' . esc_html( get_the_author_meta( 'display_name', get_post_field( 'post_author', $pl[0] ) ) ) . '</a> – <strong>' . (int) $pl[1] . ' %</strong> de passages communs.</p></div>'; }
	echo '</div><div>';
	echo '<div class="box"><h2>Note de l\'enseignant</h2>' . mcied_form_debut( 'rendu_valider' ) . '<input type="hidden" name="id" value="' . (int) $id . '">';
	echo '<label class="bl" for="r-n">Note sur ' . esc_html( $sur ) . ' <span class="muted">(vide : note de l\'IA)</span></label><input type="number" step="0.25" min="0" max="' . esc_attr( $sur ) . '" id="r-n" name="note" value="' . esc_attr( get_post_meta( $id, '_mcied_note_ens', true ) ) . '" placeholder="' . esc_attr( get_post_meta( $id, '_mcied_note_ia', true ) ) . '">';
	echo '<label class="bl" for="r-c">Commentaire pour l\'élève</label><textarea class="large" rows="6" id="r-c" name="commentaire">' . esc_textarea( (string) get_post_meta( $id, '_mcied_commentaire_ens', true ) ) . '</textarea>';
	echo '<label style="display:block;margin-top:8px"><input type="checkbox" name="sans_penalite" value="1"' . checked( (bool) get_post_meta( $id, '_mcied_sans_penalite', true ), true, false ) . '> Ne pas appliquer la pénalité de retard</label>';
	$pia = (int) round( 100 * mcied_part_ia( $id ) );
	echo '<label class="bl" for="r-pia">Part rédigée entièrement par une IA (%) <span class="muted">(vide : estimation de l\'IA, ' . $pia . ' %)</span></label><input type="number" min="0" max="100" id="r-pia" name="part_ia" value="' . esc_attr( get_post_meta( $id, '_mcied_part_ia_ens', true ) ) . '" placeholder="' . $pia . '">';
	echo '<p class="muted" style="margin:4px 0">Coefficient appliqué à la note : <strong>' . esc_html( round( 100 * mcied_facteur_ia( $id ) ) ) . ' %</strong></p>';
	echo '<label style="display:block"><input type="checkbox" name="sans_reduction_ia" value="1"' . checked( (bool) get_post_meta( $id, '_mcied_sans_reduction_ia', true ), true, false ) . '> Ne pas appliquer la réduction IA à cette copie</label>';
	echo '<label class="bl" for="r-s">Décision</label><select class="large" id="r-s" name="statut"><option value="valide">Valider la note (visible par l\'élève)</option><option value="a_revoir">À refaire (nouvelle tentative autorisée)</option><option value="corrige_ia">Laisser en attente</option></select>';
	echo '<p style="margin-top:10px"><button class="button button-primary">Enregistrer</button></p></form>';
	$fin = mcied_note_finale( $id );
	echo '<p>Note finale actuelle : <strong>' . ( null !== $fin ? esc_html( $fin . ' / ' . $sur ) : '—' ) . '</strong></p></div>';
	echo '<div class="box"><h2>Autres actions</h2><p><a class="button" href="' . esc_url( mcied_url( 'rendus', array( 'devoir' => $d ) ) ) . '">← Copies du devoir</a> <a class="button" href="' . esc_url( mcied_url( 'notes', array( 'eleve' => $r->post_author ) ) ) . '">Notes de l\'élève</a></p><p>' . mcied_bouton( 'rendu_del', array( 'id' => $id ), 'Supprimer la copie', 'button button-link-delete', 'Supprimer cette copie et ses fichiers ?' ) . '</p></div>';
	echo '</div></div>';
}

/* ---------- Notes ---------- */

/** Comptes ayant au moins une copie */
function mcied_eleves_actifs() {
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT DISTINCT post_author FROM {$wpdb->posts} WHERE post_type = 'mcied_rendu'" ); // phpcs:ignore
	$u = array_filter( array_map( 'get_userdata', array_map( 'intval', $ids ) ) );
	usort( $u, function ( $a, $b ) { return strcasecmp( $a->display_name, $b->display_name ); } );
	return $u;
}

/** Tableau des notes : élève × devoir */
function mcied_tableau_notes( $portail = '' ) {
	$devs = get_posts( array( 'post_type' => 'mcied_devoir', 'post_status' => 'any', 'numberposts' => -1, 'orderby' => 'meta_value_num', 'meta_key' => '_mcied_echeance', 'order' => 'ASC' ) );
	if ( $portail ) { $devs = array_values( array_filter( $devs, function ( $d ) use ( $portail ) { return in_array( $portail, (array) mcied_meta( $d->ID, 'portails' ), true ) || in_array( $portail, (array) mcied_meta( $d->ID, 'cibles_portails' ), true ); } ) ); }
	$lignes = array();
	foreach ( mcied_eleves_actifs() as $u ) {
		$l = array( 'u' => $u, 'notes' => array(), 'somme' => 0, 'coefs' => 0 );
		foreach ( $devs as $d ) {
			$r = mcied_rendu_courant( $d->ID, $u->ID );
			$n = $r ? mcied_note_finale( $r->ID ) : null;
			$l['notes'][ $d->ID ] = array( $r ? $r->ID : 0, $n, $r ? mcied_meta( $r->ID, 'statut_rendu' ) : '' );
			if ( null !== $n ) {
				$c = (float) mcied_meta( $d->ID, 'coef' ) ?: 1;
				$l['somme'] += $n / mcied_opt( $d->ID, 'note_sur' ) * 20 * $c;
				$l['coefs'] += $c;
			}
		}
		$l['moy'] = $l['coefs'] ? $l['somme'] / $l['coefs'] : null;
		$lignes[] = $l;
	}
	return array( $devs, $lignes );
}

function mcied_page_notes() {
	$p  = isset( $_GET['portail'] ) ? sanitize_key( $_GET['portail'] ) : '';
	$el = (int) ( $_GET['eleve'] ?? 0 );
	list( $devs, $lignes ) = mcied_tableau_notes( $p );
	if ( $el ) { $lignes = array_values( array_filter( $lignes, function ( $l ) use ( $el ) { return (int) $l['u']->ID === $el; } ) ); }
	echo '<h1 class="wp-heading-inline">Notes</h1> <a class="page-title-action" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mcied_csv&tout=1&portail=' . $p ), 'mcied_csv' ) ) . '">Exporter le tableau (CSV)</a><hr class="wp-header-end">';
	echo '<p>Toutes les notes des comptes qui ont remis au moins une copie. Moyenne sur 20, pondérée par les coefficients ; les notes non validées sont en italique. Cliquez sur une note pour ouvrir la copie.</p>';
	echo '<form method="get" class="cards" style="align-items:center"><input type="hidden" name="page" value="mcied"><input type="hidden" name="vue" value="notes"><select name="portail"><option value="">Tous les portails</option>';
	foreach ( mcied_portails() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $p, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	echo '</select><select name="eleve"><option value="">Tous les élèves</option>';
	foreach ( mcied_eleves_actifs() as $u ) { echo '<option value="' . (int) $u->ID . '"' . selected( $el, $u->ID, false ) . '>' . esc_html( $u->display_name ) . '</option>'; }
	echo '</select><button class="button">Afficher</button></form>';
	if ( ! $lignes ) { echo '<p class="muted">Aucune note pour le moment.</p>'; return; }
	echo '<div style="overflow:auto"><table class="widefat striped notes"><thead><tr><th>Élève</th>';
	foreach ( $devs as $d ) { echo '<th class="r" title="' . esc_attr( $d->post_title ) . '"><a href="' . esc_url( mcied_url( 'rendus', array( 'devoir' => $d->ID ) ) ) . '">' . esc_html( wp_trim_words( $d->post_title, 4, '…' ) ) . '</a><br><span class="muted">/' . esc_html( mcied_opt( $d->ID, 'note_sur' ) ) . ' · coef ' . esc_html( mcied_meta( $d->ID, 'coef' ) ) . '</span></th>'; }
	echo '<th class="r">Moyenne /20</th><th class="r">Copies</th></tr></thead><tbody>';
	$col = array();
	foreach ( $lignes as $l ) {
		echo '<tr><td><a href="' . esc_url( mcied_url( 'notes', array( 'eleve' => $l['u']->ID ) ) ) . '"><strong>' . esc_html( $l['u']->display_name ) . '</strong></a><br><span class="muted">' . esc_html( $l['u']->user_login ) . '</span></td>';
		$nb = 0;
		foreach ( $devs as $d ) {
			list( $rid, $n, $st ) = $l['notes'][ $d->ID ];
			if ( $rid ) { $nb++; }
			if ( null !== $n ) { $col[ $d->ID ][] = $n; }
			echo '<td class="r">' . ( $rid ? '<a href="' . esc_url( mcied_url( 'rendu', array( 'id' => $rid ) ) ) . '">' . ( null !== $n ? ( 'valide' === $st ? '<strong>' . esc_html( $n ) . '</strong>' : '<em>' . esc_html( $n ) . '</em>' ) : '<span class="tag">' . esc_html( mcied_statuts_rendu()[ $st ] ?? '…' ) . '</span>' ) . '</a>' : '<span class="muted">—</span>' ) . '</td>';
		}
		echo '<td class="r"><strong>' . ( null !== $l['moy'] ? esc_html( number_format_i18n( $l['moy'], 2 ) ) : '—' ) . '</strong></td><td class="r">' . (int) $nb . '</td></tr>';
	}
	echo '</tbody><tfoot><tr><th>Moyenne de la classe</th>';
	foreach ( $devs as $d ) { $c = $col[ $d->ID ] ?? array(); echo '<th class="r">' . ( $c ? esc_html( number_format_i18n( array_sum( $c ) / count( $c ), 2 ) ) . '<br><span class="muted">min ' . esc_html( min( $c ) ) . ' · max ' . esc_html( max( $c ) ) . '</span>' : '—' ) . '</th>'; }
	$m = array_filter( wp_list_pluck( $lignes, 'moy' ), function ( $x ) { return null !== $x; } );
	echo '<th class="r">' . ( $m ? esc_html( number_format_i18n( array_sum( $m ) / count( $m ), 2 ) ) : '—' ) . '</th><th></th></tr></tfoot></table></div>';
}

/* Export CSV (un devoir ou tout le tableau) */
add_action( 'admin_post_mcied_csv', function () {
	check_admin_referer( 'mcied_csv' );
	if ( ! mcied_est_enseignant() ) { wp_die( '', 403 ); }
	$out = fopen( 'php://temp', 'w+' );
	fwrite( $out, "\xEF\xBB\xBF" );
	if ( ! empty( $_GET['devoir'] ) ) {
		$d = (int) $_GET['devoir'];
		fputcsv( $out, array( 'Élève', 'Identifiant', 'E-mail', 'Remis le', 'Retard (j)', 'Tentative', 'État', 'Note IA', 'Note enseignant', 'Note finale', 'Sur', 'Similarité (%)', 'Commentaire' ), ';' );
		foreach ( mcied_rendus( $d ) as $r ) {
			$u  = get_userdata( $r->post_author );
			$ts = (int) get_post_meta( $r->ID, '_mcied_remis_le', true );
			$pl = (array) get_post_meta( $r->ID, '_mcied_plagiat', true );
			fputcsv( $out, array( $u ? $u->display_name : '', $u ? $u->user_login : '', $u ? $u->user_email : '', $ts ? wp_date( 'd/m/Y H:i', $ts ) : '', $ts ? mcied_retard_jours( $d, $ts ) : '', get_post_meta( $r->ID, '_mcied_tentative', true ), mcied_statuts_rendu()[ mcied_meta( $r->ID, 'statut_rendu' ) ] ?? '', get_post_meta( $r->ID, '_mcied_note_ia', true ), get_post_meta( $r->ID, '_mcied_note_ens', true ), mcied_note_finale( $r->ID ), mcied_opt( $d, 'note_sur' ), $pl[1] ?? '', (string) get_post_meta( $r->ID, '_mcied_commentaire_ens', true ) ), ';' );
		}
		$nom = 'notes-' . sanitize_title( get_the_title( $d ) );
	} else {
		list( $devs, $lignes ) = mcied_tableau_notes( sanitize_key( $_GET['portail'] ?? '' ) );
		fputcsv( $out, array_merge( array( 'Élève', 'Identifiant' ), array_map( function ( $d ) { return $d->post_title . ' (/' . mcied_opt( $d->ID, 'note_sur' ) . ')'; }, $devs ), array( 'Moyenne /20' ) ), ';' );
		foreach ( $lignes as $l ) {
			$row = array( $l['u']->display_name, $l['u']->user_login );
			foreach ( $devs as $d ) { $row[] = null !== $l['notes'][ $d->ID ][1] ? str_replace( '.', ',', (string) $l['notes'][ $d->ID ][1] ) : ''; }
			$row[] = null !== $l['moy'] ? str_replace( '.', ',', (string) round( $l['moy'], 2 ) ) : '';
			fputcsv( $out, $row, ';' );
		}
		$nom = 'notes-devoirs';
	}
	rewind( $out );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $nom . '-' . wp_date( 'Y-m-d' ) . '.csv"' );
	echo stream_get_contents( $out ); // phpcs:ignore
	exit;
} );

/* Export JSON des modèles */
add_action( 'admin_post_mcied_export_modeles', function () {
	check_admin_referer( 'mcied_export_modeles' );
	if ( ! mcied_est_enseignant() ) { wp_die( '', 403 ); }
	$out = array();
	foreach ( get_posts( array( 'post_type' => 'mcied_modele', 'post_status' => 'any', 'numberposts' => -1 ) ) as $m ) {
		$x = array( 'titre' => $m->post_title, 'enonce' => $m->post_content );
		foreach ( array_keys( mcied_champs() ) as $k ) { $x[ $k ] = mcied_meta( $m->ID, $k ); }
		$out[] = $x;
	}
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="modeles-devoirs-' . wp_date( 'Y-m-d' ) . '.json"' );
	echo wp_json_encode( array( 'mcie_devoirs' => MCIED_VERSION, 'modeles' => $out ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore
	exit;
} );

/* ---------- Réglages ---------- */

function mcied_page_reglages() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$r = mcied_reglages();
	$t = get_transient( 'mcied_test_ia_' . get_current_user_id() );
	if ( $t ) { delete_transient( 'mcied_test_ia_' . get_current_user_id() ); echo '<div class="notice notice-' . ( 'ok' === $t ? 'success' : 'error' ) . '"><p>' . esc_html( 'ok' === $t ? 'Connexion au service d\'IA réussie.' : $t ) . '</p></div>'; }
	echo '<h1>Réglages des devoirs</h1>' . mcied_form_debut( 'reglages' );
	$ligne = function ( $lab, $html, $aide = '' ) { echo '<tr><th>' . esc_html( $lab ) . '</th><td>' . $html . ( $aide ? '<p class="description">' . wp_kses_post( $aide ) . '</p>' : '' ) . '</td></tr>'; };
	$cb = function ( $k, $lab ) use ( $r ) { return '<label><input type="checkbox" name="r[' . esc_attr( $k ) . ']" value="1"' . checked( (int) $r[ $k ], 1, false ) . '> ' . esc_html( $lab ) . '</label>'; };
	$nb = function ( $k, $step = '1' ) use ( $r ) { return '<input type="number" step="' . esc_attr( $step ) . '" name="r[' . esc_attr( $k ) . ']" value="' . esc_attr( $r[ $k ] ) . '">'; };

	echo '<h2>Intelligence artificielle</h2><table class="form-table">';
	$ligne( 'Correction par l\'IA', $cb( 'ia_actif', 'Activée' ) . '<br>' . $cb( 'ia_auto', 'Corriger automatiquement à la remise (sinon à la demande)' ) . '<br>' . $cb( 'ia_detecter_ia', 'Estimer si la copie semble rédigée par une IA (indice, pas une preuve)' ) );
	$f = '<select name="r[ia_fournisseur]">';
	foreach ( array( 'anthropic' => 'Anthropic (Claude)', 'openai' => 'OpenAI', 'mistral' => 'Mistral AI', 'compatible' => 'Compatible OpenAI (Ollama, LM Studio, serveur interne)' ) as $k => $l ) { $f .= '<option value="' . esc_attr( $k ) . '"' . selected( $r['ia_fournisseur'], $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	$ligne( 'Fournisseur', $f . '</select>' );
	$ligne( 'Modèle', '<input class="regular-text" name="r[ia_modele]" value="' . esc_attr( $r['ia_modele'] ) . '">', 'Exemples : <code>claude-sonnet-5-5</code>, <code>claude-haiku-5-5</code>, <code>gpt-4.1-mini</code>, <code>mistral-large-latest</code>, <code>llama3.1</code> (Ollama).' );
	$ligne( 'Adresse du service compatible', '<input class="regular-text" name="r[ia_url]" value="' . esc_attr( $r['ia_url'] ) . '" placeholder="http://192.168.10.50:11434/v1">', 'Seulement pour « Compatible OpenAI ». Un modèle local garde les copies sur votre réseau.' );
	$cle = mcied_cle_ia();
	$ligne( 'Clé d\'API', defined( 'MCIED_CLE_IA' ) ? '<em>Définie dans wp-config.php (MCIED_CLE_IA).</em>' : '<input type="password" class="regular-text" name="cle_ia" value="" autocomplete="new-password" placeholder="' . esc_attr( $cle ? 'Enregistrée (••••' . substr( $cle, -4 ) . ') – laisser vide pour la garder' : 'Coller la clé' ) . '"> <label><input type="checkbox" name="cle_ia_suppr" value="1"> Supprimer la clé</label>', 'La clé n\'est jamais réaffichée. Plus sûr : <code>define( \'MCIED_CLE_IA\', \'…\' );</code> dans wp-config.php.' );
	$ligne( 'Règle de notation IA', $cb( 'ia_regle', 'Réduire la note selon la part de la copie entièrement rédigée par une IA' ) . '<br>Aucune réduction jusqu\'à ' . $nb( 'ia_seuil' ) . ' % · note à 0 à partir de ' . $nb( 'ia_zero' ) . ' %', 'Entre les deux, la note baisse proportionnellement (avec 50 / 100 : 60 % → 80 % de la note, 70 % → 60 %, 80 % → 40 %, 90 % → 20 %, 100 % → 0). Une aide ponctuelle de l\'IA ne compte pas. L\'enseignant peut corriger le pourcentage sur chaque copie.' );
	$ligne( 'Température', $nb( 'ia_temperature', '0.1' ), '0 à 1 ; bas = corrections plus constantes.' );
	$ligne( 'Longueur de réponse maximale (jetons)', $nb( 'ia_max_tokens' ) );
	$ligne( 'Délai d\'attente (secondes)', $nb( 'ia_delai' ) );
	$ligne( 'Longueur de copie envoyée (caractères)', $nb( 'ia_max_car' ) );
	$ligne( 'Consignes générales de correction', '<textarea class="large-text" rows="5" name="r[ia_consignes]">' . esc_textarea( $r['ia_consignes'] ) . '</textarea>' );
	echo '</table><p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mcied_test_ia' ), 'mcied_test_ia' ) ) . '">Tester la connexion</a> <span class="description">(enregistrez d\'abord vos réglages)</span></p>';

	echo '<h2>Notes</h2><table class="form-table">';
	$ligne( 'Note maximale par défaut', $nb( 'note_sur', '0.5' ) );
	$ligne( 'Arrondi', $nb( 'arrondi', '0.25' ), '0,5 : au demi-point ; 0 : pas d\'arrondi.' );
	$v = '<select name="r[note_visible]">';
	foreach ( array( 'immediat' => 'Dès la correction par l\'IA', 'apres_validation' => 'Après validation par l\'enseignant', 'apres_echeance' => 'Après l\'échéance' ) as $k => $l ) { $v .= '<option value="' . esc_attr( $k ) . '"' . selected( $r['note_visible'], $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	$ligne( 'Note visible par l\'élève', $v . '</select>' );
	echo '</table><h2>Remise des copies</h2><table class="form-table">';
	$ligne( 'Formats acceptés', '<input class="large-text" name="r[formats]" value="' . esc_attr( $r['formats'] ) . '">', 'Extensions séparées par des virgules.' );
	$ligne( 'Taille maximale par fichier (Mo)', $nb( 'taille_max_mo' ), 'Limite du serveur : ' . esc_html( size_format( wp_max_upload_size() ) ) . '.' );
	$ligne( 'Fichiers par copie', $nb( 'fichiers_max' ) );
	$ligne( 'Tentatives par devoir', $nb( 'tentatives' ) );
	$ligne( 'Retards', $cb( 'retard_toleres', 'Accepter les copies en retard' ) . '<br>Pénalité par jour : ' . $nb( 'penalite_jour', '0.5' ) . ' point(s) · retard maximal : ' . $nb( 'retard_max_j' ) . ' jour(s)' );
	$ligne( 'Similarité entre copies', $cb( 'plagiat_actif', 'Comparer les copies d\'un même devoir' ) . '<br>Signaler à partir de ' . $nb( 'plagiat_seuil' ) . ' % de passages communs' );
	echo '</table><h2>E-mails</h2><table class="form-table">';
	$ligne( 'Élèves', $cb( 'mail_attribution', 'Nouveau devoir attribué' ) . '<br>' . $cb( 'mail_rappel', 'Rappel avant l\'échéance' ) . ' – jours avant : <input name="r[rappels_j]" value="' . esc_attr( $r['rappels_j'] ) . '" style="width:80px"><br>' . $cb( 'mail_note', 'Note disponible' ) );
	$ligne( 'Enseignant', $cb( 'mail_enseignant', 'Copie remise et corrigée, à valider' ) );
	echo '</table><h2>Droits et confidentialité</h2><table class="form-table">';
	$ro = '';
	foreach ( wp_roles()->get_names() as $k => $l ) { $ro .= '<label style="display:inline-block;margin-right:12px"><input type="checkbox" name="r[roles_enseignant][]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, (array) $r['roles_enseignant'], true ), true, false ) . '> ' . esc_html( translate_user_role( $l ) ) . '</label>'; }
	$ligne( 'Rôles enseignants', $ro, 'Ils créent les devoirs et les modèles, corrigent et voient les notes.' );
	$ligne( 'Conservation des copies (mois)', $nb( 'purge_mois' ), '0 : pas de suppression automatique. Fichiers stockés dans <code>uploads/mcie-devoirs</code>, inaccessibles directement.' );
	$ligne( 'Adresse de l\'espace élève', home_url( '/' ) . '<input name="r[page_eleve]" value="' . esc_attr( $r['page_eleve'] ) . '" style="width:160px">/', 'Shortcode équivalent : <code>[mcie_devoirs]</code>.' );
	echo '</table><p><button class="button button-primary">Enregistrer les réglages</button></p></form>';
}

/* ---------- Journal ---------- */

function mcied_page_journal() {
	echo '<h1>Journal</h1><table class="widefat striped"><thead><tr><th>Date</th><th>Compte</th><th>Action</th><th>Objet</th><th>Détail</th></tr></thead><tbody>';
	$l = (array) get_option( 'mcied_journal', array() );
	if ( ! $l ) { echo '<tr><td colspan="5" class="muted">Vide.</td></tr>'; }
	foreach ( array_slice( $l, 0, 300 ) as $x ) {
		$t = get_post_type( $x['o'] );
		$lien = 'mcied_rendu' === $t ? mcied_url( 'rendu', array( 'id' => $x['o'] ) ) : ( 'mcied_devoir' === $t ? mcied_url( 'devoir', array( 'id' => $x['o'] ) ) : ( 'mcied_modele' === $t ? mcied_url( 'modele', array( 'id' => $x['o'] ) ) : '' ) );
		echo '<tr><td>' . esc_html( wp_date( 'd/m/Y H:i', $x['t'] ) ) . '</td><td>' . esc_html( $x['u'] ? get_the_author_meta( 'display_name', $x['u'] ) : 'système' ) . '</td><td>' . esc_html( $x['q'] ) . '</td><td>' . ( $lien ? '<a href="' . esc_url( $lien ) . '">' . esc_html( get_the_title( $x['o'] ) ?: '#' . $x['o'] ) . '</a>' : '' ) . '</td><td>' . esc_html( $x['d'] ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

/* ======================================================================
 * Traitement des formulaires
 * ==================================================================== */

/** Enregistre les champs communs d'un modèle ou d'un devoir */
function mcied_enregistrer_communs( $id, $in ) {
	$bar = array();
	foreach ( (array) ( $in['bareme'] ?? array() ) as $c ) {
		$lib = sanitize_text_field( $c['libelle'] ?? '' );
		if ( '' === $lib ) { continue; }
		$bar[] = array( 'id' => sanitize_key( $c['id'] ?? uniqid( 'c' ) ) ?: uniqid( 'c' ), 'libelle' => $lib, 'points' => max( 0, (float) ( $c['points'] ?? 0 ) ), 'description' => sanitize_text_field( $c['description'] ?? '' ) );
	}
	mcied_set_meta( $id, 'bareme', $bar );
	mcied_set_meta( $id, 'portails', array_values( array_intersect( (array) ( $in['portails'] ?? array() ), array_keys( mcied_portails() ) ) ) );
	foreach ( array( 'matiere', 'duree', 'tags', 'formats' ) as $k ) { mcied_set_meta( $id, $k, sanitize_text_field( $in[ $k ] ?? '' ) ); }
	foreach ( array( 'attendus', 'consignes_ia', 'consignes', 'competences' ) as $k ) { mcied_set_meta( $id, $k, sanitize_textarea_field( $in[ $k ] ?? '' ) ); }
	mcied_set_meta( $id, 'pdf', esc_url_raw( $in['pdf'] ?? '' ) );
	mcied_set_meta( $id, 'modalite', in_array( $in['modalite'] ?? '', array( 'individuel', 'binome', 'groupe' ), true ) ? $in['modalite'] : 'individuel' );
	mcied_set_meta( $id, 'tentatives', max( 0, (int) ( $in['tentatives'] ?? 0 ) ) );
	mcied_set_meta( $id, 'texte_requis', empty( $in['texte_requis'] ) ? 0 : 1 );
	mcied_set_meta( $id, 'fichier_requis', empty( $in['fichier_requis'] ) ? 0 : 1 );
}

/** Copie les méta-données d'un modèle/devoir vers un autre */
function mcied_copier( $src, $type, $titre = '' ) {
	$s  = get_post( $src );
	$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $titre ?: $s->post_title, 'post_content' => $s->post_content, 'post_author' => get_current_user_id() ) );
	if ( ! $id || is_wp_error( $id ) ) { return 0; }
	foreach ( array_keys( mcied_champs() ) as $k ) { mcied_set_meta( $id, $k, mcied_meta( $src, $k ) ); }
	return $id;
}

/** E-mail d'attribution */
function mcied_notifier( $devoir_id ) {
	$d = get_post( $devoir_id );
	$e = (int) mcied_meta( $devoir_id, 'echeance' );
	$n = 0;
	foreach ( mcied_destinataires( $devoir_id ) as $uid ) {
		if ( mcied_mail( $uid, 'Nouveau devoir : ' . $d->post_title, sprintf( "Un devoir vous est attribué : « %s ».%s\n\nÀ rendre depuis votre espace « Mes devoirs ».", $d->post_title, $e ? "\nÀ rendre avant le " . wp_date( 'j F Y à H:i', $e ) . '.' : '' ) ) ) { $n++; }
	}
	return $n;
}

add_action( 'admin_post_mcied', function () {
	check_admin_referer( 'mcied', '_mcied' );
	if ( ! mcied_est_enseignant() ) { wp_die( 'Accès refusé.', 403 ); }
	$in = wp_unslash( $_POST );
	$op = sanitize_key( $in['op'] ?? '' );
	$id = (int) ( $in['id'] ?? 0 );

	switch ( $op ) {
		case 'modele_save':
			$data = array( 'post_type' => 'mcied_modele', 'post_status' => 'publish', 'post_title' => sanitize_text_field( $in['titre'] ?? '' ), 'post_content' => wp_kses_post( $in['enonce'] ?? '' ) );
			if ( $id && 'mcied_modele' === get_post_type( $id ) ) { $data['ID'] = $id; wp_update_post( wp_slash( $data ) ); } else { $data['post_author'] = get_current_user_id(); $id = wp_insert_post( wp_slash( $data ) ); }
			mcied_enregistrer_communs( $id, $in );
			mcied_log( 'Modèle enregistré', $id, $data['post_title'] );
			mcied_aller( mcied_url( 'modele', array( 'id' => $id ) ), 'ok', 'Modèle enregistré.' );
		case 'modele_dup':
			$n = mcied_copier( $id, 'mcied_modele', get_the_title( $id ) . ' (copie)' );
			mcied_log( 'Modèle dupliqué', $n );
			mcied_aller( mcied_url( 'modele', array( 'id' => $n ) ), 'ok', 'Modèle dupliqué.' );
		case 'modele_del':
			if ( 'mcied_modele' === get_post_type( $id ) ) { mcied_log( 'Modèle supprimé', 0, get_the_title( $id ) ); wp_delete_post( $id, true ); }
			mcied_aller( mcied_url( 'modeles' ), 'ok', 'Modèle supprimé.' );
		case 'modeles_bulk':
			$ids = array_map( 'intval', (array) ( $in['ids'] ?? array() ) );
			foreach ( $ids as $m ) {
				if ( 'mcied_modele' !== get_post_type( $m ) ) { continue; }
				if ( 'supprimer' === ( $in['faire'] ?? '' ) ) { wp_delete_post( $m, true ); } elseif ( 'dupliquer' === ( $in['faire'] ?? '' ) ) { mcied_copier( $m, 'mcied_modele', get_the_title( $m ) . ' (copie)' ); }
			}
			mcied_log( 'Action groupée sur les modèles', 0, ( $in['faire'] ?? '' ) . ' × ' . count( $ids ) );
			mcied_aller( mcied_url( 'modeles' ), 'ok', count( $ids ) . ' modèle(s) traité(s).' );
		case 'modeles_import':
			$j = ! empty( $_FILES['fichier']['tmp_name'] ) && is_uploaded_file( $_FILES['fichier']['tmp_name'] ) ? json_decode( (string) file_get_contents( $_FILES['fichier']['tmp_name'] ), true ) : null; // phpcs:ignore
			$n = 0;
			foreach ( (array) ( $j['modeles'] ?? array() ) as $m ) {
				$mid = wp_insert_post( array( 'post_type' => 'mcied_modele', 'post_status' => 'publish', 'post_title' => sanitize_text_field( $m['titre'] ?? 'Modèle importé' ), 'post_content' => wp_kses_post( $m['enonce'] ?? '' ), 'post_author' => get_current_user_id() ) );
				if ( ! $mid || is_wp_error( $mid ) ) { continue; }
				$m['bareme'] = array_map( function ( $c ) { return array( 'id' => $c['id'] ?? uniqid( 'c' ), 'libelle' => $c['libelle'] ?? '', 'points' => $c['points'] ?? 0, 'description' => $c['description'] ?? '' ); }, (array) ( $m['bareme'] ?? array() ) );
				mcied_enregistrer_communs( $mid, $m );
				$n++;
			}
			mcied_aller( mcied_url( 'modeles' ), $n ? 'ok' : 'err', $n ? $n . ' modèle(s) importé(s).' : 'Fichier non reconnu.' );
		case 'modele_vers_devoir':
			$n = mcied_copier( $id, 'mcied_devoir' );
			mcied_set_meta( $n, 'modele', $id );
			mcied_set_meta( $n, 'statut', 'brouillon' );
			mcied_set_meta( $n, 'echeance', strtotime( '+14 days 23:59', current_time( 'timestamp' ) ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) );
			mcied_set_meta( $n, 'cibles_portails', mcied_meta( $id, 'portails' ) );
			mcied_log( 'Devoir créé depuis un modèle', $n, get_the_title( $id ) );
			mcied_aller( mcied_url( 'devoir', array( 'id' => $n ) ), 'ok', 'Devoir créé à partir du modèle (brouillon) : vérifiez les dates et l\'attribution, puis « Ouvrir aux élèves ».' );
		case 'devoir_save':
			$data = array( 'post_type' => 'mcied_devoir', 'post_status' => 'publish', 'post_title' => sanitize_text_field( $in['titre'] ?? '' ), 'post_content' => wp_kses_post( $in['enonce'] ?? '' ) );
			$nouveau = ! ( $id && 'mcied_devoir' === get_post_type( $id ) );
			if ( ! $nouveau ) { $data['ID'] = $id; wp_update_post( wp_slash( $data ) ); } else { $data['post_author'] = get_current_user_id(); $id = wp_insert_post( wp_slash( $data ) ); }
			mcied_enregistrer_communs( $id, $in );
			$avant = mcied_meta( $id, 'statut' );
			mcied_set_meta( $id, 'statut', array_key_exists( $in['statut'] ?? '', mcied_statuts_devoir() ) ? $in['statut'] : 'brouillon' );
			mcied_set_meta( $id, 'ouverture', mcied_date_post( $in['ouverture'] ?? '' ) );
			mcied_set_meta( $id, 'echeance', mcied_date_post( $in['echeance'] ?? '' ) );
			mcied_set_meta( $id, 'tous', empty( $in['tous'] ) ? 0 : 1 );
			mcied_set_meta( $id, 'cibles_users', array_map( 'intval', (array) ( $in['cibles_users'] ?? array() ) ) );
			mcied_set_meta( $id, 'cibles_roles', array_map( 'sanitize_key', (array) ( $in['cibles_roles'] ?? array() ) ) );
			mcied_set_meta( $id, 'cibles_groupes', array_map( 'sanitize_text_field', (array) ( $in['cibles_groupes'] ?? array() ) ) );
			mcied_set_meta( $id, 'cibles_portails', array_values( array_intersect( (array) ( $in['cibles_portails'] ?? array() ), array_keys( mcied_portails() ) ) ) );
			mcied_set_meta( $id, 'ia_auto', (int) ( $in['ia_auto'] ?? -1 ) );
			mcied_set_meta( $id, 'note_visible', in_array( $in['note_visible'] ?? '', array( '', 'immediat', 'apres_validation', 'apres_echeance' ), true ) ? $in['note_visible'] : '' );
			mcied_set_meta( $id, 'penalite_jour', (float) ( $in['penalite_jour'] ?? -1 ) );
			mcied_set_meta( $id, 'retard_max_j', (int) ( $in['retard_max_j'] ?? -1 ) );
			mcied_set_meta( $id, 'note_sur', max( 0, (float) ( $in['note_sur'] ?? 0 ) ) );
			mcied_set_meta( $id, 'coef', max( 0, (float) ( $in['coef'] ?? 1 ) ) );
			mcied_set_meta( $id, 'publier_correction', empty( $in['publier_correction'] ) ? 0 : 1 );
			$msg = 'Devoir enregistré.';
			if ( ( ! empty( $in['notifier'] ) || ( 'publie' === mcied_meta( $id, 'statut' ) && 'publie' !== $avant && mcied_reglages( 'mail_attribution' ) ) ) && 'publie' === mcied_meta( $id, 'statut' ) ) { $msg .= ' ' . mcied_notifier( $id ) . ' élève(s) prévenu(s) par e-mail.'; }
			mcied_log( $nouveau ? 'Devoir créé' : 'Devoir modifié', $id, $data['post_title'] );
			mcied_aller( mcied_url( 'devoir', array( 'id' => $id ) ), 'ok', $msg );
		case 'devoir_statut':
			$s = sanitize_key( $in['statut'] ?? '' );
			if ( array_key_exists( $s, mcied_statuts_devoir() ) ) {
				$avant = mcied_meta( $id, 'statut' );
				mcied_set_meta( $id, 'statut', $s );
				$msg = 'État : ' . mcied_statuts_devoir()[ $s ] . '.';
				if ( 'publie' === $s && 'publie' !== $avant && mcied_reglages( 'mail_attribution' ) ) { $msg .= ' ' . mcied_notifier( $id ) . ' élève(s) prévenu(s).'; }
				mcied_log( 'Changement d\'état du devoir', $id, $s );
				mcied_aller( mcied_url( 'devoir', array( 'id' => $id ) ), 'ok', $msg );
			}
			mcied_aller( mcied_url( 'devoirs' ) );
		case 'devoir_notifier':
			mcied_aller( mcied_url( 'devoir', array( 'id' => $id ) ), 'ok', mcied_notifier( $id ) . ' élève(s) prévenu(s) par e-mail.' );
		case 'devoir_dup':
			$n = mcied_copier( $id, 'mcied_devoir', get_the_title( $id ) . ' (copie)' );
			foreach ( array_keys( mcied_champs_devoir() ) as $k ) { mcied_set_meta( $n, $k, mcied_meta( $id, $k ) ); }
			mcied_set_meta( $n, 'statut', 'brouillon' );
			mcied_aller( mcied_url( 'devoir', array( 'id' => $n ) ), 'ok', 'Devoir dupliqué (brouillon).' );
		case 'devoir_vers_modele':
			$n = mcied_copier( $id, 'mcied_modele' );
			mcied_aller( mcied_url( 'modele', array( 'id' => $n ) ), 'ok', 'Modèle créé à partir du devoir.' );
		case 'devoir_del':
			if ( 'mcied_devoir' === get_post_type( $id ) ) {
				foreach ( mcied_rendus( $id ) as $r ) { mcied_supprimer_rendu( $r->ID ); }
				mcied_log( 'Devoir supprimé', 0, get_the_title( $id ) );
				wp_delete_post( $id, true );
			}
			mcied_aller( mcied_url( 'devoirs' ), 'ok', 'Devoir et copies supprimés.' );
		case 'rendu_valider':
			$n = trim( (string) ( $in['note'] ?? '' ) );
			'' === $n ? delete_post_meta( $id, '_mcied_note_ens' ) : update_post_meta( $id, '_mcied_note_ens', max( 0, (float) str_replace( ',', '.', $n ) ) );
			update_post_meta( $id, '_mcied_commentaire_ens', sanitize_textarea_field( $in['commentaire'] ?? '' ) );
			empty( $in['sans_penalite'] ) ? delete_post_meta( $id, '_mcied_sans_penalite' ) : update_post_meta( $id, '_mcied_sans_penalite', 1 );
			$pia = trim( (string) ( $in['part_ia'] ?? '' ) );
			'' === $pia ? delete_post_meta( $id, '_mcied_part_ia_ens' ) : update_post_meta( $id, '_mcied_part_ia_ens', max( 0, min( 100, (int) $pia ) ) );
			empty( $in['sans_reduction_ia'] ) ? delete_post_meta( $id, '_mcied_sans_reduction_ia' ) : update_post_meta( $id, '_mcied_sans_reduction_ia', 1 );
			$s = in_array( $in['statut'] ?? '', array( 'valide', 'a_revoir', 'corrige_ia' ), true ) ? $in['statut'] : 'valide';
			mcied_set_meta( $id, 'statut_rendu', $s );
			update_post_meta( $id, '_mcied_valide_par', get_current_user_id() );
			$d = (int) wp_get_post_parent_id( $id );
			if ( 'valide' === $s && mcied_reglages( 'mail_note' ) ) { mcied_mail( get_post_field( 'post_author', $id ), 'Votre note est disponible', sprintf( "Votre copie pour « %s » est notée : %s / %s.", get_the_title( $d ), mcied_note_finale( $id ), mcied_opt( $d, 'note_sur' ) ) ); }
			if ( 'a_revoir' === $s ) { mcied_mail( get_post_field( 'post_author', $id ), 'Devoir à refaire', sprintf( "Votre copie pour « %s » est à refaire. Commentaire de l'enseignant :\n\n%s", get_the_title( $d ), (string) get_post_meta( $id, '_mcied_commentaire_ens', true ) ) ); }
			mcied_log( 'Note enregistrée', $id, mcied_note_finale( $id ) . ' (' . $s . ')' );
			mcied_aller( mcied_url( 'rendu', array( 'id' => $id ) ), 'ok', 'Enregistré.' );
		case 'rendu_corriger':
			mcied_programmer_correction( $id );
			mcied_aller( mcied_url( 'rendu', array( 'id' => $id ) ), 'ok', 'Correction demandée à l\'IA : rechargez la page dans quelques instants.' );
		case 'rendu_del':
			$d = (int) wp_get_post_parent_id( $id );
			if ( 'mcied_rendu' === get_post_type( $id ) ) { mcied_log( 'Copie supprimée', $d ); mcied_supprimer_rendu( $id ); }
			mcied_aller( mcied_url( 'rendus', array( 'devoir' => $d ) ), 'ok', 'Copie supprimée.' );
		case 'rendus_bulk':
			$ids = array_filter( array_map( 'intval', (array) ( $in['ids'] ?? array() ) ), function ( $r ) { return 'mcied_rendu' === get_post_type( $r ); } );
			foreach ( $ids as $r ) {
				switch ( $in['faire'] ?? '' ) {
					case 'valider': if ( '' !== get_post_meta( $r, '_mcied_note_ia', true ) ) { mcied_set_meta( $r, 'statut_rendu', 'valide' ); update_post_meta( $r, '_mcied_valide_par', get_current_user_id() ); } break;
					case 'corriger': mcied_programmer_correction( $r ); break;
					case 'supprimer': mcied_supprimer_rendu( $r ); break;
				}
			}
			mcied_log( 'Action groupée sur les copies', 0, ( $in['faire'] ?? '' ) . ' × ' . count( $ids ) );
			mcied_aller( wp_get_referer() ?: mcied_url( 'rendus' ), 'ok', count( $ids ) . ' copie(s) traitée(s).' );
		case 'reglages':
			if ( ! current_user_can( 'manage_options' ) ) { wp_die( '', 403 ); }
			$old = mcied_reglages();
			$r   = (array) ( $in['r'] ?? array() );
			$new = array();
			foreach ( $old as $k => $v ) {
				if ( is_array( $v ) ) { $new[ $k ] = array_map( 'sanitize_key', (array) ( $r[ $k ] ?? array() ) ); }
				elseif ( is_int( $v ) && in_array( $v, array( 0, 1 ), true ) && in_array( $k, array( 'ia_actif', 'ia_auto', 'ia_detecter_ia', 'ia_regle', 'retard_toleres', 'plagiat_actif', 'mail_attribution', 'mail_rappel', 'mail_note', 'mail_enseignant' ), true ) ) { $new[ $k ] = empty( $r[ $k ] ) ? 0 : 1; }
				elseif ( is_int( $v ) || is_float( $v ) ) { $new[ $k ] = isset( $r[ $k ] ) ? ( is_float( $v ) ? (float) str_replace( ',', '.', $r[ $k ] ) : (int) $r[ $k ] ) : $v; }
				elseif ( 'ia_consignes' === $k ) { $new[ $k ] = sanitize_textarea_field( $r[ $k ] ?? $v ); }
				elseif ( 'ia_url' === $k ) { $new[ $k ] = esc_url_raw( $r[ $k ] ?? '' ); }
				else { $new[ $k ] = sanitize_text_field( $r[ $k ] ?? $v ); }
			}
			$new['page_eleve'] = sanitize_title( $new['page_eleve'] ) ?: 'mes-devoirs';
			update_option( 'mcied_reglages', $new, false );
			/* droits des rôles enseignants */
			foreach ( wp_roles()->role_objects as $k => $role ) { in_array( $k, $new['roles_enseignant'], true ) ? $role->add_cap( 'mcied_gerer' ) : $role->remove_cap( 'mcied_gerer' ); }
			if ( ! empty( $in['cle_ia_suppr'] ) ) { delete_option( 'mcied_cle_ia' ); }
			elseif ( '' !== trim( (string) ( $in['cle_ia'] ?? '' ) ) ) { update_option( 'mcied_cle_ia', trim( (string) $in['cle_ia'] ), false ); }
			mcied_log( 'Réglages modifiés' );
			mcied_aller( mcied_url( 'reglages' ), 'ok', 'Réglages enregistrés.' );
	}
	mcied_aller( mcied_url() );
} );

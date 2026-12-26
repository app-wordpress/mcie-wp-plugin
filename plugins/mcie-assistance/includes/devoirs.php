<?php
/**
 * MCIE Assistance – dépôt de devoirs (1.24.0).
 *
 * - Bouton « Déposer mon devoir » dans la rubrique Devoirs des portails SIO 1 / SIO 2 (SISR et SLAM)
 *   et section « Déposer un devoir » dans Mon profil (dépôt par compte).
 * - Chaque dépôt crée un ticket de la catégorie « Dépôt de devoirs » (fichiers en pièces jointes privées)
 *   et part directement à l'adresse Contact du site.
 * - Administration des dépôts (menu « Devoirs déposés », tickets, pièces jointes) réservée aux formateurs
 *   et au niveau 3 / administrateurs WordPress. Les autres techniciens ne voient pas ces tickets ;
 *   l'élève voit ses propres dépôts.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const MCIEA_DEVOIRS_CAT = 'Dépôt de devoirs';

/* Catégorie ajoutée une fois à la liste des catégories */
add_action( 'init', function () {
	if ( get_option( 'mciea_devoirs_v1' ) ) { return; }
	$o = (array) get_option( 'mciea_reglages', array() );
	$c = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) ( $o['categories'] ?? mciea_opt( 'categories' ) ) ) ) );
	if ( ! in_array( MCIEA_DEVOIRS_CAT, $c, true ) ) { $c[] = MCIEA_DEVOIRS_CAT; }
	$o['categories'] = implode( "\n", $c );
	update_option( 'mciea_reglages', $o );
	update_option( 'mciea_devoirs_v1', time(), false );
}, 6 );

/** Formateurs, niveau 3 et administrateurs WordPress */
function mciea_devoirs_autorise( $user_id = 0 ) {
	$u = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
	if ( ! $u || ! $u->exists() ) { return false; }
	$ok = user_can( $u, 'manage_options' ) || user_can( $u, 'mcie_dev_web' )
		|| ( function_exists( 'mciea_niveau_compte' ) && 3 === (int) mciea_niveau_compte( $u->ID ) )
		|| (bool) array_intersect( array( 'editor', 'formateur', 'mcie_formateur' ), (array) $u->roles )
		|| (bool) array_intersect( array( 'formateurs', 'formateur', 'gg_formateurs' ), array_map( 'strtolower', (array) get_user_meta( $u->ID, 'mciel_cns', true ) ) )
		|| 'formateur' === (string) get_user_meta( $u->ID, 'mcie_promo', true );
	return (bool) apply_filters( 'mciea_devoirs_autorise', $ok, $u );
}

function mciea_est_devoir( $id ) { return (bool) get_post_meta( $id, '_mciea_devoir', true ); }

/** Portails (thème INFRAMCIE) */
function mciea_devoirs_portails() {
	$l = function_exists( 'mcie_portals' ) ? wp_list_pluck( mcie_portals(), 'short' ) : array();
	return $l ?: array( 'sio1' => 'SIO 1 · SISR', 'sio2' => 'SIO 2 · SISR', 'slam1' => 'SIO 1 · SLAM', 'slam2' => 'SIO 2 · SLAM' );
}
/** Portail par défaut d'un élève (promotion) */
function mciea_devoirs_portail_compte( $uid ) {
	$p = function_exists( 'mcie_promo_key' ) ? mcie_promo_key( $uid ) : (string) get_user_meta( $uid, 'mcie_promo', true );
	return array( 'sisr1' => 'sio1', 'sisr2' => 'sio2', 'slam1' => 'slam1', 'slam2' => 'slam2', 'sio1' => 'sio1', 'sio2' => 'sio2' )[ $p ] ?? '';
}

/* ------------------------------------------------------------------ */
/* Droits : tickets « dépôt de devoirs »                               */
/* ------------------------------------------------------------------ */
add_filter( 'mciea_can_view_pre', function ( $r, $id ) {
	if ( ! mciea_est_devoir( $id ) ) { return $r; }
	$p = get_post( $id );
	if ( $p && get_current_user_id() && (int) $p->post_author === get_current_user_id() ) { return true; }
	return mciea_devoirs_autorise();
}, 10, 2 );

/* Listes de tickets : les dépôts n'apparaissent pas aux techniciens non autorisés */
add_action( 'pre_get_posts', function ( $q ) {
	if ( MCIEA_CPT !== $q->get( 'post_type' ) || ! is_user_logged_in() || mciea_devoirs_autorise() || $q->get( 'mciea_devoirs' ) ) { return; }
	if ( (int) $q->get( 'author' ) === get_current_user_id() ) { return; }
	$mq   = (array) $q->get( 'meta_query' );
	$mq[] = array( 'key' => '_mciea_devoir', 'compare' => 'NOT EXISTS' );
	$q->set( 'meta_query', $mq );
} );
add_filter( 'map_meta_cap', function ( $caps, $cap, $uid, $args ) {
	if ( ! in_array( $cap, array( 'edit_post', 'read_post', 'delete_post' ), true ) || empty( $args[0] ) ) { return $caps; }
	if ( MCIEA_CPT !== get_post_type( $args[0] ) || ! mciea_est_devoir( $args[0] ) || mciea_devoirs_autorise( $uid ) ) { return $caps; }
	return array( 'do_not_allow' );
}, 10, 4 );

/* ------------------------------------------------------------------ */
/* Dépôt                                                               */
/* ------------------------------------------------------------------ */
add_action( 'admin_post_mciea_devoir', 'mciea_devoir_deposer' );
add_action( 'admin_post_nopriv_mciea_devoir', function () { auth_redirect(); } );
function mciea_devoir_deposer() {
	check_admin_referer( 'mciea_devoir', '_mciea_dv' );
	$u      = wp_get_current_user();
	$retour = wp_validate_redirect( wp_unslash( $_POST['retour'] ?? '' ), home_url( '/' ) ); // phpcs:ignore
	$back   = function ( $a ) use ( $retour ) { wp_safe_redirect( add_query_arg( $a, $retour ) . '#mciea-devoir' ); exit; };
	if ( empty( $_FILES['mciea_pj']['name'][0] ) ) { $back( array( 'devoir_err' => 'fichier' ) ); } // phpcs:ignore
	$portails = mciea_devoirs_portails();
	$portail  = sanitize_key( wp_unslash( $_POST['portail'] ?? '' ) ); // phpcs:ignore
	$plab     = $portails[ $portail ] ?? 'Portail non précisé';
	$devoir   = mb_substr( sanitize_text_field( wp_unslash( $_POST['devoir'] ?? '' ) ), 0, 120 ); // phpcs:ignore
	$note     = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ), 0, 3000 ); // phpcs:ignore
	if ( '' === $devoir ) { $back( array( 'devoir_err' => 'devoir' ) ); }
	$nom = $u->display_name ? $u->display_name : $u->user_login;
	$msg = "Dépôt de devoir\n\nÉlève : " . $nom . ' (' . $u->user_login . ")\nPortail : " . $plab . "\nDevoir : " . $devoir
		. ( function_exists( 'mcie_ecole_get' ) && mcie_ecole_get( $u->ID ) ? "\nÉcole : " . mcie_ecole_get( $u->ID ) : '' )
		. ( function_exists( 'mcie_promo_label' ) && mcie_promo_label( $u->ID ) ? "\nPromotion : " . mcie_promo_label( $u->ID ) : '' )
		. ( '' !== $note ? "\n\nMessage de l'élève :\n" . $note : '' );
	$id = mciea_creer_ticket( array(
		'nom' => $nom, 'email' => $u->user_email, 'sujet' => 'Dépôt de devoir – ' . $plab . ' – ' . $devoir,
		'message' => $msg, 'source' => 'Rubrique Devoirs (' . $plab . ')', 'type' => 'demande', 'cat' => MCIEA_DEVOIRS_CAT, 'prio' => 'normale',
	) );
	if ( is_wp_error( $id ) ) { $back( array( 'devoir_err' => 'ticket' ) ); }
	if ( ! (int) get_post_field( 'post_author', $id ) ) { wp_update_post( array( 'ID' => $id, 'post_author' => $u->ID ) ); }
	update_post_meta( $id, '_mciea_devoir', 1 );
	update_post_meta( $id, '_mciea_devoir_portail', $portail );
	update_post_meta( $id, '_mciea_devoir_titre', $devoir );
	update_post_meta( $id, '_mciea_source', 'devoir' );
	list( $ok ) = mciea_pj_enregistrer( $id, 'mciea_pj', false, $u->ID );
	if ( ! $ok ) { wp_delete_post( $id, true ); $back( array( 'devoir_err' => 'fichier' ) ); }
	mciea_devoir_mail_contact( $id, $u, $plab, $devoir, $note, $ok );
	do_action( 'mciea_devoir_depose', $id ); /* 1.26.0 : correction automatique */
	$back( array( 'devoir_ok' => rawurlencode( (string) get_post_meta( $id, '_mciea_num', true ) ) ) );
}

/** Envoi direct à l'adresse Contact du site (avec le lien du ticket) */
function mciea_devoir_mail_contact( $id, $u, $plab, $devoir, $note, $fichiers ) {
	$to = function_exists( 'mcie_form_email' ) ? mcie_form_email() : get_option( 'admin_email' );
	if ( ! is_email( $to ) ) { return; }
	$num  = (string) get_post_meta( $id, '_mciea_num', true );
	$lien = admin_url( 'admin.php?page=mciea-devoirs&ticket=' . (int) $id );
	$txt  = "Nouveau dépôt de devoir ($num)\n\nÉlève : {$u->display_name} ({$u->user_login}, {$u->user_email})\nPortail : $plab\nDevoir : $devoir\nFichier(s) : " . implode( ', ', $fichiers )
		. ( '' !== $note ? "\n\nMessage :\n$note" : '' ) . "\n\nVoir et télécharger (formateurs et niveau 3) : $lien\n";
	wp_mail( $to, '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] Dépôt de devoir – ' . $plab . ' – ' . $u->display_name, $txt, array( 'Reply-To: ' . $u->display_name . ' <' . $u->user_email . '>' ) );
}

/** Formulaire de dépôt (portails, profil) */
function mciea_devoir_formulaire( $portail = '', $retour = '' ) {
	if ( ! is_user_logged_in() ) { return ''; }
	$uid     = get_current_user_id();
	$portail = $portail ? $portail : mciea_devoirs_portail_compte( $uid );
	$retour  = $retour ? $retour : ( is_ssl() ? 'https://' : 'http://' ) . ( $_SERVER['HTTP_HOST'] ?? '' ) . ( $_SERVER['REQUEST_URI'] ?? '/' ); // phpcs:ignore
	$retour  = remove_query_arg( array( 'devoir_ok', 'devoir_err' ), $retour );
	$h  = '<form class="mciea-devoir-form" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:grid;gap:10px">';
	$h .= '<input type="hidden" name="action" value="mciea_devoir"><input type="hidden" name="retour" value="' . esc_attr( $retour ) . '">' . wp_nonce_field( 'mciea_devoir', '_mciea_dv', true, false );
	$h .= '<label>Portail<select name="portail" required>';
	foreach ( mciea_devoirs_portails() as $k => $l ) { $h .= '<option value="' . esc_attr( $k ) . '"' . selected( $portail, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
	$h .= '</select></label>';
	$h .= '<label>Devoir<input name="devoir" list="mciea-devoir-liste" required maxlength="120" placeholder="Ex. : Devoir n° 3 – Support ITIL 4"><datalist id="mciea-devoir-liste">';
	for ( $i = 1; $i <= 8; $i++ ) { $h .= '<option value="Devoir n° ' . $i . '">'; }
	$h .= '</datalist></label>';
	$h .= '<label>Message au formateur <small>(facultatif)</small><textarea name="message" rows="3" maxlength="3000"></textarea></label>';
	$h .= '<label>Fichier(s) du devoir <small>(5 fichiers, 10 Mo chacun : ' . esc_html( mciea_pj_extensions() ) . ')</small><input type="file" name="mciea_pj[]" multiple required></label>';
	$h .= '<p style="margin:0"><button class="btn primary" type="submit">📤 Déposer mon devoir</button></p></form>';
	return $h;
}

/** Message après dépôt */
function mciea_devoir_notice() {
	// phpcs:disable WordPress.Security.NonceVerification
	if ( isset( $_GET['devoir_ok'] ) ) { return '<p class="notice ok" role="status" style="padding:10px 14px;border-radius:8px;background:#e7f7ec;color:#14532d">Devoir déposé : ticket <b>' . esc_html( sanitize_text_field( wp_unslash( $_GET['devoir_ok'] ) ) ) . '</b> créé dans l\'Assistance (Dépôt de devoirs) et envoyé au formateur.</p>'; }
	if ( isset( $_GET['devoir_err'] ) ) {
		$e = array( 'fichier' => 'Ajoutez au moins un fichier autorisé (10 Mo au plus).', 'devoir' => 'Indiquez le devoir concerné.', 'ticket' => 'Le dépôt n\'a pas pu être enregistré. Réessayez ou passez par Contact.' )[ sanitize_key( $_GET['devoir_err'] ) ] ?? 'Dépôt impossible.';
		return '<p class="notice err" role="alert" style="padding:10px 14px;border-radius:8px;background:#fdecec;color:#7f1d1d">' . esc_html( $e ) . '</p>';
	}
	// phpcs:enable
	return '';
}

/* Mon profil : déposer un devoir + mes dépôts */
add_action( 'mcie_profile_sections', function ( $u ) {
	if ( ! $u || (int) $u->ID !== get_current_user_id() ) { return; }
	$q = get_posts( array( 'post_type' => MCIEA_CPT, 'post_status' => 'private', 'author' => $u->ID, 'posts_per_page' => 10, 'meta_key' => '_mciea_devoir', 'meta_value' => 1, 'mciea_devoirs' => 1, 'suppress_filters' => false ) ); // phpcs:ignore
	echo '<section class="panel profile-sec" id="mciea-devoir" aria-labelledby="h-devoir"><h2 id="h-devoir">Déposer un devoir</h2>';
	echo mciea_devoir_notice() . mciea_devoir_formulaire( '', function_exists( 'mcie_profile_url' ) ? mcie_profile_url() : '' ); // phpcs:ignore
	if ( function_exists( 'mciea_dn_ligne_url' ) ) { echo '<p style="margin-top:10px"><a class="btn" href="' . esc_url( mciea_dn_ligne_url( mciea_devoirs_portail_compte( $u->ID ) ) ) . '">✍️ Remplir mon devoir en ligne</a> <a class="btn" href="' . esc_url( add_query_arg( array( 'action' => 'mciea_dn_modele', 'portail' => mciea_devoirs_portail_compte( $u->ID ) ), admin_url( 'admin-post.php' ) ) ) . '">📄 Modèle de devoir (Word)</a></p>'; }
	if ( $q ) {
		echo '<h3 style="margin-top:16px">Mes dépôts</h3><ul>';
		foreach ( $q as $p ) { echo '<li>' . esc_html( get_post_meta( $p->ID, '_mciea_num', true ) . ' · ' . get_post_meta( $p->ID, '_mciea_devoir_titre', true ) . ' · ' . get_the_date( 'd/m/Y H:i', $p ) . ' · ' . mciea_label( mciea_statuts(), (string) get_post_meta( $p->ID, '_mciea_statut', true ) ) ) . '</li>'; }
		echo '</ul>';
	}
	echo '</section>';
} );

/* Portails : bouton « Déposer mon devoir » dans la rubrique Devoirs (fenêtre du portail affichée par l'intranet) */
add_action( 'wp_footer', function () {
	if ( ! is_user_logged_in() || ! function_exists( 'mcie_current_portal' ) ) { return; }
	$k = mcie_current_portal();
	if ( '' === $k ) { return; }
	$admin = mciea_devoirs_autorise() ? admin_url( 'admin.php?page=mciea-devoirs&portail=' . $k ) : '';
	?>
<dialog id="mciea-devoir-dlg" style="max-width:560px;width:92%;border:0;border-radius:14px;padding:22px">
	<h2 style="margin-top:0">Déposer mon devoir</h2>
	<?php echo mciea_devoir_notice() . mciea_devoir_formulaire( $k ); /* phpcs:ignore */ ?>
	<p style="margin:12px 0 0;text-align:right"><button type="button" class="btn" onclick="this.closest('dialog').close()">Fermer</button></p>
</dialog>
<script>(function(){var f=document.querySelector('.portal-frame iframe'),dlg=document.getElementById('mciea-devoir-dlg');if(!dlg){return;}
var ADMIN=<?php echo wp_json_encode( $admin ); ?>, LIGNE=<?php echo wp_json_encode( function_exists( 'mciea_dn_ligne_url' ) ? mciea_dn_ligne_url( $k ) : '' ); ?>, MODELE=<?php echo wp_json_encode( add_query_arg( array( 'action' => 'mciea_dn_modele', 'portail' => $k ), admin_url( 'admin-post.php' ) ) ); ?>;
if(/[?&]devoir_(ok|err)=/.test(location.search)&&dlg.showModal){dlg.showModal();}
function titres(d){var l=[];[].forEach.call(d.querySelectorAll('#v-devoirs article h3'),function(h){var e=h.parentNode.querySelector('.eyebrow');var t=(e?e.textContent.split('·')[0].trim()+' – ':'')+h.textContent.trim();if(l.indexOf(t)<0){l.push(t);}});return l;}
function go(){var d;try{d=f&&f.contentDocument;}catch(e){return;}if(!d){return;}var v=d.getElementById('v-devoirs');if(!v||d.getElementById('mciea-devoir-btn')){return;}
var box=d.createElement('div');box.id='mciea-devoir-btn';box.className='panel';box.style.cssText='display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin:14px 0';
box.innerHTML='<p style="margin:0"><b>Rendre un devoir</b> — déposez vos fichiers : ils sont transmis au formateur (Assistance · Dépôt de devoirs).</p><span style="display:flex;gap:8px;flex-wrap:wrap"><a href="#" class="btn primary" data-depot="1">📤 Déposer mon devoir</a><a class="btn" target="_top" href="'+LIGNE+'">✍️ Remplir en ligne</a><a class="btn" href="'+MODELE+'">📄 Modèle de devoir</a>'+(ADMIN?'<a class="btn" target="_top" href="'+ADMIN+'">Devoirs déposés</a>':'')+'</span>';
var l=v.querySelector('.lead');if(l){l.insertAdjacentElement('afterend',box);}else{v.insertBefore(box,v.firstChild);}
box.querySelector('[data-depot]').addEventListener('click',function(e){e.preventDefault();var dl=document.getElementById('mciea-devoir-liste');if(dl){dl.innerHTML='';titres(d).forEach(function(t){var o=document.createElement('option');o.value=t;dl.appendChild(o);});}if(dlg.showModal){dlg.showModal();}else{dlg.setAttribute('open','');}});}
if(f){f.addEventListener('load',go);go();setTimeout(go,1500);}})();</script>
	<?php
}, 60 );

/* ------------------------------------------------------------------ */
/* Administration : « Devoirs déposés » (formateurs, niveau 3)         */
/* ------------------------------------------------------------------ */
add_action( 'admin_menu', function () {
	if ( ! mciea_devoirs_autorise() ) { return; }
	add_menu_page( 'Devoirs déposés', 'Devoirs déposés', 'read', 'mciea-devoirs', 'mciea_devoirs_page', 'dashicons-portfolio', 27 );
} );
add_action( 'admin_post_mciea_devoir_statut', function () {
	if ( ! mciea_devoirs_autorise() ) { wp_die( 'Accès refusé', '', array( 'response' => 403 ) ); }
	check_admin_referer( 'mciea_devoir_statut' );
	$id = absint( $_POST['ticket'] ?? 0 ); // phpcs:ignore
	$st = sanitize_key( wp_unslash( $_POST['statut'] ?? '' ) ); // phpcs:ignore
	if ( $id && mciea_est_devoir( $id ) ) {
		mciea_set_statut( $id, $st, get_current_user_id() );
		$c = sanitize_textarea_field( wp_unslash( $_POST['commentaire'] ?? '' ) ); // phpcs:ignore
		if ( '' !== $c ) { mciea_add_message( $id, $c, 'technicien', false, get_current_user_id() ); do_action( 'mciea_reponse_technicien', $id, $c ); }
	}
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=mciea-devoirs' ) );
	exit;
} );
function mciea_devoirs_page() {
	if ( ! mciea_devoirs_autorise() ) { wp_die( 'Accès réservé aux formateurs et au niveau 3.', '', array( 'response' => 403 ) ); }
	$port = sanitize_key( wp_unslash( $_GET['portail'] ?? '' ) ); // phpcs:ignore
	$seul = absint( $_GET['ticket'] ?? 0 ); // phpcs:ignore
	$mq   = array( array( 'key' => '_mciea_devoir', 'value' => 1 ) );
	if ( $port ) { $mq[] = array( 'key' => '_mciea_devoir_portail', 'value' => $port ); }
	$args = array( 'post_type' => MCIEA_CPT, 'post_status' => 'private', 'posts_per_page' => 200, 'meta_query' => $mq, 'mciea_devoirs' => 1 ); // phpcs:ignore
	if ( $seul ) { $args['post__in'] = array( $seul ); }
	$q = get_posts( $args );
	echo '<div class="wrap"><h1>Devoirs déposés</h1><p>Dépôts des élèves depuis la rubrique Devoirs des portails et leur profil. Visible des formateurs et du niveau 3 seulement.</p><p>';
	echo '<a class="button' . ( $port ? '' : ' button-primary' ) . '" href="' . esc_url( admin_url( 'admin.php?page=mciea-devoirs' ) ) . '">Tous</a> ';
	foreach ( mciea_devoirs_portails() as $k => $l ) { echo '<a class="button' . ( $port === $k ? ' button-primary' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=mciea-devoirs&portail=' . $k ) ) . '">' . esc_html( $l ) . '</a> '; }
	echo '</p><table class="widefat striped"><thead><tr><th>N°</th><th>Date</th><th>Élève</th><th>Portail</th><th>Devoir</th><th>Fichiers</th><th>État</th><th>Traiter</th></tr></thead><tbody>';
	if ( ! $q ) { echo '<tr><td colspan="8">Aucun dépôt.</td></tr>'; }
	foreach ( $q as $p ) {
		$t = mciea_ticket( $p );
		$f = array();
		foreach ( mciea_pj( $p->ID, true ) as $pj ) { $f[] = '<a href="' . esc_url( mciea_pj_url( $p->ID, $pj ) ) . '" target="_blank" rel="noopener">' . esc_html( $pj['nom'] ) . '</a> <small>(' . esc_html( mciea_pj_taille( (int) $pj['taille'] ) ) . ')</small>'; }
		echo '<tr><td><b>' . esc_html( $t['num'] ) . '</b></td><td>' . esc_html( get_the_date( 'd/m/Y H:i', $p ) ) . '</td><td>' . esc_html( $t['nom'] ) . '<br><small>' . esc_html( $t['email'] ) . '</small></td>'
			. '<td>' . esc_html( mciea_devoirs_portails()[ (string) get_post_meta( $p->ID, '_mciea_devoir_portail', true ) ] ?? '—' ) . '</td><td>' . esc_html( (string) get_post_meta( $p->ID, '_mciea_devoir_titre', true ) ) . '</td>'
			. '<td>' . ( $f ? implode( '<br>', $f ) : '—' ) . '</td><td>' . esc_html( mciea_label( mciea_statuts(), $t['statut'] ) ) . '</td><td>'
			. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mciea_devoir_statut"><input type="hidden" name="ticket" value="' . (int) $p->ID . '">' . wp_nonce_field( 'mciea_devoir_statut', '_wpnonce', true, false ) // phpcs:ignore
			. '<select name="statut">';
		foreach ( mciea_statuts() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $t['statut'], $k, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select><br><textarea name="commentaire" rows="2" placeholder="Commentaire ou note pour l\'élève (facultatif)" style="width:100%"></textarea><button class="button">Enregistrer</button></form></td></tr>';
	}
	echo '</tbody></table></div>';
}

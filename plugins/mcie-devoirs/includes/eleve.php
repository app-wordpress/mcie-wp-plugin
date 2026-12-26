<?php
/**
 * MCIE Devoirs – espace élève : /mes-devoirs/ (liste, détail, remise, correction, Mes notes).
 * Shortcode équivalent : [mcie_devoirs]
 */
defined( 'ABSPATH' ) || exit;

function mcied_url_eleve( $devoir = 0, $args = array() ) {
	$u = home_url( '/' . mcied_reglages( 'page_eleve' ) . '/' . ( $devoir ? (int) $devoir . '/' : '' ) );
	return $args ? add_query_arg( $args, $u ) : $u;
}

/* Page autonome /mes-devoirs/ dans le thème */
add_action( 'template_redirect', function () {
	$v = get_query_var( 'mcied_eleve' );
	if ( '' === (string) $v ) { return; }
	if ( ! is_user_logged_in() ) { wp_safe_redirect( wp_login_url( home_url( add_query_arg( array() ) ) ) ); exit; }
	status_header( 200 );
	nocache_headers();
	add_filter( 'pre_get_document_title', function () { return 'Mes devoirs – ' . get_bloginfo( 'name' ); } );
	add_filter( 'body_class', function ( $c ) { $c[] = 'mcied-page'; return $c; } );
	get_header();
	echo '<main id="primary" class="site-main mcied-main" style="max-width:1100px;margin:0 auto;padding:32px 18px">';
	echo mcied_espace_eleve( 'liste' === $v ? 0 : (int) $v ); // phpcs:ignore
	echo '</main>';
	get_footer();
	exit;
} );

add_shortcode( 'mcie_devoirs', function () {
	if ( ! is_user_logged_in() ) { return '<p><a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Connectez-vous</a> pour voir vos devoirs.</p>'; }
	return mcied_espace_eleve( (int) ( $_GET['devoir'] ?? 0 ) );
} );

/* Lien dans la barre d'administration */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! is_user_logged_in() ) { return; }
	$bar->add_node( array( 'id' => 'mcied', 'title' => 'Mes devoirs', 'href' => mcied_url_eleve() ) );
	if ( mcied_est_enseignant() ) { $bar->add_node( array( 'id' => 'mcied-admin', 'parent' => 'mcied', 'title' => 'Gérer les devoirs', 'href' => admin_url( 'admin.php?page=mcied' ) ) ); }
}, 90 );

function mcied_css_eleve() {
	return '<style>
	.mcied-e{font-size:15px;line-height:1.55}
	.mcied-e h1{font-size:28px;margin:0 0 6px}.mcied-e h2{font-size:19px;margin:26px 0 10px}
	.mcied-e .onglets{display:flex;gap:8px;margin:14px 0 18px;flex-wrap:wrap}
	.mcied-e .onglets a{padding:7px 14px;border-radius:20px;border:1px solid #c9d3df;text-decoration:none;color:inherit}
	.mcied-e .onglets a.on{background:#0b3b66;color:#fff;border-color:#0b3b66}
	.mcied-e .cartes{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:14px}
	.mcied-e .carte{border:1px solid #dbe2ea;border-radius:12px;padding:14px 16px;background:#fff;display:flex;flex-direction:column;gap:6px;color:#1d2733}
	.mcied-e .carte h3{margin:0;font-size:16px}.mcied-e .carte a.btn{align-self:flex-start}
	.mcied-e .pt{display:inline-block;padding:1px 9px;border-radius:10px;font-size:12px;background:#eef2f6;color:#34404d}
	.mcied-e .pt.ok{background:#e3f6e8;color:#0a6a2a}.mcied-e .pt.warn{background:#fff1df;color:#8a4600}.mcied-e .pt.err{background:#fde8e8;color:#8a2424}.mcied-e .pt.info{background:#e4effb;color:#0a4b78}
	.mcied-e .btn{display:inline-block;padding:8px 16px;border-radius:8px;background:#0b3b66;color:#fff!important;text-decoration:none;border:0;cursor:pointer;font-size:14px}
	.mcied-e .btn.sec{background:#eef2f6;color:#1d2733!important}
	.mcied-e .bloc{border:1px solid #dbe2ea;border-radius:12px;padding:16px 18px;background:#fff;margin:14px 0;color:#1d2733}
	.mcied-e .msg{padding:10px 14px;border-radius:8px;margin:10px 0}.mcied-e .msg.ok{background:#e3f6e8}.mcied-e .msg.err{background:#fde8e8}
	.mcied-e textarea{width:100%;min-height:220px;font-family:Consolas,Monaco,monospace;font-size:13px;padding:10px;border:1px solid #c9d3df;border-radius:8px}
	.mcied-e table{width:100%;border-collapse:collapse;background:#fff;color:#1d2733}.mcied-e th,.mcied-e td{border-bottom:1px solid #e3e8ee;padding:8px 10px;text-align:left;vertical-align:top}
	.mcied-e .crit{border-left:3px solid #0b3b66;padding:6px 12px;margin:8px 0;background:#f5f8fb}
	.mcied-e .muted{color:#66717d;font-size:13px}
	.mcied-e .grand{font-size:34px;font-weight:700}
	</style>';
}

/** Rendu de l'espace élève */
function mcied_espace_eleve( $devoir_id = 0 ) {
	$uid = get_current_user_id();
	$h   = mcied_css_eleve() . '<div class="mcied-e">';
	$m   = get_transient( 'mcied_emsg_' . $uid );
	if ( $m ) { delete_transient( 'mcied_emsg_' . $uid ); $h .= '<div class="msg ' . esc_attr( $m[0] ) . '">' . wp_kses_post( $m[1] ) . '</div>'; }
	$onglet = isset( $_GET['onglet'] ) ? sanitize_key( $_GET['onglet'] ) : 'afaire';
	if ( $devoir_id ) { return $h . mcied_vue_devoir( $devoir_id, $uid ) . '</div>'; }

	$h .= '<h1>Mes devoirs</h1><p class="muted">Bonjour ' . esc_html( wp_get_current_user()->display_name ) . '. Vos devoirs, vos copies et vos notes.' . ( mcied_est_enseignant() ? ' · <a href="' . esc_url( admin_url( 'admin.php?page=mcied' ) ) . '">Gérer les devoirs</a>' : '' ) . '</p>';
	$h .= '<nav class="onglets">';
	foreach ( array( 'afaire' => 'À faire', 'rendus' => 'Rendus', 'notes' => 'Mes notes' ) as $k => $l ) { $h .= '<a class="' . ( $onglet === $k ? 'on' : '' ) . '" href="' . esc_url( mcied_url_eleve( 0, array( 'onglet' => $k ) ) ) . '">' . esc_html( $l ) . '</a>'; }
	$h .= '</nav>';
	if ( 'notes' !== $onglet && function_exists( 'mcied_selecteur_html' ) ) { $h .= mcied_selecteur_html( $uid ); } /* 1.2.0 */

	$devs = mcied_devoirs_de( $uid );
	if ( 'notes' === $onglet ) { return $h . mcied_vue_notes( $devs, $uid ) . '</div>'; }

	$liste = array();
	foreach ( $devs as $d ) {
		$r = mcied_rendu_courant( $d->ID, $uid );
		$a_faire = ! $r || 'a_revoir' === mcied_meta( $r->ID, 'statut_rendu' );
		if ( ( 'afaire' === $onglet ) === $a_faire && ( 'afaire' !== $onglet || 'publie' === mcied_meta( $d->ID, 'statut' ) ) ) { $liste[] = array( $d, $r ); }
	}
	if ( ! $liste ) { return $h . '<p>' . ( 'afaire' === $onglet ? 'Rien à rendre pour le moment.' : 'Aucune copie remise.' ) . '</p></div>'; }
	$h .= '<div class="cartes">';
	foreach ( $liste as $x ) {
		list( $d, $r ) = $x;
		$e = (int) mcied_meta( $d->ID, 'echeance' );
		$h .= '<div class="carte"><h3>' . esc_html( $d->post_title ) . '</h3><div>';
		foreach ( (array) mcied_meta( $d->ID, 'portails' ) as $p ) { $h .= '<span class="pt info">' . esc_html( mcied_portails()[ $p ] ?? $p ) . '</span> '; }
		if ( mcied_meta( $d->ID, 'matiere' ) ) { $h .= '<span class="pt">' . esc_html( mcied_meta( $d->ID, 'matiere' ) ) . '</span>'; }
		$h .= '</div>';
		if ( $e ) { $h .= '<div class="muted">À rendre le ' . esc_html( wp_date( 'j F Y à H:i', $e ) ) . ( $e < time() && ! $r ? ' <span class="pt err">en retard</span>' : ( $e - time() < 3 * DAY_IN_SECONDS && $e > time() && ! $r ? ' <span class="pt warn">bientôt</span>' : '' ) ) . '</div>'; }
		$h .= mcied_etiquette_rendu( $r );
		$h .= '<a class="btn" href="' . esc_url( mcied_url_eleve( $d->ID ) ) . '">' . ( $r ? 'Voir' : 'Ouvrir et rendre' ) . '</a></div>';
	}
	return $h . '</div></div>';
}

function mcied_etiquette_rendu( $r ) {
	if ( ! $r ) { return '<div><span class="pt warn">Non rendu</span></div>'; }
	$st = mcied_meta( $r->ID, 'statut_rendu' );
	$cls = array( 'valide' => 'ok', 'a_revoir' => 'err', 'corrige_ia' => 'info' );
	$lib = array( 'remis' => 'Remis', 'correction' => 'Remis – correction en cours', 'corrige_ia' => 'Remis – en attente de validation', 'erreur_ia' => 'Remis – en attente de correction', 'valide' => 'Noté', 'a_revoir' => 'À refaire' );
	$n = mcied_note_visible( $r->ID ) ? mcied_note_finale( $r->ID ) : null;
	return '<div><span class="pt ' . esc_attr( $cls[ $st ] ?? '' ) . '">' . esc_html( $lib[ $st ] ?? $st ) . '</span>' . ( null !== $n ? ' <strong>' . esc_html( $n . ' / ' . mcied_opt( (int) $r->post_parent, 'note_sur' ) ) . '</strong>' : '' ) . '</div>';
}

/** Peut-on (encore) rendre ? Retourne '' si oui, sinon la raison. */
function mcied_peut_rendre( $d, $uid ) {
	if ( ! mcied_attribue( $d, $uid ) ) { return 'Ce devoir ne vous est pas attribué.'; }
	if ( 'publie' !== mcied_meta( $d, 'statut' ) ) { return 'Ce devoir est clos : les remises sont fermées.'; }
	$o = (int) mcied_meta( $d, 'ouverture' );
	if ( $o && $o > time() ) { return 'Ce devoir ouvre le ' . wp_date( 'j F Y à H:i', $o ) . '.'; }
	$e = (int) mcied_meta( $d, 'echeance' );
	if ( $e && time() > $e ) {
		if ( ! (int) mcied_reglages( 'retard_toleres' ) ) { return 'L\'échéance est passée.'; }
		$max = (int) mcied_opt( $d, 'retard_max_j' );
		if ( $max >= 0 && mcied_retard_jours( $d, time() ) > $max ) { return 'L\'échéance est passée depuis plus de ' . $max . ' jour(s).'; }
	}
	$faits = array_filter( mcied_rendus( $d, $uid ), function ( $r ) { return 'brouillon' !== mcied_meta( $r->ID, 'statut_rendu' ); } );
	$der   = mcied_rendu_courant( $d, $uid );
	if ( count( $faits ) >= (int) mcied_opt( $d, 'tentatives' ) && ! ( $der && 'a_revoir' === mcied_meta( $der->ID, 'statut_rendu' ) ) ) { return 'Vous avez utilisé toutes vos tentatives (' . (int) mcied_opt( $d, 'tentatives' ) . ').'; }
	return '';
}

function mcied_vue_devoir( $d, $uid ) {
	$post = get_post( $d );
	if ( ! $post || 'mcied_devoir' !== $post->post_type || ( ! mcied_attribue( $d, $uid ) && ! mcied_est_enseignant() ) || 'brouillon' === mcied_meta( $d, 'statut' ) && ! mcied_est_enseignant() ) { return '<p>Devoir introuvable.</p>'; }
	$e   = (int) mcied_meta( $d, 'echeance' );
	$sur = mcied_opt( $d, 'note_sur' );
	$h   = '<p><a href="' . esc_url( mcied_url_eleve() ) . '">← Mes devoirs</a></p>' . ( function_exists( 'mcied_selecteur_html' ) && ! mcied_est_enseignant() ? mcied_selecteur_html( $uid, mcied_ref_de( $d ) ) : '' ) . '<h1>' . esc_html( $post->post_title ) . '</h1><p class="muted">';
	$inf = array();
	if ( $e ) { $inf[] = 'À rendre le ' . wp_date( 'j F Y à H:i', $e ); }
	if ( mcied_meta( $d, 'duree' ) ) { $inf[] = 'Durée : ' . mcied_meta( $d, 'duree' ); }
	$inf[] = 'Modalité : ' . mcied_meta( $d, 'modalite' );
	$inf[] = 'Noté sur ' . $sur . ( (float) mcied_meta( $d, 'coef' ) !== 1.0 ? ', coefficient ' . mcied_meta( $d, 'coef' ) : '' );
	$inf[] = (int) mcied_opt( $d, 'tentatives' ) . ' tentative(s)';
	$h  .= esc_html( implode( ' · ', $inf ) ) . '</p>';

	$h .= '<div class="bloc">' . wpautop( wp_kses_post( $post->post_content ) );
	if ( mcied_meta( $d, 'pdf' ) ) { $h .= '<p><a class="btn sec" target="_blank" rel="noopener" href="' . esc_url( mcied_meta( $d, 'pdf' ) ) . '">Énoncé PDF</a></p>'; }
	if ( mcied_meta( $d, 'competences' ) ) { $h .= '<p class="muted"><strong>Compétences :</strong> ' . esc_html( mcied_meta( $d, 'competences' ) ) . '</p>'; }
	$h .= '</div>';

	$bar = (array) mcied_meta( $d, 'bareme' );
	if ( $bar ) {
		$h .= '<h2>Barème</h2><table><tr><th>Critère</th><th>Points</th></tr>';
		foreach ( $bar as $c ) { $h .= '<tr><td><strong>' . esc_html( $c['libelle'] ) . '</strong>' . ( $c['description'] ? '<br><span class="muted">' . esc_html( $c['description'] ) . '</span>' : '' ) . '</td><td>' . esc_html( $c['points'] ) . '</td></tr>'; }
		$h .= '</table>';
	}

	/* Copies déjà remises */
	$rs = array_filter( mcied_rendus( $d, $uid ), function ( $r ) { return 'brouillon' !== mcied_meta( $r->ID, 'statut_rendu' ); } );
	foreach ( $rs as $r ) { $h .= mcied_vue_copie( $r ); }
	/* 1.2.0 : copies où le compte est binôme */
	foreach ( get_posts( array( 'post_type' => 'mcied_rendu', 'post_status' => 'any', 'post_parent' => $d, 'numberposts' => 20, 'meta_key' => '_mcied_binome', 'meta_value' => $uid ) ) as $rb ) { // phpcs:ignore
		if ( 'brouillon' !== mcied_meta( $rb->ID, 'statut_rendu' ) ) { $h .= '<p class="muted">Copie remise par votre binôme :</p>' . mcied_vue_copie( $rb ); }
	}

	/* Corrigé publié */
	if ( (int) mcied_meta( $d, 'publier_correction' ) && $e && $e < time() && mcied_meta( $d, 'attendus' ) ) { $h .= '<h2>Corrigé</h2><div class="bloc" style="white-space:pre-wrap">' . esc_html( mcied_meta( $d, 'attendus' ) ) . '</div>'; }

	/* Formulaire de remise */
	$raison = mcied_peut_rendre( $d, $uid );
	if ( $raison ) { return $h . '<div class="msg err">' . esc_html( $raison ) . '</div>'; }
	$brouillon = null;
	foreach ( mcied_rendus( $d, $uid ) as $r ) { if ( 'brouillon' === mcied_meta( $r->ID, 'statut_rendu' ) ) { $brouillon = $r; break; } }
	$ret = $e && time() > $e ? mcied_retard_jours( $d, time() ) : 0;
	$h .= '<h2>' . ( $rs ? 'Nouvelle tentative' : 'Rendre le devoir' ) . '</h2>';
	if ( $ret ) { $h .= '<div class="msg err">Remise en retard (' . (int) $ret . ' jour(s)) : pénalité de ' . esc_html( $ret * mcied_opt( $d, 'penalite_jour' ) ) . ' point(s).</div>'; }
	if ( mcied_meta( $d, 'consignes' ) ) { $h .= '<p><strong>Consignes :</strong> ' . nl2br( esc_html( mcied_meta( $d, 'consignes' ) ) ) . '</p>'; }
	$fmt = (string) mcied_opt( $d, 'formats' );
	$h .= '<form class="bloc" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mcied_remettre"><input type="hidden" name="devoir" value="' . (int) $d . '">' . wp_nonce_field( 'mcied_remettre_' . $d, '_mcied', true, false );
	if ( function_exists( 'mcied_entete_html' ) ) { $h .= mcied_entete_html( $d, $uid ); } /* 1.2.0 : nom, prénom, classe, établissement, date, binôme */
	$h .= '<p><label for="mcied-texte"><strong>Votre réponse' . ( (int) mcied_meta( $d, 'texte_requis' ) ? ' (obligatoire)' : '' ) . '</strong></label></p><textarea id="mcied-texte" name="texte" maxlength="' . (int) mcied_reglages( 'ia_max_car' ) . '">' . esc_textarea( $brouillon ? $brouillon->post_content : '' ) . '</textarea>';
	$h .= '<p><label for="mcied-f"><strong>Fichiers' . ( (int) mcied_meta( $d, 'fichier_requis' ) ? ' (au moins un, obligatoire)' : '' ) . '</strong></label><br><input id="mcied-f" type="file" name="fichiers[]" multiple accept="' . esc_attr( implode( ',', array_map( function ( $x ) { return '.' . trim( $x ); }, array_filter( explode( ',', $fmt ) ) ) ) ) . '"><br><span class="muted">Formats : ' . esc_html( $fmt ) . ' · ' . (int) mcied_reglages( 'fichiers_max' ) . ' fichier(s) de ' . (int) mcied_reglages( 'taille_max_mo' ) . ' Mo au plus.</span></p>';
	if ( (int) mcied_reglages( 'ia_regle' ) ) { $h .= '<p class="muted"><strong>Règle IA :</strong> une aide ponctuelle de l\'IA est tolérée. Si plus de ' . (int) mcied_reglages( 'ia_seuil' ) . ' % de la copie est entièrement rédigée par une IA, la note baisse proportionnellement, jusqu\'à 0 à ' . (int) mcied_reglages( 'ia_zero' ) . ' %.</p>'; }
	$h .= '<p class="muted">Ne mettez jamais de mot de passe réel dans votre copie. ' . ( mcied_reglages( 'ia_actif' ) ? 'Votre copie sera pré-corrigée par une IA selon le barème ; la note est vérifiée par l\'enseignant.' : '' ) . '</p>';
	$h .= '<p><button class="btn" name="faire" value="remettre" onclick="return confirm(\'Remettre définitivement cette copie ?\')">Remettre ma copie</button> <button class="btn sec" name="faire" value="brouillon">Enregistrer le brouillon</button></p></form>';
	return $h;
}

/** Une copie remise, avec la correction si elle est visible */
function mcied_vue_copie( $r ) {
	$d   = (int) $r->post_parent;
	$ts  = (int) get_post_meta( $r->ID, '_mcied_remis_le', true );
	$h   = '<h2>Copie – tentative ' . (int) get_post_meta( $r->ID, '_mcied_tentative', true ) . '</h2><div class="bloc"><p class="muted">Remise le ' . esc_html( wp_date( 'j F Y à H:i', $ts ?: strtotime( $r->post_date_gmt ) ) ) . '</p>' . mcied_etiquette_rendu( $r );
	if ( function_exists( 'mcied_entete_affiche' ) ) { $h .= mcied_entete_affiche( $r->ID ); } /* 1.2.0 */
	if ( '' !== trim( $r->post_content ) ) { $h .= '<details><summary>Ma réponse</summary><div style="white-space:pre-wrap;margin-top:8px">' . esc_html( $r->post_content ) . '</div></details>'; }
	foreach ( (array) get_post_meta( $r->ID, '_mcied_fichiers', true ) as $i => $f ) { if ( ! empty( $f['nom'] ) ) { $h .= '<p><a href="' . esc_url( mcied_fichier_url( $r->ID, $i ) ) . '">⬇ ' . esc_html( $f['nom'] ) . '</a></p>'; } }
	if ( mcied_note_visible( $r->ID ) ) {
		$sur = mcied_opt( $d, 'note_sur' );
		$h .= '<p class="grand">' . esc_html( mcied_note_finale( $r->ID ) ) . ' <span class="muted">/ ' . esc_html( $sur ) . '</span></p>';
		$ret = mcied_retard_jours( $d, $ts );
		if ( $ret && ! get_post_meta( $r->ID, '_mcied_sans_penalite', true ) ) { $h .= '<p class="muted">Pénalité de retard appliquée : ' . esc_html( $ret * mcied_opt( $d, 'penalite_jour' ) ) . ' point(s).</p>'; }
		$fia = mcied_facteur_ia( $r->ID );
		if ( $fia < 1 ) { $h .= '<p class="muted">Copie estimée rédigée à ' . (int) round( 100 * mcied_part_ia( $r->ID ) ) . ' % par une IA : la note est multipliée par ' . esc_html( number_format_i18n( $fia, 2 ) ) . '.</p>'; }
		$c = (string) get_post_meta( $r->ID, '_mcied_commentaire_ens', true );
		if ( $c ) { $h .= '<p><strong>Commentaire de l\'enseignant :</strong><br>' . nl2br( esc_html( $c ) ) . '</p>'; }
		$cor = (array) get_post_meta( $r->ID, '_mcied_correction', true );
		if ( ! empty( $cor['criteres'] ) ) {
			$h .= '<details open><summary><strong>Détail par critère</strong></summary>';
			foreach ( $cor['criteres'] as $x ) {
				$lib = $x['id'];
				foreach ( (array) mcied_meta( $d, 'bareme' ) as $b ) { if ( $b['id'] === $x['id'] ) { $lib = $b['libelle']; } }
				$h .= '<div class="crit"><strong>' . esc_html( $lib ) . ' : ' . esc_html( $x['points'] . ' / ' . $x['max'] ) . '</strong><br>' . esc_html( $x['commentaire'] ?? '' ) . '</div>';
			}
			foreach ( array( 'points_forts' => 'Points forts', 'a_ameliorer' => 'À améliorer', 'securite' => 'Sécurité' ) as $k => $l ) { if ( ! empty( $cor[ $k ] ) ) { $h .= '<p><strong>' . esc_html( $l ) . ' :</strong></p><ul>' . implode( '', array_map( function ( $y ) { return '<li>' . esc_html( $y ) . '</li>'; }, (array) $cor[ $k ] ) ) . '</ul>'; } }
			if ( ! empty( $cor['commentaire_general'] ) ) { $h .= '<p>' . esc_html( $cor['commentaire_general'] ) . '</p>'; }
			$h .= '</details>';
		}
	} elseif ( 'a_revoir' === mcied_meta( $r->ID, 'statut_rendu' ) ) {
		$c = (string) get_post_meta( $r->ID, '_mcied_commentaire_ens', true );
		$h .= '<div class="msg err"><strong>À refaire.</strong>' . ( $c ? '<br>' . nl2br( esc_html( $c ) ) : '' ) . '</div>';
	} else {
		$h .= '<p class="muted">La note sera visible ' . ( 'apres_echeance' === mcied_opt( $d, 'note_visible' ) ? 'après l\'échéance.' : 'après validation par l\'enseignant.' ) . '</p>';
	}
	return $h . '</div>';
}

/** Onglet « Mes notes » */
function mcied_vue_notes( $devs, $uid ) {
	$h = '<table><tr><th>Devoir</th><th>Rendu le</th><th>Note</th><th>Sur 20</th><th>Coef.</th></tr>';
	$s = 0; $c = 0; $vu = false;
	foreach ( $devs as $d ) {
		$r = mcied_rendu_courant( $d->ID, $uid );
		if ( ! $r ) { continue; }
		$vu  = true;
		$sur = mcied_opt( $d->ID, 'note_sur' );
		$n   = mcied_note_visible( $r->ID ) ? mcied_note_finale( $r->ID ) : null;
		$co  = (float) mcied_meta( $d->ID, 'coef' ) ?: 1;
		if ( null !== $n ) { $s += $n / $sur * 20 * $co; $c += $co; }
		$ts = (int) get_post_meta( $r->ID, '_mcied_remis_le', true );
		$h .= '<tr><td><a href="' . esc_url( mcied_url_eleve( $d->ID ) ) . '">' . esc_html( $d->post_title ) . '</a></td><td>' . ( $ts ? esc_html( wp_date( 'd/m/Y', $ts ) ) : '—' ) . '</td><td>' . ( null !== $n ? '<strong>' . esc_html( $n . ' / ' . $sur ) . '</strong>' : '<span class="muted">en attente</span>' ) . '</td><td>' . ( null !== $n ? esc_html( number_format_i18n( $n / $sur * 20, 2 ) ) : '—' ) . '</td><td>' . esc_html( $co ) . '</td></tr>';
	}
	if ( ! $vu ) { return '<p>Pas encore de note.</p>'; }
	return $h . '</table><p class="grand" style="margin-top:16px">' . ( $c ? esc_html( number_format_i18n( $s / $c, 2 ) ) : '—' ) . ' <span class="muted">/ 20 de moyenne (notes publiées, pondérées)</span></p>';
}

/* ======================================================================
 * Remise d'une copie
 * ==================================================================== */

function mcied_retour_eleve( $d, $type, $txt ) {
	set_transient( 'mcied_emsg_' . get_current_user_id(), array( $type, $txt ), 120 );
	wp_safe_redirect( wp_get_referer() ?: mcied_url_eleve( $d ) );
	exit;
}

add_action( 'admin_post_mcied_remettre', function () {
	$d   = (int) ( $_POST['devoir'] ?? 0 );
	check_admin_referer( 'mcied_remettre_' . $d, '_mcied' );
	$uid = get_current_user_id();
	if ( 'mcied_devoir' !== get_post_type( $d ) ) { wp_die( 'Devoir introuvable.', 404 ); }
	$raison = mcied_peut_rendre( $d, $uid );
	if ( $raison ) { mcied_retour_eleve( $d, 'err', $raison ); }
	$texte = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['texte'] ?? '' ) ), 0, (int) mcied_reglages( 'ia_max_car' ) );
	$faire = 'brouillon' === ( $_POST['faire'] ?? '' ) ? 'brouillon' : 'remettre';

	/* brouillon existant réutilisé */
	$rid = 0;
	foreach ( mcied_rendus( $d, $uid ) as $r ) { if ( 'brouillon' === mcied_meta( $r->ID, 'statut_rendu' ) ) { $rid = $r->ID; break; } }
	if ( 'brouillon' === $faire ) {
		$data = array( 'post_type' => 'mcied_rendu', 'post_status' => 'private', 'post_parent' => $d, 'post_author' => $uid, 'post_title' => get_the_title( $d ) . ' – ' . wp_get_current_user()->user_login, 'post_content' => $texte );
		if ( $rid ) { $data['ID'] = $rid; wp_update_post( wp_slash( $data ) ); } else { $rid = wp_insert_post( wp_slash( $data ) ); mcied_set_meta( $rid, 'statut_rendu', 'brouillon' ); }
		if ( $rid && function_exists( 'mcied_entete_enregistrer' ) ) { mcied_entete_enregistrer( $rid, $uid ); }
		mcied_retour_eleve( $d, 'ok', 'Brouillon enregistré (les fichiers sont à joindre au moment de la remise).' );
	}

	$a_fichiers = ! empty( $_FILES['fichiers']['name'] ) && array_filter( (array) $_FILES['fichiers']['name'] );
	if ( (int) mcied_meta( $d, 'texte_requis' ) && '' === trim( $texte ) ) { mcied_retour_eleve( $d, 'err', 'La réponse écrite est obligatoire.' ); }
	if ( (int) mcied_meta( $d, 'fichier_requis' ) && ! $a_fichiers ) { mcied_retour_eleve( $d, 'err', 'Joignez au moins un fichier.' ); }
	if ( '' === trim( $texte ) && ! $a_fichiers ) { mcied_retour_eleve( $d, 'err', 'Votre copie est vide.' ); }

	$data = array( 'post_type' => 'mcied_rendu', 'post_status' => 'private', 'post_parent' => $d, 'post_author' => $uid, 'post_title' => get_the_title( $d ) . ' – ' . wp_get_current_user()->user_login, 'post_content' => $texte );
	if ( $rid ) { $data['ID'] = $rid; wp_update_post( wp_slash( $data ) ); } else { $rid = wp_insert_post( wp_slash( $data ) ); }
	if ( ! $rid || is_wp_error( $rid ) ) { mcied_retour_eleve( $d, 'err', 'Enregistrement impossible, réessayez.' ); }

	list( $fichiers, $erreurs ) = $a_fichiers ? mcied_enregistrer_fichiers( $rid, $d, $_FILES['fichiers'] ) : array( array(), array() ); // phpcs:ignore
	if ( (int) mcied_meta( $d, 'fichier_requis' ) && ! $fichiers ) {
		mcied_set_meta( $rid, 'statut_rendu', 'brouillon' );
		mcied_retour_eleve( $d, 'err', 'Aucun fichier accepté : ' . esc_html( implode( ' ', $erreurs ) ) );
	}
	$faits = array_filter( mcied_rendus( $d, $uid ), function ( $r ) use ( $rid ) { return (int) $r->ID !== (int) $rid && 'brouillon' !== mcied_meta( $r->ID, 'statut_rendu' ); } );
	update_post_meta( $rid, '_mcied_fichiers', $fichiers );
	if ( function_exists( 'mcied_entete_enregistrer' ) ) { mcied_entete_enregistrer( $rid, $uid ); } /* 1.2.0 */
	update_post_meta( $rid, '_mcied_remis_le', time() );
	update_post_meta( $rid, '_mcied_tentative', count( $faits ) + 1 );
	mcied_set_meta( $rid, 'statut_rendu', 'remis' );

	/* similarité */
	update_post_meta( $rid, '_mcied_empreinte', mcied_empreinte( $texte . "\n" . mcied_texte_fichiers( $fichiers ) ) );
	if ( (int) mcied_reglages( 'plagiat_actif' ) ) { update_post_meta( $rid, '_mcied_plagiat', mcied_plagiat( $rid ) ); }

	mcied_log( 'Copie remise', $rid, count( $fichiers ) . ' fichier(s)' );
	$msg = 'Copie remise. ';
	if ( mcied_reglages( 'ia_actif' ) && mcied_opt( $d, 'ia_auto' ) ) {
		mcied_programmer_correction( $rid );
		$msg .= 'Elle est en cours de correction.';
	} elseif ( mcied_reglages( 'mail_enseignant' ) ) {
		$aut = (int) get_post_field( 'post_author', $d );
		if ( $aut ) { mcied_mail( $aut, 'Copie remise', sprintf( "%s a remis « %s ».\n\nCorriger : %s", wp_get_current_user()->display_name, get_the_title( $d ), admin_url( 'admin.php?page=mcied&vue=rendu&id=' . $rid ) ) ); }
	}
	if ( $erreurs ) { $msg .= '<br>Fichiers refusés : ' . esc_html( implode( ' ', $erreurs ) ); }
	mcied_retour_eleve( $d, 'ok', $msg );
} );

<?php
/**
 * MCIE Devoirs – correction par l'IA.
 *
 * Fournisseurs : Anthropic (Claude), OpenAI, Mistral, ou tout point d'accès compatible OpenAI
 * (Ollama, LM Studio, serveur interne). La clé d'API est saisie par l'administrateur dans les réglages
 * (ou dans wp-config.php : define( 'MCIED_CLE_IA', '…' ) ), jamais affichée en clair.
 *
 * La correction se fait en tâche de fond (WP-Cron) pour ne pas faire attendre l'élève.
 * L'IA renvoie du JSON : note par critère du barème, commentaires, points forts, points à améliorer.
 */
defined( 'ABSPATH' ) || exit;

/** Clé d'API (constante prioritaire) */
function mcied_cle_ia() {
	if ( defined( 'MCIED_CLE_IA' ) && MCIED_CLE_IA ) { return (string) MCIED_CLE_IA; }
	return (string) get_option( 'mcied_cle_ia', '' );
}

/** Programme la correction d'une copie */
function mcied_programmer_correction( $rendu_id ) {
	mcied_set_meta( $rendu_id, 'statut_rendu', 'correction' );
	wp_schedule_single_event( time() + 5, 'mcied_corriger', array( (int) $rendu_id ) );
	if ( function_exists( 'spawn_cron' ) ) { spawn_cron(); }
}
add_action( 'mcied_corriger', 'mcied_corriger' );

/** Construit les messages envoyés à l'IA */
function mcied_prompt( $rendu_id ) {
	$d      = (int) wp_get_post_parent_id( $rendu_id );
	$dev    = get_post( $d );
	$bareme = (array) mcied_meta( $d, 'bareme' );
	$sur    = mcied_opt( $d, 'note_sur' );
	$total  = mcied_bareme_total( $bareme );
	$copie  = (string) get_post_field( 'post_content', $rendu_id );
	$copie .= mcied_texte_fichiers( (array) get_post_meta( $rendu_id, '_mcied_fichiers', true ) );
	$max    = (int) mcied_reglages( 'ia_max_car' );
	$tronq  = mb_strlen( $copie ) > $max;
	if ( $tronq ) { $copie = mb_substr( $copie, 0, $max ); }
	$non_lus = array();
	foreach ( (array) get_post_meta( $rendu_id, '_mcied_fichiers', true ) as $f ) {
		if ( in_array( $f['type'], array( 'png', 'jpg', 'jpeg', 'pka', 'pkt', 'xlsx' ), true ) ) { $non_lus[] = $f['nom']; }
	}
	$crit = '';
	foreach ( $bareme as $c ) { $crit .= sprintf( "- id « %s » : %s (%s points) – %s\n", $c['id'], $c['libelle'], $c['points'], $c['description'] ?? '' ); }
	if ( '' === $crit ) { $crit = "- id « global » : appréciation d'ensemble (" . $sur . " points)\n"; $total = $sur; }

	$system = trim( (string) mcied_reglages( 'ia_consignes' ) ) . "\n\n"
		. "Tu dois répondre UNIQUEMENT par un objet JSON valide, sans texte autour, de la forme :\n"
		. '{"criteres":[{"id":"…","points":0,"commentaire":"…"}],"points_forts":["…"],"a_ameliorer":["…"],"commentaire_general":"…","securite":["…"],"confiance":0.0'
		. ( mcied_reglages( 'ia_detecter_ia' ) ? ',"redige_par_ia":0.0' : '' ) . "}\n"
		. "« points » est un nombre (demi-points permis) entre 0 et le maximum du critère. « confiance » (0 à 1) indique ta certitude sur la note. "
		. ( mcied_reglages( 'ia_detecter_ia' ) ? "« redige_par_ia » (0 à 1) estime la PART DE LA COPIE ENTIÈREMENT RÉDIGÉE PAR UNE IA générative (copiée-collée sans travail personnel) : 0 = rédaction humaine, 0.5 = moitié, 1 = copie entièrement générée. Une aide ponctuelle (reformulation d'une phrase, correction orthographique, un extrait de code commenté et compris) NE compte PAS. Ne note pas toi-même cette part dans les critères : la plateforme applique la règle (jusqu'à 50 % aucune réduction, puis réduction proportionnelle jusqu'à 0 à 100 %). " : '' )
		. "« securite » liste les problèmes de sécurité vus (mots de passe en clair, droits excessifs…), tableau vide sinon. "
		. "Le commentaire général s'adresse à l'élève, au vouvoiement, en 3 à 6 phrases.";

	$user = "## Devoir\n" . $dev->post_title . "\n\n## Énoncé\n" . wp_strip_all_tags( $dev->post_content ) . "\n\n"
		. ( mcied_meta( $d, 'consignes' ) ? "## Consignes de remise\n" . mcied_meta( $d, 'consignes' ) . "\n\n" : '' )
		. "## Barème (total " . $total . " points)\n" . $crit . "\n"
		. ( mcied_meta( $d, 'attendus' ) ? "## Éléments attendus (corrigé, réservé au correcteur)\n" . mcied_meta( $d, 'attendus' ) . "\n\n" : '' )
		. ( mcied_meta( $d, 'consignes_ia' ) ? "## Consignes de correction propres à ce devoir\n" . mcied_meta( $d, 'consignes_ia' ) . "\n\n" : '' )
		. ( $non_lus ? "## Fichiers joints non lisibles par toi (à vérifier par l'enseignant)\n" . implode( ', ', $non_lus ) . "\n\n" : '' )
		. "## Copie de l'élève" . ( $tronq ? ' (tronquée)' : '' ) . "\n" . ( '' !== trim( $copie ) ? $copie : '(copie vide)' );
	return array( $system, $user, $total );
}

/** Appel au fournisseur. Retourne le texte de la réponse ou WP_Error. */
function mcied_appel_ia( $system, $user ) {
	$r   = mcied_reglages();
	$cle = mcied_cle_ia();
	$f   = $r['ia_fournisseur'];
	if ( 'compatible' !== $f && '' === $cle ) { return new WP_Error( 'cle', 'Aucune clé d\'API n\'est enregistrée (Devoirs › Réglages › Intelligence artificielle).' ); }
	$args = array( 'timeout' => max( 20, (int) $r['ia_delai'] ), 'headers' => array( 'Content-Type' => 'application/json' ) );
	if ( 'anthropic' === $f ) {
		$url = 'https://api.anthropic.com/v1/messages';
		$args['headers']['x-api-key'] = $cle;
		$args['headers']['anthropic-version'] = '2023-06-01';
		$args['body'] = wp_json_encode( array( 'model' => $r['ia_modele'], 'max_tokens' => (int) $r['ia_max_tokens'], 'temperature' => (float) $r['ia_temperature'], 'system' => $system, 'messages' => array( array( 'role' => 'user', 'content' => $user ) ) ) );
	} else {
		$url = 'openai' === $f ? 'https://api.openai.com/v1/chat/completions' : ( 'mistral' === $f ? 'https://api.mistral.ai/v1/chat/completions' : rtrim( (string) $r['ia_url'], '/' ) . '/chat/completions' );
		if ( '' !== $cle ) { $args['headers']['Authorization'] = 'Bearer ' . $cle; }
		$body = array( 'model' => $r['ia_modele'], 'temperature' => (float) $r['ia_temperature'], 'max_tokens' => (int) $r['ia_max_tokens'], 'messages' => array( array( 'role' => 'system', 'content' => $system ), array( 'role' => 'user', 'content' => $user ) ) );
		if ( 'compatible' !== $f ) { $body['response_format'] = array( 'type' => 'json_object' ); }
		$args['body'] = wp_json_encode( $body );
	}
	$res = wp_remote_post( $url, $args );
	if ( is_wp_error( $res ) ) { return $res; }
	$code = (int) wp_remote_retrieve_response_code( $res );
	$j    = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( $code >= 300 ) {
		$msg = $j['error']['message'] ?? ( is_string( $j['error'] ?? null ) ? $j['error'] : 'réponse HTTP ' . $code );
		return new WP_Error( 'http', 'Service d\'IA : ' . $msg );
	}
	if ( 'anthropic' === $f ) {
		$t = '';
		foreach ( (array) ( $j['content'] ?? array() ) as $b ) { if ( 'text' === ( $b['type'] ?? '' ) ) { $t .= $b['text']; } }
		return $t;
	}
	return (string) ( $j['choices'][0]['message']['content'] ?? '' );
}

/** Extrait l'objet JSON d'une réponse */
function mcied_json_reponse( $t ) {
	$t = trim( (string) $t );
	$t = preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', $t );
	$a = strpos( $t, '{' ); $b = strrpos( $t, '}' );
	if ( false === $a || false === $b ) { return null; }
	$j = json_decode( substr( $t, $a, $b - $a + 1 ), true );
	return is_array( $j ) ? $j : null;
}

/** Corrige une copie (appelé en tâche de fond ou à la demande) */
function mcied_corriger( $rendu_id ) {
	$rendu_id = (int) $rendu_id;
	if ( 'mcied_rendu' !== get_post_type( $rendu_id ) ) { return; }
	if ( ! mcied_reglages( 'ia_actif' ) ) { mcied_set_meta( $rendu_id, 'statut_rendu', 'remis' ); return; }
	list( $system, $user, $total ) = mcied_prompt( $rendu_id );
	$t0  = microtime( true );
	$rep = mcied_appel_ia( $system, $user );
	if ( is_wp_error( $rep ) ) {
		mcied_set_meta( $rendu_id, 'statut_rendu', 'erreur_ia' );
		update_post_meta( $rendu_id, '_mcied_erreur_ia', $rep->get_error_message() );
		mcied_log( 'Correction IA impossible', $rendu_id, $rep->get_error_message() );
		return;
	}
	$j = mcied_json_reponse( $rep );
	if ( ! $j || empty( $j['criteres'] ) ) {
		mcied_set_meta( $rendu_id, 'statut_rendu', 'erreur_ia' );
		update_post_meta( $rendu_id, '_mcied_erreur_ia', 'Réponse de l\'IA illisible.' );
		update_post_meta( $rendu_id, '_mcied_reponse_brute', mb_substr( (string) $rep, 0, 20000 ) );
		mcied_log( 'Réponse de l\'IA illisible', $rendu_id );
		return;
	}
	$d      = (int) wp_get_post_parent_id( $rendu_id );
	$bareme = array();
	foreach ( (array) mcied_meta( $d, 'bareme' ) as $c ) { $bareme[ $c['id'] ] = (float) $c['points']; }
	$somme = 0;
	foreach ( $j['criteres'] as $k => $c ) {
		$max = $bareme[ $c['id'] ?? '' ] ?? ( $bareme ? 0 : $total );
		$p   = max( 0, min( (float) $max, (float) ( $c['points'] ?? 0 ) ) );
		$j['criteres'][ $k ]['points'] = $p;
		$j['criteres'][ $k ]['max']    = $max;
		$somme += $p;
	}
	$sur  = mcied_opt( $d, 'note_sur' );
	$note = $total > 0 ? $somme * $sur / $total : 0;
	update_post_meta( $rendu_id, '_mcied_correction', $j );
	update_post_meta( $rendu_id, '_mcied_note_ia', round( $note, 2 ) );
	update_post_meta( $rendu_id, '_mcied_ia_info', array( 'modele' => mcied_reglages( 'ia_modele' ), 'fournisseur' => mcied_reglages( 'ia_fournisseur' ), 'duree' => round( microtime( true ) - $t0, 1 ), 'date' => time() ) );
	delete_post_meta( $rendu_id, '_mcied_erreur_ia' );
	mcied_set_meta( $rendu_id, 'statut_rendu', 'corrige_ia' );
	mcied_log( 'Copie corrigée par l\'IA', $rendu_id, sprintf( '%s/%s', round( $note, 2 ), $sur ) );

	/* Note visible tout de suite : on prévient l'élève */
	if ( mcied_reglages( 'mail_note' ) && mcied_note_visible( $rendu_id ) ) {
		mcied_mail( get_post_field( 'post_author', $rendu_id ), 'Votre devoir est corrigé', sprintf( "Votre copie pour « %s » est corrigée : %s / %s.", get_the_title( $d ), mcied_note_finale( $rendu_id ), $sur ) );
	}
	/* L'enseignant est prévenu qu'une copie attend sa validation */
	if ( mcied_reglages( 'mail_enseignant' ) ) {
		$auteur = (int) get_post_field( 'post_author', $d );
		if ( $auteur ) { mcied_mail( $auteur, 'Copie à valider', sprintf( "%s a remis « %s ». Note proposée par l'IA : %s / %s.\n\nValider : %s", get_the_author_meta( 'display_name', get_post_field( 'post_author', $rendu_id ) ), get_the_title( $d ), round( $note, 2 ), $sur, admin_url( 'admin.php?page=mcied&vue=rendu&id=' . $rendu_id ) ) ); }
	}
}

/** Test de connexion depuis les réglages */
add_action( 'admin_post_mcied_test_ia', function () {
	check_admin_referer( 'mcied_test_ia' );
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( '', 403 ); }
	$r = mcied_appel_ia( 'Réponds uniquement par un objet JSON.', 'Renvoie {"ok":true,"message":"Connexion réussie"}' );
	$ok = ! is_wp_error( $r ) && ( $j = mcied_json_reponse( $r ) ) && ! empty( $j['ok'] );
	set_transient( 'mcied_test_ia_' . get_current_user_id(), $ok ? 'ok' : ( is_wp_error( $r ) ? $r->get_error_message() : 'Réponse inattendue : ' . mb_substr( (string) $r, 0, 200 ) ), 120 );
	wp_safe_redirect( admin_url( 'admin.php?page=mcied&vue=reglages' ) );
	exit;
} );

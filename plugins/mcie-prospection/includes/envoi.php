<?php
/**
 * MCIE Prospection – envoi : personnalisation, gabarit, suivi, en-têtes de désinscription, lots avec quotas.
 *
 * Les e-mails partent par wp_mail() : le serveur SMTP réglé dans MCIE Newsletter (ou toute extension SMTP) est utilisé.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Liens publics (désinscription, suivi)                               */
/* ------------------------------------------------------------------ */
function mciepr_url( $action, $jeton, $args = array() ) {
	return add_query_arg( array_merge( array( 'mciepr' => $action, 'e' => $jeton ), $args ), home_url( '/' ) );
}
function mciepr_signature( $url, $jeton ) {
	return substr( hash_hmac( 'sha256', $url . '|' . $jeton, wp_salt( 'nonce' ) ), 0, 20 );
}
function mciepr_b64( $s ) { return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); }
function mciepr_unb64( $s ) { return (string) base64_decode( strtr( (string) $s, '-_', '+/' ) ); }

/* ------------------------------------------------------------------ */
/* Personnalisation : {prenom}, {nom}, {organisation}, {fonction},     */
/* {ville}, {secteur}, {email} ; valeur par défaut : {prenom|Madame}   */
/* ------------------------------------------------------------------ */
function mciepr_balises() {
	return array( 'prenom' => 'Prénom', 'nom' => 'Nom', 'organisation' => 'Organisation', 'fonction' => 'Fonction', 'ville' => 'Ville', 'secteur' => 'Secteur', 'email' => 'E-mail' );
}
function mciepr_personnaliser( $texte, $contact, $html = true ) {
	return preg_replace_callback( '/\{(prenom|nom|organisation|fonction|ville|secteur|email)(?:\|([^}]*))?\}/u', function ( $m ) use ( $contact, $html ) {
		$v = trim( (string) ( $contact->{ $m[1] } ?? '' ) );
		if ( '' === $v ) { $v = isset( $m[2] ) ? $m[2] : ''; }
		return $html ? esc_html( $v ) : $v;
	}, (string) $texte );
}

/** Contact fictif pour l'e-mail de test */
function mciepr_contact_exemple( $seg = array() ) {
	global $wpdb;
	list( $w, $args ) = mciepr_segment_sql( $seg );
	$sql = 'SELECT * FROM ' . mciepr_t( 'contacts' ) . " WHERE $w ORDER BY id LIMIT 1";
	$c   = $args ? $wpdb->get_row( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_row( $sql ); // phpcs:ignore
	if ( $c ) { return $c; }
	return (object) array( 'id' => 0, 'email' => 'exemple@example.org', 'prenom' => 'Camille', 'nom' => 'Exemple', 'organisation' => 'Lycée Exemple', 'fonction' => 'Proviseure', 'ville' => 'Dourdan', 'secteur' => 'Éducation', 'jeton' => 'test' );
}

/* ------------------------------------------------------------------ */
/* Gabarit HTML (aux couleurs du site)                                 */
/* ------------------------------------------------------------------ */
function mciepr_gabarit( $corps, $preheader, $desinscription ) {
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$pied = esc_html( (string) mciepr_opt( 'identite' ) ) . '<br>' . esc_html( (string) mciepr_opt( 'motif' ) )
		. '<br><a href="' . esc_url( $desinscription ) . '" style="color:#5a667d">Ne plus recevoir nos e-mails</a>';
	return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
		. '<body style="margin:0;background:#f5f7fb;font-family:Arial,Helvetica,sans-serif;color:#0e1726">'
		. ( '' !== $preheader ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . esc_html( $preheader ) . '</div>' : '' )
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f7fb;padding:24px 12px"><tr><td align="center">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;background:#ffffff;border:1px solid #dde3ee;border-radius:14px">'
		. '<tr><td style="padding:22px 28px;border-bottom:3px solid #2457ff"><b style="font-size:18px">' . esc_html( $site ) . '</b></td></tr>'
		. '<tr><td style="padding:26px 28px;font-size:15px;line-height:1.6">' . $corps . '</td></tr>'
		. '<tr><td style="padding:16px 28px;border-top:1px solid #dde3ee;font-size:12px;color:#5a667d;line-height:1.5">' . $pied . '</td></tr>'
		. '</table></td></tr></table></body></html>';
}

/** Liens suivis : chaque lien http(s) passe par le site (compteur de clics), sauf la désinscription */
function mciepr_suivre_liens( $html, $jeton ) {
	return preg_replace_callback( '/href=(["\'])(https?:\/\/[^"\']+)\1/i', function ( $m ) use ( $jeton ) {
		$url = html_entity_decode( $m[2], ENT_QUOTES );
		if ( false !== strpos( $url, 'mciepr=' ) ) { return $m[0]; }
		$suivi = mciepr_url( 'c', $jeton, array( 'u' => mciepr_b64( $url ), 's' => mciepr_signature( $url, $jeton ) ) );
		return 'href=' . $m[1] . esc_url( $suivi ) . $m[1];
	}, $html );
}

/**
 * Construit le message d'un contact.
 *
 * @return array sujet, html, texte, desinscription
 */
function mciepr_composer( $campagne, $contact, $jeton_envoi ) {
	$des   = mciepr_url( 'd', $jeton_envoi );
	$corps = mciepr_personnaliser( $campagne->corps, $contact, true );
	$corps = str_replace( array( '{desinscription}', '%7Bdesinscription%7D' ), esc_url( $des ), $corps );
	$suivi = 'oui' === mciepr_opt( 'suivi' ) && 'test' !== $jeton_envoi;
	if ( $suivi ) { $corps = mciepr_suivre_liens( $corps, $jeton_envoi ); }
	$html = mciepr_gabarit( $corps, mciepr_personnaliser( $campagne->preheader, $contact, false ), $des );
	if ( $suivi ) {
		$html = str_replace( '</body>', '<img src="' . esc_url( mciepr_url( 'o', $jeton_envoi ) ) . '" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px"></body>', $html );
	}
	$texte = wp_strip_all_tags( preg_replace( array( '/<br\s*\/?>/i', '/<\/(p|li|h[1-6]|tr)>/i' ), "\n", mciepr_personnaliser( $campagne->corps, $contact, false ) ) );
	$texte = trim( preg_replace( "/\n{3,}/", "\n\n", html_entity_decode( $texte, ENT_QUOTES ) ) )
		. "\n\n-- \n" . mciepr_opt( 'identite' ) . "\n" . mciepr_opt( 'motif' ) . "\nNe plus recevoir nos e-mails : " . $des . "\n";
	return array(
		'sujet'          => mciepr_personnaliser( $campagne->sujet, $contact, false ),
		'html'           => $html,
		'texte'          => $texte,
		'desinscription' => $des,
	);
}

/* ------------------------------------------------------------------ */
/* Envoi d'un message                                                  */
/* ------------------------------------------------------------------ */
add_filter( 'wp_mail_from', function ( $e ) {
	if ( empty( $GLOBALS['mciepr_envoi'] ) ) { return $e; }
	$x = (string) mciepr_opt( 'email_exp' );
	return is_email( $x ) ? $x : $e;
}, 100 );
add_filter( 'wp_mail_from_name', function ( $n ) {
	if ( empty( $GLOBALS['mciepr_envoi'] ) ) { return $n; }
	$x = trim( (string) mciepr_opt( 'nom_exp' ) );
	return '' !== $x ? $x : $n;
}, 100 );
add_action( 'phpmailer_init', function ( $pm ) {
	if ( empty( $GLOBALS['mciepr_envoi'] ) || empty( $GLOBALS['mciepr_texte'] ) ) { return; }
	$pm->AltBody = (string) $GLOBALS['mciepr_texte'];
}, 10001 );
add_action( 'wp_mail_failed', function ( $e ) {
	if ( ! empty( $GLOBALS['mciepr_envoi'] ) ) { $GLOBALS['mciepr_erreur'] = is_wp_error( $e ) ? $e->get_error_message() : 'Échec de l\'envoi'; }
} );

/** @return true|string true si parti, sinon message d'erreur */
function mciepr_envoyer_message( $to, $m ) {
	$h = array( 'Content-Type: text/html; charset=UTF-8', 'List-Unsubscribe: <' . $m['desinscription'] . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' );
	$r = (string) mciepr_opt( 'reply' );
	if ( is_email( $r ) ) { $h[] = 'Reply-To: ' . $r; }
	$GLOBALS['mciepr_envoi']  = true;
	$GLOBALS['mciepr_texte']  = $m['texte'];
	$GLOBALS['mciepr_erreur'] = '';
	$ok = wp_mail( $to, $m['sujet'], $m['html'], $h );
	$err = (string) $GLOBALS['mciepr_erreur'];
	unset( $GLOBALS['mciepr_envoi'], $GLOBALS['mciepr_texte'], $GLOBALS['mciepr_erreur'] );
	return $ok ? true : ( '' !== $err ? $err : 'wp_mail() a renvoyé une erreur' );
}

/** E-mail de test (objet préfixé [TEST]) */
function mciepr_envoyer_test( $campagne, $to ) {
	if ( ! is_email( $to ) ) { return 'Adresse de test invalide.'; }
	$m = mciepr_composer( $campagne, mciepr_contact_exemple( $campagne->seg ), 'test' );
	$m['sujet'] = '[TEST] ' . $m['sujet'];
	return mciepr_envoyer_message( $to, $m );
}

/* ------------------------------------------------------------------ */
/* Lots : toutes les 5 minutes, dans la limite des quotas              */
/* ------------------------------------------------------------------ */
function mciepr_envoyes_depuis( $secondes ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mciepr_t( 'envois' ) . " WHERE statut IN ('envoye','erreur') AND envoye >= %s", wp_date( 'Y-m-d H:i:s', time() - $secondes ) ) ); // phpcs:ignore
}

/** Nombre d'e-mails encore autorisés maintenant */
function mciepr_quota() {
	$lot  = max( 1, (int) mciepr_opt( 'lot' ) );
	$hmax = (int) mciepr_opt( 'heure_max' );
	$jmax = mciepr_jour_max(); /* ce qui n'est pas envoyé aujourd'hui part le lendemain */
	$n    = $lot;
	if ( $hmax > 0 ) { $n = min( $n, $hmax - mciepr_envoyes_depuis( HOUR_IN_SECONDS ) ); }
	$n = min( $n, $jmax - mciepr_envoyes_depuis( DAY_IN_SECONDS ) );
	return max( 0, $n );
}

add_action( 'mciepr_lot', 'mciepr_lot' );
function mciepr_lot() {
	global $wpdb;
	if ( get_transient( 'mciepr_verrou' ) ) { return 0; }
	set_transient( 'mciepr_verrou', 1, 4 * MINUTE_IN_SECONDS );
	$ca = mciepr_t( 'campagnes' );
	$en = mciepr_t( 'envois' );
	$ct = mciepr_t( 'contacts' );

	/* Campagnes programmées dont l'heure est venue */
	$wpdb->query( $wpdb->prepare( "UPDATE $ca SET statut = 'en_cours' WHERE statut = 'programmee' AND programme <= %s", mciepr_now() ) ); // phpcs:ignore

	$fait  = 0;
	$quota = mciepr_quota();
	$fin   = microtime( true ) + (int) apply_filters( 'mciepr_lot_secondes', 20 ); /* 1.2.1 : 20 s au plus par passage (le serveur reste disponible pour les pages) */
	$ids   = $wpdb->get_col( "SELECT id FROM $ca WHERE statut = 'en_cours' ORDER BY lance, id" ); // phpcs:ignore
	foreach ( $ids as $cid ) {
		$camp = mciepr_campagne( $cid );
		if ( ! $camp ) { continue; }
		while ( $quota > 0 ) {
			$lignes = $wpdb->get_results( $wpdb->prepare( "SELECT e.id envoi_id, e.jeton envoi_jeton, c.* FROM $en e JOIN $ct c ON c.id = e.contact_id WHERE e.campagne_id = %d AND e.statut = 'attente' ORDER BY e.id LIMIT %d", $cid, min( $quota, 50 ) ) ); // phpcs:ignore
			if ( ! $lignes ) { break; }
			foreach ( $lignes as $l ) {
				if ( 'actif' !== $l->statut || mciepr_opposee( $l->email ) ) {
					$wpdb->update( $en, array( 'statut' => 'annule', 'erreur' => 'Contact non actif' ), array( 'id' => $l->envoi_id ) ); // phpcs:ignore
					continue;
				}
				$r = mciepr_envoyer_message( $l->email, mciepr_composer( $camp, $l, $l->envoi_jeton ) );
				$wpdb->update( $en, true === $r
					? array( 'statut' => 'envoye', 'envoye' => mciepr_now(), 'erreur' => '' )
					: array( 'statut' => 'erreur', 'envoye' => mciepr_now(), 'erreur' => mb_substr( (string) $r, 0, 250 ) ), array( 'id' => $l->envoi_id ) ); // phpcs:ignore
				$quota--;
				$fait++;
				if ( microtime( true ) > $fin ) { $quota = 0; } /* budget de temps atteint : la suite au prochain passage */
				if ( $quota <= 0 ) { break; }
			}
		}
		$reste = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $en WHERE campagne_id = %d AND statut = 'attente'", $cid ) ); // phpcs:ignore
		if ( ! $reste ) { $wpdb->update( $ca, array( 'statut' => 'terminee', 'termine' => mciepr_now() ), array( 'id' => $cid ) ); } // phpcs:ignore
		if ( $quota <= 0 ) { break; }
	}
	delete_transient( 'mciepr_verrou' );
	return $fait;
}

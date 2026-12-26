<?php
/**
 * MCIE Prospection – liens publics : ouverture (pixel), clic (redirection signée), désinscription.
 *
 * Traités sur « init » : ils fonctionnent même si le site exige une connexion (MCIE Accès privé).
 *   ?mciepr=o&e=JETON                 ouverture
 *   ?mciepr=c&e=JETON&u=…&s=…         clic (adresse signée : pas de redirection ouverte)
 *   ?mciepr=d&e=JETON                 désinscription (page de confirmation ; POST « un clic » accepté)
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciepr_envoi_par_jeton( $jeton ) {
	global $wpdb;
	$jeton = preg_replace( '/[^A-Za-z0-9]/', '', (string) $jeton );
	if ( '' === $jeton || 'test' === $jeton ) { return null; }
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mciepr_t( 'envois' ) . ' WHERE jeton = %s', $jeton ) ); // phpcs:ignore
}

function mciepr_noter_activite( $envoi, $clic = false ) {
	global $wpdb;
	$en = mciepr_t( 'envois' );
	if ( ! $envoi->ouvert ) { $wpdb->update( $en, array( 'ouvert' => mciepr_now() ), array( 'id' => $envoi->id ) ); } // phpcs:ignore
	if ( $clic ) { $wpdb->query( $wpdb->prepare( "UPDATE $en SET clics = clics + 1 WHERE id = %d", $envoi->id ) ); } // phpcs:ignore
	$wpdb->update( mciepr_t( 'contacts' ), array( 'activite' => mciepr_now() ), array( 'id' => $envoi->contact_id ) ); // phpcs:ignore
}

/** Petite page publique (sans le thème) */
function mciepr_page( $titre, $html ) {
	nocache_headers();
	header( 'Content-Type: text/html; charset=UTF-8' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	$site = esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $titre ) . ' – ' . $site . '</title>' // phpcs:ignore
		. '<style>body{margin:0;background:#f5f7fb;font-family:system-ui,"Segoe UI",Arial,sans-serif;color:#0e1726;display:grid;place-items:center;min-height:100vh}'
		. '.b{background:#fff;border:1px solid #dde3ee;border-radius:16px;padding:32px;max-width:460px;margin:20px;box-shadow:0 8px 24px rgba(14,23,38,.06)}'
		. 'h1{font-size:22px;margin:0 0 12px}p{line-height:1.55;color:#5a667d}button{background:#2457ff;color:#fff;border:0;border-radius:10px;padding:12px 18px;font-size:15px;font-weight:600;cursor:pointer}small{color:#5a667d}</style></head>'
		. '<body><div class="b"><small>' . $site . '</small><h1>' . esc_html( $titre ) . '</h1>' . $html . '</div></body></html>'; // phpcs:ignore
	exit;
}

add_action( 'init', function () {
	if ( empty( $_GET['mciepr'] ) ) { return; } // phpcs:ignore
	$act   = sanitize_key( wp_unslash( $_GET['mciepr'] ) ); // phpcs:ignore
	$jeton = isset( $_GET['e'] ) ? sanitize_text_field( wp_unslash( $_GET['e'] ) ) : ''; // phpcs:ignore
	$envoi = mciepr_envoi_par_jeton( $jeton );

	/* Ouverture : image transparente 1×1 */
	if ( 'o' === $act ) {
		if ( $envoi ) { mciepr_noter_activite( $envoi ); }
		nocache_headers();
		header( 'Content-Type: image/gif' );
		echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore
		exit;
	}

	/* Clic : adresse vérifiée par signature, puis redirection */
	if ( 'c' === $act ) {
		$url = mciepr_unb64( isset( $_GET['u'] ) ? sanitize_text_field( wp_unslash( $_GET['u'] ) ) : '' ); // phpcs:ignore
		$sig = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore
		if ( ! preg_match( '#^https?://#i', $url ) || ! hash_equals( mciepr_signature( $url, $jeton ), $sig ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		if ( $envoi ) { mciepr_noter_activite( $envoi, true ); }
		wp_redirect( $url, 302 ); // phpcs:ignore WordPress.Security.SafeRedirect -- adresse signée par le site
		exit;
	}

	/* Désinscription */
	if ( 'd' === $act ) {
		if ( 'test' === $jeton ) {
			mciepr_page( 'Lien de désinscription', '<p>Ceci est un e-mail de test : le lien de désinscription fonctionnera dans les vrais envois.</p>' );
		}
		$contact = $envoi ? mciepr_get_contact( $envoi->contact_id ) : null;
		if ( ! $contact ) {
			mciepr_page( 'Lien expiré', '<p>Ce lien n\'est plus valide. Pour ne plus recevoir nos e-mails, répondez simplement à l\'un d\'eux en le demandant.</p>' );
		}
		$post = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ); // phpcs:ignore
		if ( $post || 'desinscrit' === $contact->statut ) {
			/* POST : bouton de la page ou désinscription « un clic » des messageries (RFC 8058) */
			if ( 'desinscrit' !== $contact->statut ) { mciepr_desinscrire( $contact, (int) $envoi->id ); }
			if ( isset( $_POST['List-Unsubscribe'] ) ) { status_header( 200 ); exit; } // phpcs:ignore
			mciepr_page( 'Vous êtes désinscrit', '<p>L\'adresse <b>' . esc_html( $contact->email ) . '</b> ne recevra plus nos e-mails de prospection. Elle est ajoutée à notre liste d\'opposition.</p>' );
		}
		mciepr_page( 'Ne plus recevoir nos e-mails',
			'<p>Confirmez-vous ne plus recevoir nos e-mails à l\'adresse <b>' . esc_html( $contact->email ) . '</b> ?</p>'
			. '<form method="post" action="' . esc_url( mciepr_url( 'd', $envoi->jeton ) ) . '"><button type="submit">Me désinscrire</button></form>' );
	}
}, 20 );

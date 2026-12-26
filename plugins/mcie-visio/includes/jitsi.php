<?php
/**
 * MCIE Visio – moteur Jitsi Meet (facultatif) : pour les réunions plus grandes que ce que permet le WebRTC maillé.
 * Le site contrôle l'accès (groupes LDAP, invitations, salle d'attente) puis remet à chaque personne un jeton JWT
 * signé (HS256) qui porte son identité LDAP et son rôle (modérateur = organisateur).
 * Côté serveur Jitsi : authentification par jeton (jitsi-meet-tokens), même app_id et même secret.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mcv_jitsi_domain() {
	$d = strtolower( trim( (string) mcv_opt( 'jitsi_domain' ) ) );
	$d = preg_replace( '#^https?://#', '', $d );
	$d = trim( explode( '/', $d )[0] );
	return preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{2,5})?$/', $d ) ? $d : '';
}

function mcv_jitsi_ready() {
	return '' !== mcv_jitsi_domain() && '' !== trim( (string) mcv_opt( 'jitsi_app_id' ) ) && '' !== (string) mcv_opt( 'jitsi_secret' );
}

function mcv_b64u( $s ) { return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); }

function mcv_jitsi_room_name( $room ) { return 'mcv' . str_replace( '-', '', $room->uid ); }

/** Jeton JWT HS256 pour un participant */
function mcv_jitsi_jwt( $room, $part, $moderator ) {
	$app = trim( (string) mcv_opt( 'jitsi_app_id' ) );
	$aud = trim( (string) mcv_opt( 'jitsi_aud' ) );
	$now = time();
	$u   = $part->user_id ? get_userdata( $part->user_id ) : null;
	$pl  = array(
		'aud' => '' !== $aud ? $aud : $app, 'iss' => $app, 'sub' => mcv_jitsi_domain(), 'room' => mcv_jitsi_room_name( $room ),
		'nbf' => $now - 30, 'exp' => $now + 6 * HOUR_IN_SECONDS, 'moderator' => (bool) $moderator,
		'context' => array(
			'user'     => array( 'id' => $u ? (string) $u->ID : $part->session, 'name' => $part->name, 'email' => $u ? $u->user_email : '', 'avatar' => $u ? mcv_avatar_url( $u->ID ) : '', 'moderator' => (bool) $moderator ),
			'features' => array( 'recording' => (bool) ( $moderator && $room->allow_record ), 'livestreaming' => false, 'screen-sharing' => true ),
		),
	);
	$h = mcv_b64u( wp_json_encode( array( 'alg' => 'HS256', 'typ' => 'JWT' ) ) ) . '.' . mcv_b64u( wp_json_encode( $pl ) );
	return $h . '.' . mcv_b64u( hash_hmac( 'sha256', $h, (string) mcv_opt( 'jitsi_secret' ), true ) );
}

/** Données remises au navigateur pour ouvrir la réunion Jitsi */
function mcv_jitsi_join( $room, $part ) {
	return array(
		'domain' => mcv_jitsi_domain(), 'room' => mcv_jitsi_room_name( $room ), 'jwt' => mcv_jitsi_jwt( $room, $part, mcv_is_host_part( $part ) ),
		'subject' => $room->title, 'name' => $part->name, 'email' => $part->email, 'mute' => (int) $room->mute_entry, 'video_off' => (int) $room->video_off_entry,
	);
}

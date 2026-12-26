<?php
/**
 * MCIE Visio – e-mails (invitation, modification, annulation, rappel avec fichier .ics) et tâche planifiée de nettoyage.
 * L'envoi passe par wp_mail : configurez un SMTP sur le site.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mcv_fmt_when( $ts ) {
	return wp_date( 'l j F Y', $ts ) . ' à ' . str_replace( ':', ' h ', wp_date( 'H:i', $ts ) ) . ' (' . wp_timezone_string() . ')';
}

function mcv_mail_html( $title, $lines, $btn_label = '', $btn_url = '' ) {
	$name = esc_html( get_bloginfo( 'name' ) );
	$h    = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#0e1726">';
	$h   .= '<div style="background:#2457ff;color:#fff;padding:18px 22px;border-radius:12px 12px 0 0;font-size:13px;letter-spacing:.06em;text-transform:uppercase">' . $name . ' · Visioconférence</div>';
	$h   .= '<div style="border:1px solid #dde3ee;border-top:0;border-radius:0 0 12px 12px;padding:22px"><h2 style="margin:0 0 14px;font-size:20px">' . esc_html( $title ) . '</h2>';
	foreach ( $lines as $l ) { $h .= '<p style="margin:0 0 10px;line-height:1.5">' . $l . '</p>'; }
	if ( $btn_url ) { $h .= '<p style="margin:20px 0 6px"><a href="' . esc_url( $btn_url ) . '" style="background:#2457ff;color:#fff;text-decoration:none;padding:12px 20px;border-radius:9px;display:inline-block;font-weight:bold">' . esc_html( $btn_label ) . '</a></p><p style="margin:8px 0 0;font-size:12px;color:#5a667d;word-break:break-all">' . esc_html( $btn_url ) . '</p>'; }
	return $h . '</div></div>';
}

/** Envoie un e-mail avec, en pièce jointe, le fichier .ics de la salle */
function mcv_send( $to, $subject, $html, $room = null, $method = 'REQUEST' ) {
	if ( ! apply_filters( 'mcv_send_mail', true, $to, $subject ) ) { return false; }
	$att  = array();
	$file = '';
	if ( $room && $room->start_at ) {
		$up   = wp_upload_dir();
		$dir  = trailingslashit( $up['basedir'] ) . 'mcie-visio';
		if ( wp_mkdir_p( $dir ) ) {
			$file = $dir . '/reunion-' . sanitize_file_name( $room->uid ) . '-' . wp_generate_password( 6, false ) . '.ics';
			file_put_contents( $file, mcv_ics( $room, $method ) ); // phpcs:ignore
			$att[] = $file;
		}
	}
	$ok = wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ), $att );
	if ( $file && file_exists( $file ) ) { unlink( $file ); } // phpcs:ignore
	return $ok;
}

/** Destinataires : array( e-mail => nom ) — invités de l'annuaire et adresses externes */
function mcv_recipients( $room, $only_ids = null, $with_owner = false ) {
	$out = array();
	foreach ( mcv_invites( $room->id ) as $i ) {
		if ( is_array( $only_ids ) && ! in_array( (int) $i->id, $only_ids, true ) ) { continue; }
		if ( $i->user_id ) {
			$u = get_userdata( $i->user_id );
			if ( $u && $u->user_email && ! get_user_meta( $u->ID, 'mcv_no_mail', true ) ) { $out[ strtolower( $u->user_email ) ] = mcv_user_name( $u ); }
		} elseif ( $i->email ) { $out[ strtolower( $i->email ) ] = $i->name; }
	}
	if ( $with_owner ) {
		$o = get_userdata( $room->owner_id );
		if ( $o && $o->user_email ) { $out[ strtolower( $o->user_email ) ] = mcv_user_name( $o ); }
	}
	return $out;
}

function mcv_room_mail_lines( $room ) {
	$occ   = mcv_occurrence( $room );
	$lines = array();
	$lines[] = '<b>' . esc_html( $room->title ) . '</b>';
	if ( $occ ) {
		$lines[] = 'Quand : ' . esc_html( mcv_fmt_when( $occ[0] ) ) . ' — durée ' . (int) round( ( $occ[1] - $occ[0] ) / 60 ) . ' min';
		$rec = array( 'daily' => 'tous les jours', 'weekly' => 'toutes les semaines', 'monthly' => 'tous les mois' );
		if ( isset( $rec[ $room->recur ] ) ) { $lines[] = 'Réunion récurrente : ' . $rec[ $room->recur ] . ( $room->recur_until ? ' jusqu\'au ' . esc_html( wp_date( 'd/m/Y', strtotime( $room->recur_until . ' 12:00:00 UTC' ) ) ) : '' ) . '.'; }
	}
	$lines[] = 'Organisateur : ' . esc_html( mcv_user_name( $room->owner_id ) );
	if ( $room->description ) { $lines[] = nl2br( esc_html( $room->description ) ); }
	if ( $room->passcode ) { $lines[] = 'Code d\'accès : <b>' . esc_html( $room->passcode ) . '</b>'; }
	return $lines;
}

/** Invitation (nouvelle réunion ou nouveaux invités) */
function mcv_notify_invites( $room, $only_ids = null, $changed = false ) {
	if ( ! mcv_opt( 'mail_invites' ) || ! $room->start_at ) { return 0; }
	$n = 0;
	foreach ( mcv_recipients( $room, $only_ids ) as $mail => $name ) {
		$subj = ( $changed ? 'Réunion modifiée : ' : 'Invitation : ' ) . $room->title;
		$html = mcv_mail_html( $changed ? 'Cette réunion a été modifiée' : 'Vous êtes invité(e) à une réunion', array_merge( array( 'Bonjour ' . esc_html( $name ) . ',' ), mcv_room_mail_lines( $room ), array( 'Le fichier joint (.ics) ajoute la réunion à votre agenda (Synology Calendar, Outlook, Google Agenda…).' ) ), 'Rejoindre la réunion', mcv_room_url( $room->uid ) );
		if ( mcv_send( $mail, $subj, $html, $room, 'REQUEST' ) ) { $n++; }
	}
	return $n;
}

function mcv_notify_cancel( $room ) {
	if ( ! mcv_opt( 'mail_invites' ) || ! $room->start_at ) { return; }
	foreach ( mcv_recipients( $room ) as $mail => $name ) {
		$html = mcv_mail_html( 'Réunion annulée', array_merge( array( 'Bonjour ' . esc_html( $name ) . ',' ), array( 'La réunion suivante est annulée par ' . esc_html( mcv_user_name( $room->owner_id ) ) . ' :' ), mcv_room_mail_lines( $room ) ) );
		mcv_send( $mail, 'Annulée : ' . $room->title, $html, $room, 'CANCEL' );
	}
}

function mcv_notify_reminder( $room, $start ) {
	foreach ( mcv_recipients( $room, null, true ) as $mail => $name ) {
		$min  = max( 1, (int) round( ( $start - time() ) / 60 ) );
		$html = mcv_mail_html( 'Votre réunion commence dans ' . $min . ' min', array_merge( array( 'Bonjour ' . esc_html( $name ) . ',' ), mcv_room_mail_lines( $room ) ), 'Rejoindre la réunion', mcv_room_url( $room->uid ) );
		mcv_send( $mail, 'Rappel : ' . $room->title, $html );
	}
}

/* ------------------------------------------------------------------ */
/* Tâche planifiée (toutes les 5 minutes) : rappels et nettoyage       */
/* ------------------------------------------------------------------ */
add_action( 'mcv_cron', 'mcv_cron_run' );
function mcv_cron_run() {
	global $wpdb;
	mcv_expire_parts();
	/* signalisation : 10 minutes suffisent */
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . mcv_t( 'signals' ) . ' WHERE created_at < %d', time() - 600 ) ); // phpcs:ignore

	/* réunions immédiates et sous-commissions vides depuis plus de 30 minutes : terminées */
	$old = mcv_mysql( time() - 1800 );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM ' . mcv_t( 'rooms' ) . " WHERE kind IN ('instant','breakout') AND status = 'open' AND COALESCE(last_active, created_at) < %s", $old ) ) as $r ) { // phpcs:ignore
		if ( 0 === mcv_count_in( $r->id ) ) { $wpdb->update( mcv_t( 'rooms' ), array( 'status' => 'ended' ), array( 'id' => (int) $r->id ) ); } // phpcs:ignore
	}

	/* rappels */
	$lead = max( 1, (int) mcv_opt( 'rappel_min' ) ) * 60;
	if ( mcv_opt( 'mail_invites' ) ) {
		$rows = $wpdb->get_results( 'SELECT * FROM ' . mcv_t( 'rooms' ) . " WHERE status = 'open' AND parent_id = 0 AND start_at IS NOT NULL AND kind = 'scheduled'" ); // phpcs:ignore
		foreach ( (array) $rows as $r ) {
			$occ = mcv_occurrence( $r );
			if ( ! $occ || $occ[2] ) { continue; }
			$delta = $occ[0] - time();
			if ( $delta < 0 || $delta > $lead ) { continue; }
			$mark = mcv_mysql( $occ[0] );
			if ( $r->reminded_for === $mark ) { continue; }
			$wpdb->update( mcv_t( 'rooms' ), array( 'reminded_for' => $mark ), array( 'id' => (int) $r->id ) ); // phpcs:ignore
			mcv_notify_reminder( $r, $occ[0] );
		}
	}

	/* conservation des données (une fois par jour) : présence, messages, sondages */
	if ( get_transient( 'mcv_purge_done' ) ) { return; }
	set_transient( 'mcv_purge_done', 1, DAY_IN_SECONDS );
	$days = (int) mcv_opt( 'retention_jours' );
	if ( $days > 0 ) {
		$lim = mcv_mysql( time() - $days * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . mcv_t( 'parts' ) . " WHERE status IN ('left','denied','removed') AND COALESCE(left_at, last_seen) < %s", $lim ) ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . mcv_t( 'chat' ) . ' WHERE created_at < %s', $lim ) ); // phpcs:ignore
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . mcv_t( 'polls' ) . ' WHERE created_at < %s', $lim ) ) as $pid ) { // phpcs:ignore
			$wpdb->delete( mcv_t( 'votes' ), array( 'poll_id' => (int) $pid ) ); // phpcs:ignore
			$wpdb->delete( mcv_t( 'polls' ), array( 'id' => (int) $pid ) ); // phpcs:ignore
		}
		/* réunions immédiates / sous-commissions terminées depuis longtemps */
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . mcv_t( 'rooms' ) . " WHERE kind IN ('instant','breakout') AND status = 'ended' AND COALESCE(last_active, created_at) < %s", $lim ) ); // phpcs:ignore
	}
}

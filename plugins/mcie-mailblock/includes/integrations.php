<?php
/**
 * MCIE Mail Block – branchements : formulaires du thème, commentaires, inscription, connexion,
 * mot de passe oublié, WooCommerce, extensions de formulaires, e-mails envoyés par WordPress.
 *
 * Interrupteur de secours : define( 'MCIEMB_DESACTIVER', true ); dans wp-config.php coupe tous les blocages.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( defined( 'MCIEMB_DESACTIVER' ) && MCIEMB_DESACTIVER ) { return; }

/** Refus standard (page d'erreur 403) */
function mciemb_mourir( $r ) {
	if ( 'description_test' === ( $r['raison'] ?? '' ) ) { mciemb_refus_test( $r ); }
	wp_die( '<p>' . esc_html( $r['message'] ) . '</p><p><a href="javascript:history.back()">← Retour</a></p>', esc_html__( 'Envoi refusé', 'mcie-mailblock' ), array( 'response' => 403 ) );
}

/** Champs d'un tableau de formulaire : adresses e-mail et noms trouvés */
function mciemb_scan_champs( $data ) {
	$emails = array();
	$noms   = array();
	$texte  = array();
	$walk   = function ( $v, $k ) use ( &$walk, &$emails, &$noms, &$texte ) {
		if ( is_array( $v ) ) { foreach ( $v as $kk => $vv ) { $walk( $vv, $k . '_' . $kk ); } return; }
		$v = trim( wp_strip_all_tags( (string) $v ) );
		if ( '' === $v || strlen( $v ) > 5000 ) { return; }
		$k = strtolower( (string) $k );
		if ( preg_match( '/(^_|nonce|token|captcha|referer|hash|password|pass|mdp)/', $k ) ) { return; }
		if ( is_email( $v ) ) { $emails[] = $v; return; }
		if ( preg_match( '/(^|[_-])(name|nom|prenom|first|last|fname|lname|author|auteur|your-name|full)/', $k ) && strlen( $v ) <= 190 ) { $noms[] = $v; return; }
		$texte[] = $v;
	};
	foreach ( (array) $data as $k => $v ) { $walk( $v, $k ); }
	return array( array_values( array_unique( $emails ) ), array_values( array_unique( $noms ) ), implode( "\n", $texte ) );
}

/* ------------------------------------------------------------------ */
/* Formulaires du thème INFRAMCIE (contact, inscription)             */
/* ------------------------------------------------------------------ */
add_action( 'init', function () {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || is_admin() ) { return; }
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- contrôle avant le traitement du thème (qui vérifie le jeton)
	if ( ! empty( $_POST['mcie_contact'] ) ) {
		$r = mciemb_verifier( 'contact', array(
			'email' => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ), 'nom' => sanitize_text_field( wp_unslash( $_POST['nom'] ?? '' ) ),
			'sujet' => sanitize_text_field( wp_unslash( $_POST['sujet'] ?? '' ) ), 'message' => sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ),
		) );
		if ( $r['bloque'] ) {
			if ( 'silencieux' === $r['action'] ) {
				$back = wp_get_referer() ? wp_get_referer() : home_url( '/contact/' );
				wp_safe_redirect( add_query_arg( 'envoye', '1', remove_query_arg( array( 'envoye', 'erreur' ), $back ) ) );
				exit;
			}
			mciemb_mourir( $r );
		}
	}
	if ( ! empty( $_POST['mcie_signup'] ) ) {
		$r = mciemb_verifier( 'contact', array(
			'email' => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
			'noms'  => array( trim( sanitize_text_field( wp_unslash( $_POST['prenom'] ?? '' ) ) . ' ' . sanitize_text_field( wp_unslash( $_POST['nom'] ?? '' ) ) ) ),
			'sujet' => 'Inscription', 'message' => sanitize_text_field( wp_unslash( $_POST['structure'] ?? '' ) ), 'sans_test' => true,
		) );
		if ( $r['bloque'] ) { mciemb_mourir( $r ); } /* inscription : jamais en silence (le compte n'existerait pas) */
	}
	/* Contrôle générique des autres formulaires publics (option) */
	if ( mciemb_opt( 'generique' ) && ! is_user_logged_in() && empty( $_POST['mcie_contact'] ) && empty( $_POST['mcie_signup'] ) && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && false === strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), 'wp-login.php' ) ) {
		list( $em, $nm, $tx ) = mciemb_scan_champs( wp_unslash( $_POST ) );
		if ( $em || $nm ) {
			$r = mciemb_verifier( 'formulaires', array( 'emails' => $em, 'noms' => $nm, 'message' => $tx ) );
			if ( $r['bloque'] ) { mciemb_mourir( $r ); }
		}
	}
	// phpcs:enable
}, 0 );

/* ------------------------------------------------------------------ */
/* Commentaires                                                        */
/* ------------------------------------------------------------------ */
add_filter( 'pre_comment_approved', function ( $approved, $c ) {
	if ( is_wp_error( $approved ) || 'spam' === $approved || ! empty( $c['user_id'] ) && user_can( (int) $c['user_id'], 'moderate_comments' ) ) { return $approved; }
	$r = mciemb_verifier( 'commentaires', array(
		'ip' => (string) ( $c['comment_author_IP'] ?? mciemb_ip() ), 'email' => (string) ( $c['comment_author_email'] ?? '' ),
		'nom' => (string) ( $c['comment_author'] ?? '' ), 'message' => (string) ( $c['comment_content'] ?? '' ) . ' ' . (string) ( $c['comment_author_url'] ?? '' ),
	) );
	if ( ! $r['bloque'] ) { return $approved; }
	if ( 'spam' === $r['action'] ) { return 'spam'; }
	if ( 'silencieux' === $r['action'] ) { return 'trash'; }
	return new WP_Error( 'mciemb_commentaire', $r['message'], 403 );
}, 99, 2 );

/* ------------------------------------------------------------------ */
/* Inscription, connexion, mot de passe oublié                          */
/* ------------------------------------------------------------------ */
add_filter( 'registration_errors', function ( $errors, $login, $email ) {
	$r = mciemb_verifier( 'inscription', array( 'email' => $email, 'nom' => $login ) );
	if ( $r['bloque'] ) { $errors->add( 'mciemb', '<strong>Erreur</strong> : ' . esc_html( $r['message'] ) ); }
	return $errors;
}, 99, 3 );

add_filter( 'authenticate', function ( $user, $username ) {
	if ( '' === (string) $username || ! in_array( 'connexion', (array) mciemb_opt( 'canaux' ), true ) ) { return $user; }
	$in = is_email( $username ) ? array( 'email' => $username ) : array( 'nom' => $username );
	$r  = mciemb_verifier( 'connexion', $in );
	return $r['bloque'] ? new WP_Error( 'mciemb', '<strong>Erreur</strong> : ' . esc_html( $r['message'] ) ) : $user;
}, 1, 2 );

add_action( 'lostpassword_post', function ( $errors, $user = null ) {
	$login = sanitize_text_field( wp_unslash( $_POST['user_login'] ?? '' ) ); // phpcs:ignore
	$r     = mciemb_verifier( 'motdepasse', array( 'email' => $user ? $user->user_email : ( is_email( $login ) ? $login : '' ), 'nom' => $user ? $user->display_name : $login ) );
	if ( $r['bloque'] && is_wp_error( $errors ) ) { $errors->add( 'mciemb', '<strong>Erreur</strong> : ' . esc_html( $r['message'] ) ); }
}, 99, 2 );

/* ------------------------------------------------------------------ */
/* WooCommerce                                                         */
/* ------------------------------------------------------------------ */
add_action( 'woocommerce_after_checkout_validation', function ( $data, $errors ) {
	$r = mciemb_verifier( 'woocommerce', array(
		'email' => (string) ( $data['billing_email'] ?? '' ),
		'nom'   => trim( ( $data['billing_first_name'] ?? '' ) . ' ' . ( $data['billing_last_name'] ?? '' ) ),
		'message' => (string) ( $data['order_comments'] ?? '' ),
	) );
	if ( $r['bloque'] ) { $errors->add( 'mciemb', $r['message'] ); }
}, 99, 2 );

/* ------------------------------------------------------------------ */
/* Extensions de formulaires                                            */
/* ------------------------------------------------------------------ */
/* Contact Form 7 : envoi classé indésirable (message « spam » de CF7) */
add_filter( 'wpcf7_spam', function ( $spam, $submission = null ) {
	if ( $spam || ! $submission || ! method_exists( $submission, 'get_posted_data' ) ) { return $spam; }
	list( $em, $nm, $tx ) = mciemb_scan_champs( $submission->get_posted_data() );
	$r = mciemb_verifier( 'formulaires', array( 'emails' => $em, 'noms' => $nm, 'message' => $tx, 'sujet' => 'Contact Form 7' ) );
	if ( $r['bloque'] && 'silencieux' === $r['action'] ) { add_filter( 'wpcf7_skip_mail', '__return_true' ); return false; } /* affiché comme envoyé, aucun e-mail */
	return $r['bloque'] ? true : $spam;
}, 99, 2 );

/* WPForms */
add_action( 'wpforms_process_before', function ( $entry, $form_data ) {
	list( $em, $nm, $tx ) = mciemb_scan_champs( $entry['fields'] ?? array() );
	foreach ( (array) ( $form_data['fields'] ?? array() ) as $id => $f ) {
		if ( 'name' === ( $f['type'] ?? '' ) && ! empty( $entry['fields'][ $id ] ) ) { $nm[] = is_array( $entry['fields'][ $id ] ) ? implode( ' ', $entry['fields'][ $id ] ) : $entry['fields'][ $id ]; }
	}
	$r = mciemb_verifier( 'formulaires', array( 'emails' => $em, 'noms' => $nm, 'message' => $tx, 'sujet' => 'WPForms' ) );
	if ( $r['bloque'] && function_exists( 'wpforms' ) ) { wpforms()->process->errors[ $form_data['id'] ]['header'] = $r['message']; }
}, 5, 2 );

/* Gravity Forms */
add_filter( 'gform_validation', function ( $res ) {
	list( $em, $nm, $tx ) = mciemb_scan_champs( wp_unslash( $_POST ) ); // phpcs:ignore
	foreach ( (array) ( $res['form']['fields'] ?? array() ) as $f ) {
		if ( is_object( $f ) && 'name' === $f->type ) { $nm[] = trim( rgpost( 'input_' . $f->id . '_3' ) . ' ' . rgpost( 'input_' . $f->id . '_6' ) ); }
	}
	$r = mciemb_verifier( 'formulaires', array( 'emails' => $em, 'noms' => array_filter( $nm ), 'message' => $tx, 'sujet' => 'Gravity Forms' ) );
	if ( ! $r['bloque'] ) { return $res; }
	if ( 'bloquer' !== $r['action'] ) { $GLOBALS['mciemb_gf_spam'] = true; return $res; }
	$res['is_valid'] = false;
	if ( ! empty( $res['form']['fields'][0] ) && is_object( $res['form']['fields'][0] ) ) { $res['form']['fields'][0]->failed_validation = true; $res['form']['fields'][0]->validation_message = $r['message']; }
	return $res;
}, 99 );
add_filter( 'gform_entry_is_spam', function ( $spam ) { return $spam || ! empty( $GLOBALS['mciemb_gf_spam'] ); }, 99 );

/* Ninja Forms */
add_filter( 'ninja_forms_submit_data', function ( $fd ) {
	$vals = array();
	foreach ( (array) ( $fd['fields'] ?? array() ) as $f ) { $vals[ ( $f['key'] ?? ( $f['id'] ?? '' ) ) ] = $f['value'] ?? ''; }
	list( $em, $nm, $tx ) = mciemb_scan_champs( $vals );
	$r = mciemb_verifier( 'formulaires', array( 'emails' => $em, 'noms' => $nm, 'message' => $tx, 'sujet' => 'Ninja Forms' ) );
	if ( $r['bloque'] ) { $fd['errors']['form']['mciemb'] = $r['message']; }
	return $fd;
}, 99 );

/* Formidable Forms */
add_filter( 'frm_validate_entry', function ( $errors, $values ) {
	list( $em, $nm, $tx ) = mciemb_scan_champs( $values['item_meta'] ?? array() );
	$r = mciemb_verifier( 'formulaires', array( 'emails' => $em, 'noms' => $nm, 'message' => $tx, 'sujet' => 'Formidable' ) );
	if ( $r['bloque'] ) { $errors['mciemb'] = $r['message']; }
	return $errors;
}, 99, 2 );

/* Fluent Forms */
add_filter( 'fluentform/validation_errors', function ( $errors, $data ) {
	list( $em, $nm, $tx ) = mciemb_scan_champs( $data );
	$r = mciemb_verifier( 'formulaires', array( 'emails' => $em, 'noms' => $nm, 'message' => $tx, 'sujet' => 'Fluent Forms' ) );
	if ( $r['bloque'] ) { $errors['mciemb'] = array( $r['message'] ); }
	return $errors;
}, 99, 2 );

/* Elementor Pro */
add_action( 'elementor_pro/forms/validation', function ( $record, $ajax ) {
	if ( ! method_exists( $record, 'get' ) ) { return; }
	$vals = array();
	$first = '';
	foreach ( (array) $record->get( 'fields' ) as $id => $f ) { $vals[ $id ] = $f['value'] ?? ''; if ( '' === $first ) { $first = $id; } }
	list( $em, $nm, $tx ) = mciemb_scan_champs( $vals );
	$r = mciemb_verifier( 'formulaires', array( 'emails' => $em, 'noms' => $nm, 'message' => $tx, 'sujet' => 'Elementor' ) );
	if ( $r['bloque'] && $first ) { $ajax->add_error( $first, $r['message'] ); }
}, 99, 2 );

/* ------------------------------------------------------------------ */
/* E-mails envoyés par WordPress (wp_mail)                             */
/* ------------------------------------------------------------------ */
/* Destinataires bloqués retirés (À, Cc, Cci) */
add_filter( 'wp_mail', function ( $a ) {
	if ( ! empty( $GLOBALS['mciemb_en_notif'] ) ) { return $a; }
	unset( $GLOBALS['mciemb_annuler_mail'] );
	$sujet = (string) ( $a['subject'] ?? '' );
	$msg   = is_string( $a['message'] ?? '' ) ? (string) $a['message'] : '';
	$garder = function ( $liste ) use ( $sujet, $msg ) {
		$liste = is_array( $liste ) ? $liste : explode( ',', (string) $liste );
		$out   = array();
		foreach ( $liste as $dest ) {
			$dest = trim( $dest );
			if ( '' === $dest ) { continue; }
			list( $nom, $adr ) = mciemb_parse_adresse( $dest );
			$r = mciemb_verifier( 'mail_destinataire', array( 'email' => $adr, 'nom' => $nom, 'sujet' => $sujet, 'message' => wp_strip_all_tags( mb_substr( $msg, 0, 2000 ) ) ) );
			if ( ! $r['bloque'] ) { $out[] = $dest; }
		}
		return $out;
	};
	$to    = $garder( $a['to'] ?? array() );
	$autres = 0;
	if ( ! empty( $a['headers'] ) ) {
		$h   = is_array( $a['headers'] ) ? $a['headers'] : explode( "\n", str_replace( "\r\n", "\n", (string) $a['headers'] ) );
		$new = array();
		foreach ( $h as $ligne ) {
			if ( preg_match( '/^\s*(cc|bcc)\s*:\s*(.*)$/i', (string) $ligne, $m ) ) {
				$k = $garder( $m[2] );
				$autres += count( $k );
				if ( $k ) { $new[] = $m[1] . ': ' . implode( ', ', $k ); }
				continue;
			}
			$new[] = $ligne;
		}
		$a['headers'] = $new;
	}
	$a['to'] = $to;
	if ( ! $to && ! $autres ) { $GLOBALS['mciemb_annuler_mail'] = true; }
	return $a;
}, 999 );

/* Expéditeur, Reply-To et nom affiché ; e-mail sans destinataire restant */
add_filter( 'pre_wp_mail', function ( $retour, $a ) {
	if ( null !== $retour || ! empty( $GLOBALS['mciemb_en_notif'] ) ) { return $retour; }
	if ( ! empty( $GLOBALS['mciemb_annuler_mail'] ) ) { unset( $GLOBALS['mciemb_annuler_mail'] ); return false; }
	$emails = array();
	$noms   = array();
	$h      = is_array( $a['headers'] ?? '' ) ? $a['headers'] : explode( "\n", str_replace( "\r\n", "\n", (string) ( $a['headers'] ?? '' ) ) );
	foreach ( $h as $ligne ) {
		if ( preg_match( '/^\s*(from|reply-to|sender)\s*:\s*(.*)$/i', (string) $ligne, $m ) ) {
			foreach ( explode( ',', $m[2] ) as $x ) { list( $n, $e ) = mciemb_parse_adresse( $x ); if ( $e ) { $emails[] = $e; } if ( $n ) { $noms[] = $n; } }
		}
	}
	if ( ! $emails ) { $emails[] = (string) apply_filters( 'wp_mail_from', 'wordpress@' . preg_replace( '/^www\./', '', (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) ) ); }
	if ( ! $noms ) { $noms[] = (string) apply_filters( 'wp_mail_from_name', 'WordPress' ); }
	$r = mciemb_verifier( 'mail_expediteur', array( 'emails' => $emails, 'noms' => $noms, 'sujet' => (string) ( $a['subject'] ?? '' ), 'message' => is_string( $a['message'] ?? '' ) ? wp_strip_all_tags( mb_substr( (string) $a['message'], 0, 2000 ) ) : '' ) );
	return $r['bloque'] ? ( 'silencieux' === $r['action'] ) : $retour; /* silencieux : wp_mail renvoie « envoyé » */
}, 999, 2 );

/* ------------------------------------------------------------------ */
/* Tickets et messages dont la description vaut « test »               */
/* ------------------------------------------------------------------ */
/** Noms de champs considérés comme la description d'un ticket ou d'un message */
function mciemb_champs_description() {
	return (array) apply_filters( 'mciemb_champs_description', array( 'description', 'message', 'contenu', 'corps', 'body', 'texte', 'msg', 'details', 'demande', 'ticket_description', 'ticket_message', 'ticket_contenu', 'ticket_content', 'mail_body', 'mail_message', 'mcie_description', 'mcie_message' ) );
}
function mciemb_est_champ_description( $k ) {
	$k = strtolower( (string) $k );
	return in_array( $k, mciemb_champs_description(), true ) || (bool) preg_match( '/(^|[_\-\[])(description|message|contenu|corps|body)\]?$/', $k );
}
/** Champ nom ou prénom du demandeur (pas l'identifiant de connexion) */
function mciemb_est_champ_nom( $k ) {
	$k = strtolower( (string) $k );
	if ( preg_match( '/user_?login|username|identifiant|login|pseudo|nom_?fichier|filename|objet|sujet/', $k ) ) { return false; }
	return (bool) preg_match( '/(^|[_\-\[])(nom|prenom|name|first_?name|last_?name|fname|lname|your-name|full_?name|demandeur)\]?$/', $k );
}

/** Mots qui signalent un ticket ou un message (nom de l'action, clés du formulaire, route REST) */
function mciemb_contexte_ticket_mail( $s ) {
	return (bool) preg_match( '/ticket|assist|mciea|support|mail|contact|message|demande/i', (string) $s );
}

/** Refus « test » : JSON pour l'AJAX, retour sur la page avec la fenêtre sinon */
function mciemb_refus_test( $r ) {
	$msg = (string) $r['message'];
	if ( wp_doing_ajax() || false !== stripos( (string) ( $_SERVER['HTTP_ACCEPT'] ?? '' ), 'application/json' ) ) {
		wp_send_json_error( array( 'message' => $msg, 'mciemb_popup' => true, 'code' => 'mciemb_test' ), 403 );
	}
	$back = wp_get_referer();
	if ( $back ) {
		wp_safe_redirect( add_query_arg( 'mciemb_refus', 'test', remove_query_arg( array( 'mciemb_refus', 'envoye' ), $back ) ) );
		exit;
	}
	wp_die( '<p>' . esc_html( $msg ) . '</p><p><a href="javascript:history.back()">← Retour</a></p>', esc_html__( 'Envoi refusé', 'mcie-mailblock' ), array( 'response' => 403 ) );
}

/** Contrôle côté serveur de tout envoi de ticket ou de message (formulaires, AJAX, admin-post) */
add_action( 'init', function () {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! mciemb_opt( 'actif' ) || ! mciemb_opt( 'test_actif' ) ) { return; }
	$script = (string) ( $_SERVER['SCRIPT_NAME'] ?? '' );
	if ( is_admin() && ! wp_doing_ajax() && false === strpos( $script, 'admin-post.php' ) ) { return; } /* éditeur d'articles, réglages… */
	if ( false !== strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), 'wp-login.php' ) ) { return; }
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	$post = wp_unslash( $_POST );
	if ( ! empty( $post['mcie_contact'] ) || ! empty( $post['mcie_signup'] ) ) { return; } /* déjà contrôlés plus haut */
	$ctx = implode( ' ', array_keys( $post ) ) . ' ' . ( is_scalar( $post['action'] ?? '' ) ? (string) ( $post['action'] ?? '' ) : '' ) . ' ' . ( is_scalar( $_GET['action'] ?? '' ) ? (string) wp_unslash( $_GET['action'] ?? '' ) : '' );
	if ( ! mciemb_contexte_ticket_mail( $ctx ) ) { return; }
	$walk = function ( $data, $prefixe = '' ) use ( &$walk ) {
		foreach ( (array) $data as $k => $v ) {
			$cle = '' === $prefixe ? (string) $k : $prefixe . '[' . $k . ']';
			if ( is_array( $v ) ) { $t = $walk( $v, $cle ); if ( null !== $t ) { return $t; } continue; }
			if ( ( mciemb_est_champ_description( $k ) || mciemb_est_champ_description( $cle ) ) && mciemb_est_test( $v ) ) { return array( 'message' => (string) $v ); }
			if ( mciemb_opt( 'test_noms' ) && mciemb_est_champ_nom( $k ) && mciemb_est_test_nom( $v ) ) { return array( 'nom' => (string) $v ); }
		}
		return null;
	};
	$val = $walk( $post );
	// phpcs:enable
	if ( null === $val ) { return; }
	$canal = preg_match( '/ticket|assist|mciea|support|demande/i', $ctx ) ? 'contact' : 'formulaires';
	$em    = array();
	foreach ( $post as $v ) { if ( is_string( $v ) && is_email( trim( $v ) ) ) { $em[] = trim( $v ); } }
	$r = mciemb_verifier_test( $canal, $val + array( 'emails' => $em, 'sujet' => sanitize_text_field( (string) ( is_scalar( $post['sujet'] ?? '' ) ? ( $post['sujet'] ?? '' ) : '' ) ) ) );
	if ( $r['bloque'] ) { mciemb_refus_test( $r ); }
}, 1 );

/** API REST (tickets ou messages envoyés en JSON) */
add_filter( 'rest_pre_dispatch', function ( $res, $server, $req ) {
	if ( null !== $res || ! mciemb_opt( 'actif' ) || ! mciemb_opt( 'test_actif' ) || ! in_array( $req->get_method(), array( 'POST', 'PUT', 'PATCH' ), true ) ) { return $res; }
	$route = (string) $req->get_route();
	if ( ! mciemb_contexte_ticket_mail( $route ) || 0 === strpos( $route, '/wp/v2/' ) ) { return $res; }
	foreach ( (array) $req->get_params() as $k => $v ) {
		$d = null;
		if ( mciemb_est_champ_description( $k ) && mciemb_est_test( $v ) ) { $d = array( 'message' => (string) $v ); }
		elseif ( mciemb_opt( 'test_noms' ) && mciemb_est_champ_nom( $k ) && mciemb_est_test_nom( $v ) ) { $d = array( 'nom' => (string) $v ); }
		if ( $d ) {
			$r = mciemb_verifier_test( preg_match( '/ticket|assist|support/i', $route ) ? 'contact' : 'formulaires', $d + array( 'url' => rest_url( $route ) ) );
			if ( $r['bloque'] ) { return new WP_Error( 'mciemb_test', $r['message'], array( 'status' => 403, 'mciemb_popup' => true ) ); }
		}
	}
	return $res;
}, 10, 3 );

/** Fenêtre d'avertissement (avant l'envoi, après un refus du serveur, au retour sur la page) */
function mciemb_popup_test() {
	if ( ! mciemb_opt( 'actif' ) || ! mciemb_opt( 'test_actif' ) ) { return; }
	$mots = array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) mciemb_opt( 'test_mots' ) ) ) ) );
	$msg  = (string) mciemb_opt( 'test_message' );
	if ( '' === trim( $msg ) ) { $msg = mciemb_defauts()['test_message']; }
	?>
<style id="mciemb-popup-css">
#mciemb-pop{position:fixed;inset:0;background:rgba(15,23,42,.5);display:none;align-items:center;justify-content:center;z-index:2147483000;padding:16px}
#mciemb-pop.ouvert{display:flex}
#mciemb-pop .mciemb-pop-boite{background:#fff;color:#1d2327;max-width:440px;width:100%;border-radius:12px;padding:26px 24px 22px;box-shadow:0 20px 50px rgba(0,0,0,.3);font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;text-align:center}
#mciemb-pop .mciemb-pop-icone{width:46px;height:46px;margin:0 auto 12px;border-radius:50%;background:#fcf0f1;color:#b32d2e;font:700 26px/46px system-ui,sans-serif}
#mciemb-pop h2{margin:0 0 8px;font-size:18px;color:#b32d2e}
#mciemb-pop p{margin:0 0 20px}
#mciemb-pop button{background:#b32d2e;color:#fff;border:0;border-radius:8px;padding:10px 28px;font-size:15px;cursor:pointer}
#mciemb-pop button:focus{outline:3px solid #f0b8b9;outline-offset:2px}
</style>
<div id="mciemb-pop" role="alertdialog" aria-modal="true" aria-labelledby="mciemb-pop-titre" aria-describedby="mciemb-pop-texte">
	<div class="mciemb-pop-boite">
		<div class="mciemb-pop-icone" aria-hidden="true">!</div>
		<h2 id="mciemb-pop-titre">Envoi refusé</h2>
		<p id="mciemb-pop-texte"></p>
		<button type="button" id="mciemb-pop-ok">OK</button>
	</div>
</div>
<script id="mciemb-popup-js">
(function () {
	var MOTS = <?php echo wp_json_encode( $mots ); ?>, MSG = <?php echo wp_json_encode( $msg ); ?>;
	var CHAMPS = <?php echo wp_json_encode( mciemb_champs_description() ); ?>, NOMS = <?php echo mciemb_opt( 'test_noms' ) ? 'true' : 'false'; ?>;
	var pop = document.getElementById('mciemb-pop'), txt = document.getElementById('mciemb-pop-texte'), ok = document.getElementById('mciemb-pop-ok'), avant = null;
	function ouvrir(m) { txt.textContent = m || MSG; avant = document.activeElement; pop.classList.add('ouvert'); ok.focus(); }
	function fermer() { pop.classList.remove('ouvert'); if (avant && avant.focus) { avant.focus(); } }
	window.mciembPopup = ouvrir;
	ok.addEventListener('click', fermer);
	pop.addEventListener('click', function (e) { if (e.target === pop) { fermer(); } });
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && pop.classList.contains('ouvert')) { fermer(); } });

	function norm(s) {
		s = String(s || '').replace(/[​-‏⁠-⁤﻿­]/g, '').replace(/\s+/g, ' ');
		if (s.normalize) { s = s.normalize('NFD').replace(/[̀-ͯ]/g, ''); }
		return s.toLowerCase().replace(/^[\s!-\/:-@\[-`{-~…«»]+|[\s!-\/:-@\[-`{-~…«»]+$/g, '');
	}
	function estTest(v) { var t = norm(v); if (!t || t.length > 200) { return false; } for (var i = 0; i < MOTS.length; i++) { if (t === norm(MOTS[i])) { return true; } } return false; }
	function estChampNom(n) { n = String(n || '').toLowerCase(); if (/user_?login|username|identifiant|login|pseudo|nom_?fichier|filename|objet|sujet/.test(n)) { return false; } return /(^|[_\-\[])(nom|prenom|name|first_?name|last_?name|fname|lname|your-name|full_?name|demandeur)\]?$/.test(n); }
	function estTestNom(v) { if (estTest(v)) { return true; } var p = String(v || '').split(/[\s\-_.,\/]+/); for (var i = 0; i < p.length; i++) { if (p[i] && estTest(p[i])) { return true; } } return false; }
	function estChamp(n) { n = String(n || '').toLowerCase(); return CHAMPS.indexOf(n) > -1 || /(^|[_\-\[])(description|message|contenu|corps|body)\]?$/.test(n); }
	var CTX = /ticket|assist|mciea|support|mail|contact|message|demande/i;
	function contexte(f) {
		if (f.elements.namedItem && (f.elements.namedItem('mcie_signup') || f.elements.namedItem('user_login'))) { return false; } /* inscription : hors règle */
		var s = [f.getAttribute('action'), f.id, f.className, f.getAttribute('name')].join(' ');
		for (var i = 0; i < f.elements.length; i++) { var el = f.elements[i]; s += ' ' + (el.name || ''); if (el.name === 'action' && el.type === 'hidden') { s += ' ' + el.value; } }
		return CTX.test(s);
	}
	function formTest(f) {
		if (!f || f.tagName !== 'FORM' || !contexte(f)) { return false; }
		for (var i = 0; i < f.elements.length; i++) {
			var el = f.elements[i];
			if (!el.name || !/^(textarea|input)$/i.test(el.tagName) || /^(hidden|checkbox|radio|submit|button|file|password|email)$/i.test(el.type || '')) { continue; }
			if (estChamp(el.name) && estTest(el.value)) { return true; }
			if (NOMS && estChampNom(el.name) && estTestNom(el.value)) { return true; }
		}
		/* éditeurs riches (TinyMCE) */
		if (window.tinymce && tinymce.editors) { for (var j = 0; j < tinymce.editors.length; j++) { var ed = tinymce.editors[j]; if (ed.getElement && f.contains(ed.getElement()) && estChamp(ed.getElement().name || ed.id) && estTest(ed.getContent({ format: 'text' }))) { return true; } } }
		return false;
	}
	/* 1. Avant l'envoi (phase de capture : passe avant les scripts AJAX des extensions) */
	document.addEventListener('submit', function (e) {
		if (formTest(e.target)) { e.preventDefault(); e.stopImmediatePropagation(); ouvrir(); }
	}, true);
	document.addEventListener('click', function (e) {
		var b = e.target && e.target.closest ? e.target.closest('button[type="submit"],input[type="submit"]') : null;
		if (b && b.form && formTest(b.form)) { e.preventDefault(); e.stopImmediatePropagation(); ouvrir(); }
	}, true);
	/* 2. Refus du serveur en AJAX (jQuery et fetch) */
	function lireReponse(d) {
		try { if (typeof d === 'string') { d = JSON.parse(d); } } catch (x) { return; }
		if (!d) { return; }
		var m = (d.data && d.data.mciemb_popup) ? d.data.message : ((d.code === 'mciemb_test') ? d.message : null);
		if (m) { ouvrir(m); }
	}
	if (window.jQuery) { jQuery(document).ajaxComplete(function (ev, xhr) { if (xhr && xhr.status === 403) { lireReponse(xhr.responseJSON || xhr.responseText); } }); }
	if (window.fetch) {
		var f0 = window.fetch;
		window.fetch = function () { return f0.apply(this, arguments).then(function (r) { if (r && r.status === 403) { r.clone().text().then(lireReponse).catch(function () {}); } return r; }); };
	}
	/* 3. Retour sur la page après un envoi classique refusé */
	try {
		var u = new URL(window.location.href);
		if (u.searchParams.get('mciemb_refus') === 'test') {
			u.searchParams.delete('mciemb_refus');
			if (history.replaceState) { history.replaceState(null, '', u.toString()); }
			if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { ouvrir(); }); } else { ouvrir(); }
		}
	} catch (x) {}
})();
</script>
	<?php
}
add_action( 'wp_footer', 'mciemb_popup_test', 99 );
add_action( 'admin_footer', 'mciemb_popup_test', 99 );

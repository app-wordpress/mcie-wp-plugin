<?php
/**
 * MCIE Assistance – partie publique : shortcode [mcie_assistance] et traitement des formulaires.
 *
 * Vues (paramètre ?vue=) :
 *   nouveau   formulaire de demande
 *   suivre    retrouver ses demandes (sans compte) : lien renvoyé par e-mail
 *   mes       demandes du compte connecté
 *   file      file des tickets (techniciens)
 *   ?ticket=ID[&cle=…]   détail et fil d'échanges
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_shortcode( 'mcie_assistance', 'mciea_shortcode' );

/* Bouton « Ouvrir un ticket » : [mcie_ticket_bouton texte="Ouvrir un ticket"] à placer sur n'importe quelle page */
add_shortcode( 'mcie_ticket_bouton', function ( $atts ) {
	$a = shortcode_atts( array( 'texte' => 'Ouvrir un ticket' ), $atts, 'mcie_ticket_bouton' );
	return '<a class="btn primary mciea-open-ticket" href="' . esc_url( mciea_page_url( array( 'vue' => 'nouveau' ) ) ) . '">' . esc_html( $a['texte'] ) . '</a>';
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_register_style( 'mcie-assistance', MCIEA_URL . 'assets/assistance.css', array(), MCIEA_VERSION );
	wp_register_script( 'mcie-assistance', MCIEA_URL . 'assets/assistance.js', array(), MCIEA_VERSION, true );
	if ( is_singular() && has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), 'mcie_assistance' ) ) {
		wp_enqueue_style( 'mcie-assistance' );
		wp_enqueue_script( 'mcie-assistance' );
	}
} );

/* La page d'assistance ne doit pas être mise en cache ni indexée avec une clé de suivi */
add_action( 'template_redirect', function () {
	if ( isset( $_GET['ticket'] ) || isset( $_GET['cle'] ) ) { // phpcs:ignore
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: same-origin', true );
	}
}, 1 );

/* ------------------------------------------------------------------ */
/* Traitement des formulaires (POST → redirection)                     */
/* ------------------------------------------------------------------ */
add_action( 'template_redirect', 'mciea_handle_post', 5 );
function mciea_handle_post() {
	if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || empty( $_POST['mciea_action'] ) ) { return; } // phpcs:ignore
	$action = sanitize_key( wp_unslash( $_POST['mciea_action'] ) );
	if ( ! isset( $_POST['_mciea'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_mciea'] ) ), 'mciea_' . $action ) ) {
		mciea_redirect( array( 'mciea_err' => 'session' ) );
	}
	switch ( $action ) {
		case 'creer':    mciea_do_creer(); break;
		case 'repondre': mciea_do_repondre(); break;
		case 'etat':     mciea_do_etat(); break;
		case 'suivre':   mciea_do_suivre(); break;
		case 'kb_vote':  mciea_do_kb_vote(); break;
		case 'kb_edit':  mciea_do_kb_edit(); break;
		case 'roles':    mciea_do_roles(); break;
		case 'modeles':  mciea_do_modeles_front(); break;
		case 'outils':   mciea_do_outils(); break;
		case 'lot':      mciea_do_lot(); break;
		case 'categories': mciea_do_categories(); break;
		case 'assigner': mciea_do_assigner(); break;
		case 'groupe':   mciea_do_groupe(); break;
	}
	mciea_redirect( array() );
}

function mciea_redirect( $args ) {
	wp_safe_redirect( mciea_page_url( $args ) );
	exit;
}

function mciea_post( $k, $type = 'text' ) {
	if ( ! isset( $_POST[ $k ] ) ) { return ''; } // phpcs:ignore
	$v = wp_unslash( $_POST[ $k ] ); // phpcs:ignore
	if ( is_array( $v ) ) { return ''; }
	switch ( $type ) {
		case 'textarea': return trim( sanitize_textarea_field( $v ) );
		case 'email':    return sanitize_email( $v );
		case 'int':      return (int) $v;
		case 'key':      return sanitize_key( $v );
		default:         return trim( sanitize_text_field( $v ) );
	}
}

/** Limite anti-abus pour les demandes sans compte : 5 par adresse IP et par heure */
function mciea_flood( $quoi ) {
	if ( is_user_logged_in() ) { return false; }
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'mciea_' . $quoi . '_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 5 ) { return true; }
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	return false;
}

function mciea_do_creer() {
	$user  = wp_get_current_user();
	$guest = ! $user->exists();
	if ( $guest && ! mciea_opt( 'invites' ) ) { mciea_redirect( array( 'mciea_err' => 'connexion' ) ); }
	if ( '' !== mciea_post( 'site_web' ) ) { mciea_redirect( array( 'mciea_ok' => 'cree' ) ); } /* champ piège */
	if ( function_exists( 'mciea_can_request' ) && ! mciea_can_request() ) { mciea_redirect( array( 'vue' => 'nouveau', 'mciea_err' => 'demandeur' ) ); }

	$f = array(
		'type'  => mciea_post( 'type', 'key' ),
		'cat'   => mciea_post( 'cat' ),
		'prio'  => mciea_post( 'prio', 'key' ),
		'objet' => mb_substr( mciea_post( 'objet' ), 0, 150 ),
		'texte' => mb_substr( mciea_post( 'texte', 'textarea' ), 0, 8000 ),
		'poste' => mb_substr( mciea_post( 'poste' ), 0, 60 ),
		'nom'   => $guest ? mb_substr( mciea_post( 'nom' ), 0, 80 ) : $user->display_name,
		'email' => $guest ? mciea_post( 'email', 'email' ) : $user->user_email,
	);
	/* Technicien : ticket ouvert pour un autre utilisateur (liste par groupe) */
	$pour = ( ! $guest && mciea_is_tech() ) ? (int) mciea_post( 'pour', 'int' ) : 0;
	$pu   = $pour ? get_userdata( $pour ) : null;
	if ( $pu ) { $f['nom'] = $pu->display_name; $f['email'] = $pu->user_email; $f['pour'] = $pu->ID; }
	if ( ! isset( mciea_types()[ $f['type'] ] ) ) { $f['type'] = 'incident'; }
	if ( ! in_array( $f['cat'], mciea_categories(), true ) ) { $f['cat'] = 'Autre'; }
	$prios = mciea_priorites();
	if ( ! isset( $prios[ $f['prio'] ] ) || ( 'urgente' === $f['prio'] && ! mciea_is_tech() ) ) { $f['prio'] = 'normale'; }

	$err = array();
	if ( mb_strlen( $f['objet'] ) < 5 ) { $err[] = 'objet'; }
	if ( mb_strlen( $f['texte'] ) < 10 ) { $err[] = 'texte'; }
	if ( $guest && '' === $f['nom'] ) { $err[] = 'nom'; }
	if ( ! is_email( $f['email'] ) ) { $err[] = 'email'; }
	if ( $err ) {
		set_transient( 'mciea_form_' . mciea_form_key(), array( 'f' => $f, 'err' => $err ), 10 * MINUTE_IN_SECONDS );
		mciea_redirect( array( 'vue' => 'nouveau', 'mciea_err' => 'champs' ) );
	}
	if ( mciea_flood( 'creer' ) ) { mciea_redirect( array( 'vue' => 'nouveau', 'mciea_err' => 'flood' ) ); }

	$cle = wp_generate_password( 24, false, false );
	$id  = wp_insert_post( array(
		'post_type'    => MCIEA_CPT,
		'post_status'  => 'private',
		'post_title'   => $f['objet'],
		'post_content' => $f['texte'],
		'post_author'  => $guest ? 0 : ( $pu ? $pu->ID : $user->ID ),
		'meta_input'   => array(
			'_mciea_num'    => mciea_next_num(),
			'_mciea_type'   => $f['type'],
			'_mciea_cat'    => $f['cat'],
			'_mciea_prio'   => $f['prio'],
			'_mciea_statut' => 'nouveau',
			'_mciea_nom'    => $f['nom'],
			'_mciea_email'  => $f['email'],
			'_mciea_poste'  => $f['poste'],
			'_mciea_cle'    => $cle,
			'_mciea_maj'    => time(),
		),
	), true );
	if ( is_wp_error( $id ) || ! $id ) { mciea_redirect( array( 'vue' => 'nouveau', 'mciea_err' => 'technique' ) ); }
	if ( function_exists( 'mciea_pj_enregistrer' ) ) { mciea_pj_enregistrer( $id, 'mciea_pj', false, $guest ? 0 : $user->ID ); }
	do_action( 'mciea_ticket_cree', $id );
	$args = array( 'ticket' => $id, 'mciea_ok' => 'cree' );
	if ( $guest ) { $args['cle'] = $cle; }
	mciea_redirect( $args );
}

function mciea_do_repondre() {
	$id  = mciea_post( 'ticket', 'int' );
	$cle = mciea_post( 'cle' );
	if ( ! mciea_can_view( $id, $cle ) ) { mciea_redirect( array( 'mciea_err' => 'acces' ) ); }
	$t     = mciea_ticket( $id );
	$tech  = mciea_is_tech();
	$texte = mb_substr( mciea_post( 'texte', 'textarea' ), 0, 8000 );
	$back  = array( 'ticket' => $id );
	if ( ! is_user_logged_in() ) { $back['cle'] = $cle; }

	if ( ! $tech && 'clos' === $t['statut'] ) { mciea_redirect( $back + array( 'mciea_err' => 'clos' ) ); }
	if ( ! $tech ) { $GLOBALS['mciea_par_demandeur'] = true; }

	if ( $tech ) {
		/* Prise en charge, priorité, assignation, statut */
		$uid  = get_current_user_id();
		$prio = mciea_post( 'prio', 'key' );
		if ( isset( mciea_priorites()[ $prio ] ) && $prio !== $t['prio'] ) {
			update_post_meta( $id, '_mciea_prio', $prio );
			mciea_add_message( $id, 'Priorité : ' . mciea_label( mciea_priorites(), $t['prio'] ) . ' → ' . mciea_priorites()[ $prio ], 'systeme' );
		}
		$niv = mciea_post( 'niveau', 'key' );
		if ( in_array( $niv, array( '1', '2', '3' ), true ) && $niv !== $t['niveau'] ) {
			update_post_meta( $id, '_mciea_niveau', $niv );
			mciea_add_message( $id, ( $t['niveau'] && $niv > $t['niveau'] ? 'Escaladé au niveau ' : 'Niveau de support : ' ) . $niv, 'systeme', false, $uid );
		}
		$grp = isset( $_POST['groupe'] ) ? sanitize_text_field( wp_unslash( $_POST['groupe'] ) ) : ''; // phpcs:ignore
		if ( '' !== $grp && function_exists( 'mciea_groupes' ) && isset( mciea_groupes()[ $grp ] ) && $grp !== (string) get_post_meta( $id, '_mciea_groupe', true ) ) {
			mciea_affecter_groupe( $id, $grp, $uid, true );
		}
		$new_tech = isset( $_POST['tech'] ) ? mciea_post( 'tech', 'int' ) : $t['tech']; // phpcs:ignore
		if ( $new_tech !== $t['tech'] && ( 0 === $new_tech || mciea_is_tech( $new_tech ) || ( function_exists( 'mciea_assignable' ) && mciea_assignable( $new_tech ) ) ) ) {
			update_post_meta( $id, '_mciea_tech', $new_tech );
			$u = $new_tech ? get_userdata( $new_tech ) : null;
			mciea_add_message( $id, $u ? 'Assigné à ' . $u->display_name : 'Ticket désassigné', 'systeme' );
			if ( $new_tech ) { do_action( 'mciea_assigne', $id, $new_tech, $uid ); }
		}
	}

	if ( '' !== $texte ) {
		$interne = $tech && '1' === mciea_post( 'interne' );
		mciea_add_message( $id, $texte, $tech ? 'technicien' : 'demandeur', $interne, get_current_user_id(), $tech ? '' : $t['nom'] );
		do_action( 'mciea_message_ajoute', $id, $tech ? 'technicien' : 'demandeur', $texte, $interne );
		/* Le demandeur répond : la demande repart chez le technicien */
		if ( ! $tech && in_array( $t['statut'], array( 'attente', 'resolu' ), true ) ) {
			mciea_set_statut( $id, 'en_cours', get_current_user_id() );
		}
	}

	if ( function_exists( 'mciea_pj_enregistrer' ) ) {
		list( $pj_ok ) = mciea_pj_enregistrer( $id, 'mciea_pj', $tech && '1' === mciea_post( 'interne' ) );
		if ( $pj_ok && ! $tech && in_array( $t['statut'], array( 'attente', 'resolu' ), true ) && '' === $texte ) { mciea_set_statut( $id, 'en_cours', get_current_user_id() ); }
	}

	if ( $tech ) {
		$statut = mciea_post( 'statut', 'key' );
		if ( '' !== $statut ) {
			if ( 'nouveau' !== $statut && ! (int) mciea_get( $id, 'tech' ) ) {
				update_post_meta( $id, '_mciea_tech', get_current_user_id() );
				mciea_add_message( $id, 'Assigné à ' . wp_get_current_user()->display_name, 'systeme' );
			}
			mciea_set_statut( $id, $statut, get_current_user_id() );
		}
	}
	mciea_redirect( $back + array( 'mciea_ok' => 'enregistre' ) );
}

/** Boutons rapides : prendre en charge (technicien), résolu / rouvrir (demandeur) */
function mciea_do_etat() {
	$id  = mciea_post( 'ticket', 'int' );
	$cle = mciea_post( 'cle' );
	if ( ! mciea_can_view( $id, $cle ) ) { mciea_redirect( array( 'mciea_err' => 'acces' ) ); }
	$t    = mciea_ticket( $id );
	$quoi = mciea_post( 'quoi', 'key' );
	$uid  = get_current_user_id();
	$back = array( 'ticket' => $id );
	if ( ! is_user_logged_in() ) { $back['cle'] = $cle; }
	if ( ! mciea_is_tech() ) { $GLOBALS['mciea_par_demandeur'] = true; }
	if ( 'prendre' === $quoi && mciea_is_tech() ) {
		if ( $t['tech'] !== $uid ) {
			update_post_meta( $id, '_mciea_tech', $uid );
			mciea_add_message( $id, 'Pris en charge par ' . wp_get_current_user()->display_name, 'systeme' );
		}
		if ( 'nouveau' === $t['statut'] ) { mciea_set_statut( $id, 'en_cours', $uid ); }
	} elseif ( 'resolu' === $quoi && ! in_array( $t['statut'], array( 'resolu', 'clos' ), true ) ) {
		mciea_set_statut( $id, 'resolu', $uid );
		if ( ! mciea_is_tech() ) { mciea_add_message( $id, 'Le demandeur indique que le problème est résolu.', 'systeme' ); }
	} elseif ( 'rouvrir' === $quoi && 'resolu' === $t['statut'] ) {
		mciea_set_statut( $id, 'en_cours', $uid );
		if ( ! mciea_is_tech() ) {
			mciea_add_message( $id, 'Le demandeur a rouvert la demande.', 'systeme' );
			do_action( 'mciea_message_ajoute', $id, 'demandeur', 'Le demandeur a rouvert la demande : le problème persiste.', false );
		}
	} elseif ( 'clore' === $quoi && mciea_is_tech() ) {
		mciea_set_statut( $id, 'clos', $uid );
	}
	if ( 'admin' === mciea_post( 'retour', 'key' ) && mciea_is_tech() ) { $back = array( 'vue' => 'admin' ); }
	mciea_redirect( $back + array( 'mciea_ok' => 'enregistre' ) );
}

/** Sans compte : renvoie par e-mail les liens des demandes liées à l'adresse (réponse identique dans tous les cas) */
function mciea_do_suivre() {
	$email = mciea_post( 'email', 'email' );
	if ( is_email( $email ) && ! mciea_flood( 'suivre' ) ) {
		$q = new WP_Query( array(
			'post_type'      => MCIEA_CPT,
			'post_status'    => 'private',
			'posts_per_page' => 20,
			'meta_query'     => array( array( 'key' => '_mciea_email', 'value' => $email ) ), // phpcs:ignore
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
		if ( $q->posts ) {
			$lignes = '';
			foreach ( $q->posts as $p ) {
				$t       = mciea_ticket( $p );
				$lignes .= '- ' . $t['num'] . ' · ' . $t['objet'] . ' (' . mciea_label( mciea_statuts(), $t['statut'] ) . ")\n  " . mciea_lien_demandeur( $t ) . "\n";
			}
			mciea_send( $email, 'Vos demandes d\'assistance', "Bonjour,\n\nVoici les liens de suivi de vos demandes :\n\n" . $lignes . "\nCes liens sont personnels : ne les transférez pas.\n" );
		}
	}
	mciea_redirect( array( 'vue' => 'suivre', 'mciea_ok' => 'suivre' ) );
}

/** Clé de l'utilisateur pour conserver un formulaire incomplet */
function mciea_form_key() {
	if ( is_user_logged_in() ) { return 'u' . get_current_user_id(); }
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	return md5( $ip . $ua );
}

/* ------------------------------------------------------------------ */
/* Affichage                                                           */
/* ------------------------------------------------------------------ */
function mciea_shortcode() {
	wp_enqueue_style( 'mcie-assistance' );
	wp_enqueue_script( 'mcie-assistance' );
	$vue    = isset( $_GET['vue'] ) ? sanitize_key( wp_unslash( $_GET['vue'] ) ) : ''; // phpcs:ignore
	$ticket = isset( $_GET['ticket'] ) ? absint( $_GET['ticket'] ) : 0; // phpcs:ignore
	$cle    = isset( $_GET['cle'] ) ? sanitize_text_field( wp_unslash( $_GET['cle'] ) ) : ''; // phpcs:ignore
	$tech   = mciea_is_tech();
	$logged = is_user_logged_in();

	if ( '' === $vue && ! $ticket ) { $vue = $tech ? 'file' : ( $logged ? 'mes' : 'nouveau' ); }

	ob_start();
	echo '<div class="mciea">';
	mciea_notice();
	mciea_tabs( $ticket ? 'ticket' : $vue, $tech, $logged );
	if ( $ticket ) {
		if ( mciea_can_view( $ticket, $cle ) ) {
			mciea_view_ticket( $ticket, $cle );
		} else {
			echo '<div class="mciea-box mciea-empty"><p><b>Ce ticket n\'est pas accessible.</b></p><p>Connectez-vous avec le compte qui a ouvert la demande, ou utilisez le lien reçu par e-mail.</p>';
			if ( ! $logged ) { echo '<p><a class="btn" href="' . esc_url( wp_login_url( mciea_page_url( array( 'ticket' => $ticket ) ) ) ) . '">Se connecter</a></p>'; }
			echo '</div>';
		}
	} elseif ( 'kb' === $vue ) {
		mciea_view_kb();
	} elseif ( 'outils' === $vue ) {
		mciea_view_outils();
	} elseif ( 'admin' === $vue ) {
		mciea_view_admin();
	} elseif ( 'file' === $vue && $tech ) {
		mciea_view_file();
	} elseif ( 'categories' === $vue && $tech ) {
		mciea_view_categories();
	} elseif ( 'mes' === $vue && $logged ) {
		mciea_view_mes();
	} elseif ( 'suivre' === $vue && ! $logged ) {
		mciea_view_suivre();
	} else {
		mciea_view_nouveau();
	}
	echo '</div>';
	return ob_get_clean();
}

function mciea_notice() {
	$ok  = isset( $_GET['mciea_ok'] ) ? sanitize_key( wp_unslash( $_GET['mciea_ok'] ) ) : ''; // phpcs:ignore
	$err = isset( $_GET['mciea_err'] ) ? sanitize_key( wp_unslash( $_GET['mciea_err'] ) ) : ''; // phpcs:ignore
	$oks = array(
		'cree'       => 'Votre demande est enregistrée. Un e-mail de confirmation vous a été envoyé avec le lien de suivi.',
		'enregistre' => 'Modifications enregistrées.',
		'suivre'     => 'Si des demandes sont liées à cette adresse, vous allez recevoir leurs liens de suivi par e-mail.',
		'kb'         => 'Fiche de la base de connaissances enregistrée.',
		'roles'      => 'Rôles enregistrés et reliés aux groupes du Synology.',
		'modeles'    => 'Tickets résolus ajoutés à la file et à la base de connaissances.',
	);
	$errs = array(
		'session'   => 'La session a expiré. Rechargez la page puis recommencez.',
		'champs'    => 'Certains champs sont incomplets : vérifiez le formulaire.',
		'flood'     => 'Trop de demandes envoyées depuis cette connexion. Réessayez dans une heure.',
		'technique' => 'La demande n\'a pas pu être enregistrée. Réessayez ou contactez le support.',
		'acces'     => 'Vous n\'avez pas accès à ce ticket.',
		'connexion' => 'Connectez-vous pour ouvrir une demande.',
		'clos'      => 'Cette demande est close : ouvrez une nouvelle demande si besoin.',
		'demandeur' => 'L\'ouverture de tickets est réservée aux comptes « Demandeur assistance ». Contactez le support.',
	);
	if ( isset( $oks[ $ok ] ) ) { echo '<div class="mciea-notice is-ok" role="status">' . esc_html( $oks[ $ok ] ) . '</div>'; }
	if ( isset( $errs[ $err ] ) ) { echo '<div class="mciea-notice is-err" role="alert">' . esc_html( $errs[ $err ] ) . '</div>'; }
	if ( function_exists( 'mciea_assigner_message' ) ) { mciea_assigner_message(); }
}

function mciea_tabs( $cur, $tech, $logged ) {
	$tabs = array();
	if ( $tech ) { $tabs['admin'] = 'Administration'; $tabs['file'] = 'File des tickets'; $tabs['categories'] = 'Catégories'; }
	if ( function_exists( 'mciea_kb_can_read' ) && mciea_kb_can_read() ) { $tabs['kb'] = 'Base de connaissances'; }
	if ( function_exists( 'mciea_can_manage' ) && mciea_can_manage() ) { $tabs['outils'] = 'Outils d\'administration'; }
	if ( $logged ) { $tabs['mes'] = 'Mes demandes'; }
	$tabs['nouveau'] = 'Créer un ticket';
	if ( ! $logged ) { $tabs['suivre'] = 'Suivre une demande'; }
	echo '<nav class="mciea-tabs" aria-label="Assistance">';
	foreach ( $tabs as $k => $l ) {
		$cls = trim( ( 'nouveau' === $k ? 'mciea-cta ' : '' ) . ( $cur === $k ? 'is-current' : '' ) );
		printf( '<a href="%s"%s%s>%s</a>', esc_url( mciea_page_url( array( 'vue' => $k ) ) ), $cls ? ' class="' . esc_attr( $cls ) . '"' : '', $cur === $k ? ' aria-current="page"' : '', esc_html( $l ) );
	}
	if ( ! $logged ) {
		echo '<a class="mciea-login" href="' . esc_url( wp_login_url( mciea_page_url() ) ) . '">Se connecter</a>';
	}
	echo '</nav>';
}

function mciea_badge( $statut ) {
	return '<span class="mciea-badge s-' . esc_attr( $statut ) . '">' . esc_html( mciea_label( mciea_statuts(), $statut ) ) . '</span>';
}

function mciea_prio_badge( $prio ) {
	return '<span class="mciea-prio p-' . esc_attr( $prio ) . '">' . esc_html( mciea_label( mciea_priorites(), $prio ) ) . '</span>';
}

function mciea_nonce( $action ) {
	echo '<input type="hidden" name="mciea_action" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( 'mciea_' . $action, '_mciea', false );
}

/* ---------- Formulaire de demande ---------- */
function mciea_view_nouveau() {
	$logged = is_user_logged_in();
	if ( ! $logged && ! mciea_opt( 'invites' ) ) {
		echo '<div class="mciea-box mciea-empty"><p><b>Connectez-vous pour ouvrir une demande d\'assistance.</b></p><p><a class="btn primary" href="' . esc_url( wp_login_url( mciea_page_url( array( 'vue' => 'nouveau' ) ) ) ) . '">Se connecter</a></p></div>';
		return;
	}
	if ( function_exists( 'mciea_can_request' ) && ! mciea_can_request() ) {
		echo '<div class="mciea-box mciea-empty"><p><b>L\'ouverture de tickets est réservée aux comptes « Demandeur assistance ».</b></p><p>Demandez ce rôle au support ou à l\'administrateur.</p></div>';
		return;
	}
	$saved = get_transient( 'mciea_form_' . mciea_form_key() );
	delete_transient( 'mciea_form_' . mciea_form_key() );
	$f   = is_array( $saved ) ? $saved['f'] : array( 'type' => 'incident', 'cat' => '', 'prio' => 'normale', 'objet' => '', 'texte' => '', 'poste' => '', 'nom' => '', 'email' => '' );
	$err = is_array( $saved ) ? (array) $saved['err'] : array();
	$e   = function ( $k ) use ( $err ) { return in_array( $k, $err, true ) ? ' aria-invalid="true"' : ''; };
	?>
	<form class="mciea-box mciea-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( mciea_page_url() ); ?>">
		<?php mciea_nonce( 'creer' ); ?>
		<h2>Nouvelle demande d'assistance</h2>
		<p class="mciea-muted">Décrivez votre problème ou votre besoin : un technicien vous répond par e-mail et sur cette page.</p>
		<?php if ( mciea_is_tech() && function_exists( 'mciea_demandeur_select' ) ) { echo mciea_demandeur_select( (int) ( $f['pour'] ?? 0 ) ); } // phpcs:ignore ?>
		<fieldset class="mciea-types">
			<legend>Type</legend>
			<?php foreach ( mciea_types() as $k => $l ) : ?>
			<label class="mciea-choice"><input type="radio" name="type" value="<?php echo esc_attr( $k ); ?>" <?php checked( $f['type'], $k ); ?>> <span><?php echo esc_html( $l ); ?></span></label>
			<?php endforeach; ?>
		</fieldset>
		<div class="mciea-row">
			<label>Catégorie
				<select name="cat" required>
					<?php foreach ( mciea_categories() as $c ) : ?><option <?php selected( $f['cat'], $c ); ?>><?php echo esc_html( $c ); ?></option><?php endforeach; ?>
				</select>
			</label>
			<label>Priorité
				<select name="prio">
					<?php foreach ( mciea_priorites() as $k => $l ) : if ( 'urgente' === $k && ! mciea_is_tech() ) { continue; } ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['prio'], $k ); ?>><?php echo esc_html( $l ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>Poste ou salle <span class="mciea-muted">(facultatif)</span>
				<input type="text" name="poste" maxlength="60" value="<?php echo esc_attr( $f['poste'] ); ?>" placeholder="ex. PC-SIO1-12, salle B204">
			</label>
		</div>
		<?php if ( ! $logged ) : ?>
		<div class="mciea-row">
			<label>Nom et prénom
				<input type="text" name="nom" maxlength="80" required value="<?php echo esc_attr( $f['nom'] ); ?>"<?php echo $e( 'nom' ); // phpcs:ignore ?> autocomplete="name">
			</label>
			<label>E-mail
				<input type="email" name="email" required value="<?php echo esc_attr( $f['email'] ); ?>"<?php echo $e( 'email' ); // phpcs:ignore ?> autocomplete="email">
			</label>
		</div>
		<?php endif; ?>
		<label>Objet
			<input type="text" name="objet" maxlength="150" required minlength="5" value="<?php echo esc_attr( $f['objet'] ); ?>"<?php echo $e( 'objet' ); // phpcs:ignore ?> placeholder="ex. Impossible d'imprimer depuis le poste de la salle B204"<?php echo function_exists( 'mciea_kb_can_read' ) && mciea_kb_can_read() ? ' data-kb-suggest="' . esc_url( admin_url( 'admin-ajax.php?action=mciea_kb' ) ) . '" aria-describedby="mciea-kb-sugg"' : ''; ?>>
		</label>
		<div class="mciea-kb-sugg" id="mciea-kb-sugg" aria-live="polite" hidden></div>
		<label>Description
			<textarea name="texte" rows="7" required minlength="10" maxlength="8000"<?php echo $e( 'texte' ); // phpcs:ignore ?> placeholder="Que se passe-t-il ? Depuis quand ? Message d'erreur affiché ? Ce que vous avez déjà essayé ?"><?php echo esc_textarea( $f['texte'] ); ?></textarea>
		</label>
		<?php echo function_exists( 'mciea_pj_champ' ) ? mciea_pj_champ() : ''; // phpcs:ignore ?>
		<p class="mciea-hp" aria-hidden="true"><label>Site web <input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></p>
		<p class="mciea-muted mciea-small">Ne saisissez jamais de mot de passe dans une demande : un technicien ne vous le demandera pas.</p>
		<div class="mciea-actions"><button type="submit" class="btn primary">Envoyer la demande</button></div>
	</form>
	<?php
}

/* ---------- Suivre une demande (sans compte) ---------- */
function mciea_view_suivre() {
	?>
	<form class="mciea-box mciea-form" method="post" action="<?php echo esc_url( mciea_page_url() ); ?>">
		<?php mciea_nonce( 'suivre' ); ?>
		<h2>Suivre une demande</h2>
		<p class="mciea-muted">Indiquez l'adresse e-mail utilisée lors de la demande : vous recevrez les liens de suivi de vos demandes.</p>
		<label>E-mail <input type="email" name="email" required autocomplete="email"></label>
		<div class="mciea-actions"><button type="submit" class="btn primary">Recevoir mes liens</button></div>
	</form>
	<?php
}

/* ---------- Listes ---------- */
function mciea_table( $q, $tech ) {
	if ( ! $q->have_posts() ) {
		echo '<div class="mciea-box mciea-empty">Aucun ticket.</div>';
		return;
	}
	echo '<div class="mciea-table-wrap"><table class="mciea-table"><thead><tr>' . ( $tech ? '<th class="mciea-cb"><span class="screen-reader-text">Sélection</span></th>' : '' ) . '<th>Numéro</th><th>Objet</th>'
		. ( $tech ? '<th>Demandeur</th>' : '' ) . '<th>Priorité</th><th>Statut</th>' . ( $tech ? '<th>Technicien · groupe</th>' : '' ) . '<th>Activité</th></tr></thead><tbody>';
	foreach ( $q->posts as $p ) {
		$t   = mciea_ticket( $p );
		$url = mciea_page_url( array( 'ticket' => $t['id'] ) );
		$u   = $t['tech'] ? get_userdata( $t['tech'] ) : null;
		$grp = (string) mciea_get( $t['id'], 'groupe' );
		echo '<tr class="s-' . esc_attr( $t['statut'] ) . '">'
			. ( $tech ? '<td class="mciea-cb"><input type="checkbox" class="mciea-lot-cb" name="tickets[]" value="' . (int) $t['id'] . '" form="mciea-lot-form" aria-label="' . esc_attr( 'Sélectionner ' . $t['num'] ) . '"></td>' : '' )
			. '<td class="mciea-num"><a href="' . esc_url( $url ) . '">' . esc_html( $t['num'] ) . '</a>' . ( $tech && $t['niveau'] ? ' <span class="mciea-lv lv-' . esc_attr( $t['niveau'] ) . '" title="Niveau de support">N' . esc_html( $t['niveau'] ) . '</span>' : '' ) . '</td>'
			. '<td><a href="' . esc_url( $url ) . '">' . esc_html( $t['objet'] ) . '</a><span class="mciea-sub">' . esc_html( mciea_type_court( $t['type'] ) . ' · ' . $t['cat'] ) . '</span></td>'
			. ( $tech ? '<td>' . esc_html( $t['nom'] ) . ( $t['poste'] ? '<span class="mciea-sub">' . esc_html( $t['poste'] ) . '</span>' : '' ) . '</td>' : '' )
			. '<td>' . mciea_prio_badge( $t['prio'] ) . '</td>' // phpcs:ignore
			. '<td>' . mciea_badge( $t['statut'] ) . '</td>' // phpcs:ignore
			. ( $tech ? '<td>' . ( $u ? esc_html( $u->display_name ) : ( $t['tech_nom'] ? esc_html( $t['tech_nom'] ) : '<span class="mciea-muted">—</span>' ) ) . ( $grp && function_exists( 'mciea_groupe_label' ) ? '<span class="mciea-sub mciea-grp">' . esc_html( mciea_groupe_label( $grp ) ) . '</span>' : '' ) . '</td>' : '' )
			. '<td class="mciea-muted">' . esc_html( mciea_depuis( $t['maj'] ? $t['maj'] : strtotime( $t['date'] ) ) ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}

function mciea_view_mes() {
	$q = new WP_Query( array(
		'post_type'      => MCIEA_CPT,
		'post_status'    => 'private',
		'author'         => get_current_user_id(),
		'posts_per_page' => 50,
		'orderby'        => 'date',
		'order'          => 'DESC',
	) );
	echo '<div class="mciea-head"><h2>Mes demandes</h2><a class="btn primary" href="' . esc_url( mciea_page_url( array( 'vue' => 'nouveau' ) ) ) . '">Créer un ticket</a></div>';
	mciea_table( $q, false );
	if ( function_exists( 'mciea_view_assignes_moi' ) ) { mciea_view_assignes_moi(); }
}

function mciea_view_file() {
	$f_statut = isset( $_GET['statut'] ) ? sanitize_key( wp_unslash( $_GET['statut'] ) ) : 'ouverts'; // phpcs:ignore
	$f_tech   = isset( $_GET['tech'] ) ? sanitize_key( wp_unslash( $_GET['tech'] ) ) : ''; // phpcs:ignore
	$f_s      = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore
	$f_prio   = isset( $_GET['prio'] ) ? sanitize_key( wp_unslash( $_GET['prio'] ) ) : ''; // phpcs:ignore
	$f_grp    = isset( $_GET['groupe'] ) ? sanitize_text_field( wp_unslash( $_GET['groupe'] ) ) : ''; // phpcs:ignore
	$f_cat    = isset( $_GET['tcat'] ) ? sanitize_text_field( wp_unslash( $_GET['tcat'] ) ) : ( isset( $_GET['cat'] ) ? sanitize_text_field( wp_unslash( $_GET['cat'] ) ) : '' ); // phpcs:ignore « cat » est réservé par WordPress
	$uid      = get_current_user_id();

	$counts = mciea_compter();
	$mine   = mciea_compter( array( 'meta_query' => array( array( 'key' => '_mciea_tech', 'value' => $uid ) ) ) ); // phpcs:ignore
	echo '<div class="mciea-stats">';
	foreach ( array( 'nouveau', 'en_cours', 'attente', 'resolu', 'clos' ) as $s ) {
		printf( '<a class="mciea-stat s-%1$s" href="%2$s"><b>%3$d</b><span>%4$s</span></a>', esc_attr( $s ), esc_url( mciea_page_url( array( 'vue' => 'file', 'statut' => $s ) ) ), (int) $counts[ $s ], esc_html( mciea_label( mciea_statuts(), $s ) ) );
	}
	printf( '<a class="mciea-stat is-mine" href="%1$s"><b>%2$d</b><span>Assignés à moi (ouverts)</span></a>', esc_url( mciea_page_url( array( 'vue' => 'file', 'tech' => 'moi' ) ) ), (int) ( $mine['nouveau'] + $mine['en_cours'] + $mine['attente'] ) );
	if ( function_exists( 'mciea_mes_groupes' ) && mciea_mes_groupes() ) {
		$mg = mciea_compter( array( 'meta_query' => array( array( 'key' => '_mciea_groupe', 'value' => mciea_mes_groupes(), 'compare' => 'IN' ) ) ) ); // phpcs:ignore
		printf( '<a class="mciea-stat is-mine" href="%1$s"><b>%2$d</b><span>Mes groupes (ouverts)</span></a>', esc_url( mciea_page_url( array( 'vue' => 'file', 'groupe' => 'mes' ) ) ), (int) ( $mg['nouveau'] + $mg['en_cours'] + $mg['attente'] ) );
	}
	echo '</div>';

	$meta = array();
	if ( 'ouverts' === $f_statut ) {
		$meta[] = array( 'key' => '_mciea_statut', 'value' => array( 'nouveau', 'en_cours', 'attente' ), 'compare' => 'IN' );
	} elseif ( 'termines' === $f_statut ) {
		$meta[] = array( 'key' => '_mciea_statut', 'value' => array( 'resolu', 'clos' ), 'compare' => 'IN' );
	} elseif ( isset( mciea_statuts()[ $f_statut ] ) ) {
		$meta[] = array( 'key' => '_mciea_statut', 'value' => $f_statut );
	}
	if ( 'moi' === $f_tech ) {
		$meta[] = array( 'key' => '_mciea_tech', 'value' => $uid );
	} elseif ( 'aucun' === $f_tech ) {
		$meta[] = array( 'relation' => 'OR', array( 'key' => '_mciea_tech', 'compare' => 'NOT EXISTS' ), array( 'key' => '_mciea_tech', 'value' => '0' ) );
	} elseif ( ctype_digit( $f_tech ) && (int) $f_tech > 0 ) {
		$meta[] = array( 'key' => '_mciea_tech', 'value' => (int) $f_tech );
	}
	if ( 'mes' === $f_grp && function_exists( 'mciea_mes_groupes' ) ) {
		$meta[] = array( 'key' => '_mciea_groupe', 'value' => mciea_mes_groupes() ?: array( '-' ), 'compare' => 'IN' );
	} elseif ( '' !== $f_grp && function_exists( 'mciea_groupes' ) && isset( mciea_groupes()[ $f_grp ] ) ) {
		$meta[] = array( 'key' => '_mciea_groupe', 'value' => $f_grp );
	}
	if ( '' !== $f_cat ) {
		$meta[] = 'Autre' === $f_cat
			? array( 'relation' => 'OR', array( 'key' => '_mciea_cat', 'value' => 'Autre' ), array( 'key' => '_mciea_cat', 'compare' => 'NOT EXISTS' ), array( 'key' => '_mciea_cat', 'value' => '' ) )
			: array( 'key' => '_mciea_cat', 'value' => $f_cat );
	}
	if ( 'hp' === $f_prio ) {
		$meta[] = array( 'key' => '_mciea_prio', 'value' => array( 'haute', 'urgente' ), 'compare' => 'IN' );
	} elseif ( isset( mciea_priorites()[ $f_prio ] ) ) {
		$meta[] = array( 'key' => '_mciea_prio', 'value' => $f_prio );
	}
	$args = array(
		'post_type'      => MCIEA_CPT,
		'post_status'    => 'private',
		'posts_per_page' => 100,
		'meta_query'     => $meta, // phpcs:ignore
		'orderby'        => array( 'date' => 'DESC' ),
	);
	if ( '' !== $f_s ) {
		if ( preg_match( '/^[A-Za-z]+-\d{4}-\d+$/', $f_s ) ) {
			$args['meta_query'][] = array( 'key' => '_mciea_num', 'value' => strtoupper( $f_s ) );
		} else {
			$args['s'] = $f_s;
		}
	}
	$q = new WP_Query( $args );
	?>
	<form class="mciea-filters" method="get" action="<?php echo esc_url( mciea_page_url() ); ?>">
		<?php
		$pid = (int) mciea_opt( 'page_id' );
		if ( $pid && ! get_option( 'permalink_structure' ) ) { echo '<input type="hidden" name="page_id" value="' . (int) $pid . '">'; }
		?>
		<input type="hidden" name="vue" value="file">
		<?php if ( '' !== $f_prio ) : ?><input type="hidden" name="prio" value="<?php echo esc_attr( $f_prio ); ?>"><?php endif; ?>
		<label><span class="screen-reader-text">Statut</span>
			<select name="statut">
				<option value="ouverts" <?php selected( $f_statut, 'ouverts' ); ?>>Ouverts (nouveau, en cours, en attente)</option>
				<option value="termines" <?php selected( $f_statut, 'termines' ); ?>>Terminés (résolus et clos)</option>
				<option value="tous" <?php selected( $f_statut, 'tous' ); ?>>Tous les statuts</option>
				<?php foreach ( mciea_statuts() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f_statut, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
			</select>
		</label>
		<label><span class="screen-reader-text">Technicien</span>
			<select name="tech">
				<option value="" <?php selected( $f_tech, '' ); ?>>Tous les techniciens</option>
				<option value="moi" <?php selected( $f_tech, 'moi' ); ?>>Assignés à moi</option>
				<option value="aucun" <?php selected( $f_tech, 'aucun' ); ?>>Non assignés</option>
				<?php foreach ( mciea_techniciens() as $tu ) : ?><option value="<?php echo (int) $tu->ID; ?>" <?php selected( $f_tech, (string) $tu->ID ); ?>><?php echo esc_html( $tu->display_name ); ?></option><?php endforeach; ?>
			</select>
		</label>
		<label><span class="screen-reader-text">Catégorie</span>
			<select name="tcat">
				<option value="" <?php selected( $f_cat, '' ); ?>>Toutes les catégories</option>
				<?php foreach ( mciea_categories() as $c ) : ?><option value="<?php echo esc_attr( $c ); ?>" <?php selected( $f_cat, $c ); ?>><?php echo esc_html( $c ); ?></option><?php endforeach; ?>
			</select>
		</label>
		<?php if ( function_exists( 'mciea_groupes' ) ) : ?>
		<label><span class="screen-reader-text">Groupe</span>
			<select name="groupe">
				<option value="" <?php selected( $f_grp, '' ); ?>>Tous les groupes</option>
				<option value="mes" <?php selected( $f_grp, 'mes' ); ?>>Mes groupes</option>
				<?php foreach ( mciea_groupes() as $cn => $gl ) : ?><option value="<?php echo esc_attr( $cn ); ?>" <?php selected( $f_grp, $cn ); ?>><?php echo esc_html( $gl ); ?></option><?php endforeach; ?>
			</select>
		</label>
		<?php endif; ?>
		<label class="mciea-grow"><span class="screen-reader-text">Rechercher</span><input type="search" name="q" value="<?php echo esc_attr( $f_s ); ?>" placeholder="Numéro (AST-2026-0001) ou mots de l'objet"></label>
		<button class="btn" type="submit">Filtrer</button>
	</form>
	<?php
	if ( function_exists( 'mciea_lot_barre' ) ) {
		echo '<form id="mciea-lot-form" method="post" action="' . esc_url( mciea_page_url() ) . '">';
		mciea_nonce( 'lot' );
		foreach ( array( 'statut' => $f_statut, 'groupe' => $f_grp, 'cat' => $f_cat, 'tech' => $f_tech, 'q' => $f_s ) as $k => $v ) { echo '<input type="hidden" name="f_' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">'; }
		echo '</form>';
		mciea_lot_barre();
	}
	mciea_table( $q, true );
}

/* ---------- Détail d'un ticket ---------- */
function mciea_view_ticket( $id, $cle ) {
	$t      = mciea_ticket( $id );
	$tech   = mciea_is_tech();
	$logged = is_user_logged_in();
	$u      = $t['tech'] ? get_userdata( $t['tech'] ) : null;
	$hidden = function () use ( $id, $cle, $logged ) {
		echo '<input type="hidden" name="ticket" value="' . (int) $id . '">';
		if ( ! $logged ) { echo '<input type="hidden" name="cle" value="' . esc_attr( $cle ) . '">'; }
	};
	?>
	<article class="mciea-ticket">
		<header class="mciea-box mciea-ticket-head">
			<div class="mciea-ticket-top">
				<span class="mciea-num"><?php echo esc_html( $t['num'] ); ?></span>
				<?php echo mciea_badge( $t['statut'] ); // phpcs:ignore ?>
				<?php echo mciea_prio_badge( $t['prio'] ); // phpcs:ignore ?>
			</div>
			<h2><?php echo esc_html( $t['objet'] ); ?></h2>
			<dl class="mciea-meta">
				<div><dt>Type</dt><dd><?php echo esc_html( mciea_type_court( $t['type'] ) ); ?></dd></div>
				<div><dt>Catégorie</dt><dd><?php echo esc_html( $t['cat'] ); ?></dd></div>
				<div><dt>Demandeur</dt><dd><?php echo esc_html( $t['nom'] ); ?><?php if ( $tech ) : ?> · <a href="mailto:<?php echo esc_attr( $t['email'] ); ?>"><?php echo esc_html( $t['email'] ); ?></a><?php endif; ?></dd></div>
				<?php if ( $t['poste'] ) : ?><div><dt>Poste</dt><dd><?php echo esc_html( $t['poste'] ); ?></dd></div><?php endif; ?>
				<div><dt>Ouvert le</dt><dd><?php echo esc_html( mysql2date( 'd/m/Y à H:i', $t['date'] ) ); ?></dd></div>
				<div><dt>Technicien</dt><dd><?php echo $u ? esc_html( $u->display_name ) : ( $t['tech_nom'] ? esc_html( $t['tech_nom'] ) : '<span class="mciea-muted">pas encore assigné</span>' ); ?></dd></div>
				<?php if ( $tech && function_exists( 'mciea_groupe_label' ) ) : ?><div><dt>Groupe affecté</dt><dd><?php echo mciea_get( $t['id'], 'groupe' ) ? esc_html( mciea_groupe_label( mciea_get( $t['id'], 'groupe' ) ) ) . ' <span class="mciea-muted">(' . esc_html( mciea_get( $t['id'], 'groupe' ) ) . ')</span>' : '<span class="mciea-muted">aucun</span>'; ?></dd></div><?php endif; ?>
				<?php if ( $tech ) : ?><div><dt>Niveau</dt><dd><?php echo $t['niveau'] ? '<span class="mciea-lv lv-' . esc_attr( $t['niveau'] ) . '">N' . esc_html( $t['niveau'] ) . '</span> ' . esc_html( mciea_niveau_aide()[ $t['niveau'] ] ?? '' ) : '<span class="mciea-muted">non défini</span>'; ?></dd></div><?php endif; ?>
			</dl>
			<div class="mciea-quick">
				<?php if ( $tech && ( $t['tech'] !== get_current_user_id() || 'nouveau' === $t['statut'] ) && ! in_array( $t['statut'], array( 'resolu', 'clos' ), true ) ) : ?>
				<form method="post" action="<?php echo esc_url( mciea_page_url() ); ?>"><?php mciea_nonce( 'etat' ); $hidden(); ?><input type="hidden" name="quoi" value="prendre"><button class="btn primary" type="submit">Prendre en charge</button></form>
				<?php endif; ?>
				<?php if ( ! in_array( $t['statut'], array( 'resolu', 'clos' ), true ) ) : ?>
				<form method="post" action="<?php echo esc_url( mciea_page_url() ); ?>"><?php mciea_nonce( 'etat' ); $hidden(); ?><input type="hidden" name="quoi" value="resolu"><button class="btn" type="submit"><?php echo $tech ? 'Marquer résolu' : 'Mon problème est résolu'; ?></button></form>
				<?php elseif ( 'resolu' === $t['statut'] ) : ?>
				<form method="post" action="<?php echo esc_url( mciea_page_url() ); ?>"><?php mciea_nonce( 'etat' ); $hidden(); ?><input type="hidden" name="quoi" value="rouvrir"><button class="btn" type="submit"><?php echo $tech ? 'Rouvrir' : 'Le problème persiste : rouvrir'; ?></button></form>
				<?php if ( $tech ) : ?>
				<form method="post" action="<?php echo esc_url( mciea_page_url() ); ?>"><?php mciea_nonce( 'etat' ); $hidden(); ?><input type="hidden" name="quoi" value="clore"><button class="btn" type="submit">Clore</button></form>
				<?php endif; ?>
				<?php endif; ?>
			</div>
		</header>

		<?php mciea_kb_ticket_box( $id ); ?>

		<ol class="mciea-thread">
			<li class="mciea-msg is-demandeur">
				<div class="mciea-msg-head"><b><?php echo esc_html( $t['nom'] ); ?></b><span>Demandeur · <?php echo esc_html( mysql2date( 'd/m/Y H:i', $t['date'] ) ); ?></span></div>
				<div class="mciea-msg-body"><?php echo wp_kses_post( wpautop( esc_html( $t['texte'] ) ) ); ?></div>
			</li>
			<?php foreach ( mciea_messages( $id, $tech ) as $m ) : ?>
				<?php if ( 'systeme' === $m['role'] ) : ?>
				<li class="mciea-msg is-systeme"><span><?php echo esc_html( $m['texte'] ); ?> · <?php echo esc_html( wp_date( 'd/m/Y H:i', (int) $m['date'] ) ); ?></span></li>
				<?php else : ?>
				<li class="mciea-msg is-<?php echo esc_attr( $m['role'] ); ?><?php echo ! empty( $m['interne'] ) ? ' is-interne' : ''; ?>">
					<div class="mciea-msg-head"><b><?php echo esc_html( $m['nom'] ); ?></b><span><?php echo 'technicien' === $m['role'] ? 'Technicien' : 'Demandeur'; ?><?php echo ! empty( $m['interne'] ) ? ' · note interne' : ''; ?> · <?php echo esc_html( wp_date( 'd/m/Y H:i', (int) $m['date'] ) ); ?></span></div>
					<div class="mciea-msg-body"><?php echo wp_kses_post( wpautop( esc_html( $m['texte'] ) ) ); ?></div>
				</li>
				<?php endif; ?>
			<?php endforeach; ?>
		</ol>

		<?php if ( $tech || 'clos' !== $t['statut'] ) : ?>
		<?php echo function_exists( 'mciea_pj_erreurs' ) ? mciea_pj_erreurs() : ''; // phpcs:ignore ?>
		<?php echo function_exists( 'mciea_pj_liste' ) ? mciea_pj_liste( $id, $tech, is_user_logged_in() ? '' : $cle ) : ''; // phpcs:ignore ?>
		<form class="mciea-box mciea-form mciea-reply" method="post" enctype="multipart/form-data" action="<?php echo esc_url( mciea_page_url() ); ?>">
			<?php mciea_nonce( 'repondre' ); $hidden(); ?>
			<h3><?php echo $tech ? 'Répondre / traiter' : 'Ajouter un message'; ?></h3>
			<label><span class="screen-reader-text">Message</span>
				<textarea name="texte" rows="5" maxlength="8000" placeholder="<?php echo esc_attr( $tech ? 'Réponse au demandeur, ou note interne…' : 'Votre message au technicien…' ); ?>"></textarea>
			</label>
			<?php echo function_exists( 'mciea_pj_champ' ) ? mciea_pj_champ() : ''; // phpcs:ignore ?>
			<?php if ( $tech ) : ?>
			<label class="mciea-check"><input type="checkbox" name="interne" value="1"> Note interne (invisible pour le demandeur, pas d'e-mail)</label>
			<div class="mciea-row">
				<label>Statut
					<select name="statut">
						<option value="">Ne pas changer (<?php echo esc_html( mciea_label( mciea_statuts(), $t['statut'] ) ); ?>)</option>
						<?php foreach ( mciea_statuts() as $k => $l ) : if ( $k === $t['statut'] ) { continue; } ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
					</select>
				</label>
				<label>Priorité
					<select name="prio">
						<?php foreach ( mciea_priorites() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $t['prio'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
					</select>
				</label>
				<label>Niveau
					<select name="niveau">
						<option value="">—</option>
						<?php foreach ( mciea_niveaux() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $t['niveau'], (string) $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
					</select>
				</label>
				<?php if ( function_exists( 'mciea_groupes' ) ) : ?>
				<label id="mciea-groupe">Assigner un groupe
					<select name="groupe">
						<?php if ( ! mciea_get( $t['id'], 'groupe' ) ) : ?><option value="">— Aucun —</option><?php endif; ?>
						<?php foreach ( mciea_groupes() as $cn => $gl ) : ?><option value="<?php echo esc_attr( $cn ); ?>" <?php selected( (string) mciea_get( $t['id'], 'groupe' ), $cn ); ?>><?php echo esc_html( $gl ); ?></option><?php endforeach; ?>
					</select>
				</label>
				<?php endif; ?>
				<label id="mciea-assigner">Assigner à (technicien, administrateur, administrateur WordPress)
					<?php echo function_exists( 'mciea_assigner_select' ) ? mciea_assigner_select( 'tech', (int) $t['tech'] ) : ''; // phpcs:ignore ?>
				</label>
			</div>
			<?php endif; ?>
			<div class="mciea-actions"><button type="submit" class="btn primary"><?php echo $tech ? 'Enregistrer' : 'Envoyer'; ?></button><?php if ( $tech && function_exists( 'mciea_groupes' ) ) : ?> <button type="submit" class="btn" title="Enregistre le ticket avec le groupe choisi">Assigner un groupe</button><?php endif; ?></div>
		</form>
		<?php endif; ?>
	</article>
	<?php
}

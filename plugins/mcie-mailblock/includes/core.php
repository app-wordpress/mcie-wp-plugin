<?php
/**
 * MCIE Mail Block – cœur : réglages, adresse IP du visiteur, règles, correspondances, vérification, journal.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------ */
/* Réglages                                                            */
/* ------------------------------------------------------------------ */
function mciemb_defauts() {
	return array(
		'actif'            => 1,
		'mode_test'        => 0,      /* journaliser sans bloquer */
		'action_defaut'    => 'bloquer', /* bloquer | silencieux | spam */
		'message'          => 'Votre message n\'a pas pu être envoyé. Si vous pensez qu\'il s\'agit d\'une erreur, contactez-nous par un autre moyen.',
		'message_ref'      => 1,      /* ajoute « Référence : #123 » au message */
		'canaux'           => array_values( array_diff( array_keys( mciemb_canaux() ), array( 'connexion' ) ) ), /* connexion : à activer en connaissance de cause */
		'generique'        => 0,      /* contrôle générique des autres formulaires publics (champs e-mail et nom) */
		/* Adresse IP */
		'ip_source'        => 'remote', /* remote | xff | cloudflare | xrealip */
		'proxys'           => '',     /* proxys de confiance (une IP ou plage par ligne) */
		'ip_mail_sortant'  => 0,      /* appliquer les règles IP aux e-mails envoyés par WordPress (IP de la personne qui a déclenché l'envoi) */
		/* Correspondances */
		'gmail_normaliser' => 1,      /* jean.dupont+promo@gmail.com = jeandupont@gmail.com */
		'sous_domaines'    => 1,      /* @exemple.com bloque aussi @mail.exemple.com */
		'noms_accents'     => 1,      /* « Jérôme » = « jerome » */
		'noms_invisibles'  => 1,      /* caractères invisibles et espaces multiples ignorés */
		'jetables'         => 0,      /* bloquer les adresses jetables */
		'jetables_liste'   => implode( "\n", mciemb_jetables_base() ),
		'sans_email'       => 0,      /* refuser un formulaire sans adresse e-mail */
		'liens_max'        => 0,      /* refuser un message contenant plus de N liens (0 = pas de limite) */
		/* Descriptions « test » (tickets et messages) */
		'test_actif'       => 1,      /* refuser un ticket ou un message dont la description vaut « test » */
		'test_noms'        => 1,      /* refuser aussi quand le nom ou le prénom du demandeur vaut « test » */
		'test_mots'        => 'test', /* une valeur par ligne ; comparaison exacte (casse, accents et ponctuation finale ignorés) */
		'test_message'     => 'Le message ne sera pas envoyé ou le ticket ne sera pas créé car cela ressemble à un spam.',
		/* Exemptions */
		'exempter_roles'   => array( 'administrator' ),
		'exempter_connectes' => 0,    /* tous les comptes connectés */
		/* Limitation */
		'limite_actif'     => 0,
		'limite_n'         => 5,      /* envois */
		'limite_min'       => 10,     /* par N minutes et par IP */
		'limite_bloquer_h' => 1,      /* blocage temporaire (heures) quand la limite est dépassée ; 0 = refus seulement */
		/* Blocage automatique */
		'auto_actif'       => 1,
		'auto_n'           => 5,      /* tentatives bloquées */
		'auto_min'         => 60,     /* en N minutes */
		'auto_h'           => 24,     /* durée du blocage de l'IP (heures, 0 = définitif) */
		/* Journal */
		'journal'          => 1,
		'journal_contenu'  => 1,      /* garder sujet et extrait */
		'journal_anonyme'  => 0,      /* IP tronquées (RGPD) */
		'journal_jours'    => 90,
		'journal_autorises'=> 0,      /* journaliser aussi les envois autorisés par la liste blanche */
		/* Notifications */
		'notif'            => 'aucune', /* aucune | immediate | quotidienne */
		'notif_email'      => get_option( 'admin_email' ),
		/* Divers */
		'capacite'         => 'manage_options',
		'widget'           => 1,
		'desinstaller'     => 0,      /* supprimer tables et réglages à la désinstallation */
	);
}

function mciemb_opt( $k = null ) {
	static $o = null;
	if ( null === $o || 'reset' === $k ) { $o = wp_parse_args( (array) get_option( 'mciemb_reglages', array() ), mciemb_defauts() ); if ( 'reset' === $k ) { return $o; } }
	return null === $k ? $o : ( $o[ $k ] ?? null );
}

function mciemb_canaux() {
	return array(
		'contact'           => array( 'Formulaires du site', 'Contact et inscription du thème INFRAMCIE, tickets MCIE Assistance envoyés par un visiteur.' ),
		'formulaires'       => array( 'Extensions de formulaires', 'Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Formidable, Fluent Forms, Elementor Pro.' ),
		'commentaires'      => array( 'Commentaires', 'Nouveaux commentaires (nom, e-mail, IP, contenu).' ),
		'inscription'       => array( 'Inscription WordPress', 'Création de compte par wp-login.php?action=register.' ),
		'connexion'         => array( 'Connexion', 'Tentatives de connexion (IP et identifiant). Attention : peut vous bloquer vous-même.' ),
		'motdepasse'        => array( 'Mot de passe oublié', 'Demandes de réinitialisation du mot de passe.' ),
		'woocommerce'       => array( 'WooCommerce', 'Validation de la commande (adresse de facturation).' ),
		'mail_destinataire' => array( 'E-mails envoyés : destinataires', 'wp_mail : un destinataire bloqué (À, Cc, Cci) est retiré ; s\'il n\'en reste aucun, l\'e-mail n\'est pas envoyé.' ),
		'mail_expediteur'   => array( 'E-mails envoyés : expéditeur et nom affiché', 'wp_mail : From, Reply-To et nom affiché (ex. « Support <x@y> »). L\'e-mail entier est bloqué.' ),
	);
}

function mciemb_types() {
	return array(
		'ip'    => array( 'Adresse IP', array( 'auto' => 'Automatique', 'exact' => 'IP exacte', 'cidr' => 'Réseau CIDR (192.168.1.0/24, 2001:db8::/32)', 'plage' => 'Plage (10.0.0.1 - 10.0.0.50)', 'joker' => 'Joker (192.168.*.*)' ) ),
		'email' => array( 'Adresse e-mail', array( 'auto' => 'Automatique', 'exact' => 'Adresse exacte', 'domaine' => 'Domaine (@exemple.com)', 'joker' => 'Joker (*@*.ru, spam*@*)', 'contient' => 'Contient', 'regex' => 'Expression régulière' ) ),
		'nom'   => array( 'Nom affiché', array( 'auto' => 'Automatique', 'contient' => 'Contient', 'exact' => 'Exact', 'commence' => 'Commence par', 'joker' => 'Joker (*crypto*)', 'regex' => 'Expression régulière' ) ),
		'mot'   => array( 'Mot-clé (sujet ou message)', array( 'auto' => 'Automatique', 'contient' => 'Contient', 'mot' => 'Mot entier', 'regex' => 'Expression régulière' ) ),
	);
}

function mciemb_actions() {
	return array(
		'defaut'     => 'Action par défaut des réglages',
		'bloquer'    => 'Bloquer et afficher le message de refus',
		'silencieux' => 'Bloquer en silence (le visiteur croit que c\'est envoyé)',
		'spam'       => 'Marquer comme indésirable quand c\'est possible (commentaires, CF7, Gravity Forms), sinon bloquer',
		'journal'    => 'Journaliser seulement (ne bloque pas)',
	);
}

function mciemb_cap() { $c = (string) mciemb_opt( 'capacite' ); return $c ? $c : 'manage_options'; }

/* ------------------------------------------------------------------ */
/* Adresse IP                                                          */
/* ------------------------------------------------------------------ */
function mciemb_ip() {
	static $ip = null;
	if ( null !== $ip ) { return $ip; }
	$remote = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
	$ip     = $remote;
	$src    = mciemb_opt( 'ip_source' );
	$proxys = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) mciemb_opt( 'proxys' ) ) ) );
	$de_confiance = ! $proxys || mciemb_ip_dans_liste( $remote, $proxys );
	if ( 'cloudflare' === $src && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && $de_confiance ) { $ip = (string) $_SERVER['HTTP_CF_CONNECTING_IP']; }
	elseif ( 'xrealip' === $src && ! empty( $_SERVER['HTTP_X_REAL_IP'] ) && $de_confiance ) { $ip = (string) $_SERVER['HTTP_X_REAL_IP']; }
	elseif ( 'xff' === $src && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) && $de_confiance ) {
		/* de droite à gauche : première adresse qui n'est pas un proxy de confiance */
		$chaine = array_reverse( array_map( 'trim', explode( ',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
		foreach ( $chaine as $c ) { if ( filter_var( $c, FILTER_VALIDATE_IP ) && ! ( $proxys && mciemb_ip_dans_liste( $c, $proxys ) ) ) { $ip = $c; break; } }
	}
	$ip = filter_var( trim( $ip ), FILTER_VALIDATE_IP ) ? trim( $ip ) : $remote;
	return $ip;
}

function mciemb_ip_dans_liste( $ip, $liste ) {
	foreach ( (array) $liste as $l ) { if ( mciemb_ip_correspond( $ip, $l, 'auto' ) ) { return true; } }
	return false;
}

/** IP tronquée pour le journal anonyme */
function mciemb_ip_anonyme( $ip ) {
	if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) { return preg_replace( '/\.\d+$/', '.0', $ip ); }
	$b = @inet_pton( $ip ); // phpcs:ignore
	if ( false === $b ) { return ''; }
	return inet_ntop( substr( $b, 0, 6 ) . str_repeat( "\0", 10 ) );
}

/** L'IP correspond-elle au motif ? (exact, CIDR v4/v6, plage, joker) */
function mciemb_ip_correspond( $ip, $motif, $mode = 'auto' ) {
	$ip    = trim( (string) $ip );
	$motif = trim( (string) $motif );
	if ( '' === $ip || '' === $motif || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) { return false; }
	if ( 'auto' === $mode ) {
		$mode = false !== strpos( $motif, '/' ) ? 'cidr' : ( preg_match( '/\s-\s|^[0-9a-f.:]+-[0-9a-f.:]+$/i', $motif ) ? 'plage' : ( false !== strpos( $motif, '*' ) ? 'joker' : 'exact' ) );
	}
	$bin = inet_pton( $ip );
	if ( 'exact' === $mode ) { $m = @inet_pton( $motif ); return false !== $m && $m === $bin; } // phpcs:ignore
	if ( 'joker' === $mode ) {
		$re = '/^' . str_replace( array( '\*', '\?' ), array( '[0-9a-f:.]*', '[0-9a-f]' ), preg_quote( strtolower( $motif ), '/' ) ) . '$/';
		return (bool) preg_match( $re, strtolower( $ip ) );
	}
	if ( 'plage' === $mode ) {
		$p = array_map( 'trim', explode( '-', $motif, 2 ) );
		if ( 2 !== count( $p ) ) { return false; }
		$a = @inet_pton( $p[0] ); $b = @inet_pton( $p[1] ); // phpcs:ignore
		if ( false === $a || false === $b || strlen( $a ) !== strlen( $bin ) ) { return false; }
		return strcmp( $bin, $a ) >= 0 && strcmp( $bin, $b ) <= 0;
	}
	if ( 'cidr' === $mode ) {
		list( $net, $bits ) = array_pad( explode( '/', $motif, 2 ), 2, '' );
		$n = @inet_pton( trim( $net ) ); // phpcs:ignore
		if ( false === $n || strlen( $n ) !== strlen( $bin ) ) { return false; }
		$bits = (int) $bits;
		$max  = strlen( $n ) * 8;
		if ( $bits < 0 || $bits > $max ) { return false; }
		$octets = intdiv( $bits, 8 );
		if ( substr( $bin, 0, $octets ) !== substr( $n, 0, $octets ) ) { return false; }
		$reste = $bits % 8;
		if ( ! $reste ) { return true; }
		$masque = chr( ( 0xff << ( 8 - $reste ) ) & 0xff );
		return ( $bin[ $octets ] & $masque ) === ( $n[ $octets ] & $masque );
	}
	return false;
}

/* ------------------------------------------------------------------ */
/* Normalisation                                                       */
/* ------------------------------------------------------------------ */
function mciemb_norm_texte( $s ) {
	$s = (string) $s;
	if ( mciemb_opt( 'noms_invisibles' ) ) {
		$s = preg_replace( '/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}\x{00AD}]/u', '', $s );
		$s = preg_replace( '/\s+/u', ' ', $s );
	}
	if ( mciemb_opt( 'noms_accents' ) ) { $s = remove_accents( $s ); }
	return trim( function_exists( 'mb_strtolower' ) ? mb_strtolower( $s ) : strtolower( $s ) );
}

function mciemb_norm_email( $e ) {
	$e = strtolower( trim( (string) $e, " \t\n\r\0\x0B<>\"'" ) );
	if ( mciemb_opt( 'gmail_normaliser' ) && preg_match( '/^([^@]+)@(gmail\.com|googlemail\.com)$/', $e, $m ) ) {
		$e = str_replace( '.', '', preg_replace( '/\+.*$/', '', $m[1] ) ) . '@gmail.com';
	}
	return $e;
}

/** « Nom <adresse> » → array( nom, adresse ) */
function mciemb_parse_adresse( $s ) {
	$s = trim( (string) $s );
	if ( preg_match( '/^\s*"?([^"<]*?)"?\s*<([^>]+)>\s*$/', $s, $m ) ) { return array( trim( $m[1] ), trim( $m[2] ) ); }
	return array( '', $s );
}

/* ------------------------------------------------------------------ */
/* Règles                                                              */
/* ------------------------------------------------------------------ */
function mciemb_table( $t ) { global $wpdb; return $wpdb->prefix . 'mciemb_' . $t; }

/** Règles actives et non expirées (mise en cache pendant la requête et dans le cache objet) */
function mciemb_regles_actives() {
	static $r = null;
	if ( null !== $r ) { return $r; }
	$r = wp_cache_get( 'regles', 'mciemb' );
	if ( false !== $r ) { return $r; }
	global $wpdb;
	$t = mciemb_table( 'regles' );
	$r = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, liste, type, valeur, mode, canaux, action FROM $t WHERE actif = 1 AND ( expire IS NULL OR expire > %s ) ORDER BY liste = 'blanc' DESC, id ASC", current_time( 'mysql', true ) ), ARRAY_A ); // phpcs:ignore
	wp_cache_set( 'regles', $r, 'mciemb', 300 );
	return $r;
}
function mciemb_cache_vider() { wp_cache_delete( 'regles', 'mciemb' ); }

/** Mode réel d'une règle « automatique » */
function mciemb_mode_reel( $type, $mode, $v ) {
	if ( 'auto' !== $mode ) { return $mode; }
	$v = trim( (string) $v );
	if ( preg_match( '#^/.+/[imsuxU]*$#', $v ) ) { return 'regex'; }
	if ( 'ip' === $type ) { return 'auto'; }
	if ( 'email' === $type ) {
		if ( false !== strpbrk( $v, '*?' ) ) { return 'joker'; }
		if ( '@' === substr( $v, 0, 1 ) || false === strpos( $v, '@' ) ) { return 'domaine'; }
		return 'exact';
	}
	if ( 'nom' === $type ) { return false !== strpbrk( $v, '*?' ) ? 'joker' : 'contient'; }
	return false !== strpbrk( $v, '*?' ) ? 'regex_joker' : 'contient';
}

function mciemb_joker_regex( $v ) {
	return '/^' . str_replace( array( '\*', '\?' ), array( '.*', '.' ), preg_quote( $v, '/' ) ) . '$/u';
}

/** Une valeur (texte déjà normalisé) correspond-elle à la règle ? */
function mciemb_valeur_correspond( $type, $mode, $motif, $val ) {
	if ( '' === (string) $val ) { return false; }
	$mode = mciemb_mode_reel( $type, $mode, $motif );
	if ( 'regex' === $mode ) { return (bool) @preg_match( $motif, $val ); } // phpcs:ignore -- motif invalide : aucune correspondance
	$m = 'email' === $type ? mciemb_norm_email( $motif ) : mciemb_norm_texte( $motif );
	switch ( $mode ) {
		case 'exact':    return $val === $m;
		case 'contient': return false !== strpos( $val, $m );
		case 'commence': return 0 === strpos( $val, $m );
		case 'mot':      return (bool) preg_match( '/(^|[^\p{L}\p{N}])' . preg_quote( $m, '/' ) . '($|[^\p{L}\p{N}])/u', $val );
		case 'joker':    return (bool) preg_match( mciemb_joker_regex( $m ), $val );
		case 'regex_joker': return (bool) preg_match( str_replace( array( '/^', '$/u' ), array( '/', '/u' ), mciemb_joker_regex( $m ) ), $val );
		case 'domaine':
			$d   = ltrim( $m, '@' );
			$dom = (string) substr( strrchr( $val, '@' ), 1 );
			return $dom === $d || ( mciemb_opt( 'sous_domaines' ) && substr( $dom, -strlen( '.' . $d ) ) === '.' . $d );
	}
	return false;
}

/**
 * La règle correspond-elle aux données ?
 * $d : array( ip, emails[], noms[], texte ) — valeurs déjà normalisées.
 */
function mciemb_regle_correspond( $r, $d ) {
	if ( 'ip' === $r['type'] ) { return mciemb_ip_correspond( $d['ip'], $r['valeur'], 'auto' === $r['mode'] ? 'auto' : $r['mode'] ); }
	$vals = 'email' === $r['type'] ? $d['emails'] : ( 'nom' === $r['type'] ? $d['noms'] : array( $d['texte'] ) );
	foreach ( $vals as $v ) { if ( mciemb_valeur_correspond( $r['type'], $r['mode'], $r['valeur'], $v ) ) { return true; } }
	return false;
}

function mciemb_regle_canal_ok( $r, $canal ) {
	$c = (string) $r['canaux'];
	return '*' === $c || '' === $c || in_array( $canal, explode( ',', $c ), true );
}

/** Ajoute une règle. Retourne son id ou WP_Error. */
function mciemb_regle_ajouter( $a ) {
	global $wpdb;
	$a = wp_parse_args( $a, array( 'liste' => 'bloc', 'type' => 'ip', 'valeur' => '', 'mode' => 'auto', 'canaux' => '*', 'action' => 'defaut', 'note' => '', 'actif' => 1, 'expire' => null, 'origine' => 'manuel' ) );
	$err = mciemb_regle_valider( $a );
	if ( $err ) { return new WP_Error( 'mciemb', $err ); }
	$t = mciemb_table( 'regles' );
	$deja = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE liste = %s AND type = %s AND valeur = %s AND canaux = %s", $a['liste'], $a['type'], $a['valeur'], $a['canaux'] ) ); // phpcs:ignore
	if ( $deja ) { return new WP_Error( 'mciemb_doublon', 'Cette règle existe déjà (n° ' . $deja . ').' ); }
	$wpdb->insert( $t, array(
		'liste' => $a['liste'], 'type' => $a['type'], 'valeur' => $a['valeur'], 'mode' => $a['mode'], 'canaux' => $a['canaux'],
		'action' => $a['action'], 'note' => $a['note'], 'actif' => (int) $a['actif'], 'expire' => $a['expire'],
		'origine' => $a['origine'], 'cree' => current_time( 'mysql', true ), 'auteur' => get_current_user_id(),
	) );
	mciemb_cache_vider();
	return (int) $wpdb->insert_id;
}

/** Erreur de validation d'une règle ('' = valable) */
function mciemb_regle_valider( $a ) {
	$v = trim( (string) $a['valeur'] );
	if ( '' === $v ) { return 'Valeur vide.'; }
	if ( ! isset( mciemb_types()[ $a['type'] ] ) ) { return 'Type inconnu.'; }
	if ( ! isset( mciemb_types()[ $a['type'] ][1][ $a['mode'] ] ) ) { return 'Mode inconnu pour ce type.'; }
	$mode = mciemb_mode_reel( $a['type'], $a['mode'], $v );
	if ( 'regex' === $mode && false === @preg_match( $v, '' ) ) { return 'Expression régulière invalide : ' . $v . ' (forme attendue : /motif/i).'; } // phpcs:ignore
	if ( 'ip' === $a['type'] && 'regex' !== $mode ) {
		$m = 'auto' === $a['mode'] ? ( false !== strpos( $v, '/' ) ? 'cidr' : ( false !== strpos( $v, '-' ) ? 'plage' : ( false !== strpos( $v, '*' ) ? 'joker' : 'exact' ) ) ) : $a['mode'];
		if ( 'exact' === $m && ! filter_var( $v, FILTER_VALIDATE_IP ) ) { return 'Adresse IP invalide : ' . $v; }
		if ( 'cidr' === $m ) { list( $n, $b ) = array_pad( explode( '/', $v, 2 ), 2, '' ); if ( ! filter_var( trim( $n ), FILTER_VALIDATE_IP ) || ! ctype_digit( trim( $b ) ) || (int) $b > ( false !== strpos( $n, ':' ) ? 128 : 32 ) ) { return 'Réseau CIDR invalide : ' . $v; } }
		if ( 'plage' === $m ) { $p = array_map( 'trim', explode( '-', $v, 2 ) ); if ( 2 !== count( $p ) || ! filter_var( $p[0], FILTER_VALIDATE_IP ) || ! filter_var( $p[1], FILTER_VALIDATE_IP ) ) { return 'Plage invalide : ' . $v . ' (forme : 10.0.0.1 - 10.0.0.50).'; } }
		if ( 'joker' === $m && ! preg_match( '/^[0-9a-f.:*?]+$/i', $v ) ) { return 'Joker IP invalide : ' . $v; }
	}
	if ( 'blanc' !== $a['liste'] && 'ip' === $a['type'] && in_array( $mode, array( 'exact', 'auto' ), true ) && filter_var( $v, FILTER_VALIDATE_IP ) && mciemb_ip() === $v && 'connexion' === $a['canaux'] ) {
		return 'Cette IP est la vôtre : la bloquer à la connexion vous empêcherait de vous connecter.';
	}
	return '';
}

/** Devine le type d'une valeur saisie (ajout rapide) */
function mciemb_deviner_type( $v ) {
	$v = trim( $v );
	if ( filter_var( $v, FILTER_VALIDATE_IP ) || preg_match( '#^[0-9a-f.:]+/\d{1,3}$#i', $v ) || preg_match( '/^[0-9a-f.:]+\s*-\s*[0-9a-f.:]+$/i', $v ) || preg_match( '/^[0-9*]+\.[0-9*]+\.[0-9*]+\.[0-9*]+$/', $v ) ) { return 'ip'; }
	if ( false !== strpos( $v, '@' ) || preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $v ) ) { return 'email'; }
	return 'nom';
}

/* ------------------------------------------------------------------ */
/* Vérification                                                        */
/* ------------------------------------------------------------------ */
/**
 * Vérifie un envoi. $canal : clé de mciemb_canaux(). $in : array( ip?, emails[]|email, noms[]|nom, sujet, message, url ).
 * Retourne array( bloque (bool), action (bloquer|silencieux|spam|journal|''), raison, regle_id, message, ref ).
 */
function mciemb_verifier( $canal, $in ) {
	$ok = array( 'bloque' => false, 'action' => '', 'raison' => '', 'regle_id' => 0, 'message' => '', 'ref' => 0 );
	if ( ! mciemb_opt( 'actif' ) ) { return $ok; }
	/* Description « test » : s'applique à tout le monde, avant la liste blanche */
	$t = mciemb_verifier_test( $canal, $in );
	if ( $t['bloque'] ) { return $t; }
	if ( ! in_array( $canal, (array) mciemb_opt( 'canaux' ), true ) ) { return $ok; }
	/* Comptes exemptés */
	if ( is_user_logged_in() && 0 !== strpos( $canal, 'mail_' ) ) {
		if ( mciemb_opt( 'exempter_connectes' ) ) { return $ok; }
		$u = wp_get_current_user();
		if ( array_intersect( (array) $u->roles, (array) mciemb_opt( 'exempter_roles' ) ) ) { return $ok; }
	}
	$emails = array_filter( array_map( 'mciemb_norm_email', (array) ( $in['emails'] ?? ( isset( $in['email'] ) ? array( $in['email'] ) : array() ) ) ) );
	$noms   = array_filter( array_map( 'mciemb_norm_texte', (array) ( $in['noms'] ?? ( isset( $in['nom'] ) ? array( $in['nom'] ) : array() ) ) ) );
	$texte  = mciemb_norm_texte( trim( ( $in['sujet'] ?? '' ) . ' ' . ( $in['message'] ?? '' ) ) );
	$ip     = array_key_exists( 'ip', $in ) ? (string) $in['ip'] : ( 0 === strpos( $canal, 'mail_' ) && ! mciemb_opt( 'ip_mail_sortant' ) ? '' : mciemb_ip() );
	$d      = array( 'ip' => $ip, 'emails' => array_values( $emails ), 'noms' => array_values( $noms ), 'texte' => $texte );
	$res    = null;

	foreach ( mciemb_regles_actives() as $r ) {
		if ( ! mciemb_regle_canal_ok( $r, $canal ) || ! mciemb_regle_correspond( $r, $d ) ) { continue; }
		if ( 'blanc' === $r['liste'] ) {
			mciemb_hit( $r['id'] );
			if ( mciemb_opt( 'journal_autorises' ) ) { mciemb_journal( $canal, 'autorise', 'liste_blanche', (int) $r['id'], $in, $ip ); }
			return $ok;
		}
		$res = array( 'raison' => 'regle_' . $r['type'], 'regle_id' => (int) $r['id'], 'action' => 'defaut' === $r['action'] ? mciemb_opt( 'action_defaut' ) : $r['action'] );
		break;
	}
	/* Adresses jetables */
	if ( ! $res && mciemb_opt( 'jetables' ) && $emails ) {
		$jet = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', strtolower( (string) mciemb_opt( 'jetables_liste' ) ) ) ) );
		foreach ( $emails as $e ) {
			$dom = (string) substr( strrchr( $e, '@' ), 1 );
			foreach ( $jet as $j ) { if ( $dom === $j || substr( $dom, -strlen( '.' . $j ) ) === '.' . $j ) { $res = array( 'raison' => 'jetable', 'regle_id' => 0, 'action' => mciemb_opt( 'action_defaut' ) ); break 2; } }
		}
	}
	/* Formulaire sans adresse, trop de liens */
	if ( ! $res && 0 !== strpos( $canal, 'mail_' ) && ! in_array( $canal, array( 'connexion', 'motdepasse' ), true ) ) {
		if ( mciemb_opt( 'sans_email' ) && ! $emails && ( array_key_exists( 'emails', $in ) || array_key_exists( 'email', $in ) ) ) { $res = array( 'raison' => 'sans_email', 'regle_id' => 0, 'action' => 'bloquer' ); }
		$max = (int) mciemb_opt( 'liens_max' );
		if ( ! $res && $max > 0 && preg_match_all( '#(https?://|www\.)#i', (string) ( $in['message'] ?? '' ) ) > $max ) { $res = array( 'raison' => 'liens', 'regle_id' => 0, 'action' => mciemb_opt( 'action_defaut' ) ); }
	}
	/* Limitation du nombre d'envois par IP */
	if ( ! $res && $ip && mciemb_opt( 'limite_actif' ) && 0 !== strpos( $canal, 'mail_' ) ) {
		$k = 'mciemb_lim_' . md5( $ip );
		$n = (int) get_transient( $k ) + 1;
		set_transient( $k, $n, max( 1, (int) mciemb_opt( 'limite_min' ) ) * MINUTE_IN_SECONDS );
		if ( $n > max( 1, (int) mciemb_opt( 'limite_n' ) ) ) {
			$res = array( 'raison' => 'limite', 'regle_id' => 0, 'action' => 'bloquer' );
			$h   = (int) mciemb_opt( 'limite_bloquer_h' );
			if ( $h > 0 ) { mciemb_bloquer_ip_temp( $ip, $h, 'Limite dépassée : ' . $n . ' envois en ' . (int) mciemb_opt( 'limite_min' ) . ' min', 'limite' ); }
		}
	}
	if ( ! $res ) { return $ok; }

	$test = mciemb_opt( 'mode_test' ) || 'journal' === $res['action'];
	if ( $res['regle_id'] ) { mciemb_hit( $res['regle_id'] ); }
	$ref = mciemb_journal( $canal, $test ? 'test' : $res['action'], $res['raison'], $res['regle_id'], $in, $ip );
	if ( $test ) { return $ok; }
	mciemb_auto_blocage( $ip );
	mciemb_notifier( $canal, $res, $in, $ip, $ref );
	$msg = (string) mciemb_opt( 'message' );
	if ( mciemb_opt( 'message_ref' ) && $ref ) { $msg .= ' (Référence : #' . $ref . ')'; }
	return array( 'bloque' => true, 'action' => $res['action'], 'raison' => $res['raison'], 'regle_id' => $res['regle_id'], 'message' => $msg, 'ref' => $ref );
}

/* ------------------------------------------------------------------ */
/* Descriptions « test »                                               */
/* ------------------------------------------------------------------ */
/** La description vaut-elle « test » (ou une autre valeur de la liste) ? */
function mciemb_est_test( $texte ) {
	if ( ! is_scalar( $texte ) ) { return false; }
	$t = (string) $texte;
	if ( '' === trim( $t ) || strlen( $t ) > 200 ) { return false; }
	$norm = function ( $s ) {
		$s = preg_replace( '/[\x{200B}-\x{200F}\x{2060}-\x{2064}\x{FEFF}\x{00AD}]/u', '', wp_strip_all_tags( (string) $s ) );
		$s = remove_accents( preg_replace( '/\s+/u', ' ', $s ) );
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s ) : strtolower( $s );
		return (string) preg_replace( '/^[\s\p{P}\p{S}]+|[\s\p{P}\p{S}]+$/u', '', $s );
	};
	$t = $norm( $t );
	if ( '' === $t ) { return false; }
	foreach ( preg_split( '/[\r\n]+/', (string) mciemb_opt( 'test_mots' ) ) as $m ) {
		$m = $norm( $m );
		if ( '' !== $m && $t === $m ) { return true; }
	}
	return false;
}

/** Refus d'un ticket ou d'un message « test » (journalisé, sans blocage de l'IP ni notification) */
function mciemb_verifier_test( $canal, $in ) {
	$ok = array( 'bloque' => false, 'action' => '', 'raison' => '', 'regle_id' => 0, 'message' => '', 'ref' => 0 );
	if ( ! mciemb_opt( 'actif' ) || ! mciemb_opt( 'test_actif' ) || in_array( $canal, array( 'connexion', 'motdepasse', 'inscription', 'mail_destinataire' ), true ) ) { return $ok; }
	if ( ! empty( $in['sans_test'] ) ) { return $ok; } /* ex. inscription : hors champ de la règle */
	$raison = '';
	if ( mciemb_est_test( $in['message'] ?? '' ) ) { $raison = 'description_test'; }
	elseif ( mciemb_opt( 'test_noms' ) && 0 !== strpos( $canal, 'mail_' ) ) {
		foreach ( (array) ( $in['noms'] ?? ( isset( $in['nom'] ) ? array( $in['nom'] ) : array() ) ) as $n ) {
			if ( mciemb_est_test_nom( $n ) ) { $raison = 'nom_test'; break; }
		}
	}
	if ( '' === $raison ) { return $ok; }
	$ip   = array_key_exists( 'ip', $in ) ? (string) $in['ip'] : ( 0 === strpos( $canal, 'mail_' ) ? '' : mciemb_ip() );
	$test = (bool) mciemb_opt( 'mode_test' );
	$ref  = mciemb_journal( $canal, $test ? 'test' : 'bloquer', $raison, 0, $in, $ip );
	if ( $test ) { return $ok; }
	$msg = (string) mciemb_opt( 'test_message' );
	if ( '' === trim( $msg ) ) { $msg = mciemb_defauts()['test_message']; }
	return array( 'bloque' => true, 'action' => 'bloquer', 'raison' => $raison, 'regle_id' => 0, 'message' => $msg, 'ref' => $ref );
}

/** Nom ou prénom « test » : « Test », « Jean Test », « Test Martin », « Jean-Test » (le nom entier ou l'un de ses mots) */
function mciemb_est_test_nom( $nom ) {
	if ( ! is_scalar( $nom ) || '' === trim( (string) $nom ) ) { return false; }
	if ( mciemb_est_test( $nom ) ) { return true; }
	foreach ( preg_split( '/[\s\-_.,\/]+/u', (string) $nom ) as $mot ) {
		if ( '' !== $mot && mciemb_est_test( $mot ) ) { return true; }
	}
	return false;
}

/** API pour les autres extensions : apply_filters( 'mciemb_verifier', null, $canal, $donnees ) */
add_filter( 'mciemb_verifier', function ( $r, $canal, $in ) { return mciemb_verifier( $canal, (array) $in ); }, 10, 3 );

function mciemb_hit( $id ) {
	global $wpdb;
	$t = mciemb_table( 'regles' );
	$wpdb->query( $wpdb->prepare( "UPDATE $t SET hits = hits + 1, dernier = %s WHERE id = %d", current_time( 'mysql', true ), $id ) ); // phpcs:ignore
}

/** Blocage temporaire d'une IP (règle « auto ») */
function mciemb_bloquer_ip_temp( $ip, $heures, $note, $origine = 'auto' ) {
	global $wpdb;
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) { return; }
	$t = mciemb_table( 'regles' );
	$exp = $heures > 0 ? gmdate( 'Y-m-d H:i:s', time() + (int) $heures * HOUR_IN_SECONDS ) : null;
	$id  = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE liste = 'bloc' AND type = 'ip' AND valeur = %s AND canaux = '*'", $ip ) ); // phpcs:ignore
	if ( $id ) { $wpdb->update( $t, array( 'actif' => 1, 'expire' => $exp, 'note' => $note ), array( 'id' => $id ) ); }
	else { $wpdb->insert( $t, array( 'liste' => 'bloc', 'type' => 'ip', 'valeur' => $ip, 'mode' => 'exact', 'canaux' => '*', 'action' => 'defaut', 'note' => $note, 'actif' => 1, 'expire' => $exp, 'origine' => $origine, 'cree' => current_time( 'mysql', true ) ) ); }
	mciemb_cache_vider();
}

/** Après N tentatives bloquées en X minutes, l'IP est bloquée partout pendant H heures */
function mciemb_auto_blocage( $ip ) {
	if ( ! $ip || ! mciemb_opt( 'auto_actif' ) ) { return; }
	$k = 'mciemb_auto_' . md5( $ip );
	$n = (int) get_transient( $k ) + 1;
	set_transient( $k, $n, max( 1, (int) mciemb_opt( 'auto_min' ) ) * MINUTE_IN_SECONDS );
	if ( $n === (int) mciemb_opt( 'auto_n' ) ) {
		mciemb_bloquer_ip_temp( $ip, (int) mciemb_opt( 'auto_h' ), 'Blocage automatique : ' . $n . ' tentatives bloquées en ' . (int) mciemb_opt( 'auto_min' ) . ' min' );
	}
}

/* ------------------------------------------------------------------ */
/* Journal                                                             */
/* ------------------------------------------------------------------ */
function mciemb_journal( $canal, $action, $raison, $regle_id, $in, $ip ) {
	if ( ! mciemb_opt( 'journal' ) ) { return 0; }
	global $wpdb;
	$em   = (array) ( $in['emails'] ?? ( isset( $in['email'] ) ? array( $in['email'] ) : array() ) );
	$nm   = (array) ( $in['noms'] ?? ( isset( $in['nom'] ) ? array( $in['nom'] ) : array() ) );
	$cont = mciemb_opt( 'journal_contenu' );
	$wpdb->insert( mciemb_table( 'journal' ), array(
		'date'     => current_time( 'mysql', true ),
		'canal'    => substr( $canal, 0, 40 ),
		'action'   => substr( (string) $action, 0, 20 ),
		'raison'   => substr( (string) $raison, 0, 40 ),
		'regle_id' => (int) $regle_id,
		'ip'       => mciemb_opt( 'journal_anonyme' ) ? mciemb_ip_anonyme( $ip ) : (string) $ip,
		'email'    => substr( implode( ', ', array_filter( array_map( 'sanitize_text_field', $em ) ) ), 0, 190 ),
		'nom'      => substr( implode( ', ', array_filter( array_map( 'sanitize_text_field', $nm ) ) ), 0, 190 ),
		'sujet'    => $cont ? substr( sanitize_text_field( (string) ( $in['sujet'] ?? '' ) ), 0, 255 ) : '',
		'extrait'  => $cont ? mb_substr( sanitize_textarea_field( (string) ( $in['message'] ?? '' ) ), 0, 500 ) : '',
		'ua'       => substr( sanitize_text_field( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ), 0, 255 ),
		'url'      => substr( esc_url_raw( (string) ( $in['url'] ?? ( ( is_ssl() ? 'https://' : 'http://' ) . ( $_SERVER['HTTP_HOST'] ?? '' ) . ( $_SERVER['REQUEST_URI'] ?? '' ) ) ) ), 0, 255 ),
	) );
	return (int) $wpdb->insert_id;
}

function mciemb_raisons() {
	return array(
		'regle_ip' => 'Règle IP', 'regle_email' => 'Règle e-mail', 'regle_nom' => 'Règle nom affiché', 'regle_mot' => 'Règle mot-clé',
		'jetable' => 'Adresse jetable', 'sans_email' => 'Sans adresse e-mail', 'liens' => 'Trop de liens', 'limite' => 'Limite d\'envois dépassée',
		'liste_blanche' => 'Liste blanche', 'description_test' => 'Description « test »', 'nom_test' => 'Nom ou prénom « test »',
	);
}

/* ------------------------------------------------------------------ */
/* Notifications                                                       */
/* ------------------------------------------------------------------ */
function mciemb_notifier( $canal, $res, $in, $ip, $ref ) {
	if ( 'immediate' !== mciemb_opt( 'notif' ) || ! is_email( mciemb_opt( 'notif_email' ) ) ) { return; }
	$n = (int) get_transient( 'mciemb_notif_compte' ) + 1;
	set_transient( 'mciemb_notif_compte', $n, DAY_IN_SECONDS );
	if ( get_transient( 'mciemb_notif_pause' ) ) { return; } /* au plus un e-mail toutes les 15 minutes */
	set_transient( 'mciemb_notif_pause', 1, 15 * MINUTE_IN_SECONDS );
	delete_transient( 'mciemb_notif_compte' );
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$GLOBALS['mciemb_en_notif'] = true;
	wp_mail( mciemb_opt( 'notif_email' ), "[$site] Envoi bloqué (#$ref)", sprintf(
		"Un envoi a été bloqué par MCIE Mail Block.\n\nCanal : %s\nRaison : %s%s\nIP : %s\nE-mail : %s\nNom : %s\nSujet : %s\n\n%s blocage(s) depuis la dernière alerte.\nJournal : %s\n",
		mciemb_canaux()[ $canal ][0] ?? $canal, mciemb_raisons()[ $res['raison'] ] ?? $res['raison'], $res['regle_id'] ? ' (règle n° ' . $res['regle_id'] . ')' : '', $ip,
		implode( ', ', (array) ( $in['emails'] ?? ( $in['email'] ?? '' ) ) ), implode( ', ', (array) ( $in['noms'] ?? ( $in['nom'] ?? '' ) ) ), (string) ( $in['sujet'] ?? '' ),
		$n, admin_url( 'admin.php?page=mciemb&onglet=journal' ) ) );
	unset( $GLOBALS['mciemb_en_notif'] );
}

/* Tâche quotidienne : purge du journal, règles expirées, résumé */
add_action( 'mciemb_quotidien', function () {
	global $wpdb;
	$j = (int) mciemb_opt( 'journal_jours' );
	if ( $j > 0 ) { $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . mciemb_table( 'journal' ) . ' WHERE date < %s', gmdate( 'Y-m-d H:i:s', time() - $j * DAY_IN_SECONDS ) ) ); } // phpcs:ignore
	/* blocages automatiques expirés depuis plus de 30 jours : supprimés */
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . mciemb_table( 'regles' ) . " WHERE origine IN ('auto','limite') AND expire IS NOT NULL AND expire < %s", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) ); // phpcs:ignore
	mciemb_cache_vider();
	if ( 'quotidienne' === mciemb_opt( 'notif' ) && is_email( mciemb_opt( 'notif_email' ) ) ) {
		$t    = mciemb_table( 'journal' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT canal, COUNT(*) n FROM $t WHERE date > %s AND action NOT IN ('autorise','test') GROUP BY canal", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore
		if ( ! $rows ) { return; }
		$top  = $wpdb->get_results( $wpdb->prepare( "SELECT ip, COUNT(*) n FROM $t WHERE date > %s AND action NOT IN ('autorise','test') GROUP BY ip ORDER BY n DESC LIMIT 5", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore
		$txt  = '';
		foreach ( $rows as $r ) { $txt .= '- ' . ( mciemb_canaux()[ $r['canal'] ][0] ?? $r['canal'] ) . ' : ' . $r['n'] . "\n"; }
		$txt .= "\nIP les plus bloquées :\n";
		foreach ( $top as $r ) { $txt .= '- ' . $r['ip'] . ' : ' . $r['n'] . "\n"; }
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$GLOBALS['mciemb_en_notif'] = true;
		wp_mail( mciemb_opt( 'notif_email' ), "[$site] Résumé des envois bloqués (24 h)", "Envois bloqués ces dernières 24 heures :\n\n$txt\nJournal : " . admin_url( 'admin.php?page=mciemb&onglet=journal' ) . "\n" );
		unset( $GLOBALS['mciemb_en_notif'] );
	}
} );

/** Domaines d'adresses jetables les plus courants (liste modifiable dans les réglages) */
function mciemb_jetables_base() {
	return array( 'mailinator.com', 'guerrillamail.com', 'guerrillamail.info', 'sharklasers.com', 'grr.la', '10minutemail.com', '10minutemail.net', 'temp-mail.org', 'tempmail.com', 'tempmail.net', 'tempr.email', 'throwawaymail.com', 'yopmail.com', 'yopmail.fr', 'yopmail.net', 'cool.fr.nf', 'jetable.fr.nf', 'nospam.ze.tc', 'nomail.xl.cx', 'mega.zik.dj', 'speed.1s.fr', 'courriel.fr.nf', 'moncourrier.fr.nf', 'monemail.fr.nf', 'monmail.fr.nf', 'trashmail.com', 'trashmail.de', 'trashmail.net', 'getnada.com', 'nada.email', 'dispostable.com', 'maildrop.cc', 'mailnesia.com', 'mintemail.com', 'mohmal.com', 'emailondeck.com', 'fakeinbox.com', 'spamgourmet.com', 'mytemp.email', 'tempmailo.com', 'tmpmail.org', 'tmpmail.net', 'burnermail.io', 'mailpoof.com', 'inboxkitten.com', 'discard.email', 'spambox.us', 'mail.tm', 'emailfake.com', 'crazymailing.com', 'tempinbox.com', 'mailcatch.com', 'jetable.org', 'mail-temporaire.fr', 'boximail.com', 'wegwerfmail.de', 'einrot.com', 'byom.de' );
}

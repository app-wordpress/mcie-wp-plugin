<?php
/**
 * 1.41.0 — Comptes d'envoi : contact, newsletter, noreply.
 *
 * Ces comptes servent uniquement à ENVOYER des e-mails (SMTP authentifié du site, de la newsletter, des notifications) :
 *  - ils n'expirent jamais (comptes permanents : ni essai, ni abonnement, ni date d'expiration) ;
 *  - connexion au site refusée, aucun droit WordPress, aucune application Synology (retirés de tous les groupes
 *    non protégés, placés dans le groupe « comptes-envoi »), shell de connexion /sbin/nologin ;
 *  - jamais abonnés à la newsletter, sans école, profil « Personnel / collaborateur », entreprise Martins CIE ;
 *  - boîte mail @inframcie.fr créée et liée (mot de passe = celui du compte de l'annuaire), marquée « envoi seul »
 *    (lecture IMAP/POP3 et webmail refusées) ; noreply@ est en plus « sans réception » : personne ne peut y répondre.
 * Le bouton « Créer / mettre en conformité » de Comptes et applications crée les comptes manquants (annuaire + site
 * + boîte) avec un mot de passe aléatoire affiché une seule fois, et remet les autres en conformité.
 * serge.martins est aussi rattaché à l'entreprise Martins CIE (sans autre changement : compte géré dans DSM).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Comptes d'envoi : identifiant => array( nom affiché, reçoit des messages ? ) */
function mciel_envoi_comptes() {
	return (array) apply_filters( 'mciel_comptes_envoi', array(
		'contact'    => array( 'Contact', true ),
		'newsletter' => array( 'Newsletter', true ),
		'noreply'    => array( 'NoReply', false ),
	) );
}
/** Entreprise des comptes d'envoi et des comptes de la maison */
function mciel_envoi_entreprise() { return (string) apply_filters( 'mciel_envoi_entreprise', 'Martins CIE' ); }
/** Autres comptes rattachés à l'entreprise (sans autre changement) */
function mciel_envoi_comptes_maison() { return (array) apply_filters( 'mciel_comptes_maison', array( 'serge.martins' ) ); }
/** Domaine des adresses */
function mciel_envoi_domaine() { return function_exists( 'mciel_boite_auto_domaine' ) ? mciel_boite_auto_domaine() : 'inframcie.fr'; }
/** Groupe LDAP des comptes d'envoi (à qui DSM refuse toutes les applications) */
function mciel_envoi_groupe() { return (string) apply_filters( 'mciel_groupe_envoi', 'comptes-envoi' ); }

/** Identifiant de compte d'envoi ? */
function mciel_uid_envoi( $uid ) { return isset( mciel_envoi_comptes()[ strtolower( (string) $uid ) ] ); }
/** Compte WordPress d'envoi ? */
function mciel_est_compte_envoi( $user ) {
	$u = is_object( $user ) ? $user : get_userdata( (int) $user );
	return $u && ! empty( $u->user_login ) && mciel_uid_envoi( $u->user_login );
}

/* Comptes permanents : jamais d'expiration (s'ajoute à la liste du thème / à contact@) */
add_filter( 'mciel_comptes_permanents', function ( $mails ) {
	foreach ( array_keys( mciel_envoi_comptes() ) as $uid ) { $mails[] = $uid . '@' . mciel_envoi_domaine(); }
	return array_values( array_unique( array_map( 'strtolower', (array) $mails ) ) );
} );
add_filter( 'mcie_abo_illimites', function ( $logins ) { return array_values( array_unique( array_merge( (array) $logins, array_keys( mciel_envoi_comptes() ) ) ) ); } );

/* Connexion au site refusée (identifiant, adresse d'inscription ou adresse de la boîte) */
add_filter( 'authenticate', function ( $user, $username = '', $password = '' ) {
	if ( $user instanceof WP_User && mciel_est_compte_envoi( $user ) ) {
		return new WP_Error( 'mciel_envoi', __( '<strong>Compte d\'envoi</strong> : ce compte sert uniquement à envoyer des e-mails, il ne peut pas se connecter au site.', 'mcie-ldap' ) );
	}
	return $user;
}, 200, 3 );
/* Session déjà ouverte (avant la mise à jour) : fermée */
add_action( 'init', function () {
	if ( is_user_logged_in() && mciel_est_compte_envoi( wp_get_current_user() ) ) { wp_logout(); }
}, 1 );

/* Aucun droit WordPress, quel que soit le rôle (y compris celui donné par un groupe protégé) */
add_filter( 'user_has_cap', function ( $all, $caps, $args, $user ) {
	return ( $user instanceof WP_User && mciel_est_compte_envoi( $user ) ) ? array() : $all;
}, 999, 4 );

/* Jamais réabonnés à la newsletter */
add_filter( 'mcienl_peut_abonner', function ( $ok, $email ) {
	$l = strtolower( (string) strtok( (string) $email, '@' ) );
	return ( $ok && ! ( mciel_uid_envoi( $l ) && strtolower( substr( strrchr( (string) $email, '@' ), 1 ) ) === mciel_envoi_domaine() ) );
}, 10, 2 );

/** Mot de passe aléatoire conforme à toutes les politiques courantes (24 caractères, 4 familles) */
function mciel_envoi_mdp() {
	$p = wp_generate_password( 20, false ) . wp_rand( 10, 99 ) . '#';
	return str_shuffle( $p . chr( wp_rand( 65, 90 ) ) . chr( wp_rand( 97, 122 ) ) );
}

/**
 * Crée (si $creer) puis met en conformité un compte d'envoi. Retourne array( lignes de rapport ) ; WP_Error si l'annuaire est injoignable.
 * $mdp_neuf : génère et applique un nouveau mot de passe (affiché une fois).
 */
function mciel_envoi_conformer( $uid, $creer = true, $mdp_neuf = false ) {
	$uid  = strtolower( $uid );
	$def  = mciel_envoi_comptes()[ $uid ] ?? null;
	if ( ! $def ) { return new WP_Error( 'mciel_envoi', 'Compte d\'envoi inconnu : ' . $uid ); }
	list( $nom, $recoit ) = $def;
	$dom  = mciel_envoi_domaine();
	$mail = $uid . '@' . $dom;
	$log  = array();
	$pass = '';

	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return $conn; }
	$e = mciel_find_user( $conn, $uid );
	ldap_unbind( $conn );

	/* 1. Création dans l'annuaire + compte du site (même chemin que « Nouveau compte ») */
	if ( ! $e ) {
		if ( ! $creer ) { return array( $uid . ' : absent de l\'annuaire (non créé)' ); }
		$autre = email_exists( $mail );
		if ( $autre && ( ! ( $ou = get_userdata( $autre ) ) || strtolower( $ou->user_login ) !== $uid ) ) { return array( $uid . ' : l\'adresse ' . $mail . ' appartient déjà au compte du site « ' . ( $ou ? $ou->user_login : '#' . $autre ) . ' » : changez son adresse ou reliez-le, puis relancez.' ); }
		$pass = mciel_envoi_mdp();
		$r = mciel_provision_signup(
			array( 'login' => $uid, 'prenom' => $nom, 'nom' => '', 'email' => $mail, 'profil' => 'personnel', 'type_compte' => 'etablissement', 'entreprise' => mciel_envoi_entreprise(), 'structure' => '' ),
			$pass,
			array( 'admin' => true, 'no_check' => true )
		);
		if ( is_wp_error( $r ) ) { return array( $uid . ' : création refusée — ' . wp_strip_all_tags( $r->get_error_message() ) ); }
		if ( ! empty( $r['pending'] ) || empty( $r['uid'] ) ) { return array( $uid . ' : l\'adresse ' . $mail . ' appartient déjà à un compte local du site : reliez-le d\'abord.' ); }
		$log[] = $uid . ' : compte créé dans l\'annuaire et sur le site (' . $mail . ')';
	}

	$wp = mciel_wp_user_for( $uid );
	if ( ! $wp ) { return array_merge( $log, array( $uid . ' : compte de l\'annuaire présent mais pas encore relié au site (aucune connexion) : utilisez « Nouveau compte » ou reliez-le, puis relancez.' ) ); }

	/* 2. Nouveau mot de passe éventuel */
	if ( $mdp_neuf && '' === $pass ) {
		$p = mciel_envoi_mdp();
		$r = mciel_ldap_set_password( $wp, $p );
		if ( is_wp_error( $r ) ) { $log[] = $uid . ' : mot de passe non modifié — ' . wp_strip_all_tags( $r->get_error_message() ); }
		else { $pass = $p; wp_set_password( wp_generate_password( 32, true, true ), $wp->ID ); }
	}

	/* 3. Fiche du site : nom, profil, école, entreprise, aucune expiration */
	mciel_syncing( true );
	wp_update_user( array( 'ID' => $wp->ID, 'first_name' => $nom, 'last_name' => '', 'display_name' => $nom, 'nickname' => $uid ) );
	mciel_syncing( false );
	if ( function_exists( 'mcie_promo_set' ) ) { mcie_promo_set( $wp->ID, 'personnel' ); } else { update_user_meta( $wp->ID, 'mcie_promo', 'personnel' ); }
	delete_user_meta( $wp->ID, 'mcie_ecole' );
	update_user_meta( $wp->ID, 'mcie_compte_envoi', 1 );
	mciel_entreprise_set( $wp->ID, mciel_envoi_entreprise() );
	foreach ( array( 'mciel_expire_le', 'mciel_expire_desactive', 'mciel_essai_fin', 'mciel_essai_desactive', 'mciel_desactive' ) as $m ) { delete_user_meta( $wp->ID, $m ); }
	if ( function_exists( 'mciel_ldap_sans_expiration' ) ) { mciel_ldap_sans_expiration( $wp->ID ); }

	/* 4. Annuaire : nom, pas de shell, groupes */
	$conn = mciel_connect( true );
	if ( is_wp_error( $conn ) ) { return array_merge( $log, array( $uid . ' : annuaire injoignable — ' . $conn->get_error_message() ) ); }
	$ids = mciel_wp_ldap_ids( $wp->ID );
	if ( $ids ) {
		list( , $dn ) = $ids;
		@ldap_mod_replace( $conn, $dn, array( 'givenName' => $nom, 'displayName' => $nom, 'gecos' => mciel_ascii( $nom ), 'loginShell' => '/sbin/nologin' ) ); // phpcs:ignore
		$groups = mciel_ldap_groups( $conn );
		$garde  = array( mciel_envoi_groupe(), mciel_groupe_entreprises(), mciel_groupe_entreprise( mciel_envoi_entreprise() ) );
		$retires = array(); $proteges = array();
		foreach ( mciel_user_groups( $groups, $uid, $dn ) as $cn ) {
			if ( in_array( $cn, $garde, true ) ) { continue; }
			if ( mciel_group_protected( $cn ) ) { $proteges[] = $cn; continue; }
			if ( true === mciel_ent_membre( $conn, $groups, $cn, $uid, $dn, false ) ) { $retires[] = $cn; }
		}
		$r = mciel_ent_membre( $conn, $groups, mciel_envoi_groupe(), $uid, $dn, true, 'Comptes d\'envoi seul (contact, newsletter, noreply) : aucune application (géré par ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ')' );
		mciel_ent_appliquer( $conn, $groups, $wp->ID, true );
		if ( $retires ) { $log[] = $uid . ' : retiré des groupes ' . implode( ', ', $retires ); }
		if ( $proteges ) { $log[] = $uid . ' : ⚠ encore membre du groupe protégé ' . implode( ', ', $proteges ) . ' — à retirer dans DSM (Panneau de configuration › Groupe)'; }
		if ( is_wp_error( $r ) ) { $log[] = $uid . ' : groupe ' . mciel_envoi_groupe() . ' — ' . $r->get_error_message(); }
		mciel_refresh_user( $conn, $uid, $dn );
	}
	ldap_unbind( $conn );

	/* 5. Newsletter : désabonné (inscription et boîte) */
	if ( function_exists( 'mciel_nl_definir' ) ) { mciel_nl_definir( $wp->user_email, false ); if ( strtolower( $wp->user_email ) !== $mail ) { mciel_nl_definir( $mail, false ); } }

	/* 6. Boîte mail : créée / liée, nom, entreprise, envoi seul, réception */
	if ( function_exists( 'mciel_lot_mail_dispo' ) && mciel_lot_mail_dispo() ) {
		$b = mciel_lot_boite( get_userdata( $wp->ID ), $dom, 'ldap' );
		if ( is_wp_error( $b ) ) { $log[] = $uid . ' : boîte mail — ' . $b->get_error_message(); }
		else {
			$box = function_exists( 'mwm_user_by_email' ) ? mwm_user_by_email( $mail ) : null;
			if ( ! $box && function_exists( 'mwm_user_boxes_for_wp' ) ) { $bx = mwm_user_boxes_for_wp( $wp->ID, false ); $box = $bx ? mwm_user_get( (int) $bx[0]['id'] ) : null; }
			if ( $box ) {
				if ( function_exists( 'mwm_user_update' ) && $box['name'] !== $nom ) { mwm_user_update( (int) $box['id'], array( 'name' => $nom ) ); }
				$rg = function_exists( 'mwm_box_regles' ) ? mwm_box_regles( (int) $box['id'], array( 'organisation' => mciel_envoi_entreprise(), 'envoi_seul' => true, 'reception' => $recoit ) ) : new WP_Error( 'mwm', 'mettez à jour MCIE Webmail en 1.5.0' );
				$log[] = $uid . ' : boîte ' . $box['email'] . ( is_array( $b ) ? ' (' . $b['etat'] . ')' : '' ) . ' — envoi seul' . ( $recoit ? '' : ', sans réception' ) . ( is_wp_error( $rg ) ? ' ⚠ ' . $rg->get_error_message() : '' );
			}
		}
	} else {
		$log[] = $uid . ' : boîte mail non vérifiée (MCIE Webmail inactif ou serveur de messagerie injoignable)';
	}
	if ( '' !== $pass ) { $log[] = $uid . ' : MOT DE PASSE (site, annuaire, SMTP ' . $mail . ') : ' . $pass; }
	$log[] = $uid . ' : conforme — permanent, connexion au site refusée, aucun droit, entreprise ' . mciel_envoi_entreprise();
	return $log;
}

/** Tous les comptes d'envoi + comptes de la maison (entreprise) */
function mciel_envoi_tout( $creer = true, $mdp = array() ) {
	$log = array();
	foreach ( array_keys( mciel_envoi_comptes() ) as $uid ) {
		$r = mciel_envoi_conformer( $uid, $creer, in_array( $uid, (array) $mdp, true ) );
		$log = array_merge( $log, is_wp_error( $r ) ? array( $uid . ' : ' . $r->get_error_message() ) : $r );
	}
	foreach ( mciel_envoi_comptes_maison() as $login ) {
		$u = get_user_by( 'login', $login );
		if ( ! $u ) { continue; }
		$t = mciel_entreprise_set( $u->ID, mciel_envoi_entreprise() );
		$log[] = $login . ' : ' . ( '' !== $t ? $t : 'déjà rattaché à ' . mciel_envoi_entreprise() );
	}
	return $log;
}

/* Mise en conformité automatique (sans création ni mot de passe) une fois après la mise à jour */
add_action( 'admin_init', function () {
	if ( MCIEL_VERSION === get_option( 'mciel_envoi_v' ) || get_transient( 'mciel_envoi_essai' ) ) { return; }
	set_transient( 'mciel_envoi_essai', 1, HOUR_IN_SECONDS );
	$log = mciel_envoi_tout( false );
	update_option( 'mciel_envoi_v', MCIEL_VERSION, false );
	update_option( 'mciel_envoi_journal', array( time(), $log ), false );
} );

/* Traitement du panneau (avant le gestionnaire principal) */
add_action( 'template_redirect', function () {
	if ( ! get_query_var( 'mciel_comptes' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! function_exists( 'mciel_comptes_can' ) || ! mciel_comptes_can() ) { return; }
	$do = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ); // phpcs:ignore
	if ( ! in_array( $do, array( 'comptes_envoi', 'ent_tous' ), true ) ) { return; }
	check_admin_referer( 'mciel_comptes' );
	@set_time_limit( 300 ); // phpcs:ignore
	if ( 'ent_tous' === $do ) {
		$r = mciel_ent_tous();
		if ( is_wp_error( $r ) ) { mciel_comptes_back( array( 'onglet' => 'comptes' ), $r->get_error_message(), 'err' ); }
		mciel_lot_rapport( 'Groupes entreprise et école', $r['lignes'] ? $r['lignes'] : array( 'Tous les comptes étaient déjà à jour.' ) );
		mciel_comptes_back( array( 'onglet' => 'comptes' ), $r['n'] . ' compte(s) mis à jour (groupes entreprise / école).' );
	}
	$mdp = array_map( 'sanitize_key', (array) wp_unslash( $_POST['mdp'] ?? array() ) ); // phpcs:ignore
	$log = mciel_envoi_tout( true, $mdp );
	update_option( 'mciel_envoi_journal', array( time(), array_values( array_filter( $log, function ( $l ) { return false === strpos( $l, 'MOT DE PASSE' ); } ) ) ), false );
	mciel_lot_rapport( 'Comptes d\'envoi (contact, newsletter, noreply)', $log );
	mciel_comptes_back( array( 'onglet' => 'comptes' ), 'Comptes d\'envoi créés ou mis en conformité : voir le rapport.' );
}, 5 );

/* Panneau dans Comptes et applications › Comptes */
add_action( 'mciel_comptes_panneaux', function ( $mciel_form ) {
	$j = (array) get_option( 'mciel_envoi_journal', array() );
	?>
	<form method="post" class="panel" id="mciel-comptes-envoi"><?php $mciel_form( 'comptes_envoi', '', 'comptes' ); ?>
		<h2>Comptes d'envoi : contact, newsletter, noreply</h2>
		<p class="muted">Comptes qui servent uniquement à envoyer des e-mails : jamais d'expiration, connexion au site refusée, aucun droit ni application, entreprise <?php echo esc_html( mciel_envoi_entreprise() ); ?>, boîte @<?php echo esc_html( mciel_envoi_domaine() ); ?> « envoi seul » (lecture refusée). Personne ne peut écrire à noreply@. Les comptes absents sont créés (annuaire + site + boîte) avec un mot de passe aléatoire, affiché une seule fois dans le rapport.</p>
		<ul class="mciel-checks">
		<?php foreach ( mciel_envoi_comptes() as $u => $d ) : $w = mciel_wp_user_for( $u ); ?>
			<li><b><?php echo esc_html( $u . '@' . mciel_envoi_domaine() ); ?></b> — <?php echo $w ? '<span class="mciel-state on">présent</span>' : '<span class="mciel-state essai">à créer</span>'; ?><?php echo $d[1] ? '' : ' · sans réception'; ?>
				<?php if ( $w ) : ?><label style="margin-left:1em"><input type="checkbox" name="mdp[]" value="<?php echo esc_attr( $u ); ?>"> nouveau mot de passe</label><?php endif; ?></li>
		<?php endforeach; ?>
		</ul>
		<p><button class="btn primary">Créer / mettre en conformité</button></p>
		<?php if ( ! empty( $j[1] ) ) : ?><details><summary class="muted">Dernière mise en conformité : <?php echo esc_html( wp_date( 'd/m/Y H:i', (int) $j[0] ) ); ?></summary><ul class="mciel-small"><?php foreach ( (array) $j[1] as $l ) { echo '<li>' . esc_html( $l ) . '</li>'; } ?></ul></details><?php endif; ?>
		<p class="muted mciel-small">Côté serveur de messagerie : lancez une fois <code>sudo bash envoi-seul.sh</code> (dossier de l'extension MCIE Webmail) pour que Dovecot refuse la lecture et Postfix les messages adressés à noreply@. Dans DSM, refusez toutes les applications au groupe « <?php echo esc_html( mciel_envoi_groupe() ); ?> ».</p>
	</form>
	<form method="post" class="panel"><?php $mciel_form( 'ent_tous', '', 'comptes' ); ?>
		<h2>Groupes entreprise et école</h2>
		<p class="muted">Place chaque compte dans « <?php echo esc_html( mciel_groupe_entreprises() ); ?> » et « entreprise-&lt;nom&gt; » s'il a une entreprise, dans « <?php echo esc_html( mciel_groupe_ecoles() ); ?> » et « etab-&lt;établissement&gt; » s'il a une école, et écrit l'entreprise dans l'attribut « o » de l'annuaire. Les groupes absents sont créés. Ensuite, c'est automatique à chaque changement.</p>
		<p><button class="btn">Mettre à jour tous les comptes</button></p>
	</form>
	<?php
} );

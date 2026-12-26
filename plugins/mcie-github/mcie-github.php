<?php
/**
 * Plugin Name:       MCIE GitHub
 * Description:       Ajoute un bouton GitHub dans l'en-tête d'inframcie.fr, connecté ou non, ajuste les boutons voisins, ajoute le lien GitHub en pied de page et dans les contenus qui parlent de GitHub, et crée l'article de présentation.
 * Version:           1.7.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Serge Martins
 * License:           GPL-2.0-or-later
 * Text Domain:       mcie-github
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/espaces.php';
require_once __DIR__ . '/accueil.php';

function mcie_gh_reglages() {
	return wp_parse_args(
		(array) get_option( 'mcie_github', array() ),
		array( 'url' => 'https://github.com/mcie-project', 'texte' => 'GitHub', 'reduire' => 1, 'encart' => 1, 'maison' => 1, 'visio' => 1, 'espaces' => 1 )
	);
}

function mcie_gh_icone() {
	return '<svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27s1.36.09 2 .27c1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8z"/></svg>';
}

/** Le bouton. Le texte reste lisible par les lecteurs d'écran. */
function mcie_gh_bouton() {
	$r = mcie_gh_reglages();
	if ( ! $r['url'] ) {
		return '';
	}
	return '<a class="btn nav-ticket nav-github" href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener" title="' . esc_attr__( 'Voir les projets sur GitHub (nouvel onglet)', 'mcie-github' ) . '">'
		. mcie_gh_icone()
		. '<span>' . esc_html( $r['texte'] ) . '</span></a>';
}

/**
 * Place le bouton à la fin du menu principal, juste après la liste des liens.
 * Le menu du thème change selon la connexion : on vise donc le <nav id="primary-nav">, présent dans les deux cas.
 */
function mcie_gh_inserer( $html ) {
	$page = mcie_gh_encart( mcie_gh_accueil( mcie_gh_pied( mcie_gh_menu( mcie_gh_maison( mcie_gh_sans_visio( $html ) ) ) ) ) );
	return mcie_gh_nouveautes( mcie_gh_espaces( $page ) );
}

/** Page d'accueil : bouton à côté des boutons du haut de page (Essayer, Connexion, Voir les offres). */
function mcie_gh_accueil( $html ) {
	$r = mcie_gh_reglages();
	if ( ! $r['url'] || ! is_front_page() || preg_match( '~<a\b[^>]*\bgh-accueil\b~', $html ) ) {
		return $html;
	}
	$main  = strpos( $html, '<main' );
	$btns  = false === $main ? false : strpos( $html, '<div class="btns">', $main );
	$fin   = false === $btns ? false : strpos( $html, '</div>', $btns );
	$icone = mcie_gh_icone();
	return false === $fin ? $html : substr_replace( $html, '<a class="btn gh-accueil" href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener">' . $icone . esc_html__( 'Nos projets sur GitHub', 'mcie-github' ) . '</a>', $fin, 0 );
}

/**
 * Retire le bouton Visioconférence de l'en-tête : boutons, et rubrique de premier niveau.
 * L'entrée du sous-menu Applications est conservée.
 */
function mcie_gh_sans_visio( $html ) {
	if ( ! mcie_gh_reglages()['visio'] || ! preg_match( '~<header\b[^>]*\bclass="top\b[^"]*"[^>]*>.*?</header>~s', $html, $tete, PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}
	$bloc = preg_replace_callback(
		'~<li\b[^>]*>\s*<a\b[^>]*>(?:(?!</a>).)*</a>\s*</li>~s',
		function ( $m ) use ( $tete ) {
			$avant  = substr( $tete[0][0], 0, $m[0][1] );
			$niveau = preg_match_all( '~<ul\b~', $avant ) - substr_count( $avant, '</ul>' );
			return 1 === $niveau && false !== stripos( $m[0][0], 'visio' ) ? '' : $m[0][0];
		},
		$tete[0][0],
		-1,
		$nb,
		PREG_OFFSET_CAPTURE
	);
	$bloc = preg_replace_callback(
		'~<(a|button)\b[^>]*\bclass="[^"]*\bbtn\b[^"]*"[^>]*>.*?</\1>~s',
		function ( $m ) {
			return false !== stripos( $m[0], 'visio' ) ? '' : $m[0];
		},
		(string) $bloc
	);
	return $bloc ? substr_replace( $html, $bloc, $tete[0][1], strlen( $tete[0][0] ) ) : $html;
}

/**
 * Remplace la rubrique « Accueil » du menu par une petite maison et retire l'autre maison de l'en-tête.
 * Si le menu connecté n'a pas de rubrique Accueil, la maison est ajoutée au début.
 */
function mcie_gh_maison( $html ) {
	if ( ! mcie_gh_reglages()['maison'] || false !== strpos( $html, 'gh-maison"' ) || ! preg_match( '~<nav\b[^>]*(?:\bid="primary-nav"|\bmain-nav\b)[^>]*>.*?</nav>~s', $html, $nav, PREG_OFFSET_CAPTURE ) ) {
		return $html;
	}
	$dedans = '<svg class="gh-maison" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11 12 3l9 8"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg><span class="gh-maison-texte">Accueil</span>';
	$bloc   = preg_replace( '~(<a\b[^>]*)>\s*(?:<span[^>]*>)?\s*Accueil\s*(?:</span>)?\s*</a>~u', '$1 title="Accueil">' . $dedans . '</a>', $nav[0][0], 1, $fait );
	if ( ! $fait ) {
		$bloc = preg_replace( '~(<ul\b[^>]*>)~', '$1<li class="menu-item"><a href="' . esc_url( home_url( '/' ) ) . '" title="Accueil">' . $dedans . '</a></li>', $nav[0][0], 1, $fait );
	}
	if ( ! $fait || ! $bloc ) {
		return $html; // Rien n'est retiré si la nouvelle maison n'a pas pu être placée.
	}
	$html = substr_replace( $html, $bloc, $nav[0][1], strlen( $nav[0][0] ) );
	return preg_replace( '~<a\b[^>]*\bclass="[^"]*\bhome-btn\b[^"]*"[^>]*>.*?</a>\s*~s', '', $html, 1 );
}

/** Lien dans la première liste du pied de page, sur toutes les pages. */
function mcie_gh_pied( $html ) {
	$debut = strpos( $html, '<footer class="site-footer"' );
	if ( false === $debut || false !== strpos( $html, '<li class="mcie-gh-pied"' ) ) {
		return $html;
	}
	// Colonne « Intranet » de préférence, sinon la première liste.
	$titre = strpos( $html, '<h4>Intranet</h4>', $debut );
	$fin   = strpos( $html, '</ul>', false === $titre ? $debut : $titre );
	$r     = mcie_gh_reglages();
	return false === $fin || ! $r['url'] ? $html : substr_replace( $html, '<li class="mcie-gh-pied"><a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'GitHub officiel', 'mcie-github' ) . '</a></li>', $fin, 0 );
}

/** Encart en bas de chaque page ou article dont le contenu parle de GitHub, y compris les portails et l'actualité. */
function mcie_gh_encart( $html ) {
	$r = mcie_gh_reglages();
	if ( ! $r['encart'] || ! $r['url'] || ! ( is_singular() || is_front_page() ) || false !== strpos( $html, '<aside class="wrap mcie-gh-encart"' ) ) {
		return $html;
	}
	$debut = strpos( $html, '<main' );
	$fin   = strrpos( $html, '</main>' );
	if ( false === $debut || false === $fin ) {
		return $html;
	}
	$texte = wp_strip_all_tags( substr( $html, $debut, $fin - $debut ) );
	if ( ! is_front_page() && false === stripos( $texte, 'github' ) ) {
		return $html;
	}
	$article = get_permalink( (int) get_option( 'mcie_github_article' ) );
	$bloc    = '<aside class="wrap mcie-gh-encart"><p><strong>' . esc_html__( 'Le GitHub officiel de l’intranet', 'mcie-github' ) . '</strong><br>'
		. esc_html__( 'Les projets de Serge Martins, créateur d’inframcie.fr, sont sur GitHub : extensions WordPress, applications pour Debian 13 et serveurs de jeux.', 'mcie-github' ) . '</p><p><a class="btn" href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ouvrir GitHub', 'mcie-github' ) . '</a>'
		. ( $article && get_queried_object_id() !== (int) get_option( 'mcie_github_article' ) ? ' <a href="' . esc_url( $article ) . '">' . esc_html__( 'Découvrir les projets', 'mcie-github' ) . '</a>' : '' ) . '</p></aside>';
	return substr_replace( $html, $bloc, $fin, 0 );
}

function mcie_gh_menu( $html ) {
	// La feuille de style contient aussi « nav-github » : on cherche la balise du bouton, pas le mot.
	if ( preg_match( '~<a\b[^>]*\bnav-github\b~', $html ) ) {
		return $html;
	}
	$bouton = mcie_gh_bouton();
	if ( preg_match( '~<nav\b[^>]*(?:\bid="primary-nav"|\bmain-nav\b)[^>]*>.*?</nav>~s', $html, $nav, PREG_OFFSET_CAPTURE ) ) {
		$bloc  = $nav[0][0];
		$fin   = strrpos( $bloc, '</ul>' );
		$place = false !== $fin ? $fin + 5 : strlen( $bloc ) - 6;
		return substr_replace( $html, substr_replace( $bloc, $bouton, $place, 0 ), $nav[0][1], strlen( $nav[0][0] ) );
	}
	// En-tête sans menu : à côté des outils.
	$outil = strpos( $html, '<!--mcie-tool-->' );
	return false === $outil ? $html : substr_replace( $html, $bouton, $outil, 0 );
}

add_action(
	'template_redirect',
	function () {
		if ( ! is_feed() && ! is_robots() && ! wp_doing_ajax() ) {
			ob_start( 'mcie_gh_inserer' );
		}
	},
	5
);

add_action(
	'wp_head',
	function () {
		$r = mcie_gh_reglages();
		// Bouton GitHub : contour simple, pour ne pas concurrencer les boutons d'action.
		$css = '.top .main-nav a.nav-github{background:transparent;color:var(--fg,inherit);border:1px solid var(--line,currentColor)}'
			. '.top .main-nav a.nav-github:hover,.top .main-nav a.nav-github:focus-visible{background:var(--surface-2,transparent);color:var(--fg,inherit);border-color:currentColor;filter:none}';
		$css .= '.mcie-gh-encart{display:flex;flex-wrap:wrap;gap:12px 24px;align-items:center;justify-content:space-between;margin-top:32px;margin-bottom:32px;padding:18px 20px;border:1px solid var(--line,#8888);border-radius:12px;box-sizing:border-box}.mcie-gh-encart p{margin:0}.mcie-gh-encart .btn{margin-right:12px}.gh-accueil svg{width:18px;height:18px;flex:none}.gh-maison{width:18px;height:18px;flex:none}@media (min-width:961px){.gh-maison-texte{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}}';
		if ( $r['reduire'] ) {
			// Les règles mobiles du thème (moins de 961 px) ne changent pas.
			$css .= '@media (min-width:961px){'
				. '.top .wrap .main-nav a.nav-ticket,.top .wrap a.header-connexion{height:30px;min-height:30px;padding:0 8px;margin:0 0 0 5px;font-size:12px;line-height:1;gap:5px;border-radius:8px;box-sizing:border-box;white-space:nowrap}'
				. '.top .wrap .main-nav a.nav-ticket::before{display:none}'
				. '.top .wrap .main-nav a.nav-ticket svg,.top .wrap a.header-connexion svg{width:14px;height:14px}}'
				// Écrans moyens : icône seule, le texte reste pour les lecteurs d'écran.
				. '@media (min-width:961px) and (max-width:1399px){'
				. '.top .wrap .main-nav a.nav-ticket:not(.mcie-ticket-btn),.top .wrap a.header-connexion{width:30px;padding:0;display:inline-flex;align-items:center;justify-content:center;gap:0;position:relative}'
				. '.top .wrap .main-nav a.nav-ticket:not(.mcie-ticket-btn) span,.top .wrap a.header-connexion span{display:block;position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}}';
			// Barre trop pleine (menu connecté plus long) : le script ci-dessous ajoute ces classes, une par une.
			$ico = function ( $sel ) {
				return $sel . '{width:30px;padding:0;gap:0;justify-content:center;position:relative}' . implode( ' span,', explode( ',', $sel ) ) . ' span{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}';
			};
			// Le bouton ticket est le plus grand et le dernier à se réduire.
			$css .= '@media (min-width:961px){.top .wrap .main-nav a.mcie-ticket-btn{height:36px;min-height:36px;width:auto;padding:0 14px;font-size:14px;gap:7px}.top .wrap .main-nav a.mcie-ticket-btn span{display:inline;position:static;width:auto;height:auto;clip-path:none}.top .wrap .main-nav a.mcie-ticket-btn svg{width:17px;height:17px}'
				. $ico( '.top.gh-1 .wrap .main-nav a.nav-ticket:not(.mcie-ticket-btn),.top.gh-1 .wrap a.header-connexion' )
				. '.top.gh-2 .wrap .main-nav .menu>li>a{padding:6px 5px;font-size:.8rem}'
				. $ico( '.top.gh-3 .wrap .main-nav a.mcie-ticket-btn' ) . '}';
		}
		echo '<style id="mcie-github-css">' . $css . "</style>\n"; // phpcs:ignore -- CSS fixe.
	},
	99
);

add_action(
	'admin_menu',
	function () {
		add_options_page( 'MCIE GitHub', 'MCIE GitHub', 'manage_options', 'mcie-github', 'mcie_gh_page' );
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'mcie_github',
			'mcie_github',
			array(
				'sanitize_callback' => function ( $v ) {
					$v = (array) $v;
					return array(
						'url'     => esc_url_raw( $v['url'] ?? '', array( 'https' ) ),
						'texte'   => sanitize_text_field( $v['texte'] ?? '' ) ?: 'GitHub',
						'reduire' => empty( $v['reduire'] ) ? 0 : 1,
						'encart'  => empty( $v['encart'] ) ? 0 : 1,
						'maison'  => empty( $v['maison'] ) ? 0 : 1,
						'visio'   => empty( $v['visio'] ) ? 0 : 1,
						'espaces' => empty( $v['espaces'] ) ? 0 : 1,
					);
				},
			)
		);
	}
);

function mcie_gh_page() {
	$r = mcie_gh_reglages();
	?>
	<div class="wrap"><h1>MCIE GitHub</h1>
	<form method="post" action="options.php"><?php settings_fields( 'mcie_github' ); ?>
	<table class="form-table">
		<tr><th><label for="gh-url">Adresse GitHub</label></th><td><input id="gh-url" class="regular-text" type="url" name="mcie_github[url]" value="<?php echo esc_attr( $r['url'] ); ?>"></td></tr>
		<tr><th><label for="gh-texte">Texte du bouton</label></th><td><input id="gh-texte" name="mcie_github[texte]" value="<?php echo esc_attr( $r['texte'] ); ?>"></td></tr>
		<tr><th>Autres boutons</th><td><label><input type="checkbox" name="mcie_github[reduire]" value="1" <?php checked( $r['reduire'] ); ?>> Agrandir Créer un ticket, réduire Essai gratuit et Connexion</label></td></tr>
		<tr><th>Accueil</th><td><label><input type="checkbox" name="mcie_github[maison]" value="1" <?php checked( $r['maison'] ); ?>> Remplacer « Accueil » par une petite maison dans le menu</label></td></tr>
		<tr><th>Visioconférence</th><td><label><input type="checkbox" name="mcie_github[visio]" value="1" <?php checked( $r['visio'] ); ?>> Retirer le bouton Visioconférence de la barre (l’application reste dans Applications)</label></td></tr>
		<tr><th>Vocabulaire</th><td><label><input type="checkbox" name="mcie_github[espaces]" value="1" <?php checked( $r['espaces'] ); ?>> Afficher « espace » à la place de « portail » sur tout le site</label></td></tr>
		<tr><th>Contenus</th><td><label><input type="checkbox" name="mcie_github[encart]" value="1" <?php checked( $r['encart'] ); ?>> Ajouter un encart aux pages et articles qui parlent de GitHub</label></td></tr>
		<tr><th>Article</th><td><?php $a = (int) get_option( 'mcie_github_article' ); echo $a && get_post( $a ) ? '<a href="' . esc_url( get_edit_post_link( $a ) ) . '">Modifier l’article de présentation</a>' : 'Article supprimé.'; ?></td></tr>
	</table><?php submit_button(); ?></form></div>
	<?php
}

/** Projets présentés dans l'article : groupe => dépôt => [nom, texte]. */
function mcie_gh_projets() {
	return array(
		'Extensions WordPress : comptes et accès' => array(
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-ldap' => array( 'MCIE LDAP', 'Connexion à WordPress avec les comptes Active Directory ou LDAP Synology : création automatique des comptes, synchronisation et groupes convertis en rôles.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-acces-prive' => array( 'MCIE Accès privé', 'Site réservé aux inscrits, avec un essai gratuit de 15 jours sans carte bleue et un formulaire d’inscription.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-essai-lecture' => array( 'MCIE Essai lecture', 'Pendant l’essai, le site se consulte sans téléchargement : les boutons des PDF et des guides sont grisés.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-regles-acces' => array( 'MCIE Règles d’accès', 'Durée des comptes appliquée dans l’annuaire LDAP, avec un aperçu avant l’application.' ),
		),
		'Extensions WordPress : travail en équipe' => array(
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-assistance' => array( 'MCIE Assistance', 'Assistance par tickets dans le site : demandes et incidents, échanges avec les techniciens, niveaux 1 à 3 et notifications par e-mail.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-kanban' => array( 'MCIE Kanban', 'Gestion de projets en tableaux dans WordPress : colonnes avec limite de travail en cours, couloirs, sous-tâches, fichiers, calendrier et statistiques.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-visio' => array( 'MCIE Visio', 'Visioconférence intégrée au site : réunions immédiates, planifiées ou récurrentes, salle d’attente, invités externes et accès par groupes LDAP.' ),
		),
		'Extensions WordPress : e-mails' => array(
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-webmail' => array( 'MCIE Webmail', 'Webmail dans le site et administration d’un serveur Postfix et Dovecot : domaines, boîtes, alias et quotas.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-newsletter' => array( 'MCIE Newsletter', 'Newsletter avec double confirmation par e-mail, thèmes au choix, désinscription en un clic, envoi par lots et serveur SMTP.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-prospection' => array( 'MCIE Prospection', 'Campagnes d’e-mails vers des contacts et des établissements : import CSV, segments, message de test, envoi par lots et suivi.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-mailblock' => array( 'MCIE Mail Block', 'Blocage des messages indésirables des formulaires et des e-mails du site, par adresse IP, e-mail ou nom.' ),
		),
		'Extensions WordPress : cours, contenus et outils' => array(
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-devoirs' => array( 'MCIE Devoirs', 'Devoirs attribués à des élèves, des groupes ou des espaces de cours, dépôt des copies et notes.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-contenu' => array( 'MCIE Contenu', 'Structure des extensions qui portent les PDF et les schémas des articles, avec trois archives.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-guides-en-ligne' => array( 'MCIE Guides en ligne', 'Mise en ligne de guides à partager, lisibles sans connexion, avec liens cliquables et PDF.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-stats' => array( 'MCIE Stats', 'Statistiques du site : visites en temps réel, provenance, pays, appareils, téléchargements, recherches et pages introuvables.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-cache' => array( 'MCIE Cache', 'Cache du navigateur, compression et nettoyage en un clic, sans jamais garder les pages privées.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-secours-redirection' => array( 'MCIE Secours', 'Redirection des visiteurs vers un site de secours quand le site principal est en panne ou en maintenance.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-github' => array( 'MCIE GitHub', 'Bouton GitHub dans l’en-tête et le pied de page du site, et article de présentation des dépôts.' ),
			'app-wordpress/mcie-wp-plugin/tree/main/plugins/mcie-smportfolio-admin' => array( 'MCIE SMPortfolio', 'Connexion unique entre l’intranet et ce portfolio, avec des liens signés à usage unique.' ),
		),
		'Serveurs et applications pour Debian 13' => array(
			'app-debian/mcie-server'      => array( 'MCIE Server', 'Le successeur de NethServer 7 sous Debian 13 : fichiers, domaine, pare-feu, VPN, sauvegardes et applications, administrés depuis un portail web.' ),
			'app-debian/mcie-mail'        => array( 'MCIE Mail', 'Un serveur de messagerie complet : Postfix, Dovecot, antispam, webmail, portail d’administration et ISO d’installation.' ),
			'app-debian/mcie-itsm'        => array( 'MCIE ITSM', 'L’assistance par tickets et le parc informatique.' ),
			'app-debian/mcie-supervision' => array( 'MCIE Supervision', 'La surveillance des serveurs, du réseau et des sites web.' ),
			'app-debian/mcie-kanban'      => array( 'MCIE Kanban', 'La gestion de projets et de tâches en tableaux.' ),
			'app-debian/mcie-visio'       => array( 'MCIE Visio', 'La visioconférence dans le navigateur.' ),
			'app-debian/mcie-cloud'       => array( 'MCIE Cloud', 'Les fichiers, agendas et contacts.' ),
		),
		'Serveurs de jeux'              => array(
			'app-debian/mcie-ark-server-manager'     => array( 'MCIE ARK Server Manager', 'Un serveur dédié ARK: Survival Evolved avec un panneau web en français.' ),
			'app-debian/mcie-7d2d-manager'           => array( 'MCIE 7D2D Manager', 'Un serveur dédié 7 Days to Die, avec tous ses réglages traduits en français.' ),
			'app-debian/mcie-gtarp-manager'          => array( 'MCIE GTA RP Manager', 'Un serveur GTA RP (FiveM) avec txAdmin, MariaDB et un panneau web en français.' ),
			'app-debian/mcie-dedicated-server-vol-1' => array( 'MCIE Dedicated Server Volume 1', 'Les trois serveurs de jeu réunis sur une seule machine Debian 13.' ),
		),
	);
}

/** Contenu de l'article de présentation. */
function mcie_gh_article_contenu() {
	$gh = 'https://github.com/mcie-project';
	$p  = function ( $t ) { return "<!-- wp:paragraph -->\n<p>$t</p>\n<!-- /wp:paragraph -->\n\n"; };
	$h  = function ( $t ) { return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">$t</h2>\n<!-- /wp:heading -->\n\n"; };
	$liste = '';
	foreach ( mcie_gh_projets() as $groupe => $projets ) {
		$li = '';
		foreach ( $projets as $depot => $projet ) {
			$li .= "<!-- wp:list-item -->\n<li><strong><a href=\"https://github.com/$depot\" target=\"_blank\" rel=\"noopener\">{$projet[0]}</a></strong> : {$projet[1]}</li>\n<!-- /wp:list-item -->\n";
		}
		$liste .= "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">$groupe</h3>\n<!-- /wp:heading -->\n\n<!-- wp:list -->\n<ul class=\"wp-block-list\">$li</ul>\n<!-- /wp:list -->\n\n";
	}
	$guide = esc_url( home_url( '/guide-github-complet/' ) );
	return $p( '<em>Article mis à jour le 26 décembre 2026.</em>' )
		. $p( 'Les projets de l’intranet ont leur compte GitHub officiel : <a href="' . $gh . '" target="_blank" rel="noopener">github.com/mcie-project</a>. Il est tenu par Serge Martins, créateur et administrateur d’inframcie.fr. On y trouve 19 extensions WordPress et 11 projets pour Debian 13, répartis dans deux organisations.' )
		. $h( 'Ce qui change' )
		. "<!-- wp:list -->\n<ul class=\"wp-block-list\">"
		. "<!-- wp:list-item -->\n<li><strong><a href=\"https://github.com/app-wordpress\" target=\"_blank\" rel=\"noopener\">App-WordPress</a></strong> : les extensions WordPress du site sont désormais publiques, chacune avec son code et son ZIP.</li>\n<!-- /wp:list-item -->\n"
		. "<!-- wp:list-item -->\n<li><strong><a href=\"https://github.com/app-debian\" target=\"_blank\" rel=\"noopener\">App-Debian</a></strong> : les serveurs, applications et serveurs de jeux pour Debian 13 sont regroupés dans leur propre organisation.</li>\n<!-- /wp:list-item -->\n"
		. "<!-- wp:list-item -->\n<li><strong><a href=\"$guide\">MCIE sur GitHub : le guide complet</a></strong> : 22 pages en PDF, avec des liens cliquables, pour savoir à quoi sert chaque projet et comment l’installer.</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->\n\n"
		. $h( 'À quoi sert GitHub' )
		. $p( 'GitHub est un site où l’on publie du code et où l’on suit ses évolutions. Chaque projet y a son dépôt : une page avec les fichiers, le mode d’emploi (README) et l’historique des versions.' )
		. $h( 'Les projets à découvrir' )
		. $liste
		. $h( 'Installer une extension WordPress' )
		. $p( 'Téléchargez son fichier dans le <a href="https://github.com/app-wordpress/mcie-wp-plugin/tree/main/zip" target="_blank" rel="noopener">dossier zip</a> du dépôt. Dans WordPress, ouvrez Extensions, Ajouter, Téléverser une extension, puis cliquez sur Activer. Sur un serveur, le <a href="https://github.com/mcie-project/app-wordpress" target="_blank" rel="noopener">script d’installation</a> fait la même chose en une commande.' )
		. $p( 'Les cours, guides et corrigés de l’intranet ne sont pas dans ces dépôts : ils restent réservés aux abonnés.' )
		. $h( 'Comment s’en servir pour vos cours' )
		. $p( 'En SISR, ces projets montrent comment assembler des services Linux réels : messagerie, annuaire, pare-feu, sauvegardes. En SLAM, vous pouvez lire le code des extensions WordPress du site, de portails web et de scripts, puis comparer avec vos propres travaux pratiques.' )
		. $p( 'Pour commencer, ouvrez un dépôt, lisez son README, puis parcourez les fichiers. Le bouton « Code » permet de télécharger le projet. Faites vos essais sur une machine virtuelle, jamais sur un serveur en service.' )
		. $h( 'Reconnaître le compte officiel' )
		. $p( 'L’adresse à retenir est <strong>github.com/mcie-project</strong>. Vous la retrouvez dans le menu et en bas de chaque page de l’intranet. Une question sur un projet ? <a href="' . esc_url( home_url( '/assistance/' ) ) . '">Créez un ticket d’assistance</a>.' );
}

/** Crée l'article une seule fois, à l'activation. S'il est supprimé ensuite, il n'est pas recréé. */
function mcie_gh_article() {
	if ( get_option( 'mcie_github_article' ) ) {
		mcie_gh_article_maj();
		return;
	}
	$cat = array();
	foreach ( array( 'Systèmes et réseaux', 'Actualité', 'Actualités' ) as $nom ) {
		$terme = get_term_by( 'name', $nom, 'category' );
		if ( $terme ) {
			$cat = array( (int) $terme->term_id );
			break;
		}
	}
	$auteur = get_user_by( 'login', 'serge.martins' );
	$id     = wp_insert_post(
		array(
			'post_title'    => 'Le GitHub officiel de l’intranet est en ligne',
			'post_name'     => 'github-officiel-intranet',
			'post_content'  => mcie_gh_article_contenu(),
			'post_excerpt'  => '19 extensions WordPress et 11 projets pour Debian 13 : les projets de Serge Martins, créateur d’inframcie.fr, sont sur GitHub, avec un guide complet.',
			'post_status'   => 'publish',
			'post_author'   => $auteur ? $auteur->ID : get_current_user_id(),
			'post_category' => $cat,
		)
	);
	if ( $id && ! is_wp_error( $id ) ) {
		update_option( 'mcie_github_article', $id );
		update_option( 'mcie_github_article_v', '1.7.2', false );
	}
}

/** 1.7.2 : met à jour une fois la liste des dépôts dans l'article existant. L'ancien texte reste dans les révisions. */
function mcie_gh_article_maj() {
	if ( '1.7.2' === get_option( 'mcie_github_article_v' ) ) {
		return;
	}
	update_option( 'mcie_github_article_v', '1.7.2', false );
	$a = get_post( (int) get_option( 'mcie_github_article' ) );
	if ( ! $a || 'trash' === $a->post_status ) {
		return;
	}
	wp_update_post( wp_slash( array(
		'ID'           => $a->ID,
		'post_content' => mcie_gh_article_contenu(),
		'post_excerpt' => '19 extensions WordPress et 11 projets pour Debian 13 : les projets de Serge Martins, créateur d’inframcie.fr, sont sur GitHub, avec un guide complet.',
	) ) );
}
register_activation_hook( __FILE__, 'mcie_gh_article' );
// Couvre aussi la mise à jour depuis la version 1.0.0, qui ne relance pas l'activation.
add_action(
	'admin_init',
	function () {
		if ( current_user_can( 'manage_options' ) && ! wp_doing_ajax() ) {
			mcie_gh_article(); // Crée l'article, ou le met à jour une fois.
		}
	}
);

/** Vérifie que la barre tient sur une ligne et réduit les boutons au besoin. */
add_action(
	'wp_footer',
	function () {
		if ( ! mcie_gh_reglages()['reduire'] ) {
			return;
		}
		?>
<script id="mcie-github-js">(function(){var h=document.querySelector('header.top'),n=document.getElementById('primary-nav');if(!h||!n){return}
function voir(e){return e.offsetWidth>0}
function deborde(){var m=[].filter.call(n.children,voir),d=m[m.length-1];if(!d){return false}var s=n.nextElementSibling;while(s&&!voir(s)){s=s.nextElementSibling}var p=n.previousElementSibling;while(p&&!voir(p)){p=p.previousElementSibling}
return (s&&d.getBoundingClientRect().right>s.getBoundingClientRect().left-3)||(p&&m[0].getBoundingClientRect().left<p.getBoundingClientRect().right-1)||document.documentElement.scrollWidth>document.documentElement.clientWidth+1}
function ajuster(){h.classList.remove('gh-1','gh-2','gh-3');if(innerWidth<961){return}for(var i=1;i<4&&deborde();i++){h.classList.add('gh-'+i)}}
ajuster();var t;addEventListener('resize',function(){clearTimeout(t);t=setTimeout(ajuster,120)});if(document.fonts&&document.fonts.ready){document.fonts.ready.then(ajuster)}})();</script>
		<?php
	},
	99
);

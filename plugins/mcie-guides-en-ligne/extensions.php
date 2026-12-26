<?php
/** Une page publique par extension : /extension/mcie-kanban/ (logo, description, code et ZIP sur GitHub). */
defined( 'ABSPATH' ) || exit;

function mcie_gel_extensions() {
	return array(
		'mcie-ldap' => array( 'MCIE LDAP', 'Connexion à WordPress avec les comptes Active Directory ou LDAP Synology : création automatique des comptes, synchronisation et groupes convertis en rôles.', array( 'LDAP', 'Active Directory', 'Synology' ) ),
		'mcie-assistance' => array( 'MCIE Assistance', 'Assistance par tickets dans le site : demandes et incidents, échanges avec les techniciens, niveaux 1 à 3 et notifications par e-mail.', array( 'Tickets', 'Helpdesk' ) ),
		'mcie-kanban' => array( 'MCIE Kanban', 'Gestion de projets en tableaux dans WordPress : colonnes avec limite de travail en cours, couloirs, sous-tâches, fichiers, calendrier et statistiques.', array( 'Kanban', 'Gestion de projet' ) ),
		'mcie-visio' => array( 'MCIE Visio', 'Visioconférence intégrée au site : réunions immédiates, planifiées ou récurrentes, salle d’attente, invités externes et accès par groupes LDAP.', array( 'Visioconférence', 'LDAP' ) ),
		'mcie-webmail' => array( 'MCIE Webmail', 'Webmail dans le site et administration d’un serveur Postfix et Dovecot : domaines, boîtes, alias et quotas.', array( 'Webmail', 'Postfix · Dovecot' ) ),
		'mcie-newsletter' => array( 'MCIE Newsletter', 'Newsletter avec double confirmation par e-mail, thèmes au choix, désinscription en un clic, envoi par lots et serveur SMTP.', array( 'Newsletter', 'RGPD', 'SMTP' ) ),
		'mcie-devoirs' => array( 'MCIE Devoirs', 'Devoirs attribués à des élèves, des groupes ou des espaces de cours, dépôt des copies et notes.', array( 'Pédagogie', 'Notes' ) ),
		'mcie-stats' => array( 'MCIE Stats', 'Statistiques du site : visites en temps réel, provenance, pays, appareils, téléchargements, recherches et pages introuvables.', array( 'Statistiques', 'Temps réel' ) ),
		'mcie-prospection' => array( 'MCIE Prospection', 'Campagnes d’e-mails vers des contacts et des établissements : import CSV, segments, message de test, envoi par lots et suivi.', array( 'E-mailing', 'CSV' ) ),
		'mcie-mailblock' => array( 'MCIE Mail Block', 'Blocage des messages indésirables des formulaires et des e-mails du site, par adresse IP, e-mail ou nom.', array( 'Antispam', 'Sécurité' ) ),
		'mcie-acces-prive' => array( 'MCIE Accès privé', 'Site réservé aux inscrits, avec un essai gratuit de 15 jours sans carte bleue et un formulaire d’inscription.', array( 'Accès', 'Inscription' ) ),
		'mcie-essai-lecture' => array( 'MCIE Essai lecture', 'Pendant l’essai, le site se consulte sans téléchargement : les boutons des PDF et des guides sont grisés.', array( 'Accès', 'Essai' ) ),
		'mcie-regles-acces' => array( 'MCIE Règles d’accès', 'Durée des comptes appliquée dans l’annuaire LDAP, avec un aperçu avant l’application.', array( 'LDAP', 'Comptes' ) ),
		'mcie-cache' => array( 'MCIE Cache', 'Cache du navigateur, compression et nettoyage en un clic, sans jamais garder les pages privées.', array( 'Performance' ) ),
		'mcie-secours-redirection' => array( 'MCIE Secours', 'Redirection des visiteurs vers un site de secours quand le site principal est en panne ou en maintenance.', array( 'Continuité', 'Synology' ) ),
		'mcie-contenu' => array( 'MCIE Contenu', 'Structure des extensions qui portent les PDF et les schémas des articles, avec trois archives.', array( 'Contenus', 'PDF' ) ),
		'mcie-guides-en-ligne' => array( 'MCIE Guides en ligne', 'Mise en ligne de guides à partager, lisibles sans connexion, avec liens cliquables et PDF.', array( 'Guides', 'PDF' ) ),
		'mcie-github' => array( 'MCIE GitHub', 'Bouton GitHub dans l’en-tête et le pied de page du site, et article de présentation des dépôts.', array( 'GitHub' ) ),
		'mcie-smportfolio-admin' => array( 'MCIE SMPortfolio', 'Connexion unique entre l’intranet et ce portfolio, avec des liens signés à usage unique.', array( 'Connexion unique', 'HMAC-SHA256' ) ),
	);
}

/** Affiche la page ou l'image demandée. Seules les extensions de la liste sont servies. */
function mcie_gel_page_extension( $cle, $methode ) {
	if ( ! preg_match( '~^extension/(mcie-[a-z-]+)(\.jpg)?$~', $cle, $m ) ) { return; }
	$liste = mcie_gel_extensions();
	if ( ! isset( $liste[ $m[1] ] ) ) { return; }
	list( $nom, $texte, $tags ) = $liste[ $m[1] ];
	while ( ob_get_level() > 0 ) { ob_end_clean(); }
	status_header( 200 );
	header( 'Cache-Control: public, max-age=3600' );
	header( 'X-Content-Type-Options: nosniff' );
	if ( ! empty( $m[2] ) ) {
		$image = __DIR__ . '/extensions/' . $m[1] . '.jpg';
		header( 'Content-Type: image/jpeg' );
		header( 'Content-Length: ' . filesize( $image ) );
		if ( 'HEAD' !== $methode ) { readfile( $image ); } // phpcs:ignore -- fichier fixe de l'extension
		exit;
	}
	header( 'Content-Type: text/html; charset=utf-8' );
	if ( 'HEAD' === $methode ) { exit; }
	$site  = rtrim( get_option( 'home' ), '/' );
	$url   = $site . '/extension/' . $m[1] . '/';
	$img   = $site . '/extension/' . $m[1] . '.jpg';
	$titre = $nom . ' : extension WordPress';
	$depot = 'https://github.com/app-wordpress/mcie-wp-plugin/tree/main/';
	$li    = '';
	foreach ( $tags as $t ) { $li .= '<li>' . esc_html( $t ) . '</li>'; }
	echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>' . esc_html( $titre ) . '</title><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="description" content="' . esc_attr( $texte ) . '"><link rel="canonical" href="' . esc_url( $url ) . '">'
		. '<meta property="og:type" content="website"><meta property="og:site_name" content="inframcie.fr"><meta property="og:title" content="' . esc_attr( $titre ) . '"><meta property="og:description" content="' . esc_attr( $texte ) . '"><meta property="og:url" content="' . esc_url( $url ) . '"><meta property="og:image" content="' . esc_url( $img ) . '"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="627"><meta name="twitter:card" content="summary_large_image">'
		. '<style>*{box-sizing:border-box}body{margin:0;min-height:100vh;background:#0b1220;color:#f2f5fc;font:18px/1.6 Inter,system-ui,sans-serif;display:flex;flex-direction:column;align-items:center;padding:24px 16px}main{width:100%;max-width:820px}img{display:block;width:100%;height:auto;border-radius:16px}h1{font-size:34px;line-height:1.2;margin:28px 0 12px}p{margin:0 0 20px;color:#c4cde2}ul{display:flex;flex-wrap:wrap;gap:8px;list-style:none;margin:0 0 28px;padding:0}li{border:1px solid #2a3a66;border-radius:20px;padding:4px 14px;font-size:15px}.b{display:flex;flex-wrap:wrap;gap:12px;margin-bottom:28px}.b a{background:#2457ff;color:#fff;text-decoration:none;font-weight:600;border-radius:30px;padding:12px 24px}.b a+a{background:none;border:1px solid #6d86c9}a:focus-visible{outline:3px solid #8fb0ff;outline-offset:3px}footer{color:#a9b6d3;font-size:15px}footer a{color:#8fb0ff}</style></head><body><main>'
		. '<img src="' . esc_url( $img ) . '" width="1200" height="627" alt=""><h1>' . esc_html( $nom ) . '</h1><p>' . esc_html( $texte ) . '</p><ul><li>WordPress</li>' . $li . '</ul>'
		. '<div class="b"><a href="' . esc_url( $depot . 'plugins/' . $m[1] ) . '">Voir le code sur GitHub</a><a href="' . esc_url( $depot . 'zip' ) . '">Télécharger le ZIP</a></div>'
		. '<footer>Extension publiée sous licence GPL par Serge Martins. <a href="' . esc_url( $site . '/guide-app-wordpress/' ) . '">Guide des extensions</a> · <a href="' . esc_url( $site . '/' ) . '">inframcie.fr</a></footer></main></body></html>';
	exit;
}

<?php
/**
 * Accueil des membres et page « À propos » : chiffres à jour et nouveautés GitHub.
 * Chaque remplacement vise un texte précis du thème : si le thème est mis à jour, rien n'est touché.
 */
defined( 'ABSPATH' ) || exit;

function mcie_gh_carte( $url, $pastille, $titre, $texte, $tags ) {
	$li = '';
	foreach ( $tags as $t ) { $li .= '<span class="tag">' . esc_html( $t ) . '</span>'; }
	return '<a class="card feature mcie-gh-carte" href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><div class="card-top"><span class="card-ico">' . mcie_gh_icone() . '</span><span class="pill ok">' . esc_html( $pastille ) . '</span></div>'
		. '<h3>' . esc_html( $titre ) . ' <i>→</i></h3><p>' . esc_html( $texte ) . '</p><div class="tags">' . $li . '</div></a>';
}

function mcie_gh_nouveautes( $html ) {
	if ( false !== strpos( $html, 'mcie-gh-carte"' ) ) {
		return $html;
	}
	if ( is_front_page() ) {
		// Le thème met des espaces insécables dans ces deux lignes.
		$e    = '(?:\s|\x{00A0}|\x{202F}|&nbsp;|&#160;)+';
		$neuf = preg_replace(
			array( '~<b>9</b><span>espaces' . $e . '\(4' . $e . 'SIO,' . $e . '5' . $e . 'Bachelor\)</span>~u', '~<b>45</b><span>projets,' . $e . '5' . $e . 'par' . $e . 'espace</span>~u' ),
			array( '<b>19</b><span>espaces (4 SIO, 5 Bachelor, 10 Master)</span>', '<b>95</b><span>projets, 5 par espace</span>' ),
			$html
		);
		$html = is_string( $neuf ) ? $neuf : $html;
		$html = str_replace(
			array(
				'<b>180</b><span>sous-projets</span>',
				'<b>360</b><span>devoirs liés à leur projet</span>',
				'<b>SIO 1 · SIO 2</b>',
				'veille et certification Cisco : ce qui est arrivé',
				'Projet MCIE Mail (serveur mail Debian 13, ISO et dépôt GitHub), playlists « Service informatique V1 » et « Projet PowerShell », CV avec GitHub et chaînes YouTube.',
			),
			array(
				'<b>380</b><span>sous-projets</span>',
				'<b>760</b><span>devoirs liés à leur projet</span>',
				'<b>SIO · Bachelor · Master</b>',
				'veille, certification Cisco et GitHub : ce qui est arrivé',
				'19 extensions WordPress et 11 projets pour Debian 13, chacun avec son lien GitHub, un filtre « WordPress » et un CV complété par une page « Projets publiés sur GitHub ».',
			),
			$html
		);
		$i = strpos( $html, '<div class="grid home-nouveautes">' );
		if ( false !== $i ) {
			$cartes = mcie_gh_carte( 'https://github.com/app-wordpress/mcie-wp-plugin', 'GitHub', 'Les extensions WordPress MCIE sont publiques', 'Annuaire LDAP, assistance, Kanban, visioconférence, newsletter, statistiques : le code de chaque extension, son ZIP et un script d’installation.', array( 'WordPress', 'ZIP', 'Script' ) )
				. mcie_gh_carte( home_url( '/guide-github-complet/' ), 'Guide PDF', 'MCIE sur GitHub : le guide complet', '19 extensions WordPress et 11 projets pour Debian 13 : à quoi ils servent, où les trouver et comment les installer. 22 pages, liens cliquables.', array( 'PDF', 'WordPress', 'Debian 13' ) );
			$html = substr_replace( $html, $cartes, $i + strlen( '<div class="grid home-nouveautes">' ), 0 );
		}
		return $html;
	}
	// Page « À propos » : ligne GitHub avant la ligne Contact.
	if ( false !== strpos( (string) $_SERVER['REQUEST_URI'], '/aide/a-propos' ) && preg_match( '~<li>(?:(?!</li>).)*<b>Contact</b>\s*Dourdan~s', $html, $m, PREG_OFFSET_CAPTURE ) ) {
		$ligne = '<li><span class="card-ico">' . mcie_gh_icone() . '</span><span><b>GitHub</b><a href="https://github.com/app-wordpress" target="_blank" rel="noopener">Extensions WordPress</a>, <a href="https://github.com/app-debian" target="_blank" rel="noopener">projets pour Debian 13</a> et <a href="' . esc_url( home_url( '/guide-github-complet/' ) ) . '">guide complet</a></span></li>';
		$html  = substr_replace( $html, $ligne, $m[0][1], 0 );
	}
	return $html;
}

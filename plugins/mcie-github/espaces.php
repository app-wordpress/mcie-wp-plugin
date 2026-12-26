<?php
/**
 * Remplace « portail » par « espace » dans les textes affichés : menu, pied de page, accueil et pages du site.
 * Les adresses, les classes, les scripts et les valeurs envoyées par les formulaires ne changent pas.
 */
defined( 'ABSPATH' ) || exit;

/** Remet la casse du premier caractère. */
function mcie_gh_casse( $modele, $texte ) {
	return preg_match( '/^\p{Lu}/u', $modele ) ? mb_strtoupper( mb_substr( $texte, 0, 1 ) ) . mb_substr( $texte, 1 ) : $texte;
}

/**
 * Remplacement dans un texte simple, avec les accords : le portail → l’espace, du portail → de l’espace…
 *
 * @param bool $strict Dans un article, seuls les portails de formation sont renommés.
 */
function mcie_gh_mot( $texte, $strict = false ) {
	if ( false === stripos( $texte, 'portail' ) ) {
		return $texte;
	}
	// Termes techniques à garder : portail captif, portail web d'administration, portail Azure…
	$garde = '(?!s?\s+(?:captif|web|azure|microsoft|entra|client|d[’\']administration|d[’\']admin))';
	$suite = $strict ? '(?=s?\s+(?:SIO|Bachelor|Master|SISR|SLAM|de\s+(?:cours|formation)))' : '';
	$s     = '(\s+)';
	$r     = $texte;
	$regles = array(
		// Rubrique du menu, seule ou avec une famille : au pluriel.
		'~\b(a|A)u' . $s . 'Portail(?=\s*(?:$|[(›>,.;]))' . $suite . '~u'                                     => function ( $m ) { return $m[1] . 'ux' . $m[2] . 'Espaces'; },
		'~\bPortail((?:\s+(?:SIO|Bachelor|Master)(?:\s+[12])?)?)(?=\s*(?:$|[(›>,.;]))' . $suite . '~u'            => function ( $m ) { return 'Espaces' . $m[1]; },
		'~\bPORTAIL(S?)\b~u'                                                                                  => function ( $m ) { return 'ESPACE' . $m[1]; },
		// Singulier avec élision.
		'~\b(l|L)e' . $s . 'portail\b' . $garde . $suite . '~ui'                                              => function ( $m ) { return $m[1] . '’espace'; },
		'~\b(d|D)u' . $s . 'portail\b' . $garde . $suite . '~ui'                                              => function ( $m ) { return $m[1] . 'e l’espace'; },
		'~\b(a|A)u' . $s . 'portail\b' . $garde . $suite . '~ui'                                              => function ( $m ) { return mcie_gh_casse( $m[1], 'à l’espace' ); },
		'~\b(c|C)e' . $s . 'portail\b' . $garde . $suite . '~ui'                                              => function ( $m ) { return $m[1] . 'et' . $m[2] . 'espace'; },
		'~\b(n|N)ouveau' . $s . 'portail\b' . $garde . $suite . '~ui'                                         => function ( $m ) { return $m[1] . 'ouvel' . $m[2] . 'espace'; },
		'~\b(d|D|qu|Qu)e' . $s . '(portails?)\b' . $garde . $suite . '~ui'                                    => function ( $m ) { return $m[1] . '’espace' . ( preg_match( '/s$/i', $m[3] ) ? 's' : '' ); },
		'~\b(p)ortail(s?)\b' . $garde . $suite . '~ui'                                                        => function ( $m ) { return mcie_gh_casse( $m[1], 'espace' ) . $m[2]; },
	);
	foreach ( $regles as $motif => $f ) {
		$x = preg_replace_callback( $motif, $f, $r );
		$r = null === $x ? $r : $x;
	}
	return $r;
}

/** Applique le remplacement aux textes et aux libellés d'une page HTML. */
function mcie_gh_espaces( $html ) {
	if ( ! mcie_gh_reglages()['espaces'] || false === stripos( $html, 'portail' ) ) {
		return $html;
	}
	$parts = preg_split( '~(<script\b.*?</script>|<style\b.*?</style>|<textarea\b.*?</textarea>|<pre\b.*?</pre>|<code\b.*?</code>|<!--.*?-->|<[^>]+>)~s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! $parts ) {
		return $html;
	}
	$article = is_singular( 'post' );
	$dans    = false; // Dans le contenu principal d'un article.
	foreach ( $parts as $i => $p ) {
		if ( 1 === $i % 2 ) {
			if ( $article && 0 === strpos( $p, '<main' ) ) {
				$dans = true;
			} elseif ( 0 === strpos( $p, '</main' ) ) {
				$dans = false;
			}
			if ( false !== stripos( $p, 'portail' ) && ! preg_match( '~^<(?:script|style|textarea|pre|code|!)~', $p ) ) {
				$parts[ $i ] = preg_replace_callback(
					'~(\s(?:title|aria-label|alt|placeholder' . ( 0 === strpos( $p, '<meta' ) ? '|content' : '' ) . ')=)("|\')(.*?)\2~s',
					function ( $m ) use ( $dans ) {
						return preg_match( '~^https?://~', $m[3] ) ? $m[0] : $m[1] . $m[2] . mcie_gh_mot( $m[3], $dans ) . $m[2];
					},
					$p
				);
			}
		} elseif ( false !== stripos( $p, 'portail' ) ) {
			$n = mcie_gh_mot( $p, $dans );
			// Une option sans valeur envoie son texte : on garde l'ancien texte comme valeur.
			if ( $n !== $p && $i && preg_match( '~^<option\b(?![^>]*\bvalue=)~i', $parts[ $i - 1 ] ) ) {
				$parts[ $i - 1 ] = substr( $parts[ $i - 1 ], 0, -1 ) . ' value="' . esc_attr( trim( html_entity_decode( $p, ENT_QUOTES, 'UTF-8' ) ) ) . '">';
			}
			$parts[ $i ] = $n;
		}
	}
	return implode( '', $parts );
}

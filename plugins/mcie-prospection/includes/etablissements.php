<?php
/**
 * MCIE Prospection 1.2.0 – prospection des établissements d'informatique (Bac+1 à Bac+5).
 *
 * Données publiques (ONISEP « Idéo-Actions de formation initiale – enseignement supérieur », Annuaire de l'éducation) :
 *   data/etablissements-informatique.csv  établissements avec adresse e-mail officielle (import direct)
 *   data/etablissements-a-completer.csv   établissements sans adresse publique (téléphone, site web) : à compléter puis importer
 * Formations : BTS SIO (SISR, SLAM), BTS CIEL, bachelors informatique / développement / cybersécurité / réseaux,
 * CDA (concepteur développeur d'applications), administrateur systèmes et réseaux, cybersécurité, masters 1 et 2.
 *
 * Bouton du tableau de bord : importe les établissements (étiquette « etablissement »), crée la campagne
 * « Offre Établissement » et la campagne de la dernière newsletter pour ce segment ; en brouillon ou envoyées tout de suite
 * (envoi étalé selon le quota du jour, désinscrits exclus).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciepr_etab_fichier( $nom = 'etablissements-informatique.csv' ) { return MCIEPR_DIR . 'data/' . $nom; }
function mciepr_etab_segment() { return array( 'types' => array( 'etablissement' ), 'etiquette' => 'etablissement' ); }

/** Importe (ou met à jour) les établissements du fichier fourni avec l'extension */
function mciepr_etab_importer() {
	$f = mciepr_etab_fichier();
	if ( ! is_readable( $f ) ) { return array( 'erreur' => 'Fichier des établissements absent de l\'extension.' ); }
	return mciepr_importer_fichier( $f, 'etablissements.csv', array( 'type' => 'etablissement', 'etiquettes' => 'etablissement', 'source' => 'ONISEP + Annuaire de l\'éducation (données publiques)', 'base' => 'interet', 'maj' => true ) );
}

function mciepr_etab_offres_url() {
	$u = function_exists( 'mcie_vitrine_url' ) ? mcie_vitrine_url( 'offres' ) : home_url( '/offres/' );
	return $u . '#etablissement';
}

/** Campagne « Offre Établissement » (brouillon) */
function mciepr_etab_campagne_offre() {
	$prix  = defined( 'MCIE_PRIX_ETUDIANT' ) ? MCIE_PRIX_ETUDIANT : 6.99;
	$p     = number_format( (float) $prix, 2, ',', ' ' ) . ' €';
	$offre = esc_url( mciepr_etab_offres_url() );
	$devis = esc_url( function_exists( 'mcie_etab_devis_url' ) ? mcie_etab_devis_url() : home_url( '/contact/' ) );
	$site  = esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	$corps = '<p>Bonjour {prenom|Madame, Monsieur},</p>'
		. '<p>Nous accompagnons les étudiants en informatique de <b>{organisation}</b> et des établissements qui préparent au BTS SIO (SISR et SLAM), aux bachelors, aux titres CDA et administrateur systèmes et réseaux, à la cybersécurité et aux masters.</p>'
		. '<p><b>L\'offre Établissement de ' . $site . ' : ' . $p . ' par utilisateur et par mois</b>, avec les mêmes durées que pour les particuliers et des remises de 5 % à 30 % : 1 mois, 3 mois, 6 mois, une année scolaire ou 2 ans.</p>'
		. '<ul><li>Portails de cours SIO 1 et SIO 2 (SISR, SLAM), guides en interface graphique et en ligne de commande</li>'
		. '<li>Veilles technologiques, travaux pratiques, quiz et dépôt de devoirs</li>'
		. '<li>Applications Synology (Drive, Calendar, Chat…), tableaux Kanban et visioconférence</li>'
		. '<li>Un compte par utilisateur, assistance par tickets, hébergement et sauvegarde en France</li></ul>'
		. '<p>L\'offre est souscrite par la direction ou le responsable pédagogique de l\'établissement. Une facture au nom de l\'établissement est établie ; le paiement se fait par virement ou par bon de commande.</p>'
		. '<p><a href="' . $offre . '">Voir l\'offre Établissement</a> · <a href="' . $devis . '">Demander un devis</a></p>'
		. '<p>Nous pouvons aussi vous présenter la plateforme en visioconférence, en 20 minutes, à la date qui vous convient : il suffit de répondre à ce message.</p>'
		. '<p>Bien cordialement,<br>Serge Martins – ' . $site . '</p>';
	return mciepr_campagne_enregistrer( array(
		'titre'     => 'Offre Établissement · ' . wp_date( 'd/m/Y' ),
		'sujet'     => 'Offre Établissement : ' . $p . ' par utilisateur et par mois pour vos étudiants en informatique',
		'preheader' => 'Portails de cours SISR / SLAM, veilles, applications et assistance pour vos étudiants.',
		'corps'     => $corps,
		'segment'   => mciepr_etab_segment(),
	) );
}

/**
 * Prépare la prospection : import, campagne Offre Établissement, campagne de la dernière newsletter.
 *
 * @param bool $envoyer Lancer les campagnes tout de suite (sinon brouillons).
 * @return array Messages.
 */
function mciepr_etab_preparer( $envoyer ) {
	$msg = array();
	$r   = mciepr_etab_importer();
	if ( isset( $r['erreur'] ) ) { return array( 'Import : ' . $r['erreur'] ); }
	$msg[] = sprintf( 'Import : %d établissement(s) lu(s), %d ajouté(s), %d mis à jour, %d désinscrit(s) ignoré(s)%s.', $r['lignes'], $r['ajoute'], $r['maj'], $r['oppose'], $r['limite'] ? ', ' . (int) $r['limite'] . ' non importé(s) (limite de contacts)' : '' );
	$ids = array( mciepr_etab_campagne_offre() );
	$nl  = array_keys( mciepr_newsletters() );
	if ( $nl ) { $ids[] = mciepr_campagne_depuis_newsletter( (int) $nl[0], mciepr_etab_segment() ); }
	else { $msg[] = 'Aucune newsletter dans MCIE Newsletter : seule l\'offre Établissement est préparée.'; }
	foreach ( array_filter( $ids ) as $i => $id ) {
		$c = mciepr_campagne( $id );
		if ( ! $envoyer ) { $msg[] = 'Campagne « ' . esc_html( $c->titre ) . ' » prête (brouillon) : ' . (int) mciepr_segment_compter( $c->seg ) . ' destinataire(s).'; continue; }
		/* La newsletter part le lendemain à 9 h pour ne pas envoyer deux e-mails le même jour */
		$quand = $i ? wp_date( 'Y-m-d', strtotime( '+1 day' ) ) . ' 09:00' : '';
		$n     = mciepr_campagne_lancer( $id, $quand );
		$msg[] = is_wp_error( $n ) ? 'Campagne « ' . esc_html( $c->titre ) . ' » : ' . esc_html( $n->get_error_message() ) : sprintf( 'Campagne « %s » %s : %d destinataire(s).', esc_html( $c->titre ), $quand ? 'programmée le ' . esc_html( wp_date( 'd/m/Y', strtotime( $quand ) ) ) . ' à 9 h' : 'lancée', $n );
	}
	if ( $envoyer ) { $msg[] = 'Envoi par lots toutes les 5 minutes, dans la limite du quota du jour (' . (int) mciepr_jour_max() . ' e-mails) ; le reste part les jours suivants.'; }
	return $msg;
}

/* Actions (avant le traitement général de l'extension) */
add_action( 'admin_post_mciepr', function () {
	$do = sanitize_key( $_POST['do'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! in_array( $do, array( 'etab_preparer', 'etab_completer' ), true ) ) { return; }
	if ( ! mciepr_autorise() ) { wp_die( 'Accès refusé.', 'Accès refusé', array( 'response' => 403 ) ); }
	check_admin_referer( 'mciepr' );
	if ( 'etab_completer' === $do ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="etablissements-a-completer.csv"' );
		readfile( mciepr_etab_fichier( 'etablissements-a-completer.csv' ) ); // phpcs:ignore
		exit;
	}
	$msg = mciepr_etab_preparer( 'envoyer' === sanitize_key( $_POST['mode'] ?? '' ) ); // phpcs:ignore
	mciepr_flash( 'success', implode( '<br>', $msg ) );
	wp_safe_redirect( mciepr_admin_url( 'campagnes' ) );
	exit;
}, 5 );

/** Panneau du tableau de bord */
function mciepr_etab_panneau() {
	$n = max( 0, count( (array) @file( mciepr_etab_fichier(), FILE_SKIP_EMPTY_LINES ) ) - 1 ); // phpcs:ignore
	$k = max( 0, count( (array) @file( mciepr_etab_fichier( 'etablissements-a-completer.csv' ), FILE_SKIP_EMPTY_LINES ) ) - 1 ); // phpcs:ignore
	echo '<div class="panneau" style="max-width:820px;margin:14px 0"><h2>Prospection des établissements d\'informatique</h2>'
		. '<p>BTS SIO (SISR, SLAM), BTS CIEL, bachelors, CDA, administrateur systèmes et réseaux, cybersécurité, masters 1 et 2 — données publiques ONISEP et Annuaire de l\'éducation.</p>'
		. '<p><b>' . (int) $n . '</b> établissements avec une adresse e-mail officielle, prêts à importer. <b>' . (int) $k . '</b> autres sans adresse publique (téléphone et site web fournis) : complétez la colonne E-mail puis importez le fichier.</p>'
		. '<p>Deux campagnes sont créées pour ces établissements : « Offre Établissement » (6,99 € par utilisateur et par mois) puis la dernière newsletter, le lendemain à 9 h.</p><p class="boutons">'
		. mciepr_form( 'etab_preparer' ) . '<input type="hidden" name="mode" value="brouillon"><button class="button">Importer et préparer (brouillons)</button></form>'
		. mciepr_form( 'etab_preparer' ) . '<input type="hidden" name="mode" value="envoyer"><button class="button button-primary" onclick="return confirm(\'Importer les établissements et envoyer la prospection (offre Établissement aujourd\\\'hui, dernière newsletter demain à 9 h) ? Les désinscrits sont exclus.\');">Importer les établissements et envoyer la prospection</button></form>'
		. mciepr_form( 'etab_completer' ) . '<button class="button">Télécharger les établissements à compléter (CSV)</button></form>'
		. '</p></div>';
}

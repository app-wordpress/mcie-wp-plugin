<?php
/**
 * MCIE Prospection 1.3.0 – campagne « Écoles BTS SIO » : l'intranet INFRAMCIE présenté aux établissements
 * qui préparent au BTS SIO (portails, projets, devoirs, guides, comptes, Cisco, Bachelor, tarifs, essai 15 jours),
 * avec l'image récapitulative. Segment : établissements étiquetés « bts-sio ».
 * Créée en brouillon une seule fois à la mise à jour, puis à volonté depuis le tableau de bord. Rien n'est envoyé
 * sans le bouton « Lancer » de la campagne.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mciepr_bts_segment() { return array( 'types' => array( 'etablissement' ), 'etiquette' => 'bts-sio' ); }
const MCIEPR_BTS_SUJET = 'INFRAMCIE, l\'intranet clé en main pour vos classes de BTS SIO (SISR et SLAM)';

/** Crée la campagne « Écoles BTS SIO » (brouillon). Retourne l'ID. */
function mciepr_bts_campagne() {
	$img      = esc_url( plugins_url( 'assets/inframcie-ecoles-bts-sio.png', MCIEPR_FILE ) );
	$offre    = esc_url( function_exists( 'mciepr_etab_offres_url' ) ? mciepr_etab_offres_url() : home_url( '/offres/' ) );
	$site_url = esc_url( home_url( '/' ) );
	$corps    = '<p>Bonjour {prenom|Madame, Monsieur},</p><p>Vos étudiants de BTS SIO ont besoin de pratiquer sur des situations professionnelles réalistes, et vos formateurs manquent souvent de temps pour les préparer. <b>INFRAMCIE</b> réunit sur un seul site les projets, les devoirs, les guides techniques et les outils dont une classe de SIO a besoin, du premier jour au jour de l’épreuve.</p><p>Conçu par un formateur en informatique et instructeur Cisco, l’intranet est déjà utilisé en cours. Voici tout ce qu’il apporte à {organisation|votre établissement}.</p><p style="text-align:center;margin:22px 0"><img src="' . $img . '" width="560" alt="INFRAMCIE en un coup d’œil : 4 portails SIO, 20 projets, 80 sous-projets, 160 devoirs, guides, comptes, Cisco, Bachelor, tarifs et essai de 15 jours" style="max-width:100%;height:auto;border-radius:10px"></p><h2 style="font-size:17px;color:#2457ff;margin:26px 0 8px">Les portails SIO : projets, sous-projets et devoirs</h2><p>Chaque classe dispose de son portail : SIO 1 et SIO 2, en option SISR et en option SLAM. Chaque portail suit le même modèle, pensé comme une entreprise cliente fictive : <b>5 projets</b> (contexte d’entreprise, cahier des charges en PDF, livrables attendus), <b>20 sous-projets</b> (4 par projet) et <b>40 devoirs</b> (8 par projet, reliés à leur projet et à leur sous-projet).</p><p>Sur les 4 portails SIO : <b>20 projets, 80 sous-projets et 160 devoirs</b> prêts à l’emploi.</p><ul><li style="margin-bottom:6px"><b>Navigation par onglets</b> : Projet 1 à Projet 5, puis les sous-projets de chaque projet.</li><li style="margin-bottom:6px"><b>Devoirs liés dans les deux sens</b> : du sous-projet vers ses devoirs, et du devoir vers son projet.</li><li style="margin-bottom:6px"><b>Filtre des devoirs</b> par projet.</li><li style="margin-bottom:6px"><b>SISR</b> : serveurs Windows et Linux, Active Directory, réseau et VLAN, pare-feu, supervision, sauvegarde, sécurité.</li><li style="margin-bottom:6px"><b>SLAM</b> : analyse, bases de données, développement d’applications, interfaces, tests et déploiement.</li></ul><h2 style="font-size:17px;color:#2457ff;margin:26px 0 8px">Guides techniques, fiches de veille et actualité</h2><ul><li style="margin-bottom:6px"><b>159 guides en ligne de commande</b> : chaque commande dans un terminal reconstitué (Linux, PowerShell, console Cisco), avec le résultat attendu et les erreurs fréquentes.</li><li style="margin-bottom:6px"><b>Guides graphiques</b> : chaque étape illustrée par une capture d’écran détaillée.</li><li style="margin-bottom:6px"><b>134 fiches de veille technologique</b>, chacune avec une synthèse illustrée (carte mentale, schéma, chronologie, avantages et limites).</li><li style="margin-bottom:6px"><b>Articles d’actualité</b> sur les sujets du programme, réservés aux membres connectés.</li></ul><h2 style="font-size:17px;color:#2457ff;margin:26px 0 8px">Comptes, applications et portfolio</h2><ul><li style="margin-bottom:6px"><b>Un compte unique</b>, rangé automatiquement dans le groupe de sa classe et de sa promotion.</li><li style="margin-bottom:6px"><b>Applications intégrées</b> avec connexion unique (SSO) : pas de mot de passe à ressaisir.</li><li style="margin-bottom:6px"><b>Portfolio en ligne</b> pour l’épreuve E5, le stage ou l’alternance.</li><li style="margin-bottom:6px"><b>Accès 24 h/24, 7 j/7</b>, sur ordinateur, tablette ou mobile.</li></ul><h2 style="font-size:17px;color:#2457ff;margin:26px 0 8px">Pour les formateurs et l’établissement</h2><ul><li style="margin-bottom:6px"><b>Programme complet et prêt</b> : projets, cahiers des charges et devoirs déjà rédigés.</li><li style="margin-bottom:6px"><b>Guide formateurs dédié</b> et guides d’utilisation pour les étudiants.</li><li style="margin-bottom:6px"><b>Inscription par profil</b> (SISR 1, SISR 2, SLAM 1, SLAM 2), classe et groupe, en initial ou en alternance.</li><li style="margin-bottom:6px"><b>Abonnement établissement</b> : un seul contrat, aucune installation.</li></ul><h2 style="font-size:17px;color:#2457ff;margin:26px 0 8px">Certification Cisco et poursuite en Bachelor</h2><p>Cinq packs de formation aux certifications Cisco : réseaux et cybersécurité (SISR), deux packs Développement en Python, C, C++ et JavaScript (SLAM), assurés par un instructeur Cisco. Après le BTS, cinq portails Bachelor : Systèmes, sécurité et réseaux, Cybersécurité, Développeur d’application, Développeur web et Chef de projet IA, avec 5 projets et 40 devoirs chacun.</p><h2 style="font-size:17px;color:#2457ff;margin:26px 0 8px">Tarifs et essai</h2><ul><li style="margin-bottom:6px"><b>Essai gratuit</b> : 15 jours pour chaque nouveau compte, sans engagement.</li><li style="margin-bottom:6px"><b>Abonnement établissement</b> : 6,99 € par utilisateur et par mois.</li><li style="margin-bottom:6px"><b>Abonnement individuel</b> : 9,99 € par mois.</li></ul><p>Vos formateurs et vos étudiants créent leur compte sur <a href="' . $site_url . '" style="color:#2457ff">inframcie.fr</a> et profitent immédiatement de 15 jours d’essai. Je vous propose aussi une démonstration de 30 minutes, à l’école ou en visio, pour votre équipe pédagogique.</p><p style="margin:22px 0"><a href="' . $offre . '" style="background:#2457ff;color:#ffffff;text-decoration:none;border-radius:6px;padding:11px 20px;font-weight:600;display:inline-block">Voir les offres et l’essai gratuit</a></p><p>Pour en parler, répondez simplement à cet e-mail.</p><p>Bien cordialement,<br><b>Serge Martins</b><br>Formateur en informatique, instructeur Cisco<br>MARTINS CIE · <a href="' . $site_url . '" style="color:#2457ff">inframcie.fr</a></p>
';
	return mciepr_campagne_enregistrer( array(
		'titre'     => 'Écoles BTS SIO · ' . wp_date( 'd/m/Y' ),
		'sujet'     => MCIEPR_BTS_SUJET,
		'preheader' => '160 devoirs, 20 projets, des guides illustrés et 15 jours d\'essai gratuit pour vos étudiants.',
		'corps'     => $corps,
		'segment'   => mciepr_bts_segment(),
	) );
}

/* Brouillon créé une fois à la mise à jour 1.3.0 (les contacts « bts-sio » s'importent avec « Importer et préparer ») */
add_action( 'admin_init', function () {
	if ( get_option( 'mciepr_bts_v130' ) || ! mciepr_autorise() || (int) get_option( 'mciepr_db' ) < 1 ) { return; }
	update_option( 'mciepr_bts_v130', mciepr_bts_campagne(), false );
} );

add_action( 'admin_post_mciepr', function () {
	$do = sanitize_key( $_POST['do'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'bts_preparer' !== $do ) { return; }
	if ( ! mciepr_autorise() ) { wp_die( 'Accès refusé.', 'Accès refusé', array( 'response' => 403 ) ); }
	check_admin_referer( 'mciepr' );
	$msg = array();
	if ( ! empty( $_POST['importer'] ) && function_exists( 'mciepr_etab_importer' ) ) { // phpcs:ignore
		$r     = mciepr_etab_importer();
		$msg[] = isset( $r['erreur'] ) ? 'Import : ' . $r['erreur'] : sprintf( 'Import : %d établissement(s) lu(s), %d ajouté(s), %d mis à jour.', $r['lignes'], $r['ajoute'], $r['maj'] );
	}
	$c     = mciepr_campagne( mciepr_bts_campagne() );
	$msg[] = 'Campagne « ' . esc_html( $c->titre ) . ' » prête (brouillon) : ' . (int) mciepr_segment_compter( $c->seg ) . ' établissement(s) BTS SIO. Envoyez-vous un test, puis lancez-la depuis la liste des campagnes.';
	mciepr_flash( 'success', implode( '<br>', $msg ) );
	wp_safe_redirect( mciepr_admin_url( 'campagnes' ) );
	exit;
}, 4 );

/** Panneau du tableau de bord */
function mciepr_bts_panneau() {
	echo '<div class="panneau" style="max-width:820px;margin:14px 0"><h2>Campagne « Écoles BTS SIO »</h2>'
		. '<p>Présentation complète de l\'intranet aux établissements qui préparent au BTS SIO : portails SIO 1 et SIO 2 (SISR, SLAM), 20 projets, 80 sous-projets, 160 devoirs, guides et fiches de veille, comptes et SSO, portfolio, certification Cisco, Bachelor, tarifs et essai de 15 jours, avec l\'image récapitulative.</p>'
		. '<p>Destinataires : établissements étiquetés « bts-sio » (désinscrits exclus). La campagne est créée en brouillon ; rien n\'est envoyé avant votre clic sur « Lancer ».</p><p class="boutons">'
		. mciepr_form( 'bts_preparer' ) . '<input type="hidden" name="importer" value="1"><button class="button button-primary">Importer les établissements et préparer la campagne (brouillon)</button></form>'
		. mciepr_form( 'bts_preparer' ) . '<button class="button">Préparer la campagne seulement (brouillon)</button></form>'
		. '</p></div>';
}

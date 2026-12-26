<?php
/**
 * MCIE Newsletter – Numéro 4 (décembre 2026) : six mois d'intranet, toutes les fonctions et les nouveautés.
 *
 * Avec images (bandeau et visuel des fonctions), livrées dans assets/numero-4/ et chargées depuis le site.
 * Ajoutée une seule fois à la bibliothèque (onglet « Newsletters »), en brouillon, sans cible :
 * relisez-la, modifiez-la si besoin, puis « Préparer l'envoi ». Rien n'est envoyé sans le clic « Envoyer aux abonnés ».
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mcienl_numero4() {
	$site  = mcienl_site();
	$base  = dirname( __DIR__ ) . '/mcie-newsletter.php';
	$img   = function ( $f ) use ( $base ) { return plugins_url( 'assets/numero-4/' . $f, $base ); };
	$mail  = defined( 'MCIE_FORM_EMAIL' ) ? MCIE_FORM_EMAIL : 'contact@inframcie.fr';
	$btn   = 'background:#2457ff;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;display:inline-block';
	$h2    = 'font-size:17px;margin:24px 0 8px';
	$im    = 'display:block;width:100%;max-width:564px;height:auto;border:0;border-radius:10px';
	$assist = function_exists( 'mciea_page_url' ) ? mciea_page_url() : home_url( '/assistance/' );
	$contact = get_page_by_path( 'contact' );
	$u_contact = $contact ? get_permalink( $contact ) : home_url( '/contact/' );

	$sujet = 'Six mois d\'intranet : toutes les fonctions et les nouveautés';
	$corps = '<p style="margin:0 0 18px"><img src="' . esc_url( $img( 'bandeau.jpg' ) ) . '" width="564" alt="INFRAMCIE · Newsletter numéro 4 · Six mois d\'intranet : tout ce qu\'il sait faire" style="' . $im . '"></p>'
		. '<p>Bonjour,</p>'
		. '<p>Six mois de développement, plus de 70 versions… et un intranet qui fait désormais (presque) tout ! Depuis juin 2026, ' . esc_html( $site ) . ' réunit en un seul espace de quoi <b>apprendre, collaborer et travailler</b>, avec <b>un seul compte</b> relié à l\'annuaire de l\'entreprise (Active Directory / LDAP Synology).</p>'

		. '<h2 style="' . $h2 . '">Tout l\'intranet en une image</h2>'
		. '<p style="margin:0 0 6px"><a href="' . esc_url( home_url( '/' ) ) . '"><img src="' . esc_url( $img( 'fonctions.jpg' ) ) . '" width="564" alt="Les 12 fonctions de l\'intranet INFRAMCIE et les dernières nouveautés" style="' . $im . '"></a></p>'

		. '<h2 style="' . $h2 . '">Ce que vous y trouvez</h2><ul>'
		. '<li><b>Portails BTS SIO SISR et SLAM</b> : cours, devoirs, TP, documents PDF en plein écran.</li>'
		. '<li><b>Veille technologique</b> : articles et fiches PDF (Active Directory, GLPI, Proxmox, Zabbix, pfSense, Debian 13, Windows Server 2025…).</li>'
		. '<li><b>Assistance</b> : tickets, suivi des demandes, techniciens, base de connaissances.</li>'
		. '<li><b>Visio</b> : réunions planifiées, partage d\'écran, chat, sous-titres, invités externes.</li>'
		. '<li><b>Webmail</b> : messagerie intégrée avec son serveur Postfix + Dovecot.</li>'
		. '<li><b>Kanban</b> : gestion de projets, tâches en glisser-déposer, calendrier.</li>'
		. '<li><b>Applications Synology</b> : Drive, Calendar, Chat, Contact, File Station.</li>'
		. '<li><b>Statistiques de visite</b> en temps réel, sans cookie ni service externe.</li>'
		. '<li><b>Newsletter</b> conforme RGPD, <b>vidéos YouTube</b> et rubrique <b>Culture</b>.</li>'
		. '<li><b>Sécurité</b> : accès privé, filtrage anti-spam, cache optimisé.</li>'
		. '</ul>'

		. '<h2 style="' . $h2 . '">Les dernières nouveautés</h2><ul>'
		. '<li><b>Formulaire de contact = ticket d\'assistance</b> : chaque message ouvre automatiquement un ticket, et vous recevez un lien pour suivre votre demande. <a href="' . esc_url( $u_contact ) . '">Nous écrire</a>.</li>'
		. '<li><b>Essai gratuit de 15 jours</b> et abonnement en ligne.</li>'
		. '<li><b>Nouvelles statistiques</b> de fréquentation, intégrées à l\'administration.</li>'
		. '<li><b>Visioconférence</b> WebRTC ou Jitsi.</li>'
		. '<li><b>Thème clair / sombre</b>, au choix ou automatique.</li>'
		. '<li><b>Administration intégrée</b> directement au site.</li>'
		. '</ul>'

		. '<p>Tout est développé sur mesure (thème et 12 extensions WordPress) et hébergé en France.</p>'
		. '<p style="margin:22px 0"><a href="' . esc_url( home_url( '/' ) ) . '" style="' . $btn . '">Découvrir l\'intranet</a></p>'

		. '<h2 style="' . $h2 . '">Votre avis compte</h2>'
		. '<p>Quelle fonctionnalité aimeriez-vous voir arriver ensuite ? Répondez à cet e-mail, écrivez à <a href="mailto:' . esc_attr( $mail ) . '">' . esc_html( $mail ) . '</a> ou ouvrez une demande depuis l\'<a href="' . esc_url( $assist ) . '">Assistance</a>.</p>';
	return array( 'sujet' => $sujet, 'corps' => $corps );
}

/** Ajout unique à la bibliothèque (brouillon) */
add_action( 'admin_init', function () {
	if ( get_option( 'mcienl_numero4_seed' ) || ! current_user_can( 'manage_options' ) || ! post_type_exists( MCIENL_CPT ) || ! function_exists( 'mcienl_lettre_ajouter' ) ) { return; }
	update_option( 'mcienl_numero4_seed', 1, false );
	$n = mcienl_numero4();
	mcienl_lettre_ajouter( 'Numéro 4 – ' . $n['sujet'], $n['corps'], array(), 'numero4' );
	set_transient( 'mcienl_numero4_notice', 1, DAY_IN_SECONDS );
} );

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'mcienl_numero4_notice' ) || 'mcie-newsletter' !== sanitize_key( $_GET['page'] ?? '' ) ) { return; } // phpcs:ignore
	delete_transient( 'mcienl_numero4_notice' );
	echo '<div class="notice notice-success is-dismissible"><p><b>Numéro 4 – Six mois d\'intranet</b> (avec images) a été ajouté à l\'onglet <a href="' . esc_url( mcienl_lettres_url() ) . '">Newsletters</a> (brouillon). Relisez-le, puis « Préparer l\'envoi » : rien n\'est envoyé sans votre clic sur « Envoyer aux abonnés ».</p></div>';
} );

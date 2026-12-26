<?php
/**
 * Plugin Name:       MCIE Prospection
 * Plugin URI:        https://inframcie.fr
 * Description:       Campagnes d'e-mails de prospection (à la manière de Mailchimp) vers vos contacts (100 000 par défaut, réglable) : personnes, établissements et organismes. Import CSV, segments, personnalisation, e-mail de test, envoi par lots programmé, suivi des ouvertures et des clics, désinscription en un clic, liste d'opposition et purge RGPD.
 * Version:           1.6.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Serge Martins – INFRAMCIE
 * Author URI:        https://inframcie.fr
 * License:           GPL-2.0-or-later
 * Text Domain:       mcie-prospection
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCIEPR_VERSION', '1.6.0' );
define( 'MCIEPR_DB', 1 );
define( 'MCIEPR_FILE', __FILE__ );
define( 'MCIEPR_DIR', plugin_dir_path( __FILE__ ) );
define( 'MCIEPR_MAX', 2000 ); /* nombre maximal de contacts (filtre mciepr_max_contacts) */

require_once MCIEPR_DIR . 'includes/core.php';
require_once MCIEPR_DIR . 'includes/contacts.php';
require_once MCIEPR_DIR . 'includes/xlsx.php';
require_once MCIEPR_DIR . 'includes/campagnes.php';
require_once MCIEPR_DIR . 'includes/envoi.php';
require_once MCIEPR_DIR . 'includes/suivi.php';
require_once MCIEPR_DIR . 'includes/admin.php';
require_once MCIEPR_DIR . 'includes/etablissements.php';
require_once MCIEPR_DIR . 'includes/ecoles-bts-sio.php';
require_once MCIEPR_DIR . 'includes/annuaire-france.php'; /* 1.4.0 : écoles et entreprises de France (répertoire national) */
require_once MCIEPR_DIR . 'includes/fichier-prospection.php'; /* 1.6.0 : fichier Excel écoles d'informatique + grandes entreprises et ETI */
require_once MCIEPR_DIR . 'includes/campagne-bac5.php'; /* 1.5.0 : campagne Du Bac+1 au Bac+5 (brouillon) */

register_activation_hook( __FILE__, 'mciepr_install' );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'mciepr_lot' );
	wp_clear_scheduled_hook( 'mciepr_menage' );
	wp_clear_scheduled_hook( 'mciepr_ann_lot' );
} );

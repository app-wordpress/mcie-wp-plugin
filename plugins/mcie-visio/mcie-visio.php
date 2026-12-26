<?php
/**
 * Plugin Name:       MCIE Visio
 * Plugin URI:        https://inframcie.fr/visio/
 * Description:       Visioconférence intégrée à l'intranet (comme Teams ou Zoom), liée à l'annuaire LDAP du Synology : réunions immédiates, planifiées et récurrentes, salle personnelle, accès par groupes LDAP ou sur invitation, invités externes, salle d'attente, partage d'écran, chat, sondages, main levée, réactions, sous-titres, salles de sous-commission, enregistrement local, rapport de présence, invitations par e-mail avec fichier .ics. Moteur WebRTC intégré (sans serveur de médias) ou Jitsi Meet avec jeton JWT. S'ajoute au sous-menu « Applications » du thème INFRAMCIE.
 * Version:           1.1.4
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Serge Martins – INFRAMCIE
 * Author URI:        https://inframcie.fr
 * License:           GPL-2.0-or-later
 * Text Domain:       mcie-visio
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCV_VERSION', '1.1.4' );
define( 'MCV_DB_VERSION', '1' );
define( 'MCV_FILE', __FILE__ );
define( 'MCV_DIR', plugin_dir_path( __FILE__ ) );
define( 'MCV_URL', plugin_dir_url( __FILE__ ) );

require_once MCV_DIR . 'includes/install.php';
require_once MCV_DIR . 'includes/model.php';
require_once MCV_DIR . 'includes/mail.php';
require_once MCV_DIR . 'includes/rest.php';
require_once MCV_DIR . 'includes/jitsi.php';
require_once MCV_DIR . 'includes/front.php';
require_once MCV_DIR . 'includes/roles.php';
require_once MCV_DIR . 'includes/admin.php';

register_activation_hook( __FILE__, 'mcv_activate' );
register_deactivation_hook( __FILE__, 'mcv_deactivate' );

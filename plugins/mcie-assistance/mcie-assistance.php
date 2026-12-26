<?php
/**
 * Plugin Name:       MCIE Assistance
 * Plugin URI:        https://inframcie.fr/assistance/
 * Description:       Application d'assistance (helpdesk) : demandes et incidents, suivi, échanges avec les techniciens, notifications par e-mail. S'ajoute au sous-menu « Applications » du thème INFRAMCIE.
 * Version:           1.30.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Serge Martins – INFRAMCIE
 * Author URI:        https://inframcie.fr
 * License:           GPL-2.0-or-later
 * Text Domain:       mcie-assistance
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCIEA_VERSION', '1.30.1' );
define( 'MCIEA_FILE', __FILE__ );
define( 'MCIEA_DIR', plugin_dir_path( __FILE__ ) );
define( 'MCIEA_URL', plugin_dir_url( __FILE__ ) );
define( 'MCIEA_CPT', 'mcie_ticket' );
define( 'MCIEA_CAP', 'mcie_traiter_tickets' );

require_once MCIEA_DIR . 'includes/core.php';
require_once MCIEA_DIR . 'includes/mail.php';
require_once MCIEA_DIR . 'includes/front.php';
require_once MCIEA_DIR . 'includes/kb.php';
require_once MCIEA_DIR . 'includes/kb-modeles.php';
require_once MCIEA_DIR . 'includes/roles.php';
require_once MCIEA_DIR . 'includes/pieces-jointes.php';
require_once MCIEA_DIR . 'includes/niveaux-auto.php';
require_once MCIEA_DIR . 'includes/niveaux-exclusifs.php';
require_once MCIEA_DIR . 'includes/outils.php';
require_once MCIEA_DIR . 'includes/admin.php';
require_once MCIEA_DIR . 'includes/espace-tech.php';
require_once MCIEA_DIR . 'includes/demandeurs.php';
require_once MCIEA_DIR . 'includes/groupes.php';
require_once MCIEA_DIR . 'includes/categories.php';
require_once MCIEA_DIR . 'includes/categories-2026-12.php';
require_once MCIEA_DIR . 'includes/categories-cisco.php'; /* 1.29.0 : Certification Cisco, Offres et devis */ /* 1.28.0 : messagerie MCIE Mail, certificats et délivrabilité, portfolio */
require_once MCIEA_DIR . 'includes/assigner.php';
require_once MCIEA_DIR . 'includes/admin-front.php';
require_once MCIEA_DIR . 'includes/menu.php';
require_once MCIEA_DIR . 'includes/formulaires.php';
require_once MCIEA_DIR . 'includes/public.php';
require_once MCIEA_DIR . 'includes/devoirs.php';
require_once MCIEA_DIR . 'includes/devoirs-notes.php'; /* 1.26.0 : correction, indice IA, notes, dossier correction du NAS */

register_activation_hook( __FILE__, 'mciea_activate' );
register_deactivation_hook( __FILE__, 'mciea_deactivate' );

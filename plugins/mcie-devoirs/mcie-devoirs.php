<?php
/**
 * Plugin Name: MCIE Devoirs
 * Description: Devoirs des portails SIO1 / SIO2 (SISR et SLAM), Bachelor et Master (remise en ligne par liste déroulante selon le profil, en-tête de copie et binôme) : modèles modifiables, devoirs attribués à des élèves, des groupes ou des portails, dépôt des copies, correction et notation par l'IA selon un barème, validation par l'enseignant, retards, tentatives, rappels, statistiques et exports. Espace élève « Mes devoirs ».
 * Version: 1.2.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Serge Martins – INFRAMCIE
 * License: GPL-2.0-or-later
 * Text Domain: mcie-devoirs
 */
defined( 'ABSPATH' ) || exit;

define( 'MCIED_VERSION', '1.2.0' );
define( 'MCIED_FILE', __FILE__ );
define( 'MCIED_DIR', plugin_dir_path( __FILE__ ) );
define( 'MCIED_URL', plugin_dir_url( __FILE__ ) );

require_once MCIED_DIR . 'includes/donnees.php';
require_once MCIED_DIR . 'includes/ia.php';
require_once MCIED_DIR . 'includes/admin.php';
require_once MCIED_DIR . 'includes/eleve.php';
require_once MCIED_DIR . 'includes/outils.php';
require_once MCIED_DIR . 'includes/portails-devoirs.php'; /* 1.2.0 */

register_activation_hook( __FILE__, 'mcied_activation' );
register_deactivation_hook( __FILE__, function () { wp_clear_scheduled_hook( 'mcied_quotidien' ); } );

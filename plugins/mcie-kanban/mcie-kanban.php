<?php
/**
 * Plugin Name:       MCIE Kanban
 * Plugin URI:        https://inframcie.fr/kanban/
 * Description:       Gestion de projets en Kanban (inspirée de Kanboard) : projets et membres, colonnes avec limite WIP, couloirs, tâches en glisser-déposer, sous-tâches, commentaires, fichiers, catégories, étiquettes, filtres, vues liste, calendrier, activité et statistiques. S'ajoute au sous-menu « Applications » du thème INFRAMCIE.
 * Version:           1.4.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Serge Martins – INFRAMCIE
 * Author URI:        https://inframcie.fr
 * License:           GPL-2.0-or-later
 * Text Domain:       mcie-kanban
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MCK_VERSION', '1.4.0' );
define( 'MCK_DB_VERSION', '2' );
define( 'MCK_FILE', __FILE__ );
define( 'MCK_DIR', plugin_dir_path( __FILE__ ) );
define( 'MCK_URL', plugin_dir_url( __FILE__ ) );

require_once MCK_DIR . 'includes/install.php';
require_once MCK_DIR . 'includes/model.php';
require_once MCK_DIR . 'includes/rest.php';
require_once MCK_DIR . 'includes/front.php';
require_once MCK_DIR . 'includes/roles.php';
require_once MCK_DIR . 'includes/teams.php';
require_once MCK_DIR . 'includes/admin.php';

register_activation_hook( __FILE__, 'mck_activate' );
register_deactivation_hook( __FILE__, 'mck_deactivate' );
